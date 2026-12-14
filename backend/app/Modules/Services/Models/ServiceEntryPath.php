<?php

declare(strict_types=1);

namespace App\Modules\Services\Models;

use Illuminate\Database\Eloquent\Model;

/** Plain row model: every column is set explicitly by the owning service (mass assignment is never used). */
class ServiceEntryPath extends Model
{
    protected $table = 'service_entry_paths';

    protected $guarded = ['*'];

}
