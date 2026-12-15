<?php

use App\Domains\Projects\Http\Controllers\ProjectsController;
use App\Domains\Projects\Http\Controllers\TimeEntriesController;
use Illuminate\Support\Facades\Route;

// Bulk removal is declared ahead of the resource, to stay clear of the
// `projects/{project}` patterns.
Route::post('projects/delete', [ProjectsController::class, 'delete']);
Route::apiResource('projects', ProjectsController::class)->except('destroy');

Route::post('time-entries/delete', [TimeEntriesController::class, 'delete']);
Route::apiResource('time-entries', TimeEntriesController::class)->except('destroy');
