<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Shop → Orders (the list and one order) and Shop → Delivery (the zones), and the switch between
 * catalog mode and selling. Thin screens: an order's status only ever changes through
 * FW_Shop_Orders::move(), money only through Payments.
 */
class FW_Shop_Admin_Orders {

	const PAGE     = 'fw-shop-orders';
	const DELIVERY = 'fw-shop-delivery';

	public static function init() {
		add_action( 'admin_post_fw_shop_order', array( __CLASS__, '_order_action' ) );
		add_action( 'admin_post_fw_shop_delivery', array( __CLASS__, '_save_delivery' ) );
		add_action( 'admin_post_fw_shop_selling', array( __CLASS__, '_selling' ) );
	}

	/** Whether the Orders and Delivery screens belong in the menu (the shop sells, or once did). */
	public static function in_menu() {
		return ! empty( FW_Shop_Settings::all()['selling'] ) || FW_Shop_Orders::count() > 0;
	}

	private static function allowed() {
		if ( ! current_user_can( FW_Shop_Admin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to see this.', 'fw' ) );
		}
	}

	private static function notice() {
		$msg = isset( $_GET['fw_shop_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['fw_shop_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' !== $msg ) {
			echo '<div class="notice notice-' . ( empty( $_GET['fw_shop_err'] ) ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification
		}
	}

	private static function back( $page, $message, array $more = array(), $error = false ) {
		wp_safe_redirect( add_query_arg( array_filter( array_merge( array( 'page' => $page, 'fw_shop_msg' => rawurlencode( $message ), 'fw_shop_err' => $error ? 1 : null ), $more ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function tag( $status ) {
		$labels = FW_Shop_Orders::statuses();
		return '<span class="fw-shop-tag fw-shop-tag--order-' . esc_attr( $status ) . '">' . esc_html( $labels[ $status ] ?? $status ) . '</span>';
	}

	private static function when( $mysql ) {
		return esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $mysql ) );
	}

	/** How an order was paid, in words. */
	private static function paid_with( array $order ) {
		if ( '' === $order['gateway'] ) {
			return $order['total'] > 0 ? '' : __( 'Nothing to pay', 'fw' );
		}
		$name = $order['gateway'];
		if ( class_exists( 'FW_Payments_Gateways' ) ) {
			$g    = FW_Payments_Gateways::get( $order['gateway'] );
			$name = $g ? $g->title() : $name;
		}
		return $name . ( '' !== $order['method'] && $order['method'] !== $order['gateway'] ? ' · ' . ucwords( str_replace( array( '_', '-' ), ' ', $order['method'] ) ) : '' );
	}

	/* ------------------------------------------------------------------ The list */

	/** @internal */
	public static function _page() {
		self::allowed();
		// phpcs:disable WordPress.Security.NonceVerification
		if ( ! empty( $_GET['order'] ) ) {
			self::detail( absint( $_GET['order'] ) );
			return;
		}
		$args = array(
			'status'   => isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : 'open',
			'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'page'     => max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ),
			'per_page' => 30,
		);
		// phpcs:enable
		if ( 'all' === $args['status'] || '' !== $args['search'] ) {
			$args['status'] = '';
		}
		$rows  = FW_Shop_Orders::query( $args );
		$total = FW_Shop_Orders::count( $args );
		$base  = admin_url( 'admin.php?page=' . self::PAGE );
		$tabs  = array( 'open' => __( 'To do', 'fw' ), 'all' => __( 'All', 'fw' ) );
		foreach ( FW_Shop_Orders::statuses() as $k => $label ) {
			if ( 'pending' !== $k ) {
				$tabs[ $k ] = $label;
			}
		}
		$current = '' === $args['status'] ? 'all' : $args['status'];
		?>
		<div class="wrap fw-shop-admin">
			<h1><?php esc_html_e( 'Orders', 'fw' ); ?></h1>
			<?php self::notice(); ?>
			<?php if ( ! FW_Shop_Settings::selling() ) : ?>
				<div class="notice notice-info inline"><p><?php echo wp_kses( sprintf( __( 'The shop is in catalog mode, so no new orders can arrive. Switch selling on in <a href="%s">Shop → Settings</a>.', 'fw' ), esc_url( admin_url( 'admin.php?page=' . FW_Shop_Admin::SETTINGS ) ) ), array( 'a' => array( 'href' => true ) ) ); ?></p></div>
			<?php endif; ?>
			<ul class="subsubsub">
				<?php $n = 0; ?>
				<?php foreach ( $tabs as $k => $label ) : ?>
					<?php $count = FW_Shop_Orders::count( array( 'status' => 'all' === $k ? '' : $k ) ); ?>
					<?php
					if ( ! $count && ! in_array( $k, array( 'open', 'all' ), true ) ) {
						continue;
					}
					?>
					<li><?php echo $n++ ? '| ' : ''; ?><a href="<?php echo esc_url( add_query_arg( 'status', $k, $base ) ); ?>" class="<?php echo $k === $current && '' === $args['search'] ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?> <span class="count">(<?php echo (int) $count; ?>)</span></a></li>
				<?php endforeach; ?>
			</ul>
			<form method="get" class="fw-shop-search">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<label class="screen-reader-text" for="fw-shop-ord-s"><?php esc_html_e( 'Search orders', 'fw' ); ?></label>
				<input id="fw-shop-ord-s" type="search" name="s" value="<?php echo esc_attr( $args['search'] ); ?>" placeholder="<?php esc_attr_e( 'Order number, name, email or phone', 'fw' ); ?>">
				<button class="button"><?php esc_html_e( 'Search', 'fw' ); ?></button>
			</form>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" class="fw-shop-slips-form">
			<input type="hidden" name="action" value="<?php echo esc_attr( FW_Shop_Documents::ACTION ); ?>">
			<?php wp_nonce_field( FW_Shop_Documents::ACTION, '_wpnonce', false ); ?>
			<?php if ( $rows ) : ?>
			<div class="tablenav top"><div class="alignleft actions"><button class="button" name="print" value="1"><?php esc_html_e( 'Print packing slips', 'fw' ); ?></button> <span class="description"><?php esc_html_e( 'for the orders you tick (each on its own page)', 'fw' ); ?></span></div></div>
			<?php endif; ?>
			<table class="wp-list-table widefat striped fw-shop-table">
				<thead><tr><td class="manage-column check-column"><label class="screen-reader-text" for="fw-shop-ord-all"><?php esc_html_e( 'Select all', 'fw' ); ?></label><input id="fw-shop-ord-all" type="checkbox" onclick="var c=this.checked;this.closest('table').querySelectorAll('tbody input[type=checkbox]').forEach(function(i){i.checked=c;});"></td><th><?php esc_html_e( 'Order', 'fw' ); ?></th><th><?php esc_html_e( 'Customer', 'fw' ); ?></th><th><?php esc_html_e( 'Status', 'fw' ); ?></th><th class="fw-shop-num"><?php esc_html_e( 'Total', 'fw' ); ?></th><th><?php esc_html_e( 'Paid with', 'fw' ); ?></th><th><?php esc_html_e( 'Delivery', 'fw' ); ?></th><th><?php esc_html_e( 'Placed', 'fw' ); ?></th></tr></thead>
				<tbody>
					<?php if ( ! $rows ) : ?>
						<tr><td colspan="8" class="fw-shop-empty"><?php echo esc_html( '' !== $args['search'] ? __( 'No order matches.', 'fw' ) : ( 'open' === $current ? __( 'Nothing to do: no order is waiting to be packed, sent or paid.', 'fw' ) : __( 'No orders here yet.', 'fw' ) ) ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $rows as $o ) : ?>
						<tr>
							<th scope="row" class="check-column"><label class="screen-reader-text" for="fw-shop-ord-<?php echo (int) $o['id']; ?>"><?php echo esc_html( sprintf( __( 'Select order %s', 'fw' ), $o['number'] ) ); ?></label><input id="fw-shop-ord-<?php echo (int) $o['id']; ?>" type="checkbox" name="orders[]" value="<?php echo (int) $o['id']; ?>"></th>
							<td><strong><a class="row-title" href="<?php echo esc_url( FW_Shop_Orders::admin_url( $o['id'] ) ); ?>"><?php echo esc_html( $o['number'] ); ?></a></strong></td>
							<td><?php echo esc_html( $o['name'] ); ?><br><span class="description"><?php echo esc_html( $o['email'] ); ?></span></td>
							<td><?php echo self::tag( $o['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
							<td class="fw-shop-num"><strong><?php echo esc_html( FW_Shop_Settings::money( $o['total'], $o['currency'] ) ); ?></strong><?php echo $o['refunded'] > 0 ? '<br><span class="description">' . esc_html( sprintf( __( '%s refunded', 'fw' ), FW_Shop_Settings::money( $o['refunded'], $o['currency'] ) ) ) . '</span>' : ''; ?></td>
							<td><?php echo esc_html( self::paid_with( $o ) ); ?></td>
							<td><?php echo esc_html( $o['shipping_label'] ); ?><?php echo '' !== $o['address']['country'] ? '<br><span class="description">' . esc_html( trim( $o['address']['city'] . ', ' . $o['address']['country'], ', ' ) ) . '</span>' : ''; ?></td>
							<td><?php echo self::when( $o['created_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			</form>
			<?php
			$pages = (int) ceil( $total / 30 );
			if ( $pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( (string) paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $args['page'], 'total' => $pages ) ) ) . '</div></div>';
			}
			?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ One order */

	private static function detail( $id ) {
		$o = FW_Shop_Orders::get( $id );
		if ( ! $o ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Orders', 'fw' ) . '</h1><p>' . esc_html__( 'That order does not exist.', 'fw' ) . '</p></div>';
			return;
		}
		$m      = function ( $n ) use ( $o ) {
			return esc_html( FW_Shop_Settings::money( $n, $o['currency'] ) );
		};
		$st     = $o['status'];
		$button = function ( $do, $label, $class = 'button', $confirm = '' ) {
			return '<button class="' . esc_attr( $class ) . '" name="do" value="' . esc_attr( $do ) . '"' . ( '' !== $confirm ? ' onclick="return confirm(\'' . esc_js( $confirm ) . '\');"' : '' ) . '>' . esc_html( $label ) . '</button> ';
		};
		$next   = array(
			'pending'   => __( 'The buyer has not finished paying. Nothing to do yet: the order completes or cancels by itself.', 'fw' ),
			'on_hold'   => __( 'Waiting for the buyer\'s payment (a bank transfer or a payment at a counter). The items are set aside. When the money arrives, mark it as paid.', 'fw' ),
			'paid'      => __( 'Paid. Pack it, then mark it as sent.', 'fw' ),
			'packed'    => __( 'Packed. Mark it as sent when it leaves, with the tracking number if there is one.', 'fw' ),
			'shipped'   => __( 'On its way. Mark it as completed once it has arrived.', 'fw' ),
			'completed' => __( 'Done.', 'fw' ),
			'cancelled' => __( 'Cancelled. Its items went back into stock.', 'fw' ),
			'refunded'  => __( 'Refunded in full.', 'fw' ),
		);
		$pay    = $o['charge_id'] && class_exists( 'FW_Payments_Admin' ) ? admin_url( 'admin.php?page=' . FW_Payments_Admin::MENU . '&payment=' . $o['charge_id'] ) : '';
		$events = FW_Shop_Orders::events( $o['id'] );
		$labels = FW_Shop_Orders::statuses() + array( 'email' => __( 'Email sent', 'fw' ), 'refund' => __( 'Refund', 'fw' ), 'note' => __( 'Note', 'fw' ), 'tracking' => __( 'Tracking', 'fw' ), 'created' => __( 'Order placed', 'fw' ), 'invoice' => __( 'Invoice made', 'fw' ) );
		$emails = FW_Shop_Emails::types();
		?>
		<div class="wrap fw-shop-admin">
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ); ?>">&larr; <?php esc_html_e( 'Orders', 'fw' ); ?></a></p>
			<h1><?php echo esc_html( sprintf( __( 'Order %s', 'fw' ), $o['number'] ) ); ?> <?php echo self::tag( $st ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h1>
			<?php self::notice(); ?>
			<p class="description"><?php echo esc_html( sprintf( __( 'Placed %s.', 'fw' ), mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $o['created_at'] ) ) ); ?> <a href="<?php echo esc_url( FW_Shop_Orders::url( $o ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See the buyer\'s page', 'fw' ); ?></a></p>

			<div class="fw-shop-order-grid">
				<div>
					<div class="fw-shop-panel">
						<h2><?php esc_html_e( 'What to do next', 'fw' ); ?></h2>
						<p><?php echo esc_html( $next[ $st ] ?? '' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="fw_shop_order">
							<input type="hidden" name="order" value="<?php echo (int) $o['id']; ?>">
							<?php wp_nonce_field( 'fw_shop_order_' . $o['id'] ); ?>
							<?php if ( in_array( $st, array( 'paid', 'packed', 'shipped' ), true ) && $o['needs_ship'] ) : ?>
								<p><label for="fw-shop-tracking"><?php esc_html_e( 'Tracking number or link', 'fw' ); ?></label><br>
								<input id="fw-shop-tracking" type="text" name="tracking" class="regular-text" value="<?php echo esc_attr( $o['tracking'] ); ?>">
								<?php echo 'shipped' === $st ? $button( 'tracking', __( 'Save', 'fw' ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
							<?php endif; ?>
							<p class="fw-shop-actions">
								<?php
								// phpcs:disable WordPress.Security.EscapeOutput -- built and escaped by $button
								if ( 'on_hold' === $st ) {
									echo $button( 'paid', __( 'The money arrived: mark as paid', 'fw' ), 'button button-primary' );
								}
								if ( 'paid' === $st && $o['needs_ship'] ) {
									echo $button( 'ship', __( 'Mark as sent', 'fw' ), 'button button-primary' );
									echo $button( 'pack', __( 'Mark as packed', 'fw' ) );
								}
								if ( 'packed' === $st ) {
									echo $button( 'ship', __( 'Mark as sent', 'fw' ), 'button button-primary' );
								}
								if ( 'shipped' === $st || ( 'paid' === $st && ! $o['needs_ship'] ) ) {
									echo $button( 'complete', __( 'Mark as completed', 'fw' ), 'button button-primary' );
								}
								if ( in_array( $st, array( 'on_hold', 'paid', 'packed' ), true ) ) {
									echo $button( 'cancel', __( 'Cancel the order', 'fw' ), 'button-link button-link-delete', 'on_hold' === $st ? __( 'Cancel this order? Its items go back into stock.', 'fw' ) : __( 'Cancel this order? Its items go back into stock. The money is NOT returned by this: refund it below.', 'fw' ) );
								}
								// phpcs:enable
								?>
							</p>
							<?php if ( FW_Shop_Refunds::can_refund( $o ) ) : ?>
								<p><a href="#fw-shop-refund"><?php esc_html_e( 'Refund all or part of it', 'fw' ); ?></a></p>
							<?php endif; ?>
						</form>
					</div>

					<div class="fw-shop-panel">
						<h2><?php esc_html_e( 'Items', 'fw' ); ?></h2>
						<table class="widefat striped fw-shop-table">
							<thead><tr><th><?php esc_html_e( 'Product', 'fw' ); ?></th><th><?php esc_html_e( 'SKU', 'fw' ); ?></th><th class="fw-shop-num"><?php esc_html_e( 'Price', 'fw' ); ?></th><th class="fw-shop-num"><?php esc_html_e( 'Quantity', 'fw' ); ?></th><th class="fw-shop-num"><?php esc_html_e( 'Total', 'fw' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( $o['items'] as $i ) : ?>
									<tr>
										<td><?php echo $i['product_id'] && get_post( $i['product_id'] ) ? '<a href="' . esc_url( (string) get_edit_post_link( $i['product_id'] ) ) . '">' . esc_html( $i['name'] ) . '</a>' : esc_html( $i['name'] ); ?><?php echo '' !== $i['variant'] ? '<br><span class="description">' . esc_html( $i['variant'] ) . '</span>' : ''; ?><?php echo FW_Shop_Addons::html( $i['addons'], $o['currency'], 'fw-shop-addons-list description' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?><?php echo 'physical' !== $i['type'] ? ' <span class="fw-shop-tag">' . esc_html( 'digital' === $i['type'] ? __( 'Download', 'fw' ) : __( 'Service', 'fw' ) ) . '</span>' : ''; ?></td>
										<td><?php echo esc_html( $i['sku'] ); ?></td>
										<td class="fw-shop-num"><?php echo $m( $i['price'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
										<td class="fw-shop-num"><?php echo (int) $i['qty']; ?></td>
										<td class="fw-shop-num"><?php echo $m( $i['total'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
							<tbody class="fw-shop-order-sums">
								<tr><th colspan="4" class="fw-shop-num"><?php esc_html_e( 'Subtotal', 'fw' ); ?></th><td class="fw-shop-num"><?php echo $m( $o['subtotal'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
								<?php if ( $o['discount'] > 0 ) : ?>
									<tr><th colspan="4" class="fw-shop-num"><?php echo esc_html( sprintf( __( 'Discount (%s)', 'fw' ), $o['coupon'] ) ); ?></th><td class="fw-shop-num">&minus;<?php echo $m( $o['discount'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
								<?php endif; ?>
								<?php if ( '' !== $o['shipping_label'] ) : ?>
									<tr><th colspan="4" class="fw-shop-num"><?php echo esc_html( $o['shipping_label'] ); ?></th><td class="fw-shop-num"><?php echo $m( $o['shipping'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
								<?php endif; ?>
								<?php if ( $o['tax'] > 0 ) : ?>
									<?php $tl = (string) ( $o['meta']['tax_label'] ?? __( 'Tax', 'fw' ) ); ?>
									<tr><th colspan="4" class="fw-shop-num"><?php echo esc_html( ! empty( $o['meta']['tax_included'] ) ? sprintf( __( 'Includes %s', 'fw' ), $tl ) : $tl ); ?></th><td class="fw-shop-num"><?php echo $m( $o['tax'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
								<?php endif; ?>
								<tr><th colspan="4" class="fw-shop-num"><strong><?php esc_html_e( 'Total', 'fw' ); ?></strong></th><td class="fw-shop-num"><strong><?php echo $m( $o['total'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></strong></td></tr>
								<?php if ( $o['refunded'] > 0 ) : ?>
									<tr><th colspan="4" class="fw-shop-num"><?php esc_html_e( 'Refunded', 'fw' ); ?></th><td class="fw-shop-num">&minus;<?php echo $m( $o['refunded'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
								<?php endif; ?>
							</tbody>
						</table>
					</div>

					<?php self::refund_panel( $o ); ?>

					<div class="fw-shop-panel">
						<h2><?php esc_html_e( 'History', 'fw' ); ?></h2>
						<ul class="fw-shop-timeline">
							<?php foreach ( array_reverse( $events ) as $e ) : ?>
								<?php $who = (int) $e['user_id'] ? get_userdata( (int) $e['user_id'] ) : null; ?>
								<li><strong><?php echo esc_html( $labels[ $e['event'] ] ?? $e['event'] ); ?></strong><?php echo '' !== (string) $e['note'] ? ': ' . esc_html( 'email' === $e['event'] ? ( $emails[ $e['note'] ] ?? $e['note'] ) : $e['note'] ) : ''; ?><br><span class="description"><?php echo self::when( $e['created_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo $who ? ' · ' . esc_html( $who->display_name ) : ''; ?></span></li>
							<?php endforeach; ?>
						</ul>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fw-shop-note-form">
							<input type="hidden" name="action" value="fw_shop_order">
							<input type="hidden" name="order" value="<?php echo (int) $o['id']; ?>">
							<?php wp_nonce_field( 'fw_shop_order_' . $o['id'] ); ?>
							<label class="screen-reader-text" for="fw-shop-order-note"><?php esc_html_e( 'A note for the history', 'fw' ); ?></label>
							<input id="fw-shop-order-note" type="text" name="note" class="regular-text" placeholder="<?php esc_attr_e( 'A note for the history (only you see it)', 'fw' ); ?>">
							<?php echo $button( 'note', __( 'Add note', 'fw' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						</form>
					</div>
				</div>

				<div>
					<div class="fw-shop-panel">
						<h2><?php esc_html_e( 'Customer', 'fw' ); ?></h2>
						<p><strong><?php echo esc_html( $o['name'] ); ?></strong><br>
						<a href="<?php echo esc_url( 'mailto:' . $o['email'] ); ?>"><?php echo esc_html( $o['email'] ); ?></a>
						<?php echo '' !== $o['phone'] ? '<br>' . esc_html( $o['phone'] ) : ''; ?></p>
						<?php if ( $o['user_id'] && get_userdata( $o['user_id'] ) ) : ?>
							<p><a href="<?php echo esc_url( (string) get_edit_user_link( $o['user_id'] ) ); ?>"><?php esc_html_e( 'Their account', 'fw' ); ?></a></p>
						<?php else : ?>
							<p class="description"><?php esc_html_e( 'Bought without an account.', 'fw' ); ?></p>
						<?php endif; ?>
						<p class="description"><?php echo esc_html( sprintf( _n( '%d order from this email address.', '%d orders from this email address.', FW_Shop_Orders::count( array( 'email' => $o['email'] ) ), 'fw' ), FW_Shop_Orders::count( array( 'email' => $o['email'] ) ) ) ); ?></p>
					</div>
					<div class="fw-shop-panel">
						<h2><?php echo esc_html( $o['needs_ship'] ? __( 'Deliver to', 'fw' ) : __( 'Where they are', 'fw' ) ); ?></h2>
						<p><?php echo nl2br( esc_html( FW_Shop_Orders::address_text( $o['address'] ) ) ); ?></p>
						<?php if ( '' !== $o['shipping_label'] ) : ?>
							<p><strong><?php echo esc_html( $o['shipping_label'] ); ?></strong><?php echo '' !== $o['tracking'] ? '<br>' . esc_html( sprintf( __( 'Tracking: %s', 'fw' ), $o['tracking'] ) ) : ''; ?></p>
						<?php elseif ( ! $o['needs_ship'] ) : ?>
							<p class="description"><?php esc_html_e( 'Nothing to deliver.', 'fw' ); ?></p>
						<?php endif; ?>
					</div>
					<div class="fw-shop-panel">
						<h2><?php esc_html_e( 'Payment', 'fw' ); ?></h2>
						<p><?php echo esc_html( self::paid_with( $o ) ); ?><?php echo $o['paid_at'] ? '<br><span class="description">' . esc_html( sprintf( __( 'Paid %s', 'fw' ), mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $o['paid_at'] ) ) ) . '</span>' : ''; ?></p>
						<?php if ( '' !== $pay ) : ?>
							<p><a href="<?php echo esc_url( $pay ); ?>"><?php esc_html_e( 'Open the payment', 'fw' ); ?></a></p>
						<?php endif; ?>
					</div>
					<?php self::documents_panel( $o ); ?>
					<?php if ( '' !== $o['note'] ) : ?>
						<div class="fw-shop-panel">
							<h2><?php esc_html_e( 'The buyer\'s note', 'fw' ); ?></h2>
							<p><?php echo nl2br( esc_html( $o['note'] ) ); ?></p>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/** The Papers panel: the packing slip, and the invoice and credit notes from Payments. */
	private static function documents_panel( array $o ) {
		$docs = FW_Shop_Documents::invoices( $o );
		?>
		<div class="fw-shop-panel" id="fw-shop-papers">
			<h2><?php esc_html_e( 'Papers', 'fw' ); ?></h2>
			<?php if ( $o['needs_ship'] ) : ?>
				<p><a class="button" href="<?php echo esc_url( FW_Shop_Documents::slip_url( array( $o['id'] ) ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Print the packing slip', 'fw' ); ?></a></p>
			<?php endif; ?>
			<?php if ( $docs ) : ?>
				<ul class="fw-shop-papers">
					<?php foreach ( $docs as $d ) : ?>
						<li><a href="<?php echo esc_url( $d['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( sprintf( 'credit' === $d['type'] ? __( 'Credit note %s', 'fw' ) : __( 'Invoice %s', 'fw' ), $d['number'] ) ); ?></a>
							<span class="description"> · <?php echo esc_html( FW_Shop_Settings::money( $d['amount'], $d['currency'] ) ); ?> · <?php echo esc_html( mysql2date( get_option( 'date_format' ), $d['issued_at'] ) ); ?></span></li>
					<?php endforeach; ?>
				</ul>
				<p class="description"><?php esc_html_e( 'The buyer gets the invoice link in their emails and on their order page.', 'fw' ); ?></p>
			<?php elseif ( FW_Shop_Documents::can_make_invoice( $o ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fw_shop_order">
					<input type="hidden" name="order" value="<?php echo (int) $o['id']; ?>">
					<?php wp_nonce_field( 'fw_shop_order_' . $o['id'] ); ?>
					<p class="description"><?php esc_html_e( 'No invoice yet: this order was paid before invoices were switched on.', 'fw' ); ?></p>
					<p><button class="button" name="do" value="invoice"><?php esc_html_e( 'Make the invoice', 'fw' ); ?></button></p>
				</form>
			<?php elseif ( ! $o['charge_id'] ) : ?>
				<p class="description"><?php echo esc_html( $o['total'] > 0 ? __( 'No invoice: the order has no payment yet.', 'fw' ) : __( 'No invoice: there was nothing to pay.', 'fw' ) ); ?></p>
			<?php elseif ( ! FW_Shop_Documents::invoices_on() ) : ?>
				<p class="description"><?php echo wp_kses( sprintf( __( 'Invoices are off. Switch them on in <a href="%s">Payments → Tax and invoices</a>: every payment from then on gets a numbered invoice.', 'fw' ), esc_url( admin_url( 'admin.php?page=fw-payments-tax' ) ) ), array( 'a' => array( 'href' => true ) ) ); ?></p>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'The invoice is made when the payment arrives.', 'fw' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** The Refund panel: earlier refunds, then the form while money is left to give back. */
	private static function refund_panel( array $o ) {
		$past = (array) ( $o['meta']['refunds'] ?? array() );
		$can  = FW_Shop_Refunds::can_refund( $o );
		if ( ! $past && ! $can ) {
			return;
		}
		$m     = function ( $n ) use ( $o ) {
			return esc_html( FW_Shop_Settings::money( $n, $o['currency'] ) );
		};
		$done  = FW_Shop_Refunds::refunded_qty( $o );
		$left  = FW_Shop_Refunds::left( $o );
		$ship  = FW_Shop_Refunds::shipping_left( $o );
		$by    = FW_Shop_Refunds::online_by( $o );
		$dec   = FW_Shop_Settings::decimals( $o['currency'] );
		$money = array(
			'subtotal' => $o['subtotal'],
			'discount' => $o['discount'],
			'shipping' => $o['shipping'],
			'tax'      => empty( $o['meta']['tax_included'] ) ? $o['tax'] : 0,
			'left'     => $left,
			'decimals' => $dec,
		);
		?>
		<div class="fw-shop-panel" id="fw-shop-refund">
			<h2><?php esc_html_e( 'Refund', 'fw' ); ?></h2>
			<?php if ( $past ) : ?>
				<ul class="fw-shop-refunds">
					<?php foreach ( array_reverse( $past ) as $r ) : ?>
						<?php $who = ! empty( $r['by'] ) ? get_userdata( (int) $r['by'] ) : null; ?>
						<li><strong><?php echo $m( $r['amount'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></strong>
							<?php $what = FW_Shop_Refunds::describe( $o, (array) $r['items'], (float) $r['shipping'] ); ?>
							<?php echo '' !== $what ? ' · ' . esc_html( $what ) : ''; ?>
							<?php echo '' !== (string) $r['reason'] ? '<br>' . esc_html( $r['reason'] ) : ''; ?>
							<br><span class="description"><?php echo self::when( $r['at'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo $who ? ' · ' . esc_html( $who->display_name ) : ''; ?> · <?php echo esc_html( 'online' === $r['how'] ? __( 'sent back through the payment provider', 'fw' ) : __( 'recorded (sent back another way)', 'fw' ) ); ?><?php echo ! empty( $r['restock'] ) ? ' · ' . esc_html__( 'put back in stock', 'fw' ) : ''; ?></span></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $can ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fw-shop-refund-form" data-money="<?php echo esc_attr( wp_json_encode( $money ) ); ?>">
					<input type="hidden" name="action" value="fw_shop_order">
					<input type="hidden" name="order" value="<?php echo (int) $o['id']; ?>">
					<?php wp_nonce_field( 'fw_shop_order_' . $o['id'] ); ?>
					<table class="widefat fw-shop-table">
						<thead><tr><th><?php esc_html_e( 'Product', 'fw' ); ?></th><th class="fw-shop-num"><?php esc_html_e( 'Bought', 'fw' ); ?></th><th class="fw-shop-num"><?php esc_html_e( 'Refunded', 'fw' ); ?></th><th class="fw-shop-num"><?php esc_html_e( 'Refund now', 'fw' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $o['items'] as $i ) : ?>
								<?php $max = max( 0, $i['qty'] - (int) ( $done[ $i['id'] ] ?? 0 ) ); ?>
								<tr>
									<td><label for="fw-shop-rq-<?php echo (int) $i['id']; ?>"><?php echo esc_html( $i['name'] . ( '' !== $i['variant'] ? ' (' . $i['variant'] . ')' : '' ) ); ?></label></td>
									<td class="fw-shop-num"><?php echo (int) $i['qty']; ?></td>
									<td class="fw-shop-num"><?php echo (int) ( $done[ $i['id'] ] ?? 0 ); ?></td>
									<td class="fw-shop-num"><input id="fw-shop-rq-<?php echo (int) $i['id']; ?>" type="number" class="small-text" name="refund_items[<?php echo (int) $i['id']; ?>]" value="0" min="0" max="<?php echo (int) $max; ?>" data-each="<?php echo esc_attr( $i['qty'] > 0 ? $i['total'] / $i['qty'] : 0 ); ?>"<?php disabled( 0, $max ); ?>></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<?php if ( $ship > 0 ) : ?>
						<p><label><input type="checkbox" name="refund_shipping" value="1" data-ship="<?php echo esc_attr( $ship ); ?>"> <?php echo esc_html( sprintf( __( 'Refund the delivery too (%s)', 'fw' ), FW_Shop_Settings::money( $ship, $o['currency'] ) ) ); ?></label></p>
					<?php endif; ?>
					<?php if ( $o['stock_taken'] ) : ?>
						<p><label><input type="checkbox" name="refund_restock" value="1"<?php checked( in_array( $o['status'], array( 'paid', 'packed' ), true ) ); ?>> <?php esc_html_e( 'Put these items back in stock', 'fw' ); ?></label><br>
						<span class="description"><?php esc_html_e( 'Only when they are coming back (not sent yet, or returned in a state to sell again).', 'fw' ); ?></span></p>
					<?php endif; ?>
					<p><label for="fw-shop-refund-amount"><?php esc_html_e( 'Amount to refund', 'fw' ); ?></label><br>
						<input id="fw-shop-refund-amount" type="number" name="refund_amount" class="regular-text fw-shop-refund-amount" min="0" max="<?php echo esc_attr( $left ); ?>" step="<?php echo esc_attr( $dec ? '0.01' : '1' ); ?>" value="" placeholder="0"><br>
						<span class="description"><?php echo esc_html( sprintf( __( 'Worked out from what you pick, and you can change it. Up to %s.', 'fw' ), FW_Shop_Settings::money( $left, $o['currency'] ) ) ); ?></span></p>
					<p><label for="fw-shop-refund-reason"><?php esc_html_e( 'Reason (in the buyer\'s email and the history)', 'fw' ); ?></label><br>
						<input id="fw-shop-refund-reason" type="text" name="refund_reason" class="regular-text" maxlength="190"></p>
					<?php if ( '' !== $by ) : ?>
						<fieldset><legend class="screen-reader-text"><?php esc_html_e( 'How the money goes back', 'fw' ); ?></legend>
							<p><label><input type="radio" name="refund_online" value="1" checked> <?php echo esc_html( sprintf( __( 'Send it back through %s now', 'fw' ), $by ) ); ?></label><br>
							<label><input type="radio" name="refund_online" value="0"> <?php esc_html_e( 'Only record it: I already sent the money back another way', 'fw' ); ?></label></p>
						</fieldset>
					<?php else : ?>
						<input type="hidden" name="refund_online" value="0">
						<p class="description"><?php esc_html_e( 'This payment cannot be returned from the site. Send the money back yourself (a bank transfer, cash), then record it here.', 'fw' ); ?></p>
					<?php endif; ?>
					<p><button class="button button-primary" name="do" value="refund" onclick="return confirm('<?php echo esc_js( __( 'Refund this amount? It cannot be undone.', 'fw' ) ); ?>');"><?php echo esc_html( '' !== $by ? __( 'Refund', 'fw' ) : __( 'Record the refund', 'fw' ) ); ?></button></p>
				</form>
				<script>
				( function () {
					var f = document.querySelector( '.fw-shop-refund-form' );
					if ( ! f ) { return; }
					var d = JSON.parse( f.getAttribute( 'data-money' ) ), amt = f.querySelector( '.fw-shop-refund-amount' );
					function calc() {
						var goods = 0, ship = 0;
						f.querySelectorAll( 'input[data-each]' ).forEach( function ( i ) {
							var n = Math.min( Math.max( parseInt( i.value, 10 ) || 0, 0 ), parseInt( i.max, 10 ) || 0 );
							goods += n * parseFloat( i.getAttribute( 'data-each' ) );
						} );
						if ( d.subtotal > 0 && d.discount > 0 ) { goods *= Math.max( 0, d.subtotal - d.discount ) / d.subtotal; }
						var s = f.querySelector( 'input[data-ship]' );
						if ( s && s.checked ) { ship = parseFloat( s.getAttribute( 'data-ship' ) ); }
						var a = goods + ship, base = d.subtotal - d.discount + d.shipping;
						if ( d.tax > 0 && base > 0 ) { a += d.tax * a / base; }
						a = Math.min( d.left, a );
						amt.value = a > 0 ? a.toFixed( d.decimals ) : '';
					}
					f.addEventListener( 'input', function ( e ) { if ( e.target !== amt && e.target.name !== 'refund_reason' ) { calc(); } } );
					f.addEventListener( 'change', function ( e ) { if ( e.target.matches( 'input[data-ship]' ) ) { calc(); } } );
				}() );
				</script>
			<?php endif; ?>
		</div>
		<?php
	}

	/** @internal */
	public static function _order_action() {
		self::allowed();
		$id = isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0;
		check_admin_referer( 'fw_shop_order_' . $id );
		$o  = FW_Shop_Orders::get( $id );
		$do = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		$to = array( 'order' => $id );
		if ( ! $o ) {
			self::back( self::PAGE, __( 'That order does not exist.', 'fw' ), array(), true );
		}
		$tracking = isset( $_POST['tracking'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['tracking'] ) ), 0, 190 ) : null;
		$ok       = false;
		$msg      = '';
		switch ( $do ) {
			case 'note':
				$note = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
				if ( '' !== $note ) {
					FW_Shop_Orders::log( $id, 'note', $note );
					$ok  = true;
					$msg = __( 'Note added.', 'fw' );
				}
				break;
			case 'invoice':
				$doc = FW_Shop_Documents::make_invoice( $o );
				if ( is_wp_error( $doc ) ) {
					self::back( self::PAGE, $doc->get_error_message(), $to, true );
				}
				$ok  = true;
				$msg = sprintf( __( 'Invoice %s made.', 'fw' ), $doc['number'] );
				break;
			case 'refund':
				$r = FW_Shop_Refunds::make( $id, array(
					'items'    => isset( $_POST['refund_items'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['refund_items'] ) ) : array(),
					'shipping' => ! empty( $_POST['refund_shipping'] ),
					'amount'   => isset( $_POST['refund_amount'] ) && '' !== trim( (string) wp_unslash( $_POST['refund_amount'] ) ) ? (float) wp_unslash( $_POST['refund_amount'] ) : null,
					'restock'  => ! empty( $_POST['refund_restock'] ),
					'reason'   => isset( $_POST['refund_reason'] ) ? sanitize_text_field( wp_unslash( $_POST['refund_reason'] ) ) : '',
					'online'   => ! empty( $_POST['refund_online'] ),
				) );
				if ( is_wp_error( $r ) ) {
					self::back( self::PAGE, $r->get_error_message(), $to, true );
				}
				$ok  = true;
				$msg = __( 'Refunded. The buyer was emailed.', 'fw' );
				break;
			case 'tracking':
				FW_Shop_Orders::update( $id, array( 'tracking' => (string) $tracking ) );
				FW_Shop_Orders::log( $id, 'tracking', (string) $tracking );
				$ok  = true;
				$msg = __( 'Tracking saved.', 'fw' );
				break;
			case 'pack':
				$ok  = FW_Shop_Orders::move( $id, array( 'paid' ), 'packed' );
				$msg = __( 'Marked as packed.', 'fw' );
				break;
			case 'ship':
				if ( null !== $tracking ) {
					FW_Shop_Orders::update( $id, array( 'tracking' => $tracking ) ); // first: the email carries it
				}
				$ok  = FW_Shop_Orders::move( $id, array( 'paid', 'packed' ), 'shipped', (string) $tracking );
				$msg = __( 'Marked as sent. The buyer was emailed.', 'fw' );
				break;
			case 'complete':
				$ok  = FW_Shop_Orders::move( $id, array( 'paid', 'packed', 'shipped' ), 'completed' );
				$msg = __( 'Marked as completed.', 'fw' );
				break;
			case 'paid':
				if ( 'on_hold' === $o['status'] ) {
					// Through Payments when it has the payment, so the money is recorded once, there.
					if ( $o['charge_id'] && class_exists( 'FW_Payments' ) ) {
						FW_Payments::paid( $o['charge_id'], array( 'note' => 'Marked as paid in the shop.' ) );
					} else {
						FW_Shop_Checkout::mark_paid( $id, 'Marked as paid by hand.' );
					}
					$now = FW_Shop_Orders::get( $id, false );
					$ok  = $now && in_array( $now['status'], FW_Shop_Orders::paid_statuses(), true );
				}
				$msg = __( 'Marked as paid. The buyer was sent a receipt.', 'fw' );
				break;
			case 'cancel':
				if ( 'on_hold' === $o['status'] && $o['charge_id'] && class_exists( 'FW_Payments' ) ) {
					FW_Payments::cancelled( $o['charge_id'], 'Cancelled in the shop.' );
				}
				FW_Shop_Orders::move( $id, array( 'pending', 'on_hold', 'paid', 'packed' ), 'cancelled', 'Cancelled by hand.' );
				$now = FW_Shop_Orders::get( $id, false );
				$ok  = $now && 'cancelled' === $now['status'];
				$msg = in_array( $o['status'], array( 'paid', 'packed' ), true ) ? __( 'Order cancelled and its items put back in stock. Remember to refund the payment (Refund, on this screen).', 'fw' ) : __( 'Order cancelled.', 'fw' );
				break;
		}
		self::back( self::PAGE, $ok ? $msg : __( 'Nothing was changed: the order is not in a state that allows that.', 'fw' ), $to, ! $ok );
	}

	/* ------------------------------------------------------------------ Delivery */

	/** @internal */
	public static function _delivery() {
		self::allowed();
		$zones   = FW_Shop_Shipping::zones();
		$zones[] = array( 'name' => '', 'countries' => array(), 'postcodes' => '', 'methods' => array() ); // a blank one to fill in
		$types   = FW_Shop_Shipping::types();
		$unit    = (string) FW_Shop_Settings::get( 'weight_unit' );
		$cur     = FW_Shop_Settings::currency();
		$num     = function ( $v ) {
			return $v > 0 ? FW_Shop_Settings::plain( $v ) : '';
		};
		?>
		<div class="wrap fw-shop-admin">
			<h1><?php esc_html_e( 'Delivery', 'fw' ); ?></h1>
			<?php self::notice(); ?>
			<p class="description" style="max-width:820px;"><?php esc_html_e( 'A zone is a group of countries with its own ways to deliver. The checkout uses the first zone that fits the buyer\'s address, so put the most specific first. With no zones, delivery is free everywhere; once there is a zone, an address that fits none cannot order.', 'fw' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="fw_shop_delivery">
				<?php wp_nonce_field( 'fw_shop_delivery' ); ?>
				<?php foreach ( $zones as $zi => $z ) : ?>
					<?php
					$new     = $zi === count( $zones ) - 1;
					$methods = $z['methods'];
					$methods[] = array( 'id' => '', 'type' => 'flat', 'label' => '', 'cost' => 0, 'per_unit' => 0, 'min_order' => 0 );
					if ( $new ) {
						$methods[] = array( 'id' => '', 'type' => 'free', 'label' => '', 'cost' => 0, 'per_unit' => 0, 'min_order' => 0 );
					}
					$n = 'z[' . $zi . ']';
					?>
					<div class="fw-shop-panel fw-shop-zone">
						<h2><?php echo esc_html( $new ? __( 'Add a zone', 'fw' ) : sprintf( __( 'Zone %1$d: %2$s', 'fw' ), $zi + 1, $z['name'] ) ); ?></h2>
						<div class="fw-shop-zone__top">
							<p><label for="fw-shop-z<?php echo (int) $zi; ?>-name"><?php esc_html_e( 'Name (only you see it)', 'fw' ); ?></label><br>
								<input id="fw-shop-z<?php echo (int) $zi; ?>-name" type="text" name="<?php echo esc_attr( $n ); ?>[name]" value="<?php echo esc_attr( $z['name'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Philippines', 'fw' ); ?>"></p>
							<p><label for="fw-shop-z<?php echo (int) $zi; ?>-c"><?php esc_html_e( 'Countries', 'fw' ); ?></label><br>
								<input id="fw-shop-z<?php echo (int) $zi; ?>-c" type="text" name="<?php echo esc_attr( $n ); ?>[countries]" value="<?php echo esc_attr( implode( ', ', $z['countries'] ) ); ?>" class="regular-text" placeholder="PH, SG, MY">
								<br><span class="description"><?php esc_html_e( 'Two-letter codes with commas between them, or * for every other country.', 'fw' ); ?></span></p>
							<p><label for="fw-shop-z<?php echo (int) $zi; ?>-p"><?php esc_html_e( 'Only these postcodes (optional)', 'fw' ); ?></label><br>
								<textarea id="fw-shop-z<?php echo (int) $zi; ?>-p" name="<?php echo esc_attr( $n ); ?>[postcodes]" rows="2" cols="24" placeholder="1000-1999&#10;SW*"><?php echo esc_textarea( $z['postcodes'] ); ?></textarea>
								<br><span class="description"><?php esc_html_e( 'One per line: a range, a start followed by *, or a whole postcode.', 'fw' ); ?></span></p>
						</div>
						<table class="widefat fw-shop-table fw-shop-methods">
							<thead><tr>
								<th><?php esc_html_e( 'What the buyer sees', 'fw' ); ?></th>
								<th><?php esc_html_e( 'How it is priced', 'fw' ); ?></th>
								<th><?php echo esc_html( sprintf( __( 'Price (%s)', 'fw' ), $cur ) ); ?></th>
								<th><?php echo esc_html( sprintf( __( 'Plus, per %s', 'fw' ), $unit ) ); ?></th>
								<th><?php esc_html_e( 'Free from an order of', 'fw' ); ?></th>
							</tr></thead>
							<tbody>
								<?php foreach ( $methods as $mi => $me ) : ?>
									<?php $mn = $n . '[methods][' . $mi . ']'; ?>
									<tr>
										<td><input type="hidden" name="<?php echo esc_attr( $mn ); ?>[id]" value="<?php echo esc_attr( $me['id'] ); ?>">
											<input type="text" name="<?php echo esc_attr( $mn ); ?>[label]" value="<?php echo esc_attr( $me['label'] ); ?>" class="regular-text" aria-label="<?php esc_attr_e( 'What the buyer sees', 'fw' ); ?>" placeholder="<?php echo esc_attr( '' === $me['label'] ? __( 'Add a way to deliver: Standard delivery', 'fw' ) : '' ); ?>"></td>
										<td><select name="<?php echo esc_attr( $mn ); ?>[type]" aria-label="<?php esc_attr_e( 'How it is priced', 'fw' ); ?>">
											<?php foreach ( $types as $tk => $tl ) : ?>
												<option value="<?php echo esc_attr( $tk ); ?>"<?php selected( $me['type'], $tk ); ?>><?php echo esc_html( $tl ); ?></option>
											<?php endforeach; ?>
										</select></td>
										<td><input type="text" name="<?php echo esc_attr( $mn ); ?>[cost]" value="<?php echo esc_attr( $num( $me['cost'] ) ); ?>" size="8" inputmode="decimal" aria-label="<?php esc_attr_e( 'Price', 'fw' ); ?>" placeholder="0"></td>
										<td><input type="text" name="<?php echo esc_attr( $mn ); ?>[per_unit]" value="<?php echo esc_attr( $num( $me['per_unit'] ) ); ?>" size="8" inputmode="decimal" aria-label="<?php esc_attr_e( 'Plus, per unit of weight', 'fw' ); ?>"></td>
										<td><input type="text" name="<?php echo esc_attr( $mn ); ?>[min_order]" value="<?php echo esc_attr( $num( $me['min_order'] ) ); ?>" size="8" inputmode="decimal" aria-label="<?php esc_attr_e( 'Free from an order of', 'fw' ); ?>"></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<?php if ( ! $new ) : ?>
							<p><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[remove]" value="1"> <?php esc_html_e( 'Remove this zone', 'fw' ); ?></label></p>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
				<p class="description" style="max-width:820px;"><?php esc_html_e( '"Plus, per weight" is used by "By weight"; "Free from an order of" by "Free from an order value" (empty: always free). To remove one way to deliver, empty its name. Save to get another empty row.', 'fw' ); ?></p>
				<?php submit_button( __( 'Save delivery', 'fw' ) ); ?>
			</form>
		</div>
		<?php
	}

	/** @internal */
	public static function _save_delivery() {
		self::allowed();
		check_admin_referer( 'fw_shop_delivery' );
		$zones = array();
		foreach ( isset( $_POST['z'] ) ? (array) wp_unslash( $_POST['z'] ) : array() as $z ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned in FW_Shop_Shipping::save()
			if ( is_array( $z ) && empty( $z['remove'] ) ) {
				$zones[] = $z;
			}
		}
		FW_Shop_Shipping::save( $zones );
		self::back( self::DELIVERY, __( 'Delivery saved.', 'fw' ) );
	}

	/* ------------------------------------------------------------------ Selling on and off */

	/** @internal */
	public static function _selling() {
		self::allowed();
		check_admin_referer( 'fw_shop_selling' );
		if ( ! empty( $_POST['on'] ) ) {
			$r = FW_Shop_Checkout::start_selling();
			if ( is_wp_error( $r ) ) {
				self::back( FW_Shop_Admin::SETTINGS, $r->get_error_message(), array(), true );
			}
			self::back( FW_Shop_Admin::SETTINGS, __( 'The shop now sells. Check the ways to pay in Payments → Settings, and your delivery prices in Shop → Delivery.', 'fw' ) );
		}
		FW_Shop_Checkout::stop_selling();
		self::back( FW_Shop_Admin::SETTINGS, __( 'The shop is back in catalog mode. Your orders and pages are kept.', 'fw' ) );
	}
}
