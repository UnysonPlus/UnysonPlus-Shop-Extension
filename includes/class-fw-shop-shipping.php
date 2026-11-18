<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Delivery: zones by country (and postcode), each with its own ways to deliver.
 *
 * Option `fw_ext_shop_shipping` = [ zone, … ], tried in order; the first that fits the address wins:
 *
 *     { name: 'Philippines',
 *       countries: [ 'PH' ],            // [ '*' ] = every country not matched by an earlier zone
 *       postcodes: "1000-1999\n4*",     // optional: one per line; a range, a start with *, or exact
 *       methods: [
 *         { id: 'std',  type: 'flat',   label: 'Standard delivery', cost: 150 },
 *         { id: 'kg',   type: 'weight', label: 'By weight', cost: 80, per_unit: 40 },   // 80 + 40 per kg (the shop's weight unit)
 *         { id: 'free', type: 'free',   label: 'Free delivery', min_order: 2000 },      // offered from that order value
 *         { id: 'pick', type: 'pickup', label: 'Collect from our studio', cost: 0 } ] }
 *
 * With no zones at all, delivery is free everywhere. With zones, an address that fits none
 * cannot be delivered to. An order with nothing physical in it needs no delivery.
 *
 *     $methods = FW_Shop_Shipping::methods_for( $address, $contents );   // [ { id, label, cost } ] or WP_Error
 *
 * Carriers' live rates plug in through the filter `unysonplus_shop_shipping_methods`.
 */
class FW_Shop_Shipping {

	const OPTION = 'fw_ext_shop_shipping';
	const TYPES  = array( 'flat', 'weight', 'free', 'pickup' );

	/** @return array type => label */
	public static function types() {
		return array(
			'flat'   => __( 'One price', 'fw' ),
			'weight' => __( 'By weight', 'fw' ),
			'free'   => __( 'Free from an order value', 'fw' ),
			'pickup' => __( 'Collect in person', 'fw' ),
		);
	}

	/** @return array[] */
	public static function zones() {
		$z = get_option( self::OPTION, array() );
		return is_array( $z ) ? array_values( $z ) : array();
	}

	/**
	 * Save the zones.
	 *
	 * @param array $zones As in the class comment; `countries` may be text ("PH, SG" or "*").
	 */
	public static function save( array $zones ) {
		$out = array();
		foreach ( $zones as $z ) {
			if ( ! is_array( $z ) ) {
				continue;
			}
			$raw       = $z['countries'] ?? array();
			$raw       = is_array( $raw ) ? $raw : preg_split( '/[\s,;]+/', (string) $raw );
			$countries = array();
			foreach ( $raw as $c ) {
				$c = strtoupper( trim( (string) $c ) );
				if ( '*' === $c ) {
					$countries = array( '*' );
					break;
				}
				$c = preg_replace( '/[^A-Z]/', '', $c );
				if ( 2 === strlen( $c ) ) {
					$countries[] = $c;
				}
			}
			$methods = array();
			foreach ( (array) ( $z['methods'] ?? array() ) as $m ) {
				$label = trim( sanitize_text_field( (string) ( $m['label'] ?? '' ) ) );
				$type  = in_array( $m['type'] ?? '', self::TYPES, true ) ? $m['type'] : '';
				if ( '' === $label || '' === $type ) {
					continue;
				}
				$id        = sanitize_key( (string) ( $m['id'] ?? '' ) );
				$methods[] = array(
					'id'        => '' !== $id ? $id : substr( md5( $label . count( $methods ) . wp_rand() ), 0, 8 ),
					'type'      => $type,
					'label'     => substr( $label, 0, 120 ),
					'cost'      => max( 0, (float) FW_Shop_Settings::parse( $m['cost'] ?? 0 ) ),
					'per_unit'  => max( 0, (float) FW_Shop_Settings::parse( $m['per_unit'] ?? 0 ) ),
					'min_order' => max( 0, (float) FW_Shop_Settings::parse( $m['min_order'] ?? 0 ) ),
				);
			}
			$name = trim( sanitize_text_field( (string) ( $z['name'] ?? '' ) ) );
			if ( ! $countries || ! $methods ) {
				continue; // a zone needs somewhere to deliver to and a way to deliver
			}
			$out[] = array(
				'name'      => '' !== $name ? substr( $name, 0, 120 ) : implode( ', ', $countries ),
				'countries' => array_values( array_unique( $countries ) ),
				'postcodes' => trim( sanitize_textarea_field( (string) ( $z['postcodes'] ?? '' ) ) ),
				'methods'   => $methods,
			);
		}
		update_option( self::OPTION, $out, false );
	}

	/**
	 * Does a postcode fit a zone's list? An empty list fits every postcode.
	 *
	 * @param string $postcode
	 * @param string $patterns One per line: "1000-1999", "SW*", "90210".
	 *
	 * @return bool
	 */
	public static function postcode_fits( $postcode, $patterns ) {
		$patterns = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) $patterns ) ), 'strlen' );
		if ( ! $patterns ) {
			return true;
		}
		$code = strtoupper( preg_replace( '/\s+/', '', (string) $postcode ) );
		if ( '' === $code ) {
			return false;
		}
		foreach ( $patterns as $p ) {
			$p = strtoupper( preg_replace( '/\s+/', '', $p ) );
			if ( preg_match( '/^(\d+)-(\d+)$/', $p, $m ) ) {
				if ( ctype_digit( $code ) && (int) $code >= (int) $m[1] && (int) $code <= (int) $m[2] ) {
					return true;
				}
			} elseif ( '*' === substr( $p, -1 ) ) {
				if ( 0 === strpos( $code, substr( $p, 0, -1 ) ) ) {
					return true;
				}
			} elseif ( $p === $code ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The zone an address is in.
	 *
	 * @param array $address { country, postcode }
	 *
	 * @return array|null
	 */
	public static function zone_for( array $address ) {
		$country = strtoupper( (string) ( $address['country'] ?? '' ) );
		foreach ( self::zones() as $i => $z ) {
			$here = in_array( '*', $z['countries'], true ) || ( '' !== $country && in_array( $country, $z['countries'], true ) );
			if ( $here && self::postcode_fits( (string) ( $address['postcode'] ?? '' ), $z['postcodes'] ) ) {
				return array( 'index' => $i ) + $z;
			}
		}
		return null;
	}

	/**
	 * The ways an order can be delivered to an address, cheapest first.
	 *
	 * @param array $address  { country, postcode, … }
	 * @param array $contents FW_Shop_Cart::contents(): needs_shipping, subtotal, weight
	 *
	 * @return array[]|WP_Error [ { id, label, cost } ]; [] when nothing needs delivering.
	 */
	public static function methods_for( array $address, array $contents ) {
		if ( empty( $contents['needs_shipping'] ) ) {
			return array();
		}
		$zones = self::zones();
		$out   = array();
		if ( ! $zones ) {
			$out[] = array( 'id' => 'free', 'label' => __( 'Delivery', 'fw' ), 'cost' => 0.0 );
		} else {
			$zone = self::zone_for( $address );
			if ( $zone ) {
				foreach ( $zone['methods'] as $m ) {
					$cost = (float) $m['cost'];
					if ( 'weight' === $m['type'] ) {
						$cost += (float) $m['per_unit'] * max( 0, (float) ( $contents['weight'] ?? 0 ) );
					} elseif ( 'free' === $m['type'] ) {
						if ( (float) ( $contents['subtotal'] ?? 0 ) + 0.00005 < (float) $m['min_order'] ) {
							continue;
						}
						$cost = 0.0;
					} elseif ( 'pickup' === $m['type'] ) {
						$cost = (float) $m['cost'];
					}
					$out[] = array( 'id' => $zone['index'] . '-' . $m['id'], 'label' => $m['label'], 'cost' => FW_Shop_Settings::round( $cost ) );
				}
			}
		}
		/**
		 * Filters the delivery methods for an address (add a carrier's live rates).
		 *
		 * @param array[] $out      [ { id, label, cost } ]
		 * @param array   $address
		 * @param array   $contents
		 */
		$out = (array) apply_filters( 'unysonplus_shop_shipping_methods', $out, $address, $contents );
		if ( ! $out ) {
			return new WP_Error( 'fw_shop_shipping', __( 'Sorry, we do not deliver to this address.', 'fw' ) );
		}
		usort( $out, function ( $a, $b ) {
			return $a['cost'] <=> $b['cost'];
		} );
		return array_values( $out );
	}

	/**
	 * The countries the checkout offers: code => name. Limited to the zones' countries when the
	 * zones name them all (no "everywhere else" zone).
	 *
	 * @return array
	 */
	public static function countries() {
		$all   = self::all_countries();
		$zones = self::zones();
		$only  = array();
		foreach ( $zones as $z ) {
			if ( in_array( '*', $z['countries'], true ) ) {
				return $all;
			}
			$only = array_merge( $only, $z['countries'] );
		}
		return $only ? array_intersect_key( $all, array_flip( $only ) ) : $all;
	}

	/** @return array ISO code => English name. */
	public static function all_countries() {
		static $list = null;
		if ( null === $list ) {
			$list = require dirname( __FILE__ ) . '/countries.php';
			/** Filters the list of countries (rename one, add a territory). */
			$list = (array) apply_filters( 'unysonplus_shop_countries', $list );
		}
		return $list;
	}
}
