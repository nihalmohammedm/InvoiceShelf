<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Time entries: the hours logged against a project. An entry names the invoice
 * that bills it through `invoice_id` (a plain indexed column, like the links
 * between costs and invoices), so an invoice line can be rebuilt freely
 * without losing track of which entries it covers.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('time_entries')) {
            return;
        }

        Schema::create('time_entries', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('company_id')->index();
            $table->unsignedInteger('project_id')->index();
            $table->unsignedInteger('user_id')->index();
            $table->date('entry_date');
            $table->unsignedInteger('minutes');
            $table->text('note')->nullable();
            $table->boolean('billable')->default(true);
            $table->unsignedBigInteger('hourly_rate')->nullable();
            $table->unsignedInteger('invoice_id')->nullable()->index();
            $table->timestamps();

            $table->index(['project_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
    }
};
