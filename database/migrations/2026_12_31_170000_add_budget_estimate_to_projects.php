<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a project's budget was worked out from: the hours each stage takes (or
 * the project as a whole, without stages), the hourly rate they are priced at
 * when the project's own rate is not hourly, the costs passed on, the buffer,
 * the number of retainer periods, and the exchange rate into the company's
 * currency. Money is in minor units of the project's currency.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_milestones', function (Blueprint $table): void {
            $table->decimal('estimated_hours', 7, 2)->nullable();
        });

        Schema::table('projects', function (Blueprint $table): void {
            $table->decimal('budget_hours', 7, 2)->nullable();
            $table->unsignedBigInteger('budget_hourly_rate')->nullable();
            $table->unsignedBigInteger('budget_costs')->nullable();
            $table->decimal('budget_buffer_percent', 5, 2)->nullable();
            $table->unsignedInteger('budget_periods')->nullable();
            $table->decimal('budget_exchange_rate', 19, 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn([
                'budget_hours', 'budget_hourly_rate', 'budget_costs',
                'budget_buffer_percent', 'budget_periods', 'budget_exchange_rate',
            ]);
        });

        Schema::table('project_milestones', function (Blueprint $table): void {
            $table->dropColumn('estimated_hours');
        });
    }
};
