# Multiple Piutang Nota Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let users add multiple exact Piutang nota codes from outside the selected wilayah to Status Piutang.

**Architecture:** Keep the existing server-side grouped query, changing the explicit override from one code to a deduplicated list of codes inside the wilayah condition. Extend the current revealable input area with repeatable input rows; keep the same route, existing filters, totals, pagination, and print selection.

**Tech Stack:** PHP 8.3, Laravel 13, Blade, Pest.

**Spec:** `docs/superpowers/specs/2026-10-25-multiple-piutang-nota-design.md`

## Global Constraints

- Only selected Piutang wilayah is bypassed; account type, Kredit eligibility, search, date, and status filters remain active.
- Existing single-code query parameters remain accepted where practical.
- No schema, route, dependency, or unrelated page changes.
- Preserve unrelated modifications already present in the dirty checkout; do not commit.

## Review Focus

- Multiple notes from other wilayahs must all be included while the selected wilayah rows remain present; test with two exact codes.
- A manually added code already in the selected wilayah must not duplicate the row; test deduplicated result behavior.
- The added codes must still obey current search/date/status filters; keep those constraints in the SQL query test.
- Empty input rows must not create bogus note matches; test normalization of blank entries.
- Older single-string `manual_nota` query input must remain usable; test scalar-to-list normalization.

---

### Task 1: Support repeatable manual nota rows on Status Piutang

**Files:**
- Modify: `app/Http/Controllers/PelunasanController.php`
- Modify: `app/Queries/FinancialStatusQuery.php`
- Modify: `resources/views/potong-nota/status-keuangan.blade.php`
- Test: `tests/Unit/FinancialStatusManualNotaQueryTest.php`
- Test: `tests/Feature/PelunasanTest.php`

**Interfaces:**
- Consumes: existing `statusPage()` filters and `FinancialStatusQuery::normal()` query.
- Produces: normalized `$filters['manual_nota']` as a deduplicated array of trimmed non-empty codes; query includes any code through `whereIn` grouped with the wilayah condition.

- [x] **Step 1: Write/update failing tests**

Update the query test to pass two manual codes and assert the query groups `whereIn(source_code, codes)` with the selected wilayah while retaining search, date, and status predicates. Extend the feature test to assert multiple cross-wilayah notes are present and a note already in the selected wilayah remains a single row. Cover the legacy scalar filter and blank-code normalization.

- [x] **Step 2: Run focused tests and confirm the missing behavior**

Run: `vendor/bin/pest tests/Unit/FinancialStatusManualNotaQueryTest.php`
Expected: FAIL because the query currently treats the code as a single scalar.

Run: `vendor/bin/pest tests/Feature/PelunasanTest.php --filter="adds manually selected piutang"`
Expected: FAIL on the current single-code behavior when SQLite PDO is available; otherwise record the environment error (`could not find driver`).

- [x] **Step 3: Normalize submitted codes and update the grouped query**

Accept either one legacy string or an array; validate each item, trim it, remove blanks and duplicates, then pass the resulting list to `orWhereIn('source_code', $codes)` only when a wilayah is selected. Leave the other filter predicates outside that grouped wilayah-or-code condition.

- [x] **Step 4: Add/remove repeatable Blade input rows**

Keep the existing **Tambah Nota** reveal action. Render one `manual_nota[]` row when opened, add rows with **+ Tambah Nota**, allow each row to be removed, and preserve submitted code values when results reload. Keep the existing **Tampilkan Nota** submit action and hidden active filters.

- [x] **Step 5: Verify focused behavior and syntax**

Run: `vendor/bin/pest tests/Unit/FinancialStatusManualNotaQueryTest.php`
Expected: PASS for two codes, deduplication, preserved filters, blank entries, and legacy scalar input.

Run the focused `PelunasanTest.php` case, PHP syntax checks, Blade compilation, and `git diff --check`. Report any environment-blocked tests; do not alter unrelated files to work around them.
