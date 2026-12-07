<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Terms and conditions saved on a customer, printed on that customer's
     * invoice and estimate PDFs (see the app.pdf.partials.terms-and-conditions
     * partial).
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->text('terms_and_conditions')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('terms_and_conditions');
        });
    }
};
