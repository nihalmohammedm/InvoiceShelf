<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Agreements\Mail\SendAgreementMail;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Contacts\Models\Customer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::find(1);
    $this->companyId = $this->user->companies()->first()->id;
    $this->withHeaders(['company' => $this->companyId]);
    Sanctum::actingAs($this->user, ['*']);

    Mail::fake();
    $this->gowaDown = false;
    Http::fake(fn () => $this->gowaDown ? Http::response(['error' => 'down'], 500) : Http::response(['code' => 'SUCCESS']));
    config(['services.gowa.url' => 'http://gowa.test']);
    CompanySetting::setSettings(['whatsapp_enabled' => 'YES', 'whatsapp_default_country_code' => '91'], $this->companyId);

    $this->customer = Customer::factory()->create(['email' => 'client@example.test', 'phone' => '9876543210']);
});

function agreementWithStatus(Customer $customer, string $status): Agreement
{
    return Agreement::factory()->create([
        'customer_id' => $customer->id,
        'status' => $status,
        'title' => 'Logo Design',
        'body' => '<p>Work</p>',
        'signed_name' => $status === Agreement::STATUS_SIGNED ? 'Jane Client' : null,
        'signed_at' => $status === Agreement::STATUS_SIGNED ? now() : null,
    ]);
}

test('terminating a signed agreement tells the customer on WhatsApp, with the link', function () {
    $agreement = agreementWithStatus($this->customer, Agreement::STATUS_SIGNED);

    postJson("api/v1/agreements/{$agreement->id}/terminate")
        ->assertOk()
        ->assertJsonPath('data.status', 'TERMINATED')
        ->assertJsonPath('customer_notified', 'whatsapp');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'gowa.test')
        && str_contains((string) $request->body(), 'Logo Design')
        && str_contains((string) $request->body(), $agreement->agreement_number)
        && str_contains((string) $request->body(), $agreement->unique_hash)
        && ! str_contains((string) $request->body(), ':company'));

    Mail::assertNothingSent();
});

test('a customer WhatsApp cannot reach is told by email instead, and the notice is logged', function () {
    CompanySetting::setSettings(['whatsapp_enabled' => 'NO'], $this->companyId);
    $agreement = agreementWithStatus($this->customer, Agreement::STATUS_SIGNED);

    postJson("api/v1/agreements/{$agreement->id}/terminate")->assertOk()->assertJsonPath('customer_notified', 'email');

    Mail::assertSent(SendAgreementMail::class, fn ($mail) => $mail->hasTo('client@example.test')
        && str_contains($mail->data['subject'], $agreement->agreement_number)
        && str_contains($mail->data['body'], 'Logo Design')
        && ! str_contains($mail->data['body'].$mail->data['subject'], ':'.'company'));
    Http::assertNothingSent();
});

test('a WhatsApp that fails falls back to email', function () {
    $this->gowaDown = true;
    $agreement = agreementWithStatus($this->customer, Agreement::STATUS_SIGNED);

    postJson("api/v1/agreements/{$agreement->id}/terminate")->assertOk()->assertJsonPath('customer_notified', 'email');

    Mail::assertSent(SendAgreementMail::class);
});

test('a customer who can be reached nowhere does not stop the termination', function () {
    CompanySetting::setSettings(['whatsapp_enabled' => 'NO'], $this->companyId);
    $this->customer->update(['email' => null, 'phone' => null]);
    $agreement = agreementWithStatus($this->customer, Agreement::STATUS_SIGNED);

    postJson("api/v1/agreements/{$agreement->id}/terminate")
        ->assertOk()
        ->assertJsonPath('data.status', 'TERMINATED')
        ->assertJsonPath('customer_notified', null)
        ->assertJsonPath('customer_should_be_notified', true);

    expect($agreement->fresh()->status)->toBe(Agreement::STATUS_TERMINATED);
    Mail::assertNothingSent();
});

test('a failing mail server does not stop the termination either', function () {
    CompanySetting::setSettings(['whatsapp_enabled' => 'NO'], $this->companyId);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
    $agreement = agreementWithStatus($this->customer, Agreement::STATUS_SIGNED);

    postJson("api/v1/agreements/{$agreement->id}/terminate")->assertOk()->assertJsonPath('customer_notified', null);

    expect($agreement->fresh()->status)->toBe(Agreement::STATUS_TERMINATED);
});

test('an agreement that was only sent is ended without a notice', function (string $status) {
    $agreement = agreementWithStatus($this->customer, $status);

    postJson("api/v1/agreements/{$agreement->id}/terminate")
        ->assertOk()
        ->assertJsonPath('customer_notified', null)
        ->assertJsonPath('customer_should_be_notified', false);

    Http::assertNothingSent();
    Mail::assertNothingSent();
})->with([Agreement::STATUS_SENT, Agreement::STATUS_VIEWED]);

test('an agreement that cannot be terminated sends nothing', function () {
    $agreement = agreementWithStatus($this->customer, Agreement::STATUS_DRAFT);

    postJson("api/v1/agreements/{$agreement->id}/terminate")->assertStatus(422);

    Http::assertNothingSent();
    Mail::assertNothingSent();
});
