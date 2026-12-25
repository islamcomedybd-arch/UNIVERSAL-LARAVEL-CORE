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

The package declares its migration path in the product manifest and registers it with Laravel through `NewspaperServiceProvider::loadMigrationsFrom`. When installed as a Composer package with Laravel package discovery enabled, `php artisan migrate` runs the product migration. The Core signed-ZIP extension lifecycle remains staged/discovery-only until the shared product migration runner is implemented; uploading a ZIP does not execute code or run migrations.

## Editorial workflow boundary

This PR supplies the persistence and model foundation only. A complete newsroom release still needs permission-enforced editorial transitions (draft, submitted, review, approved, scheduled, published, archived), reporter/editor assignments, media processing, comments/moderation, public article routes, search, RSS/sitemaps, analytics, ad placements, subscriptions, multilingual content and admin/public interfaces.

The product has no runtime dependency on another product. It uses only the shared Core foundation.


## Editorial workflow service

The package provides `Universal\Newspaper\Editorial\EditorialWorkflowManager`, registered by the product's own `NewspaperServiceProvider` (the Core provider does not depend on Newspaper).

The workflow is permission checked against the active tenant context and records each transition in the Core audit log:

| Action | Required permission | Allowed transition |
|---|---|---|
| Submit | `newspaper.articles.submit` | draft/rejected → submitted |
| Review | `newspaper.articles.review` | submitted → approved/rejected |
| Schedule | `newspaper.articles.publish` | approved → scheduled |
| Publish | `newspaper.articles.publish` | approved/scheduled-due → published |
| Archive | `newspaper.articles.archive` | published → archived |

Authors can submit only their own articles. A different editor must review; authors cannot approve their own work. Scheduled articles cannot be published before their scheduled timestamp. Invalid transitions and missing permissions are rejected. Each operation locks the tenant-scoped article row and commits its state change and audit event transactionally.

Example:

~~~php
$workflow = app(Universal\Newspaper\Editorial\EditorialWorkflowManager::class);

$workflow->submit($reporter, $articleId);
$workflow->review($editor, $articleId, 'approved', 'Reviewed and fact-checked');
$workflow->schedule($editor, $articleId, now()->addDay());
~~~

The scheduled timestamp is enforced when publishing, but a scheduler/worker that automatically invokes publication for due stories is not included yet. The package also does not expose HTTP controllers or newsroom screens in this foundation PR.


## Public publishing queries

The package also exposes `Universal\Newspaper\PublicSite\PublicNewsQuery` for public read models. It is registered by the Newspaper provider and supports latest stories, featured stories, active-section filtering, title/subtitle/excerpt search, slug lookup and bounded RSS item collections.

Every public query requires an active tenant context and returns only records with `status = published`, a non-null `published_at` not later than the current time, and an active section. Article Eloquent global scopes continue to enforce tenant isolation. Page sizes and RSS limits are bounded to prevent unbounded result sets.

This is a query service only: public HTTP routes, HTML templates, RSS XML serialization, canonical URL generation, sitemap generation, cache invalidation and search indexing remain separate integration tasks.


## Newsroom web interface

The Newspaper package registers its own web routes and Blade views through `NewspaperServiceProvider`. The authenticated newsroom is available under `/newsroom` after the product package is installed and discovered by Composer.

- `GET /newsroom/select-tenant` lists only active tenant memberships for the signed-in user.
- `POST /newsroom/select-tenant` validates membership and stores the selected tenant in the authenticated session.
- `GET /newsroom` displays a tenant-scoped editorial desk with status filtering and permission-aware actions.
- `GET/POST /newsroom/articles` creates drafts; `GET/PUT /newsroom/articles/{article}/edit` edits drafts and rejected stories.
- Updates preserve the previous article content in the revision table.
- Submit, review, schedule, publish and archive routes delegate to the permission-enforced workflow service.

The package uses its own `newspaper.tenant` middleware for browser sessions because ordinary browser navigations cannot attach the Core API's `X-Tenant-ID` header. Each request revalidates the selected tenant's active membership before setting the scoped Core tenant context. Route permission middleware then checks the Core RBAC permission for the requested action.

The web UI is a functional newsroom workspace, not a complete public newspaper website. Public tenant/domain resolution, public article pages, RSS XML output, sitemap, media upload integration, comments, ad inventory, subscription/paywall and multilingual UI remain future product work.
