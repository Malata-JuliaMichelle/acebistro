# Architecture: GFH Platform & Ace Bistro SCMS

## 1. System Overview

This repository hosts **Ace Bistro Supply Chain Management System (SCMS)** (`core/Scms/`, root `/*.html` views, `templates/scms/`, `database/scms/`) running on top of the **GFH** multi-tenant PHP 8.2+ / PostgreSQL 16+ platform (`core/`, `database/core/`, `database/org/`).

- **PostgreSQL 16+ is the sole supported database.** Neither GFH nor SCMS contains any SQLite or MySQL fallback paths.
- **GFH Platform (`/{org}/...`)** provides multi-tenant retail/catalog, inventory, procurement, POS, and reporting APIs and pages scoped by organization slug via `TenantMiddleware`.
- **Ace Bistro SCMS (`/login.html`, `/dashboard.html`, `/inventory.html`, etc.)** serves the single-tenant restaurant supply-chain HTML application and 28 form POST endpoints specified in [BACKEND-HANDOFF.md](BACKEND-HANDOFF.md), reusing the platform's infrastructure components directly.

---

## 2. Database Connections & Role Separation

All connections are validated with `Gfh\Core\Database\ConnectionString` and opened through `Gfh\Core\Database\Database::connect()`, which enforces `SET TIME ZONE 'UTC'`, native prepared statements (`PDO::ATTR_EMULATE_PREPARES = false`), and `PDO::ERRMODE_EXCEPTION`.

| Side | `.env` / Registry Source | Runtime Web Role | CLI / Migration Role (`bin/*`) | Failure Handling |
| --- | --- | --- | --- | --- |
| **GFH Core** | `CORE_DB_HOST`, `CORE_DB_PORT`, `CORE_DB_NAME`, `CORE_DB_USER`, `CORE_DB_MIGRATOR_USER` | `Database::core()` (`gfh_core_app`) | `Database::coreMigrator()` (`gfh_migrator`) | Handled by `ErrorHandler` (500 / 503) |
| **GFH Organization** | Encrypted URL in `core.organizations.connection_encrypted` (sodium `SecretBox` + `APP_KEY`), overridden by `MIGRATOR_URL_<SLUG>` for CLI | `Database::organization()` (`gfh_app`) | `Database::organizationMigrator()` (`gfh_migrator`); Super Admin uses `gfh_reader` | Handled by `ErrorHandler` |
| **Ace Bistro SCMS** | `SCMS_DB_URL` / `SCMS_DB_MIGRATOR_URL` or `SCMS_DB_HOST`, `SCMS_DB_PORT`, `SCMS_DB_NAME`, `SCMS_DB_USER`, `SCMS_DB_MIGRATOR_USER` | `ScmsDatabase::pdo()` (`gfh_app` / configured SCMS user) | `ScmsDatabase::migratorPdo()` (`gfh_migrator`) | Throws `HttpException(503)` -> rendered as HTTP `503` by `ErrorHandler`; **never** falls back to local files |

### Concurrency & Transactions
- `Database::transaction()` manages top-level transactions and nested `SAVEPOINT` blocks.
- `ScmsDatabase::transaction()` wraps `Database::transaction()` with automatic retry (up to 3 retries with jittered backoff) on PostgreSQL `SQLSTATE 40001` (`serialization_failure`) and `40P01` (`deadlock_detected`).
- All SCMS read-then-write stock and order mutations acquire `SELECT ... FOR UPDATE` locks in ascending `ingredient_id` order and lock FIFO `inventory_batch` rows in `ORDER BY expiry_date ASC, batch_id ASC FOR UPDATE`.

---

## 3. Schema & Table Ownership

Every schema change is versioned and checksum-verified (SHA-256) in `schema_migrations (scope, version, applied_at, checksum)` via `Gfh\Core\Database\Migrator`. Web requests never execute DDL.

### 3.1 GFH Core Database (`database/core/migrations`, `scope = 'core'`)
Migrated via `php bin/migrate.php --core`:
- `users` — platform staff and group-level accounts (`super_admin`, `group_viewer`) identified by `uuid` and `email`.
- `organizations` — tenant registry holding encrypted PostgreSQL connection strings (`connection_encrypted`), `db_schema`, branding, and `migration_version`.
- `organization_features` — per-organization feature flags.
- `memberships` — links `users.id` to `organizations.id` with role `admin | manager | staff | cashier`.
- `role_permission_defaults` & `organization_role_permissions` — module-level (`dashboard`, `inventory`, `products`, `procurement`, `sales`, `reports_admin`, `pos`) `can_view` / `can_edit` / `can_delete` matrix.
- `customers` & `customer_addresses` — cross-shop customer accounts.
- `password_reset_tokens` — hashed one-time password reset tokens.
- `login_attempts` — append-style sign-in rate-limit/lockout log keyed by HMAC of lower-cased email and IP.
- `audit_log` — append-only core audit trail (protected by `forbid_modification()` trigger).

### 3.2 GFH Organization Database (`database/org/migrations`, `scope = 'org'`)
Migrated per tenant via `php bin/migrate.php --org=<slug>`:
- **Catalog & Admin**: `branches`, `media`, `brands`, `categories`, `products`, `product_variants`, `price_tiers`, `price_history`, `product_images`, `settings`, `audit_log`.
- **Inventory & Procurement**: `suppliers`, `purchase_orders`, `purchase_order_lines`, `stock_batches`, `stock_movements` (append-only), `stock_reservations`, views `stock_levels` and `available_stock`.
- **Sales & POS**: `customers`, `order_progress_steps`, `orders`, `order_lines`, `order_status_history`, `payments`, `deliveries`, `terminals`, `pos_shifts`, `pos_sales`, `pos_sale_lines`, `discount_rules`, `pos_sale_discounts`.
- **Reporting Contract**: `sales_facts`, `sales_line_facts`, `variant_on_hand`, and `org_contract.*` views (`contract_info`, `daily_sales`, `kpis`, `order_stage_counts`, `alerts`, `audit_events`, `measures`).

### 3.3 Ace Bistro SCMS Database (`database/scms/migrations`, `scope = 'scms'`)
Migrated via `php bin/migrate.php --scms` (and included in `--all`):
- **Accounts & Configuration**: `user_account`, `setting`, `category`, `unit`, `payment_method`.
- **Suppliers & Ingredients**: `supplier`, `ingredient`, `supplier_item`, `supplier_price_history`.
- **FIFO Batch Inventory**: `inventory_batch`, `inventory_transaction`.
- **Menu, Recipes & POS Orders**: `menu_item`, `recipe_item`, `customer_order`, `sales_summary`.
- **Procurement & Receiving**: `purchase_order`, `purchase_order_line`.
- **Sequences**: `scms_user_id_seq`, `scms_category_ing_seq`, `scms_category_menu_seq`, `scms_unit_id_seq`, `scms_payment_id_seq`, `scms_supplier_id_seq`, `scms_ingredient_id_seq`, `scms_price_history_id_seq`, `scms_batch_id_seq`, `scms_transaction_id_seq`, `scms_menu_item_id_seq`, `scms_purchase_order_id_seq`, `scms_customer_order_id_seq`.

---

## 4. Shared Platform Services Used by SCMS

SCMS delegates all cross-cutting concerns to the GFH platform rather than maintaining duplicate implementations:

1. **Database & Connections**: `Gfh\Core\Database\ConnectionString` and `Gfh\Core\Database\Database` (registered on `Services::scmsDatabase()`).
2. **Schema Migrations**: `Gfh\Core\Database\Migrator` and `MigrationSet` (`bin/migrate.php --scms`).
3. **Sessions**: `Gfh\Core\Auth\Session` (`Services::session('staff', $request)`), sharing cookie hardening (`HttpOnly`, `SameSite=Lax`, `Secure` in production/HTTPS) and `SESSION_IDLE_MINUTES` / `SESSION_ABSOLUTE_HOURS` timeouts.
4. **CSRF Protection**: `Gfh\Core\Http\Middleware\CsrfMiddleware` and `Gfh\Core\Auth\Csrf` (`Services::csrf($session)`), validating `_csrf` / `X-CSRF-Token` on all POST routes and rotating tokens upon login.
5. **Error Handling & Logging**: `Gfh\Core\Error\ErrorHandler`, `Gfh\Core\Http\HttpException`, and `Gfh\Core\Support\Logger` (`storage/logs/app.log`).
6. **Fixed-Point Math & Views**: `Gfh\Core\Support\Decimal` (wrapped by `Gfh\Core\Scms\Support\ScmsMoneyQty` at scales 2, 3, and 4) and `Gfh\Core\View\View` (`templates/scms/partials/`).

---

## 5. Known Gap: Dual User Systems (`SCMS user_account` vs `GFH Core users`)

### Current State
GFH Core and Ace Bistro SCMS intentionally maintain **separate staff user tables** today:

| Aspect | GFH Core (`users` + `memberships`) | Ace Bistro SCMS (`user_account`) |
| --- | --- | --- |
| **Primary Key** | `uuid` (`gen_random_uuid()`) | Sequence-formatted `VARCHAR(64)` (`USR-01`, `USR-02`, …) |
| **Login Identifier** | `email` (`/{org}/admin/login`) | `username` (`/login`, `/login.html` per frontend contract) |
| **Roles** | `admin`, `manager`, `staff`, `cashier` (+ group `super_admin`, `group_viewer`) | `admin`, `cashier`, `kitchen`, `inventory`, `procurement` |
| **Authorization** | Module CRUD matrix (`role_permission_defaults` + `organization_role_permissions`) | Fixed 33-page & 28-endpoint 5-role matrix (`ScmsService::PAGE_ROLES`) |
| **Session Key** | `$_SESSION['user_id']` -> `StaffUser` request attribute | `$_SESSION['scms_user_id']` -> `user_account` row reloaded per request |
| **Lockout Tracking** | `core.login_attempts` (HMAC identifier + IP window) + `users.locked_until` | `user_account.failed_attempts` + `user_account.locked_until` (`LOGIN_MAX_ATTEMPTS`, `LOGIN_LOCKOUT_MINUTES`) |
| **CLI Provisioning** | `php bin/create-user.php --org=<slug> ...` | `php bin/create-user.php --scms --username=...` |

Because SCMS uses `$_SESSION['scms_user_id']` while GFH Core uses `$_SESSION['user_id']`, the two authentication states do not collide inside the `gfh_staff` session, and deactivating a user in `user_account` immediately invalidates their SCMS session on the next request. However, staff members who need access to both GFH multi-tenant tools and Ace Bistro SCMS currently require two separate credentials, and SCMS sign-ins are not recorded in `core.audit_log` or `core.login_attempts`.

### Planned Unification Roadmap
To unify SCMS authentication onto `core.users` in a future milestone without breaking the `docs/BACKEND-HANDOFF.md` HTML contract:

1. **Register Ace Bistro as a GFH Organization**: Register slug `ace-bistro` in `core.organizations` via `bin/make-org.php`, pointing its encrypted connection string at `ace_bistro_scms`.
2. **Support Username Sign-In & Restaurant Sub-Roles in Core**:
   - Add an optional case-insensitive unique `username` column on `core.users` (allowing `/login` to keep its `username` form field).
   - Map SCMS's 5 operational roles (`admin`, `cashier`, `kitchen`, `inventory`, `procurement`) either by extending `memberships.role` / `organization_role_permissions` with restaurant modules (`menu_recipes`, `kitchen_wastage`, `receiving`, `demand`) or storing an organization-specific role profile.
3. **Add `core_user_id uuid` Bridge Column to `user_account`**:
   - Via a data-preserving SCMS migration, add `core_user_id uuid UNIQUE` to `user_account`, backfill matching `core.users` + `core.memberships` rows for all existing `USR-*` records, and keep `USR-*` keys intact so existing FKs (`inventory_transaction.user_id`, `purchase_order.created_by`, `customer_order.user_id`) remain valid.
4. **Cut Over Authentication & Lockout to `Gfh\Core\Service\AuthService`**:
   - Route `POST /login` and `/account/password` through `Services::auth()` and `core.login_attempts` + `core.audit_log`, setting `$_SESSION['user_id']` and resolving the linked `user_account` projection by `core_user_id`.
5. **Retire Duplicate Password Storage**:
   - Drop `user_account.password_hash`, `failed_attempts`, and `locked_until` in a follow-up migration once all sign-in flows read exclusively from `core.users`.
