<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a project's agreement says about price beyond its rate: the most hours
 * charged in a day, the surcharge for rushed work, and the hourly price of
 * work outside the scope (minor units of the project's currency).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->decimal('daily_hour_limit', 4, 2)->nullable();
            $table->decimal('rush_fee_percent', 5, 2)->nullable();
            $table->unsignedBigInteger('out_of_scope_rate')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn(['daily_hour_limit', 'rush_fee_percent', 'out_of_scope_rate']);
        });
    }
};
