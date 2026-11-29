# NetworkCards Backend v0.22.0

## v0.22.0 payment settlement update
Provider webhook settlement now validates and settles every order item in one database transaction. Each affected network owner receives the corresponding internal wallet credit and a post-commit sale notification. Wallet ledger idempotency is scoped to the payment and order item to prevent duplicate credits.

A provider webhook received after the order reservation expires is rejected and cannot sell cards or credit seller wallets. Such late confirmations require separate payment reconciliation/refund handling; inventory expiry is processed by the scheduled `orders:expire-reservations` command.

Continue to use the existing setup and API instructions below. Mock payment remains restricted to local/testing environments.

---

# NetworkCards Backend v0.14.0

## Changes
- Added authenticated `GET /api/customer/orders/{order}/cards`.
- The endpoint only returns card codes for orders owned by the authenticated customer whose order status is `paid`.
- Only sold cards attached to the order items are returned. Card codes are decrypted through the Card model accessor; encrypted columns are never serialized.

## Important
- Existing authentication middleware remains required.
- Payment confirmation still depends on a correctly configured provider webhook and signature secret.
- No Laravel runtime or database tests were run in this build environment.


## Authentication v0.15.0

Sanctum personal access tokens are used for the mobile API.

1. Run `composer install` to install `laravel/sanctum`.
2. Ensure `.env` and the database connection are configured.
3. Run `php artisan migrate`.
4. Create an active user through your existing trusted database/seeding workflow.
5. `POST /api/auth/login` accepts `email` and `password` and returns `data.user`, `data.token`.
6. Authenticated endpoints use `auth:sanctum`; send the token as a Bearer token.
7. `GET /api/auth/me` returns the authenticated user; `POST /api/auth/logout` revokes the current token.

This release intentionally does not add registration, OTP, or password-reset endpoints. Those flows need a defined verification and mail/SMS delivery mechanism.


## Authentication email setup (v0.16.0)
Configure a working SMTP mailer in `.env` (`MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`). Then run `php artisan config:clear` and `php artisan migrate`.

Public auth endpoints: `POST /api/auth/register`, `POST /api/auth/verify-email`, `POST /api/auth/password/forgot`, `POST /api/auth/password/reset`, and `POST /api/auth/login`. Registration creates customer accounts only; owner accounts should be created/approved through a trusted administrative workflow.

Verification and reset codes are six digits, hashed in the database, expire in 10 minutes, and are limited to five attempts. Forgot-password responses do not disclose whether an email exists.

## Demo data

For a large local test dataset, configure `APP_KEY` and `CARD_HASH_KEY`, run migrations, then execute `php artisan db:seed`. See `docs/DEMO_SEEDING.md` for demo account credentials, test codes, dataset contents, and safety notes.


### Mock payment (local/testing only)
Set `PAYMENT_MOCK_ENABLED=true` in `.env` and run only with `APP_ENV=local` or `testing`. The customer app can then initiate provider `mock` and submit a simulated `success`, `failed`, or `cancelled` result. This endpoint returns 404 outside local/testing; never enable mock payments in production.


## v0.23.0 payment concurrency note
Mock payment completion and provider webhook settlement now lock payment rows before order rows in the same order. This reduces deadlock risk when callbacks race. Mock result values are also validated inside the service layer.


### v0.24.0 inventory import safety
CSV imports now run their card inserts and completion update in one database transaction. A failed import leaves no partially inserted cards, while its import record is marked failed. Concurrent attempts to import the same file for the same package are rejected by the database uniqueness constraint and returned as a validation error.


### Package visibility
Owners may send `is_active` when creating or updating a package. If omitted during creation, the database default remains `true`. Inactive packages are excluded from the public catalog.
