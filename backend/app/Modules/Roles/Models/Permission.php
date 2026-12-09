<?php

declare(strict_types=1);

namespace App\Modules\Roles\Models;

use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_protected' => 'boolean'];
    }
}
