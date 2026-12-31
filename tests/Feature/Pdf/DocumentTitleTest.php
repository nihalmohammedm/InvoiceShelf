<?php

use App\Domains\Accounts\Models\User;
use App\Domains\Sales\Application\EstimateService;
use App\Domains\Sales\Application\InvoiceService;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->company = $user->companies()->first();
    Sanctum::actingAs($user, ['*']);
    request()->query->set('preview', '1');
});

test('templates 1 and 3 name the document in a heading', function (string $kind, string $template, string $title) {
    $attributes = ['company_id' => $this->company->id, 'template_name' => $template];

    if ($kind === 'invoice') {
        app(InvoiceService::class)->getPdfData(Invoice::factory()->create($attributes));
    } else {
        app(EstimateService::class)->getPdfData(Estimate::factory()->create($attributes));
    }

    expect(view("app.pdf.{$kind}.{$template}")->render())
        ->toContain('<h1 class="document-title">'.$title.'</h1>');
})->with([
    ['estimate', 'estimate1', 'Quotation'],
    ['estimate', 'estimate3', 'Quotation'],
    ['invoice', 'invoice1', 'Invoice'],
    ['invoice', 'invoice3', 'Invoice'],
]);

test('estimate PDFs are called quotations throughout', function (string $template) {
    app(EstimateService::class)->getPdfData(Estimate::factory()->create([
        'company_id' => $this->company->id,
        'template_name' => $template,
        'notes' => '',
    ]));

    $body = strip_tags(Str::after(view("app.pdf.estimate.{$template}")->render(), '<body'));

    expect($body)->toContain('Quotation')->not->toContain('Estimate');
})->with(['estimate1', 'estimate2', 'estimate3', 'estimate4']);

test('a credit note is named by its banner only', function (string $template) {
    app(InvoiceService::class)->getPdfData(Invoice::factory()->create([
        'company_id' => $this->company->id,
        'template_name' => $template,
        'type' => Invoice::TYPE_CREDIT_NOTE,
    ]));

    expect(view("app.pdf.invoice.{$template}")->render())
        ->not->toContain('<h1 class="document-title">')
        ->toContain('text-transform: uppercase; letter-spacing: 0.08em; color: #B22222;');
})->with(['invoice1', 'invoice3']);
