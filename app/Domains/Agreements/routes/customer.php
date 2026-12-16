<?php

use App\Domains\Agreements\Http\Controllers\CustomerPortal\AgreementsController;
use Illuminate\Support\Facades\Route;

Route::get('agreements', [AgreementsController::class, 'index']);
Route::get('agreements/{id}', [AgreementsController::class, 'show']);
