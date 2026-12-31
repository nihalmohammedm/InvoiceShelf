<?php

use App\Domains\Accounts\Models\User;
use App\Domains\Sales\Application\DocumentItemService;
use App\Domains\Sales\Application\InvoiceService;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\InvoiceItem;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->company = $user->companies()->first();
    Sanctum::actingAs($user, ['*']);
});

test('a heading and divider on a line are printed and copied with it', function (string $template) {
    $invoice = Invoice::factory()->create(['company_id' => $this->company->id, 'template_name' => $template]);
    InvoiceItem::factory()->create([
        'invoice_id' => $invoice->id,
        'company_id' => $this->company->id,
        'section_heading' => 'Domain <Registration>',
        'divider_before' => true,
    ]);

    app(InvoiceService::class)->getPdfData($invoice->fresh());

    expect(view("app.pdf.invoice.{$template}")->render())
        ->toContain('Domain &lt;Registration&gt;')
        ->toContain('border-bottom: 1px solid #b0b0b0');

    $copy = app(DocumentItemService::class)->itemsForCopy($invoice->fresh());

    expect($copy[0]['section_heading'])->toBe('Domain <Registration>')
        ->and((bool) $copy[0]['divider_before'])->toBeTrue();
})->with(['invoice1', 'invoice2', 'invoice3', 'invoice4']);
