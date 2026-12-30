<?php

namespace App\Modules\Cms;

/** Any change to this model rebuilds the cached public website. */
trait FlushesWebsiteCache
{
    public static function bootFlushesWebsiteCache(): void
    {
        static::saved(fn () => CmsCache::flush());
        static::deleted(fn () => CmsCache::flush());
    }
}
