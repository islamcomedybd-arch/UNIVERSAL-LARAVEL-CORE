# Shared payment and notification contracts

Core provides provider-neutral contracts and typed messages. Product packages own checkout, invoicing, retries, reconciliation, and user preferences; Core does not implement a merchant checkout.

## Payments

Payment amounts are integer minor currency units, never floating-point values. Currency is a three-letter uppercase ISO code. Return URLs must use HTTPS. A gateway adapter implements PaymentGateway and must verify webhook signatures, replay protection, event identity, amount, currency, and reference before reporting a valid event. Product services must still enforce idempotency and reconcile provider status before marking an order paid.

Register adapters in the universal-core.integrations.payments config map as trusted container class names. The registry checks the interface and that the adapter's key matches the configured key. Never accept adapter class names from a request or uploaded manifest.

## Notifications

A channel implements NotificationChannel and returns an explicit accepted/failure result. Register trusted adapters in universal-core.integrations.notifications. Delivery retries, queue policy, templates, consent, and provider-specific rate limits belong to the owning product or a later shared delivery service.

No real payment or notification provider is bundled in this contract-only stage.
