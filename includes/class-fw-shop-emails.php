<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * What the buyer and the shop are told about an order. Each email follows an order's status
 * (the hooks FW_Shop_Orders::move() fires), so it is sent once however the status was reached.
 *
 *   to the buyer   how_to_pay (waiting for a transfer), receipt (paid), shipped, cancelled, refunded
 *   to the shop    new_order (once per order, when it is paid or waiting for its payment)
 *
 *     add_filter( 'unysonplus_shop_email', function ( $mail, $type, $order ) {
 *         return 'shipped' === $type ? false : $mail;      // false: do not send
 *     }, 10, 3 );
 *
 * Emails go out through wp_mail(), so the Mailer extension (or any SMTP plugin) delivers them.
 */
class FW_Shop_Emails {

	public static function init() {
		add_action( 'unysonplus_shop_order_on_hold', array( __CLASS__, '_on_hold' ) );
		add_action( 'unysonplus_shop_order_paid', array( __CLASS__, '_paid' ) );
		add_action( 'unysonplus_shop_order_shipped', array( __CLASS__, '_shipped' ) );
		add_action( 'unysonplus_shop_order_status', array( __CLASS__, '_status' ), 10, 2 );
		add_action( 'unysonplus_shop_order_refund', array( __CLASS__, '_refund' ), 10, 2 );
	}

	/** @return string[] type => what it is, for settings screens and docs. */
	public static function types() {
		return array(
			'how_to_pay' => __( 'How to pay (an order waiting for a bank transfer or a payment at a counter)', 'fw' ),
			'receipt'    => __( 'Receipt (the order is paid)', 'fw' ),
			'shipped'    => __( 'On its way (with the tracking number)', 'fw' ),
			'cancelled'  => __( 'Cancelled', 'fw' ),
			'refunded'   => __( 'Refunded', 'fw' ),
			'new_order'  => __( 'New order (to the shop)', 'fw' ),
		);
	}

	/* ------------------------------------------------------------------ When */

	/** @internal */
	public static function _on_hold( $order ) {
		$how = '';
		if ( $order['charge_id'] && class_exists( 'FW_Payments' ) ) {
			$charge = FW_Payments::get( $order['charge_id'] );
			$how    = $charge ? trim( (string) FW_Payments::instructions( $charge ) ) : '';
		}
		$body  = '<p>' . esc_html( sprintf( __( 'Thank you, %s. We have your order and are keeping the items for you until your payment arrives.', 'fw' ), $order['name'] ) ) . '</p>';
		$body .= '' !== $how ? '<h3 style="margin:24px 0 8px;font-size:16px;">' . esc_html__( 'How to pay', 'fw' ) . '</h3><p style="background:#f6f7f7;padding:12px 16px;border-radius:6px;">' . nl2br( esc_html( $how ) ) . '</p>' : '';
		self::to_buyer( 'how_to_pay', $order, sprintf( __( 'Order %s: how to pay', 'fw' ), $order['number'] ), $body );
		self::to_shop( $order, __( 'It is waiting for the payment.', 'fw' ) );
	}

	/** @internal */
	public static function _paid( $order ) {
		$body  = '<p>' . esc_html( sprintf( __( 'Thank you, %s. Your order is paid.', 'fw' ), $order['name'] ) ) . ' ' . esc_html( $order['needs_ship'] ? __( 'We will email you again when it is on its way.', 'fw' ) : '' ) . '</p>';
		$links = '';
		foreach ( $order['items'] as $i ) {
			foreach ( '' !== $i['download_token'] ? FW_Shop_Files::links( $i['download_token'] ) : array() as $l ) {
				$links .= '<li><a href="' . esc_url( $l['url'] ) . '">' . esc_html( $l['name'] ) . '</a></li>';
			}
		}
		if ( '' !== $links ) {
			$body .= '<h3 style="margin:24px 0 8px;font-size:16px;">' . esc_html__( 'Your downloads', 'fw' ) . '</h3><ul>' . $links . '</ul>';
		}
		if ( $order['charge_id'] && class_exists( 'FW_Payments_Invoices' ) ) {
			$inv   = FW_Payments_Invoices::link( $order['charge_id'] );
			$body .= '' !== $inv ? '<p><a href="' . esc_url( $inv ) . '">' . esc_html__( 'Open the invoice', 'fw' ) . '</a></p>' : '';
		}
		self::to_buyer( 'receipt', $order, sprintf( __( 'Your receipt for order %s', 'fw' ), $order['number'] ), $body );
		self::to_shop( $order, __( 'It is paid.', 'fw' ) );
	}

	/** @internal */
	public static function _shipped( $order ) {
		$body  = '<p>' . esc_html( sprintf( __( 'Good news, %s: your order is on its way.', 'fw' ), $order['name'] ) ) . '</p>';
		$body .= '' !== $order['tracking'] ? '<p><strong>' . esc_html__( 'Tracking:', 'fw' ) . '</strong> ' . esc_html( $order['tracking'] ) . '</p>' : '';
		self::to_buyer( 'shipped', $order, sprintf( __( 'Order %s is on its way', 'fw' ), $order['number'] ), $body );
	}

	/** @internal A cancelled order is worth an email only when the buyer had been told it existed. */
	public static function _status( $order, $old ) {
		if ( 'cancelled' !== $order['status'] || 'pending' === $old ) {
			return;
		}
		$body = '<p>' . esc_html( sprintf( __( 'Hello %s. Your order was cancelled.', 'fw' ), $order['name'] ) ) . ' ' . esc_html( 'on_hold' === $old ? __( 'No payment was taken for it.', 'fw' ) : __( 'If you paid for it, the money is being returned to you.', 'fw' ) ) . '</p>';
		self::to_buyer( 'cancelled', $order, sprintf( __( 'Order %s was cancelled', 'fw' ), $order['number'] ), $body );
	}

	/** @internal */
	public static function _refund( $order, $amount ) {
		if ( ! $order ) {
			return;
		}
		$body = '<p>' . esc_html( sprintf( __( 'Hello %1$s. We have returned %2$s to you for this order. It can take a few days to show on your statement.', 'fw' ), $order['name'], FW_Shop_Settings::money( $amount, $order['currency'] ) ) ) . '</p>';
		$now  = class_exists( 'FW_Shop_Refunds' ) ? FW_Shop_Refunds::$current : null;
		if ( $now ) {
			$what = FW_Shop_Refunds::describe( $order, $now['items'], $now['shipping'] );
			$body .= '' !== $what ? '<p>' . esc_html( sprintf( __( 'For: %s.', 'fw' ), $what ) ) . '</p>' : '';
			$body .= '' !== $now['reason'] ? '<p>' . esc_html( sprintf( __( 'Reason: %s', 'fw' ), $now['reason'] ) ) . '</p>' : '';
		}
		self::to_buyer( 'refunded', $order, sprintf( __( 'A refund for order %s', 'fw' ), $order['number'] ), $body );
	}

	/* ------------------------------------------------------------------ Sending */

	private static function to_buyer( $type, array $order, $subject, $body ) {
		$body .= self::items( $order );
		$body .= '<p><a href="' . esc_url( FW_Shop_Orders::url( $order ) ) . '" style="display:inline-block;background:#1c1e22;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;">' . esc_html__( 'See your order', 'fw' ) . '</a></p>';
		self::send( $type, $order, $order['email'], $subject, $body );
	}

	/** The shop hears about an order once. */
	private static function to_shop( array $order, $state ) {
		if ( ! empty( $order['meta']['alerted'] ) ) {
			return;
		}
		FW_Shop_Orders::update( $order['id'], array( 'meta' => array( 'alerted' => 1 ) ) );
		$to = trim( (string) FW_Shop_Settings::get( 'order_email' ) );
		$to = '' !== $to ? $to : (string) get_option( 'admin_email' );
		if ( 'none' === strtolower( $to ) ) {
			return;
		}
		$body  = '<p>' . esc_html( sprintf( __( '%1$s (%2$s) placed order %3$s.', 'fw' ), $order['name'], $order['email'], $order['number'] ) ) . ' ' . esc_html( $state ) . '</p>';
		$body .= $order['needs_ship'] ? '<p><strong>' . esc_html__( 'Deliver to', 'fw' ) . '</strong><br>' . nl2br( esc_html( FW_Shop_Orders::address_text( $order['address'] ) ) ) . ( '' !== $order['phone'] ? '<br>' . esc_html( $order['phone'] ) : '' ) . '</p>' : '';
		$body .= '' !== $order['note'] ? '<p><strong>' . esc_html__( 'Their note', 'fw' ) . '</strong><br>' . nl2br( esc_html( $order['note'] ) ) . '</p>' : '';
		$body .= self::items( $order );
		$body .= '<p><a href="' . esc_url( FW_Shop_Orders::admin_url( $order['id'] ) ) . '">' . esc_html__( 'Open the order', 'fw' ) . '</a></p>';
		self::send( 'new_order', $order, array_filter( array_map( 'trim', explode( ',', $to ) ) ), sprintf( __( 'New order %1$s: %2$s', 'fw' ), $order['number'], FW_Shop_Settings::money( $order['total'], $order['currency'] ) ), $body, $order['email'] );
	}

	/** What was bought and its sums, with the styles written in (email programs ignore stylesheets). */
	/** An item's add-ons, under its name (inline styles: mail programs drop style sheets). */
	private static function addons( array $item ) {
		$picks = (array) ( $item['addons']['picks'] ?? array() );
		if ( ! $picks ) {
			return '';
		}
		$by = array();
		foreach ( $picks as $p ) {
			$by[ (string) $p['group'] ][] = ( (int) $p['qty'] > 1 ? (int) $p['qty'] . ' × ' : '' ) . (string) $p['label'];
		}
		$out = '';
		foreach ( $by as $group => $names ) {
			$out .= '<br><span style="color:#5f6266;font-size:13px;">' . esc_html( $group . ': ' . implode( ', ', $names ) ) . '</span>';
		}
		return $out;
	}

	private static function items( array $order ) {
		$m    = function ( $n ) use ( $order ) {
			return esc_html( FW_Shop_Settings::money( $n, $order['currency'] ) );
		};
		$td   = 'padding:8px 0;border-bottom:1px solid #e3e5e8;';
		$html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:20px 0;font-size:14px;">';
		foreach ( $order['items'] as $i ) {
			$html .= '<tr><td style="' . $td . '">' . esc_html( $i['name'] ) . ( '' !== $i['variant'] ? ' <span style="color:#5f6266;">(' . esc_html( $i['variant'] ) . ')</span>' : '' ) . ' &times; ' . (int) $i['qty'] . self::addons( $i ) . '</td><td align="right" style="' . $td . '">' . $m( $i['total'] ) . '</td></tr>';
		}
		$row   = function ( $label, $value, $bold = false ) {
			$s = 'padding:6px 0;' . ( $bold ? 'font-weight:bold;font-size:16px;' : 'color:#5f6266;' );
			return '<tr><td style="' . $s . '">' . esc_html( $label ) . '</td><td align="right" style="' . $s . '">' . $value . '</td></tr>';
		};
		$html .= $row( __( 'Subtotal', 'fw' ), $m( $order['subtotal'] ) );
		if ( $order['discount'] > 0 ) {
			$html .= $row( sprintf( __( 'Discount (%s)', 'fw' ), $order['coupon'] ), '&minus;' . $m( $order['discount'] ) );
		}
		if ( '' !== $order['shipping_label'] ) {
			$html .= $row( $order['shipping_label'], $order['shipping'] > 0 ? $m( $order['shipping'] ) : esc_html__( 'Free', 'fw' ) );
		}
		if ( $order['tax'] > 0 ) {
			$label = (string) ( $order['meta']['tax_label'] ?? __( 'Tax', 'fw' ) );
			$html .= $row( ! empty( $order['meta']['tax_included'] ) ? sprintf( __( 'Includes %s', 'fw' ), $label ) : $label, $m( $order['tax'] ) );
		}
		$html .= $row( __( 'Total', 'fw' ), $m( $order['total'] ), true );
		if ( $order['refunded'] > 0 ) {
			$html .= $row( __( 'Refunded', 'fw' ), '&minus;' . $m( $order['refunded'] ) );
		}
		return $html . '</table>';
	}

	private static function send( $type, array $order, $to, $subject, $body, $reply_to = '' ) {
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$html = '<div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.55;color:#1c1e22;max-width:560px;margin:0 auto;padding:24px 16px;">'
			. '<p style="font-size:13px;color:#5f6266;margin:0 0 4px;">' . esc_html( $site ) . '</p>'
			. '<h2 style="font-size:20px;margin:0 0 16px;">' . esc_html( sprintf( __( 'Order %s', 'fw' ), $order['number'] ) ) . '</h2>'
			. $body . '</div>';
		$mail = array(
			'to'      => $to,
			'subject' => $subject,
			'html'    => $html,
			'headers' => array_filter( array( 'Content-Type: text/html; charset=UTF-8', '' !== $reply_to ? 'Reply-To: ' . $reply_to : '' ) ),
		);
		/**
		 * Change an order email, or return false to stop it.
		 *
		 * @param array|false $mail  to, subject, html, headers
		 * @param string      $type  how_to_pay, receipt, shipped, cancelled, refunded, new_order
		 * @param array       $order
		 */
		$mail = apply_filters( 'unysonplus_shop_email', $mail, $type, $order );
		if ( ! is_array( $mail ) || empty( $mail['to'] ) ) {
			return;
		}
		wp_mail( $mail['to'], $mail['subject'], $mail['html'], $mail['headers'] );
		FW_Shop_Orders::log( $order['id'], 'email', $type );
	}
}
