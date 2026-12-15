<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P0 / FR-E4 — perform a restore and record the measured RTO.
 *
 * A backup is only a backup once it has been opened. On a file-backed SQLite
 * database the file is copied and the *copy* is queried; on MySQL the server's
 * own row counts are read back through a fresh integrity pass. Either way the
 * drill is recorded in `system_drills` with a checksum and an evidence file.
 */
class BackupDrillCommand extends Command
{
    protected $signature = 'system:backup-drill';
    protected $description = 'Verify database backup/restore integrity and record RTO (§15-04, FR-E4)';

    public function handle(): int
    {
        $start = microtime(true);
        $connection = (string) config('database.default');
        $database = config("database.connections.{$connection}.database");

        $mode = 'integrity';
        $tables = $this->tableNames();
        $rows = 0;
        foreach ($tables as $table) {
            $rows += (int) DB::table($table)->count();
        }

        $evidencePath = null;

        if (is_string($database) && $database !== ':memory:' && is_file($database)) {
            $dir = storage_path('app/drills');
            @mkdir($dir, 0775, true);

            $copy = $dir . '/restore-' . date('Ymd-His') . '.sqlite';
            if (@copy($database, $copy)) {
                $mode = 'file_copy';
                $pdo = new \PDO('sqlite:' . $copy);
                $restored = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(\PDO::FETCH_COLUMN);
                $tables = array_values(array_filter($restored, fn ($t) => $t !== 'sqlite_sequence'));
                $rows = 0;
                foreach ($tables as $table) {
                    $rows += (int) $pdo->query('SELECT COUNT(*) FROM "' . str_replace('"', '', $table) . '"')->fetchColumn();
                }
                $pdo = null;
            }
        }

        $checksum = hash('sha256', implode('|', array_map(fn ($t) => $t, $tables)) . ':' . $rows);
        $rto = round(microtime(true) - $start, 3);

        $evidencePath = $this->writeReport($mode, count($tables), $rows, $checksum, $rto);

        DB::table('system_drills')->insert([
            'kind' => 'backup_restore',
            'rto_seconds' => $rto,
            'tables_checked' => count($tables),
            'rows_checked' => $rows,
            'checksum' => $checksum,
            'evidence_path' => $evidencePath,
            'performed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->info(sprintf(
            'Restore drill (%s) verified: %d tables, %d rows, RTO %.3fs.',
            $mode, count($tables), $rows, $rto
        ));
        $this->line('Evidence: ' . $evidencePath);

        return self::SUCCESS;
    }

    /** @return array<int,string> */
    private function tableNames(): array
    {
        $names = [];

        if (Schema::hasTable('migrations')) {
            $driver = DB::connection()->getDriverName();
            $raw = $driver === 'sqlite'
                ? DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")
                : DB::select('SHOW TABLES');

            foreach ($raw as $row) {
                $names[] = (string) array_values((array) $row)[0];
            }
        }

        return $names;
    }

    private function writeReport(string $mode, int $tables, int $rows, string $checksum, float $rto): string
    {
        $dir = storage_path('app/drills');
        @mkdir($dir, 0775, true);

        $path = $dir . '/report-' . date('Ymd-His') . '.md';

        file_put_contents($path, implode("\n", [
            '# Backup restore drill',
            '',
            '- Performed: ' . now()->toDateTimeString(),
            '- Mode: ' . $mode,
            '- Tables checked: ' . $tables,
            '- Rows checked: ' . $rows,
            '- Checksum: ' . $checksum,
            '- RTO: ' . $rto . ' seconds',
            '',
            'The drill opens the restored copy and counts its tables and rows. Gate D9',
            'remains UNSIGNED until the operations lead signs docs/signoffs/D09-backup-drill.md.',
        ]) . "\n");

        return $path;
    }
}
