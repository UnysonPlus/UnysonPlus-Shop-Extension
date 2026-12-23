<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Orders: in their own tables (not posts), and the only place an order's status changes.
 *
 * An order keeps a COPY of what was bought (name, variant, SKU, price) and of its totals, so
 * changing or deleting a product later never changes an order that was already placed.
 *
 * Statuses:
 *   pending    the checkout was started and is not paid yet (the payer is on the provider's page)
 *   on_hold    waiting for money that comes later (a bank transfer, cash)
 *   paid       paid; to be packed (a digital or service order goes straight on to completed)
 *   packed  →  shipped  →  completed
 *   cancelled  never paid, or cancelled by the owner
 *   refunded   all of the money went back
 *
 * Every change is made once (the row moves only from an expected status, in one UPDATE), is
 * written to the order's history, and then fires its hooks:
 *
 *   unysonplus_shop_order_created ( $order )
 *   unysonplus_shop_order_{status} ( $order )            e.g. unysonplus_shop_order_paid
 *   unysonplus_shop_order_status ( $order, $old_status ) after any of them
 *
 *     $order = FW_Shop_Orders::get( $id );                 // with ['items']
 *     FW_Shop_Orders::move( $id, array( 'paid' ), 'packed' );
 */
class FW_Shop_Orders {

	const STATUSES = array( 'pending', 'on_hold', 'paid', 'packed', 'shipped', 'completed', 'cancelled', 'refunded' );
	const COUNTER  = 'fw_ext_shop_order_no';

	/** @return array status => label */
	public static function statuses() {
		return array(
			'pending'   => __( 'Not finished', 'fw' ),
			'on_hold'   => __( 'Waiting for payment', 'fw' ),
			'paid'      => __( 'Paid, to pack', 'fw' ),
			'packed'    => __( 'Packed', 'fw' ),
			'shipped'   => __( 'Shipped', 'fw' ),
			'completed' => __( 'Completed', 'fw' ),
			'cancelled' => __( 'Cancelled', 'fw' ),
			'refunded'  => __( 'Refunded', 'fw' ),
		);
	}

	/** @return string[] The statuses of an order that was paid for. */
	public static function paid_statuses() {
		return array( 'paid', 'packed', 'shipped', 'completed' );
	}

	/* ------------------------------------------------------------------ Storage */

	/**
	 * Save a new order with its items. The totals are taken as given: the checkout worked them out.
	 *
	 * @param array $d     currency, subtotal, discount, shipping, tax, total, coupon, user_id, email, name,
	 *                     phone, address { line1, line2, city, state, postcode, country },
	 *                     shipping_method, shipping_label, gateway, method, note, meta
	 * @param array $items [ { product_id, variant_id, name, variant, sku, type, qty, price, total, weight, addons? { text, picks } } ]
	 *
	 * @return int|WP_Error The order's id.
	 */
	public static function create( array $d, array $items ) {
		global $wpdb;
		if ( ! $items ) {
			return new WP_Error( 'fw_shop_order', __( 'An order needs at least one item.', 'fw' ) );
		}
		$now = current_time( 'mysql' );
		$ok  = $wpdb->insert( FW_Shop_Installer::table( 'orders' ), array(
			'number'          => 'tmp-' . wp_generate_password( 20, false ),
			'status'          => 'pending',
			'order_key'       => strtolower( wp_generate_password( 32, false ) ),
			'currency'        => (string) ( $d['currency'] ?? FW_Shop_Settings::currency() ),
			'subtotal'        => (float) ( $d['subtotal'] ?? 0 ),
			'discount'        => (float) ( $d['discount'] ?? 0 ),
			'shipping'        => (float) ( $d['shipping'] ?? 0 ),
			'tax'             => (float) ( $d['tax'] ?? 0 ),
			'total'           => (float) ( $d['total'] ?? 0 ),
			'coupon'          => substr( (string) ( $d['coupon'] ?? '' ), 0, 60 ),
			'user_id'         => max( 0, (int) ( $d['user_id'] ?? 0 ) ),
			'email'           => sanitize_email( (string) ( $d['email'] ?? '' ) ),
			'name'            => substr( sanitize_text_field( (string) ( $d['name'] ?? '' ) ), 0, 190 ),
			'phone'           => substr( sanitize_text_field( (string) ( $d['phone'] ?? '' ) ), 0, 60 ),
			'address'         => wp_json_encode( self::clean_address( (array) ( $d['address'] ?? array() ) ) ),
			'shipping_method' => substr( sanitize_text_field( (string) ( $d['shipping_method'] ?? '' ) ), 0, 60 ),
			'shipping_label'  => substr( sanitize_text_field( (string) ( $d['shipping_label'] ?? '' ) ), 0, 190 ),
			'gateway'         => sanitize_key( (string) ( $d['gateway'] ?? '' ) ),
			'method'          => sanitize_key( (string) ( $d['method'] ?? '' ) ),
			'note'            => substr( sanitize_textarea_field( (string) ( $d['note'] ?? '' ) ), 0, 2000 ),
			'meta'            => wp_json_encode( (array) ( $d['meta'] ?? array() ) ),
			'created_at'      => $now,
			'updated_at'      => $now,
		) );
		if ( ! $ok ) {
			return new WP_Error( 'fw_shop_order', __( 'Your order could not be saved. Please try again.', 'fw' ) );
		}
		$id     = (int) $wpdb->insert_id;
		$number = (string) FW_Shop_Settings::get( 'order_prefix' ) . self::next_number();
		$wpdb->update( FW_Shop_Installer::table( 'orders' ), array( 'number' => $number ), array( 'id' => $id ) );
		foreach ( $items as $i ) {
			$wpdb->insert( FW_Shop_Installer::table( 'order_items' ), array(
				'order_id'   => $id,
				'product_id' => (int) ( $i['product_id'] ?? 0 ),
				'variant_id' => (int) ( $i['variant_id'] ?? 0 ),
				'name'       => substr( (string) ( $i['name'] ?? '' ), 0, 255 ),
				'variant'    => substr( (string) ( $i['variant'] ?? '' ), 0, 255 ),
				'sku'        => substr( (string) ( $i['sku'] ?? '' ), 0, 100 ),
				'type'       => in_array( $i['type'] ?? '', FW_Shop_Products::TYPES, true ) ? $i['type'] : 'physical',
				'qty'        => max( 1, (int) ( $i['qty'] ?? 1 ) ),
				'price'      => (float) ( $i['price'] ?? 0 ),
				'total'      => (float) ( $i['total'] ?? 0 ),
				'weight'     => (float) ( $i['weight'] ?? 0 ),
				'addons'     => ! empty( $i['addons']['picks'] ) ? wp_json_encode( $i['addons'] ) : null,
			) );
		}
		self::log( $id, 'created', '' );
		$order = self::get( $id );
		/**
		 * Fires when an order is created (before it is paid).
		 *
		 * @param array $order
		 */
		do_action( 'unysonplus_shop_order_created', $order );
		return $id;
	}

	/** The next order number, taken by one request only. */
	private static function next_number() {
		global $wpdb;
		add_option( self::COUNTER, 1000, '', false );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID( option_value + 1 ) WHERE option_name = %s", self::COUNTER ) );
		$n = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
		wp_cache_delete( self::COUNTER, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		return $n;
	}

	/** @return array { line1, line2, city, state, postcode, country } */
	public static function clean_address( array $a ) {
		$out = array();
		foreach ( array( 'line1', 'line2', 'city', 'state', 'postcode' ) as $k ) {
			$out[ $k ] = substr( sanitize_text_field( (string) ( $a[ $k ] ?? '' ) ), 0, 190 );
		}
		$c              = strtoupper( preg_replace( '/[^a-z]/i', '', (string) ( $a['country'] ?? '' ) ) );
		$out['country'] = 2 === strlen( $c ) ? $c : '';
		return $out;
	}

	/** @return string An address on a few lines. */
	public static function address_text( array $a ) {
		$a     = self::clean_address( $a );
		$names = class_exists( 'FW_Shop_Shipping' ) ? FW_Shop_Shipping::all_countries() : array();
		$lines = array_filter( array( $a['line1'], $a['line2'], trim( $a['city'] . ( '' !== $a['state'] ? ', ' . $a['state'] : '' ) . ' ' . $a['postcode'] ), (string) ( $names[ $a['country'] ] ?? $a['country'] ) ), 'strlen' );
		return implode( "\n", $lines );
	}

	/**
	 * @param int  $id
	 * @param bool $with_items
	 *
	 * @return array|null
	 */
	public static function get( $id, $with_items = true ) {
		global $wpdb;
		$t   = FW_Shop_Installer::table( 'orders' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ? self::shape( $row, $with_items ) : null;
	}

	/** @return array|null */
	public static function get_by_number( $number ) {
		global $wpdb;
		$t   = FW_Shop_Installer::table( 'orders' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE number = %s", (string) $number ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ? self::shape( $row, true ) : null;
	}

	/**
	 * The order a link belongs to: its number AND its key.
	 *
	 * @return array|null
	 */
	public static function find_by_key( $number, $key ) {
		$o = self::get_by_number( $number );
		return $o && '' !== (string) $key && hash_equals( $o['order_key'], (string) $key ) ? $o : null;
	}

	/**
	 * @param array $args status (one, or 'open' = to do: paid + packed + on_hold), user_id, email, search, per_page, page
	 *
	 * @return array[] Newest first, without items.
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		list( $where, $params ) = self::where( $args );
		$per      = max( 1, min( 500, (int) ( $args['per_page'] ?? 30 ) ) );
		$params[] = $per;
		$params[] = max( 0, ( (int) ( $args['page'] ?? 1 ) - 1 ) * $per );
		$t        = FW_Shop_Installer::table( 'orders' );
		$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$out      = array();
		foreach ( (array) $rows as $r ) {
			$out[] = self::shape( $r, false );
		}
		return $out;
	}

	/** @return int */
	public static function count( array $args = array() ) {
		global $wpdb;
		list( $where, $params ) = self::where( $args );
		$t   = FW_Shop_Installer::table( 'orders' );
		$sql = "SELECT COUNT(*) FROM {$t} WHERE {$where}";
		return (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_var( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	private static function where( array $args ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		$status = (string) ( $args['status'] ?? '' );
		if ( 'open' === $status ) {
			$where[] = "status IN ('paid','packed','on_hold')";
		} elseif ( in_array( $status, self::STATUSES, true ) ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		} elseif ( empty( $args['with_pending'] ) ) {
			// An unfinished checkout is not an order yet: it is listed only when asked for.
			$where[] = "status <> 'pending'";
		}
		if ( ! empty( $args['user_id'] ) ) {
			$where[]  = 'user_id = %d';
			$params[] = (int) $args['user_id'];
		}
		if ( ! empty( $args['email'] ) ) {
			$where[]  = 'email = %s';
			$params[] = (string) $args['email'];
		}
		if ( isset( $args['search'] ) && '' !== trim( (string) $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
			$where[]  = '(number LIKE %s OR email LIKE %s OR name LIKE %s OR phone LIKE %s)';
			$params   = array_merge( $params, array( $like, $like, $like, $like ) );
		}
		return array( implode( ' AND ', $where ), $params );
	}

	private static function shape( array $row, $with_items ) {
		global $wpdb;
		foreach ( array( 'id', 'user_id', 'charge_id', 'stock_taken' ) as $k ) {
			$row[ $k ] = (int) $row[ $k ];
		}
		foreach ( array( 'subtotal', 'discount', 'shipping', 'tax', 'total', 'refunded' ) as $k ) {
			$row[ $k ] = (float) $row[ $k ];
		}
		$a              = json_decode( (string) $row['address'], true );
		$row['address'] = self::clean_address( is_array( $a ) ? $a : array() );
		$m              = json_decode( (string) $row['meta'], true );
		$row['meta']    = is_array( $m ) ? $m : array();
		if ( $with_items ) {
			$t     = FW_Shop_Installer::table( 'order_items' );
			$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE order_id = %d ORDER BY id ASC", $row['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
			foreach ( (array) $items as $i => $it ) {
				foreach ( array( 'id', 'order_id', 'product_id', 'variant_id', 'qty' ) as $k ) {
					$items[ $i ][ $k ] = (int) $it[ $k ];
				}
				foreach ( array( 'price', 'total', 'weight' ) as $k ) {
					$items[ $i ][ $k ] = (float) $it[ $k ];
				}
				$a                     = json_decode( (string) ( $it['addons'] ?? '' ), true );
				$items[ $i ]['addons'] = is_array( $a ) ? $a : array();
			}
			$row['items']      = (array) $items;
			$row['needs_ship'] = (bool) array_filter( $row['items'], function ( $i ) {
				return 'physical' === $i['type'];
			} );
		}
		return $row;
	}

	/**
	 * Change columns that are not the status: tracking, charge_id, gateway, method, stock_taken,
	 * refunded, note; `meta` (array) is merged.
	 *
	 * @return bool
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		$row = array();
		foreach ( array( 'tracking', 'gateway', 'method', 'note' ) as $k ) {
			if ( isset( $data[ $k ] ) ) {
				$row[ $k ] = sanitize_text_field( (string) $data[ $k ] );
			}
		}
		foreach ( array( 'charge_id', 'stock_taken', 'user_id' ) as $k ) {
			if ( isset( $data[ $k ] ) ) {
				$row[ $k ] = max( 0, (int) $data[ $k ] );
			}
		}
		if ( isset( $data['refunded'] ) ) {
			$row['refunded'] = max( 0, (float) $data['refunded'] );
		}
		if ( isset( $data['meta'] ) && is_array( $data['meta'] ) ) {
			$o = self::get( $id, false );
			if ( $o ) {
				$row['meta'] = wp_json_encode( array_merge( $o['meta'], $data['meta'] ) );
			}
		}
		if ( ! $row ) {
			return true;
		}
		$row['updated_at'] = current_time( 'mysql' );
		return false !== $wpdb->update( FW_Shop_Installer::table( 'orders' ), $row, array( 'id' => (int) $id ) );
	}

	/** Set an item's download token. */
	public static function set_item_token( $item_id, $token ) {
		global $wpdb;
		$wpdb->update( FW_Shop_Installer::table( 'order_items' ), array( 'download_token' => (string) $token ), array( 'id' => (int) $item_id ) );
	}

	/* ------------------------------------------------------------------ Status */

	/**
	 * Move an order from one of the expected statuses to another. Safe to call twice: the second
	 * call changes nothing and fires nothing.
	 *
	 * @param int    $id
	 * @param array  $from Statuses it may be in now.
	 * @param string $to
	 * @param string $note For the history.
	 *
	 * @return bool True when this call made the change.
	 */
	public static function move( $id, array $from, $to, $note = '' ) {
		global $wpdb;
		$from = array_values( array_intersect( $from, self::STATUSES ) );
		if ( ! $from || ! in_array( $to, self::STATUSES, true ) ) {
			return false;
		}
		$before = self::get( $id, false );
		if ( ! $before ) {
			return false;
		}
		$t      = FW_Shop_Installer::table( 'orders' );
		$in     = "'" . implode( "','", array_map( 'esc_sql', $from ) ) . "'";
		$now    = current_time( 'mysql' );
		$paid   = 'paid' === $to ? $wpdb->prepare( ', paid_at = COALESCE( paid_at, %s )', $now ) : '';
		$done   = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = %s, updated_at = %s{$paid} WHERE id = %d AND status IN ({$in})", $to, $now, (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $done ) {
			return false;
		}
		self::log( $id, $to, $note );
		$order = self::get( $id );
		/**
		 * Fires when an order reaches a status: unysonplus_shop_order_paid, _shipped, _cancelled…
		 *
		 * @param array $order
		 */
		do_action( 'unysonplus_shop_order_' . $to, $order );
		/**
		 * Fires after any status change.
		 *
		 * @param array  $order
		 * @param string $old
		 */
		do_action( 'unysonplus_shop_order_status', $order, $before['status'] );
		return true;
	}

	/** Append to an order's history. */
	public static function log( $id, $event, $note = '' ) {
		global $wpdb;
		$wpdb->insert( FW_Shop_Installer::table( 'order_events' ), array(
			'order_id'   => (int) $id,
			'event'      => sanitize_key( $event ),
			'note'       => substr( sanitize_text_field( (string) $note ), 0, 255 ),
			'user_id'    => get_current_user_id(),
			'created_at' => current_time( 'mysql' ),
		) );
	}

	/** @return array[] Oldest first: { event, note, user_id, created_at } */
	public static function events( $id ) {
		global $wpdb;
		$t = FW_Shop_Installer::table( 'order_events' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE order_id = %d ORDER BY id ASC", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/* ------------------------------------------------------------------ Links */

	/** @return string The buyer's page for an order (its number and key in the address). */
	public static function url( array $order ) {
		$page = (int) FW_Shop_Settings::get( 'checkout_page' );
		$base = $page && get_post( $page ) ? (string) get_permalink( $page ) : home_url( '/' );
		return add_query_arg( array( 'fw_order' => $order['number'], 'key' => $order['order_key'] ), $base );
	}

	/** @return string The order's screen in the admin. */
	public static function admin_url( $id ) {
		return admin_url( 'admin.php?page=fw-shop-orders&order=' . (int) $id );
	}
}
