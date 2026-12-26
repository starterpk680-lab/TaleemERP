<?php

namespace App\Models\Cms;

use App\Core\Audit\Auditable;
use App\Modules\Cms\FlushesWebsiteCache;
use Illuminate\Database\Eloquent\Model;

class CmsFaq extends Model
{
    use Auditable, FlushesWebsiteCache;

    protected $table = 'cms_faqs';

    protected $fillable = ['question', 'answer', 'category', 'on_home', 'is_visible', 'sort_order'];

    protected function casts(): array
    {
        return ['on_home' => 'boolean', 'is_visible' => 'boolean'];
    }
}
