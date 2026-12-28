<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Printed papers for an order: the packing slip, and the way to its invoice.
 *
 * The packing slip is the Shop's own: a page for whoever packs the parcel, with the address to
 * send it to and what goes in it (no prices). One order or many at once, each on its own sheet,
 * printed from the browser (or saved as a PDF). Only people who manage the shop can open it.
 *
 * Invoices are not made here. Payments numbers them (Payments → Tax and invoices) the moment a
 * payment is paid, and credit notes for refunds, so there is one numbered sequence for the whole
 * site. The Shop links to them, and can make the invoice of an order that was paid before
 * invoices were switched on.
 *
 *     $url = FW_Shop_Documents::slip_url( array( 12, 13 ) );   // the slips of two orders
 *     $docs = FW_Shop_Documents::invoices( $order );           // the order's invoice and credit notes
 *
 * Filters:
 *   unysonplus_shop_packing_slip_items ( $lines, $order )    what goes in the parcel
 *   unysonplus_shop_packing_slip_html  ( $html, $orders )    the whole page
 */
class FW_Shop_Documents {

	const ACTION = 'fw_shop_slips';
	const MAX    = 100;

	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, '_slips' ) );
	}

	/* ------------------------------------------------------------------ Packing slips */

	/**
	 * @param int[] $ids Order ids.
	 *
	 * @return string The page with their packing slips.
	 */
	public static function slip_url( array $ids ) {
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, self::MAX );
		return wp_nonce_url( add_query_arg( array( 'action' => self::ACTION, 'orders' => implode( ',', $ids ) ), admin_url( 'admin-post.php' ) ), self::ACTION );
	}

	/**
	 * What goes in the parcel: the physical items, less what was refunded.
	 *
	 * @param array $order With items.
	 *
	 * @return array[] { name, variant, sku, qty, addons: [ text ], refunded }
	 */
	public static function slip_lines( array $order ) {
		$refunded = class_exists( 'FW_Shop_Refunds' ) ? FW_Shop_Refunds::refunded_qty( $order ) : array();
		$lines    = array();
		foreach ( (array) $order['items'] as $i ) {
			if ( 'physical' !== $i['type'] ) {
				continue;
			}
			$back   = min( (int) $i['qty'], (int) ( $refunded[ $i['id'] ] ?? 0 ) );
			$addons = array();
			$by     = array();
			foreach ( (array) ( $i['addons']['picks'] ?? array() ) as $p ) {
				$by[ (string) $p['group'] ][] = ( (int) $p['qty'] > 1 ? (int) $p['qty'] . ' × ' : '' ) . (string) $p['label'];
			}
			foreach ( $by as $group => $names ) {
				$addons[] = $group . ': ' . implode( ', ', $names );
			}
			$lines[] = array(
				'name'     => (string) $i['name'],
				'variant'  => (string) $i['variant'],
				'sku'      => (string) $i['sku'],
				'qty'      => (int) $i['qty'] - $back,
				'refunded' => $back,
				'addons'   => $addons,
			);
		}
		/**
		 * Filters what a packing slip lists.
		 *
		 * @param array[] $lines { name, variant, sku, qty, addons, refunded }
		 * @param array   $order
		 */
		return (array) apply_filters( 'unysonplus_shop_packing_slip_items', $lines, $order );
	}

	/** @internal admin-post.php?action=fw_shop_slips&orders=1,2 */
	public static function _slips() {
		if ( ! current_user_can( FW_Shop_Admin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to see this.', 'fw' ) );
		}
		check_admin_referer( self::ACTION );
		$raw = isset( $_REQUEST['orders'] ) ? wp_unslash( $_REQUEST['orders'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- ids only, below
		$ids = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, self::MAX );
		$orders = array();
		foreach ( $ids as $id ) {
			$o = FW_Shop_Orders::get( $id );
			if ( $o ) {
				$orders[] = $o;
			}
		}
		if ( ! $orders ) {
			wp_die( esc_html__( 'Pick at least one order.', 'fw' ), '', array( 'back_link' => true ) );
		}
		// Oldest first: the order they came in, and the order they are packed in.
		usort( $orders, function ( $a, $b ) {
			return $a['id'] - $b['id'];
		} );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo self::slips_html( $orders ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in slips_html()
		exit;
	}

	/** Who the parcel is from: the shop's name and return address. */
	private static function sender() {
		$s    = FW_Shop_Settings::all();
		$name = get_bloginfo( 'name' );
		$addr = (string) $s['slip_address'];
		if ( class_exists( 'FW_Payments_Invoices' ) ) {
			$inv  = FW_Payments_Invoices::settings();
			$name = '' !== (string) $inv['seller_name'] ? (string) $inv['seller_name'] : $name;
			$addr = '' !== $addr ? $addr : (string) $inv['seller_address'];
		}
		$logo = (int) get_theme_mod( 'custom_logo' );
		return array( 'name' => $name, 'address' => $addr, 'logo' => $logo ? (string) wp_get_attachment_image_url( $logo, 'medium' ) : '' );
	}

	/**
	 * @param array[] $orders With items.
	 *
	 * @return string A whole HTML page: one sheet per order.
	 */
	public static function slips_html( array $orders ) {
		$from  = self::sender();
		$note  = (string) FW_Shop_Settings::get( 'slip_note' );
		$date  = get_option( 'date_format' );
		$names = array_map( function ( $o ) {
			return $o['number'];
		}, $orders );
		$title = 1 === count( $orders ) ? sprintf( __( 'Packing slip %s', 'fw' ), $orders[0]['number'] ) : sprintf( __( 'Packing slips (%d orders)', 'fw' ), count( $orders ) );
		ob_start();
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?></title>
<style>
	body { margin: 0; background: #f3f4f6; color: #1c1e22; font: 15px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
	.bar { max-width: 800px; margin: 16px auto 0; padding: 0 16px; display: flex; justify-content: space-between; align-items: center; gap: 16px; }
	.bar button { padding: 8px 16px; border: 1px solid #c3c6cc; border-radius: 6px; background: #fff; font: inherit; cursor: pointer; }
	.sheet { max-width: 800px; margin: 16px auto 32px; padding: 48px; background: #fff; border: 1px solid #e2e4e8; border-radius: 8px; box-sizing: border-box; }
	.top { display: flex; justify-content: space-between; gap: 24px; align-items: flex-start; }
	.top img { max-height: 56px; max-width: 200px; display: block; margin-bottom: 8px; }
	h1 { margin: 0 0 4px; font-size: 26px; }
	.muted { color: #5f6266; }
	.r { text-align: right; }
	.parties { display: flex; gap: 32px; margin: 28px 0; }
	.parties > div { flex: 1; }
	h2 { margin: 0 0 6px; font-size: 12px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #5f6266; }
	.to { font-size: 17px; }
	table { width: 100%; border-collapse: collapse; }
	col.c-box { width: 36px; } col.c-sku { width: 160px; } col.c-qty { width: 70px; }
	table.items { table-layout: fixed; }
	table.items td { overflow-wrap: anywhere; }
	th, td { padding: 10px 8px; border-bottom: 1px solid #e2e4e8; text-align: left; vertical-align: top; }
	th { font-size: 12px; letter-spacing: .06em; text-transform: uppercase; color: #5f6266; }
	td.q { text-align: right; font-size: 18px; font-weight: 700; white-space: nowrap; width: 70px; }
	td.box { width: 28px; }
	td.box span { display: inline-block; width: 16px; height: 16px; border: 2px solid #1c1e22; border-radius: 3px; }
	ul { margin: 4px 0 0; padding-left: 18px; color: #5f6266; font-size: 14px; }
	.count { margin-top: 12px; text-align: right; font-weight: 600; }
	.note { margin-top: 24px; padding: 12px 16px; background: #f6f7f8; border-radius: 6px; white-space: pre-line; }
	.foot { margin-top: 32px; color: #5f6266; font-size: 13px; white-space: pre-line; text-align: center; }
	@media (max-width: 640px) { col.c-sku { width: 90px; } col.c-box { width: 28px; } .sheet { margin: 0 0 16px; padding: 24px 16px; border: 0; border-radius: 0; } .top, .parties { flex-direction: column; gap: 16px; } .r { text-align: left; } }
	@media print {
		body { background: #fff; }
		.bar { display: none; }
		.sheet { margin: 0; border: 0; border-radius: 0; padding: 0; max-width: none; break-after: page; page-break-after: always; }
		.sheet:last-child { break-after: auto; page-break-after: auto; }
	}
</style>
</head>
<body>
<div class="bar"><span class="muted"><?php echo esc_html( implode( ', ', $names ) ); ?></span><button type="button" onclick="window.print()"><?php esc_html_e( 'Print or save as PDF', 'fw' ); ?></button></div>
<?php foreach ( $orders as $o ) : ?>
	<?php
	$lines = self::slip_lines( $o );
	$total = array_sum( array_map( function ( $l ) {
		return (int) $l['qty'];
	}, $lines ) );
	$other = count( array_filter( (array) $o['items'], function ( $i ) {
		return 'physical' !== $i['type'];
	} ) );
	?>
<div class="sheet">
	<div class="top">
		<div>
			<?php if ( '' !== $from['logo'] ) : ?><img src="<?php echo esc_url( $from['logo'] ); ?>" alt="<?php echo esc_attr( $from['name'] ); ?>"><?php endif; ?>
			<h1><?php esc_html_e( 'Packing slip', 'fw' ); ?></h1>
			<div class="muted"><?php echo esc_html( sprintf( __( 'Order %s', 'fw' ), $o['number'] ) ); ?></div>
		</div>
		<div class="r">
			<div><?php echo esc_html( sprintf( __( 'Ordered: %s', 'fw' ), mysql2date( $date, $o['created_at'] ) ) ); ?></div>
			<?php if ( '' !== $o['shipping_label'] ) : ?><div class="muted"><?php echo esc_html( sprintf( __( 'Delivery: %s', 'fw' ), $o['shipping_label'] ) ); ?></div><?php endif; ?>
			<?php if ( '' !== $o['tracking'] ) : ?><div class="muted"><?php echo esc_html( sprintf( __( 'Tracking: %s', 'fw' ), $o['tracking'] ) ); ?></div><?php endif; ?>
		</div>
	</div>
	<div class="parties">
		<div class="to">
			<h2><?php esc_html_e( 'Send to', 'fw' ); ?></h2>
			<strong><?php echo esc_html( $o['name'] ); ?></strong><br>
			<?php echo nl2br( esc_html( FW_Shop_Orders::address_text( $o['address'] ) ) ); ?>
			<?php echo '' !== $o['phone'] ? '<br>' . esc_html( $o['phone'] ) : ''; ?>
		</div>
		<div>
			<h2><?php esc_html_e( 'From', 'fw' ); ?></h2>
			<strong><?php echo esc_html( $from['name'] ); ?></strong>
			<?php echo '' !== $from['address'] ? '<br>' . nl2br( esc_html( $from['address'] ) ) : ''; ?>
		</div>
	</div>
	<table class="items">
		<colgroup><col class="c-box"><col><col class="c-sku"><col class="c-qty"></colgroup>
		<thead><tr><th></th><th><?php esc_html_e( 'Item', 'fw' ); ?></th><th><?php esc_html_e( 'SKU', 'fw' ); ?></th><th style="text-align:right"><?php esc_html_e( 'Qty', 'fw' ); ?></th></tr></thead>
		<tbody>
			<?php if ( ! $lines ) : ?>
				<tr><td colspan="4" class="muted"><?php esc_html_e( 'Nothing to send: this order has no physical items.', 'fw' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $lines as $l ) : ?>
				<tr>
					<td class="box"><?php echo $l['qty'] > 0 ? '<span></span>' : ''; ?></td>
					<td><strong><?php echo esc_html( $l['name'] ); ?></strong><?php echo '' !== $l['variant'] ? '<br>' . esc_html( $l['variant'] ) : ''; ?>
						<?php if ( $l['addons'] ) : ?><ul><?php foreach ( $l['addons'] as $a ) : ?><li><?php echo esc_html( $a ); ?></li><?php endforeach; ?></ul><?php endif; ?>
						<?php if ( $l['refunded'] > 0 ) : ?><div class="muted"><?php echo esc_html( sprintf( _n( '%d refunded: do not pack it.', '%d refunded: do not pack them.', $l['refunded'], 'fw' ), $l['refunded'] ) ); ?></div><?php endif; ?>
					</td>
					<td><?php echo esc_html( $l['sku'] ); ?></td>
					<td class="q"><?php echo (int) $l['qty']; ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $lines ) : ?>
		<div class="count"><?php echo esc_html( sprintf( _n( '%d item in the parcel', '%d items in the parcel', $total, 'fw' ), $total ) ); ?></div>
	<?php endif; ?>
	<?php if ( $other ) : ?>
		<p class="muted"><?php echo esc_html( sprintf( _n( 'Also in this order: %d download or service, sent by email.', 'Also in this order: %d downloads or services, sent by email.', $other, 'fw' ), $other ) ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $o['note'] ) : ?>
		<div class="note"><h2><?php esc_html_e( 'The buyer\'s note', 'fw' ); ?></h2><?php echo esc_html( $o['note'] ); ?></div>
	<?php endif; ?>
	<?php if ( '' !== $note ) : ?>
		<div class="foot"><?php echo esc_html( $note ); ?></div>
	<?php endif; ?>
</div>
<?php endforeach; ?>
</body>
</html>
		<?php
		/**
		 * Filters the whole packing slip page.
		 *
		 * @param string  $html
		 * @param array[] $orders
		 */
		return (string) apply_filters( 'unysonplus_shop_packing_slip_html', (string) ob_get_clean(), $orders );
	}

	/* ------------------------------------------------------------------ Invoices (from Payments) */

	/** Whether Payments makes invoices on this site. */
	public static function invoices_on() {
		return class_exists( 'FW_Payments_Invoices' ) && FW_Payments_Invoices::is_on();
	}

	/**
	 * @param array $order
	 *
	 * @return array[] The order's invoice and credit notes, oldest first: { type, number, amount, currency, issued_at, url }
	 */
	public static function invoices( array $order ) {
		if ( ! $order['charge_id'] || ! class_exists( 'FW_Payments_Invoices' ) ) {
			return array();
		}
		$out = array();
		foreach ( array_reverse( FW_Payments_Invoices::for_charge( $order['charge_id'] ) ) as $d ) {
			if ( '' === (string) $d['number'] ) {
				continue;
			}
			$out[] = array(
				'type'      => $d['type'],
				'number'    => $d['number'],
				'amount'    => $d['amount'],
				'currency'  => $d['currency'],
				'issued_at' => $d['issued_at'],
				'url'       => FW_Payments_Invoices::url( $d ),
			);
		}
		return $out;
	}

	/**
	 * Whether the order is paid, has a payment, and has no invoice yet (it was paid before
	 * invoices were switched on).
	 */
	public static function can_make_invoice( array $order ) {
		if ( ! self::invoices_on() || ! $order['charge_id'] || ! class_exists( 'FW_Payments_Ledger' ) ) {
			return false;
		}
		foreach ( self::invoices( $order ) as $d ) {
			if ( 'invoice' === $d['type'] ) {
				return false;
			}
		}
		$c = FW_Payments_Ledger::get( $order['charge_id'] );
		return $c && in_array( $c['status'], array( 'paid', 'part_refunded', 'refunded' ), true ) && $c['amount'] > 0;
	}

	/**
	 * Make the invoice of an order paid before invoices were switched on. It gets the next number
	 * and today's date; refunds made before it get no credit note.
	 *
	 * @return array|WP_Error The invoice { type, number, url, … }.
	 */
	public static function make_invoice( array $order ) {
		if ( ! self::can_make_invoice( $order ) ) {
			return new WP_Error( 'fw_shop_invoice', __( 'This order cannot get an invoice: it is not paid, already has one, or invoices are off in Payments.', 'fw' ) );
		}
		$doc = FW_Payments_Invoices::issue( FW_Payments_Ledger::get( $order['charge_id'] ) );
		if ( ! $doc || '' === (string) $doc['number'] ) {
			return new WP_Error( 'fw_shop_invoice', __( 'The invoice could not be made.', 'fw' ) );
		}
		FW_Shop_Orders::log( $order['id'], 'invoice', $doc['number'] );
		return $doc + array( 'url' => FW_Payments_Invoices::url( $doc ) );
	}
}
