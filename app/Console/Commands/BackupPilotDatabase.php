<?php

namespace App\Console\Commands;

use App\Services\AuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class BackupPilotDatabase extends Command
{
    protected $signature = 'lrmis:backup-db {--format=custom : Backup format (custom or plain)}';
    protected $description = 'Create a local PostgreSQL backup of the isolated gb_lrmis_pilot database in private storage.';

    public function handle(AuditService $auditService): int
    {
        $connection = config('database.default');
        $db = config("database.connections.{$connection}");

        if (($db['driver'] ?? null) !== 'pgsql') {
            $this->warn("Active connection '{$connection}' uses driver '{$db['driver']}'. pg_dump backup applies to PostgreSQL (gb_lrmis_pilot).");

            return self::FAILURE;
        }

        $format = $this->option('format') === 'plain' ? 'plain' : 'custom';
        $ext = $format === 'plain' ? 'sql' : 'dump';
        $timestamp = now()->format('Ymd_His');
        $databaseName = (string) ($db['database'] ?? 'gb_lrmis_pilot');
        $relativePath = config('lrmis.backup.directory', 'backups')."/{$databaseName}_{$timestamp}.{$ext}";

        $disk = Storage::disk(config('lrmis.storage.private_disk', 'lrmis_private'));
        $disk->makeDirectory(config('lrmis.backup.directory', 'backups'));
        $absolutePath = $disk->path($relativePath);

        $pgDump = (string) config('lrmis.backup.pg_dump_path', 'pg_dump');
        $args = [
            $pgDump,
            '-h', (string) ($db['host'] ?? '127.0.0.1'),
            '-p', (string) ($db['port'] ?? '5432'),
            '-U', (string) ($db['username'] ?? 'postgres'),
            '-F', $format === 'plain' ? 'p' : 'c',
            '-f', $absolutePath,
            $databaseName,
        ];

        $process = new Process($args, null, [
            'PGPASSWORD' => (string) ($db['password'] ?? ''),
        ]);
        $process->setTimeout(300);
        $process->run();

        if (! $process->isSuccessful()) {
            $this->error('Database backup failed: '.$process->getErrorOutput());

            return self::FAILURE;
        }

        $sizeBytes = file_exists($absolutePath) ? filesize($absolutePath) : 0;
        $auditService->log(
            'backup.created',
            "Created PostgreSQL backup {$relativePath} ({$sizeBytes} bytes)",
            null,
            null,
            ['path' => $relativePath, 'format' => $format, 'size_bytes' => $sizeBytes]
        );

        $this->info("Backup created successfully in private storage: {$relativePath}");

        return self::SUCCESS;
    }
}
