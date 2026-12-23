# Transfer Pelunasan in Sales Closing Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Show posted Piutang Kredit → Transfer pelunasan in the Penjualan Cash / Transfer closing card and detail list, without changing its bank receipt or counting it twice.

**Architecture:** Extend `DailyClosingCalculator::calculate()` using the existing `$bankTransferReceivables` collection. Add the amount and payment rows to the sales summary, but subtract the settlement from cash-only Fresh Money just like direct Transfer sales. Remove the distinct Pelunasan Transfer line in the Blade bank breakdown; leave the bank aggregate and its underlying audit data intact.

**Tech Stack:** Laravel, PHP, Blade, Pest, MySQL; test with Laragon PHP 8.3.26 and SQLite test database.

**Spec:** `docs/superpowers/specs/2026-12-20-transfer-pelunasan-closing-design.md`

## Global Constraints

- No schema, payment, or existing saved `daily_closings` row changes.
- Include only posted incoming Piutang Transfer in the sales card; Utang Transfer stays a bank outflow.
- Preserve Makassar payment-day selection, Giro behavior, and existing direct Cash/Transfer sales.
- No double counting in `fresh_money`, `total_inflow`, or `fresh_money_bank`.

## Review Focus

- An incoming Transfer at the closing-day boundary appears on the correct Makassar date and not the next date (Task 1 test).
- A posted Utang Transfer does not appear as sales (Task 1 test).
- Giro and cash pelunasan do not enter the new Kredit → Transfer detail (Task 1 test).
- The sales detail sum equals its card amount, while bank and cash-only totals are unchanged (Task 1 test).
- The bank panel has no separate Pelunasan Transfer line but still explains the combined Transfer total (Task 2 view test).

---

### Task 1: Classify Incoming Transfer in the Sales Card

**Files:**
- Modify: `app/DailyClosingCalculator.php`
- Modify: `tests/Feature/GiroClosingFlowTest.php`

**Interfaces:**
- Consumes: existing `$bankTransferReceivables` collection in `DailyClosingCalculator::calculate()`.
- Produces: `sales_cash_transfer` and `calculation_details.detail_rows.sales_cash_transfer` including Piutang Transfer; `calculation_details.sales.credit_transfer_settlements` for the card breakdown.

- [x] **Step 1: Write a failing behavior test**

Use the existing closing fixtures to create a Rp90,000 posted Piutang Transfer, a posted Utang Transfer, and a Giro payment. Assert on the payment day that `sales_cash_transfer` and its detail rows include only the Piutang Transfer, `fresh_money` and `total_inflow` remain cash-only, `fresh_money_bank` retains the net transfers, and the following day excludes the payment. Also update the existing Giro closing flow assertions that intentionally expected no Transfer in the sales card.

- [x] **Step 2: Run the targeted test and confirm RED**

Run: `C:\laragon\bin\php\php-8.3.26-Win32-vs16-x64\php.exe artisan test tests/Feature/GiroClosingFlowTest.php`

- [x] **Step 3: Make the minimal calculator change**

Add Piutang Transfer to the sales card total and append its `paymentRows()` to card details. Subtract its amount along with direct Transfer sales when deriving cash-only `freshMoneySalesAmount`; leave bank arithmetic, Utang Transfer handling, and legacy cash pelunasan unchanged. Expose a settlement subtotal and count for the view.

- [x] **Step 4: Run the targeted test and confirm GREEN**

Run the same test file; expected: all tests pass.

### Task 2: Clarify the Bank Breakdown and Verify the Report

**Files:**
- Modify: `resources/views/daily-closing.blade.php`
- Modify: `tests/Feature/GiroClosingFlowTest.php`

**Interfaces:**
- Consumes: the Task 1 sales subtotal and existing `calculation_details.bank` fields.
- Produces: sales card subtitle showing Kredit → Transfer and bank breakdown without a separate Pelunasan Transfer line.

- [x] **Step 1: Write a failing view assertion**

Assert the rendered preview shows the Piutang Transfer in the sales detail modal and its subtotal under the card; the bank panel has one combined Transfer figure and no separate `Pelunasan Transfer net` line.

- [x] **Step 2: Run the view test and confirm RED**

Run the targeted test file; expected: the new view assertion fails.

- [x] **Step 3: Update only the closing Blade view**

Add the Kredit → Transfer subtotal to the card subtitle. Replace the separate bank Transfer lines with one combined Transfer subtotal that includes direct Transfer sales and net Transfer pelunasan, preserving the bank total and Giro line.

- [x] **Step 4: Verify targeted and full suites**

Run the targeted test file, then `artisan test`. Compare the live 20 Dec staging preview read-only: sales card Rp90,000, bank Rp165,000, Giro Rp75,000; confirm the payment row and saved closing rows are unchanged. Report any pre-existing unrelated test failure separately.
