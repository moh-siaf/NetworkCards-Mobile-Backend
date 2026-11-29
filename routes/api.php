<?php

use App\Http\Controllers\Api\Inventory\CardImportController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\ProfileController;
use App\Http\Controllers\Api\Catalog\CatalogController;
use App\Http\Controllers\Api\Customer\OrderController;
use App\Http\Controllers\Api\Customer\PaymentController;
use App\Http\Controllers\Api\Customer\WalletController as CustomerWalletController;
use App\Http\Controllers\Api\Owner\NetworkController;
use App\Http\Controllers\Api\Owner\PackageController;
use App\Http\Controllers\Api\Owner\WalletController;
use App\Http\Controllers\Api\Shared\NotificationController;
use Illuminate\Support\Facades\Route;

// Catalog is public; customer and owner operations require Sanctum authentication.
Route::get('catalog/networks', [CatalogController::class, 'networks']);
Route::get('catalog/networks/{network}/packages', [CatalogController::class, 'packages']);

Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('auth/verify-email', [AuthController::class, 'verifyEmail'])->middleware('throttle:10,1');
Route::post('auth/password/forgot', [AuthController::class, 'requestPasswordReset'])->middleware('throttle:3,1');
Route::post('auth/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::patch('auth/profile', [ProfileController::class, 'update']);
    Route::put('auth/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:5,1');
    Route::post('auth/logout', [AuthController::class, 'logout']);
});
Route::post('payments/webhooks/{provider}', [PaymentController::class, 'webhook'])->name('payments.webhook');
Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::patch('notifications/{notificationId}/read', [NotificationController::class, 'markRead']);
    Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead']);
});

Route::middleware(['auth:sanctum', 'account:customer'])->prefix('customer')->group(function (): void {
    Route::get('wallet', [CustomerWalletController::class, 'show']);
    Route::get('wallet/transactions', [CustomerWalletController::class, 'transactions']);
    Route::post('wallet/mock-topups', [CustomerWalletController::class, 'mockTopUp'])->middleware('throttle:10,1');
    Route::get('orders', [OrderController::class, 'index']);
    Route::post('orders', [OrderController::class, 'store']);
    Route::get('orders/{order}', [OrderController::class, 'show']);
    Route::delete('orders/{order}', [OrderController::class, 'destroy']);
    Route::get('orders/{order}/cards', [OrderController::class, 'cards']);
    Route::post('orders/{order}/payments', [PaymentController::class, 'store']);
    Route::post('orders/{order}/wallet-payment', [PaymentController::class, 'payWithWallet']);
    Route::post('orders/{order}/payments/{payment}/mock-result', [PaymentController::class, 'mockResult']);
});

Route::middleware(['auth:sanctum', 'account:owner'])->prefix('owner')->group(function (): void {
    Route::apiResource('networks', NetworkController::class)->except(['show']);
    Route::apiResource('networks.packages', PackageController::class)->except(['show']);
    Route::post('card-imports', [CardImportController::class, 'store']);
    Route::get('wallet', [WalletController::class, 'show']);
    Route::get('wallet/transactions', [WalletController::class, 'transactions']);
    Route::get('wallet/withdrawals', [WalletController::class, 'withdrawals']);
    Route::post('wallet/withdrawals', [WalletController::class, 'requestWithdrawal']);
});
