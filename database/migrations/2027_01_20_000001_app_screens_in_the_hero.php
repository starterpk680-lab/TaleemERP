<?php

use App\Modules\Cms\CmsCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Home page: the sliding phones move into the first screen, in the place of the sample dashboard. The section
 * below it is hidden, not removed: its slides are the ones the hero shows, and are edited there. Nothing happens
 * when the owner chose another picture for the hero.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->swap('dashboard', 'app', false);
    }

    public function down(): void
    {
        $this->swap('app', 'dashboard', true);
    }

    private function swap(string $from, string $to, bool $section): void
    {
        $home = DB::table('cms_pages')->where('slug', 'home')->value('id');
        $hero = DB::table('cms_sections')->where('page_id', $home)->where('type', 'hero')->orderBy('sort_order')->first(['id', 'content']);
        $content = json_decode((string) $hero?->content, true);
        if (! $hero || ($content['visual'] ?? null) !== $from) {
            return;
        }
        DB::table('cms_sections')->where('id', $hero->id)->update(['content' => json_encode([...$content, 'visual' => $to], JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        DB::table('cms_sections')->where('page_id', $home)->where('type', 'app_showcase')->update(['is_visible' => $section, 'updated_at' => now()]);
        CmsCache::flush();
    }
};
