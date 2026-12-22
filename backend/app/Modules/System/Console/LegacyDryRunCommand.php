<?php

declare(strict_types=1);

namespace App\Modules\System\Console;

use App\Modules\System\Legacy\LegacyDryRun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Read-only report of what migrating the legacy Node database would involve. No apply mode exists on purpose.
 * Configure the source with LEGACY_DB_HOST / _PORT / _DATABASE / _USERNAME / _PASSWORD (/ _SCHEMA); use a read-only role.
 */
final class LegacyDryRunCommand extends Command
{
    protected $signature = 'portak:legacy:dry-run {--json= : also write the full report to this file} {--strict : exit 1 when blockers exist}';

    protected $description = 'Dry-run analysis of the legacy Node database (read-only; writes nothing)';

    public function handle(): int
    {
        $legacy = (array) config('database.connections.legacy');
        $default = (array) config('database.connections.'.config('database.default'));
        if (($legacy['database'] ?? '') === '') {
            $this->error('Legacy connection is not configured (LEGACY_DB_DATABASE).');

            return self::INVALID;
        }
        $same = fn (string $k): bool => (string) ($legacy[$k] ?? '') === (string) ($default[$k] ?? '');
        if ($same('host') && $same('port') && $same('database') && $same('search_path')) {
            $this->error('Refusing: the legacy connection points at the application database itself.');

            return self::INVALID;
        }

        $conn = DB::connection('legacy');
        $conn->beginTransaction();
        try {
            $report = (new LegacyDryRun($conn, DB::connection()))->run();
        } finally {
            $conn->rollBack();
        }

        $this->info('Legacy dry run (read-only). Nothing was written.');
        $this->table(['table', 'rows'], collect($report['tables'])->map(fn ($n, $t) => [$t, $n ?? 'missing'])->values()->all());
        foreach ($report['issues'] as $i) {
            $this->line(sprintf('[%s] %s - %s (%d)%s', strtoupper($i['severity']), $i['code'], $i['message'], $i['count'], $i['samples'] === [] ? '' : '  e.g. '.implode(', ', array_map('strval', $i['samples']))));
        }
        $this->line("Blockers: {$report['blockers']}, warnings: {$report['warnings']}");
        if (is_string($this->option('json')) && $this->option('json') !== '') {
            file_put_contents((string) $this->option('json'), json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $this->line('Full report: '.$this->option('json'));
        }

        return $this->option('strict') && $report['blockers'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
