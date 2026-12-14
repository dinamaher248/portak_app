<?php

declare(strict_types=1);

namespace App\Modules\Storage\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $id
 * @property int|null $organization_id
 * @property int $owner_user_id
 */
class StoredFile extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'stored_files';

    /** Mass assignment is never used: the service sets every column explicitly. */
    protected $guarded = ['*'];

    protected $hidden = ['path', 'disk'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }
}
