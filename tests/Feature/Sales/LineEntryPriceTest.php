<?php

use App\Domains\Accounts\Models\User;
use App\Domains\Money\Models\Currency;
use App\Domains\Sales\Application\DocumentItemService;
use App\Domains\Sales\Http\Resources\CustomerPortal\EstimateItemResource as PortalEstimateItemResource;
use App\Domains\Sales\Http\Resources\CustomerPortal\InvoiceItemResource as PortalInvoiceItemResource;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\EstimateItem;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\InvoiceItem;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->company = $user->companies()->first();
    $this->rupee = Currency::where('code', 'INR')->value('id');
    $this->withHeaders(['company' => $this->company->id]);
    Sanctum::actingAs($user, ['*']);
});

/** A line of 1,000.00 INR, stored as the 44.05 it comes to in the document's currency. */
function lineTypedInRupees(int $rupee): array
{
    return ['price' => 4405, 'quantity' => 1, 'entry_price' => 100000, 'entry_currency_id' => $rupee];
}

test('a line keeps the price as it was typed, and its currency', function (string $path, string $model, string $item) {
    $document = $model::factory()->raw([
        'items' => [$item::factory()->raw(lineTypedInRupees($this->rupee))],
        'taxes' => [],
    ]);

    $id = postJson("api/v1/{$path}", $document)->assertSuccessful()->json('data.id');

    getJson("api/v1/{$path}/{$id}")
        ->assertOk()
        ->assertJsonPath('data.items.0.price', 4405)
        ->assertJsonPath('data.items.0.entry_price', 100000)
        ->assertJsonPath('data.items.0.entry_currency_id', $this->rupee);
})->with([
    'estimate' => ['estimates', Estimate::class, EstimateItem::class],
    'invoice' => ['invoices', Invoice::class, InvoiceItem::class],
]);

test('a line cannot name a currency that does not exist', function () {
    $estimate = Estimate::factory()->raw([
        'items' => [EstimateItem::factory()->raw(lineTypedInRupees(999999))],
        'taxes' => [],
    ]);

    postJson('api/v1/estimates', $estimate)->assertJsonValidationErrors('items.0.entry_currency_id');
});

test('the typed price travels with a line when a document is copied', function () {
    $estimate = Estimate::factory()->create(['company_id' => $this->company->id]);
    EstimateItem::factory()->create([
        ...lineTypedInRupees($this->rupee), 'estimate_id' => $estimate->id, 'company_id' => $this->company->id,
    ]);

    expect(app(DocumentItemService::class)->itemsForCopy($estimate->fresh())[0])
        ->toMatchArray(lineTypedInRupees($this->rupee));
});

test('the customer portal does not show what was typed', function (string $resource, string $item) {
    $line = $item::factory()->create([...lineTypedInRupees($this->rupee), 'company_id' => $this->company->id]);

    expect((new $resource($line))->resolve())
        ->toHaveKey('price', 4405)
        ->not->toHaveKey('entry_price')
        ->not->toHaveKey('entry_currency_id');
})->with([
    'estimate' => [PortalEstimateItemResource::class, EstimateItem::class],
    'invoice' => [PortalInvoiceItemResource::class, InvoiceItem::class],
]);
