<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Src\Inventory\SupplierOrders\Infrastructure\Http\Controllers\CalendarLinkController;
use Src\Inventory\SupplierOrders\Infrastructure\Http\Controllers\SupplierOrderController;

// Solo la administración agenda los pedidos a proveedores y recibe sus recordatorios.
Route::middleware(['auth:sanctum', 'negocio', 'abilities:administrar'])
    ->name('inventory.supplier-orders.')
    ->controller(SupplierOrderController::class)
    ->group(function (): void {
        Route::get('pedidos-proveedor', 'index')->name('index');
        Route::post('pedidos-proveedor', 'store')->name('store');
        Route::post('pedidos-proveedor/{pedido}/recibido', 'receive')->name('receive')->whereUuid('pedido');
        Route::post('pedidos-proveedor/{pedido}/cancelar', 'cancel')->name('cancel')->whereUuid('pedido');
        Route::get('recordatorios', 'reminders')->name('reminders.index');
        Route::post('recordatorios/{recordatorio}/leido', 'read')->name('reminders.read')->whereUuid('recordatorio');
    });

// Extra #36: el Google Calendar del negocio donde se escriben los pedidos a proveedores.
Route::middleware(['auth:sanctum', 'negocio', 'abilities:administrar'])
    ->name('inventory.supplier-orders.calendar.')
    ->controller(CalendarLinkController::class)
    ->group(function (): void {
        Route::get('pedidos-proveedor/calendario', 'show')->name('show');
        Route::put('pedidos-proveedor/calendario', 'update')->name('update');
        Route::delete('pedidos-proveedor/calendario', 'destroy')->name('destroy');
    });
