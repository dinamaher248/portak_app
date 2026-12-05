<?php

declare(strict_types=1);

namespace App\Modules\Auth\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A pending authentication: the phone OTP succeeded but a second factor is still required.
 * Not a credential. States only move forward: pending -> completed | expired | failed.
 */
class AuthChallenge extends Model
{
    public const STATE_PENDING = 'pending_second_factor';

    public const STATE_COMPLETED = 'completed';

    public const STATE_EXPIRED = 'expired';

    public const STATE_FAILED = 'failed';

    protected $table = 'auth_challenges';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /** Server-side only: never serialized. */
    protected $hidden = ['verifier_state'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'verifier_state' => 'encrypted:array',
            'attempts' => 'integer',
            'resends' => 'integer',
            'expires_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** 256-bit random, URL-safe, 43 characters. */
    public static function newId(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
