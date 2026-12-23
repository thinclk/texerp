# Testing

- Framework: PHPUnit via `php artisan test`. Config in `phpunit.xml` (SQLite in-memory, array cache/session).
- `tests/Unit` — pure logic (e.g. `App\Support\FinancialYear`), no framework boot. `tests/Feature` — HTTP, Livewire, Actions with the database.
- `tests/TestCase.php` calls `withoutVite()` so tests never need built assets.
- Use factories; never production data. Each phase adds tests for its Actions, policies and key pages.
- Run before every commit: `php artisan test` and `vendor/bin/pint --test`.
- On Windows use PHP 8.5: `$env:Path="C:\xampp\php85;"+$env:Path`.
- Because tests use SQLite and production uses MySQL, schema-sensitive features get a MySQL run in CI/staging (Phase 01.11).
