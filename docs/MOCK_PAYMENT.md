# Mock payment flow

Mock payment is a local/testing-only flow. It never contacts a wallet provider and never debits real customer funds.

## Enable

Set `APP_ENV=local` and `PAYMENT_MOCK_ENABLED=true` in `.env`, then clear cached configuration (`php artisan config:clear`). The API deliberately returns 404 for mock initiation/completion in production or when the flag is disabled.

## Flow

1. Authenticated customer creates an order. Reserved cards are held until `expires_at`.
2. App calls `POST /api/customer/orders/{order}/payments` with `provider: mock` and an `Idempotency-Key` header.
3. Test UI submits `POST /api/customer/orders/{order}/payments/{payment}/mock-result` with `result` set to `success`, `failed`, or `cancelled`.
4. On success, Laravel locks the order/payment/reserved cards, validates inventory, marks cards sold, marks the order/payment paid, and credits the network owner's internal wallet with an idempotent ledger transaction.
5. On failure/cancellation, Laravel marks the payment terminal, cancels the order, and releases its reserved cards.

The mock endpoint must never be enabled in production. Real wallet integration remains a separate provider adapter and must rely on authenticated provider confirmation/webhooks, not client claims.
