<?php

use App\Http\Controllers\Api\EcommerceOrderController;
use App\Http\Controllers\Api\EcommerceProductController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/ecommerce')
    ->middleware(['ecommerce.enabled', 'ecommerce.api', 'throttle:60,1'])
    ->group(function () {
        Route::post('/orders', [EcommerceOrderController::class, 'store']);
        Route::get('/orders/{order_no}', [EcommerceOrderController::class, 'show']);
        Route::post('/orders/{order_no}/cancel', [EcommerceOrderController::class, 'cancel']);
        Route::get('/products', [EcommerceProductController::class, 'index']);
    });
