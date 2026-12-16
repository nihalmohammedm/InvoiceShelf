<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The signature a customer draws on the agreement page, kept as a small PNG
 * data URL next to the typed name. Nothing for existing agreements.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('agreements') && ! Schema::hasColumn('agreements', 'signature_image')) {
            Schema::table('agreements', function (Blueprint $table): void {
                $table->longText('signature_image')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('agreements', 'signature_image')) {
            Schema::table('agreements', function (Blueprint $table): void {
                $table->dropColumn('signature_image');
            });
        }
    }
};
