# Performance refactor verification

Date: 2026-10-09/10. Project: `C:\laragon\www\project`. Configured database: `stagging_project1`.

## Outcome and boundaries

Backend/database work is implemented in place. Stock, profit and Giro reports now paginate database identities before loading page details. Financial GETs no longer scan/synchronize source history. Status totals share predicates and a combined aggregate. Long party/nota/claim selections use authenticated, bounded lookups with selected-value hydration. Date filters use direct half-open ranges; four measured nonunique indexes were deployed. Dashboard, recap, stock summaries and closing reads use narrower projections/grouped data.

No business notes, inventory or financial history were deleted. No live financial repair was run. Existing create/update/settlement locks remain. An independent final review found no new monetary or stock-write defect; it found a stock-history name display regression, subsequently reproduced RED and fixed GREEN. Missing/NULL names now fall back to the already-loaded selected product; explicit empty names stay empty. Historical uppercase snapshots and surplus outlet-sale exclusion are report corrections only, not stored-data changes.

This does NOT mean the whole application is error-free or every large screen is constant-time. The original 22 test failures remain. Global filtered totals still scan the matching records; numbered pagination still needs counts. The distributor return multi-stock input table remains complete to avoid discarding unsaved selections. Browser rendering, functional browser smoke tests, concurrency, server configuration/memory/I/O, deployment cache/debug settings and asynchronous backup redesign remain deferred.

## Verification

- Baseline before edits, reproduced twice: **269 tests, 247 passed, 15 failed assertions, 7 errors**.
- Performance-focused verification after final review fix: **52/52 passed, 369 assertions**, about 3.5 seconds. Includes real HTTP output, page/model hydration, global totals, no GET writes, deterministic page identities, date boundaries, exact-ID versus legacy filters, authorized lookup discovery and a 30-versus-20,000-note SQLite growth test.
- Final full isolated suite: **321 tests, 299 passed, 15 failed assertions, 7 errors**, 11,696 ms. Exactly the baseline failure names remain; no additional suite failures. The whole suite is explicitly NOT green.
- MySQL parity is opt-in: `php tests/Integration/MySqlReportPerformanceTest.php --disposable`. **24 checks passed** in the final run, disposable schema `codex_perf_test_582b5255e520fca5` cleaned: purchase/nested/nota JSON, selected identities, date filters, office null/zero/cost/discount/bonus parity, sales regular/return/master/orphan/PPN/bonuses, legacy Giro exclusion/literal search/Makassar clearing, uppercase dispatch, active return/shortage branches, 20,000 additional movements with 10-row detail retrieval, and migration idempotency. Disposable schemas contain invented fixtures only; LIKE copies schemas/indexes, not data or FK constraints. These checks verify SQL dialect/report arithmetic, not substitute for write-flow feature tests.
- Harness failure path tested with `--disposable --self-test-failure`: returns **exit 1**, removes only its validated disposable schema. Normal successful run returns exit 0 with an explicit passed-check list. All temporary schemas were cleaned after successful or failed fixture runs.
- Normal tests explicitly set `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `DB_URL=''`. They never use live RefreshDatabase.
- PHP syntax checks passed for new query classes, maintenance service/command, stock service, closing calculator, affected selector controllers, route definitions and the additive migration.
- Live expanded read-only reconciliation: **13,974 eligible; 0 missing; 0 inconsistent; 0 protected discrepancies**. It checks source IDs/code/amount/payment/party/name/dates plus remaining arithmetic/status. Reports never fall back to reconciliation when externally imported data is missing.

## Read-only MySQL measurements

These are CLI query observations, not browser page times or concurrent-load guarantees. Dataset sizes and output totals are preserved. Individual runs vary with cache and I/O; the figures below are not CI timing thresholds.

| Component | Before/earlier measurement | Final observed measurement |
|---|---:|---:|
| Profit filtered aggregate, 37,850 notes | 23,949.6 ms for first SQL implementation | 3,990.96 ms after component preaggregation/indexes |
| Profit header count/page | — | 318.90 ms, 10 page identities |
| Normal Piutang aggregate | 2,451 ms | 809.37 ms |
| Normal Piutang count/page | — | 1,946.47 ms, 24,224 matches |
| Sales recap narrowed page query | — | 80.71 ms, 36,874 total notes |
| History page query | — | 54.37 ms, 34,950 total rows |
| Kartu Stok count | — | 926.04 ms, 64,112 movements |
| Kartu Stok page identities | — | 1,344.28 ms, 10 identities |
| Kartu Stok selected values | — | 32.01 ms, 10 rows |
| Giro count/page | — | 899.23 ms, 1 instrument |

The sales/history page measurements use representative narrowed Eloquent queries, not complete Blade rendering or all tooltip eager reads. Original stock audit showed per-item lookup growth (101 queries for 100 items); new request-level tests assert bounded SELECT count and no history-model hydration. Initial full-value stock UNION materialization measured 8,129 ms, prompting count/key/selected-value separation. Profit's 23.95s-to-3.99s comparison is between stages of this refactor, not a claimed pre-refactor HTTP result.

Live aggregate parity: gross 94,422,814,338; cost 70,996,820,342; bonuses 114,556,815; discounts 1,633,863,870; profit 21,677,573,311. Identical across read-only measurement runs. No cached monetary totals were added.

## Index deployment and backup

Only `database/migrations/2026_10_09_000001_add_report_performance_indexes.php` was applied, through the guarded deployment script. No unscoped migration command was used on the database with previously empty migration history.

- `penjualan_sales(tanggal_penjualan,id)` — `perf_20261009_sales_date_id`.
- `pelunasans(tanggal_pelunasan,id)` — `perf_20261009_pelunasan_date_id`.
- `penjualan_kantors(kd_nota_beli)` — `perf_20261009_office_header_code`.
- `tbl_penjualankantor(kd_nota_beli)` — `perf_20261009_office_ledger_code`.

Office ledger EXPLAIN changes full scan/1,351 rows to ref/1 row. History uses backward index scan/10 rather than a full scan/filesort. A narrow sales example still chooses its previous date/cancel index and filesort; no universal index speedup is claimed.

Backup before migration: `C:\POS_BACKUP\projectt\stagging_project1_backup_20261009_150232.sql.gz`, 10,013,405 compressed bytes; verified through complete decompression, 166,991,032 bytes. Existing backup retention was disabled for this safety backup. Migration down deliberately does nothing: up skips an already existing same-name index and cannot prove ownership. Removing these indexes requires a separately reviewed manual rollback, not an automatic destructive down.

## Existing failures: causes and proposed follow-up

All below reproduced before this work and remain visible; no unrelated financial rule was changed to make tests green.

| Test | Diagnosis | Recommended follow-up |
|---|---|---|
| AuthenticationTest: users can authenticate using the login screen | Test sends `email`; LoginRequest now requires `login` and selects username/email internally. | Update test to exercise `login` with both supported identity types; keep invalid-password coverage. |
| BarangMasterTest: converts complete lower-unit stock into dus while retaining the remainder | Stock conversion assertions pass before the selling-price assertion; current Dus-derived, hundred-rounded Pack price is 10,800, while fixture expects old manual 12,000. | Confirm current selling-price rule, then correct its independent expected value; do not change stock conversion to mask it. |
| DailyClosingTest: groups every source by system input day and calculates fresh money once | Paid fixtures set `sts_lunas=true` but omit `tgl_lunas`; cash accounting queries use actual payment date, so expected cash purchase 100,000 is absent. | Supply real payment dates in fixture and test input-day versus paid-day separately. Actual source controllers set the paid timestamp. |
| ExampleTest: returns a successful response | `/` deliberately redirects to `/login`; scaffold expects HTTP 200. | Assert the intended redirect, not a nonexistent landing page. |
| GiroSourceTransactionTest: clears a zero-day original giro on issue date, office dataset | Genuine existing inconsistency: office store uses `now()+hari` for due date while update and other transaction flows use the transaction date. Backdated issue 2026-10-05 therefore clears on input day. | Separate bugfix: base office store Giro/Kredit due dates on `tanggal_penjualan`, cover backdated/zero/future cases and bank-clearing effect. Do not rewrite existing held history silently. |
| PelunasanTest: prints selected piutang/utang notes in separate recap tables | Template says `Distributor`, test expects `Nama Distributor`. | Assert intended heading plus source notes/totals/layout; avoid accounting changes for wording. |
| PenjualanKantorTest: deducts selected pack/pcs stock and bonus | Monetary/stock assertions run before missing `Terima Retur` label; direct return workflow no longer lives on this detail page. | Align navigation assertion to current approved return route while retaining stock/amount assertions. |
| PenjualanKantorTest: edits sale and reconciles stock | Detail button now says `Edit`, test expects `Edit Nota`. | Verify permission and edit URL behavior, retain update/stock checks. |
| PenjualanKantorTest: immediate incentive when nota selects yes | Current label `Gunakan Insentif` omits old question mark. | Align wording assertion; keep actual incentive creation/value checks. |
| PenjualanKantorTest: proportional credit incentive on pelunasan dates | Settlement fixture omits now-required `metode_pembayaran`. | Supply an approved Transfer/Giro channel and retain proportional incentive assertions. |
| PenjualanSalesTest: stores sale/calculates invoice/consumes stock | Current DiscountCalculator applies per-unit Rupiah before sequential rounded percentages, yielding subtotal 2,308; old expectation 2,265 applies percentage stages before Rupiah. | Confirm intended discount sequence before independently updating expected subtotal/PPN/total; do not alter report formulas incidentally. |
| PenjualanSalesTest: item-level bonus tied to route item | Quantity is 3 sold + 2 bonus from 10: remaining 5; test expects 6. | Review fixture arithmetic and retain bonus linkage/value and stock checks. |
| PenjualanSalesTest: full cash incentive when nota chooses yes | Current label lacks old `?`. | Align wording; retain financial incentive behavior checks. |
| PenjualanSalesTest: proportional credit incentive on actual pelunasan date | Missing `metode_pembayaran` in old settlement payload. | Supply channel and retain incentive assertions. |
| ReturBarangTest: sales return connects route/prevents overreturn | Old source-key payload omits required outlet, barang ID and jenis for current direct-return form. | Rebuild fixture from current request contract, explicitly re-evaluate overreturn expectations for nota-free return flow. |
| BarangKeluarTest: manual shortage and cancel maintain stock | Fixture closes route before creating manual shortage; controller correctly rejects closed routes. Test then builds show URL with null shortage, causing missing route parameter. | Exercise manual shortage on open route; add explicit rejection test for closed route before querying a nonexistent model. |
| ReturBarangTest: receives office return into stock/waits for potong | Old officeReturnPayload rejected; test calls firstOrFail without asserting response validation. | Use valid direct-return payload and assert no errors before querying saved return. |
| ReturBarangTest: customer potong applies piutang/records pelunasan | Same rejected prerequisite return payload. | Repair shared fixture, explicitly synchronize balance for direct model-created sale; retain payment/deduction effects. |
| ReturBarangTest: opens separate input pages | Same invalid fixture before page assertions. | Use approved current return payload and check each distinct route. |
| ReturBarangTest: processes stock to master/distributor | Same invalid prerequisite return. | Repair fixture; retain actual process quantities and inventory assertions. |
| ReturBarangTest: distributor potong applies payable | Same invalid prerequisite return. | Repair fixture and inspect valid allocation/locking behavior independently. |
| ReturBarangTest: rejects tukar barang process | Same invalid prerequisite return. | Create valid return first; keep explicit unsupported-process rejection assertion. |

Baseline failures are not silently converted to passing by removing assertions. Source-text checks that specifically required the old full-list/whereDate implementations were adapted under ledgered rulings, with new request/SQL behavior coverage. Existing CSS, prices, stock and accounting assertions were retained.

## Code inventory and review

Core new components: `app/Queries/{StockMovementQuery,JsonRows,ProfitReportQuery,GiroStatusQuery,FinancialStatusQuery,ReportDateRange,PopularItemQuery,SelectOptions,PotongNotaSelectionQuery}.php`; `app/Services/FinancialBalanceReconciler.php`; `app/Console/Commands/ReconcileFinancialBalancesCommand.php`; one additive index migration; `resources/views/potong-nota/selection-lookups.blade.php`.

Affected existing integration points: financial balance service/relations; StockHistory, Profit, Pelunasan, PotongNota, Sales, Office, Purchase, Dashboard, Closing, Retur, Surplus, Shortage and expense recap controllers; closing calculator; remaining surplus aggregate; Barang unit options; existing source/filter/selection Blade controls; routes and command registration. Monetary reference services and source write-side rules were not broadly rewritten. Verification tests are in the named performance feature files, QueryAudit helper and opt-in MySQL script.

Review was one fresh-context, read-only reviewer via Superpowers requesting-code-review. Reviewer did not independently rerun live backup/MySQL operations; those claims come from executor output. Review's name fallback finding passed a real RED-to-GREEN test. Minor legacy URL filter state remains deferred: hidden substring filter can remain active while the new exact-ID dropdown says Semua; Global Reset still clears it. A visible removable legacy filter indicator is recommended.

## Rollback limitation: acknowledgement needed

`C:\Users\USER\Documents\web\performance-snapshots-20261009` contains recoverable file checkpoints, **not a certified complete pre-refactor copy**. Purchase and office controller originals are missing; the saved sales controller already includes part of cancellation synchronization. Some test checkpoints were taken after earlier task work. Restoring that directory cannot recreate the exact original project. No originals were fabricated or overwritten to hide this limitation.

An explicitly **post-refactor** checkpoint of 76 current code/test files is separately preserved in `C:\Users\USER\Documents\web\performance-verified-checkpoint-20261010`. It protects the verified current state, not the old state. User acknowledgement of the incomplete original rollback coverage is requested before treating deployment as fully reversible. The database safety backup remains separate and verified; reverting PHP must be coordinated with additive schema compatibility.

Every implementation ruling and its cost is preserved in `2026-10-09-performance-existing-tables-progress.md`; retain both checkpoint directories for user review. No Git repository was initialized, no invented commit IDs were used, and no automatic cleanup removed those recovery copies.
