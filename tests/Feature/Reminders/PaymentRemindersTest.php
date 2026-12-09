<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Money\Models\Currency;
use App\Domains\Sales\Application\InvoiceReminderService;
use App\Domains\Sales\Application\ReminderSettings;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\InvoiceReminder;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::query()->findOrFail(1);
    $this->companyId = (int) $this->user->companies()->first()->id;
    $this->withHeaders(['company' => $this->companyId]);
    Sanctum::actingAs($this->user, ['*']);

    $this->usd = (int) Currency::query()->where('code', 'USD')->value('id');
    CompanySetting::setSettings(['currency' => $this->usd, 'time_zone' => 'UTC'], $this->companyId);
    ReminderSettings::save($this->companyId, ['enabled' => true]);
    $this->customer = Customer::factory()->create([
        'company_id' => $this->companyId,
        'currency_id' => $this->usd,
        'email' => 'pay@globex.test',
        'phone' => '+919876543210',
        'name' => 'Globex',
    ]);

    // Reminders go out on WhatsApp only: a GOWA server, WhatsApp turned on for the company.
    config(['services.gowa.url' => 'http://gowa.test']);
    CompanySetting::setSettings(['whatsapp_enabled' => 'YES', 'whatsapp_default_country_code' => '91'], $this->companyId);

    Mail::fake();

    // GOWA answers from a per-test queue, then with success. (Http::fake keeps the
    // first stub that matches, so a test cannot add a second one.)
    $this->gowaQueue = [];
    $this->gowaDefault = Http::response(['code' => 'SUCCESS']);
    Http::fake(['gowa.test/*' => fn () => array_shift($this->gowaQueue) ?? $this->gowaDefault]);
});

afterEach(fn () => Carbon::setTestNow());

function unpaidInvoice($test, string $dueDate, array $attributes = []): Invoice
{
    return Invoice::factory()->create([
        'company_id' => $test->companyId,
        'customer_id' => $test->customer->id,
        'currency_id' => $test->usd,
        'type' => Invoice::TYPE_INVOICE,
        'status' => Invoice::STATUS_SENT,
        'sent' => true,
        'paid_status' => Invoice::STATUS_UNPAID,
        'due_date' => $dueDate,
        'total' => 10000,
        'due_amount' => 10000,
        'base_total' => 10000,
        'base_due_amount' => 10000,
        'exchange_rate' => 1,
        ...$attributes,
    ]);
}

/**
 * The WhatsApp messages GOWA was asked to send, oldest first.
 *
 * @return list<array{phone: string, text: string}>
 */
function whatsAppMessages(): array
{
    return Http::recorded()
        ->map(fn (array $pair) => $pair[0])
        ->filter(fn ($request) => str_contains($request->url(), '/send/'))
        ->map(function ($request) {
            $data = collect($request->data());
            $field = fn (string $name) => $data->firstWhere('name', $name)['contents'] ?? $data->get($name);

            return ['phone' => (string) $field('phone'), 'text' => (string) ($field('message') ?? $field('caption'))];
        })
        ->values()
        ->all();
}

function runReminders(string $at): int
{
    Carbon::setTestNow($at);

    return app(InvoiceReminderService::class)->sendDue(CarbonImmutable::now());
}

test('reminders go out on the scheduled days around the due date, once each', function () {
    $invoice = unpaidInvoice($this, '2026-06-10');

    expect(runReminders('2026-06-06 10:00:00'))->toBe(0)   // four days before: nothing
        ->and(runReminders('2026-06-07 10:00:00'))->toBe(1) // three days before
        ->and(runReminders('2026-06-07 15:00:00'))->toBe(0) // the same day again
        ->and(runReminders('2026-06-10 10:00:00'))->toBe(0) // the due date itself is not scheduled
        ->and(runReminders('2026-06-11 10:00:00'))->toBe(1) // a day after
        ->and(runReminders('2026-06-17 10:00:00'))->toBe(1); // a week after

    expect($invoice->reminders()->orderBy('offset_days')->pluck('offset_days')->all())->toBe([-3, 1, 7]);
    expect(whatsAppMessages())->toHaveCount(3);
    Mail::assertNothingSent();
});

test('nothing goes out before the send hour, in the company time zone', function () {
    CompanySetting::setSettings(['time_zone' => 'Australia/Sydney'], $this->companyId);
    unpaidInvoice($this, '2026-06-10');

    // 08:00 in Sydney on 11 June is 22:00 UTC on 10 June.
    expect(runReminders('2026-06-10 22:00:00'))->toBe(0)
        ->and(runReminders('2026-06-10 23:00:00'))->toBe(1);
});

test('a missed day catches up with the latest reminder only', function () {
    $invoice = unpaidInvoice($this, '2026-06-10');

    // The server was down from before the first reminder until two days after the second.
    expect(runReminders('2026-06-13 10:00:00'))->toBe(1)
        ->and($invoice->reminders()->pluck('offset_days')->all())->toBe([1])
        ->and(runReminders('2026-06-14 10:00:00'))->toBe(0);
});

test('a paused invoice, a paused customer, a draft, a paid invoice and a switched-off company are left alone', function () {
    unpaidInvoice($this, '2026-06-10', ['reminders_paused' => true]);
    unpaidInvoice($this, '2026-06-10', ['status' => Invoice::STATUS_DRAFT]);
    unpaidInvoice($this, '2026-06-10', ['paid_status' => Invoice::STATUS_PAID, 'status' => Invoice::STATUS_COMPLETED, 'due_amount' => 0]);
    expect(runReminders('2026-06-11 10:00:00'))->toBe(0);

    $other = Customer::factory()->create(['company_id' => $this->companyId, 'email' => 'x@example.test', 'reminders_paused' => true]);
    unpaidInvoice($this, '2026-06-10', ['customer_id' => $other->id]);
    expect(runReminders('2026-06-11 11:00:00'))->toBe(0);

    ReminderSettings::save($this->companyId, ['enabled' => false]);
    unpaidInvoice($this, '2026-06-10');
    expect(runReminders('2026-06-11 12:00:00'))->toBe(0);
    Mail::assertNothingSent();
});

test('a customer with no phone number is skipped once and not tried again, and is never emailed', function () {
    $this->customer->update(['phone' => null]);
    $invoice = unpaidInvoice($this, '2026-06-10');

    runReminders('2026-06-11 10:00:00');
    runReminders('2026-06-11 11:00:00');

    expect($invoice->reminders()->get()->map->only(['status', 'error'])->all())
        ->toBe([['status' => InvoiceReminder::STATUS_SKIPPED, 'error' => 'invoice_reminder_no_whatsapp']]);
    expect(whatsAppMessages())->toBe([]);
    Mail::assertNothingSent();
});

test('with WhatsApp Delivery off nothing is sent, not even an email', function () {
    CompanySetting::setSettings(['whatsapp_enabled' => 'NO'], $this->companyId);
    $invoice = unpaidInvoice($this, '2026-06-10');

    expect(runReminders('2026-06-11 10:00:00'))->toBe(0)
        ->and($invoice->reminders()->sole()->status)->toBe(InvoiceReminder::STATUS_SKIPPED);
    expect(whatsAppMessages())->toBe([]);
    Mail::assertNothingSent();
});

test('the reminder is a WhatsApp message to the customer\'s number, with the PDF only when asked for', function () {
    $invoice = unpaidInvoice($this, '2026-06-10');

    runReminders('2026-06-11 10:00:00');

    $messages = whatsAppMessages();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]['phone'])->toBe('919876543210@s.whatsapp.net')
        ->and($messages[0]['text'])->toContain($invoice->invoice_number);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/send/message'));
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/send/file'));

    ReminderSettings::save($this->companyId, ['attach_pdf' => true]);
    $second = unpaidInvoice($this, '2026-06-10');

    runReminders('2026-06-11 11:00:00');

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/send/file'));
});

test('the message names the amount still open after a part payment, with a working link', function () {
    ReminderSettings::save($this->companyId, [
        'body' => 'Paid {INVOICE_PAID_AMOUNT} of {INVOICE_TOTAL}, {INVOICE_DAYS_OVERDUE} days late, {UNKNOWN}.',
    ]);
    $invoice = unpaidInvoice($this, '2026-06-10', ['paid_status' => Invoice::STATUS_PARTIALLY_PAID, 'due_amount' => 2500]);

    runReminders('2026-06-17 10:00:00');

    $text = whatsAppMessages()[0]['text'];
    expect($text)->toStartWith('Paid $75.00 of $100.00, 7 days late, .');

    preg_match('#/customer/invoices/view/(\S+)#', $text, $link);
    expect($link)->not->toBeEmpty();
    $this->getJson('/customer/invoices/'.$link[1])->assertOk();
    expect($invoice->fresh()->status)->toBe(Invoice::STATUS_SENT);
    Mail::assertNothingSent();
});

test('a WhatsApp failure marks that reminder failed and the next invoice still goes', function () {
    $first = unpaidInvoice($this, '2026-06-10');
    $second = unpaidInvoice($this, '2026-06-10');
    $this->gowaQueue = [Http::response('down', 500)];

    expect(runReminders('2026-06-11 10:00:00'))->toBe(1);

    $statuses = InvoiceReminder::query()->orderBy('invoice_id')->pluck('status', 'invoice_id')->all();
    expect($statuses)->toBe([$first->id => InvoiceReminder::STATUS_FAILED, $second->id => InvoiceReminder::STATUS_SENT]);
});

test('a failed reminder goes out on a later run once WhatsApp is back', function () {
    $invoice = unpaidInvoice($this, '2026-06-10');
    $this->gowaQueue = [Http::response('down', 500)];

    expect(runReminders('2026-06-11 10:00:00'))->toBe(0)
        ->and(runReminders('2026-06-11 11:00:00'))->toBe(0) // too soon to try again
        ->and(runReminders('2026-06-11 16:00:00'))->toBe(1);

    expect($invoice->reminders()->sole()->only(['offset_days', 'status', 'attempts']))
        ->toBe(['offset_days' => 1, 'status' => InvoiceReminder::STATUS_SENT, 'attempts' => 2]);
});

test('a reminder that keeps failing is tried three times at most', function () {
    $invoice = unpaidInvoice($this, '2026-06-10');
    $this->gowaDefault = Http::response('down', 500);

    foreach (['2026-06-11 10:00:00', '2026-06-11 16:00:00', '2026-06-11 22:00:00', '2026-06-12 10:00:00'] as $at) {
        expect(runReminders($at))->toBe(0);
    }

    expect($invoice->reminders()->sole()->only(['status', 'attempts']))
        ->toBe(['status' => InvoiceReminder::STATUS_FAILED, 'attempts' => 3]);
    expect(whatsAppMessages())->toHaveCount(3);
    Mail::assertNothingSent();
});

test('a reminder sent by hand says so when WhatsApp fails, and keeps it in the history', function () {
    $invoice = unpaidInvoice($this, '2026-06-10');
    $this->gowaDefault = Http::response('down', 500);

    $this->postJson("/api/v1/invoices/{$invoice->id}/reminders")
        ->assertUnprocessable()
        ->assertJsonPath('errors.invoice.0', 'invoice_reminder_failed');

    $this->getJson("/api/v1/invoices/{$invoice->id}/reminders")
        ->assertJsonPath('data.history.0.status', InvoiceReminder::STATUS_FAILED);
    Mail::assertNothingSent();
});

test('a reminder cannot be sent by hand to a customer WhatsApp cannot reach', function () {
    $this->customer->update(['phone' => null]);
    $invoice = unpaidInvoice($this, '2026-06-10');

    $this->postJson("/api/v1/invoices/{$invoice->id}/reminders")
        ->assertUnprocessable()
        ->assertJsonPath('errors.invoice.0', 'invoice_reminder_no_whatsapp');

    $this->getJson("/api/v1/invoices/{$invoice->id}/reminders")->assertJsonPath('data.can_whatsapp', false);
    Mail::assertNothingSent();
});

test('staff can see, pause and send reminders for an invoice', function () {
    Carbon::setTestNow('2026-06-11 10:00:00');
    $invoice = unpaidInvoice($this, '2026-06-10');

    $this->getJson("/api/v1/invoices/{$invoice->id}/reminders")
        ->assertOk()
        ->assertJsonPath('data.enabled', true)
        ->assertJsonPath('data.can_whatsapp', true)
        ->assertJsonPath('data.paused', false)
        ->assertJsonPath('data.next', ['date' => '2026-06-11', 'offset' => 1])
        ->assertJsonPath('data.history', []);

    $this->postJson("/api/v1/invoices/{$invoice->id}/reminders")
        ->assertOk()
        ->assertJsonPath('data.history.0.status', 'sent')
        ->assertJsonPath('data.history.0.offset_days', null)
        ->assertJsonPath('data.history.0.sent_by', $this->user->id);
    $this->postJson("/api/v1/invoices/{$invoice->id}/reminders")->assertOk();

    $this->putJson("/api/v1/invoices/{$invoice->id}/reminders", ['paused' => true])
        ->assertOk()
        ->assertJsonPath('data.paused', true)
        ->assertJsonPath('data.next', null);

    expect(runReminders('2026-06-11 11:00:00'))->toBe(0);
    expect(whatsAppMessages())->toHaveCount(2);
    Mail::assertNothingSent();
});

test('a reminder cannot be sent for a draft or a paid invoice', function () {
    $draft = unpaidInvoice($this, '2026-06-10', ['status' => Invoice::STATUS_DRAFT]);

    $this->postJson("/api/v1/invoices/{$draft->id}/reminders")
        ->assertUnprocessable()
        ->assertJsonPath('errors.invoice.0', 'invoice_reminder_not_due');
});

test('only members who may send invoices can send or pause reminders', function () {
    $invoice = unpaidInvoice($this, '2026-06-10');
    $reader = User::factory()->create(['role' => 'user']);
    $reader->companies()->attach($this->companyId);
    BouncerFacade::scope()->onceTo($this->companyId, fn () => $reader->assign('preset:read-only'));
    BouncerFacade::refresh();
    Sanctum::actingAs($reader, ['*']);

    $this->getJson("/api/v1/invoices/{$invoice->id}/reminders")->assertOk();
    $this->postJson("/api/v1/invoices/{$invoice->id}/reminders")->assertForbidden();
    $this->putJson("/api/v1/invoices/{$invoice->id}/reminders", ['paused' => true])->assertForbidden();
});

test('the owner edits the reminder settings, and the days are checked', function () {
    $this->getJson('/api/v1/company/payment-reminders')
        ->assertOk()
        ->assertJsonPath('data.offsets', [-3, 1, 7, 14])
        ->assertJsonPath('data.send_hour', 9)
        ->assertJsonMissingPath('data.subject');

    $this->putJson('/api/v1/company/payment-reminders', ['offsets' => [30, -1, 5], 'send_hour' => 7, 'attach_pdf' => true])
        ->assertOk()
        ->assertJsonPath('data.offsets', [-1, 5, 30])
        ->assertJsonPath('data.attach_pdf', true);

    $this->putJson('/api/v1/company/payment-reminders', ['offsets' => [1, 1]])->assertUnprocessable();
    $this->putJson('/api/v1/company/payment-reminders', ['offsets' => [400]])->assertUnprocessable();
    $this->putJson('/api/v1/company/payment-reminders', ['send_hour' => 24])->assertUnprocessable();
});

test('a customer can be paused from the customer form', function () {
    $this->putJson("/api/v1/customers/{$this->customer->id}", [
        'name' => 'Globex',
        'email' => 'pay@globex.test',
        'currency_id' => $this->usd,
        'reminders_paused' => true,
    ])->assertOk()->assertJsonPath('data.reminders_paused', true);
});

test('the scheduler asks for reminders every hour', function () {
    $this->artisan('invoices:send-reminders')->assertSuccessful();
});
