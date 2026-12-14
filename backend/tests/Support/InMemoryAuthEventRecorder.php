<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Auth\Contracts\AuthEventRecorder;

final class InMemoryAuthEventRecorder implements AuthEventRecorder
{
    /** @var list<array{event: string, context: array<string, mixed>}> */
    public array $events = [];

    public function record(string $event, array $context = []): void
    {
        $this->events[] = ['event' => $event, 'context' => $context];
    }

    public function has(string $event): bool
    {
        foreach ($this->events as $e) {
            if ($e['event'] === $event) {
                return true;
            }
        }

        return false;
    }
}
