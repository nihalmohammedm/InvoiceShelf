<?php

use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Sales\Application\RecurringInvoiceService;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\InvoiceItem;
use App\Domains\Sales\Models\RecurringInvoice;
use Illuminate\Support\Facades\Artisan;

/**
 * The recurring form stores a fixed discount as typed (50); an invoice stores
 * it in minor units (5000) and its form divides by 100.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::query()->findOrFail(1);
    $this->companyId = (int) $this->user->companies()->first()->id;
    $this->customer = Customer::factory()->create(['company_id' => $this->companyId]);
});

function discountedInvoice($test, array $document, array $line = []): Invoice
{
    $schedule = RecurringInvoice::factory()->create([
        'company_id' => $test->companyId,
        'customer_id' => $test->customer->id,
        'currency_id' => $test->customer->currency_id,
        'creator_id' => $test->user->id,
        'status' => RecurringInvoice::ACTIVE,
        'frequency' => '0 0 1 * *',
        'limit_by' => RecurringInvoice::NONE,
        'starts_at' => now()->subMonth(),
        'next_invoice_at' => now()->addWeek(),
        'discount_per_item' => 'NO',
        'tax_per_item' => 'NO',
        'sub_total' => 100000,
        'total' => 95000,
        'tax' => 0,
        ...$document,
    ]);
    InvoiceItem::factory()->create([
        'recurring_invoice_id' => $schedule->id,
        'invoice_id' => null,
        'company_id' => $test->companyId,
        'quantity' => 1,
        'price' => 100000,
        'tax' => 0,
        'discount_type' => 'fixed',
        'discount' => 0,
        'discount_val' => 0,
        ...$line,
    ]);

    app(RecurringInvoiceService::class)->createNow($schedule);

    return Invoice::query()->where('recurring_invoice_id', $schedule->id)->sole();
}

test('a fixed discount on the document is stored in minor units', function () {
    $invoice = discountedInvoice($this, ['discount_type' => 'fixed', 'discount' => 50, 'discount_val' => 5000]);

    expect((float) $invoice->discount)->toBe(5000.0)
        ->and((int) $invoice->discount_val)->toBe(5000)
        ->and((int) $invoice->total)->toBe(95000);
});

test('a fixed discount on a line is stored in minor units', function () {
    $invoice = discountedInvoice(
        $this,
        ['discount_per_item' => 'YES', 'discount_type' => 'fixed', 'discount' => 0, 'discount_val' => 0],
        ['discount' => 50, 'discount_val' => 5000],
    );

    $line = $invoice->items()->sole();
    expect((float) $line->discount)->toBe(5000.0)
        ->and((int) $line->total)->toBe(95000);
});

test('a percentage discount stays a percentage', function () {
    $invoice = discountedInvoice($this, ['discount_type' => 'percentage', 'discount' => 5, 'discount_val' => 5000]);

    expect((float) $invoice->discount)->toBe(5.0)
        ->and((int) $invoice->discount_val)->toBe(5000);
});

test('the migration corrects only the invoices that are out by a hundred', function () {
    $document = ['discount_type' => 'fixed', 'discount' => 50, 'discount_val' => 5000];
    $broken = discountedInvoice($this, $document, ['discount' => 20, 'discount_val' => 2000]);
    $right = discountedInvoice($this, $document);
    $percentage = discountedInvoice($this, ['discount_type' => 'percentage', 'discount' => 50, 'discount_val' => 5000]);
    $manual = Invoice::factory()->create([...$document, 'company_id' => $this->companyId, 'customer_id' => $this->customer->id, 'recurring_invoice_id' => null]);
    Invoice::query()->whereKey($broken->id)->update(['discount' => 50]);
    InvoiceItem::query()->where('invoice_id', $broken->id)->update(['discount' => 20]);
    $templateLines = InvoiceItem::query()->whereNull('invoice_id')->orderBy('id')->pluck('discount', 'id')->all();

    $migration = require database_path('migrations/2026_12_31_200000_fix_fixed_discounts_on_recurring_invoices.php');
    $migration->up();
    $migration->up();

    expect((float) $broken->fresh()->discount)->toBe(5000.0)
        ->and((float) $broken->items()->sole()->discount)->toBe(2000.0)
        ->and((float) $right->fresh()->discount)->toBe(5000.0)
        ->and((float) $percentage->fresh()->discount)->toBe(50.0)
        ->and((float) $manual->fresh()->discount)->toBe(50.0)
        ->and(InvoiceItem::query()->whereNull('invoice_id')->orderBy('id')->pluck('discount', 'id')->all())->toBe($templateLines);
});
