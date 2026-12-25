# Universal Newspaper

An independent digital newspaper and editorial publishing product for Universal Laravel Core.

## Included in this foundation

- Independent product manifest with no dependency on another product or addon.
- Tenant-isolated sections with nested section support.
- Editorial articles with author/editor ownership, SEO metadata, featured-image reference, scheduling and publication lifecycle timestamps.
- Article revisions and tenant-scoped tags.
- Composite tenant-aware foreign keys that prevent cross-tenant section, article, revision and tag relationships.
- Eloquent models using the Core tenant global scope.

## Install boundary

The package is registered through the Core product/extension registry. Its manifest declares the product migration path and permission identifiers. The current Core extension lifecycle records product discovery, installation and activation; automatic execution and rollback of product-owned migrations is a separate Core migration-runner capability and is not claimed by this package.

## Editorial workflow boundary

This PR supplies the persistence and model foundation only. A complete newsroom release still needs permission-enforced editorial transitions (draft, submitted, review, approved, scheduled, published, archived), reporter/editor assignments, media processing, comments/moderation, public article routes, search, RSS/sitemaps, analytics, ad placements, subscriptions, multilingual content and admin/public interfaces.

The product has no runtime dependency on another product. It uses only the shared Core foundation.


## Editorial workflow service

The package provides \`Universal\Newspaper\Editorial\EditorialWorkflowManager\`, registered by the product's own \`NewspaperServiceProvider\` (the Core provider does not depend on Newspaper).

The workflow is permission checked against the active tenant context and records each transition in the Core audit log:

| Action | Required permission | Allowed transition |
|---|---|---|
| Submit | \`newspaper.articles.submit\` | draft/rejected → submitted |
| Review | \`newspaper.articles.review\` | submitted → approved/rejected |
| Schedule | \`newspaper.articles.publish\` | approved → scheduled |
| Publish | \`newspaper.articles.publish\` | approved/scheduled-due → published |
| Archive | \`newspaper.articles.archive\` | published → archived |

Authors can submit only their own articles. A different editor must review; authors cannot approve their own work. Scheduled articles cannot be published before their scheduled timestamp. Invalid transitions and missing permissions are rejected. Each operation locks the tenant-scoped article row and commits its state change and audit event transactionally.

Example:

~~~php
$workflow = app(Universal\Newspaper\Editorial\EditorialWorkflowManager::class);

$workflow->submit($reporter, $articleId);
$workflow->review($editor, $articleId, 'approved', 'Reviewed and fact-checked');
$workflow->schedule($editor, $articleId, now()->addDay());
~~~

The scheduled timestamp is enforced when publishing, but a scheduler/worker that automatically invokes publication for due stories is not included yet. The package also does not expose HTTP controllers or newsroom screens in this foundation PR.
