<?php

namespace App\Domains\Sales\Http\Controllers\Company;

use App\Domains\Purchases\Models\Bill;
use App\Domains\Purchases\Models\Expense;
use App\Domains\Sales\Application\InvoiceCostLinkService;
use App\Domains\Sales\Http\Requests\InvoiceCostLinkRequest;
use App\Domains\Sales\Models\Invoice;
use App\Platform\Http\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Attach existing expenses and bills to an invoice from the invoice's side, or
 * detach them. The cost forms do the same through their own invoice field.
 */
class InvoiceCostLinksController extends Controller
{
    public function __construct(private readonly InvoiceCostLinkService $links) {}

    /**
     * Attach a cost of the active company that nothing else claims.
     */
    public function store(InvoiceCostLinkRequest $request, Invoice $invoice): JsonResponse
    {
        $this->authorize('view', $invoice);

        $cost = $this->cost($request->input('type'), (int) $request->input('id'));
        $this->authorize('update', $cost);

        $this->links->link($invoice, $cost);

        return response()->json(['success' => true]);
    }

    /**
     * Detach a cost that is not billed on the invoice.
     */
    public function destroy(Request $request, Invoice $invoice, string $type, int $id): JsonResponse
    {
        abort_unless(in_array($type, ['expense', 'bill'], true), 404);

        $this->authorize('view', $invoice);

        $cost = $this->cost($type, $id);
        $this->authorize('update', $cost);

        $this->links->unlink($invoice, $cost);

        return response()->json(['success' => true]);
    }

    private function cost(string $type, int $id): Expense|Bill
    {
        return $type === 'bill'
            ? Bill::query()->forCompany((int) request()->header('company'))->findOrFail($id)
            : Expense::query()->whereCompany()->findOrFail($id);
    }
}
