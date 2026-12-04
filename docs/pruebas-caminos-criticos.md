# Pruebas de los caminos críticos

Qué pruebas cubren los caminos donde un error cuesta dinero o stock: la venta concurrente, el saldo prepagado, el límite de fiado, el webhook de pago y los hallazgos de la auditoría. Es el mapa del issue #39: cada criterio apunta a la prueba que lo demuestra.

Todas son pruebas de Pest/PHPUnit (`api/tests/Feature`) que corren contra PostgreSQL de verdad, con las políticas RLS activas, y las ejecuta el CI en cada PR.

## Cómo se corren

```powershell
docker compose exec -e DB_DATABASE=minisuper_testing api php artisan test --filter="LastUnitRaceTest|SaldoConcurrenciaTest|LimiteFiadoTest|PaymentWebhookTest|CriticalPathTest|SaleDraftFromTextTest"
docker compose exec api composer lint
docker compose exec api composer analyse
```

El nivel de Larastan está en `api/phpstan.neon` (nivel 8).

## Criterios del issue y la prueba de cada uno

| Criterio | Archivo | Pruebas |
|---|---|---|
| Venta concurrente | `Sales/LastUnitRaceTest.php` | `test_two_registers_selling_the_last_unit_one_wins_and_the_other_gets_a_conflict`, `test_stock_never_goes_negative`, `test_failed_sale_leaves_no_trace`, `test_revising_cannot_take_more_than_what_is_left`, `test_the_product_row_is_locked_before_its_stock_changes` |
| Saldo prepagado | `Prepago/SaldoConcurrenciaTest.php` | `test_two_purchases_at_the_same_time_cannot_pass_the_balance`, `test_the_balance_row_is_locked_before_the_purchase_is_written`, `test_the_database_refuses_a_negative_balance`, `test_the_application_cannot_write_the_balance` |
| Límite de fiado | `Fiado/LimiteFiadoTest.php` | `test_sale_above_the_limit_is_refused_with_a_clear_message`, `test_sale_that_reaches_the_limit_exactly_fits`, `test_two_registers_at_the_same_time_cannot_pass_the_limit`, `test_the_customer_row_is_locked_before_the_limit_is_checked`, `test_cancelling_a_sale_on_fiado_lowers_the_debt` |
| Webhook idempotente | `Billing/Payments/PaymentWebhookTest.php` | `test_a_repeated_event_is_processed_once`, `test_a_notification_that_is_not_proved_is_refused`, `test_the_state_comes_from_the_provider_and_not_from_the_notification`, `test_the_url_of_another_negocio_does_not_reach_the_payment` |
| Día completo de bodega y caja | `CriticalPathTest.php` | `test_receive_mark_sell_pay_and_cancel`, `test_the_cashier_cannot_sell_the_expired_units`, `test_liquor_is_sold_only_with_the_id_of_the_buyer` |

## Regresión de los hallazgos de la auditoría

Cada hallazgo corregido tiene su prueba, escrita antes del arreglo y verificada contra el código sin él (detalle en `docs/auditoria-recibida.md`). Todas están en `Sales/SaleDraftFromTextTest.php`:

| Hallazgo | Estado | Pruebas |
|---|---|---|
| #150 Respaldo con respuesta inválida | Corregido | `test_a_fallback_model_answers_when_the_first_answer_is_unusable`, `test_every_model_answering_something_unusable_is_a_controlled_error` |
| #152 Llamada lenta de la IA | Corregido | `test_each_attempt_only_waits_for_the_time_left_of_the_budget`, `test_only_two_drafts_wait_for_the_ai_at_the_same_time` |
| #153 Ambigüedad con el nombre completo | Corregido | `test_a_product_the_text_does_not_tell_apart_is_warned`, `test_a_customer_the_text_does_not_tell_apart_is_warned`, `test_a_product_that_is_not_in_the_text_is_warned` |
| #154 Llamadas por petición | Corregido en parte | `test_an_overloaded_model_is_not_retried`, `test_provider_failure_is_a_controlled_error` |
| #155 Salida sin filtrar y catálogo sin delimitar | Corregido | `test_catalog_names_are_delimited_as_data_in_the_prompt`, `test_model_text_the_cashier_never_wrote_is_not_echoed` |

## Lo que estas pruebas no prometen

- La concurrencia se prueba con el bloqueo de la fila (`FOR UPDATE`) y con dos peticiones seguidas sobre la misma base. No se lanzan dos procesos en paralelo; lo que demuestran es que el segundo ve el estado que dejó el primero y que la base de datos rechaza el resultado inválido.
- La IA se prueba con un modelo simulado (incluidas las órdenes inyectadas). Con el modelo real hay una evaluación aparte en `docs/ia-evaluacion.md`.
