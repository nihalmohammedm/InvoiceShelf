<?php

use App\Domains\Agreements\Http\Controllers\AgreementsController;
use App\Domains\Agreements\Http\Controllers\AgreementTemplatesController;
use Illuminate\Support\Facades\Route;

// Bulk removal and the status action are declared ahead of the resource, to
// stay clear of the `agreements/{agreement}` patterns.
Route::post('agreements/delete', [AgreementsController::class, 'delete']);
Route::post('agreements/{agreement}/send', [AgreementsController::class, 'send']);
Route::post('agreements/{agreement}/terminate', [AgreementsController::class, 'terminate']);
Route::apiResource('agreements', AgreementsController::class)->except('destroy');

Route::post('agreement-templates/install-starters', [AgreementTemplatesController::class, 'installStarters']);
Route::apiResource('agreement-templates', AgreementTemplatesController::class)
    ->parameters(['agreement-templates' => 'agreementTemplate']);
