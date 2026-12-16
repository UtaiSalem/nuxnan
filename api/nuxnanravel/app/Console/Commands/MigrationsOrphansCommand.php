<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only detector for "orphan" migration rows: a row in the `migrations` table whose
 * file no longer exists in database/migrations/.
 *
 * Laravel matches migrations by FILENAME. Renaming (or deleting) a migration that already ran
 * leaves its old row behind, and a renamed copy guarded by exists() silently becomes a no-op on
 * every database that already ran the old name — the DS2 revenue-share bug (commit 665fb1c4).
 * An orphan row is the fingerprint of that mistake, so any orphan not frozen in the baseline
 * file fails this command.
 *
 * exit code: 0 = no new orphans (pending migrations are informational only) · 1 = new orphan(s).
 */
class MigrationsOrphansCommand extends Command
{
    protected $signature = 'migrations:orphans
        {--baseline= : path to the baseline file}
        {--json : machine-readable output}';

    protected $description = 'Read-only check for rows in the migrations table whose migration file no longer exists';

    public function handle(): int
    {
        $json = (bool) $this->option('json');
        $baselinePath = (string) ($this->option('baseline') ?: database_path('migrations.orphan-baseline.txt'));

        $ran = $this->ranMigrations();
        $files = $this->migrationFiles();

        $orphans = $this->sorted(array_diff($ran, $files));
        $pending = $this->sorted(array_diff($files, $ran));

        $baseline = $this->readBaseline($baselinePath, $json);
        $newOrphans = $this->sorted(array_diff($orphans, $baseline));

        if ($json) {
            $this->line(json_encode([
                'ran' => count($ran),
                'files' => count($files),
                'orphans' => $orphans,
                'pending' => $pending,
                'new_orphans' => $newOrphans,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return $newOrphans === [] ? self::SUCCESS : self::FAILURE;
        }

        $summary = sprintf(
            'ran=%d files=%d orphans=%d pending=%d',
            count($ran),
            count($files),
            count($orphans),
            count($pending),
        );

        if ($newOrphans === []) {
            $this->info("migrations:orphans OK — {$summary} (all orphans baselined)");

            return self::SUCCESS;
        }

        $this->error(sprintf('migrations:orphans FAILED — %d new orphan migration row(s) not in the baseline:', count($newOrphans)));
        foreach ($newOrphans as $name) {
            $this->line("  - {$name}");
        }

        $this->newLine();
        $this->line('What this means: a migration ran under that name (it has a row in the `migrations` table),');
        $this->line('but database/migrations/<name>.php is gone — the file was renamed or deleted. Laravel matches');
        $this->line('migrations by filename, so a renamed copy will never run on databases that already ran the old name.');
        $this->newLine();
        $this->line('What to do (pick one):');
        $this->line('  1. Restore the original filename (never rename a migration that has already run anywhere).');
        $this->line('  2. Put the change in a NEW forward migration with a new timestamp instead of editing/renaming.');
        $this->line("  3. If the orphan is genuinely acceptable, append it to {$baselinePath}");
        $this->line('     with a comment saying why. Lines to paste:');
        $this->newLine();
        $this->line('# '.now()->toDateString().' <why this orphan row is acceptable>');
        foreach ($newOrphans as $name) {
            $this->line($name);
        }
        $this->newLine();
        $this->line($summary);

        return self::FAILURE;
    }

    /**
     * @return list<string>
     */
    private function ranMigrations(): array
    {
        $table = config('database.migrations.table') ?: 'migrations';

        if (! Schema::hasTable($table)) {
            return [];
        }

        return $this->sorted(DB::table($table)->pluck('migration')->map(fn ($name) => (string) $name)->all());
    }

    /**
     * @return list<string>
     */
    private function migrationFiles(): array
    {
        $paths = glob(database_path('migrations/*.php')) ?: [];

        return $this->sorted(array_map(fn (string $path) => basename($path, '.php'), $paths));
    }

    /**
     * Baseline format: one migration name per line. Blank lines and lines starting with `#` are
     * ignored; a trailing ` # comment` after a name is stripped too.
     *
     * A missing file is treated as an empty baseline plus a warning (never a crash, never a silent pass).
     *
     * @return list<string>
     */
    private function readBaseline(string $path, bool $json): array
    {
        if (! is_file($path)) {
            $message = "WARNING: baseline file not found at {$path} — treating the baseline as empty.";
            $json
                ? $this->getOutput()->getErrorStyle()->writeln("<comment>{$message}</comment>")
                : $this->warn($message);

            return [];
        }

        $names = [];
        foreach (preg_split('/\R/', (string) file_get_contents($path)) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $hash = strpos($line, '#');
            if ($hash !== false) {
                $line = rtrim(substr($line, 0, $hash));
            }

            if ($line !== '') {
                $names[] = $line;
            }
        }

        return $this->sorted($names);
    }

    /**
     * @param  array<int, string>  $names
     * @return list<string>
     */
    private function sorted(array $names): array
    {
        $names = array_values(array_unique($names));
        sort($names, SORT_STRING);

        return $names;
    }
}
