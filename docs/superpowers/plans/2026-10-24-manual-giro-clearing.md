# Manual Giro Clearing Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace scheduled-date automatic clearing with manually recorded partial/full payments on the existing Hold Giro Piutang/Utang pages.

**Architecture:** Add a child payment ledger for each manual clearing event, derive hold status and remainder from those events, and put each payment into Fresh Money Bank on its actual payment date. Reuse existing Hold Giro pages and authorization; leave ordinary Kredit Pelunasan and unrelated pages/flows unchanged.

**Tech Stack:** PHP 8.3, Laravel 13, Eloquent, MySQL, Pest.

**Spec:** `docs/superpowers/specs/2026-10-24-manual-giro-clearing-design.md`

## Global Constraints

- Manual clearing replaces date-based automatic clearing for all displayed holds, including records whose scheduled clearing date has already passed.
- A hold remains Belum Cair until the total of manually recorded payments reaches the held amount.
- Partial payments are allowed. Each is recorded separately with its actual payment date and note; the remainder stays eligible for another Bayar action.
- Each recorded Piutang clearing is a bank inflow; each Utang clearing is a bank outflow. It affects Fresh Money Bank on the recorded date, not cash Fresh Money.
- Existing `giro_holds.clearing_date` remains planned/date metadata and is no longer sufficient to mark an instrument Cair or trigger a bank movement.
- Legacy original-Giro rows will be lazily materialized into the hold ledger on first manual payment, keyed idempotently to the original FinancialBalance; source records are not deleted or rewritten.
- No unrelated styling, transaction, route, or accounting flow changes.

## Review Focus

- A scheduled date in the past must not mark an unpaid hold Cair; the status-query and feature test pin this.
- Partial payment, then full remaining payment, must preserve event history and not allow overpayment; service/feature tests pin this.
- Repeated stale submissions must not over-apply a locked hold; a concurrency-safe service test pins this.
- Legacy Giro rows with no `giro_holds` row must remain visible and be payable exactly once; a feature test pins this.
- Piutang/Utang payments must post bank inflow/outflow on payment date and never alter cash totals; closing tests pin this.

---

### Task 1: Add manual Giro clearing payment ledger and service

**Files:**
- Create: `database/migrations/2026_10_24_000001_create_giro_hold_payments_table.php`
- Create: `app/Models/GiroHoldPayment.php`
- Create: `app/GiroHoldClearingService.php`
- Modify: `app/Models/GiroHold.php`
- Test: `tests/Feature/GiroHoldClearingTest.php`

**Interfaces:**
- Produces: `GiroHoldClearingService::remainingAmount(GiroHold $hold): int`
- Produces: `GiroHoldClearingService::recordPayment(GiroHold $hold, CarbonInterface $paidAt, int $amount, string $submissionToken, ?string $note): GiroHoldPayment`
- Produces: `GiroHoldClearingService::recordLegacyOriginalPayment(FinancialBalance $balance, CarbonInterface $paidAt, int $amount, string $submissionToken, ?string $note): GiroHoldPayment`, lazily creating the original hold using its stable origin key before recording the payment.

- [x] **Step 1: Write failing service tests**

Test payment creation, remaining amount after partial and full payments, rejection of zero/overpayment, account-type preservation, locking against stale overpayment, duplicate submission-token idempotency, and lazy/idempotent materialization of a legacy original Giro balance.

- [x] **Step 2: Run the focused test file and confirm the new cases fail**

Run: `php artisan test tests/Feature/GiroHoldClearingTest.php`
Expected: failures because the payment schema/model/service do not yet exist.

- [x] **Step 3: Implement additive payment schema, model, relationships, and service**

Create `giro_hold_payments` with a GiroHold foreign key, unique `submission_token`, nullable `user_id`, `nama_user`, `tanggal_pelunasan` datetime, positive integer `amount`, nullable `keterangan`, and timestamps. Lock the GiroHold before checking its accumulated payment amount; return the existing row when the same token is retried and reject an amount above the live remainder. For legacy original Giro, lock FinancialBalance, ensure `payment_type` is Giro, then use the existing `GiroHoldService::recordOriginal` origin key within the transaction.

- [x] **Step 4: Run service tests and confirm they pass**

Run: `php artisan test tests/Feature/GiroHoldClearingTest.php`
Expected: PASS for partial/full balances, limits, legacy conversion, and idempotency.

### Task 2: Add Bayar form and Hold Giro actions

**Files:**
- Modify: `routes/web.php`
- Modify: `app/Http/Controllers/PelunasanController.php`
- Modify: `app/Support/NavigationAccess.php`
- Modify: `resources/views/potong-nota/status-keuangan.blade.php`
- Create: `resources/views/potong-nota/giro-clearing.blade.php`
- Test: `tests/Feature/GiroHoldClearingTest.php`

**Interfaces:**
- Consumes: `GiroHoldClearingService` from Task 1.
- Produces: Hold-only GET form and POST save routes for a selected Giro instrument; form contains Tanggal Pelunasan, Total Bayar, Lunas (bayar seluruh sisa), and Keterangan only.

- [x] **Step 1: Write failing route/view/authorization tests**

Assert that outstanding Hold Giro rows have a Bayar link, paid rows do not; the form renders Giro/source details and the four requested fields with no Metode Pelunasan field; it carries one stable submission token across retries; a user without the corresponding Hold Giro page access receives 403; the payment date, full-payment option, and note are submitted to the service.

- [x] **Step 2: Run the focused tests and confirm the new cases fail**

Run: `php artisan test tests/Feature/GiroHoldClearingTest.php`
Expected: failures show the absent route, form, and Bayar action.

- [x] **Step 3: Implement Hold Giro-only routes, controller actions, and form**

Keep endpoints under `/pelunasan` and map them to the existing Hold Piutang/Utang access keys. Resolve and validate either an existing `giro_hold_id` belonging to the selected balance or the legacy original-Giro balance. On POST, resolve full amount or validate the entered amount against the live remainder, then call the service; preserve filters when returning to the appropriate Hold Giro page. Do not add or alter normal `pelunasan.store` behavior.

- [x] **Step 4: Run focused route/view tests and confirm they pass**

Run: `php artisan test tests/Feature/GiroHoldClearingTest.php`
Expected: PASS for both account directions, no method selector, access control, and legacy rows.

### Task 3: Derive Hold/Cair state from manual payments

**Files:**
- Modify: `app/Queries/GiroStatusQuery.php`
- Modify: `app/Http/Controllers/PelunasanController.php`
- Modify: `resources/views/potong-nota/status-keuangan.blade.php`
- Test: `tests/Feature/GiroHoldClearingTest.php`
- Test: `tests/Feature/GiroStatusPerformanceTest.php`

**Interfaces:**
- Consumes: `GiroHoldPayment` rows from Task 1.
- Produces: Giro rows with `paid_amount`, `remaining_amount`, `giro_status`, and `giro_hold_id`, where `giro_status` is Cair only when remaining amount is zero.

- [x] **Step 1: Write failing status-query tests**

Assert that future and past scheduled dates both remain Hold with zero manual payments; partial payments reduce Sisa but remain Hold; full recorded payment becomes Cair; both new holds and legacy projected rows remain searchable/filterable and do not duplicate.

- [x] **Step 2: Run focused query tests and confirm date-based assertions fail**

Run: `php artisan test tests/Feature/GiroHoldClearingTest.php tests/Feature/GiroStatusPerformanceTest.php`
Expected: failures show the query still derives status from `clearing_date` and reports the full instrument as outstanding.

- [x] **Step 3: Update aggregate query and table display**

Aggregate payment amount per `giro_hold_id` without per-row N+1 queries. Calculate remainder as `amount - paid_amount`, clamp status to Hold until remainder is zero, and make paid/remaining values available to the existing table. Keep legacy no-hold rows at zero paid until first payment materializes their hold. Keep date filters, search, pagination, and selection behavior intact.

- [x] **Step 4: Run focused query tests and confirm they pass**

Run: `php artisan test tests/Feature/GiroHoldClearingTest.php tests/Feature/GiroStatusPerformanceTest.php`
Expected: PASS, including no date-triggered state change and no duplicate legacy row.

### Task 4: Book only manual clearing events in bank closing

**Files:**
- Modify: `app/DailyClosingCalculator.php`
- Modify: `resources/views/daily-closing.blade.php`
- Test: `tests/Feature/GiroHoldClearingTest.php`
- Test: `tests/Feature/GiroClosingFlowTest.php`
- Test: `tests/Feature/DailyClosingTest.php`
- Test: `tests/Feature/ClosingDatePerformanceTest.php`
- Test: `tests/Unit/DailyClosingCalculatorTest.php`
- Test: `tests/Unit/DailyClosingViewTest.php`

**Interfaces:**
- Consumes: `GiroHoldPayment` events from Task 1.
- Produces: `giro_receivable_cair` and `giro_payable_cair` totals and bank detail rows from manual payment date and amount; never changes Fresh Money cash.

- [x] **Step 1: Write failing closing tests**

Cover a past-due ledger hold and a past-due legacy Giro balance with no manual payment producing no cash or bank movement; a partial Piutang payment positive and Utang payment negative on actual payment date; no early/duplicate movement; and no change to cash Fresh Money.

- [x] **Step 2: Run focused closing tests and confirm current date-based behavior fails**

Run: `php artisan test tests/Feature/GiroHoldClearingTest.php tests/Feature/GiroClosingFlowTest.php tests/Feature/DailyClosingTest.php tests/Unit/DailyClosingCalculatorTest.php`
Expected: failures show scheduled clearing dates are still booking the full hold amount.

- [x] **Step 3: Calculate daily bank movement from manual payment rows**

Replace GiroHold clearing-date totals/details and legacy FinancialBalance due-date cash totals with the sum of manual payment events whose `tanggal_pelunasan` falls on the closing date. Giro clearing payments are bank-only; remove date-triggered Giro amounts from cash Fresh Money. Preserve existing Transfer and legacy non-Giro Pelunasan handling and all non-Giro cash calculations.

- [x] **Step 4: Run focused and full test suites**

Run: `php artisan test tests/Feature/GiroHoldClearingTest.php tests/Feature/GiroClosingFlowTest.php tests/Feature/DailyClosingTest.php tests/Unit/DailyClosingCalculatorTest.php`
Expected: PASS for manual clearing totals, bank direction, and cash isolation.

Run: `php artisan test`
Expected: no new failures; report any pre-existing failures separately without broadening this feature’s scope.
