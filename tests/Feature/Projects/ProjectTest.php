<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Projects\Models\Project;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\InvoiceItem;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::find(1);
    $this->companyId = $this->user->companies()->first()->id;
    $this->otherCompanyId = Company::factory()->create()->id;
    $this->withHeaders(['company' => $this->companyId]);
    Sanctum::actingAs($this->user, ['*']);
});

function projectPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Website redesign',
        'customer_id' => Customer::factory()->create()->id,
        'billing_type' => Project::BILLING_HOURLY,
        'rate' => 7500,
    ], $overrides);
}

test('lists only the active company\'s projects', function () {
    $mine = Project::factory()->create();
    Project::factory()->create(['company_id' => $this->otherCompanyId]);

    $ids = collect(getJson('api/v1/projects?page=1')->assertOk()->json('data'))->pluck('id');

    expect($ids)->toContain($mine->id)->toHaveCount(1);
});

test('filters the list by customer, status and billing type', function () {
    $a = Project::factory()->create(['billing_type' => Project::BILLING_FIXED]);
    $b = Project::factory()->create(['status' => Project::STATUS_COMPLETED]);

    expect(collect(getJson("api/v1/projects?customer_id={$a->customer_id}")->json('data'))->pluck('id')->all())->toBe([$a->id])
        ->and(collect(getJson('api/v1/projects?status=completed')->json('data'))->pluck('id')->all())->toBe([$b->id])
        ->and(collect(getJson('api/v1/projects?billing_type=fixed')->json('data'))->pluck('id')->all())->toBe([$a->id]);
});

test('creates a project for each billing type', function (string $type) {
    $response = postJson('api/v1/projects', projectPayload(['billing_type' => $type]));

    $response->assertOk()->assertJsonPath('data.billing_type', $type);
    $this->assertDatabaseHas('projects', [
        'billing_type' => $type,
        'company_id' => $this->companyId,
        'creator_id' => $this->user->id,
        'status' => 'active',
    ]);
})->with(Project::BILLING_TYPES);

test('a new project takes the customer\'s currency unless one is given', function () {
    $customer = Customer::factory()->create();

    postJson('api/v1/projects', projectPayload(['customer_id' => $customer->id]))
        ->assertOk()
        ->assertJsonPath('data.currency_id', $customer->currency_id);
});

test('refuses another company\'s customer and unit, and bad values', function () {
    $foreign = Customer::factory()->create(['company_id' => $this->otherCompanyId]);

    postJson('api/v1/projects', projectPayload(['customer_id' => $foreign->id]))
        ->assertJsonValidationErrors('customer_id');
    postJson('api/v1/projects', projectPayload(['billing_type' => 'weekly']))
        ->assertJsonValidationErrors('billing_type');
    postJson('api/v1/projects', projectPayload(['rate' => -1]))
        ->assertJsonValidationErrors('rate');
    postJson('api/v1/projects', projectPayload(['start_date' => '2026-05-02', 'end_date' => '2026-05-01']))
        ->assertJsonValidationErrors('end_date');
});

test('updates a project and can complete it', function () {
    $project = Project::factory()->create();

    putJson("api/v1/projects/{$project->id}", projectPayload([
        'customer_id' => $project->customer_id,
        'name' => 'Renamed',
        'status' => Project::STATUS_COMPLETED,
    ]))->assertOk()->assertJsonPath('data.status', 'completed');

    expect($project->fresh()->name)->toBe('Renamed');
});

test('a project with invoices keeps its customer', function () {
    $project = Project::factory()->create();
    Invoice::factory()->create(['project_id' => $project->id, 'customer_id' => $project->customer_id]);

    putJson("api/v1/projects/{$project->id}", projectPayload(['customer_id' => Customer::factory()->create()->id]))
        ->assertJsonValidationErrors('customer_id');
});

test('shows a project with its billing summary', function () {
    $project = Project::factory()->create(['budget_amount' => 100000]);
    Invoice::factory()->create([
        'project_id' => $project->id, 'customer_id' => $project->customer_id,
        'status' => Invoice::STATUS_SENT, 'base_total' => 30000, 'base_due_amount' => 10000,
    ]);
    Invoice::factory()->create([
        'project_id' => $project->id, 'customer_id' => $project->customer_id,
        'status' => Invoice::STATUS_DRAFT, 'base_total' => 99999, 'base_due_amount' => 99999,
    ]);

    getJson("api/v1/projects/{$project->id}")
        ->assertOk()
        ->assertJsonPath('meta.summary', [
            'invoice_count' => 1,
            'billed' => 30000,
            'paid' => 20000,
            'due' => 10000,
            'budget_remaining' => 70000,
            'logged_minutes' => 0,
            'unbilled_minutes' => 0,
            'unbilled_amount' => 0,
        ]);
});

test('keeps what a budget was worked out from', function () {
    $inputs = [
        'budget_amount' => 14800000,
        'budget_hourly_rate' => 150000,
        'budget_costs' => 1000000,
        'budget_buffer_percent' => 15,
        'budget_periods' => 3,
        'budget_exchange_rate' => 83.25,
    ];

    $id = postJson('api/v1/projects', projectPayload([...$inputs, 'milestones' => [
        ['name' => 'Design', 'duration_days' => 7, 'estimated_hours' => 30.5],
        ['name' => 'Build', 'duration_days' => 14, 'estimated_hours' => 49.5],
        ['name' => 'Launch', 'duration_days' => 1],
    ]]))->assertOk()->json('data.id');

    $data = getJson("api/v1/projects/{$id}")->assertOk()->json('data');

    expect($data)->toMatchArray($inputs)
        ->and($data['estimated_hours'])->toEqual(80)
        ->and($data['milestones'][0]['estimated_hours'])->toEqual(30.5)
        ->and($data['milestones'][2]['estimated_hours'])->toBeNull();
});

test('naming an estimate on a project leaves the rest of it alone', function () {
    $payload = projectPayload(['budget_amount' => 5000, 'budget_costs' => 700, 'milestones' => [
        ['name' => 'Design', 'duration_days' => 7, 'estimated_hours' => 30],
    ]]);
    $id = postJson('api/v1/projects', $payload)->assertOk()->json('data.id');
    $estimate = Estimate::factory()->create(['customer_id' => $payload['customer_id'], 'company_id' => $this->companyId]);

    putJson("api/v1/projects/{$id}", [
        'name' => $payload['name'],
        'customer_id' => $payload['customer_id'],
        'billing_type' => $payload['billing_type'],
        'estimate_id' => $estimate->id,
    ])->assertOk()
        ->assertJsonPath('data.estimate_id', $estimate->id)
        ->assertJsonPath('data.rate', 7500)
        ->assertJsonPath('data.budget_amount', 5000)
        ->assertJsonPath('data.budget_costs', 700)
        ->assertJsonPath('data.milestones.0.name', 'Design');
});

test('a project without stages has hours of its own, or none', function () {
    postJson('api/v1/projects', projectPayload(['budget_hours' => 12.5]))
        ->assertOk()->assertJsonPath('data.estimated_hours', 12.5);
    postJson('api/v1/projects', projectPayload())
        ->assertOk()->assertJsonPath('data.estimated_hours', null);
});

test('refuses impossible budget figures', function (string $field, mixed $value) {
    postJson('api/v1/projects', projectPayload([$field => $value]))->assertJsonValidationErrors($field);
})->with([
    ['budget_hours', -1],
    ['budget_costs', -1],
    ['budget_buffer_percent', 501],
    ['budget_periods', 0],
    ['budget_exchange_rate', 0],
]);

test('deletes unbilled projects and refuses billed ones', function () {
    $free = Project::factory()->create();
    $billed = Project::factory()->create();
    Invoice::factory()->create(['project_id' => $billed->id, 'customer_id' => $billed->customer_id]);

    postJson('api/v1/projects/delete', ['ids' => [$billed->id]])->assertJsonValidationErrors('ids');
    expect(Project::find($billed->id))->not->toBeNull();

    postJson('api/v1/projects/delete', ['ids' => [$free->id]])->assertOk();
    expect(Project::find($free->id))->toBeNull();
});

test('bulk delete skips another company\'s project', function () {
    $foreign = Project::factory()->create(['company_id' => $this->otherCompanyId]);

    postJson('api/v1/projects/delete', ['ids' => [$foreign->id]])->assertOk();

    expect(Project::find($foreign->id))->not->toBeNull();
});

/** A valid invoice payload for the customer, optionally naming a project. */
function invoiceFor(Customer $customer, ?int $projectId): array
{
    return Invoice::factory()->raw([
        'customer_id' => $customer->id,
        'project_id' => $projectId,
        'taxes' => [],
        'items' => [InvoiceItem::factory()->raw(['taxes' => []])],
    ]);
}

test('an invoice can bill a project of its customer', function () {
    $project = Project::factory()->create();

    $id = postJson('api/v1/invoices', invoiceFor($project->customer, $project->id))
        ->assertOk()
        ->assertJsonPath('data.project_id', $project->id)
        ->json('data.id');

    expect(Invoice::find($id)->project->is($project))->toBeTrue();
});

test('an invoice cannot name another customer\'s or another company\'s project', function () {
    $project = Project::factory()->create();
    $foreign = Project::factory()->create(['company_id' => $this->otherCompanyId]);
    $customer = Customer::factory()->create();

    postJson('api/v1/invoices', invoiceFor($customer, $project->id))->assertJsonValidationErrors('project_id');
    postJson('api/v1/invoices', invoiceFor($customer, $foreign->id))->assertJsonValidationErrors('project_id');
});

test('an invoice without a project is still valid', function () {
    postJson('api/v1/invoices', invoiceFor(Customer::factory()->create(), null))->assertOk();
});

test('the invoice list can be filtered by project', function () {
    $project = Project::factory()->create();
    $billed = Invoice::factory()->create(['project_id' => $project->id, 'customer_id' => $project->customer_id]);
    Invoice::factory()->create();

    $ids = collect(getJson("api/v1/invoices?project_id={$project->id}")->assertOk()->json('data'))->pluck('id');

    expect($ids->all())->toBe([$billed->id]);
});
