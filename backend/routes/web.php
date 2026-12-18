<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminNewsController;
use App\Http\Controllers\AdminRequestController;
use App\Http\Controllers\AdminSessionController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AdminWorkerController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\WelcomeImageController;
use App\Http\Controllers\WorkerRegistrationController;
use Illuminate\Support\Facades\Route;

Route::pattern('user', '[0-9]+');
Route::pattern('news', '[0-9]+');

Route::redirect('/', '/admin');

Route::middleware('guest:web')->group(function () {
    Route::get('/login', [AdminSessionController::class, 'create'])->name('login');
    Route::post('/login', [AdminSessionController::class, 'store'])
        ->middleware(['throttle:auth-entry', 'throttle:login'])->name('login.store');
});

Route::post('/logout', [AdminSessionController::class, 'destroy'])->middleware('auth:web')->name('logout');

Route::get('/dang-ky-tho', [WorkerRegistrationController::class, 'create'])->name('workers.register');
Route::post('/dang-ky-tho', [WorkerRegistrationController::class, 'store'])
    ->middleware(['throttle:auth-entry', 'throttle:account-mail'])->name('workers.register.store');
Route::post('/dang-ky-tho/ho-so', [WorkerRegistrationController::class, 'apply'])
    ->middleware(['throttle:auth-entry', 'throttle:login'])->name('workers.apply.store');

Route::prefix('admin')->name('admin.')->middleware(['auth:web', 'auth.session', 'active-account', 'can:admin'])->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');
    Route::get('welcome-image', [WelcomeImageController::class, 'edit'])->name('welcome-image.edit');
    Route::put('welcome-image', [WelcomeImageController::class, 'update'])->name('welcome-image.update');
    Route::delete('welcome-image', [WelcomeImageController::class, 'destroy'])->name('welcome-image.destroy');
    Route::patch('users/{user}/activate', [AdminUserController::class, 'activate'])->whereNumber('user')->name('users.activate');
    Route::patch('users/{user}/suspension', [AdminUserController::class, 'suspension'])->whereNumber('user')->name('users.suspension');
    Route::resource('users', AdminUserController::class);
    Route::resource('news', AdminNewsController::class)->except('show');
    Route::get('news/{news}/thumbnail', [AdminNewsController::class, 'thumbnail'])->whereNumber('news')->name('news.thumbnail');
    Route::get('requests', [AdminRequestController::class, 'index'])->name('requests.index');
    Route::get('requests/{job}', [AdminRequestController::class, 'show'])->whereNumber('job')->name('requests.show');
    Route::patch('requests/{job}/classify', [AdminRequestController::class, 'classify'])->whereNumber('job')->name('requests.classify');
    Route::patch('requests/{job}/approve', [AdminRequestController::class, 'approve'])->whereNumber('job')->name('requests.approve');
    Route::delete('requests/{job}', [AdminRequestController::class, 'destroy'])->whereNumber('job')->name('requests.destroy');
    Route::patch('requests/{job}/coordinator', [AdminRequestController::class, 'assign'])->whereNumber('job')->name('requests.assign');
    Route::post('requests/{job}/cancel', [AdminRequestController::class, 'cancel'])->whereNumber('job')->name('requests.cancel');
    Route::get('requests/{job}/photos/{photo}', [RequestController::class, 'photo'])->whereNumber(['job', 'photo'])->name('requests.photo');
    Route::get('workers', [AdminWorkerController::class, 'index'])->name('workers.index');
    Route::post('workers/areas', [AdminWorkerController::class, 'addArea'])->name('workers.areas.store');
    Route::get('workers/{worker}', [AdminWorkerController::class, 'show'])->whereNumber('worker')->name('workers.show');
    Route::get('workers/{worker}/identity/{side}', [AdminWorkerController::class, 'identityImage'])
        ->whereNumber('worker')->whereIn('side', ['front', 'back'])->name('workers.identity');
    Route::patch('workers/{worker}/review', [AdminWorkerController::class, 'review'])->whereNumber('worker')->name('workers.review');
});
