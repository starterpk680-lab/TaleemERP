<?php

namespace App\Models\Extras;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LibraryIssue extends Model
{
    use BelongsToTenant;

    protected $fillable = ['book_id', 'borrower_type', 'borrower_id', 'issued_on', 'due_on', 'returned_on', 'fine', 'note', 'issued_by', 'returned_by'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'due_on' => 'date', 'returned_on' => 'date', 'fine' => 'float'];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(LibraryBook::class, 'book_id')->withoutGlobalScope('branch')->withTrashed();
    }
}
