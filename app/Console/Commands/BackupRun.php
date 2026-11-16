<?php

namespace App\Console\Commands;

use FilesystemIterator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Respaldo completo: base de datos (mysqldump transaccional, comprimido por
 * streaming) + disco privado (XML, CDR, PDF, exportaciones) + manifiesto con
 * sha256 y conteo de filas por tabla para la prueba de restauración.
 */
class BackupRun extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Respalda la base de datos y los archivos privados';

    public function handle(): int
    {
        $connection = config('database.connections.'.config('database.default'));
        if (! is_array($connection) || ($connection['driver'] ?? null) !== 'mysql') {
            $this->error('El respaldo está pensado para MySQL.');

            return self::FAILURE;
        }

        $dir = rtrim((string) config('backup.path'), '/\\').DIRECTORY_SEPARATOR.now()->format('Ymd-His');
        File::ensureDirectoryExists($dir);
        $started = microtime(true);

        try {
            $counts = $this->rowCounts();
            $this->dump($connection, $dir.DIRECTORY_SEPARATOR.'database.sql.gz');
            $files = $this->zipPrivate($dir.DIRECTORY_SEPARATOR.'private.zip');
        } catch (RuntimeException $e) {
            File::deleteDirectory($dir);
            $this->error('Respaldo fallido: '.$e->getMessage());

            return self::FAILURE;
        }

        $manifest = [
            'created_at' => now()->toIso8601String(),
            'database' => $connection['database'],
            'tables' => $counts,
            'private_files' => $files,
            'artifacts' => [
                'database.sql.gz' => $this->describe($dir.DIRECTORY_SEPARATOR.'database.sql.gz'),
                'private.zip' => $this->describe($dir.DIRECTORY_SEPARATOR.'private.zip'),
            ],
        ];
        File::put($dir.DIRECTORY_SEPARATOR.'manifest.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        if (is_string($copyTo = config('backup.copy_to')) && $copyTo !== '') {
            File::copyDirectory($dir, rtrim($copyTo, '/\\').DIRECTORY_SEPARATOR.basename($dir));
        }

        $this->prune();

        $this->info(sprintf('Respaldo %s: %d tablas, %d archivos privados, %.1f MB en %.0f s.',
            basename($dir), count($counts), $files, (filesize($dir.'/database.sql.gz') + filesize($dir.'/private.zip')) / 1048576, microtime(true) - $started));

        return self::SUCCESS;
    }

    /**
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        $counts = [];
        foreach (DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"') as $row) {
            $table = (string) array_values((array) $row)[0];
            $counts[$table] = (int) DB::table($table)->count();
        }
        ksort($counts);

        return $counts;
    }

    /**
     * @param  array<string, mixed>  $c
     */
    private function dump(array $c, string $target): void
    {
        $process = new Process([
            (string) config('backup.mysqldump'), '--single-transaction', '--quick', '--routines', '--triggers', '--hex-blob',
            '--default-character-set=utf8mb4', '--no-tablespaces',
            '-h', (string) $c['host'], '-P', (string) $c['port'], '-u', (string) $c['username'], (string) $c['database'],
        ], null, ['MYSQL_PWD' => (string) $c['password']], null, (float) config('backup.timeout'));

        $gz = gzopen($target, 'wb6');
        if ($gz === false) {
            throw new RuntimeException("No se pudo crear {$target}.");
        }

        $errors = '';
        $process->run(function (string $type, string $buffer) use ($gz, &$errors): void {
            $type === Process::OUT ? gzwrite($gz, $buffer) : $errors .= $buffer;
        });
        gzclose($gz);

        if (! $process->isSuccessful()) {
            throw new RuntimeException('mysqldump terminó con error: '.mb_substr(trim($errors), 0, 300));
        }
    }

    private function zipPrivate(string $target): int
    {
        $root = storage_path('app/private');
        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("No se pudo crear {$target}.");
        }

        $count = 0;
        if (is_dir($root)) {
            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile()) {
                    $zip->addFile($file->getPathname(), str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1)));
                    $count++;
                }
            }
        }
        $zip->close();

        return $count;
    }

    /**
     * @return array{size: int, sha256: string}
     */
    private function describe(string $path): array
    {
        return ['size' => (int) filesize($path), 'sha256' => (string) hash_file('sha256', $path)];
    }

    private function prune(): void
    {
        $limit = now()->subDays(max(1, (int) config('backup.retention_days')))->format('Ymd-His');
        foreach (File::directories((string) config('backup.path')) as $dir) {
            if (preg_match('/^\d{8}-\d{6}$/', basename($dir)) === 1 && basename($dir) < $limit) {
                File::deleteDirectory($dir);
            }
        }
    }
}
