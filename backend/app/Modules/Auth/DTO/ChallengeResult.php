<?php

declare(strict_types=1);

namespace App\Modules\Auth\DTO;

/**
 * What a second-factor method returns when it issues a challenge.
 *
 * - payload:     display data for the client only. Carries no trust and is never read back.
 * - serverState: whatever the method needs again at verification. Persisted encrypted by the framework,
 *                never sent to the client, never logged, never taken from client input.
 */
final readonly class ChallengeResult
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $serverState
     */
    public function __construct(public array $payload = [], public array $serverState = [])
    {
    }
}
