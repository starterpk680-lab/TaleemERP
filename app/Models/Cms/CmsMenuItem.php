<?php

namespace App\Models\Cms;

use App\Modules\Cms\FlushesWebsiteCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CmsMenuItem extends Model
{
    use FlushesWebsiteCache;

    public const LOCATIONS = [
        'header' => 'Header',
        'footer_platform' => 'Footer · Platform',
        'footer_solutions' => 'Footer · Solutions',
        'footer_company' => 'Footer · Company',
        'footer_legal' => 'Footer · Legal',
    ];

    protected $table = 'cms_menu_items';

    protected $fillable = ['location', 'parent_id', 'label', 'url', 'icon', 'description', 'new_tab', 'is_visible', 'sort_order'];

    protected function casts(): array
    {
        return ['new_tab' => 'boolean', 'is_visible' => 'boolean'];
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }
}
