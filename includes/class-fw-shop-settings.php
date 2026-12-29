<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * The shop's settings (one option, `fw_ext_shop`) and how it writes money.
 *
 *   currency        three letters; when the shared Payments system is on, its currency is used,
 *                   so prices and payments can never disagree
 *   selling         0 = catalog mode (products are shown, nothing is sold) | 1 = selling (a cart
 *                   and a checkout, paid through the shared Payments extension)
 *   show_prices     yes | no | members (only to people who are logged in)
 *   button          enquiry (a form on the product) | link (your own address) | none
 *   button_label, button_link, enquiry_email, enquiry_note
 *   weight_unit kg|g|lb|oz    size_unit cm|m|in
 *   per_page, columns          the shop page's grid
 *   low_stock                  the default "running low" level; low_stock_email who is told
 *   hold_minutes               how long stock is kept for a customer who is paying
 *   shop_base, product_base, category_base   the addresses
 *   cart_page, checkout_page   the pages that hold the cart and the checkout (made when selling is switched on)
 *   guest_checkout yes|no      whether someone can buy without an account
 *   order_email                who is told about a new order; order_prefix the start of an order number
 *   terms_url                  a page the buyer must agree to; ship_to the countries delivered to ('' = all)
 *   slip_address, slip_note    the return address and the closing line printed on packing slips
 *   shop_title                 the shop page's heading ('' = the post type's name, "Products")
 *   add_label                  the product page's "Add to cart" button text ('' = Add to cart)
 */
class FW_Shop_Settings {

	const OPTION = 'fw_ext_shop';

	const SYMBOLS = array(
		'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'AUD' => 'A$', 'CAD' => 'C$', 'NZD' => 'NZ$', 'JPY' => '¥',
		'INR' => '₹', 'IDR' => 'Rp ', 'PHP' => '₱', 'SGD' => 'S$', 'CHF' => 'CHF ', 'SEK' => 'kr ', 'NOK' => 'kr ',
		'DKK' => 'kr ', 'ZAR' => 'R ', 'BRL' => 'R$', 'MXN' => 'MX$', 'KRW' => '₩', 'THB' => '฿', 'MYR' => 'RM ',
		'HKD' => 'HK$', 'AED' => 'AED ', 'PLN' => 'zł ', 'VND' => '₫', 'NGN' => '₦',
	);

	const ZERO_DECIMAL = array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );

	/** @var array|null */
	private static $cache = null;

	/** @return array */
	public static function defaults() {
		// Another store plugin may own the usual addresses.
		$taken = class_exists( 'WooCommerce' );
		return array(
			'currency'        => 'USD',
			'selling'         => 0,
			'show_prices'     => 'yes',
			'button'          => 'enquiry',
			'button_label'    => '',
			'button_link'     => '',
			'enquiry_email'   => '',
			'enquiry_note'    => '',
			'weight_unit'     => 'kg',
			'size_unit'       => 'cm',
			'per_page'        => 12,
			'columns'         => 3,
			'phone_columns'   => 1,
			'low_stock'       => 3,
			'low_stock_email' => '',
			'hold_minutes'    => 30,
			'cart_page'       => 0,
			'checkout_page'   => 0,
			'guest_checkout'  => 'yes',
			'order_email'     => '',
			'order_prefix'    => 'S-',
			'terms_url'       => '',
			'ship_to'         => '',
			'slip_address'    => '',
			'slip_note'       => '',
			'shop_title'      => '',
			'add_label'       => '',
			'shop_base'       => $taken ? 'catalog' : 'shop',
			'product_base'    => $taken ? 'catalog-item' : 'product',
			'category_base'   => $taken ? 'catalog-category' : 'product-category',
		);
	}

	/** @return array */
	public static function all() {
		if ( null === self::$cache ) {
			self::$cache = array_merge( self::defaults(), array_intersect_key( (array) get_option( self::OPTION, array() ), self::defaults() ) );
		}
		return self::$cache;
	}

	/**
	 * @param string $key
	 *
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		/**
		 * Filters one shop setting as it is read.
		 *
		 * @param mixed  $value
		 * @param string $key
		 */
		return apply_filters( 'unysonplus_shop_setting', $all[ $key ] ?? null, $key );
	}

	/**
	 * Save settings (only the keys given). Addresses that change are flushed on the next load.
	 *
	 * @param array $v
	 */
	public static function save( array $v ) {
		$old  = self::all();
		$out  = $old;
		$pick = function ( $key, array $allowed ) use ( $v, &$out ) {
			if ( isset( $v[ $key ] ) && in_array( $v[ $key ], $allowed, true ) ) {
				$out[ $key ] = $v[ $key ];
			}
		};
		if ( isset( $v['currency'] ) ) {
			$c = strtoupper( preg_replace( '/[^a-z]/i', '', (string) $v['currency'] ) );
			if ( 3 === strlen( $c ) ) {
				$out['currency'] = $c;
			}
		}
		if ( isset( $v['selling'] ) ) {
			$out['selling'] = empty( $v['selling'] ) ? 0 : 1;
		}
		$pick( 'guest_checkout', array( 'yes', 'no' ) );
		foreach ( array( 'cart_page', 'checkout_page' ) as $k ) {
			if ( isset( $v[ $k ] ) ) {
				$out[ $k ] = max( 0, (int) $v[ $k ] );
			}
		}
		if ( isset( $v['order_prefix'] ) ) {
			$out['order_prefix'] = substr( preg_replace( '~[^A-Za-z0-9_/#-]~', '', (string) $v['order_prefix'] ), 0, 12 );
		}
		if ( isset( $v['slip_address'] ) ) {
			$out['slip_address'] = substr( sanitize_textarea_field( (string) $v['slip_address'] ), 0, 500 );
		}
		if ( isset( $v['slip_note'] ) ) {
			$out['slip_note'] = substr( sanitize_textarea_field( (string) $v['slip_note'] ), 0, 500 );
		}
		if ( isset( $v['terms_url'] ) ) {
			$out['terms_url'] = esc_url_raw( trim( (string) $v['terms_url'] ) );
		}
		if ( isset( $v['ship_to'] ) ) {
			// The countries the shop delivers to, two letters each; empty = everywhere.
			$out['ship_to'] = implode( ', ', array_unique( array_filter( array_map( function ( $c ) {
				$c = strtoupper( preg_replace( '/[^a-z]/i', '', $c ) );
				return 2 === strlen( $c ) ? $c : '';
			}, preg_split( '/[\s,;]+/', (string) $v['ship_to'] ) ) ) ) );
		}
		$pick( 'show_prices', array( 'yes', 'no', 'members' ) );
		$pick( 'button', array( 'enquiry', 'link', 'none' ) );
		$pick( 'weight_unit', array( 'kg', 'g', 'lb', 'oz' ) );
		$pick( 'size_unit', array( 'cm', 'm', 'in' ) );
		if ( isset( $v['shop_title'] ) ) {
			$out['shop_title'] = substr( sanitize_text_field( (string) $v['shop_title'] ), 0, 190 );
		}
		if ( isset( $v['add_label'] ) ) {
			$out['add_label'] = substr( sanitize_text_field( (string) $v['add_label'] ), 0, 60 );
		}
		foreach ( array( 'button_label', 'enquiry_note' ) as $k ) {
			if ( isset( $v[ $k ] ) ) {
				$out[ $k ] = substr( sanitize_text_field( (string) $v[ $k ] ), 0, 190 );
			}
		}
		if ( isset( $v['button_link'] ) ) {
			$out['button_link'] = esc_url_raw( trim( (string) $v['button_link'] ), array( 'http', 'https', 'mailto', 'tel' ) );
		}
		foreach ( array( 'enquiry_email', 'low_stock_email', 'order_email' ) as $k ) {
			if ( isset( $v[ $k ] ) ) {
				$out[ $k ] = implode( ', ', array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) $v[ $k ] ) ) ) );
			}
		}
		foreach ( array( 'per_page' => array( 1, 100 ), 'columns' => array( 1, 6 ), 'phone_columns' => array( 1, 2 ), 'low_stock' => array( 0, 100000 ), 'hold_minutes' => array( 5, 1440 ) ) as $k => $range ) {
			if ( isset( $v[ $k ] ) && is_numeric( $v[ $k ] ) ) {
				$out[ $k ] = max( $range[0], min( $range[1], (int) $v[ $k ] ) );
			}
		}
		foreach ( array( 'shop_base', 'product_base', 'category_base' ) as $k ) {
			if ( isset( $v[ $k ] ) ) {
				$slug = sanitize_title( (string) $v[ $k ] );
				if ( '' !== $slug ) {
					$out[ $k ] = $slug;
				}
			}
		}
		// Three different addresses, or WordPress cannot tell a product from a category.
		if ( 3 !== count( array_unique( array( $out['shop_base'], $out['product_base'], $out['category_base'] ) ) ) ) {
			foreach ( array( 'shop_base', 'product_base', 'category_base' ) as $k ) {
				$out[ $k ] = $old[ $k ];
			}
		}
		update_option( self::OPTION, $out, true );
		self::$cache = null;
		foreach ( array( 'shop_base', 'product_base', 'category_base' ) as $k ) {
			if ( $out[ $k ] !== $old[ $k ] ) {
				update_option( 'fw_ext_shop_flush', 1, false );
			}
		}
	}

	/** @return bool Products are sold (a cart and a checkout exist). False = catalog mode. */
	public static function selling() {
		/** Whether the shop sells (a cart and a checkout), or only shows its products. */
		return (bool) apply_filters( 'unysonplus_shop_selling', ! empty( self::all()['selling'] ) && class_exists( 'FW_Shop_Cart' ) );
	}

	/* ------------------------------------------------------------------ Money */

	/** @return string Three capital letters. */
	public static function currency() {
		if ( class_exists( 'FW_Payments_Gateways' ) ) {
			$c = (string) FW_Payments_Gateways::currency();
			if ( 3 === strlen( $c ) ) {
				return $c;
			}
		}
		return (string) self::all()['currency'];
	}

	/** @return int 0 or 2 */
	public static function decimals( $currency = '' ) {
		return in_array( '' !== $currency ? $currency : self::currency(), self::ZERO_DECIMAL, true ) ? 0 : 2;
	}

	/** Round to the currency's smallest unit. */
	public static function round( $amount ) {
		return round( (float) $amount, self::decimals() );
	}

	/** @return string "12.50": for a field or a spreadsheet. */
	public static function plain( $amount ) {
		return number_format( (float) $amount, self::decimals(), '.', '' );
	}

	/** @return string "$12.50", "₱1,500.00", "¥1,250". */
	public static function money( $amount, $currency = '' ) {
		$code   = '' !== $currency ? $currency : self::currency();
		$symbol = self::SYMBOLS[ $code ] ?? $code . ' ';
		return ( (float) $amount < 0 ? '-' : '' ) . $symbol . number_format_i18n( abs( (float) $amount ), self::decimals( $code ) );
	}

	/**
	 * A number someone typed: "1,250.50", "1.250,50", "12,5".
	 *
	 * @param mixed $v
	 *
	 * @return float|null Null when it is empty or not a number.
	 */
	public static function parse( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return null;
		}
		$v = preg_replace( '/[^0-9.,\-]/', '', $v );
		if ( false !== strpos( $v, ',' ) && false !== strpos( $v, '.' ) ) {
			// The last of the two is the decimal mark.
			$v = strrpos( $v, ',' ) > strrpos( $v, '.' ) ? str_replace( array( '.', ',' ), array( '', '.' ), $v ) : str_replace( ',', '', $v );
		} elseif ( false !== strpos( $v, ',' ) ) {
			// One comma with 1-2 digits after it is a decimal mark; otherwise it groups thousands.
			$v = preg_match( '/^-?\d+,\d{1,2}$/', $v ) ? str_replace( ',', '.', $v ) : str_replace( ',', '', $v );
		}
		return is_numeric( $v ) ? (float) $v : null;
	}
}
