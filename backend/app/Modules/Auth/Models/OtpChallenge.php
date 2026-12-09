<?php

declare(strict_types=1);

namespace App\Modules\Auth\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** First-factor challenge, bound to phone + audience. Created and changed only by OtpService. */
class OtpChallenge extends Model
{
    use HasUuids;

    protected $table = 'otp_challenges';

    /** Internal model: only OtpService writes it, never request input. */
    protected $guarded = [];

    protected $hidden = ['code_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'invalidated_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }
}
