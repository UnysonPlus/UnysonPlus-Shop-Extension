<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * The checkout: turn a cart into an order and get it paid through the shared Payments extension.
 *
 *     $r = FW_Shop_Checkout::place( array(
 *         'email' => 'ana@example.com', 'name' => 'Ana Cruz', 'phone' => '…',
 *         'address' => array( 'line1' => '…', 'city' => '…', 'postcode' => '…', 'country' => 'PH' ),
 *         'shipping_method' => '0-std', 'payment' => 'paymongo:gcash', 'note' => '', 'terms' => true,
 *     ) );
 *     // WP_Error (words for the customer), or
 *     // { order, status: 'redirect', redirect }       send the payer to the provider's page
 *     // { order, status: 'on_hold', instructions }    told how to pay (bank transfer)
 *     // { order, status: 'paid' }                     paid there and then, or nothing to pay
 *
 * Nothing the browser sends is trusted for money: the cart is priced again here, the delivery
 * method is looked up again for the address, the coupon is checked again, and the total that is
 * charged is the one worked out in this request.
 *
 * What happens to an order afterwards is decided by what Payments reports, never by the page the
 * payer lands on:
 *
 *   unysonplus_payments_waiting   → on_hold   (stock is taken: the money is on its way)
 *   unysonplus_payments_paid      → paid      (stock taken, downloads granted; nothing to ship → completed)
 *   unysonplus_payments_failed / _cancelled → cancelled (stock given back)
 *   unysonplus_payments_refunded  → the refunded amount; refunded in full → refunded
 *
 * While the payer is on the provider's page their items are HELD (FW_Shop_Stock::hold()), so two
 * people cannot both pay for the last one. The cart is emptied only once the order is paid or on
 * hold, so a payer who comes back without paying finds their cart as it was.
 */
class FW_Shop_Checkout {

	const SOURCE = 'shop';
	const CRON   = 'fw_shop_orders_cleanup';

	public static function init() {
		add_action( 'unysonplus_payments_waiting', array( __CLASS__, '_waiting' ) );
		add_action( 'unysonplus_payments_paid', array( __CLASS__, '_paid' ) );
		add_action( 'unysonplus_payments_failed', array( __CLASS__, '_not_paid' ) );
		add_action( 'unysonplus_payments_cancelled', array( __CLASS__, '_not_paid' ) );
		add_action( 'unysonplus_payments_refunded', array( __CLASS__, '_refunded' ), 10, 2 );
		add_action( 'unysonplus_shop_order_cancelled', array( __CLASS__, '_order_cancelled' ) );
		add_action( 'template_redirect', array( __CLASS__, '_cancel_return' ), 1 );
		add_action( self::CRON, array( __CLASS__, 'cleanup' ) );
		add_action( 'init', array( __CLASS__, '_schedule' ) );
		add_filter( 'unysonplus_payments_sources', array( __CLASS__, '_source_label' ) );
	}

	/** @internal */
	public static function _schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 1500, 'hourly', self::CRON );
		}
	}

	/** @internal */
	public static function _source_label( $sources ) {
		$sources[ self::SOURCE ] = __( 'Shop', 'fw' );
		return $sources;
	}

	/* ------------------------------------------------------------------ What the payer can choose */

	/**
	 * The ways to pay for an order.
	 *
	 * @param float  $total
	 * @param string $country
	 *
	 * @return array[] "gateway:method" => { gateway, method, label, description, delayed }
	 */
	public static function payment_methods( $total, $country = '' ) {
		if ( ! class_exists( 'FW_Payments' ) || $total <= 0 ) {
			return array();
		}
		return FW_Payments::methods( array( 'currency' => FW_Shop_Settings::currency(), 'country' => (string) $country, 'amount' => (float) $total ) );
	}

	/**
	 * Check what the buyer typed. Returns the cleaned values, or the first problem.
	 *
	 * @param array $in
	 * @param array $contents
	 *
	 * @return array|WP_Error { email, name, phone, address, note }
	 */
	public static function validate( array $in, array $contents ) {
		$email = sanitize_email( (string) ( $in['email'] ?? '' ) );
		$name  = trim( sanitize_text_field( (string) ( $in['name'] ?? '' ) ) );
		$a     = FW_Shop_Orders::clean_address( (array) ( $in['address'] ?? array() ) );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'email', __( 'Please give an email address: your receipt is sent there.', 'fw' ) );
		}
		if ( '' === $name ) {
			return new WP_Error( 'name', __( 'Please tell us your name.', 'fw' ) );
		}
		if ( '' === $a['country'] || ! isset( FW_Shop_Shipping::all_countries()[ $a['country'] ] ) ) {
			return new WP_Error( 'country', __( 'Please choose your country.', 'fw' ) );
		}
		if ( $contents['needs_shipping'] ) {
			if ( ! isset( FW_Shop_Shipping::countries()[ $a['country'] ] ) ) {
				return new WP_Error( 'country', __( 'Sorry, we do not deliver to that country.', 'fw' ) );
			}
			if ( '' === $a['line1'] ) {
				return new WP_Error( 'line1', __( 'Please give the address to deliver to.', 'fw' ) );
			}
			if ( '' === $a['city'] ) {
				return new WP_Error( 'city', __( 'Please give the town or city.', 'fw' ) );
			}
		}
		return array(
			'email'   => $email,
			'name'    => substr( $name, 0, 190 ),
			'phone'   => substr( sanitize_text_field( (string) ( $in['phone'] ?? '' ) ), 0, 60 ),
			'address' => $a,
			'note'    => substr( sanitize_textarea_field( (string) ( $in['note'] ?? '' ) ), 0, 2000 ),
		);
	}

	/* ------------------------------------------------------------------ Placing an order */

	/**
	 * @param array $in See the class comment. Also create_account (bool).
	 *
	 * @return array|WP_Error
	 */
	public static function place( array $in ) {
		if ( ! FW_Shop_Settings::selling() ) {
			return new WP_Error( 'fw_shop_checkout', __( 'This shop is not taking orders at the moment.', 'fw' ) );
		}
		$contents = FW_Shop_Cart::contents();
		if ( ! $contents['lines'] ) {
			return new WP_Error( 'cart', __( 'Your cart is empty.', 'fw' ) );
		}
		if ( $contents['notices'] ) {
			// The cart was just corrected (something sold out): the buyer must see it before paying.
			return new WP_Error( 'cart', implode( ' ', $contents['notices'] ) . ' ' . __( 'Please check your order and try again.', 'fw' ) );
		}
		if ( 'no' === FW_Shop_Settings::get( 'guest_checkout' ) && ! is_user_logged_in() ) {
			return new WP_Error( 'account', __( 'Please log in to place an order.', 'fw' ) );
		}
		$who = self::validate( $in, $contents );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		if ( '' !== (string) FW_Shop_Settings::get( 'terms_url' ) && empty( $in['terms'] ) ) {
			return new WP_Error( 'terms', __( 'Please agree to the terms to place your order.', 'fw' ) );
		}

		$totals = FW_Shop_Cart::totals( $contents, array( 'address' => $who['address'], 'shipping_method' => (string) ( $in['shipping_method'] ?? '' ), 'email' => $who['email'] ) );
		if ( '' !== $totals['shipping_error'] ) {
			return new WP_Error( 'shipping', $totals['shipping_error'] );
		}
		if ( '' !== $totals['coupon_error'] ) {
			return new WP_Error( 'coupon', sprintf( __( 'Your discount code no longer works (%s). Please remove it and try again.', 'fw' ), rtrim( $totals['coupon_error'], '.' ) ) );
		}
		if ( $contents['needs_shipping'] && $totals['methods'] && (string) ( $in['shipping_method'] ?? '' ) !== $totals['shipping_method'] && '' !== (string) ( $in['shipping_method'] ?? '' ) ) {
			return new WP_Error( 'shipping', __( 'That delivery choice is not available for this address. Please choose another.', 'fw' ) );
		}

		/* How it will be paid */
		$gateway = '';
		$method  = '';
		if ( $totals['total'] > 0 ) {
			$offered = self::payment_methods( $totals['total'], $who['address']['country'] );
			$chosen  = (string) ( $in['payment'] ?? '' );
			if ( ! $offered ) {
				return new WP_Error( 'payment', __( 'Sorry, payments cannot be taken right now. Please try again later.', 'fw' ) );
			}
			if ( ! isset( $offered[ $chosen ] ) ) {
				return new WP_Error( 'payment', __( 'Please choose how you would like to pay.', 'fw' ) );
			}
			$gateway = $offered[ $chosen ]['gateway'];
			$method  = $offered[ $chosen ]['method'];
		}

		/* An account, when asked for */
		$user_id = get_current_user_id();
		if ( ! $user_id && ! empty( $in['create_account'] ) && ! email_exists( $who['email'] ) ) {
			$user_id = self::create_account( $who );
		}

		/* The order */
		$items = array();
		$names = array();
		foreach ( $contents['lines'] as $l ) {
			$items[] = array( 'product_id' => $l['product_id'], 'variant_id' => $l['variant_id'], 'name' => $l['name'], 'variant' => $l['variant'], 'sku' => $l['sku'], 'type' => $l['type'], 'qty' => $l['qty'], 'price' => $l['price'], 'total' => $l['total'], 'weight' => $l['weight'], 'addons' => $l['addons'] );
			$names[] = $l['name'] . ( $l['qty'] > 1 ? ' × ' . $l['qty'] : '' );
		}
		$cart_row = FW_Shop_Cart::row_id();
		$order_id = FW_Shop_Orders::create( array(
			'currency'        => $totals['currency'],
			'subtotal'        => $totals['subtotal'],
			'discount'        => $totals['discount'],
			'shipping'        => $totals['shipping'],
			'tax'             => $totals['tax'],
			'total'           => $totals['total'],
			'coupon'          => $totals['coupon'],
			'user_id'         => (int) $user_id,
			'email'           => $who['email'],
			'name'            => $who['name'],
			'phone'           => $who['phone'],
			'address'         => $who['address'],
			'shipping_method' => $totals['shipping_method'],
			'shipping_label'  => $totals['shipping_label'],
			'gateway'         => $gateway,
			'method'          => $method,
			'note'            => $who['note'],
			'meta'            => array( 'cart' => $cart_row, 'tax_label' => $totals['tax_label'], 'tax_included' => $totals['tax_included'], 'coupon_label' => $totals['coupon_label'] ),
		), $items );
		if ( is_wp_error( $order_id ) ) {
			return $order_id;
		}
		$order = FW_Shop_Orders::get( $order_id );

		/* Set the items aside while the payer pays: per variant, the items and what their add-ons draw on. */
		foreach ( FW_Shop_Addons::stock_needs( $order['items'] ) as $vid => $qty ) {
			$held = FW_Shop_Stock::hold( $vid, $qty, $order['order_key'] );
			if ( is_wp_error( $held ) ) {
				$v    = FW_Shop_Variants::get( $vid );
				$name = $v ? trim( get_the_title( $v['product_id'] ) . ' ' . FW_Shop_Variants::label( $v ) ) : '';
				FW_Shop_Stock::release( $order['order_key'] );
				FW_Shop_Orders::move( $order_id, array( 'pending' ), 'cancelled', 'Out of stock at checkout: ' . $name );
				return new WP_Error( 'stock', sprintf( __( '%1$s: %2$s', 'fw' ), $name, $held->get_error_message() ) );
			}
		}

		/* Nothing to pay (a free product, or a code that covers it all). */
		if ( $totals['total'] <= 0 ) {
			self::mark_paid( $order_id, 'Nothing to pay.' );
			return array( 'order' => FW_Shop_Orders::get( $order_id ), 'status' => 'paid' );
		}

		$lines = array();
		foreach ( $order['items'] as $i ) {
			$label   = $i['name'] . ( '' !== $i['variant'] ? ' (' . $i['variant'] . ')' : '' ) . ( ! empty( $i['addons']['text'] ) ? ' - ' . $i['addons']['text'] : '' );
			$lines[] = array( 'label' => mb_substr( $label, 0, 250 ), 'amount' => $i['price'], 'quantity' => $i['qty'] );
		}
		if ( $order['shipping'] > 0 ) {
			$lines[] = array( 'label' => '' !== $order['shipping_label'] ? $order['shipping_label'] : __( 'Delivery', 'fw' ), 'amount' => $order['shipping'], 'quantity' => 1 );
		}
		$r = FW_Payments::charge( array(
			'source'       => self::SOURCE,
			'source_id'    => $order_id,
			'reference'    => $order['number'],
			'amount'       => $order['total'],
			'tax'          => $order['tax'],
			'currency'     => $order['currency'],
			'description'  => substr( sprintf( __( 'Order %1$s: %2$s', 'fw' ), $order['number'], implode( ', ', $names ) ), 0, 250 ),
			'line_items'   => $lines,
			'customer'     => array( 'user_id' => (int) $user_id, 'email' => $order['email'], 'name' => $order['name'], 'country' => $order['address']['country'] ),
			'coupon'       => $order['coupon'],
			'discount'     => $order['discount'],
			'coupon_items' => $totals['coupon_items'],
			'gateway'      => $gateway,
			'method'       => $method,
			'urls'         => array( 'success' => FW_Shop_Orders::url( $order ), 'cancel' => add_query_arg( array( 'fw_order_cancel' => $order['number'], 'key' => $order['order_key'] ), FW_Shop_Cart::checkout_url() ) ),
			'meta'         => array( 'address' => FW_Shop_Orders::address_text( $order['address'] ), 'tax_label' => preg_replace( '/\s[\d.]+%$/', '', $totals['tax_label'] ) ),
		) );
		if ( is_wp_error( $r ) ) {
			// The charge's own failure hook has already cancelled the order and freed the stock.
			FW_Shop_Stock::release( $order['order_key'] );
			FW_Shop_Orders::move( $order_id, array( 'pending' ), 'cancelled', $r->get_error_message() );
			return $r;
		}
		FW_Shop_Orders::update( $order_id, array( 'charge_id' => (int) $r['id'] ) );
		$order = FW_Shop_Orders::get( $order_id );
		if ( ! empty( $r['redirect'] ) ) {
			return array( 'order' => $order, 'status' => 'redirect', 'redirect' => (string) $r['redirect'] );
		}
		if ( 'waiting' === $r['status'] ) {
			return array( 'order' => $order, 'status' => 'on_hold', 'instructions' => (string) ( $r['instructions'] ?? '' ) );
		}
		return array( 'order' => $order, 'status' => 'paid' );
	}

	/** Make an account for a buyer who asked for one; they get WordPress's "set your password" email. */
	private static function create_account( array $who ) {
		$login = sanitize_user( current( explode( '@', $who['email'] ) ), true );
		$login = '' !== $login ? $login : 'customer';
		$base  = $login;
		$n     = 1;
		while ( username_exists( $login ) ) {
			$login = $base . ( ++$n );
		}
		$parts = preg_split( '/\s+/', $who['name'], 2 );
		$id    = wp_insert_user( array(
			'user_login'   => $login,
			'user_email'   => $who['email'],
			'user_pass'    => wp_generate_password( 24 ),
			'display_name' => $who['name'],
			'first_name'   => (string) $parts[0],
			'last_name'    => (string) ( $parts[1] ?? '' ),
			/** The role of an account made at checkout. */
			'role'         => (string) apply_filters( 'unysonplus_shop_customer_role', get_option( 'default_role', 'subscriber' ) ),
		) );
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		wp_new_user_notification( $id, null, 'user' );
		return (int) $id;
	}

	/* ------------------------------------------------------------------ Stock and downloads */

	/** Take an order's items from stock, once. */
	public static function take_stock( array $order ) {
		global $wpdb;
		$t = FW_Shop_Installer::table( 'orders' );
		// One request wins this UPDATE, so the stock is taken once however often this is called.
		if ( ! $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET stock_taken = 1 WHERE id = %d AND stock_taken = 0", $order['id'] ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
			return;
		}
		FW_Shop_Stock::release( $order['order_key'] ); // the hold becomes a sale
		foreach ( FW_Shop_Addons::stock_needs( $order['items'] ) as $vid => $qty ) {
			$v = FW_Shop_Variants::get( $vid );
			if ( $v && ! empty( FW_Shop_Products::meta( $v['product_id'] )['manage_stock'] ) ) {
				FW_Shop_Stock::change( $vid, - $qty, 'sale', '', $order['number'] );
			}
		}
	}

	/** Put an order's items back, once (it was cancelled before being sent). */
	public static function give_back_stock( array $order ) {
		global $wpdb;
		$t = FW_Shop_Installer::table( 'orders' );
		FW_Shop_Stock::release( $order['order_key'] );
		if ( ! $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET stock_taken = 0 WHERE id = %d AND stock_taken = 1", $order['id'] ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL
			return;
		}
		foreach ( FW_Shop_Addons::stock_needs( $order['items'] ) as $vid => $qty ) {
			$v = FW_Shop_Variants::get( $vid );
			if ( $v && ! empty( FW_Shop_Products::meta( $v['product_id'] )['manage_stock'] ) ) {
				FW_Shop_Stock::change( $vid, $qty, 'refund', '', $order['number'] );
			}
		}
	}

	/** Give the buyer the right to download what they bought. */
	private static function grant_downloads( array $order ) {
		foreach ( $order['items'] as $i ) {
			if ( '' !== $i['download_token'] || ! FW_Shop_Products::meta( $i['product_id'] )['files'] ) {
				continue;
			}
			$token = FW_Shop_Files::grant( $i['product_id'], array( 'email' => $order['email'], 'user_id' => $order['user_id'], 'ref' => $order['number'] ) );
			if ( ! is_wp_error( $token ) ) {
				FW_Shop_Orders::set_item_token( $i['id'], $token );
			}
		}
	}

	/** Empty the cart an order was made from. */
	private static function empty_cart( array $order ) {
		global $wpdb;
		$id = (int) ( $order['meta']['cart'] ?? 0 );
		if ( $id ) {
			$wpdb->update( FW_Shop_Installer::table( 'carts' ), array( 'items' => '{}', 'coupon' => '', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
			FW_Shop_Cart::forget();
		}
	}

	/**
	 * An order is paid (reported by Payments, or there was nothing to pay).
	 *
	 * @param int    $order_id
	 * @param string $note
	 */
	public static function mark_paid( $order_id, $note = '' ) {
		$order = FW_Shop_Orders::get( $order_id );
		if ( ! $order ) {
			return;
		}
		self::take_stock( $order );
		self::empty_cart( $order );
		self::grant_downloads( $order );
		// A payment that arrives after the order was given up on still counts.
		if ( FW_Shop_Orders::move( $order_id, array( 'pending', 'on_hold', 'cancelled' ), 'paid', $note ) ) {
			$order = FW_Shop_Orders::get( $order_id );
			if ( ! $order['needs_ship'] ) {
				FW_Shop_Orders::move( $order_id, array( 'paid' ), 'completed', 'Nothing to ship.' );
			}
		}
	}

	/* ------------------------------------------------------------------ Hearing from Payments */

	/** The order a charge pays for. */
	private static function order_of( $charge ) {
		if ( ! is_array( $charge ) || self::SOURCE !== $charge['source'] ) {
			return null;
		}
		$order = FW_Shop_Orders::get( (int) $charge['source_id'] );
		// An order knows its charge once the payment was started; until then the number ties them.
		return $order && ( $order['charge_id'] === (int) $charge['id'] || ( ! $order['charge_id'] && $order['number'] === $charge['reference'] ) ) ? $order : null;
	}

	/** @internal Told how to pay; the money comes later. */
	public static function _waiting( $charge ) {
		$order = self::order_of( $charge );
		if ( ! $order ) {
			return;
		}
		FW_Shop_Orders::update( $order['id'], array( 'charge_id' => (int) $charge['id'] ) );
		self::take_stock( $order );
		self::empty_cart( $order );
		FW_Shop_Orders::move( $order['id'], array( 'pending' ), 'on_hold', 'Waiting for the payment.' );
	}

	/** @internal */
	public static function _paid( $charge ) {
		$order = self::order_of( $charge );
		if ( ! $order ) {
			return;
		}
		FW_Shop_Orders::update( $order['id'], array( 'charge_id' => (int) $charge['id'] ) );
		self::mark_paid( $order['id'], 'Payment received.' );
	}

	/** @internal The payment failed, or the payer gave up. */
	public static function _not_paid( $charge ) {
		$order = self::order_of( $charge );
		if ( $order ) {
			FW_Shop_Orders::move( $order['id'], array( 'pending', 'on_hold' ), 'cancelled', 'failed' === $charge['status'] ? 'The payment failed.' : 'The payment was not completed.' );
		}
	}

	/** @internal Any way an order is cancelled: its stock goes back, its downloads stop. */
	public static function _order_cancelled( $order ) {
		self::give_back_stock( $order );
		foreach ( $order['items'] as $i ) {
			if ( '' !== $i['download_token'] ) {
				FW_Shop_Files::revoke( $i['download_token'] );
			}
		}
	}

	/** @internal Money went back. */
	public static function _refunded( $charge, $amount ) {
		$order = self::order_of( $charge );
		if ( ! $order ) {
			return;
		}
		FW_Shop_Orders::update( $order['id'], array( 'refunded' => (float) $charge['refunded'] ) );
		FW_Shop_Orders::log( $order['id'], 'refund', FW_Shop_Settings::money( $amount, $order['currency'] ) );
		if ( 'refunded' === $charge['status'] ) {
			if ( FW_Shop_Orders::move( $order['id'], FW_Shop_Orders::paid_statuses(), 'refunded', 'Refunded in full.' ) ) {
				foreach ( $order['items'] as $i ) {
					if ( '' !== $i['download_token'] ) {
						FW_Shop_Files::revoke( $i['download_token'] );
					}
				}
			}
		}
		/**
		 * Fires after money was given back on an order.
		 *
		 * @param array $order
		 * @param float $amount
		 */
		do_action( 'unysonplus_shop_order_refund', FW_Shop_Orders::get( $order['id'] ), (float) $amount );
	}

	/**
	 * @internal The payer came back from the provider's page without paying:
	 *           ?fw_order_cancel=NUMBER&key=KEY. The payment is cancelled, the cart is as it was.
	 */
	public static function _cancel_return() {
		if ( empty( $_GET['fw_order_cancel'] ) || empty( $_GET['key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$order = FW_Shop_Orders::find_by_key( sanitize_text_field( wp_unslash( $_GET['fw_order_cancel'] ) ), sanitize_text_field( wp_unslash( $_GET['key'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $order || 'pending' !== $order['status'] ) {
			return;
		}
		if ( $order['charge_id'] && class_exists( 'FW_Payments' ) ) {
			FW_Payments::cancelled( $order['charge_id'], 'The payer came back without paying.' );
		}
		FW_Shop_Orders::move( $order['id'], array( 'pending' ), 'cancelled', 'The payment was not completed.' );
	}

	/** Hourly: give up on checkouts that were started and never paid. */
	public static function cleanup() {
		global $wpdb;
		$t    = FW_Shop_Installer::table( 'orders' );
		$old  = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( (int) FW_Shop_Settings::get( 'hold_minutes' ) + 60 ) * MINUTE_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, charge_id FROM {$t} WHERE status = 'pending' AND created_at < %s LIMIT 200", $old ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		foreach ( (array) $rows as $r ) {
			if ( (int) $r->charge_id && class_exists( 'FW_Payments' ) ) {
				FW_Payments::cancelled( (int) $r->charge_id, 'The checkout was never finished.' );
			}
			FW_Shop_Orders::move( (int) $r->id, array( 'pending' ), 'cancelled', 'The checkout was never finished.' );
		}
		return count( (array) $rows );
	}

	/* ------------------------------------------------------------------ Switching selling on */

	/**
	 * Start selling: switch the shared Payments extension on, and make the Cart and Checkout
	 * pages when the shop has none.
	 *
	 * @return true|WP_Error
	 */
	public static function start_selling() {
		if ( function_exists( 'fw_ext_ensure_active' ) ) {
			$r = fw_ext_ensure_active( 'payments' );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
		}
		$set = array( 'selling' => 1 );
		foreach ( array( 'cart_page' => array( __( 'Cart', 'fw' ), 'shop_cart' ), 'checkout_page' => array( __( 'Checkout', 'fw' ), 'shop_checkout' ) ) as $key => $page ) {
			$id = (int) FW_Shop_Settings::get( $key );
			if ( $id && get_post( $id ) && 'trash' !== get_post_status( $id ) ) {
				continue;
			}
			// A page that already holds the element (made before, or by hand) is used again.
			$have = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 's' => '[' . $page[1], 'search_columns' => array( 'post_content' ), 'posts_per_page' => 1, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids' ) );
			$new  = $have ? (int) $have[0] : self::make_page( $page[0], $page[1] );
			if ( $new ) {
				$set[ $key ] = (int) $new;
			}
		}
		FW_Shop_Settings::save( $set );
		return true;
	}

	/**
	 * A page holding a heading and one element, stored the way the page builder stores it (the
	 * post row first, then the builder's json and its "active" flag, with no render in between),
	 * so it opens in the builder like any page made by hand. Without the builder the element's
	 * shortcode is simply the page's content.
	 *
	 * @param string $title
	 * @param string $tag shop_cart | shop_checkout
	 *
	 * @return int 0 when the page could not be made.
	 */
	private static function make_page( $title, $tag ) {
		global $wpdb;
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => '[' . $tag . ']', 'comment_status' => 'closed' ) );
		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}
		$shortcodes = function_exists( 'fw_ext' ) ? fw_ext( 'shortcodes' ) : null;
		$builder    = function_exists( 'fw' ) ? fw()->backend->option_type( 'page-builder' ) : null;
		if ( ! $shortcodes || ! $builder || ! method_exists( $builder, 'json_to_shortcodes' ) || ! $shortcodes->get_shortcode( $tag ) ) {
			return (int) $id;
		}
		$atts  = function ( $name, array $over = array() ) use ( $shortcodes ) {
			$sc = $shortcodes->get_shortcode( $name );
			$d  = $sc ? fw_get_options_values_from_input( $sc->get_options(), array() ) : array();
			return (object) array_merge( is_array( $d ) ? $d : array(), $over );
		};
		$items = array();
		if ( $shortcodes->get_shortcode( 'special_heading' ) ) {
			$items[] = array( 'type' => 'simple', 'shortcode' => 'special_heading', '_items' => array(), 'atts' => $atts( 'special_heading', array( 'title' => $title, 'heading' => 'h1' ) ) );
		}
		$items[] = array( 'type' => 'simple', 'shortcode' => $tag, '_items' => array(), 'atts' => $atts( $tag ) );
		$json    = wp_json_encode( array( array( 'type' => 'section', 'atts' => (object) array(), '_items' => array( array( 'type' => 'column', 'width' => '1_1', 'atts' => (object) array(), '_items' => $items ) ) ) ) );
		$wpdb->update( $wpdb->posts, array( 'post_content' => $builder->json_to_shortcodes( $json ) ), array( 'ID' => $id ) );
		clean_post_cache( $id );
		update_post_meta( $id, 'fw:opt:ext:pb:page-builder:json', wp_slash( $json ) );
		update_post_meta( $id, 'fw:opt:ext:pb:page-builder:builder_active', true );
		$fw                 = get_post_meta( $id, 'fw_options', true );
		$fw                 = is_array( $fw ) ? $fw : array();
		$fw['page-builder'] = array( 'json' => $json, 'builder_active' => true );
		update_post_meta( $id, 'fw_options', wp_slash( $fw ) );
		return (int) $id;
	}

	/** Go back to catalog mode. Orders, the pages and Payments stay. */
	public static function stop_selling() {
		FW_Shop_Settings::save( array( 'selling' => 0 ) );
	}
}
