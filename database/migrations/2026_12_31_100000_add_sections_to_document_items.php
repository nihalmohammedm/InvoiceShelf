<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoice_items', 'estimate_items'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('section_heading')->nullable();
                $blueprint->boolean('divider_before')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['invoice_items', 'estimate_items'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn(['section_heading', 'divider_before']);
            });
        }
    }
};
