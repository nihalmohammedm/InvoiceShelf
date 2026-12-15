<?php

namespace App\Domains\Projects;

use App\Domains\Projects\Models\Project;
use App\Domains\Projects\Models\TimeEntry;
use App\Domains\Projects\Policies\ProjectPolicy;
use App\Domains\Projects\Policies\TimeEntryPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class ProjectsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::define('delete multiple projects', [ProjectPolicy::class, 'deleteMultiple']);
        Gate::policy(TimeEntry::class, TimeEntryPolicy::class);
        Gate::define('delete multiple time entries', [TimeEntryPolicy::class, 'deleteMultiple']);
    }
}
