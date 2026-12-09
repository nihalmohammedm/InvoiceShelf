<?php

use App\Domains\Accounts\Models\CompanySetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment links are gone: a company shows customers how to pay with its UPI ID
 * and bank details instead. This drops the link an invoice could carry and the
 * company's default link and QR-code settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('invoices', 'payment_link')) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->dropColumn('payment_link');
            });
        }

        CompanySetting::query()
            ->whereIn('option', ['invoice_payment_link', 'invoice_payment_link_qr'])
            ->delete();
    }

    public function down(): void
    {
        if (! Schema::hasColumn('invoices', 'payment_link')) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->text('payment_link')->nullable()->after('notes');
            });
        }
    }
};
