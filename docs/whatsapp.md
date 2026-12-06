# WhatsApp: consulta de saldo y avisos automáticos (extra #35, US-505)

Un cliente con fiado escribe `SALDO` o `AYUDA` al número de WhatsApp del negocio y recibe la respuesta; además, cuando se registra un abono o una venta a fiado, recibe un aviso automático con el monto del movimiento y su saldo nuevo. Se usa la API Cloud de Meta con su número de prueba, enviada con el paquete [`kstmostofa/laravel-whatsapp`](https://packagist.org/packages/kstmostofa/laravel-whatsapp), y datos ficticios.

## Qué hace

| El cliente escribe | El sistema responde |
|---|---|
| `SALDO` | Cuánto debe. Solo el monto, sin alertas del límite de crédito. |
| `AYUDA` (o cualquier otra cosa) | La lista de palabras disponibles. |
| Cualquier texto, desde un número que no está registrado | Una respuesta genérica, sin datos de ningún cliente. |

- El cliente se identifica por su número registrado (se comparan los últimos 8 dígitos, así que `8357-0716` y `50683570716` son el mismo). Solo ve su propio saldo y no puede cambiarlo: el número solo lee.
- Si el mismo número está en dos clientes del negocio, o el cliente está inactivo, se trata como un número desconocido.
- Un mismo número puede hacer 10 consultas por hora (`WHATSAPP_QUERIES_PER_HOUR`); las demás se guardan como ignoradas y no se responden.
- Meta puede entregar el mismo mensaje dos veces: el id del mensaje es único en `mensajes_whatsapp`, así que se responde una sola vez.

## Cómo funciona

1. `GET /api/v1/webhooks/whatsapp`: Meta confirma la dirección con la palabra acordada (`WHATSAPP_VERIFY_TOKEN`).
2. `POST /api/v1/webhooks/whatsapp`: Meta envía los mensajes. Se acepta solo con la firma `X-Hub-Signature-256` hecha con el secreto de la app (`WHATSAPP_APP_SECRET`); si falta o no coincide, 401. Con la firma comprobada siempre se responde 200, para que Meta no insista.
3. La respuesta no sale en la misma petición: queda en `mensajes_whatsapp` como `en_cola` y la envía el trabajo `EnviarWhatsApp` en la cola.
4. El aviso automático lo dispara el evento `SaldoFiadoActualizado` (un abono, una venta a fiado o su anulación). Es un listener que encola el mismo trabajo. **Si WhatsApp falla, la caja no se entera**: el evento ya salió después de confirmar la transacción y cualquier error se registra y se descarta.
5. Si Meta rechaza el mensaje, el trabajo se reintenta 5 veces (a los 10 s, 1 min, 5 min y 15 min). Cuando se rinde, el mensaje queda `fallido` con el motivo (por ejemplo, `131031`).

La tabla `mensajes_whatsapp` guarda el cliente, la dirección (`entrante` o `saliente`), el tipo (`saldo`, `ayuda`, `desconocido`, `aviso`, `limite`), el estado, el id de WhatsApp y el error. **No guarda el texto de los mensajes.**

## El paquete

Del paquete `kstmostofa/laravel-whatsapp` solo se usa el envío por la API Cloud de Meta (`WhatsApp::messages()->sendText()` y `sendTemplate()`), detrás de la interfaz `WhatsappSender` (`CloudApiWhatsappSender`, en Infrastructure). El webhook, la tabla `mensajes_whatsapp` con RLS y la lógica de saldo son propios, porque tienen que respetar el aislamiento por negocio. Por eso `config/laravel-whatsapp.php` apaga lo demás del paquete: su webhook, su interfaz de administración, el servicio no oficial por código QR y el guardado de mensajes en `wa_*`.

## Un solo negocio

El número de prueba de Meta es uno solo, así que WhatsApp atiende a **un negocio**: el de `WHATSAPP_NEGOCIO_ID`. Los clientes de otros negocios no reciben avisos ni consultan su saldo. Para dar un número a cada negocio habría que guardar el `phone_number_id` en cada negocio; queda fuera de este extra.

## Configuración

Variables del `.env` del servidor (nunca al repositorio):

| Variable | Qué es |
|---|---|
| `WHATSAPP_TOKEN` | Token de acceso de la app de Meta. |
| `WHATSAPP_APP_SECRET` | Secreto de la app, para comprobar la firma. |
| `WHATSAPP_VERIFY_TOKEN` | Palabra que se acuerda con Meta al configurar el webhook. |
| `WHATSAPP_API_VERSION` | Versión de la API Graph de Meta (`v27.0`). |
| `WHATSAPP_PHONE_NUMBER_ID` | Identificador del número desde el que se escribe. |
| `WHATSAPP_NEGOCIO_ID` | Negocio al que atiende ese número. |
| `WHATSAPP_NOTICE_TEMPLATE`, `WHATSAPP_NOTICE_LANGUAGE` | Plantilla aprobada del aviso (`aviso_saldo`, `es`). |
| `WHATSAPP_QUERIES_PER_HOUR` | Consultas por hora de un número (10). |

En Meta, el webhook apunta a `https://<dominio>/api/v1/webhooks/whatsapp` y se suscribe al campo `messages`.

## Plantilla del aviso

WhatsApp solo deja escribir un texto libre a quien escribió en las últimas 24 horas; un aviso automático necesita una **plantilla aprobada por Meta**. Nombre `aviso_saldo`, idioma `es`, categoría *Utilidad*, con cuatro valores:

> Hola {{1}}, registramos {{2}} por {{3}}. Su saldo pendiente es {{4}}.

Ejemplo: «Hola Doña María, registramos un abono por ₡2 500. Su saldo pendiente es ₡10 000.»

## Limitación conocida

Las pruebas automáticas simulan a Meta (con un cliente falso del paquete) y no envían nada a ningún número. La cuenta de prueba de Meta de este proyecto está restringida (error `131031`, *Business Account locked*): el Administrador de WhatsApp pide verificar la empresa antes de poder enviar mensajes, y el portafolio de pruebas no tiene datos de una empresa real. Así que el envío real no se pudo comprobar. El panel de webhooks de prueba de Meta sí recibió los eventos de mensajes del número, que es lo que usa la recepción.
