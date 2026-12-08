# Minisúper Teresita — API

[![CI](https://github.com/artaviakarol-fk/proyecto-webII/actions/workflows/ci.yml/badge.svg)](https://github.com/artaviakarol-fk/proyecto-webII/actions/workflows/ci.yml)

Proyecto del curso **ISW-621 Web II**. API REST en **Laravel (PHP)** para la gestión de un minisúper: inventario, ventas, fiado con límite, proveedores y más, con un cliente web en **Vue 3 y TypeScript** que la consume.

**Equipo:** Las Chicas Superpoderosas — Karol Artavia (`artaviakarol-fk`) y Jania (`jania02`).

## Estructura del repositorio

| Ruta | Contenido |
|---|---|
| [`api/`](api/) | API REST en Laravel. El código del producto vive en `api/src/`. |
| [`client/`](client/) | Cliente web en Vue 3 con TypeScript. Los tipos de la API se generan desde `api/openapi/v1.json`. |
| [`docs/architecture.md`](docs/architecture.md) | Estructura, capas, regla de dependencias, errores y rutas. |
| [`docs/adr/`](docs/adr/) | Decisiones de arquitectura (ADR), una por archivo. |
| [`docs/data-model.md`](docs/data-model.md) | Diagrama y detalle de cada tabla, formas normales y excepciones. |
| [`docs/database.md`](docs/database.md) | Roles de PostgreSQL, migraciones, índices, convenciones y Row Level Security. |
| [`docs/patterns.md`](docs/patterns.md) | Patrones de diseño adoptados, previstos y descartados. |
| [`docs/ubiquitous-language.md`](docs/ubiquitous-language.md) | Glosario del negocio: el mismo término en el código, la base y la API. |
| [`docs/despliegue.md`](docs/despliegue.md) | Despliegue en el VPS con Docker y Caddy. |
| [`docs/rendimiento.md`](docs/rendimiento.md) | Cómo medir cuánto tarda la API (`scripts/medir-rendimiento.sh`), qué se encontró y qué se cambió. |

## Arquitectura

La API combina **arquitectura hexagonal** (puertos y adaptadores) con diseño guiado por el dominio, siguiendo la misma estructura del proyecto guía del curso, [SodaYa-Hexagonal](https://github.com/BryanChavesSalas/SodaYa-Hexagonal). El código del producto vive en `api/src/`, bajo el namespace `Src\`, organizado por contexto y módulo y, dentro de cada módulo, en tres capas:

```
Infrastructure  ──▶  Application  ──▶  Domain
```

El dominio no depende de Laravel y la prueba `tests/Architecture/LayerDependencyTest.php` lo verifica en cada cambio. El detalle está en [docs/architecture.md](docs/architecture.md).

## Avance 1: qué entregamos y cómo se relaciona con el enunciado

El enunciado está pensado para un sistema de reservas de servicios, pero nuestro proyecto es un minisúper real (lo definimos en la ficha y lo hablamos con el dueño). Por eso adaptamos cada punto del Avance 1 a lo que hace un minisúper:

| El enunciado pide | Lo que hicimos en el Minisúper Teresita | Dónde verlo |
|---|---|---|
| Catálogo con su precio | Catálogo de productos con código, categoría, precio de venta, costo y foto | `GET/POST/PUT/DELETE /productos` |
| Horarios de atención del negocio | El horario de la semana, por día y con hasta 3 tramos (por ejemplo, cerrar al mediodía). También dice si el negocio está abierto ahora, en hora de Costa Rica | `GET/PUT /negocio/horario` |
| Horarios de cada colaborador | No lo hicimos: en la ficha dijimos que el sistema no administra horarios de empleados | — |
| Disponibilidad real | El stock vendible (el stock menos las unidades vencidas) y si el producto está agotado | `GET /productos/{id}/disponibilidad` |
| Reservas con CRUD | Para nosotras las reservas son las **ventas**: se crean (las unidades salen del stock), se listan, se consultan, se modifican mientras están abiertas, se cobran y se anulan (las unidades vuelven al stock) | `/ventas` |
| Control de concurrencia en la reserva | Si dos cajas venden la última unidad al mismo tiempo, una la consigue y la otra recibe un `409`. Para eso bloqueamos el producto en la base de datos | `LastUnitRaceTest` |
| Datos aislados por negocio | El negocio sale del token y PostgreSQL filtra las filas con Row Level Security. Si piden algo de otro negocio, responde `404` | [Sesión y aislamiento](#sesión-y-aislamiento-por-negocio) |
| Documentación con Scramble | Documentación interactiva y el contrato OpenAPI | `/docs/api` y `api/openapi/v1.json` |
| Pruebas con Pest y CI en verde | Pint, Larastan (nivel 8) y Pest corren en cada pull request | `.github/workflows/ci.yml` |
| Sistema desplegado | Un VPS con Docker y Caddy, con HTTPS automático | [Despliegue](#despliegue) |

## Avance 2: qué entregamos y cómo se relaciona con la rúbrica

| La rúbrica pide | Lo que hicimos en el Minisúper Teresita | Dónde verlo |
|---|---|---|
| **Seguridad y permisos:** autenticación con Sanctum | Cada sesión es un token de Sanctum con las habilidades de su rol. Cerrar sesión revoca el token | `POST /tokens`, `DELETE /tokens/actual` |
| Permisos por rol | Cuatro roles: administrador (`administrar`, `caja`, `inventario`), cajero (`caja`), bodeguero (`inventario`) y cliente (`comprar`). Cada ruta exige su habilidad y responde `403` si no la tiene. El registro público siempre crea el rol cliente | `PermisosRolTest` (matriz de rutas por rol) |
| Permisos por propiedad del recurso | Un cliente solo ve y cancela **sus** reservas y solo consulta el pago de **sus** compras; las ajenas responden `404` | `ReservationsTest`, `PurchasesTest` |
| Aislamiento entre negocios que resiste intentos de burlarlo | El negocio sale del token, nunca de la petición, y PostgreSQL filtra cada tabla con Row Level Security. Pedir un recurso de otro negocio responde `404` | [Sesión y aislamiento](#sesión-y-aislamiento-por-negocio) |
| **Cobro confirmado por webhook:** verifica el origen | ONVO: la firma del encabezado `X-Onvo-Signature` (HMAC-SHA256 de «tiempo.cuerpo» con el secreto `whsec_`, tolerancia de 5 minutos) o, en el formato anterior, el secreto de `X-Webhook-Secret`; siempre en tiempo constante (`hash_equals`). PayPal: la firma se verifica con `verify-webhook-signature`. Una notificación sin prueba responde `401` | `POST /webhooks/pagos/{negocio}` y `/webhooks/pagos/{negocio}/{pasarela}` |
| Es idempotente | Cada evento se guarda en `webhook_eventos`; si el proveedor lo reenvía, se procesa una sola vez | `PaymentWebhookTest` |
| El estado coincide con el del proveedor | El estado del pago nunca se toma de la notificación ni del navegador: la API se lo pregunta a la pasarela. La compra del cliente une **reserva → venta → pago → webhook** | `PaymentWebhookTest`, `POST /compras` |
| **Cliente que consume la API:** reserva y paga | El cliente se registra, ve el catálogo con fotos, reserva por 15 minutos con control de concurrencia ("Comprar") y paga eligiendo ONVO o PayPal. El personal tiene caja, ventas, fiado, bodega y cierre diario | [`client/`](client/) |
| Estados de carga, error y vacío | Las pantallas que cargan datos usan el componente `StateBox` (cargando, error con "Reintentar" y vacío); el inicio de sesión y el registro muestran su propio estado de carga y error | `client/src/__tests__` |
| Tipos generados desde la documentación | `openapi-typescript` genera `client/src/services/schema.d.ts` desde `api/openapi/v1.json` | [Cliente web](#cliente-web) |
| **Funcionalidad de IA:** datos estructurados | El cajero escribe la venta en texto libre y Gemini devuelve JSON con un esquema fijo (`responseSchema`) | `POST /ventas/borrador-ia`, botón "Dictar venta" en la caja |
| Validados antes de usarse | La respuesta se vuelve a validar y se contrasta con el catálogo, el stock y el límite de fiado. Es solo un borrador: la venta no se registra hasta que el cajero presiona **Cobrar** | `SaleDraftFromTextTest` |
| El sistema sigue funcionando si el proveedor falla | Si Gemini no responde se prueban los modelos de respaldo (`GEMINI_FALLBACK_MODELS`) y, si todos fallan, la API responde un `503` controlado y la venta se registra a mano | `SaleDraftFromTextTest` |

## Entrega final: qué entregamos y cómo se relaciona con el enunciado

| El enunciado pide | En el Minisúper Teresita | Dónde verlo |
|---|---|---|
| Bonos prepagados | Saldo prepagado del cliente, que nunca queda negativo | `SaldoConcurrenciaTest` |
| Lista de espera | Fila por producto agotado: al entrar mercadería se aparta para el primero y, si la oferta vence, pasa al siguiente | `ListaEsperaTest` |
| Recordatorios y expiración en cola | Recordatorios de pedidos a proveedores y vencimiento de reservas | `RecordatoriosPedidosTest`, `VencimientoReservasTest` |
| Agenda en vivo | Tablero del negocio que se actualiza sin recargar (Reverb) | `TableroEnVivoTest` |
| Funcionalidad de IA | "Dictar venta": texto libre convertido en un borrador validado | [docs/ia-evaluacion.md](docs/ia-evaluacion.md) |
| Observabilidad | Ruta de salud, panel de operación y registro con contexto | [docs/observabilidad.md](docs/observabilidad.md) |
| Auditoría atendida | Cinco hallazgos respondidos, con su pull request y sus pruebas | [docs/auditoria-recibida.md](docs/auditoria-recibida.md) |

### Pruebas manuales en el sistema desplegado

Además de las pruebas automáticas, el equipo probó en https://15-235-92-245.sslip.io:

| Qué se probó | Cómo | Resultado |
|---|---|---|
| Funcionalidad de IA ("Dictar venta") | Desde la caja del sistema publicado | Funcionó |
| Tablero en vivo | Con varias cuentas de cliente creadas en el sistema publicado | El tablero se actualizó en vivo |

## Puesta en marcha

La API se ejecuta **en local con Docker** (API + PostgreSQL) y el cliente web con Node.js (ver [Cliente web](#cliente-web)).

Requisitos: Docker Desktop.

```bash
cp .env.example .env      # definir DB_PASSWORD y DB_ADMIN_PASSWORD con contraseñas propias
docker compose up -d --build
docker compose exec api php artisan db:seed   # dos negocios ficticios con sus cuentas
```

La primera vez tarda unos minutos: crea los roles de PostgreSQL, instala dependencias, genera la clave de la app y corre las migraciones.

> **Si ya tenían la base de Docker de antes del aislamiento por negocio**, bórrenla una vez para que se creen los roles nuevos: `docker compose down -v` y luego `docker compose up -d --build`. Se pierden los datos locales, que se recuperan con el `db:seed`.

- API: <http://localhost:8000>
- Ruta de salud: <http://localhost:8000/api/v1/health>
- PostgreSQL de Docker: `localhost:5433` (usa el 5433 para no chocar con un PostgreSQL instalado en la compu)

Para detenerlo: `docker compose down`.

### Cliente web

Requisitos: Node.js 22.18 o superior y la API corriendo.

```bash
cd client
cp .env.example .env      # VITE_NEGOCIO_ID=019a0000-0000-7000-8000-000000000001 (Minisúper Teresita del db:seed)
npm install
npm run dev               # http://localhost:5173
```

En desarrollo, Vite reenvía `/api` a `http://localhost:8000`, así que la API no necesita CORS. Vite lee `client/.env` solo al arrancar.

Si cambia la API, se regeneran la documentación y los tipos del cliente:

```bash
docker compose exec api composer openapi                                     # api/openapi/v1.json
cd client && npx openapi-typescript ../api/openapi/v1.json -o src/services/schema.d.ts
```

Pruebas del cliente: `npm run type-check`, `npm run lint` y `npm run test:unit -- --run`.

### Despliegue

El sistema se despliega en un VPS con Docker y Caddy (HTTPS automático). La guía paso a paso está en [docs/despliegue.md](docs/despliegue.md).

Después del primer despliegue, cada vez que el CI de `main` termina en verde, el workflow `Despliegue` actualiza el servidor solo (respaldo de la base, migraciones, workers recreados y comprobación de `/api/v1/health`, con vuelta a la versión anterior si falla). El procedimiento, los secretos que necesita y cómo volver atrás están en [docs/despliegue.md](docs/despliegue.md#despliegue-automatizado).

**Sistema desplegado:**

- Aplicación web: https://15-235-92-245.sslip.io
- API: https://15-235-92-245.sslip.io/api/v1
- Documentación: https://15-235-92-245.sslip.io/docs/api
- Salud: https://15-235-92-245.sslip.io/api/v1/health

### Ruta de salud

`GET /api/v1/health` siempre responde `200` e indica el estado de la aplicación y de la base de datos:

```json
{
  "status": "ok",
  "checks": { "app": "ok", "database": "ok" },
  "checked_at": "2026-10-12T14:00:00-06:00"
}
```

Si la base de datos no responde, `status` es `degraded` y `database` es `unavailable`.

### Errores de la API

Todos los errores se devuelven en formato **RFC 9457** (`application/problem+json`), con `type`, `title`, `status`, `detail` e `instance`, y con los mensajes en español desde `api/lang/es`. Los errores de validación incluyen además `errores` por campo. Cada respuesta lleva el encabezado `X-Request-Id`, que se repite en `instance`. La tabla completa está en [docs/architecture.md](docs/architecture.md#errores).

### Sin Docker

Requisitos: PHP 8.4 o superior, Composer 2 y PostgreSQL.

```bash
cd api
composer install
# Una sola vez, como superusuario: crea los roles minisuper_owner y minisuper_app y las bases
psql -U postgres -v owner_password='...' -v app_password='...' -f database/roles.sql
cp .env.example .env      # poner esas contraseñas en DB_ADMIN_PASSWORD y DB_PASSWORD
php artisan key:generate
php artisan migrate --database=pgsql_admin   # las migraciones las corre el dueño del esquema
php artisan db:seed
php artisan serve
```

Las pruebas (`vendor/bin/pest`) usan la base `minisuper_testing`, que también crea `roles.sql`.

### Sesión y aislamiento por negocio

Cada cuenta pertenece a un negocio. Para usar la API se pide un token y se envía en cada petición:

```bash
curl -X POST http://localhost:8000/api/v1/tokens \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"correo":"admin@teresita.test","contrasena":"password","dispositivo":"Mi compu"}'

curl http://localhost:8000/api/v1/negocio -H 'Authorization: Bearer <token>' -H 'Accept: application/json'
```

Con el mismo token, `GET /api/v1/usuario` dice quién inició sesión, con su rol y sus permisos. Para cerrar la sesión, `DELETE /api/v1/tokens/actual` revoca el token de ese dispositivo y `DELETE /api/v1/tokens` revoca todos los de la cuenta. Desde ese momento el token responde `401`. El login permite 10 intentos por minuto.

El negocio **siempre sale de la cuenta del token**, nunca del cuerpo ni de la URL, y PostgreSQL (Row Level Security) solo deja ver las filas de ese negocio. Un recurso de otro negocio responde `404`, igual que uno que no existe. El detalle está en [docs/architecture.md](docs/architecture.md#aislamiento-por-negocio).

Cuentas de demostración (`php artisan db:seed`, contraseña `password`, datos ficticios):

| Negocio | Correo | Rol |
|---|---|---|
| Minisúper Teresita | `admin@teresita.test` | administrador |
| Minisúper Teresita | `caja@teresita.test` | cajero |
| Minisúper Teresita | `bodega@teresita.test` | bodeguero |
| Minisúper La Esquina | `admin@laesquina.test` | administrador |
| Minisúper La Esquina | `caja@laesquina.test` | cajero |
| Plataforma | `jania@tuminisuper.test` | superadmin |
| Plataforma | `karol@tuminisuper.test` | superadmin |

> **Datos personales:** todos los datos de prueba son ficticios y no corresponden a personas reales. Esto importa porque el borrador de venta con IA envía a Google Gemini los nombres de los productos y de los clientes de fiado del negocio; por eso nunca deben cargarse nombres reales.

La pantalla de inicio de sesión no muestra estas cuentas; para probar como cliente, cree una en "Crear cuenta de cliente".

## Flujo de trabajo

- `main`: versión estable. `develop`: integración.
- Ninguna de las dos recibe commits directos: todo entra por **pull request** con al menos **1 aprobación** de la otra integrante.
- Ramas de trabajo, creadas desde `develop`:

| Prefijo | Uso | Ejemplo |
|---|---|---|
| `feature/` | funcionalidad nueva | `feature/product-crud` |
| `fix/` | corrección de errores | `fix/stock-negative` |
| `chore/` | configuración y mantenimiento | `chore/ci-workflow` |

- Commits en **inglés** con [Conventional Commits](https://www.conventionalcommits.org/): `tipo(alcance opcional): descripción`.
  Tipos: `feat`, `fix`, `chore`, `docs`, `ci`, `test`, `refactor`.
  Ejemplo: `feat(sales): add credit limit validation`.
- Cada PR usa la plantilla de `.github/pull_request_template.md`.

## Variables de entorno

El archivo `.env` **no se sube al repositorio**. Se copia desde `api/.env.example` y cada integrante o servidor define sus propios valores.

## Cobro con ONVO Pay y PayPal (Investigación 1)

Cada pago puede elegir su pasarela (`onvo` o `paypal`); si no la elige, se usa la que diga `PAYMENT_GATEWAY`. Las pasarelas disponibles se consultan en `GET /pagos/pasarelas`. El monto sale del total de la venta en el servidor; el cliente nunca lo envía. Comparación de proveedores y decisiones: [docs/investigacion-1.md](docs/investigacion-1.md). Diseño: [ADR 0010](docs/adr/0010-payments-through-a-gateway-port.md).

### Variables de entorno

Copie `api/.env.example` a `api/.env` y llene solo las de la pasarela que va a usar. **Solo se aceptan credenciales de prueba**: ONVO rechaza llaves que no empiecen con `onvo_test_` y PayPal solo acepta `api-m.sandbox.paypal.com`. El `.env` real nunca se sube.

| Variable | Para qué |
|---|---|
| `PAYMENT_GATEWAY` | Pasarela por defecto cuando el pago no elige una: `onvo` (por defecto) o `paypal` |
| `ONVO_SECRET_KEY` | Llave secreta de prueba (`onvo_test_...`), en el panel de ONVO, modo prueba |
| `ONVO_PUBLISHABLE_KEY` | Llave pública de prueba; la usa el cliente para crear el método de pago |
| `ONVO_SINPE_NUMBER` | Número que se muestra para transferir por SINPE Móvil (opcional) |
| `PAYPAL_CLIENT_ID`, `PAYPAL_CLIENT_SECRET` | Credenciales de la app REST del sandbox: developer.paypal.com → *Apps & Credentials* |
| `PAYPAL_COLONES_PER_DOLLAR` | Tipo de cambio para convertir el total a USD (PayPal no cobra colones). Ej.: `456.32` |
| `PAYPAL_RETURN_URL`, `PAYPAL_CANCEL_URL` | A dónde vuelve el comprador después de aprobar o cancelar en PayPal. Opcionales en local; **obligatorias en el servidor** (ver [despliegue](docs/despliegue.md#pagos-en-el-servidor)) |

### Cambiar de pasarela

El cliente o el cajero elige la pasarela en cada pago (campo `pasarela`), sin tocar el `.env`. Para cambiar la pasarela **por defecto** se cambia una sola línea, sin tocar código:

```bash
PAYMENT_GATEWAY=paypal   # o onvo
```

Luego `php artisan config:clear` (o `docker compose restart api`). Los controladores no nombran a ningún proveedor: `PaymentGateways` es el único lugar que lo hace, y cada pago se consulta y se reembolsa con la pasarela que lo cobró.

### Flujo completo

Con la API corriendo y `db:seed` hecho (ver *Puesta en marcha*):

```bash
API=http://localhost:8000/api/v1
H='-H Content-Type:application/json -H Accept:application/json'

# 1. Token de caja y una venta abierta (use el id de un producto de GET $API/productos)
TOKEN=$(curl -s $H -X POST $API/tokens -d '{"correo":"caja@teresita.test","contrasena":"password","dispositivo":"demo"}' | jq -r .data.token)
VENTA=$(curl -s $H -H "Authorization: Bearer $TOKEN" -X POST $API/ventas \
  -d '{"lineas":[{"producto_id":"<id>","cantidad":1}]}' | jq -r .data.id)
```

**Con ONVO.** El método de pago lo crea el cliente directamente en ONVO (`POST https://api.onvopay.com/v1/payment-methods`); la API solo recibe su id:

```bash
# Tarjeta aprobada: queda "pagado" en la misma llamada
curl $H -H "Authorization: Bearer $TOKEN" -X POST $API/ventas/$VENTA/pago \
  -d '{"metodo_pago":"tarjeta","metodo_proveedor_id":"<id del método creado en ONVO>"}'

# SINPE Móvil: queda "pendiente" con instrucciones; se consulta hasta que ONVO lo confirme
curl $H -H "Authorization: Bearer $TOKEN" -X POST $API/ventas/$VENTA/pago \
  -d '{"metodo_pago":"sinpe_movil","metodo_proveedor_id":"<id del método SINPE>"}'
curl $H -H "Authorization: Bearer $TOKEN" $API/ventas/$VENTA/pago

# Reembolso (solo administración: use el token de admin@teresita.test)
curl $H -H "Authorization: Bearer $ADMIN_TOKEN" -X POST $API/ventas/$VENTA/pago/reembolso
```

**Con PayPal** (`PAYMENT_GATEWAY=paypal`):

```bash
# 1. Crea la orden en USD; responde "pendiente" con url_aprobacion
curl $H -H "Authorization: Bearer $TOKEN" -X POST $API/ventas/$VENTA/pago -d '{"metodo_pago":"tarjeta"}'
# 2. Abra url_aprobacion e inicie sesión con la cuenta COMPRADORA del sandbox
# 3. Al consultar, la API captura la orden y queda "pagado"
curl $H -H "Authorization: Bearer $TOKEN" $API/ventas/$VENTA/pago
```

Con cualquiera de los dos proveedores, cuando el pago queda `pagado` la venta pasa a `cobrada` en la misma transacción (con método `tarjeta` o `sinpe_movil`). Un reembolso anula la venta y devuelve su inventario.

`sinpe_movil` con PayPal responde `422`: PayPal declara que solo admite tarjeta. El reembolso con PayPal responde `409` y se hace desde su panel (motivo en el informe).

### Datos de prueba

| Caso | Dato |
|---|---|
| ONVO, tarjeta aprobada | `4242424242424242`, cualquier vencimiento futuro, CVV `123`, cualquier titular |
| ONVO, tarjeta rechazada | `4000000000000002` |
| ONVO, error del procesador | `4000000000000119` |
| ONVO, SINPE aprobado (a los 15 s) | número `+50688888888` |
| ONVO, SINPE que nunca llega | número `+50688889521` |
| PayPal | cuenta compradora *personal* del sandbox: developer.paypal.com → *Testing Tools → Sandbox Accounts* |

Fuente: [Pruebas, ONVO](https://docs.onvopay.com/en/payments/testing) (consultado el 26/10/2026).

### Diagrama del flujo de cobro

```mermaid
flowchart TD
    A[POST /ventas/:id/pago] --> B{¿Venta abierta y sin pago vivo?}
    B -- no --> X[409 / 404]
    B -- sí --> C{¿El medio está en supportedMethods de la pasarela?}
    C -- no --> Y[422]
    C -- sí --> D[Guardar pago pendiente con el total del servidor]
    D --> E[[PaymentGateway::charge]]
    E --> F{Respuesta}
    F -- aprobado --> G[pagado]
    F -- pendiente --> H[pendiente]
    F -- rechazado --> R[409 y no se guarda]
    F -- sin respuesta --> U[503 + Retry-After y no se guarda]
    H --> I[GET /ventas/:id/pago]
    I --> J[[PaymentGateway::status]] --> G

    subgraph ONVO [Solo ONVO]
      E1[POST /payment-intents en céntimos<br/>+ /confirm con el método del cliente]
    end
    subgraph PAYPAL [Solo PayPal]
      E2[OAuth + POST /v2/checkout/orders en USD<br/>el comprador aprueba · captura al consultar]
    end
    E -.ONVO.-> E1
    E -.PayPal.-> E2
```

Lo común (validación, monto del servidor, transacción, idempotencia, estados) vive en `StartPayment`, `GetPayment` y `RefundPayment`. Lo que cambia por proveedor (formato del monto, moneda, llamadas HTTP, traducción de estados) vive solo en `OnvoGateway` y `PaypalGateway`.

## Uso de inteligencia artificial

Este proyecto se desarrolla con asistencia de IA (Claude, de Anthropic). Su uso se declara aquí con honestidad:

| Parte | Cómo se usó la IA | Verificación |
|---|---|---|
| Planificación (milestones, issues, historias de usuario) | Borradores generados a partir de la entrevista con el cliente | Revisados y ajustados por el equipo |
| Configuración inicial del repositorio y CI | Guía paso a paso y propuestas de archivos | Ejecutado y probado por el equipo |
| Aislamiento por negocio y login (#5) | Código y pruebas generados siguiendo el proyecto guía SodaYa-Hexagonal | Revisado en el PR por el equipo; pruebas en verde en CI |
| CRUD de catálogo de productos (#6) | Código y pruebas generados con el mismo patrón | Revisado en el PR por el equipo; pruebas en verde en CI |
| Foto de producto y logo del negocio (#7) | Código y pruebas generados con el mismo patrón | Revisado en el PR por el equipo; pruebas en verde en CI |
| Entradas de mercadería (#8) | Código y pruebas generados con el mismo patrón | Revisado en el PR por el equipo; pruebas en verde en CI |
| Comparar costo y ajustar precio (#9) | Código y pruebas generados con el mismo patrón | Revisado en el PR por el equipo; pruebas en verde en CI |
| Consulta de disponibilidad (#10) | Código y pruebas generados con el mismo patrón | Revisado en el PR por el equipo; pruebas en verde en CI |
| Venta en efectivo con control de concurrencia (#11) | Código y pruebas generados con el mismo patrón | Revisado en el PR por la otra integrante; pruebas en verde en CI; la revisora probó 4 cajas vendiendo la última unidad al mismo tiempo |
| Control de edad en la venta de licor (#12) | Código y pruebas generados con el mismo patrón | Revisado en el PR por la otra integrante; pruebas en verde en CI |
| Unidades vencidas y aviso en caja (#13) | Código y pruebas generados con el mismo patrón | Revisado en el PR por la otra integrante; pruebas en verde en CI; la revisora probó ventas y marcados simultáneos |
| Documentación de la API con Scramble (#15) | Código, configuración y pruebas generados con asistencia de IA | Revisado en el PR por la otra integrante; pruebas en verde en CI; la revisora comprobó que `openapi.json` coincide con lo que genera Scramble |
| Pruebas de caminos críticos (#16) | Pruebas generadas con asistencia de IA | Revisado en el PR por la otra integrante; pruebas en verde en CI |
| Orden de bloqueo en entradas de mercadería (#70) | El problema se encontró y se corrigió con asistencia de IA al revisar las ventas | Revisado en el PR por la otra integrante; pruebas en verde en CI; probado con peticiones simultáneas contra un servidor real |
| Horario de atención del negocio | Código y pruebas generados con asistencia de IA, a partir de los horarios reales del Minisúper Teresita que aportó la integrante | Revisado en el PR por la otra integrante; pruebas en verde en CI |
| Despliegue en el VPS | Archivos de Docker Compose, Caddy y la guía generados con asistencia de IA; la integrante hizo el ingreso al servidor | Revisado en el PR por la otra integrante; la API responde en la URL pública |
| Alineación con SodaYa-Hexagonal | Comparación con el proyecto guía, cambios de código, pruebas y documentos (`docs/adr`, modelo de datos, base de datos, patrones, lenguaje ubicuo) generados con asistencia de IA | Revisado en el PR por la otra integrante; pruebas, Pint y PHPStan nivel 8 en verde en CI |
| Cierre de sesión y usuario actual | Código y pruebas generados con asistencia de IA, siguiendo el módulo `Identity/Users` del proyecto guía | Revisado en el PR por la otra integrante; pruebas en verde en CI |
| Cobro con ONVO Pay, tarjeta y SINPE Móvil (#17) | Código, pruebas y documentos (`docs/adr/0010`) generados con asistencia de IA, siguiendo el módulo `Billing/Payments` del proyecto guía | Revisado en el PR por la otra integrante; pruebas, Pint y PHPStan nivel 8 en verde; probado en el sandbox de ONVO con llaves de prueba |
| Cobro con PayPal intercambiable por configuración (#18) | Código y pruebas generados con asistencia de IA, siguiendo el puerto `PaymentGateway` del #17 | Revisado en el PR por la otra integrante; pruebas, Pint y PHPStan nivel 8 en verde; PayPal se probó con respuestas simuladas y en el sandbox real (orden, aprobación y captura) |
| Reembolso en ONVO y medios soportados por pasarela | Código, pruebas, migración, informe `docs/investigacion-1.md` y esta sección del README generados con asistencia de IA (Claude); la integrante pidió los cambios y revisó cada archivo | Revisado en el PR por la otra integrante; 729 pruebas, Pint y PHPStan nivel 8 en verde; reembolso real probado en el sandbox de ONVO; la venta pasa a cobrada con su pago; precios y requisitos verificados contra las fuentes citadas |
| Clientes con fiado y límite de crédito (#21) | Código, migraciones, pruebas y documentos generados con asistencia de IA (Claude), siguiendo el libro de movimientos `Loyalty/Points` del proyecto guía; los permisos y el límite se tomaron de la ficha del proyecto y de la entrevista con el dueño | Revisado en el PR por la otra integrante; pruebas, Pint y PHPStan nivel 8 en verde; las pruebas de `FiadoBalanceTest` comprueban contra la base de datos que el saldo solo cambia con movimientos |
| Venta a fiado validando el límite (#22) | Código, migración, pruebas y documentos generados con asistencia de IA (Claude), siguiendo el puerto `PayableSales` de los cobros; la regla de anulación (devolver el monto al cliente) la definió la integrante | Revisado en el PR por la otra integrante; pruebas, Pint y PHPStan nivel 8 en verde; probado contra un servidor real con 6 ventas a fiado simultáneas al mismo cliente: 5 entraron y la sexta recibió 409 sin pasar el límite |
| Ampliación excepcional del límite por el cajero (#23) | Código, migración, pruebas y documentos generados con asistencia de IA (Claude); la integrante pidió que las ampliaciones se puedan sumar, y la duración hasta la medianoche la propuso la IA | Revisado en el PR por la otra integrante; pruebas, Pint y PHPStan nivel 8 en verde; el vencimiento a la medianoche y la reversión se prueban con el reloj fijado |
| Abonos y recibo (#24) | Código, migración, vista del recibo, pruebas y documentos generados con asistencia de IA (Claude); la integrante decidió recibir por ahora solo efectivo (la pasarela va después del webhook) y el recibo como vista imprimible | Revisado en el PR por la otra integrante; pruebas, Pint y PHPStan nivel 8 en verde; pruebas de abono parcial, total y mayor al saldo |
| Borrador de venta con IA desde texto libre (#27) | Código, prompt, esquema, pruebas y documentos generados con asistencia de IA (Claude); la integrante eligió Google Gemini como proveedor por su capa gratuita | Revisado en el PR por la otra integrante; pruebas, Pint y PHPStan nivel 8 en verde; el proveedor se simula con `Http::fake` (respuesta válida, inválida, caída y sin respuesta) y ninguna prueba llama a la API real |
| Saldo prepagado del cliente, equivalente a los bonos (#31) | Código, migración, pruebas, pantallas del cliente web y documentos generados con asistencia de IA (Claude), siguiendo el libro de puntos `Loyalty/Points` del proyecto guía; la integrante decidió que el saldo es del cliente de la tienda en línea, que se recarga en efectivo en la caja y que las recargas aparecen aparte en el cierre diario | Pruebas, Pint y PHPStan nivel 8 en verde; `SaldoConcurrenciaTest` comprueba que la fila del saldo se bloquea antes de cobrar, que dos compras no dejan el saldo negativo y que la base rechaza un saldo negativo aunque se escriba directo |
| Lista de espera para productos agotados (#32) | Código, migración, job en cola, pruebas y pantallas del cliente web generados con asistencia de IA (Claude), siguiendo el job con retraso `ExpireOrderJob` del proyecto guía; la integrante decidió que la oferta dura 15 minutos, que el cliente elige cuántas unidades espera y que el aviso es dentro de la app | Pruebas, Pint y PHPStan nivel 8 en verde; `ListaEsperaTest` comprueba el orden de la fila, que nadie se anota dos veces, que la entrada de mercadería aparta las unidades al primero y que la oferta vencida pasa al siguiente una sola vez |
| Colas: recordatorios de pedidos a proveedores y vencimiento de reservas (#33) | Código, migración, jobs, comando del scheduler, contenedores del worker y del scheduler, pruebas y pantallas generados con asistencia de IA (Claude), siguiendo los jobs con retraso y reintentos del proyecto guía; la integrante decidió que los recordatorios son de pedidos a proveedores, dentro de la app, el día antes y el mismo día a las 7 a. m. | Pruebas, Pint y PHPStan nivel 8 en verde; `RecordatoriosPedidosTest` y `VencimientoReservasTest` comprueban la hora de cada recordatorio, que un job repetido entrega una sola vez, que el fallo queda registrado y que el scheduler recupera lo que la cola no corrió |
| Tablero en vivo con Reverb (#34) | Código, configuración de Reverb, contenedor y ruta de Caddy, pruebas y pantalla del tablero generados con asistencia de IA (Claude); la configuración de Reverb y la autorización del canal se tomaron del PR #134 que se había cerrado | Pruebas, Pint y PHPStan nivel 8 en verde; `TableroEnVivoTest` comprueba que solo el personal activo del negocio puede escuchar su canal, que cada movimiento se publica después del commit y que una venta fallida no publica nada |
| Pedidos en Google Calendar (extra #36) | Código, migración, job en cola, adaptador de Google con cuenta de servicio, pruebas y pantalla de conexión generados con asistencia de IA (Claude), siguiendo el puerto y el job con reintentos del #33; la integrante creó el proyecto de Google Cloud, la cuenta de servicio y el calendario, y eligió una cuenta de servicio en vez de OAuth por el tiempo de la entrega | Pruebas, Pint y PHPStan nivel 8 en verde; Google se simula con `Http::fake` y ninguna prueba llama a la API real; `CalendarioPedidosTest` comprueba que solo se conecta un calendario compartido con permiso de escritura, que un job repetido no duplica eventos, que un Google caído no impide agendar y que un negocio no ve el calendario de otro |
| Aviso de producto ambiguo en el borrador de venta con IA y evaluación con el modelo real (#146) | Informe `docs/ia-evaluacion.md` generado con asistencia de IA (Claude) a partir de una corrida con el modelo real; las correcciones al borrador de venta tras la auditoría cruzada se hicieron con asistencia de IA | Revisado en el PR por la otra integrante; la corrida con Gemini real del 3 de diciembre muestra que «1 pan» ahora sale con aviso y no listo para confirmar; el fallo del caso INY-5 fue un 503 intermitente del proveedor y está explicado en el informe |
| Observabilidad: panel de operación, salud de la cola y contexto en los logs (#37) | Código, pruebas, tarjeta «Operación» del cliente web y `docs/observabilidad.md` generados con asistencia de IA (Claude) | Revisado en el PR por la otra integrante; 2122 pruebas, Pint y PHPStan nivel 8 en verde; `OperationsPanelTest` y `LogContextTest` comprueban que solo el superadmin ve el panel y que los registros llevan el usuario, la ruta y la cola; la tarjeta se probó contra el VPS real |
| Pruebas de caminos críticos y mapa de criterios (#39) | Documento `docs/pruebas-caminos-criticos.md` generado con asistencia de IA (Claude); cada criterio del issue apunta a la prueba que lo demuestra | Revisado en el PR por la otra integrante; las pruebas del mapa corren en el CI contra PostgreSQL con las políticas RLS activas; Pint y PHPStan nivel 8 en verde |
| Despliegue automatizado con respaldo y vuelta atrás (#38) | Scripts `desplegar.sh` y `volver-atras.sh`, flujo de GitHub Actions por SSH y `docs/despliegue.md` generados con asistencia de IA (Claude); la integrante creó la llave de despliegue y los secrets en GitHub | Revisado en el PR por la otra integrante; el script se ejecutó en el VPS real: respaldo de la base, reconstrucción, recreación de la API, la cola, el scheduler y Reverb, y espera de la ruta de salud hasta quedar sana; el flujo de Actions se prueba tras el merge a `main` |
| Fotos reales y nombres del catálogo de demostración (#181) | Cambios en el seeder y en las imágenes hechos con asistencia de IA (Claude); las integrantes aportaron las fotos | Revisado y aprobado en el PR por la otra integrante; CI en verde |
| Aviso y enlace de un pedido recibido a la entrada de mercadería (#185) | Código y prueba generados con asistencia de IA (Claude) | Revisado y aprobado en el PR por la otra integrante; pruebas del cliente en verde |
| Cliente web servido por Caddy en el servidor (#186) | Archivos de Docker y Caddy generados con asistencia de IA (Claude) | Revisado y aprobado en el PR por la otra integrante; la aplicación abre en la dirección pública |

Esta tabla se actualiza conforme avanza el proyecto. Cada integrante debe poder explicar y modificar cualquier parte del código.
