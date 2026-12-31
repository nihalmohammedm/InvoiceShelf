<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A consumable is a line billed at cost and passed straight on, such as a
 * server or a domain: the studio earns nothing on it. The flag lets a project
 * split an estimate's total into consumables and the studio's own earning.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoice_items', 'estimate_items'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->boolean('is_consumable')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['invoice_items', 'estimate_items'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('is_consumable');
            });
        }
    }
};
