<?php

declare(strict_types=1);

return [

    'text_invalid' => 'El proveedor es obligatorio y puede tener hasta :supplier caracteres; el detalle, hasta :detail.',
    'date_invalid' => 'Las fechas se escriben como AAAA-MM-DD.',
    'order_date_past' => 'La fecha del pedido no puede ser anterior a hoy.',
    'delivery_before_order' => 'La entrega no puede ser antes del día del pedido.',
    'not_scheduled' => 'Ese pedido ya fue recibido o cancelado.',
    'not_found' => 'El pedido no existe.',
    'reminder_not_found' => 'El recordatorio no existe o todavía no se ha enviado.',
    'calendar_id_invalid' => 'El ID del calendario no es válido. Se copia de la configuración del calendario, en "Integrar el calendario", y termina en @group.calendar.google.com.',
    'calendar_not_shared' => 'Google no nos deja escribir en ese calendario. Compártalo con :email con el permiso "Hacer cambios en los eventos" y vuelva a intentarlo.',
    'calendar_unavailable' => 'Google Calendar no está disponible en este momento. Intente de nuevo más tarde.',

];
