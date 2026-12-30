<?php

namespace App\Models\Communication;

use App\Core\Tenancy\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MessageBatch extends Model
{
    use BelongsToTenant;

    protected $fillable = ['branch_id', 'title', 'channel', 'source', 'audience', 'total', 'sent', 'failed', 'segments', 'estimated_cost', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['audience' => 'array', 'estimated_cost' => 'float'];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'batch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function refreshCounts(): void
    {
        $c = $this->messages()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $sent = (int) (($c['sent'] ?? 0) + ($c['delivered'] ?? 0) + ($c['manual'] ?? 0));
        $failed = (int) (($c['failed'] ?? 0) + ($c['expired'] ?? 0));
        $pending = (int) (($c['queued'] ?? 0) + ($c['sending'] ?? 0));
        $this->forceFill(['sent' => $sent, 'failed' => $failed, 'status' => $pending ? ($sent + $failed ? 'sending' : 'queued') : 'done'])->save();
    }
}
