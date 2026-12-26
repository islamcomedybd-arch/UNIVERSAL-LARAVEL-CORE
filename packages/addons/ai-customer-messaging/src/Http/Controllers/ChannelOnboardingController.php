<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use Universal\AiMessaging\Services\ChannelConfigurationManager;
use Universal\Core\Authorization\CoreAccess;
use Universal\Core\Tenancy\TenantContext;

final class ChannelOnboardingController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly CoreAccess $access,
        private readonly ChannelConfigurationManager $channels,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request, 'ai-messaging.channels.manage');

        $channels = DB::table('ai_messaging_channels')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->get([
                'id', 'provider', 'label', 'external_account_id', 'is_enabled',
                'settings', 'last_verified_at', 'created_at', 'updated_at',
            ])
            ->map(static function (object $channel): array {
                $settings = json_decode($channel->settings ?? '{}', true) ?: [];
                return [
                    'id' => (int) $channel->id,
                    'provider' => $channel->provider,
                    'label' => $channel->label,
                    'external_account_id' => $channel->external_account_id,
                    'is_enabled' => (bool) $channel->is_enabled,
                    'ai_enabled' => (bool) ($settings['ai_enabled'] ?? false),
                    'follow_up_enabled' => (bool) ($settings['follow_up_enabled'] ?? false),
                    'last_verified_at' => $channel->last_verified_at,
                    'created_at' => $channel->created_at,
                ];
            });

        return response()->json(['data' => $channels]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request, 'ai-messaging.channels.manage');
        $data = $request->validate([
            'provider' => ['required', 'string', Rule::in(['messenger', 'instagram', 'whatsapp', 'telegram', 'website'])],
            'label' => ['required', 'string', 'min:2', 'max:120'],
            'external_account_id' => ['nullable', 'string', 'max:190'],
            'credentials' => ['required', 'array', 'max:12'],
            'credentials.*' => ['string', 'max:4096'],
            'settings' => ['sometimes', 'array'],
            'settings.allowed_origins' => ['sometimes', 'array', 'max:20'],
            'settings.allowed_origins.*' => ['string', 'max:512'],
            'settings.ai_enabled' => ['sometimes', 'boolean'],
            'settings.follow_up_enabled' => ['sometimes', 'boolean'],
            'settings.widget_enabled' => ['sometimes', 'boolean'],
        ]);

        $credentials = $data['credentials'];
        $required = match ($data['provider']) {
            'messenger' => ['access_token', 'page_id', 'app_secret'],
            'instagram' => ['access_token', 'instagram_business_account_id', 'app_secret'],
            'whatsapp' => ['access_token', 'phone_number_id', 'app_secret'],
            'telegram' => ['bot_token'],
            'website' => [],
        };
        foreach ($required as $key) {
            if (! is_string($credentials[$key] ?? null) || trim($credentials[$key]) === '') {
                throw ValidationException::withMessages(["credentials.{$key}" => "The {$key} credential is required for this provider."]);
            }
        }

        $settings = $data['settings'] ?? [];
        if ($data['provider'] === 'website') {
            $origins = $settings['allowed_origins'] ?? [];
            if ($origins === []) {
                throw ValidationException::withMessages(['settings.allowed_origins' => 'At least one exact HTTPS website origin is required.']);
            }
            foreach ($origins as $origin) {
                $parts = parse_url($origin);
                if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || ! isset($parts['host'])
                    || isset($parts['user']) || isset($parts['pass']) || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])) {
                    throw ValidationException::withMessages(['settings.allowed_origins' => 'Origins must be exact HTTPS origins without paths, credentials or query strings.']);
                }
            }
            $settings['widget_public_key'] = bin2hex(random_bytes(24));
            $settings['widget_enabled'] = true;
        }

        $setupSecret = bin2hex(random_bytes(32));
        if ($data['provider'] === 'telegram') {
            $credentials['telegram_webhook_secret'] = $setupSecret;
        } elseif ($data['provider'] !== 'website') {
            $credentials['webhook_verify_token'] = bin2hex(random_bytes(32));
        }

        try {
            $channelId = $this->channels->configure(
                $tenantId,
                $data['provider'],
                trim($data['label']),
                $data['external_account_id'] ?? null,
                $credentials,
                $settings,
                $setupSecret,
            );
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['channel' => 'The channel could not be saved. Check for a duplicate provider account and try again.']);
        }

        return response()->json([
            'status' => 'created_disabled',
            'channel_id' => $channelId,
            'provider' => $data['provider'],
            'setup_secret' => $setupSecret,
            'webhook_verify_token' => $credentials['webhook_verify_token'] ?? null,
            'widget_public_key' => $settings['widget_public_key'] ?? null,
            'message' => 'Store the one-time setup values securely. The channel remains disabled until connection verification succeeds.',
        ], 201);
    }

    public function verify(Request $request, int $channel): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request, 'ai-messaging.channels.manage');
        $record = DB::table('ai_messaging_channels')->where('tenant_id', $tenantId)->where('id', $channel)->first();
        abort_if($record === null, 404);

        DB::table('ai_messaging_channels')->where('tenant_id', $tenantId)->where('id', $channel)->update([
            'is_enabled' => false,
            'last_verified_at' => null,
            'updated_at' => now(),
        ]);

        try {
            $credentials = $record->credentials_ciphertext
                ? json_decode(decrypt($record->credentials_ciphertext), true, 512, JSON_THROW_ON_ERROR)
                : [];
            if (! is_array($credentials)) {
                throw new RuntimeException('Credentials are invalid.');
            }

            $details = match ($record->provider) {
                'telegram' => $this->verifyTelegram($credentials),
                'messenger', 'instagram', 'whatsapp' => $this->verifyMeta($record->provider, $credentials),
                'website' => $this->verifyWebsite($record, $credentials),
                default => throw new RuntimeException('Unsupported provider.'),
            };
        } catch (Throwable $exception) {
            return response()->json([
                'status' => 'verification_failed',
                'is_enabled' => false,
                'message' => 'Provider verification failed. Confirm the account, permissions and credentials, then retry.',
            ], 422);
        }

        $this->channels->enableAfterVerification($tenantId, $channel);

        return response()->json([
            'status' => 'verified',
            'is_enabled' => true,
            'last_verified_at' => now()->toISOString(),
            'account' => $details,
        ]);
    }

    private function verifyTelegram(array $credentials): array
    {
        $token = (string) ($credentials['bot_token'] ?? '');
        if (! preg_match('/^[0-9]{5,}:[A-Za-z0-9_-]{20,}$/', $token)) {
            throw new RuntimeException('Invalid Telegram bot token format.');
        }
        $response = Http::acceptJson()->timeout(10)->get("https://api.telegram.org/bot{$token}/getMe");
        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException('Telegram getMe verification failed.');
        }
        $user = $response->json('result', []);
        return ['id' => (string) ($user['id'] ?? ''), 'username' => $user['username'] ?? null];
    }

    private function verifyMeta(string $provider, array $credentials): array
    {
        $version = (string) config('ai-messaging.channels.meta_graph_version', 'v22.0');
        if (! preg_match('/^v[0-9]{1,2}\.[0-9]{1,2}$/', $version)) {
            throw new RuntimeException('Invalid Meta Graph API version.');
        }
        $id = (string) match ($provider) {
            'messenger' => ($credentials['page_id'] ?? ''),
            'instagram' => ($credentials['instagram_business_account_id'] ?? ''),
            'whatsapp' => ($credentials['phone_number_id'] ?? ''),
        };
        $token = (string) ($credentials['access_token'] ?? '');
        if ($id === '' || $token === '') {
            throw new RuntimeException('Meta account identifier or token is missing.');
        }

        $fields = $provider === 'whatsapp' ? 'id,display_phone_number,verified_name' : 'id,name';
        $response = Http::withToken($token)->acceptJson()->timeout(10)
            ->get("https://graph.facebook.com/{$version}/{$id}", ['fields' => $fields]);
        if (! $response->successful() || (string) $response->json('id', '') !== $id) {
            throw new RuntimeException('Meta Graph account verification failed.');
        }

        return [
            'id' => $id,
            'name' => $response->json('name') ?? $response->json('verified_name'),
            'display_phone_number' => $response->json('display_phone_number'),
        ];
    }

    private function verifyWebsite(object $record, array $credentials): array
    {
        $settings = json_decode($record->settings ?? '{}', true) ?: [];
        $origins = (array) ($settings['allowed_origins'] ?? []);
        if ($origins === [] || ! is_string($settings['widget_public_key'] ?? null)
            || strlen($settings['widget_public_key']) < 32) {
            throw new RuntimeException('Website widget origin or public key is missing.');
        }
        return ['allowed_origins' => count($origins), 'widget_ready' => true];
    }

    private function tenantId(Request $request): int
    {
        $tenantId = $this->tenantContext->tenantId();
        abort_if($tenantId === null, 403, 'An authenticated tenant context is required.');
        $member = DB::table('user_tenants')->where('tenant_id', $tenantId)
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->where('status', 'active')->exists();
        abort_unless($member, 403, 'Active tenant membership is required.');
        return (int) $tenantId;
    }

    private function authorize(Request $request, string $permission): void
    {
        abort_unless($request->user() !== null && $this->access->allows($request->user(), $permission), 403,
            'The required tenant permission is missing.');
    }
}
