<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Customer extends Model
{
    protected $fillable = [
        'name',
        'company',
        'phone',
        'email',
        'active',
    ];

    protected $hidden = ['api_key_hash'];

    protected $appends = ['has_api_key'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function clientRequests(): HasMany
    {
        return $this->hasMany(ClientRequest::class);
    }

    public function getHasApiKeyAttribute(): bool
    {
        return $this->api_key_hash !== null;
    }

    /**
     * Issue a fresh help-desk API key, replacing any previous one. Returns
     * the plain key -- it's only ever available at this moment.
     */
    public function regenerateApiKey(): string
    {
        $plain = 'tmk_'.Str::random(48);

        $this->forceFill(['api_key_hash' => self::hashApiKey($plain)])->save();

        return $plain;
    }

    public static function hashApiKey(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function findByApiKey(?string $plain): ?self
    {
        if (! $plain) {
            return null;
        }

        return self::where('api_key_hash', self::hashApiKey($plain))->first();
    }
}
