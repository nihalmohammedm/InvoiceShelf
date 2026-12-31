<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A line's price can be typed in another currency than the document's and is
 * stored converted. These keep what was typed and in which currency, so the
 * form can show it again; null on a line priced in the document's own currency.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoice_items', 'estimate_items'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->bigInteger('entry_price')->nullable();
                $blueprint->unsignedInteger('entry_currency_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['invoice_items', 'estimate_items'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropIndex(['entry_currency_id']);
                $blueprint->dropColumn(['entry_price', 'entry_currency_id']);
            });
        }
    }
};
