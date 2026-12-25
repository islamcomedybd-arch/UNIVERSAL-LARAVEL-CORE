<?php

declare(strict_types=1);

namespace Universal\Core\Extensions;

use JsonException;
use RuntimeException;

final class ExtensionManifestReader
{
    public function __construct(private readonly ExtensionManifestValidator $validator) {}

    public function read(string $directory): ExtensionManifest
    {
        $resolvedDirectory = realpath($directory);
        if ($resolvedDirectory === false || ! is_dir($resolvedDirectory)) {
            throw new RuntimeException('Extension directory does not exist.');
        }

        $trusted = false;
        foreach ((array) config('universal-core.extensions.paths', []) as $root) {
            $resolvedRoot = realpath($root);
            if ($resolvedRoot !== false && ($resolvedDirectory === $resolvedRoot
                || str_starts_with($resolvedDirectory, $resolvedRoot.DIRECTORY_SEPARATOR))) {
                $trusted = true;
                break;
            }
        }
        if (! $trusted) {
            throw new RuntimeException('Extension directory is outside trusted package paths.');
        }

        $manifestPath = $resolvedDirectory.DIRECTORY_SEPARATOR.'universal-extension.json';
        if (! is_file($manifestPath) || is_link($manifestPath)) {
            throw new RuntimeException('A regular universal-extension.json manifest is required.');
        }

        try {
            $data = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Extension manifest contains invalid JSON.', previous: $exception);
        }
        if (! is_array($data) || array_is_list($data)) {
            throw new RuntimeException('Extension manifest must contain a JSON object.');
        }

        return $this->validator->validate($data);
    }
}
