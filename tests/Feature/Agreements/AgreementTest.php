<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Agreements\Application\AgreementRenderer;
use App\Domains\Agreements\Application\AgreementService;
use App\Domains\Agreements\Application\AgreementTemplateInstaller;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Agreements\Models\AgreementTemplate;
use App\Domains\Contacts\Application\CustomerService;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Projects\Models\Project;
use App\Domains\Projects\Models\TimeEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::find(1);
    $this->companyId = $this->user->companies()->first()->id;
    $this->otherCompanyId = Company::factory()->create()->id;
    $this->customer = Customer::factory()->create();
    $this->withHeaders(['company' => $this->companyId]);
    Sanctum::actingAs($this->user, ['*']);
});

function agreementPayload(Customer $customer, array $overrides = []): array
{
    return array_merge([
        'title' => 'Website support',
        'customer_id' => $customer->id,
        'body' => '<p>Services for {CUSTOMER_NAME}.</p>',
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
    ], $overrides);
}

test('creates a draft with the next number and a public hash', function () {
    $first = postJson('api/v1/agreements', agreementPayload($this->customer))
        ->assertCreated()
        ->assertJsonPath('data.status', 'DRAFT')
        ->assertJsonPath('data.agreement_number', 'SA-0001');

    postJson('api/v1/agreements', agreementPayload($this->customer))->assertJsonPath('data.agreement_number', 'SA-0002');

    expect($first->json('data.unique_hash'))->not->toBeEmpty();
    $this->assertDatabaseHas('agreements', ['company_id' => $this->companyId, 'creator_id' => $this->user->id]);
});

test('numbers run separately in each company', function () {
    Agreement::factory()->create(['company_id' => $this->otherCompanyId, 'sequence_number' => 41, 'agreement_number' => 'SA-0041']);

    postJson('api/v1/agreements', agreementPayload($this->customer))->assertJsonPath('data.agreement_number', 'SA-0001');
});

test('the text starts from a template when none is given', function () {
    $template = AgreementTemplate::factory()->create(['body' => '<p>From the template for {CUSTOMER_NAME}</p>']);

    $payload = agreementPayload($this->customer, ['template_id' => $template->id]);
    unset($payload['body']);

    $id = postJson('api/v1/agreements', $payload)->assertCreated()->json('data.id');

    expect(Agreement::find($id)->body)->toBe('<p>From the template for {CUSTOMER_NAME}</p>');
});

test('rejects bad input', function (array $overrides, string $field) {
    postJson('api/v1/agreements', agreementPayload($this->customer, $overrides))->assertJsonValidationErrors($field);
})->with([
    'no title' => [['title' => ''], 'title'],
    'no start' => [['start_date' => ''], 'start_date'],
    'ends before it starts' => [['end_date' => '2025-12-31'], 'end_date'],
    'negative value' => [['value' => -5], 'value'],
    'no text and no template' => [['body' => ''], 'body'],
]);

test('refuses another company\'s customer or template, and another customer\'s project', function () {
    $foreign = Customer::factory()->create(['company_id' => $this->otherCompanyId]);
    $foreignTemplate = AgreementTemplate::factory()->create(['company_id' => $this->otherCompanyId]);
    $project = Project::factory()->create();

    postJson('api/v1/agreements', agreementPayload($foreign))->assertJsonValidationErrors('customer_id');
    postJson('api/v1/agreements', agreementPayload($this->customer, ['template_id' => $foreignTemplate->id]))->assertJsonValidationErrors('template_id');
    postJson('api/v1/agreements', agreementPayload($this->customer, ['project_id' => $project->id]))->assertJsonValidationErrors('project_id');
    postJson('api/v1/agreements', agreementPayload($project->customer, ['project_id' => $project->id]))->assertCreated();
});

test('a valued agreement takes the customer\'s currency unless one is given', function () {
    postJson('api/v1/agreements', agreementPayload($this->customer, ['value' => 250000]))
        ->assertJsonPath('data.currency_id', $this->customer->currency_id);
});

test('the shown text fills the placeholders and escapes what was typed into them', function () {
    $customer = Customer::factory()->create(['name' => 'Acme <script>alert(1)</script> & Co']);
    $agreement = Agreement::factory()->create([
        'customer_id' => $customer->id,
        'title' => 'Retainer',
        'body' => '<p>{AGREEMENT_NUMBER} for {CUSTOMER_NAME} from {START_DATE}</p>',
        'start_date' => '2026-03-05',
        'agreement_number' => 'SA-0007',
    ]);

    $text = app(AgreementRenderer::class)->render($agreement);

    expect($text)->toContain('SA-0007')
        ->and($text)->toContain('Acme')
        ->and($text)->not->toContain('<script>')
        ->and($text)->not->toContain('{CUSTOMER_NAME}');

    getJson("api/v1/agreements/{$agreement->id}")
        ->assertOk()
        ->assertJsonPath('data.body', $agreement->body)
        ->assertJsonMissingPath('data.signed_body');
});

test('the list leaves the text out and offers the placeholders', function () {
    Agreement::factory()->create(['customer_id' => $this->customer->id]);

    $response = getJson('api/v1/agreements')->assertOk();

    expect($response->json('data.0'))->not->toHaveKey('body')
        ->and($response->json('meta.placeholders'))->toContain('{CUSTOMER_NAME}');
});

test('lists only the company\'s agreements and filters them', function () {
    $mine = Agreement::factory()->create(['customer_id' => $this->customer->id, 'title' => 'Hosting plan']);
    Agreement::factory()->create(['customer_id' => $this->customer->id, 'status' => Agreement::STATUS_SIGNED]);
    Agreement::factory()->create(['company_id' => $this->otherCompanyId, 'title' => 'Hosting elsewhere']);

    $ids = fn (string $query) => collect(getJson("api/v1/agreements?{$query}")->json('data'))->pluck('id')->all();

    expect($ids('search=Hosting'))->toBe([$mine->id])
        ->and($ids('status=SIGNED'))->toHaveCount(1)
        ->and($ids(''))->toHaveCount(2);
});

test('a draft can be edited, anything sent cannot', function () {
    $agreement = Agreement::factory()->create(['customer_id' => $this->customer->id]);

    putJson("api/v1/agreements/{$agreement->id}", agreementPayload($this->customer, ['title' => 'Renamed']))
        ->assertOk()
        ->assertJsonPath('data.title', 'Renamed');

    $agreement->update(['status' => Agreement::STATUS_SENT]);

    putJson("api/v1/agreements/{$agreement->id}", agreementPayload($this->customer, ['title' => 'Too late']))
        ->assertJsonValidationErrors('id');
    expect($agreement->fresh()->title)->toBe('Renamed');
});

test('an update that leaves the text out keeps it', function () {
    $agreement = Agreement::factory()->create(['customer_id' => $this->customer->id, 'body' => '<p>Keep me</p>']);
    $payload = agreementPayload($this->customer);
    unset($payload['body']);

    putJson("api/v1/agreements/{$agreement->id}", $payload)->assertOk();

    expect($agreement->fresh()->body)->toBe('<p>Keep me</p>');
});

test('only drafts can be deleted', function () {
    $draft = Agreement::factory()->create(['customer_id' => $this->customer->id]);
    $sent = Agreement::factory()->create(['customer_id' => $this->customer->id, 'status' => Agreement::STATUS_SENT]);
    $foreign = Agreement::factory()->create(['company_id' => $this->otherCompanyId]);

    postJson('api/v1/agreements/delete', ['ids' => [$sent->id]])->assertJsonValidationErrors('ids');
    expect(Agreement::find($sent->id))->not->toBeNull();

    postJson('api/v1/agreements/delete', ['ids' => [$draft->id, $foreign->id]])->assertOk();
    expect(Agreement::find($draft->id))->toBeNull()
        ->and(Agreement::find($foreign->id))->not->toBeNull();
});

test('walks from draft to signed and keeps the text that was signed', function () {
    $service = app(AgreementService::class);
    $agreement = Agreement::factory()->create([
        'customer_id' => $this->customer->id,
        'body' => '<p>Services for {CUSTOMER_NAME}.</p>',
    ]);

    $service->markSent($agreement);
    expect($agreement->fresh()->status)->toBe(Agreement::STATUS_SENT);

    $service->markViewed($agreement->fresh());
    expect($agreement->fresh()->status)->toBe(Agreement::STATUS_VIEWED);

    $service->markSigned($agreement->fresh(), 'Jane Doe', '203.0.113.9');
    $signed = $agreement->fresh();

    expect($signed->status)->toBe(Agreement::STATUS_SIGNED)
        ->and($signed->signed_name)->toBe('Jane Doe')
        ->and($signed->signed_ip)->toBe('203.0.113.9')
        ->and($signed->signed_at)->not->toBeNull()
        ->and($signed->signed_body)->toContain($this->customer->name);

    // Changing the customer or the template text afterwards changes nothing that was signed.
    $this->customer->update(['name' => 'Renamed Customer']);
    $signed->update(['body' => '<p>Different words</p>']);

    $shown = getJson("api/v1/agreements/{$signed->id}")->json('data.rendered_body');
    expect($shown)->toContain($signed->signed_body)->not->toContain('Renamed Customer')->not->toContain('Different words');
});

test('the steps only run from the right status', function () {
    $service = app(AgreementService::class);
    $draft = Agreement::factory()->create(['customer_id' => $this->customer->id]);

    expect(fn () => $service->markSigned($draft, 'X', null))->toThrow(ValidationException::class)
        ->and(fn () => $service->markDeclined($draft))->toThrow(ValidationException::class)
        ->and(fn () => $service->terminate($draft))->toThrow(ValidationException::class);

    $service->markSent($draft);
    expect(fn () => $service->markSent($draft->fresh()))->toThrow(ValidationException::class);

    $service->markDeclined($draft->fresh());
    expect($draft->fresh()->status)->toBe(Agreement::STATUS_DECLINED)
        ->and($draft->fresh()->declined_at)->not->toBeNull()
        ->and(fn () => $service->markSigned($draft->fresh(), 'X', null))->toThrow(ValidationException::class);
});

test('viewing does nothing once the customer has answered', function () {
    $service = app(AgreementService::class);
    $agreement = Agreement::factory()->create(['customer_id' => $this->customer->id, 'status' => Agreement::STATUS_SIGNED]);

    $service->markViewed($agreement);

    expect($agreement->fresh()->status)->toBe(Agreement::STATUS_SIGNED);
});

test('a sent or signed agreement can be terminated, a draft cannot', function () {
    $signed = Agreement::factory()->create(['customer_id' => $this->customer->id, 'status' => Agreement::STATUS_SIGNED]);
    $draft = Agreement::factory()->create(['customer_id' => $this->customer->id]);

    postJson("api/v1/agreements/{$signed->id}/terminate")->assertOk()->assertJsonPath('data.status', 'TERMINATED');
    expect($signed->fresh()->terminated_at)->not->toBeNull();

    postJson("api/v1/agreements/{$draft->id}/terminate")->assertJsonValidationErrors('id');
});

test('the sweep expires agreements past their end date, and leaves drafts and open-ended ones', function () {
    $lapsed = Agreement::factory()->create(['customer_id' => $this->customer->id, 'status' => Agreement::STATUS_SIGNED, 'end_date' => '2026-06-30']);
    $today = Agreement::factory()->create(['customer_id' => $this->customer->id, 'status' => Agreement::STATUS_SENT, 'end_date' => '2026-07-01']);
    $draft = Agreement::factory()->create(['customer_id' => $this->customer->id, 'end_date' => '2026-01-31']);
    $open = Agreement::factory()->create(['customer_id' => $this->customer->id, 'status' => Agreement::STATUS_SIGNED, 'end_date' => null]);

    expect(app(AgreementService::class)->expireLapsed(Carbon::parse('2026-07-01')))->toBe(1);

    expect($lapsed->fresh()->status)->toBe(Agreement::STATUS_EXPIRED)
        ->and($today->fresh()->status)->toBe(Agreement::STATUS_SENT)
        ->and($draft->fresh()->status)->toBe(Agreement::STATUS_DRAFT)
        ->and($open->fresh()->status)->toBe(Agreement::STATUS_SIGNED);

    $this->artisan('check:agreements:status')->assertSuccessful();
});

test('templates can be created, listed, changed and deleted, and are company-scoped', function () {
    $id = postJson('api/v1/agreement-templates', ['name' => 'Retainer', 'body' => '<p>Terms</p><script>x()</script>'])
        ->assertCreated()
        ->json('data.id');

    expect(AgreementTemplate::find($id)->body)->not->toContain('<script>');

    AgreementTemplate::factory()->create(['company_id' => $this->otherCompanyId, 'name' => 'Not mine']);

    expect(collect(getJson('api/v1/agreement-templates')->json('data'))->pluck('name')->all())->toBe(['Retainer']);

    putJson("api/v1/agreement-templates/{$id}", ['name' => 'Retainer v2', 'body' => '<p>New</p>'])->assertOk();
    expect(AgreementTemplate::find($id)->name)->toBe('Retainer v2');

    $this->deleteJson("api/v1/agreement-templates/{$id}")->assertOk();
    expect(AgreementTemplate::find($id))->toBeNull();

    postJson('api/v1/agreement-templates', ['name' => '', 'body' => ''])->assertJsonValidationErrors(['name', 'body']);
});

test('deleting a customer removes their agreements, projects and logged time', function () {
    $project = Project::factory()->create(['customer_id' => $this->customer->id]);
    $entry = TimeEntry::factory()->create(['project_id' => $project->id]);
    $agreement = Agreement::factory()->create(['customer_id' => $this->customer->id, 'status' => Agreement::STATUS_SIGNED]);
    $keep = Agreement::factory()->create();

    app(CustomerService::class)->delete([$this->customer->id]);

    expect(Agreement::find($agreement->id))->toBeNull()
        ->and(Project::withTrashed()->find($project->id))->toBeNull()
        ->and(TimeEntry::find($entry->id))->toBeNull()
        ->and(Agreement::find($keep->id))->not->toBeNull();
});

test('someone who may view agreements but not edit them cannot write', function () {
    $member = User::factory()->create(['role' => 'user']);
    $member->companies()->attach($this->companyId);

    BouncerFacade::scope()->to($this->companyId);
    BouncerFacade::allow($member)->to('view-agreement', Agreement::class);
    BouncerFacade::refresh();

    $agreement = Agreement::factory()->create(['customer_id' => $this->customer->id]);
    Sanctum::actingAs($member, ['*']);

    expect(Gate::allows('view', $agreement))->toBeTrue()
        ->and(Gate::allows('update', $agreement))->toBeFalse()
        ->and(Gate::allows('delete', $agreement))->toBeFalse()
        ->and(Gate::allows('create', Agreement::class))->toBeFalse()
        ->and(Gate::allows('create', AgreementTemplate::class))->toBeFalse();

    getJson('api/v1/agreements')->assertOk();
    postJson('api/v1/agreements', agreementPayload($this->customer))->assertForbidden();
    postJson('api/v1/agreement-templates', ['name' => 'X', 'body' => 'Y'])->assertForbidden();
});

test('the starter template installs once per company and survives the sanitizer with its placeholders', function () {
    $this->artisan('agreements:install-templates', ['--company' => $this->companyId])->assertSuccessful();
    $this->artisan('agreements:install-templates', ['--company' => $this->companyId])->assertSuccessful();

    $templates = AgreementTemplate::where('company_id', $this->companyId)->where('name', 'Full Work Template')->get();

    expect($templates)->toHaveCount(1)
        ->and(AgreementTemplate::where('company_id', $this->otherCompanyId)->count())->toBe(0);

    $body = $templates->first()->body;

    expect($body)->toContain('<h2>Payment Schedule</h2>')
        ->and($body)->toContain('<blockquote>')->toContain('<table>')->toContain('<th>')
        ->and($body)->toContain('{COMPANY_NAME}')->toContain('{CUSTOMER_NAME}')->toContain('{AGREEMENT_VALUE}');

    // An agreement written from it fills the placeholders in.
    $agreement = postJson('api/v1/agreements', [
        'title' => 'Grocery app design', 'customer_id' => $this->customer->id,
        'template_id' => $templates->first()->id, 'start_date' => '2026-01-01',
    ])->assertCreated();

    expect(getJson('api/v1/agreements/'.$agreement->json('data.id'))->json('data.rendered_body'))
        ->toContain($this->customer->name)->not->toContain('{CUSTOMER_NAME}');
});

test('editing a company\'s copy does not change what is installed for others, and a rename keeps both', function () {
    $this->artisan('agreements:install-templates', ['--company' => $this->companyId])->assertSuccessful();
    AgreementTemplate::where('company_id', $this->companyId)->where('name', 'Full Work Template')->update(['name' => 'My own wording']);

    $this->artisan('agreements:install-templates', ['--company' => $this->companyId])->assertSuccessful();

    expect(AgreementTemplate::where('company_id', $this->companyId)->pluck('name')->sort()->values()->all())
        ->toBe(collect(array_keys(AgreementTemplateInstaller::STARTERS))->push('My own wording')->sort()->values()->all());
});

test('a copy installed under the old name is renamed, not duplicated', function () {
    AgreementTemplate::factory()->create(['company_id' => $this->companyId, 'name' => 'Design services agreement', 'body' => '<p>Edited</p>']);

    $this->artisan('agreements:install-templates', ['--company' => $this->companyId])->assertSuccessful();

    $named = AgreementTemplate::where('company_id', $this->companyId)->where('name', 'Full Work Template')->get();

    expect($named)->toHaveCount(1)
        ->and($named->first()->body)->toBe('<p>Edited</p>')
        ->and(AgreementTemplate::where('name', 'Design services agreement')->count())->toBe(0);
});

test('the starter templates can be added from the app, once, and only by someone who may create agreements', function () {
    postJson('api/v1/agreement-templates/install-starters')->assertOk()->assertJson(['success' => true, 'added' => count(AgreementTemplateInstaller::STARTERS)]);
    postJson('api/v1/agreement-templates/install-starters')->assertOk()->assertJson(['added' => 0]);

    expect(AgreementTemplate::where('company_id', $this->companyId)->where('name', 'Full Work Template')->count())->toBe(1);

    $member = User::factory()->create(['role' => 'user']);
    $member->companies()->attach($this->companyId);
    Sanctum::actingAs($member, ['*']);

    postJson('api/v1/agreement-templates/install-starters')->assertForbidden();
});

test('every starter template is sound: sanitized text keeps its structure, uses only known placeholders and fills them in', function (string $name) {
    $this->artisan('agreements:install-templates', ['--company' => $this->companyId])->assertSuccessful();

    $template = AgreementTemplate::where('company_id', $this->companyId)->where('name', $name)->firstOrFail();

    expect($template->body)->toContain('<blockquote>')->toContain('<table>')->toContain('<th>')->toContain('<h2>Copyright')
        ->toContain('{COMPANY_NAME}')->toContain('{CUSTOMER_NAME}')->toContain('{AGREEMENT_VALUE}')
        ->not->toContain('Cost');

    // Only placeholders the renderer fills in, so nothing is left unfilled on a customer's page.
    preg_match_all('/\{([A-Z_]+)\}/', $template->body, $found);
    expect(array_diff(array_unique($found[1]), [
        'AGREEMENT_NUMBER', 'AGREEMENT_TITLE', 'START_DATE', 'END_DATE', 'AGREEMENT_VALUE',
        'CUSTOMER_NAME', 'CUSTOMER_COMPANY', 'CUSTOMER_EMAIL', 'COMPANY_NAME', 'PROJECT_NAME',
        'ESTIMATE_NUMBER', 'ESTIMATE_ITEMS', 'MILESTONES', 'RATES', 'CONSUMABLES', 'DURATION', 'COMPLETION_DATE',
    ]))->toBe([]);

    $id = postJson('api/v1/agreements', [
        'title' => 'Test', 'customer_id' => $this->customer->id, 'template_id' => $template->id, 'start_date' => '2026-01-01',
    ])->assertCreated()->json('data.id');

    expect(getJson("api/v1/agreements/{$id}")->json('data.rendered_body'))->not->toMatch('/\{[A-Z_]+\}/')->toContain($this->customer->name);
})->with(fn () => array_keys(AgreementTemplateInstaller::STARTERS));

test('a content collaboration names only what is given in return for the content', function (string $name, bool $products, bool $payment) {
    $this->artisan('agreements:install-templates', ['--company' => $this->companyId])->assertSuccessful();

    $body = AgreementTemplate::where('company_id', $this->companyId)->where('name', $name)->firstOrFail()->body;

    expect(str_contains($body, 'What Each Party Provides'))->toBe($products)
        ->and(str_contains($body, 'Products &amp; Services:'))->toBe($products)
        ->and(str_contains($body, 'Payment Schedule'))->toBe($payment)
        ->and(str_contains($body, 'advance payment'))->toBe($payment)
        ->and(str_contains($body, 'No Payment:'))->toBe(! $payment);
})->with([
    'barter' => ['Content Collaboration (Barter)', true, false],
    'paid' => ['Content Collaboration (Paid)', false, true],
    'both' => ['Content Collaboration (Barter + Payment)', true, true],
]);
