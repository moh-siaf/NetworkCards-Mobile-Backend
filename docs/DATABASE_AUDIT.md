# Database review — v0.10.0

## Applied

- Card-code uniqueness is now scoped to `package_id`. A code may be reused in a different package, while duplicates inside the same package remain rejected. The migration preserves existing rows and replaces the global unique index with a composite unique index.
- Payment initiation now checks an existing idempotency key before rejecting a non-pending order. Retrying the same request after a successful payment returns the original payment instead of incorrectly failing because the order is already paid.

## Existing schema decisions retained

- Foreign keys use restrictive deletion for financial and sales history.
- Inventory lookup is supported by `(package_id, status, id)`.
- Wallet history is append-oriented and keyed by a unique idempotency key.
- Order totals and item prices are stored as integer minor units; currency is stored with the transaction.
- Sensitive card and withdrawal destination values are encrypted; card hashes are used for duplicate detection.

## Deployment notes

1. Back up MySQL before applying migrations.
2. Run `php artisan migrate --pretend` to inspect the migration SQL, then `php artisan migrate`.
3. Confirm there are no duplicate `(package_id, code_hash)` pairs before deployment. The existing global unique index should already prevent these in the current database.
4. Run the full PHPUnit suite against MySQL/InnoDB before production. SQLite does not validate MySQL row-locking behavior.

## Not claimed as verified

No database migration or integration test was executed in this build environment because Composer dependencies (`vendor/`) are not present. PHP syntax checks are performed on the changed PHP files only.
