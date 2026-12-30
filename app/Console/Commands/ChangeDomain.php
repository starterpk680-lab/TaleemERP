<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * After moving to a new domain: replaces the old address in links saved inside the database
 * (website pages, pictures, settings…). Shows what it would change first; --apply changes it.
 *
 *   php artisan taleem:change-domain https://old-domain.com            (preview)
 *   php artisan taleem:change-domain https://old-domain.com --apply    (change)
 */
class ChangeDomain extends Command
{
    protected $signature = 'taleem:change-domain {old : The old address, e.g. https://old-domain.com} {new? : The new address (default: APP_URL)} {--apply : Make the changes (without it, only shows them)}';

    protected $description = 'Replace the old website address in links saved in the database';

    /** Tables whose text is never a website link worth rewriting (or that are huge logs). */
    private const SKIP = ['migrations', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches', 'sessions', 'personal_access_tokens', 'password_reset_tokens', 'audit_logs', 'api_idempotency_keys'];

    public function handle(): int
    {
        $old = rtrim((string) $this->argument('old'), '/');
        $new = rtrim((string) ($this->argument('new') ?: config('app.url')), '/');
        if (! preg_match('#^https?://[^/]+$#', $old) || ! preg_match('#^https?://[^/]+$#', $new)) {
            $this->error('Give full addresses like https://old-domain.com and https://new-domain.com (no path).');

            return self::FAILURE;
        }
        if (strcasecmp($old, $new) === 0) {
            $this->error('The old and new addresses are the same.');

            return self::FAILURE;
        }
        // Both http:// and https:// forms of the old address, and JSON-escaped slashes.
        $host = parse_url($old, PHP_URL_HOST);
        $pairs = [];
        foreach (['https://', 'http://'] as $scheme) {
            $pairs[$scheme.$host] = $new;
            $pairs[str_replace('/', '\\/', $scheme.$host)] = str_replace('/', '\\/', $new);
        }

        // Only real links (…://old-domain…), not emails such as no-reply@old-domain.
        $match = function ($q, string $c) use ($host) {
            $q->where(fn ($w) => $w->where($c, 'like', '%://'.$host.'%')->orWhere($c, 'like', '%:\\\\/\\\\/'.$host.'%'));
        };
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        $cols = collect($db->select("select table_name as t, column_name as c from information_schema.columns where table_schema = ? and data_type in ('varchar','char','text','mediumtext','longtext','json','tinytext')", [$schema]))
            ->reject(fn ($r) => in_array($r->t, self::SKIP, true))->groupBy('t');

        $total = 0;
        foreach ($cols as $table => $columns) {
            $table = (string) $table;
            $hasId = DB::getSchemaBuilder()->hasColumn($table, 'id');
            foreach ($columns as $col) {
                $c = $col->c;
                $count = DB::table($table)->where(fn ($q) => $match($q, $c))->count();
                if ($count === 0) {
                    continue;
                }
                $this->line(sprintf('  %-40s %5d %s', "{$table}.{$c}", $count, $count === 1 ? 'row' : 'rows'));
                $total += $count;
                if (! $this->option('apply')) {
                    continue;
                }
                if ($hasId) {
                    DB::table($table)->where(fn ($q) => $match($q, $c))->orderBy('id')->chunkById(500, function ($rows) use ($table, $c, $pairs) {
                        foreach ($rows as $r) {
                            DB::table($table)->where('id', $r->id)->update([$c => strtr((string) $r->{$c}, $pairs)]);
                        }
                    });
                } else {
                    $expr = "`{$c}`";
                    $bindings = [];
                    foreach ($pairs as $from => $to) {
                        $expr = "replace({$expr}, ?, ?)";
                        array_push($bindings, $from, $to);
                    }
                    DB::update("update `{$table}` set `{$c}` = {$expr} where `{$c}` like ?", [...$bindings, '%'.$host.'%']);
                }
            }
        }

        if ($total === 0) {
            $this->info("No saved links use {$host}. Nothing to change.");
        } elseif ($this->option('apply')) {
            $this->info("Changed {$total} rows from {$old} to {$new}.");
            $this->call('optimize:clear');
        } else {
            $this->warn("{$total} rows would change. Make a backup (php artisan taleem:backup), then run again with --apply.");
        }

        return self::SUCCESS;
    }
}
