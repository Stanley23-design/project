# Pelunasan and Giro Flow Design

## Goal

Make credit settlements and original Giro transactions follow one auditable flow for Piutang and Utang, while keeping cash Fresh Money separate from Fresh Money Bank. Preserve the existing Status Piutang/Utang pages and the existing Hold Giro Piutang/Utang pages.

## Confirmed business rules

- Original Cash and Transfer invoices are already paid. They do not appear in Proses Pelunasan or Status Piutang/Utang.
- Original Giro transactions go directly to the existing Hold Giro Piutang or Hold Giro Utang page, based on account type. A Giro transaction requires a nomor Giro.
- Only Kredit invoices can be selected in Proses Pelunasan.
- The user selects one invoice at a time, under the relevant Piutang/Utang party (Outlet for Piutang, Distributor for Utang). Early settlement is allowed.
- A selected Kredit invoice can be settled by Transfer or Giro, for a partial amount or its full remaining amount.
- Transfer settles the entered amount immediately. A remaining balance stays Kredit and remains selectable. A fully Transfer-settled invoice remains visible as Lunas in Status Piutang/Utang.
- Kredit-to-Giro applies only the entered amount to the invoice and creates a Giro hold for that amount. The unpaid remainder stays Kredit, remains selectable, and has status Sebagian. If all remaining Kredit is converted to Giro, the invoice appears only in Hold Giro, not in Status Piutang/Utang.
- A Giro hold requires nomor Giro and a clearing date. The existing Hari Cair Giro input can continue to determine that date.
- Both original Giro and Kredit-to-Giro records appear together in the existing Hold Giro Piutang/Utang pages; no extra page is added.
- Once any Giro hold exists for an invoice, the source transaction cannot be edited or cancelled.
- A Giro is treated as Cair on its configured clearing date. No separate manual clearance action is introduced in this change.
- Sales incentives retain their current timing: they are recorded when the Pelunasan is submitted, including Kredit-to-Giro settlements.
- The new Transfer/Giro accounting applies to Pelunasan entered after deployment. Legacy Pelunasan rows have no recorded channel, are not backfilled or reclassified, and retain their legacy Fresh Money treatment.

## Money and closing behavior

- Neither Transfer nor Giro Pelunasan changes cash Fresh Money.
- Transfer Pelunasan changes Fresh Money Bank on the Pelunasan date.
- Giro changes Fresh Money Bank on its clearing date, not on its issue/settlement date.
- Original Giro also changes Fresh Money Bank only on its clearing date.
- New Pelunasan rows record their channel separately from the existing Pelunasan-versus-Potong-Nota classification. Rows without that channel are legacy and retain the previous calculation.
- Piutang is a bank inflow; Utang is a bank outflow.
- Potong Nota is not a bank receipt or payment and remains excluded from Fresh Money Bank.
- Closing calculations must use each Giro hold amount exactly once and avoid counting the same amount from both a source invoice/balance and the hold ledger.

## User flow

### Original transaction forms

In Barang Masuk, Penjualan Kantor, and Penjualan Sales, selecting Giro reveals a required nomor Giro field. The existing Giro due-date inputs remain in place. Saving the transaction creates the invoice’s financial balance and a corresponding original-Giro hold record.

### Proses Pelunasan

The page first filters outstanding Kredit invoices by account type and party. It then lists eligible invoices with their remaining amounts. The user selects one invoice and enters the Pelunasan date, amount or full-settlement option, method (Transfer or Giro), and optional notes.

- For Transfer, save a Pelunasan and apply the amount to the financial balance.
- For Giro, additionally require nomor Giro and clearing date, save the Pelunasan, apply only that amount to the financial balance, and create a linked Giro hold.
- Partial amounts leave a Kredit remainder for later selection.
- Full Transfer settlement is shown as Lunas in Status Piutang/Utang.
- Full Kredit-to-Giro conversion is shown only in Hold Giro. If a partial Giro is followed by a later Transfer, the fully settled invoice may remain as Lunas in Status Piutang/Utang because it was not wholly converted to Giro.

### Hold Giro pages

The existing Piutang and Utang hold pages show original-Giro holds and Kredit-to-Giro holds in one list. Each row identifies the invoice/source, nomor Giro, hold amount, issue date, clearing date, and Hold/Cair status. Status is determined by the configured clearing date. Account type determines bank direction.

## Data and migration design

Use an additive Giro-hold ledger rather than encoding instrument details only on FinancialBalance or Pelunasan. Each row links to the financial balance and identifies its origin (original transaction or Pelunasan), account direction, amount, nomor Giro, issue date, and clearing date. The ledger is the source for both Hold Giro pages and Giro bank movements.

Do not backfill original-Giro balances that existed before deployment. Keep their existing Hold Giro display and legacy Fresh Money treatment unchanged. Only newly entered original Giro transactions create a ledger row with the nomor Giro supplied by the user.

The migration must be additive and preserve existing financial records. Deployment must use the application’s normal Laravel migration process; do not directly alter production data outside migrations.

## Edit and cancellation safeguards

Before editing or cancelling an original transaction, check for any linked Giro hold. If one exists, reject the change with a clear validation message. Do not silently delete or rewrite an issued instrument. Existing safeguards for transactions with payment or deduction history remain in force.

## Scope exclusions

- No new hold pages.
- No cash or Transfer settlement of original Giro through Proses Pelunasan.
- No separate manual “mark Cair” workflow.
- No change to sales-incentive timing.
- No changes to Fresh Money cash treatment for unrelated transaction types.

## Acceptance criteria

1. Giro selection in all three source forms requires nomor Giro; non-Giro forms do not require it.
2. Original Giro records appear in the correct existing Hold Giro page and not as ordinary Kredit candidates.
3. Proses Pelunasan lists only outstanding Kredit invoices and processes one selected invoice at a time.
4. Partial Transfer leaves a selectable Kredit remainder; full Transfer is Lunas in Status Piutang/Utang.
5. Partial Kredit-to-Giro creates a hold only for the paid amount, leaves the rest selectable as Kredit, and shows the balance as Sebagian.
6. Full Kredit-to-Giro appears only in Hold Giro.
7. Both original and converted Giro holds show the correct amount, nomor Giro, clearing date, and Hold/Cair state in the existing hold pages.
8. Transfer settlements affect only Fresh Money Bank on their transaction date. Original and converted Giro affect only Fresh Money Bank on their clearing date. Piutang adds and Utang subtracts; none of these movements changes cash Fresh Money.
9. Closing calculations do not double-count a Giro hold and do not count an uncleared Giro as a bank movement.
10. A source transaction with any Giro hold cannot be edited or cancelled.
11. Pre-feature original Giro balances and legacy Pelunasan rows are not backfilled or reclassified; only new transactions use the bank-only ledger flow.
12. Sales incentives continue to be recorded at Pelunasan submission time.
13. New Pelunasan rows affect bank/cash calculations according to their selected channel; legacy rows without a channel are not reclassified.

## Verification plan

- Feature tests for conditional No Giro validation and creation of original-Giro records across all three transaction types.
- Feature tests for Kredit-only selection, one-note settlement, early settlement, partial/full Transfer, and partial/full Giro.
- Tests that verify the remaining Kredit amount, Sebagian/Lunas presentation, and visibility in normal versus Hold Giro pages.
- Closing-calculator tests for Transfer date, Giro clearing date, Piutang/Utang direction, cash Fresh Money exclusion, and duplicate prevention.
- Tests that editing/cancelling a source with a Giro hold is rejected.
- Migration tests verify the additive schema leaves pre-feature Giro balances untouched; new ledger creation is covered by transaction tests.
- Regression tests for existing Potong Nota and sales-incentive behavior.
