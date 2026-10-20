# Transaction Edit Permissions Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans or superpowers:subagent-driven-development to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax with verification checkpoints.

**Goal:** Let admins independently grant transaction-edit capability to a user for only the four editable flows in the Transaksi sidebar section, without changing page visibility or other actions.

**Architecture:** Add a nullable JSON `users.edit_access` field containing allowed page keys. Keep `page_access` unchanged. A model check handles admin bypass, null legacy compatibility, and explicit allowlists. User Management sets this field during creation and through a dedicated edit-permissions flow for existing users. A route middleware gates only four GET edit and PUT update endpoints; their detail views use the same permission check to hide the corresponding Edit buttons.

**Tech Stack:** PHP 8.3, Laravel 13, Eloquent, Blade, Pest.

**Spec:** `docs/superpowers/specs/2026-10-07-transaction-edit-permissions-design.md`

## Global Constraints

- The only permission keys in scope are `pembelian_barang_rekap`, `penjualan_kantor_rekap`, `barang_keluar_rekap`, and `penjualan_sales_rekap`.
- Do not change `page_access`, page-access middleware, route visibility, or permissions outside these four transaction edit flows.
- Preserve legacy behavior: `edit_access = null` allows the four existing edit flows until an admin saves explicit settings. New non-admin accounts default to `[]` unless checkboxes are selected.
- Admins retain current unrestricted access.
- Gate only the four detail-page Edit buttons and the matching GET edit / PUT update routes. Do not gate create/store, cancellation, closing, Edit Biaya, master-data, stock-control, or financial actions.
- Existing-user permission editing must mutate only `edit_access`, not account credentials or `page_access`.
- Add an additive Laravel migration; do not edit or migrate a live database manually. Do not add dependencies.
- The application is at `C:\laragon\www\project`, which is not a Git repository. Preserve all unrelated files and report that commits/diff-based rollback are unavailable.
- Database-backed feature tests may be blocked because the local PHP runtime lacks PDO SQLite. Run the focused tests anyway and report exact environment failures; use syntax/static checks as supplemental verification, not as a replacement for behavioral tests.

## Review Focus

- Null legacy setting versus explicit empty permission array is not conflated.
- Invalid or out-of-scope permission keys cannot grant access.
- Edit authorization remains independent from `page_access` authorization.
- Direct GET edit and PUT update requests are both protected, while admin bypass remains intact.
- Buttons/routes for close, cancel, and separate Edit Biaya remain unchanged.
- Editing a user's permissions leaves `page_access`, username, and password unchanged.

---

### Task 1: Add edit-permission storage and model contract

**Files:**
- Create: `database/migrations/2026_10_07_000001_add_edit_access_to_users_table.php`
- Modify: `app/Models/User.php`
- Modify: `app/Support/NavigationAccess.php`
- Test: `tests/Feature/EditAccessTest.php`

**Interfaces:**
- `NavigationAccess::editableTransactionPages(): array` returns the four page keys and labels for UI/validation.
- `User::canEditPage(?string $pageKey): bool` implements admin bypass, legacy-null compatibility, and explicit-key checks.

- [x] **Step 1: Write focused failing model tests**

Cover admin bypass; legacy `edit_access = null` for each of the four allowed keys; explicit `[]` denying all; an explicit key granting only its matching page; and rejection of unknown/out-of-scope keys.

- [x] **Step 2: Run the focused tests and confirm they fail for the missing contract**

Run: `php artisan test tests/Feature/EditAccessTest.php`
Expected: the new behavior fails because the column, page allowlist, and model check do not yet exist. If the environment instead fails at SQLite connection setup, record that separately and continue implementation with syntax checks.

- [x] **Step 3: Implement the additive schema and model contract**

Add nullable JSON `edit_access`, cast it to array on `User`, and implement the allowlist and `canEditPage`. Null should preserve existing edit access only for the four in-scope keys; an explicit empty array denies all. Return false for unknown keys. Do not backfill legacy users, because null is the compatibility signal.

- [x] **Step 4: Run focused tests and syntax checks**

Run: `php artisan test tests/Feature/EditAccessTest.php`
Run: `php -l app/Models/User.php`
Run: `php -l app/Support/NavigationAccess.php`
Expected: tests pass where the database test driver is available; otherwise report that driver limitation and confirm PHP syntax checks pass.

### Task 2: Assign edit access during user creation and for existing users

**Files:**
- Modify: `app/Http/Controllers/UserManagementController.php`
- Modify: `routes/web.php`
- Modify: `resources/views/user-management/create.blade.php`
- Modify: `resources/views/user-management/index.blade.php`
- Create: `resources/views/user-management/edit-access.blade.php`
- Test: `tests/Feature/UserManagementEditAccessTest.php`

**Interfaces:**
- `UserManagementController::updateEditAccess(Request $request, User $user)` validates only the four allowed keys and updates only `edit_access`.
- Admin-only routes: `user_management.edit_access` (GET) and `user_management.update_edit_access` (PUT), matching the existing route-name prefix.

- [x] **Step 1: Write failing User Management tests**

Test creation with selected keys and no boxes (stores `[]`); the existing-user form and save flow; legacy null displayed as all four checked before first save; invalid keys rejected; and saving permissions does not alter `page_access`, username, or password. Verify non-admins cannot access the new routes.

- [x] **Step 2: Run the focused tests and confirm failures**

Run: `php artisan test tests/Feature/UserManagementEditAccessTest.php`
Expected: missing checklist, routes, and update action fail; record any SQLite driver issue separately.

- [x] **Step 3: Implement creation and existing-user permission UI**

Render the four Allow Edit checkboxes grouped under Transaksi in the create form; persist a normalized unique allowlist, defaulting to `[]`. Add an existing-user edit-access link and a dedicated form. Preselect all four for a legacy null value to preserve behavior until save; saving any selection converts null to an explicit array. The update action must validate against `NavigationAccess::editableTransactionPages()` and update only `edit_access`. Keep existing `page_access` form behavior unchanged.

- [x] **Step 4: Run the User Management tests and syntax checks**

Run: `php artisan test tests/Feature/UserManagementEditAccessTest.php`
Run: `php -l app/Http/Controllers/UserManagementController.php`
Run: `php -l routes/web.php`
Expected: focused behavior passes where the configured test database is available; otherwise report the driver limitation and syntax results.

### Task 3: Gate the four transaction Edit buttons and edit/update endpoints

**Files:**
- Create: `app/Http/Middleware/EnsureUserCanEditPage.php`
- Modify: `bootstrap/app.php`
- Modify: `routes/web.php`
- Modify: `resources/views/pembelian-barang/show.blade.php`
- Modify: `resources/views/penjualan-kantor/show.blade.php`
- Modify: `resources/views/tbl-barangkeluar/detail.blade.php`
- Modify: `resources/views/penjualan-sales/show.blade.php`
- Test: `tests/Feature/EditAccessTest.php`

**Interfaces:**
- Middleware alias: `edit.access`.
- Route parameters use the existing page keys: `pembelian_barang_rekap`, `penjualan_kantor_rekap`, `barang_keluar_rekap`, `penjualan_sales_rekap`.

- [x] **Step 1: Write failing route and view authorization tests**

For each flow, assert a non-admin with page access but no explicit edit grant can still view its detail page, does not receive its Edit button, and receives HTTP 403 for direct GET edit and PUT update. Assert an explicit matching grant permits the edit button and routes; admins remain permitted. Assert the separate Edit Biaya button, Closing, and Batalkan behavior on Barang Keluar is unchanged.

- [x] **Step 2: Run the focused tests and confirm the authorization gaps**

Run: `php artisan test tests/Feature/EditAccessTest.php`
Expected: route tests fail before middleware and button checks are applied. Record SQLite setup failures distinctly.

- [x] **Step 3: Implement the middleware, route bindings, and conditional buttons**

Resolve the route's page key through the route middleware parameter and call `User::canEditPage()`. Apply `edit.access:<key>` only to the four edit/update route pairs. Condition only each flow's transaction Edit button on the same check; do not alter surrounding actions or page access.

- [x] **Step 4: Run focused authorization tests and syntax checks**

Run: `php artisan test tests/Feature/EditAccessTest.php`
Run: `php -l app/Http/Middleware/EnsureUserCanEditPage.php`
Run: `php artisan route:list --name=pembelian_barang.edit`
Run: `php artisan route:list --name=penjualan_kantor.edit`
Run: `php artisan route:list --name=tbl_barangkeluar.edit`
Run: `php artisan route:list --name=penjualan_sales.edit`
Expected: routes carry the intended guard and tests pass where database-backed execution is available.

### Task 4: Regression verification and scope audit

**Files:**
- Test: `tests/Feature/EditAccessTest.php`
- Test: `tests/Feature/UserManagementEditAccessTest.php`
- Existing tests: `tests/Feature/PembelianBarangTest.php`, `tests/Feature/PenjualanKantorTest.php`, `tests/Feature/BarangKeluarTest.php`, `tests/Feature/PenjualanSalesTest.php`

- [x] **Step 1: Run focused permission and transaction tests**

Run: `php artisan test tests/Feature/EditAccessTest.php tests/Feature/UserManagementEditAccessTest.php tests/Feature/PembelianBarangTest.php tests/Feature/PenjualanKantorTest.php tests/Feature/BarangKeluarTest.php tests/Feature/PenjualanSalesTest.php`

- [x] **Step 2: Run the full suite and route checks**

Run: `php artisan test`
Run: `php artisan route:list`
Outcome: all 17 permission tests pass. The full suite reports 245 passed, 15 failed, and 6 errors; none of the failures are in the Allow Edit or User Management permission tests. The 8 guarded endpoints are exactly the four requested GET edit/PUT update pairs.

- [x] **Step 3: Audit the final change scope**

Inspect the changed-file list and search for all `edit_access`, `edit.access`, and `canEditPage` usages. Confirm no other edit buttons/actions or `page_access` behavior changed. Since the folder is not a Git repository, use explicit file-by-file review and report that limitation.

## Execution note

This plan should be executed in the current shared workspace after user review. Tasks are sequential because the model permission contract is consumed by the User Management UI, middleware, and Blade views. Do not run database migrations against the live database as part of implementation verification.
