<?php

namespace App\Models\Cms;

use App\Core\Audit\Auditable;
use App\Models\StoredFile;
use App\Modules\Cms\FlushesWebsiteCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CmsTestimonial extends Model
{
    use Auditable, FlushesWebsiteCache;

    protected $table = 'cms_testimonials';

    protected $fillable = ['name', 'role', 'institution', 'city', 'quote', 'photo_id', 'rating', 'is_visible', 'sort_order'];

    protected function casts(): array
    {
        return ['is_visible' => 'boolean', 'rating' => 'integer'];
    }

    public function photo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'photo_id');
    }
}
