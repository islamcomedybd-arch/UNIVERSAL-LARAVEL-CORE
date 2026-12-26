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


## Channel connection and onboarding API

Authenticated tenant administrators with `ai-messaging.channels.manage` can manage connections. All authenticated channel-management and inbox requests must include the selected tenant in the `X-Tenant-ID` header; the Core `core.tenant` middleware verifies active membership and establishes the request tenant context.

- `GET /api/ai-messaging/channels` — list this tenant's channels and non-secret settings. Credentials and verification tokens are never returned.
- `POST /api/ai-messaging/channels` — configure a provider. The channel is always saved disabled; credentials are encrypted with the host application's `APP_KEY`.
- `POST /api/ai-messaging/channels/{id}/verify-telegram` — calls Telegram `getMe` with a bounded timeout to verify the bot token.
- `POST /api/ai-messaging/channels/{id}/enable` and `disable` — explicit activation/deactivation. Enabling is rejected until verification succeeds.
- Meta providers are verified when Meta completes the GET webhook subscription handshake. The successful handshake records `last_verified_at`; it does not automatically enable the channel.
- Website Chat configuration returns a one-time ownership challenge. Publish its exact token at the returned `/.well-known/universal-ai-messaging-{id}.txt` path on an allowed HTTPS origin, then call `GET /api/ai-messaging/channels/{id}/verify-website?key={widget_public_key}` from that site's browser. The verifier requires an exact configured Origin, disables redirects, and rejects private/reserved DNS destinations.

Provider configuration payloads use `provider`, `label`, optional `external_account_id`, provider-specific `credentials`, and optional `settings`. For example, Telegram requires `credentials.bot_token` and `credentials.telegram_webhook_secret`; Meta channels require the relevant page/business/phone ID, access token, `app_secret`, and `webhook_verify_token`. Website Chat requires `settings.widget_public_key` (at least 32 characters) and exact HTTPS `settings.allowed_origins`. AI and follow-up automation default to off.

This is a secure credential-based onboarding API, not a full OAuth consent flow or visual settings screen. Meta OAuth/app-review onboarding, credential rotation UI, live provider account testing beyond Telegram `getMe`, and a polished admin interface remain follow-up work. Configure Telegram's webhook URL through the Telegram Bot API/provider console after verifying the bot.


## WhatsApp 24-hour customer-service window and templates

The WhatsApp Cloud adapter enforces the customer-service window before sending free-form text. AI and human replies pass the server-recorded latest inbound timestamp; free-form messages are rejected when the 24-hour window is missing, invalid or expired. A caller cannot opt out of this check by selecting a different message source.

Outside the window, send only an approved WhatsApp message template. Human inbox replies may include a `template` object with `name`, `language` and optional Meta template `components`; the template name and language are validated before the provider request. The text field remains required for the internal conversation record but is not sent as a free-form WhatsApp body when a template is selected.

Automated WhatsApp follow-ups run outside the customer-service window and therefore require `settings.whatsapp_follow_up_template` on the channel, for example:

```json
{
  "name": "customer_follow_up",
  "language": "en_US",
  "components": [
    {
      "type": "body",
      "parameters": [
        { "type": "text", "text": "Customer" }
      ]
    }
  ]
}
```

Only configure a template that has been approved in the WhatsApp Business Manager for the connected business/phone number. If no follow-up template is configured, the due follow-up is marked failed and no free-form message is sent. Template approval, locale availability and business-specific policy remain the operator's responsibility; live Meta sandbox verification is still required before production.


## WhatsApp delivery and read receipts

The native WhatsApp webhook handler also consumes `statuses` events. It matches the provider message ID only within the channel's tenant and (when configured) the exact phone-number ID, then updates the outbound message's `delivery_status` and records the latest provider status timestamp/errors in message metadata. Receipt transitions are monotonic: a late `sent` or `delivered` callback cannot downgrade a message already marked `read`; a failure callback cannot overwrite a delivered/read state. Unknown message IDs and unsupported status values are ignored.


## Meta Messenger and Instagram delivery/read receipts

Messenger and Instagram webhook events now process Meta `delivery.mids` and `read.watermark` receipts. Updates are constrained by tenant, channel and customer contact; configured page/business account IDs are matched before processing. Read watermarks update only outbound messages sent before the provider watermark. Status changes are monotonic, so a late delivery callback cannot downgrade a message already marked read.


## Browser unified inbox

The add-on includes a responsive, accessible browser inbox at `/admin/ai-messaging/inbox`. It requires a verified signed-in user and a tenant role with `ai-messaging.inbox.view`. The page lists only active tenant memberships that grant inbox-view permission; the workspace selector switches tenant context. Reply, assignment and status actions are shown only when the corresponding tenant permissions are granted. The page uses the tenant-scoped inbox API and refreshes the conversation list/messages every eight seconds (polling, not WebSockets). Attachments, template selection UI, typing indicators and push notifications are not included in this browser view yet.


## Browser channel settings

Tenant administrators with `ai-messaging.channels.manage` can open `/admin/ai-messaging/channels` to configure Messenger, Instagram, WhatsApp Cloud API, Telegram and Website Chat connections. The screen submits credentials to the protected channel API, lists only non-secret connection state, supports Telegram verification and explicit enable/disable actions, and displays Meta webhook and Website ownership-proof instructions. Secrets are never prefilled or displayed after saving. The page is credential-based setup; it does not implement Meta OAuth consent, provider app review or automatic Telegram `setWebhook` registration.


The browser inbox shows an optional approved-template panel for WhatsApp conversations. Staff can enter the approved template name, language and optional components JSON; the message field is retained as the internal message record. If the 24-hour window has expired, the adapter sends the approved template rather than free-form text. Other providers do not display or accept the WhatsApp template panel.


## Private inbox attachments

The inbox supports internal-only file attachments for staff collaboration. Uploads are tenant- and conversation-scoped, require `ai-messaging.inbox.reply`, and are written beneath a configurable private storage root (default `storage/app/private/ai-messaging`). Downloads require an authenticated active tenant member with `ai-messaging.inbox.view`; there are no public file URLs. The default allowlist is PDF, JPEG, PNG, WebP, TXT, CSV, DOCX and XLSX, with a 10 MB limit. MIME is checked server-side, filenames are replaced with random UUID names, SHA-256 is recorded, and download responses use `nosniff`, private no-store caching and a restrictive content security policy.

**Important boundary:** these files are private internal inbox timeline attachments. This endpoint does not deliver them to Messenger, Instagram, WhatsApp, Telegram or website visitors. Provider-native media ingestion and outbound media delivery require separate adapters and provider policy handling.


## Realtime inbox events

The add-on broadcasts message and internal-attachment timeline changes on private channels named `tenants.{tenantId}.ai-messaging.{conversationId}`. Channel authorization verifies an active tenant membership, active tenant, the `ai-messaging.inbox.view` permission and that the conversation belongs to that tenant. Event payloads contain only tenant, conversation and message IDs plus a change type; clients reload the tenant-scoped inbox API to obtain message data.

Inbound customer messages, AI replies, human replies and internal attachment uploads emit realtime updates. The browser inbox subscribes through the host application's Laravel Echo instance when present. It falls back to periodic refresh when Echo is not loaded. The host application must configure a supported Laravel broadcasting driver (for example Reverb or Pusher-compatible) and load Laravel Echo in its admin layout. The add-on does not provision a websocket server or broadcasting credentials.

For production, configure the host's broadcaster and authorization endpoint in the same session/auth context as the admin panel. The browser subscription uses the tenant ID selected by the inbox page and the selected conversation ID; it never subscribes to a tenant-wide wildcard channel.


## Lead pipeline and sales activity

The add-on provides a tenant-scoped lead pipeline at `/admin/ai-messaging/leads` with stages `new`, `qualified`, `proposal`, `negotiation`, `nurture`, `won` and `lost`. Authorized staff can track estimated value and ISO currency, source, internal notes and stage/value history. Lead list, updates and activity history are exposed through the authenticated inbox API. Permissions are split between `ai-messaging.leads.view` and `ai-messaging.leads.manage`; all reads and writes are scoped to the active tenant and the activity log is retained with the conversation.

The pipeline records operational sales stages and manually entered estimated values. It is not a full CRM forecast: it does not infer revenue, guarantee a conversion, or automatically mark a lead won from payment/order data.

Users with `ai-messaging.analytics.view` also see tenant-scoped lead totals, win rate, open pipeline value grouped by currency, won value grouped by currency, and pending/overdue follow-up counts. Values in different currencies are never combined into one misleading total.

Admin channel, inbox, attachment and lead endpoints use the host application's Laravel session authentication, active tenant middleware and CSRF protection. The add-on does not issue personal access tokens or promise stateless bearer-token access; a host that needs external/mobile API clients must separately configure its supported token-authentication layer.
