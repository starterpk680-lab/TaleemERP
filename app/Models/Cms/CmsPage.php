<?php

namespace App\Models\Cms;

use App\Core\Audit\Auditable;
use App\Models\StoredFile;
use App\Modules\Cms\FlushesWebsiteCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CmsPage extends Model
{
    use Auditable, FlushesWebsiteCache;

    public const PUBLISHED = 'published';

    public const DRAFT = 'draft';

    protected $table = 'cms_pages';

    protected $fillable = ['slug', 'title', 'meta_title', 'meta_description', 'og_image_id', 'status', 'in_sitemap'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'in_sitemap' => 'boolean'];
    }

    public function sections(): HasMany
    {
        return $this->hasMany(CmsSection::class, 'page_id')->orderBy('sort_order')->orderBy('id');
    }

    public function ogImage(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'og_image_id');
    }

    public function url(): string
    {
        return $this->slug === 'home' ? url('/') : url('/'.$this->slug);
    }

    public function isPublished(): bool
    {
        return $this->status === self::PUBLISHED;
    }
}
