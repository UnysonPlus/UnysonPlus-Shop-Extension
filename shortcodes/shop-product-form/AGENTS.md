# Product Form element (`shop_product_form`)

Order a product on any page: its add-ons as photo cards, a live receipt, and (for a fixed-size box) a
box that fills as choices are picked. Several products become size tabs (a box of 2, 4 and 6). A leaf
element with no class file: `views/view.php` prints everything; `static/js/product-form.js` and
`static/css/product-form.css` (in the Shop extension's `static/`, loaded by `static.php` after the
shop's own files) keep the counts, the box and the receipt.

## Atts (`options.php` is the contract)

| Att | Values | Default | Meaning |
| --- | --- | --- | --- |
| `products` | array of `fw_product` ids, in tab order | `[]` | One product, or up to 8 as tabs |
| `start` | `first` · `last` | `first` | Which tab is open at first |
| `tab_label` | `size` · `title` | `size` | Tab text: the box size (the first fixed group's max) or the product name; the price follows |
| `show_excerpt` | `yes` · `no` | `yes` | A line under each choice: the short description of the product it draws stock from |
| `heading_tag` | `h2`-`h6` · `p` | `h3` | Tag of each choice name |
| `button_label` | text | `Add box to basket` | The add button |
| `reset_label` | text, empty = no button | `Start again` | The clear button |
| `after_add` | `open` · `message` | `open` | Open the header's Shop Cart after adding (only when its icon is on screen) |
| `columns` | `2`-`6` | `4` | Cards in a row on a wide screen (two on tablets and phones) |
| `show_box` | `yes` · `no` | `yes` | The box view |
| `lid_label` / `lid_sublabel` | text | site name / empty | Printed on the lid |
| `box_color` / `band_color` | colour, empty = default | white / primary | The box's card and the band on the closed lid |
| `show_receipt` | `yes` · `no` | `yes` | The receipt |
| `receipt_title` | text | site name | Receipt heading |

Plus the shared Styling, Animations and Advanced tabs.

## Rules

- Prices are never worked out in the browser. The receipt asks `POST cart/price` with `partial: 1`
  (prices what is picked so far, without the "choose at least" check) and shows its `receipt` lines and
  `total_html`; the lines are drawn from the cards at once and the prices fill in when it answers.
- The box shows the product's first add-on group that is repeatable and takes a fixed number (max 1-24).
  Slots: 2 = 2×1, 4 = 2×2, 6 = 3×2, 8 = 4×2, then rows of four. A product without one shows no box.
- A product sells its default variant: products with options (size, colour) belong on their own page.
- Prints nothing while the shop is not selling, or when no chosen product is published with a price
  (the editor shows a note).
- Events (bubble from the element): `fw-shop-addons-change` {group, count, max, picks},
  `fw-shop-addons-full` {group, count}, `fw-shop-cart-added` {line, count, variant, picks}. It also
  updates every `[data-fw-shop-count]` and fires `fw-shop-cart-changed` on `document`, like shop.js.
- Reduced motion: no flight and no lid animation (the lid just closes).
- Example: `[shop_product_form products="34,36,38" start="last" lid_label="Coil & Crumb"]`
