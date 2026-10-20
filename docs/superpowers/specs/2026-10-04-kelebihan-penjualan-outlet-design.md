# Kelebihan Barang: Penjualan Outlet Design

## Goal

Add an outlet-sale process for surplus items recorded in Kelebihan Barang, plus a separate recap page. The process should follow the existing Kekurangan Barang > Penjualan Outlet workflow while remaining informational: it must not alter master item stock or affect income/Fresh Money.

## Confirmed behavior

- The Kelebihan Barang detail page offers a Penjualan ke Outlet process alongside the existing Kembali Stok process.
- A sale process selects an outlet, transaction date, one or more surplus items, quantities, and selling prices. It calculates each line total and the note total.
- Quantity entry is partial: for each Kelebihan item, the sale quantity cannot exceed the quantity still available after active sale and stock-return processes.
- A sale creates a standalone nota linked to the Kelebihan Barang source. It does not create or change a normal Penjualan Sales transaction, financial balance, Fresh Money amount, or master item stock.
- Quantities recorded in an active sale process cannot also be returned to stock. Unprocessed quantities remain available for Kembali Stok.
- Cancelling an outlet-sale process makes its quantities available again. It does not change stock or income.
- Returning surplus to stock retains its existing stock effect, but must operate only on the quantity still available after other active processes.
- A Kelebihan header cancellation must reverse only active stock-return quantities from master stock and deactivate its active outlet-sale processes without financial effects.
- All new cetak views use black-and-white styling.

## Recap page

Add a distinct Rekap Penjualan Outlet entry under the Kelebihan Barang sidebar group. It lists only outlet-sale processes originating from Kelebihan Barang; the existing Kekurangan Barang outlet recap remains separate and unchanged.

The recap follows the existing Kekurangan Barang outlet recap interaction pattern: search and date/status filters, per-page selection and pagination, row detail, single nota print, and checkbox-based multi-print. Rows identify the process code/date, Kelebihan and Barang Keluar references, outlet, item count/total quantity, total price, status, and detail action. Multi-print validates that every selected record is an active or cancelled Kelebihan outlet-sale process, never a Kekurangan record.

## Data and route approach

Two storage approaches were considered:

1. Extend the existing Kelebihan process header/item tables with process type, process code, outlet, and sale amounts. This keeps return-stock and outlet-sale history under one Kelebihan source and lets remaining quantities be derived from active process items. It requires a migration but avoids a second parallel workflow.
2. Add dedicated Kelebihan outlet-sale tables. This isolates the new data shape but duplicates process identity, item snapshots, cancellation, and list/print behavior.

Use option 1. Preserve existing rows as return-stock processes through a migration default/backfill. Store outlet-sale line price and total snapshots so later master price changes do not change an issued nota. Generate a distinct process code prefix for Kelebihan outlet sales to avoid collisions with Kekurangan outlet-sale codes.

Add named routes for opening/storing an outlet-sale process, listing the Kelebihan outlet-sales recap, viewing a process, printing one nota, and printing selected notes. Restrict each controller query to the Kelebihan outlet-sale process type.

## Quantity and cancellation invariants

- Available quantity for each source item equals its recorded Kelebihan quantity minus quantities in active outlet-sale and stock-return process lines.
- Submitted item IDs must belong to the selected Kelebihan header; quantities must be positive for selected lines and no greater than their locked available amounts.
- Header and source rows are rechecked under database locks before saving to prevent concurrent processes from consuming the same surplus.
- Cancelling a sale process only changes its active/cancelled state; the quantity becomes available again.
- Cancelling a stock-return process reverses exactly the quantity that process added to master stock.
- Header cancellation preserves an auditable process history and reverses only remaining active stock effects; outlet-sale records have no stock or income effect to reverse.

## UI details

- Kelebihan detail shows Penjualan ke Outlet only while the header is not cancelled and has available quantities.
- The form mirrors the existing Kekurangan outlet-sale form: outlet selector with outlet context, transaction date, per-item available quantity, manual selling price, line totals, grand total, notes, and confirmation.
- The detail view and nota identify the Kelebihan code, original Barang Keluar code, outlet, process date/code, item/quantity/unit/price/line total, and grand total.
- The recap is placed under Kelebihan Barang in the sidebar and does not replace the Kekurangan outlet recap.

## Verification

Feature tests should cover:

- creating an outlet-sale process from a Kelebihan header and rejecting items from other headers;
- enforcing available quantity across partial sales and stock returns, including concurrent-safe locked revalidation;
- calculating and snapshotting line and note totals;
- ensuring sale creation/cancellation leaves master item stock, Fresh Money, financial balances, and normal sales records unchanged;
- restoring quantity availability after cancelling a sale process;
- preserving and reversing only the actual stock increase when cancelling stock-return processes or the parent header;
- restricting recap, detail, single print, and multi-print to Kelebihan outlet-sale records;
- rendering the separate recap with the expected filters and columns and keeping cetak output black and white.
