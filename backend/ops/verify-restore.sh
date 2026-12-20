#!/usr/bin/env bash
# Portak restore verification (Step 10, D10-08): proves a restored database is the same data AND the same protection.
#
#   ops/verify-restore.sh <source-database> <restored-database>
#
# Checks (every one must pass, exit 1 otherwise):
#   1. exact row count of every public table is identical;
#   2. every table keeps ENABLE + FORCE row level security and the same number of policies;
#   3. trigger count identical (append-only guards);
#   4. no unvalidated constraints;
#   5. the migrations table is identical;
#   6. wallet invariant on the restored copy: every cached balance equals its ledger sum;
#   7. the runtime role (portak_app) is subject to RLS and a tenant-less session sees no wallet rows.
set -uo pipefail
src="${1:?usage: verify-restore.sh <source-db> <restored-db>}"
dst="${2:?usage: verify-restore.sh <source-db> <restored-db>}"
fail=0
ok()  { echo "PASS  $1"; }
bad() { echo "FAIL  $1"; fail=1; }
q()   { psql -X -At -d "$1" -c "$2"; }

counts() {  # prints "table|rows" for every public table, using exact count(*)
  local db="$1" t
  for t in $(q "$db" "select tablename from pg_tables where schemaname='public' order by 1"); do
    echo "$t|$(q "$db" "select count(*) from \"$t\"")"
  done
}
a=$(counts "$src"); b=$(counts "$dst")
if [[ "$a" == "$b" ]]; then ok "row counts identical in $(echo "$a" | wc -l) tables"; else bad "row counts differ:"; diff <(echo "$a") <(echo "$b") | head -20; fi

rls="select relname||':'||relrowsecurity||':'||relforcerowsecurity||':'||(select count(*) from pg_policy p where p.polrelid=c.oid) from pg_class c join pg_namespace n on n.oid=c.relnamespace where n.nspname='public' and c.relkind='r' order by 1"
[[ "$(q "$src" "$rls")" == "$(q "$dst" "$rls")" ]] && ok "RLS enabled/forced/policy-count identical on every table" || bad "RLS flags or policy counts differ"

trg="select count(*) from pg_trigger t join pg_class c on c.oid=t.tgrelid join pg_namespace n on n.oid=c.relnamespace where n.nspname='public' and not t.tgisinternal"
[[ "$(q "$src" "$trg")" == "$(q "$dst" "$trg")" ]] && ok "trigger count identical ($(q "$dst" "$trg"))" || bad "trigger count differs"

nv=$(q "$dst" "select count(*) from pg_constraint where not convalidated")
[[ "$nv" == "0" ]] && ok "no unvalidated constraints" || bad "$nv unvalidated constraint(s)"

mig="select migration from migrations order by id"
[[ "$(q "$src" "$mig")" == "$(q "$dst" "$mig")" ]] && ok "migrations table identical" || bad "migrations differ"

drift=$(q "$dst" "select count(*) from (select b.wallet_account_id from wallet_balances b left join wallet_ledger_entries l on l.wallet_account_id=b.wallet_account_id group by b.wallet_account_id, b.balance_minor having b.balance_minor <> coalesce(sum(case when l.direction='credit' then l.amount_minor else -l.amount_minor end),0)) x")
[[ "$drift" == "0" ]] && ok "every wallet balance equals its ledger sum" || bad "$drift wallet(s) drifted from the ledger"

role=$(q "$dst" "select (not rolsuper and not rolbypassrls) from pg_roles where rolname='portak_app'")
[[ "$role" == "t" ]] && ok "portak_app is subject to RLS" || bad "portak_app can bypass RLS"
seen=$(psql -X -At -d "$dst" -c "set role portak_app; select count(*) from wallet_ledger_entries" 2>/dev/null | tail -1)
[[ "$seen" == "0" ]] && ok "runtime role without a tenant context sees 0 ledger rows (RLS active after restore)" || bad "runtime role sees '$seen' ledger rows without a tenant context"

[[ $fail -eq 0 ]] && echo "VERIFY OK" || echo "VERIFY FAILED"
exit $fail
