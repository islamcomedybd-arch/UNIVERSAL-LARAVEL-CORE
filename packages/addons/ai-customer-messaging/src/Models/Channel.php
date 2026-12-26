<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use LogicException;
use Universal\Core\Concerns\BelongsToCoreTenant;

final class Channel extends Model
{
    use BelongsToCoreTenant;

    protected $table = 'ai_messaging_channels';

    protected $fillable = ['provider', 'label', 'external_account_id', 'is_enabled', 'settings', 'last_verified_at'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'settings' => 'array', 'last_verified_at' => 'immutable_datetime'];
    }

    public function setCredentials(array $credentials): void
    {
        $this->credentials_ciphertext = Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR));
    }

    public function credentials(): array
    {
        if (! is_string($this->credentials_ciphertext) || $this->credentials_ciphertext === '') {
            return [];
        }

        $decoded = json_decode(Crypt::decryptString($this->credentials_ciphertext), true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'channel_id');
    }
}