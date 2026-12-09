<?php

declare(strict_types=1);

namespace App\Modules\Users\Console;

use App\Models\User;
use App\Modules\Auth\Support\Phone;
use App\Modules\Organizations\Models\OrganizationMembership;
use App\Modules\Organizations\Services\MembershipService;
use App\Modules\Roles\Models\Role;
use App\Modules\Roles\Services\RoleCatalogSynchronizer;
use App\Modules\Roles\Support\AuthzException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Console-only way to create the FIRST super_admin (there is deliberately no HTTP endpoint for it).
 * It handles no secrets: login is phone + OTP; the person signs in normally afterwards.
 */
final class BootstrapSuperAdminCommand extends Command
{
    protected $signature = 'portak:bootstrap-super-admin {phone : E.164, e.g. +249911111111} {--name= : Display name} {--allow-additional : Allow when a super_admin already exists}';

    protected $description = 'Create the first super_admin account/membership (console only).';

    public function handle(RoleCatalogSynchronizer $catalog, MembershipService $memberships, AuditRecorder $audit): int
    {
        $phone = (string) $this->argument('phone');

        if (preg_match(Phone::PATTERN, $phone) !== 1) {
            $this->error('The phone number must be in E.164 format, e.g. +249911111111.');

            return self::FAILURE;
        }

        $catalog->sync();
        $role = Role::query()->where('key', 'super_admin')->firstOrFail();

        $exit = DB::transaction(function () use ($role, $phone, $memberships, $audit): int {
            $existing = OrganizationMembership::query()->where('role_id', $role->getKey())->where('status', 'active')->orderBy('id')->lockForUpdate()->pluck('id')->count();

            if ($existing > 0 && ! $this->option('allow-additional')) {
                $this->error('An active super_admin already exists. Use --allow-additional to add another.');

                return self::FAILURE;
            }

            $user = User::query()->where('phone', $phone)->first()
                ?? User::query()->create(['phone' => $phone, 'name' => (string) ($this->option('name') ?: 'Super Admin'), 'locale' => config('app.locale')])->refresh();

            if ($user->status !== 'active') {
                $this->error('That account is not active.');

                return self::FAILURE;
            }

            try {
                $memberships->grant($user, 'super_admin', null, null);
            } catch (AuthzException $e) {
                if ($e->errorCode === 'membership_exists') {
                    $this->info('That user already is a super_admin.');

                    return self::SUCCESS;
                }
                throw $e;
            }

            $audit->record('bootstrap.super_admin', ['subject_user_id' => $user->getKey(), 'role' => 'super_admin']);
            $this->info('super_admin membership created for '.Phone::mask($phone).'. Sign in with phone + OTP.');

            return self::SUCCESS;
        });

        return $exit;
    }
}
