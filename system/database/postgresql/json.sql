-- SPDX-License-Identifier: MIT
-- Shared physical PostgreSQL JSON path expressions. Preserve raw TEXT bytes
-- and SQLite's first-member selection; do not normalize through JSONB.
CREATE FUNCTION core_json_path(raw text, VARIADIC keys text[]) RETURNS json
LANGUAGE plpgsql IMMUTABLE STRICT SET search_path = pg_catalog, cms_site, pg_temp AS $$
DECLARE node json; key_name text;
BEGIN
    IF NOT (raw IS JSON) THEN RETURN NULL; END IF;
    node:=CAST(raw AS json);
    FOREACH key_name IN ARRAY keys LOOP
        IF json_typeof(node) IS DISTINCT FROM 'object' THEN RETURN NULL; END IF;
        SELECT j.value INTO node FROM json_each(node) WITH ORDINALITY AS j(key,value,ordinal)
          WHERE j.key COLLATE "C"=key_name COLLATE "C" ORDER BY j.ordinal LIMIT 1;
        IF NOT FOUND THEN RETURN NULL; END IF;
    END LOOP;
    RETURN node;
END;
$$;
CREATE FUNCTION core_json_text(raw text, VARIADIC keys text[]) RETURNS text
LANGUAGE sql IMMUTABLE STRICT SET search_path = pg_catalog, cms_site, pg_temp AS $$
    SELECT CASE WHEN json_typeof(n)='string' THEN n #>> '{}' END FROM
        (SELECT cms_site.core_json_path(raw,VARIADIC keys) AS n) AS path
$$;
CREATE FUNCTION core_json_type(raw text, VARIADIC keys text[]) RETURNS text
LANGUAGE sql IMMUTABLE STRICT SET search_path = pg_catalog, cms_site, pg_temp AS $$
    SELECT CASE json_typeof(n) WHEN 'string' THEN 'text'
        WHEN 'number' THEN CASE WHEN n::text ~ '^-?(0|[1-9][0-9]*)$' THEN 'integer' ELSE 'real' END
        ELSE json_typeof(n) END
    FROM (SELECT cms_site.core_json_path(raw,VARIADIC keys) AS n) AS path
$$;
CREATE FUNCTION core_json_integer(raw text, VARIADIC keys text[]) RETURNS bigint
LANGUAGE plpgsql IMMUTABLE STRICT SET search_path = pg_catalog, cms_site, pg_temp AS $$
DECLARE n json; s text;
BEGIN
    n:=cms_site.core_json_path(raw,VARIADIC keys);
    IF json_typeof(n) IS DISTINCT FROM 'number' THEN RETURN NULL; END IF;
    s:=n::text;
    IF s !~ '^-?(0|[1-9][0-9]*)$' THEN RETURN NULL; END IF;
    IF s::numeric NOT BETWEEN -9223372036854775808 AND 9223372036854775807 THEN RETURN NULL; END IF;
    RETURN s::bigint;
END;
$$;
CREATE FUNCTION core_json_array_size(raw text, VARIADIC keys text[]) RETURNS bigint
LANGUAGE sql IMMUTABLE STRICT SET search_path = pg_catalog, cms_site, pg_temp AS $$
    SELECT CASE WHEN n IS NULL THEN NULL WHEN json_typeof(n)='array' THEN json_array_length(n) ELSE 0 END
    FROM (SELECT cms_site.core_json_path(raw,VARIADIC keys) AS n) AS path
$$;
CREATE FUNCTION core_json_empty_values(raw text, field text) RETURNS boolean
LANGUAGE plpgsql IMMUTABLE STRICT SET search_path = pg_catalog, cms_site, pg_temp AS $$
DECLARE n json; v json;
BEGIN
    n:=cms_site.core_json_path(raw,field);
    IF n IS NULL THEN RETURN true; END IF;
    IF json_typeof(n)='object' THEN
        FOR v IN SELECT j.value FROM json_each(n) AS j LOOP
            IF json_typeof(v) IS DISTINCT FROM 'string' OR (v #>> '{}') IS DISTINCT FROM '' THEN RETURN false; END IF;
        END LOOP;
        RETURN true;
    ELSIF json_typeof(n)='array' THEN
        FOR v IN SELECT j.value FROM json_array_elements(n) AS j LOOP
            IF json_typeof(v) IS DISTINCT FROM 'string' OR (v #>> '{}') IS DISTINCT FROM '' THEN RETURN false; END IF;
        END LOOP;
        RETURN true;
    END IF;
    RETURN json_typeof(n)='string' AND (n #>> '{}')='';
END;
$$;
