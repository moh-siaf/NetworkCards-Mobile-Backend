# v0.34.0

- Added a local/testing-only mock top-up endpoint for the customer wallet.
- Supports demo provider identifiers: Jeeb, One Cash, Flousak, and Jawali.
- Uses a database transaction, wallet row lock, transaction ledger entry, and Idempotency-Key.
- Endpoint is unavailable unless PAYMENT_MOCK_ENABLED=true and APP_ENV is local/testing.

This is demo credit only, not a real integration with any payment provider.
