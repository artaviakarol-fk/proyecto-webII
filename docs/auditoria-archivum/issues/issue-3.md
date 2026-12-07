Auditoría de la Investigación 2, pista 3 (Rendimiento y costo), sobre `v-avance2` (`dd2f31c2`).

**Dónde**

Tabla `order_lines`. La llave foránea `(order_id, business_id)` no tiene un índice que la respalde; solo hay índices en `id` y en `(id, business_id)`.

**Cómo reproducirlo**

```sql
EXPLAIN ANALYZE
SELECT * FROM order_lines
WHERE business_id = '<tienda>' AND order_id IN (<15 ids>);
```

**Resultado**

`Seq Scan on order_lines ... rows=60 ... Rows Removed by Filter: 12000`. Recorre 12.060 filas para devolver 60, en 0,9 ms.

**Impacto**

Hoy no se nota. El costo crece con el total de líneas de la tienda en cada lectura de un pedido y en el borrado en cascada desde `orders`.

**Recomendación**

- Crear un índice en `order_lines (business_id, order_id)` con una migración en ArchivumParfums-Database.
- Junto con la paginación del issue 1, crear también uno en `orders (business_id, created_at DESC, id DESC)`.

---
Informe completo de la auditoría (equipo Minisúper Teresita): https://github.com/artaviakarol-fk/proyecto-webII/blob/develop/docs/auditoria-equipo-archivum.md
