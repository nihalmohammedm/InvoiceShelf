<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Invoices made by a recurring invoice kept a fixed discount as it was typed
 * (50) instead of in minor units (5000), so editing one showed 0.50 and saving
 * it changed the total. `discount_val` was always right. Only rows that are out
 * by exactly that factor are corrected.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->correct(DB::table('invoices')->whereNotNull('recurring_invoice_id'));

        $this->correct(
            DB::table('invoice_items')->whereIn(
                'invoice_id',
                DB::table('invoices')->whereNotNull('recurring_invoice_id')->select('id'),
            ),
        );
    }

    public function down(): void
    {
        // The corrected values are what every other invoice holds; keep them.
    }

    private function correct(Builder $rows): void
    {
        $rows->where('discount_type', 'fixed')
            ->where('discount', '>', 0)
            ->whereRaw('discount * 100 = discount_val')
            ->update(['discount' => DB::raw('discount_val')]);
    }
};
