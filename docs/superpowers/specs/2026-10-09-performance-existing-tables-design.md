# Existing-table performance refactor

Status: approach and implementation plan approved on 2026-10-09; implementation and final verification performed 2026-10-09/10. See the progress ledger and verification report for results and limitations.

## Intent and success criteria

The user wants the existing POS to handle its current tens of thousands of notes without full-history work on ordinary page requests. Preserve the transaction process, permissions, stock movements, payment visibility, financial calculations, printed output, filters, and history. Optimise the existing tables rather than introduce a new stock ledger or delete historical data.

The audit target is C:\laragon\www\project, currently configured for MySQL database stagging_project1. The repository is not a Git checkout. This document changes documentation only; implementation and database deployment require the later reviewed plan.

Success is demonstrated by equivalent output on representative fixtures, bounded page-detail hydration, no per-history-item query growth, read-only report requests, better MySQL plans, and before/after measurements under identical filters. Do not promise a fixed HTTP latency from CLI measurements.

## Scope and explicitly deferred work

Implement in the audit's order: financial synchronisation; stock-history queries; other collection-paginated reports; balance/status aggregates; date filters and indexes; narrower payloads; performance regression protection.

Deferred until a later review: browser rendering profiling, concurrent-user/load testing, server memory/I/O tuning, deployment cache/debug configuration, asynchronous backup redesign and retention, global form-event optimisation, and unrelated validation/UI changes. Existing closing-plus-backup behaviour remains unchanged. No new dependencies, new business tables, historical deletion, or materialised monetary cache.

## Current implementation evaluation

### Useful patterns to retain

- Sales, office, purchase, and settlement-history recaps already use database pagination.
- Source transaction create/update paths call transaction-specific FinancialBalanceService methods.
- Transactions use locks around sensitive stock and settlement writes; preserve these locks and atomicity.
- Item search is bounded to 20 results and existing forms debounce searches.
- ProfitReportService expresses the current monetary rules in reusable calculation methods.
- Permission enforcement and existing pages remain the interface; this is not a navigation redesign.

### Problems to address

- Financial page controllers call syncAll on GET, hiding complete source-table reads and possible writes inside rendering.
- Stock history mixes source queries, snapshot interpretation, filtering, fallback lookups, ordering, and pagination. Its route product fallback is lazy and historical snapshots use different key casing.
- Profit and Giro pages call get before their custom paginator; an output page size is not a work limit.
- Status queries duplicate complicated visibility conditions across sums, count, and page retrieval.
- Several relationships omit the leading account-type column of the existing balance index. The purchase header's balance relation assumes an ID equal to its payment ledger ID.
- Monolithic controllers repeat date-boundary and search handling. Refactor only the query responsibilities affected by performance, not unrelated transaction code.
- Whole Eloquent models and JSON snapshots are loaded when a report needs a few fields or a count.
- Existing stock-history tests verify view/source strings but do not pin actual movement behaviour or query growth.

The review is evidence-based, not a general formatting rewrite. Do not restructure all controllers or rename public endpoints merely to improve style.

## Preservation contract

- Keep account types, payment types, early settlement, partial settlement, Potong Nota, original Giro and Kredit-to-Giro rules unchanged.
- Keep fully Transfer-settled Kredit visible as Lunas; retain current normal-status versus Hold Giro visibility and legacy null-channel treatment.
- Keep existing Fresh Money cash/bank classification, Giro clearing dates, incentive timing, and closing snapshot totals.
- Preserve source edits/cancellations, held-Giro protection, Allow Edit restrictions, and print selection semantics.
- Do not change office/sales profit cost precedence, PPN treatment, integer rounding, discounts, or bonus valuation during optimisation.
- Preserve historical sources and page sizes, empty states, query-string filters and numbered pagination.
- Use a deterministic tie-breaker when dates are equal; do not silently drop or duplicate rows across adjacent pages.
- No inventory or monetary writes from report GET requests after reconciliation prerequisites are satisfied.

## 1. Move financial reconciliation out of page loading

Treat financial_balances as the maintained read model already present in the system. Verify every source create, edit and cancellation path keeps it correct. Purchasing source_id is TblBelibarang.id; office/sales source IDs are their sale-header IDs. Fix relationship traversal without assuming purchase/payment IDs match.

Provide an explicit reconciliation command with a read-only check mode and an opt-in repair mode. Check for missing eligible balances and inconsistent source metadata/amounts against the existing service rules. Do not overwrite settlements, deductions, Giro holds, or paid history to achieve alignment. Emit counts and non-sensitive identifiers, not credentials or unnecessary party data.

Run the check before removing GET dependencies. If repair is required, prepare a backup and a reviewed repair summary; do not silently run syncAll on the user's database. Check mode may scan in chunks because it is maintenance, not a page request. Normal requests must not fall back to a full reconciliation when a balance is missing.

Reuse transaction-specific synchronisation within existing writes. Keep explicit maintenance reconciliation available for imported/external data; normal page visits will no longer be an implicit import process.

## 2. Query stock movements from existing tables

Separate stock-history query construction from final row presentation. Expose a database-paginated read API to BarangStockHistoryController. Build a common movement projection across relational sources and JSON source arrays, combined with UNION ALL, with database filters, count, stable ordering, limit and offset.

Projection: occurred_at, source discriminator, parent ID, line discriminator/ordinal, product ID/name, unit, quantity, reference, direction and amount. Product/date constraints must be pushed into source queries before presentation. Limit model hydration to the requested page; do not collect all movement rows or query a product once per historical item.

MySQL uses JSON_TABLE for purchase/office arrays and nested bonuses. SQLite test coverage uses JSON expansion through the driver's supported JSON functions. Keep driver-specific expressions in a focused query component, with bound input and a shared projection. Integration verification on MySQL is required; SQLite alone cannot prove MySQL query plans.

Preserve name/value precedence through a tested snapshot adapter: understand lowercase and historical uppercase fields, distinguish missing values from an explicit zero, and never infer a monetary field with an ambiguous meaning. Keep unit quantities as recorded; do not invent conversions.

Stock history must include only sources that change master stock: purchases/bonuses, office sales/bonuses, route dispatch, main-stock return dispatch, active return-to-master processes, active shortage stock-return resolutions and active surplus return_stock processes. A surplus outlet_sale does not increase master stock and must not appear as stock received. Preserve confirmed historic return_stock representations; do not assume a new field exists on all old snapshots.

The current omission of parent IDs in some eager queries and mixed snapshot casing are report defects. Behavioural tests will explicitly cover their corrections. Report any resulting visible history correction to the user; it must not modify stored inventory or notes.

## 3. Database pagination for profit and Giro reports

For profit reports, combine source headers into an ordered database-paginated set and hydrate only the selected notes' details. Compute the global filtered totals separately using grouped line aggregates, office JSON expansion and current monetary rules. Preaggregate each one-to-many child separately before joining so bonuses/items do not multiply amounts.

ProfitReportService remains the reference for formula parity. Include route return items, item/nota bonuses, current-master-versus-snapshot cost fallback differences, missing/deleted master records, PPN, sequential percentage rounding and invoice discounts. Do not switch the report to historical-only cost as an incidental optimisation.

For Hold Giro, UNION ALL instrument rows with legacy original-Giro balances lacking a hold. Push account/search/wilayah/date/status filters into the query. Derive Hold/Cair at the configured Asia/Makassar date boundary; a null due date remains Hold. Ledger rows use instrument amount/issue date/clearing date; legacy rows keep their existing balance amounts. Aggregate over the complete filtered set, paginate, then adapt page rows to the existing view/print contract.

Keep note selection one at a time and preload a Bayar-linked selection. Long party invoice/return selectors must use a bounded endpoint or pagination that can retain the selected row and continue to discover all eligible records; a hard limit that hides eligible notes is not acceptable.

## 4. Shared query predicates and summary aggregates

Extract reusable query scopes/builders for the affected financial reports so totals, count, page records and selected printing apply the same rules. Normal status combines original and remaining sums in one aggregate query. Counts may remain separate for numbered pagination; do not change the UI to cursor pagination without later agreement.

Use SQL withCount/withSum or grouped preaggregates for quantity/count summaries. Kelebihan remaining quantities must include only active process consumption. Reuse aggregates within an operation without removing write-side revalidation/locking.

Keep free-text substring search semantics. Exact dropdown selections may use IDs/equality through a backwards-compatible parameter path; retain existing name/code URL behaviour. Do not replace arbitrary text search with exact equality or reduce choices silently.

## 5. Date filters, relationships and indexes

For datetime fields, translate inclusive local dates into >= start and < day-after-end. For DATE columns, compare dates directly. Preserve existing timezone and handle each supplied boundary independently. Use stable date-plus-ID sorting.

Balance relationships must include the correct account and source type or use an index matching verified source lookups. Purchasing relationships traverse the actual payment record, including fixtures where the two IDs differ.

Candidates to validate with EXPLAIN: sales and history date/ID ordering, office nota-code joins, balance source/account lookups and status/due ordering, settlement existence checks, transaction created_at/tgl_lunas reporting, route movement dates and Giro issue/clearing dates. Do not add every candidate blindly. Prefer non-unique indexes unless duplicate data has been checked and a business invariant requires uniqueness.

Use additive, explicitly scoped migrations with safe down behaviour. This database has existing tables but an empty migrations table; never run all historical migrations, migrate:fresh, or direct ad-hoc live ALTERs. Inspect index existence, back up before applying the new performance migration, and deploy only its reviewed path after tests. A failed/pre-existing schema mismatch must be reported, not hidden.

Do not reclassify historical payment strings. Retain case/whitespace compatibility; any indexed normalisation strategy must be additive and prove existing rows match the previous semantics.

## 6. Narrower backend payloads

Fetch only columns required by each report while retaining relationship keys. Remove unused sales recap relationships after tracing Blade/print consumers. Load repeated Satuan choices once, not per edit modal. Replace report-only child hydration with aggregates when details are not displayed.

Dashboard popular products use grouped source data instead of all sales-item models. Opening chart balances use aggregates and fetch only the requested date window, without historical calculation_details JSON. Daily Closing should avoid overlapping source reads and preload bonus fallback products, but preserve full financial calculations and persisted details.

Remote dropdown query plumbing may be introduced where it avoids complete large option lists, retaining the current search control, selected label, clear/reset behaviour, border styling and permissions. Visual rendering optimisation itself remains deferred.

## Verification and rollout

- First capture behavioural fixtures for affected outputs and existing financial/stock rules.
- Add failing regression tests before each change; use isolated SQLite :memory: for normal tests, with no live RefreshDatabase executions.
- Add MySQL-specific JSON/query integration checks against an isolated disposable database before shipping those expressions. Never populate the user's database with benchmark fixtures.
- Assert report GETs perform no writes and query counts do not grow per movement/source item. Assert only page details are hydrated; filtered global totals remain exact.
- Compare original and optimised calculations on representative fixtures and read-only source data, including historic keys, mismatched IDs, nulls, same-date ties, edited/cancelled notes and legacy Giro.
- Benchmark identical read-only MySQL queries/filters before and after each phase, distinguishing count, totals and page costs. Wall-clock observations are evidence, not flaky CI pass thresholds.
- Run existing transaction, Giro, closing, permission and return tests; investigate pre-existing failures separately and do not label them fixed without verification.
- Use recoverable file snapshots because this directory has no Git history. Do not initialise Git or discard user changes. Record exact edited files and migration deployment status.

Implementation was performed inline after approval. The approved implementation plan includes one fresh-context final code review, performed read-only using the requesting-code-review skill; no implementation tasks were delegated.
