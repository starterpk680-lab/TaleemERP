<?php

namespace App\Models\Communication;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\LocalDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Notice extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const AUDIENCES = ['everyone' => 'Everyone', 'staff' => 'Staff only', 'students' => 'Students', 'parents' => 'Parents', 'classes' => 'Selected classes (students & parents)'];

    protected $fillable = ['branch_id', 'title', 'body', 'audience', 'class_ids', 'is_pinned', 'is_urgent', 'publish_on', 'expires_on', 'attachment_id', 'created_by'];

    protected function casts(): array
    {
        return ['class_ids' => 'array', 'is_pinned' => 'boolean', 'is_urgent' => 'boolean', 'publish_on' => 'date', 'expires_on' => 'date', 'notified_at' => 'datetime'];
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'attachment_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Notices for a branch (or all branches). */
    public function scopeForBranch(Builder $q, ?int $branchId): Builder
    {
        return $q->where(fn ($x) => $x->whereNull('branch_id')->when($branchId, fn ($y) => $y->orWhere('branch_id', $branchId)));
    }

    public function scopeLive(Builder $q): Builder
    {
        $today = LocalDate::today()->toDateString();

        return $q->where('publish_on', '<=', $today)->where(fn ($x) => $x->whereNull('expires_on')->orWhere('expires_on', '>=', $today));
    }
}
