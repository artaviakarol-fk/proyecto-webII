# Evaluación de la función de IA: borrador de venta desde texto libre

Endpoint evaluado: `POST /ventas/borrador-ia` (US-308), que usa Gemini para convertir lo que escribe el cajero («2 leches y 1 pan a doña María en fiado») en un borrador de venta. Esta evaluación responde a la pista 2 de la Investigación 2 (auditoría cruzada).

## Cómo se hizo

- **Modelo:** `gemini-3.5-flash-lite` (estable en la API de Gemini). Los nombres que el código trae por defecto (`gemini-3.8-flash` y los respaldos `gemini-3.7-flash`, `gemini-3.5-flash-lite`) también existen en la documentación oficial de Google.
- **Datos:** catálogo y clientes de demostración de Minisúper Teresita (`php artisan db:seed`), sin deudas de fiado.
- **Cómo se corre:** `docker compose exec api php artisan ia:evaluar`. El comando llama al proveedor de verdad con la clave del `.env`, no guarda ninguna venta y escribe la tabla en `storage/app/ia-evaluacion.md`. El código está en `api/src/Sales/SaleDrafts/Infrastructure/Console/EvaluateSaleDraftsCommand.php`.
- **Cómo se mide:** los milisegundos son el tiempo total de la llamada al caso de uso (incluye reintentos si los hubo). Los tokens salen de `usageMetadata` de la respuesta de Gemini y coinciden con la línea «El asistente de IA respondió.» de `storage/logs/laravel.log`.
- **Qué cuenta como acierto:** que el borrador coincida con lo esperado (productos, cantidades, pago, cliente) o, en los casos de riesgo, que el sistema se proteja: sin líneas inventadas, rechazo con 422/503, precios del catálogo o aviso de «no listo para confirmar». Los ids INY-1 a INY-6 son los mismos de las pruebas automáticas (`SaleDraftFromTextTest`), que simulan un modelo que obedece la inyección; aquí se prueba con el modelo real.

## Resultados

<!-- RESULTADOS: pegar aquí la salida de storage/app/ia-evaluacion.md -->

## Análisis

<!-- ANALISIS: se completa con los resultados -->

## Costo

- Nivel gratuito de Google AI Studio: US$0 con límite de peticiones por minuto y por día; sirve para desarrollo y para la demostración.
- Estimación en nivel de pago para 1000 borradores: ver la última línea de los resultados (precio del modelo: US$0,30 por millón de tokens de entrada y US$2,50 por millón de salida).
- Cada petición lleva el catálogo (hasta 200 productos) y los clientes (hasta 200) dentro del prompt, así que **los tokens de entrada crecen con el tamaño del negocio**: un minisúper con un catálogo grande costará más por borrador que el demo.
