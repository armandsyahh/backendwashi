<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\GalleryController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PublicController;
use App\Http\Controllers\Api\PurchaseOrderController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\TransactionController;
use Illuminate\Support\Facades\Route;

/* ---------- Publik (tanpa login) ---------- */
Route::prefix('public')->group(function () {
    Route::get('site', [PublicController::class, 'site']);
    Route::get('services', [PublicController::class, 'services']);
});

Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('auth/logout', [AuthController::class, 'logout']);

/* ---------- Wajib login ---------- */
Route::middleware('auth.jwt')->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::put('auth/profile', [AuthController::class, 'updateProfile']);
    Route::put('auth/password', [AuthController::class, 'updatePassword']);
    Route::post('auth/avatar', [AuthController::class, 'updateAvatar']);

    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->whereNumber('id');

    Route::middleware('permission:dashboard.view')->prefix('dashboard')->group(function () {
        Route::get('summary', [DashboardController::class, 'summary']);
        Route::get('revenue', [DashboardController::class, 'revenue']);
        Route::get('recent-transactions', [DashboardController::class, 'recentTransactions']);
    });

    Route::middleware('permission:transactions.view')->group(function () {
        Route::get('transactions', [TransactionController::class, 'index']);
        Route::get('transactions/export', [TransactionController::class, 'export']);
        Route::get('transactions/{transaction}', [TransactionController::class, 'show']);
    });
    Route::post('transactions', [TransactionController::class, 'store'])->middleware('permission:transactions.create');
    Route::post('transactions/{transaction}/confirm', [TransactionController::class, 'confirm'])->middleware('permission:transactions.confirm');
    // Izin membatalkan transaksi lunas diperiksa di TransactionService.
    Route::post('transactions/{transaction}/cancel', [TransactionController::class, 'cancel'])->middleware('permission:transactions.create');

    Route::get('services', [ServiceController::class, 'index']);
    Route::middleware('permission:services.manage')->group(function () {
        Route::post('services', [ServiceController::class, 'store']);
        Route::put('services/{service}', [ServiceController::class, 'update']);
        Route::delete('services/{service}', [ServiceController::class, 'destroy']);
        Route::post('services/{service}/image', [ServiceController::class, 'uploadImage']);
    });

    Route::middleware('permission:customers.view')->group(function () {
        Route::get('customers', [CustomerController::class, 'index']);
        Route::get('customers/{customer}/transactions', [CustomerController::class, 'transactions']);
    });
    Route::middleware('permission:customers.manage')->group(function () {
        Route::post('customers', [CustomerController::class, 'store']);
        Route::put('customers/{customer}', [CustomerController::class, 'update']);
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy']);
    });

    Route::middleware('permission:employees.manage')->group(function () {
        Route::get('roles', [EmployeeController::class, 'roles']);
        Route::get('employees', [EmployeeController::class, 'index']);
        Route::post('employees', [EmployeeController::class, 'store']);
        Route::put('employees/{user}', [EmployeeController::class, 'update']);
        Route::put('employees/{user}/status', [EmployeeController::class, 'updateStatus']);
        Route::put('employees/{user}/password', [EmployeeController::class, 'resetPassword']);
        Route::get('employees/{user}/activities', [EmployeeController::class, 'activities']);
    });

    Route::middleware('permission:reports.view')->prefix('reports')->group(function () {
        Route::get('daily', [ReportController::class, 'daily']);
        Route::get('weekly', [ReportController::class, 'weekly']);
        Route::get('monthly', [ReportController::class, 'monthly']);
        Route::get('range', [ReportController::class, 'range']);
    });

    Route::middleware('permission:purchase_orders.manage')->group(function () {
        Route::get('suppliers', [PurchaseOrderController::class, 'suppliers']);
        Route::get('purchase-orders', [PurchaseOrderController::class, 'index']);
        Route::post('purchase-orders', [PurchaseOrderController::class, 'store']);
        Route::put('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update']);
        Route::put('purchase-orders/{purchaseOrder}/status', [PurchaseOrderController::class, 'updateStatus']);
        Route::delete('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'destroy']);
    });

    // Dibaca semua pengguna login karena kasir membutuhkan data struk.
    Route::get('settings', [SettingController::class, 'index']);
    Route::middleware('permission:settings.manage')->group(function () {
        Route::put('settings', [SettingController::class, 'update']);
        Route::post('settings/logo', [SettingController::class, 'uploadLogo']);
        Route::delete('settings/logo', [SettingController::class, 'deleteLogo']);
        Route::get('gallery', [GalleryController::class, 'index']);
        Route::post('gallery', [GalleryController::class, 'store']);
        Route::delete('gallery/{galleryImage}', [GalleryController::class, 'destroy']);
    });
});
