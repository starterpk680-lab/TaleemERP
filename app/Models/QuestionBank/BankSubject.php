<?php

namespace App\Models\QuestionBank;

use Illuminate\Database\Eloquent\Model;

/** A subject in the shared list every school's bank uses (English, Mathematics, …). */
class BankSubject extends Model
{
    protected $table = 'qb_subjects';

    protected $fillable = ['name', 'name_ur', 'slug', 'sort_order'];
}
