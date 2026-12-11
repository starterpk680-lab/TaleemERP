<?php

namespace App\Models\Communication;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A configured SMS / WhatsApp gateway. `config` is encrypted at rest and never sent to the browser in full. */
class MessageProvider extends Model
{
    use BelongsToTenant;

    public const DRIVERS = [
        'http' => 'SMS gateway (HTTP API)',
        'taleem_phone' => 'School phone (TaleemERP SMS Phone app) — recommended',
        'android_gateway' => 'Android phone (SMS Gateway for Android app)',
        'whatsapp_cloud' => 'WhatsApp Business Cloud API',
    ];

    protected $fillable = ['driver', 'name', 'config', 'cost_per_sms', 'is_active'];

    protected $hidden = ['config', 'webhook_token'];

    protected function casts(): array
    {
        return ['config' => 'encrypted:array', 'is_active' => 'boolean', 'cost_per_sms' => 'float', 'last_tested_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $p) {
            $p->uuid ??= (string) Str::uuid();
            $p->webhook_token ??= Str::random(48);
        });
    }

    public function webhookUrl(): string
    {
        return route('webhooks.sms', ['provider' => $this->uuid, 'token' => $this->webhook_token]);
    }

    public function isSms(): bool
    {
        return in_array($this->driver, ['http', 'android_gateway', 'taleem_phone'], true);
    }
}
