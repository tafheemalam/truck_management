<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ShipmentController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\SuperAdmin\SaDashboardController;
use App\Http\Controllers\SuperAdmin\CompanyController;
use App\Http\Controllers\SuperAdmin\SignupController;
use App\Http\Controllers\SuperAdmin\PricingTierController;
use App\Http\Controllers\SuperAdmin\DiscountController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\Api\MessageController;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

Route::middleware('throttle:5,1')->post('/auth/login',          [AuthController::class,       'login']);
Route::middleware('throttle:5,1')->post('/auth/forgot-password', [PasswordResetController::class, 'forgotPassword']);
Route::middleware('throttle:5,1')->post('/auth/reset-password',  [PasswordResetController::class, 'resetPassword']);
Route::middleware('throttle:3,1')->post('/register',          [PublicController::class, 'register']);
Route::middleware('throttle:20,1')->post('/check-email',      [PublicController::class, 'checkEmail']);
Route::middleware('throttle:10,1')->post('/payment-intent', [PublicController::class, 'paymentIntent']);
Route::middleware('throttle:30,1')->get('/pricing-tiers-public', [PublicController::class, 'pricingTiers']);
Route::middleware('throttle:30,1')->get('/company-by-slug/{slug}', [PublicController::class, 'companyBySlug']);

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    // Auth
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/user',    [AuthController::class, 'user']);

    // 2FA — also accessible with a 2fa_pending token (for verify)
    Route::post('/auth/2fa/verify',  [TwoFactorController::class, 'verify']);
    Route::get('/auth/2fa/setup',    [TwoFactorController::class, 'setup']);
    Route::post('/auth/2fa/enable',  [TwoFactorController::class, 'enable']);
    Route::post('/auth/2fa/disable', [TwoFactorController::class, 'disable']);

    /*
    |----------------------------------------------------------------------
    | Company Routes — authenticated company users (SA blocked)
    |----------------------------------------------------------------------
    */
    Route::middleware('block.super.admin')->group(function () {

        Route::get('/dashboard', [DashboardController::class, 'index']);

        // Shipments
        Route::get('/shipments',              [ShipmentController::class, 'index']);
        Route::post('/shipments',             [ShipmentController::class, 'store']);
        Route::get('/shipments/{id}',         [ShipmentController::class, 'show']);
        Route::put('/shipments/{id}',         [ShipmentController::class, 'update']);
        Route::delete('/shipments/{id}',      [ShipmentController::class, 'destroy']);
        Route::post('/shipments/{id}/status',                    [ShipmentController::class, 'updateStatus']);
        Route::post('/shipments/{id}/attachments',               [ShipmentController::class, 'storeAttachments']);
        Route::delete('/shipments/{id}/attachments/{attId}',     [ShipmentController::class, 'deleteAttachment']);

        // Users
        Route::get('/users',        [UserController::class, 'index']);
        Route::post('/users',       [UserController::class, 'store']);
        Route::put('/users/{id}',   [UserController::class, 'update']);
        Route::delete('/users/{id}',[UserController::class, 'destroy']);

        // Roles & Permissions
        Route::get('/roles',                          [RoleController::class, 'index']);
        Route::post('/roles',                         [RoleController::class, 'store']);
        Route::put('/roles/{id}',                     [RoleController::class, 'update']);
        Route::delete('/roles/{id}',                  [RoleController::class, 'destroy']);
        Route::get('/roles/{id}/permissions',         [RoleController::class, 'permissions']);
        Route::post('/roles/{id}/permissions',        [RoleController::class, 'updatePermissions']);

        // Reports & Exports
        Route::get('/reports/{type}', [ReportController::class, 'show']);
        Route::get('/export/{type}',  [ExportController::class, 'export']);

        // Message Board
        Route::get('/messages',         [MessageController::class, 'index']);
        Route::post('/messages',        [MessageController::class, 'store']);
        Route::delete('/messages/{id}', [MessageController::class, 'destroy']);
    });

    /*
    |----------------------------------------------------------------------
    | Super Admin Routes
    |----------------------------------------------------------------------
    */
    Route::middleware('super.admin')->prefix('sa')->group(function () {

        Route::get('/dashboard', [SaDashboardController::class, 'index']);

        // Companies
        Route::get('/companies',               [CompanyController::class, 'index']);
        Route::post('/companies',              [CompanyController::class, 'store']);
        Route::get('/companies/{id}',          [CompanyController::class, 'show']);
        Route::put('/companies/{id}',          [CompanyController::class, 'update']);
        Route::post('/companies/{id}/status',  [CompanyController::class, 'updateStatus']);

        // Signups
        Route::get('/signups',                   [SignupController::class, 'index']);
        Route::put('/signups/{id}/review',        [SignupController::class, 'review']);
        Route::get('/signups/unseen-count',       [SignupController::class, 'unseenCount']);

        // Pricing Tiers
        Route::get('/pricing-tiers',           [PricingTierController::class, 'index']);
        Route::post('/pricing-tiers',          [PricingTierController::class, 'store']);
        Route::put('/pricing-tiers/{id}',      [PricingTierController::class, 'update']);
        Route::delete('/pricing-tiers/{id}',   [PricingTierController::class, 'destroy']);

        // Discounts
        Route::get('/discounts',           [DiscountController::class, 'index']);
        Route::post('/discounts',          [DiscountController::class, 'store']);
        Route::put('/discounts/{id}',      [DiscountController::class, 'update']);
        Route::delete('/discounts/{id}',   [DiscountController::class, 'destroy']);
    });
});
