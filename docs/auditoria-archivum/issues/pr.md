Corrige el hallazgo «[Media] La lista de pedidos del panel lee todos los pedidos y pagina en PHP» (#361) de la auditoría de rendimiento de la Investigación 2.

## Qué cambia

- Nuevo DTO `OrderPage` y nuevo método `OrderSearch::page()`, implementado en `EloquentOrderRepository` con `count()` y `offset()/limit()` en la base. Sigue la misma forma que `PostgresBottleReader::page()`.
- `ListBusinessOrders` devuelve la página y `BusinessOrderController::index` ya no usa `array_slice`.
- El contrato HTTP no cambia: los mismos `pagina`, `por_pagina`, `estado` y `meta`.

## Prueba

La prueba nueva, *reads from the database only the page of owner orders it answers*, crea 12 pedidos y pide la página 2 de 5. Verifica el contenido, el orden, `meta.total` y `meta.last_page`, y que solo se carguen 5 `OrderModel`.

- **Antes:** falla con `Failed asserting that 12 is identical to 5`.
- **Después:** pasa.

Además:

- `tests/Feature/Sales/Orders`: 98 pruebas en verde.
- Seguridad, pagos y arquitectura: 772 pruebas en verde.
- Pint en verde.
- Larastan en nivel 8, sin errores en los archivos tocados.

## Medición en una copia local con 3.015 pedidos

| | Antes | Después |
|---|---|---|
| `panel/pedidos`, una petición | 854 ms | 36 ms |
| p95 de la ruta con 10 usuarios | 1,23 s | 89 ms |
| p95 de la ruta con 30 usuarios | 4,8 s | 241 ms |
| Capacidad total con 30 usuarios | 52 peticiones/s | 91 peticiones/s |

No toca `cuenta/pedidos` ni `cuenta/citas`, para que el PR siga siendo pequeño. El issue explica cómo hacerlo en esas dos rutas.

Closes #361
