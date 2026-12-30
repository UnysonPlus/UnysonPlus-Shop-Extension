# Product Builder element (`shop_product_builder`)

One product built from its add-ons and seen from straight above: the first group (one choice) fills the floor,
the other groups land as whole cut-out heaps in places round the rim, and the optional "middle" group lands as
soft dollops in the centre. Step tabs, a tray of dishes (tap or drag in), Undo, an optional paper lid, and Add to
cart with the price on the button. A leaf element with no class file: `views/view.php` prints a no-JS link to the
product page and the product as JSON (`script.fw-shop-pb__data`); `static/js/product-builder.js` and
`static/css/product-builder.css` (in the Shop extension's `static/`, loaded by `static.php` through
`FW_Shop_Render::uri()` after the shop's own files) draw and run everything else.

## Atts (`options.php` is the contract)

| Att | Values | Default | Meaning |
| --- | --- | --- | --- |
| `product` | array with one `fw_product` id | `[]` | The product; it needs add-on groups |
| `fill_group` | `first` · `none` | `first` | The first group fills the floor (only when its max is 1) |
| `middle_group` | `none` · `last` | `none` | The last group lands as dollops in the centre |
| `auto_next` | `yes` · `no` | `yes` | Finishing the first step opens the next |
| `empty_label` | text | "Pick a {first group} to start." | In the empty container |
| `button_label` / `undo_label` | text | Add to cart / Undo | |
| `added_label` | text with `%s` (the price) | Added to your cart · %s | The message after adding |
| `after_add` | `message` · `open` | `message` | `open` also clicks the header Shop Cart when its icon is on screen |
| `nojs_label` | text | Choose your add-ons | The link to the product page without JS |
| `arrangement` | `bowl` · `bouquet` | `bowl` | Bouquet: stems in a wrap, seen from the front (below) |
| `wrap_back` / `wrap_front` | upload | drawn kraft wrap | Bouquet: the whole wrap / only its front fold, both see-through, same size |
| `wrap_width` / `wrap_open` | 40-100 / 10-90 | 91 / 45 | Bouquet: wrap width %; above `wrap_open` % the stems are free, below it masked by the back picture's alpha |
| `pivot_x` / `pivot_y` / `stem_length` / `spread` | % / % / % / deg | 51 / 84 / 69 / 44 | Bouquet: the tie point on the 460 x 520 stage, stem height, widest fan |
| `behind_group` | `last` · `none` | `last` | Bouquet: that group's stems take the back/outer places (greenery) |
| `start_with` | textarea, "Choice name n" per line | – | Bouquet: stems already in (matched by label, case ignored); not in Undo; re-applied after Add to cart |
| `container_image` | upload | drawn bowl | The empty container from above, square |
| `inner_size` | 50-100 | 90 | The floor's width, % of the picture (food is clipped to it) |
| `inner_shift` | -10-10 | 0 | Moves the floor down (+) or up, % |
| `heap_size` | 20-55 | 36 | A choice's size, % of the floor (a crowded rim draws them smaller) |
| `show_lid` | `yes` · `no` | `yes` | The paper lid |
| `lid_label` / `lid_sublabel` / `lid_image` / `lid_tab` | text / text / upload / text | site name / – / – / Open | |
| `lid_color` / `lid_text_color` / `accent_color` / `step_color` | colour, empty = default | brown paper / a darker shade of the lid / primary / secondary | The lid text uses `--font-heading` |
| `mobile_bar` | `yes` · `no` | `yes` | Undo + Add to cart fixed to the bottom of a phone screen while in view |

Plus the shared Styling, Animations and Advanced tabs.

## Rules

- Prices are never decided in the browser. The button's sum is added up from the JSON for speed; `cart/add`
  `{ variant, qty: 1, addons: { group: { choice: 1 } } }` prices the line on the server, and the message shows
  the server's `total`. A group's `free` picks (the dearest) are left out of the sum, as the server does.
- Bowl: each choice is picked once (no counts; that is the Product Form). A group with max 1 outside the floor swaps.
- Bouquet: no fill/middle roles; a group with `repeat` counts (`addons: {group: {choice: n}}`, dish badge + a `.fw-shop-pb__less` − button
  in a `.fw-shop-pb__cell`); a repeat group with max 0 is capped at 99. Layout (JS `makeVase`): ≤6 stems 2 rows, else 3; fan
  A = min(spread, 14 + n·2.2)°; flowers take front/centre slots, the behind group the back/outer ones; 24 stems drawn at most.
  The tray shows the cut-out (`heap`). No lid. The stage is a fixed 460 x 520 pad scaled by a ResizeObserver.
- Rim places = the sum of the rim groups' max (no limit = all their choices), drawn up to 12. Picks past 12 still
  count and are sent; they are not drawn.
- A choice's cut-out is the Shop's `heap_id` (Shop 1.0.7); without one the photo lands as a soft dollop. Filter
  `unysonplus_shop_builder_choice( $choice, $c, $product )` can change `{ key, label, price, img, big, heap, out }`.
- Prints nothing while the shop is not selling, or without a published, priced product with add-ons (the editor
  shows a note). Sells the default variant.
- Every class starts with `fw-shop` (the Asset Optimizer purge keeps that prefix). SVG ids are per instance.
- The root is a size container, so it carries `width: 100%`: without it it shrinks to nothing in a centred column.
- Events (bubbling from the element): `fw-shop-builder-change` {picks, ready}, `fw-shop-cart-added` {line, count,
  variant, picks}. It updates every `[data-fw-shop-count]` and fires `fw-shop-cart-changed` on `document`.
  `window.fwShopBuilderScan()` starts builders added later.
- Reduced motion: nothing flies or bounces; the lid opens and closes without moving.
- Example: `[shop_product_builder product="39" middle_group="last" lid_label="Your name"]`
