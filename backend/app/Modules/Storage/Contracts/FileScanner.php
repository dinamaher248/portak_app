<?php

declare(strict_types=1);

namespace App\Modules\Storage\Contracts;

/** Malware scan hook (O50). The default implementation accepts everything; a real provider replaces the binding. */
interface FileScanner
{
    /** @return bool true when the file is clean */
    public function isClean(string $absolutePath): bool;
}
