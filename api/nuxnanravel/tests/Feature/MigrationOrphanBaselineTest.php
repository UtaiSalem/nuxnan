<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * migrations:orphans — a `migrations` row with no matching file must fail unless baselined;
 * a file with no row (pending) must never fail.
 *
 * Works on both profiles without assuming any `migrations` row exists or not:
 *  - sqlite :memory: → table is filled by RefreshDatabase's migrate:fresh
 *  - MySQL nuxnan_testing (prebuilt) → table may be empty or hold copied rows
 * Rows the test inserts are rolled back by RefreshDatabase's transaction AND deleted by name in
 * tearDown (never TRUNCATE). Baselines are temp files under sys_get_temp_dir(); the real
 * database/migrations.orphan-baseline.txt is never written.
 */
class MigrationOrphanBaselineTest extends TestCase
{
    use RefreshDatabase;

    private const BOGUS = '9999_01_01_000000_this_file_does_not_exist';

    /** @var list<string> migration names this test inserted */
    private array $insertedRows = [];

    /** @var list<string> temp files/dirs to remove */
    private array $tempPaths = [];

    protected function tearDown(): void
    {
        if ($this->insertedRows !== []) {
            DB::table('migrations')->whereIn('migration', $this->insertedRows)->delete();
        }

        foreach (array_reverse($this->tempPaths) as $path) {
            is_dir($path) ? @rmdir($path) : @unlink($path);
        }

        parent::tearDown();
    }

    public function test_row_whose_file_exists_is_not_reported_as_orphan(): void
    {
        $existing = basename(glob(database_path('migrations/*.php'))[0], '.php');
        $this->ensureRow($existing);

        $result = $this->runJson(['--baseline' => $this->tempBaseline($this->currentOrphans())]);

        $this->assertSame(0, $result['exit']);
        $this->assertNotContains($existing, $result['json']['orphans']);
        $this->assertNotContains($existing, $result['json']['new_orphans']);
        $this->assertSame([], $result['json']['new_orphans']);
    }

    public function test_bogus_row_fails_and_is_named(): void
    {
        $this->ensureRow(self::BOGUS);
        $baseline = $this->tempBaseline([]);

        $this->artisan('migrations:orphans', ['--baseline' => $baseline])
            ->expectsOutputToContain(self::BOGUS)
            ->assertExitCode(1);

        $result = $this->runJson(['--baseline' => $baseline]);
        $this->assertSame(1, $result['exit']);
        $this->assertContains(self::BOGUS, $result['json']['orphans']);
        $this->assertContains(self::BOGUS, $result['json']['new_orphans']);
    }

    public function test_bogus_row_listed_in_baseline_passes(): void
    {
        $this->ensureRow(self::BOGUS);

        // Baseline = every orphan already present in this DB (none on sqlite, legacy rows on a
        // MySQL copy) plus the bogus name, so the only thing under test is the bogus entry.
        $baseline = $this->tempBaseline([...$this->currentOrphansExcept(self::BOGUS), self::BOGUS]);

        $this->artisan('migrations:orphans', ['--baseline' => $baseline])
            ->assertExitCode(0);

        $result = $this->runJson(['--baseline' => $baseline]);
        $this->assertSame(0, $result['exit']);
        $this->assertContains(self::BOGUS, $result['json']['orphans']);
        $this->assertSame([], $result['json']['new_orphans']);
    }

    public function test_missing_baseline_file_warns_and_fails_on_unbaselined_orphan(): void
    {
        $this->ensureRow(self::BOGUS);
        $missing = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nuxnan-orphan-baseline-missing-'.uniqid().'.txt';
        $this->assertFileDoesNotExist($missing);

        $this->artisan('migrations:orphans', ['--baseline' => $missing])
            ->expectsOutputToContain('baseline file not found')
            ->expectsOutputToContain(self::BOGUS)
            ->assertExitCode(1);

        $result = $this->runJson(['--baseline' => $missing]);
        $this->assertSame(1, $result['exit']);
        $this->assertContains(self::BOGUS, $result['json']['new_orphans']);
    }

    public function test_pending_migration_file_never_fails(): void
    {
        // Point database_path() at a temp dir holding one migration file that has no row.
        $root = $this->tempDir();
        $migrations = $root.DIRECTORY_SEPARATOR.'migrations';
        mkdir($migrations);
        $this->tempPaths[] = $migrations;

        $pendingName = '2099_01_01_000000_pending_only_fixture';
        $pendingFile = $migrations.DIRECTORY_SEPARATOR.$pendingName.'.php';
        file_put_contents($pendingFile, "<?php\n");
        $this->tempPaths[] = $pendingFile;

        $this->assertFalse(DB::table('migrations')->where('migration', $pendingName)->exists());

        $this->app->useDatabasePath($root);

        // Every existing row is an orphan relative to the temp dir — baseline them all so that
        // pending is the only signal in play.
        $allRows = DB::table('migrations')->pluck('migration')->all();
        $baseline = $this->tempBaseline($allRows);

        $this->artisan('migrations:orphans', ['--baseline' => $baseline])
            ->assertExitCode(0);

        $result = $this->runJson(['--baseline' => $baseline]);
        $this->assertSame(0, $result['exit']);
        $this->assertSame(1, $result['json']['files']);
        $this->assertSame([$pendingName], $result['json']['pending']);
        $this->assertSame([], $result['json']['new_orphans']);
    }

    public function test_real_baseline_file_is_well_formed(): void
    {
        $path = database_path('migrations.orphan-baseline.txt');
        $this->assertFileExists($path);

        $names = array_values(array_filter(
            array_map('trim', file($path)),
            fn (string $line) => $line !== '' && ! str_starts_with($line, '#'),
        ));

        $this->assertContains('2026_07_18_200002_seed_default_revenue_share_policy', $names);
        $this->assertSame(array_values(array_unique($names)), $names, 'baseline has duplicate names');

        $sorted = $names;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $names, 'baseline names must be sorted');

        foreach ($names as $name) {
            $this->assertMatchesRegularExpression('/^\d{4}_\d{2}_\d{2}_\d{6}_[a-z0-9_]+$/', $name);
            $this->assertFileDoesNotExist(
                database_path("migrations/{$name}.php"),
                "{$name} is in the orphan baseline but its file exists — remove the stale baseline line",
            );
        }
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    private function ensureRow(string $name): void
    {
        if (DB::table('migrations')->where('migration', $name)->exists()) {
            return;
        }

        DB::table('migrations')->insert([
            'migration' => $name,
            'batch' => ((int) DB::table('migrations')->max('batch')) + 1,
        ]);
        $this->insertedRows[] = $name;
    }

    /**
     * @return list<string>
     */
    private function currentOrphans(): array
    {
        $files = array_map(fn (string $p) => basename($p, '.php'), glob(database_path('migrations/*.php')) ?: []);

        return array_values(array_diff(DB::table('migrations')->pluck('migration')->all(), $files));
    }

    /**
     * @return list<string>
     */
    private function currentOrphansExcept(string $name): array
    {
        return array_values(array_diff($this->currentOrphans(), [$name]));
    }

    /**
     * @param  list<string>  $names
     */
    private function tempBaseline(array $names): string
    {
        $path = tempnam(sys_get_temp_dir(), 'nuxnan-orphan-baseline-');
        file_put_contents($path, "# temp baseline for MigrationOrphanBaselineTest\n".implode("\n", $names)."\n");
        $this->tempPaths[] = $path;

        return $path;
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nuxnan-orphan-db-'.uniqid();
        mkdir($dir);
        $this->tempPaths[] = $dir;

        return $dir;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{exit: int, json: array<string, mixed>}
     */
    private function runJson(array $options): array
    {
        $exit = Artisan::call('migrations:orphans', [...$options, '--json' => true]);

        // On a real terminal the missing-baseline warning goes to stderr; Artisan::call() buffers
        // stdout and stderr together, so pick out the JSON line.
        $lines = preg_split('/\R/', trim(Artisan::output()));
        $jsonLines = array_values(array_filter($lines, fn (string $line) => str_starts_with($line, '{')));
        $this->assertCount(1, $jsonLines, 'expected exactly one JSON line in --json output');
        $json = json_decode($jsonLines[0], true, flags: JSON_THROW_ON_ERROR);

        return ['exit' => $exit, 'json' => $json];
    }
}
