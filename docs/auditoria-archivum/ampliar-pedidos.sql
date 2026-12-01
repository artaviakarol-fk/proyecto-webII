-- Copia local de la auditoría: multiplica los 45 pedidos creados por la API hasta ~3.000 (historial de unos meses),
-- con sus líneas. Las fechas se reparten hacia atrás para que el orden por fecha sea realista.
BEGIN;
CREATE TEMP TABLE mapa AS
SELECT o.id AS viejo, uuidv7() AS nuevo, g FROM orders o CROSS JOIN generate_series(1, 66) g;
INSERT INTO orders (id, business_id, customer_id, status, subtotal, due_now, paid, balance, deposit_percent, delivery_method, expires_at, cancelled_at, created_at, updated_at)
SELECT m.nuevo, o.business_id, o.customer_id, o.status, o.subtotal, o.due_now, o.paid, o.balance, o.deposit_percent, o.delivery_method,
       o.expires_at, o.cancelled_at, o.created_at - (m.g || ' hours')::interval * 2, o.updated_at
FROM mapa m JOIN orders o ON o.id = m.viejo;
INSERT INTO order_lines (business_id, order_id, kind, perfume_variant_id, decant_bottle_id, ml, quantity, unit_price, status, decant_pack_id, purchase_order_line_id, created_at, updated_at)
SELECT l.business_id, m.nuevo, l.kind, l.perfume_variant_id, l.decant_bottle_id, l.ml, l.quantity, l.unit_price, l.status, l.decant_pack_id, l.purchase_order_line_id, l.created_at, l.updated_at
FROM mapa m JOIN order_lines l ON l.order_id = m.viejo;
COMMIT;
SELECT (SELECT count(*) FROM orders) pedidos, (SELECT count(*) FROM order_lines) lineas;
