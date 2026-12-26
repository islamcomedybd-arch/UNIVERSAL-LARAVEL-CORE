<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Universal\AiMessaging\Contracts\InboundMessage;
use Universal\AiMessaging\Services\CustomerMessageOrchestrator;

final class WebsiteWidgetController
{
    public function bootstrap(Request $request, int $channel): JsonResponse
    {
        $record = $this->websiteChannel($channel);
        $origin = $this->validatedOrigin($request, $record);
        abort_if($origin === null, 403, 'This website origin is not allowed.');
        $data = $request->validate([
            'key' => ['required', 'string', 'max:190'],
            'visitor_id' => ['sometimes', 'uuid'],
        ]);
        $settings = json_decode($record->settings ?? '[]', true) ?: [];
        abort_unless(hash_equals((string) $settings['widget_public_key'], $data['key']), 401, 'Invalid widget public key.');
        $visitorId = $data['visitor_id'] ?? (string) Str::uuid();
        $expiresAt = now()->addHours(12)->timestamp;
        $token = $this->issueToken($channel, $visitorId, $expiresAt);

        return $this->withCors(response()->json([
            'channel_id' => $channel,
            'visitor_id' => $visitorId,
            'visitor_token' => $token,
            'expires_at' => $expiresAt,
            'poll_interval_ms' => 4000,
        ]), $origin);
    }

    public function preflight(Request $request, int $channel): Response
    {
        $record = $this->websiteChannel($channel);
        $origin = $this->validatedOrigin($request, $record);
        abort_if($origin === null, 403, 'This website origin is not allowed.');

        return response('', Response::HTTP_NO_CONTENT)
            ->header('Access-Control-Allow-Origin', $origin)
            ->header('Vary', 'Origin')
            ->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Content-Type')
            ->header('Access-Control-Max-Age', '600');
    }

    public function send(Request $request, int $channel, CustomerMessageOrchestrator $orchestrator): JsonResponse
    {
        $record = $this->websiteChannel($channel);
        $origin = $this->validatedOrigin($request, $record);
        abort_if($origin === null, 403, 'This website origin is not allowed.');

        $data = $request->validate([
            'visitor_id' => ['required', 'uuid'],
            'visitor_token' => ['required', 'string', 'max:2048'],
            'message' => ['required', 'string', 'min:1', 'max:4000'],
        ]);
        abort_unless($this->verifyToken($channel, $data['visitor_id'], $data['visitor_token']), 401, 'The widget session is invalid or expired.');

        $result = $orchestrator->receive(new InboundMessage(
            (int) $record->tenant_id,
            $channel,
            $data['visitor_id'],
            trim($data['message']),
            'website:'.$data['visitor_id'].':'.Str::uuid(),
        ));

        return $this->withCors(response()->json($result, Response::HTTP_ACCEPTED), $origin);
    }

    public function messages(Request $request, int $channel): JsonResponse
    {
        $record = $this->websiteChannel($channel);
        $origin = $this->validatedOrigin($request, $record);
        abort_if($origin === null, 403, 'This website origin is not allowed.');

        $data = $request->validate([
            'visitor_id' => ['required', 'uuid'],
            'visitor_token' => ['required', 'string', 'max:2048'],
            'after_id' => ['sometimes', 'integer', 'min:0'],
        ]);
        abort_unless($this->verifyToken($channel, $data['visitor_id'], $data['visitor_token']), 401, 'The widget session is invalid or expired.');

        $conversation = DB::table('ai_messaging_conversations')
            ->where('tenant_id', $record->tenant_id)
            ->where('channel_id', $channel)
            ->where('external_contact_id', $data['visitor_id'])
            ->first();

        if ($conversation === null) {
            return $this->withCors(response()->json(['data' => []]), $origin);
        }

        $messages = DB::table('ai_messaging_messages')
            ->where('tenant_id', $record->tenant_id)
            ->where('conversation_id', $conversation->id)
            ->where('id', '>', (int) ($data['after_id'] ?? 0))
            ->orderBy('id')
            ->limit(50)
            ->get(['id', 'direction', 'message_type', 'body', 'created_at']);

        return $this->withCors(response()->json(['data' => $messages]), $origin);
    }

    private function websiteChannel(int $channel): object
    {
        $record = DB::table('ai_messaging_channels')
            ->where('id', $channel)
            ->where('provider', 'website')
            ->where('is_enabled', true)
            ->first();

        abort_if($record === null, 404, 'Website chat channel not found.');

        $settings = json_decode($record->settings ?? '[]', true) ?: [];
        abort_unless((bool) ($settings['widget_enabled'] ?? false), 404, 'Website chat widget is disabled.');
        abort_unless(is_string($settings['widget_public_key'] ?? null) && strlen($settings['widget_public_key']) >= 32, 503, 'Website chat widget is not configured.');

        return $record;
    }

    private function validatedOrigin(Request $request, object $channel): ?string
    {
        $origin = $request->headers->get('Origin');
        if (! is_string($origin) || $origin === '' || strlen($origin) > 512) {
            return null;
        }

        $parts = parse_url($origin);
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            || ! isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['path']) && $parts['path'] !== ''
            || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        $normalized = strtolower($parts['scheme']).'://'.strtolower($parts['host'])
            .(isset($parts['port']) ? ':'.$parts['port'] : '');
        $settings = json_decode($channel->settings ?? '[]', true) ?: [];
        $allowed = array_map(
            static fn ($value): string => rtrim(strtolower(trim((string) $value)), '/'),
            (array) ($settings['allowed_origins'] ?? []),
        );

        return in_array($normalized, $allowed, true) ? $normalized : null;
    }

    private function issueToken(int $channel, string $visitor, int $expiresAt): string
    {
        $payload = json_encode(['c' => $channel, 'v' => $visitor, 'e' => $expiresAt], JSON_THROW_ON_ERROR);
        $encoded = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
        return $encoded.'.'.$this->signature($encoded);
    }

    private function verifyToken(int $channel, string $visitor, string $token): bool
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || ! hash_equals($this->signature($parts[0]), $parts[1])) {
            return false;
        }

        $payload = base64_decode(strtr($parts[0], '-_', '+/'), true);
        if (! is_string($payload)) {
            return false;
        }
        $claims = json_decode($payload, true);
        return is_array($claims)
            && (int) ($claims['c'] ?? 0) === $channel
            && is_string($claims['v'] ?? null)
            && hash_equals($visitor, $claims['v'])
            && is_int($claims['e'] ?? null)
            && $claims['e'] >= now()->timestamp
            && $claims['e'] <= now()->addHours(12)->timestamp + 60;
    }

    private function signature(string $encodedPayload): string
    {
        $key = (string) config('app.key');
        abort_if($key === '', 503, 'Application encryption key is not configured.');
        return hash_hmac('sha256', 'ai-messaging-widget:'.$encodedPayload, $key);
    }

    private function withCors(JsonResponse $response, string $origin): JsonResponse
    {
        return $response->header('Access-Control-Allow-Origin', $origin)
            ->header('Vary', 'Origin')
            ->header('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Content-Type');
    }
}
