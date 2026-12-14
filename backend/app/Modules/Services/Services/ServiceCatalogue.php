<?php

declare(strict_types=1);

namespace App\Modules\Services\Services;

use App\Support\Api\ApiDomainException;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The service catalogue (D5-03, D5-14, D5-15): request types (the three import paths) and fulfilment services, per
 * country. A service reaches customers only when it is ACTIVE and its bound form has a published version; nothing is
 * seeded active (O28). Changes are staff-only and audited as critical events.
 */
final class ServiceCatalogue
{
    public const PATHS = ['new_importer', 'already_shipped', 'already_purchased'];

    public const MODES = ['selectable', 'default_included', 'derived', 'not_available'];

    /** The request-type service key of each entry path (PROPOSED keys, doc 02). */
    public const REQUEST_TYPE_KEYS = [
        'new_importer' => 'import_new_importer',
        'already_shipped' => 'import_already_shipped',
        'already_purchased' => 'import_already_purchased',
    ];

    public function __construct(private readonly AuditRecorder $audit)
    {
    }

    // ------------------------------------------------------------------ customer reads

    /** @return list<array<string, mixed>> active fulfilment services that have a published form */
    public function customerServices(string $country, ?string $path): array
    {
        $rows = $this->visibleQuery($country, 'fulfilment_service')->get();
        $modes = $path === null ? collect() : DB::table('service_entry_paths')->where('entry_path', $path)->pluck('mode', 'service_id');

        return $rows->filter(fn ($r) => $path === null || in_array($modes[$r->id] ?? 'not_available', ['selectable', 'default_included'], true))
            ->map(fn ($r): array => $this->present($r) + ($path === null ? [] : ['mode' => $modes[$r->id]]))->values()->all();
    }

    /** @return list<array<string, mixed>> the three paths with their request-type form and the services each offers */
    public function importPaths(string $country): array
    {
        $requestTypes = $this->visibleQuery($country, 'request_type')->get()->keyBy('key');
        $services = $this->visibleQuery($country, 'fulfilment_service')->get();
        $modes = DB::table('service_entry_paths')->get()->groupBy('entry_path');

        $out = [];
        foreach (self::PATHS as $path) {
            $rt = $requestTypes->get(self::REQUEST_TYPE_KEYS[$path]);
            $byService = $modes->get($path, collect())->pluck('mode', 'service_id');
            $out[] = [
                'path' => $path,
                'request_type' => $rt === null ? null : $this->present($rt),
                'services' => $services->filter(fn ($s) => in_array($byService[$s->id] ?? 'not_available', ['selectable', 'default_included'], true))
                    ->map(fn ($s): array => $this->present($s) + ['mode' => $byService[$s->id]])->values()->all(),
            ];
        }

        return $out;
    }

    private function visibleQuery(string $country, string $kind): \Illuminate\Database\Query\Builder
    {
        return DB::table('services as s')
            ->join('service_form_bindings as b', 'b.service_id', '=', 's.id')
            ->join('form_versions as v', function ($j): void {
                $j->on('v.form_definition_id', '=', 'b.form_definition_id')->where('v.status', '=', 'published');
            })
            ->where('s.country_code', strtoupper($country))->where('s.status', 'active')->where('s.kind', $kind)
            ->orderBy('s.sort')->orderBy('s.id')->select('s.*', 'v.version_no as form_version');
    }

    /** @return array<string, mixed> */
    private function present(object $s): array
    {
        return [
            'key' => $s->key, 'kind' => $s->kind, 'country' => $s->country_code,
            'name' => json_decode((string) $s->name, true), 'description' => json_decode((string) ($s->description ?? 'null'), true),
            'form_version' => isset($s->form_version) ? (int) $s->form_version : null,
        ];
    }

    // ------------------------------------------------------------------ staff

    /** @return list<array<string, mixed>> */
    public function adminList(?string $country, ?string $status, ?string $kind): array
    {
        $paths = DB::table('service_entry_paths')->get()->groupBy('service_id');
        $bindings = DB::table('service_form_bindings as b')->join('form_definitions as d', 'd.id', '=', 'b.form_definition_id')->pluck('d.key', 'b.service_id');

        return DB::table('services')->when($country, fn ($q, $v) => $q->where('country_code', strtoupper((string) $v)))
            ->when($status, fn ($q, $v) => $q->where('status', (string) $v))->when($kind, fn ($q, $v) => $q->where('kind', (string) $v))
            ->orderBy('country_code')->orderBy('sort')->orderBy('id')->get()
            ->map(fn ($s): array => [
                'id' => (int) $s->id, 'key' => $s->key, 'kind' => $s->kind, 'country' => $s->country_code, 'status' => $s->status, 'sort' => (int) $s->sort,
                'name' => json_decode((string) $s->name, true), 'description' => json_decode((string) ($s->description ?? 'null'), true),
                'form_definition' => $bindings[$s->id] ?? null,
                'entry_paths' => $paths->get($s->id, collect())->pluck('mode', 'entry_path')->all(),
            ])->all();
    }

    /** @param array{key: string, kind: string, country: string, name: array<string, string>, description?: array<string, string>|null, sort?: int} $d */
    public function create(array $d, int $actorId): int
    {
        return DB::transaction(function () use ($d, $actorId): int {
            $country = strtoupper($d['country']);
            if (! DB::table('countries')->where('code', $country)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['country' => [(string) __('forms.errors.country')]]);
            }
            if (DB::table('services')->where('key', $d['key'])->where('country_code', $country)->exists()) {
                throw new ApiDomainException('service_exists', 409, __('api.forms.service_exists'));
            }
            $id = (int) DB::table('services')->insertGetId([
                'key' => $d['key'], 'kind' => $d['kind'], 'country_code' => $country, 'status' => 'draft', 'sort' => $d['sort'] ?? 0,
                'name' => json_encode($d['name'], JSON_UNESCAPED_UNICODE), 'description' => isset($d['description']) ? json_encode($d['description'], JSON_UNESCAPED_UNICODE) : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record('services.service.created', ['actor_user_id' => $actorId, 'service_id' => $id]);

            return $id;
        });
    }

    /** @param array<string, mixed> $d name, description, sort */
    public function update(int $id, array $d, int $actorId): void
    {
        DB::transaction(function () use ($id, $d, $actorId): void {
            $this->lock($id);
            $set = ['updated_at' => now()];
            foreach (['name', 'description'] as $col) {
                if (array_key_exists($col, $d)) {
                    $set[$col] = $d[$col] === null ? null : json_encode($d[$col], JSON_UNESCAPED_UNICODE);
                }
            }
            if (isset($d['sort'])) {
                $set['sort'] = (int) $d['sort'];
            }
            DB::table('services')->where('id', $id)->update($set);
            $this->audit->record('services.service.updated', ['actor_user_id' => $actorId, 'service_id' => $id]);
        });
    }

    /** draft|retired -> active needs a bound form with a published version; active -> retired always works. */
    public function setStatus(int $id, string $to, int $actorId): void
    {
        DB::transaction(function () use ($id, $to, $actorId): void {
            $service = $this->lock($id);
            if ($service->status === $to) {
                return;
            }
            if ($to === 'active' && ! DB::table('service_form_bindings as b')->join('form_versions as v', 'v.form_definition_id', '=', 'b.form_definition_id')
                ->where('b.service_id', $id)->where('v.status', 'published')->exists()) {
                throw new ApiDomainException('service_not_ready', 409, __('api.forms.service_not_ready'));
            }
            if ($to === 'draft') {
                throw new ApiDomainException('service_not_ready', 409, __('api.forms.service_not_ready'));
            }
            DB::table('services')->where('id', $id)->update(['status' => $to, 'updated_at' => now()]);
            $this->audit->record('services.service.status_changed', ['actor_user_id' => $actorId, 'service_id' => $id, 'from' => $service->status, 'to' => $to]);
        });
    }

    public function bindForm(int $id, int $definitionId, int $actorId): void
    {
        DB::transaction(function () use ($id, $definitionId, $actorId): void {
            $service = $this->lock($id);
            if ($service->status === 'active') {
                throw new ApiDomainException('service_active', 409, __('api.forms.service_active'));
            }
            if (! DB::table('form_definitions')->where('id', $definitionId)->exists()) {
                throw new ApiDomainException('form_not_found', 404, __('api.forms.form_not_found'));
            }
            DB::table('service_form_bindings')->where('service_id', $id)->delete();
            DB::table('service_form_bindings')->insert(['service_id' => $id, 'form_definition_id' => $definitionId, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record('services.service.form_bound', ['actor_user_id' => $actorId, 'service_id' => $id, 'definition_id' => $definitionId]);
        });
    }

    public function setPathMode(int $id, string $path, string $mode, int $actorId): void
    {
        DB::transaction(function () use ($id, $path, $mode, $actorId): void {
            $service = $this->lock($id);
            if ($service->kind !== 'fulfilment_service') {
                throw new ApiDomainException('service_not_ready', 409, __('api.forms.service_not_ready'));
            }
            DB::table('service_entry_paths')->updateOrInsert(['service_id' => $id, 'entry_path' => $path], ['mode' => $mode, 'updated_at' => now(), 'created_at' => now()]);
            $this->audit->record('services.service.path_changed', ['actor_user_id' => $actorId, 'service_id' => $id, 'entry_path' => $path, 'mode' => $mode]);
        });
    }

    private function lock(int $id): object
    {
        $service = DB::table('services')->where('id', $id)->lockForUpdate()->first();
        if ($service === null) {
            throw new ApiDomainException('service_not_found', 404, __('api.forms.service_not_found'));
        }

        return $service;
    }
}
