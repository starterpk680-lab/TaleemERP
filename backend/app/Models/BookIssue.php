<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class BookIssue extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'book_id', 'student_id', 'issued_date', 'due_date', 'returned_date', 'late_fine_pkr', 'status'];

    protected $casts = ['issued_date' => 'date', 'due_date' => 'date', 'returned_date' => 'date'];
}
