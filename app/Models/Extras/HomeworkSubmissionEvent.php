<?php

namespace App\Models\Extras;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in a submission's history (handed in, returned, completed…). */
class HomeworkSubmissionEvent extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['submission_id', 'action', 'user_id', 'note', 'attachments'];

    protected function casts(): array
    {
        return ['attachments' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
