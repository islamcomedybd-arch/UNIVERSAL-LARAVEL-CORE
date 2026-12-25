<?php

declare(strict_types=1);

namespace Universal\AiMessaging\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ChannelConfigurationManager
{
    private const PROVIDERS = ['messenger', 'instagram', 'whatsapp', 'telegram', 'website'];

    public function configure(
        int $tenantId,
        string $provider,
        string $label,
        ?string $externalAccountId,
        array $credentials,
        array $settings,
        string $webhookSecret,
    ): int {
        if ($tenantId < 1 || ! in_array($provider, self::PROVIDERS, true)
            || trim($label) === '' || mb_strlen($label) > 120 || strlen($webhookSecret) < 32) {
            throw new InvalidArgumentException('A valid tenant, provider, label and 32-character webhook secret are required.');
        }

        $settings['ai_enabled'] = (bool) ($settings['ai_enabled'] ?? false);
        $settings['follow_up_enabled'] = (bool) ($settings['follow_up_enabled'] ?? false);
        $credentials['webhook_secret'] = $webhookSecret;
        $ciphertext = encrypt(json_encode($credentials, JSON_THROW_ON_ERROR));
        $now = now();

        $existing = DB::table('ai_messaging_channels')
            ->where('tenant_id', $tenantId)
            ->where('provider', $provider)
            ->where('external_account_id', $externalAccountId)
            ->value('id');

        if ($existing !== null) {
            DB::table('ai_messaging_channels')->where('id', $existing)->where('tenant_id', $tenantId)->update([
                'label' => $label,
                'credentials_ciphertext' => $ciphertext,
                'webhook_secret_hash' => hash('sha256', $webhookSecret),
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
                'is_enabled' => false,
                'last_verified_at' => null,
                'updated_at' => $now,
            ]);

            return (int) $existing;
        }

        return (int) DB::table('ai_messaging_channels')->insertGetId([
            'tenant_id' => $tenantId,
            'provider' => $provider,
            'label' => $label,
            'external_account_id' => $externalAccountId,
            'credentials_ciphertext' => $ciphertext,
            'webhook_secret_hash' => hash('sha256', $webhookSecret),
            'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
            'is_enabled' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function enableAfterVerification(int $tenantId, int $channelId): void
    {
        $updated = DB::table('ai_messaging_channels')->where('id', $channelId)
            ->where('tenant_id', $tenantId)->update([
                'is_enabled' => true,
                'last_verified_at' => now(),
                'updated_at' => now(),
            ]);

        if ($updated !== 1) {
            throw new InvalidArgumentException('The channel does not belong to this tenant.');
        }
    }
}