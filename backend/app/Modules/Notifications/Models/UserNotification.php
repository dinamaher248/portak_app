<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $user_id
 * @property string $type
 * @property array<string, scalar|null>|null $params
 */
class UserNotification extends Model
{
    use HasUuids;

    protected $table = 'user_notifications';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['params' => 'array', 'read_at' => 'datetime'];
    }
}
