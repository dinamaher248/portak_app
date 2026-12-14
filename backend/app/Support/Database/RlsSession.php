<?php

declare(strict_types=1);

namespace App\Support\Database;

use App\Modules\Auth\Enums\Audience;
use App\Modules\Roles\Authorization\ActingContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Carries the LIVE authority of the current request into PostgreSQL so row-level security can enforce it.
 *
 *  - One transaction per authenticated request; every value is set with set_config(name, value, true), i.e. it is
 *    transaction-local and disappears at COMMIT/ROLLBACK. A session-level setting would leak into the next request
 *    on a reused connection (verified on PostgreSQL 16).
 *  - Values come only from the authenticated user and the ActingContext built from database rows. Nothing here ever
 *    reads a header, query string or body.
 *  - Fail closed: until a value is set, policies see NULL/'' and return no rows.
 *
 * GUCs: app.current_user (the authenticated user), app.current_org (acting organisation or ''), app.audience,
 * app.platform_access ('on' only for a live platform-scope membership on the staff_dashboard audience),
 * app.subject_user (a user whose OWN authority is being evaluated: login, eligibility, token reconciliation).
 *
 * No-op on non-PostgreSQL drivers (SQLite test runs), where RLS does not exist.
 */
final class RlsSession
{
    private ?int $actor = null;

    private ?int $baseLevel = null;

    public function enabled(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }

    public function isOpen(): bool
    {
        return $this->baseLevel !== null;
    }

    public function actorId(): ?int
    {
        return $this->actor;
    }

    /** Opens the request transaction for an authenticated user. Always overwrites every setting. */
    public function open(int $userId): void
    {
        if (! $this->enabled()) {
            return;
        }

        if ($this->isOpen()) {
            throw new LogicException('An RLS request session is already open.');
        }

        DB::beginTransaction();
        $this->baseLevel = DB::transactionLevel();
        $this->actor = $userId;

        $this->set([
            'app.current_user' => (string) $userId,
            'app.current_org' => '',
            'app.audience' => '',
            'app.platform_access' => 'off',
            'app.subject_user' => '',
        ]);
    }

    /** Called by ResolveActingOrganization with the live, already validated context. */
    public function applyContext(ActingContext $context): void
    {
        if (! $this->isOpen()) {
            return;
        }

        $platform = self::hasPlatformAccess($context);

        $this->set([
            'app.current_org' => $context->organization === null ? '' : (string) $context->organization->getKey(),
            'app.audience' => $context->audience->value,
            'app.platform_access' => $platform ? 'on' : 'off',
        ]);
    }

    /** Live platform authority: a platform-scope membership on the staff_dashboard audience. */
    public static function hasPlatformAccess(ActingContext $context): bool
    {
        return $context->audience === Audience::StaffDashboard
            && $context->memberships->contains(fn ($m): bool => $m->scope === 'platform');
    }

    /**
     * Runs $callback in its own transaction with an explicit context. ONLY for the few endpoints that are authorised by a
     * server-signed capability instead of a bearer token (signed file downloads): the values come from a URL whose
     * signature the server just verified, never from unsigned input. Skipped on non-PostgreSQL drivers.
     */
    public function withContext(int $userId, ?int $organizationId, bool $platform, callable $callback): mixed
    {
        if (! $this->enabled() || $this->isOpen()) {
            return $callback();
        }

        $outermost = DB::transactionLevel() === 0;

        return DB::transaction(function () use ($userId, $organizationId, $platform, $callback, $outermost): mixed {
            $this->set([
                'app.current_user' => (string) $userId,
                'app.current_org' => $organizationId === null ? '' : (string) $organizationId,
                'app.audience' => '',
                'app.platform_access' => $platform ? 'on' : 'off',
                'app.subject_user' => '',
            ]);

            try {
                return $callback();
            } finally {
                // Inside an outer transaction (tests, nested use) COMMIT does not clear the settings: clear them here.
                if (! $outermost) {
                    $this->set(['app.current_user' => '', 'app.current_org' => '', 'app.audience' => '', 'app.platform_access' => 'off', 'app.subject_user' => '']);
                }
            }
        });
    }

    /**
     * Runs $callback with app.subject_user = $userId so the user's OWN membership rows are readable, then restores the
     * previous value. Skipped when the subject is the authenticated user (already readable). Outside a request
     * transaction (login, console) it opens its own, so the setting can never outlive the call.
     */
    public function withSubject(int $userId, callable $callback): mixed
    {
        if (! $this->enabled() || ($this->isOpen() && $userId === $this->actor)) {
            return $callback();
        }

        $outermost = DB::transactionLevel() === 0;

        return DB::transaction(function () use ($userId, $callback, $outermost): mixed {
            $this->set(['app.subject_user' => (string) $userId]);
            $result = $callback();

            if (! $outermost) {
                $this->set(['app.subject_user' => '']);
            }

            return $result;
        });
    }

    /** Commits or rolls back the request transaction. Rolls back whenever the transaction stack is unbalanced. */
    public function close(bool $commit): void
    {
        if (! $this->isOpen()) {
            return;
        }

        $base = (int) $this->baseLevel;
        $this->baseLevel = null;
        $this->actor = null;

        if ($commit && DB::transactionLevel() !== $base) {
            Log::error('RLS session: unbalanced transaction stack, rolling back');
            $commit = false;
        }

        if ($commit) {
            DB::commit();
        } else {
            DB::rollBack($base - 1);
        }
    }

    /** terminate() safety net: never leave a request transaction (or actor) behind in a long-lived worker. */
    public function discard(): void
    {
        if ($this->isOpen()) {
            $this->close(false);
        }
    }

    /** @param array<string, string> $values */
    private function set(array $values): void
    {
        $select = [];
        $bindings = [];

        foreach ($values as $name => $value) {
            $select[] = 'set_config(?, ?, true)';
            array_push($bindings, $name, $value);
        }

        DB::select('select '.implode(', ', $select), $bindings);
    }
}
