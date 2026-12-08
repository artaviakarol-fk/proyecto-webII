# Pruebas de extremo a extremo con Playwright

Las pruebas unitarias del cliente (Vitest) revisan cada pantalla con datos de mentira. Las de Playwright son distintas: un Chromium de verdad abre la aplicación completa (el cliente con Vite y la API con los datos de demostración) y hace lo que haría una persona: iniciar sesión, buscar un producto, cambiar de pestaña, intentar entrar a una página que no le corresponde.

## Qué cubren

| Archivo | Qué comprueba |
|---|---|
| `e2e/login.spec.ts` | Una contraseña incorrecta no entra; una cuenta de personal en la pestaña de clientes recibe la guía; sin sesión, una página privada manda al login y recuerda a dónde iba. |
| `e2e/tienda.spec.ts` | El cliente ve el catálogo con sus fotos, la búsqueda filtra, y no puede entrar a la caja. |
| `e2e/bodega.spec.ts` | El bodeguero entra directo a la bodega, recorre sus cuatro secciones, el inventario filtra y no puede ver los pedidos a proveedores. |
| `e2e/personal.spec.ts` | El cajero entra a la caja y no al cierre diario; la administración ve el cierre diario y los pedidos, y el menú lateral lleva a Bodega. |

`e2e/auth.setup.ts` inicia sesión una vez por rol (cliente, administración, caja y bodega) y guarda la sesión en `e2e/.auth/` (no se sube al repositorio). Así las pruebas no llegan al límite de 10 intentos de login por minuto. Las pruebas no modifican los datos de demostración: solo leen y navegan.

## Cómo correrlas

Una vez, en `client/`:

```bash
npm install
npx playwright install chromium
```

Con la API corriendo (`docker compose up -d`) y los datos de demostración cargados (`php artisan db:seed`):

```bash
npm run test:e2e              # corre todo (Vite se levanta solo si no está corriendo)
npx playwright test --ui      # modo visual, para ver cada paso
npx playwright show-report    # el informe HTML de la última corrida
```

Si una prueba falla, Playwright deja una captura y un *trace* en `test-results/`.

## Por qué no están en el CI

El CI actual corre Pint, Larastan y Pest (la API). Las pruebas de Playwright necesitan la API, la base de datos con los datos de demostración y el cliente corriendo a la vez, y por eso se corren a mano antes de entregar. Para sumarlas al CI haría falta un trabajo que levante PostgreSQL, migre, cargue los datos y corra `npm run test:e2e`.
