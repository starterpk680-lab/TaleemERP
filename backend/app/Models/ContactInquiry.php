<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactInquiry extends Model
{
    protected $fillable = ['name', 'email', 'phone', 'institution_name', 'requested_plan_slug', 'subject', 'message', 'status'];
}
