# Extension registry and lifecycle runtime

## Trusted discovery

Extensions are discovered only from configured trusted roots (\`universal-core.extensions.paths\`). Discovery reads \`universal-extension.json\` metadata only. It does not include PHP files, register providers, execute install scripts, or run uploaded migrations. Uploaded ZIP packages must pass \`ExtensionArchiveInstaller\` and be promoted into the private trusted package directory before metadata registration.

## Signed release artifacts

Before any ZIP extraction or promotion into a trusted package root, `Universal\\Core\\Extensions\\ExtensionArchiveInstaller` verifies the detached signature using `Universal\\Core\\Extensions\\ExtensionArtifactVerifier`. The envelope is JSON with exactly `key_id`, `sha256`, and `signature`; `signature` is unpadded base64url Ed25519 over the UTF-8 bytes `key_id + newline + lowercase SHA-256 digest of the complete archive`. Configure trusted public keys by key ID in `universal-core.extensions.public_keys`; the private signing key must stay in the release system and must never be shipped with a product. Set a release-appropriate `UNIVERSAL_CORE_EXTENSION_MAXIMUM_ARTIFACT_BYTES` limit. Installation stages a private verified copy, rejects traversal paths, symlinks, duplicate/case-colliding entries, unsupported filesystems entries, and decompression bombs, then validates the manifest before atomic promotion. It only registers the package as `discovered`; it does not execute package PHP, run migrations, or enable the extension. Unknown keys, malformed envelopes, oversized files, altered archives, and invalid signatures fail closed.

## Manifest v1

A manifest is a JSON object with \`manifest_version\`, reverse-domain \`id\`, \`name\`, \`vendor\`, \`type\` (\`product\` or \`addon\`), semantic \`version\`, Core semver constraint (\`core\`), optional dependency map, optional migration path list, and optional permission list. Addons must declare \`host_product\` and that product as a version-constrained dependency. Unknown fields and unsafe migration paths are rejected.

Example:

\`\`\`json
{
  "manifest_version": 1,
  "id": "acme.inventory",
  "name": "Inventory",
  "vendor": "Acme",
  "type": "product",
  "version": "1.0.0",
  "core": "^0.1",
  "dependencies": {},
  "migrations": ["database/migrations"],
  "permissions": ["inventory.read", "inventory.manage"]
}
\`\`\`

## Lifecycle

- \`register(directory)\`: validate trusted manifest and register metadata as \`discovered\`.
- \`install(id)\`: transition to \`installed\` after required dependencies are installed.
- \`enable(id)\`: transition to \`enabled\` only when dependencies are enabled.
- \`disable(id)\`: reject disabling an extension that has enabled dependents.
- \`uninstall(id)\`: mark uninstalled only when it has no registered dependents. Source code and data are retained.

All state transitions use database transactions and row locks and write an operation record. The manager intentionally does not execute extension PHP, provider registration, or migrations yet. Those require a later signed-artifact, migration-ownership, backup, rollback, and runtime-registration design. PHP extensions are trusted application code, not a security sandbox.
