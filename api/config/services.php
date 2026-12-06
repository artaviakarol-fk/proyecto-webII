<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // PayPal: only the sandbox (api-m.sandbox.paypal.com) is accepted while the course lasts.
    'paypal' => [
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'client_secret' => env('PAYPAL_CLIENT_SECRET'),
        'webhook_id' => env('PAYPAL_WEBHOOK_ID'),
        'base_url' => env('PAYPAL_BASE_URL', 'https://api-m.sandbox.paypal.com'),
        // PayPal does not charge colones: the total of the sale is converted to dollars with this rate.
        'colones_per_dollar' => (float) env('PAYPAL_COLONES_PER_DOLLAR', 500),
        // Pages of the front end where PayPal sends the buyer after approving or cancelling.
        'return_url' => env('PAYPAL_RETURN_URL'),
        'cancel_url' => env('PAYPAL_CANCEL_URL'),
    ],

    // ONVO Pay: only test keys (onvo_test_...) are accepted while the course lasts.
    'onvo' => [
        'secret' => env('ONVO_SECRET_KEY'),
        'publishable' => env('ONVO_PUBLISHABLE_KEY'),
        'webhook_secret' => env('ONVO_WEBHOOK_SECRET'),
        'base_url' => env('ONVO_BASE_URL', 'https://api.onvopay.com/v1'),
    ],

    // Google Gemini: reads the text of the cashier for the draft of a sale (US-308). Free tier key from Google AI Studio.
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
        // Models to try, in order, when the first one is overloaded (503) or fails; comma separated.
        'fallback_models' => env('GEMINI_FALLBACK_MODELS', ''),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'),
        // How many drafts may wait for the AI at the same time; the rest get a quick 503 so the API keeps answering.
        'max_concurrent' => (int) env('GEMINI_MAX_CONCURRENT', 2),
        // Cache store for those slots. It must not be the database: every request runs inside a transaction.
        'lock_store' => env('GEMINI_LOCK_STORE', 'file'),
    ],

    // Extra #35: WhatsApp con la API Cloud de Meta. Se usa el número de prueba de Meta y un solo negocio.
    'whatsapp' => [
        // Token de acceso de la app. Nunca se sube al repositorio.
        // Cómo se conecta con WhatsApp: "web" (número vinculado con un código QR, el que se usa) o "cloud" (API de Meta).
        'driver' => env('WHATSAPP_DRIVER', 'cloud'),
        // Nombre de la sesión del número vinculado con el código QR.
        'session' => env('WHATSAPP_SESSION', 'main'),
        'token' => env('WHATSAPP_TOKEN'),
        // Secreto de la app de Meta: con él se comprueba la firma X-Hub-Signature-256 de cada notificación.
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        // Palabra que se acuerda con Meta al configurar el webhook.
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        // Identificador del número desde el que se escribe.
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        // Negocio al que atiende ese número: solo sus clientes reciben avisos y consultan su saldo.
        'negocio_id' => env('WHATSAPP_NEGOCIO_ID'),
        // Plantilla aprobada por Meta del aviso automático y su idioma.
        'notice_template' => env('WHATSAPP_NOTICE_TEMPLATE', 'aviso_saldo'),
        'notice_language' => env('WHATSAPP_NOTICE_LANGUAGE', 'es'),
        // Consultas que un mismo número puede hacer en una hora; las demás no se responden.
        'queries_per_hour' => (int) env('WHATSAPP_QUERIES_PER_HOUR', 10),
    ],

    // Extra #36: los pedidos a proveedores en el Google Calendar del negocio, con una cuenta de servicio de Google.
    'google_calendar' => [
        // Llave JSON de la cuenta de servicio. Nunca se sube al repositorio: storage/app está en .gitignore.
        'credentials' => env('GOOGLE_CALENDAR_CREDENTIALS', storage_path('app/google/calendario.json')),
        'base_url' => env('GOOGLE_CALENDAR_BASE_URL', 'https://www.googleapis.com/calendar/v3'),
        // Cache del token de acceso. No puede ser la base de datos: cada petición y cada job corren en una transacción.
        'cache_store' => env('GOOGLE_CALENDAR_CACHE_STORE', 'file'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
