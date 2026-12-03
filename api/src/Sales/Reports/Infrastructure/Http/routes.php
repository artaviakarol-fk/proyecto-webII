<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Sales\Reports\Infrastructure\Http\Controllers\DailyClosingController;
use Src\Sales\Reports\Infrastructure\Http\Controllers\LiveBoardController;

// Solo la administración ve cuánto se vendió en el día.
Route::get('reportes/cierre-diario', DailyClosingController::class)
    ->middleware(['auth:sanctum', 'negocio', 'abilities:administrar'])
    ->name('reports.daily-closing');

// Solo la administración ve el tablero en vivo; se actualiza con los eventos del canal privado de su negocio.
Route::get('reportes/tablero', LiveBoardController::class)
    ->middleware(['auth:sanctum', 'negocio', 'abilities:administrar'])
    ->name('reports.live-board');
