<?php

use App\Domains\Accounts\Application\CompanyService;
use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Projects\Models\Project;
use App\Domains\Projects\Models\TimeEntry;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\InvoiceItem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::find(1);
    $this->companyId = $this->user->companies()->first()->id;
    $this->otherCompanyId = Company::factory()->create()->id;
    $this->project = Project::factory()->create(['rate' => 9000]);
    $this->withHeaders(['company' => $this->companyId]);
    Sanctum::actingAs($this->user, ['*']);
});

function entryPayload(Project $project, array $overrides = []): array
{
    return array_merge([
        'project_id' => $project->id,
        'entry_date' => '2026-12-01',
        'minutes' => 90,
        'note' => 'Wireframes',
    ], $overrides);
}

test('logs time, stamping the user, the company and the project\'s rate', function () {
    $response = postJson('api/v1/time-entries', entryPayload($this->project))
        ->assertCreated()
        ->assertJsonPath('data.minutes', 90)
        ->assertJsonPath('data.hourly_rate', 9000)
        ->assertJsonPath('data.amount', 13500)
        ->assertJsonPath('data.billable', true)
        ->assertJsonPath('data.billed', false);

    $this->assertDatabaseHas('time_entries', [
        'id' => $response->json('data.id'),
        'company_id' => $this->companyId,
        'user_id' => $this->user->id,
    ]);
});

test('a fixed fee project logs time without a rate', function () {
    $project = Project::factory()->create(['billing_type' => Project::BILLING_FIXED, 'rate' => 500000]);

    postJson('api/v1/time-entries', entryPayload($project))
        ->assertCreated()
        ->assertJsonPath('data.hourly_rate', null)
        ->assertJsonPath('data.amount', null);
});

test('rejects bad entries', function (array $overrides, string $field) {
    postJson('api/v1/time-entries', entryPayload($this->project, $overrides))->assertJsonValidationErrors($field);
})->with([
    'no minutes' => [['minutes' => 0], 'minutes'],
    'more than a day' => [['minutes' => 1441], 'minutes'],
    'no date' => [['entry_date' => ''], 'entry_date'],
    'negative rate' => [['hourly_rate' => -1], 'hourly_rate'],
]);

test('refuses another company\'s project and a completed one', function () {
    $foreign = Project::factory()->create(['company_id' => $this->otherCompanyId]);
    $done = Project::factory()->create(['status' => Project::STATUS_COMPLETED]);

    postJson('api/v1/time-entries', entryPayload($foreign))->assertJsonValidationErrors('project_id');
    postJson('api/v1/time-entries', entryPayload($done))->assertJsonValidationErrors('project_id');
});

test('lists the company\'s entries with totals for the whole filtered set', function () {
    TimeEntry::factory()->create(['project_id' => $this->project->id, 'minutes' => 60]);
    TimeEntry::factory()->create(['project_id' => $this->project->id, 'minutes' => 30, 'billable' => false]);
    TimeEntry::factory()->create(['project_id' => $this->project->id, 'company_id' => $this->otherCompanyId, 'minutes' => 999]);

    getJson('api/v1/time-entries?limit=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.total_minutes', 90)
        ->assertJsonPath('meta.billable_minutes', 60);
});

test('filters by project, dates, billable and billed', function () {
    $other = Project::factory()->create();
    $inRange = TimeEntry::factory()->create(['project_id' => $this->project->id, 'entry_date' => '2026-11-10']);
    TimeEntry::factory()->create(['project_id' => $this->project->id, 'entry_date' => '2026-10-01']);
    TimeEntry::factory()->create(['project_id' => $other->id, 'entry_date' => '2026-11-10']);
    $nonBillable = TimeEntry::factory()->create(['project_id' => $this->project->id, 'billable' => false, 'entry_date' => '2026-11-11']);
    $invoice = Invoice::factory()->create(['project_id' => $this->project->id, 'customer_id' => $this->project->customer_id]);
    $billed = TimeEntry::factory()->create(['project_id' => $this->project->id, 'invoice_id' => $invoice->id, 'entry_date' => '2026-11-12']);

    $ids = fn (string $query) => collect(getJson("api/v1/time-entries?project_id={$this->project->id}&{$query}")->json('data'))->pluck('id')->sort()->values()->all();

    expect($ids('from_date=2026-11-01&to_date=2026-11-30'))->toBe([$inRange->id, $nonBillable->id, $billed->id])
        ->and($ids('billable=0'))->toBe([$nonBillable->id])
        ->and($ids('billed=1'))->toBe([$billed->id])
        ->and($ids('billed=0&from_date=2026-11-01'))->toBe([$inRange->id, $nonBillable->id]);
});

test('updates and deletes an unbilled entry', function () {
    $entry = TimeEntry::factory()->create(['project_id' => $this->project->id]);

    putJson("api/v1/time-entries/{$entry->id}", entryPayload($this->project, ['minutes' => 45]))
        ->assertOk()
        ->assertJsonPath('data.minutes', 45);

    postJson('api/v1/time-entries/delete', ['ids' => [$entry->id]])->assertOk();
    expect(TimeEntry::find($entry->id))->toBeNull();
});

test('a billed entry can be neither changed nor deleted, until its invoice is gone', function () {
    $invoice = Invoice::factory()->create(['project_id' => $this->project->id, 'customer_id' => $this->project->customer_id]);
    $entry = TimeEntry::factory()->create(['project_id' => $this->project->id, 'invoice_id' => $invoice->id]);

    putJson("api/v1/time-entries/{$entry->id}", entryPayload($this->project))->assertJsonValidationErrors('id');
    postJson('api/v1/time-entries/delete', ['ids' => [$entry->id]])->assertJsonValidationErrors('id');

    $invoice->delete();

    putJson("api/v1/time-entries/{$entry->id}", entryPayload($this->project, ['minutes' => 20]))->assertOk();
});

test('bulk delete skips another company\'s entry', function () {
    $foreign = TimeEntry::factory()->create(['company_id' => $this->otherCompanyId]);

    postJson('api/v1/time-entries/delete', ['ids' => [$foreign->id]])->assertOk();

    expect(TimeEntry::find($foreign->id))->not->toBeNull();
});

test('a project with logged time cannot be deleted', function () {
    TimeEntry::factory()->create(['project_id' => $this->project->id]);

    postJson('api/v1/projects/delete', ['ids' => [$this->project->id]])->assertJsonValidationErrors('ids');
});

test('the project summary counts logged and unbilled time', function () {
    $invoice = Invoice::factory()->create(['project_id' => $this->project->id, 'customer_id' => $this->project->customer_id]);
    TimeEntry::factory()->create(['project_id' => $this->project->id, 'minutes' => 120, 'hourly_rate' => 6000]);
    TimeEntry::factory()->create(['project_id' => $this->project->id, 'minutes' => 60, 'billable' => false]);
    TimeEntry::factory()->create(['project_id' => $this->project->id, 'minutes' => 30, 'invoice_id' => $invoice->id]);

    getJson("api/v1/projects/{$this->project->id}")
        ->assertJsonPath('meta.summary.logged_minutes', 210)
        ->assertJsonPath('meta.summary.unbilled_minutes', 120)
        ->assertJsonPath('meta.summary.unbilled_amount', 12000);
});

/** A valid invoice payload for the project's customer, billing the given entries. */
function invoiceBilling(Project $project, ?array $entryIds): array
{
    $payload = Invoice::factory()->raw([
        'customer_id' => $project->customer_id,
        'project_id' => $project->id,
        'taxes' => [],
        'items' => [InvoiceItem::factory()->raw(['taxes' => []])],
    ]);

    if ($entryIds !== null) {
        $payload['time_entry_ids'] = $entryIds;
    }

    return $payload;
}

test('an invoice bills the time it names, and shows it again on the invoice', function () {
    $a = TimeEntry::factory()->create(['project_id' => $this->project->id]);
    $b = TimeEntry::factory()->create(['project_id' => $this->project->id]);
    $left = TimeEntry::factory()->create(['project_id' => $this->project->id]);

    $id = postJson('api/v1/invoices', invoiceBilling($this->project, [$a->id, $b->id]))->assertOk()->json('data.id');

    expect($a->fresh()->invoice_id)->toBe($id)
        ->and($b->fresh()->invoice_id)->toBe($id)
        ->and($left->fresh()->invoice_id)->toBeNull();

    getJson("api/v1/invoices/{$id}")->assertJsonPath('data.time_entry_ids', [$a->id, $b->id]);
});

test('editing an invoice releases the time it no longer lists, and keeps an omitted list as it was', function () {
    $a = TimeEntry::factory()->create(['project_id' => $this->project->id]);
    $b = TimeEntry::factory()->create(['project_id' => $this->project->id]);
    $id = postJson('api/v1/invoices', invoiceBilling($this->project, [$a->id, $b->id]))->json('data.id');

    $update = invoiceBilling($this->project, [$a->id]);
    $update['invoice_number'] = Invoice::find($id)->invoice_number;
    putJson("api/v1/invoices/{$id}", $update)->assertOk();

    expect($a->fresh()->invoice_id)->toBe($id)
        ->and($b->fresh()->invoice_id)->toBeNull();

    $untouched = invoiceBilling($this->project, null);
    $untouched['invoice_number'] = Invoice::find($id)->invoice_number;
    putJson("api/v1/invoices/{$id}", $untouched)->assertOk();

    expect($a->fresh()->invoice_id)->toBe($id);
});

test('an invoice cannot bill time that is not billable, not its project\'s, or already billed', function () {
    $otherProject = Project::factory()->create(['customer_id' => $this->project->customer_id]);
    $nonBillable = TimeEntry::factory()->create(['project_id' => $this->project->id, 'billable' => false]);
    $elsewhere = TimeEntry::factory()->create(['project_id' => $otherProject->id]);
    $taken = TimeEntry::factory()->create(['project_id' => $this->project->id]);
    postJson('api/v1/invoices', invoiceBilling($this->project, [$taken->id]))->assertOk();

    foreach ([$nonBillable, $elsewhere, $taken] as $entry) {
        postJson('api/v1/invoices', invoiceBilling($this->project, [$entry->id]))
            ->assertJsonValidationErrors('time_entry_ids.0');
    }
});

test('time freed by a deleted invoice can be billed again', function () {
    $entry = TimeEntry::factory()->create(['project_id' => $this->project->id]);
    $first = postJson('api/v1/invoices', invoiceBilling($this->project, [$entry->id]))->json('data.id');

    Invoice::find($first)->delete();

    $again = invoiceBilling($this->project, [$entry->id]);
    $again['invoice_number'] = 'INV-AGAIN-1';

    postJson('api/v1/invoices', $again)->assertOk();
});

test('someone with the edit ability changes only their own time, and a manager of all time changes anyone\'s', function () {
    $member = User::factory()->create(['role' => 'user']);
    $member->companies()->attach($this->companyId);

    BouncerFacade::scope()->to($this->companyId);
    BouncerFacade::allow($member)->to('view-time-entry', TimeEntry::class);
    BouncerFacade::allow($member)->to('edit-time-entry', TimeEntry::class);
    BouncerFacade::allow($member)->to('delete-time-entry', TimeEntry::class);
    BouncerFacade::refresh();

    $mine = TimeEntry::factory()->create(['project_id' => $this->project->id, 'user_id' => $member->id]);
    $theirs = TimeEntry::factory()->create(['project_id' => $this->project->id, 'user_id' => $this->user->id]);

    Sanctum::actingAs($member, ['*']);

    expect(Gate::allows('update', $mine))->toBeTrue()
        ->and(Gate::allows('delete', $mine))->toBeTrue()
        ->and(Gate::allows('view', $theirs))->toBeTrue()
        ->and(Gate::allows('update', $theirs))->toBeFalse()
        ->and(Gate::allows('delete', $theirs))->toBeFalse();

    BouncerFacade::allow($member)->to('manage-all-time-entries', TimeEntry::class);
    BouncerFacade::refresh();

    expect(Gate::allows('update', $theirs))->toBeTrue();
});
