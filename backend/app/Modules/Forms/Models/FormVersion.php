<?php

declare(strict_types=1);

namespace App\Modules\Forms\Models;

use Illuminate\Database\Eloquent\Model;

/** Plain row model: every column is set explicitly by the owning service (mass assignment is never used). */
class FormVersion extends Model
{
    protected $table = 'form_versions';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }
}
