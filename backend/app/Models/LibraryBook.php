<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class LibraryBook extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'branch_id', 'title', 'author', 'category', 'isbn', 'total_copies', 'available_copies'];
}
