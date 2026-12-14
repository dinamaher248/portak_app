<?php

declare(strict_types=1);

namespace App\Modules\Users\Console;

use App\Models\User;
use App\Modules\Auth\Support\LoginIdentifier;
use App\Modules\Auth\Support\Phone;
use App\Modules\Organizations\Models\OrganizationMembership;
use App\Modules\Organizations\Services\MembershipService;
use App\Modules\Roles\Models\Role;
use App\Modules\Roles\Services\RoleCatalogSynchronizer;
use App\Modules\Roles\Support\AuthzException;
use App\Support\Audit\AuditRecorder;
use App\Support\Console\UsesSystemConnection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Console-only way to create the FIRST super_admin (there is deliberately no HTTP endpoint for it).
 * It handles no secrets: login is phone + OTP; the person signs in normally afterwards.
 */
final class BootstrapSuperAdminCommand extends Command
{
    use UsesSystemConnection;

    protected $signature = 'portak:bootstrap-super-admin {phone : E.164, e.g. +249911111111} {--name= : Display name} {--email= : Optional email, an alternative OTP login identifier} {--allow-additional : Allow when a super_admin already exists}';

    protected $description = 'Create the first super_admin account/membership (console only).';

    public function handle(RoleCatalogSynchronizer $catalog, MembershipService $memberships, AuditRecorder $audit): int
    {
        $this->useSystemConnection();

        $phone = (string) $this->argument('phone');

        if (preg_match(Phone::PATTERN, $phone) !== 1) {
            $this->error('The phone number must be in E.164 format, e.g. +249911111111.');

            return self::FAILURE;
        }

        $email = $this->option('email') ? LoginIdentifier::normaliseEmail((string) $this->option('email')) : null;
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('The email address is not valid.');

            return self::FAILURE;
        }

        $catalog->sync();
        $role = Role::query()->where('key', 'super_admin')->firstOrFail();

        $exit = DB::transaction(function () use ($role, $phone, $email, $memberships, $audit): int {
            $existing = OrganizationMembership::query()->where('role_id', $role->getKey())->where('status', 'active')->orderBy('id')->lockForUpdate()->pluck('id')->count();

            if ($existing > 0 && ! $this->option('allow-additional')) {
                $this->error('An active super_admin already exists. Use --allow-additional to add another.');

                return self::FAILURE;
            }

            if ($email !== null && User::query()->whereRaw('lower(email) = ?', [$email])->where(fn ($q) => $q->whereNull('phone')->orWhere('phone', '<>', $phone))->exists()) {
                $this->error('That email address belongs to another account.');

                return self::FAILURE;
            }

            $user = User::query()->where('phone', $phone)->first()
                ?? User::query()->create(['phone' => $phone, 'email' => $email, 'name' => (string) ($this->option('name') ?: 'Super Admin'), 'locale' => config('app.locale')])->refresh();

            if ($email !== null && $user->email === null) {
                $user->forceFill(['email' => $email])->save();
            } elseif ($email !== null && mb_strtolower((string) $user->email) !== $email) {
                $this->error('That account already has a different email.');

                return self::FAILURE;
            }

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
            $this->info('super_admin membership created for '.Phone::mask($phone).'. Sign in with phone + OTP (or email + OTP if an email was set).');

            return self::SUCCESS;
        });

        return $exit;
    }
}
