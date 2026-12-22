<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\RecordController;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Part 2 will put login and office permissions in front of every route here.
Route::get('/', [ImportController::class, 'index'])->name('imports.index');
Route::post('/imports', [ImportController::class, 'store'])->name('imports.store');
Route::get('/imports/{import}', [ImportController::class, 'show'])->name('imports.show');
Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');
Route::get('/audit/export', [AuditController::class, 'export'])->name('audit.export');
Route::get('/records/{record}', [RecordController::class, 'show'])->name('records.show');

Route::post('/language/{locale}', function (Request $request, string $locale) {
    $request->session()->put('locale', $locale);

    return back();
})->whereIn('locale', array_keys(SetLocale::LOCALES))->name('language');
