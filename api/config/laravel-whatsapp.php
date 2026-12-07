<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Paquete kstmostofa/laravel-whatsapp (Extra #35)
|--------------------------------------------------------------------------
|
| Del paquete solo se usa el número vinculado con un código QR (WhatsApp::web()). La tabla de mensajes y el aislamiento
| por negocio son propios, así que se apagan las demás piezas: su webhook de la API de Meta, su interfaz de
| administración y el guardado de mensajes. Esta configuración se mezcla con la del paquete: lo que no se lista aquí
| queda por defecto.
|
*/

return [
    'webhook' => ['enabled' => false],
    'ui' => ['enabled' => false],
    'web' => ['enabled' => true],
    'persist' => ['incoming_messages' => false, 'sessions' => false],
];
