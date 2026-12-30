<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Metadata for an uploaded file. The bytes live on a private disk.
 * institution_id NULL = platform file (e.g. platform logo).
 *
 * @property int $id
 * @property string $uuid
 * @property int|null $institution_id
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size_bytes
 */
class StoredFile extends Model
{
    use HasUlids, SoftDeletes;

    protected $table = 'files';

    protected $guarded = ['id'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
