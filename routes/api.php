<?php

use App\Http\Controllers\Api\V1\AcceptEmployeeInvitationController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\EmployeeInvitationController;
use App\Http\Controllers\Api\V1\ExchangeController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PurchaseController;
use App\Http\Controllers\Api\V1\ReceiptController;
use App\Http\Controllers\Api\V1\ReceivableController;
use App\Http\Controllers\Api\V1\RetailSaleController;
use App\Http\Controllers\Api\V1\ShopController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\WholesaleSaleController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', fn () => response()->json([
        'data' => ['status' => 'ok'],
    ]))->name('api.v1.health');

    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:register')
        ->name('api.v1.auth.register');
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('api.v1.auth.login');
    Route::post('/employee-invitations/accept', AcceptEmployeeInvitationController::class)
        ->middleware('throttle:10,1')
        ->name('api.v1.employee-invitations.accept');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
    });

    Route::middleware(['auth:sanctum', 'tenant'])->group(function (): void {
        Route::get('/shops', [ShopController::class, 'index'])->name('api.v1.shops.index');
        Route::post('/shops', [ShopController::class, 'store'])->name('api.v1.shops.store');
        Route::get('/shops/{shop}', [ShopController::class, 'show'])
            ->middleware('shop')
            ->name('api.v1.shops.show');
        Route::get('/shops/{shop}/dashboard', DashboardController::class)
            ->middleware('shop')
            ->name('api.v1.shops.dashboard');
        Route::get('/shops/{shop}/audit-logs', [AuditLogController::class, 'index'])
            ->middleware('shop')
            ->name('api.v1.shops.audit-logs.index');
        Route::get('/shops/{shop}/transactions/{transaction}/receipt', [ReceiptController::class, 'show'])
            ->middleware('shop')
            ->name('api.v1.shops.transactions.receipt');

        Route::middleware('shop')->prefix('/shops/{shop}/customers')->name('api.v1.shops.customers.')->group(function (): void {
            Route::get('/', [CustomerController::class, 'index'])->name('index');
            Route::post('/', [CustomerController::class, 'store'])->name('store');
            Route::get('/{customer}', [CustomerController::class, 'show'])->name('show');
            Route::patch('/{customer}', [CustomerController::class, 'update'])->name('update');
        });

        Route::middleware('shop')->prefix('/shops/{shop}/employee-invitations')->name('api.v1.shops.employee-invitations.')->group(function (): void {
            Route::get('/', [EmployeeInvitationController::class, 'index'])->name('index');
            Route::post('/', [EmployeeInvitationController::class, 'store'])->name('store');
            Route::post('/{invitation}/resend', [EmployeeInvitationController::class, 'resend'])->name('resend');
            Route::delete('/{invitation}', [EmployeeInvitationController::class, 'destroy'])->name('destroy');
        });

        Route::middleware('shop')->prefix('/shops/{shop}/suppliers')->name('api.v1.shops.suppliers.')->group(function (): void {
            Route::get('/', [SupplierController::class, 'index'])->name('index');
            Route::post('/', [SupplierController::class, 'store'])->name('store');
            Route::get('/{supplier}', [SupplierController::class, 'show'])->name('show');
            Route::patch('/{supplier}', [SupplierController::class, 'update'])->name('update');
        });

        Route::middleware('shop')->prefix('/shops/{shop}/brands')->name('api.v1.shops.brands.')->group(function (): void {
            Route::get('/', [CatalogController::class, 'brands'])->name('index');
            Route::post('/', [CatalogController::class, 'storeBrand'])->name('store');
            Route::patch('/{brand}', [CatalogController::class, 'updateBrand'])->name('update');
        });

        Route::middleware('shop')->prefix('/shops/{shop}/products')->name('api.v1.shops.products.')->group(function (): void {
            Route::get('/', [CatalogController::class, 'products'])->name('index');
            Route::post('/', [CatalogController::class, 'storeProduct'])->name('store');
            Route::get('/{product}', [CatalogController::class, 'showProduct'])->name('show');
            Route::patch('/{product}', [CatalogController::class, 'updateProduct'])->name('update');
            Route::get('/{product}/variants', [CatalogController::class, 'variants'])->name('variants.index');
            Route::post('/{product}/variants', [CatalogController::class, 'storeVariant'])->name('variants.store');
            Route::get('/{product}/variants/{variant}', [CatalogController::class, 'showVariant'])->name('variants.show');
            Route::patch('/{product}/variants/{variant}', [CatalogController::class, 'updateVariant'])->name('variants.update');
        });

        Route::middleware('shop')->prefix('/shops/{shop}/devices')->name('api.v1.shops.devices.')->group(function (): void {
            Route::get('/', [DeviceController::class, 'index'])->name('index');
            Route::post('/', [DeviceController::class, 'store'])->name('store');
            Route::get('/{device}', [DeviceController::class, 'show'])->name('show');
            Route::patch('/{device}', [DeviceController::class, 'update'])->name('update');
            Route::patch('/{device}/identifiers', [DeviceController::class, 'replaceIdentifiers'])->name('identifiers.update');
            Route::get('/{device}/history', [DeviceController::class, 'history'])->name('history');
        });

        Route::middleware('shop')->prefix('/shops/{shop}/inventory')->name('api.v1.shops.inventory.')->group(function (): void {
            Route::get('/', [InventoryController::class, 'summary'])->name('summary');
            Route::get('/movements', [InventoryController::class, 'movements'])->name('movements.index');
            Route::post('/transfers', [InventoryController::class, 'transfer'])->name('transfers.store');
            Route::post('/adjustments', [InventoryController::class, 'adjust'])->name('adjustments.store');
        });

        Route::middleware('shop')->prefix('/shops/{shop}/purchases')->name('api.v1.shops.purchases.')->group(function (): void {
            Route::get('/', [PurchaseController::class, 'index'])->name('index');
            Route::post('/', [PurchaseController::class, 'store'])->name('store');
            Route::get('/{purchase}', [PurchaseController::class, 'show'])->name('show');
        });

        Route::middleware('shop')->prefix('/shops/{shop}/sales/retail')->name('api.v1.shops.sales.retail.')->group(function (): void {
            Route::get('/', [RetailSaleController::class, 'index'])->name('index');
            Route::post('/', [RetailSaleController::class, 'store'])->name('store');
            Route::get('/{sale}', [RetailSaleController::class, 'show'])->name('show');
        });

        Route::middleware('shop')->prefix('/shops/{shop}/sales/wholesale')->name('api.v1.shops.sales.wholesale.')->group(function (): void {
            Route::get('/', [WholesaleSaleController::class, 'index'])->name('index');
            Route::post('/', [WholesaleSaleController::class, 'store'])->name('store');
            Route::get('/{sale}', [WholesaleSaleController::class, 'show'])->name('show');
        });

        Route::middleware('shop')->prefix('/shops/{shop}/exchanges')->name('api.v1.shops.exchanges.')->group(function (): void {
            Route::get('/', [ExchangeController::class, 'index'])->name('index');
            Route::post('/', [ExchangeController::class, 'store'])->name('store');
            Route::get('/{exchange}', [ExchangeController::class, 'show'])->name('show');
        });

        Route::middleware('shop')->prefix('/shops/{shop}/transactions/{transaction}/payments')->name('api.v1.shops.transactions.payments.')->group(function (): void {
            Route::get('/', [PaymentController::class, 'index'])->name('index');
            Route::post('/', [PaymentController::class, 'store'])->name('store');
        });

        Route::middleware('shop')->prefix('/shops/{shop}/receivables')->name('api.v1.shops.receivables.')->group(function (): void {
            Route::get('/', [ReceivableController::class, 'index'])->name('index');
        });
    });
});
