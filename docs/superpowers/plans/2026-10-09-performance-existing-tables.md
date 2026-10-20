# Existing-table Performance Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Remove full-history work from ordinary POS pages while preserving transaction, inventory, permission and financial behaviour.

**Architecture:** Keep the existing database and write services. Replace collection-based reports with filtered database projections and pagination, with separately aggregated totals. Maintain balances through source writes and an explicit reconciliation command, not report GETs.

**Tech Stack:** PHP 8.3.26, Laravel 13, MySQL 8.4.3, Pest, isolated SQLite tests.

**Spec:** `docs/superpowers/specs/2026-10-09-performance-existing-tables-design.md`

## Global Constraints

- Work in C:\laragon\www\project without initialising Git or deleting notes/history. Create recoverable pre-edit file snapshots and a progress ledger; this directory is not a Git checkout.
- No new dependencies, business tables or cached monetary read models. No live repair without backup and a reviewed discrepancy report.
- Preserve payment/stock flows, financial rounding, cost fallback precedence, permissions, edit/cancel safeguards, print selections, existing page sizes and numbered pagination.
- Report GETs must not write inventory or financial rows. Every affected aggregate and page must use the same filters and deterministic ordering.
- Test DB must be SQLite :memory: or a clearly named disposable MySQL test database, never stagging_project1. Explicitly set APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory: and DB_URL empty for normal tests.
- Add only reviewed additive indexes. The live migration table is empty: never run unscoped migrate, migrate:fresh, historical migrations or ad-hoc ALTER against it.
- Browser rendering, load testing, server tuning, deployment caches, backup execution/retention redesign and unrelated form validation are deferred.
- The PHP commands below use C:\laragon\bin\php\php-8.3.26-Win32-vs16-x64\php.exe when php is not on PATH. Tests may not run until the isolated connection is confirmed.

## Review Focus

- Purchase-header and payment-ledger IDs can differ: correct purchase balances and note links must still resolve (Task 1).
- A stored zero differs from a missing snapshot value; uppercase historic snapshots and orphaned products must remain renderable (Tasks 2 and 3).
- Two notes with the same date must not be duplicated/skipped on adjacent pages; global totals must not shrink to the page (Tasks 2–5).
- Legacy Giro, null clearing dates and date-boundary clearing must retain Hold/Cair and normal-status visibility rules (Tasks 4–6).
- A source note edited/cancelled or protected by a Giro hold must keep existing balance/stock protection, and GETs must never repair history implicitly (Tasks 1 and 9).

## Execution and completion record

Implement inline after plan approval. Use docs/superpowers/plans/2026-10-09-performance-existing-tables-progress.md for per-task RED/GREEN results, rulings, changed-file snapshot locations and benchmark evidence. Do not substitute Git commits with invented commit IDs. Keep snapshots and ledger until the user has reviewed the result.

Before each task read its brief, write the regression, observe its expected failure, implement, rerun focused tests and the full isolated suite. Record any existing suite failures by name; investigate them rather than weakening assertions or silently broadening this refactor. Each task has a meaningful independently testable deliverable.

### Task 1: Maintained financial balances and explicit reconciliation

**Files:** Modify app/FinancialBalanceService.php, app/Models/PembelianBarang.php, app/Models/PenjualanKantor.php, app/Models/PenjualanSales.php, app/Http/Controllers/PelunasanController.php, app/Http/Controllers/PotongNotaController.php, bootstrap/app.php; create app/Services/FinancialBalanceReconciler.php and app/Console/Commands/ReconcileFinancialBalancesCommand.php; test tests/Feature/FinancialReadPerformanceTest.php and existing purchase/sales/Giro tests.

**Interfaces:** FinancialBalanceReconciler::inspect(): array returns eligible, missing, inconsistent and protected discrepancy summaries with source identity. FinancialBalanceReconciler::repair(): array reuses safe transaction-specific synchronisation and never resets applied payments. Command financial-balances:reconcile defaults to inspection; --repair is explicit. Existing syncOfficeSale, syncRouteSale and syncPurchase signatures remain unchanged.

- [ ] Write regressions: status/Pelunasan/Potong Nota GETs emit no INSERT/UPDATE/DELETE and no source-history scan; a deliberately missing balance is reported but GET does not create it; purchase/header IDs 10 and 20 resolve the balance linked to ledger 20. Pin existing create/edit/cancel/hold protection and inspection of already-applied balances.
- [ ] Run `php artisan test tests/Feature/FinancialReadPerformanceTest.php`; expected RED for GET synchronisation and mismatched purchase relation.
- [ ] Implement read-only coverage inspection first and run it against the configured DB using read-only transactions. If discrepancies require repair, record them and stop deployment of GET removal until a reviewed backup/repair resolves them; continue independent tasks.
- [ ] Replace page syncAll dependencies only after coverage is verified; scope source relationships correctly. Fix missing write synchronisation if a behavioural test demonstrates a gap, preserving transaction locks.
- [ ] Run focused file plus existing transaction/Giro/Pelunasan tests, then full suite; expected GREEN with preserved amounts, no GET writes and constant query count when source history grows.

### Task 2: Database-paginated stock history

**Files:** Create app/Queries/StockMovementQuery.php and app/Queries/JsonRows.php; modify app/Services/BarangStockHistoryService.php, app/Http/Controllers/BarangStockHistoryController.php; test tests/Feature/StockHistoryPerformanceTest.php, tests/Unit/BarangStockHistoryViewTest.php, tests/Integration/MySqlStockMovementTest.php.

**Interfaces:** JsonRows::source(string $tableAlias, string $jsonColumn, string $path, string $rowAlias): string returns a trusted internal JSON-table expression for MySQL or SQLite, never a user-provided SQL identifier. StockMovementQuery::query(?int $barangId, ?CarbonInterface $from, ?CarbonInterface $to): Query\Builder returns the shared projection from the specification. BarangStockHistoryService::paginate(?Barang $barang, ?Carbon $from, ?Carbon $to, int $perPage): LengthAwarePaginator replaces controller-side collection slicing. Retain build compatibility only if another consumer is found.

- [ ] Write mixed-source fixtures with incoming purchase/nested bonus, office outgoing/nested bonus, uppercase route snapshots, active returns, shortage stock returns, surplus return_stock and outlet_sale. Hand-assert names, units, quantities, explicit-zero values, dates and exclusion of non-master-stock events. Test date/product filters, equal-date pages and page sizes 5/10/25/50.
- [ ] Run `php artisan test tests/Feature/StockHistoryPerformanceTest.php`; expected RED for missing movement rows, per-item queries and collection pagination.
- [ ] Implement relational and JSON movement branches with UNION ALL; push filters into branches and order by occurred_at plus stable source/parent/ordinal identity. Count in SQL, fetch page rows only, convert dates for the existing view. Correct historical key interpretation without monetary guessing.
- [ ] Run SQLite behavioural tests and isolated MySQL JSON integration fixtures; expected identical rows and no history-sized product queries. Record visible report corrections; never modify master inventory.
- [ ] Run full isolated suite; expected GREEN. Compare read-only production-shaped query timings without invoking writes.

### Task 3: Profit report pagination and formula-equivalent aggregates

**Files:** Create app/Queries/ProfitReportQuery.php; modify app/Http/Controllers/ProfitReportController.php and app/ProfitReportService.php only if needed for shared result presentation; test tests/Feature/ProfitReportPerformanceTest.php and tests/Integration/MySqlProfitReportTest.php.

**Interfaces:** ProfitReportQuery::headers(array $filters): Query\Builder projects source, id and date for combined numbered pagination. ProfitReportQuery::totals(array $filters): array returns harga_jual, modal_barang, bonus, bonus_disc and profit for the full filtered set. Task 2 JsonRows supplies office-array expansion. Existing calculateOffice/calculateSales remain the parity reference.

- [ ] Add literal-value fixtures exercising every formula branch: sequential discount rounding, invoice discount, route PPN, nested/nota bonuses, return lines, missing product, snapshot null versus zero, different office/sales cost precedence. Add equal-date mixed-source paging, source/search/date filters and totals exceeding one page.
- [ ] Run `php artisan test tests/Feature/ProfitReportPerformanceTest.php`; expected RED for full matching-note hydration/query budgets.
- [ ] Paginate combined headers, load details for those IDs only and compute separate grouped totals. Preaggregate each child collection independently before joining so child multiplicity cannot duplicate totals. Keep integer casts/rounding equivalent to current PHP formulas.
- [ ] Verify MySQL/SQLite aggregates against hand-checked values and current reference calculations; run focused and full suite, expected GREEN. Benchmark broad-period queries; do not claim constant work for a global aggregate over matching rows.

### Task 4: Query-paginated Hold Giro with legacy compatibility

**Files:** Create app/Queries/GiroStatusQuery.php; modify app/Http/Controllers/PelunasanController.php; test tests/Feature/GiroStatusPerformanceTest.php plus existing GiroPelunasanFlowTest.php and GiroHoldTest.php.

**Interfaces:** GiroStatusQuery::query(string $accountType, array $filters, CarbonInterface $asOf): Query\Builder returns unioned ledger/legacy rows with balance ID, hold ID, instrument amounts and dates, no_giro and computed giro_status. Page adapters retain existing FinancialBalance view properties and source-note print links.

- [ ] Add fixtures for original/converted/legacy Giro, multiple instruments on one balance, partial conversion, null date, same-day clearing and Asia/Makassar boundary. Check search/no_giro, piutang wilayah max two, utang, status/date filters, equal-date pagination, and full filtered totals.
- [ ] Run `php artisan test tests/Feature/GiroStatusPerformanceTest.php`; expected RED for fetching all hold/legacy models before filtering.
- [ ] Build SQL UNION ALL with legacy NOT EXISTS holds; filter and aggregate in SQL, fetch page only, then adapt records to the existing template. Preserve ledger instrument amount and legacy balance amount semantics separately.
- [ ] Run focused and existing Giro files and full suite; expected GREEN. Confirm print IDs remain financial-balance IDs and repeated instruments do not print duplicate source notes.

### Task 5: Financial status totals and bounded note/return selection

**Files:** Create app/Queries/FinancialStatusQuery.php; modify app/Http/Controllers/PelunasanController.php, app/Http/Controllers/PotongNotaController.php, app/Http/Controllers/ReturBarangController.php and their existing selection views; test tests/Feature/FinancialStatusQueryTest.php and tests/Feature/FinancialSelectionPerformanceTest.php.

**Interfaces:** FinancialStatusQuery::normal(string $accountType, array $filters): Eloquent\Builder owns the current Kredit visibility predicate. Shared filtered builders serve original/remaining summary and page/count. Existing GET account/party/balance parameters and POST identifiers remain supported; selectors add query-string paging/search without changing settlement payloads.

- [ ] Pin normal status visibility for remaining Kredit, deduction-only balance, fully Transfer-paid Kredit, fully Giro-converted Kredit, legacy null-channel payments, original Cash/Transfer/Giro and mixed-case payment names. Check exact filtered totals and read-only query counts.
- [ ] Test an eligible nota/return beyond the first selector page remains discoverable/selectable; Bayar preselects the correct account, party and nota even outside page one. Submitted items/amounts still revalidate and lock under existing write paths.
- [ ] Run both new feature files; expected RED for repeated summary scans and unbounded selectors.
- [ ] Consolidate summary sums, retain visibility conditions, SQL-filter remaining selectable returns and paginate long selectors while retaining selected rows. Do not impose a silent hard cap on eligibility.
- [ ] Run focused plus Pelunasan/Retur/Giro tests and full suite; expected GREEN with unchanged settlement and Potong Nota effects.

### Task 6: Index-friendly dates, exact selections and additive indexes

**Files:** Create app/Queries/ReportDateRange.php and database/migrations/2026_10_09_000001_add_report_performance_indexes.php; modify affected recap controllers, app/DailyClosingCalculator.php, app/Http/Controllers/DashboardController.php and report builders; test tests/Feature/ReportDateFilterTest.php and tests/Feature/ReportIndexMigrationTest.php.

**Interfaces:** ReportDateRange::apply(Eloquent\Builder|Query\Builder $query, string $column, ?string $from, ?string $to, bool $dateOnly = false): void emits direct DATE comparisons or half-open DATETIME ranges. Callers supply trusted columns. Backwards-compatible dropdown ID parameters coexist with old code/name search parameters.

- [ ] Test from-only, to-only, leap/month-end, midnight, next-day exclusion and equal-date ordering. Test exact outlet ID selection versus old substring name URLs. Test existing/missing index cases and migration down ownership so unrelated indexes survive.
- [ ] Run new feature files; expected RED for date-function scans/single-boundary omissions and missing verified indexes.
- [ ] Refactor date predicates; select indexes using actual EXPLAIN rather than installing every candidate. Cover sales/date-ID, history/date-ID, office nota joins and verified source/date reporting lookups. Retain legacy payment normalization and avoid unverified unique constraints.
- [ ] Run migrations only on isolated tests first. Compare read-only MySQL query plans/timings. Inspect live schema/migration state; back up before applying only this explicit migration path. If safe deployment cannot be verified, leave it unapplied and report why.
- [ ] Run full suite; expected GREEN. Record which indexes were applied and measured effects separately from code changes.

### Task 7: Backend payloads and grouped report summaries

**Files:** Modify app/Http/Controllers/PenjualanSalesController.php, app/Http/Controllers/DashboardController.php, app/Http/Controllers/DailyClosingController.php, app/DailyClosingCalculator.php, app/Http/Controllers/ReturBarangController.php, app/Http/Controllers/TblKelebihanbarangController.php, app/Models/KelebihanBarangItem.php, app/Http/Controllers/BarangController.php and resources/views/barang/index.blade.php; test tests/Feature/ReportPayloadPerformanceTest.php, tests/Feature/DashboardReportTest.php and existing DailyClosing/Kelebihan/Retur tests.

**Interfaces:** Preserve existing controller/view data keys. Reuse Task 6 date helper. Kelebihan aggregate uses active process quantities; remainingQuantity uses a preloaded aggregate when available and retains locked-write revalidation when not.

- [ ] Add real-output/query-budget tests for recap tooltip/details, unchanged dashboard popularity ranking, opening/current chart balances, Pemutihan totals with negative/null edge values and remaining quantities after active/cancelled processes. Pin closing categories, cash/bank, bonus fallback names, saved JSON details and backup invocation.
- [ ] Run new focused files; expected RED for unnecessary model hydration, repeated product/Satuan queries and unbounded summary collections.
- [ ] Remove proven-unused relationships/columns; keep all eager keys. Replace summary-only item hydration with grouped sums/counts. Fetch chart-window columns rather than every closing's detail JSON. Preload closing bonus fallbacks and avoid duplicated source reads without altering calculations.
- [ ] Run focused and existing domain tests, then full suite; expected GREEN. Recheck SELECT projections against every affected Blade/print consumer.

### Task 8: Bounded searchable dropdown data

**Files:** Modify routes/web.php, affected existing sales/office/purchase/return controller lookup actions and their filter/input views; create tests/Feature/ReportDropdownPerformanceTest.php.

**Interfaces:** Existing Select2 controls receive an authenticated lookup response with results[{id,text}] and pagination.more. Support selected-ID label hydration; exact filter IDs map to Task 6 equality paths. Existing URL parameters remain accepted. Endpoint limits default 20, maximum 50; preserve route availability and outlet/wilayah eligibility predicates.

- [ ] Test empty/partial searches, paging beyond 50 records, selected option beyond page one, clear/reset, same-name distinct outlets, route eligibility and denial for users without the existing page permission. Responses must not contain full unrelated history or financial snapshots.
- [ ] Run `php artisan test tests/Feature/ReportDropdownPerformanceTest.php`; expected RED for full option-list loading and absent paged endpoints.
- [ ] Implement authenticated bounded queries and update existing search controls without changing border styling, labels or the transaction flow. Preserve selected route/outlet metadata and initial edit/Bayar values; keep item search's working limit/debounce.
- [ ] Run dropdown, permission and source transaction tests and full suite; expected GREEN. Browser rendering profiling remains deferred and is not claimed verified.

### Task 9: Regression budgets, MySQL parity and final review

**Files:** Create tests/Support/QueryAudit.php, tests/Integration/MySqlReportPerformanceTest.php and docs/superpowers/plans/2026-10-09-performance-verification.md; update new feature files only for shared test helpers. Preserve all existing test assertions unless a reviewed behaviour correction requires a documented replacement.

**Interfaces:** QueryAudit is test-only and records SELECT count, writes, affected tables and selected-page hydration. MySQL suite is explicitly opt-in and rejects any non-disposable database name; it never changes the configured live database.

- [ ] Add growth tests comparing small and 20,000-note disposable fixtures: stock/product query count does not grow per item, page-detail retrieval is bounded, totals remain correct and report requests produce no writes. Include empty/tied/edited/cancelled/legacy cases from Review Focus.
- [ ] Run these tests and inspect failed budgets before any final tuning; expected existing leftover regressions to fail by behaviour, not machine-specific milliseconds. Fix only demonstrated in-scope defects through RED/GREEN.
- [ ] Run `php artisan test --compact` with explicit isolated connection and opt-in isolated MySQL JSON/parity tests. Expected no unreported failures; record skips/limitations and any pre-existing failures by name.
- [ ] Run read-only before/after live-shaped measurements for sales recap, status query, history, Kartu Stok, profit and Giro. Record counts/totals/page timing separately, with no browser/concurrency claims.
- [ ] Perform final fresh-context review using the requesting-code-review skill, addressing important findings with regressions; preserve original snapshots. Deliver edited files, tests/results, index/reconciliation deployment status, known report corrections and the deferred-work list. Never label unfinished/unverified tasks complete.
