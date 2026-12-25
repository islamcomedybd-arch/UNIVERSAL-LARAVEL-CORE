# Product activation

The first deployment model supports one selected product per Laravel installation. Product packages use the same validated extension manifest and lifecycle registry as addons.

Inject Universal\Core\Products\ProductManager and call activate($trustedProductDirectory). The manager:

1. Reads and validates the manifest from a configured trusted package root.
2. Rejects addon packages.
3. Locks the singleton platform state row and rejects a second different active product.
4. Registers the product, validates dependency state, and enables it.
5. Persists the selected product ID and activation timestamp.

The active product cannot be uninstalled. Product switching is deliberately not implemented until a safe compatibility and data-isolation transition is designed.

Important: this is product registration and activation, not a complete application installer. It does not create product-specific data, execute product PHP, or run product migrations. Those capabilities require signed release artifacts, migration ownership, pre-upgrade backups, rollback, and install health checks.
