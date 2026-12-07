<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Red de seguridad de la cola: si el worker estuvo detenido, entrega los recordatorios atrasados y vence las reservas.
Schedule::command('cola:revisar-pendientes')->everyFiveMinutes()->withoutOverlapping();
