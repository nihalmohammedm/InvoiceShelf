<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Projects: the piece of freelance work a customer is billed for. Plain
 * indexed columns, no database foreign keys, like every other reference in
 * the schema. An invoice names the project it bills through `project_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('projects')) {
            Schema::create('projects', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('customer_id')->index();
                $table->unsignedInteger('creator_id')->nullable();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('billing_type', 20)->default('hourly');
                $table->unsignedBigInteger('rate')->nullable();
                $table->unsignedInteger('currency_id')->nullable();
                $table->unsignedInteger('unit_id')->nullable();
                $table->unsignedBigInteger('budget_amount')->nullable();
                $table->string('status', 20)->default('active');
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasColumn('invoices', 'project_id')) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->unsignedInteger('project_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoices', 'project_id')) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->dropIndex(['project_id']);
                $table->dropColumn('project_id');
            });
        }

        Schema::dropIfExists('projects');
    }
};
