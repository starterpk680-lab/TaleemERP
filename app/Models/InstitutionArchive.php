<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A school's backup file: all its data, logins and uploaded files (platform-level, not tenant data). */
class InstitutionArchive extends Model
{
    public const KINDS = ['closed' => 'Made when the school was closed', 'deleted' => 'Made before permanent deletion', 'manual' => 'Made by hand', 'uploaded' => 'Uploaded'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stats' => 'array', 'encrypted' => 'boolean', 'restored_at' => 'datetime'];
    }

    public function path(): ?string
    {
        return $this->file ? storage_path('app/school-archives/'.$this->file) : null;
    }
}
