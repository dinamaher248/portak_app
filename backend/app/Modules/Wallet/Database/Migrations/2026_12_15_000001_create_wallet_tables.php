<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 08 (D8-01..D8-12): the customer wallet. One account per (customer, currency). The append-only LEDGER is the record
| of truth; `wallet_balances` is a cache kept by a database trigger and constrained to be >= 0, so an overdraft is
| impossible even for buggy code. A deduction needs ONE approval of THAT customer for THAT exact amount (payload hash);
| the ledger trigger refuses a deduction that does not match an approved approval. Nobody (no role) can edit or delete
| ledger entries or approvals.
|
| RLS: accounts/balances/requests = the owning customer (+ platform staff read). The customer context may INSERT only
| `deduction` debits into the ledger; credits (deposits, refunds) are written by platform staff only. Approvals can only be
| inserted by the customer themself — never by staff.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->char('currency_code', 3);
            $table->string('status', 10)->default('active'); // active | frozen
            $table->timestamps();

            $table->unique(['owner_user_id', 'currency_code']);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
        });

        Schema::create('wallet_balances', function (Blueprint $table): void {
            $table->foreignId('wallet_account_id')->primary()->constrained('wallet_accounts')->restrictOnDelete();
            $table->bigInteger('balance_minor')->default(0);
            $table->unsignedBigInteger('last_entry_id')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('wallet_deduction_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('wallet_account_id')->constrained('wallet_accounts')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency_code', 3);
            $table->string('purpose', 20); // charge_payment
            $table->string('subject_type', 20); // charge
            $table->uuid('subject_id');
            $table->char('payload_hash', 64);
            $table->string('status', 10)->default('pending'); // pending | rejected | expired | cancelled | executed
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('expires_at');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('executed_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
        });

        Schema::create('wallet_deduction_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('deduction_request_id')->unique()->constrained('wallet_deduction_requests')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 10); // approved | rejected
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency_code', 3);
            $table->char('payload_hash', 64);
            $table->string('auth_method', 10); // otp | session (a rejection needs no re-auth)
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 200)->nullable();
            $table->timestampTz('decided_at')->useCurrent();
        });

        Schema::create('wallet_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_account_id')->constrained('wallet_accounts')->restrictOnDelete();
            $table->string('direction', 6); // credit | debit
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency_code', 3);
            $table->string('kind', 10); // deposit | deduction | refund
            $table->string('reference_type', 20)->nullable();
            $table->string('reference_id', 40)->nullable();
            $table->foreignId('deduction_approval_id')->nullable()->unique()->constrained('wallet_deduction_approvals')->restrictOnDelete();
            $table->string('idempotency_key', 80)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['wallet_account_id', 'id']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("ALTER TABLE wallet_accounts ADD CONSTRAINT wa_status_check CHECK (status IN ('active','frozen'))");
        DB::statement('ALTER TABLE wallet_balances ADD CONSTRAINT wb_non_negative CHECK (balance_minor >= 0)');
        DB::statement("ALTER TABLE wallet_deduction_requests ADD CONSTRAINT wdr_status_check CHECK (status IN ('pending','rejected','expired','cancelled','executed'))");
        DB::statement('ALTER TABLE wallet_deduction_requests ADD CONSTRAINT wdr_amount_check CHECK (amount_minor > 0)');
        DB::statement("CREATE UNIQUE INDEX wdr_one_pending_per_subject ON wallet_deduction_requests (subject_type, subject_id) WHERE status = 'pending'");
        DB::statement("ALTER TABLE wallet_deduction_approvals ADD CONSTRAINT wda_decision_check CHECK (decision IN ('approved','rejected') AND auth_method IN ('otp','session') AND (decision = 'rejected' OR auth_method = 'otp'))");
        DB::statement("ALTER TABLE wallet_ledger_entries ADD CONSTRAINT wle_shape_check CHECK (
            direction IN ('credit','debit') AND amount_minor > 0 AND kind IN ('deposit','deduction','refund')
            AND ((kind = 'deduction' AND direction = 'debit' AND deduction_approval_id IS NOT NULL)
              OR (kind IN ('deposit','refund') AND direction = 'credit' AND deduction_approval_id IS NULL)))");

        DB::unprepared(<<<'SQL'
-- A new account always has its balance row (the cache the overdraft CHECK lives on).
CREATE OR REPLACE FUNCTION wallet_account_after_insert() RETURNS trigger AS $$
BEGIN
    INSERT INTO wallet_balances (wallet_account_id, balance_minor, updated_at) VALUES (NEW.id, 0, now());
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION wallet_account_guard() RETURNS trigger AS $$
BEGIN
    IF NEW.owner_user_id IS DISTINCT FROM OLD.owner_user_id OR NEW.currency_code IS DISTINCT FROM OLD.currency_code THEN
        RAISE EXCEPTION 'owner and currency of a wallet account are immutable';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION wallet_append_only() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION '% is append-only', TG_TABLE_NAME;
END;
$$ LANGUAGE plpgsql;

-- Ledger: same currency as the account, deductions only against a matching APPROVED approval of the account's owner,
-- and the balance cache moves in the same statement (its CHECK refuses an overdraft).
CREATE OR REPLACE FUNCTION wallet_ledger_before_insert() RETURNS trigger AS $$
DECLARE acc wallet_accounts%ROWTYPE; app wallet_deduction_approvals%ROWTYPE; req wallet_deduction_requests%ROWTYPE;
BEGIN
    SELECT * INTO acc FROM wallet_accounts WHERE id = NEW.wallet_account_id;
    IF acc.currency_code <> NEW.currency_code THEN
        RAISE EXCEPTION 'ledger currency must equal the account currency';
    END IF;
    IF acc.status <> 'active' AND NEW.direction = 'debit' THEN
        RAISE EXCEPTION 'a frozen wallet cannot be debited';
    END IF;
    IF NEW.kind = 'deduction' THEN
        SELECT * INTO app FROM wallet_deduction_approvals WHERE id = NEW.deduction_approval_id;
        SELECT * INTO req FROM wallet_deduction_requests WHERE id = app.deduction_request_id;
        IF app.id IS NULL OR app.decision <> 'approved' OR app.customer_id <> acc.owner_user_id
           OR req.wallet_account_id <> NEW.wallet_account_id OR app.amount_minor <> NEW.amount_minor
           OR app.currency_code <> NEW.currency_code OR app.payload_hash <> req.payload_hash THEN
            RAISE EXCEPTION 'a deduction needs a matching approval of the account owner';
        END IF;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION wallet_ledger_after_insert() RETURNS trigger AS $$
BEGIN
    UPDATE wallet_balances
       SET balance_minor = balance_minor + CASE WHEN NEW.direction = 'credit' THEN NEW.amount_minor ELSE -NEW.amount_minor END,
           last_entry_id = NEW.id, updated_at = now()
     WHERE wallet_account_id = NEW.wallet_account_id;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- Approval: the customer of the request, the exact payload, only while the request is pending and not expired.
CREATE OR REPLACE FUNCTION wallet_approval_before_insert() RETURNS trigger AS $$
DECLARE req wallet_deduction_requests%ROWTYPE;
BEGIN
    SELECT * INTO req FROM wallet_deduction_requests WHERE id = NEW.deduction_request_id;
    IF req.customer_id <> NEW.customer_id OR req.payload_hash <> NEW.payload_hash
       OR req.amount_minor <> NEW.amount_minor OR req.currency_code <> NEW.currency_code THEN
        RAISE EXCEPTION 'an approval must come from the customer and match the request exactly';
    END IF;
    IF req.status <> 'pending' OR req.expires_at <= now() THEN
        RAISE EXCEPTION 'the deduction request is no longer pending';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION wallet_request_guard() RETURNS trigger AS $$
BEGIN
    IF NEW.wallet_account_id IS DISTINCT FROM OLD.wallet_account_id OR NEW.customer_id IS DISTINCT FROM OLD.customer_id
       OR NEW.amount_minor IS DISTINCT FROM OLD.amount_minor OR NEW.currency_code IS DISTINCT FROM OLD.currency_code
       OR NEW.subject_type IS DISTINCT FROM OLD.subject_type OR NEW.subject_id IS DISTINCT FROM OLD.subject_id
       OR NEW.payload_hash IS DISTINCT FROM OLD.payload_hash OR NEW.purpose IS DISTINCT FROM OLD.purpose THEN
        RAISE EXCEPTION 'the payload of a deduction request is immutable';
    END IF;
    IF OLD.status <> 'pending' AND NEW.status IS DISTINCT FROM OLD.status THEN
        RAISE EXCEPTION 'a decided deduction request is final';
    END IF;
    IF NEW.status = 'executed' AND NOT EXISTS (
        SELECT 1 FROM wallet_deduction_approvals a JOIN wallet_ledger_entries l ON l.deduction_approval_id = a.id
         WHERE a.deduction_request_id = NEW.id AND a.decision = 'approved') THEN
        RAISE EXCEPTION 'a request is executed only together with its ledger debit';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
        DB::statement('CREATE TRIGGER wallet_accounts_after_insert AFTER INSERT ON wallet_accounts FOR EACH ROW EXECUTE FUNCTION wallet_account_after_insert()');
        DB::statement('CREATE TRIGGER wallet_accounts_guard BEFORE UPDATE ON wallet_accounts FOR EACH ROW EXECUTE FUNCTION wallet_account_guard()');
        DB::statement('CREATE TRIGGER wallet_ledger_entries_before_insert BEFORE INSERT ON wallet_ledger_entries FOR EACH ROW EXECUTE FUNCTION wallet_ledger_before_insert()');
        DB::statement('CREATE TRIGGER wallet_ledger_entries_after_insert AFTER INSERT ON wallet_ledger_entries FOR EACH ROW EXECUTE FUNCTION wallet_ledger_after_insert()');
        DB::statement('CREATE TRIGGER wallet_ledger_entries_append_only BEFORE UPDATE OR DELETE ON wallet_ledger_entries FOR EACH ROW EXECUTE FUNCTION wallet_append_only()');
        DB::statement('CREATE TRIGGER wallet_deduction_approvals_before_insert BEFORE INSERT ON wallet_deduction_approvals FOR EACH ROW EXECUTE FUNCTION wallet_approval_before_insert()');
        DB::statement('CREATE TRIGGER wallet_deduction_approvals_append_only BEFORE UPDATE OR DELETE ON wallet_deduction_approvals FOR EACH ROW EXECUTE FUNCTION wallet_append_only()');
        DB::statement('CREATE TRIGGER wallet_deduction_requests_guard BEFORE UPDATE ON wallet_deduction_requests FOR EACH ROW EXECUTE FUNCTION wallet_request_guard()');
        DB::statement('CREATE TRIGGER wallet_deduction_requests_no_delete BEFORE DELETE ON wallet_deduction_requests FOR EACH ROW EXECUTE FUNCTION wallet_append_only()');

        $platform = TenantRls::PLATFORM;
        $me = TenantRls::CURRENT_USER;
        $acct = 'EXISTS (SELECT 1 FROM wallet_accounts a WHERE a.id = %s)'; // visible through the account's own policy

        TenantRls::userOwned('wallet_accounts', 'owner_user_id');
        TenantRls::custom('wallet_balances', [
            'balances_select' => ['SELECT', sprintf($acct, 'wallet_balances.wallet_account_id'), null],
            // the cache is moved by the ledger trigger (runs as the writer): the writer must own the account or be platform
            'balances_update' => ['UPDATE', sprintf($acct, 'wallet_balances.wallet_account_id'), sprintf($acct, 'wallet_balances.wallet_account_id')],
            'balances_insert' => ['INSERT', null, sprintf($acct, 'wallet_balances.wallet_account_id')],
        ]);
        TenantRls::custom('wallet_ledger_entries', [
            'ledger_select' => ['SELECT', sprintf($acct, 'wallet_ledger_entries.wallet_account_id'), null],
            // platform writes deposits/refunds; the customer context may only write deduction debits on its own account
            'ledger_insert' => ['INSERT', null, '('.$platform.' AND kind IN (\'deposit\',\'refund\')) OR (kind = \'deduction\' AND '
                .'EXISTS (SELECT 1 FROM wallet_accounts a WHERE a.id = wallet_account_id AND a.owner_user_id = '.$me.'))'],
        ]);
        TenantRls::custom('wallet_deduction_requests', [
            'requests_select' => ['SELECT', '(customer_id = '.$me.' OR '.$platform.')', null],
            'requests_insert' => ['INSERT', null, '(customer_id = '.$me.' OR '.$platform.')'],
            'requests_update' => ['UPDATE', '(customer_id = '.$me.' OR '.$platform.')', '(customer_id = '.$me.' OR '.$platform.')'],
        ]);
        TenantRls::custom('wallet_deduction_approvals', [
            'approvals_select' => ['SELECT', '(customer_id = '.$me.' OR '.$platform.')', null],
            // ONLY the customer inserts an approval: platform access alone never satisfies this
            'approvals_insert' => ['INSERT', null, 'customer_id = '.$me],
        ]);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (['wallet_deduction_approvals', 'wallet_deduction_requests', 'wallet_ledger_entries', 'wallet_balances', 'wallet_accounts'] as $t) {
                TenantRls::disable($t);
            }
            foreach (['wallet_ledger_entries' => ['before_insert', 'after_insert', 'append_only'], 'wallet_deduction_approvals' => ['before_insert', 'append_only'],
                'wallet_deduction_requests' => ['guard', 'no_delete'], 'wallet_accounts' => ['after_insert', 'guard']] as $t => $names) {
                foreach ($names as $n) {
                    DB::statement("DROP TRIGGER IF EXISTS {$t}_{$n} ON {$t}");
                }
            }
            foreach (['wallet_account_after_insert', 'wallet_account_guard', 'wallet_append_only', 'wallet_ledger_before_insert', 'wallet_ledger_after_insert', 'wallet_approval_before_insert', 'wallet_request_guard'] as $f) {
                DB::statement("DROP FUNCTION IF EXISTS {$f}()");
            }
        }
        foreach (['wallet_ledger_entries', 'wallet_deduction_approvals', 'wallet_deduction_requests', 'wallet_balances', 'wallet_accounts'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
