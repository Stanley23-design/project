# SDD ledger — plan: docs/superpowers/plans/2026-10-09-performance-existing-tables.md

## State

2026-10-09: approved implementation is in final verification. Backend/query changes and four additive indexes are deployed; business data has not been repaired or deleted. Browser and concurrent-load work remain deferred. Older entries below describe their original checkpoints, not the current state.

Ruling: use recoverable file snapshots and this persistent ledger instead of Git/worktree/commit tooling — C:\laragon\www\project has no Git repository and the user requested work there — cost if wrong: rollback is file-based rather than commit-based. Do not initialise Git or delete snapshots automatically.

## Plan self-review

- Tasks 1–9 cover all six specification implementation sections, reconciliation prerequisites, selector discoverability, query budgets, MySQL parity, safe migration deployment and final review.
- Shared interfaces: Task 3 consumes Task 2 JsonRows; Task 6 applies ReportDateRange to earlier query builders; Task 7 consumes Task 6 ranges; Task 8 sends exact IDs to Task 6 filter paths. Signatures agree and no later-produced interface is required for an earlier task to pass.
- Task 1 live repair and Task 6 live migration deployment have explicit safety gates; a blocked deployment must not be presented as deployed.
- Deferred work is listed separately and will not be folded into this refactor.

## Baseline verification before application edits

Command: PHP 8.3.26 artisan test --compact, with APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL empty. Current database stagging_project1 was not used by the test suite. Closing backup tests mock the external backup operation.

Two runs reproduced the same baseline: 269 tests, 247 passed, 15 failed assertions, 7 errors. Most recent reported duration: 10,853 ms. Exit code 1. These are not regressions from this performance work and no test is weakened to erase them.

### Existing failed assertions (15)

1. AuthenticationTest: users can authenticate using the login screen — user not authenticated.
2. BarangMasterTest: converts complete lower unit stock into dus while retaining the remainder — 10800 versus expected 12000.
3. DailyClosingTest: groups every source by system input day and calculates fresh money once — 0 versus expected 100000.
4. ExampleTest: returns a successful response — 302 versus expected 200.
5. GiroSourceTransactionTest, office dataset: clears a zero day original giro on its issue date for each source transaction — date mismatch (expected 2026-10-05, observed 2026-10-09).
6. PelunasanTest: prints selected piutang and utang notes in separate landscape recap tables — expected print label absent.
7. PenjualanKantorTest: deducts selected pack and pcs stock for an office sale and its bonus — rendered HTML assertion.
8. PenjualanKantorTest: edits an office sale and reconciles regular and bonus master stock — rendered HTML assertion.
9. PenjualanKantorTest: records an immediate office incentive only when the nota selects yes — rendered HTML assertion.
10. PenjualanKantorTest: records office credit incentive proportionally on every pelunasan date — submission validation errors.
11. PenjualanSalesTest: stores a route sale, calculates the invoice, and consumes sale plus bonus stock — 2308 versus expected 2265.
12. PenjualanSalesTest: stores an item level sales bonus tied to the selected barang keluar item — 5 versus expected 6.
13. PenjualanSalesTest: records a full cash incentive only when the nota chooses yes — rendered HTML assertion.
14. PenjualanSalesTest: records credit incentive proportionally for every actual pelunasan date — metode_pembayaran required.
15. ReturBarangTest: connects a sales return to its barang keluar and prevents over return — outlet/item/unit validation errors.

### Existing errors (7)

1. BarangKeluarTest: creates and cancels a manual shortage while keeping warehouse stock balanced — missing kekuranganBarang route parameter.
2. ReturBarangTest: receives an office sale return into return stock and waits for potong nota — ReturBarang not found.
3. ReturBarangTest: applies a customer potong nota to piutang and records it in pelunasan — ReturBarang not found.
4. ReturBarangTest: opens separate input pages for kantor barang keluar and distributor — ReturBarang not found.
5. ReturBarangTest: processes return stock to main stock and then to a distributor — ReturBarang not found.
6. ReturBarangTest: applies distributor potong nota to an open barang masuk payable — ReturBarang not found.
7. ReturBarangTest: rejects tukar barang as a return stock process — ReturBarang not found.

Full individual causes need targeted investigation when a task reaches that domain. A rendered-text failure is not evidence that financial or stock behaviour is wrong; likewise a validation failure must not be dismissed as text-only. Keep baseline failures visible in final verification.

## Implementation tasks

2026-10-09: user approved execution. Tasks 1 and 2 implemented; additional parity/edge verification remains before their completion gate. Task 3 in progress; Tasks 4–9 pending. No live migrations or repairs performed.

Task 1 evidence: 11 new financial-read regressions observed RED then GREEN. Live read-only reconciliation inspection: 13,974 eligible, 0 missing, 0 inconsistent, 0 protected discrepancies. Source cancellation regression demonstrated missing balance cleanup; transaction-specific sync added inside cancellation. Purchase balance now joins through the payment ledger rather than assuming equal IDs.

Task 2 evidence: four new stock-history regressions observed RED then GREEN; combined financial/stock focused run 15/15 passing. MySQL read-only measurement: 64,112 movements, 10-row unfiltered page 2,228 ms (count 574, identities 1,575, selected values 62); product-filtered 174 movements, 10-row page 562 ms. Isolated MySQL fixtures and expanded mixed-source cases still pending. Inventory not changed.

Ruling: use lightweight count and identity projections, then fetch selected values with identity predicates pushed into each UNION branch — full-value materialisation measured 8,129 ms — cost if wrong: three report queries instead of two, covered by page-identity tests.

Ruling: direct cash-office test fixture explicitly invokes transaction-specific balance sync — report GETs no longer repair missing fixture balances — cost if wrong: fixture maintenance differs from production, so original assertions remain intact.

Full suite after both changes: 284 tests, 262 passed, 15 failed assertions, 7 errors. Exactly the 22 baseline failures above; no new suite regressions. Normal test connection remains isolated SQLite :memory:.

Task 3 evidence: new page-hydration regression RED (30 models instead of 10), aggregate regression RED (class absent), then both GREEN; additional sales/office characterization tests GREEN (3/3). Full suite exposed one structural test requiring the old whereDate implementation. Ruling: replace that structural requirement with query-service wiring; existing route/view assertions retained and real date-boundary/page-total tests added — the old assertion pinned the performance defect — cost if wrong: less source-text coverage, offset by request-level checks. Task 3 MySQL and return-line parity remain pending.

Task 4 evidence: instrument hydration RED (30 instead of <=10), missing query RED, then focused Giro 20/20 passing. Same-day SQLite boundary regression caught date-cast storage including midnight; direct half-open next-calendar-date comparison fixes this without DATE(column) scans. Legacy rows remain NOT EXISTS-ledger branches, instrument IDs order tied timestamps, print IDs remain source balance IDs. Additional wilayah/date/filter coverage pending.

Task 5 evidence: RED two SUM scans vs one and 30 eligible-note models vs <=20; GREEN combined financial/Giro files 26/26. Normal predicate extracted unchanged; SUMs combined. Kredit selectors are paginated/searchable with rank-based Bayar preselection, retaining locked POST. Potong Nota/Retur bounded selectors remain pending.

Recoverable checkpoints: C:\Users\USER\Documents\web\performance-snapshots-20261009. Provenance is not uniformly pre-refactor: final review found missing purchase/office controller originals and a sales-controller snapshot already containing part of Task 1. Do not represent this directory as a complete pristine rollback; nothing has been overwritten to manufacture one.

Task 6 evidence: date-range and index-idempotency regressions RED then GREEN. Only four reviewed nonunique indexes deployed via the explicit migration path on stagging_project1 on 2026-10-09. Backup: C:\POS_BACKUP\projectt\stagging_project1_backup_20261009_150232.sql.gz; compressed 10,013,405 bytes, verified decompressed 166,991,032 bytes. No unrestricted migrations or business-data repairs ran. Office lookup EXPLAIN changes ALL/1351 to ref/1; history becomes backward index scan/10. Read-only profit totals before 23,949.6 ms, after 4,204.56 ms, identical five totals. A single run is not a load-test claim; sales optimizer still chooses its previous index and filesort for the narrow example.

Ruling: migration down is deliberately non-destructive because up may encounter an existing index with the same name and cannot prove ownership without another schema record — rollback must not remove a preexisting index — cost if wrong: removing these four performance indexes requires a separately reviewed manual rollback.

Task 7 evidence: Data Barang unit queries RED 12 to GREEN 2; preloaded active surplus quantity RED incorrect 5 to GREEN 3 without item queries; Pemutihan summary RED 40 hydrated models to GREEN 10 with global quantity/value retained. Dashboard RED 30 office notes hydrated to GREEN zero, popularity ties/natural ordering and opening/current balances preserved. Four focused regressions passing. Closing source reads still require consolidation and broader domain verification.

Full suite after partial Tasks 6–7: 297 tests, 273 passed, 17 failed assertions, 7 errors. Two additional failures are old source-text assertions requiring whereDate in closing; investigate and replace with behavior-level date assertions before calling these changes verified. All original 22 baseline failures remain visible.

Ruling: MySQL dialect parity uses one explicitly opt-in integration script rather than three independently bootstrapped scripts — reduces disposable-schema setup and safety duplication — cost if wrong: coverage is shared and must be listed explicitly. Initial 11 checks passed for nested stock JSON, selected identities, office formula parity and index idempotency. Disposable schema codex_perf_test_0dd113aba3f74e71 was removed; no configured database notes were copied or deleted. Sales/returns/Giro/growth coverage is still pending.

Ruling: multi-note Potong Nota controls must use bounded searchable selectors rather than page navigation that can discard unsaved selected notes — implement their bound alongside Task 8 lookups — cost if wrong: Task 5 stays partial until lookup/eligibility tests pass.

Task 8 partial evidence: Sales recap dropdown regressions RED missing endpoint/full 65 options then GREEN bounded 20/default, 50/max, query paging/search/selected-ID hydration, explicit access denial, exact same-name outlet IDs with legacy substring URLs retained. Pelunasan party loading RED 65 vs one selected option then GREEN with bounded endpoint and selected label. Office input RED full options then GREEN selected/old-input only; endpoint returns status, wilayah and region ID, event handler copies metadata before updating fields. Original Select2 border CSS retained. Five dropdown regressions passing; other source/return selectors and route eligibility still pending.

Ruling: closing source-text tests now require equivalent direct half-open predicates instead of whereDate — the prior requirement contradicted the approved index-friendly refactor — cost if wrong: implementation-text coverage changes, offset by two real SQLite boundary tests (legacy/ledger clearing on exact date, cumulative closing excluding next day), both passing; all other unit assertions retained. Combined closing/dropdown focused run 11/11 passed before the additional office coverage.

Ruling: AJAX option validation returns JSON 422 locally because the application intentionally renders web-route validation as redirects — keep existing global exception behavior untouched — cost if wrong: validation response handling differs only for these new JSON endpoints; max-limit rejection covered by regression.

Additional Task 7 evidence: closing overlapping-source regression RED two purchase reads then GREEN one source read each for purchase/office/route. Input-day versus paid-day classifications retain separate collections; past-input Cash settled today and current-input Kredit remain distinct (100/200 hand assertions). Closing plus Giro focused 21/21 passing.

Additional Task 2 evidence: duplicated office ledger bonus regression RED two movements then GREEN one; stock JSON uses the same first ledger identity as the source relation/profit query. No invoice or ledger rows changed.

Additional Task 6 evidence: four controller date-function regressions RED then GREEN for purchase/route/surplus/expense recaps. The test explicitly recognizes SQLite strftime as well as MySQL DATE; to-only sales recap request also passes. Six date checks passing.

Additional Task 8 evidence: sales input choices RED full lists then GREEN only selected/old values; available-route endpoint reuses existing normal-or-resale stock eligibility, excludes closed and empty routes, outlet options enforce route wilayah and return status/wilayah metadata. Six dropdown regressions passing. Office and sales selected events explicitly hydrate option data attributes. Purchase/return controls still pending.

Additional Task 5 evidence: customer Potong Nota RED 30 returns hydrated then GREEN one selected return, first 20 note options plus old selections, all remaining notes discoverable through authenticated bounded search. Shared SQL allocated-amount eligibility replaces collection filtering; POST locks/validation untouched. New Select2 lookup include initializes dynamically added multi-note rows and preserves selected remaining amounts. Financial read/selection focused 13/13 passing; distributor coverage pending.

Task 9 partial evidence: disposable SQLite growth characterization 30 versus 20,000 purchase/office/balance notes passes 34 assertions; request SELECT counts do not grow, no writes occur, selected detail page remains 10 and all filtered totals scale correctly. MySQL growth/parity expansion and final fresh review remain pending.

Latest intermediate full suite: 305 tests, 279 passed, 19 failed assertions, 7 errors. Four extra failures were outdated full-option/substring-only expectations following the approved bounded/exact-ID change. Ruling: selected-party/old-input fixtures now explicitly select the option whose label/metadata is asserted; source-text recap tests accept exact-ID controls while retaining legacy URL assertions — full option hydration was the performance defect — cost if wrong: initial empty-selection labels are now tested through the lookup endpoint rather than the initial HTML. All original assertions about CSS, selling prices, stock and balances remain. Updated recap/Giro/dropdown focused 22/22 passed. A fresh full run is still required.

Final verification additions: purchase and return party controls now use bounded authorized lookup endpoints; office and purchase recap exact IDs preserve legacy substring URLs. Sales recap omits unused route relationships and financial snapshot JSON; regular and bonus tooltips remain covered. Dropdown/payload focused 12/12 passed. Two additional original metadata/label tests now supply explicit selected old-input fixtures, retaining every original assertion. Two recap source-text checks now recognize selected-only initial query and lookup method instead of full master lists; request-level exact-ID/legacy/date checks cover the implementation.

Task 1 inspection expanded: dates, party metadata, due date (normalized date-cast representation), remaining arithmetic and status are now checked. New regression RED inconsistent=0 then GREEN inconsistent=1; safe fixture repair restores arithmetic, and inspection emits no writes. Live inspection with the expanded check: eligible 13,974, missing 0, inconsistent 0, protected 0. No live repair ran. Office maintenance join also uses the first matching ledger identity rather than duplicate fanout.

Final characterization additions: sales return lines match hand-calculated profit (910 gross, 265 cost, 40 bonus, 113 discount, 492 profit); Giro account/wilayah/date/literal wildcard searches and duplicate source print IDs pass; supplier Potong Nota selection hydrates one return, bounds notes to 20 and excludes fully allocated claims. These are additional characterization checks, not claimed RED-to-GREEN implementation work.

MySQL final parity/growth check: 20 explicit checks passed in codex_perf_test_9b8f5a79728c33b4, including sales regular/return/orphan/current-cost/PPN/bonus formulas, Giro local clearing and literal search, 20,000 additional movements with bounded 10 identities/details, office JSON and additive migration idempotency. Only that disposable schema was removed. Earlier failed fixture attempts also cleaned their own disposable schemas; no existing database history was deleted.

Ruling: retain the distributor return multi-stock editor's existing complete editable item table for now — replacing it with page navigation would discard unsaved multi-item selections and is a transaction-form redesign beyond the report refactor — cost if wrong: this form can still grow expensive with a large return-stock inventory. Party and Potong Nota return selectors are bounded; do not claim every possible form is bounded.

Fresh-context final review (performance_final_review, read-only): no Critical findings; Important selected-product name fallback regression and incomplete rollback provenance; Minor invisible legacy filter state. The name regression was reproduced RED and corrected by retaining SQL null then using the already-loaded selected product in presentation. Explicit empty names remain empty; no per-row fallback query added. Focused stock run 6/6 passing before null-case expansion.

Final: Ruling: disclose incomplete snapshot provenance instead of fabricating pristine originals — purchase/office controller originals are absent and sales snapshot includes partial Task 1 work — cost if wrong: rollback to the exact pre-refactor code requires an external original copy. Preserve an explicitly post-refactor verified checkpoint separately and request user acknowledgement in handoff.

Final: minor (deferred): legacy substring recap filters can display an empty exact-ID dropdown while a hidden legacy filter remains active; Global Reset works. Add a visible removable legacy-filter label in a separate UI follow-up.

Final: Ruling: keep the 22 reproduced baseline failures visible without changing unrelated transaction rules — user approved a performance refactor preserving current business flow — cost if wrong: the pre-existing office zero-day Giro date defect remains, and stale fixtures/labels still leave the full suite red. Report causes and recommended follow-up fixes separately.

Final review declined-to-judge dispositions: browser layout/rendering, concurrency/server tuning and distributor multi-stock editor remain the approved deferrals; no claim of their verification. Baseline failures are explicitly named in verification report. Unavailable original comparison is the snapshot-provenance ruling above. Backup integrity and MySQL checks are verified by executor output, not independently by reviewer; retain that attribution.

## Final completion gates (2026-10-10)

Tasks 1–8: implementation and focused preservation checks complete with the disclosed multi-stock-editor deferral and rollback limitation. Shared final focused command ran all 13 relevant feature files: 52/52 passing, 369 assertions, 3,514 ms. Task 2 review regression: absent name RED ('-' instead of selected master) to GREEN; absent/null/empty cases covered, stock file 6/6 passing. No source write-side money/stock rule was changed to eliminate an unrelated failure.

Task 9: growth/parity/benchmark and fresh-context review complete. Final full isolated artisan test --compact: 321 tests, 299 passed, 15 failed assertions, 7 errors, 11,696 ms, exit 1. All 22 failures are the exact pre-edit baseline names listed above and diagnosed individually in the verification report. There is no full-suite-green or whole-system-error-free claim. Final MySQL opt-in check: 24/24 passing, exit 0; only codex_perf_test_582b5255e520fca5 removed. Harness intentional-failure check: exit 1 and safe disposable cleanup. No live schema/data writes beyond the earlier four scoped indexes.

Post-refactor checkpoint: 76 code/test files copied once to C:\Users\USER\Documents\web\performance-verified-checkpoint-20261010. This is explicitly current code, not a replacement for unavailable originals. Retain all checkpoints for user review; no Git initialization, commit, push, merge or destructive cleanup.

Final read-only measurements: profit headers 318.90 ms; global profit totals 3,990.96 ms with unchanged five totals; normal Piutang aggregate 809.37 ms/page 1,946.47 ms; representative sales page 80.71 ms/history page 54.37 ms; 64,112 stock movements count 926.04 ms/10 identities 1,344.28 ms/10 values 32.01 ms; Giro 899.23 ms. These are CLI query observations, not complete HTTP/rendering or load measurements. See verification report for comparison limits.

Final integration remains gated by the disclosed baseline failures and user acknowledgement of incomplete pre-refactor rollback provenance; no branch/merge exists in this non-Git project. Performance implementation is available for review in the requested project directory.
