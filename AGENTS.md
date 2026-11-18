# Shop — working rules

A store built into Unyson+. Version 1.0.0 is **the catalogue** (roadmap Phase 1): products, options
and variants, stock, digital files, extra fields, Import / Export and catalog mode. There is no
cart, no checkout and no payment code yet. Public docs: https://docs.unysonplus.com/extensions/shop
· roadmap: `/extensions/shop/roadmap`.

## The layering is the design

| Class | It is the only place that… |
| --- | --- |
| `FW_Shop_Installer` | creates tables (`fw_shop_variants`, `_stock_log`, `_holds`, `_enquiries`, `_downloads`) |
| `FW_Shop_Settings` | reads and writes the one option `fw_ext_shop`, and writes money |
| `FW_Shop_Products` | registers the post type and reads or writes one product as a whole |
| `FW_Shop_Variants` | touches the variants table |
| `FW_Shop_Stock` | changes a stock number (and logs it) |
| `FW_Shop_Files` | serves a protected file, after checking a grant |
| `FW_Shop_Fields` | reads Custom Fields values back for a product |
| `FW_Shop_Catalog_Mode` | decides whether a price shows and what the button is; keeps enquiries |
| `FW_Shop_Render` | builds what a visitor sees |

Admin screens, the REST route, the element and Import / Export are thin: they call these classes.
Do not write a product's meta, a variant row or a stock number from anywhere else.

## Every product has at least one variant

A product without options has exactly ONE variant, with empty `attrs`. Price, sale price, SKU,
stock and picture live on the variant, never on the product. So there is no "simple or variable?"
branch anywhere: code asks for `$product['variants']` or `FW_Shop_Products::default_variant()`.
`FW_Shop_Products::save()` accepts `price` / `sku` / `stock` for that one variant as a shortcut.

- Options (`Size: S, M, L`) are product meta. A variant is one combination, found by
  `FW_Shop_Variants::key( $attrs )` (lower case, names sorted), so order and capitals never matter.
- `FW_Shop_Variants::sync()` makes the rows EXACTLY what it is given: unknown ones are added,
  missing ones deleted. Never pass a partial list.
- Mirrors for queries (`_fw_shop_price`, `_fw_shop_on_sale`, `_fw_shop_stock_status`,
  `_fw_shop_featured`, `_fw_shop_sku`) are written only by `FW_Shop_Products::refresh_mirrors()`.
  Sort and filter on them; never on `_fw_shop` (serialized).

## Stock

- Change stock only through `FW_Shop_Stock::change()` / `set()`. Both log the change with a reason.
  A raw `UPDATE … SET stock` skips the history, the low-stock email and the mirrors.
- `change()` is one `UPDATE stock = stock + n`: two sales at the same moment both count. Do not
  read, add in PHP and write back.
- The editor applies typed stock as the DIFFERENCE from what it showed (`stock_was`), so a sale made
  while the editor was open is not undone. Keep that when touching the save handler.
- Available = stock − active holds. A hold is `hold( $variant, $qty, $token )` → `commit( $token, $ref )`
  when paid or `release( $token )`. An expired hold counts for nothing even before the hourly
  clean-up. The cart (Phase 2) must use holds; it must not decrement stock at "add to cart".
- A product that does not count its stock (`manage_stock` off) is always available: `available()`
  returns `null`, which means "no limit", not zero.
- Holds, releases and stock changes clear `FW_Shop_Products`' per-request cache. If you add another
  way stock availability changes, clear it too (`FW_Shop_Products::forget()`).

## Prices

- A sale price counts only when it is lower than the price AND today is inside `sale_from` …
  `sale_to` (`FW_Shop_Products::sale_runs()`). A daily job refreshes the mirrors of products with
  sale dates.
- The page never works a price out. `FW_Shop_Render::single()` gives the browser each variant's
  finished price HTML and stock line; `shop.js` only swaps them. New price rules go in PHP.
- Money is written by `FW_Shop_Settings::money()`. The currency is the shared Payments system's when
  that is active, so prices and payments cannot disagree.

## Selling: cart, checkout, orders

Switched on by `FW_Shop_Checkout::start_selling()` (Shop → Settings → "Start selling online"): it
ensures the `payments` extension is active, makes the Cart and Checkout pages (builder pages
holding the `shop_cart` / `shop_checkout` elements) and sets `selling`. `stop_selling()` goes back
to catalog mode and keeps everything.

- **No payment code here.** The checkout calls `FW_Payments::charge()` (source `shop`, source_id =
  the order id, reference = the order number) and then only listens: `unysonplus_payments_waiting`
  → `on_hold`, `_paid` → `paid`, `_failed` / `_cancelled` → `cancelled`, `_refunded` → the refunded
  amount (and `refunded` when it is all of it). Coupons, tax and invoices are Payments' too
  (`FW_Payments_Coupons::check()` with source `shop`, `FW_Payments_Tax::calculate()`). Never add a
  gateway, a coupon list, a tax table or invoice numbering to the shop.
- **The cart stores no prices.** `fw_shop_carts.items` is `{ variant_id: qty }` and a coupon code.
  `FW_Shop_Cart::contents()` prices it now, corrects it (a product gone, less stock than asked)
  and says so in `notices`. `totals()` adds the coupon, delivery and tax for an address.
- **The checkout trusts nothing from the browser.** `FW_Shop_Checkout::place()` reads the cart
  again, validates, prices again, creates the order with a COPY of each line (name, variant, SKU,
  price), holds the stock (token = the order's key), then charges. An order never changes when its
  product is edited or deleted afterwards.
- **An order's status changes only in `FW_Shop_Orders::move( $id, $from[], $to )`**: one
  `UPDATE … WHERE status IN (…)`, so a second call does nothing and fires nothing. It fires
  `unysonplus_shop_order_{status}` and `unysonplus_shop_order_status( $order, $old )`. Emails,
  stock going back on a cancel and downloads being revoked all hang off those hooks.
  Statuses: pending (checkout started; hidden from lists) → on_hold | paid → packed → shipped →
  completed; cancelled; refunded. An order with nothing to ship goes paid → completed by itself.
- **Stock is taken once** (`take_stock()`, the atomic `stock_taken` flag) when the order is paid
  or told how to pay, and given back once when it is cancelled. A refund alone returns no stock.
- **A late payment still counts**: `mark_paid()` moves from `cancelled` too, because Payments
  records money that arrives after a payment was given up on.
- **One rendering.** `FW_Shop_Pages` draws the cart, the checkout's choices and summary and the
  order page; `FW_Shop_Rest` (`fw-shop/v1`) answers with those same strings and `shop.js` swaps
  them in. No sum is ever done in JavaScript. A logged-in browser needs `X-WP-Nonce`; pages may be
  cached, so the script fetches one from `admin-ajax.php?action=fw_shop_nonce` first.
- The cart and checkout pages, and any `?fw_order=` page, send no-cache headers
  (`FW_Shop_Pages::_no_cache`). Keep that if you change how the pages are found.
- Delivery: `FW_Shop_Shipping` zones (first that fits the country and postcode wins). No zones =
  free everywhere; with zones, an address in none cannot order. Carriers' live rates go through
  the `unysonplus_shop_shipping_methods` filter, never into the zone table.
- Emails: `FW_Shop_Emails`, one per status, through `wp_mail()`; the shop is told once per order.
  Change or stop one with the `unysonplus_shop_email` filter.
- Pages made in code must be builder pages (see `FW_Shop_Checkout::make_page()`): the theme
  renders a page through the builder, so a shortcode left in `post_content` alone shows nothing.

## Catalog mode, and what is not here

- `FW_Shop_Settings::selling()` is the `selling` setting (and the filter `unysonplus_shop_selling`).
  While it is off there is no cart, the REST routes answer 403 and Payments is not needed.
- The product page's button is `FW_Shop_Render::action()`. The cart replaces it through the
  `unysonplus_shop_product_action` filter; do not hardcode an "Add to cart" there. A product marked
  "Price on request" keeps the enquiry button even while the shop sells.
- An enquiry is kept first, then sent to the CRM and emailed. The CRM step is wrapped in a
  try/catch on purpose: an enquiry is never lost because another extension failed.
- The public enquiry route has a hidden trap field, a two-second minimum and a limit of five per
  address per ten minutes. Keep all three if you change it.

## Digital files

Uploaded files live in `uploads/unysonplus/shop-files/` (through `fw_upw_uploads_dir()`), under
random names, behind a `.htaccess` that denies everything. They leave only through
`FW_Shop_Files::_serve()`, which checks a grant (`fw_shop_downloads`: limit, end date, revoked).
Never link to a stored file's address, and never put these files in the Media Library. On a
server that ignores `.htaccess` (nginx) the random names are the only protection: say so in the
docs if that ever changes.

## Import / Export

One screen, both directions (the house rule). The Shop file (JSON) must round-trip:
export → import → export gives the same file. The spreadsheet (CSV) has one row per variant.
A product is recognised by its handle (`FW_Shop_Products::find_by_handle()`), so importing twice
changes nothing. When you add a product setting, add it to `product_out()`, to `import()` and,
if a person would edit it in a spreadsheet, to `COLUMNS`; then run the suite's round-trip checks.
Uploaded digital files and the stock history are deliberately not carried.

## Schema discipline

dbDelta formatting (two spaces after `PRIMARY KEY`, `KEY` not `INDEX`, one field per line), no
ENUM, NULL = not set, no foreign keys. Bump `FW_Shop_Installer::DB_VERSION` for any change. Tables
are never dropped on deactivation.

## Testing

Test against a real WordPress site with the shop active, never by reading the code alone:

- **The catalogue**: products, variants, stock, holds, files, catalog mode, Import / Export.
- **Selling**: the cart, delivery, totals, every checkout refusal, bank transfer, a hosted card page (answered
  by a stand-in through `pre_http_request`), coming back without paying, a refusing provider, a free order, a
  coupon counted once, an account at checkout, refunds, abandoned checkouts, the emails, the pages and the
  REST routes.
- **In a browser**: a visitor buys (options, cart, coupon, checkout, order page, a phone width) and the owner
  handles the order (paid, sent with tracking, completed), plus the Delivery and Settings screens.

Tests wipe the shop's data, so run them on a throwaway site.
