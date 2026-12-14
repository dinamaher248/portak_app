<?php

declare(strict_types=1);

namespace App\Modules\Forms\Models;

use Illuminate\Database\Eloquent\Model;

/** Plain row model: every column is set explicitly by the owning service (mass assignment is never used). */
class FormSubmission extends Model
{
    protected $table = 'form_submissions';

    protected $guarded = ['*'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['answers' => 'array', 'submitted_at' => 'datetime'];
    }
}
