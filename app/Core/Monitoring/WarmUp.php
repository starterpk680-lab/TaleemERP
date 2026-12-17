<?php

namespace App\Core\Monitoring;

use FilesystemIterator;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Keeps the website quick after quiet periods. On shared hosting the web server stops its PHP
 * processes when nobody has used the site for a few minutes, and the first click afterwards waits
 * while everything starts cold (5–8 seconds). This tiny request (no session, no login) is called by
 * the scheduler every 2 minutes and by an open page when the person comes back, so a PHP process is
 * running, the database connection is open and the code is already compiled.
 */
class WarmUp
{
    /** Folders whose PHP files are compiled ahead when the code cache is empty. */
    private const DIRS = ['app', 'routes', 'vendor/laravel/framework/src/Illuminate', 'vendor/inertiajs', 'vendor/symfony/http-foundation', 'vendor/symfony/http-kernel', 'vendor/symfony/routing'];

    public function __invoke(): Response
    {
        DB::select('select 1');
        $compiled = $this->compile(3.0);

        return response()->noContent()->withHeaders(['Cache-Control' => 'no-store', 'X-Warm' => (string) $compiled]);
    }

    /** Compiles the main PHP files into OPcache when it was emptied (after a restart). Returns files compiled. */
    public function compile(float $seconds): int
    {
        if (! function_exists('opcache_compile_file') || ! function_exists('opcache_is_script_cached') || ! filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN)) {
            return 0;
        }
        try {
            if (@opcache_is_script_cached(app_path('Http/Controllers/Controller.php')) && @opcache_is_script_cached(base_path('routes/tenant.php'))) {
                return 0; // already warm
            }
            if (! Cache::add('warmup:compiling', 1, 60)) {
                return 0; // another request is doing it
            }
            $deadline = microtime(true) + $seconds;
            $n = 0;
            foreach (self::DIRS as $dir) {
                $path = base_path($dir);
                if (! is_dir($path)) {
                    continue;
                }
                foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
                    if (microtime(true) > $deadline) {
                        return $n;
                    }
                    $f = $file->getPathname();
                    if (str_ends_with($f, '.php') && ! @opcache_is_script_cached($f) && @opcache_compile_file($f)) {
                        $n++;
                    }
                }
            }

            return $n;
        } catch (\Throwable) {
            return 0; // never fail the warm-up (e.g. opcache.restrict_api)
        }
    }
}
