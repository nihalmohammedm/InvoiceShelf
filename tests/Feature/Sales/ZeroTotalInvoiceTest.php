<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Money\Models\Currency;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    // Legacy factories refer to id 1. PostgreSQL sequences do not roll back
    // with RefreshDatabase's transactions, unlike the rows themselves.
    if (DB::getDriverName() === 'pgsql') {
        foreach (['users', 'companies', 'currencies', 'countries'] as $table) {
            DB::table($table)->truncate();
        }
    }
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
    Queue::fake();

    $user = User::where('role', 'super admin')->firstOrFail();
    $this->company = $user->companies()->firstOrFail();
    $usd = Currency::where('code', 'USD')->firstOrFail();
    CompanySetting::setSettings([
        'currency' => $usd->id,
        'tax_per_item' => 'NO',
        'discount_per_item' => 'NO',
    ], $this->company->id);
    $this->customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $usd->id,
    ]);
    $this->withHeaders(['company' => $this->company->id]);
    Sanctum::actingAs($user, ['*']);
});

function zeroTotalInvoicePayload(Customer $customer, int $price, string $number): array
{
    return [
        'invoice_date' => '2026-12-21',
        'due_date' => '2027-01-04',
        'invoice_number' => $number,
        'customer_id' => $customer->id,
        'currency_id' => $customer->currency_id,
        'exchange_rate' => 1,
        'template_name' => 'invoice1',
        'discount_type' => 'fixed',
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => $price,
        'total' => $price,
        'tax' => 0,
        'tax_included' => false,
        'taxes' => [],
        'items' => [[
            'name' => 'Consulting',
            'quantity' => 1,
            'price' => $price,
            'total' => $price,
            'discount_type' => 'fixed',
            'discount' => 0,
            'discount_val' => 0,
            'tax' => 0,
            'taxes' => [],
        ]],
    ];
}

test('an invoice created with a zero total is marked paid', function () {
    $payload = zeroTotalInvoicePayload($this->customer, 0, 'INV-ZERO-001');
    $this->postJson('/api/v1/invoices', $payload)->assertSuccessful();

    $invoice = Invoice::where('invoice_number', 'INV-ZERO-001')->firstOrFail();
    expect((int) $invoice->total)->toBe(0)
        ->and($invoice->paid_status)->toBe(Invoice::STATUS_PAID)
        ->and($invoice->status)->toBe(Invoice::STATUS_COMPLETED)
        ->and((int) $invoice->due_amount)->toBe(0)
        ->and((int) $invoice->base_due_amount)->toBe(0)
        ->and((bool) $invoice->overdue)->toBeFalse();
});

test('an invoice with a positive total is still created unpaid', function () {
    $payload = zeroTotalInvoicePayload($this->customer, 5000, 'INV-NONZERO-001');
    $this->postJson('/api/v1/invoices', $payload)->assertSuccessful();

    $invoice = Invoice::where('invoice_number', 'INV-NONZERO-001')->firstOrFail();
    expect($invoice->paid_status)->toBe(Invoice::STATUS_UNPAID)
        ->and((int) $invoice->due_amount)->toBe(5000);
});

test('cloning a zero-total invoice yields a paid invoice', function () {
    $this->postJson('/api/v1/invoices', zeroTotalInvoicePayload($this->customer, 0, 'INV-ZERO-002'))->assertSuccessful();
    $original = Invoice::where('invoice_number', 'INV-ZERO-002')->firstOrFail();

    $this->postJson('/api/v1/invoices/'.$original->id.'/clone')->assertSuccessful();

    $copy = Invoice::latest('id')->firstOrFail();
    expect($copy->id)->not->toBe($original->id)
        ->and($copy->paid_status)->toBe(Invoice::STATUS_PAID)
        ->and($copy->status)->toBe(Invoice::STATUS_COMPLETED)
        ->and((int) $copy->due_amount)->toBe(0);
});

test('the backfill migration closes existing zero-total invoices only', function () {
    $zero = Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $this->customer->id,
        'recurring_invoice_id' => null,
        'status' => Invoice::STATUS_SENT,
        'paid_status' => Invoice::STATUS_UNPAID,
        'total' => 0,
        'due_amount' => 0,
        'overdue' => true,
    ]);
    $owed = Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $this->customer->id,
        'recurring_invoice_id' => null,
        'status' => Invoice::STATUS_SENT,
        'paid_status' => Invoice::STATUS_UNPAID,
        'total' => 5000,
        'due_amount' => 5000,
    ]);

    (require database_path('migrations/2026_12_21_100000_mark_zero_total_invoices_paid.php'))->up();

    $zero->refresh();
    expect($zero->paid_status)->toBe(Invoice::STATUS_PAID)
        ->and($zero->status)->toBe(Invoice::STATUS_COMPLETED)
        ->and((bool) $zero->overdue)->toBeFalse();

    $owed->refresh();
    expect($owed->paid_status)->toBe(Invoice::STATUS_UNPAID)
        ->and($owed->status)->toBe(Invoice::STATUS_SENT);
});
