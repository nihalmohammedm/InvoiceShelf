<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A zero-total invoice owes nothing and can never receive a payment, so it
     * is closed out as paid. Mirrors Invoice::getInvoiceStatusByAmount(0), which
     * new invoices now go through on creation. Credit notes are left alone.
     * Uses the query builder with literal values so it does not depend on the
     * model, and includes soft-deleted rows so a restore stays consistent.
     */
    public function up(): void
    {
        DB::table('invoices')
            ->where('type', 'INVOICE')
            ->where('total', 0)
            ->where(fn ($q) => $q->where('paid_status', '!=', 'PAID')->orWhereNull('paid_status'))
            ->update([
                'status' => 'COMPLETED',
                'paid_status' => 'PAID',
                'overdue' => false,
                'due_amount' => 0,
                'base_due_amount' => 0,
            ]);
    }

    /**
     * Not reversible: the previous statuses are not recorded.
     */
    public function down(): void {}
};
