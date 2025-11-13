WITH orders AS (
  SELECT
    d.id::text                                                                 AS external_id,
    COALESCE(d.numero_documento::text, d.numero_lancamento::text, d.id::text)  AS order_number,
    COALESCE(d.data_lancamento_documento, d.data_emissao_documento, d.created_at) AS created_at,
    COALESCE(d.updated_at, d.data_lancamento_documento, d.data_emissao_documento) AS updated_at,

    COALESCE(d.valor_total_documento, d.valor_total_pedido, d.valor_total_itens, 0)::numeric(18,2) AS total,
    COALESCE(d.valor_total_itens, 0)::numeric(18,2)                                                AS subtotal,
    COALESCE(d.valor_descontos, 0)::numeric(18,2)                                                  AS discount,
    COALESCE(d.valor_frete, 0)::numeric(18,2)                                                      AS shipping,
    (
      COALESCE(d.valor_icms, 0) +
      COALESCE(d.valor_icms_st, 0) +
      COALESCE(d.valor_ipi, 0) +
      COALESCE(d.valor_pis, 0) +
      COALESCE(d.valor_cofins, 0) +
      COALESCE(d.valor_fcp, 0) +
      COALESCE(d.valor_fcp_st, 0)
    )::numeric(18,2)                                                                               AS taxes,

    CASE
      WHEN d.data_cancelamento IS NOT NULL OR (d.status ILIKE '%cancel%') THEN 'cancelled'
      WHEN d.status ILIKE '%pago%' THEN 'paid'
      WHEN d.status ILIKE '%pend%' OR d.status ILIKE '%aguard%' THEN 'pending'
      ELSE 'processing'
    END AS status,

    COALESCE(NULLIF(TRIM(p.codigo), ''), p.id::text) AS customer_external_id

  FROM bomjesus.documentos d
  JOIN bomjesus.pessoas p
        ON p.id = d.pessoa_cliente_fornecedor_id
  -- Opcional: WHERE d.ecommerce = true
),
items AS (
  SELECT
    i.documento_id,
    /* IDs/SKU/Nome do produto (todos do catálogo, não do item) */
    COALESCE(NULLIF(TRIM(pr.codigo), ''), pr.id::text) AS product_external_id,
    COALESCE(NULLIF(TRIM(pr.codigo), ''), pr.id::text) AS sku,
    NULLIF(TRIM(pr.descricao), '')                     AS name,

    /* Temporário: sem depender de colunas do item */
    1::int                                             AS quantity,
    0::numeric(18,2)                                   AS price

  FROM bomjesus.itens_documentos i
  JOIN bomjesus.produtos pr ON pr.id = i.produto_id
),
agg AS (
  SELECT
    it.documento_id,
    jsonb_agg(
      jsonb_strip_nulls(
        jsonb_build_object(
          'productExternalId', it.product_external_id,
          'sku', it.sku,
          'name', it.name,
          'quantity', it.quantity,
          'price', it.price
        )
      )
    ) AS items_json
  FROM items it
  GROUP BY it.documento_id
),
final AS (
  SELECT
    o.external_id,
    o.order_number,
    o.customer_external_id,
    o.created_at, o.updated_at,
    o.total, o.subtotal, o.discount, o.shipping, o.taxes,
    o.status,
    a.items_json
  FROM orders o
  LEFT JOIN agg a ON a.documento_id::text = o.external_id
)
SELECT
  jsonb_strip_nulls(
    jsonb_build_object(
      'externalId', external_id,
      'customerExternalId', customer_external_id,
      'status', status,
      'total', total,
      'subtotal', subtotal,
      'discount', discount,
      'shipping', shipping,
      'taxes', taxes,
      'items', COALESCE(items_json, '[]'::jsonb),
      'createdAt', to_char(created_at, 'YYYY-MM-DD"T"HH24:MI:SS"Z"'),
      'updatedAt', to_char(updated_at, 'YYYY-MM-DD"T"HH24:MI:SS"Z"')
    )
  )::text AS row_to_json
FROM final;

