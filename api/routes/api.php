<?php

use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\SystemController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('logout', [AuthController::class, 'logout']);
    Route::put('password', [AuthController::class, 'updatePassword']);

    Route::get('dashboard', [SystemController::class, 'dashboard'])->middleware('permission:dashboard.view');
    Route::get('options', [CatalogController::class, 'options']);

    // Products
    Route::middleware('permission:products.view,sales.create')->group(function () {
        Route::get('products', [ProductController::class, 'index']);
        Route::get('products/{product}', [ProductController::class, 'show']);
    });
    Route::middleware('permission:products.manage')->group(function () {
        Route::post('products', [ProductController::class, 'store']);
        Route::put('products/{product}', [ProductController::class, 'update']);
        Route::post('products/{product}/image', [ProductController::class, 'uploadImage']);
        Route::delete('products/{product}/image', [ProductController::class, 'deleteImage']);
    });
    Route::delete('products/{product}', [ProductController::class, 'destroy'])->middleware('permission:products.delete');

    // Categories and brands
    Route::middleware('permission:products.view')->group(function () {
        Route::get('categories', [CatalogController::class, 'categories']);
        Route::get('brands', [CatalogController::class, 'brands']);
    });
    Route::middleware('permission:catalog.manage')->group(function () {
        Route::post('categories', [CatalogController::class, 'storeCategory']);
        Route::put('categories/{category}', [CatalogController::class, 'updateCategory']);
        Route::delete('categories/{category}', [CatalogController::class, 'destroyCategory']);
        Route::post('brands', [CatalogController::class, 'storeBrand']);
        Route::put('brands/{brand}', [CatalogController::class, 'updateBrand']);
        Route::delete('brands/{brand}', [CatalogController::class, 'destroyBrand']);
    });

    // Inventory
    Route::prefix('inventory')->group(function () {
        Route::middleware('permission:inventory.view')->group(function () {
            Route::get('summary', [InventoryController::class, 'summary']);
            Route::get('alerts', [InventoryController::class, 'alerts']);
            Route::get('movements', [InventoryController::class, 'movements']);
            Route::get('adjustments', [InventoryController::class, 'adjustments']);
            Route::get('batches', [InventoryController::class, 'batches']);
        });
        Route::post('stock-in', [InventoryController::class, 'stockIn'])->middleware('permission:inventory.stock_in');
        Route::post('stock-out', [InventoryController::class, 'stockOut'])->middleware('permission:inventory.stock_out');
        Route::post('adjustments', [InventoryController::class, 'adjust'])->middleware('permission:inventory.adjust');
    });

    // Suppliers
    Route::middleware('permission:suppliers.view')->group(function () {
        Route::get('suppliers', [SupplierController::class, 'index']);
        Route::get('suppliers/{supplier}', [SupplierController::class, 'show']);
    });
    Route::middleware('permission:suppliers.manage')->group(function () {
        Route::post('suppliers', [SupplierController::class, 'store']);
        Route::put('suppliers/{supplier}', [SupplierController::class, 'update']);
        Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy']);
    });

    // Purchase orders and deliveries
    Route::middleware('permission:purchases.view')->group(function () {
        Route::get('purchases', [PurchaseController::class, 'index']);
        Route::get('purchases/{purchase}', [PurchaseController::class, 'show']);
    });
    Route::middleware('permission:purchases.manage')->group(function () {
        Route::post('purchases', [PurchaseController::class, 'store']);
        Route::put('purchases/{purchase}', [PurchaseController::class, 'update']);
        Route::post('purchases/{purchase}/order', [PurchaseController::class, 'order']);
        Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel']);
        Route::post('purchases/{purchase}/close', [PurchaseController::class, 'close']);
    });
    Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->middleware('permission:purchases.receive');

    // Sales
    Route::middleware('permission:sales.create,sales.view')->group(function () {
        Route::get('sales', [SaleController::class, 'index']);
        Route::get('sales/{sale}', [SaleController::class, 'show']);
    });
    Route::middleware('permission:sales.create')->group(function () {
        Route::post('sales/quote', [SaleController::class, 'quote']);
        Route::post('sales', [SaleController::class, 'store']);
    });
    Route::post('sales/{sale}/void', [SaleController::class, 'void'])->middleware('permission:sales.void');

    // Reports
    Route::get('reports/{type}', [ReportController::class, 'show'])->middleware('permission:reports.view');
    Route::get('reports/{type}/export', [ReportController::class, 'export'])->middleware('permission:reports.export');

    // Forecasting
    Route::middleware('permission:analytics.view')->group(function () {
        Route::get('analytics', [AnalyticsController::class, 'index']);
        Route::get('analytics/products/{product}', [AnalyticsController::class, 'product']);
    });
    Route::post('analytics/generate', [AnalyticsController::class, 'generate'])->middleware('permission:analytics.generate');

    // Administration
    Route::middleware('permission:users.manage')->group(function () {
        Route::get('users', [UserController::class, 'index']);
        Route::post('users', [UserController::class, 'store']);
        Route::put('users/{user}', [UserController::class, 'update']);
        Route::get('roles', [UserController::class, 'roles']);
        Route::put('roles/{role}', [UserController::class, 'updateRole']);
    });
    Route::get('audit-logs', [SystemController::class, 'auditLogs'])->middleware('permission:audit.view');
    Route::middleware('permission:settings.manage')->group(function () {
        Route::get('settings', [SystemController::class, 'settings']);
        Route::put('settings', [SystemController::class, 'updateSettings']);
    });
});
