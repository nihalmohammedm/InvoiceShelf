<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Money\Models\Currency;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\get;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->company = $user->companies()->first();
    Sanctum::actingAs($user, ['*']);

    $this->inr = Currency::where('code', 'INR')->first();
    $this->usd = Currency::where('code', 'USD')->first();
    CompanySetting::setSettings(['currency' => $this->inr->id], $this->company->id);
});

function pdfInvoice(Currency $currency, float $rate): Invoice
{
    return Invoice::factory()->hasItems(1)->create([
        'company_id' => test()->company->id,
        'template_name' => 'invoice1',
        'currency_id' => $currency->id,
        'exchange_rate' => $rate,
        'sub_total' => 10000,
        'total' => 10000,
        'due_amount' => 10000,
        'base_total' => (int) round(10000 * $rate),
        'base_due_amount' => (int) round(10000 * $rate),
    ]);
}

test('an invoice in another currency prints its company-currency value in small grey type', function () {
    $invoice = pdfInvoice($this->usd, 83.5);

    $html = get("/invoices/pdf/{$invoice->unique_hash}?preview")->assertOk()->getContent();

    expect($html)->toContain('&asymp;')->toContain('8,350.00')->toContain('color: #6b7280');
});

test('an invoice in the company currency prints no equivalent line', function () {
    $invoice = pdfInvoice($this->inr, 1);

    $html = get("/invoices/pdf/{$invoice->unique_hash}?preview")->assertOk()->getContent();

    expect($html)->not->toContain('&asymp;');
});
