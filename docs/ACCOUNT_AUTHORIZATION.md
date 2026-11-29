# Account type authorization

- `customer` accounts may use `/api/customer/*` endpoints.
- `owner` accounts may use `/api/owner/*` endpoints.
- Both authenticated account types may use shared notifications.
- Public catalog and payment webhook routes remain outside account middleware.
- Account type is checked by Laravel middleware; client-side navigation guards are not a security boundary.

Run the feature tests with:

```bash
php artisan test --filter=AccountTypeAuthorizationTest
```
