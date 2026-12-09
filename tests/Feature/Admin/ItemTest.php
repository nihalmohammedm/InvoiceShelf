<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Catalog\Http\Controllers\ItemsController;
use App\Domains\Catalog\Http\Requests\ItemsRequest;
use App\Domains\Catalog\Models\Item;
use App\Domains\Money\Models\Currency;
use App\Domains\Taxation\Models\Tax;
use App\Domains\Taxation\Models\TaxType;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->withHeaders([
        'company' => $user->companies()->first()->id,
    ]);
    Sanctum::actingAs(
        $user,
        ['*']
    );
});

test('get items', function () {
    $response = getJson('api/v1/items?page=1');

    $response->assertOk();
});

test('item metadata only exposes sales tax types', function () {
    $companyId = User::find(1)->companies()->first()->id;
    $salesTaxType = TaxType::factory()->create([
        'company_id' => $companyId,
        'transaction_type' => TaxType::TRANSACTION_TYPE_SALES,
    ]);
    $purchaseTaxType = TaxType::factory()->create([
        'company_id' => $companyId,
        'transaction_type' => TaxType::TRANSACTION_TYPE_PURCHASES,
    ]);

    $taxTypeIds = collect(
        getJson('api/v1/items?page=1')
            ->assertOk()
            ->json('meta.tax_types')
    )->pluck('id');

    expect($taxTypeIds)
        ->toContain($salesTaxType->id)
        ->not->toContain($purchaseTaxType->id);
});

test('create item', function () {
    $item = Item::factory()->raw([
        'taxes' => [
            Tax::factory()->raw(),
            Tax::factory()->raw(),
        ],
    ]);

    $response = postJson('api/v1/items', $item);

    $this->assertDatabaseHas('items', [
        'name' => $item['name'],
        'description' => $item['description'],
        'price' => $item['price'],
        'company_id' => $item['company_id'],
    ]);

    $this->assertDatabaseHas('taxes', [
        'item_id' => $response->getData()->data->id,
    ]);

    $response->assertOk();
});

test('store validates using a form request', function () {
    $this->assertActionUsesFormRequest(
        ItemsController::class,
        'store',
        ItemsRequest::class
    );
});

test('get item', function () {
    $item = Item::factory()->create();

    $response = getJson("api/v1/items/{$item->id}");

    $response->assertOk();

    $this->assertDatabaseHas('items', [
        'name' => $item['name'],
        'description' => $item['description'],
        'price' => $item['price'],
        'company_id' => $item['company_id'],
    ]);
});

test('update item', function () {
    $item = Item::factory()->create();

    $update_item = Item::factory()->raw([
        'taxes' => [
            Tax::factory()->raw(),
        ],
    ]);

    $response = putJson('api/v1/items/'.$item->id, $update_item);

    $response->assertOk();

    $this->assertDatabaseHas('items', [
        'name' => $update_item['name'],
        'description' => $update_item['description'],
        'price' => $update_item['price'],
        'company_id' => $update_item['company_id'],
    ]);

    $this->assertDatabaseHas('taxes', [
        'item_id' => $item->id,
    ]);
});

test('update validates using a form request', function () {
    $this->assertActionUsesFormRequest(
        ItemsController::class,
        'update',
        ItemsRequest::class
    );
});

test('delete multiple items', function () {
    $items = Item::factory()->count(5)->create();

    $data = [
        'ids' => $items->pluck('id'),
    ];

    postJson('/api/v1/items/delete', $data)->assertOk();

    foreach ($items as $item) {
        $this->assertModelMissing($item);
    }
});

test('search items', function () {
    $filters = [
        'page' => 1,
        'limit' => 15,
        'search' => 'doe',
        'price' => 6,
        'unit' => 'kg',
    ];

    $queryString = http_build_query($filters, '', '&');

    $response = getJson('api/v1/items?'.$queryString);

    $response->assertOk();
});

test('create item with fixed amount tax', function () {
    $item = Item::factory()->raw([
        'taxes' => [
            Tax::factory()->raw([
                'calculation_type' => 'fixed',
                'fixed_amount' => 5000,
            ]),
        ],
    ]);

    $response = postJson('api/v1/items', $item);

    $response->assertOk();

    $this->assertDatabaseHas('items', [
        'name' => $item['name'],
        'description' => $item['description'],
        'price' => $item['price'],
        'company_id' => $item['company_id'],
    ]);

    $this->assertDatabaseHas('taxes', [
        'item_id' => $response->getData()->data->id,
        'calculation_type' => 'fixed',
        'fixed_amount' => 5000,
    ]);
});

test('an item is priced in the company currency unless another is chosen', function () {
    $company = User::find(1)->companies()->first();
    $inr = Currency::where('code', 'INR')->first();
    $usd = Currency::where('code', 'USD')->first();
    CompanySetting::setSettings(['currency' => $inr->id], $company->id);

    postJson('api/v1/items', ['name' => 'Consulting', 'price' => 500000])
        ->assertOk()
        ->assertJsonPath('data.currency_id', $inr->id);

    postJson('api/v1/items', ['name' => 'Hosting', 'price' => 2000, 'currency_id' => $usd->id])
        ->assertOk()
        ->assertJsonPath('data.currency_id', $usd->id);

    postJson('api/v1/items', ['name' => 'Bad', 'price' => 1, 'currency_id' => 999999])
        ->assertUnprocessable();
});

test('an item changes currency on update and keeps it when none is sent', function () {
    $company = User::find(1)->companies()->first();
    $aed = Currency::where('code', 'AED')->first();
    $usd = Currency::where('code', 'USD')->first();
    $item = Item::factory()->create(['currency_id' => $usd->id, 'company_id' => $company->id]);

    putJson('api/v1/items/'.$item->id, ['name' => 'Renamed', 'price' => 100])
        ->assertOk()
        ->assertJsonPath('data.currency_id', $usd->id);

    putJson('api/v1/items/'.$item->id, ['name' => 'Renamed', 'price' => 100, 'currency_id' => $aed->id])
        ->assertOk()
        ->assertJsonPath('data.currency_id', $aed->id);
});
