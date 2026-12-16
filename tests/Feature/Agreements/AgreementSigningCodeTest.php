<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Agreements\Mail\SendSigningCodeMail;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Contacts\Models\Customer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use App\Platform\Mail\Models\EmailLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\post;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::find(1);
    $this->companyId = $this->user->companies()->first()->id;
    $this->withHeaders(['company' => $this->companyId]);

    Cache::flush();
    $this->gowaDown = false;
    Http::fake(fn () => $this->gowaDown ? Http::response(['error' => 'down'], 500) : Http::response(['code' => 'SUCCESS']));
    config(['services.gowa.url' => 'http://gowa.test']);
    CompanySetting::setSettings(['whatsapp_enabled' => 'YES', 'whatsapp_default_country_code' => '91'], $this->companyId);

    $this->customer = Customer::factory()->create(['email' => 'client@example.test', 'phone' => '9876543210']);
    $this->agreement = Agreement::factory()->create([
        'customer_id' => $this->customer->id,
        'status' => Agreement::STATUS_SENT,
        'body' => '<p>Work</p>',
    ]);
});

if (! function_exists('validSignature')) {
    function validSignature(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    }
}

/** The six digits in the last WhatsApp message GOWA was asked to send. */
function sentCode(): string
{
    $code = null;

    Http::assertSent(function ($request) use (&$code) {
        if (preg_match('/(\d{6}) is your code/', (string) $request->body(), $match)) {
            $code = $match[1];
        }

        return true;
    });

    return (string) $code;
}

function signUrl(Agreement $agreement, string $action = 'sign'): string
{
    return "customer/agreements/{$action}/{$agreement->unique_hash}";
}

test('the page asks for a code, with the number hidden, when the customer is on WhatsApp', function () {
    $this->get("customer/agreements/view/{$this->agreement->unique_hash}")
        ->assertOk()
        ->assertSee('name="code"', false)
        ->assertSee('3210')
        ->assertDontSee('9876543210');
});

test('asking for a code sends it on WhatsApp and says so', function () {
    post(signUrl($this->agreement, 'code'), ['signed_name' => 'Jane Client'])
        ->assertRedirect()
        ->assertSessionHas('code_sent', true);

    expect(sentCode())->toMatch('/^\d{6}$/');
});

test('signing without a code, or with a wrong one, is refused and nothing is signed', function () {
    post(signUrl($this->agreement), ['signed_name' => 'Jane Client', 'consent' => '1', 'signature' => validSignature()])
        ->assertSessionHasErrors('code');

    post(signUrl($this->agreement, 'code'), ['signed_name' => 'Jane Client']);

    post(signUrl($this->agreement), ['signed_name' => 'Jane Client', 'consent' => '1', 'signature' => validSignature(), 'code' => '000000'])
        ->assertSessionHasErrors(['code' => 'signing_code_invalid']);

    expect($this->agreement->fresh()->status)->not->toBe(Agreement::STATUS_SIGNED);
});

test('the right code signs, and it works only once', function () {
    post(signUrl($this->agreement, 'code'), ['signed_name' => 'Jane Client']);
    $code = sentCode();

    post(signUrl($this->agreement), ['signed_name' => 'Jane Client', 'consent' => '1', 'signature' => validSignature(), 'code' => $code])
        ->assertSessionHasNoErrors();

    expect($this->agreement->fresh())->status->toBe(Agreement::STATUS_SIGNED)->signed_name->toBe('Jane Client');

    // Used up: the same code cannot sign a second agreement for the same customer.
    $other = Agreement::factory()->create(['customer_id' => $this->customer->id, 'status' => Agreement::STATUS_SENT, 'body' => '<p>x</p>']);
    post(signUrl($other), ['signed_name' => 'Jane Client', 'consent' => '1', 'signature' => validSignature(), 'code' => $code])
        ->assertSessionHasErrors('code');
});

test('a code is for one agreement only', function () {
    $other = Agreement::factory()->create(['customer_id' => $this->customer->id, 'status' => Agreement::STATUS_SENT, 'body' => '<p>x</p>']);

    post(signUrl($this->agreement, 'code'), ['signed_name' => 'Jane Client']);
    $code = sentCode();

    post(signUrl($other), ['signed_name' => 'Jane Client', 'consent' => '1', 'signature' => validSignature(), 'code' => $code])
        ->assertSessionHasErrors('code');

    expect($other->fresh()->status)->toBe(Agreement::STATUS_SENT);
});

test('five wrong guesses burn the code', function () {
    post(signUrl($this->agreement, 'code'), ['signed_name' => 'Jane Client']);
    $code = sentCode();
    $wrong = $code === '111111' ? '222222' : '111111';

    foreach (range(1, 5) as $_) {
        post(signUrl($this->agreement), ['signed_name' => 'Jane Client', 'consent' => '1', 'signature' => validSignature(), 'code' => $wrong]);
    }

    post(signUrl($this->agreement), ['signed_name' => 'Jane Client', 'consent' => '1', 'signature' => validSignature(), 'code' => $code])
        ->assertSessionHasErrors(['code' => 'signing_code_expired']);

    expect($this->agreement->fresh()->status)->not->toBe(Agreement::STATUS_SIGNED);
});

test('a new code cannot be asked for within a minute', function () {
    post(signUrl($this->agreement, 'code'), ['signed_name' => 'Jane Client']);
    post(signUrl($this->agreement, 'code'), ['signed_name' => 'Jane Client'])
        ->assertSessionHasErrors(['agreement' => 'signing_code_wait']);

    Http::assertSentCount(1);
});

test('a code that could not be sent leaves nothing to guess and can be asked for again', function () {
    $this->gowaDown = true;

    post(signUrl($this->agreement, 'code'), ['signed_name' => 'Jane Client'])
        ->assertSessionHasErrors(['agreement' => 'signing_code_failed']);

    $this->gowaDown = false;

    post(signUrl($this->agreement, 'code'), ['signed_name' => 'Jane Client'])
        ->assertSessionHas('code_sent', true);
});

test('a customer WhatsApp cannot reach gets the code by email instead, and the code is not kept in the email log', function () {
    Mail::fake();
    CompanySetting::setSettings(['whatsapp_enabled' => 'NO'], $this->companyId);

    $this->get("customer/agreements/view/{$this->agreement->unique_hash}")
        ->assertOk()->assertSee('name="code"', false)->assertSee('@example.test', false)->assertDontSee('client@example.test', false);

    post(signUrl($this->agreement, 'code'), ['signed_name' => 'Jane Client'])->assertSessionHas('code_sent', true);

    Http::assertNothingSent();
    $code = Mail::sent(SendSigningCodeMail::class)->first()->data['code'];
    expect($code)->toMatch('/^\d{6}$/')
        ->and(EmailLog::query()->where('body', 'like', "%{$code}%")->exists())->toBeFalse();

    post(signUrl($this->agreement), ['signed_name' => 'Jane Client', 'consent' => '1', 'signature' => validSignature()])->assertSessionHasErrors('code');
    post(signUrl($this->agreement), ['signed_name' => 'Jane Client', 'consent' => '1', 'signature' => validSignature(), 'code' => $code])->assertSessionHasNoErrors();

    expect($this->agreement->fresh()->status)->toBe(Agreement::STATUS_SIGNED);
});

test('a customer who can be reached nowhere cannot sign, and is told why', function () {
    Mail::fake();
    CompanySetting::setSettings(['whatsapp_enabled' => 'NO'], $this->companyId);
    $this->customer->update(['email' => null, 'phone' => null]);

    $this->get("customer/agreements/view/{$this->agreement->unique_hash}")->assertOk()->assertSee('no WhatsApp number or email', false);

    post(signUrl($this->agreement, 'code'), [])->assertSessionHasErrors(['agreement' => 'signing_code_no_channel']);
    post(signUrl($this->agreement), ['signed_name' => 'Jane Client', 'consent' => '1', 'signature' => validSignature(), 'code' => '123456'])->assertSessionHasErrors('code');

    Mail::assertNothingSent();
    expect($this->agreement->fresh()->status)->not->toBe(Agreement::STATUS_SIGNED);
});

test('no code is sent for an agreement that is already answered', function () {
    $this->agreement->update(['status' => Agreement::STATUS_SIGNED]);

    post(signUrl($this->agreement, 'code'), [])->assertSessionHasErrors(['agreement' => 'agreement_wrong_status']);

    Http::assertNothingSent();
});
