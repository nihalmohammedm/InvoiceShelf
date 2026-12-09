<?php

use App\Domains\Accounts\Models\CompanySetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment reminders go out on WhatsApp only, so the email subject a company
 * could set and the link from a reminder to its email log are no longer used.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('invoice_reminders', 'email_log_id')) {
            Schema::table('invoice_reminders', function (Blueprint $table): void {
                $table->dropColumn('email_log_id');
            });
        }

        CompanySetting::query()->where('option', 'reminders_subject')->delete();
    }

    public function down(): void
    {
        if (! Schema::hasColumn('invoice_reminders', 'email_log_id')) {
            Schema::table('invoice_reminders', function (Blueprint $table): void {
                $table->unsignedBigInteger('email_log_id')->nullable();
            });
        }
    }
};
