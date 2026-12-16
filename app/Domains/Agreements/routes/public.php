<?php

use App\Domains\Agreements\Http\Controllers\PublicAgreementController;
use Illuminate\Support\Facades\Route;

// Opened from the link in the email, with no sign-in: the hash is the secret.
Route::get('/agreements/view/{agreement:unique_hash}', [PublicAgreementController::class, 'show'])->name('agreement.public');
Route::get('/agreements/pdf/{agreement:unique_hash}', [PublicAgreementController::class, 'pdf'])->name('agreement.public.pdf');

Route::middleware('throttle:20,1')->group(function () {
    Route::post('/agreements/code/{agreement:unique_hash}', [PublicAgreementController::class, 'code'])->name('agreement.public.code');
    Route::post('/agreements/sign/{agreement:unique_hash}', [PublicAgreementController::class, 'sign'])->name('agreement.public.sign');
    Route::post('/agreements/decline/{agreement:unique_hash}', [PublicAgreementController::class, 'decline'])->name('agreement.public.decline');
});
