<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Universal\Core\Concerns\BelongsToCoreTenant;

final class Message extends Model
{
    use BelongsToCoreTenant;

    protected $table = 'ai_messaging_messages';
    protected $fillable = ['conversation_id', 'direction', 'provider_message_id', 'message_type', 'body', 'metadata', 'delivery_status', 'sent_at'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'sent_at' => 'immutable_datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }
}