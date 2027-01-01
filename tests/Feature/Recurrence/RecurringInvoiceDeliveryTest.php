<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Sales\Application\ReminderSettings;
use App\Domains\Sales\Events\RecurringInvoiceGenerated;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\InvoiceItem;
use App\Domains\Sales\Models\InvoiceReminder;
use App\Domains\Sales\Models\RecurringInvoice;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\artisan;

/**
 * What the customer and the owner get out of a recurring invoice: the WhatsApp
 * message, the payment reminders after it, and a PDF of the next invoice.
 */
beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::query()->findOrFail(1);
    $this->companyId = (int) $this->user->companies()->first()->id;
    $this->withHeaders(['company' => $this->companyId]);
    Sanctum::actingAs($this->user, ['*']);

    Carbon::setTestNow('2026-06-15 12:00:00');
    CompanySetting::setSettings([
        'time_zone' => 'UTC',
        'invoice_due_date_days' => '7',
        'whatsapp_enabled' => 'YES',
        'whatsapp_default_country_code' => '91',
    ], $this->companyId);
    ReminderSettings::save($this->companyId, ['enabled' => true, 'offsets' => [1]]);

    config(['services.gowa.url' => 'http://gowa.test']);
    Http::fake(['gowa.test/*' => Http::response(['code' => 'SUCCESS'])]);
    Mail::fake();
});

afterEach(fn () => Carbon::setTestNow());

function deliverySchedule($test, array $attributes = []): RecurringInvoice
{
    $customer = Customer::factory()->create([
        'company_id' => $test->companyId,
        'phone' => '9876543210',
        'email' => null,
    ]);

    $schedule = RecurringInvoice::factory()->create([
        'company_id' => $test->companyId,
        'customer_id' => $customer->id,
        'currency_id' => $customer->currency_id,
        'creator_id' => $test->user->id,
        'status' => RecurringInvoice::ACTIVE,
        'frequency' => '0 0 1 * *',
        'limit_by' => RecurringInvoice::NONE,
        'starts_at' => '2026-05-15 00:00:00',
        'next_invoice_at' => '2026-06-15 00:00:00',
        'template_name' => 'invoice1',
        'total' => 10000,
        ...$attributes,
    ]);
    InvoiceItem::factory()->create([
        'recurring_invoice_id' => $schedule->id,
        'invoice_id' => null,
        'company_id' => $test->companyId,
        'name' => 'Monthly retainer',
    ]);

    return $schedule;
}

test('a schedule that sends automatically reaches the customer on whatsapp, and so do its reminders', function () {
    $schedule = deliverySchedule($this, ['send_automatically' => true]);

    artisan('recurring-invoices:generate')->assertSuccessful();

    $invoice = Invoice::query()->where('recurring_invoice_id', $schedule->id)->sole();
    expect($invoice->status)->toBe(Invoice::STATUS_SENT)
        ->and($schedule->fresh()->last_error)->toBeNull();
    Http::assertSentCount(1);
    Mail::assertNothingSent();

    // One day after the due date, 22 June.
    Carbon::setTestNow('2026-06-23 12:00:00');
    artisan('invoices:send-reminders')->assertSuccessful();

    expect($invoice->reminders()->where('status', InvoiceReminder::STATUS_SENT)->count())->toBe(1);
    Http::assertSentCount(2);
});

test('a schedule that does not send leaves drafts, which are not reminded about', function () {
    $schedule = deliverySchedule($this, ['send_automatically' => false]);

    artisan('recurring-invoices:generate')->assertSuccessful();
    Carbon::setTestNow('2026-06-23 12:00:00');
    artisan('invoices:send-reminders')->assertSuccessful();

    expect(Invoice::query()->where('recurring_invoice_id', $schedule->id)->sole()->status)->toBe(Invoice::STATUS_DRAFT);
    Http::assertNothingSent();
});

test('the next invoice can be previewed as a pdf, and nothing is kept or sent', function () {
    Event::fake([RecurringInvoiceGenerated::class]);
    $schedule = deliverySchedule($this, ['send_automatically' => true]);
    $before = [Invoice::query()->count(), InvoiceItem::query()->count(), $schedule->occurrences()->count()];

    $response = $this->get("/api/v1/recurring-invoices/{$schedule->id}/preview")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    expect($response->getContent())->toStartWith('%PDF')
        ->and([Invoice::query()->count(), InvoiceItem::query()->count(), $schedule->occurrences()->count()])->toBe($before)
        ->and($schedule->fresh()->next_invoice_at)->toBe('2026-06-15 00:00:00');
    Event::assertNotDispatched(RecurringInvoiceGenerated::class);
    Http::assertNothingSent();

    // The run itself still makes and sends its invoice.
    artisan('recurring-invoices:generate')->assertSuccessful();
    expect(Invoice::query()->where('recurring_invoice_id', $schedule->id)->count())->toBe(1);
});

test('the preview says why a run would fail', function () {
    $schedule = deliverySchedule($this);
    Customer::query()->whereKey($schedule->customer_id)->update(['company_id' => Company::factory()->create()->id]);

    $this->getJson("/api/v1/recurring-invoices/{$schedule->id}/preview")
        ->assertUnprocessable()
        ->assertJsonPath('errors.recurring_invoice.0', 'recurring_invoice_customer_missing');
});

test('a schedule of another company cannot be previewed', function () {
    $schedule = deliverySchedule($this);
    $stranger = User::factory()->create();
    Sanctum::actingAs($stranger, ['*']);

    $this->getJson("/api/v1/recurring-invoices/{$schedule->id}/preview")->assertForbidden();
});

test('schedules that fall due on the same date get their own invoice numbers', function () {
    $schedules = collect([deliverySchedule($this), deliverySchedule($this), deliverySchedule($this)]);

    artisan('recurring-invoices:generate')->assertSuccessful();

    $invoices = Invoice::query()->whereIn('recurring_invoice_id', $schedules->pluck('id'))->get();
    expect($invoices)->toHaveCount(3)
        ->and($invoices->pluck('invoice_number')->unique())->toHaveCount(3)
        ->and($invoices->pluck('invoice_date')->unique())->toHaveCount(1);
});

test('an invoice can be created now without moving the next run', function () {
    $schedule = deliverySchedule($this, ['send_automatically' => true, 'next_invoice_at' => '2026-07-01 00:00:00']);

    $this->postJson("/api/v1/recurring-invoices/{$schedule->id}/actions", ['action' => 'create_now'])
        ->assertOk()
        ->assertJsonCount(1, 'data.invoices')
        ->assertJsonPath('data.status', RecurringInvoice::ACTIVE);

    $invoice = Invoice::query()->where('recurring_invoice_id', $schedule->id)->sole();
    expect($invoice->invoice_date)->toBe('2026-06-15')
        ->and($invoice->status)->toBe(Invoice::STATUS_SENT)
        ->and($schedule->fresh()->next_invoice_at)->toBe('2026-07-01 00:00:00');
    Http::assertSentCount(1);

    Carbon::setTestNow('2026-07-01 00:01:00');
    artisan('recurring-invoices:generate')->assertSuccessful();
    expect(Invoice::query()->where('recurring_invoice_id', $schedule->id)->count())->toBe(2);
});

test('a paused schedule can create one now and stays paused', function () {
    $schedule = deliverySchedule($this, ['status' => RecurringInvoice::ON_HOLD]);

    $this->postJson("/api/v1/recurring-invoices/{$schedule->id}/actions", ['action' => 'create_now'])
        ->assertOk()
        ->assertJsonPath('data.status', RecurringInvoice::ON_HOLD);
});

test('creating one now counts toward the limit, and stops at it', function () {
    $schedule = deliverySchedule($this, ['limit_by' => RecurringInvoice::COUNT, 'limit_count' => 1, 'next_invoice_at' => '2026-07-01 00:00:00']);
    $url = "/api/v1/recurring-invoices/{$schedule->id}/actions";

    $this->postJson($url, ['action' => 'create_now'])->assertOk()->assertJsonPath('data.status', RecurringInvoice::COMPLETED);
    $this->postJson($url, ['action' => 'create_now'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.recurring_invoice.0', 'recurring_invoice_limit_reached');

    expect(Invoice::query()->where('recurring_invoice_id', $schedule->id)->count())->toBe(1);
});
