# Checkout element (`shop_checkout`)

The checkout. A leaf element with no options of its own: it prints `FW_Shop_Pages::checkout()`
inside a wrapper that carries the shared Animations and Advanced classes.

- One per site: the page chosen in Shop → Settings → Checkout page. The same page shows a buyer
  their order afterwards (`?fw_order=NUMBER&key=KEY`), so do not put it behind a login.
- With an empty cart it shows the empty-cart message; in catalog mode nothing (a note in the editor).
- Never work out a price here or in the script: the delivery choices, ways to pay and sums are
  `FW_Shop_Pages::choices()` / `summary()`, redrawn from `POST fw-shop/v1/checkout/quote`.
- The order itself is placed by `FW_Shop_Checkout::place()`, which prices everything again.
- Example: `[shop_checkout]`
