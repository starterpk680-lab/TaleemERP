<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportTicketReply extends Model
{
    protected $fillable = ['ticket_id', 'user_id', 'message', 'is_internal_note'];

    protected $casts = ['is_internal_note' => 'boolean'];
}
