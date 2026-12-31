<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Sales\Application\EstimateService;
use App\Domains\Sales\Application\InvoiceService;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\View;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->company = $user->companies()->first();
    Sanctum::actingAs($user, ['*']);
    request()->query->set('preview', '1');
});

test('the footer line is saved with the company settings', function () {
    $this->postJson('/api/v1/company/settings', ['settings' => ['document_footer' => 'Thank you!']], ['company' => $this->company->id])
        ->assertOk();

    expect(CompanySetting::getSetting('document_footer', $this->company->id))->toBe('Thank you!');

    $this->postJson('/api/v1/company/settings', ['settings' => ['document_footer' => str_repeat('a', 301)]], ['company' => $this->company->id])
        ->assertStatus(422);
});

test('the footer line is printed on every invoice and estimate template', function (string $kind, string $template) {
    CompanySetting::setSettings(['document_footer' => 'Thanks for choosing Acme'], $this->company->id);

    if ($kind === 'invoice') {
        $document = Invoice::factory()->create(['company_id' => $this->company->id, 'template_name' => $template]);
        app(InvoiceService::class)->getPdfData($document);
    } else {
        $document = Estimate::factory()->create(['company_id' => $this->company->id, 'template_name' => $template]);
        app(EstimateService::class)->getPdfData($document);
    }

    expect(View::shared('document_footer'))->toBe('Thanks for choosing Acme');

    $html = view("app.pdf.{$kind}.{$template}")->render();

    expect($html)->toContain('Thanks for choosing Acme');
})->with([
    ['invoice', 'invoice1'], ['invoice', 'invoice2'], ['invoice', 'invoice3'], ['invoice', 'invoice4'],
    ['estimate', 'estimate1'], ['estimate', 'estimate2'], ['estimate', 'estimate3'], ['estimate', 'estimate4'],
]);

test('nothing is printed when the footer line is empty', function () {
    $html = view('app.pdf.partials.document-footer', ['document_footer' => '  '])->render();

    expect(trim($html))->toBe('');
});
