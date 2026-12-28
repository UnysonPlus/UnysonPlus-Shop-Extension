<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Stock: the only place a stock number changes, and every change is written down with its reason.
 *
 *     FW_Shop_Stock::change( $variant_id, -2, 'sale', '', 'S-1042' );   // 2 sold on order S-1042
 *     FW_Shop_Stock::set( $variant_id, 40, 'restock', 'Delivery from the supplier' );
 *
 *     // While a customer pays, their items are set aside:
 *     FW_Shop_Stock::hold( $variant_id, 2, $token );    // true, or WP_Error "only 1 left"
 *     FW_Shop_Stock::commit( $token, 'S-1042' );        // paid: the hold becomes a sale
 *     FW_Shop_Stock::release( $token );                 // gave up: back on the shelf
 *
 * A product either counts its stock ("manage stock") or does not; when it does not, it is always
 * available. Available = stock − what is on hold. A hold that has run out of time counts for
 * nothing, even before the hourly clean-up removes it.
 *
 * Statuses: in | low | out | backorder (out of stock, and the owner still takes orders).
 */
class FW_Shop_Stock {

	const CRON = 'fw_shop_stock_cleanup';

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'cleanup' ) );
		add_action( 'init', array( __CLASS__, '_schedule' ) );
	}

	/** @internal */
	public static function _schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 600, 'hourly', self::CRON );
		}
	}

	/** @return array reason => label */
	public static function reasons() {
		return array(
			'first'    => __( 'First count', 'fw' ),
			'restock'  => __( 'New stock arrived', 'fw' ),
			'adjust'   => __( 'Corrected by hand', 'fw' ),
			'damaged'  => __( 'Damaged or lost', 'fw' ),
			'returned' => __( 'Returned by a customer', 'fw' ),
			'sale'     => __( 'Sold', 'fw' ),
			'refund'   => __( 'Order refunded or cancelled', 'fw' ),
			'import'   => __( 'Import', 'fw' ),
			'pos'      => __( 'Sold at the till', 'fw' ),
		);
	}

	/**
	 * Add to or take from a variant's stock.
	 *
	 * @param int    $variant_id
	 * @param int    $delta  +5 or -2
	 * @param string $reason A key of reasons(), or your own.
	 * @param string $note
	 * @param string $ref    What caused it (an order number).
	 *
	 * @return int|WP_Error The stock after the change.
	 */
	public static function change( $variant_id, $delta, $reason = 'adjust', $note = '', $ref = '' ) {
		global $wpdb;
		$variant_id = (int) $variant_id;
		$delta      = (int) $delta;
		$before     = FW_Shop_Variants::get( $variant_id );
		if ( ! $before ) {
			return new WP_Error( 'fw_shop_stock', 'No such variant.' );
		}
		if ( 0 === $delta ) {
			return $before['stock'];
		}
		$t = FW_Shop_Installer::table( 'variants' );
		// One statement, so two sales at the same moment both count.
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET stock = stock + %d WHERE id = %d", $delta, $variant_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$after = (int) $wpdb->get_var( $wpdb->prepare( "SELECT stock FROM {$t} WHERE id = %d", $variant_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$wpdb->insert( FW_Shop_Installer::table( 'stock_log' ), array(
			'product_id'  => $before['product_id'],
			'variant_id'  => $variant_id,
			'change_qty'  => $delta,
			'stock_after' => $after,
			'reason'      => sanitize_key( $reason ),
			'note'        => substr( sanitize_text_field( (string) $note ), 0, 255 ),
			'ref'         => substr( sanitize_text_field( (string) $ref ), 0, 60 ),
			'user_id'     => get_current_user_id(),
			'created_at'  => current_time( 'mysql' ),
		) );
		FW_Shop_Variants::forget( $before['product_id'] );
		self::after_change( $before, $after );
		/**
		 * Fires after a variant's stock changed.
		 *
		 * @param array  $variant The variant before the change.
		 * @param int    $after
		 * @param int    $delta
		 * @param string $reason
		 * @param string $ref
		 */
		do_action( 'unysonplus_shop_stock_changed', $before, $after, $delta, sanitize_key( $reason ), (string) $ref );
		return $after;
	}

	/**
	 * Set a variant's stock to a number (a count of the shelf).
	 *
	 * @return int|WP_Error
	 */
	public static function set( $variant_id, $qty, $reason = 'adjust', $note = '' ) {
		$v = FW_Shop_Variants::get( $variant_id );
		if ( ! $v ) {
			return new WP_Error( 'fw_shop_stock', 'No such variant.' );
		}
		return self::change( $variant_id, (int) $qty - $v['stock'], $reason, $note );
	}

	/** Mirror the product's "in stock" flag, and tell the owner once when a variant runs low. */
	private static function after_change( array $before, $after ) {
		global $wpdb;
		$meta = FW_Shop_Products::meta( $before['product_id'] );
		FW_Shop_Products::refresh_mirrors( $before['product_id'] );
		if ( empty( $meta['manage_stock'] ) ) {
			return;
		}
		$level = self::low_level( $meta );
		$t     = FW_Shop_Installer::table( 'variants' );
		if ( $after > $level ) {
			if ( $before['low_notified'] ) {
				$wpdb->update( $t, array( 'low_notified' => 0 ), array( 'id' => $before['id'] ) );
			}
			return;
		}
		if ( $before['low_notified'] || $before['stock'] <= $level ) {
			return; // already low before this change: said once
		}
		$wpdb->update( $t, array( 'low_notified' => 1 ), array( 'id' => $before['id'] ) );
		$variant          = $before;
		$variant['stock'] = $after;
		/**
		 * Fires once when a variant's stock falls to its "running low" level.
		 *
		 * @param array $variant
		 * @param int   $level
		 */
		do_action( 'unysonplus_shop_low_stock', $variant, $level );
		$to = trim( (string) FW_Shop_Settings::get( 'low_stock_email' ) );
		if ( '' === $to ) {
			return;
		}
		$name = get_the_title( $variant['product_id'] ) . ( $variant['attrs'] ? ' (' . FW_Shop_Variants::label( $variant ) . ')' : '' );
		$mail = array(
			'to'      => $to,
			'subject' => sprintf( $after <= 0 ? __( 'Out of stock: %s', 'fw' ) : __( 'Running low: %s', 'fw' ), $name ),
			'body'    => sprintf( __( "%1\$s has %2\$d left.\n\nSee the stock: %3\$s", 'fw' ), $name, max( 0, $after ), admin_url( 'admin.php?page=fw-shop-stock' ) ),
		);
		/** Filters the low-stock email ({ to, subject, body }); false sends nothing. */
		$mail = apply_filters( 'unysonplus_shop_low_stock_mail', $mail, $variant );
		if ( is_array( $mail ) ) {
			wp_mail( $mail['to'], $mail['subject'], $mail['body'] );
		}
	}

	/** @return int The "running low" level of a product. */
	public static function low_level( array $meta ) {
		return '' !== (string) $meta['low_stock'] ? max( 0, (int) $meta['low_stock'] ) : (int) FW_Shop_Settings::get( 'low_stock' );
	}

	/* ------------------------------------------------------------------ What can be bought */

	/** @var array variant id => qty held, read by prime_held() for this request (cleared by every hold change). */
	private static $held = array();

	/**
	 * Read what is held for many variants in one query, so held() needs none for them (a product
	 * with hundreds of variants, such as a seating plan, is read in two queries instead of hundreds).
	 *
	 * @param int[] $ids
	 */
	public static function prime_held( array $ids ) {
		global $wpdb;
		$ids = array_values( array_diff( array_filter( array_map( 'intval', $ids ) ), array_keys( self::$held ) ) );
		if ( count( $ids ) < 2 ) {
			return;
		}
		$t    = FW_Shop_Installer::table( 'holds' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT variant_id, SUM(qty) AS q FROM {$t} WHERE variant_id IN (" . implode( ',', $ids ) . ") AND expires_at > %s GROUP BY variant_id", current_time( 'mysql' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		foreach ( $ids as $id ) {
			self::$held[ $id ] = 0;
		}
		foreach ( (array) $rows as $r ) {
			self::$held[ (int) $r->variant_id ] = (int) $r->q;
		}
	}

	/** @return int How many of a variant are set aside for customers who are paying now. */
	public static function held( $variant_id ) {
		global $wpdb;
		if ( isset( self::$held[ (int) $variant_id ] ) ) {
			return self::$held[ (int) $variant_id ];
		}
		$t = FW_Shop_Installer::table( 'holds' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE( SUM(qty), 0 ) FROM {$t} WHERE variant_id = %d AND expires_at > %s", (int) $variant_id, current_time( 'mysql' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * @param array      $variant
	 * @param array|null $meta    The product's meta (read when not given).
	 *
	 * @return int|null How many can be bought now; null = no limit (stock is not counted).
	 */
	public static function available( array $variant, $meta = null ) {
		$meta = $meta ? $meta : FW_Shop_Products::meta( $variant['product_id'] );
		if ( empty( $meta['manage_stock'] ) ) {
			return null;
		}
		return max( 0, $variant['stock'] - self::held( $variant['id'] ) );
	}

	/**
	 * @param array      $variant
	 * @param array|null $meta
	 *
	 * @return string in | low | out | backorder
	 */
	public static function status( array $variant, $meta = null ) {
		$meta = $meta ? $meta : FW_Shop_Products::meta( $variant['product_id'] );
		if ( empty( $meta['manage_stock'] ) ) {
			return 'in';
		}
		$left = max( 0, $variant['stock'] - self::held( $variant['id'] ) );
		if ( $left <= 0 ) {
			return 'no' === $meta['backorders'] ? 'out' : 'backorder';
		}
		return $left <= self::low_level( $meta ) ? 'low' : 'in';
	}

	/**
	 * @param array $variant
	 * @param int   $qty
	 *
	 * @return true|WP_Error With a message for the customer.
	 */
	public static function can_buy( array $variant, $qty ) {
		$meta = FW_Shop_Products::meta( $variant['product_id'] );
		$qty  = max( 1, (int) $qty );
		if ( ! $variant['enabled'] ) {
			return new WP_Error( 'fw_shop_stock', __( 'That option is not available.', 'fw' ) );
		}
		$left = self::available( $variant, $meta );
		if ( null === $left || $left >= $qty || 'no' !== $meta['backorders'] ) {
			return true;
		}
		return new WP_Error( 'fw_shop_stock', $left > 0
			? sprintf( _n( 'Only %d is left.', 'Only %d are left.', $left, 'fw' ), $left )
			: __( 'Sorry, this is out of stock.', 'fw' ) );
	}

	/* ------------------------------------------------------------------ Holds */

	/**
	 * Set stock aside for someone who is paying. Asking again with the same token and variant
	 * replaces the earlier hold.
	 *
	 * @param int      $variant_id
	 * @param int      $qty
	 * @param string   $token   One per checkout.
	 * @param int|null $minutes Default: the "hold_minutes" setting.
	 *
	 * @return true|WP_Error
	 */
	public static function hold( $variant_id, $qty, $token, $minutes = null ) {
		global $wpdb;
		$variant_id = (int) $variant_id;
		$qty        = max( 1, (int) $qty );
		$token      = substr( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $token ), 0, 64 );
		if ( '' === $token ) {
			return new WP_Error( 'fw_shop_stock', 'A hold needs a token.' );
		}
		self::$held = array();
		$lock = 'fw_shop_hold_' . $variant_id;
		// One at a time per variant, so two customers cannot both be promised the last one.
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) );
		$t = FW_Shop_Installer::table( 'holds' );
		$wpdb->delete( $t, array( 'variant_id' => $variant_id, 'token' => $token ) );
		$variant = FW_Shop_Variants::get( $variant_id );
		$ok      = $variant ? self::can_buy( $variant, $qty ) : new WP_Error( 'fw_shop_stock', __( 'That option is not available.', 'fw' ) );
		if ( true === $ok ) {
			$minutes = null === $minutes ? (int) FW_Shop_Settings::get( 'hold_minutes' ) : max( 1, (int) $minutes );
			$now     = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
			$wpdb->insert( $t, array(
				'variant_id' => $variant_id,
				'qty'        => $qty,
				'token'      => $token,
				'expires_at' => gmdate( 'Y-m-d H:i:s', $now + $minutes * MINUTE_IN_SECONDS ),
				'created_at' => gmdate( 'Y-m-d H:i:s', $now ),
			) );
		}
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		FW_Shop_Products::forget(); // what is available just changed
		return $ok;
	}

	/** Give back everything held under a token. */
	public static function release( $token ) {
		global $wpdb;
		$wpdb->delete( FW_Shop_Installer::table( 'holds' ), array( 'token' => (string) $token ) );
		self::$held = array();
		FW_Shop_Products::forget();
	}

	/**
	 * The customer paid: each hold under the token becomes a sale. Safe to call twice (the
	 * holds are gone after the first).
	 *
	 * @param string $token
	 * @param string $ref   The order number, for the history.
	 *
	 * @return int How many variants were taken from stock.
	 */
	public static function commit( $token, $ref = '' ) {
		global $wpdb;
		$t    = FW_Shop_Installer::table( 'holds' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE token = %s", (string) $token ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$n    = 0;
		self::$held = array();
		foreach ( (array) $rows as $h ) {
			// Deleting first makes this the one request that takes the stock.
			if ( ! $wpdb->delete( $t, array( 'id' => (int) $h->id ) ) ) {
				continue;
			}
			$meta = ( $v = FW_Shop_Variants::get( (int) $h->variant_id ) ) ? FW_Shop_Products::meta( $v['product_id'] ) : null;
			if ( $meta && ! empty( $meta['manage_stock'] ) ) {
				self::change( (int) $h->variant_id, - (int) $h->qty, 'sale', '', $ref );
				$n++;
			}
		}
		FW_Shop_Products::forget();
		return $n;
	}

	/** Remove holds that ran out of time (hourly). */
	public static function cleanup() {
		global $wpdb;
		$t = FW_Shop_Installer::table( 'holds' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE expires_at <= %s", current_time( 'mysql' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		self::$held = array();
	}

	/* ------------------------------------------------------------------ History */

	/**
	 * @param array $args product_id, variant_id, reason, per_page, page
	 *
	 * @return array[] Newest first: { id, product_id, variant_id, change_qty, stock_after, reason, note, ref, user_id, created_at }
	 */
	public static function history( array $args = array() ) {
		global $wpdb;
		$t      = FW_Shop_Installer::table( 'stock_log' );
		$where  = array( '1=1' );
		$params = array();
		foreach ( array( 'product_id', 'variant_id' ) as $k ) {
			if ( ! empty( $args[ $k ] ) ) {
				$where[]  = "{$k} = %d";
				$params[] = (int) $args[ $k ];
			}
		}
		if ( ! empty( $args['reason'] ) ) {
			$where[]  = 'reason = %s';
			$params[] = sanitize_key( $args['reason'] );
		}
		$per      = max( 1, min( 500, (int) ( $args['per_page'] ?? 50 ) ) );
		$params[] = $per;
		$params[] = max( 0, ( (int) ( $args['page'] ?? 1 ) - 1 ) * $per );
		$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d OFFSET %d', $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$rows = (array) $rows;
		foreach ( $rows as $i => $r ) {
			foreach ( array( 'id', 'product_id', 'variant_id', 'change_qty', 'stock_after', 'user_id' ) as $k ) {
				$rows[ $i ][ $k ] = (int) $r[ $k ];
			}
		}
		return $rows;
	}
}
