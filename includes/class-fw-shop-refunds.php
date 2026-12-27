<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Refunds made from an order: which items (and how many), the delivery, how much, whether the
 * items go back into stock, and why.
 *
 *     FW_Shop_Refunds::make( $order_id, array(
 *         'items'    => array( 812 => 1 ),   // order item id => quantity
 *         'shipping' => true,                // give the delivery back too
 *         'amount'   => null,                // null = the suggested amount
 *         'restock'  => true,
 *         'reason'   => 'Arrived damaged',
 *         'online'   => true,                // through the provider when it can; false = only record it
 *     ) );
 *
 * The money moves through Payments (FW_Payments::refund), whose `unysonplus_payments_refunded`
 * reaches the order through FW_Shop_Checkout::_refunded() → applied(). An order with no payment
 * record (marked as paid by hand) is updated here directly. Each refund made here is kept in the
 * order's meta `refunds`; a refund made in Payments itself changes only the refunded amount.
 */
class FW_Shop_Refunds {

	/** @var array|null The refund being made right now, for the history line and the email. */
	public static $current = null;

	/** @return array item id => quantity already refunded */
	public static function refunded_qty( array $order ) {
		$out = array();
		foreach ( (array) ( $order['meta']['refunds'] ?? array() ) as $r ) {
			foreach ( (array) ( $r['items'] ?? array() ) as $iid => $q ) {
				$out[ (int) $iid ] = (int) ( $out[ (int) $iid ] ?? 0 ) + (int) $q;
			}
		}
		return $out;
	}

	/** @return array item id => quantity already put back into stock by a refund */
	public static function restocked_qty( array $order ) {
		return array_map( 'intval', (array) ( $order['meta']['restocked'] ?? array() ) );
	}

	/** @return float The delivery not given back yet. */
	public static function shipping_left( array $order ) {
		$done = 0.0;
		foreach ( (array) ( $order['meta']['refunds'] ?? array() ) as $r ) {
			$done += (float) ( $r['shipping'] ?? 0 );
		}
		return max( 0, self::round( $order['shipping'] - $done, $order ) );
	}

	/** @return float What can still be refunded. */
	public static function left( array $order ) {
		return max( 0, self::round( $order['total'] - $order['refunded'], $order ) );
	}

	/** @return bool The order was paid and some money is left to give back. */
	public static function can_refund( array $order ) {
		return in_array( $order['status'], FW_Shop_Orders::paid_statuses(), true ) && self::left( $order ) > 0;
	}

	/** @return string The provider's name when it can give the money back itself, '' when it cannot. */
	public static function online_by( array $order ) {
		if ( ! $order['charge_id'] || ! class_exists( 'FW_Payments' ) || ! class_exists( 'FW_Payments_Gateways' ) ) {
			return '';
		}
		$charge = FW_Payments::get( $order['charge_id'] );
		$g      = $charge ? FW_Payments_Gateways::get( $charge['gateway'] ) : null;
		return $g && $g->refunds_online() ? (string) $g->title() : '';
	}

	/**
	 * What a refund of these items (and the delivery) is worth: each item's share of the
	 * subtotal after the discount, the delivery, and the tax when it was added on top. Never
	 * more than what is left.
	 *
	 * @param array      $order
	 * @param array      $qty      item id => quantity
	 * @param bool|float $shipping true = all the delivery left, or an amount
	 *
	 * @return float
	 */
	public static function suggest( array $order, array $qty, $shipping = false ) {
		$goods = 0.0;
		foreach ( $order['items'] as $i ) {
			$n = min( (int) ( $qty[ $i['id'] ] ?? 0 ), (int) $i['qty'] );
			if ( $n > 0 && $i['qty'] > 0 ) {
				$goods += $i['total'] / $i['qty'] * $n;
			}
		}
		if ( $order['subtotal'] > 0 && $order['discount'] > 0 ) {
			$goods *= max( 0, $order['subtotal'] - $order['discount'] ) / $order['subtotal'];
		}
		$ship   = true === $shipping ? self::shipping_left( $order ) : min( self::shipping_left( $order ), max( 0, (float) $shipping ) );
		$amount = $goods + $ship;
		$base   = $order['subtotal'] - $order['discount'] + $order['shipping'];
		if ( $order['tax'] > 0 && empty( $order['meta']['tax_included'] ) && $base > 0 ) {
			$amount += $order['tax'] * $amount / $base;
		}
		return min( self::left( $order ), self::round( $amount, $order ) );
	}

	/**
	 * Give money back on an order.
	 *
	 * @param int   $order_id
	 * @param array $args items, shipping, amount, restock, reason, online (see the class comment)
	 *
	 * @return true|WP_Error
	 */
	public static function make( $order_id, array $args ) {
		$order = FW_Shop_Orders::get( $order_id );
		if ( ! $order || ! self::can_refund( $order ) ) {
			return new WP_Error( 'fw_shop_refund', __( 'This order has nothing left to refund.', 'fw' ) );
		}
		$done  = self::refunded_qty( $order );
		$items = array();
		foreach ( $order['items'] as $i ) {
			$n = min( max( 0, (int) ( $args['items'][ $i['id'] ] ?? 0 ) ), $i['qty'] - (int) ( $done[ $i['id'] ] ?? 0 ) );
			if ( $n > 0 ) {
				$items[ $i['id'] ] = $n;
			}
		}
		$ship   = ! empty( $args['shipping'] ) ? ( true === $args['shipping'] ? self::shipping_left( $order ) : min( self::shipping_left( $order ), max( 0, (float) $args['shipping'] ) ) ) : 0.0;
		$amount = isset( $args['amount'] ) && null !== $args['amount'] && '' !== $args['amount'] ? self::round( $args['amount'], $order ) : self::suggest( $order, $items, $ship );
		$left   = self::left( $order );
		if ( $amount <= 0 ) {
			return new WP_Error( 'fw_shop_refund', __( 'Choose what to refund, or type an amount.', 'fw' ) );
		}
		if ( $amount > $left ) {
			return new WP_Error( 'fw_shop_refund', sprintf( __( 'The most that can be refunded is %s.', 'fw' ), FW_Shop_Settings::money( $left, $order['currency'] ) ) );
		}
		$reason = substr( sanitize_text_field( (string) ( $args['reason'] ?? '' ) ), 0, 190 );
		$online = ! isset( $args['online'] ) || $args['online'];
		$by     = $online ? self::online_by( $order ) : '';

		self::$current = array( 'items' => $items, 'shipping' => $ship, 'reason' => $reason, 'amount' => $amount );
		if ( $order['charge_id'] && class_exists( 'FW_Payments' ) && FW_Payments::get( $order['charge_id'] ) ) {
			$r = FW_Payments::refund( $order['charge_id'], $amount, array( 'online' => $online, 'note' => '' !== $reason ? $reason : 'Refunded from the shop order.' ) );
			if ( is_wp_error( $r ) ) {
				self::$current = null;
				return $r;
			}
		} else {
			// No payment record (the order was marked as paid by hand): the shop keeps the sum itself.
			$total = self::round( $order['refunded'] + $amount, $order );
			self::applied( $order, $total, $amount, $total + 0.00005 >= $order['total'] );
		}

		$now  = FW_Shop_Orders::get( $order_id );
		$list = (array) ( $now['meta']['refunds'] ?? array() );
		$back = array();
		if ( ! empty( $args['restock'] ) && $items && $now['stock_taken'] ) {
			$back = self::restock( $now, $items, $reason );
		}
		$list[] = array(
			'at'       => current_time( 'mysql' ),
			'by'       => get_current_user_id(),
			'amount'   => $amount,
			'items'    => $items,
			'shipping' => $ship,
			'restock'  => (bool) $back,
			'reason'   => $reason,
			'how'      => '' !== $by ? 'online' : 'recorded',
		);
		$restocked = self::restocked_qty( $now );
		foreach ( $back as $iid => $n ) {
			$restocked[ $iid ] = (int) ( $restocked[ $iid ] ?? 0 ) + $n;
		}
		FW_Shop_Orders::update( $order_id, array( 'meta' => array( 'refunds' => $list, 'restocked' => $restocked ) ) );

		// A download refunded in full stops working.
		$all = self::refunded_qty( array( 'meta' => array( 'refunds' => $list ) ) );
		foreach ( $now['items'] as $i ) {
			if ( '' !== $i['download_token'] && (int) ( $all[ $i['id'] ] ?? 0 ) >= $i['qty'] ) {
				FW_Shop_Files::revoke( $i['download_token'] );
			}
		}
		self::$current = null;
		return true;
	}

	/**
	 * Money went back on an order: the refunded sum, the history, the status and the email.
	 *
	 * @param array $order
	 * @param float $total  Refunded so far, this refund included.
	 * @param float $amount This refund.
	 * @param bool  $full   Everything was given back.
	 */
	public static function applied( array $order, $total, $amount, $full ) {
		FW_Shop_Orders::update( $order['id'], array( 'refunded' => (float) $total ) );
		FW_Shop_Orders::log( $order['id'], 'refund', self::history_line( $order, (float) $amount ) );
		if ( $full && FW_Shop_Orders::move( $order['id'], FW_Shop_Orders::paid_statuses(), 'refunded', 'Refunded in full.' ) ) {
			foreach ( $order['items'] as $i ) {
				if ( '' !== $i['download_token'] ) {
					FW_Shop_Files::revoke( $i['download_token'] );
				}
			}
		}
		/**
		 * Fires after money was given back on an order. FW_Shop_Refunds::$current holds the items,
		 * delivery and reason when the refund was made from the order screen (null otherwise).
		 *
		 * @param array $order
		 * @param float $amount
		 */
		do_action( 'unysonplus_shop_order_refund', FW_Shop_Orders::get( $order['id'] ), (float) $amount );
	}

	/** "£9.00: 2 × The Original, delivery. Arrived damaged" */
	private static function history_line( array $order, $amount ) {
		$line = FW_Shop_Settings::money( $amount, $order['currency'] );
		$what = self::$current ? self::describe( $order, self::$current['items'], self::$current['shipping'] ) : '';
		if ( '' !== $what ) {
			$line .= ': ' . $what;
		}
		if ( self::$current && '' !== self::$current['reason'] ) {
			$line .= '. ' . self::$current['reason'];
		}
		return $line;
	}

	/** @return string "2 × The Original, 1 × Cookies & Cream, delivery" */
	public static function describe( array $order, array $items, $shipping ) {
		$parts = array();
		foreach ( $order['items'] as $i ) {
			if ( ! empty( $items[ $i['id'] ] ) ) {
				$parts[] = sprintf( '%d × %s', (int) $items[ $i['id'] ], wp_specialchars_decode( $i['name'] . ( '' !== $i['variant'] ? ' (' . $i['variant'] . ')' : '' ), ENT_QUOTES ) );
			}
		}
		if ( $shipping > 0 ) {
			$parts[] = __( 'delivery', 'fw' );
		}
		return implode( ', ', $parts );
	}

	/** Put refunded items (and their add-ons) back into stock. @return array item id => quantity */
	private static function restock( array $order, array $items, $reason ) {
		$done  = self::restocked_qty( $order );
		$lines = array();
		$back  = array();
		foreach ( $order['items'] as $i ) {
			$n = min( (int) ( $items[ $i['id'] ] ?? 0 ), $i['qty'] - (int) ( $done[ $i['id'] ] ?? 0 ) );
			if ( $n > 0 ) {
				$lines[]           = array( 'qty' => $n ) + $i;
				$back[ $i['id'] ] = $n;
			}
		}
		foreach ( FW_Shop_Addons::stock_needs( $lines ) as $vid => $qty ) {
			$v = FW_Shop_Variants::get( $vid );
			if ( $v && ! empty( FW_Shop_Products::meta( $v['product_id'] )['manage_stock'] ) ) {
				FW_Shop_Stock::change( $vid, $qty, 'returned', $reason, $order['number'] );
			}
		}
		return $back;
	}

	private static function round( $amount, array $order ) {
		return round( (float) $amount, FW_Shop_Settings::decimals( $order['currency'] ) );
	}
}
