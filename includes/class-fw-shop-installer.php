<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * The only DDL.
 *
 *   fw_shop_variants   one row per thing that can be bought. A product without options has
 *                      exactly ONE row (its attrs are empty), so price, SKU and stock always
 *                      live in the same place and every stock change names a variant.
 *   fw_shop_stock_log  append-only history of every stock change and why it happened
 *   fw_shop_holds      stock set aside while a customer pays; an expired hold counts for nothing
 *   fw_shop_enquiries  what visitors asked about a product (catalog mode)
 *   fw_shop_downloads  the right to download a digital product's files, with its limits
 *   fw_shop_carts      what a visitor has put in their cart (found again by a cookie, or by their account)
 *   fw_shop_orders     one row per order, with its totals as they were when it was placed
 *   fw_shop_order_items   what was bought: a copy of the name, variant, add-ons and price at that moment
 *   fw_shop_order_events  append-only history of what happened to each order
 *
 * dbDelta formatting: two spaces after PRIMARY KEY, KEY not INDEX, one field per line.
 * No ENUM columns, NULL = not set, no foreign keys. Tables are never dropped on deactivation.
 */
class FW_Shop_Installer {

	const DB_VERSION        = '3';
	const DB_VERSION_OPTION = 'fw_ext_shop_db_version';

	/**
	 * @param string $name variants | stock_log | holds | enquiries | downloads | carts | orders | order_items | order_events
	 *
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'fw_shop_' . $name;
	}

	public static function maybe_install() {
		if ( get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate = $wpdb->get_charset_collate();

		$t = self::table( 'variants' );
		dbDelta( "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			attrs longtext NULL,
			attrs_key varchar(190) NOT NULL DEFAULT '',
			sku varchar(100) NOT NULL DEFAULT '',
			price decimal(18,4) NOT NULL DEFAULT 0,
			sale_price decimal(18,4) NULL,
			stock int(11) NOT NULL DEFAULT 0,
			image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			weight decimal(12,4) NULL,
			enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
			sort int(10) unsigned NOT NULL DEFAULT 0,
			low_notified tinyint(1) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY product_id (product_id,sort),
			KEY attrs_key (product_id,attrs_key),
			KEY sku (sku)
		) {$collate};" );

		$t = self::table( 'stock_log' );
		dbDelta( "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			variant_id bigint(20) unsigned NOT NULL DEFAULT 0,
			change_qty int(11) NOT NULL DEFAULT 0,
			stock_after int(11) NOT NULL DEFAULT 0,
			reason varchar(30) NOT NULL DEFAULT '',
			note varchar(255) NOT NULL DEFAULT '',
			ref varchar(60) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY variant_id (variant_id),
			KEY product_id (product_id),
			KEY created_at (created_at)
		) {$collate};" );

		$t = self::table( 'holds' );
		dbDelta( "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			variant_id bigint(20) unsigned NOT NULL DEFAULT 0,
			qty int(10) unsigned NOT NULL DEFAULT 0,
			token varchar(64) NOT NULL DEFAULT '',
			expires_at datetime NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY variant_id (variant_id,expires_at),
			KEY token (token)
		) {$collate};" );

		$t = self::table( 'enquiries' );
		dbDelta( "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			variant_id bigint(20) unsigned NOT NULL DEFAULT 0,
			item varchar(255) NOT NULL DEFAULT '',
			qty int(10) unsigned NOT NULL DEFAULT 1,
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(60) NOT NULL DEFAULT '',
			message text NULL,
			status varchar(20) NOT NULL DEFAULT 'new',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			crm_contact bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY product_id (product_id),
			KEY email (email)
		) {$collate};" );

		$t = self::table( 'downloads' );
		dbDelta( "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			token varchar(64) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ref varchar(60) NOT NULL DEFAULT '',
			max_downloads int(10) unsigned NOT NULL DEFAULT 0,
			used int(10) unsigned NOT NULL DEFAULT 0,
			expires_at datetime NULL,
			revoked tinyint(1) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY product_id (product_id),
			KEY email (email),
			KEY user_id (user_id)
		) {$collate};" );

		$t = self::table( 'carts' );
		dbDelta( "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token varchar(64) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			items longtext NULL,
			coupon varchar(60) NOT NULL DEFAULT '',
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY user_id (user_id),
			KEY updated_at (updated_at)
		) {$collate};" );

		$t = self::table( 'orders' );
		dbDelta( "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			number varchar(40) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'pending',
			order_key varchar(64) NOT NULL DEFAULT '',
			currency char(3) NOT NULL DEFAULT '',
			subtotal decimal(18,4) NOT NULL DEFAULT 0,
			discount decimal(18,4) NOT NULL DEFAULT 0,
			shipping decimal(18,4) NOT NULL DEFAULT 0,
			tax decimal(18,4) NOT NULL DEFAULT 0,
			total decimal(18,4) NOT NULL DEFAULT 0,
			refunded decimal(18,4) NOT NULL DEFAULT 0,
			coupon varchar(60) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			email varchar(190) NOT NULL DEFAULT '',
			name varchar(190) NOT NULL DEFAULT '',
			phone varchar(60) NOT NULL DEFAULT '',
			address longtext NULL,
			shipping_method varchar(60) NOT NULL DEFAULT '',
			shipping_label varchar(190) NOT NULL DEFAULT '',
			tracking varchar(190) NOT NULL DEFAULT '',
			charge_id bigint(20) unsigned NOT NULL DEFAULT 0,
			gateway varchar(40) NOT NULL DEFAULT '',
			method varchar(40) NOT NULL DEFAULT '',
			stock_taken tinyint(1) unsigned NOT NULL DEFAULT 0,
			note text NULL,
			meta longtext NULL,
			created_at datetime NOT NULL,
			updated_at datetime NULL,
			paid_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY number (number),
			KEY status (status),
			KEY user_id (user_id),
			KEY email (email),
			KEY created_at (created_at)
		) {$collate};" );

		$t = self::table( 'order_items' );
		dbDelta( "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			variant_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(255) NOT NULL DEFAULT '',
			variant varchar(255) NOT NULL DEFAULT '',
			sku varchar(100) NOT NULL DEFAULT '',
			type varchar(20) NOT NULL DEFAULT 'physical',
			qty int(10) unsigned NOT NULL DEFAULT 1,
			price decimal(18,4) NOT NULL DEFAULT 0,
			total decimal(18,4) NOT NULL DEFAULT 0,
			weight decimal(12,4) NOT NULL DEFAULT 0,
			addons longtext NULL,
			download_token varchar(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY order_id (order_id),
			KEY product_id (product_id)
		) {$collate};" );

		$t = self::table( 'order_events' );
		dbDelta( "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event varchar(40) NOT NULL DEFAULT '',
			note varchar(255) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY order_id (order_id)
		) {$collate};" );

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}
}
