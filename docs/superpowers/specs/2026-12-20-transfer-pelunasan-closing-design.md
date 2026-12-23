# Transfer Pelunasan in Sales Closing — Design

## Intent

Show incoming Piutang payments made by Transfer (Kredit → Transfer) alongside direct Cash and Transfer sales in the **Penjualan Cash / Transfer** closing card and its detail list. The user wants the separate **Pelunasan Transfer** line removed from the Fresh Money Bank breakdown, while the bank total continues to include the actual transfer deposit.

## Approaches

- Move the deposit entirely out of Fresh Money Bank and into the sales card. Rejected: the bank total would no longer reflect money received in the bank.
- Show the deposit under the sales card while retaining it in the bank aggregate, and exclude it from cash Fresh Money arithmetic. **Selected by the user.** The two cards are classification views, not amounts to sum together.

## Rules

- A posted Piutang pelunasan with `metode_pembayaran = transfer` contributes its `total_bayar` on its Makassar payment date to `sales_cash_transfer` and the card's detail rows. Label the detail as a Kredit → Transfer pelunasan so it is not mistaken for a newly created sale.
- Direct Cash/Transfer sales remain in the same card. Incoming transfer pelunasan remains in `fresh_money_bank`, but the separate Pelunasan Transfer breakdown line is removed from the view. A combined Transfer subtotal may explain the bank total.
- Exclude the incoming transfer pelunasan from cash-only `fresh_money` and `total_inflow`, as direct Transfer sales already are. It must not be counted twice. Giro clearing and other closing categories remain unchanged.
- Utang Transfer is an outgoing payment, not a sale. It remains a bank outflow and does not enter the sales card.
- No payment rows, schema, or saved closing snapshots are modified. Previously saved closings remain immutable; the new rule applies to live previews and future snapshots.

## Acceptance

For the current 20 Dec staging example, the Rp90,000 Piutang Transfer appears in Penjualan Cash / Transfer details. The Fresh Money Bank aggregate remains Rp165,000 (Rp90,000 Transfer plus Rp75,000 Giro), with no separate Pelunasan Transfer line. Cash Fresh Money and Giro values do not change. Tests cover same-day inclusion, other-day exclusion, Utang Transfer, and duplicate-free totals.
