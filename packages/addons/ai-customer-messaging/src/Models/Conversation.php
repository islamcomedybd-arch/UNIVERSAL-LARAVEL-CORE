<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Universal\Core\Concerns\BelongsToCoreTenant;

final class Conversation extends Model
{
    use BelongsToCoreTenant;

    protected $table = 'ai_messaging_conversations';
    protected $fillable = ['channel_id', 'external_contact_id', 'customer_name', 'customer_email', 'status', 'assigned_user_id', 'last_message_at', 'last_customer_message_at', 'last_ai_reply_at', 'context'];

    protected function casts(): array
    {
        return ['context' => 'array', 'last_message_at' => 'immutable_datetime', 'last_customer_message_at' => 'immutable_datetime', 'last_ai_reply_at' => 'immutable_datetime'];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id')->latest();
    }
}