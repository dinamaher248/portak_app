<?php

use App\Support\Database\TenantRls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Step 06 (D6-06..D6-14): fee rules and customer quotations.
|
| Money is always an integer in the currency's MINOR unit (bigint) next to its ISO code: no float ever touches a price.
| A quote is versioned per request (a new version supersedes the open one). Once ISSUED its lines, total and currency
| never change (trigger + service); the customer's decision is an append-only row, exactly one per quote.
|
| RLS: quotes/decisions follow the request's owner (user or acting organisation) + live platform staff. Drafts are
| internal: the API never returns a draft to a customer (D6-09). fee_rules is platform configuration (no tenant column).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->char('country_code', 2);
            $table->char('currency_code', 3);
            $table->string('kind', 10)->default('fixed');
            $table->unsignedBigInteger('amount_minor');
            $table->json('label');
            $table->string('status', 10)->default('active'); // active | inactive
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->index(['service_id', 'country_code', 'currency_code', 'status']);
            $table->foreign('country_code')->references('code')->on('countries')->restrictOnDelete();
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
        });

        Schema::create('customer_quotes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->foreignUuid('request_id')->constrained('shipment_requests')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 12)->default('draft');
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('total_minor')->default(0);
            $table->unsignedBigInteger('created_by')->nullable(); // null = built by the system on submission
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->timestampTz('issued_at')->nullable();
            $table->timestampTz('valid_until')->nullable();
            $table->timestamps();

            $table->unique(['request_id', 'version']);
            $table->index(['customer_id', 'status', 'created_at']);
            $table->index(['status', 'valid_until']);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
        });
        // At most one OPEN quote (draft or issued) per request.
        DB::statement("CREATE UNIQUE INDEX customer_quotes_one_open ON customer_quotes (request_id) WHERE status IN ('draft','issued')");

        Schema::create('customer_quote_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('quote_id')->constrained('customer_quotes')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->foreignId('fee_rule_id')->nullable()->constrained('fee_rules')->restrictOnDelete();
            $table->string('source', 12); // fee_rule | manual
            $table->json('description');  // {"en": "...", "ar": "..."}
            $table->unsignedBigInteger('amount_minor');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['quote_id', 'position']);
        });

        Schema::create('customer_quote_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('quote_id')->unique()->constrained('customer_quotes')->restrictOnDelete();
            $table->string('decision', 10); // accepted | rejected
            $table->unsignedBigInteger('decided_by');
            $table->string('reason', 500)->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE fee_rules ADD CONSTRAINT fr_kind_check CHECK (kind IN ('fixed'))");
            DB::statement("ALTER TABLE fee_rules ADD CONSTRAINT fr_status_check CHECK (status IN ('active','inactive'))");
            DB::statement('ALTER TABLE fee_rules ADD CONSTRAINT fr_amount_check CHECK (amount_minor <= 1000000000000)');
            DB::statement('ALTER TABLE fee_rules ADD CONSTRAINT fr_period_check CHECK (valid_to IS NULL OR valid_from IS NULL OR valid_to >= valid_from)');
            DB::statement("ALTER TABLE customer_quotes ADD CONSTRAINT cq_status_check CHECK (status IN ('draft','issued','accepted','rejected','expired','superseded','withdrawn'))");
            DB::statement('ALTER TABLE customer_quotes ADD CONSTRAINT cq_total_check CHECK (total_minor <= 1000000000000)');
            DB::statement("ALTER TABLE customer_quotes ADD CONSTRAINT cq_issued_check CHECK (status IN ('draft','withdrawn') OR (issued_at IS NOT NULL AND valid_until IS NOT NULL))");
            DB::statement("ALTER TABLE customer_quote_lines ADD CONSTRAINT cql_source_check CHECK (source IN ('fee_rule','manual'))");
            DB::statement('ALTER TABLE customer_quote_lines ADD CONSTRAINT cql_amount_check CHECK (amount_minor <= 1000000000000)');
            DB::statement("ALTER TABLE customer_quote_decisions ADD CONSTRAINT cqd_decision_check CHECK (decision IN ('accepted','rejected'))");

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION quotes_guard_quote() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        IF OLD.status <> 'draft' THEN
            RAISE EXCEPTION 'only a draft quote can be deleted';
        END IF;
        RETURN OLD;
    END IF;
    IF NEW.request_id IS DISTINCT FROM OLD.request_id OR NEW.customer_id IS DISTINCT FROM OLD.customer_id
       OR NEW.version IS DISTINCT FROM OLD.version OR NEW.reference IS DISTINCT FROM OLD.reference THEN
        RAISE EXCEPTION 'request, owner, version and reference of a quote are immutable';
    END IF;
    IF OLD.status <> 'draft' AND (NEW.total_minor IS DISTINCT FROM OLD.total_minor OR NEW.currency_code IS DISTINCT FROM OLD.currency_code
       OR NEW.issued_at IS DISTINCT FROM OLD.issued_at OR NEW.valid_until IS DISTINCT FROM OLD.valid_until) THEN
        RAISE EXCEPTION 'an issued quote cannot change its amount, currency or validity';
    END IF;
    IF NEW.status IS DISTINCT FROM OLD.status AND NOT (
        (OLD.status = 'draft' AND NEW.status IN ('issued','withdrawn'))
        OR (OLD.status = 'issued' AND NEW.status IN ('accepted','rejected','expired','superseded','withdrawn'))
    ) THEN
        RAISE EXCEPTION 'illegal quote status change % -> %', OLD.status, NEW.status;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS customer_quotes_guard ON customer_quotes');
            DB::statement('CREATE TRIGGER customer_quotes_guard BEFORE UPDATE OR DELETE ON customer_quotes FOR EACH ROW EXECUTE FUNCTION quotes_guard_quote()');

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION quotes_guard_lines() RETURNS trigger AS $$
DECLARE
    q_status text;
    q_id uuid;
BEGIN
    q_id := CASE WHEN TG_OP = 'DELETE' THEN OLD.quote_id ELSE NEW.quote_id END;
    SELECT status INTO q_status FROM customer_quotes WHERE id = q_id;
    IF q_status IS NOT NULL AND q_status <> 'draft' THEN
        RAISE EXCEPTION 'the lines of a quote that is not a draft are immutable';
    END IF;
    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS customer_quote_lines_guard ON customer_quote_lines');
            DB::statement('CREATE TRIGGER customer_quote_lines_guard BEFORE INSERT OR UPDATE OR DELETE ON customer_quote_lines FOR EACH ROW EXECUTE FUNCTION quotes_guard_lines()');

            DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION quotes_decisions_append_only() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'quote decisions are append-only';
END;
$$ LANGUAGE plpgsql;
SQL);
            DB::statement('DROP TRIGGER IF EXISTS customer_quote_decisions_append_only ON customer_quote_decisions');
            DB::statement('CREATE TRIGGER customer_quote_decisions_append_only BEFORE UPDATE OR DELETE ON customer_quote_decisions FOR EACH ROW EXECUTE FUNCTION quotes_decisions_append_only()');

            TenantRls::organizationOrUserOwned('customer_quotes', 'organization_id', 'customer_id');

            $visible = 'EXISTS (SELECT 1 FROM customer_quotes q WHERE q.id = %s)';
            TenantRls::custom('customer_quote_lines', [
                'quote_lines_all' => ['ALL', sprintf($visible, 'customer_quote_lines.quote_id'), sprintf($visible, 'customer_quote_lines.quote_id')],
            ]);
            TenantRls::custom('customer_quote_decisions', [
                'quote_decisions_select' => ['SELECT', sprintf($visible, 'customer_quote_decisions.quote_id'), null],
                'quote_decisions_insert' => ['INSERT', null, sprintf($visible, 'customer_quote_decisions.quote_id')],
            ]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            foreach (['customer_quote_decisions', 'customer_quote_lines', 'customer_quotes'] as $t) {
                TenantRls::disable($t);
            }
            DB::statement('DROP TRIGGER IF EXISTS customer_quote_decisions_append_only ON customer_quote_decisions');
            DB::statement('DROP FUNCTION IF EXISTS quotes_decisions_append_only()');
            DB::statement('DROP TRIGGER IF EXISTS customer_quote_lines_guard ON customer_quote_lines');
            DB::statement('DROP FUNCTION IF EXISTS quotes_guard_lines()');
            DB::statement('DROP TRIGGER IF EXISTS customer_quotes_guard ON customer_quotes');
            DB::statement('DROP FUNCTION IF EXISTS quotes_guard_quote()');
        }

        Schema::dropIfExists('customer_quote_decisions');
        Schema::dropIfExists('customer_quote_lines');
        DB::statement('DROP INDEX IF EXISTS customer_quotes_one_open');
        Schema::dropIfExists('customer_quotes');
        Schema::dropIfExists('fee_rules');
    }
};
