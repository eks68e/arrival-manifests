<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\ChangeRequestController;
use App\Http\Controllers\DecisionController;
use App\Http\Controllers\DisputeController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ListStageController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\RecordController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/language/{locale}', function (Request $request, string $locale) {
    $request->session()->put('locale', $locale);

    return back();
})->whereIn('locale', array_keys(SetLocale::LOCALES))->name('language');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

// Every page needs an active account. Each action also checks the person's role and office.
Route::middleware(['auth', EnsureAccountIsActive::class])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', [ImportController::class, 'index'])->name('imports.index');
    Route::post('/imports', [ImportController::class, 'store'])->name('imports.store');
    Route::get('/imports/{import}', [ImportController::class, 'show'])->name('imports.show');

    Route::controller(ListStageController::class)->prefix('/imports/{import}')->name('lists.')->group(function () {
        Route::post('/submit', 'submit')->name('submit');
        Route::post('/send', 'send')->name('send');
        Route::post('/return-to-data-entry', 'returnToDataEntry')->name('return-to-data-entry');
        Route::post('/return-to-office', 'returnToOffice')->name('return-to-office');
        Route::post('/approve', 'approve')->name('approve');
        Route::post('/request-reopen', 'requestReopen')->name('request-reopen');
    });

    Route::controller(RecordController::class)->prefix('/records/{record}')->name('records.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/correct', 'correct')->name('correct');
        Route::post('/remove', 'remove')->name('remove');
        Route::post('/restore', 'restore')->name('restore');
        Route::post('/request-correction', 'requestCorrection')->name('request-correction');
        Route::post('/request-removal', 'requestRemoval')->name('request-removal');
    });

    Route::get('/disputes', [DisputeController::class, 'index'])->name('disputes.index');
    Route::post('/disputes', [DisputeController::class, 'settle'])->name('disputes.settle');

    Route::get('/change-requests', [ChangeRequestController::class, 'index'])->name('change-requests.index');
    Route::post('/change-requests/{changeRequest}/agree', [ChangeRequestController::class, 'agree'])->name('change-requests.agree');
    Route::post('/change-requests/{changeRequest}/decline', [ChangeRequestController::class, 'decline'])->name('change-requests.decline');

    Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');
    Route::get('/audit/export', [AuditController::class, 'export'])->name('audit.export');
    Route::get('/decisions', [DecisionController::class, 'index'])->name('decisions.index');

    Route::resource('users', UserController::class)->except(['show', 'destroy']);
});
