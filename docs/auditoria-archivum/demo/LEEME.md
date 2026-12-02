# Demo en vivo de la auditoría a ArchivumParfums

Esta demo levanta en tu computadora una **copia propia** de ArchivumParfums `v-avance2`, con datos ficticios: 200 perfumes y unos 3.000 pedidos. Con ella se muestra el hallazgo 1 frente al profe. Nunca toca el servidor ni el repositorio del otro equipo. Todo vive en contenedores de Docker, fuera de tus carpetas.

Necesitas **Docker Desktop abierto** y **Git Bash** en esta carpeta:

```bash
cd ~/Desktop/CLASES/"Web ll 2026"/proyecto-webII/docs/auditoria-archivum/demo
```

## 1. Antes de la clase (una sola vez, con internet)

```bash
bash demo.sh preparar
```

Tarda entre 10 y 20 minutos la primera vez, porque descarga el proyecto, instala sus dependencias y crea los datos. Termina cuando dice **«lista»**.

Después prueba la demo completa una vez (pasos 2 a 4) para ver que todo sale bien.

## 2. En la presentación: la prueba de concepto

```bash
bash demo.sh antes
```

Vas a ver algo así:

```
== Prueba de concepto: GET /api/v1/panel/pedidos como la dueña (versión v-avance2) ==
  Intento 1:    814 ms  |  HTTP 200  |  pedidos en la respuesta: 15  |  pedidos en la tienda: 3015
  ...
== La consulta de pedidos que llegó a PostgreSQL ==
select "orders".*, ... from "orders" inner join ...
  ...order by "orders"."created_at" desc, "orders"."id" desc
  >> NO tiene LIMIT: la base envía TODOS los pedidos de la tienda, aunque se muestren 15.
```

Lo que se le dice al profe: **«Para mostrar 15 pedidos, la API tarda unos 800 ms. La consulta a la base no tiene LIMIT: trae los 3.015 pedidos con sus 12.000 líneas y recorta la página en PHP. Mientras más historial tenga la tienda, más lenta se vuelve esta pantalla.»**

Los milisegundos pueden variar en tu computadora. Lo importante es la diferencia entre «antes» y «después».

## 3. En la presentación: el arreglo del PR #364

```bash
bash demo.sh despues
```

Pone el arreglo del PR, reinicia la API y repite la misma petición. Ahora sale en unos **40 ms** y la consulta dice **«Tiene LIMIT»**.

## 4. Después de la presentación

```bash
bash demo.sh volver   # deja la copia sin el arreglo, para repetir la demo
bash demo.sh apagar   # apaga los contenedores; los datos se conservan
```

Para borrar todo al terminar el curso: `docker compose down -v` en esta carpeta.

## Si algo falla

| Qué pasa | Qué hacer |
|---|---|
| «Abre Docker Desktop y vuelve a intentar» | Abre Docker Desktop, espera a que diga *Running* y repite el comando |
| Se queda mucho tiempo en «Esperando...» la primera vez | Es normal. Para ver el avance, abre otra ventana y corre `docker compose logs -f api` en esta carpeta |
| Error del puerto 8100 | Otra aplicación usa ese puerto. Ciérrala o reinicia la computadora |
| Algo falla en vivo | Muestra el resultado guardado en `../resultados/consultas-historial-3000.json` y la consulta del hallazgo 1 del informe |

---

# Guion de la presentación (5 minutos)

**1. Qué auditamos (30 s).** «Auditamos ArchivumParfums, etiqueta `v-avance2`, en la pista 3: rendimiento y costo. Medimos todo en una copia propia con 200 perfumes y 3.000 pedidos ficticios, nunca en su servidor.»

**2. Lo que está bien (30 s).** «Ninguna ruta tiene N+1: hacen entre 7 y 13 consultas, haya 4 perfumes o 200. Las respuestas son pequeñas y casi todas las rutas responden en menos de 80 ms en el p95 con 10 usuarios.»

**3. Los tres hallazgos (1 min 30 s).**

- **Media: la lista de pedidos del panel.** Lee todos los pedidos y pagina en PHP. Con 3.000 pedidos pasa de 40 ms a 850 ms, y con 30 usuarios frena todo el servidor: la capacidad baja de 91 a 52 peticiones por segundo.
- **Media: el recomendador con IA.** Envía el catálogo completo al modelo: con 200 perfumes son unos 20.000 tokens, cerca de US$7 por cada mil recomendaciones. *Ellos lo están corrigiendo en su PR #358, y lo reconocimos en el issue.*
- **Baja: falta un índice.** `order_lines` no tiene índice por pedido: recorre 12.000 filas para devolver 60. Hoy no se nota, pero crece con el tiempo.

**4. Prueba de concepto en vivo (1 min 30 s).** Correr `bash demo.sh antes`. Mostrar el tiempo y que la consulta no tiene LIMIT. Después, `bash demo.sh despues`: el mismo pedido en unos 40 ms y con LIMIT.

**5. Recomendación (30 s).** «Aplicar nuestro PR #364, que pagina en la base de datos y trae una prueba que falla antes del arreglo y pasa después; el CI de ellos está en verde. Y hacer lo mismo en las listas del cliente, `cuenta/pedidos` y `cuenta/citas`.»

**Preguntas que pueden hacer:**

- *¿Por qué Media y no Alta?* Porque degrada el servicio, pero no expone datos ni cobra mal.
- *¿Por qué no lo probaron en su servidor?* Porque las reglas prohíben la carga sobre el despliegue compartido.
- *¿Cómo se repite?* Con los scripts y los pasos de `docs/auditoria-archivum/`.
