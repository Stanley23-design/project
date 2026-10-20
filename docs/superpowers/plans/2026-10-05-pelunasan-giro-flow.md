# Pelunasan and Giro Flow Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Implement the approved Kredit settlement and Giro holding flow, including bank-only accounting for newly entered settlements and original Giro.

**Architecture:** Add a Giro-hold ledger linked to each FinancialBalance and, for settlement-originated instruments, its Pelunasan. Keep Pelunasan's existing `metode` field as the posted-Pelunasan-versus-Potong-Nota classifier, and add a nullable `metode_pembayaran` field for Transfer/Giro so historical rows stay distinguishable. Reuse the existing Proses Pelunasan and Hold Giro Piutang/Utang pages; change DailyClosingCalculator to classify new, legacy, and cleared Giro amounts separately.

**Tech Stack:** PHP 8.3, Laravel 13, Eloquent, MySQL, Pest.

**Spec:** `docs/superpowers/specs/2026-10-05-pelunasan-giro-flow-design.md`

## Global Constraints

- Only newly entered Pelunasan rows have a Transfer/Giro channel; legacy rows with a null channel are not reclassified and retain their prior Fresh Money treatment.
- Original Giro balances from before deployment are not backfilled or reclassified. Their existing Hold Giro display and Fresh Money treatment remain unchanged; only newly entered original Giro creates a ledger row.
- The existing Status Piutang/Utang and Hold Giro Piutang/Utang pages remain the user-facing pages; do not add new pages.
- Fresh Money Bank uses Piutang as inflow and Utang as outflow; the new settlement/Giro movements do not change cash Fresh Money.
- Use additive Laravel migrations and the application migration workflow; do not modify live database tables directly.
- Do not add dependencies. The project directory has no Git repository, so use verification gates rather than initializing Git or creating commits.

## Review Focus

- Payment-type names with case or surrounding whitespace variations must still recognize Giro/Kredit; source-form and Pelunasan tests pin this to conditional validation and selection.
- A missing or whitespace-only nomor Giro must be rejected for Giro, while non-Giro remains valid without it; source-form and settlement tests pin this.
- Partial/full amounts and repeated stale submissions must never over-apply a balance or create duplicate holds; locked-balance and ledger-idempotency tests pin this.
- Legacy Pelunasan rows with null payment channel must keep the existing cash calculation and add no bank movement; a closing test pins this.
- A Giro issued with zero days must clear on the issue date, while a future clearing date must not count early; closing tests pin both cases.

---

### Task 1: Add Giro-hold ledger and explicit settlement channel

**Files:**
- Create: `database/migrations/2026_10_05_000001_create_giro_holds_table.php`
- Create: `app/Models/GiroHold.php`
- Create: `app/GiroHoldService.php`
- Modify: `app/Models/FinancialBalance.php`
- Modify: `app/Models/Pelunasan.php`
- Test: `tests/Feature/GiroHoldTest.php`

**Interfaces:**
- Produces: `GiroHoldService::recordOriginal(FinancialBalance $balance, string $noGiro): GiroHold`
- Produces: `GiroHoldService::recordSettlement(Pelunasan $pelunasan, string $noGiro, int $hariCair): GiroHold`
- Produces: `GiroHold::statusAt(CarbonInterface|string|null $asOf = null): string`, returning `hold` before the clearing date and `cair` on or after it.

- [x] **Step 1: Write failing ledger tests**

Add tests for recording an original Giro hold from a balance, recording a settlement hold for exactly the Pelunasan amount, idempotent origin keys, null legacy nomor Giro, and correct Hold/Cair boundary dates. Assert the row links to its FinancialBalance and (when settlement-originated) Pelunasan.

- [x] **Step 2: Run the focused test file and verify the new cases fail**

Run: `php artisan test tests/Feature/GiroHoldTest.php`
Expected: the new model/service tests fail because the GiroHold schema and service do not exist.

- [x] **Step 3: Implement the additive schema, model, and service**

Create `giro_holds` with financial_balance_id, nullable unique pelunasan_id, origin_type/origin_id with a unique pair, account_type, nullable no_giro, amount, issued_at, clearing_date, and timestamps. Add nullable `metode_pembayaran` to `pelunasans`; leave legacy rows null. Do not backfill original Giro balances or legacy Pelunasan rows; new transactions write ledger entries when saved.

Implement the two service methods above using a locked balance and idempotent origin key. Original holds use the balance's remaining amount, transaction date, and due date; settlement holds use total_bayar, tanggal_pelunasan, and tanggal_pelunasan plus hariCair.

- [x] **Step 4: Run ledger tests and verify they pass**

Run: `php artisan test tests/Feature/GiroHoldTest.php`
Expected: PASS, including no duplicate holds on repeated service calls and correct same-day Cair status.

### Task 2: Capture nomor Giro on original transactions

**Files:**
- Modify: `app/Http/Controllers/PembelianBarangController.php`
- Modify: `app/Http/Controllers/PenjualanKantorController.php`
- Modify: `app/Http/Controllers/PenjualanSalesController.php`
- Modify: `resources/views/pembelian-barang/create.blade.php`
- Modify: `resources/views/penjualan-kantor/create.blade.php`
- Modify: `resources/views/penjualan-sales/create.blade.php`
- Test: `tests/Feature/PembelianBarangTest.php`
- Test: `tests/Feature/PenjualanKantorTest.php`
- Test: `tests/Feature/PenjualanSalesTest.php`

**Interfaces:**
- Consumes: `GiroHoldService::recordOriginal(FinancialBalance $balance, string $noGiro): GiroHold` from Task 1.

- [x] **Step 1: Write failing source-form tests**

For Barang Masuk, Penjualan Kantor, and Penjualan Sales, test that a Giro submission without or with whitespace-only `no_giro` is rejected; a valid Giro submission creates a hold with the supplied number, full outstanding amount, and configured clearing date; payment-type name case/whitespace variations still recognize Giro; and a non-Giro submission remains valid without a Giro number.

- [x] **Step 2: Run the three focused feature files and verify the Giro cases fail**

Run: `php artisan test tests/Feature/PembelianBarangTest.php tests/Feature/PenjualanKantorTest.php tests/Feature/PenjualanSalesTest.php`
Expected: the new conditional validation and hold-creation assertions fail.

- [x] **Step 3: Add conditional form and controller handling**

Add a `no_giro` input that is visible and required when the selected payment type is Giro. Validate it conditionally in store and update paths, retain existing Hari Cair Giro/date behavior, and create the original hold from the synchronized balance. If a Giro transaction is updated before any hold exists, create its hold through the same idempotent service.

- [x] **Step 4: Run the three source feature files and verify they pass**

Run: `php artisan test tests/Feature/PembelianBarangTest.php tests/Feature/PenjualanKantorTest.php tests/Feature/PenjualanSalesTest.php`
Expected: Giro-specific cases pass; known pre-existing stock/incentive cases are tracked in the baseline.

### Task 3: Implement Kredit-only, one-note-at-a-time Pelunasan

**Files:**
- Modify: `app/Http/Controllers/PelunasanController.php`
- Modify: `app/Models/Pelunasan.php`
- Modify: `resources/views/potong-nota/pelunasan.blade.php`
- Test: `tests/Feature/PelunasanTest.php`

**Interfaces:**
- Consumes: Task 1 Giro-hold methods.
- Produces: newly saved payments keep `metode = Pelunasan::METHOD_PAYMENT` and store the selected `metode_pembayaran` as `transfer` or `giro`.

- [x] **Step 1: Write failing selection and settlement tests**

Test the account-type → party → Kredit invoice selection sequence; exclude original Giro, Cash, and Transfer balances; normalize Kredit labels; reject non-Kredit POSTs; allow early settlement; preserve the one-note-at-a-time rule; and cover partial/full Transfer plus partial/full Giro. For Giro, assert only total_bayar is applied and the linked hold has the same amount, No Giro, and clearing date. Submit a stale balance amount twice and assert the second submission cannot over-apply or create another hold.

- [x] **Step 2: Run the Pelunasan feature tests and verify the new cases fail**

Run: `php artisan test tests/Feature/PelunasanTest.php`
Expected: failures show the old all-open-balances selector and missing payment-channel/Giro fields.

- [x] **Step 3: Implement the selection UI and locked POST flow**

Have the index action load the relevant Outlet or Distributor list, filter to outstanding Kredit balances for the selected party, and open the form only for one selected balance. Validate `metode_pembayaran`; require `no_giro` and `hari_cair_giro` for Giro. Under the existing DB transaction, lock and revalidate the balance, apply no more than its remaining amount, create Pelunasan with the existing classifier plus the new channel, and create a Giro hold only for Giro. Keep SalesIncentiveService timing at Pelunasan submission.

- [x] **Step 4: Run Pelunasan feature tests and verify they pass**

Run: `php artisan test tests/Feature/PelunasanTest.php`
Expected: focused selection/settlement cases pass; the existing print-recap assertion remains a pre-existing unrelated failure.

### Task 4: Show Credit status and both Giro origins in existing pages

**Files:**
- Modify: `app/Http/Controllers/PelunasanController.php`
- Modify: `resources/views/potong-nota/status-keuangan.blade.php`
- Test: `tests/Feature/PelunasanTest.php`

**Interfaces:**
- Consumes: `GiroHold` and its `statusAt` from Task 1.
- Produces: normal status pages show Kredit balances (including Lunas paid by Transfer) but not original Cash/Transfer/Giro invoices or a fully Kredit-to-Giro-settled invoice; Hold Giro pages query the combined GiroHold ledger.

- [x] **Step 1: Write failing status-page tests**

Assert ordinary Status Piutang/Utang excludes new original Cash, Transfer, and Giro and shows Kredit, including fully Transfer-settled notes; excludes fully Giro-converted Kredit; and shows new original plus converted Giro holds together. Pre-feature original Giro stays visible from its existing balance data without migration backfill.

- [x] **Step 2: Run the focused status tests and verify they fail**

Run: `php artisan test tests/Feature/PelunasanTest.php`
Expected: failures show the current status query is based on FinancialBalance payment_type and cannot list converted Giro holds.

- [x] **Step 3: Implement page queries and compatible row actions**

Filter normal pages to Kredit balances and hide a fully settled balance when all its settlement value went to Giro. Query new Hold Giro rows from GiroHold and merge pre-feature original Giro balances without rewriting them. Apply existing search/date/status/pagination filters, render instrument amount, No Giro, issue/clearing dates, and Hold/Cair, and preserve source-nota detail and selected-print behavior by mapping hold rows to FinancialBalance IDs.

- [x] **Step 4: Run status tests and verify they pass**

Run: `php artisan test tests/Feature/PelunasanTest.php`
Expected: new Status/Hold Giro visibility cases pass; existing print-recap assertions are tracked separately.

### Task 5: Route new settlement money to Fresh Money Bank

**Files:**
- Modify: `app/DailyClosingCalculator.php`
- Modify: `resources/views/daily-closing.blade.php`
- Modify: `resources/views/daily-closing-rekap.blade.php`
- Test: `tests/Feature/DailyClosingTest.php`
- Test: `tests/Unit/DailyClosingCalculatorTest.php`

**Interfaces:**
- Consumes: `Pelunasan.metode_pembayaran` and the GiroHold ledger.
- Produces: closing totals where new Transfer Pelunasan is bank-only on tanggal_pelunasan, and Giro holds are bank-only on clearing_date; legacy null-channel Pelunasan keeps the old cash behavior.

- [x] **Step 1: Write failing closing tests**

Cover new Transfer Piutang inflow and Utang outflow on settlement date; new Giro and new original Giro only on clearing date; no early/duplicate bank amount; no cash Fresh Money change from new channelled settlements; and unchanged cash treatment for legacy Pelunasan and pre-feature original Giro.

- [x] **Step 2: Run closing tests and verify the new assertions fail**

Run: `php artisan test tests/Feature/DailyClosingTest.php tests/Unit/DailyClosingCalculatorTest.php`
Expected: failures show all Pelunasan and cleared Giro currently affect cash, while Fresh Money Bank omits those movements.

- [x] **Step 3: Update calculation and closing detail rows**

Partition posted Pelunasan into legacy null-channel rows and new channelled rows. Keep legacy calculations unchanged; exclude new Transfer/Giro rows from cash inflow/outflow; add Transfer rows to bank on settlement date; and add newly recorded original/converted GiroHold amounts to bank on clearing date with Piutang positive and Utang negative. Keep pre-feature original Giro on the legacy calculation path, and use the ledger rather than FinancialBalance for new Giro clearing totals and detail rows to prevent double-counting.

- [x] **Step 4: Run closing tests and verify they pass**

Run: `php artisan test tests/Feature/DailyClosingTest.php tests/Unit/DailyClosingCalculatorTest.php`
Expected: the focused Giro closing test and view expectations pass; the existing DailyClosingTest failure is part of the known baseline.

### Task 6: Protect source invoices once Giro is held

**Files:**
- Modify: `app/Http/Controllers/PembelianBarangController.php`
- Modify: `app/Http/Controllers/PenjualanKantorController.php`
- Modify: `app/Http/Controllers/PenjualanSalesController.php`
- Modify: `app/FinancialBalanceService.php`
- Test: `tests/Feature/PembelianBarangTest.php`
- Test: `tests/Feature/PenjualanKantorTest.php`
- Test: `tests/Feature/PenjualanSalesTest.php`

- [x] **Step 1: Write failing edit/cancel safeguard tests**

Assert each source update is rejected after an original Giro hold; sales cancellation is also rejected; and a pre-hold Kredit source remains editable under existing rules. Assert FinancialBalanceService does not remove a balance referenced by a hold.

- [x] **Step 2: Run the three source feature files and verify the new safeguards fail**

Run: `php artisan test tests/Feature/PembelianBarangTest.php tests/Feature/PenjualanKantorTest.php tests/Feature/PenjualanSalesTest.php`
Expected: the new post-hold edit/cancel tests fail before guards are added.

- [x] **Step 3: Add hold-history guards**

Inside each locked update/cancel path, reject changes if the related balance has any GiroHold. Extend unused-balance cleanup to preserve balances with GiroHold history. Return a validation message explaining that an invoice with a held Giro cannot be edited or cancelled.

- [x] **Step 4: Run focused tests and the full suite**

Run: `php artisan test tests/Feature/PembelianBarangTest.php tests/Feature/PenjualanKantorTest.php tests/Feature/PenjualanSalesTest.php`
Expected: source edit/cancel safeguards pass; unrelated stock/incentive baseline failures remain unchanged.

Run: `php artisan test`
Expected: no new regressions beyond the known baseline. Final run: 236 tests, 214 passed, 15 failed, 7 errors; baseline was already non-clean at 202 tests, 180 passed, 15 failed, 7 errors.
