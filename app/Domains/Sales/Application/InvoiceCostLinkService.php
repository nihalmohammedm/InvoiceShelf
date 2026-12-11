<?php

namespace App\Domains\Sales\Application;

use App\Domains\Purchases\Models\Bill;
use App\Domains\Purchases\Models\Expense;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Validation\ValidationException;

/**
 * Connects an existing expense or bill to an invoice, and takes it off again.
 * The link lives on the cost (`invoice_id`); a cost serves one invoice.
 */
class InvoiceCostLinkService
{
    /**
     * Attach a cost that is not linked to any invoice yet.
     *
     * @throws ValidationException
     */
    public function link(Invoice $invoice, Expense|Bill $cost): void
    {
        if ($cost->invoice_id !== null && (int) $cost->invoice_id !== $invoice->id) {
            throw ValidationException::withMessages([
                'id' => ['cost_linked_to_another_invoice'],
            ]);
        }

        $cost->update(['invoice_id' => $invoice->id]);
    }

    /**
     * Detach a cost. A cost that a line of the invoice already re-bills stays
     * attached: take the line off the invoice first.
     *
     * @throws ValidationException
     */
    public function unlink(Invoice $invoice, Expense|Bill $cost): void
    {
        if ((int) $cost->invoice_id !== $invoice->id) {
            throw ValidationException::withMessages([
                'id' => ['cost_not_linked_to_invoice'],
            ]);
        }

        $column = $cost instanceof Bill ? 'bill_id' : 'expense_id';

        if ($invoice->items()->where($column, $cost->id)->exists()) {
            throw ValidationException::withMessages([
                'id' => ['linked_cost_is_billed'],
            ]);
        }

        $cost->update(['invoice_id' => null]);
    }
}
