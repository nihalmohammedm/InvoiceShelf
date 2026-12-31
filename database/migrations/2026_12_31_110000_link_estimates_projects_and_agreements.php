<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An accepted estimate becomes a project, and the project's stages give the
 * agreement its timeline. Plain indexed columns, no database foreign keys,
 * like every other reference in the schema. Durations are counted in days.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('project_milestones')) {
            Schema::create('project_milestones', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('project_id')->index();
                $table->unsignedInteger('position')->default(0);
                $table->string('name');
                $table->text('description')->nullable();
                $table->unsignedInteger('duration_days');
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('projects', 'estimate_id')) {
            Schema::table('projects', function (Blueprint $table): void {
                $table->unsignedInteger('estimate_id')->nullable()->index();
            });
        }

        if (! Schema::hasColumn('agreements', 'estimate_id')) {
            Schema::table('agreements', function (Blueprint $table): void {
                $table->unsignedInteger('estimate_id')->nullable()->index();
            });
        }

        if (! Schema::hasColumn('agreements', 'duration_days')) {
            Schema::table('agreements', function (Blueprint $table): void {
                $table->unsignedInteger('duration_days')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('agreements', 'duration_days')) {
            Schema::table('agreements', function (Blueprint $table): void {
                $table->dropColumn('duration_days');
            });
        }

        foreach (['agreements', 'projects'] as $name) {
            if (Schema::hasColumn($name, 'estimate_id')) {
                Schema::table($name, function (Blueprint $table): void {
                    $table->dropIndex(['estimate_id']);
                    $table->dropColumn('estimate_id');
                });
            }
        }

        Schema::dropIfExists('project_milestones');
    }
};
