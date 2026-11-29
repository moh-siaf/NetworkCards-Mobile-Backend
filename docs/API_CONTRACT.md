# API contract — v0.11.0

All routes are prefixed with `/api`. Authentication middleware is intentionally left in place but the authentication implementation is deferred for reuse from the existing ecommerce project.

## Customer

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/customer/orders` | Paginated authenticated customer's orders |
| POST | `/customer/orders` | Reserve inventory and create a pending order |
| GET | `/customer/orders/{order}` | Read one of the authenticated customer's orders |
| POST | `/customer/orders/{order}/payments` | Initiate payment; send `Idempotency-Key` header |

Order creation accepts `package_id` and `quantity`. Prices are calculated by the server and copied into `order_items`; client-supplied totals are not trusted. A successful request reserves the requested cards until `expires_at`.

## Network owner

| Method | Endpoint | Purpose |
|---|---|---|
| GET/POST | `/owner/networks` | List/create networks |
| PUT/PATCH/DELETE | `/owner/networks/{network}` | Update/delete owned network |
| GET/POST | `/owner/networks/{network}/packages` | List/create packages under an owned network |
| PUT/PATCH/DELETE | `/owner/networks/{network}/packages/{package}` | Update/delete package |
| POST | `/owner/card-imports` | Import CSV card inventory |
| GET | `/owner/wallet` | Read wallet balance |
| GET | `/owner/wallet/transactions` | Paginated wallet ledger |
| GET/POST | `/owner/wallet/withdrawals` | List/request withdrawals |

Ownership is derived from the authenticated user, never from an owner ID supplied by the client.

## Shared

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/notifications` | Paginated notifications |
| PATCH | `/notifications/{notificationId}/read` | Mark own notification read |
| PATCH | `/notifications/read-all` | Mark own notifications read |
| POST | `/payments/webhooks/{provider}` | Receive signed provider webhook (no user session) |

## Payment webhook requirements

The webhook body is signed with HMAC-SHA256 using the provider-specific secret. The payload must include `payment_id`, `provider_reference`, `status`, `amount`, and `currency`. Amount and currency must exactly match the stored payment. Providers must use stable references; production integration must also verify the provider's server-to-server payment status where the provider supports it.

## Important response semantics

- `401`: unauthenticated protected route.
- `403`: authenticated user does not own the resource or lacks the required account role.
- `404`: resource does not exist or is outside the caller's scope.
- `422`: invalid input, insufficient stock, expired reservation, or invalid state transition.
- Payment callbacks are idempotent for an identical already-confirmed event; conflicting callbacks are rejected.

This document describes the routes implemented in this release. It does not claim that a live payment provider or authentication provider has been connected.


### Local mock payment
- `POST customer/orders/{order}/payments` accepts provider `mock` only when `PAYMENT_MOCK_ENABLED=true` and `APP_ENV` is `local` or `testing`.
- `POST customer/orders/{order}/payments/{payment}/mock-result` accepts `success`, `failed`, or `cancelled` under the same environment gate. Never expose this flow in production.


Package creation accepts optional `is_active` (boolean); when omitted it defaults to `true`. Inactive packages are hidden from the public catalog. Package updates also accept `is_active`.
