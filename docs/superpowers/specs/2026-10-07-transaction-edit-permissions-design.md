# Transaction Edit Permissions Design

**Date:** 2026-10-07  
**Status:** Awaiting user review  
**Scope:** Allow Edit for the four editable page flows in the sidebar's Transaksi section.

## Goal

Let an admin grant or revoke a user's ability to edit transaction records without changing whether that user can view or open the page. The existing page-access permission remains independent and unchanged.

The feature applies only to these four Transaksi rekap/detail flows:

- Barang Masuk — `pembelian_barang_rekap`
- Penjualan Kantor — `penjualan_kantor_rekap`
- Barang Keluar — `barang_keluar_rekap`
- Penjualan Sales — `penjualan_sales_rekap`

Master Data, Kontrol Stok, and Keuangan edit actions are out of scope.

## Current Behavior

- `users.page_access` stores which sidebar pages a non-admin can open.
- `NavigationAccess` groups those page keys under sidebar sections and maps routes to page keys.
- The `page.access` middleware protects page access, but there is no independent edit permission.
- The Transaksi edit controls appear on the related detail pages, and each transaction type has GET edit and PUT update routes.
- User Management can assign page access when creating a user, but has no route for updating an existing user's permissions.

## Design

### Permission storage and compatibility

Add a nullable JSON `edit_access` column to `users`. It stores an array of the four existing Transaksi rekap page keys. Reusing the sidebar keys keeps this permission aligned with the page it modifies while the separate column ensures it cannot change `page_access`.

Add a `User::canEditPage(?string $pageKey)` check with these rules:

1. Admin users can always edit.
2. For legacy users whose `edit_access` is `null`, allow the four existing edit flows. This preserves their current behavior until an admin explicitly configures the new setting.
3. For explicit arrays, allow only keys present in `edit_access`.
4. Unknown or out-of-scope keys never grant edit rights.

Newly created non-admin users store an empty array when the admin checks no Allow Edit boxes, so they begin with no transaction edit permission. Saving an existing user's Allow Edit settings converts the legacy `null` state to an explicit array.

### User Management

- Keep the existing page-access checkboxes and behavior as-is.
- Add a distinct Allow Edit checklist grouped under Transaksi, with choices only for the four pages listed above.
- Include these choices on the new-user form.
- Add an edit-permissions action for existing users. Its form changes only `edit_access`; it must not modify username, password, or `page_access`.
- Continue to protect all User Management routes with the existing admin-only middleware.
- Validate submitted edit keys against the four-key allowlist and store unique values.

### Button visibility and route enforcement

On the four transaction detail pages, show the existing Edit action only when `canEditPage()` allows that page key. Keep the page content and existing page-access rules unchanged.

Also enforce the permission server-side on the four transaction GET edit and PUT update routes. A user with page access but without the matching edit grant may still view the rekap/detail page, but a direct edit URL or update request receives HTTP 403. Admin users retain access through the model's admin bypass.

Only the transaction's Edit action and edit/update routes are gated. For Barang Keluar, Closing, Batalkan Transaksi, and the separate Edit Biaya action keep their current behavior. No create/store, master-data, stock-control, financial, cancel, or closing routes are changed.

## Data flow

1. Admin checks the Allow Edit boxes while creating a user or editing an existing user's permissions.
2. The controller validates and stores the selected sidebar page keys in `users.edit_access`.
3. The detail view checks the user's edit permission to decide whether to render its Edit button.
4. The route middleware independently checks the same permission before serving an edit form or accepting an update.
5. Existing page-access middleware continues to decide whether the page itself can be viewed.

## Error and compatibility behavior

- Missing edit permission blocks only the edit/update operation; it does not hide the page or change its page-access setting.
- Invalid permission keys fail validation and are never stored.
- Existing users keep current edit ability when `edit_access` is null, including after the additive migration.
- Admins remain unrestricted.
- User Management stays admin-only.

## Verification plan

Feature tests should verify:

- New-user creation persists selected edit keys and stores an empty array when none are selected.
- An admin can update an existing user's edit keys without changing `page_access` or account credentials.
- A legacy user's null edit setting preserves the four existing edit flows, and the existing-user form presents those grants as selected before the first save.
- A page-authorized user without a grant can still view rekap/detail pages but does not see Edit and receives 403 on GET edit and PUT update.
- A page-authorized user with a grant sees Edit and can use the GET edit and PUT update routes.
- Admins remain able to edit.
- The other three Transaksi edit flows stay independently configurable.
- Closing, cancellation, separate Edit Biaya, page visibility, and out-of-scope sections retain current behavior.

Focused tests should cover permission storage and route/page mapping; then run the relevant transaction feature tests and the broader test suite. The local test environment currently lacks PDO SQLite, so database-backed feature tests may require a configured test driver before they can be verified locally.

## Non-goals

- Changing sidebar page-access grants or route visibility.
- Adding edit controls to Master Data, Kontrol Stok, or Keuangan.
- Restricting create, store, cancel, close, or other workflow actions.
- Changing permissions for admin users.
