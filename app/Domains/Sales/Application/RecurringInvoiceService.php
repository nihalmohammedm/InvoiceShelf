<?php

namespace App\Domains\Sales\Application;

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Metadata\Contracts\CustomFieldValueWriter;
use App\Domains\Metadata\Models\CustomField;
use App\Domains\Sales\Contracts\DocumentExchangeRateRecorder;
use App\Domains\Sales\Events\RecurringInvoiceFailed;
use App\Domains\Sales\Events\RecurringInvoiceGenerated;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\RecurringInvoice;
use App\Platform\Pdf\Rendering\ResponseStream;
use App\Support\MoneyConversion;
use App\Support\PublicToken;
use App\Support\Recurrence\Cadence;
use App\Support\Recurrence\RecurrenceRunner;
use App\Support\Recurrence\ScheduleState;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class RecurringInvoiceService
{
    public function __construct(
        private readonly DocumentItemService $documentItemService,
        private readonly InvoiceService $invoiceService,
        private readonly CustomFieldValueWriter $customFieldValueWriter,
        private readonly DocumentExchangeRateRecorder $exchangeRateRecorder,
        private readonly RecurrenceRunner $runner,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>|null  $taxes
     */
    public function create(
        array $attributes,
        array $items,
        ?array $taxes = null,
        ?iterable $customFields = null,
    ): RecurringInvoice {
        $recurringInvoice = RecurringInvoice::create($attributes);

        $companyCurrency = CompanySetting::getSetting('currency', $recurringInvoice->company_id);

        if ((string) $recurringInvoice['currency_id'] !== $companyCurrency) {
            $this->exchangeRateRecorder->record($recurringInvoice);
        }

        $this->documentItemService->createItems($recurringInvoice, $items);

        if ($taxes) {
            $this->documentItemService->createTaxes($recurringInvoice, $taxes);
        }

        if ($customFields) {
            $this->customFieldValueWriter->attach($recurringInvoice, $customFields);
        }

        return $recurringInvoice;
    }

    /**
     * Save changes to a schedule.
     *
     * The creator stays whoever set the schedule up. The next run stays where
     * it was unless the frequency or the start date changed: the form sends
     * one counted from the start date, and taking it would bill the latest
     * period again. A changed cadence carries on from now (or from a start
     * date still ahead); a schedule made active again, from paused or
     * completed, carries on from today; raising a limit reactivates a
     * completed one. Saving clears the last failure, so the next run tries
     * again straight away.
     */
    public function update(
        RecurringInvoice $recurringInvoice,
        array $attributes,
        array $items,
        ?array $taxes = null,
        ?iterable $customFields = null,
    ): RecurringInvoice {
        $cadenceChanged = $this->cadenceChanged($recurringInvoice, $attributes);

        $recurringInvoice->fill(Arr::except($attributes, ['next_invoice_at', 'creator_id']));
        $recurringInvoice->last_error = null;

        if ($cadenceChanged) {
            $recurringInvoice->next_invoice_at = RecurringInvoice::getNextInvoiceDate(
                $recurringInvoice->frequency,
                $recurringInvoice->nextRunCountsFrom(),
                $recurringInvoice->companyTimeZone(),
                $recurringInvoice->startDate(),
            );
        }

        ScheduleState::afterEdit($recurringInvoice, $cadenceChanged);
        $recurringInvoice->save();
        $this->runner->forgetFailure($recurringInvoice);

        $companyCurrency = CompanySetting::getSetting('currency', $recurringInvoice->company_id);

        if ((string) $attributes['currency_id'] !== $companyCurrency) {
            $this->exchangeRateRecorder->record($recurringInvoice);
        }

        // Answers to item-level custom fields have no cascade of their own,
        // so they are cleared row by row before the items are replaced.
        foreach ($recurringInvoice->items as $lineItem) {
            foreach ($lineItem->fields()->get() as $answer) {
                $answer->delete();
            }
        }

        $recurringInvoice->items()->delete();
        $this->documentItemService->createItems($recurringInvoice, $items);

        $recurringInvoice->taxes()->delete();
        if ($taxes) {
            $this->documentItemService->createTaxes($recurringInvoice, $taxes);
        }

        if ($customFields) {
            $this->customFieldValueWriter->update($recurringInvoice, $customFields);
        }

        return $recurringInvoice;
    }

    /**
     * Whether a save changes when the schedule runs.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function cadenceChanged(RecurringInvoice $recurringInvoice, array $attributes): bool
    {
        if (array_key_exists('frequency', $attributes) && $attributes['frequency'] !== $recurringInvoice->frequency) {
            return true;
        }

        if (! array_key_exists('starts_at', $attributes)) {
            return false;
        }

        return $recurringInvoice->starts_at === null
            || ! Carbon::parse($attributes['starts_at'])->equalTo(Carbon::parse($recurringInvoice->starts_at));
    }

    /**
     * Pause a schedule, or resume one. A resumed schedule skips the runs that
     * fell while it was paused, but keeps today's if it has not been made.
     */
    public function act(RecurringInvoice $recurringInvoice, string $action): RecurringInvoice
    {
        return DB::transaction(function () use ($recurringInvoice, $action): RecurringInvoice {
            $schedule = RecurringInvoice::query()->whereKey($recurringInvoice->id)->lockForUpdate()->firstOrFail();

            if ($action === 'pause') {
                $this->ensure($schedule->status === RecurringInvoice::ACTIVE, 'recurring_invoice_not_active');
                $schedule->status = RecurringInvoice::ON_HOLD;
            } else {
                $this->ensure($schedule->status === RecurringInvoice::ON_HOLD, 'recurring_invoice_not_paused');
                $schedule->status = RecurringInvoice::ACTIVE;
                ScheduleState::restartFromToday($schedule);
                ScheduleState::settle($schedule);
            }

            $schedule->save();

            return $schedule;
        });
    }

    public function delete(Collection $ids): bool
    {
        foreach ($ids as $id) {
            $recurringInvoice = RecurringInvoice::find($id);

            // Invoices already generated outlive their template; all they lose
            // is the link back to it.
            $generated = $recurringInvoice->invoices();

            if ($generated->exists()) {
                $generated->update(['recurring_invoice_id' => null]);
            }

            $lineItems = $recurringInvoice->items();

            if ($lineItems->exists()) {
                // Same reason as in update(): a bulk delete never reaches the
                // per-row hook that would clear each line's answers.
                foreach ($recurringInvoice->items as $lineItem) {
                    foreach ($lineItem->fields()->get() as $answer) {
                        $answer->delete();
                    }
                }

                $lineItems->delete();
            }

            if ($recurringInvoice->taxes()->exists()) {
                $recurringInvoice->taxes()->delete();
            }

            $recurringInvoice->occurrences()->delete();
            $recurringInvoice->delete();
        }

        return true;
    }

    /**
     * Generate every invoice the active schedules have fallen due for, each
     * dated its scheduled day where the company is. The scheduled command runs
     * this; see RecurrenceRunner for the locking and retry rules.
     *
     * @return int the invoices generated
     */
    public function generateDue(): int
    {
        return $this->runner->run(
            RecurringInvoice::query(),
            fn (RecurringInvoice $schedule, string $date, CarbonImmutable $at) => $this->createInvoiceFromRecurring($schedule, $date, $at),
            fn (RecurringInvoice $schedule, Throwable $error) => $this->failed($schedule, $error),
        );
    }

    /**
     * Generate one invoice from a schedule now, dated today where the company
     * is, if the schedule has started and has not reached its limit. A
     * schedule at its limit is marked completed instead.
     */
    public function generateInvoice(RecurringInvoice $recurringInvoice): void
    {
        if (Carbon::now()->lessThan($recurringInvoice->starts_at)) {
            return;
        }

        $today = Cadence::localDate(Carbon::now(), $recurringInvoice->scheduleTimeZone());

        if (RecurrenceRunner::limitReached($recurringInvoice, $today)) {
            $recurringInvoice->markStatusAsCompleted();

            return;
        }

        DB::transaction(function () use ($recurringInvoice, $today): void {
            $this->createInvoiceFromRecurring($recurringInvoice, $today, CarbonImmutable::now());
            $recurringInvoice->save();
        });
    }

    /**
     * Make one extra invoice now because someone asked for it, dated today
     * where the company is. It is sent and announced like any other run and
     * counts toward the limit, but the next run stays where it was. A paused
     * schedule, or one that has not started yet, can make one too.
     *
     * @throws ValidationException when the limit is used up or the template no longer holds
     */
    public function createNow(RecurringInvoice $recurringInvoice): RecurringInvoice
    {
        return DB::transaction(function () use ($recurringInvoice): RecurringInvoice {
            $schedule = RecurringInvoice::query()->whereKey($recurringInvoice->id)->lockForUpdate()->firstOrFail();
            $today = Cadence::localDate(Carbon::now(), $schedule->scheduleTimeZone());

            $this->ensure(
                $schedule->status !== RecurringInvoice::COMPLETED && ! RecurrenceRunner::limitReached($schedule, $today),
                'recurring_invoice_limit_reached',
            );

            $this->createInvoiceFromRecurring($schedule, $today, CarbonImmutable::now());
            ScheduleState::settle($schedule);
            $schedule->save();

            return $schedule;
        });
    }

    /**
     * The PDF of the next invoice as the schedule stands now, dated its next
     * run (today, once the schedule has completed).
     *
     * It is built exactly as a run builds it and then rolled back, so nothing
     * is kept, sent or announced and no invoice number is used up. The number
     * is left out: two schedules would both show the same next free one.
     *
     * @throws ValidationException when a run would fail, with the same reason
     */
    public function preview(RecurringInvoice $recurringInvoice): ResponseStream
    {
        $upcoming = $recurringInvoice->status === RecurringInvoice::COMPLETED ? null : $recurringInvoice->next_invoice_at;
        $date = Cadence::localDate($upcoming ?? Carbon::now(), $recurringInvoice->scheduleTimeZone());

        DB::beginTransaction();

        try {
            $invoice = $this->buildInvoice($recurringInvoice, $date)->fresh();
            $invoice->invoice_number = __('pdf_invoice_number_preview');

            return $this->invoiceService->getPdfData($invoice);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Make and log the invoice for one run, inside the runner's transaction.
     *
     * A run already logged for its moment is not made again. The run is
     * logged, so it counts toward the limit even if its invoice is deleted
     * later.
     */
    private function createInvoiceFromRecurring(RecurringInvoice $recurringInvoice, string $date, CarbonImmutable $at): void
    {
        $scheduledAt = $at->setTimezone(config('app.timezone', 'UTC'))->format('Y-m-d H:i:s');

        if ($recurringInvoice->occurrences()->where('scheduled_at', $scheduledAt)->exists()) {
            return;
        }

        $invoice = $this->buildInvoice($recurringInvoice, $date);

        $recurringInvoice->occurrences()->create([
            'company_id' => $recurringInvoice->company_id,
            'scheduled_for' => $date,
            'scheduled_at' => $scheduledAt,
            'record_type' => $invoice->getMorphClass(),
            'record_id' => $invoice->getKey(),
        ]);

        $recurringInvoice->last_error = null;

        // Sent once the invoice is committed, so a rolled-back run mails nothing.
        if ($recurringInvoice->send_automatically) {
            DB::afterCommit(fn () => $this->sendToCustomer($recurringInvoice, $invoice));
        }

        DB::afterCommit(fn () => RecurringInvoiceGenerated::dispatch(
            (int) $recurringInvoice->id,
            (int) $invoice->id,
            (int) $recurringInvoice->company_id,
        ));
    }

    /**
     * The invoice for one run, dated the given day, with its due date counted
     * from that day. The template is checked first, so a customer or a required
     * field that went away fails with a reason instead of writing an invoice.
     */
    private function buildInvoice(RecurringInvoice $recurringInvoice, string $date): Invoice
    {
        $customer = $this->checkTemplate($recurringInvoice);

        $serial = (new SerialNumberService)
            ->setModel(new Invoice)
            ->setCompany($recurringInvoice->company_id)
            ->setCustomer($recurringInvoice->customer_id)
            ->setSequenceScope(['type' => Invoice::TYPE_INVOICE])
            ->setNextNumbers();

        $days = intval(CompanySetting::getSetting('invoice_due_date_days', $recurringInvoice->company_id));

        if (! $days || $days == 'null') {
            $days = 7;
        }

        $newInvoice['creator_id'] = $recurringInvoice->creator_id;
        $newInvoice['invoice_date'] = $date;
        $newInvoice['due_date'] = Carbon::parse($date)->addDays($days)->toDateString();
        $newInvoice['status'] = Invoice::STATUS_DRAFT;
        $newInvoice['company_id'] = $recurringInvoice->company_id;
        $newInvoice['paid_status'] = Invoice::STATUS_UNPAID;
        $newInvoice['sub_total'] = $recurringInvoice->sub_total;
        $newInvoice['tax_per_item'] = $recurringInvoice->tax_per_item;
        $newInvoice['tax_included'] = $recurringInvoice->tax_included;
        $newInvoice['discount_per_item'] = $recurringInvoice->discount_per_item;
        $newInvoice['tax'] = $recurringInvoice->tax;
        $newInvoice['total'] = $recurringInvoice->total;
        $newInvoice['customer_id'] = $recurringInvoice->customer_id;
        $newInvoice['currency_id'] = $customer->currency_id;
        $newInvoice['template_name'] = $recurringInvoice->template_name;
        $newInvoice['due_amount'] = $recurringInvoice->total;
        $newInvoice['recurring_invoice_id'] = $recurringInvoice->id;
        $newInvoice['discount_val'] = $recurringInvoice->discount_val;
        $newInvoice['discount'] = $this->invoiceDiscount($recurringInvoice->only(['discount', 'discount_type', 'discount_val']));
        $newInvoice['discount_type'] = $recurringInvoice->discount_type;
        $newInvoice['notes'] = $recurringInvoice->notes;
        $newInvoice['exchange_rate'] = $recurringInvoice->exchange_rate;
        $newInvoice['sales_tax_type'] = $recurringInvoice->sales_tax_type;
        $newInvoice['sales_tax_address_type'] = $recurringInvoice->sales_tax_address_type;
        $newInvoice['base_due_amount'] = MoneyConversion::toBaseMinor($newInvoice['due_amount'], $recurringInvoice->exchange_rate);
        $newInvoice['base_discount_val'] = MoneyConversion::toBaseMinor($recurringInvoice->discount_val, $recurringInvoice->exchange_rate);
        $newInvoice['base_sub_total'] = MoneyConversion::toBaseMinor($recurringInvoice->sub_total, $recurringInvoice->exchange_rate);
        $newInvoice['base_tax'] = MoneyConversion::toBaseMinor($recurringInvoice->tax, $recurringInvoice->exchange_rate);
        $newInvoice['base_total'] = MoneyConversion::toBaseMinor($recurringInvoice->total, $recurringInvoice->exchange_rate);

        // Stamped last: the visible number is rendered from a format that may
        // embed either of the two sequences.
        $newInvoice += [
            'invoice_number' => $serial->getNextNumber(),
            'sequence_number' => $serial->nextSequenceNumber,
            'customer_sequence_number' => $serial->nextCustomerSequenceNumber,
        ];

        $invoice = Invoice::create($newInvoice);
        $invoice->unique_hash = PublicToken::make();
        $invoice->save();

        $recurringInvoice->load('items.taxes');
        $this->documentItemService->createItems($invoice, array_map(
            fn (array $item): array => [...$item, 'discount' => $this->invoiceDiscount($item)],
            $recurringInvoice->items->toArray(),
        ));

        if ($recurringInvoice->taxes()->exists()) {
            $this->documentItemService->createTaxes($invoice, $recurringInvoice->taxes->toArray());
        }

        if ($recurringInvoice->fields()->exists()) {
            $customField = [];

            foreach ($recurringInvoice->fields as $answer) {
                $customField[] = ['id' => $answer->custom_field_id, 'value' => $answer->defaultAnswer];
            }

            $this->customFieldValueWriter->attach($invoice, $customField);
        }

        return $invoice;
    }

    /**
     * A schedule's discount the way an invoice stores it. The schedule keeps a
     * fixed discount as it was typed (50), an invoice keeps it in minor units
     * (5000), which is what `discount_val` holds in both. A percentage is the
     * same number in both.
     *
     * @param  array<string, mixed>  $row  a schedule or one of its lines
     */
    private function invoiceDiscount(array $row): mixed
    {
        return ($row['discount_type'] ?? null) === 'fixed' ? ($row['discount_val'] ?? 0) : ($row['discount'] ?? 0);
    }

    /**
     * Send a generated invoice to the customer, on WhatsApp when that is on and
     * by email otherwise. The invoice is already saved, so a server that is down does not fail the run: the invoice stays
     * a draft and the schedule shows why.
     */
    private function sendToCustomer(RecurringInvoice $recurringInvoice, Invoice $invoice): void
    {
        try {
            $customer = $invoice->customer;

            $this->invoiceService->send($invoice, [
                'body' => CompanySetting::getSetting('invoice_mail_body', $recurringInvoice->company_id),
                'from' => config('mail.from.address'),
                'to' => $customer->email,
                'subject' => trans('invoices')['new_invoice'],
                'invoice' => $invoice->toArray(),
                'customer' => $customer->toArray(),
                'company' => Company::find($invoice->company_id),
            ]);
        } catch (Throwable $error) {
            report($error);
            $this->recordFailure($recurringInvoice, 'recurring_invoice_send_failed');
        }
    }

    /**
     * The customer a run bills, once the template is checked: the customer
     * still belongs to the company, is still billed in the schedule's
     * currency (schedules from before the currency was stored have none), and
     * every required invoice custom field has an answer.
     *
     * @throws ValidationException
     */
    private function checkTemplate(RecurringInvoice $recurringInvoice): Customer
    {
        $customer = Customer::query()
            ->where('company_id', $recurringInvoice->company_id)
            ->find($recurringInvoice->customer_id);

        $this->ensure($customer !== null, 'recurring_invoice_customer_missing');
        $this->ensure(
            $recurringInvoice->currency_id === null || (int) $customer->currency_id === (int) $recurringInvoice->currency_id,
            'recurring_invoice_currency_changed',
        );

        $answered = $recurringInvoice->fields()->get()
            ->filter(fn ($answer) => $answer->defaultAnswer !== null && $answer->defaultAnswer !== '')
            ->pluck('custom_field_id')
            ->all();

        $unanswered = CustomField::query()
            ->where('company_id', $recurringInvoice->company_id)
            ->where('model_type', 'Invoice')
            ->where('is_required', true)
            ->whereNotIn('id', $answered)
            ->exists();

        $this->ensure(! $unanswered, 'recurring_invoice_custom_field_required');

        return $customer;
    }

    /**
     * Note why a run failed on the schedule; the runner tries again later.
     */
    private function failed(RecurringInvoice $recurringInvoice, Throwable $error): void
    {
        if (! $error instanceof ValidationException) {
            report($error);
        }

        $this->recordFailure(
            $recurringInvoice,
            ScheduleState::failureReason($error, 'recurring_invoice_template_invalid', 'recurring_invoice_failed'),
        );
    }

    /**
     * Store a failure reason on the schedule, and announce it when the
     * reason is new.
     */
    private function recordFailure(RecurringInvoice $recurringInvoice, string $reason): void
    {
        $previous = RecurringInvoice::query()->whereKey($recurringInvoice->id)->value('last_error');
        RecurringInvoice::query()->whereKey($recurringInvoice->id)->update(['last_error' => $reason]);

        if ($previous !== $reason) {
            RecurringInvoiceFailed::dispatch((int) $recurringInvoice->id, (int) $recurringInvoice->company_id, $reason);
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensure(bool $condition, string $code): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['recurring_invoice' => [$code]]);
        }
    }
}
