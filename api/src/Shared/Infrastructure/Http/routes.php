<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Shared\Infrastructure\Http\Controllers\ApiIndexController;
use Src\Shared\Infrastructure\Http\Controllers\BroadcastingAuthController;
use Src\Shared\Infrastructure\Http\Controllers\HealthController;
use Src\Shared\Infrastructure\Http\Controllers\OperationsPanelController;

Route::get('/', ApiIndexController::class)->name('api.index');

Route::get('health', HealthController::class)->name('health');

// Panel de operación: salud, estado de la cola y errores recientes. Solo el superadmin de la plataforma.
Route::get('plataforma/operacion', OperationsPanelController::class)
    ->middleware(['auth:sanctum', 'abilities:plataforma'])
    ->name('platform.operations');

// Permiso para escuchar un canal privado de Reverb, con el mismo token de la API. Las reglas están en routes/channels.php.
Route::post('broadcasting/auth', BroadcastingAuthController::class)->middleware('auth:sanctum')->name('broadcasting.auth');
