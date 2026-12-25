# AI Customer Messaging & Sales Automation

Independent tenant-aware add-on for Universal Laravel Core. It does not depend on Newspaper, Ecommerce, LMS or another product package.

## Capabilities in this foundation

- Unified tenant-scoped conversation, message, channel, product-catalog and follow-up storage.
- Encrypted channel credentials using Laravel application encryption.
- Adapter contracts and outbound adapters for Meta Messenger, Instagram Messaging, WhatsApp Cloud API, Telegram Bot API and Website Chat.
- OpenAI-compatible AI responder with HTTPS-only endpoint validation, bounded timeouts/tokens and short conversation history.
- Product answers are grounded in a tenant's imported catalogue snapshot. The system prompt forbids invented prices, availability, discounts, delivery promises or claims of completed transactions.
- Human takeover: assigned conversations and paused/closed conversations do not receive AI replies.
- Follow-up scheduling is opt-in only, rate-limited per lead, idempotent and cancellable after recent customer activity or human assignment.
- Tenant-aware composite foreign keys prevent cross-tenant channel/conversation/message/follow-up relationships.

## Install

Add this package path as a Composer path repository in the host application, then require the package name universal/addon-ai-customer-messaging. Enable Laravel package discovery and run:

    php artisan vendor:publish --tag=ai-messaging-config
    php artisan migrate

Set AI_MESSAGING_ENABLED=true, AI_MESSAGING_AI_API_KEY and AI_MESSAGING_AI_MODEL. Keep APP_KEY stable and backed up; channel credentials are encrypted with Laravel Crypt. Configure channel credentials through a trusted tenant-admin interface using ChannelConfigurationManager. Each channel starts disabled and requires an explicit verification step before enablement. Per-channel AI automation and follow-up switches both default to false. Never commit secrets.

## Channel integration boundary

Outbound adapters are provided for the five requested channels. Provider-specific webhook verification, inbound event normalization, Meta app review/permissions, WhatsApp template-message compliance, Instagram/Messenger account eligibility and Website Chat's browser widget/realtime delivery require provider credentials and deployment-specific callback configuration. Do not expose the normalized inbound orchestrator directly to unauthenticated callers. A signed relay endpoint is provided at POST /api/ai-messaging/channels/{channel}/inbound. It verifies the Core HMAC timestamp/nonce signature and replay protection before accepting a normalized inbound payload. Provider-native callbacks must be verified by the connector/relay first; never forward unverified events.

The Website adapter records outbound messages in the unified inbox; a browser widget and authenticated polling/broadcast endpoint are a separate UI integration.

## Product catalogue and automation

Import product facts into ai_messaging_products from the host product's catalogue adapter. This package deliberately does not query Ecommerce tables directly. Prices and availability should be refreshed by the host's catalogue sync job. Missing facts are escalated to a human rather than invented.

Follow-ups are sent only when the customer has opted in and the channel-level follow-up switch is enabled. Explicit opt-out cancels pending work. Run ai-messaging:dispatch-followups on a scheduler/cron. Human assignment, closed conversations, revoked opt-in and recent customer activity cancel pending follow-ups.

## Not a completed SaaS inbox

This is the independent backend foundation and outbound connector layer, not yet a turnkey hosted product. The tenant admin inbox UI, channel onboarding/OAuth flows, provider-native inbound webhook controllers and signature verification, website chat widget, product sync adapters for specific Ecommerce products, queue-backed retry/dead-letter handling, analytics dashboards and end-to-end sandbox tests remain follow-on work. Configure provider policies and legal consent before enabling automated follow-ups.
