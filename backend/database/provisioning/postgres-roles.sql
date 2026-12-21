-- Portak: PostgreSQL role provisioning for Row-Level Security (Step 03, D3-03).
--
-- Run ONCE per database as a superuser (or a role with CREATEROLE + ownership of the objects), and AGAIN after
-- migrations that were executed by a different role than portak_owner (it re-grants and re-assigns ownership).
-- It is idempotent.
--
--   psql -h HOST -U postgres -d DATABASE \
--        -v owner_password='…' -v app_password='…' \
--        -f database/provisioning/postgres-roles.sql
--
--   portak_owner : owns every object, runs migrations / seeders / portak:* console commands. LOGIN, BYPASSRLS,
--                  NOT superuser. Never used by HTTP workers.
--   portak_app   : the HTTP/queue runtime. LOGIN, NOBYPASSRLS, NOT superuser, NOT owner, DML only, no DDL.
--
-- A superuser connection bypasses RLS even with FORCE ROW LEVEL SECURITY, so the runtime MUST NOT use one.

\set ON_ERROR_STOP on
\if :{?owner_password}
\else
  \echo 'ERROR: pass -v owner_password=… and -v app_password=…'
  \quit
\endif
\if :{?app_password}
\else
  \echo 'ERROR: pass -v owner_password=… and -v app_password=…'
  \quit
\endif

SELECT current_database() AS dbname \gset
SELECT NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'portak_owner') AS new_owner \gset
SELECT NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'portak_app') AS new_app \gset

\if :new_owner
  CREATE ROLE portak_owner LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE BYPASSRLS PASSWORD :'owner_password';
\else
  ALTER ROLE portak_owner LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE BYPASSRLS PASSWORD :'owner_password';
\endif

\if :new_app
  CREATE ROLE portak_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS PASSWORD :'app_password';
\else
  ALTER ROLE portak_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS PASSWORD :'app_password';
\endif

-- JIT off for the runtime role. The RLS policies nest sub-selects, which inflates the planner's cost
-- estimate past jit_above_cost, and JIT compilation then costs ~0.5 s per query (measured: charges
-- count 592 ms -> 41 ms). Short OLTP queries never benefit from it.
ALTER ROLE portak_app SET jit = off;

GRANT CONNECT ON DATABASE :"dbname" TO portak_owner, portak_app;
GRANT USAGE ON SCHEMA public TO portak_app;
GRANT USAGE, CREATE ON SCHEMA public TO portak_owner;
REVOKE CREATE ON SCHEMA public FROM portak_app;

-- Existing objects: make portak_owner the owner (tables, sequences, views, functions).
DO $$
DECLARE r record;
BEGIN
  FOR r IN SELECT tablename AS n FROM pg_tables WHERE schemaname = 'public' LOOP
    EXECUTE format('ALTER TABLE public.%I OWNER TO portak_owner', r.n);
  END LOOP;
  FOR r IN SELECT sequencename AS n FROM pg_sequences WHERE schemaname = 'public' LOOP
    EXECUTE format('ALTER SEQUENCE public.%I OWNER TO portak_owner', r.n);
  END LOOP;
  FOR r IN SELECT viewname AS n FROM pg_views WHERE schemaname = 'public' LOOP
    EXECUTE format('ALTER VIEW public.%I OWNER TO portak_owner', r.n);
  END LOOP;
  FOR r IN SELECT p.oid::regprocedure AS sig FROM pg_proc p JOIN pg_namespace ns ON ns.oid = p.pronamespace
           WHERE ns.nspname = 'public' AND p.prokind = 'f' AND NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.objid = p.oid AND d.deptype = 'e') LOOP
    EXECUTE format('ALTER FUNCTION %s OWNER TO portak_owner', r.sig);
  END LOOP;
END $$;

-- Runtime privileges: data manipulation only.
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO portak_app;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO portak_app;
ALTER DEFAULT PRIVILEGES FOR ROLE portak_owner IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO portak_app;
ALTER DEFAULT PRIVILEGES FOR ROLE portak_owner IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO portak_app;

-- Append-only and reference tables: the runtime role keeps only what it needs (re-applied after the blanket grant above).
DO $$ BEGIN
  IF to_regclass('public.audit_logs') IS NOT NULL THEN
    EXECUTE 'REVOKE UPDATE, DELETE, TRUNCATE ON public.audit_logs FROM portak_app';
  END IF;
  IF to_regclass('public.countries') IS NOT NULL THEN
    EXECUTE 'REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON public.countries FROM portak_app';
  END IF;
  IF to_regclass('public.currencies') IS NOT NULL THEN
    EXECUTE 'REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON public.currencies FROM portak_app';
  END IF;
  -- Step 08 money: the ledger, approvals, payments and charge approvals are append-only (also enforced by triggers);
  -- requests, deposits, refunds and settlements can change status but are never deleted.
  IF to_regclass('public.wallet_ledger_entries') IS NOT NULL THEN
    EXECUTE 'REVOKE UPDATE, DELETE, TRUNCATE ON public.wallet_ledger_entries, public.wallet_deduction_approvals, public.payments, public.charge_approvals FROM portak_app';
    EXECUTE 'REVOKE DELETE, TRUNCATE ON public.wallet_accounts, public.wallet_balances, public.wallet_deduction_requests, public.wallet_deposits, public.refund_requests, public.settlements FROM portak_app';
    EXECUTE 'REVOKE DELETE, TRUNCATE ON public.charges FROM portak_app';
  END IF;
  -- Step 09: clarification threads, quotation items and tracking events are append-only (also enforced by triggers);
  -- sourcing records, quotations, adoptions and Bills of Lading change status but are never deleted.
  IF to_regclass('public.sourcing_requests') IS NOT NULL THEN
    EXECUTE 'REVOKE UPDATE, DELETE, TRUNCATE ON public.sourcing_clarifications, public.sourcing_quotation_items, public.shipment_tracking_events FROM portak_app';
    EXECUTE 'REVOKE DELETE, TRUNCATE ON public.sourcing_requests, public.sourcing_assignments, public.sourcing_quotations, public.sourcing_adoptions, public.bills_of_lading FROM portak_app';
  END IF;
END $$;

-- The runtime never needs the migration ledger.
DO $$ BEGIN
  IF to_regclass('public.migrations') IS NOT NULL THEN
    EXECUTE 'REVOKE ALL ON public.migrations FROM portak_app';
  END IF;
END $$;

\echo 'portak_owner and portak_app are provisioned. Point DB_USERNAME at portak_app and DB_SYSTEM_USERNAME at portak_owner.'
