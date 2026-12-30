<?php

namespace App\Models\Marketing;

use Illuminate\Database\Eloquent\Model;

/** A short email or SMS for introducing TaleemERP to a school. {placeholders} are filled per school. */
class MarketingTemplate extends Model
{
    public const KINDS = ['intro' => 'First email', 'follow_up' => 'Follow-up', 'sms' => 'First SMS'];

    /** What can be written in a template, and what it becomes. */
    public const PLACEHOLDERS = [
        '{school}' => 'School name',
        '{name}' => 'Owner or principal (or “Sir/Madam”)',
        '{city}' => 'City',
        '{sender}' => 'Your name (Marketing settings)',
        '{site}' => 'Website address',
    ];

    protected $fillable = ['name', 'kind', 'subject', 'body', 'subject_ur', 'body_ur', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
}
