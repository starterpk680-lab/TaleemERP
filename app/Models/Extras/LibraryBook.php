<?php

namespace App\Models\Extras;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LibraryBook extends Model
{
    use BelongsToBranch, BelongsToTenant, SoftDeletes;

    protected $fillable = ['accession_no', 'title', 'author', 'isbn', 'publisher', 'category', 'rack', 'copies'];

    protected function casts(): array
    {
        return ['copies' => 'integer'];
    }

    public function issues(): HasMany
    {
        return $this->hasMany(LibraryIssue::class, 'book_id');
    }

    public function openIssues(): HasMany
    {
        return $this->issues()->whereNull('returned_on');
    }
}
