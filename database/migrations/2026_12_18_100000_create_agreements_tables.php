<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service agreements: the contract a company sends a customer to sign, and the
 * reusable templates its text starts from. Plain indexed columns, no database
 * foreign keys, like every other reference in the schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('agreement_templates')) {
            Schema::create('agreement_templates', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('creator_id')->nullable();
                $table->string('name');
                $table->longText('body');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('agreements')) {
            Schema::create('agreements', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('customer_id')->index();
                $table->unsignedInteger('project_id')->nullable()->index();
                $table->unsignedInteger('template_id')->nullable();
                $table->unsignedInteger('creator_id')->nullable();
                $table->unsignedInteger('sequence_number');
                $table->string('agreement_number', 50);
                $table->string('title');
                $table->longText('body');
                $table->string('status', 20)->default('DRAFT')->index();
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->unsignedBigInteger('value')->nullable();
                $table->unsignedInteger('currency_id')->nullable();
                $table->string('unique_hash', 100)->nullable()->unique();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('viewed_at')->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->string('signed_name')->nullable();
                $table->string('signed_ip', 45)->nullable();
                $table->longText('signed_body')->nullable();
                $table->timestamp('declined_at')->nullable();
                $table->timestamp('terminated_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'agreement_number']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agreements');
        Schema::dropIfExists('agreement_templates');
    }
};
