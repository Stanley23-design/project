# Manual Giro Clearing Design

## Intent

Make Hold Giro Piutang/Utang clearing a user-confirmed action instead of automatically treating a Giro as cleared on its scheduled `clearing_date`. The existing Hold Giro pages remain the entry point. Clicking Bayar opens a form like the existing Pelunasan detail form, with Tanggal Pelunasan, Total Bayar, Lunas (bayar seluruh sisa), and Keterangan; the payment-method field is omitted because the instrument is already Giro.

## Confirmed behavior

- Manual clearing replaces date-based automatic clearing for all displayed holds, including records whose scheduled clearing date has already passed.
- A hold remains Belum Cair until the total of manually recorded payments reaches the held amount.
- Partial payments are allowed. Each is recorded separately with its actual payment date and note; the remainder stays eligible for another Bayar action.
- Each recorded Piutang clearing is a bank inflow; each Utang clearing is a bank outflow. It affects Fresh Money Bank on the recorded date, not cash Fresh Money.
- Existing `giro_holds.clearing_date` remains the planned/date metadata and is no longer sufficient to mark an instrument Cair or trigger a bank movement.
- Existing hold data and legacy Giro rows displayed by the current query must remain available for manual clearing. Legacy original-Giro rows with no hold-ledger row will be lazily materialized as an additive hold-ledger row on first manual payment, keyed idempotently to the original FinancialBalance; do not delete or rewrite source financial records.
- The regular Kredit Pelunasan flow and method choices remain unchanged.

## Approaches considered

1. **Separate Giro-clearing payment ledger (recommended):** add one child row per manual payment, retaining date, amount, note, and user attribution. Supports repeated partial clearing, audit history, and accurate bank totals by actual date.
2. **Store one cleared amount/date on `giro_holds`:** fewer schema objects, but loses the dates and notes for multiple partial payments and cannot accurately report bank movements across multiple closing dates.
3. **Reuse `pelunasans`:** avoids a new ledger, but conflates clearing an existing Giro instrument with settling a Kredit invoice and would make Pelunasan history/status semantics ambiguous.

Approach 1 is selected because it matches the requested partial/full-payment form and preserves a reliable event history.

## Scope and constraints

- Keep the existing Hold Giro Piutang and Hold Giro Utang pages and filters.
- Add a Bayar action only while the instrument has a remaining amount; clicking it shows the instrument/source details and the compact clearing form.
- Validate positive amount not exceeding current remainder; Lunas uses the full remainder. Lock the hold during posting so repeated/stale submissions cannot over-apply it.
- Derive status and remaining amount from the hold amount minus posted clearing-payment rows, not from scheduled date.
- Update DailyClosingCalculator to include each manual payment once, on its actual payment date, with the existing Piutang/Utang sign convention. Remove date-triggered bank movements for the hold ledger.
- Preserve legacy Giro rows that are currently projected from `financial_balances`; make them manually payable without duplicate rows, using a stable original-origin key.
- Add focused feature, query, and closing tests for future/past scheduled dates, partial/full posting, direction, bank date, validation, stale submissions, and legacy rows.
- No unrelated styling, transaction, route, or accounting flow changes.

## Implementation calls

- Legacy rows are materialized lazily on first payment rather than copied en masse in a migration. This avoids modifying unrelated rows up front while allowing every currently displayed row to be settled manually.
- Use the project’s existing authentication and authorization middleware for the Hold Giro actions; no new permission category is introduced.

## Acceptance criteria

1. A scheduled date passing by itself never changes a hold to Cair or adds its amount to Fresh Money Bank.
2. Hold Giro rows expose Bayar while outstanding and open the requested form without a Metode Pelunasan control.
3. Partial payments reduce the displayed remainder and are individually retained; full payment marks the instrument Cair and hides/disables further Bayar.
4. The recorded amount is booked to Fresh Money Bank on its actual date (Piutang positive, Utang negative), without changing cash Fresh Money.
5. A stale duplicate/overpayment cannot record more than the current remaining amount.
6. Existing and legacy Giro rows remain visible and can be manually cleared without duplicate ledger instruments.
7. Normal Kredit Pelunasan behavior and unrelated project flows remain unchanged.
