<?php

namespace App\Models\QuestionBank;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A school's saved paper-generator settings (sections, difficulty, versions). */
class PaperTemplate extends Model
{
    use BelongsToTenant;

    protected $table = 'qb_paper_templates';

    protected $fillable = ['name', 'settings', 'created_by'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }
}
