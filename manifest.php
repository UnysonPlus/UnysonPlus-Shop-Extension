<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

$manifest = array();

$manifest['name']        = __( 'Shop', 'fw' );
$manifest['slug']        = 'unysonplus-shop';
$manifest['description'] = __(
	'A store built into Unyson+: physical, digital and service products with options and variants, stock with a history of every change, a cart and a checkout paid through the shared Payments system, delivery zones, orders and their emails, Import / Export, and a catalog mode that shows products and takes enquiries without selling.',
	'fw'
);

/**
 * Changelog ----
 *
 * 1.0.19 - The Product Builder's bouquet layout. Look > Layout > Bouquet builds a wrapped bouquet
 *         seen from the front instead of a bowl from above: each pick is a stem (its cut-out)
 *         that drops into the wrap, and the bouquet re-fans as it grows, flowers in front and the
 *         "behind" group (greenery) at the back. Groups that allow a choice more than once count
 *         stems (a badge and a minus on the dish; cart/add gets the counts). Two wrap pictures
 *         (back and front fold) or a drawn kraft wrap, a tie point, stem length, fan width, and
 *         "Start with" stems so the first screen is not empty.
 *
 * 1.0.16 - One cart for every element that sells. shop.js now offers window.fwShopCart:
 *         add( lines, opts ) adds one or several variants (one after another), sets every cart
 *         count on the page, sends fw-shop-cart-added, flies a picture (opts.fly) or an icon
 *         (opts.icon) to the header's cart, bumps it, and opens the header's cart when asked
 *         (opts.open); post( path, body ) calls the Shop's REST API with its key; fly, flyIcon,
 *         bump, target, open and count are there on their own too. Less motion: nothing flies.
 *         The Library's selling elements use it instead of seven copies of their own.
 *
 * 1.0.15 - The shop's own words. Two settings: shop_title (the shop page's heading, and its
 *         browser title through the post_type_archive_title filter; a category page now heads
 *         itself with the category's plain name) and add_label (the product page's "Add to cart"
 *         text). A seated product takes a Performance label ("Thu 8 Jan, 7.30pm") and a Show
 *         name (empty: its one category); the seats REST answer carries both as label and show
 *         for the Seat Map's picker, and its cart, checkout and order line reads "<show>, <label>"
 *         with the seat beneath. New FW_Shop_Seats::names().
 *
 * 1.0.13 - Packing slips and invoices. An order's new Papers panel prints its packing slip (the
 *         address to send to, the return address, every physical item with its variant, add-ons,
 *         SKU and a tick box, no prices; refunded items are left out of the count) and lists the
 *         invoice and credit notes Payments made for it. An order paid before invoices were
 *         switched on gets a Make the invoice button. Shop → Orders prints the slips of the ticked
 *         orders, each on its own page. Two new settings, slip_address and slip_note. New
 *         FW_Shop_Documents, filters unysonplus_shop_packing_slip_items and
 *         unysonplus_shop_packing_slip_html.
 *
 * 1.0.11 - Seats. A product can sell seat by seat (one product per performance): a Seating plan
 *         box takes price bands and the rows as plain text ("B 1-16 gap 8 band Premium
 *         restricted 1,16 wheelchair 3 companion 4 house 9-10"), with sections, aisles, offsets,
 *         standing room bought by count, a seat limit per order and a copy from another
 *         performance. Saving makes one variant per seat (stock 1), so the checkout hold, the sale
 *         and the refund restock work unchanged; a sold seat is never removed without asking.
 *         New FW_Shop_Seats (parse, plan, generate, copy, map, add) and public REST
 *         GET fw-shop/v1/seats (free / taken per seat, never who bought it) and POST seats/add,
 *         for the Seat Map element. Also: a product is read in two queries however many variants
 *         it has (FW_Shop_Stock::prime_held), and a product with more than 200 variants no longer
 *         loses the rest when it is saved in the editor.
 *
 * 1.0.9 - Refunds from the order screen. A Refund panel picks the items and how many, the
 *         delivery, and works out the amount (each item's share after the discount, plus tax
 *         added on top), which can be changed. The money goes back through the payment
 *         provider when it can, or is recorded when it was returned another way; the items can
 *         go back into stock, a reason goes in the buyer's email and the history, and every
 *         refund is listed on the order. A later cancel no longer restocks what a refund
 *         already put back. New FW_Shop_Refunds (make, suggest, left, shipping_left).
 *
 * 1.0.8 - Products in a row on phones. The Products element and Shop > Settings > The shop
 *         page get a 1-or-2 choice for phones (480px and narrower), capped at the wide-screen
 *         row. Two columns suit small products with short names; the card's title shrinks a
 *         little and its button text may wrap. FW_Shop_Render::grid_open() takes it as a
 *         second argument, grid() as phone_columns.
 *
 * 1.0.7 - Add to cart on the Products element's cards. A new "Add to cart button" setting (off by
 *         default) puts Add to cart on each card whose product has nothing to choose: one goes in the
 *         cart without leaving the page, the button reads Added and the header's cart counts up. Products
 *         with options or add-ons get "Choose options" (their page) instead; nothing shows while the shop
 *         is not selling, the price is hidden or the product is out of stock. FW_Shop_Render::card_button().
 *         Also: an optional cut-out picture on each add-on choice (heap_id), a see-through picture of the
 *         choice alone for elements that draw the picks onto the product, such as the Product Builder; set
 *         in the product's Add-ons table and carried by the Shop JSON and Starter Sites.
 *
 * 1.0.6 - A Shop Cart element for the header (and footer). Theme Settings > Header > Add element
 *         > Shop Cart puts a cart icon with an item-count badge in the header. A click opens a
 *         small cart under it (each line with its picture, options and add-ons, a Remove button,
 *         the subtotal, View cart and Checkout) or, if set so, goes straight to the cart page.
 *         Options: the icon, an optional label, when the count shows (only with items, always,
 *         never), what a click does, and the small cart's title. The count and the small cart
 *         are read from the REST API in the browser (GET /cart?mini=1, and cart/set with mini),
 *         so a cached page still shows the visitor's own cart; it follows every add and remove
 *         on the page (the new fw-shop-cart-changed event). On a phone it keeps its size in a
 *         narrow header and the small cart opens full width under the bar. Hidden while the
 *         shop is not selling. Registered through the theme's unysonplus_hf_elements filter.
 *
 *         Also new in 1.0.6: the Product Form element (shop_product_form), to order a product
 *         on any page: "fill a box". Each add-on group becomes photo cards with - and +
 *         buttons, an extra-price tag and what is left; several products become size tabs
 *         that keep the picks; a receipt lists the picks and the total as they change (priced
 *         by cart/price with the new partial flag, never in the browser); and, for a product
 *         whose first group takes a fixed number, a box drawn at three-quarters fills as
 *         pictures fly into it, closes its lid once the box is in the cart, then opens the
 *         header's small cart and starts again. Sticks to the top on a phone; still with
 *         reduced motion. Events: fw-shop-addons-change, fw-shop-addons-full and
 *         fw-shop-cart-added (cart/add now answers with the line's key).
 *
 * 1.0.5 - Starter Sites carry the shop. A Starter Site made from a site with products now
 *         brings them along: products with their variants, prices, stock and pictures,
 *         categories (a Products element's category is matched by its slug on the new site),
 *         add-ons with their stock links and pictures, the shop settings with the template's
 *         own cart and checkout pages, and the delivery zones when the site has none. Shop
 *         and Payments are switched on; the shop's notification emails are left out. Undo
 *         removes the products and categories and puts the settings back. Registered through
 *         the Template Library's new fw_starter_site_parts filter (FW_Shop_Starter_Site).
 *
 * 1.0.4 - Product add-ons. Groups of extras a customer picks with a product, sold as ONE cart
 *         line: toppings for a bowl, flavours for a box of six. A group has its own rule
 *         (choose exactly N, at least, up to, or optional), can include its first picks in
 *         the price (the dearest picks are the free ones) and can let a choice be picked more
 *         than once. A choice has an extra price, a picture, a "Not today" switch and an
 *         optional stock link to another product's variant, so a box draws on the single buns
 *         and shows "Sold out" when one runs out. FW_Shop_Addons prices a line on the server
 *         from what was picked; the cart keeps one line per product and set of picks; orders
 *         keep a copy (new order_items.addons column, database version 3); holds and stock
 *         are added up per variant across items and their add-ons. The product page gets a
 *         picker (radios, tick boxes, or counters with a "4 of 6 chosen" count, a live total
 *         from the new POST /cart/price, and the button off until the rules are met; the
 *         fw-shop-addons-full event and an is-full class when a group fills). The cart,
 *         checkout, order page, emails and Shop > Orders list the picks under the name.
 *         /cart/add takes addons, /cart/set takes a line key. Edited in a new Add-ons tab,
 *         and carried by the Shop JSON Import / Export (stock links by product handle and SKU).
 *
 * 1.0.1 - Selling (Shop roadmap Phase 2). A cart kept per visitor that stores no prices and is
 *         priced again on every read (FW_Shop_Cart); a one-page checkout that prices
 *         everything once more on the server, sets the items aside and asks the shared
 *         Payments extension for the money (FW_Shop_Checkout), so every provider, the shared
 *         coupon list, the tax table and invoices work without any payment code here. Orders
 *         in their own tables with a copy of what was bought, a number, a status that only
 *         FW_Shop_Orders::move() changes and a history. Delivery zones by country and
 *         postcode with one price, by weight, free from an order value and collect in person
 *         (FW_Shop_Shipping). Emails to the buyer and the shop that follow the order's status
 *         (FW_Shop_Emails). Cart and Checkout elements, an order page for the buyer, a REST
 *         API (fw-shop/v1) that answers with the pages' own renderings, and Shop > Orders
 *         and Shop > Delivery in the admin. "Start selling online" in Shop > Settings makes
 *         the two pages and switches Payments on; the shop can go back to catalog mode.
 *
 * 1.0.0 - The catalogue (Shop roadmap Phase 1). Products as a post type (fw_product) with
 *         categories and tags: physical, digital and service, with a price, a sale price and
 *         sale dates, SKU, weight and size, a gallery, and a short and a long description.
 *         Options (Size, Colour) and one variant per combination, each with its own price,
 *         SKU, stock and picture; a product without options has one variant, so price and
 *         stock always live in one place (FW_Shop_Variants). Stock counted per variant, set
 *         aside while a customer pays, with backorders, a "running low" email and a history
 *         of every change and its reason (FW_Shop_Stock). Digital files kept where nobody
 *         can reach them by address, downloaded through a grant with a limit and an end date
 *         (FW_Shop_Files). Extra fields from Custom Fields shown as specifications
 *         (FW_Shop_Fields). One Import / Export screen: a spreadsheet of products and
 *         variants, and a full file with every setting. Catalog mode: prices shown, hidden
 *         or for members, and an enquiry button that keeps what is sent, emails the owner
 *         and adds the person to the CRM (FW_Shop_Catalog_Mode). A shop page, category
 *         pages, a product page and a Products element for the page builder. No cart, no
 *         checkout and no payment code yet.
 */

$manifest['version']    = '1.0.19';
$manifest['display']    = true;
$manifest['standalone'] = true;

$manifest['github_repo']   = 'https://github.com/UnysonPlus/UnysonPlus-Shop-Extension';
$manifest['github_branch'] = 'master';

// Author Info
$manifest['author']     = 'UnysonPlus';
$manifest['author_uri'] = 'https://www.lastimosa.com.ph/unysonplus';

// Meta
$manifest['license']      = 'GPL-2.0-or-later';
$manifest['text_domain']  = 'fw';
$manifest['requires_php'] = '7.4';
$manifest['requires_wp']  = '5.8';
