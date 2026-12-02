-- The read-only check that a database is in the state that
-- database/setup/setup.sql leaves (ENVIRONMENTS ENV-30; DECISIONS D-152).
-- setup.sql is idempotent: a second run changes nothing (selftest.sh). A
-- database that passes every check below is therefore in the state the script
-- makes, for every property it manages, whoever ran the commands that made it.
-- The operator runs it where the creation by the script cannot be shown after
-- the fact, instead of recreating the database.
--
-- Run it as a superuser of the cluster, from its maintenance database:
--
--     psql -X -At -v ON_ERROR_STOP=1 -v db=<database> -v marker=<marker> -v stage=empty -d postgres -f database/setup/verify.sql
--
--   db      the database to check
--   marker  the environment's name it must carry (ENV-04)
--   stage   empty: before the first migration, with nothing in the schema
--           public beyond pg_trgm; any: at any time, with the migration role
--           owning what is there
--
-- It changes nothing: it only reads the catalogs. It reads the three roles
-- from the database's own settings (bantukasir.role), so it takes no role name
-- and prints none. It prints no name, password or hash: only
-- "BANTUKASIR SETUP STATE OK", or "BANTUKASIR SETUP STATE MISMATCH" with the
-- identifiers of the checks that failed, and then it exits with an error.
-- Each session searches pg_catalog only, as setup.sql's do, so that no object
-- of the schema public runs with the superuser's rights.

\set ON_ERROR_STOP on
\set QUIET on
SET search_path = pg_catalog, pg_temp;
SET client_min_messages = warning;

\if :{?db}
\else
\set db ''
\endif
\if :{?marker}
\else
\set marker ''
\endif
\if :{?stage}
\else
\set stage ''
\endif

SELECT NOT (SELECT rolsuper FROM pg_catalog.pg_roles WHERE rolname = current_user)
           OR :'db' !~ '^[a-z][a-z0-9_]{0,62}$'
           OR :'marker' NOT IN ('local', 'test', 'drill', 'performance', 'staging', 'production')
           OR :'stage' NOT IN ('empty', 'any') AS bk_bad_input \gset
\if :bk_bad_input
DO $$ BEGIN RAISE EXCEPTION 'BantuKasir setup check: run it as a superuser with -v db=<database> -v marker=<marker> -v stage=empty|any'; END $$;
\endif

-- The cluster's part: the database, its roles and their settings. -----------------

WITH d AS (
    SELECT * FROM pg_catalog.pg_database WHERE datname = :'db'
), s AS (
    -- Settings compare exactly as stored: the application reads
    -- bantukasir.role=<value> case-sensitively (DatabaseRoles::marks() and
    -- ::of()). Only the time zone's value, which PostgreSQL reads without
    -- regard to case, is compared in lower case.
    SELECT s.setrole,
           CASE WHEN pg_catalog.lower(pg_catalog.split_part(c.setting, '=', 1)) = 'timezone'
                THEN 'TimeZone=' || pg_catalog.lower(pg_catalog.substr(c.setting, pg_catalog.strpos(c.setting, '=') + 1))
                ELSE c.setting END AS setting
    FROM pg_catalog.pg_db_role_setting s
    JOIN d ON d.oid = s.setdatabase
    CROSS JOIN LATERAL pg_catalog.unnest(s.setconfig) AS c(setting)
), r AS (
    SELECT DISTINCT setrole AS oid, pg_catalog.substr(setting, 17) AS logical
    FROM s
    WHERE setrole <> 0 AND pg_catalog.starts_with(setting, 'bantukasir.role=')
), expected(logical, settings) AS (
    VALUES ('migration', ARRAY['bantukasir.role=migration', 'idle_in_transaction_session_timeout=30s', 'lock_timeout=5s']),
           ('runtime', ARRAY['bantukasir.role=runtime', 'idle_in_transaction_session_timeout=30s', 'lock_timeout=5s', 'statement_timeout=10s', 'transaction_timeout=30s']),
           ('backup', ARRAY['bantukasir.role=backup', 'idle_in_transaction_session_timeout=30s', 'statement_timeout=0', 'transaction_timeout=0'])
), checks(id, ok) AS (
    VALUES
    ('server_major_18', pg_catalog.current_setting('server_version_num')::integer / 10000 = 18),
    ('database_exists', EXISTS (SELECT FROM d)),
    ('marker', (SELECT pg_catalog.shobj_description(d.oid, 'pg_database') FROM d) IS NOT DISTINCT FROM :'marker'),
    ('encoding_and_locale', coalesce((SELECT pg_catalog.pg_encoding_to_char(d.encoding) = 'UTF8' AND d.datlocprovider = 'c'
                                             AND d.datcollate = 'en_US.utf8' AND d.datctype = 'en_US.utf8'
                                             AND NOT d.datistemplate AND d.datallowconn FROM d), false)),
    ('owner_superuser', coalesce((SELECT a.rolsuper FROM d JOIN pg_catalog.pg_authid a ON a.oid = d.datdba), false)),
    ('three_logical_roles', (SELECT pg_catalog.count(DISTINCT oid) = 3 AND pg_catalog.count(*) = 3
                                    AND pg_catalog.array_agg(logical ORDER BY logical) = ARRAY['backup', 'migration', 'runtime'] FROM r)),
    ('role_attributes', (SELECT pg_catalog.count(*) = 3 FROM r JOIN pg_catalog.pg_authid a ON a.oid = r.oid
                         WHERE a.rolcanlogin AND NOT a.rolsuper AND NOT a.rolcreatedb AND NOT a.rolcreaterole
                           AND NOT a.rolreplication AND NOT a.rolbypassrls AND NOT a.rolinherit
                           AND a.rolconnlimit = -1 AND a.rolvaliduntil = 'infinity')),
    ('role_passwords', (SELECT pg_catalog.count(*) = 3 FROM r JOIN pg_catalog.pg_authid a ON a.oid = r.oid
                        WHERE a.rolpassword LIKE 'SCRAM-SHA-256$%'
                           OR (:'marker' IN ('local', 'test') AND a.rolpassword IS NULL))),
    ('roles_serve_no_other_database', NOT EXISTS (SELECT FROM pg_catalog.pg_db_role_setting x
                                                  JOIN r ON r.oid = x.setrole
                                                  JOIN pg_catalog.pg_database o ON o.oid = x.setdatabase
                                                  CROSS JOIN LATERAL pg_catalog.unnest(x.setconfig) AS c(setting)
                                                  WHERE o.datname <> :'db'
                                                    AND pg_catalog.starts_with(c.setting, 'bantukasir.role=')
                                                    AND (c.setting <> 'bantukasir.role=' || r.logical
                                                         OR NOT (:'marker' IN ('local', 'test')
                                                                 AND coalesce(pg_catalog.shobj_description(o.oid, 'pg_database'), '') IN ('local', 'test'))))),
    ('no_memberships', NOT EXISTS (SELECT FROM pg_catalog.pg_auth_members m JOIN r ON r.oid IN (m.roleid, m.member))),
    ('no_role_wide_settings', NOT EXISTS (SELECT FROM pg_catalog.pg_db_role_setting x JOIN r ON r.oid = x.setrole
                                          WHERE x.setdatabase = 0)),
    ('role_settings', (SELECT pg_catalog.count(*) = 3 FROM r JOIN expected e ON e.logical = r.logical
                       WHERE (SELECT pg_catalog.array_agg(s.setting ORDER BY s.setting) FROM s WHERE s.setrole = r.oid)
                             = (SELECT pg_catalog.array_agg(x ORDER BY x) FROM pg_catalog.unnest(e.settings) AS u(x)))
                      AND NOT EXISTS (SELECT FROM s WHERE s.setrole <> 0 AND s.setrole NOT IN (SELECT oid FROM r))),
    ('database_settings', (SELECT pg_catalog.array_agg(setting ORDER BY setting) FROM s WHERE setrole = 0)
                          IS NOT DISTINCT FROM ARRAY['TimeZone=utc']),
    ('database_privileges', coalesce((SELECT d.datacl IS NOT NULL FROM d), false)
                            AND NOT EXISTS (SELECT FROM d CROSS JOIN LATERAL pg_catalog.aclexplode(d.datacl) p
                                            WHERE p.grantee <> d.datdba
                                              AND (p.grantee NOT IN (SELECT oid FROM r)
                                                   OR p.privilege_type <> 'CONNECT' OR p.is_grantable))
                            AND (SELECT pg_catalog.count(DISTINCT p.grantee) = 3
                                 FROM d CROSS JOIN LATERAL pg_catalog.aclexplode(d.datacl) p
                                 WHERE p.grantee IN (SELECT oid FROM r) AND p.privilege_type = 'CONNECT'))
)
SELECT coalesce(pg_catalog.string_agg(id, ' ' ORDER BY id) FILTER (WHERE ok IS NOT TRUE), '') AS bk_cluster_failed,
       pg_catalog.bool_and(ok IS TRUE) AS bk_cluster_ok,
       (SELECT EXISTS (SELECT FROM pg_catalog.pg_database WHERE datname = :'db' AND datallowconn)) AS bk_database_exists
FROM checks \gset

-- The database's part: its schemas, extensions and the schema public. ---------------

\set bk_inside_failed 'database_exists'
\set bk_inside_ok f
\if :bk_database_exists
\connect :db
SET search_path = pg_catalog, pg_temp;
SET client_min_messages = warning;

WITH s AS (
    SELECT s.setrole, c.setting
    FROM pg_catalog.pg_db_role_setting s
    CROSS JOIN LATERAL pg_catalog.unnest(s.setconfig) AS c(setting)
    WHERE s.setdatabase = (SELECT oid FROM pg_catalog.pg_database WHERE datname = pg_catalog.current_database())
), m AS (
    SELECT setrole AS oid FROM s WHERE s.setrole <> 0 AND s.setting = 'bantukasir.role=migration'
), u AS (
    SELECT setrole AS oid FROM s WHERE s.setrole <> 0 AND s.setting IN ('bantukasir.role=runtime', 'bantukasir.role=backup')
), public_schema AS (
    SELECT * FROM pg_catalog.pg_namespace WHERE nspname = 'public'
), member_of_extension(classid, objid) AS (
    SELECT d.classid, d.objid FROM pg_catalog.pg_depend d WHERE d.deptype = 'e'
), checks(id, ok) AS (
    VALUES
    ('schemas', NOT EXISTS (SELECT FROM pg_catalog.pg_namespace
                            WHERE nspname NOT IN ('public', 'pg_catalog', 'information_schema', 'pg_toast')
                              AND nspname !~ '^pg_(temp|toast_temp)_[0-9]+$')),
    ('public_owner', (SELECT pg_catalog.count(*) = 1 FROM m)
                     AND coalesce((SELECT n.nspowner = ANY (ARRAY(SELECT oid FROM m)) FROM public_schema n), false)),
    ('public_privileges', coalesce((SELECT n.nspacl IS NOT NULL FROM public_schema n), false)
                          AND NOT EXISTS (SELECT FROM public_schema n CROSS JOIN LATERAL pg_catalog.aclexplode(n.nspacl) p
                                          WHERE p.is_grantable
                                             OR NOT (p.grantee IN (SELECT oid FROM m) AND p.privilege_type IN ('USAGE', 'CREATE')
                                                     OR p.grantee IN (SELECT oid FROM u) AND p.privilege_type = 'USAGE'))
                          AND (SELECT pg_catalog.count(*) = 4 FROM public_schema n CROSS JOIN LATERAL pg_catalog.aclexplode(n.nspacl) p)),
    ('extensions', (SELECT pg_catalog.array_agg(extname::text ORDER BY extname) FROM pg_catalog.pg_extension) = ARRAY['pg_trgm', 'plpgsql']
                   AND EXISTS (SELECT FROM pg_catalog.pg_extension e
                               WHERE e.extname = 'pg_trgm' AND e.extowner = ANY (ARRAY(SELECT oid FROM m))
                                 AND e.extnamespace = (SELECT oid FROM public_schema))),
    ('public_objects_owned', NOT EXISTS (SELECT FROM pg_catalog.pg_class c
                                         WHERE c.relnamespace = (SELECT oid FROM public_schema)
                                           AND NOT c.relowner = ANY (ARRAY(SELECT oid FROM m))
                                           AND ('pg_catalog.pg_class'::pg_catalog.regclass::pg_catalog.oid,c.oid) NOT IN (SELECT * FROM member_of_extension))
                             AND NOT EXISTS (SELECT FROM pg_catalog.pg_proc p
                                             WHERE p.pronamespace = (SELECT oid FROM public_schema)
                                               AND NOT p.proowner = ANY (ARRAY(SELECT oid FROM m))
                                               AND ('pg_catalog.pg_proc'::pg_catalog.regclass::pg_catalog.oid,p.oid) NOT IN (SELECT * FROM member_of_extension))
                             AND NOT EXISTS (SELECT FROM pg_catalog.pg_operator o
                                             WHERE o.oprnamespace = (SELECT oid FROM public_schema)
                                               AND NOT o.oprowner = ANY (ARRAY(SELECT oid FROM m))
                                               AND ('pg_catalog.pg_operator'::pg_catalog.regclass::pg_catalog.oid,o.oid) NOT IN (SELECT * FROM member_of_extension))),
    ('empty_before_migrations', :'stage' = 'any'
                                OR (NOT EXISTS (SELECT FROM pg_catalog.pg_class c
                                                WHERE c.relnamespace = (SELECT oid FROM public_schema)
                                                  AND ('pg_catalog.pg_class'::pg_catalog.regclass::pg_catalog.oid,c.oid) NOT IN (SELECT * FROM member_of_extension))
                                    AND NOT EXISTS (SELECT FROM pg_catalog.pg_proc p
                                                    WHERE p.pronamespace = (SELECT oid FROM public_schema)
                                                      AND ('pg_catalog.pg_proc'::pg_catalog.regclass::pg_catalog.oid,p.oid) NOT IN (SELECT * FROM member_of_extension))
                                    AND NOT EXISTS (SELECT FROM pg_catalog.pg_operator o
                                                    WHERE o.oprnamespace = (SELECT oid FROM public_schema)
                                                      AND ('pg_catalog.pg_operator'::pg_catalog.regclass::pg_catalog.oid,o.oid) NOT IN (SELECT * FROM member_of_extension))
                                    AND NOT EXISTS (SELECT FROM pg_catalog.pg_type t
                                                    WHERE t.typnamespace = (SELECT oid FROM public_schema)
                                                      AND NOT EXISTS (SELECT FROM pg_catalog.pg_type e WHERE e.typarray = t.oid)
                                                      AND ('pg_catalog.pg_type'::pg_catalog.regclass::pg_catalog.oid,t.oid) NOT IN (SELECT * FROM member_of_extension))
                                    AND NOT EXISTS (SELECT FROM pg_catalog.pg_default_acl)))
)
SELECT coalesce(pg_catalog.string_agg(id, ' ' ORDER BY id) FILTER (WHERE ok IS NOT TRUE), '') AS bk_inside_failed,
       pg_catalog.bool_and(ok IS TRUE) AS bk_inside_ok
FROM checks \gset
\endif

-- The result. ----------------------------------------------------------------------

SELECT :'bk_cluster_ok'::boolean AND :'bk_inside_ok'::boolean AS bk_all_ok \gset
\if :bk_all_ok
\echo 'BANTUKASIR SETUP STATE OK'
\else
\echo 'BANTUKASIR SETUP STATE MISMATCH' :bk_cluster_failed :bk_inside_failed
DO $$ BEGIN RAISE EXCEPTION 'BantuKasir setup check: the state differs from the state of setup.sql'; END $$;
\endif
