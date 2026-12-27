<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * The cart and checkout over REST (namespace fw-shop/v1). Presentation only: every route calls
 * FW_Shop_Cart / FW_Shop_Checkout and answers with the pages' own renderings.
 *
 *     GET  /cart                  { count, html }
 *     POST /cart/add              variant, qty, addons       { ok, message, count, cart_url, price, total, addons }
 *     POST /cart/price            variant, qty, addons       { ok, price, total, price_html, total_html, addons } or { ok: false, message }
 *     POST /cart/set              line (or variant), qty (0 removes)   { ok, message, count, html }
 *     POST /cart/coupon           code ('' removes)          { ok, message, count, html }
 *     POST /checkout/quote        address, shipping_method, payment, email   { choices, summary }
 *     POST /checkout              the checkout form          { ok, redirect } or { ok: false, message, field }
 *
 * `addons` is what was picked: { group key: { choice key: how many } } (see FW_Shop_Addons::picks()).
 * Prices always come from the server.
 *
 * A browser that is logged in must send X-WP-Nonce, or WordPress treats the request as a guest's.
 * Pages may be cached, so the script asks for a fresh one first: admin-ajax.php?action=fw_shop_nonce.
 */
class FW_Shop_Rest {

	const NS = 'fw-shop/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, '_routes' ) );
		add_action( 'wp_ajax_fw_shop_nonce', array( __CLASS__, '_nonce' ) );
		add_action( 'wp_ajax_nopriv_fw_shop_nonce', array( __CLASS__, '_nonce' ) );
	}

	/** @internal */
	public static function _nonce() {
		nocache_headers();
		wp_send_json( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
	}

	/** @internal */
	public static function _routes() {
		$routes = array(
			'/cart'           => array( 'GET', '_cart' ),
			'/cart/add'       => array( 'POST', '_add' ),
			'/cart/set'       => array( 'POST', '_set' ),
			'/cart/price'     => array( 'POST', '_price' ),
			'/cart/coupon'    => array( 'POST', '_coupon' ),
			'/checkout/quote' => array( 'POST', '_quote' ),
			'/checkout'       => array( 'POST', '_place' ),
		);
		foreach ( $routes as $path => $r ) {
			register_rest_route( self::NS, $path, array(
				'methods'             => $r[0],
				'permission_callback' => array( __CLASS__, '_open' ),
				'callback'            => array( __CLASS__, $r[1] ),
			) );
		}
	}

	/** @internal Anyone may shop, while the shop sells. */
	public static function _open() {
		if ( ! FW_Shop_Settings::selling() ) {
			return new WP_Error( 'fw_shop_closed', __( 'This shop is not taking orders at the moment.', 'fw' ), array( 'status' => 403 ) );
		}
		return true;
	}

	private static function answer( array $data, $status = 200 ) {
		$r = new WP_REST_Response( $data, $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	private static function count() {
		return (int) FW_Shop_Cart::contents( false )['count'];
	}

	/** A brake on a script hammering the checkout: 20 tries per address per 10 minutes. */
	private static function too_many( $what, $limit ) {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'x';
		$key = 'fw_shop_' . $what . '_' . md5( wp_salt( 'nonce' ) . $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= $limit && ! current_user_can( 'edit_posts' ) ) {
			return true;
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		return false;
	}

	/** @internal */
	public static function _cart( $r = null ) {
		// ?mini=1: the header Cart element's panel instead of the cart page.
		if ( $r instanceof WP_REST_Request && $r->get_param( 'mini' ) ) {
			return self::answer( array( 'count' => self::count(), 'mini' => FW_Shop_Pages::mini_cart_inner() ) );
		}
		return self::answer( array( 'count' => self::count(), 'html' => FW_Shop_Pages::cart_inner() ) );
	}

	/** @internal */
	public static function _add( WP_REST_Request $r ) {
		$variant = (int) $r->get_param( 'variant' );
		if ( ! $variant ) {
			return self::answer( array( 'ok' => false, 'message' => __( 'Please choose the options first.', 'fw' ), 'count' => self::count() ), 400 );
		}
		$qty    = max( 1, (int) $r->get_param( 'qty' ) );
		$addons = FW_Shop_Addons::picks( $r->get_param( 'addons' ) );
		$ok     = FW_Shop_Cart::add( $variant, $qty, $addons );
		if ( is_wp_error( $ok ) ) {
			return self::answer( array( 'ok' => false, 'message' => $ok->get_error_message(), 'count' => self::count() ), 400 );
		}
		$q = FW_Shop_Cart::quote( $variant, $addons, $qty );
		$line = FW_Shop_Cart::$last_line; // the key the line was stored under
		return self::answer( array_merge(
			array( 'ok' => true, 'message' => __( 'Added to your cart.', 'fw' ), 'count' => self::count(), 'line' => $line, 'cart_url' => FW_Shop_Cart::url(), 'cart_label' => __( 'View cart', 'fw' ) ),
			is_wp_error( $q ) ? array() : $q
		) );
	}

	/** @internal The price of one line with its add-ons, for the product page's live total. Adds nothing. */
	public static function _price( WP_REST_Request $r ) {
		// partial: picks not finished yet (the Product form's live receipt); what is picked is priced.
		$partial = (bool) $r->get_param( 'partial' );
		$q       = FW_Shop_Cart::quote( (int) $r->get_param( 'variant' ), FW_Shop_Addons::picks( $r->get_param( 'addons' ) ), max( 1, (int) $r->get_param( 'qty' ) ), $partial );
		if ( is_wp_error( $q ) ) {
			return self::answer( array( 'ok' => false, 'message' => $q->get_error_message() ) );
		}
		$out = array( 'ok' => true, 'price_html' => FW_Shop_Settings::money( $q['price'] ), 'total_html' => FW_Shop_Settings::money( $q['total'] ) );
		if ( $partial ) {
			$out['receipt'] = array();
			foreach ( (array) $q['addons']['picks'] as $l ) {
				$out['receipt'][] = array( 'label' => $l['label'], 'qty' => (int) $l['qty'], 'price_html' => $l['price'] > 0 ? '+' . FW_Shop_Settings::money( $l['price'] ) : '' );
			}
		}
		return self::answer( array_merge( $out, $q ) );
	}

	/** @internal */
	public static function _set( WP_REST_Request $r ) {
		$line = (string) $r->get_param( 'line' );
		$line = '' !== $line ? sanitize_text_field( $line ) : (int) $r->get_param( 'variant' );
		$ok   = FW_Shop_Cart::set( $line, (int) $r->get_param( 'qty' ) );
		$err = is_wp_error( $ok );
		if ( $r->get_param( 'mini' ) ) {
			return self::answer( array( 'ok' => ! $err, 'message' => $err ? $ok->get_error_message() : '', 'mini' => FW_Shop_Pages::mini_cart_inner(), 'count' => self::count() ) );
		}
		return self::answer( array( 'ok' => ! $err, 'message' => $err ? $ok->get_error_message() : '', 'html' => FW_Shop_Pages::cart_inner( $err ? $ok->get_error_message() : '', true ), 'count' => self::count() ) );
	}

	/** @internal */
	public static function _coupon( WP_REST_Request $r ) {
		$code = sanitize_text_field( (string) $r->get_param( 'code' ) );
		if ( '' !== $code && self::too_many( 'code', 20 ) ) {
			return self::answer( array( 'ok' => false, 'message' => __( 'Too many tries. Please wait a few minutes.', 'fw' ), 'html' => FW_Shop_Pages::cart_inner( __( 'Too many tries. Please wait a few minutes.', 'fw' ), true ), 'count' => self::count() ), 429 );
		}
		$ok  = FW_Shop_Cart::set_coupon( $code );
		$err = is_wp_error( $ok );
		$msg = $err ? $ok->get_error_message() : ( '' !== $code ? __( 'Your code was applied.', 'fw' ) : '' );
		return self::answer( array( 'ok' => ! $err, 'message' => $msg, 'html' => FW_Shop_Pages::cart_inner( $msg, $err ), 'count' => self::count() ) );
	}

	/** What the buyer has filled in so far, cleaned. */
	private static function context( WP_REST_Request $r ) {
		return array(
			'address'         => FW_Shop_Orders::clean_address( (array) $r->get_param( 'address' ) ),
			'shipping_method' => sanitize_text_field( (string) $r->get_param( 'shipping_method' ) ),
			'payment'         => sanitize_text_field( (string) $r->get_param( 'payment' ) ),
			'email'           => sanitize_email( (string) $r->get_param( 'email' ) ),
		);
	}

	/** @internal The delivery choices, ways to pay and sums for the address typed so far. */
	public static function _quote( WP_REST_Request $r ) {
		$c   = FW_Shop_Cart::contents();
		$ctx = self::context( $r );
		if ( ! $c['lines'] ) {
			return self::answer( array( 'empty' => true, 'reload' => true ) );
		}
		return self::answer( array( 'choices' => FW_Shop_Pages::choices( $c, $ctx ), 'summary' => FW_Shop_Pages::summary( $c, $ctx ), 'count' => (int) $c['count'] ) );
	}

	/** @internal */
	public static function _place( WP_REST_Request $r ) {
		if ( self::too_many( 'order', 20 ) ) {
			return self::answer( array( 'ok' => false, 'message' => __( 'Too many tries. Please wait a few minutes.', 'fw' ) ), 429 );
		}
		$in = array();
		foreach ( array( 'email', 'name', 'phone', 'address', 'shipping_method', 'payment', 'note', 'create_account', 'terms' ) as $k ) {
			$in[ $k ] = $r->get_param( $k );
		}
		$in['address'] = (array) $in['address'];
		$res           = FW_Shop_Checkout::place( $in );
		if ( is_wp_error( $res ) ) {
			return self::answer( array( 'ok' => false, 'message' => $res->get_error_message(), 'field' => $res->get_error_code() ), 400 );
		}
		return self::answer( array(
			'ok'       => true,
			'status'   => $res['status'],
			'number'   => $res['order']['number'],
			'redirect' => 'redirect' === $res['status'] ? $res['redirect'] : FW_Shop_Orders::url( $res['order'] ),
		) );
	}
}
