<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Shop: a store built into Unyson+.
 *
 * Phase 1 is the catalogue: products, options and variants, stock, digital files, extra fields,
 * Import / Export and catalog mode. Layering (see AGENTS.md):
 *
 *   Installer   the only DDL                              (FW_Shop_Installer)
 *   Settings    the one option, and how money is written   (FW_Shop_Settings)
 *   Products    the post type and one product as a whole   (FW_Shop_Products)
 *   Variants    what can be bought: price, SKU, picture    (FW_Shop_Variants)
 *   Stock       the only place a stock number changes      (FW_Shop_Stock)
 *   Files       protected downloads and who may have them  (FW_Shop_Files)
 *   Fields      extra fields from Custom Fields            (FW_Shop_Fields)
 *   Catalog     prices and the button while nothing is sold (FW_Shop_Catalog_Mode)
 *   Render / Admin / Import-Export   presentation and transport over the same classes
 *
 * Phase 2 is selling:
 *
 *   Orders      orders in their own tables; the only place an order's status changes (FW_Shop_Orders)
 *   Shipping    delivery zones and what delivery costs    (FW_Shop_Shipping)
 *   Cart        what a visitor wants; it stores no prices  (FW_Shop_Cart)
 *   Checkout    cart to order to payment, and what follows a payment (FW_Shop_Checkout)
 *   Emails      what the buyer and the shop are told       (FW_Shop_Emails)
 *   Documents   packing slips, and the order's invoice from Payments (FW_Shop_Documents)
 *   Pages / Rest   the cart, checkout and order pages, and their API
 *
 * No payment code is here. The checkout asks the shared Payments extension, which the shop
 * switches on with fw_ext_ensure_active( 'payments' ) when selling starts.
 */
class FW_Extension_Shop extends FW_Extension {

	/**
	 * @internal
	 */
	public function _init() {
		$dir = dirname( __FILE__ ) . '/includes/';

		require_once $dir . 'class-fw-shop-installer.php';
		require_once $dir . 'class-fw-shop-settings.php';
		require_once $dir . 'class-fw-shop-variants.php';
		require_once $dir . 'class-fw-shop-stock.php';
		require_once $dir . 'class-fw-shop-products.php';
		require_once $dir . 'class-fw-shop-addons.php';
		require_once $dir . 'class-fw-shop-seats.php';
		require_once $dir . 'class-fw-shop-files.php';
		require_once $dir . 'class-fw-shop-fields.php';
		require_once $dir . 'class-fw-shop-catalog-mode.php';
		require_once $dir . 'class-fw-shop-orders.php';
		require_once $dir . 'class-fw-shop-shipping.php';
		require_once $dir . 'class-fw-shop-cart.php';
		require_once $dir . 'class-fw-shop-checkout.php';
		require_once $dir . 'class-fw-shop-refunds.php';
		require_once $dir . 'class-fw-shop-documents.php';
		require_once $dir . 'class-fw-shop-emails.php';
		require_once $dir . 'class-fw-shop-render.php';
		require_once $dir . 'class-fw-shop-pages.php';
		require_once $dir . 'class-fw-shop-rest.php';
		require_once $dir . 'class-fw-shop-import-export.php';
		require_once $dir . 'class-fw-shop-starter-site.php';
		require_once $dir . 'class-fw-shop-header-cart.php';

		FW_Shop_Installer::maybe_install();
		FW_Shop_Products::init();
		FW_Shop_Stock::init();
		FW_Shop_Files::init();
		FW_Shop_Catalog_Mode::init();
		FW_Shop_Cart::init();
		FW_Shop_Checkout::init();
		FW_Shop_Emails::init();
		FW_Shop_Render::init();
		FW_Shop_Pages::init();
		FW_Shop_Rest::init();
		FW_Shop_Seats::init();
		FW_Shop_Starter_Site::init();
		FW_Shop_Header_Cart::init();
		FW_Shop_Documents::init();

		if ( is_admin() ) {
			require_once $dir . 'admin/class-fw-shop-admin.php';
			require_once $dir . 'admin/class-fw-shop-admin-product.php';
			require_once $dir . 'admin/class-fw-shop-admin-orders.php';
			FW_Shop_Admin::init();
			FW_Shop_Admin_Orders::init();
			FW_Shop_Admin_Product::init();
			FW_Shop_Import_Export::init();
		}
	}
}
