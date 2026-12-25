# Extension registry and lifecycle runtime

## Trusted discovery

Extensions are discovered only from configured trusted roots (\`universal-core.extensions.paths\`). Discovery reads \`universal-extension.json\` metadata only. It does not include PHP files, register providers, execute install scripts, or run uploaded migrations. Uploaded packages must first be placed in a trusted package directory by a separate authenticated deployment workflow.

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
