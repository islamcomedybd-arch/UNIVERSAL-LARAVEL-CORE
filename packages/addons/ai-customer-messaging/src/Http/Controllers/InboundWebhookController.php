<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Universal\Core\Security\WebhookSignatureVerifier;
use Universal\AiMessaging\Contracts\InboundMessage;
use Universal\AiMessaging\Services\CustomerMessageOrchestrator;

final class InboundWebhookController
{
    public function __invoke(
        Request $request,
        int $channel,
        WebhookSignatureVerifier $verifier,
        CustomerMessageOrchestrator $orchestrator,
    ): JsonResponse {
        $channelRecord = DB::table('ai_messaging_channels')
            ->where('id', $channel)
            ->where('is_enabled', true)
            ->first();

        if ($channelRecord === null || ! is_string($channelRecord->credentials_ciphertext)) {
            return response()->json(['message' => 'Channel not found.'], Response::HTTP_NOT_FOUND);
        }

        $credentials = json_decode(decrypt($channelRecord->credentials_ciphertext), true, 512, JSON_THROW_ON_ERROR);
        $secret = (string) ($credentials['webhook_secret'] ?? '');
        $rawBody = $request->getContent();

        $verified = $verifier->verify(
            'ai-messaging.channel.'.$channelRecord->id,
            $rawBody,
            (string) $request->header('X-AI-Messaging-Timestamp', ''),
            (string) $request->header('X-AI-Messaging-Nonce', ''),
            (string) $request->header('X-AI-Messaging-Signature', ''),
            $secret,
        );

        if (! $verified) {
            return response()->json(['message' => 'Invalid webhook signature.'], Response::HTTP_UNAUTHORIZED);
        }

        $data = $request->validate([
            'contact_id' => ['required', 'string', 'max:190'],
            'text' => ['required', 'string', 'max:4000'],
            'message_id' => ['nullable', 'string', 'max:190'],
            'customer_name' => ['nullable', 'string', 'max:190'],
            'follow_up_opt_in' => ['sometimes', 'boolean'],
            'follow_up_opt_out' => ['sometimes', 'boolean'],
        ]);

        $result = $orchestrator->receive(new InboundMessage(
            (int) $channelRecord->tenant_id,
            (int) $channelRecord->id,
            $data['contact_id'],
            $data['text'],
            $data['message_id'] ?? null,
            $data['customer_name'] ?? null,
            (bool) ($data['follow_up_opt_in'] ?? false),
            (bool) ($data['follow_up_opt_out'] ?? false),
        ));

        return response()->json($result, Response::HTTP_ACCEPTED);
    }
}