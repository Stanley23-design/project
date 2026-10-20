# Retur Barang Sales Route Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans (recommended) to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Allow returns to be recorded against an open Barang Keluar route, processed for resale, and sold only through Penjualan Sales for that route to an outlet in the same wilayah.

**Architecture:** Reuse the existing `retur_barangs`, return-process, and Penjualan Sales return-item records; no new table or migration is needed. Add route selection and same-region outlet filtering to return entry, then pass both the route and resale-process IDs into a protected sales mode that renders only the selected process’s return items. Keep ordinary Penjualan Sales behavior unchanged.

**Tech Stack:** Laravel 13, PHP 8.3, Eloquent, Blade, Select2, Pest, MySQL.

**Spec:** `docs/superpowers/specs/2026-10-16-retur-barang-sales-route-design.md`

## Global Constraints

- Do not change stock, closing, or ordinary sales behavior beyond the requested return-to-sales flow.
- A return must reference an existing, unclosed `tbl_barangkeluar` route.
- Return entry may use any master barang; it is not limited to items on the route.
- The return outlet and resale outlet must match the route wilayah.
- Resale sales must be tied to the same route and selected resale process; never accept arbitrary return items from a client-submitted ID.
- Do not add dependencies, migrations, or rewrite existing data.
- Preserve the existing yellow return-item input pattern and sales validation/accounting.
- The project has no Git repository; verify using tests and code review, without Git commits.

## Review Focus

- A closed, missing, or malformed route ID must be rejected before return data is written; cover with return-store validation tests.
- A return outlet outside the route wilayah must be rejected server-side even if the client bypasses filtering; cover with return-store validation tests.
- A route change in the browser must clear the currently selected outlet and not leave a stale cross-region choice; cover with view/endpoint behavior tests or focused browser-independent assertions where the project’s test patterns permit.
- A sales request with a process from another route, an unrelated return, or a non-resale process must be rejected; cover each mismatch in Penjualan Sales feature tests.
- Normal Penjualan Sales without return context must continue to show and accept ordinary route stock; retain/add a regression assertion.

---

### Task 1: Bind return entry to an open route and same-region outlet

**Files:**
- Modify: `routes/web.php`
- Modify: `app/Http/Controllers/ReturBarangController.php`
- Modify: `resources/views/retur-barang/create.blade.php`
- Test: `tests/Feature/ReturBarangTest.php`

**Interfaces:**
- Produces: a route-options endpoint returning selectable, unclosed Barang Keluar records and a route-aware party-options response filtered to the selected route’s wilayah.
- Produces: return-store validation requiring `barang_keluar_id` to reference an open route and `outlet_id` to belong to that route’s wilayah.

- [ ] **Step 1: Add failing tests for route/outlet constraints**

In `ReturBarangTest.php`, add tests that return entry accepts an open route and any valid master item even when that item is absent from route lines; rejects a missing route and a closed route; filters outlet options to the route’s wilayah; and rejects a cross-region outlet submitted directly to `store`.

- [ ] **Step 2: Run the focused return tests and verify the new cases fail**

Run: `vendor/bin/pest tests/Feature/ReturBarangTest.php --no-cache`
Expected: failures demonstrate missing route selection/validation and unfiltered outlet behavior.

- [ ] **Step 3: Implement route-aware return entry**

Add an endpoint that queries open Barang Keluar headers independently of remaining route stock. Update the return-entry view to require route selection, load outlets using the selected route’s wilayah, and clear the outlet when the route changes. In `ReturBarangController::store`, validate and lock the route, validate the outlet-region match, and save the route ID rather than `null`. Keep item lookup available for any master barang.

- [ ] **Step 4: Run return tests and verify existing return paths remain intact**

Run: `vendor/bin/pest tests/Feature/ReturBarangTest.php --no-cache`
Expected: PASS for new open-route, arbitrary-master-item, and same-region tests, plus existing return and return-stock tests.

### Task 2: Expose the resale handoff from a processed return

**Files:**
- Modify: `app/Http/Controllers/ReturBarangController.php`
- Modify: `resources/views/retur-barang/show.blade.php`
- Test: `tests/Feature/ReturBarangTest.php`

**Interfaces:**
- Consumes: `ReturBarang::barangKeluar()` route association established by Task 1.
- Produces: a sales handoff URL carrying both `barang_keluar_id` and the saved `retur_barang_process_id` for the resale process.

- [ ] **Step 1: Add failing tests for resale option and handoff context**

Assert that a route-linked return detail offers “Jual ke Penjualan Sales”; after a resale process is saved, its handoff URL contains that return’s route ID and process ID. Assert a return without an eligible resale process does not expose the handoff.

- [ ] **Step 2: Run focused return tests and verify the handoff assertions fail**

Run: `vendor/bin/pest tests/Feature/ReturBarangTest.php --no-cache`
Expected: the new copy/link assertions fail before the handoff is added.

- [ ] **Step 3: Add the explicit sales handoff**

Update the existing process label to the requested wording and render a button/link only for a saved resale process that still has sellable quantity. Link to Penjualan Sales with the process and route IDs; do not alter existing main-stock, damaged, or distributor process actions.

- [ ] **Step 4: Run return tests and verify the existing process options remain**

Run: `vendor/bin/pest tests/Feature/ReturBarangTest.php --no-cache`
Expected: PASS; existing two processing choices and other process behavior remain available, with the new resale action present only where eligible.

### Task 3: Enforce return-only Penjualan Sales mode

**Files:**
- Modify: `app/Http/Controllers/PenjualanSalesController.php`
- Modify: `resources/views/penjualan-sales/create.blade.php`
- Test: `tests/Feature/PenjualanSalesTest.php`

**Interfaces:**
- Consumes: handoff query parameters `barang_keluar_id` and `retur_barang_process_id` from Task 2.
- Produces: a contextual sales form showing only unconsumed return items belonging to the selected resale process, while retaining the existing yellow input layout and same-region outlet choice.

- [ ] **Step 1: Add failing tests for valid and invalid return-only sales**

Test that the handoff preselects the route and original outlet while allowing another outlet in the same wilayah; the form contains only items from the selected resale process; submitting sells those items and updates their sold quantities; and submissions fail for a process from another route, an unrelated return item, a non-resale process, a cross-region outlet, or ordinary stock/bonus lines included in return-only mode. Add a regression assertion that normal sales without return context still accept ordinary route items.

- [ ] **Step 2: Run focused sales tests and verify new contextual cases fail**

Run: `vendor/bin/pest tests/Feature/PenjualanSalesTest.php --no-cache`
Expected: failures show missing process scoping and return-only server-side enforcement; existing sales tests remain diagnostic.

- [ ] **Step 3: Implement contextual query, form, and locked validation**

In `create`, validate the process-route-return relationship and load only remaining items for that process. Preselect the original return outlet, but retain other outlets matching route wilayah. In the Blade view, show a clear return-resale context and only the existing yellow return-item table; suppress regular route-stock lines, bonuses, and unrelated return items in this mode. In `store`, revalidate and lock the route, outlet, resale process, return, and process items; require every submitted return-item ID to belong to that process, enforce same-wilayah outlet eligibility, and reject normal stock/bonus payloads in return-only mode. Leave the normal sales branch unchanged.

- [ ] **Step 4: Run focused sales tests and confirm normal sales regression coverage**

Run: `vendor/bin/pest tests/Feature/PenjualanSalesTest.php --no-cache`
Expected: PASS for return-only sales, mismatch/security validation, and ordinary sales regressions.

### Task 4: Verify the complete return-to-resale flow

**Files:**
- Test: `tests/Feature/ReturBarangTest.php`
- Test: `tests/Feature/PenjualanSalesTest.php`
- Test: `tests/Feature/BarangKeluarTest.php`

- [ ] **Step 1: Add or complete end-to-end flow assertions**

Exercise open route → return from any master item → same-region outlet → resale processing → contextual Penjualan Sales → different same-region outlet → completed sale. Also assert closed routes cannot start returns or sales, and route closing/restoration remains unchanged.

- [ ] **Step 2: Run the focused return, sales, and route-close test files**

Run: `vendor/bin/pest tests/Feature/ReturBarangTest.php tests/Feature/PenjualanSalesTest.php tests/Feature/BarangKeluarTest.php --no-cache`
Expected: PASS for the complete flow and existing route closure, restoration, and standard sales behavior.

- [ ] **Step 3: Run the full automated test suite**

Run: `vendor/bin/pest --no-cache`
Expected: report all results. If unrelated pre-existing failures occur, record their exact names/output separately and do not broaden this feature to repair them.
