<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Agreements\Models\AgreementTemplate;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->companyId = User::find(1)->companies()->first()->id;
    $this->migration = require database_path('migrations/2026_12_31_180000_call_estimates_quotations_in_saved_texts.php');
});

test('the default estimate email is reworded', function () {
    $body = 'You have received a new %s from <b>{COMPANY_NAME}</b>.</br> Please download using the button below:';
    CompanySetting::setSettings(['estimate_mail_body' => sprintf($body, 'estimate')], $this->companyId);

    $this->migration->up();

    expect(CompanySetting::getSetting('estimate_mail_body', $this->companyId))->toBe(sprintf($body, 'quotation'));
});

test('an email the company wrote itself is left alone', function () {
    CompanySetting::setSettings(['estimate_mail_body' => 'Here is your estimate, as agreed.'], $this->companyId);

    $this->migration->up();

    expect(CompanySetting::getSetting('estimate_mail_body', $this->companyId))->toBe('Here is your estimate, as agreed.');
});

test('agreement templates are reworded, keeping their placeholders and other text', function () {
    $template = AgreementTemplate::create([
        'company_id' => $this->companyId,
        'name' => 'Logo',
        'body' => '<p><strong>Estimate number</strong> {ESTIMATE_NUMBER}</p><p><strong>Estimated completion</strong></p><p>They are taken from the estimate named above.</p><p>My estimate rules.</p>',
    ]);

    $this->migration->up();

    expect($template->fresh()->body)->toBe('<p><strong>Quotation number</strong> {ESTIMATE_NUMBER}</p><p><strong>Estimated completion</strong></p><p>They are taken from the quotation named above.</p><p>My estimate rules.</p>');
});
