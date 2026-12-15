<?php

use App\Domains\Projects\Models\Project;
use App\Domains\Projects\Models\TimeEntry;
use App\Domains\Projects\Policies\ProjectPolicy;
use App\Domains\Projects\Policies\TimeEntryPolicy;
use App\Domains\Projects\ProjectsServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

test('the projects domain owns project authorization', function () {
    expect(app()->getProviders(ProjectsServiceProvider::class))->toHaveCount(1)
        ->and(Gate::getPolicyFor(Project::class))->toBeInstanceOf(ProjectPolicy::class)
        ->and(Gate::getPolicyFor(TimeEntry::class))->toBeInstanceOf(TimeEntryPolicy::class)
        ->and(Gate::has('delete multiple projects'))->toBeTrue()
        ->and(Gate::has('delete multiple time entries'))->toBeTrue();
});

test('the projects domain serves its routes behind the company middleware', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => preg_match('#^api/v1/(?:projects|time-entries)(?:$|/)#', $route->uri()) === 1)
        ->keyBy(fn ($route): string => implode('|', $route->methods()).' '.$route->uri());

    expect($routes->keys()->sort()->values()->all())->toBe(collect([
        'GET|HEAD api/v1/projects',
        'GET|HEAD api/v1/projects/{project}',
        'POST api/v1/projects',
        'POST api/v1/projects/delete',
        'GET|HEAD api/v1/time-entries',
        'GET|HEAD api/v1/time-entries/{time_entry}',
        'POST api/v1/time-entries',
        'POST api/v1/time-entries/delete',
        'PUT|PATCH api/v1/projects/{project}',
        'PUT|PATCH api/v1/time-entries/{time_entry}',
    ])->sort()->values()->all());

    foreach ($routes as $route) {
        expect($route->getActionName())
            ->toStartWith('App\\Domains\\Projects\\Http\\Controllers\\')
            ->and($route->gatherMiddleware())->toContain('auth:sanctum', 'company', 'bouncer');
    }
});
