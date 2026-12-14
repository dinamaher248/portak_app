<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Services;

use App\Modules\Auth\Services\TokenContextReconciler;
use App\Modules\Organizations\Models\Organization;
use App\Modules\Roles\Support\AuthzException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Facades\DB;

final class OrganizationService
{
    /** from => allowed targets. closed is terminal. */
    private const TRANSITIONS = [
        'pending' => ['active', 'closed'],
        'active' => ['suspended', 'closed'],
        'suspended' => ['active', 'closed'],
        'closed' => [],
    ];

    public function __construct(
        private readonly TokenContextReconciler $tokens,
        private readonly AuditRecorder $audit,
    ) {
    }

    /** @param array{type: string, name: string, legal_name?: ?string, country_code?: ?string, is_platform_operated?: bool} $data */
    public function create(array $data, int $actorId): Organization
    {
        $organization = Organization::query()->create([
            'type' => $data['type'],
            'name' => $data['name'],
            'legal_name' => $data['legal_name'] ?? null,
            'country_code' => isset($data['country_code']) ? strtoupper($data['country_code']) : null,
            'status' => 'pending',
            'is_platform_operated' => (bool) ($data['is_platform_operated'] ?? false),
        ]);

        $this->audit->record('organization.created', ['actor_user_id' => $actorId, 'organization_id' => $organization->getKey()]);

        return $organization;
    }

    /** @param array{name?: string, legal_name?: ?string, country_code?: ?string} $data */
    public function update(Organization $organization, array $data, int $actorId): Organization
    {
        // Type, status and the platform-operated flag are never changed through a plain update.
        $organization->fill(array_intersect_key($data, array_flip(['name', 'legal_name', 'country_code'])));
        if ($organization->country_code !== null) {
            $organization->country_code = strtoupper($organization->country_code);
        }
        $organization->save();

        $this->audit->record('organization.updated', ['actor_user_id' => $actorId, 'organization_id' => $organization->getKey()]);

        return $organization;
    }

    public function transition(Organization $organization, string $to, int $actorId): Organization
    {
        return DB::transaction(function () use ($organization, $to, $actorId): Organization {
            $locked = Organization::query()->whereKey($organization->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($to, self::TRANSITIONS[$locked->status] ?? [], true)) {
                throw new AuthzException('invalid_status_transition', 409);
            }

            $from = $locked->status;
            $locked->status = $to;
            $locked->save();

            // Authority of everyone acting inside it changed: tidy their tokens in the same transaction.
            $this->tokens->reconcileOrganization($locked->getKey());

            $this->audit->record('organization.status_changed', ['actor_user_id' => $actorId, 'organization_id' => $locked->getKey(), 'from' => $from, 'to' => $to]);

            return $locked;
        });
    }
}
