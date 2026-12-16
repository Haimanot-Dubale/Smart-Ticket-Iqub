<?php

use App\Http\Controllers\AnnounceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\LotteryController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\SmsSettingsController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:6,1');
Route::get('public/check/{ref}', [ReportController::class, 'publicCheck'])->middleware('throttle:15,1');
Route::get('public/results/{code}', [ReportController::class, 'publicResults'])->middleware('throttle:30,1');

Route::get('public/logo/{lcode}', [ShopController::class, 'lotteryLogoImage'])->where('lcode', '[A-Za-z0-9]{8}')->middleware('throttle:120,1');

Route::prefix('public/shop/{code}')->where(['code' => '[A-Za-z0-9]{3,12}'])->group(function () {
    Route::get('/', [ShopController::class, 'home'])->middleware('throttle:60,1');
    Route::get('logo', [ShopController::class, 'shopLogo'])->middleware('throttle:120,1');
    Route::get('lotteries/{lcode}', [ShopController::class, 'lottery'])->where('lcode', '[A-Za-z0-9]{8}')->middleware('throttle:90,1');
    Route::post('lotteries/{lcode}/book', [ShopController::class, 'book'])->where('lcode', '[A-Za-z0-9]{8}')->middleware('throttle:8,1');
    Route::get('bookings/{ref}', [ShopController::class, 'status'])->middleware('throttle:60,1');
    Route::post('bookings/{ref}/paid', [ShopController::class, 'paid'])->middleware('throttle:10,1');
    Route::post('bookings/{ref}/cancel', [ShopController::class, 'cancel'])->middleware('throttle:10,1');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('logout', [AuthController::class, 'logout']);
    Route::post('password', [AuthController::class, 'changePassword'])->middleware('throttle:6,1');

    Route::middleware('account')->group(function () {
        Route::get('dashboard', [ReportController::class, 'dashboard']);
        Route::get('sms', [ReportController::class, 'sms']);
        Route::post('sms/{id}/retry', [ReportController::class, 'retrySms'])->whereNumber('id');

        Route::middleware('account:agent')->group(function () {
            Route::get('bookings', [BookingController::class, 'index']);
            Route::get('bookings/summary', [BookingController::class, 'summary']);
            Route::post('bookings/{id}/accept', [BookingController::class, 'accept'])->whereNumber('id');
            Route::post('bookings/{id}/reject', [BookingController::class, 'reject'])->whereNumber('id');
            Route::get('shop-settings', [BookingController::class, 'settings']);
            Route::put('shop-settings', [BookingController::class, 'updateSettings']);
        });

        Route::get('lotteries/next-round', [LotteryController::class, 'nextRound']);
        Route::apiResource('lotteries', LotteryController::class)->parameters(['lotteries' => 'id'])->whereNumber('id');

        Route::prefix('lotteries/{id}')->whereNumber(['id', 'number'])->group(function () {
            Route::get('export', [ReportController::class, 'export']);
            Route::post('announce', [AnnounceController::class, 'post'])->middleware('throttle:3,1');
            Route::get('tickets/{number}/history', [TicketController::class, 'history']);

            Route::middleware('account:agent')->group(function () {
                Route::put('tickets/{number}', [TicketController::class, 'save']);
                Route::post('tickets/{number}/release', [TicketController::class, 'release']);
                Route::post('tickets/{number}/remind', [TicketController::class, 'remind']);
                Route::get('buyer', [TicketController::class, 'buyer']);
                Route::post('draw/preview', [TicketController::class, 'preview']);
                Route::post('draw/complete', [TicketController::class, 'complete']);
            });
        });

        Route::middleware('account:agent')->prefix('announce-settings')->group(function () {
            Route::get('/', [AnnounceController::class, 'show']);
            Route::put('/', [AnnounceController::class, 'update']);
            Route::post('test', [AnnounceController::class, 'test'])->middleware('throttle:5,1');
        });

        Route::middleware('account:super_admin')->prefix('sms-settings')->group(function () {
            Route::get('/', [SmsSettingsController::class, 'show']);
            Route::post('providers', [SmsSettingsController::class, 'store']);
            Route::put('providers/{id}', [SmsSettingsController::class, 'update'])->whereNumber('id');
            Route::delete('providers/{id}', [SmsSettingsController::class, 'destroy'])->whereNumber('id');
            Route::post('providers/{id}/test', [SmsSettingsController::class, 'test'])->whereNumber('id')->middleware('throttle:10,1');
            Route::put('templates/{key}', [SmsSettingsController::class, 'updateTemplate'])->where('key', '[a-z]+');
        });

        Route::middleware('account:admin,super_admin')->group(function () {
            Route::get('users', [UserController::class, 'index']);
            Route::post('users', [UserController::class, 'store']);
            Route::patch('users/{user}/active', [UserController::class, 'setActive']);
            Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword']);
        });
    });
});
