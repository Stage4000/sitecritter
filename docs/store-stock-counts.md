# Private Store stock counts

From a saved product, open **Variants and stock → Enter and review stock counts**. This workflow updates the saved option stock for that product. It does not reserve stock, enable an unavailable option, change prices, publish a catalog, or process a payment.

1. Find at most 50 options by name, SKU or stock status. Refine the filters if more than 50 match; no matching options are silently omitted.
2. Enter whole counted units. A blank field leaves that option untouched; `0` means a real zero count. Add an optional private note of up to 500 Unicode characters.
3. Choose **Review counts**. This shows the captured quantity, counted quantity and difference without changing stock.
4. Explicitly approve and apply the reviewed counts. The whole selection commits together, or none of it does. A zero difference records the count without inventing another stock edit.
5. Keep the receipt. **Saved stock count receipts** on the entry screen lets you find completed counts and their notes later, with an older-receipt cursor. Receipts describe the historical count; later stock changes do not rewrite them. Each option also links to its existing saved stock history.

## Changed stock and uncertain outcomes

The review captures the website, product revision and each selected option's revision and quantity. Any stale selected option rejects the entire new count. Retained inputs are never silently rebased onto current stock. Editing a reviewed count keeps its captured option set even when an option no longer matches the current filter; newly matching options are not silently added. If a captured option cannot be verified within the owned product, keep the human-readable retained counts and compare a fresh saved view before starting a new review.

After an uncertain response, keep the retained form and use **Check this request’s receipt** before deciding whether to retry. The explicit retry preserves the same operation key and exact reviewed payload. An already completed request returns the original receipt without repeating edits or audit records, even if stock changed later. A different payload on the same operation is refused. Opening a receipt performs no stock mutation.

The original request-key URL and the numeric saved-receipt selector are separate: a stored key hash is never treated as the original key. Both paths recheck current customer access to the service, website and product. Receipt pages and retained responses are private and are not cached.

## Implementation and verification boundary

Migration `089_store_stock_count_operations.sql` adds one InnoDB receipt ledger. The migration runner checks applied filenames independently; lower numbered migrations on another feature branch are not a prerequisite for this feature. Run migrations only through the normal separately approved release procedure.

The batch shares the existing Store owner-write guard and lock order, with compare-and-set updates for each changed option. Compatible per-option `store.variant_draft_saved` audit events and the immutable receipt commit in the same transaction. Fresh authority is checked for apply and replay. Invalid storage engines, an ambient transaction, stale ownership, malformed receipts and unverified transaction outcomes fail closed.

Safe local verification uses the existing synthetic SQL fixtures, isolated off-network browser adapters and screenshot display DTOs. These are not native MariaDB proof or a hosting/pilot admission result. `tests/Integration/StoreStockCountTransactionTest.php` requires an explicitly owned disposable MariaDB fixture and otherwise refuses before connecting; the existing isolated GitHub Backend profiles provide the native transaction and worker-contention checks. No native daemon, migration against application data, provider operation, checkout activation or deployment is needed for local verification.

## Find affected products first

Products can be filtered by a sold-out or low-stock **available option** across
saved drafts, without opening every product. Low stock uses the site's current
saved threshold, and zero is handled by the sold-out filter. Products with
no options or only unavailable matching options do not qualify. Product-level
availability and name/SKU remain independent filters. Filtered paging, return
from the product editor, and matching product CSV use the same saved criteria.
The matching-options link opens the existing option list with that stock
filter. No stock changes, publication, sales or checkout availability are
implied.
