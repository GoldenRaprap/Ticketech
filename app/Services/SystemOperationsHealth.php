<?php

namespace App\Services;

use App\Models\TicketEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SystemOperationsHealth
{
    public function snapshot(): array
    {
        $databaseHealthy = true;
        $databaseName = (string) config('database.connections.'.config('database.default').'.database');

        try {
            DB::select('select 1');
        } catch (Throwable) {
            $databaseHealthy = false;
        }

        $freeBytes = disk_free_space(base_path());
        $totalBytes = disk_total_space(base_path());
        $logPath = storage_path('logs/laravel.log');
        $logSize = is_file($logPath) ? filesize($logPath) : 0;
        $recentErrors = $this->recentLogErrors($logPath);

        $pendingJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $pendingMigrationCount = $this->pendingMigrationCount();
        $diskUsedBytes = max(0, ($totalBytes === false ? 0 : (int) $totalBytes) - ($freeBytes === false ? 0 : (int) $freeBytes));
        $diskUsagePercent = $totalBytes && $totalBytes !== false
            ? (int) round(($diskUsedBytes / (int) $totalBytes) * 100)
            : 0;
        $backupFilename = DB::table('system_settings')
            ->where('setting', 'operations.backup.last_file')
            ->value('value');
        $backupLastRun = DB::table('system_settings')
            ->where('setting', 'operations.backup.last_run')
            ->value('value');
        $backupPath = is_string($backupFilename)
            ? storage_path('app/backups/'.basename($backupFilename))
            : null;

        $failedLogins = TicketEvent::query()
            ->where('event', 'login_failed')
            ->where('created_at', '>=', now()->subDay())
            ->count();
        $securityChanges = TicketEvent::query()
            ->whereIn('event', [
                'login_rejected',
                'user_role_updated',
                'user_status_updated',
                'staff_registration_blocked',
                'staff_registration_unblocked',
            ])
            ->where('created_at', '>=', now()->subDay())
            ->count();

        return [
            'database' => [
                'healthy' => $databaseHealthy,
                'name' => $databaseName,
                'pending_migrations' => $pendingMigrationCount,
            ],
            'disk' => [
                'free_bytes' => $freeBytes === false ? 0 : $freeBytes,
                'total_bytes' => $totalBytes === false ? 0 : $totalBytes,
                'used_bytes' => $diskUsedBytes,
                'usage_percent' => $diskUsagePercent,
            ],
            'log' => [
                'size_bytes' => $logSize === false ? 0 : $logSize,
                'recent_errors' => $recentErrors,
            ],
            'queue' => [
                'pending' => $pendingJobs,
                'failed' => $failedJobs,
            ],
            'security' => [
                'failed_logins_24h' => $failedLogins,
                'security_changes_24h' => $securityChanges,
            ],
            'backup' => [
                'last_run' => $backupLastRun,
                'filename' => is_string($backupFilename) ? $backupFilename : null,
                'available' => $backupPath !== null && is_file($backupPath),
            ],
        ];
    }

    public function createDatabaseBackup(): array
    {
        $connection = config('database.connections.'.config('database.default'));
        if (($connection['driver'] ?? null) !== 'mysql') {
            return ['success' => false, 'message' => 'Automatic database backup currently supports MySQL connections only.'];
        }

        $directory = storage_path('app/backups');
        File::ensureDirectoryExists($directory);

        $filename = 'ticketech-backup-'.now()->format('Y-m-d-His-u').'.sql';
        $path = $directory.DIRECTORY_SEPARATOR.$filename;
        $command = [
            'mysqldump',
            '--host='.($connection['host'] ?? '127.0.0.1'),
            '--port='.($connection['port'] ?? '3306'),
            '--user='.($connection['username'] ?? 'root'),
            '--password='.($connection['password'] ?? ''),
            '--single-transaction',
            '--routines',
            '--events',
            (string) $connection['database'],
        ];

        $result = Process::timeout(300)->run($command);
        if (! $result->successful()) {
            return ['success' => false, 'message' => 'The database backup command failed: '.$result->errorOutput()];
        }

        if (File::put($path, $result->output()) === false) {
            return ['success' => false, 'message' => 'The backup file could not be written to storage.'];
        }

        DB::table('system_settings')->updateOrInsert(
            ['setting' => 'operations.backup.last_run'],
            ['value' => now()->toIso8601String(), 'created_at' => now(), 'updated_at' => now()],
        );
        DB::table('system_settings')->updateOrInsert(
            ['setting' => 'operations.backup.last_file'],
            ['value' => $filename, 'created_at' => now(), 'updated_at' => now()],
        );

        return ['success' => true, 'message' => 'Database backup created successfully.', 'filename' => $filename];
    }

    private function pendingMigrationCount(): int
    {
        if (! Schema::hasTable('migrations')) {
            return 0;
        }

        $applied = DB::table('migrations')->pluck('migration')->all();
        $pending = 0;

        foreach (glob(database_path('migrations/*.php')) ?: [] as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME);
            if (! in_array($name, $applied, true)) {
                $pending++;
            }
        }

        return $pending;
    }

    private function recentLogErrors(string $path): int
    {
        if (! is_file($path)) {
            return 0;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return 0;
        }

        fseek($handle, -min((int) filesize($path), 1024 * 1024), SEEK_END);
        $content = stream_get_contents($handle);
        fclose($handle);

        $count = preg_match_all('/\.local\.(ERROR|CRITICAL|ALERT|EMERGENCY):/i', $content ?: '');

        return $count === false ? 0 : $count;
    }
}
