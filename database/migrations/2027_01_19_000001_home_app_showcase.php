<?php

use App\Modules\Cms\AppShowcase;
use App\Modules\Cms\CmsCache;
use App\Modules\Cms\SectionTypes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Home page: sliding phones with the app's screens, right after the hero. A new installation gets it
 * from the starter content. Everything on the page stays; the section can be hidden or changed in
 * Super Admin → Website.
 */
return new class extends Migration
{
    public function up(): void
    {
        $home = DB::table('cms_pages')->where('slug', 'home')->value('id');
        if (! $home || DB::table('cms_sections')->where('page_id', $home)->where('type', 'app_showcase')->exists()) {
            return;
        }
        $hero = DB::table('cms_sections')->where('page_id', $home)->where('type', 'hero')->orderBy('sort_order')->value('sort_order');
        $at = $hero === null ? (int) DB::table('cms_sections')->where('page_id', $home)->min('sort_order') : $hero + 1;
        DB::table('cms_sections')->where('page_id', $home)->where('sort_order', '>=', $at)->increment('sort_order');
        DB::table('cms_sections')->insert([
            'page_id' => $home, 'type' => 'app_showcase', 'content' => json_encode(SectionTypes::sanitize('app_showcase', AppShowcase::content()), JSON_UNESCAPED_UNICODE),
            'sort_order' => $at, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        CmsCache::flush();
    }

    public function down(): void
    {
        $home = DB::table('cms_pages')->where('slug', 'home')->value('id');
        DB::table('cms_sections')->where('page_id', $home)->where('type', 'app_showcase')->delete();
        CmsCache::flush();
    }
};
