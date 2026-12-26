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
