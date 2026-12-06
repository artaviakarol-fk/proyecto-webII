<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Paquete kstmostofa/laravel-whatsapp (Extra #35)
|--------------------------------------------------------------------------
|
| Del paquete solo se usa el envío por la API Cloud de Meta (WhatsApp::messages()). El webhook, la tabla de mensajes
| y las reglas de aislamiento por negocio son propios, así que se apagan todas las demás piezas del paquete: su webhook
| (el nuestro es /api/v1/webhooks/whatsapp), su interfaz de administración, el servicio no oficial por código QR y el
| guardado de mensajes. Esta configuración se mezcla con la del paquete: lo que no se lista aquí queda por defecto.
|
*/

return [
    'base_host' => 'graph.facebook.com',
    'api_version' => env('WHATSAPP_API_VERSION', 'v27.0'),
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    'access_token' => env('WHATSAPP_TOKEN'),
    'timeout' => 10,

    'webhook' => ['enabled' => false],
    'ui' => ['enabled' => false],
    'web' => ['enabled' => false],
    'persist' => ['incoming_messages' => false, 'sessions' => false],
];
