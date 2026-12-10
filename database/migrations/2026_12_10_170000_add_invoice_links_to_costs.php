<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Connects the money going out to the invoice it was spent for: an expense or a
 * bill names its invoice, and an invoice line can say which expense or bill it
 * re-bills. Plain indexed columns, no database foreign keys, like every other
 * reference in the schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['expenses', 'bills'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'invoice_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->unsignedInteger('invoice_id')->nullable()->index();
                });
            }
        }

        Schema::table('invoice_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('invoice_items', 'expense_id')) {
                $table->unsignedInteger('expense_id')->nullable()->index();
            }

            if (! Schema::hasColumn('invoice_items', 'bill_id')) {
                $table->unsignedInteger('bill_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        foreach (['expenses', 'bills'] as $tableName) {
            if (Schema::hasColumn($tableName, 'invoice_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropIndex(['invoice_id']);
                    $table->dropColumn('invoice_id');
                });
            }
        }

        Schema::table('invoice_items', function (Blueprint $table): void {
            foreach (['expense_id', 'bill_id'] as $column) {
                if (Schema::hasColumn('invoice_items', $column)) {
                    $table->dropIndex([$column]);
                    $table->dropColumn($column);
                }
            }
        });
    }
};
