<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Sales\Purchases\Infrastructure\Http\Controllers\PurchaseController;

// El cliente compra lo que reservó y paga con la pasarela que elige o con su saldo prepagado; solo ve el pago de sus
// propias compras.
Route::prefix('compras')
    ->middleware(['auth:sanctum', 'negocio', 'abilities:comprar'])
    ->name('sales.purchases.')
    ->controller(PurchaseController::class)
    ->group(function (): void {
        Route::post('/', 'store')->name('store');
        Route::post('saldo', 'storeWithBalance')->name('balance.store');
        Route::get('{venta}/pago', 'show')->name('show')->whereUuid('venta');
    });
