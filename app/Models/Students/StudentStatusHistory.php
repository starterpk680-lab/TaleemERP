<?php

namespace App\Models\Students;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentStatusHistory extends Model
{
    use BelongsToTenant;

    protected $table = 'student_status_history';

    protected $fillable = ['student_id', 'action', 'from_status', 'to_status', 'details', 'reason', 'effective_on', 'changed_by'];

    protected function casts(): array
    {
        return ['effective_on' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
