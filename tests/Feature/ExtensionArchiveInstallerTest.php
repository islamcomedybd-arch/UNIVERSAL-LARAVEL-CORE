<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;
use Universal\Core\Extensions\ExtensionArchiveInstaller;
use Universal\Core\Extensions\ExtensionArtifactVerifier;
use Universal\Core\Extensions\ExtensionManager;
use Universal\Core\Extensions\ExtensionManifestValidator;
use ZipArchive;

final class ExtensionArchiveInstallerTest extends TestCase
{
    use RefreshDatabase;

    private string $archivePath;

    private string $installRoot;

    private string $publicKey;

    private string $secretKey;

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('sodium') || ! class_exists(ZipArchive::class)) {
            self::markTestSkipped('The sodium and zip PHP extensions are required for signed archive installer tests.');
        }

        $this->installRoot = storage_path('framework/testing/extensions/'.bin2hex(random_bytes(8)));
        config([
            'universal-core.extensions.install_path' => $this->installRoot,
            'universal-core.extensions.staging_path' => storage_path('framework/testing/extension-staging'),
            'universal-core.extensions.paths' => [
                base_path('packages'),
                $this->installRoot,
            ],
            'universal-core.extensions.public_keys' => [],
            'universal-core.extensions.maximum_artifact_bytes' => 1024 * 1024,
            'universal-core.extensions.maximum_expanded_bytes' => 2 * 1024 * 1024,
            'universal-core.extensions.maximum_file_bytes' => 1024 * 1024,
            'universal-core.extensions.maximum_archive_entries' => 50,
            'universal-core.extensions.maximum_compression_ratio' => 100,
        ]);

        $keyPair = sodium_crypto_sign_keypair();
        $this->publicKey = base64_encode(sodium_crypto_sign_publickey($keyPair));
        $this->secretKey = sodium_crypto_sign_secretkey($keyPair);
        $this->archivePath = tempnam(sys_get_temp_dir(), 'core-extension-zip-');
    }

    protected function tearDown(): void
    {
        if (isset($this->archivePath) && is_file($this->archivePath)) {
            unlink($this->archivePath);
        }

        if (isset($this->installRoot) && is_dir($this->installRoot)) {
            File::deleteDirectory($this->installRoot);
        }

        $stagingRoot = storage_path('framework/testing/extension-staging');
        if (is_dir($stagingRoot)) {
            File::deleteDirectory($stagingRoot);
        }

        parent::tearDown();
    }

    public function test_it_verifies_and_promotes_a_signed_package_without_executing_its_php(): void
    {
        $manifest = $this->manifest();
        $this->createArchive([
            'universal-extension.json' => json_encode($manifest, JSON_THROW_ON_ERROR),
            'bootstrap.php' => '<?php file_put_contents('.var_export(storage_path('framework/testing/plugin-executed'), true).', "yes");',
        ]);

        $installed = $this->installer()->install($this->archivePath, $this->signatureEnvelope());

        self::assertSame('acme.inventory', $installed->id);
        self::assertFileExists($this->installRoot.'/acme.inventory/universal-extension.json');
        self::assertFileExists($this->installRoot.'/acme.inventory/bootstrap.php');
        self::assertFileDoesNotExist(storage_path('framework/testing/plugin-executed'));
        self::assertDatabaseHas('core_extensions', [
            'extension_id' => 'acme.inventory',
            'status' => 'discovered',
            'source_path' => $this->installRoot.'/acme.inventory',
        ]);
    }

    public function test_it_rejects_archive_path_traversal_before_promoting_any_files(): void
    {
        $this->createArchive([
            'universal-extension.json' => json_encode($this->manifest(), JSON_THROW_ON_ERROR),
            '../escape.txt' => 'outside',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The extension archive contains a traversal or non-portable path segment.');

        $this->installer()->install($this->archivePath, $this->signatureEnvelope());
    }

    public function test_it_rejects_modified_archive_bytes_before_extraction(): void
    {
        $this->createArchive([
            'universal-extension.json' => json_encode($this->manifest(), JSON_THROW_ON_ERROR),
        ]);
        $envelope = $this->signatureEnvelope();
        file_put_contents($this->archivePath, 'modified archive');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The extension artifact digest or signing material is invalid.');

        $this->installer()->install($this->archivePath, $envelope);
    }

    public function test_it_rejects_symbolic_links_in_signed_archives(): void
    {
        $zip = new ZipArchive;
        if ($zip->open($this->archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            self::fail('Unable to create fixture ZIP archive.');
        }

        $zip->addFromString('universal-extension.json', json_encode($this->manifest(), JSON_THROW_ON_ERROR));
        $zip->addFromString('linked.php', 'target');
        self::assertTrue($zip->setExternalAttributesName(
            'linked.php',
            ZipArchive::OPSYS_UNIX,
            0120777 << 16,
        ));
        $zip->close();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The extension archive contains a symbolic link or unsupported filesystem entry.');

        $this->installer()->install($this->archivePath, $this->signatureEnvelope());
    }

    private function installer(): ExtensionArchiveInstaller
    {
        return new ExtensionArchiveInstaller(
            new ExtensionArtifactVerifier(['test-release' => $this->publicKey], 1024 * 1024),
            new ExtensionManifestValidator,
            app(ExtensionManager::class),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(): array
    {
        return [
            'manifest_version' => 1,
            'id' => 'acme.inventory',
            'name' => 'Inventory',
            'vendor' => 'Acme',
            'type' => 'product',
            'version' => '1.0.0',
            'core' => '^0.1.0',
            'dependencies' => [],
            'migrations' => [],
            'permissions' => ['inventory.read'],
        ];
    }

    /**
     * @param  array<string, string>  $files
     */
    private function createArchive(array $files): void
    {
        $zip = new ZipArchive;

        if ($zip->open($this->archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            self::fail('Unable to create fixture ZIP archive.');
        }

        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();
    }

    private function signatureEnvelope(): string
    {
        $digest = hash_file('sha256', $this->archivePath);
        $keyId = 'test-release';
        $signature = sodium_crypto_sign_detached($keyId."\n".$digest, $this->secretKey);

        return json_encode([
            'key_id' => $keyId,
            'sha256' => $digest,
            'signature' => rtrim(strtr(base64_encode($signature), '+/', '-_'), '='),
        ], JSON_THROW_ON_ERROR);
    }
}
