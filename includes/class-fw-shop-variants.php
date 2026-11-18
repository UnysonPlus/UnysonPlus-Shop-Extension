<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Variants: the things that can actually be bought.
 *
 * A product's OPTIONS (Size: S, M, L · Colour: Red, Blue) are part of the product
 * (FW_Shop_Products). A VARIANT is one combination of them, with its own price, SKU, stock and
 * image. A product without options still has exactly one variant, with no attributes: that is
 * where its price, SKU and stock live, so nothing else has to ask "simple or variable?".
 *
 * The only SQL for the variants table. Stock is changed only by FW_Shop_Stock, which logs it.
 */
class FW_Shop_Variants {

	/** @var array product id => rows, for the request. */
	private static $cache = array();

	/**
	 * The lookup key of a set of attributes: the same whatever the order or the capitals.
	 *
	 * @param array $attrs option name => value
	 *
	 * @return string '' for "no attributes".
	 */
	public static function key( array $attrs ) {
		$parts = array();
		foreach ( $attrs as $name => $value ) {
			$name  = self::norm( $name );
			$value = self::norm( $value );
			if ( '' !== $name && '' !== $value ) {
				$parts[ $name ] = $name . '=' . $value;
			}
		}
		ksort( $parts );
		$key = implode( '|', $parts );
		return strlen( $key ) > 180 ? 'h:' . md5( $key ) : $key;
	}

	private static function norm( $s ) {
		$s = trim( preg_replace( '/\s+/', ' ', (string) $s ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s ) : strtolower( $s );
	}

	/**
	 * Every combination of a product's options.
	 *
	 * @param array $options [ { name, values[] } ]
	 *
	 * @return array[] [ { Size: 'S', Colour: 'Red' }, … ]; [ {} ] when there are no options.
	 */
	public static function combinations( array $options ) {
		$out = array( array() );
		foreach ( $options as $o ) {
			$name   = trim( (string) ( $o['name'] ?? '' ) );
			$values = array_values( array_filter( array_map( 'trim', array_map( 'strval', (array) ( $o['values'] ?? array() ) ) ), 'strlen' ) );
			if ( '' === $name || ! $values ) {
				continue;
			}
			$next = array();
			foreach ( $out as $combo ) {
				foreach ( $values as $v ) {
					$next[] = $combo + array( $name => $v );
				}
			}
			$out = $next;
		}
		return $out;
	}

	/**
	 * @param int  $product_id
	 * @param bool $only_enabled
	 *
	 * @return array[] In the owner's order.
	 */
	public static function for_product( $product_id, $only_enabled = false ) {
		global $wpdb;
		$product_id = (int) $product_id;
		if ( ! isset( self::$cache[ $product_id ] ) ) {
			$t    = FW_Shop_Installer::table( 'variants' );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE product_id = %d ORDER BY sort ASC, id ASC", $product_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
			self::$cache[ $product_id ] = array_map( array( __CLASS__, 'shape' ), (array) $rows );
		}
		$rows = self::$cache[ $product_id ];
		return $only_enabled ? array_values( array_filter( $rows, function ( $r ) {
			return $r['enabled'];
		} ) ) : $rows;
	}

	/** @return array|null */
	public static function get( $id ) {
		global $wpdb;
		$t   = FW_Shop_Installer::table( 'variants' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ? self::shape( $row ) : null;
	}

	/**
	 * @param int   $product_id
	 * @param array $attrs
	 *
	 * @return array|null
	 */
	public static function find( $product_id, array $attrs ) {
		$key = self::key( $attrs );
		foreach ( self::for_product( $product_id ) as $v ) {
			if ( $v['attrs_key'] === $key ) {
				return $v;
			}
		}
		return null;
	}

	/** @return array|null The first variant with this SKU. */
	public static function by_sku( $sku ) {
		global $wpdb;
		$sku = trim( (string) $sku );
		if ( '' === $sku ) {
			return null;
		}
		$t   = FW_Shop_Installer::table( 'variants' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE sku = %s ORDER BY id ASC LIMIT 1", $sku ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ? self::shape( $row ) : null;
	}

	/**
	 * Make a product's variants exactly these: add the new, change the known (by id, else by
	 * attributes), remove the rest. Stock is set through FW_Shop_Stock, so every change is logged.
	 *
	 * @param int    $product_id
	 * @param array  $rows   [ { id?, attrs, sku, price, sale_price, stock?, image_id, weight, enabled } ]
	 * @param string $reason Why stock changes: adjust | import | restock…
	 *
	 * @return int[] The variant ids, in order.
	 */
	public static function sync( $product_id, array $rows, $reason = 'adjust' ) {
		global $wpdb;
		$product_id = (int) $product_id;
		$t          = FW_Shop_Installer::table( 'variants' );
		unset( self::$cache[ $product_id ] );
		$have = array();
		foreach ( self::for_product( $product_id ) as $v ) {
			$have[ $v['id'] ] = $v;
		}
		$by_key = array();
		foreach ( $have as $v ) {
			$by_key[ $v['attrs_key'] ] = $v['id'];
		}
		if ( ! $rows ) {
			$rows = array( array( 'attrs' => array() ) ); // a product always has one
		}
		$keep = array();
		$seen = array();
		$sort = 0;
		foreach ( $rows as $r ) {
			$attrs = array();
			foreach ( (array) ( $r['attrs'] ?? array() ) as $name => $value ) {
				$name  = trim( wp_strip_all_tags( (string) $name ) );
				$value = trim( wp_strip_all_tags( (string) $value ) );
				if ( '' !== $name && '' !== $value ) {
					$attrs[ $name ] = $value;
				}
			}
			$key = self::key( $attrs );
			if ( isset( $seen[ $key ] ) ) {
				continue; // the same combination twice
			}
			$seen[ $key ] = true;
			$id           = (int) ( $r['id'] ?? 0 );
			$id           = isset( $have[ $id ] ) ? $id : (int) ( $by_key[ $key ] ?? 0 );
			$old          = $id ? $have[ $id ] : null;
			$sale         = FW_Shop_Settings::parse( $r['sale_price'] ?? '' );
			$weight       = FW_Shop_Settings::parse( $r['weight'] ?? '' );
			$data         = array(
				'product_id' => $product_id,
				'attrs'      => wp_json_encode( (object) $attrs ),
				'attrs_key'  => $key,
				'sku'        => substr( sanitize_text_field( (string) ( $r['sku'] ?? ( $old['sku'] ?? '' ) ) ), 0, 100 ),
				'price'      => max( 0, (float) FW_Shop_Settings::parse( $r['price'] ?? ( $old['price'] ?? 0 ) ) ),
				'sale_price' => null !== $sale && $sale >= 0 ? $sale : null,
				'image_id'   => max( 0, (int) ( $r['image_id'] ?? ( $old['image_id'] ?? 0 ) ) ),
				'weight'     => null !== $weight && $weight >= 0 ? $weight : null,
				'enabled'    => isset( $r['enabled'] ) ? ( empty( $r['enabled'] ) ? 0 : 1 ) : ( $old ? (int) $old['enabled'] : 1 ),
				'sort'       => $sort++,
			);
			if ( ! array_key_exists( 'sale_price', $r ) && $old ) {
				$data['sale_price'] = $old['sale_price'];
			}
			if ( ! array_key_exists( 'weight', $r ) && $old ) {
				$data['weight'] = $old['weight'];
			}
			if ( $id ) {
				// $wpdb->update() writes NULL for a null value (WordPress 4.4+).
				$wpdb->update( $t, $data, array( 'id' => $id ) );
			} else {
				$wpdb->insert( $t, $data );
				$id = (int) $wpdb->insert_id;
			}
			if ( ! $id ) {
				continue;
			}
			$keep[] = $id;
			if ( isset( $r['stock'] ) && '' !== trim( (string) $r['stock'] ) && is_numeric( $r['stock'] ) ) {
				$want = (int) $r['stock'];
				$now  = $old ? (int) $old['stock'] : 0;
				if ( $want !== $now ) {
					FW_Shop_Stock::set( $id, $want, $old ? $reason : 'first', '' );
				}
			}
		}
		foreach ( array_diff( array_keys( $have ), $keep ) as $gone ) {
			$wpdb->delete( $t, array( 'id' => (int) $gone ) );
			$wpdb->delete( FW_Shop_Installer::table( 'holds' ), array( 'variant_id' => (int) $gone ) );
		}
		unset( self::$cache[ $product_id ] );
		return $keep;
	}

	/** Remove a product's variants and what hangs on them (the product is being deleted). */
	public static function delete_for_product( $product_id ) {
		global $wpdb;
		$ids = wp_list_pluck( self::for_product( $product_id ), 'id' );
		foreach ( $ids as $id ) {
			$wpdb->delete( FW_Shop_Installer::table( 'holds' ), array( 'variant_id' => (int) $id ) );
		}
		$wpdb->delete( FW_Shop_Installer::table( 'variants' ), array( 'product_id' => (int) $product_id ) );
		unset( self::$cache[ (int) $product_id ] );
	}

	/** @return string "M / Red", or '' for a product without options. */
	public static function label( array $variant ) {
		return implode( ' / ', array_values( (array) $variant['attrs'] ) );
	}

	/** Forget what was read (after a stock change). */
	public static function forget( $product_id ) {
		unset( self::$cache[ (int) $product_id ] );
	}

	private static function shape( array $row ) {
		foreach ( array( 'id', 'product_id', 'stock', 'image_id', 'sort' ) as $k ) {
			$row[ $k ] = (int) $row[ $k ];
		}
		$row['enabled']      = (bool) $row['enabled'];
		$row['low_notified'] = (bool) $row['low_notified'];
		$row['price']        = (float) $row['price'];
		$row['sale_price']   = null === $row['sale_price'] ? null : (float) $row['sale_price'];
		$row['weight']       = null === $row['weight'] ? null : (float) $row['weight'];
		$a                   = json_decode( (string) $row['attrs'], true );
		$row['attrs']        = is_array( $a ) ? $a : array();
		return $row;
	}
}
