<?php

declare(strict_types=1);

namespace Universal\Core;

use Illuminate\Support\ServiceProvider;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Gate;
use Universal\Core\Audit\AuditLogger;
use Universal\Core\Audit\AuditPayloadSanitizer;
use Universal\Core\Authorization\CoreAccess;
use Universal\Core\Authorization\EnsurePlatformOperator;
use Universal\Core\Authorization\PlatformOperatorAccess;
use Universal\Core\Authorization\PlatformOperatorManager;
use Universal\Core\Authorization\TenantRoleManager;
use Universal\Core\Backup\BackupManager;
use Universal\Core\Security\WebhookSignatureVerifier;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Universal\Core\Extensions\ExtensionArchiveInstaller;
use Universal\Core\Extensions\ExtensionArtifactVerifier;
use Universal\Core\Extensions\ExtensionManager;
use Universal\Core\Extensions\ExtensionManifestReader;
use Universal\Core\Extensions\ExtensionManifestValidator;
use Universal\Core\Integrations\BackupDriverRegistry;
use Universal\Core\Integrations\NotificationChannelRegistry;
use Universal\Core\Integrations\PaymentGatewayRegistry;
use Universal\Core\Licensing\LicenseTokenVerifier;
use Universal\Core\Products\DeploymentMode;
use Universal\Core\Products\ProductManager;
use Universal\Core\Tenancy\EnsureBranch;
use Universal\Core\Tenancy\EnsureTenant;
use Universal\Core\Tenancy\TenantContext;
use Universal\Core\Tenancy\TenantLifecycleManager;
use Universal\Core\Tenancy\TenantInvitationManager;
use Universal\Newspaper\Editorial\EditorialWorkflowManager;

final class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/universal-core.php', 'universal-core');

        $this->app->scoped(TenantContext::class);
        $this->app->scoped(CoreAccess::class);
        $this->app->singleton(PlatformOperatorAccess::class);
        $this->app->singleton(PlatformOperatorManager::class);
        $this->app->scoped(TenantRoleManager::class);
        $this->app->scoped(TenantInvitationManager::class);
        $this->app->scoped(EditorialWorkflowManager::class);
        $this->app->singleton(TenantLifecycleManager::class);
        $this->app->singleton(ExtensionManifestValidator::class);
        $this->app->singleton(ExtensionManifestReader::class);
        $this->app->singleton(ExtensionArchiveInstaller::class);
        $this->app->singleton(ExtensionArtifactVerifier::class, fn (): ExtensionArtifactVerifier => new ExtensionArtifactVerifier(
            (array) config('universal-core.extensions.public_keys', []),
            (int) config('universal-core.extensions.maximum_artifact_bytes', 52428800),
        ));
        $this->app->singleton(ExtensionManager::class);
        $this->app->singleton(ProductManager::class);
        $this->app->singleton(AuditPayloadSanitizer::class);
        $this->app->scoped(AuditLogger::class);
        $this->app->singleton(PaymentGatewayRegistry::class);
        $this->app->singleton(NotificationChannelRegistry::class);
        $this->app->singleton(BackupDriverRegistry::class);
        $this->app->scoped(BackupManager::class);
        $this->app->singleton(WebhookSignatureVerifier::class, fn ($app) => new WebhookSignatureVerifier(
            $app->make(CacheRepository::class),
            (int) config('universal-core.security.webhook_timestamp_tolerance_seconds', 300),
        ));
        $this->app->singleton(DeploymentMode::class, fn (): DeploymentMode => DeploymentMode::from(
            (string) config('universal-core.deployment.mode'),
        ));
        $this->app->singleton(LicenseTokenVerifier::class, fn () => new LicenseTokenVerifier(
            (string) config('universal-core.licensing.public_key', ''),
        ));
    }

    public function boot(): void
    {
        $this->app->make(DeploymentMode::class);

        $this->publishes([
            __DIR__.'/../config/universal-core.php' => config_path('universal-core.php'),
        ], 'universal-core-config');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->app['router']->aliasMiddleware('core.tenant', EnsureTenant::class);
        $this->app['router']->aliasMiddleware('core.branch', EnsureBranch::class);
        $this->app['router']->aliasMiddleware('core.operator', EnsurePlatformOperator::class);

        Gate::define('core.backups.restore', function ($user): bool {
            return $user instanceof MustVerifyEmail
                && $user->hasVerifiedEmail()
                && $this->app->make(PlatformOperatorAccess::class)->allows($user);
        });
    }
}
