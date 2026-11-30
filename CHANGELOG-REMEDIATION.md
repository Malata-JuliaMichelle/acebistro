# Ace Bistro SCMS — Backend Remediation Changelog

This document records every problem identified in the Ace Bistro Supply Chain Management System (`core/Scms/`, `database/scms/`, `templates/scms/`, `tests/`), the remediation applied in each phase, the before/after test results, the exact git commits, setup/execution commands, and an honest list of items unverified locally or intentionally deferred per specification.

All HTML templates (`*.html`), URL routes, and form field names defined in `docs/BACKEND-HANDOFF.md` remain unchanged, and the underlying GFH platform (`core/`) was preserved intact.

---

## Commit Summary

| Phase | Commit | Summary | Before Tests | After Tests |
| :--- | :--- | :--- | :--- | :--- |
| **Baseline** | `6a6d58c` | `chore: record pre-remediation SCMS baseline` | — | `220` (`98` unit + `122` db), `26,374` assertions |
| **Phase 1** | `ecb0674` | `feat(scms): phase 1 enforce PostgreSQL-only connection and 503 on failure` | `220` | `221` (`99` unit + `122` db), `26,382` assertions |
| **Phase 2** | `c1f5a89` | `feat(scms): phase 2 move schema to Migrator and require explicit random-password demo seed` | `221` | `222` (`100` unit + `122` db), `26,396` assertions |
| **Phase 3** | `91f9b13` | `feat(scms): phase 3 migrate to native dates, booleans, FKs, checks, indexes, and sequences` | `222` | `223` (`101` unit + `122` db), `26,430` assertions |
| **Phase 4** | `6f1c081` | `feat(scms): phase 4 add FOR UPDATE row locking, deadlock retries, and concurrency test` | `223` | `225` (`103` unit + `122` db), `26,443` assertions (`20/20` concurrency runs) |
| **Phase 5** | `a8fd583` | `refactor(scms): phase 5 split domain services/renderers under 500 lines and use Decimal math` | `225` | `226` (`104` unit + `122` db), `26,485` assertions |
| **Phase 6** | `2bf3e40` | `docs(scms): phase 6 integrate platform services and document architecture and user gap` | `226` | `226` (`104` unit + `122` db), `26,485` assertions |
| **Phase 7** | `4657b49` | `test(scms): phase 7 add per-domain database test suite and GitHub Actions CI` | `226` | `232` (`95` unit + `137` db), `26,868` assertions (`20/20` concurrency runs) |

Zero tests were skipped (`0` skips, `0` warnings, `0` failures) across all post-phase runs.

---

## Phase-by-Phase Problems & Fixes

### Setup & Baseline (`6a6d58c`)
- **Environment**: Configured PHP `8.2.12` (`pdo_pgsql`, `pgsql`, `sodium`, `gd`, `mbstring`, `dom`, `xml`), PHPUnit `11.5.58`, and PostgreSQL roles (`01_create_roles.sql`) + `*_test` databases (`gfh_core_test`, `gfh_org_test`, `ace_bistro_scms_test`) via `02_prepare_database.sql`.
- **Baseline Observation**: `ScmsBackendTest` previously tested against SQLite `:memory:` and MySQL (`assertSame('mysql', $driver)`), masking PostgreSQL type and concurrency issues.

### Phase 1 — One Database, No Fallback (`ecb0674`)
- **Problems**:
  1. `ScmsDatabase` supported MySQL (`mysql:...`), PostgreSQL, and SQLite (`sqlite:...`), and silently fell back to creating/opening a local `storage/scms.sqlite` file whenever `SCMS_DB_URL` was missing or unreachable.
  2. `storage/scms.sqlite` was tracked on disk and not ignored in `.gitignore`.
  3. `ScmsBackendTest` asserted `'mysql'` and ran against SQLite/MySQL instead of PostgreSQL rolled-back transactions.
- **Fixes**:
  1. Deleted `storage/scms.sqlite` and added `storage/scms.sqlite` and `storage/*.sqlite*` to `.gitignore`.
  2. Rewrote `core/Scms/ScmsDatabase.php` to parse `SCMS_DB_URL` via `Gfh\Core\Database\ConnectionString::parse()` and connect strictly to PostgreSQL via `Gfh\Core\Database\Database::connect()`. Any missing DSN or `PDOException` throws `HttpException(503, 'service_unavailable', ...)`, rendered as HTTP `503` by the platform `ErrorHandler` with zero fallback.
  3. Removed all MySQL/SQLite paths and comments from `.env.example`, `start-server.bat`, and `database/scms/migrations/0001_scms_schema.sql`.
  4. Updated `ScmsBackendTest` to assert `'pgsql'` and run inside rolled-back transactions on `ace_bistro_scms_test`.

### Phase 2 — Real Migrations, No Auto-Seed (`c1f5a89`)
- **Problems**:
  1. Every web request ran `ensureMigratedAndSeeded()` / `execSqlFile()` inside `ScmsDatabase`, executing DDL (`CREATE TABLE IF NOT EXISTS`) and auto-seeding demo rows on live HTTP traffic.
  2. `database/scms/seeds/0001_scms_seed.sql` inserted 7 demo accounts sharing a single hardcoded bcrypt hash (`password123`), creating a critical credential vulnerability if deployed.
  3. No CLI path existed to migrate SCMS via `bin/migrate.php`, seed demo data explicitly via `bin/seed.php`, or bootstrap the first SCMS admin via `bin/create-user.php`.
- **Fixes**:
  1. Deleted `ensureMigratedAndSeeded()` and `execSqlFile()` from `core/Scms/ScmsDatabase.php`; HTTP requests never execute DDL or seed SQL.
  2. Registered `ScmsDatabase::migrationSet()` (`scope = 'scms'`, `database/scms/migrations`) in `core/Console/MigrateCommand.php` (`php bin/migrate.php --scms` and `--all`).
  3. Removed `user_account` inserts and the shared bcrypt hash from `database/scms/seeds/0001_scms_seed.sql` (and fixed a latent `ON CONFLICT (item_id, ingredient_id)` typo on `MNU-14` to `ON CONFLICT (item_id)`).
  4. Created `core/Scms/ScmsDemoSeeder.php` and wired `php bin/seed.php scms-demo [--force]` in `core/Console/SeedCommand.php`: refuses to run when `APP_ENV=production` without `--force` (exit code `1`), generates 7 unique random passwords (`random_bytes` + `password_hash`), and prints them once to stdout.
  5. Extended `core/Console/CreateUserCommand.php` with `--scms --username=... --name="..." [--role=admin] (--generate-password | --password-env=VAR)` for initial admin provisioning.

### Phase 3 — Proper PostgreSQL Schema (`91f9b13`)
- **Problems**:
  1. Dates and timestamps (`received_on`, `expiry_date`, `order_date`, `expected_date`, `occurred_at`, `ordered_at`, `created_at`, `locked_until`, `last_login_at`, etc.) were stored as `VARCHAR(30)` / `VARCHAR(40)`.
  2. Boolean flags (`is_active`, `is_archived`, `is_enabled`, `availability`) were stored as `INTEGER` (`0`/`1`).
  3. Five foreign keys were missing (`inventory_batch.po_id`, `inventory_transaction.po_id`, `inventory_transaction.user_id`, `purchase_order.created_by`, `customer_order.user_id`), and FK/filter/sort columns lacked indexes.
  4. Tables lacked `CHECK` constraints for non-negative prices/quantities, signed ledger movements, and date ordering (`expiry_date >= received_on`).
  5. Record IDs were generated in PHP using race-prone `SELECT MAX(...) + 1` (`nextId()`).
- **Fixes**:
  1. Authored data-preserving migration `database/scms/migrations/0002_proper_schema.sql` (tested on populated `0001` databases):
     - Converted all 7 `INTEGER` flags to native `BOOLEAN`.
     - Converted all 13 date/timestamp `VARCHAR` columns to `DATE` or `TIMESTAMPTZ` (normalizing blank `expected_date` strings to `NULL`).
     - Added all 5 missing foreign keys (`fk_inventory_batch_po`, `fk_inventory_transaction_po`, `fk_inventory_transaction_user`, `fk_purchase_order_created_by`, `fk_customer_order_user`).
     - Added `CHECK` constraints enforcing `>= 0` quantities/costs/prices, valid status/role/type enumerations, signed `inventory_transaction.quantity` rules per movement type, `expiry_date >= received_on`, and `expected_date >= order_date`.
     - Added 24 indexes across all foreign keys and list filter/sort columns.
     - Created 13 PostgreSQL sequences (`scms_*_seq`) initialized from existing rows via `setval()`, replacing `MAX()+1` ID generation with `nextval()`.

### Phase 4 — Concurrency Safety (`6f1c081`)
- **Problems**:
  1. Read-then-write stock and order mutations read balances without row locks, allowing concurrent requests to deduct the same batch twice or double-cancel/double-receive orders.
  2. Serialization/deadlock conflicts (`SQLSTATE` `40001` / `40P01`) were not retried.
- **Fixes**:
  1. Updated `ScmsDatabase::transaction()` to catch transient PostgreSQL concurrency states `40001` (`serialization_failure`) and `40P01` (`deadlock_detected`), roll back cleanly, and retry up to 3 times.
  2. Added `SELECT ... FOR UPDATE` locking in ascending `ingredient_id` order (`ORDER BY ingredient_id ASC FOR UPDATE`) and FIFO batch expiry order (`ORDER BY expiry_date ASC, batch_id ASC FOR UPDATE`) across all mutating flows: `stockIn`, `stockDeduction` (`stock_out` & `wastage`), `stockCount`, `receivePurchaseOrder`, `recordOrder` (POS multi-ingredient recipe deduction), `cancelPurchaseOrder`, and `cancelOrder`.
  3. Added negative-stock prevention in both service validation and database `CHECK (remaining_qty >= 0)` constraint.
  4. Built a true two-connection barrier-synchronized worker (`tests/Support/scms_concurrent_deduct_worker.php`) and test (`testTwoSimultaneousConnectionsDeductingSharedStockGiveOneSuccessAndOneCleanError`) where two distinct PostgreSQL backends simultaneously deduct `2.000 kg` from a `3.000 kg` batch: verified 1 success, 1 clean refusal, and `1.000 kg` remaining across **20 consecutive runs (`20/20 PASS`)**.

### Phase 5 — Split Large Files & Decimal Math (`a8fd583`)
- **Problems**:
  1. `core/Scms/ScmsService.php` (~1,950 lines) and `core/Scms/ScmsPageRenderer.php` (~2,100 lines) were monolithic classes far exceeding 500 lines.
  2. ~43 floating-point casts (`(float)`, `floatval`) were used on money and stock/recipe quantities, risking IEEE-754 rounding drift.
  3. Repeated HTML widgets (status badges, user edit dialog) were concatenated inline rather than rendered via `Gfh\Core\View\View`.
- **Fixes**:
  1. Created `core/Scms/Support/ScmsMoneyQty.php` wrapping `Gfh\Core\Support\Decimal` (centavos scale `2`, stock thousandths scale `3`, recipe ten-thousandths scale `4`) and eliminated **all** `(float)` / `floatval` usage across `core/Scms/` and `templates/scms/`.
  2. Split `ScmsService.php` (`331`-line facade) into 7 focused classes under `core/Scms/Service/` (`ScmsRepositorySupport`, `AuthAndUserService`, `InventoryDomainService`, `StockMovementService`, `MenuAndOrderService`, `ProcurementDomainService`, `SettingsDomainService` — every file `< 440` lines).
  3. Split `ScmsPageRenderer.php` (`81`-line facade) into 6 focused classes under `core/Scms/Renderer/` (`ShellAndSharedRenderer`, `AdminSettingsRenderer`, `DashboardRenderer`, `InventoryRenderer`, `MenuAndOrderRenderer`, `ProcurementRenderer` — every file `< 480` lines) plus `View` templates in `templates/scms/partials/`.
  4. Added an automated unit test asserting every PHP file under `core/Scms/` stays strictly `< 500` lines and free of `(float)` / `floatval`.

### Phase 6 — Platform Integration & Architecture Documentation (`2bf3e40`)
- **Problems**:
  1. `ScmsDatabase` was instantiated ad hoc rather than managed as a shared lazy service on `Gfh\Core\Support\Services`, and login lockout thresholds in SCMS were hardcoded constants rather than reading `Config` (`LOGIN_MAX_ATTEMPTS`, `LOGIN_LOCKOUT_MINUTES`).
  2. No architecture document explained how GFH Core, GFH Organization, and Ace Bistro SCMS share connections, roles, middleware, and user tables.
- **Fixes**:
  1. Added `Services::scmsDatabase()` in `core/Support/Services.php`, wired `core/routes.php` to use it, and wired `Config` into `AuthAndUserService` (confirming SCMS uses GFH `Database`, `ConnectionString`, `Migrator`, `Session`, `Csrf`, `ErrorHandler`, `Decimal`, and `View`).
  2. Authored `docs/ARCHITECTURE.md` covering all connections, PostgreSQL roles, table ownership across all 3 schemas, shared platform primitives, and the dual user system gap (`user_account` vs `users`/`staff_memberships`) with a 5-step unification plan.
  3. Verified `tests/Database` (`122/122` tests passing).

### Phase 7 — Per-Domain Test Suite & GitHub Actions CI (`4657b49`)
- **Problems**:
  1. SCMS tests lived in a single `tests/Unit/ScmsBackendTest.php` file mixing unit assertions and database queries, and lacked exhaustive coverage of the 33-page × 5-role RBAC matrix, CSRF + validation failures across every POST route, login lockout lifecycle, archive-vs-delete rules, and PO cancel edge cases.
  2. While writing exhaustive POST validation tests, uncovered a ternary `Undefined array key` bug in `ProcurementDomainService::createPurchaseOrder()` and `MenuAndOrderService::recordOrder()` when `status` or `order_type` was omitted from POST payloads.
  3. Repository had no CI workflow.
- **Fixes**:
  1. Fixed the undefined array key bug in `ProcurementDomainService.php` and `MenuAndOrderService.php`.
  2. Converted `tests/Unit/ScmsBackendTest.php` into a pure database-free unit test class (`phpunit --testsuite unit` passes with zero DB configuration).
  3. Created `tests/Support/ScmsDatabaseTestCase.php` and 6 domain test classes under `tests/Database/Scms/`:
     - `AuthAndLockoutTest.php` — login lockout after 5 failures, locked rejection even with valid password, unlock after window expiry, inactive user rejection, CLI-style password rotation.
     - `RoleMatrixTest.php` — verifies all 33 HTML pages × all 5 roles (`165` requests: allowed -> `200`, forbidden -> `403`, unauthenticated -> `302` to `/login.html`).
     - `CsrfAndValidationPostTest.php` — verifies missing/forged CSRF (`403`) and invalid payload validation failure across all 35 SCMS POST endpoints.
     - `InventoryAndConcurrencyTest.php` — FIFO expiry deduction, stock count reconciliation, database `CHECK` constraint enforcement, transient `40001` retry, and two-connection simultaneous deduction test (`20/20 PASS`).
     - `ProcurementAndPoCancelTest.php` — PO create/receive lifecycle and PO cancel rules (`draft`/`sent` with zero received -> allowed; partial/received/already-cancelled -> rejected).
     - `OrderAndArchiveRulesTest.php` — POS order deduction & cancellation stock restoration, plus archive-vs-delete rules across ingredients, categories, menu items, suppliers, and users.
  4. Added `.github/workflows/tests.yml` running on PostgreSQL 16 and PHP `8.2` & `8.3` with PHPUnit 11, CLI migration/seed guard verification, `unit` + `database` suites, and the 20-run concurrency loop.

---

## Exact Commands to Set Up and Run Everything

### 1. Create PostgreSQL Roles and Databases
```bash
# Create least-privilege GFH/SCMS roles (replace passwords for your environment)
psql -h 127.0.0.1 -U postgres -d postgres \
  -v migrator_password='change_me_migrator' \
  -v app_password='change_me_app' \
  -v reader_password='change_me_reader' \
  -v core_app_password='change_me_core_app' \
  -f database/roles/01_create_roles.sql

# Create application and *_test databases and apply role privileges
for db in gfh_core gfh_org_demo ace_bistro_scms gfh_core_test gfh_org_test ace_bistro_scms_test; do
  createdb -h 127.0.0.1 -U postgres "$db"
  psql -h 127.0.0.1 -U postgres -d "$db" -f database/roles/02_prepare_database.sql
done
```

### 2. Configure `.env`
Copy `.env.example` to `.env` and set your PostgreSQL URLs:
```bash
cp .env.example .env
```
Ensure `.env` sets `SCMS_DB_URL` and `SCMS_DB_MIGRATOR_URL`:
```dotenv
SCMS_DB_URL="postgresql://gfh_app:change_me_app@127.0.0.1:5432/ace_bistro_scms?sslmode=disable"
SCMS_DB_MIGRATOR_URL="postgresql://gfh_migrator:change_me_migrator@127.0.0.1:5432/ace_bistro_scms?sslmode=disable"
```

### 3. Run Migrations, Create First Admin, or Seed Demo Data
```bash
# Run SCMS schema migrations (0001 + 0002)
php bin/migrate.php --scms

# Provision the first production/staging admin user (prints generated password once)
php bin/create-user.php --scms --username=admin --name="Ace Bistro Admin" --role=admin --generate-password

# Optional (local/dev only; refuses APP_ENV=production without --force):
# Seed demo catalog/inventory/orders and print random demo user passwords once
php bin/seed.php scms-demo
```

### 4. Start the Local Web Server
```bash
php -S 127.0.0.1:8000 -t public public/router.php
# Open http://127.0.0.1:8000/login.html
```

### 5. Run the Test Suites
```bash
# 1. Pure unit tests (no database required)
php phpunit.phar --testsuite unit

# 2. Full database integration suite (GFH Core + GFH Org + Ace Bistro SCMS)
GFH_TEST_CORE_URL="postgresql://gfh_migrator:change_me_migrator@127.0.0.1:5432/gfh_core_test?sslmode=disable" \
GFH_TEST_ORG_URL="postgresql://gfh_migrator:change_me_migrator@127.0.0.1:5432/gfh_org_test?sslmode=disable" \
GFH_TEST_SCMS_URL="postgresql://gfh_migrator:change_me_migrator@127.0.0.1:5432/ace_bistro_scms_test?sslmode=disable" \
php phpunit.phar --testsuite database

# 3. Run the two-connection simultaneous stock deduction test 20 times
for i in $(seq 1 20); do
  GFH_TEST_SCMS_URL="postgresql://gfh_migrator:change_me_migrator@127.0.0.1:5432/ace_bistro_scms_test?sslmode=disable" \
  php phpunit.phar --filter testTwoSimultaneousConnectionsDeductingSharedStockGiveOneSuccessAndOneCleanError
done
```

---

## Honest List of Unverified or Intentionally Deferred Items

1. **PostgreSQL Major Version Locally (`18.7` vs `16`)**:
   - The local Windows machine had PostgreSQL `18.7` installed rather than PostgreSQL `16`. All local migrations, seed commands, and test suites (`137` database tests + `20` concurrency runs) were executed against local PostgreSQL `18.7` (`127.0.0.1:5433`).
   - All SQL in `database/scms/migrations/` and `core/Scms/` uses standard PostgreSQL 16 syntax (`TIMESTAMPTZ`, `DATE`, `BOOLEAN`, `CHECK`, `CREATE SEQUENCE`, `SELECT ... FOR UPDATE`), and `.github/workflows/tests.yml` pins `postgres:16` to verify directly against PostgreSQL 16 on every push/PR.
2. **PHP `8.3` Matrix Target Not Installed Locally**:
   - All local test runs were executed on PHP `8.2.12` (`C:\xampp\php\php.exe` with `pdo_pgsql`, `pgsql`, `sodium`, `gd`, `mbstring`, `dom`, `xml`). PHP `8.3` was not installed on this machine; it is included in `.github/workflows/tests.yml` (`php: ['8.2', '8.3']`) for CI verification.
3. **GitHub Actions Workflow Execution**:
   - `.github/workflows/tests.yml` has been written and verified step-by-step against the exact commands run locally, but has not yet executed on a live GitHub-hosted runner (will run upon pushing to GitHub).
4. **Dual User System (`user_account` vs GFH `users` / `staff_memberships`)**:
   - Intentionally not merged per Phase 6 instructions (*"Don't merge the user systems; record it as a known gap with a plan"*). Documented in detail with a 5-step unification plan in `docs/ARCHITECTURE.md`.
5. **Thin `ScmsSessionMiddleware` Retained**:
   - Retained `core/Scms/ScmsSessionMiddleware.php` (28 lines) delegating directly to `Services::session('staff')` rather than deleting the file (respecting *"ask before deleting any file not named here"*), because GFH's `SessionMiddleware` requires `TenantMiddleware` (`organization` request attribute) whereas SCMS routes sit at root `/` without an `{org}` URL prefix.
