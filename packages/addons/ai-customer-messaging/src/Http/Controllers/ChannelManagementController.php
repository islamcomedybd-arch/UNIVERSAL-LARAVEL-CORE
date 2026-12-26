<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Universal\AiMessaging\Services\ChannelConfigurationManager;
use Universal\Core\Authorization\CoreAccess;
use Universal\Core\Tenancy\TenantContext;

final class ChannelManagementController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly CoreAccess $access,
        private readonly ChannelConfigurationManager $configuration,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request);
        $channels = DB::table('ai_messaging_channels')
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->get([
                'id', 'provider', 'label', 'external_account_id', 'is_enabled',
                'settings', 'last_verified_at', 'created_at', 'updated_at',
            ])
            ->map(function (object $channel): array {
                $settings = json_decode((string) ($channel->settings ?? '{}'), true) ?: [];

                return [
                    'id' => (int) $channel->id,
                    'provider' => $channel->provider,
                    'label' => $channel->label,
                    'external_account_id' => $channel->external_account_id,
                    'is_enabled' => (bool) $channel->is_enabled,
                    'is_verified' => $channel->last_verified_at !== null,
                    'last_verified_at' => $channel->last_verified_at,
                    'settings' => [
                        'ai_enabled' => (bool) ($settings['ai_enabled'] ?? false),
                        'follow_up_enabled' => (bool) ($settings['follow_up_enabled'] ?? false),
                        'widget_enabled' => (bool) ($settings['widget_enabled'] ?? false),
                        'allowed_origins' => array_values(array_filter((array) ($settings['allowed_origins'] ?? []), 'is_string')),
                    ],
                    'created_at' => $channel->created_at,
                    'updated_at' => $channel->updated_at,
                ];
            });

        return response()->json(['data' => $channels]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request);
        $data = $request->validate([
            'provider' => ['required', 'string', Rule::in(['messenger', 'instagram', 'whatsapp', 'telegram', 'website'])],
            'label' => ['required', 'string', 'max:120'],
            'external_account_id' => ['nullable', 'string', 'max:190'],
            'credentials' => ['sometimes', 'array'],
            'credentials.page_access_token' => ['required_if:provider,messenger', 'nullable', 'string', 'max:8192'],
            'credentials.instagram_access_token' => ['required_if:provider,instagram', 'nullable', 'string', 'max:8192'],
            'credentials.access_token' => ['required_if:provider,whatsapp', 'nullable', 'string', 'max:8192'],
            'credentials.app_secret' => ['required_if:provider,messenger,instagram,whatsapp', 'nullable', 'string', 'max:512'],
            'credentials.webhook_verify_token' => ['required_if:provider,messenger,instagram,whatsapp', 'nullable', 'string', 'min:16', 'max:255'],
            'credentials.page_id' => ['required_if:provider,messenger', 'nullable', 'string', 'max:190'],
            'credentials.instagram_business_account_id' => ['required_if:provider,instagram', 'nullable', 'string', 'max:190'],
            'credentials.phone_number_id' => ['required_if:provider,whatsapp', 'nullable', 'string', 'max:190'],
            'credentials.bot_token' => ['required_if:provider,telegram', 'nullable', 'string', 'max:512'],
            'credentials.telegram_webhook_secret' => ['required_if:provider,telegram', 'nullable', 'string', 'min:32', 'max:256'],
            'settings' => ['sometimes', 'array'],
            'settings.ai_enabled' => ['sometimes', 'boolean'],
            'settings.follow_up_enabled' => ['sometimes', 'boolean'],
            'settings.widget_enabled' => ['sometimes', 'boolean'],
            'settings.whatsapp_follow_up_template' => ['sometimes', 'array'],
            'settings.whatsapp_follow_up_template.name' => ['required_with:settings.whatsapp_follow_up_template', 'string', 'regex:/^[a-z0-9_]{1,512}$/'],
            'settings.whatsapp_follow_up_template.language' => ['required_with:settings.whatsapp_follow_up_template', 'string', 'regex:/^[a-z]{2,3}(?:_[A-Z]{2})?$/'],
            'settings.whatsapp_follow_up_template.components' => ['sometimes', 'array', 'max:10'],
            'settings.whatsapp_follow_up_template.components.*' => ['array'],
            'settings.widget_public_key' => ['required_if:provider,website', 'nullable', 'string', 'min:32', 'max:128'],
            'settings.allowed_origins' => ['required_if:provider,website', 'array', 'min:1', 'max:20'],
            'settings.allowed_origins.*' => ['required', 'url', 'max:255'],
        ]);

        $provider = $data['provider'];
        $externalId = $data['external_account_id'] ?? match ($provider) {
            'messenger' => $data['credentials']['page_id'] ?? null,
            'instagram' => $data['credentials']['instagram_business_account_id'] ?? null,
            'whatsapp' => $data['credentials']['phone_number_id'] ?? null,
            default => null,
        };

        if (in_array($provider, ['messenger', 'instagram', 'whatsapp'], true) && ! $externalId) {
            throw ValidationException::withMessages(['external_account_id' => 'An external account identifier is required.']);
        }

        $settings = $data['settings'] ?? [];
        if (isset($settings['whatsapp_follow_up_template']) && $provider !== 'whatsapp') {
            throw ValidationException::withMessages(['settings.whatsapp_follow_up_template' => 'WhatsApp templates can only be configured on a WhatsApp channel.']);
        }
        if ($provider === 'website') {
            $origins = array_values(array_unique($settings['allowed_origins'] ?? []));
            foreach ($origins as $origin) {
                $parts = parse_url($origin);
                if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['port'])
                    || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                    || isset($parts['query']) || isset($parts['fragment'])) {
                    throw ValidationException::withMessages(['settings.allowed_origins' => 'Each allowed origin must be an exact HTTP(S) origin without credentials, path, query or fragment.']);
                }
                if (isset($parts['path']) && $parts['path'] !== '') {
                    throw ValidationException::withMessages(['settings.allowed_origins' => 'Allowed origins must not include a path.']);
                }
            }
            $settings['allowed_origins'] = $origins;
            $settings['widget_enabled'] = false;
            $settings['website_verification_token'] = Str::random(48);
            $externalId = parse_url($origins[0], PHP_URL_HOST) ?: 'website-channel-'.$tenantId;
        }

        $settings['ai_enabled'] = (bool) ($settings['ai_enabled'] ?? false);
        $settings['follow_up_enabled'] = (bool) ($settings['follow_up_enabled'] ?? false);
        $credentials = $data['credentials'] ?? [];
        $id = $this->configuration->configure(
            $tenantId,
            $provider,
            $data['label'],
            $externalId,
            $credentials,
            $settings,
            Str::random(64),
        );

        $response = ['status' => 'configured_disabled', 'data' => $this->safeChannel($tenantId, $id)];
        if ($provider === 'website') {
            $response['website_verification'] = [
                'token' => $settings['website_verification_token'],
                'file_path' => '/.well-known/universal-ai-messaging-'.$id.'.txt',
                'instructions' => 'Publish the token as the exact contents of the indicated HTTPS file on one allowed origin, then call the public verification endpoint.',
            ];
        }
        return response()->json($response, 201);
    }

    public function verifyWebsite(Request $request, int $channel): JsonResponse
    {
        $record = DB::table('ai_messaging_channels')->where('id', $channel)->where('provider', 'website')->first();
        abort_if($record === null, 404, 'Website channel not found.');
        $settings = json_decode((string) ($record->settings ?? '{}'), true) ?: [];
        $origin = (string) $request->header('Origin', '');
        $key = (string) $request->query('key', '');
        $token = (string) ($settings['website_verification_token'] ?? '');
        abort_unless($token !== '' && $key !== '' && hash_equals((string) ($settings['widget_public_key'] ?? ''), $key), 401);
        abort_unless(in_array($origin, (array) ($settings['allowed_origins'] ?? []), true), 403, 'This browser origin is not allowed.');

        $parts = parse_url($origin);
        abort_unless(is_array($parts) && ($parts['scheme'] ?? '') === 'https' && ! empty($parts['host'])
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['port']), 403);
        abort_unless($this->isPublicHost((string) $parts['host']), 403, 'The verification host must resolve only to public IP addresses.');
        $url = rtrim($origin, '/').'/.well-known/universal-ai-messaging-'.$channel.'.txt';
        try {
            $response = Http::timeout(6)->connectTimeout(3)->withOptions(['allow_redirects' => false])->get($url);
        } catch (ConnectionException) {
            return response()->json(['status' => 'verification_failed'], 422);
        }
        abort_unless($response->successful() && hash_equals($token, trim($response->body())), 422, 'The website ownership challenge did not match.');

        DB::table('ai_messaging_channels')->where('id', $channel)->update([
            'last_verified_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['status' => 'verified']);
    }

    public function verifyTelegram(Request $request, int $channel): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request);
        $record = $this->ownedChannel($tenantId, $channel, 'telegram');
        $credentials = $this->decryptCredentials($record->credentials_ciphertext);
        $token = (string) ($credentials['bot_token'] ?? '');
        abort_if($token === '', 422, 'A Telegram bot token is required.');

        try {
            $response = Http::acceptJson()->timeout(8)->connectTimeout(4)
                ->get('https://api.telegram.org/bot'.$token.'/getMe');
        } catch (ConnectionException) {
            return response()->json(['status' => 'verification_failed', 'message' => 'Telegram could not be reached.'], 422);
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            return response()->json(['status' => 'verification_failed', 'message' => 'Telegram rejected the bot credentials.'], 422);
        }

        DB::table('ai_messaging_channels')->where('tenant_id', $tenantId)->where('id', $channel)
            ->update(['last_verified_at' => now(), 'updated_at' => now()]);

        return response()->json(['status' => 'verified', 'bot' => [
            'id' => $response->json('result.id'),
            'username' => $response->json('result.username'),
            'first_name' => $response->json('result.first_name'),
        ]]);
    }

    public function enable(Request $request, int $channel): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request);
        $record = $this->ownedChannel($tenantId, $channel);
        abort_if($record->last_verified_at === null, 409, 'Verify the provider connection before enabling this channel.');

        $settings = json_decode((string) ($record->settings ?? '{}'), true) ?: [];
        if ($record->provider === 'website') {
            abort_unless(! empty($settings['widget_public_key']) && ! empty($settings['allowed_origins']), 409, 'Configure the website widget key and allowed origins first.');
            $settings['widget_enabled'] = true;
            DB::table('ai_messaging_channels')->where('tenant_id', $tenantId)->where('id', $channel)
                ->update(['settings' => json_encode($settings, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        }

        $this->configuration->enableAfterVerification($tenantId, $channel);

        return response()->json(['status' => 'enabled', 'data' => $this->safeChannel($tenantId, $channel)]);
    }

    public function disable(Request $request, int $channel): JsonResponse
    {
        $tenantId = $this->tenantId($request);
        $this->authorize($request);
        $this->ownedChannel($tenantId, $channel);
        DB::table('ai_messaging_channels')->where('tenant_id', $tenantId)->where('id', $channel)
            ->update(['is_enabled' => false, 'updated_at' => now()]);

        return response()->json(['status' => 'disabled']);
    }

    private function safeChannel(int $tenantId, int $channel): array
    {
        $record = $this->ownedChannel($tenantId, $channel);
        $settings = json_decode((string) ($record->settings ?? '{}'), true) ?: [];

        return [
            'id' => (int) $record->id,
            'provider' => $record->provider,
            'label' => $record->label,
            'external_account_id' => $record->external_account_id,
            'is_enabled' => (bool) $record->is_enabled,
            'is_verified' => $record->last_verified_at !== null,
            'last_verified_at' => $record->last_verified_at,
            'settings' => [
                'ai_enabled' => (bool) ($settings['ai_enabled'] ?? false),
                'follow_up_enabled' => (bool) ($settings['follow_up_enabled'] ?? false),
                'widget_enabled' => (bool) ($settings['widget_enabled'] ?? false),
                'allowed_origins' => array_values(array_filter((array) ($settings['allowed_origins'] ?? []), 'is_string')),
            ],
        ];
    }

    private function ownedChannel(int $tenantId, int $channel, ?string $provider = null): object
    {
        $query = DB::table('ai_messaging_channels')->where('tenant_id', $tenantId)->where('id', $channel);
        if ($provider !== null) {
            $query->where('provider', $provider);
        }
        $record = $query->first();
        abort_if($record === null, 404, 'Channel not found.');

        return $record;
    }

    private function isPublicHost(string $host): bool
    {
        $addresses = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $addresses[] = $host;
        } else {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            foreach (is_array($records) ? $records : [] as $record) {
                if (isset($record['ip'])) {
                    $addresses[] = $record['ip'];
                }
                if (isset($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }

        if ($addresses === []) {
            return false;
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }

    private function decryptCredentials(string $ciphertext): array
    {
        try {
            $value = json_decode(decrypt($ciphertext), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(422, 'Stored channel credentials could not be decrypted.');
        }

        abort_unless(is_array($value), 422, 'Stored channel credentials are invalid.');

        return $value;
    }

    private function tenantId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user !== null, 401);
        $tenantId = $this->tenantContext->tenantId();
        abort_if($tenantId === null, 403, 'An authenticated tenant context is required.');
        $member = DB::table('user_tenants')->where('tenant_id', $tenantId)
            ->where('user_id', $user->getAuthIdentifier())->where('status', 'active')->exists();
        abort_unless($member, 403, 'Active tenant membership is required.');

        return (int) $tenantId;
    }

    private function authorize(Request $request): void
    {
        abort_unless($this->access->allows($request->user(), 'ai-messaging.channels.manage'), 403, 'Channel management permission is required.');
    }
}
