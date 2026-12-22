<?php

declare(strict_types=1);

namespace App\Modules\Users\Console;

use App\Models\User;
use App\Modules\Finance\Services\DepositService;
use App\Modules\Forms\Services\FormAuthoringService;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Organizations\Services\MembershipService;
use App\Modules\Quotes\Services\FeeRuleService;
use App\Modules\Roles\Services\RoleCatalogSynchronizer;
use App\Modules\Roles\Support\AuthzException;
use App\Modules\Services\Services\ServiceCatalogue;
use App\Support\Console\UsesSystemConnection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * LOCAL/TESTING ONLY (Step 10): fixed demo accounts so a mobile developer can sign in to every app against a local backend.
 * Refuses to run in any other environment. Idempotent. Creates nothing a real tenant owns: it only adds clearly named
 * "Demo ..." organisations and users with +2499990000NN numbers. The sign-in code is the manual-test OTP of
 * docs/15-flutter-api-handoff.md (PORTAK_OTP_TEST_PHONES + PORTAK_OTP_TEST_CODE), which OtpCodeGenerator honours only in local/testing.
 */
final class SeedLocalDemoCommand extends Command
{
    use UsesSystemConnection;

    /** phone => [name, role, organisation key|null]. Order matters: the staff come first (they act as makers/checkers below). */
    public const ACCOUNTS = [
        '+249999000001' => ['Demo Super Admin', 'super_admin', null],
        '+249999000002' => ['Demo Admin', 'admin', null],
        '+249999000003' => ['Demo Finance', 'finance', null],
        '+249999000004' => ['Demo Operations', 'operations', null],
        '+249999000011' => ['Demo Customer', 'customer', null],
        '+249999000012' => ['Demo Customer Two', 'customer', null],
        '+249999000021' => ['Demo Transport Owner', 'transport_owner', 'transport'],
        '+249999000022' => ['Demo Driver', 'driver', 'transport'],
        '+249999000031' => ['Demo Customs Broker', 'customs_broker', 'office'],
        '+249999000041' => ['Demo China Partner', 'china_partner_admin', 'partner'],
    ];

    private const ORGANISATIONS = [
        'transport' => ['transport_company', 'Demo Transport Co'],
        'office' => ['customs_office', 'Demo Customs Office'],
        'partner' => ['china_partner', 'Demo China Partner Co'],
    ];

    protected $signature = 'portak:local:seed-demo {--code=123456 : The fixed 6-digit sign-in code to document} {--no-catalogue : Skip publishing forms / activating services / fee rules}';

    protected $description = 'LOCAL/TESTING ONLY: create demo accounts, a live service catalogue, fee rules and a funded customer wallet for mobile development.';

    public function handle(RoleCatalogSynchronizer $catalog, MembershipService $memberships): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Refused: this command runs only when APP_ENV is local or testing.');

            return self::FAILURE;
        }

        $this->useSystemConnection();
        $catalog->sync();

        $orgs = [];
        foreach (self::ORGANISATIONS as $key => [$type, $name]) {
            $orgs[$key] = Organization::query()->firstOrCreate(['type' => $type, 'name' => $name], ['status' => 'active']);
        }

        $users = [];
        foreach (self::ACCOUNTS as $phone => [$name, $role, $orgKey]) {
            $user = User::query()->where('phone', $phone)->first() ?? User::query()->create(['phone' => $phone, 'name' => $name, 'locale' => 'ar'])->refresh();
            try {
                $memberships->grant($user, $role, $orgKey === null ? null : $orgs[$orgKey]);
            } catch (AuthzException $e) {
                if ($e->errorCode !== 'membership_exists') {
                    throw $e;
                }
            }
            $users[$phone] = $user;
        }

        if (! $this->option('no-catalogue')) {
            $this->liveCatalogue($users['+249999000002']->id);
            $this->fundWallet($users['+249999000003']->id, $users['+249999000002']->id, $users['+249999000011']->id);
        }

        $this->table(['Phone', 'Name', 'Role', 'Sign in to audience'], array_map(
            fn (string $phone, array $a): array => [$phone, $a[0], $a[1], self::audienceOf($a[1])],
            array_keys(self::ACCOUNTS),
            array_values(self::ACCOUNTS),
        ));
        $this->line('Set in .env (local only): PORTAK_OTP_TEST_PHONES='.implode(',', array_keys(self::ACCOUNTS)).'  PORTAK_OTP_TEST_CODE='.$this->option('code').'  PORTAK_STAFF_SECOND_FACTOR=disabled');

        return self::SUCCESS;
    }

    public static function audienceOf(string $role): string
    {
        foreach ((array) config('portak_authorization.audience_roles', []) as $audience => $roles) {
            if (in_array($role, $roles, true)) {
                return $audience;
            }
        }

        return '?';
    }

    private function liveCatalogue(int $actor): void
    {
        $forms = app(FormAuthoringService::class);
        $catalogue = app(ServiceCatalogue::class);
        foreach (['import_already_purchased', 'sea_freight', 'customs_clearance', 'inland_transport', 'shipment_insurance'] as $key) {
            $serviceId = (int) DB::table('services')->where('key', $key)->where('country_code', 'SD')->value('id');
            if ($serviceId === 0 || DB::table('services')->where('id', $serviceId)->value('status') === 'active') {
                continue;
            }
            $definition = (int) DB::table('service_form_bindings')->where('service_id', $serviceId)->value('form_definition_id');
            $version = (int) DB::table('form_versions')->where('form_definition_id', $definition)->where('status', 'draft')->value('id');
            if ($version > 0) {
                $forms->publish($version, $actor);
            }
            $catalogue->setStatus($serviceId, 'active', $actor);
        }

        $rules = app(FeeRuleService::class);
        foreach (['sea_freight' => 150000, 'customs_clearance' => 40000, 'inland_transport' => 60000, 'shipment_insurance' => 15000] as $service => $amount) {
            $exists = DB::table('fee_rules')->where('service_id', DB::table('services')->where('key', $service)->where('country_code', 'SD')->value('id'))->exists();
            if (! $exists) {
                $rules->create(['service' => $service, 'country' => 'SD', 'currency' => 'SDG', 'amount_minor' => $amount, 'label' => ['en' => "Demo fee {$service}", 'ar' => "رسوم تجريبية {$service}"], 'valid_from' => null, 'valid_to' => null], $actor);
            }
        }
    }

    /** One approved deposit (maker finance, checker admin: maker-checker holds), only while the demo wallet is empty. */
    private function fundWallet(int $maker, int $checker, int $customer): void
    {
        if (DB::table('wallet_accounts')->where('owner_user_id', $customer)->exists()) {
            return;
        }
        $deposits = app(DepositService::class);
        $row = $deposits->create($maker, $customer, 'SDG', 5_000_000, 'cash', 'demo-seed-'.$customer, 'Local demo funding');
        $deposits->approve($checker, (string) $row['id']);
    }
}
