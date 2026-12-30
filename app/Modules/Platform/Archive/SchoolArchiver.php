<?php

namespace App\Modules\Platform\Archive;

use App\Models\Institution;
use App\Models\InstitutionArchive;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * One school's complete backup file, permanent deletion, and restore.
 *
 * What a backup holds:
 *  - every row of every table that has an institution_id for this school (users with their
 *    password hashes, roles, students, fees, exams, files list, settings, subscriptions…);
 *  - rows of tables that belong to those rows through a foreign key (fee invoice items,
 *    guardian–student links, role permissions…), found automatically, grandchildren included;
 *  - the school's audit log (separate logs database);
 *  - the uploaded files themselves (photos, documents, logo).
 * Tables are found from the database itself, so tables added later are included without changes.
 *
 * The file is a ZIP, encrypted with AES-256 using a password derived from APP_KEY (keep APP_KEY;
 * the same key is already needed for the encrypted SMS settings). Restoring puts every row back
 * with its original id, so logins, passwords and links work exactly as before.
 */
class SchoolArchiver
{
    public const FORMAT = 1;

    /** Platform tables: never exported or deleted with a school. */
    public const PLATFORM = ['institutions', 'institution_archives', 'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'sessions', 'password_reset_tokens', 'personal_access_tokens', 'api_idempotency_keys', 'permissions', 'plans', 'plan_modules',
        'platform_settings', 'appearance_settings', 'contact_messages', 'quotation_requests', 'marketing_templates', 'marketing_prospects', 'marketing_messages', 'cms_pages', 'cms_sections', 'cms_menu_items',
        'cms_faqs', 'cms_testimonials', 'qb_subjects', 'push_outbox'];

    /** Tables kept in the separate logs database (handled through the logs connection, never the main one). */
    public const LOG_TABLES = ['audit_logs'];

    /** Child-table columns that point at platform rows by id: saved by name too, so restores survive renumbering. */
    private const BY_NAME = ['permission_id' => ['permissions', 'name']];

    private const CHUNK = 500;

    private const UNIQUE_FILL = "\0unique";

    /** id → name lookups for BY_NAME columns while writing a backup. */
    private array $nameCache = [];

    public function directory(): string
    {
        $dir = storage_path('app/school-archives');
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        return $dir;
    }

    public static function password(): string
    {
        return hash_hmac('sha256', 'taleemerp-school-archive-v1', (string) config('app.key'));
    }

    // ── Which tables belong to a school ─────────────────────────────

    /** @return array{tenant: list<string>, children: array<string, array{column: string, parent: string}>} */
    public function plan(?string $connection = null): array
    {
        $db = DB::connection($connection);
        $schema = $db->getDatabaseName();
        $tenant = collect($db->select("select distinct table_name as t from information_schema.columns where table_schema = ? and column_name = 'institution_id'", [$schema]))
            ->pluck('t')->map(fn ($t) => (string) $t)->reject(fn ($t) => in_array($t, self::PLATFORM, true) || in_array($t, self::LOG_TABLES, true))->sort()->values()->all();
        $fks = collect($db->select('select table_name as t, column_name as c, referenced_table_name as r from information_schema.key_column_usage where table_schema = ? and referenced_table_name is not null', [$schema]));
        $owned = array_flip($tenant);
        $children = [];
        // Tables without institution_id that hang off school tables (repeat for grandchildren).
        do {
            $added = false;
            foreach ($fks as $fk) {
                $t = (string) $fk->t;
                if (isset($owned[$t]) || in_array($t, self::PLATFORM, true) || ! isset($owned[(string) $fk->r]) || isset($children[$t])) {
                    continue;
                }
                $children[$t] = ['column' => (string) $fk->c, 'parent' => (string) $fk->r];
                $owned[$t] = true;
                $added = true;
            }
        } while ($added);

        return ['tenant' => $tenant, 'children' => $children];
    }

    /**
     * Columns that must have a value and have no default (added by a later update than the
     * backup), with a neutral value to use when an older backup has no such column.
     *
     * @return array<string, mixed>
     */
    private function requiredWithoutDefault(string $table, ?string $connection = null): array
    {
        $db = DB::connection($connection);
        $cols = $db->select("select column_name as c, data_type as t, column_type as ct from information_schema.columns where table_schema = ? and table_name = ?
            and is_nullable = 'NO' and column_default is null and extra not like '%auto_increment%' and extra not like '%GENERATED%'", [$db->getDatabaseName(), $table]);
        $unique = collect($db->select('select column_name as c from information_schema.statistics where table_schema = ? and table_name = ? and non_unique = 0', [$db->getDatabaseName(), $table]))
            ->pluck('c')->map(fn ($c) => (string) $c)->all();
        $out = [];
        foreach ($cols as $col) {
            $type = strtolower((string) $col->t);
            if (in_array((string) $col->c, $unique, true) && in_array($type, ['varchar', 'char', 'text', 'tinytext'], true)) {
                $out[(string) $col->c] = self::UNIQUE_FILL; // each row gets its own value (see fillRequired)

                continue;
            }
            $out[(string) $col->c] = match (true) {
                in_array($type, ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double', 'bit', 'year'], true) => 0,
                $type === 'date' => now()->toDateString(),
                in_array($type, ['datetime', 'timestamp'], true) => now()->toDateTimeString(),
                $type === 'time' => '00:00:00',
                $type === 'json' => '[]',
                in_array($type, ['enum', 'set'], true) => preg_match("/^(?:enum|set)\\('((?:[^']|'')*)'/i", (string) $col->ct, $m) ? str_replace("''", "'", $m[1]) : '',
                default => '',
            };
        }

        return $out;
    }

    /** Adds the missing required columns to a row from an older backup. */
    private function fillRequired(array $row, array $required): array
    {
        foreach (array_diff_key($required, $row) as $col => $value) {
            $row[$col] = $value === self::UNIQUE_FILL ? 'restored-'.($row['id'] ?? Str::lower(Str::random(8))) : $value;
        }

        return $row;
    }

    /** Ids of the parent rows that belong to the school (works for children of children). */
    private function parentIds(int $instId, string $parent, array $children, array &$memo): array
    {
        if (isset($memo[$parent])) {
            return $memo[$parent];
        }
        if (isset($children[$parent])) {
            $c = $children[$parent];
            $ids = [];
            foreach (array_chunk($this->parentIds($instId, $c['parent'], $children, $memo), 5000) as $chunk) {
                $ids = array_merge($ids, DB::table($parent)->whereIn($c['column'], $chunk)->pluck('id')->all());
            }

            return $memo[$parent] = $ids;
        }

        return $memo[$parent] = DB::table($parent)->where('institution_id', $instId)->pluck('id')->all();
    }

    // ── Backup ──────────────────────────────────────────────────────

    public function export(Institution $inst, string $kind, ?int $by): InstitutionArchive
    {
        $archive = InstitutionArchive::query()->create(['original_institution_id' => $inst->id, 'name' => $inst->name, 'slug' => $inst->slug, 'kind' => $kind, 'status' => 'pending', 'created_by' => $by]);
        $file = Str::slug($inst->slug).'-'.now()->format('Ymd-His').'-'.$archive->id.'.zip';
        $path = $this->directory().'/'.$file;
        $tmpDir = $this->directory().'/tmp-'.$archive->id;
        @mkdir($tmpDir, 0750, true);
        try {
            $plan = $this->plan();
            $manifest = ['format' => self::FORMAT, 'app' => config('app.name'), 'created_at' => now()->toIso8601String(),
                'institution' => ['id' => $inst->id, 'name' => $inst->name, 'slug' => $inst->slug], 'tables' => [], 'children' => $plan['children'], 'logs' => [], 'files' => []];
            $entries = [];

            // The school itself.
            $entries['data/institutions.jsonl'] = $this->writeRows($tmpDir.'/institutions.jsonl', DB::table('institutions')->where('id', $inst->id)->orderBy('id'));
            $manifest['tables']['institutions'] = $entries['data/institutions.jsonl']['rows'];
            foreach ($plan['tenant'] as $t) {
                $info = $this->writeRows("{$tmpDir}/{$t}.jsonl", DB::table($t)->where('institution_id', $inst->id)->orderBy($this->orderColumn($t)));
                $entries["data/{$t}.jsonl"] = $info;
                $manifest['tables'][$t] = $info['rows'];
            }
            $memo = [];
            foreach ($plan['children'] as $t => $c) {
                $ids = $this->parentIds($inst->id, $c['parent'], $plan['children'], $memo);
                $info = $this->writeRows("{$tmpDir}/{$t}.jsonl", null, function ($write) use ($t, $c, $ids) {
                    foreach (array_chunk($ids, 2000) as $chunk) {
                        DB::table($t)->whereIn($c['column'], $chunk)->orderBy($this->orderColumn($t))->each(fn ($row) => $write($row), self::CHUNK);
                    }
                });
                $entries["data/{$t}.jsonl"] = $info;
                $manifest['tables'][$t] = $info['rows'];
            }
            // Audit log (its own database).
            foreach ($this->logTables() as $t) {
                $info = $this->writeRows("{$tmpDir}/logs-{$t}.jsonl", DB::connection('logs')->table($t)->where('institution_id', $inst->id)->orderBy('id'));
                $entries["logs/{$t}.jsonl"] = $info;
                $manifest['logs'][$t] = $info['rows'];
            }
            // Uploaded files.
            $files = $this->filesOf($inst);
            $manifest['files'] = array_map(fn ($f) => ['disk' => $f[0], 'path' => $f[1], 'sha256' => hash_file('sha256', Storage::disk($f[0])->path($f[1]))], $files);
            $manifest['checksums'] = array_map(fn ($e) => $e['sha256'], $entries);
            file_put_contents("{$tmpDir}/manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            $zip = new ZipArchive;
            if ($zip->open($path.'.part', ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the backup file.');
            }
            $encrypt = defined('ZipArchive::EM_AES_256') && ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256);
            if ($encrypt) {
                $zip->setPassword(self::password());
            }
            $add = function (string $source, string $name) use ($zip, $encrypt) {
                $zip->addFile($source, $name);
                if ($encrypt) {
                    $zip->setEncryptionName($name, ZipArchive::EM_AES_256);
                }
            };
            $add("{$tmpDir}/manifest.json", 'manifest.json');
            $add("{$tmpDir}/institutions.jsonl", 'data/institutions.jsonl');
            foreach ($plan['tenant'] as $t) {
                $add("{$tmpDir}/{$t}.jsonl", "data/{$t}.jsonl");
            }
            foreach (array_keys($plan['children']) as $t) {
                $add("{$tmpDir}/{$t}.jsonl", "data/{$t}.jsonl");
            }
            foreach ($this->logTables() as $t) {
                $add("{$tmpDir}/logs-{$t}.jsonl", "logs/{$t}.jsonl");
            }
            foreach ($files as [$disk, $p]) {
                $add(Storage::disk($disk)->path($p), "files/{$disk}/{$p}");
            }
            if (! $zip->close()) {
                throw new RuntimeException('Could not finish the backup file.');
            }
            rename($path.'.part', $path);

            $stats = ['tables' => count(array_filter($manifest['tables'])), 'rows' => array_sum($manifest['tables']) + array_sum($manifest['logs']),
                'users' => $manifest['tables']['users'] ?? 0, 'students' => $manifest['tables']['students'] ?? 0, 'files' => count($files)];
            $archive->forceFill(['file' => $file, 'bytes' => filesize($path), 'checksum' => hash_file('sha256', $path), 'encrypted' => $encrypt, 'stats' => $stats])->save();
            $this->verify($archive);
            $archive->forceFill(['status' => 'ready'])->save();
        } catch (\Throwable $e) {
            @unlink($path.'.part');
            $archive->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)])->save();
            throw $e;
        } finally {
            $this->removeDir($tmpDir);
        }

        return $archive;
    }

    /** Opens the file again and checks every part is there and complete. Throws when not. */
    public function verify(InstitutionArchive $archive): array
    {
        $path = $archive->path();
        if (! $path || ! is_file($path)) {
            throw new RuntimeException('The backup file is missing.');
        }
        if ($archive->checksum && hash_file('sha256', $path) !== $archive->checksum) {
            throw new RuntimeException('The backup file has been changed or damaged.');
        }
        $zip = $this->open($path);
        $manifest = $this->manifest($zip);
        foreach ($manifest['checksums'] as $name => $sum) {
            $data = $zip->getFromName($name);
            if ($data === false || hash('sha256', $data) !== $sum) {
                $zip->close();
                throw new RuntimeException("Part {$name} of the backup is missing or damaged.");
            }
        }
        foreach ($manifest['files'] as $f) {
            if ($zip->locateName("files/{$f['disk']}/{$f['path']}") === false) {
                $zip->close();
                throw new RuntimeException("Uploaded file {$f['path']} is missing from the backup.");
            }
        }
        $zip->close();

        return $manifest;
    }

    // ── Permanent deletion ─────────────────────────────────────────

    /** Removes the school and everything it owns from the live database and disk. */
    public function purge(Institution $inst): array
    {
        $plan = $this->plan();
        $files = $this->filesOf($inst);
        $counts = [];
        $memo = [];
        // Work out child rows first (they are found through their parents).
        $childIds = [];
        foreach ($plan['children'] as $t => $c) {
            $childIds[$t] = [$c['column'], $this->parentIds($inst->id, $c['parent'], $plan['children'], $memo)];
        }
        DB::transaction(function () use ($inst, $plan, $childIds, &$counts) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            try {
                foreach ($childIds as $t => [$col, $ids]) {
                    $n = 0;
                    foreach (array_chunk($ids, 2000) as $chunk) {
                        $n += DB::table($t)->whereIn($col, $chunk)->delete();
                    }
                    $counts[$t] = $n;
                }
                foreach ($plan['tenant'] as $t) {
                    $counts[$t] = DB::table($t)->where('institution_id', $inst->id)->delete();
                }
                DB::table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())
                    ->whereNotIn('tokenable_id', DB::table('users')->select('id'))->delete();
                DB::table('institutions')->where('id', $inst->id)->delete();
            } finally {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }
        });
        foreach ($this->logTables() as $t) {
            DB::connection('logs')->table($t)->where('institution_id', $inst->id)->delete();
        }
        foreach ($files as [$disk, $p]) {
            Storage::disk($disk)->delete($p);
        }
        Cache::flush();

        return $counts;
    }

    // ── Restore ─────────────────────────────────────────────────────

    /**
     * What would stop a restore: the school still exists, its web address is taken, or a login
     * email is now used by another account. Empty = ready.
     *
     * @return list<string>
     */
    public function conflicts(InstitutionArchive $archive, ?string $slug = null): array
    {
        $zip = $this->open((string) $archive->path());
        $manifest = $this->manifest($zip);
        $problems = [];
        $id = (int) $manifest['institution']['id'];
        $slug = $slug ?: $manifest['institution']['slug'];
        if (Institution::withTrashed()->whereKey($id)->exists()) {
            $problems[] = 'This school still exists on the website (it is not deleted). Reopen it instead of restoring.';
        }
        if (Institution::withTrashed()->where('slug', $slug)->where('id', '!=', $id)->exists()) {
            $problems[] = "The web address “{$slug}” is now used by another school. Choose a new address.";
        }
        $emails = [];
        $ids = [];
        foreach ($this->lines($zip, 'data/users.jsonl') as $u) {
            $ids[] = (int) $u['id'];
            if (! empty($u['email'])) {
                $emails[] = strtolower((string) $u['email']);
            }
        }
        $zip->close();
        foreach (array_chunk($emails, 500) as $chunk) {
            foreach (DB::table('users')->whereIn(DB::raw('lower(email)'), $chunk)->whereNotIn('id', $ids ?: [0])->pluck('email') as $e) {
                $problems[] = "The email {$e} now belongs to another account. Change that account's email first.";
            }
        }
        if ($ids && DB::table('users')->whereIn('id', $ids)->exists()) {
            $problems[] = 'Some of this school\'s user accounts already exist. It may have been restored already.';
        }

        return $problems;
    }

    /** Puts the school back exactly as it was (same ids, logins, passwords and files). */
    public function restore(InstitutionArchive $archive, ?string $slug, ?int $by): Institution
    {
        $this->verify($archive);
        if ($problems = $this->conflicts($archive, $slug)) {
            throw new RuntimeException(implode(' ', $problems));
        }
        $zip = $this->open((string) $archive->path());
        $manifest = $this->manifest($zip);
        $instId = (int) $manifest['institution']['id'];
        $names = [];
        foreach (self::BY_NAME as $col => [$table, $nameCol]) {
            $names[$col] = DB::table($table)->pluck('id', $nameCol)->all();
        }
        try {
            DB::transaction(function () use ($zip, $manifest, $slug, $names) {
                DB::statement('SET FOREIGN_KEY_CHECKS=0');
                try {
                    $tables = array_merge(['institutions'], array_keys($manifest['tables']));
                    foreach (array_unique($tables) as $t) {
                        if (! DB::getSchemaBuilder()->hasTable($t)) {
                            continue; // table removed in a later version
                        }
                        $columns = array_flip(DB::getSchemaBuilder()->getColumnListing($t));
                        $required = $this->requiredWithoutDefault($t);
                        $batch = [];
                        foreach ($this->lines($zip, "data/{$t}.jsonl") as $row) {
                            foreach (self::BY_NAME as $col => $_) {
                                if (isset($row['__'.$col]) && isset($names[$col][$row['__'.$col]])) {
                                    $row[$col] = $names[$col][$row['__'.$col]];
                                }
                            }
                            if ($t === 'institutions') {
                                $row = array_merge($row, ['slug' => $slug ?: $row['slug'], 'status' => Institution::STATUS_ACTIVE, 'closed_at' => null, 'purge_after' => null,
                                    'close_reason' => null, 'closed_by' => null, 'status_before_close' => null, 'deleted_at' => null]);
                                // Its admission prefix may belong to another school by now: the old numbers stay, and it can choose a new one.
                                if (! empty($row['admission_code']) && DB::table('institutions')->where('admission_code', $row['admission_code'])->exists()) {
                                    $row['admission_code'] = null;
                                }
                            }
                            // Older backup: columns added later that must have a value get an empty one.
                            $batch[] = $this->fillRequired(array_intersect_key($row, $columns), $required);
                            if (count($batch) >= self::CHUNK) {
                                DB::table($t)->insert($batch);
                                $batch = [];
                            }
                        }
                        if ($batch) {
                            DB::table($t)->insert($batch);
                        }
                    }
                } finally {
                    DB::statement('SET FOREIGN_KEY_CHECKS=1');
                }
            });
            foreach ($manifest['logs'] as $t => $n) {
                if ($n && DB::connection('logs')->getSchemaBuilder()->hasTable($t)) {
                    $columns = array_flip(DB::connection('logs')->getSchemaBuilder()->getColumnListing($t));
                    $required = $this->requiredWithoutDefault($t, 'logs');
                    foreach (array_chunk(iterator_to_array($this->lines($zip, "logs/{$t}.jsonl"), false), self::CHUNK) as $chunk) {
                        DB::connection('logs')->table($t)->insertOrIgnore(array_map(fn ($r) => $this->fillRequired(array_intersect_key($r, $columns), $required), $chunk));
                    }
                }
            }
            foreach ($manifest['files'] as $f) {
                $data = $zip->getFromName("files/{$f['disk']}/{$f['path']}");
                if ($data !== false && ! Storage::disk($f['disk'])->exists($f['path'])) {
                    Storage::disk($f['disk'])->put($f['path'], $data);
                }
            }
        } finally {
            $zip->close();
        }
        Cache::flush();
        $archive->forceFill(['restored_at' => now(), 'restored_by' => $by])->save();

        return Institution::query()->findOrFail($instId);
    }

    // ── Helpers ─────────────────────────────────────────────────────

    /** Log tables (audit) in the logs database that hold school rows. */
    private function logTables(): array
    {
        try {
            $schema = DB::connection('logs')->getSchemaBuilder();

            return array_values(array_filter(self::LOG_TABLES, fn ($t) => $schema->hasTable($t) && $schema->hasColumn($t, 'institution_id')));
        } catch (\Throwable) {
            return [];
        }
    }

    /** Uploaded files of the school: the files table, the logo, and any *_path column on its rows. @return list<array{0: string, 1: string}> */
    private function filesOf(Institution $inst): array
    {
        $out = [];
        foreach (DB::table('files')->where('institution_id', $inst->id)->get(['disk', 'path']) as $f) {
            $out[$f->disk.'|'.$f->path] = [(string) $f->disk, (string) $f->path];
        }
        if ($inst->logo_path) {
            $out['local|'.$inst->logo_path] = ['local', (string) $inst->logo_path];
        }

        return array_values(array_filter($out, function ($f) {
            try {
                return Storage::disk($f[0])->exists($f[1]);
            } catch (\Throwable) {
                return false;
            }
        }));
    }

    private function orderColumn(string $table): string
    {
        return DB::getSchemaBuilder()->hasColumn($table, 'id') ? 'id' : DB::getSchemaBuilder()->getColumnListing($table)[0];
    }

    /** Writes rows as JSON lines; returns row count and checksum. */
    private function writeRows(string $file, $query, ?callable $source = null): array
    {
        $fh = fopen($file, 'wb');
        $n = 0;
        $write = function ($row) use ($fh, &$n) {
            $row = (array) $row;
            foreach (self::BY_NAME as $col => [$table, $nameCol]) {
                if (isset($row[$col])) {
                    $this->nameCache[$col] ??= DB::table($table)->pluck($nameCol, 'id')->all();
                    $row['__'.$col] = $this->nameCache[$col][$row[$col]] ?? null;
                }
            }
            foreach ($row as $k => $v) {
                if (is_string($v) && ! mb_check_encoding($v, 'UTF-8')) {
                    $row[$k] = ['__b64' => base64_encode($v)];
                }
            }
            fwrite($fh, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
            $n++;
        };
        if ($source) {
            $source($write);
        } elseif ($query) {
            $query->each(fn ($row) => $write($row), self::CHUNK);
        }
        fclose($fh);

        return ['rows' => $n, 'sha256' => hash_file('sha256', $file)];
    }

    private function open(string $path): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The backup file cannot be opened. It may be damaged or not a TaleemERP school backup.');
        }
        $zip->setPassword(self::password());

        return $zip;
    }

    private function manifest(ZipArchive $zip): array
    {
        $raw = $zip->getFromName('manifest.json');
        $m = $raw === false ? null : json_decode($raw, true);
        if (! is_array($m) || ($m['format'] ?? null) !== self::FORMAT || empty($m['institution']['id'])) {
            throw new RuntimeException('This is not a TaleemERP school backup, or it was made with a different APP_KEY.');
        }

        return $m;
    }

    /** Rows of one part of the backup, one at a time. */
    private function lines(ZipArchive $zip, string $name): \Generator
    {
        $stream = $zip->getStream($name);
        if ($stream === false) {
            return;
        }
        while (($line = fgets($stream)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            foreach ($row as $k => $v) {
                if (is_array($v) && isset($v['__b64'])) {
                    $row[$k] = base64_decode($v['__b64']);
                }
            }
            yield $row;
        }
        fclose($stream);
    }

    private function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (glob($dir.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
