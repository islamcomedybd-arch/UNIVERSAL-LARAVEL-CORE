<?php

declare(strict_types=1);

namespace Universal\Core\Extensions;

use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

final class ExtensionArchiveInstaller
{
    public function __construct(
        private readonly ExtensionArtifactVerifier $artifactVerifier,
        private readonly ExtensionManifestValidator $manifestValidator,
        private readonly ExtensionManager $manager,
    ) {}

    public function install(string $archivePath, string $signatureEnvelope): ExtensionManifest
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is required to install extension archives.');
        }

        $stagingRoot = (string) config('universal-core.extensions.staging_path');
        $installRoot = (string) config('universal-core.extensions.install_path');
        $this->ensureStorageDirectory($stagingRoot);
        $this->ensureStorageDirectory($installRoot);

        $archiveCopy = $stagingRoot.DIRECTORY_SEPARATOR.bin2hex(random_bytes(16)).'.zip';
        $extractionPath = $stagingRoot.DIRECTORY_SEPARATOR.bin2hex(random_bytes(16));
        $promotedPath = null;
        $promoted = false;
        $zipOpened = false;
        $zip = new ZipArchive;

        try {
            $this->copyUploadedArchive($archivePath, $archiveCopy);
            $this->artifactVerifier->verify($archiveCopy, $signatureEnvelope);

            if ($zip->open($archiveCopy) !== true) {
                throw new RuntimeException('The signed extension artifact is not a readable ZIP archive.');
            }
            $zipOpened = true;

            $entries = $this->inspectArchive($zip);
            $this->extractEntries($zip, $entries, $extractionPath);
            if (! $zip->close()) {
                throw new RuntimeException('The extension ZIP archive could not be closed cleanly.');
            }
            $zipOpened = false;

            $manifestPath = $extractionPath.DIRECTORY_SEPARATOR.'universal-extension.json';
            $manifestContents = file_get_contents($manifestPath);

            if ($manifestContents === false) {
                throw new RuntimeException('The extension archive manifest could not be read.');
            }

            try {
                $manifestData = json_decode($manifestContents, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                throw new RuntimeException('The signed extension manifest contains invalid JSON.', previous: $exception);
            }

            if (! is_array($manifestData) || array_is_list($manifestData)) {
                throw new RuntimeException('The signed extension manifest must be a JSON object.');
            }

            $manifest = $this->manifestValidator->validate($manifestData);
            $promotedPath = $installRoot.DIRECTORY_SEPARATOR.$manifest->id;

            if (file_exists($promotedPath) || is_link($promotedPath)) {
                throw new RuntimeException('An extension with this package ID is already installed; upgrades require the dedicated update workflow.');
            }

            if (! rename($extractionPath, $promotedPath)) {
                throw new RuntimeException('The verified extension archive could not be promoted into the trusted package directory.');
            }
            $promoted = true;

            $this->manager->register($promotedPath);
            $promoted = false;

            return $manifest;
        } catch (\Throwable $exception) {
            if ($zipOpened) {
                $zip->close();
            }

            if ($promoted && $promotedPath !== null && is_dir($promotedPath)) {
                File::deleteDirectory($promotedPath);
            }

            throw $exception;
        } finally {
            if (is_file($archiveCopy) || is_link($archiveCopy)) {
                unlink($archiveCopy);
            }

            if (is_dir($extractionPath)) {
                File::deleteDirectory($extractionPath);
            }
        }
    }

    /**
     * @return list<array{name: string, directory: bool, size: int}>
     */
    private function inspectArchive(ZipArchive $zip): array
    {
        $maximumEntries = (int) config('universal-core.extensions.maximum_archive_entries', 2000);
        $maximumExpandedBytes = (int) config('universal-core.extensions.maximum_expanded_bytes', 268435456);
        $maximumFileBytes = (int) config('universal-core.extensions.maximum_file_bytes', 33554432);
        $maximumCompressionRatio = (int) config('universal-core.extensions.maximum_compression_ratio', 100);

        if ($zip->numFiles < 1 || $zip->numFiles > $maximumEntries) {
            throw new RuntimeException('The extension archive has no files or exceeds the configured entry limit.');
        }

        $entries = [];
        $nodes = [];
        $explicitDirectories = [];
        $nodeNames = [];
        $names = [];
        $expandedBytes = 0;
        $manifestCount = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $rawName = $zip->getNameIndex($index);
            $stat = $zip->statIndex($index);

            if (! is_string($rawName) || $stat === false) {
                throw new RuntimeException('The extension archive contains an unreadable entry.');
            }

            [$name, $directory] = $this->validateEntryName($rawName);
            $normalized = strtolower($name);

            if (isset($names[$normalized])) {
                throw new RuntimeException('The extension archive contains duplicate or case-colliding paths.');
            }
            $names[$normalized] = true;

            $this->assertRegularArchiveEntry($zip, $index, $directory);
            $size = (int) ($stat['size'] ?? -1);
            $compressedSize = (int) ($stat['comp_size'] ?? -1);

            if (
                $size < 0
                || $compressedSize < 0
                || ($directory && ($size !== 0 || $compressedSize !== 0))
                || (! $directory && $size > $maximumFileBytes)
            ) {
                throw new RuntimeException('An extension archive entry exceeds its supported file size.');
            }

            if (! $directory) {
                $expandedBytes += $size;

                if ($expandedBytes > $maximumExpandedBytes) {
                    throw new RuntimeException('The expanded extension archive exceeds the configured size limit.');
                }

                if (($size > 0 && $compressedSize === 0)
                    || ($compressedSize > 0 && $size / $compressedSize > $maximumCompressionRatio)) {
                    throw new RuntimeException('The extension archive exceeds the configured compression ratio.');
                }
            }

            $this->registerArchivePath($name, $directory, $nodes, $explicitDirectories, $nodeNames);

            if ($name === 'universal-extension.json' && ! $directory) {
                $manifestCount++;
            }

            $entries[] = ['name' => $name, 'directory' => $directory, 'size' => $size];
        }

        if ($manifestCount !== 1) {
            throw new RuntimeException('The extension ZIP must contain exactly one root universal-extension.json manifest.');
        }

        return $entries;
    }

    /**
     * @return array{string, bool}
     */
    private function validateEntryName(string $name): array
    {
        $directory = str_ends_with($name, '/');
        $path = $directory ? substr($name, 0, -1) : $name;

        if (
            $path === ''
            || strlen($path) > 240
            || str_contains($path, "\0")
            || str_contains($path, '\\')
            || str_contains($path, ':')
            || preg_match('/[\x00-\x1F\x7F]/', $path)
            || str_starts_with($path, '/')
            || ! preg_match('//u', $path)
        ) {
            throw new RuntimeException('The extension archive contains an unsafe path.');
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_ends_with($segment, '.') || str_ends_with($segment, ' ')) {
                throw new RuntimeException('The extension archive contains a traversal or non-portable path segment.');
            }
        }

        return [$path, $directory];
    }

    private function registerArchivePath(
        string $path,
        bool $directory,
        array &$nodes,
        array &$explicitDirectories,
        array &$nodeNames,
    ): void {
        $segments = explode('/', $path);
        $current = '';

        foreach ($segments as $index => $segment) {
            $current = $current === '' ? $segment : $current.'/'.$segment;
            $key = strtolower($current);
            $isFinal = $index === array_key_last($segments);
            $type = $isFinal ? ($directory ? 'directory' : 'file') : 'directory';

            if (isset($nodes[$key]) && $nodes[$key] !== $type) {
                throw new RuntimeException('The extension archive contains conflicting file and directory paths.');
            }

            if (isset($nodeNames[$key]) && $nodeNames[$key] !== $current) {
                throw new RuntimeException('The extension archive contains case-colliding paths.');
            }

            if ($isFinal && $directory) {
                if (isset($explicitDirectories[$key])) {
                    throw new RuntimeException('The extension archive contains duplicate directory entries.');
                }
                $explicitDirectories[$key] = true;
            } elseif ($isFinal && isset($nodes[$key])) {
                throw new RuntimeException('The extension archive contains duplicate entries.');
            }

            $nodes[$key] = $type;
            $nodeNames[$key] = $current;
        }
    }

    private function assertRegularArchiveEntry(ZipArchive $zip, int $index, bool $directory): void
    {
        $operatingSystem = 0;
        $attributes = 0;

        if (! $zip->getExternalAttributesIndex($index, $operatingSystem, $attributes)) {
            throw new RuntimeException('The extension archive entry filesystem type could not be verified.');
        }

        if ($operatingSystem !== ZipArchive::OPSYS_UNIX) {
            return;
        }

        $fileType = ($attributes >> 16) & 0170000;
        $allowedTypes = [0, 0100000, 0040000];
        $expectedType = $directory ? 0040000 : 0100000;

        if (! in_array($fileType, $allowedTypes, true) || ($fileType !== 0 && $fileType !== $expectedType)) {
            throw new RuntimeException('The extension archive contains a symbolic link or unsupported filesystem entry.');
        }
    }

    private function extractEntries(ZipArchive $zip, array $entries, string $destination): void
    {
        if (! mkdir($destination, 0700, true)) {
            throw new RuntimeException('A private staging directory could not be created.');
        }

        $maximumExpandedBytes = (int) config('universal-core.extensions.maximum_expanded_bytes', 268435456);
        $expandedBytes = 0;

        foreach ($entries as $entry) {
            $target = $destination.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $entry['name']);

            if ($entry['directory']) {
                $this->createDirectory($destination, $target);

                continue;
            }

            $parent = dirname($target);
            $this->createDirectory($destination, $parent);

            $input = $zip->getStream($entry['name']);
            $output = fopen($target, 'xb');

            if ($input === false || $output === false) {
                if (is_resource($input)) {
                    fclose($input);
                }
                if (is_resource($output)) {
                    fclose($output);
                }

                throw new RuntimeException('An extension archive entry could not be opened safely.');
            }

            $fileBytes = 0;

            try {
                while (! feof($input)) {
                    $chunk = fread($input, 8192);

                    if ($chunk === false) {
                        throw new RuntimeException('An extension archive entry could not be read.');
                    }

                    $length = strlen($chunk);
                    $fileBytes += $length;
                    $expandedBytes += $length;

                    if ($fileBytes > (int) config('universal-core.extensions.maximum_file_bytes', 33554432)
                        || $expandedBytes > $maximumExpandedBytes
                        || $fileBytes > $entry['size']) {
                        throw new RuntimeException('An extension archive expanded beyond its validated size limits.');
                    }

                    if ($length > 0 && fwrite($output, $chunk) !== $length) {
                        throw new RuntimeException('An extension archive entry could not be written completely.');
                    }
                }

                if ($fileBytes !== $entry['size']) {
                    throw new RuntimeException('An extension archive entry size did not match its directory metadata.');
                }
            } finally {
                fclose($input);
                fclose($output);
            }

            chmod($target, 0640);
        }

        chmod($destination, 0750);
    }

    private function createDirectory(string $root, string $directory): void
    {
        if (! is_dir($directory) && ! mkdir($directory, 0750, true)) {
            throw new RuntimeException('An extension directory could not be created.');
        }

        $resolvedRoot = realpath($root);
        $resolvedDirectory = realpath($directory);

        if (
            $resolvedRoot === false
            || $resolvedDirectory === false
            || ($resolvedDirectory !== $resolvedRoot
                && ! str_starts_with($resolvedDirectory, $resolvedRoot.DIRECTORY_SEPARATOR))
            || is_link($directory)
        ) {
            throw new RuntimeException('An extension archive path escaped its private staging directory.');
        }
    }

    private function copyUploadedArchive(string $source, string $destination): void
    {
        if (is_link($source) || ! is_file($source) || ! is_readable($source)) {
            throw new RuntimeException('The uploaded extension archive must be a readable regular file.');
        }

        $maximumBytes = (int) config('universal-core.extensions.maximum_artifact_bytes', 52428800);
        $input = fopen($source, 'rb');
        $output = fopen($destination, 'xb');

        if ($input === false || $output === false) {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                fclose($output);
            }

            throw new RuntimeException('The extension archive could not be copied to private staging.');
        }

        try {
            $metadata = fstat($input);

            if ($metadata === false || (($metadata['mode'] & 0170000) !== 0100000)) {
                throw new RuntimeException('The extension archive source is not a regular file.');
            }

            $copiedBytes = stream_copy_to_stream($input, $output, $maximumBytes + 1);

            if ($copiedBytes === false || $copiedBytes < 1 || $copiedBytes > $maximumBytes) {
                throw new RuntimeException('The uploaded extension archive is empty or exceeds the configured size limit.');
            }
        } finally {
            fclose($input);
            fclose($output);
        }

        chmod($destination, 0600);
    }

    private function ensureStorageDirectory(string $directory): void
    {
        $storageRoot = realpath(storage_path());

        if ($storageRoot === false) {
            throw new RuntimeException('The application storage directory is unavailable.');
        }

        if (! is_dir($directory) && ! mkdir($directory, 0750, true)) {
            throw new RuntimeException('The extension storage directory could not be created.');
        }

        $resolvedDirectory = realpath($directory);

        if (
            $resolvedDirectory === false
            || ($resolvedDirectory !== $storageRoot
                && ! str_starts_with($resolvedDirectory, $storageRoot.DIRECTORY_SEPARATOR))
            || is_link($directory)
        ) {
            throw new RuntimeException('The extension storage directory resolves outside application storage.');
        }
    }
}
