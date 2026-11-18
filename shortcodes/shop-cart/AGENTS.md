# Cart element (`shop_cart`)

The visitor's cart. A leaf element with no options of its own: it prints `FW_Shop_Pages::cart()`
inside a wrapper that carries the shared Animations and Advanced classes.

- One per site is enough: the page chosen in Shop → Settings → Cart page ("Start selling online"
  makes it). Links to the cart (`FW_Shop_Cart::url()`) go to that page.
- Prints nothing while the shop is in catalog mode (the editor shows a note).
- Never build cart markup here. The lines, sums and coupon box are `FW_Shop_Pages::cart_inner()`,
  which the REST API also answers with, so the page and its redraws cannot differ.
- Example: `[shop_cart]`
