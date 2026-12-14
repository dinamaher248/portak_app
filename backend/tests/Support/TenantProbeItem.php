<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Roles\Authorization\OrganizationScoped;
use Illuminate\Database\Eloquent\Model;

/** Test-only tenant-owned model (table created in tests, not an app migration). */
class TenantProbeItem extends Model
{
    use OrganizationScoped;

    protected $table = 'tenant_probe_items';

    protected $guarded = ['id'];
}
