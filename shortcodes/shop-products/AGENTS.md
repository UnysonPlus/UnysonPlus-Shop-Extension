# Products element (`shop_products`)

A grid of products from the Shop extension. A leaf element: no class file. It renders through
`FW_Shop_Render::grid()`, so a card here is the same card as on the shop page.

## Atts (`options.php` is the contract)

| Att | Values | Default | Meaning |
| --- | --- | --- | --- |
| `show` | `all` · `featured` · `sale` | `all` | Which products |
| `categories` | array of `fw_product_cat` term ids | `[]` | Limit to these categories (empty = all) |
| `in_stock` | `yes` · `no` | `no` | Leave out what is out of stock |
| `count` | number as text, 1-100 | `6` | How many (per page when `pagination` is on) |
| `orderby` | `menu` · `date` · `title` · `price` · `price-desc` · `rand` | `menu` | Order |
| `pagination` | `yes` · `no` | `no` | Numbered pages under the grid |
| `columns` | `1`-`6` | `3` | Products in a row on a wide screen |
| `heading_tag` | `h2`-`h6` · `p` | `h3` | Tag of each product name |
| `show_price` | `yes` · `no` | `yes` | Show the price (the shop's own price setting still applies) |
| `show_category` | `yes` · `no` | `no` | Show the first category above the name |
| `show_excerpt` | `yes` · `no` | `no` | Show the short description |
| `image_size` | `medium` · `medium_large` · `large` | `medium_large` | Picture size |

Plus the shared Styling, Animations and Advanced tabs.

## Rules

- No products match → nothing is printed for visitors; the editor shows a note.
- Do not build card markup here. Change `FW_Shop_Render::card()` so every surface follows.
- Prices are never formatted here: `FW_Shop_Render::price_html()` decides, including hidden prices.
- Example: `[shop_products show="featured" columns="4" count="4" heading_tag="h2"]`
