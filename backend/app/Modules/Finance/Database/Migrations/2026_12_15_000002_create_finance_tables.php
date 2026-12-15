<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 08 (D8-13..D8-30): charges become payable, plus deposits, refunds and transport settlements.
|
| Charges: a second source (`customs_duties`, created from a duty assessment); status proposed -> approved (the customer
| approves the FEE: no money) -> paid (only together with a `payments` row proving an executed deduction) ; unpaid ones
| may be voided. Refunds never change the amount: `refunded_minor` grows up to it.
| Maker-checker: deposits, refunds and settlements are approved by a DIFFERENT user than the one who created them (CHECK).
| RLS: charges can be written only by platform staff or the shipment's customer (and, for a duties charge, the assigned
| customs office, limited to proposed/void). Deposits, refunds, settlements: platform staff only (a transport company
| reads its own settlements).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table): void {
            $table->foreignId('quote_line_id')->nullable()->change();
            $table->string('source', 14)->default('quote_line');
            $table->unsignedBigInteger('duty_assessment_id')->nullable()->unique();
            $table->unsignedBigInteger('refunded_minor')->default(0);
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('paid_at')->nullable();
        });

        Schema::create('charge_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('charge_id')->unique()->constrained('charges')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency_code', 3);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 200)->nullable();
            $table->timestampTz('approved_at')->useCurrent();
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('charge_id')->unique()->constrained('charges')->restrictOnDelete();
            $table->foreignUuid('deduction_request_id')->unique()->constrained('wallet_deduction_requests')->restrictOnDelete();
            $table->foreignId('ledger_entry_id')->unique()->constrained('wallet_ledger_entries')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency_code', 3);
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('wallet_deposits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('wallet_account_id')->constrained('wallet_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency_code', 3);
            $table->string('method', 14); // bank_transfer | cash | other (gateways: O73)
            $table->string('external_reference', 80)->nullable();
            $table->string('note', 300)->nullable();
            $table->string('status', 10)->default('pending'); // pending | approved | rejected
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('reject_reason', 300)->nullable();
            $table->unsignedBigInteger('ledger_entry_id')->nullable()->unique();
            $table->timestamps();

            $table->foreign('ledger_entry_id')->references('id')->on('wallet_ledger_entries')->restrictOnDelete();
        });

        Schema::create('refund_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('charge_id')->constrained('charges')->restrictOnDelete();
            $table->foreignId('wallet_account_id')->constrained('wallet_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency_code', 3);
            $table->string('reason', 300);
            $table->string('status', 10)->default('pending'); // pending | approved | rejected
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('reject_reason', 300)->nullable();
            $table->unsignedBigInteger('ledger_entry_id')->nullable()->unique();
            $table->timestamps();

            $table->foreign('ledger_entry_id')->references('id')->on('wallet_ledger_entries')->restrictOnDelete();
            $table->index('charge_id');
        });

        Schema::create('settlements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->char('currency_code', 3);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 10)->default('draft'); // draft | submitted | approved | paid
            $table->unsignedBigInteger('total_minor')->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('paid_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->string('payment_reference', 80)->nullable();
            $table->string('rejected_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
        });

        Schema::create('settlement_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('settlement_id')->constrained('settlements')->restrictOnDelete();
            $table->foreignUuid('trip_id')->unique()->constrained('trips')->restrictOnDelete(); // a trip is settled once
            $table->unsignedBigInteger('amount_minor');
            $table->string('note', 200)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('settlement_id');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("ALTER TABLE charges ADD CONSTRAINT ch_source_check CHECK (source IN ('quote_line','customs_duties') AND (
            (source = 'quote_line' AND quote_line_id IS NOT NULL AND duty_assessment_id IS NULL)
         OR (source = 'customs_duties' AND duty_assessment_id IS NOT NULL AND quote_line_id IS NULL)))");
        DB::statement('ALTER TABLE charges ADD CONSTRAINT ch_refund_check CHECK (refunded_minor >= 0 AND refunded_minor <= amount_minor AND amount_minor > 0)');
        DB::statement('ALTER TABLE charges ADD CONSTRAINT ch_duty_fk FOREIGN KEY (duty_assessment_id) REFERENCES clearance_duty_assessments(id) ON DELETE RESTRICT');
        DB::statement("ALTER TABLE wallet_deposits ADD CONSTRAINT wd_check CHECK (amount_minor > 0 AND status IN ('pending','approved','rejected') AND method IN ('bank_transfer','cash','other')
            AND (decided_by IS NULL OR decided_by <> created_by) AND (status <> 'approved' OR ledger_entry_id IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX wd_one_transfer ON wallet_deposits (method, external_reference) WHERE external_reference IS NOT NULL AND status <> 'rejected'");
        DB::statement("ALTER TABLE refund_requests ADD CONSTRAINT rr_check CHECK (amount_minor > 0 AND status IN ('pending','approved','rejected')
            AND (decided_by IS NULL OR decided_by <> created_by) AND (status <> 'approved' OR ledger_entry_id IS NOT NULL))");
        DB::statement("ALTER TABLE settlements ADD CONSTRAINT st_check CHECK (status IN ('draft','submitted','approved','paid') AND period_end >= period_start
            AND (approved_by IS NULL OR approved_by <> created_by) AND (approved_by IS NULL OR approved_by <> submitted_by)
            AND (status NOT IN ('approved','paid') OR approved_by IS NOT NULL) AND (status <> 'paid' OR (paid_by IS NOT NULL AND payment_reference IS NOT NULL)))");
        DB::statement('ALTER TABLE settlement_lines ADD CONSTRAINT sl_amount CHECK (amount_minor > 0)');

        DB::unprepared(<<<'SQL'
-- Charges: amount/currency/shipment/origin immutable; only legal status moves; `paid` only with a payment row.
CREATE OR REPLACE FUNCTION shipments_guard_charge() RETURNS trigger AS $$
BEGIN
    IF NEW.amount_minor IS DISTINCT FROM OLD.amount_minor OR NEW.currency_code IS DISTINCT FROM OLD.currency_code
       OR NEW.quote_line_id IS DISTINCT FROM OLD.quote_line_id OR NEW.shipment_id IS DISTINCT FROM OLD.shipment_id
       OR NEW.duty_assessment_id IS DISTINCT FROM OLD.duty_assessment_id OR NEW.source IS DISTINCT FROM OLD.source THEN
        RAISE EXCEPTION 'amount, currency, shipment and origin of a charge are immutable';
    END IF;
    IF NEW.status IS DISTINCT FROM OLD.status AND NOT (
           (OLD.status = 'proposed' AND NEW.status IN ('approved','void'))
        OR (OLD.status = 'approved' AND NEW.status IN ('paid','void'))) THEN
        RAISE EXCEPTION 'illegal charge status change % -> %', OLD.status, NEW.status;
    END IF;
    IF NEW.status = 'approved' AND OLD.status <> 'approved' AND NOT EXISTS (SELECT 1 FROM charge_approvals a WHERE a.charge_id = NEW.id) THEN
        RAISE EXCEPTION 'a charge is approved only together with the customer approval record';
    END IF;
    IF NEW.status = 'paid' AND OLD.status <> 'paid' AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.charge_id = NEW.id) THEN
        RAISE EXCEPTION 'a charge is paid only together with its payment record';
    END IF;
    IF NEW.refunded_minor < OLD.refunded_minor OR (NEW.refunded_minor > 0 AND NEW.status <> 'paid') THEN
        RAISE EXCEPTION 'refunds only grow and only apply to paid charges';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION finance_append_only() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION '% is append-only', TG_TABLE_NAME;
END;
$$ LANGUAGE plpgsql;

-- A charge approval is the shipment customer's, for the exact amount of the charge.
CREATE OR REPLACE FUNCTION finance_charge_approval_before_insert() RETURNS trigger AS $$
DECLARE c charges%ROWTYPE; owner bigint;
BEGIN
    SELECT * INTO c FROM charges WHERE id = NEW.charge_id;
    SELECT customer_id INTO owner FROM shipments WHERE id = c.shipment_id;
    IF owner IS DISTINCT FROM NEW.customer_id OR c.amount_minor <> NEW.amount_minor OR c.currency_code <> NEW.currency_code OR c.status <> 'proposed' THEN
        RAISE EXCEPTION 'a charge approval must come from the shipment customer for the exact proposed amount';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- A payment proves: an executed deduction request for exactly this charge, backed by its ledger debit.
CREATE OR REPLACE FUNCTION finance_payment_before_insert() RETURNS trigger AS $$
DECLARE c charges%ROWTYPE; r wallet_deduction_requests%ROWTYPE; l wallet_ledger_entries%ROWTYPE;
BEGIN
    SELECT * INTO c FROM charges WHERE id = NEW.charge_id;
    SELECT * INTO r FROM wallet_deduction_requests WHERE id = NEW.deduction_request_id;
    SELECT * INTO l FROM wallet_ledger_entries WHERE id = NEW.ledger_entry_id;
    IF r.subject_type <> 'charge' OR r.subject_id <> c.id OR r.amount_minor <> c.amount_minor OR r.currency_code <> c.currency_code
       OR NEW.amount_minor <> c.amount_minor OR NEW.currency_code <> c.currency_code OR c.status <> 'approved'
       OR l.kind <> 'deduction' OR l.amount_minor <> c.amount_minor
       OR NOT EXISTS (SELECT 1 FROM wallet_deduction_approvals a WHERE a.id = l.deduction_approval_id AND a.deduction_request_id = r.id AND a.decision = 'approved') THEN
        RAISE EXCEPTION 'a payment must match an approved deduction of exactly this approved charge';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION finance_deposit_guard() RETURNS trigger AS $$
BEGIN
    IF NEW.wallet_account_id IS DISTINCT FROM OLD.wallet_account_id OR NEW.amount_minor IS DISTINCT FROM OLD.amount_minor
       OR NEW.currency_code IS DISTINCT FROM OLD.currency_code OR NEW.created_by IS DISTINCT FROM OLD.created_by THEN
        RAISE EXCEPTION 'the payload of a % is immutable', TG_TABLE_NAME;
    END IF;
    IF OLD.status <> 'pending' THEN
        RAISE EXCEPTION 'a decided % is final', TG_TABLE_NAME;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION finance_refund_guard() RETURNS trigger AS $$
BEGIN
    IF NEW.charge_id IS DISTINCT FROM OLD.charge_id OR NEW.wallet_account_id IS DISTINCT FROM OLD.wallet_account_id
       OR NEW.amount_minor IS DISTINCT FROM OLD.amount_minor OR NEW.currency_code IS DISTINCT FROM OLD.currency_code OR NEW.created_by IS DISTINCT FROM OLD.created_by THEN
        RAISE EXCEPTION 'the payload of a refund request is immutable';
    END IF;
    IF OLD.status <> 'pending' THEN
        RAISE EXCEPTION 'a decided refund request is final';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- Settlements: identity immutable; forward-only; lines move only while the settlement is a draft.
CREATE OR REPLACE FUNCTION finance_settlement_guard() RETURNS trigger AS $$
BEGIN
    IF NEW.organization_id IS DISTINCT FROM OLD.organization_id OR NEW.currency_code IS DISTINCT FROM OLD.currency_code
       OR NEW.created_by IS DISTINCT FROM OLD.created_by OR NEW.period_start IS DISTINCT FROM OLD.period_start OR NEW.period_end IS DISTINCT FROM OLD.period_end THEN
        RAISE EXCEPTION 'organisation, currency, maker and period of a settlement are immutable';
    END IF;
    IF NEW.status IS DISTINCT FROM OLD.status AND NOT (
           (OLD.status = 'draft' AND NEW.status = 'submitted') OR (OLD.status = 'submitted' AND NEW.status IN ('approved','draft'))
        OR (OLD.status = 'approved' AND NEW.status = 'paid')) THEN
        RAISE EXCEPTION 'illegal settlement status change % -> %', OLD.status, NEW.status;
    END IF;
    IF OLD.status IN ('approved','paid') AND NEW.total_minor IS DISTINCT FROM OLD.total_minor THEN
        RAISE EXCEPTION 'the total of an approved settlement is final';
    END IF;
    IF OLD.status = 'paid' THEN
        RAISE EXCEPTION 'a paid settlement is final';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION finance_settlement_line_guard() RETURNS trigger AS $$
DECLARE s settlements%ROWTYPE; t trips%ROWTYPE; sid uuid;
BEGIN
    sid := CASE WHEN TG_OP = 'DELETE' THEN OLD.settlement_id ELSE NEW.settlement_id END;
    SELECT * INTO s FROM settlements WHERE id = sid;
    IF s.status <> 'draft' THEN
        RAISE EXCEPTION 'lines can change only while the settlement is a draft';
    END IF;
    IF TG_OP <> 'DELETE' THEN
        SELECT * INTO t FROM trips WHERE id = NEW.trip_id;
        IF t.organization_id <> s.organization_id OR t.status <> 'delivered' THEN
            RAISE EXCEPTION 'a settlement line must reference a delivered trip of the settling organisation';
        END IF;
    END IF;
    RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
END;
$$ LANGUAGE plpgsql;
SQL);
        DB::statement('CREATE TRIGGER charge_approvals_before_insert BEFORE INSERT ON charge_approvals FOR EACH ROW EXECUTE FUNCTION finance_charge_approval_before_insert()');
        DB::statement('CREATE TRIGGER charge_approvals_append_only BEFORE UPDATE OR DELETE ON charge_approvals FOR EACH ROW EXECUTE FUNCTION finance_append_only()');
        DB::statement('CREATE TRIGGER payments_before_insert BEFORE INSERT ON payments FOR EACH ROW EXECUTE FUNCTION finance_payment_before_insert()');
        DB::statement('CREATE TRIGGER payments_append_only BEFORE UPDATE OR DELETE ON payments FOR EACH ROW EXECUTE FUNCTION finance_append_only()');
        DB::statement('CREATE TRIGGER wallet_deposits_guard BEFORE UPDATE ON wallet_deposits FOR EACH ROW EXECUTE FUNCTION finance_deposit_guard()');
        DB::statement('CREATE TRIGGER wallet_deposits_no_delete BEFORE DELETE ON wallet_deposits FOR EACH ROW EXECUTE FUNCTION finance_append_only()');
        DB::statement('CREATE TRIGGER refund_requests_guard BEFORE UPDATE ON refund_requests FOR EACH ROW EXECUTE FUNCTION finance_refund_guard()');
        DB::statement('CREATE TRIGGER refund_requests_no_delete BEFORE DELETE ON refund_requests FOR EACH ROW EXECUTE FUNCTION finance_append_only()');
        DB::statement('CREATE TRIGGER settlements_guard BEFORE UPDATE ON settlements FOR EACH ROW EXECUTE FUNCTION finance_settlement_guard()');
        DB::statement('CREATE TRIGGER settlements_no_delete BEFORE DELETE ON settlements FOR EACH ROW EXECUTE FUNCTION finance_append_only()');
        DB::statement('CREATE TRIGGER settlement_lines_guard BEFORE INSERT OR UPDATE OR DELETE ON settlement_lines FOR EACH ROW EXECUTE FUNCTION finance_settlement_line_guard()');

        $platform = TenantRls::PLATFORM;
        $me = TenantRls::CURRENT_USER;
        $org = TenantRls::CURRENT_ORG;
        $visible = 'EXISTS (SELECT 1 FROM shipments s WHERE s.id = charges.shipment_id)';
        $customer = 'EXISTS (SELECT 1 FROM shipments s WHERE s.id = charges.shipment_id AND (s.customer_id = '.$me.' OR s.organization_id = '.$org.'))';
        $office = 'EXISTS (SELECT 1 FROM clearance_cases c WHERE c.shipment_id = charges.shipment_id AND c.organization_id = '.$org.')';
        TenantRls::custom('charges', [
            'charges_select' => ['SELECT', $visible, null],
            'charges_insert_owner' => ['INSERT', null, '('.$platform.' OR '.$customer.')'],
            'charges_update_owner' => ['UPDATE', '('.$platform.' OR '.$customer.')', '('.$platform.' OR '.$customer.')'],
            // the assigned customs office records ITS duties charge and may void it again; it can never approve or pay
            'charges_insert_office' => ['INSERT', null, "(source = 'customs_duties' AND status = 'proposed' AND ".$office.')'],
            'charges_update_office' => ['UPDATE', "(source = 'customs_duties' AND ".$office.')', "(source = 'customs_duties' AND status IN ('proposed','void') AND ".$office.')'],
        ]);
        $chargeVisible = 'EXISTS (SELECT 1 FROM charges c WHERE c.id = %s)';
        TenantRls::custom('charge_approvals', [
            'ca_select' => ['SELECT', sprintf($chargeVisible, 'charge_approvals.charge_id'), null],
            'ca_insert' => ['INSERT', null, 'customer_id = '.$me], // only the customer, never staff
        ]);
        TenantRls::custom('payments', [
            'pay_select' => ['SELECT', sprintf($chargeVisible, 'payments.charge_id'), null],
            'pay_insert' => ['INSERT', null, 'EXISTS (SELECT 1 FROM wallet_deduction_requests r WHERE r.id = deduction_request_id AND r.customer_id = '.$me.')'],
        ]);
        $acct = 'EXISTS (SELECT 1 FROM wallet_accounts a WHERE a.id = %s)';
        foreach (['wallet_deposits', 'refund_requests'] as $t) {
            TenantRls::custom($t, [
                $t.'_select' => ['SELECT', '('.$platform.' OR '.sprintf($acct, $t.'.wallet_account_id').')', null],
                $t.'_write' => ['ALL', $platform, $platform],
            ]);
        }
        TenantRls::custom('settlements', [
            'settlements_select' => ['SELECT', '('.$platform.' OR ('.TenantRls::orgExpr('organization_id').' AND status <> \'draft\'))', null],
            'settlements_write' => ['ALL', $platform, $platform],
        ]);
        TenantRls::custom('settlement_lines', [
            'sl_select' => ['SELECT', 'EXISTS (SELECT 1 FROM settlements s WHERE s.id = settlement_lines.settlement_id)', null],
            'sl_write' => ['ALL', $platform, $platform],
        ]);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (['settlement_lines', 'settlements', 'refund_requests', 'wallet_deposits', 'payments', 'charge_approvals'] as $t) {
                TenantRls::disable($t);
            }
            TenantRls::custom('charges', ['charges_all' => ['ALL', 'EXISTS (SELECT 1 FROM shipments s WHERE s.id = charges.shipment_id)', 'EXISTS (SELECT 1 FROM shipments s WHERE s.id = charges.shipment_id)']]);
        }
        Schema::dropIfExists('settlement_lines');
        Schema::dropIfExists('settlements');
        Schema::dropIfExists('refund_requests');
        Schema::dropIfExists('wallet_deposits');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('charge_approvals');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE charges DROP CONSTRAINT IF EXISTS ch_source_check, DROP CONSTRAINT IF EXISTS ch_refund_check, DROP CONSTRAINT IF EXISTS ch_duty_fk');
        }
        Schema::table('charges', function (Blueprint $table): void {
            $table->dropColumn(['source', 'duty_assessment_id', 'refunded_minor', 'approved_at', 'paid_at']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION shipments_guard_charge() RETURNS trigger AS $$
BEGIN
    IF NEW.amount_minor IS DISTINCT FROM OLD.amount_minor OR NEW.currency_code IS DISTINCT FROM OLD.currency_code
       OR NEW.quote_line_id IS DISTINCT FROM OLD.quote_line_id OR NEW.shipment_id IS DISTINCT FROM OLD.shipment_id THEN
        RAISE EXCEPTION 'amount, currency, shipment and quote line of a charge are immutable';
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            foreach (['payments_before_insert' => 'payments', 'wallet_deposits_guard' => 'wallet_deposits'] as $trg => $t) {
                // tables are already dropped, their triggers with them
            }
            foreach (['finance_append_only', 'finance_charge_approval_before_insert', 'finance_payment_before_insert', 'finance_deposit_guard', 'finance_refund_guard', 'finance_settlement_guard', 'finance_settlement_line_guard'] as $f) {
                DB::statement("DROP FUNCTION IF EXISTS {$f}()");
            }
        }
    }
};
