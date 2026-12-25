<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\ChangeRequestController;
use App\Http\Controllers\ColumnController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DecisionController;
use App\Http\Controllers\DisputeController;
use App\Http\Controllers\FlightController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ListStageController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\OfficeController;
use App\Http\Controllers\PasswordRequestController;
use App\Http\Controllers\RecordController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UploadController;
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
    Route::get('/welcome', fn () => view('welcome'))->name('welcome');
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::get('/forgot-password', [PasswordRequestController::class, 'create'])->name('password-requests.create');
    Route::post('/forgot-password', [PasswordRequestController::class, 'store'])->middleware('throttle:password-requests')->name('password-requests.store');
});

// Every page needs an active account. Each action also checks the person's role and office.
Route::middleware(['auth', EnsureAccountIsActive::class])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/centers/{office}', [DashboardController::class, 'center'])->name('centers.show');

    Route::get('/flights', [FlightController::class, 'index'])->name('flights.index');
    Route::get('/flights/{group}', [FlightController::class, 'show'])->name('flights.show');
    Route::post('/flights/{group}/request-places', [FlightController::class, 'requestPlaces'])->name('flights.request-places');
    Route::get('/flights/{group}/people/create', [RecordController::class, 'create'])->name('flights.people.create');
    Route::post('/flights/{group}/people', [RecordController::class, 'store'])->name('flights.people.store');

    Route::get('/account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('/account', [AccountController::class, 'update'])->middleware('throttle:10,1')->name('account.update');

    Route::get('/notices', [NoticeController::class, 'index'])->name('notices.index');
    Route::get('/notices/unread', [NoticeController::class, 'unread'])->name('notices.unread');
    Route::post('/notices/read', [NoticeController::class, 'readAll'])->name('notices.read');
    Route::get('/notices/{notice}', [NoticeController::class, 'open'])->name('notices.open');

    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/{user}', [MessageController::class, 'show'])->name('messages.show');
    Route::post('/messages/{user}', [MessageController::class, 'store'])->middleware('throttle:30,1')->name('messages.store');

    Route::get('/imports', [ImportController::class, 'index'])->name('imports.index');
    Route::post('/imports', [ImportController::class, 'store'])->middleware('throttle:uploads')->name('imports.store');
    Route::get('/imports/columns', [ColumnController::class, 'show'])->name('imports.columns');
    Route::post('/imports/columns', [ColumnController::class, 'store'])->middleware('throttle:uploads')->name('imports.columns.store');
    Route::get('/imports/{import}', [ImportController::class, 'show'])->name('imports.show');
    Route::get('/uploads/{upload}', [UploadController::class, 'show'])->name('uploads.show');
    Route::get('/uploads/{upload}/status', [UploadController::class, 'status'])->name('uploads.status');
    Route::post('/uploads/{upload}/now', [UploadController::class, 'importNow'])->name('uploads.now');
    Route::delete('/imports/{import}', [ImportController::class, 'destroy'])->name('imports.destroy');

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
        Route::post('/claim', 'claim')->middleware('throttle:uploads')->name('claim');
    });

    Route::get('/groups', [GroupController::class, 'index'])->name('groups.index');
    Route::post('/groups', [GroupController::class, 'store'])->middleware('throttle:uploads')->name('groups.store');

    Route::get('/disputes', [DisputeController::class, 'index'])->name('disputes.index');
    Route::post('/disputes', [DisputeController::class, 'settle'])->name('disputes.settle');

    Route::get('/change-requests', [ChangeRequestController::class, 'index'])->name('change-requests.index');
    Route::get('/change-requests/{changeRequest}/document', [ChangeRequestController::class, 'document'])->name('change-requests.document');
    Route::post('/change-requests/{changeRequest}/forward', [ChangeRequestController::class, 'forward'])->name('change-requests.forward');
    Route::post('/change-requests/{changeRequest}/supervisor-agree', [ChangeRequestController::class, 'agreeAsSupervisor'])->name('change-requests.supervisor-agree');
    Route::post('/change-requests/{changeRequest}/supervisor-decline', [ChangeRequestController::class, 'declineAsSupervisor'])->name('change-requests.supervisor-decline');
    Route::post('/change-requests/{changeRequest}/agree', [ChangeRequestController::class, 'agree'])->name('change-requests.agree');
    Route::post('/change-requests/{changeRequest}/decline', [ChangeRequestController::class, 'decline'])->name('change-requests.decline');

    Route::controller(ReportController::class)->prefix('/reports')->name('reports.')->group(function () {
        Route::get('/arrivals', 'arrivals')->name('arrivals');
        Route::get('/arrivals/{format}', 'downloadArrivals')->whereIn('format', ['csv', 'xlsx'])->name('arrivals.download');
        Route::get('/data-quality', 'quality')->name('quality');
        Route::get('/data-quality/{format}', 'downloadQuality')->whereIn('format', ['csv', 'xlsx'])->name('quality.download');
    });

    Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');
    Route::get('/audit/export', [AuditController::class, 'export'])->name('audit.export');
    Route::get('/decisions', [DecisionController::class, 'index'])->name('decisions.index');

    Route::get('/password-requests', [PasswordRequestController::class, 'index'])->name('password-requests.index');
    Route::put('/password-requests/{passwordRequest}', [PasswordRequestController::class, 'update'])->name('password-requests.update');
    Route::post('/password-requests/{passwordRequest}/decline', [PasswordRequestController::class, 'decline'])->name('password-requests.decline');
    Route::get('/offices', [OfficeController::class, 'index'])->name('offices.index');
    Route::post('/offices', [OfficeController::class, 'store'])->name('offices.store');
    Route::resource('users', UserController::class)->except(['show', 'destroy']);
});
