<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

/**
 * Prueba de restauración: comprueba los hashes, restaura el volcado en una
 * base temporal, compara el conteo de filas de cada tabla con el manifiesto,
 * verifica el ZIP entrada por entrada y borra la base temporal. Un respaldo
 * que no se puede restaurar no es un respaldo.
 */
class BackupVerify extends Command
{
    protected $signature = 'backup:verify {backup? : Carpeta del respaldo (por defecto, el más reciente)}';

    protected $description = 'Restaura un respaldo en una base temporal y verifica que esté completo';

    public function handle(): int
    {
        $dir = $this->resolveDir();
        if ($dir === null || ! is_file($dir.'/manifest.json')) {
            $this->error('No hay respaldo para verificar.');

            return self::FAILURE;
        }

        /** @var array{database: string, tables: array<string, int>, private_files: int, artifacts: array<string, array{size: int, sha256: string}>} $manifest */
        $manifest = json_decode((string) File::get($dir.'/manifest.json'), true);
        $problems = [];

        foreach ($manifest['artifacts'] as $name => $meta) {
            if (! is_file("{$dir}/{$name}") || hash_file('sha256', "{$dir}/{$name}") !== $meta['sha256']) {
                $problems[] = "{$name}: el hash no coincide (archivo dañado o alterado)";
            }
        }
        if ($problems !== []) {
            return $this->finish($problems, basename($dir));
        }

        $problems = [...$this->verifyDatabase($dir, $manifest), ...$this->verifyZip($dir, $manifest['private_files'])];

        return $this->finish($problems, basename($dir));
    }

    /**
     * @param  array{database: string, tables: array<string, int>}  $manifest
     * @return list<string>
     */
    private function verifyDatabase(string $dir, array $manifest): array
    {
        $default = (string) config('database.default');
        /** @var array<string, mixed> $c */
        $c = config("database.connections.{$default}");
        $temp = substr($manifest['database'], 0, 40).'_restore_check';
        $problems = [];

        DB::statement("DROP DATABASE IF EXISTS `{$temp}`");
        DB::statement("CREATE DATABASE `{$temp}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        try {
            $sql = tempnam(sys_get_temp_dir(), 'restore');
            $in = gzopen($dir.'/database.sql.gz', 'rb');
            $out = fopen((string) $sql, 'wb');
            while ($in !== false && $out !== false && ! gzeof($in)) {
                fwrite($out, (string) gzread($in, 1 << 20));
            }
            $in !== false && gzclose($in);
            $out !== false && fclose($out);

            $process = new Process([(string) config('backup.mysql'), '--default-character-set=utf8mb4', '-h', (string) $c['host'], '-P', (string) $c['port'], '-u', (string) $c['username'], $temp],
                null, ['MYSQL_PWD' => (string) $c['password']], fopen((string) $sql, 'rb'), (float) config('backup.timeout'));
            $process->run();
            @unlink((string) $sql);

            if (! $process->isSuccessful()) {
                return ['La restauración falló: '.mb_substr(trim($process->getErrorOutput()), 0, 300)];
            }

            Config::set('database.connections.restore_check', array_merge($c, ['database' => $temp]));
            DB::purge('restore_check');
            foreach ($manifest['tables'] as $table => $expected) {
                $actual = (int) DB::connection('restore_check')->table($table)->count();
                if ($actual !== $expected) {
                    $problems[] = "Tabla {$table}: {$actual} filas restauradas, el manifiesto dice {$expected}";
                }
            }
            $this->line(sprintf('Base restaurada en «%s»: %d tablas comparadas.', $temp, count($manifest['tables'])));
        } catch (Throwable $e) {
            $problems[] = 'Error al restaurar: '.$e->getMessage();
        } finally {
            DB::purge('restore_check');
            DB::statement("DROP DATABASE IF EXISTS `{$temp}`");
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function verifyZip(string $dir, int $expected): array
    {
        $zip = new ZipArchive;
        if ($zip->open($dir.'/private.zip', ZipArchive::CHECKCONS) !== true) {
            return ['private.zip no pasa la verificación de consistencia'];
        }

        $problems = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if ($zip->getFromIndex($i) === false) {
                $problems[] = 'Entrada ilegible en private.zip: '.$zip->getNameIndex($i);
            }
        }
        if ($zip->numFiles !== $expected) {
            $problems[] = "private.zip tiene {$zip->numFiles} archivos; el manifiesto dice {$expected}";
        }
        $this->line("Archivos privados: {$zip->numFiles} entradas leídas sin errores.");
        $zip->close();

        return $problems;
    }

    /**
     * @param  list<string>  $problems
     */
    private function finish(array $problems, string $name): int
    {
        foreach ($problems as $problem) {
            $this->error($problem);
        }

        if ($problems === []) {
            $this->info("Respaldo {$name} verificado: se restaura completo.");

            return self::SUCCESS;
        }

        return self::FAILURE;
    }

    private function resolveDir(): ?string
    {
        $base = rtrim((string) config('backup.path'), '/\\');
        $arg = $this->argument('backup');
        if (is_string($arg) && $arg !== '') {
            return is_dir($arg) ? $arg : $base.DIRECTORY_SEPARATOR.$arg;
        }

        $dirs = array_filter(File::directories($base), fn (string $d) => preg_match('/^\d{8}-\d{6}$/', basename($d)) === 1);
        sort($dirs);

        return $dirs === [] ? null : end($dirs);
    }
}
