<?php

namespace App\Models\Extras;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Event extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const TYPES = ['event' => 'Event', 'holiday' => 'Holiday', 'meeting' => 'Staff meeting', 'ptm' => 'Parent-teacher meeting', 'sports' => 'Sports', 'other' => 'Other'];

    public const AUDIENCES = ['everyone' => 'Everyone', 'staff' => 'Staff', 'students' => 'Students', 'parents' => 'Parents'];

    protected $fillable = ['branch_id', 'title', 'type', 'description', 'starts_on', 'ends_on', 'start_time', 'end_time', 'location', 'audience', 'created_by'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function scopeForBranch(Builder $q, ?int $branchId): Builder
    {
        return $q->where(fn ($x) => $x->whereNull('branch_id')->when($branchId, fn ($y) => $y->orWhere('branch_id', $branchId)));
    }
}
