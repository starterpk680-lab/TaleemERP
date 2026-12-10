<?php

namespace App\Models;

use App\Core\Audit\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $uuid
 * @property string $institution_name
 * @property string $desired_slug
 * @property string $contact_person
 * @property string $phone
 * @property string $email
 * @property string $status
 */
class InstitutionApplication extends Model
{
    use Auditable, HasUlids;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $guarded = ['id', 'uuid', 'status', 'reviewed_by', 'reviewed_at', 'institution_id'];

    /** @var list<string> */
    protected array $auditExclude = ['user_agent'];

    /** Short, readable reference shown to the applicant (e.g. TE-7KQ2M9XA): the end of the ULID. */
    public function reference(): string
    {
        return 'TE-'.strtoupper(substr((string) $this->uuid, -8));
    }

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function requestedPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'requested_plan_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }
}
