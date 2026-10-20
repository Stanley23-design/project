# Kelebihan Barang: Penjualan Outlet Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a separate outlet-sale workflow and recap for Kelebihan Barang, with nota printing, while keeping sales informational and preventing their quantities from also being returned to stock.

**Architecture:** Extend the existing Kelebihan process header and line tables with process type, process code, outlet, and saved sale amounts; migration defaults preserve existing stock-return history. Add availability accounting on Kelebihan source items, perform locked validation for sales and stock returns, and provide a separate recap/detail/print surface using the existing Kekurangan outlet-sale interaction as a UI reference.

**Tech Stack:** Laravel 13, PHP 8.3, Eloquent, Blade, Pest 4, SQLite in-memory feature tests.

**Spec:** `docs/superpowers/specs/2026-10-04-kelebihan-penjualan-outlet-design.md`

## Global Constraints

- Outlet sales from Kelebihan Barang do not change master item stock, normal Penjualan Sales rows, Fresh Money, or financial balances.
- Active outlet sales and active stock returns both consume the Kelebihan source quantity; cancelled processes do not.
- Sale quantities are positive and cannot exceed the locked available quantity for their source item.
- Sale nota prices and totals are snapshots and do not change when master prices change.
- New recap/detail/print queries are restricted to Kelebihan outlet-sale process records.
- All new single and multiple cetak output is black and white.
- Keep the existing Kekurangan Barang outlet-sale workflow and recap unchanged.
- The project directory has no `.git`; do not initialize Git or claim commits were created.

## Review Focus

- Competing sale/return submissions must not over-consume an item; Task 2 tests locked revalidation and total availability.
- Cancelled sale lines must become available again without changing stock or financial data; Task 2 tests cancellation and invariance.
- Cancelling the parent must subtract only active stock-return quantities and cancel active sale histories; Task 2 tests exact quantities and audit state.
- Existing process rows must continue to mean stock returns after migration; Task 1 tests the migration default and existing model behavior.
- Mixed or foreign IDs in detail/print requests must not leak Kekurangan or other Kelebihan records; Task 3 tests query scoping and selection validation.

---

### Task 1: Extend Kelebihan process persistence and availability accounting

**Files:**
- Create: `database/migrations/2026_10_04_000000_extend_kelebihan_processes_for_outlet_sales.php`
- Modify: `app/Models/KelebihanBarangProcess.php`
- Modify: `app/Models/KelebihanBarangProcessItem.php`
- Modify: `app/Models/KelebihanBarangItem.php`
- Test: `tests/Feature/KelebihanBarangOutletSaleTest.php`

**Interfaces:**
- Produces `KelebihanBarangProcess::TYPE_RETURN_STOCK = 'return_stock'` and `KelebihanBarangProcess::TYPE_OUTLET_SALE = 'outlet_sale'`.
- Produces `KelebihanBarangItem::remainingQuantity(): int`, defined as source `QTY` minus active process-line quantities whose process is not cancelled.
- Process header fields: `TIPE_PROSES` (default/backfill `return_stock`), `KD_NOTA_PROSES` (nullable for legacy return rows), `ID_OUTLET` (nullable), and `TOTAL_HARGA` (unsigned integer default `0`).
- Process line fields: `HARGA_JUAL` and `TOTAL_HARGA` (unsigned integer default `0` for existing stock-return rows).
- Existing `STS_BATAL` on process headers and `STS` on lines remain the cancellation switches.

- [ ] **Step 1: Write failing persistence and availability tests**

Add tests that assert: existing process rows are treated as `return_stock`; a new outlet-sale header and item can persist outlet/code/price snapshots; and `remainingQuantity()` subtracts only lines whose parent is active and whose line `STS` is `1`.

- [ ] **Step 2: Run the focused tests and confirm feature-missing failures**

Run: `php artisan test --compact tests/Feature/KelebihanBarangOutletSaleTest.php`
Expected: FAIL on the absent process fields/type or remaining-quantity behavior, not on test setup.

- [ ] **Step 3: Add the additive migration and model fields**

Add the columns above with defaults that preserve current rows; add the outlet foreign key to `outlets.id` with `nullOnDelete()`, and add indexes for process type/code. Update model fillable/cast definitions and implement `remainingQuantity()` using active process headers and line `STS`.

- [ ] **Step 4: Re-run focused tests**

Run: `php artisan test --compact tests/Feature/KelebihanBarangOutletSaleTest.php`
Expected: PASS for migration defaults, price persistence, and available quantity accounting.

---

### Task 2: Implement locked sale/return accounting and cancellation behavior

**Files:**
- Modify: `app/Http/Controllers/TblKelebihanbarangController.php`
- Modify: `app/Models/TblKelebihanbarang.php`
- Modify: `app/Models/KelebihanBarangProcess.php`
- Modify: `resources/views/tbl-kelebihanbarang/show.blade.php`
- Create: `resources/views/tbl-kelebihanbarang/penjualan-outlet.blade.php`
- Test: `tests/Feature/KelebihanBarangOutletSaleTest.php`

**Interfaces:**
- Add controller actions `outletSaleForm(TblKelebihanbarang $tblKelebihanbarang)`, `storeOutletSale(Request $request, TblKelebihanbarang $tblKelebihanbarang)`, `cancelOutletSale(KelebihanBarangProcess $process)`, and private availability/status helpers.
- Sale form submits `outlet_id`, `transaction_at`, optional `catatan`, and `items[][item_id,qty,harga_jual]`.
- New outlet-sale codes use prefix `PJO-KLB-PMD/{my}-{sequence}`, where `{sequence}` is the next padded four-digit sequence for that period in `tbl_proseskelebihanbarang.KD_NOTA_PROSES`, distinct from the Kekurangan prefix `PJO-PMD/`.
- `cancelOutletSale()` locks the process, returns 404 unless it is `outlet_sale`, and only transitions active processes to cancelled.
- Kelebihan header `STATUS_RETURNED` means all overage quantity has been processed (sold or returned); update its displayed label to “Selesai Diproses” while retaining the stored status value.

- [ ] **Step 1: Write failing transaction behavior tests**

Cover a partial outlet sale with a saved line total and remaining balance; reject a source item belonging to another header and a quantity above available; make stock/master totals/Fresh Money inputs and ordinary sales rows unchanged on create/cancel; restore availability when cancelling a sale; and cancel a mixed parent by reversing only active stock-return quantities while marking active outlet sales cancelled.

- [ ] **Step 2: Run the tests and confirm they fail for missing behavior**

Run: `php artisan test --compact tests/Feature/KelebihanBarangOutletSaleTest.php`
Expected: FAIL because the sale actions and mixed-process quantity/cancellation behavior are not implemented.

- [ ] **Step 3: Add the outlet sale form and locked sale creation**

Load outlets and available source items for the selected non-cancelled Kelebihan header. Under a database transaction, lock the header and submitted source rows, recompute each remaining quantity, reject foreign or excessive item quantities, snapshot prices/totals, and create an `outlet_sale` process only. Do not write to `barangs`, normal sales tables, Fresh Money, or financial-balance tables.

- [ ] **Step 4: Make stock return consume only selected available quantities**

Replace the current one-time full-item return form/handler with quantity inputs bounded by `remainingQuantity()`. Under the same locking discipline, create a `return_stock` process only for positive submitted quantities, add exactly those quantities to warehouse stock, and allow further sale/return processing until each source item has no remaining quantity.

- [ ] **Step 5: Correct process and parent cancellation reversals**

Sale cancellation changes process/line active state only. Parent cancellation sums and subtracts only active `return_stock` process quantities, marks active process headers and lines cancelled (including outlet sales), and does not reverse sale value through stock or finance. Refresh header state from the remaining source quantities after each process.

- [ ] **Step 6: Add detail-page actions/history and complete focused verification**

Show “Penjualan ke Outlet” only when the header is active and has available quantity; show per-item available amounts, partial return controls, and separate sale/return process history with detail links. Run `php artisan test --compact tests/Feature/KelebihanBarangOutletSaleTest.php` and expect all Task 2 cases to pass.

---

### Task 3: Add separate outlet-sale recap, detail, and monochrome printing

**Files:**
- Modify: `routes/web.php`
- Modify: `app/Http/Controllers/TblKelebihanbarangController.php`
- Modify: `resources/views/layouts/sidebar.blade.php`
- Create: `resources/views/tbl-kelebihanbarang/outlet-sales-index.blade.php`
- Create: `resources/views/tbl-kelebihanbarang/outlet-sale-show.blade.php`
- Create: `resources/views/tbl-kelebihanbarang/outlet-sale-print.blade.php`
- Create: `resources/views/tbl-kelebihanbarang/outlet-sales-print-selected.blade.php`
- Test: `tests/Feature/KelebihanBarangOutletSaleTest.php`
- Test: `tests/Unit/KelebihanBarangOutletSaleViewTest.php`

**Interfaces:**
- Add routes under `tbl_kelebihanbarang.*`: `outlet_sale.create`, `outlet_sale.store`, `outlet_sales`, `outlet_sales.print`, `processes.show`, `processes.print`, and `processes.cancel`; define fixed paths before the existing `/{tblKelebihanbarang}` route.
- Add controller actions `outletSales(Request $request)`, `printOutletSalesSelected(Request $request)`, `outletSaleShow(KelebihanBarangProcess $process)`, `outletSalePrint(KelebihanBarangProcess $process)`, and private selected-print validation.
- Recap query filters `search`, `from_date`, `to_date`, `status` (`active`/`cancelled`), and `per_page` (`5,10,25,50`); every query constrains `TIPE_PROSES = outlet_sale`.

- [ ] **Step 1: Write failing recap/detail/print tests**

Assert that only Kelebihan `outlet_sale` processes appear, expected search/date/status/per-page filtering is rendered, detail and single print reject a stock-return or non-Kelebihan process, selected print rejects mixed/foreign IDs, and single/multiple print output contains the process/outlet/line snapshots with monochrome print styling.

- [ ] **Step 2: Run focused tests and confirm missing route/view behavior**

Run: `php artisan test --compact tests/Feature/KelebihanBarangOutletSaleTest.php tests/Unit/KelebihanBarangOutletSaleViewTest.php`
Expected: FAIL because the recap routes, views, and Kelebihan-only scoping do not yet exist.

- [ ] **Step 3: Add isolated recap/detail and sidebar navigation**

Add the recap under the Kelebihan Barang sidebar group and implement a separately filtered/paginated list with columns for process code/date, Kelebihan and Barang Keluar references, outlet, item count, total quantity/value, status, and detail action. Keep all Kekurangan routes, controller queries, and views unchanged.

- [ ] **Step 4: Add scoped detail and single nota print**

Load only an `outlet_sale` process and its Kelebihan header, Barang Keluar reference, outlet, admin, and snapshot lines. Detail offers the sale-cancel action only while active. The print view is a standalone invoice with `@page { size: A4 portrait; }` and black/white print CSS.

- [ ] **Step 5: Add validated multi-print and verify Task 3**

Validate selected IDs as distinct and existing; query only `outlet_sale` records and require every selected ID to resolve within that query before rendering. Render each selected record as its own monochrome nota. Run `php artisan test --compact tests/Feature/KelebihanBarangOutletSaleTest.php tests/Unit/KelebihanBarangOutletSaleViewTest.php` and expect all cases to pass.

---

### Task 4: Full regression verification

**Files:**
- Modify only files required by a test-first defect fix from Tasks 1–3.
- Test: project test suite.

- [ ] **Step 1: Run the complete test suite**

Run: `php artisan test --compact`
Expected: exit code 0 with every existing and new test passing.

- [ ] **Step 2: Check route registration and migration status without changing production data**

Run: `php artisan route:list --name=tbl_kelebihanbarang` and `php artisan migrate:status` under the configured test environment. Confirm the new route names resolve and the migration is pending/applied as expected; do not run migrations against the production database as part of verification.

- [ ] **Step 3: Review the final diff against the approved spec**

Confirm no Kekurangan outlet behavior, financial calculation, Fresh Money calculation, or normal sales flow changed. Since this target directory is not a Git repository, use the file/test outputs available and do not create commits or initialize Git.
