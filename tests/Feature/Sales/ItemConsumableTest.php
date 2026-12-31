<?php

use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Projects\Models\Project;
use App\Domains\Sales\Application\DocumentItemService;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\EstimateItem;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->company = $user->companies()->first();
    $this->withHeaders(['company' => $this->company->id]);
    Sanctum::actingAs($user, ['*']);
});

test('a project splits its estimate into consumables and the rest', function () {
    $customer = Customer::factory()->create(['company_id' => $this->company->id]);
    $estimate = Estimate::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'total' => 700000,
    ]);
    EstimateItem::factory()->create(['estimate_id' => $estimate->id, 'company_id' => $this->company->id, 'total' => 500000]);
    EstimateItem::factory()->create(['estimate_id' => $estimate->id, 'company_id' => $this->company->id, 'total' => 150000, 'is_consumable' => true]);
    EstimateItem::factory()->create(['estimate_id' => $estimate->id, 'company_id' => $this->company->id, 'total' => 50000, 'is_consumable' => true]);

    $project = Project::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'estimate_id' => $estimate->id,
    ]);

    getJson("api/v1/projects/{$project->id}")
        ->assertOk()
        ->assertJsonPath('data.estimate.total', 700000)
        ->assertJsonPath('data.estimate.consumables_total', 200000);
});

test('the consumable flag travels with a line when a document is copied', function () {
    $estimate = Estimate::factory()->create(['company_id' => $this->company->id]);
    EstimateItem::factory()->create([
        'estimate_id' => $estimate->id,
        'company_id' => $this->company->id,
        'is_consumable' => true,
    ]);

    $copy = app(DocumentItemService::class)->itemsForCopy($estimate->fresh());

    expect((bool) $copy[0]['is_consumable'])->toBeTrue();
});
