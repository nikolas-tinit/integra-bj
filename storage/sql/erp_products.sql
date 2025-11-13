WITH prod AS (
  SELECT
    p.id::text                       AS external_id,
    NULLIF(TRIM(p.codigo), '')       AS sku,
    NULLIF(TRIM(p.descricao), '')    AS name,
    NULLIF(TRIM(p.codigo_barras),'') AS ean
  FROM bomjesus.produtos p
)
SELECT
  jsonb_strip_nulls(
    jsonb_build_object(
      'externalId', external_id,
      'sku', COALESCE(sku, external_id),
      'name', COALESCE(name, external_id),
      'description', name,
      'ean', ean,
      'price', 0.00,
      'status', 'publish',
      'categories', '[]'::jsonb
    )
  )::text AS row_to_json
FROM prod;
