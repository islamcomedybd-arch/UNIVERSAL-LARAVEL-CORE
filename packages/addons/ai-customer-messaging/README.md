# AI Customer Messaging & Sales Automation

Independent add-on for tenant-scoped customer messaging, AI-assisted replies, product catalogue answers and consent-based lead follow-ups.

## Unified inbox API

All inbox routes require an authenticated Sanctum session/token and an active Core tenant context. The controller independently verifies that the authenticated user belongs to the selected tenant. Records are always constrained by that tenant.

- `GET /api/ai-messaging/inbox/conversations` — paginated conversation list; optional `status`, `channel_id`, `assigned=mine|unassigned|all`, `q`, and `per_page` filters.
- `GET /api/ai-messaging/inbox/conversations/{id}` — conversation plus paginated message history.
- `POST /api/ai-messaging/inbox/conversations/{id}/assignment` — assign to a tenant member with `user_id`, or `null` to unassign.
- `PATCH /api/ai-messaging/inbox/conversations/{id}/status` — set `open`, `pending`, or `closed`.
- `POST /api/ai-messaging/inbox/conversations/{id}/messages` — send a human reply; sending claims the conversation for the authenticated user and clears any AI processing lease.

The inbox API is a backend integration surface, not a finished browser UI. Host applications should apply their own fine-grained permission policy before exposing these routes to staff roles. Provider-specific delivery windows and template restrictions must be respected by the relevant channel adapter before enabling production sending.

## Existing capabilities

- Tenant-scoped channels, conversations, inbound/outbound messages, catalogue snapshots and follow-up persistence.
- Encrypted provider credentials and disabled-by-default channel onboarding.
- Outbound adapters for Messenger, Instagram, WhatsApp Cloud API, Telegram and Website Chat.
- OpenAI-compatible responder with bounded timeout/token settings and grounded catalogue prompt rules.
- Signed inbound relay endpoint with replay protection.
- Human takeover, duplicate event handling and consent-based follow-up cancellation.

## Production boundaries

Native Meta/Telegram webhook verification and normalization, OAuth onboarding, provider review/permissions, WhatsApp template policy, provider sandbox runs, Website Chat widget delivery/realtime transport, analytics and polished admin UI remain separate integration work. Website Chat currently persists outbound references; it is not a fully delivered widget.


## Website Chat Widget API

The website channel can expose a small embeddable chat client through a public, origin-restricted API. Configure the channel's settings with:

- `widget_enabled: true`
- `widget_public_key: <random public identifier of at least 32 characters>`
- `allowed_origins: ["https://www.example.com"]`

Keep the public key limited to the intended website. The channel must also be enabled after operator verification. The bootstrap endpoint validates the exact browser Origin and public key, then issues a visitor-specific HMAC session token bound to the channel, visitor UUID and 12-hour expiry. Tokens are signed with the host application's `APP_KEY`; keep that key stable and backed up.

Endpoints:

- `GET /api/ai-messaging/widget/{channel}/bootstrap?key={public_key}` — creates or resumes a visitor session (pass `visitor_id` to resume).
- `POST /api/ai-messaging/widget/{channel}/messages` — JSON body: `visitor_id`, `visitor_token`, `message`.
- `GET /api/ai-messaging/widget/{channel}/messages?visitor_id=...&visitor_token=...&after_id=0` — returns up to 50 messages after the cursor.
- `OPTIONS /api/ai-messaging/widget/{channel}/...` — origin-checked browser preflight.

Only configured exact origins are allowed; wildcard origins and credentialed CORS are not used. Visitor tokens cannot be transferred to another visitor or channel and expire after 12 hours. Public widget endpoints are rate limited. Install the embeddable floating chat client with `php artisan vendor:publish --tag=ai-messaging-widget`. Add this snippet to the allowed website (replace the channel ID and public key):

```html
<script defer src="https://YOUR-LMS-DOMAIN/vendor/ai-messaging/ai-messaging-widget.js" data-ai-messaging-channel="CHANNEL_ID" data-ai-messaging-key="YOUR_PUBLIC_WIDGET_KEY" data-title="Customer support" data-label="Chat with us"></script>
```

The browser client uses a Shadow DOM, text-only message rendering, a session-scoped visitor ID, signed visitor sessions and four-second polling. It has no third-party JavaScript dependencies. A dedicated visual theming/customization UI, WebSocket broadcasting, attachment uploads, CAPTCHA/bot scoring and production load testing are not included yet. Polling is used for message retrieval.


## Native provider webhooks

Native callbacks are available at `/api/ai-messaging/channels/{channel}/provider-webhook`.

- **Meta Messenger, Instagram and WhatsApp:** configure encrypted channel credentials `app_secret` and `webhook_verify_token`. Meta's GET subscription handshake checks `hub.mode`, `hub.verify_token` and returns `hub.challenge`. POST callbacks must include a valid `X-Hub-Signature-256` HMAC-SHA256 signature over the exact raw request body. Configure `page_id`, `instagram_business_account_id` or `phone_number_id` to enforce account matching.
- **Telegram:** configure encrypted `telegram_webhook_secret` separately from the bot token. POST callbacks must include the matching `X-Telegram-Bot-Api-Secret-Token` header.

The handler normalizes supported text messages, ignores unsupported event types, prefixes provider message IDs with provider and channel identifiers, and passes inbound events through the existing idempotent tenant-aware orchestrator. It does not accept unsigned callbacks or trust tenant IDs from provider payloads. Configure the provider's callback URL and secret using the provider's official developer console; live account verification and provider-specific permissions remain the operator's responsibility.

Supported inbound event payloads currently include text messages for Messenger, Instagram, WhatsApp Cloud API and Telegram. Media attachments, interactive button/list payloads, delivery/read receipts, provider retry dashboards and account OAuth onboarding are not implemented in this slice.

## Tenant channel onboarding API

The add-on exposes authenticated tenant-admin endpoints (Sanctum + `core.tenant` middleware + the `ai-messaging.channels.manage` permission). Send the selected tenant in the `X-Tenant-ID` request header; membership is rechecked by Core and by the add-on controller:

- `GET /api/ai-messaging/channels` lists only the active tenant's channels and never returns credentials.
- `POST /api/ai-messaging/channels` creates or reconfigures a channel in the disabled state. Provider credentials are encrypted at rest. The response returns a one-time setup secret; store it in a secret manager and do not log it.
- `POST /api/ai-messaging/channels/{id}/verify` performs a live provider check (Telegram `getMe`, Meta Graph account lookup, or exact-origin/widget configuration validation). Only a successful check enables the channel.

Example website channel request:

```json
{
  "provider": "website",
  "label": "Main store website",
  "external_account_id": "shop.example.com",
  "credentials": {},
  "settings": {
    "allowed_origins": ["https://shop.example.com"],
    "ai_enabled": false,
    "follow_up_enabled": false
  }
}
```

Example Telegram channel request:

```json
{
  "provider": "telegram",
  "label": "Store support bot",
  "external_account_id": "store_support_bot",
  "credentials": {"bot_token": "BOT_TOKEN_FROM_BOTFATHER"},
  "settings": {"ai_enabled": false, "follow_up_enabled": false}
}
```

After creation, call the verify endpoint. The generated Telegram webhook secret is returned once as `setup_secret`; configure Telegram's webhook with that secret as the `secret_token` header value. For Meta channels, configure the returned `webhook_verify_token` in the Meta webhook subscription and use the callback URL `/api/ai-messaging/channels/{id}/provider-webhook`. Meta's app secret and access token remain encrypted and are never returned by the list endpoint. Provider account verification requires working credentials and outbound HTTPS access from the host.

Website origins must be exact HTTPS origins (no wildcard, path, query or fragment). The generated `widget_public_key` is returned once; place it in the website widget embed configuration. Do not enable AI or automated follow-ups until the tenant has configured consent, escalation and channel policies.

