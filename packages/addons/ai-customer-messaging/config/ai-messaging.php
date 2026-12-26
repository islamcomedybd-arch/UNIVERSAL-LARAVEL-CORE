<?php

declare(strict_types=1);

return [
    'enabled' => env('AI_MESSAGING_ENABLED', false),
    'ai' => [
        'driver' => env('AI_MESSAGING_AI_DRIVER', 'openai-compatible'),
        'endpoint' => env('AI_MESSAGING_AI_ENDPOINT', 'https://api.openai.com/v1/chat/completions'),
        'api_key' => env('AI_MESSAGING_AI_API_KEY'),
        'model' => env('AI_MESSAGING_AI_MODEL', 'gpt-4.1-mini'),
        'timeout' => (int) env('AI_MESSAGING_AI_TIMEOUT', 20),
        'max_tokens' => (int) env('AI_MESSAGING_AI_MAX_TOKENS', 500),
    ],
    'channels' => [
        'meta_graph_version' => env('AI_MESSAGING_META_GRAPH_VERSION', 'v22.0'),
        'telegram_api_base' => 'https://api.telegram.org',
        'webchat' => ['enabled' => true],
    ],
    'automation' => [
        'max_followups_per_lead' => 3,
        'minimum_followup_interval_minutes' => 60,
        'default_followup_delay_minutes' => 1440,
        'max_ai_replies_per_conversation_per_hour' => 30,
    ],
];