<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\RequestInteractionController;
use App\Http\Controllers\WelcomeImageController;
use App\Http\Controllers\WorkerController;
use Illuminate\Support\Facades\Route;

foreach (['job', 'proposal', 'appointment', 'photo', 'worker', 'change', 'ticket', 'fee', 'entry', 'post', 'user'] as $parameter) {
    Route::pattern($parameter, '[0-9]+');
}

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    Route::get('catalog', [CatalogController::class, 'index']);
    Route::get('app/welcome-image', [WelcomeImageController::class, 'show'])->name('app.welcome-image');
    Route::get('posts', [PostController::class, 'published']);
    Route::get('posts/{slug}', [PostController::class, 'read'])->name('posts.read');

    Route::prefix('auth')->controller(AuthController::class)->group(function () {
        Route::post('register', 'register')->middleware('throttle:auth-entry');
        Route::post('login', 'login')->middleware(['throttle:auth-entry', 'throttle:login']);
        Route::get('activate/{id}/{hash}', 'verify')->whereNumber('id')->middleware('signed:relative')->name('verification.verify');
        Route::post('activation/resend', 'resend')->middleware(['throttle:auth-entry', 'throttle:account-mail']);
        Route::post('password/forgot', 'forgotPassword')->middleware(['throttle:auth-entry', 'throttle:account-mail']);
        Route::post('password/reset', 'resetPassword')->middleware('throttle:auth-entry');
    });

    Route::middleware(['auth:sanctum', 'active-account'])->group(function () {
        Route::controller(AuthController::class)->group(function () {
            Route::get('me', 'me');
            Route::get('me/avatar', 'avatar')->name('account.avatar');
            Route::patch('me', 'update');
            Route::post('auth/logout', 'logout');
            Route::post('me/password', 'changePassword')->middleware('throttle:account-password');
        });

        Route::controller(WorkerController::class)->group(function () {
            Route::get('me/worker-profile', 'show');
            Route::post('me/worker-profile', 'apply');
            Route::put('me/worker-profile', 'save');
            Route::patch('me/worker-profile/availability', 'availability');
            Route::get('me/worker-profile/identity/{side}', 'identityImage')->whereIn('side', ['front', 'back']);
            Route::get('workers', 'index');
            Route::get('workers/{worker}', 'publicProfile');
            Route::get('workers/{worker}/reviews', 'reviews');
        });

        Route::prefix('requests')->controller(RequestController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{job}', 'show');
            Route::patch('{job}', 'update');
            Route::get('{job}/photos/{photo}', 'photo')->name('requests.photo');
            Route::delete('{job}/photos/{photo}', 'removePhoto');
            Route::get('{job}/proposals', 'proposals');
            Route::post('{job}/proposals', 'propose');
            Route::post('{job}/proposals/{proposal}/select', 'select');
            Route::get('{job}/appointments', 'appointments');
            Route::post('{job}/appointments/{appointment}/confirm', 'confirm');
            Route::post('{job}/appointments/{appointment}/complete', 'completeSurvey');
            Route::post('{job}/start', 'start');
            Route::post('{job}/finish', 'finish');
            Route::post('{job}/complete', 'complete');
            Route::post('{job}/cancel', 'cancel');
            Route::post('{job}/reopen', 'reopen');
            Route::get('{job}/history', 'history');
        });

        Route::controller(RequestInteractionController::class)->group(function () {
            Route::get('requests/{job}/threads', 'threads');
            Route::get('requests/{job}/threads/{worker}/messages', 'messages');
            Route::post('requests/{job}/threads/{worker}/messages', 'sendMessage');
            Route::get('requests/{job}/cost-changes', 'costs');
            Route::post('requests/{job}/cost-changes', 'addCost');
            Route::patch('requests/{job}/cost-changes/{change}', 'decideCost');
            Route::put('requests/{job}/review', 'review');
            Route::get('requests/{job}/tickets', 'tickets');
            Route::post('requests/{job}/tickets', 'openTicket');
            Route::get('me/fees', 'fees');
            Route::get('notifications', 'notifications');
            Route::patch('notifications/{notification}/read', 'markRead')->whereUuid('notification');
            Route::put('me/push-device', 'registerDevice');
            Route::delete('me/push-device', 'removeDevice');
        });

        Route::prefix('admin')->middleware('can:admin')->group(function () {
            Route::controller(AdminController::class)->group(function () {
                Route::get('users', 'users');
                Route::patch('users/{user}/status', 'userStatus');
                Route::get('worker-profiles', 'workers');
                Route::patch('worker-profiles/{worker}/review', 'reviewWorker');
                Route::get('requests', 'requests');
                Route::patch('requests/{job}/classify', 'classify');
                Route::patch('requests/{job}/approve', 'approveRequest');
                Route::delete('requests/{job}', 'deleteRequest');
                Route::patch('requests/{job}/coordinator', 'assign');
                Route::get('tickets', 'tickets');
                Route::patch('tickets/{ticket}', 'updateTicket');
                Route::get('fees', 'fees');
                Route::patch('fees/{fee}', 'updateFee');
                Route::get('metrics', 'metrics');
            });
            Route::prefix('catalog/{collection}')->where(['collection' => 'areas|categories'])->controller(CatalogController::class)->group(function () {
                Route::get('/', 'all');
                Route::post('/', 'store');
                Route::patch('{entry}', 'update');
            });
            Route::apiResource('posts', PostController::class);
        });
    });
});
