<?php

namespace App\Core\Backup;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Database backup and restore written in plain PHP.
 *
 * Hostinger shared hosting disables proc_open, so mysqldump cannot be used.
 * Instead every table is written as CREATE TABLE + batched INSERT statements,
 * one statement per line, into a gzip file in storage/app/backups.
 */
class BackupService
{
    public const DIR = 'backups';

    /** Nightly and "Back up now" copies. */
    public const REGULAR = 'regular';

    /** Safety copies made by deploy/update.sh just before an update (kept separately, fewer). */
    public const UPDATE = 'update';

    private const UPDATE_PREFIX = 'taleemerp-before-update-';

    private const BATCH = 500;

    public function directory(): string
    {
        $dir = storage_path('app/'.self::DIR);
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        return $dir;
    }

    /** @return array{file: string, path: string, tables: int, rows: int, bytes: int} */
    public function create(?string $connection = null, string $kind = self::REGULAR): array
    {
        $db = DB::connection($connection);
        $pdo = $db->getPdo();
        $prefix = $kind === self::UPDATE ? self::UPDATE_PREFIX : 'taleemerp-';
        $name = $prefix.$db->getDatabaseName().'-'.now()->format('Ymd-His').'.sql.gz';
        $path = $this->directory().'/'.$name;
        $tmp = $path.'.part';
        $gz = gzopen($tmp, 'wb6');
        if ($gz === false) {
            throw new RuntimeException('Cannot write backup file.');
        }

        $tables = array_map(fn ($r) => array_values((array) $r)[0], $db->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));
        $rowsTotal = 0;
        gzwrite($gz, '-- TaleemERP backup '.now()->toIso8601String().' database '.$db->getDatabaseName()."\n");
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n");

        foreach ($tables as $table) {
            $create = (array) $db->selectOne('SHOW CREATE TABLE `'.$table.'`');
            $ddl = str_replace(["\r", "\n"], ' ', (string) ($create['Create Table'] ?? array_values($create)[1]));
            gzwrite($gz, "DROP TABLE IF EXISTS `{$table}`;\n{$ddl};\n");

            $offset = 0;
            while (true) {
                $rows = $db->select("SELECT * FROM `{$table}` LIMIT ".self::BATCH.' OFFSET '.$offset);
                if ($rows === []) {
                    break;
                }
                $columns = '`'.implode('`,`', array_keys((array) $rows[0])).'`';
                $values = [];
                foreach ($rows as $row) {
                    $values[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), (array) $row)).')';
                }
                // PDO::quote escapes \n and \r, so every statement stays on one line.
                gzwrite($gz, "INSERT INTO `{$table}` ({$columns}) VALUES ".implode(',', $values).";\n");
                $rowsTotal += count($rows);
                $offset += self::BATCH;
            }
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n-- end of backup\n");
        gzclose($gz);
        rename($tmp, $path);

        Cache::forever('backup:last', ['file' => $name, 'at' => now()->toIso8601String(), 'rows' => $rowsTotal]);

        return ['file' => $name, 'path' => $path, 'tables' => count($tables), 'rows' => $rowsTotal, 'bytes' => (int) filesize($path)];
    }

    /** Replays a backup into the given connection. Destroys the tables it contains. */
    public function restore(string $file, ?string $connection = null): int
    {
        $path = $this->path($file);
        $gz = gzopen($path, 'rb');
        if ($gz === false) {
            throw new RuntimeException('Cannot read backup file.');
        }
        $head = (string) gzgets($gz);
        if (! str_starts_with($head, '-- TaleemERP backup')) {
            gzclose($gz);
            throw new RuntimeException('This file is not a TaleemERP backup.');
        }

        $db = DB::connection($connection);
        $statements = 0;
        $buffer = '';
        try {
            while (! gzeof($gz)) {
                $line = gzgets($gz, 64 * 1024 * 1024);
                if ($line === false) {
                    break;
                }
                $buffer .= $line;
                if (! str_ends_with(rtrim($buffer, "\r\n"), ';')) {
                    continue; // very long line read in parts
                }
                $sql = trim($buffer);
                $buffer = '';
                if ($sql === '' || str_starts_with($sql, '--')) {
                    continue;
                }
                $db->unprepared($sql);
                $statements++;
            }
        } finally {
            gzclose($gz);
            $db->unprepared('SET FOREIGN_KEY_CHECKS=1');
        }

        return $statements;
    }

    /**
     * Newest first. $kind = null lists both kinds.
     *
     * @return list<array{file: string, bytes: int, at: string, kind: string}>
     */
    public function list(?string $kind = null): array
    {
        $files = glob($this->directory().'/taleemerp-*.sql.gz') ?: [];
        $items = array_map(fn ($f) => [
            'file' => basename($f),
            'bytes' => (int) filesize($f),
            'at' => date('c', (int) filemtime($f)),
            'kind' => str_starts_with(basename($f), self::UPDATE_PREFIX) ? self::UPDATE : self::REGULAR,
        ], $files);
        usort($items, fn ($a, $b) => [$b['at'], $b['file']] <=> [$a['at'], $a['file']]);

        return array_values(array_filter($items, fn ($i) => $kind === null || $i['kind'] === $kind));
    }

    /** Deletes the oldest backups of this kind beyond the newest $keep (the other kind is left alone). */
    public function prune(int $keep, string $kind = self::REGULAR): int
    {
        $removed = 0;
        foreach (array_slice($this->list($kind), max(1, $keep)) as $old) {
            @unlink($this->path($old['file']));
            $removed++;
        }

        return $removed;
    }

    public function path(string $file): string
    {
        if (! preg_match('/^taleemerp-[A-Za-z0-9_-]+-\d{8}-\d{6}\.sql\.gz$/', $file)) {
            throw new RuntimeException('Invalid backup name.');
        }
        $path = $this->directory().'/'.$file;
        if (! is_file($path)) {
            throw new RuntimeException('Backup not found.');
        }

        return $path;
    }
}
