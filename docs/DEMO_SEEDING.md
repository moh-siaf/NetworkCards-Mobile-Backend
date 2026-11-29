# Demo database data

This project includes a repeatable demo seeder for local development and QA.

## Requirements

1. Run all migrations first.
2. Set `APP_KEY` with `php artisan key:generate`.
3. Set `CARD_HASH_KEY` in `.env` to a stable secret of at least 32 characters. Do not change it after cards have been seeded, because card lookup uses HMAC hashes.
4. Use a local/test database only. The seeder replaces records carrying its reserved demo email domain and `demo-` network slugs.

Example `.env` value (replace with your own random secret):

```dotenv
CARD_HASH_KEY=replace-this-with-a-random-secret-at-least-32-characters
```

## Run

Seed demo records only:

```bash
php artisan db:seed --class=DemoDataSeeder
```

Or run the default seeder:

```bash
php artisan db:seed
```

The seeder is repeatable: running it again first removes only the records owned by its reserved demo accounts and demo networks, then recreates the fixture set. It does not truncate unrelated user or business data.

## Dataset

- 5 active network owners.
- 30 active customers and 1 pending-verification customer.
- 10 active networks.
- 50 packages.
- 50 completed card-import records, each with a matching CSV fixture stored on Laravel's local disk.
- 4,000 encrypted card records with HMAC lookup hashes.
- 60 orders covering paid, pending, cancelled, and expired states.
- 60 payment records covering paid, initiated, cancelled, and failed states.
- 5 owner wallets, sale and withdrawal ledger entries, and pending/paid/failed withdrawal examples.
- Customer and owner notifications.
- Email verification and password-reset test codes.

Infrastructure tables such as `cache`, `jobs`, `sessions`, `password_reset_tokens`, and `personal_access_tokens` are intentionally not pre-populated. They are populated by the framework or by actual app activity.

## Demo accounts

All demo accounts use this password:

```text
Test@12345
```

Examples:

- Customer: `customer01@demo.networkcards.test`
- Owners: `owner01@demo.networkcards.test` through `owner05@demo.networkcards.test`
- Pending verification account: `pending@demo.networkcards.test`

Verification test codes:

- `123456` for the pending account's email verification.
- `654321` for `customer01` password-reset flow.

The seeded verification codes expire after 30 days for local testing. Do not use these fixtures or credentials in production.
