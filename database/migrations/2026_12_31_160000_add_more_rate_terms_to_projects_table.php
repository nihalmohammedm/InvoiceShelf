<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * More of what a project's agreement says about price: the least hours
 * charged, the hourly price of weekend work (minor units of the project's
 * currency), and the monthly percentage added to a late payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->decimal('minimum_hours', 6, 2)->nullable();
            $table->unsignedBigInteger('weekend_rate')->nullable();
            $table->decimal('late_fee_percent', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn(['minimum_hours', 'weekend_rate', 'late_fee_percent']);
        });
    }
};
