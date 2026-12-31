<?php

use App\Domains\Accounts\Models\User;
use App\Domains\Sales\Application\EstimateService;
use App\Domains\Sales\Application\InvoiceService;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->company = $user->companies()->first();
    Sanctum::actingAs($user, ['*']);
    request()->query->set('preview', '1');
});

test('template 3 names the document in a heading', function (string $kind, string $title) {
    $attributes = ['company_id' => $this->company->id, 'template_name' => "{$kind}3"];

    if ($kind === 'invoice') {
        app(InvoiceService::class)->getPdfData(Invoice::factory()->create($attributes));
    } else {
        app(EstimateService::class)->getPdfData(Estimate::factory()->create($attributes));
    }

    expect(view("app.pdf.{$kind}.{$kind}3")->render())
        ->toContain('<h1 class="document-title">'.$title.'</h1>');
})->with([
    'estimate' => ['estimate', 'Quotation'],
    'invoice' => ['invoice', 'Invoice'],
]);

test('a credit note is named by its banner only', function () {
    app(InvoiceService::class)->getPdfData(Invoice::factory()->create([
        'company_id' => $this->company->id,
        'template_name' => 'invoice3',
        'type' => Invoice::TYPE_CREDIT_NOTE,
    ]));

    expect(view('app.pdf.invoice.invoice3')->render())
        ->not->toContain('<h1 class="document-title">')
        ->toContain('text-transform: uppercase; letter-spacing: 0.08em; color: #B22222;');
});
