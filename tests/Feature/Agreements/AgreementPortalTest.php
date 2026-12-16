<?php

use App\Domains\Agreements\Models\Agreement;
use App\Domains\Contacts\Models\Customer;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    // The menus are built at boot, before the test database has a schema.
    app()->getProvider(AppServiceProvider::class)->addMenus();

    $this->customer = Customer::factory()->create(['name' => 'Portal Co']);
    $this->slug = $this->customer->company->slug;
    Sanctum::actingAs($this->customer, ['*'], 'customer');
});

function portalAgreement(Customer $customer, array $overrides = []): Agreement
{
    return Agreement::factory()->create(array_merge([
        'company_id' => $customer->company_id,
        'customer_id' => $customer->id,
        'status' => Agreement::STATUS_SENT,
        'body' => '<p>For {CUSTOMER_NAME}</p>',
    ], $overrides));
}

function portalMenuLinks(string $slug): array
{
    return collect(getJson("api/v1/{$slug}/customer/bootstrap")->assertOk()->json('meta.menu'))->pluck('link')->all();
}

test('the portal lists only this customer\'s agreements that have been sent', function () {
    $mine = portalAgreement($this->customer);
    portalAgreement($this->customer, ['status' => Agreement::STATUS_DRAFT]);
    portalAgreement(Customer::factory()->create());

    $response = getJson("api/v1/{$this->slug}/customer/agreements")->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$mine->id])
        ->and($response->json('meta.agreementTotalCount'))->toBe(1)
        ->and($response->json('data.0'))->not->toHaveKey('rendered_body')
        ->and($response->json('data.0'))->not->toHaveKey('signed_ip')
        ->and($response->json('data.0.can_answer'))->toBeTrue()
        ->and($response->json('data.0.public_url'))->toContain($mine->unique_hash);
});

test('the list filters by status', function () {
    portalAgreement($this->customer);
    $signed = portalAgreement($this->customer, ['status' => Agreement::STATUS_SIGNED]);

    expect(collect(getJson("api/v1/{$this->slug}/customer/agreements?status=SIGNED")->json('data'))->pluck('id')->all())->toBe([$signed->id]);
});

test('one agreement shows its text, filled in, and a signed one cannot be answered again', function () {
    $signed = portalAgreement($this->customer, ['status' => Agreement::STATUS_SIGNED, 'signed_name' => 'Jane Doe', 'signed_body' => '<p>As signed</p>']);

    $response = getJson("api/v1/{$this->slug}/customer/agreements/{$signed->id}")->assertOk();

    expect($response->json('data.rendered_body'))->toContain('As signed')
        ->and($response->json('data.can_answer'))->toBeFalse()
        ->and($response->json('data.signed_name'))->toBe('Jane Doe');

    $open = portalAgreement($this->customer);
    expect(getJson("api/v1/{$this->slug}/customer/agreements/{$open->id}")->json('data.rendered_body'))
        ->toContain('Portal Co')->not->toContain('{CUSTOMER_NAME}');
});

test('drafts and other customers\' agreements are not found', function () {
    $draft = portalAgreement($this->customer, ['status' => Agreement::STATUS_DRAFT]);
    $foreign = portalAgreement(Customer::factory()->create());

    getJson("api/v1/{$this->slug}/customer/agreements/{$draft->id}")->assertNotFound();
    getJson("api/v1/{$this->slug}/customer/agreements/{$foreign->id}")->assertNotFound();
});

test('the portal menu offers agreements only once one has been sent', function () {
    expect(portalMenuLinks($this->slug))->not->toContain('/customer/agreements');

    portalAgreement($this->customer, ['status' => Agreement::STATUS_DRAFT]);
    expect(portalMenuLinks($this->slug))->not->toContain('/customer/agreements');

    portalAgreement($this->customer);
    expect(portalMenuLinks($this->slug))->toContain('/customer/agreements')->toContain('/customer/invoices');
});
