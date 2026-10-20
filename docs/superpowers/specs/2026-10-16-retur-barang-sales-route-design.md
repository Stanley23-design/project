# Retur Barang via Barang Keluar and Sales Resale Design

## Goal

Update the Retur Barang source `sales` workflow so a user records the open Barang Keluar route that identifies the territory and resale context, can enter any master barang as returned inventory, and can later sell processed return stock through a Penjualan Sales invoice tied to that same route.

## Approved Requirements

- Retur Barang from Barang Keluar must select an active route that has not been closed.
- The return may contain any item from master Data Barang; it is not restricted to the route's original item list.
- The return's outlet must belong to the same wilayah as its selected Barang Keluar.
- Keep the existing return-processing choices and make the resale choice available for returns associated with Barang Keluar. Label it clearly as "Jual ke Penjualan Sales".
- After processing return stock for resale, provide a route into Penjualan Sales for that route and resale process.
- In this contextual sales form, show only the available returned items for the selected resale process, not normal route stock items.
- The sale may target any outlet in the same wilayah as the route; it is not locked to the outlet that returned the goods.
- Preselect the returning outlet as a convenience when opening the contextual sale, while keeping the other same-wilayah outlets selectable.
- Returned-item rows use the yellow visual treatment and the same columns/input pattern as the existing sales item rows.
- Preserve ordinary Penjualan Sales behavior and existing return, stock-restoration, and route-closing behavior outside this flow.

## Existing System Context

- `retur_barangs.barang_keluar_id` already links a return to a Barang Keluar route; no new schema is needed for that association.
- The Retur Barang create form already selects items from master Data Barang, independent of route contents.
- `ReturBarangProcess::TYPE_RESALE` already creates resale process items from Retur Stok and tracks `qty_terjual` / `qty_dikembalikan`.
- `PenjualanSalesController` already exposes unconsumed return process items in route details and saves sales in `penjualan_sales_retur_items`.
- Closing a Barang Keluar already returns unsold resale quantities to master stock.
- The current gap is that Retur Barang source `sales` saves `barang_keluar_id` as null, so the detail page cannot enable resale and sales route details cannot find the return items.

## Data Flow

1. On the Retur Barang Barang Keluar form, choose an open Barang Keluar route. The route options contain only records with `CLOSING = STATUS_BELUM_CLOSING`.
2. The outlet selector is populated only with outlets whose `id_wilayah` matches that route's `ID_WILAYAH`; changing the route clears the selected outlet.
3. Enter returned item lines through the existing master-barang selector. Persist `barang_keluar_id` on the Retur Barang header and retain the existing item and Retur Stok creation logic.
4. On the saved Retur detail page, allow the existing main-stock and damaged/expired processing options, and show the resale option when the return has an open Barang Keluar route. Processing resale consumes selected quantities from Retur Stok into `ReturBarangProcessItem` records without moving them into normal route stock.
5. After a resale process is saved, offer "Jual ke Penjualan Sales" linking to the sales create page with both `barang_keluar_id` and `retur_barang_process_id` context.
6. In contextual sales mode, keep the route fixed, query only unsold/unreturned items in the selected process, and render the yellow return-item table. Preselect the return's original outlet, while keeping outlet choices searchable and restricted to the route's wilayah. A regular sales form without this context keeps its current normal-stock and return-stock behavior.
7. Saving validates the process, route, outlet, and selected return item relationships, then uses existing sales persistence and quantity counters. Subsequent sales can sell remaining quantities. Route closing retains its current unsold-return-to-master-stock behavior.

## UI Changes

- Add a searchable Barang Keluar control to the Retur Barang Barang Keluar form, above the outlet control.
- Make the outlet dropdown dependent on the selected route and retain the existing Select2 visual style.
- Keep the item form available for any master barang, including items not listed in the selected route.
- Keep the current two process choices and present the third resale choice with the requested wording for route-linked returns.
- Add a contextual call-to-action from the saved resale process to Penjualan Sales.
- In contextual Penjualan Sales, hide the normal-route item section and present only available return items in yellow with matching sales columns for unit, price, quantity, discounts, and total.

## Server-side Validation and Integrity

- Require `barang_keluar_id` only for `source_type=sales`; do not change Penjualan Kantor or distributor return entry behavior.
- Lock and re-check the selected Barang Keluar route at save time; reject closed or cancelled routes.
- Lock and validate the outlet at save time; reject an outlet whose wilayah differs from the selected route.
- For the contextual sale, validate that the route is open, the resale process is active, the process belongs to the specified return and route, the return item belongs to that process, and requested quantity does not exceed `qty - qty_terjual - qty_dikembalikan`.
- Prevent normal route item or bonus quantities from being submitted in return-only mode, rather than relying only on hidden UI controls.
- Keep sale, quantity counter, stock, and financial record writes in the existing transaction boundary.
- Do not add tables, migrations, or data rewrites.

## Error Handling

- If the route is closed or becomes closed before save, return a validation error and do not create return/process/sale records.
- If route and outlet wilayah do not match, preserve submitted values and show a field-level validation message.
- If a return item is stale or over-requested, reject the whole transaction and report its current available quantity.
- If route/process context is missing or invalid, do not fall back to ordinary sales mode silently.

## Tests

- Retur creation rejects a missing/closed Barang Keluar for source `sales` and accepts an open route.
- Retur creation accepts master items not present in the chosen route.
- Retur creation rejects an outlet from another wilayah and accepts a same-wilayah outlet.
- Saved route-linked Retur detail contains the resale option; existing non-linked returns do not incorrectly get it.
- Resale processing creates eligible process items and the contextual sales link.
- Contextual route details return only available items from the chosen process and route.
- Contextual sales rejects normal-route item submissions, mismatched process/route/item IDs, cross-wilayah outlets, and stale/over-quantity sales.
- A valid contextual sale increments `qty_terjual`, decreases remaining resale availability, and records sales/financial rows once.
- Ordinary Penjualan Sales still exposes normal route stock and its existing resale items.
- Route closing still returns unsold return quantities exactly once.
- Unit/feature tests verify yellow styling and expected fields in contextual mode.

## Scope Exclusions

- No changes to source Penjualan Sales or Penjualan Kantor return eligibility.
- No changes to the existing Retur Stok, Potong Nota, financial totals, or discount formulas beyond using the existing sales pipeline for returned items.
- No new receipt type, page, or database ledger.
- No automatic sale without the normal Penjualan Sales payment and outlet inputs.
