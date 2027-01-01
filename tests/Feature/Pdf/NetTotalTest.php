<?php

use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Sales\Application\EstimateService;
use App\Domains\Sales\Application\InvoiceService;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

/**
 * With prices that include tax, templates 1 to 3 print the net: the subtotal
 * less the discount amount and the tax. They used to take off the discount as
 * entered, so 10% off a subtotal of 1,180.00 took off 0.10.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->company = $user->companies()->first();
    Sanctum::actingAs($user, ['*']);
    request()->query->set('preview', '1');
});

test('the net line takes off the discount amount', function (string $kind, string $template, string $type, int $discount) {
    $customer = Customer::factory()->create(['company_id' => $this->company->id]);
    $attributes = [
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'currency_id' => $customer->currency_id,
        'template_name' => $template,
        'tax_included' => true,
        'tax_per_item' => 'NO',
        'discount_per_item' => 'NO',
        'discount_type' => $type,
        'discount' => $discount,
        'discount_val' => 11800,
        'sub_total' => 118000,
        'tax' => 16200,
        'total' => 106200,
    ];

    if ($kind === 'invoice') {
        app(InvoiceService::class)->getPdfData(Invoice::factory()->create($attributes));
    } else {
        app(EstimateService::class)->getPdfData(Estimate::factory()->create($attributes));
    }

    $html = view("app.pdf.{$kind}.{$template}")->render();
    preg_match('#>\s*'.preg_quote(__('pdf_net_total'), '#').'\s*</td>\s*<td[^>]*>(.*?)</td>#s', $html, $cell);

    expect(trim($cell[1] ?? ''))->toBe(format_money_pdf(90000, $customer->currency));
})->with([
    ['invoice', 'invoice1'],
    ['invoice', 'invoice2'],
    ['invoice', 'invoice3'],
    ['estimate', 'estimate1'],
    ['estimate', 'estimate2'],
    ['estimate', 'estimate3'],
])->with([
    'percentage' => ['percentage', 10],
    'fixed' => ['fixed', 11800],
]);
