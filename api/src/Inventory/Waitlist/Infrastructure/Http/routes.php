<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Inventory\Waitlist\Infrastructure\Http\Controllers\WaitlistController;

// El cliente se anota en la fila de un producto agotado; el cliente sale del token, nunca de la petición.
Route::prefix('lista-espera')
    ->middleware(['auth:sanctum', 'negocio', 'abilities:comprar'])
    ->name('inventory.waitlist.')
    ->controller(WaitlistController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::delete('{lugar}', 'destroy')->name('destroy')->whereUuid('lugar');
    });
