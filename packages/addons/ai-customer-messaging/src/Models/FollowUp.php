<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Universal\Core\Concerns\BelongsToCoreTenant;

final class FollowUp extends Model
{
    use BelongsToCoreTenant;

    protected $table = 'ai_messaging_followups';
    protected $fillable = ['conversation_id', 'due_at', 'status', 'attempts', 'idempotency_key', 'last_error', 'sent_at'];

    protected function casts(): array
    {
        return ['due_at' => 'immutable_datetime', 'sent_at' => 'immutable_datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }
}