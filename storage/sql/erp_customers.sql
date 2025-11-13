WITH cli AS (
  SELECT
    p.id AS pessoa_id,
    COALESCE(NULLIF(TRIM(p.codigo), ''), p.id::text) AS external_id,
    TRIM(p.nome) AS nome_completo,
    p.cliente
  FROM bomjesus.pessoas p
  WHERE p.cliente = TRUE
),
contatos AS (
  SELECT
    pc.pessoa_id,
    LOWER(TRIM(pc.informacao)) AS info,
    COALESCE(pc.principal, FALSE) AS principal,
    pc.updated_at,
    regexp_replace(pc.informacao, '\D', '', 'g') AS info_digits,
    (pc.informacao ILIKE '%@%') AS is_email,
    (length(regexp_replace(pc.informacao, '\D', '', 'g')) BETWEEN 10 AND 13) AS is_phone_candidate
  FROM bomjesus.pessoas_contatos pc
),
mail AS (
  SELECT DISTINCT ON (c.pessoa_id)
    c.pessoa_id,
    c.info AS email_raw
  FROM contatos c
  WHERE c.is_email
  ORDER BY c.pessoa_id, c.principal DESC, c.updated_at DESC
),
fone AS (
  SELECT DISTINCT ON (c.pessoa_id)
    c.pessoa_id,
    c.info_digits AS phone_digits
  FROM contatos c
  WHERE c.is_phone_candidate
  ORDER BY c.pessoa_id, c.principal DESC, c.updated_at DESC
),
ender AS (
  SELECT DISTINCT ON (e.pessoa_id)
    e.pessoa_id,
    e.logradouro,
    e.numero,
    e.complemento,
    e.cep_id,
    e.endereco_principal,
    e.updated_at,
    e.id
  FROM bomjesus.pessoas_enderecos e
  ORDER BY e.pessoa_id, e.endereco_principal DESC, e.updated_at DESC, e.id DESC
),
cep AS (
  SELECT ce.id AS cep_id, ce.cep AS cep_raw, ce.logradouro AS cep_logradouro, ce.cidade_id
  FROM bomjesus.ceps ce
),
cid AS (
  SELECT c.id AS cidade_id, c.descricao AS cidade_nome, c.uf_id
  FROM bomjesus.cidades c
),
ufs AS (
  SELECT u.id AS uf_id, u.sigla AS uf_sigla
  FROM bomjesus.ufs u
),
base AS (
  SELECT
    cl.external_id,
    cl.nome_completo,
    m.email_raw,
    CASE
      WHEN f.phone_digits IS NULL OR f.phone_digits = '' THEN NULL
      WHEN f.phone_digits LIKE '55%' THEN '+' || f.phone_digits
      WHEN length(f.phone_digits) BETWEEN 10 AND 11 THEN '+55' || f.phone_digits
      ELSE '+' || f.phone_digits
    END AS phone_e164,
    TRIM(
      regexp_replace(
        CONCAT_WS(', ',
          NULLIF(TRIM(COALESCE(e.logradouro, ce.cep_logradouro)), ''),
          NULLIF(TRIM(e.numero), ''),
          NULLIF(TRIM(e.complemento), '')
        ),
        E'[\\n\\r]+', ', ', 'g'
      )
    ) AS endereco_compacto,
    NULLIF(TRIM(ci.cidade_nome), '') AS cidade,
    UPPER(TRIM(u.uf_sigla)) AS uf_sigla,
    CASE
      WHEN ce.cep_raw IS NULL THEN NULL
      ELSE
        CASE
          WHEN length(regexp_replace(ce.cep_raw, '\D', '', 'g')) = 8
            THEN substr(regexp_replace(ce.cep_raw, '\D', '', 'g'),1,5) || '-' ||
                 substr(regexp_replace(ce.cep_raw, '\D', '', 'g'),6,3)
          ELSE NULL
        END
    END AS cep_fmt
  FROM cli cl
  LEFT JOIN mail m   ON m.pessoa_id = cl.pessoa_id
  LEFT JOIN fone f   ON f.pessoa_id = cl.pessoa_id
  LEFT JOIN ender e  ON e.pessoa_id = cl.pessoa_id
  LEFT JOIN cep  ce  ON ce.cep_id   = e.cep_id
  LEFT JOIN cid  ci  ON ci.cidade_id = ce.cidade_id
  LEFT JOIN ufs  u   ON u.uf_id     = ci.uf_id
),
nome AS (
  SELECT
    b.*,
    split_part(b.nome_completo, ' ', 1)                   AS first_name_guess,
    TRIM(REGEXP_REPLACE(b.nome_completo, '^\S+\s*', ''))  AS last_name_guess
  FROM base b
)
SELECT
  jsonb_strip_nulls(
    jsonb_build_object(
      'externalId', external_id,
      'email', NULLIF(email_raw,''),
      'phone', phone_e164,
      'firstName', COALESCE(NULLIF(first_name_guess,''), '.'),
      'lastName', COALESCE(NULLIF(last_name_guess,''), ''),
      'address', NULLIF(endereco_compacto,''),
      'city', NULLIF(cidade,''),
      'state', NULLIF(uf_sigla,''),
      'postcode', NULLIF(cep_fmt,''),
      'country', 'BR'
    )
  )::text AS row_to_json
FROM nome
WHERE phone_e164 IS NOT NULL;
