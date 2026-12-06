<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;
use Throwable;

class DatabaseDumperService
{
    /**
     * Create a single gzipped SQL dump containing all accessible non-system databases.
     *
     * @return array{path: string, filename: string, size_bytes: int, databases: list<string>, method: string}
     */
    public function dumpAllToGzip(?string $connectionName = null): array
    {
        $connectionName ??= (string) config('database.default');
        $connectionConfig = (array) config("database.connections.{$connectionName}", []);
        $driver = (string) ($connectionConfig['driver'] ?? '');

        $directory = $this->backupDirectory();
        File::ensureDirectoryExists($directory);

        $prefix = preg_replace('/[^a-zA-Z0-9._-]+/', '-', (string) config('backup.filename_prefix', 'all-databases')) ?: 'all-databases';
        $filename = sprintf('%s_%s.sql.gz', $prefix, now()->format('Y-m-d_H-i-s'));
        $targetPath = $directory.DIRECTORY_SEPARATOR.$filename;

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $databases = $this->discoverMysqlDatabases($connectionName);

            if ($databases === []) {
                throw new RuntimeException('No databases found to back up.');
            }

            $method = $this->tryMysqldumpToGzip($connectionConfig, $databases, $targetPath)
                ? 'mysqldump'
                : 'pdo';

            if ($method === 'pdo') {
                $this->dumpMysqlViaPdoToGzip($connectionName, $databases, $targetPath);
            }
        } elseif ($driver === 'sqlite') {
            $databases = [(string) ($connectionConfig['database'] ?? 'sqlite')];
            $method = 'pdo-sqlite';
            $this->dumpSqliteViaPdoToGzip($connectionName, $targetPath);
        } else {
            throw new RuntimeException("Unsupported database driver for backup: {$driver}");
        }

        if (! is_file($targetPath) || filesize($targetPath) === 0) {
            @unlink($targetPath);
            throw new RuntimeException('Backup file was not written or is empty.');
        }

        return [
            'path' => $targetPath,
            'filename' => $filename,
            'size_bytes' => (int) filesize($targetPath),
            'databases' => $databases,
            'method' => $method,
        ];
    }

    /**
     * Discover all non-system MySQL/MariaDB databases visible to the connection user.
     *
     * @return list<string>
     */
    public function discoverMysqlDatabases(?string $connectionName = null): array
    {
        $configured = array_values(array_filter(
            (array) config('backup.databases', []),
            static fn (mixed $name): bool => is_string($name) && trim($name) !== '',
        ));

        if ($configured !== []) {
            return $configured;
        }

        $excluded = array_map('strtolower', (array) config('backup.excluded_databases', [
            'information_schema',
            'performance_schema',
            'mysql',
            'sys',
        ]));

        try {
            $rows = DB::connection($connectionName)->select('SHOW DATABASES');
            $names = [];

            foreach ($rows as $row) {
                $values = array_values((array) $row);
                $name = isset($values[0]) ? trim((string) $values[0]) : '';

                if ($name === '' || in_array(strtolower($name), $excluded, true)) {
                    continue;
                }

                $names[] = $name;
            }

            if ($names !== []) {
                sort($names);

                return $names;
            }
        } catch (Throwable) {
            // Fall back to the configured database when SHOW DATABASES is restricted.
        }

        $fallback = trim((string) config("database.connections.{$connectionName}.database", ''));

        return $fallback !== '' ? [$fallback] : [];
    }

    /**
     * List local .sql.gz backup files newest-first.
     *
     * @return list<array{filename: string, path: string, size_bytes: int, modified_at: int}>
     */
    public function listLocalBackups(): array
    {
        $directory = $this->backupDirectory();

        if (! is_dir($directory)) {
            return [];
        }

        $files = glob($directory.DIRECTORY_SEPARATOR.'*.sql.gz') ?: [];
        $items = [];

        foreach ($files as $path) {
            if (! is_file($path)) {
                continue;
            }

            $items[] = [
                'filename' => basename($path),
                'path' => $path,
                'size_bytes' => (int) filesize($path),
                'modified_at' => (int) filemtime($path),
            ];
        }

        usort($items, static fn (array $a, array $b): int => $b['modified_at'] <=> $a['modified_at'] ?: strcmp($b['filename'], $a['filename']));

        return $items;
    }

    /**
     * Delete local backups beyond the newest $keep files.
     *
     * @return list<string> Deleted filenames
     */
    public function pruneLocalBackups(int $keep): array
    {
        $keep = max(0, $keep);
        $backups = $this->listLocalBackups();
        $deleted = [];

        foreach (array_slice($backups, $keep) as $item) {
            if (@unlink($item['path'])) {
                $deleted[] = $item['filename'];
            }
        }

        return $deleted;
    }

    public function backupDirectory(): string
    {
        return (string) config('backup.local_directory', storage_path('app/private/backups'));
    }

    /**
     * Attempt streaming mysqldump directly into gzip without exposing password on CLI.
     *
     * @param  array<string, mixed>  $connectionConfig
     * @param  list<string>  $databases
     */
    private function tryMysqldumpToGzip(array $connectionConfig, array $databases, string $targetPath): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }

        $binary = (string) config('backup.mysqldump_binary', 'mysqldump');
        $host = (string) ($connectionConfig['host'] ?? '127.0.0.1');
        $port = (string) ($connectionConfig['port'] ?? '3306');
        $username = (string) ($connectionConfig['username'] ?? '');
        $password = (string) ($connectionConfig['password'] ?? '');

        $command = [
            $binary,
            '--host='.$host,
            '--port='.$port,
            '--user='.$username,
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--skip-lock-tables',
            '--default-character-set=utf8mb4',
            '--databases',
            ...$databases,
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $env = array_merge($_ENV, [
            'MYSQL_PWD' => $password,
        ]);

        $process = @proc_open($command, $descriptors, $pipes, null, $env);

        if (! is_resource($process)) {
            return false;
        }

        fclose($pipes[0]);

        $gz = @gzopen($targetPath, 'wb6');
        if ($gz === false) {
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);

            return false;
        }

        $bytesWritten = 0;

        try {
            while (! feof($pipes[1])) {
                $chunk = fread($pipes[1], 65536);
                if ($chunk === false) {
                    break;
                }
                if ($chunk !== '') {
                    gzwrite($gz, $chunk);
                    $bytesWritten += strlen($chunk);
                }
            }
        } finally {
            fclose($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            gzclose($gz);
        }

        $exitCode = proc_close($process);

        if ($exitCode !== 0 || $bytesWritten === 0) {
            @unlink($targetPath);

            return false;
        }

        return true;
    }

    /**
     * Pure-PHP PDO streaming fallback for MySQL/MariaDB when mysqldump is unavailable.
     *
     * @param  list<string>  $databases
     */
    private function dumpMysqlViaPdoToGzip(string $connectionName, array $databases, string $targetPath): void
    {
        $pdo = DB::connection($connectionName)->getPdo();
        $gz = @gzopen($targetPath, 'wb6');

        if ($gz === false) {
            throw new RuntimeException("Unable to open backup file for writing: {$targetPath}");
        }

        try {
            gzwrite($gz, '-- Database Backup generated at '.now()->toIso8601String()."\n");
            gzwrite($gz, "SET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            foreach ($databases as $database) {
                $safeDb = str_replace('`', '``', $database);
                gzwrite($gz, "CREATE DATABASE IF NOT EXISTS `{$safeDb}`;\nUSE `{$safeDb}`;\n\n");

                $tablesStmt = $pdo->query("SHOW FULL TABLES FROM `{$safeDb}` WHERE Table_type = 'BASE TABLE'");
                if (! $tablesStmt) {
                    continue;
                }

                $tables = $tablesStmt->fetchAll(PDO::FETCH_NUM);

                foreach ($tables as $tableRow) {
                    $table = (string) $tableRow[0];
                    $safeTable = str_replace('`', '``', $table);

                    $createRow = $pdo->query("SHOW CREATE TABLE `{$safeDb}`.`{$safeTable}`")?->fetch(PDO::FETCH_NUM);
                    if (! $createRow || ! isset($createRow[1])) {
                        continue;
                    }

                    gzwrite($gz, "DROP TABLE IF EXISTS `{$safeTable}`;\n");
                    gzwrite($gz, $createRow[1].";\n\n");

                    $dataStmt = $pdo->query("SELECT * FROM `{$safeDb}`.`{$safeTable}`");
                    if (! $dataStmt) {
                        continue;
                    }

                    $batch = [];
                    $columnsSql = null;

                    while ($row = $dataStmt->fetch(PDO::FETCH_ASSOC)) {
                        if ($columnsSql === null) {
                            $columnsSql = implode(', ', array_map(
                                static fn (string $col): string => '`'.str_replace('`', '``', $col).'`',
                                array_keys($row),
                            ));
                        }

                        $values = array_map(static function (mixed $val) use ($pdo): string {
                            if ($val === null) {
                                return 'NULL';
                            }

                            return (string) $pdo->quote((string) $val);
                        }, array_values($row));

                        $batch[] = '('.implode(', ', $values).')';

                        if (count($batch) >= 200) {
                            gzwrite($gz, "INSERT INTO `{$safeTable}` ({$columnsSql}) VALUES\n".implode(",\n", $batch).";\n");
                            $batch = [];
                        }
                    }

                    if ($batch !== [] && $columnsSql !== null) {
                        gzwrite($gz, "INSERT INTO `{$safeTable}` ({$columnsSql}) VALUES\n".implode(",\n", $batch).";\n");
                    }

                    gzwrite($gz, "\n");
                }
            }

            gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            gzclose($gz);
        }
    }

    /**
     * Pure-PHP PDO dumper for SQLite (used in local SQLite/testing environments).
     */
    private function dumpSqliteViaPdoToGzip(string $connectionName, string $targetPath): void
    {
        $pdo = DB::connection($connectionName)->getPdo();
        $gz = @gzopen($targetPath, 'wb6');

        if ($gz === false) {
            throw new RuntimeException("Unable to open backup file for writing: {$targetPath}");
        }

        try {
            gzwrite($gz, '-- SQLite Database Backup generated at '.now()->toIso8601String()."\n");
            gzwrite($gz, "PRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n\n");

            $tables = $pdo->query("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")?->fetchAll(PDO::FETCH_ASSOC) ?: [];

            foreach ($tables as $tableInfo) {
                $table = (string) $tableInfo['name'];
                $createSql = (string) ($tableInfo['sql'] ?? '');
                $safeTable = str_replace('"', '""', $table);

                if ($createSql !== '') {
                    gzwrite($gz, "DROP TABLE IF EXISTS \"{$safeTable}\";\n{$createSql};\n");
                }

                $rows = $pdo->query("SELECT * FROM \"{$safeTable}\"");
                if (! $rows) {
                    continue;
                }

                while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                    $columns = implode(', ', array_map(
                        static fn (string $col): string => '"'.str_replace('"', '""', $col).'"',
                        array_keys($row),
                    ));
                    $values = implode(', ', array_map(static function (mixed $val) use ($pdo): string {
                        if ($val === null) {
                            return 'NULL';
                        }

                        return (string) $pdo->quote((string) $val);
                    }, array_values($row)));

                    gzwrite($gz, "INSERT INTO \"{$safeTable}\" ({$columns}) VALUES ({$values});\n");
                }

                gzwrite($gz, "\n");
            }

            gzwrite($gz, "COMMIT;\nPRAGMA foreign_keys=ON;\n");
        } finally {
            gzclose($gz);
        }
    }
}
