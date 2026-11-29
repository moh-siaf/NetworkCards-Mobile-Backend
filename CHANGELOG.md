# Changelog

## 0.28.0
- Strip UTF-8 BOM from CSV headers and reject files with missing or repeated `code` columns.
- Bound configured inventory insert chunk size to a safe range.
- Read upload size limit from the cards configuration.

## 0.27.0
- Added authenticated customer wallet balance and transaction-history read endpoints.

## 0.25.0
- Allow owners to choose whether a newly created package is active or hidden from the public catalog.
- Added a feature test for creating an inactive package.

## 0.24.0
- Made each CSV card import atomic: either every inserted card and the completed import record commit, or all inserted cards roll back.
- Translate concurrent duplicate-file uploads into a validation response using the database unique constraint as the final guard.
- Preserve failed import audit records while rolling back partially inserted inventory.

## 0.23.0
- Standardized mock completion row-lock order to match provider webhook settlement (payment, then order), reducing callback race deadlocks.
- Added service-level validation for mock result values, not relying only on HTTP request validation.
- Added regression coverage for unsupported mock payment results.

## 0.22.0
- Prevent webhook settlement after order reservation expiry; late confirmations require separate payment reconciliation.
- Document the scheduled reservation-expiry command and late-payment reconciliation behavior.
- Added feature coverage for expired webhook, mock failure release, duplicate mock success, and multi-item webhook settlement.

# Changelog

## 0.21.0
- Hardened provider webhook settlement for orders containing multiple order items/networks.
- Validates every item reservation before selling any cards or crediting seller wallets.
- Credits each seller wallet with a per-payment/per-item idempotency key, consistent with mock settlement.
- Sends a sale notification to each affected network owner after the transaction commits.


## 0.19.0
- Added repeatable, high-volume demo database seeder for local testing.
- Added encrypted card fixtures, matching CSV import files, order/payment scenarios, wallet ledger entries, withdrawals, notifications, and auth test codes.
- Updated the default DatabaseSeeder to call DemoDataSeeder.
- Added demo seeding documentation and safe cleanup limited to reserved demo records.

## 0.18.0
- Added account profile and password management endpoints.

## 0.20.0
- Added environment-gated mock payment completion endpoint for local/testing only.
- Mock success settles reserved inventory and seller wallet transactionally; failed/cancelled attempts release reservations.

## 0.26.0
- Replaced demo network names with English network brand-style names.
- Replaced the generic demo description with network-specific Arabic coverage/service descriptions.
- Removed demo-only wording from seeded package descriptions.

## v0.33.0
- When a mock payment fails or is cancelled, cancel all other initiated payment attempts for the same order before releasing its reserved cards.
- Add a feature test to ensure a second payment attempt cannot remain active after the order reservation is cancelled.
