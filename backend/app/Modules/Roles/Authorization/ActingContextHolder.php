<?php

declare(strict_types=1);

namespace App\Modules\Roles\Authorization;

use Illuminate\Http\Request;

/**
 * Holds the context for exactly one Request instance. A context built for another request is never
 * returned (fail closed), so state cannot leak between requests in long-lived processes or tests.
 */
final class ActingContextHolder
{
    private ?Request $request = null;

    private ?ActingContext $context = null;

    public function set(Request $request, ActingContext $context): void
    {
        $this->request = $request;
        $this->context = $context;
    }

    public function get(): ?ActingContext
    {
        return ($this->request !== null && $this->request === app('request')) ? $this->context : null;
    }

    public function clear(): void
    {
        $this->request = null;
        $this->context = null;
    }
}
