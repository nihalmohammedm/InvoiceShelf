<?php

namespace App\Domains\Sales\Http\Controllers\Company;

use App\Domains\Projects\Application\TimeEntryService;
use App\Domains\Projects\Models\TimeEntry;
use App\Domains\Purchases\Models\Bill;
use App\Domains\Purchases\Models\Expense;
use App\Domains\Sales\Application\CreditNoteService;
use App\Domains\Sales\Application\InvoiceService;
use App\Domains\Sales\Http\Requests\ChangeInvoiceStatusRequest;
use App\Domains\Sales\Http\Requests\CreateCreditNoteRequest;
use App\Domains\Sales\Http\Requests\DeleteInvoiceRequest;
use App\Domains\Sales\Http\Requests\InvoicesRequest;
use App\Domains\Sales\Http\Requests\RestoreInvoiceRequest;
use App\Domains\Sales\Http\Requests\SendInvoiceRequest;
use App\Domains\Sales\Http\Resources\CreditNoteResource;
use App\Domains\Sales\Http\Resources\EstimateResource;
use App\Domains\Sales\Http\Resources\InvoiceResource;
use App\Domains\Sales\Jobs\GenerateInvoicePdfJob;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use App\Platform\Http\Controller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Company-scoped invoice endpoints: listing, the write surface, bulk removal,
 * mailing, cloning, conversion to an estimate, credit notes, and the status
 * transitions.
 */
class InvoicesController extends Controller
{
    public function __construct(
        private readonly InvoiceService $invoiceService,
        private readonly CreditNoteService $creditNoteService,
        private readonly TimeEntryService $timeEntries,
    ) {}

    /**
     * Paginated invoices of the active company, newest first.
     *
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Invoice::class);

        // The deleted invoices are only for those who may delete them.
        if ($request->input('trashed') === 'only') {
            $this->authorize('delete multiple invoices');
        }

        $limit = $request->input('limit', 10);
        $filters = $request->all();

        // creditNotes drives the "cancelled" badge on every row, so it is
        // eager-loaded (two columns) rather than probed per row.
        $invoices = Invoice::query()
            ->whereCompany()
            ->applyFilters($filters)
            ->with(['customer', 'creditNotes:id,related_invoice_id,invoice_number,total'])
            ->latest()
            ->paginateData($limit);

        return InvoiceResource::collection($invoices)
            ->additional([
                'meta' => [
                    'invoice_total_count' => Invoice::query()->whereCompany()->count(),
                ],
            ]);
    }

    /**
     * Persist a new invoice, optionally mail it straight away, and queue its
     * PDF render.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function store(InvoicesRequest $request)
    {
        $this->authorize('create', Invoice::class);

        $invoice = $this->invoiceService->create(
            attributes: $request->getInvoicePayload(),
            items: $request->input('items'),
            taxes: $request->has('taxes') ? $request->input('taxes') : null,
            customFields: $this->customFields($request),
        );

        $this->syncTime($request, $invoice);

        if ($request->exists('invoiceSend')) {
            $this->invoiceService->send($invoice, $request->only(['subject', 'body']));
        }

        dispatch(new GenerateInvoicePdfJob($invoice));

        return InvoiceResource::make($invoice);
    }

    /**
     * One invoice, loaded with what its detail page reads.
     *
     * @return JsonResponse
     */
    public function show(Request $request, Invoice $invoice)
    {
        $this->authorize('view', $invoice);

        if ($invoice->isCreditNote()) {
            return new CreditNoteResource($invoice->load('relatedInvoice'));
        }

        // Feeds the credit-note banner on the detail page: how much of the
        // invoice has been credited, and how much of each line, so the partial
        // credit form can offer the remaining quantities.
        $invoice->load([
            'creditNotes:id,related_invoice_id,invoice_number,total',
            'creditNotes.items:id,invoice_id,source_invoice_item_id,quantity',
            'allocations.payment',
        ]);

        // The costs linked to the invoice are shown only to someone who may
        // see them; a viewer of invoices alone gets none of their figures.
        $user = $request->user();
        $mayViewExpenses = $user->can('viewAny', Expense::class);
        $mayViewBills = $user->can('viewAny', Bill::class);

        if ($mayViewExpenses || $mayViewBills) {
            $invoice->setRelation('expenses', $mayViewExpenses ? $invoice->expenses()->get() : new Collection);
            $invoice->setRelation('bills', $mayViewBills ? $invoice->bills()->get() : new Collection);
        }

        // Which logged time the invoice bills, for the form to send back on save.
        if ($user->can('viewAny', TimeEntry::class)) {
            $invoice->setRelation('timeEntries', $invoice->timeEntries()->get(['id', 'invoice_id']));
        }

        return new InvoiceResource($invoice);
    }

    /**
     * Overwrite an invoice, lines and taxes included, and re-render its PDF.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function update(InvoicesRequest $request, Invoice $invoice)
    {
        $this->authorize('update', $invoice);

        $invoice = $this->invoiceService->update(
            invoice: $invoice,
            attributes: $request->getInvoicePayload(),
            items: $request->input('items'),
            taxes: $request->has('taxes') ? $request->input('taxes') : null,
            customFields: $this->customFields($request),
        );

        $this->syncTime($request, $invoice);

        dispatch(new GenerateInvoicePdfJob($invoice, true));

        return InvoiceResource::make($invoice);
    }

    /**
     * Bulk removal. Ids outside the active company are silently skipped.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function delete(DeleteInvoiceRequest $request)
    {
        $this->authorize('delete multiple invoices');

        $ids = Invoice::whereCompany()
            ->whereIn('id', $request->ids)
            ->pluck('id');

        $this->invoiceService->delete($ids);

        return response()->json(['success' => true]);
    }

    /**
     * Bring deleted invoices back. Ids that are not deleted invoices of the
     * active company are silently skipped.
     *
     * @return JsonResponse
     */
    public function restore(RestoreInvoiceRequest $request)
    {
        $this->authorize('delete multiple invoices');

        $ids = Invoice::onlyTrashed()
            ->whereCompany()
            ->whereIn('id', $request->input('ids'))
            ->pluck('id');

        $this->invoiceService->restore($ids);

        return response()->json(['success' => true]);
    }

    public function send(SendInvoiceRequest $request, Invoice $invoice)
    {
        $this->authorize('send invoice', $invoice);

        $this->invoiceService->sendFromDialog($invoice, $request->all());

        return response()->json(['success' => true]);
    }

    public function clone(Request $request, Invoice $invoice)
    {
        $this->authorize('view', $invoice);
        $this->authorize('create', Invoice::class);

        // Cloning a credit note would mint a positive invoice out of a reversal
        // document. Domain rule violation (422), not an authorization failure.
        if ($invoice->isCreditNote()) {
            throw ValidationException::withMessages([
                'invoice' => ['a_credit_note_cannot_be_cloned'],
            ]);
        }

        $newInvoice = $this->invoiceService->clone($invoice);

        return new InvoiceResource($newInvoice);
    }

    public function convertToEstimate(Request $request, Invoice $invoice)
    {
        // Authorize access to the source invoice (tenant isolation) in addition
        // to the ability to create an estimate.
        $this->authorize('view', $invoice);
        $this->authorize('create', Estimate::class);

        // Same reason as clone(): the conversion copies the amounts unnegated,
        // so a credit note would become a positive estimate.
        if ($invoice->isCreditNote()) {
            throw ValidationException::withMessages([
                'invoice' => ['a_credit_note_cannot_be_converted_to_an_estimate'],
            ]);
        }

        $estimate = $this->invoiceService->convertToEstimate($invoice);

        return new EstimateResource($estimate);
    }

    public function createCreditNote(CreateCreditNoteRequest $request, Invoice $invoice)
    {
        $this->authorize('create credit note', $invoice);

        // A credit note can only reverse a real invoice, never another credit
        // note. This is a domain rule (422), not an authorization failure (403).
        if ($invoice->isCreditNote()) {
            throw ValidationException::withMessages([
                'invoice' => ['a_credit_note_cannot_be_created_from_a_credit_note'],
            ]);
        }

        // A draft was never issued, so there is nothing to reverse: edit or
        // delete it instead.
        if ($invoice->status === Invoice::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'invoice' => ['a_draft_invoice_cannot_be_credited'],
            ]);
        }

        // How much of the invoice is still creditable, and whether the credit
        // fits inside its unpaid balance, is decided by the service under a row
        // lock. Guarding it here would race.
        $creditNote = $this->creditNoteService->create(
            $invoice,
            $request->input('items', []),
            $request->input('reason')
        );

        GenerateInvoicePdfJob::dispatch($creditNote);

        // The original's own PDF changed too: its balance moved and it now
        // carries the cancellation banner, so the stored file is replaced.
        GenerateInvoicePdfJob::dispatch($invoice->fresh(), true);

        return (new CreditNoteResource($creditNote))
            ->response()
            ->setStatusCode(201);
    }

    public function changeStatus(ChangeInvoiceStatusRequest $request, Invoice $invoice)
    {
        $this->authorize('send invoice', $invoice);

        $this->invoiceService->changeStatus($invoice, $request->status);

        return response()->json(['success' => true]);
    }

    /**
     * Tie the logged time the form names to the invoice. A form that does not
     * send the list (an older client, a tool) leaves the invoice's time alone.
     */
    private function syncTime(InvoicesRequest $request, Invoice $invoice): void
    {
        if ($request->has('time_entry_ids')) {
            $this->timeEntries->syncInvoice($invoice, $request->input('time_entry_ids'));
        }
    }

    private function customFields(InvoicesRequest $request): ?iterable
    {
        $customFields = $request->input('customFields');

        return is_iterable($customFields) ? $customFields : null;
    }
}
