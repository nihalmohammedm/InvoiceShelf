<?php

namespace App\Adapters\Contacts;

use App\Domains\Contacts\Contracts\CustomerDataPurger;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Projects\Models\Project;
use App\Domains\Projects\Models\TimeEntry;
use App\Domains\Receivables\Models\PaymentAllocation;
use App\Domains\Purchases\Models\Bill;
use App\Domains\Purchases\Models\Expense;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Database\Eloquent\Model;

class EloquentCustomerDataPurger implements CustomerDataPurger
{
    public function purge(Customer $customer): void
    {
        $customer->estimates->each(function (Model $estimate): void {
            $this->clearDocumentData($estimate);
            $estimate->delete();
        });

        PaymentAllocation::query()
            ->whereIn('payment_id', $customer->payments()->select('id'))
            ->delete();
        $customer->payments->each->delete();

        $invoiceIds = $customer->invoices()->withTrashed()->pluck('id');
        $customer->invoices()->withTrashed()->get()->each(function (Invoice $invoice): void {
            $this->clearDocumentData($invoice);
            $invoice->transactions()->delete();
            $invoice->reminders()->delete();
            $invoice->forceDelete();
        });
        Invoice::withTrashed()->whereIn('related_invoice_id', $invoiceIds)->update(['related_invoice_id' => null]);

        // Costs of other customers that were linked to a purged invoice lose the link.
        Expense::query()->whereIn('invoice_id', $invoiceIds)->update(['invoice_id' => null]);
        Bill::query()->whereIn('invoice_id', $invoiceIds)->update(['invoice_id' => null]);

        $customer->expenses->each->delete();

        Agreement::query()->where('customer_id', $customer->id)->delete();

        $projectIds = Project::withTrashed()->where('customer_id', $customer->id)->pluck('id');
        TimeEntry::query()->whereIn('project_id', $projectIds)->delete();
        Project::withTrashed()->whereIn('id', $projectIds)->forceDelete();

        $customer->recurringInvoices->each(function (Model $recurringInvoice): void {
            $this->clearDocumentData($recurringInvoice);
            $recurringInvoice->occurrences()->delete();
            $recurringInvoice->delete();
        });
    }

    private function clearDocumentData(Model $document): void
    {
        $document->items->each(function (Model $item): void {
            $item->taxes()->delete();
            $item->delete();
        });

        $document->taxes()->delete();
    }
}
