# Multiple Manually Included Piutang Notes

## Intent

Let users add several individual Piutang nota from outside the selected wilayah to the Status Piutang results, using repeatable input rows like transaction item entry.

## Behavior and constraints

- Keep the existing single-wilayah filter and server-side combined-results query.
- The **Tambah Nota** control reveals the first nota-code input. **+ Tambah Nota** adds another input row; users can remove extra rows before submitting.
- Submit all codes together to the existing Status Piutang route. Each exact code may bypass only the wilayah constraint; account type, Kredit eligibility, search, date range, and status filters still apply.
- Combine results before aggregate totals and pagination. SQL set filtering naturally avoids duplicate rows when an added code already belongs to the selected wilayah.
- Validate and trim each submitted code. Blank rows are ignored; unsupported or non-matching codes add no row. Preserve submitted codes in the form after filtering.
- Keep legacy single-code query parameters working where practical. No schema, new route, or unrelated page changes.

## Approaches considered

- Repeatable one-code input rows: clear per-code validation and familiar transaction-entry interaction; selected.
- Comma-separated codes in one input: less UI, but less clear validation and harder correction of individual codes.

## Implementation and verification

Extend the current `manual_nota` filter to accept an array, use a grouped `whereIn` alternative to the wilayah condition, and update the Piutang form with add/remove row controls. Tests should cover multiple cross-wilayah codes, duplicates, and preservation of the other active filters. Run focused query and feature tests plus syntax/view checks; report any test-environment blockers.
