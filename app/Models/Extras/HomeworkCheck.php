<?php

namespace App\Models\Extras;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class HomeworkCheck extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['done' => 'Done', 'late' => 'Done late', 'not_done' => 'Not done'];

    protected $fillable = ['homework_id', 'student_id', 'status', 'remark', 'checked_by'];
}
