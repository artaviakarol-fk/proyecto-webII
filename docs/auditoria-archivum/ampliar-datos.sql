-- Datos ficticios extra SOLO en la copia local de la auditoría: 196 perfumes activos más, con 3 presentaciones,
-- 6 notas, 4 etiquetas y una botella abierta por presentación. Sirve para ver cómo crecen las consultas.
\set b '0192f0c4-0000-7000-8000-000000000001'
BEGIN;
WITH p AS (
  INSERT INTO perfumes (business_id, brand, name, concentration, gender, family, description, is_active, created_at, updated_at)
  SELECT :'b', 'Marca ' || (g % 20), 'Perfume de carga ' || lpad(g::text, 3, '0'), 'EDP', 'unisex', 'Amaderada',
         'Perfume ficticio para la prueba de carga.', true, now(), now()
  FROM generate_series(1, 196) g RETURNING id
), v AS (
  INSERT INTO perfume_variants (business_id, perfume_id, size_ml, sale_price, is_active, created_at, updated_at)
  SELECT :'b', p.id, s, 1000 * s, true, now(), now() FROM p CROSS JOIN (VALUES (5), (10), (100)) AS t(s) RETURNING id
), n AS (
  INSERT INTO perfume_notes (business_id, perfume_id, layer, note, created_at, updated_at)
  SELECT :'b', p.id, l, 'Nota ' || l || ' ' || k, now(), now() FROM p CROSS JOIN (VALUES ('top'), ('heart'), ('base')) AS a(l) CROSS JOIN generate_series(1, 2) k RETURNING 1
), e AS (
  INSERT INTO perfume_tags (business_id, perfume_id, kind, value, created_at, updated_at)
  SELECT :'b', p.id, k, val, now(), now() FROM p CROSS JOIN (VALUES ('climate','cold'), ('occasion','Cena'), ('time_of_day','night'), ('occasion','Oficina')) AS t(k, val) RETURNING 1
)
INSERT INTO decant_bottles (business_id, perfume_variant_id, total_ml, remaining_ml, opened_at, notes, created_at, updated_at)
SELECT :'b', v.id, 100, 80, now() - interval '10 days', 'Botella ficticia de carga.', now(), now() FROM v;
COMMIT;
SELECT (SELECT count(*) FROM perfumes) perfumes, (SELECT count(*) FROM perfume_variants) variantes, (SELECT count(*) FROM decant_bottles) botellas;
