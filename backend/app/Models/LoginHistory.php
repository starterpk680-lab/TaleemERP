<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginHistory extends Model
{
    public $timestamps = false;

    protected $table = 'login_history';

    protected $fillable = ['user_id', 'institution_id', 'ip_address', 'user_agent', 'succeeded', 'logged_in_at'];

    protected $casts = [
        'succeeded' => 'boolean',
        'logged_in_at' => 'datetime',
    ];
}
