<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The highest sequence number a company has ever used for a kind of document,
 * so deleting the latest invoice never hands its number to the next one.
 * `customer_id` is 0 for the company-wide sequence.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('serial_number_floors')) {
            return;
        }

        Schema::create('serial_number_floors', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('company_id');
            $table->string('scope');
            $table->unsignedInteger('customer_id')->default(0);
            $table->unsignedInteger('highest');
            $table->timestamps();

            $table->unique(['company_id', 'scope', 'customer_id'], 'serial_number_floors_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_number_floors');
    }
};
