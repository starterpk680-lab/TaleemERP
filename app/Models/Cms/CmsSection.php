<?php

namespace App\Models\Cms;

use App\Modules\Cms\FlushesWebsiteCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CmsSection extends Model
{
    use FlushesWebsiteCache;

    protected $table = 'cms_sections';

    protected $fillable = ['page_id', 'type', 'content', 'sort_order', 'is_visible'];

    protected function casts(): array
    {
        return ['content' => 'array', 'is_visible' => 'boolean'];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(CmsPage::class, 'page_id');
    }
}
