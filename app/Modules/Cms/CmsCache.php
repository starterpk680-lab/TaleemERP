<?php

namespace App\Modules\Cms;

use Illuminate\Support\Facades\Cache;

/**
 * Rendered website data is cached; any change in the CMS, plans or branding
 * bumps one version number so every cached page is rebuilt on next visit.
 */
class CmsCache
{
    private const VERSION_KEY = 'cms.version';

    public static function version(): int
    {
        return (int) Cache::rememberForever(self::VERSION_KEY, fn () => 1);
    }

    public static function key(string $name): string
    {
        return 'cms.'.self::version().'.'.$name;
    }

    /** @template T @param callable(): T $callback @return T */
    public static function remember(string $name, callable $callback): mixed
    {
        return Cache::remember(self::key($name), 86400, $callback);
    }

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, self::version() + 1);
        IndexNow::markChanged(); // search engines are told within ~10 minutes
    }
}
