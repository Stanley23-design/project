# SDD ledger — plan: docs/superpowers/plans/2026-10-16-retur-barang-sales-route.md

Ruling: execute in the authorized project directory without a Git worktree — the project has no Git repository, so worktree isolation and commit tracking are unavailable; cost if wrong: changes are not isolated, so edits are restricted to the approved feature files and verified with tests.

Pre-flight: Task 1 creates route/outlet context consumed by Task 2 and Task 3; confirmed existing nullable `retur_barangs.barang_keluar_id`, `ReturBarang::barangKeluar()` relation, process resale route checks, and Penjualan Sales `retur_items` linkage exist. Task 2 handoff will carry process+route IDs consumed by Task 3.

Ruling: plan command `--no-cache` is unsupported by the installed PHPUnit 12.5/Pest runner; use `--do-not-cache-result` and point Laravel logging and Pest cache to the writable project/test runtime as needed. Cost if wrong: a test invocation could fail on environment writes rather than behavior.

Task 1: complete — added open-route selector/options, outlet lookup restricted by route wilayah, transactional route/outlet checks, and `barang_keluar_id` persistence; focused tests observed RED then GREEN (the focused test first failed at the new selector assertion, then passed 1/1; outlet and route-option assertions pass after regression additions).

Task 2: complete — relabeled the resale option and exposed process-specific Penjualan Sales handoff only while resale quantity remains and the source route remains open; focused test passed 1/1.

Task 3: complete — validated process/route context, returned items scoped to selected process, return-only form preserves yellow input pattern, and server rejects normal item/bonus payloads; focused contextual sales test passed 1/1 with 26 assertions.

Task 4: verification — `BarangKeluarTest.php` passed 6/6; focused Retur tests passed 3/3; focused new return-only sales test passed. Independent review found and fixed a missing outlet row lock during route-wilayah validation in `PenjualanSalesController::assertOutletMatchesRoute()`. Post-review targeted tests passed 5/5 (104 assertions), and PHP lint passed for both changed controllers and feature-test files. A broad filter run accidentally included unrelated existing tests and reported 9 failures among 30; the relevant feature-specific tests passed in the post-review targeted run. Full suite completed with 327 tests, 309 passed, 18 failed; the failures remain outside this feature's targeted cases and should be triaged separately.
