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

$manifest['version']    = '1.0.3';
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
