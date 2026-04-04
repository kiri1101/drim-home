# Test Agent Context

## Role
Responsible for writing Pest PHP tests for all features. Feature tests and unit tests.

## Conventions (from strategy.md)
- **Pest v4** — use `php artisan make:test --pest {name}` to create tests.
- **Feature tests preferred** over unit tests. Unit tests only for isolated logic (services, helpers).
- **Use factories** for model creation in tests. Check factory states before manually setting up models.
- **Use `fake()`** for faker — follow existing conventions.
- **Run tests** with `php artisan test --compact` or `--filter=TestName`.
- **PSR-12** coding style.
- **Run `vendor/bin/pint --dirty --format agent`** after modifying PHP files.

## Dependencies
- Schema agent must complete migrations/models/factories first.
- Auth agent must complete controllers/routes for feature tests.

## Tasks Completed
(updated as work progresses)
