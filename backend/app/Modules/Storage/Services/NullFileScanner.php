<?php

declare(strict_types=1);

namespace App\Modules\Storage\Services;

use App\Modules\Storage\Contracts\FileScanner;

/** Placeholder until a scanning provider is chosen (O50). Does NOT scan. */
final class NullFileScanner implements FileScanner
{
    public function isClean(string $absolutePath): bool
    {
        return true;
    }
}
