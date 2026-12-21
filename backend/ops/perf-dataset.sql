-- Step 10 (D10-09): synthetic volume for index/plan review. DEV/SANDBOX ONLY, never run against a real database.
--   psql -d portak_perf -v scale=1 -f ops/perf-dataset.sql      (as a superuser; it bypasses RLS on purpose)
-- scale=1: 5 000 customers, 60 000 requests, 40 000 quotes, 30 000 shipments, 100 000 charges, 250 000 ledger rows,
--          300 000 notifications, 400 000 audit rows, 120 000 tracking events, 20 000 transport jobs, 20 000 clearance cases.
\set ON_ERROR_STOP on
\if :{?scale}
\else
  \set scale 1
\endif

select (5000*:scale)::int as n_cust, (60000*:scale)::int as n_req, (40000*:scale)::int as n_quote, (30000*:scale)::int as n_ship,
       (100000*:scale)::int as n_charge, (250000*:scale)::int as n_ledger, (300000*:scale)::int as n_notif, (400000*:scale)::int as n_audit,
       (120000*:scale)::int as n_track, (20000*:scale)::int as n_job, (20000*:scale)::int as n_case \gset

-- organisations used by org-scoped tables
insert into organizations (type, name, status, created_at, updated_at)
select 'customs_office', 'Perf Office '||g, 'active', now(), now() from generate_series(1,20) g on conflict do nothing;
insert into organizations (type, name, status, created_at, updated_at)
select 'transport_company', 'Perf Haulier '||g, 'active', now(), now() from generate_series(1,30) g on conflict do nothing;
create temp table perf_off as select id, row_number() over (order by id) rn from organizations where name like 'Perf Office %';
create temp table perf_hau as select id, row_number() over (order by id) rn from organizations where name like 'Perf Haulier %';

insert into users (name, phone, locale, status, created_at, updated_at)
select 'Perf Customer '||g, '+24997'||lpad(g::text, 8, '0'), 'ar', 'active', now() - (g||' minutes')::interval, now() from generate_series(1,:n_cust) g;
create temp table perf_u as select id, row_number() over (order by id) rn from users where name like 'Perf Customer %';

insert into wallet_accounts (owner_user_id, currency_code, status, created_at, updated_at)
select id, 'SDG', 'active', now(), now() from perf_u;
create temp table perf_w as select id, row_number() over (order by id) rn from wallet_accounts where owner_user_id in (select id from perf_u);

-- requests: 12 per customer on average, spread over a year, mixed statuses
insert into shipment_requests (id, reference, customer_id, country_code, entry_path, status, submitted_at, created_at, updated_at)
select gen_random_uuid(), 'PERF-'||g, u.id, 'SD',
       (array['already_purchased','new_importer','already_shipped'])[1+g%3],
       (array['draft','submitted','in_review','awaiting_customer','quoted','accepted','rejected','expired','cancelled'])[1+g%9],
       now() - (g%365||' days')::interval, now() - (g%365||' days')::interval, now()
from generate_series(1,:n_req) g join perf_u u on u.rn = 1 + (g % :n_cust);
create temp table perf_r as select id, customer_id, row_number() over (order by reference) rn from shipment_requests where reference like 'PERF-%';

insert into customer_quotes (id, reference, request_id, customer_id, version, status, currency_code, total_minor, issued_at, valid_until, created_at, updated_at)
select gen_random_uuid(), 'PQ-'||r.rn, r.id, r.customer_id, 1,
       (array['issued','accepted','rejected','expired','superseded'])[1+r.rn%5], 'SDG', 100000 + r.rn,
       now() - interval '10 days', now() + interval '20 days', now() - (r.rn%300||' days')::interval, now()
from perf_r r where r.rn <= :n_quote;
create temp table perf_q as select id, request_id, customer_id, row_number() over (order by reference) rn from customer_quotes where reference like 'PQ-%';

insert into shipments (id, tracking_number, request_id, quote_id, customer_id, country_code, entry_path, status, currency_code, total_minor, created_at, updated_at)
select gen_random_uuid(), 'PT-'||q.rn, q.request_id, q.id, q.customer_id, 'SD',
       (array['already_purchased','new_importer','already_shipped'])[1+q.rn%3],
       (array['accepted','procurement','international_transit','arrived','in_clearance','customs_hold','customs_released','in_warehouse','transport_assigned','inland_in_transit','delivered','closed'])[1+q.rn%12],
       'SDG', 100000 + q.rn, now() - (q.rn%300||' days')::interval, now()
from perf_q q where q.rn <= :n_ship;
create temp table perf_s as select id, customer_id, row_number() over (order by tracking_number) rn from shipments where tracking_number like 'PT-%';

-- 3 quote lines per shipment's quote, then one charge per quote line (charges must reference a line or a duty assessment)
-- the guard trigger freezes lines of issued quotes; skip user triggers for this one statement (superuser only)
set session_replication_role = replica;
insert into customer_quote_lines (quote_id, position, service_id, source, description, amount_minor, created_at)
select s.quote_id, p, 4, 'manual', '{"en":"perf","ar":"perf"}'::json, 1000*p, now()
from shipments s join generate_series(1,3) p on true where s.tracking_number like 'PT-%';

insert into charges (id, shipment_id, quote_line_id, service_id, description, amount_minor, currency_code, status, source, refunded_minor, created_at, updated_at)
select gen_random_uuid(), s.id, l.id, 4, l.description, l.amount_minor, 'SDG',
       (array['proposed','approved','paid','proposed'])[1+(l.id%4)::int], 'quote_line', 0, now() - ((l.id%300)||' days')::interval, now()
from customer_quote_lines l join shipments s on s.quote_id = l.quote_id where s.tracking_number like 'PT-%';

reset session_replication_role;

-- ledger: deposits only (triggers maintain wallet_balances); 50 per account
insert into wallet_ledger_entries (wallet_account_id, direction, amount_minor, currency_code, kind, reference_type, reference_id, idempotency_key, created_at)
select w.id, 'credit', 1000 + g, 'SDG', 'deposit', 'perf', g::text, 'perf-'||w.id||'-'||g, now() - ((g*7)||' hours')::interval
from perf_w w join generate_series(1, greatest(1,(:n_ledger / :n_cust)::int)) g on true;

insert into user_notifications (id, user_id, type, params, read_at, created_at, updated_at)
select gen_random_uuid(), u.id, 'quote_issued', '{"ref":"x"}'::json, case when g%3=0 then null else now() end, now() - (g||' minutes')::interval, now()
from perf_u u join generate_series(1, greatest(1,(:n_notif / :n_cust)::int)) g on true;

insert into audit_logs (occurred_at, event, actor_user_id, subject_user_id, audience, request_id, outcome, context)
select now() - (g||' minutes')::interval, (array['auth.otp.verified','quote.issued','wallet.deduction.executed','shipment.advanced','file.uploaded'])[1+g%5],
       u.id, u.id, 'customer_app', 'perf-'||g, 'success', '{}'::json
from generate_series(1,:n_audit) g join perf_u u on u.rn = 1 + (g % :n_cust);

insert into shipment_tracking_events (shipment_id, type, location, occurred_at, source, created_at)
select s.id, (array['departed','eta_changed','arrived'])[1+g%3], 'Port', now() - (g||' hours')::interval, 'manual', now()
from generate_series(1,:n_track) g join perf_s s on s.rn = 1 + (g % :n_ship);

insert into transport_jobs (id, shipment_id, origin, destination, status, created_at, updated_at)
select gen_random_uuid(), s.id, 'Port Sudan', 'Khartoum', (array['pending_offer','offered','awaiting_driver_assignment','in_transit','delivered','cancelled'])[1+s.rn%6], now(), now()
from perf_s s where s.rn <= :n_job;

insert into clearance_cases (id, shipment_id, customer_id, organization_id, status, created_at, updated_at)
select gen_random_uuid(), s.id, s.customer_id, o.id, (array['awaiting_assignment','awaiting_documents','in_review','awaiting_customer','docs_accepted','duties_assessed','cleared','cancelled'])[1+s.rn%8], now(), now()
from perf_s s join perf_off o on o.rn = 1 + (s.rn % 20) where s.rn <= :n_case;

analyze;
select 'users' t, count(*) from users union all select 'requests', count(*) from shipment_requests union all select 'quotes', count(*) from customer_quotes
union all select 'shipments', count(*) from shipments union all select 'charges', count(*) from charges union all select 'ledger', count(*) from wallet_ledger_entries
union all select 'notifications', count(*) from user_notifications union all select 'audit', count(*) from audit_logs union all select 'tracking', count(*) from shipment_tracking_events
union all select 'jobs', count(*) from transport_jobs union all select 'cases', count(*) from clearance_cases;
