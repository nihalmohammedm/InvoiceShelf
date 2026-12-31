<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Agreements\Application\AgreementService;
use App\Domains\Agreements\Application\AgreementTemplateInstaller;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Agreements\Models\AgreementTemplate;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\EstimateItem;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->companyId = $user->companies()->first()->id;
    $this->customer = Customer::factory()->create();
    $this->withHeaders(['company' => $this->companyId]);
    Sanctum::actingAs($user, ['*']);

    $this->estimate = Estimate::factory()->create([
        'company_id' => $this->companyId,
        'customer_id' => $this->customer->id,
        'estimate_number' => 'EST-000042',
        'status' => Estimate::STATUS_ACCEPTED,
    ]);
    EstimateItem::factory()->create([
        'estimate_id' => $this->estimate->id, 'company_id' => $this->companyId,
        'name' => 'Online <shop>', 'description' => 'Cart and checkout', 'quantity' => 1, 'section_heading' => 'Website',
    ]);

    $this->projectPayload = [
        'name' => 'Shop website',
        'customer_id' => $this->customer->id,
        'billing_type' => 'fixed',
        'estimate_id' => $this->estimate->id,
        'milestones' => [
            ['name' => 'Design', 'description' => 'Mockups', 'duration_days' => 14],
            ['name' => 'Development', 'duration_days' => 28],
        ],
    ];
    $this->agreement = fn (array $overrides = []) => postJson('api/v1/agreements', [
        'title' => 'Shop', 'customer_id' => $this->customer->id, 'start_date' => '2027-01-01',
        'body' => '<p>{ESTIMATE_NUMBER} {DURATION} {COMPLETION_DATE}</p><p>{ESTIMATE_ITEMS}</p><p>{MILESTONES}</p>',
        ...$overrides,
    ]);
    $this->show = fn (int $id) => getJson("api/v1/agreements/{$id}")->assertOk();
});

test('a project keeps its estimate and its stages in order, and adds up their time', function () {
    $id = postJson('api/v1/projects', $this->projectPayload)->assertSuccessful()
        ->assertJsonPath('data.estimate.estimate_number', 'EST-000042')
        ->assertJsonPath('data.duration_days', 42)
        ->assertJsonPath('data.milestones.0.name', 'Design')
        ->json('data.id');

    expect(collect(getJson("api/v1/projects?estimate_id={$this->estimate->id}")->json('data'))->pluck('id')->all())->toBe([$id])
        ->and(getJson('api/v1/projects?estimate_id=999999')->json('data'))->toBe([]);

    // Left out, the stages stay; given, they are replaced.
    putJson("api/v1/projects/{$id}", collect($this->projectPayload)->except('milestones')->all())->assertJsonCount(2, 'data.milestones');
    putJson("api/v1/projects/{$id}", [...$this->projectPayload, 'milestones' => [['name' => 'Build', 'duration_days' => 10]]])
        ->assertJsonCount(1, 'data.milestones')->assertJsonPath('data.duration_days', 10);
    putJson("api/v1/projects/{$id}", [...$this->projectPayload, 'milestones' => []])->assertJsonPath('data.duration_days', null);
});

test('a project without stages takes its time from its dates', function () {
    postJson('api/v1/projects', [...$this->projectPayload, 'milestones' => [], 'start_date' => '2027-01-01', 'end_date' => '2027-01-31'])
        ->assertJsonPath('data.duration_days', 30);
});

test('refuses an estimate of another customer or company, and a stage without a name or time', function () {
    $other = Estimate::factory()->create(['company_id' => $this->companyId, 'customer_id' => Customer::factory()->create()->id]);
    $foreign = Estimate::factory()->create(['company_id' => Company::factory()->create()->id, 'customer_id' => $this->customer->id]);

    foreach ([$other, $foreign] as $estimate) {
        postJson('api/v1/projects', [...$this->projectPayload, 'estimate_id' => $estimate->id])->assertJsonValidationErrors('estimate_id');
        ($this->agreement)(['estimate_id' => $estimate->id])->assertJsonValidationErrors('estimate_id');
    }

    postJson('api/v1/projects', [...$this->projectPayload, 'milestones' => [['duration_days' => 0]]])
        ->assertJsonValidationErrors(['milestones.0.name', 'milestones.0.duration_days']);
});

test('an agreement takes its scope, stages and completion date from its project', function () {
    $projectId = postJson('api/v1/projects', $this->projectPayload)->json('data.id');
    $id = ($this->agreement)(['project_id' => $projectId, 'duration_days' => 3])->assertCreated()->json('data.id');

    $response = ($this->show)($id)
        ->assertJsonPath('data.timeline.duration_days', 42)
        ->assertJsonPath('data.timeline.completion_date', '2027-02-12')
        ->assertJsonPath('data.timeline.estimate.id', $this->estimate->id);

    expect($response->json('data.rendered_body'))
        ->toContain('EST-000042 6 weeks')->toContain('<h3>Website</h3>')->toContain('Online &lt;shop&gt;')
        ->toContain('<strong>Design</strong>')->toContain('2 weeks')->toContain('4 weeks')
        ->not->toContain('<p><table>')->not->toContain('{');
});

test('without a project an agreement uses its own estimate and time', function () {
    $id = ($this->agreement)(['estimate_id' => $this->estimate->id, 'duration_days' => 10])->json('data.id');

    $response = ($this->show)($id)->assertJsonPath('data.timeline.completion_date', '2027-01-11');
    expect($response->json('data.rendered_body'))->toContain('EST-000042 10 days')->not->toContain('<table>');

    $bare = ($this->agreement)()->json('data.id');
    ($this->show)($bare)->assertJsonPath('data.timeline.completion_date', null)->assertJsonPath('data.timeline.estimate', null);
});

test('an agreement never shows the lines of an estimate moved to another customer', function () {
    $id = ($this->agreement)(['estimate_id' => $this->estimate->id])->json('data.id');
    $this->estimate->update(['customer_id' => Customer::factory()->create()->id]);

    expect(($this->show)($id)->json('data.rendered_body'))->not->toContain('shop')->not->toContain('EST-000042');
});

test('once sent, changing the project or the estimate does not change the agreement', function () {
    $projectId = postJson('api/v1/projects', $this->projectPayload)->json('data.id');
    $id = ($this->agreement)(['project_id' => $projectId])->json('data.id');
    $before = ($this->show)($id)->json('data');

    app(AgreementService::class)->markSent(Agreement::find($id));

    putJson("api/v1/projects/{$projectId}", [...$this->projectPayload, 'milestones' => [['name' => 'Rush', 'duration_days' => 1]]])->assertOk();
    EstimateItem::where('estimate_id', $this->estimate->id)->update(['name' => 'Something else']);

    $after = ($this->show)($id)->json('data');

    expect($after['rendered_body'])->toBe($before['rendered_body'])
        ->and($after['timeline'])->toBe($before['timeline']);
});

test('every starter template is filled in from the estimate and the stages', function (string $name) {
    $this->artisan('agreements:install-templates', ['--company' => $this->companyId])->assertSuccessful();
    $projectId = postJson('api/v1/projects', $this->projectPayload)->json('data.id');
    $template = AgreementTemplate::where('company_id', $this->companyId)->where('name', $name)->firstOrFail();
    $id = ($this->agreement)(['project_id' => $projectId, 'template_id' => $template->id, 'body' => null])->assertCreated()->json('data.id');

    expect(($this->show)($id)->json('data.rendered_body'))
        ->toContain('EST-000042')->toContain('Cart and checkout')->toContain('6 weeks')->toContain('Development')
        ->not->toMatch('/\{[A-Z_]+\}/')->not->toMatch('/\[[A-Za-z]/');
})->with(fn () => array_keys(AgreementTemplateInstaller::STARTERS));

test('an agreement lists the consumables of its estimate apart from the work', function () {
    EstimateItem::factory()->create([
        'estimate_id' => $this->estimate->id, 'company_id' => $this->companyId,
        'name' => 'Cloud <server>', 'quantity' => 1, 'total' => 234106, 'is_consumable' => true,
    ]);
    $id = ($this->agreement)([
        'estimate_id' => $this->estimate->id,
        'body' => '<p>{ESTIMATE_ITEMS}</p><p>{CONSUMABLES}</p>',
    ])->json('data.id');

    $body = ($this->show)($id)->json('data.rendered_body');

    // The consumable sits under its own heading, with its amount, not in the scope.
    expect($body)->toContain('<h2>Consumables</h2>')->toContain('Cloud &lt;server&gt;')->toContain('2,341.06')
        ->and(substr_count($body, 'Cloud &lt;server&gt;'))->toBe(1)
        ->and($body)->toContain('Online &lt;shop&gt;')->not->toContain('{');

    // No consumables, no heading and no leftover placeholder.
    EstimateItem::query()->where('is_consumable', true)->delete();
    expect(($this->show)($id)->json('data.rendered_body'))->not->toContain('Consumables')->not->toContain('{');
});
