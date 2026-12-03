<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Credit\Prepaid\Infrastructure\Http\Controllers\PrepaidController;

// La caja recibe el efectivo del cliente y lo carga a su saldo prepagado.
Route::post('saldo-prepago/recargas', [PrepaidController::class, 'topUp'])
    ->middleware(['auth:sanctum', 'negocio', 'ability:administrar,caja'])
    ->name('credit.prepaid.top-ups.store');

// El cliente consulta su propio saldo y sus movimientos; el cliente sale del token, nunca de la petición.
Route::get('saldo-prepago', [PrepaidController::class, 'show'])
    ->middleware(['auth:sanctum', 'negocio', 'abilities:comprar'])
    ->name('credit.prepaid.show');
