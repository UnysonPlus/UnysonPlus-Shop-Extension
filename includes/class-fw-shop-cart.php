<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * The cart.
 *
 * A cart is a row in fw_shop_carts: its lines and a coupon code. A line is stored under a key:
 * the variant id for a plain line ({ "12": 2 }), or "<variant>~<fingerprint>" for a line with
 * add-ons ({ "12~3fa9c1d0e2": { "v": 12, "q": 1, "a": { group: { choice: n } } } }), so two bowls
 * with different fillings are two lines. A guest's
 * cart is found again by a cookie; a logged-in customer's by their account, so it follows them
 * to another device. A guest who logs in keeps what was in their cart: the two are joined.
 *
 * The cart stores no price. Every time it is read, each line is priced again from the product
 * as it is NOW (and a line whose product was removed, or that asks for more than there is, is
 * corrected, with a notice). So a price can never be edited in the browser, and a sale that
 * ended is not honoured from an old cart.
 *
 *     FW_Shop_Cart::add( $variant_id, 2 );              // true or WP_Error with words for the customer
 *     $c = FW_Shop_Cart::contents();                    // { lines, count, subtotal, weight, needs_shipping, coupon, notices }
 *     $t = FW_Shop_Cart::totals( $c, array( 'address' => $address, 'shipping_method' => $id ) );
 *     // { subtotal, discount, coupon, shipping, shipping_label, methods, tax, tax_label, total, error? }
 *
 * Adding to the cart reserves nothing. Stock is set aside only while a customer is paying
 * (FW_Shop_Checkout, with FW_Shop_Stock::hold()).
 */
class FW_Shop_Cart {

	/** @var string The key of the line written last (add, set), for the API's answer. */
	public static $last_line = '';

	const COOKIE = 'fw_shop_cart';
	const DAYS   = 30;
	const CRON   = 'fw_shop_cart_cleanup';

	/** @var string|null The token in use this request. */
	private static $token = null;

	/** @var array|null The row in use this request: { id, token, user_id, items, coupon }. */
	private static $row = null;

	public static function init() {
		add_action( 'wp_login', array( __CLASS__, '_login' ), 10, 2 );
		add_action( self::CRON, array( __CLASS__, 'cleanup' ) );
		add_action( 'init', array( __CLASS__, '_schedule' ) );
	}

	/** @internal */
	public static function _schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 1200, 'daily', self::CRON );
		}
	}

	/** Remove carts nobody has touched for a month. */
	public static function cleanup() {
		global $wpdb;
		$t = FW_Shop_Installer::table( 'carts' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE updated_at < %s", gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - self::DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DateTime.CurrentTimeTimestamp
	}

	/* ------------------------------------------------------------------ Whose cart */

	/**
	 * Use this cart for the rest of the request (the command line, tests, a server-side order).
	 *
	 * @param string $token
	 */
	public static function use_token( $token ) {
		self::$token = substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $token ) ), 0, 64 );
		self::$row   = null;
	}

	/** @return string The visitor's cart token ('' when they have none yet). */
	private static function token() {
		if ( null === self::$token ) {
			$c           = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
			self::$token = substr( preg_replace( '/[^a-z0-9]/', '', strtolower( $c ) ), 0, 64 );
		}
		return self::$token;
	}

	private static function find( $where, $value ) {
		global $wpdb;
		$t   = FW_Shop_Installer::table( 'carts' );
		$col = 'user_id' === $where ? 'user_id = %d' : 'token = %s';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$col} ORDER BY id DESC LIMIT 1", $value ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $row ) {
			return null;
		}
		$items        = json_decode( (string) $row['items'], true );
		// The stored form; clean_items() reads it.
		$row['items'] = self::clean_items( is_array( $items ) ? $items : array() );
		$row['id']    = (int) $row['id'];
		return $row;
	}

	/**
	 * The stored lines, read: line key => { v: variant id, q: qty, a: picks }.
	 */
	private static function clean_items( array $items ) {
		$out = array();
		foreach ( $items as $key => $val ) {
			if ( is_array( $val ) ) {
				$vid   = (int) ( $val['v'] ?? 0 );
				$qty   = (int) ( $val['q'] ?? 0 );
				$picks = class_exists( 'FW_Shop_Addons' ) ? FW_Shop_Addons::picks( $val['a'] ?? array() ) : array();
			} else {
				$vid   = (int) $key;
				$qty   = (int) $val;
				$picks = array();
			}
			if ( $vid > 0 && $qty > 0 ) {
				$out[ self::line_key( $vid, $picks ) ] = array( 'v' => $vid, 'q' => min( 9999, $qty ), 'a' => $picks );
			}
		}
		return $out;
	}

	/** @return string The key of a line: the variant id, with the picks' fingerprint when it has add-ons. */
	public static function line_key( $variant_id, array $picks = array() ) {
		$f = $picks ? FW_Shop_Addons::fingerprint( $picks ) : '';
		return (string) (int) $variant_id . ( '' !== $f ? '~' . $f : '' );
	}

	/** The lines as they are stored (a plain line stays { "12": 2 }, as before add-ons). */
	private static function stored( array $items ) {
		$out = array();
		foreach ( $items as $key => $l ) {
			$out[ $key ] = $l['a'] ? array( 'v' => $l['v'], 'q' => $l['q'], 'a' => $l['a'] ) : $l['q'];
		}
		return (object) $out;
	}

	/**
	 * The current cart's row, or null when the visitor has none.
	 *
	 * @return array|null
	 */
	private static function row() {
		if ( null !== self::$row ) {
			return self::$row ? self::$row : null;
		}
		$user = get_current_user_id();
		$row  = $user ? self::find( 'user_id', $user ) : null;
		if ( ! $row && '' !== self::token() ) {
			$row = self::find( 'token', self::token() );
			// Somebody else's account cart must never be reached through a cookie.
			if ( $row && (int) $row['user_id'] && (int) $row['user_id'] !== $user ) {
				$row = null;
			}
		}
		self::$row = $row ? $row : array();
		return $row;
	}

	/** @return int The id of the current cart's row (0 = none): an order remembers it, to empty it once paid. */
	public static function row_id() {
		$row = self::row();
		return $row ? (int) $row['id'] : 0;
	}

	/** Forget the cart read this request (it was changed behind this class's back). */
	public static function forget() {
		self::$row = null;
	}

	/** Save the cart (making it, and its cookie, the first time). */
	private static function store( array $items, $coupon = null ) {
		global $wpdb;
		$t     = FW_Shop_Installer::table( 'carts' );
		$row   = self::row();
		$data  = array( 'items' => wp_json_encode( self::stored( $items ) ), 'updated_at' => current_time( 'mysql' ) );
		if ( null !== $coupon ) {
			$data['coupon'] = substr( (string) $coupon, 0, 60 );
		}
		if ( $row ) {
			if ( get_current_user_id() && ! (int) $row['user_id'] ) {
				$data['user_id'] = get_current_user_id();
			}
			$wpdb->update( $t, $data, array( 'id' => $row['id'] ) );
		} else {
			$token = '' !== self::token() ? self::token() : strtolower( wp_generate_password( 40, false ) );
			$wpdb->insert( $t, $data + array( 'token' => $token, 'user_id' => get_current_user_id(), 'coupon' => (string) ( $data['coupon'] ?? '' ) ) );
			self::$token = $token;
			if ( ! headers_sent() && 'cli' !== PHP_SAPI ) {
				setcookie( self::COOKIE, $token, array( 'expires' => time() + self::DAYS * DAY_IN_SECONDS, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'domain' => COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
			}
		}
		self::$row = null;
	}

	/**
	 * @internal A guest logs in: what was in their cart joins their account's cart.
	 */
	public static function _login( $login, $user ) {
		global $wpdb;
		if ( '' === self::token() || ! $user ) {
			return;
		}
		$guest = self::find( 'token', self::token() );
		if ( ! $guest || (int) $guest['user_id'] === (int) $user->ID ) {
			return;
		}
		if ( (int) $guest['user_id'] ) {
			return; // another account's cart
		}
		$t    = FW_Shop_Installer::table( 'carts' );
		$mine = self::find( 'user_id', (int) $user->ID );
		if ( ! $mine ) {
			$wpdb->update( $t, array( 'user_id' => (int) $user->ID ), array( 'id' => $guest['id'] ) );
		} else {
			$items = $mine['items'];
			foreach ( $guest['items'] as $key => $l ) {
				$items[ $key ] = isset( $items[ $key ] ) ? array_merge( $l, array( 'q' => max( $items[ $key ]['q'], $l['q'] ) ) ) : $l;
			}
			$wpdb->update( $t, array( 'items' => wp_json_encode( self::stored( $items ) ), 'coupon' => '' !== $mine['coupon'] ? $mine['coupon'] : $guest['coupon'], 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $mine['id'] ) );
			$wpdb->delete( $t, array( 'id' => $guest['id'] ) );
		}
		self::$row = null;
	}

	/* ------------------------------------------------------------------ Changing it */

	/** @return array line key => { v: variant id, q: qty, a: picks } */
	public static function items() {
		$row = self::row();
		return $row ? $row['items'] : array();
	}

	/**
	 * Put something in the cart (on top of what is there).
	 *
	 * @param int   $variant_id
	 * @param int   $qty
	 * @param mixed $addons The add-ons picked: { group: { choice: n } } (FW_Shop_Addons::picks()).
	 *
	 * @return true|WP_Error
	 */
	public static function add( $variant_id, $qty = 1, $addons = array() ) {
		$picks = FW_Shop_Addons::picks( $addons );
		$key   = self::line_key( $variant_id, $picks );
		$items = self::items();
		return self::put( (int) $variant_id, $picks, (int) ( $items[ $key ]['q'] ?? 0 ) + max( 1, (int) $qty ) );
	}

	/**
	 * Set how many of a line are in the cart. 0 takes it out.
	 *
	 * @param int|string $line The line's key ("12", "12~3fa9c1d0e2"), or a variant id for its plain line.
	 * @param int        $qty
	 *
	 * @return true|WP_Error
	 */
	public static function set( $line, $qty ) {
		$line  = preg_replace( '/[^0-9a-z~]/', '', strtolower( (string) $line ) );
		$items = self::items();
		$qty   = max( 0, (int) $qty );
		if ( 0 === $qty ) {
			unset( $items[ $line ] );
			self::store( $items );
			return true;
		}
		if ( isset( $items[ $line ] ) ) {
			return self::put( $items[ $line ]['v'], $items[ $line ]['a'], $qty );
		}
		return self::put( (int) $line, array(), $qty );
	}

	/** Check a line and write it. @return true|WP_Error */
	private static function put( $variant_id, array $picks, $qty ) {
		$v = FW_Shop_Variants::get( $variant_id );
		$p = $v ? FW_Shop_Products::get( $v['product_id'] ) : null;
		if ( ! $v || ! $p || 'publish' !== $p['status'] || ! $v['enabled'] ) {
			return new WP_Error( 'fw_shop_cart', __( 'Sorry, that is not available any more.', 'fw' ) );
		}
		// A product with groups of add-ons is checked even when none were picked: a group may be required.
		if ( $picks || $p['addons'] ) {
			$priced = FW_Shop_Addons::price( $p, $picks, $qty );
			if ( is_wp_error( $priced ) ) {
				return $priced;
			}
			$picks = $priced['picks'];
		}
		$ok = FW_Shop_Stock::can_buy( $v, $qty );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$items           = self::items();
		self::$last_line = self::line_key( $variant_id, $picks );
		$items[ self::$last_line ] = array( 'v' => (int) $variant_id, 'q' => (int) $qty, 'a' => $picks );
		self::store( $items );
		return true;
	}

	/**
	 * What one line would cost, without putting it in the cart (the product page's total, the REST API).
	 *
	 * @return array|WP_Error { price (one, with its add-ons), total, addons: { text, picks } }
	 */
	public static function quote( $variant_id, $addons = array(), $qty = 1, $partial = false ) {
		$v = FW_Shop_Variants::get( $variant_id );
		$p = $v ? FW_Shop_Products::get( $v['product_id'] ) : null;
		if ( ! $v || ! $p || 'publish' !== $p['status'] || ! $v['enabled'] ) {
			return new WP_Error( 'fw_shop_cart', __( 'Sorry, that is not available any more.', 'fw' ) );
		}
		foreach ( $p['variants'] as $pv ) {
			if ( $pv['id'] === $v['id'] ) {
				$v = $pv;
			}
		}
		$qty    = max( 1, (int) $qty );
		$priced = FW_Shop_Addons::price( $p, $addons, $qty, $partial );
		if ( is_wp_error( $priced ) ) {
			return $priced;
		}
		$one = FW_Shop_Settings::round( (float) $v['current'] + $priced['extra'] );
		return array( 'price' => $one, 'total' => FW_Shop_Settings::round( $one * $qty ), 'addons' => FW_Shop_Addons::snapshot( $priced ) );
	}

	/** Empty the cart (after an order is placed). */
	public static function clear() {
		if ( self::row() ) {
			self::store( array(), '' );
		}
	}

	/**
	 * Apply a coupon code ('' removes it).
	 *
	 * @return true|WP_Error
	 */
	public static function set_coupon( $code ) {
		$code = trim( (string) $code );
		if ( '' === $code ) {
			self::store( self::items(), '' );
			return true;
		}
		if ( ! class_exists( 'FW_Payments_Coupons' ) ) {
			return new WP_Error( 'fw_shop_cart', __( 'That code is not valid.', 'fw' ) );
		}
		$c = FW_Payments_Coupons::check( $code, self::coupon_context( self::contents( false ) ) );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		self::store( self::items(), $c['code'] );
		return true;
	}

	/* ------------------------------------------------------------------ Reading it */

	/**
	 * The cart, priced now.
	 *
	 * @param bool $fix Write corrections back (a removed product, a quantity above what is left).
	 *
	 * @return array { lines: [ { key, variant_id, product_id, name, variant, sku, type, qty, max, price
	 *               (with its add-ons), total, addons { text, picks }, weight, url, image, terms[] } ], count, subtotal, weight,
	 *               needs_shipping, coupon, notices[] }
	 */
	public static function contents( $fix = true ) {
		$row     = self::row();
		$items   = $row ? $row['items'] : array();
		$lines   = array();
		$notices = array();
		$kept    = array();
		foreach ( $items as $key => $item ) {
			$vid = $item['v'];
			$qty = $item['q'];
			$v   = FW_Shop_Variants::get( $vid );
			$p = $v ? FW_Shop_Products::get( $v['product_id'] ) : null;
			if ( ! $v || ! $p || 'publish' !== $p['status'] || ! $v['enabled'] ) {
				$notices[] = __( 'Something in your cart is no longer available and was taken out.', 'fw' );
				continue;
			}
			// The variant as the product reads it: today's price and what is left.
			foreach ( $p['variants'] as $pv ) {
				if ( $pv['id'] === $v['id'] ) {
					$v = $pv;
				}
			}
			$max = null === $v['available'] || 'no' !== $p['backorders'] ? null : (int) $v['available'];
			if ( null !== $max && $qty > $max ) {
				if ( $max <= 0 ) {
					$notices[] = sprintf( __( '%s is out of stock and was taken out of your cart.', 'fw' ), $p['title'] );
					continue;
				}
				$notices[] = sprintf( _n( 'Only %1$d of %2$s is left: your cart was changed.', 'Only %1$d of %2$s are left: your cart was changed.', $max, 'fw' ), $max, $p['title'] );
				$qty       = $max;
			}
			// Add-ons: priced again now; a choice that sold out or was taken away takes the line out.
			$addons = array();
			$extra  = 0.0;
			if ( $item['a'] || $p['addons'] ) {
				$priced = FW_Shop_Addons::price( $p, $item['a'], $qty );
				if ( is_wp_error( $priced ) ) {
					$notices[] = sprintf( __( '%1$s was taken out of your cart: %2$s', 'fw' ), $p['title'], $priced->get_error_message() );
					continue;
				}
				$addons = FW_Shop_Addons::snapshot( $priced );
				$extra  = $priced['extra'];
			}
			$kept[ $key ] = array_merge( $item, array( 'q' => $qty ) );
			$price        = FW_Shop_Settings::round( (float) $v['current'] + $extra );
			$image        = $v['image_id'] ? $v['image_id'] : $p['image_id'];
			$thumb        = $image ? wp_get_attachment_image_src( $image, 'thumbnail' ) : null;
			$lines[]      = array(
				'key'        => (string) $key,
				'variant_id' => $v['id'],
				'product_id' => $p['id'],
				'name'       => class_exists( 'FW_Shop_Seats' ) && FW_Shop_Seats::is_seated( $p['id'] ) ? FW_Shop_Seats::names( $p['id'] )['name'] : $p['title'],
				'variant'    => $v['label'],
				'sku'        => $v['sku'],
				'type'       => $p['type'],
				'qty'        => $qty,
				'max'        => $max,
				'price'      => $price,
				'total'      => FW_Shop_Settings::round( $price * $qty ),
				'addons'     => $addons,
				'weight'     => (float) ( null !== $v['weight'] ? $v['weight'] : ( '' !== $p['weight'] ? $p['weight'] : 0 ) ) * $qty,
				'url'        => $p['url'],
				'image'      => $thumb ? $thumb[0] : '',
				'terms'      => array_map( 'intval', wp_list_pluck( $p['categories'], 'term_id' ) ),
			);
		}
		if ( $fix && $row && $kept !== $items ) {
			self::store( $kept );
		}
		$out = array(
			'lines'          => $lines,
			'count'          => (int) array_sum( wp_list_pluck( $lines, 'qty' ) ),
			'subtotal'       => FW_Shop_Settings::round( array_sum( wp_list_pluck( $lines, 'total' ) ) ),
			'weight'         => (float) array_sum( wp_list_pluck( $lines, 'weight' ) ),
			'needs_shipping' => (bool) array_filter( $lines, function ( $l ) {
				return 'physical' === $l['type'];
			} ),
			'coupon'         => $row ? (string) $row['coupon'] : '',
			'notices'        => array_values( array_unique( $notices ) ),
		);
		/**
		 * Filters the cart as it is read.
		 *
		 * @param array $out
		 */
		return (array) apply_filters( 'unysonplus_shop_cart', $out );
	}

	/** What a coupon is checked against. */
	private static function coupon_context( array $contents ) {
		$user  = wp_get_current_user();
		$items = array();
		foreach ( $contents['lines'] as $l ) {
			$items[] = array( 'type' => 'product', 'id' => $l['product_id'], 'terms' => $l['terms'], 'amount' => $l['total'] );
		}
		return array(
			'source'   => 'shop',
			'currency' => FW_Shop_Settings::currency(),
			'amount'   => $contents['subtotal'],
			'items'    => $items,
			'customer' => $user->ID ? array( 'user_id' => (int) $user->ID, 'email' => (string) $user->user_email ) : array(),
		);
	}

	/**
	 * The sums of a cart: discount, delivery, tax, total.
	 *
	 * @param array $contents contents()
	 * @param array $ctx      address { country, postcode… }?, shipping_method (id)?, email?
	 *
	 * @return array { subtotal, discount, coupon, coupon_label, coupon_error, methods [ { id, label, cost } ],
	 *               shipping, shipping_method, shipping_label, shipping_error, tax, tax_label,
	 *               tax_included, total, currency, coupon_items }
	 */
	public static function totals( array $contents, array $ctx = array() ) {
		$currency = FW_Shop_Settings::currency();
		$out      = array(
			'subtotal'        => $contents['subtotal'],
			'discount'        => 0.0,
			'coupon'          => '',
			'coupon_label'    => '',
			'coupon_error'    => '',
			'methods'         => array(),
			'shipping'        => 0.0,
			'shipping_method' => '',
			'shipping_label'  => '',
			'shipping_error'  => '',
			'tax'             => 0.0,
			'tax_label'       => '',
			'tax_included'    => false,
			'total'           => 0.0,
			'currency'        => $currency,
			'coupon_items'    => array(),
		);

		/* The coupon: checked again every time, against what is in the cart now. */
		if ( '' !== $contents['coupon'] && class_exists( 'FW_Payments_Coupons' ) ) {
			$cctx = self::coupon_context( $contents );
			if ( ! empty( $ctx['email'] ) && empty( $cctx['customer'] ) ) {
				$cctx['customer'] = array( 'email' => sanitize_email( (string) $ctx['email'] ) );
			}
			$c = FW_Payments_Coupons::check( $contents['coupon'], $cctx );
			if ( is_wp_error( $c ) ) {
				$out['coupon_error'] = $c->get_error_message();
			} else {
				$out['coupon']       = $c['code'];
				$out['coupon_label'] = FW_Payments_Coupons::label( $c );
				$out['discount']     = FW_Payments_Coupons::discount( $c, $cctx );
				$out['coupon_items'] = $cctx['items'];
			}
		}

		/* Delivery */
		$address = (array) ( $ctx['address'] ?? array() );
		if ( $contents['needs_shipping'] && ! empty( $address['country'] ) ) {
			$methods = FW_Shop_Shipping::methods_for( $address, $contents );
			if ( is_wp_error( $methods ) ) {
				$out['shipping_error'] = $methods->get_error_message();
			} else {
				$out['methods'] = $methods;
				$chosen         = null;
				foreach ( $methods as $m ) {
					if ( (string) ( $ctx['shipping_method'] ?? '' ) === (string) $m['id'] ) {
						$chosen = $m;
					}
				}
				$chosen = $chosen ? $chosen : ( $methods[0] ?? null ); // the cheapest, until one is picked
				if ( $chosen ) {
					$out['shipping']        = (float) $chosen['cost'];
					$out['shipping_method'] = (string) $chosen['id'];
					$out['shipping_label']  = (string) $chosen['label'];
				}
			}
		}

		/* Tax, from the shared Payments table of rates. */
		$base = max( 0, $out['subtotal'] - $out['discount'] ) + $out['shipping'];
		if ( class_exists( 'FW_Payments_Tax' ) && FW_Payments_Tax::is_on() ) {
			$t                   = FW_Payments_Tax::calculate( $base, (string) ( $address['country'] ?? '' ), $currency );
			$out['tax']          = (float) $t['tax'];
			$out['tax_label']    = $t['tax'] > 0 ? trim( $t['label'] . ' ' . rtrim( rtrim( number_format( (float) $t['rate'], 2, '.', '' ), '0' ), '.' ) . '%' ) : '';
			$out['tax_included'] = (bool) $t['inclusive'];
			$out['total']        = (float) $t['gross'];
		} else {
			$out['total'] = FW_Shop_Settings::round( $base );
		}
		/**
		 * Filters a cart's totals (add a fee: change `total` with it).
		 *
		 * @param array $out
		 * @param array $contents
		 * @param array $ctx
		 */
		return (array) apply_filters( 'unysonplus_shop_totals', $out, $contents, $ctx );
	}

	/* ------------------------------------------------------------------ Where the pages are */

	/** @return string The cart page's address. */
	public static function url() {
		$page = (int) FW_Shop_Settings::get( 'cart_page' );
		return $page && get_post( $page ) ? (string) get_permalink( $page ) : home_url( '/' );
	}

	/** @return string The checkout page's address. */
	public static function checkout_url() {
		$page = (int) FW_Shop_Settings::get( 'checkout_page' );
		return $page && get_post( $page ) ? (string) get_permalink( $page ) : home_url( '/' );
	}
}
