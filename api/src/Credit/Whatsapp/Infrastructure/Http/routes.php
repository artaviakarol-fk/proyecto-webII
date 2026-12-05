<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Credit\Whatsapp\Infrastructure\Http\Controllers\WhatsappWebhookController;

// WhatsApp (US-505): Meta confirma la dirección con un GET y luego envía los mensajes de los clientes con un POST firmado.
Route::controller(WhatsappWebhookController::class)
    ->middleware('throttle:120,1')
    ->prefix('webhooks/whatsapp')
    ->name('credit.whatsapp.')
    ->group(function (): void {
        Route::get('/', 'verify')->name('verify');
        Route::post('/', 'receive')->name('receive');
    });
