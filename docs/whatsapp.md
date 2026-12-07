# WhatsApp: consulta de saldo y avisos automáticos (extra #35, US-505)

Un cliente con fiado escribe `SALDO` o `AYUDA` al WhatsApp del negocio y recibe la respuesta; además, cuando se registra un abono o una venta a fiado, recibe un aviso automático con el monto del movimiento y su saldo nuevo. El número del negocio se **vincula con un código QR** (como WhatsApp Web) usando el paquete [`kstmostofa/laravel-whatsapp`](https://packagist.org/packages/kstmostofa/laravel-whatsapp), que es el que recomendó el docente. Las pruebas usan clientes ficticios; la demostración en vivo usa números de prueba de quienes la hacen.

## Qué hace

| El cliente escribe | El sistema responde |
|---|---|
| `SALDO` | Cuánto debe. Solo el monto, sin alertas del límite de crédito. |
| `AYUDA` (o cualquier otra cosa) | La lista de palabras disponibles. |
| Cualquier texto, desde un número que no está registrado | Nada: no se responde a quien no es cliente. |

- El cliente se identifica por el teléfono registrado en **Clientes** (se comparan los últimos 8 dígitos, así que `8357-0716` y `50683570716` son el mismo). Solo ve su propio saldo y no puede cambiarlo: el número solo lee. Para añadir otro cliente basta registrarlo con su teléfono.
- Si el mismo número está en dos clientes del negocio, o el cliente está inactivo, se trata como un número desconocido.
- Solo se responde a textos de una persona: no a grupos, estados, fotos ni a los mensajes que el propio número envió.
- WhatsApp a veces esconde el número detrás de un identificador interno (`...@lid`); el sistema consulta el contacto de la sesión para obtener el número real.
- Un mismo número puede hacer 10 consultas por hora (`WHATSAPP_QUERIES_PER_HOUR`); las demás se guardan como ignoradas y no se responden.
- Un mensaje que llega dos veces se responde una sola: su id es único en `mensajes_whatsapp`.

## Cómo funciona

1. Un proceso de Node (el *sidecar* del paquete, con `whatsapp-web.js`) mantiene abierta la sesión del número vinculado.
2. `php artisan whatsapp:web:listen main` escucha los eventos del sidecar y los convierte en eventos de Laravel. El listener `ReceiveWhatsappWebMessage` recibe cada texto y arma la respuesta.
3. La respuesta no sale en la misma lectura: queda en `mensajes_whatsapp` como `en_cola` y la envía el trabajo `EnviarWhatsApp` en la cola (`WebQrWhatsappSender` escribe por el sidecar).
4. El aviso automático lo dispara el evento `SaldoFiadoActualizado` (un abono, una venta a fiado o su anulación). Es un listener que encola el mismo trabajo, con el texto del aviso. **Si WhatsApp falla, la caja no se entera**: el evento sale después de confirmar la transacción y cualquier error se registra y se descarta.
5. Si el envío falla, el trabajo se reintenta 5 veces (a los 10 s, 1 min, 5 min y 15 min). Cuando se rinde, el mensaje queda `fallido` con el motivo.

La tabla `mensajes_whatsapp` guarda el cliente, la dirección (`entrante` o `saliente`), el tipo (`saldo`, `ayuda`, `desconocido`, `aviso`, `limite`), el estado, el id de WhatsApp y el error. **No guarda el texto de los mensajes.** Los textos están en `WhatsappTexts` (se cambian ahí, con su prueba).

## El paquete

Del paquete solo se usa el número vinculado (`WhatsApp::web()`), detrás de la interfaz `WhatsappSender` (`WebQrWhatsappSender`, en Infrastructure). La tabla `mensajes_whatsapp` con RLS y la lógica de saldo son propias, porque tienen que respetar el aislamiento por negocio. Por eso `config/laravel-whatsapp.php` apaga lo demás: su webhook de Meta, su interfaz de administración y el guardado de mensajes en `wa_*`.

Se probó primero la API Cloud de Meta, pero la cuenta de prueba quedó restringida (error `131031`, *Business Account locked*: el Administrador de WhatsApp exige verificar una empresa real). El docente confirmó el modo QR «en lugar de Meta», así que el código de Meta se quitó.

## Un solo negocio

El número vinculado atiende a **un negocio**: el de `WHATSAPP_NEGOCIO_ID`. Los clientes de otros negocios no reciben avisos ni consultan su saldo.

## Configuración

Variables del `.env` (nunca al repositorio):

| Variable | Qué es |
|---|---|
| `WHATSAPP_NEGOCIO_ID` | Negocio al que atiende el número. Sin él no se envía ni se responde nada. |
| `WHATSAPP_SESSION` | Nombre de la sesión vinculada (`main`). |
| `WHATSAPP_QUERIES_PER_HOUR` | Consultas por hora de un número (10). |

## Puesta en marcha (Windows, una vez)

1. `composer install` y, en `api/`, `php artisan whatsapp:sidecar:install` (instala el sidecar; pide Node 18 o más).
2. En el `.env`: `WHATSAPP_NEGOCIO_ID=<id del negocio>` (el de Teresita en los datos demo es `019a0000-0000-7000-8000-000000000001`).
3. `php artisan whatsapp:sidecar:start` y dejar abierta esa ventana.
4. `php artisan whatsapp:vincular`: guarda el QR en `storage/app/whatsapp/qr.png`; se escanea desde WhatsApp → Dispositivos vinculados. Termina con «Número vinculado».
5. En dos terminales aparte: `php artisan whatsapp:web:listen main` y `php artisan queue:work` (con `OPENSSL_CONF` puesto). En Docker, el servicio `queue` debe quedar **detenido** para que no le quite los trabajos al `queue:work` local.
6. Registrar el teléfono de un cliente en **Clientes**, escribir `SALDO` al número del negocio desde ese teléfono, y registrar un abono para ver el aviso.

Si el sidecar falla en Windows con `EBUSY` al cerrar sesión: `php artisan whatsapp:sidecar:stop`, borrar `storage\app\whatsapp-sidecar\sessions\session-main` y volver a vincular.

## Limitaciones conocidas

- Es una demostración local: el sidecar y la sesión viven en la computadora de quien la corre; no están desplegados en el servidor.
- El número vinculado es personal, así que conviene probar solo con quienes aceptan recibir los mensajes: escribir en masa a quien no lo espera puede hacer que WhatsApp bloquee el número.
- Las pruebas automáticas simulan el sidecar (`WhatsApp::fake()`) y no envían nada a ningún número.
