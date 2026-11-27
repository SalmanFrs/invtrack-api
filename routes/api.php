<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\WarehouseController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\StockMutationController;
use App\Http\Controllers\Api\StockTransferController;
use App\Http\Controllers\Api\DashboardController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/login', [AuthController::class, 'login']);

// Protected (Authentication Required)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Read-only: all roles can view Master Data
    Route::get('/warehouses', [WarehouseController::class, 'index']);
    Route::get('/warehouses/{warehouse}', [WarehouseController::class, 'show']);
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/categories/{category}', [CategoryController::class, 'show']);
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/{product}', [ProductController::class, 'show']);

    // Inventories & Stock Mutations
    Route::get('/inventories', [InventoryController::class, 'index']);
    Route::post('/inventories/mutate', [InventoryController::class, 'mutate']);
    Route::get('/stock-mutations', [StockMutationController::class, 'index']);

    // Super Admin only: manage Warehouses
    Route::middleware('role:super_admin')->group(function () {
        Route::post('/warehouses', [WarehouseController::class, 'store']);
        Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update']);
        Route::delete('/warehouses/{warehouse}', [WarehouseController::class, 'destroy']);
    });

    // Super Admin & Warehouse Lead: manage Categories & Products
    Route::middleware('role:super_admin|warehouse_lead')->group(function () {
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::put('/categories/{category}', [CategoryController::class, 'update']);
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);

        Route::post('/products', [ProductController::class, 'store']);
        Route::put('/products/{product}', [ProductController::class, 'update']);
        Route::delete('/products/{product}', [ProductController::class, 'destroy']);
    });

    // Stock Transfers
    Route::get('/stock-transfers', [StockTransferController::class, 'index']);
    Route::post('/stock-transfers', [StockTransferController::class, 'store']);
    Route::get('/stock-transfers/{stockTransfer}', [StockTransferController::class, 'show']);
    Route::post('/stock-transfers/{stockTransfer}/receive', [StockTransferController::class, 'receive']);

    // Super Admin & Warehouse Lead: Approve / Reject Transfer
    Route::middleware('role:super_admin|warehouse_lead')->group(function () {
        Route::post('/stock-transfers/{stockTransfer}/approve', [StockTransferController::class, 'approve']);
        Route::post('/stock-transfers/{stockTransfer}/reject', [StockTransferController::class, 'reject']);
    });

    // Dashboard Summary
    Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
});