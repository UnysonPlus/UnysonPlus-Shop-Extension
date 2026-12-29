<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * The Shop menu: Products (the post type's own list), Categories, Tags, Stock, Enquiries,
 * Import / Export and Settings. Screens here are thin: every change goes through the same
 * classes the rest of the shop uses.
 */
class FW_Shop_Admin {

	const MENU      = 'fw-shop';
	const STOCK     = 'fw-shop-stock';
	const ENQUIRIES = 'fw-shop-enquiries';
	const SETTINGS  = 'fw-shop-settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, '_menu' ), 9 );
		add_action( 'admin_menu', array( __CLASS__, '_menu_order' ), 999 );
		add_filter( 'parent_file', array( __CLASS__, '_parent_file' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, '_assets' ) );
		add_action( 'admin_post_fw_shop_settings', array( __CLASS__, '_save_settings' ) );
		add_action( 'admin_post_fw_shop_stock', array( __CLASS__, '_save_stock' ) );
		add_action( 'admin_post_fw_shop_enquiry', array( __CLASS__, '_enquiry_action' ) );
		add_filter( 'manage_' . FW_Shop_Products::POST_TYPE . '_posts_columns', array( __CLASS__, '_columns' ) );
		add_action( 'manage_' . FW_Shop_Products::POST_TYPE . '_posts_custom_column', array( __CLASS__, '_column' ), 10, 2 );
	}

	/** @return string */
	public static function capability() {
		/** Who may run the shop. */
		return (string) apply_filters( 'unysonplus_shop_capability', 'manage_options' );
	}

	/**
	 * @internal
	 */
	public static function _menu() {
		$new    = FW_Shop_Catalog_Mode::count( array( 'status' => 'new' ) );
		$badge  = $new ? ' <span class="awaiting-mod">' . number_format_i18n( $new ) . '</span>' : '';
		$cap    = self::capability();
		$orders = class_exists( 'FW_Shop_Admin_Orders' ) && FW_Shop_Admin_Orders::in_menu();
		$todo   = $orders ? FW_Shop_Orders::count( array( 'status' => 'paid' ) ) : 0;
		$obadge = $todo ? ' <span class="awaiting-mod">' . number_format_i18n( $todo ) . '</span>' : '';
		// The post type adds "Products" under this menu by itself (show_in_menu).
		add_menu_page( __( 'Shop', 'fw' ), __( 'Shop', 'fw' ) . ( $new + $todo ? ' <span class="awaiting-mod">' . number_format_i18n( $new + $todo ) . '</span>' : '' ), 'edit_posts', self::MENU, '__return_null', 'dashicons-cart', 26 );
		if ( $orders ) {
			add_submenu_page( self::MENU, __( 'Orders', 'fw' ), __( 'Orders', 'fw' ) . $obadge, $cap, FW_Shop_Admin_Orders::PAGE, array( 'FW_Shop_Admin_Orders', '_page' ) );
		}
		add_submenu_page( self::MENU, __( 'Product categories', 'fw' ), __( 'Categories', 'fw' ), 'manage_categories', 'edit-tags.php?taxonomy=' . FW_Shop_Products::CATEGORY . '&post_type=' . FW_Shop_Products::POST_TYPE );
		add_submenu_page( self::MENU, __( 'Product tags', 'fw' ), __( 'Tags', 'fw' ), 'manage_categories', 'edit-tags.php?taxonomy=' . FW_Shop_Products::TAG . '&post_type=' . FW_Shop_Products::POST_TYPE );
		add_submenu_page( self::MENU, __( 'Stock', 'fw' ), __( 'Stock', 'fw' ), $cap, self::STOCK, array( __CLASS__, '_stock' ) );
		add_submenu_page( self::MENU, __( 'Enquiries', 'fw' ), __( 'Enquiries', 'fw' ) . $badge, $cap, self::ENQUIRIES, array( __CLASS__, '_enquiries' ) );
		if ( $orders ) {
			add_submenu_page( self::MENU, __( 'Delivery', 'fw' ), __( 'Delivery', 'fw' ), $cap, FW_Shop_Admin_Orders::DELIVERY, array( 'FW_Shop_Admin_Orders', '_delivery' ) );
		}
		add_submenu_page( self::MENU, __( 'Import / Export', 'fw' ), __( 'Import / Export', 'fw' ), $cap, FW_Shop_Import_Export::PAGE, array( 'FW_Shop_Import_Export', 'page' ) );
		add_submenu_page( self::MENU, __( 'Shop settings', 'fw' ), __( 'Settings', 'fw' ), $cap, self::SETTINGS, array( __CLASS__, '_settings' ) );
	}

	/** @internal Products first; the placeholder entry WordPress adds for the menu itself goes. */
	public static function _menu_order() {
		global $submenu;
		if ( empty( $submenu[ self::MENU ] ) ) {
			return;
		}
		$items = array();
		$first = array();
		foreach ( $submenu[ self::MENU ] as $item ) {
			if ( self::MENU === $item[2] ) {
				continue;
			}
			if ( 'edit.php?post_type=' . FW_Shop_Products::POST_TYPE === $item[2] ) {
				$first[] = $item;
			} else {
				$items[] = $item;
			}
		}
		$submenu[ self::MENU ] = array_merge( $first, $items ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	}

	/** @internal Keep the Shop menu open on the category and tag screens. */
	public static function _parent_file( $parent ) {
		global $current_screen, $submenu_file;
		if ( $current_screen && in_array( $current_screen->taxonomy, array( FW_Shop_Products::CATEGORY, FW_Shop_Products::TAG ), true ) ) {
			$submenu_file = 'edit-tags.php?taxonomy=' . $current_screen->taxonomy . '&post_type=' . FW_Shop_Products::POST_TYPE; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			return self::MENU;
		}
		return $parent;
	}

	/**
	 * @internal
	 */
	public static function _assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ours   = false !== strpos( (string) $hook, 'fw-shop' ) || ( $screen && FW_Shop_Products::POST_TYPE === $screen->post_type );
		if ( ! $ours ) {
			return;
		}
		$ext = fw_ext( 'shop' );
		wp_enqueue_style( 'fw-shop-admin', FW_Shop_Render::uri( '/static/css/admin.css' ), array(), $ext->manifest->get_version() );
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

	/* ------------------------------------------------------------------ The product list */

	/** @internal */
	public static function _columns( $cols ) {
		$out = array();
		foreach ( $cols as $k => $v ) {
			if ( 'title' === $k ) {
				$out['fw_shop_image'] = '<span class="screen-reader-text">' . esc_html__( 'Picture', 'fw' ) . '</span>';
			}
			$out[ $k ] = $v;
			if ( 'title' === $k ) {
				$out['fw_shop_price'] = __( 'Price', 'fw' );
				$out['fw_shop_stock'] = __( 'Stock', 'fw' );
			}
		}
		return $out;
	}

	/** @internal */
	public static function _column( $col, $post_id ) {
		if ( 0 !== strpos( $col, 'fw_shop_' ) ) {
			return;
		}
		$p = FW_Shop_Products::get( $post_id );
		if ( ! $p ) {
			return;
		}
		if ( 'fw_shop_image' === $col ) {
			echo $p['image_id'] ? wp_get_attachment_image( $p['image_id'], array( 44, 44 ) ) : '<span class="fw-shop-noimg"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} elseif ( 'fw_shop_price' === $col ) {
			$m = array( 'FW_Shop_Settings', 'money' );
			echo esc_html( $p['price_max'] > $p['price_min'] ? $m( $p['price_min'] ) . ' – ' . $m( $p['price_max'] ) : $m( $p['price_min'] ) );
			echo $p['on_sale'] ? ' <span class="fw-shop-tag fw-shop-tag--sale">' . esc_html__( 'Sale', 'fw' ) . '</span>' : '';
		} else {
			if ( ! $p['manage_stock'] ) {
				echo '<span class="description">' . esc_html__( 'Not counted', 'fw' ) . '</span>';
				return;
			}
			$total = array_sum( wp_list_pluck( $p['variants'], 'stock' ) );
			$low   = array_filter( $p['variants'], function ( $v ) {
				return in_array( $v['status'], array( 'low', 'out', 'backorder' ), true );
			} );
			echo esc_html( number_format_i18n( $total ) );
			if ( ! $p['in_stock'] ) {
				echo ' <span class="fw-shop-tag fw-shop-tag--out">' . esc_html__( 'Out', 'fw' ) . '</span>';
			} elseif ( $low ) {
				echo ' <span class="fw-shop-tag fw-shop-tag--low">' . esc_html__( 'Low', 'fw' ) . '</span>';
			}
		}
	}

	/* ------------------------------------------------------------------ Stock */

	/**
	 * @internal
	 */
	public static function _stock() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to see this.', 'fw' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification
		$history = isset( $_GET['variant'] ) ? absint( $_GET['variant'] ) : 0;
		$show    = isset( $_GET['show'] ) ? sanitize_key( $_GET['show'] ) : '';
		// phpcs:enable
		if ( $history ) {
			self::stock_history( $history );
			return;
		}
		$rows = array();
		$ids  = get_posts( array( 'post_type' => FW_Shop_Products::POST_TYPE, 'post_status' => array( 'publish', 'draft', 'private', 'pending' ), 'posts_per_page' => 500, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids' ) );
		foreach ( $ids as $id ) {
			$p = FW_Shop_Products::get( $id );
			if ( ! $p || ! $p['manage_stock'] ) {
				continue;
			}
			foreach ( $p['variants'] as $v ) {
				if ( 'low' === $show && 'in' === $v['status'] ) {
					continue;
				}
				$rows[] = array( $p, $v );
			}
		}
		// What needs attention first.
		$rank = array( 'out' => 0, 'backorder' => 1, 'low' => 2, 'in' => 3 );
		usort( $rows, function ( $a, $b ) use ( $rank ) {
			return ( $rank[ $a[1]['status'] ] <=> $rank[ $b[1]['status'] ] ) ?: strcasecmp( $a[0]['title'], $b[0]['title'] );
		} );
		$labels = array( 'in' => __( 'In stock', 'fw' ), 'low' => __( 'Running low', 'fw' ), 'out' => __( 'Out of stock', 'fw' ), 'backorder' => __( 'Out, still taking orders', 'fw' ) );
		?>
		<div class="wrap fw-shop-admin">
			<h1><?php esc_html_e( 'Stock', 'fw' ); ?></h1>
			<?php self::notice(); ?>
			<p class="description"><?php esc_html_e( 'Every product that counts its stock, with what needs attention first. Type a new count or add and take away, say why, and save: each change is kept in the history.', 'fw' ); ?></p>
			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::STOCK ) ); ?>" class="<?php echo '' === $show ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'fw' ); ?></a> |</li>
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::STOCK . '&show=low' ) ); ?>" class="<?php echo 'low' === $show ? 'current' : ''; ?>"><?php esc_html_e( 'Low or out', 'fw' ); ?></a></li>
			</ul>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="fw_shop_stock">
				<?php wp_nonce_field( 'fw_shop_stock' ); ?>
				<table class="wp-list-table widefat striped fw-shop-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Product', 'fw' ); ?></th>
							<th><?php esc_html_e( 'SKU', 'fw' ); ?></th>
							<th><?php esc_html_e( 'Status', 'fw' ); ?></th>
							<th class="fw-shop-num"><?php esc_html_e( 'In stock', 'fw' ); ?></th>
							<th class="fw-shop-num"><?php esc_html_e( 'Held for customers paying', 'fw' ); ?></th>
							<th><?php esc_html_e( 'Change', 'fw' ); ?></th>
							<th><span class="screen-reader-text"><?php esc_html_e( 'History', 'fw' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! $rows ) : ?>
							<tr><td colspan="7" class="fw-shop-empty"><?php echo esc_html( 'low' === $show ? __( 'Nothing is low or out of stock.', 'fw' ) : __( 'No product counts its stock yet. Tick "Count the stock of this product" on a product to see it here.', 'fw' ) ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $rows as $row ) : ?>
							<?php
							list( $p, $v ) = $row;
							$held          = FW_Shop_Stock::held( $v['id'] );
							?>
							<tr>
								<td><strong><a href="<?php echo esc_url( (string) get_edit_post_link( $p['id'] ) ); ?>"><?php echo esc_html( $p['title'] ); ?></a></strong><?php echo '' !== $v['label'] ? '<br><span class="description">' . esc_html( $v['label'] ) . '</span>' : ''; ?></td>
								<td><?php echo esc_html( $v['sku'] ); ?></td>
								<td><span class="fw-shop-tag fw-shop-tag--<?php echo esc_attr( $v['status'] ); ?>"><?php echo esc_html( $labels[ $v['status'] ] ); ?></span></td>
								<td class="fw-shop-num"><strong><?php echo esc_html( number_format_i18n( $v['stock'] ) ); ?></strong></td>
								<td class="fw-shop-num"><?php echo $held ? esc_html( number_format_i18n( $held ) ) : '—'; ?></td>
								<td>
									<label class="screen-reader-text" for="fw-shop-st-<?php echo (int) $v['id']; ?>"><?php esc_html_e( 'Change', 'fw' ); ?></label>
									<input id="fw-shop-st-<?php echo (int) $v['id']; ?>" type="text" name="stock[<?php echo (int) $v['id']; ?>]" value="" size="6" placeholder="+5, -2, 40" inputmode="numeric">
								</td>
								<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::STOCK . '&variant=' . (int) $v['id'] ) ); ?>"><?php esc_html_e( 'History', 'fw' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $rows ) : ?>
					<p class="fw-shop-stock-save">
						<label for="fw-shop-reason"><?php esc_html_e( 'Why', 'fw' ); ?></label>
						<select id="fw-shop-reason" name="reason">
							<?php foreach ( array( 'restock', 'adjust', 'damaged', 'returned' ) as $r ) : ?>
								<option value="<?php echo esc_attr( $r ); ?>"><?php echo esc_html( FW_Shop_Stock::reasons()[ $r ] ); ?></option>
							<?php endforeach; ?>
						</select>
						<label class="screen-reader-text" for="fw-shop-note"><?php esc_html_e( 'Note', 'fw' ); ?></label>
						<input id="fw-shop-note" type="text" name="note" class="regular-text" placeholder="<?php esc_attr_e( 'A note for the history (optional)', 'fw' ); ?>">
						<button class="button button-primary"><?php esc_html_e( 'Save stock', 'fw' ); ?></button>
					</p>
					<p class="description"><?php esc_html_e( '"+5" adds five, "-2" takes two away, "40" sets the count to forty. Rows left empty are not touched.', 'fw' ); ?></p>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	private static function stock_history( $variant_id ) {
		$v = FW_Shop_Variants::get( $variant_id );
		if ( ! $v ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Stock', 'fw' ) . '</h1><p>' . esc_html__( 'That variant does not exist any more.', 'fw' ) . '</p></div>';
			return;
		}
		$reasons = FW_Shop_Stock::reasons();
		$name    = get_the_title( $v['product_id'] ) . ( $v['attrs'] ? ' (' . FW_Shop_Variants::label( $v ) . ')' : '' );
		?>
		<div class="wrap fw-shop-admin">
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::STOCK ) ); ?>">&larr; <?php esc_html_e( 'Stock', 'fw' ); ?></a></p>
			<h1><?php echo esc_html( sprintf( __( 'Stock history: %s', 'fw' ), $name ) ); ?></h1>
			<p><?php echo esc_html( sprintf( __( 'In stock now: %d', 'fw' ), $v['stock'] ) ); ?></p>
			<table class="wp-list-table widefat striped fw-shop-table">
				<thead><tr><th><?php esc_html_e( 'When', 'fw' ); ?></th><th class="fw-shop-num"><?php esc_html_e( 'Change', 'fw' ); ?></th><th class="fw-shop-num"><?php esc_html_e( 'Stock after', 'fw' ); ?></th><th><?php esc_html_e( 'Why', 'fw' ); ?></th><th><?php esc_html_e( 'Note', 'fw' ); ?></th><th><?php esc_html_e( 'By', 'fw' ); ?></th></tr></thead>
				<tbody>
					<?php $log = FW_Shop_Stock::history( array( 'variant_id' => $v['id'], 'per_page' => 200 ) ); ?>
					<?php if ( ! $log ) : ?>
						<tr><td colspan="6" class="fw-shop-empty"><?php esc_html_e( 'No change has been recorded yet.', 'fw' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $log as $e ) : ?>
						<?php $who = $e['user_id'] ? get_userdata( $e['user_id'] ) : null; ?>
						<tr>
							<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $e['created_at'] ) ); ?></td>
							<td class="fw-shop-num"><?php echo esc_html( ( $e['change_qty'] > 0 ? '+' : '' ) . number_format_i18n( $e['change_qty'] ) ); ?></td>
							<td class="fw-shop-num"><?php echo esc_html( number_format_i18n( $e['stock_after'] ) ); ?></td>
							<td><?php echo esc_html( $reasons[ $e['reason'] ] ?? $e['reason'] ); ?><?php echo '' !== $e['ref'] ? ' · ' . esc_html( $e['ref'] ) : ''; ?></td>
							<td><?php echo esc_html( $e['note'] ); ?></td>
							<td><?php echo esc_html( $who ? $who->display_name : '—' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/** @internal */
	public static function _save_stock() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to change stock.', 'fw' ) );
		}
		check_admin_referer( 'fw_shop_stock' );
		$reason = isset( $_POST['reason'] ) ? sanitize_key( $_POST['reason'] ) : 'adjust';
		$reason = isset( FW_Shop_Stock::reasons()[ $reason ] ) ? $reason : 'adjust';
		$note   = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
		$n      = 0;
		$bad    = 0;
		foreach ( isset( $_POST['stock'] ) ? (array) wp_unslash( $_POST['stock'] ) : array() as $vid => $typed ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$typed = str_replace( ' ', '', (string) $typed );
			if ( '' === $typed ) {
				continue;
			}
			if ( ! preg_match( '/^([+-]?)(\d{1,7})$/', $typed, $m ) ) {
				$bad++;
				continue;
			}
			$r = '' === $m[1] ? FW_Shop_Stock::set( (int) $vid, (int) $m[2], $reason, $note ) : FW_Shop_Stock::change( (int) $vid, (int) ( $m[1] . $m[2] ), $reason, $note );
			is_wp_error( $r ) ? $bad++ : $n++;
		}
		$msg = sprintf( _n( '%d stock count saved.', '%d stock counts saved.', $n, 'fw' ), $n ) . ( $bad ? ' ' . sprintf( _n( '%d was not a number and was left alone.', '%d were not numbers and were left alone.', $bad, 'fw' ), $bad ) : '' );
		self::back( self::STOCK, $msg, array(), $bad && ! $n );
	}

	/* ------------------------------------------------------------------ Enquiries */

	/**
	 * @internal
	 */
	public static function _enquiries() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to see this.', 'fw' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification
		$args = array(
			'status'   => isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '',
			'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'page'     => max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ),
			'per_page' => 30,
		);
		// phpcs:enable
		$rows     = FW_Shop_Catalog_Mode::query( $args );
		$total    = FW_Shop_Catalog_Mode::count( $args );
		$statuses = FW_Shop_Catalog_Mode::statuses();
		$base     = admin_url( 'admin.php?page=' . self::ENQUIRIES );
		$do       = function ( $id, $what, $label, $class = 'button' ) {
			return '<button class="' . esc_attr( $class ) . '" name="do" value="' . esc_attr( $what . ':' . (int) $id ) . '">' . esc_html( $label ) . '</button>';
		};
		?>
		<div class="wrap fw-shop-admin">
			<h1><?php esc_html_e( 'Enquiries', 'fw' ); ?></h1>
			<?php self::notice(); ?>
			<p class="description"><?php esc_html_e( 'What visitors asked about your products. Each one was emailed to you when it arrived; answering from here opens your email program.', 'fw' ); ?></p>
			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( $base ); ?>" class="<?php echo '' === $args['status'] ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'fw' ); ?> <span class="count">(<?php echo (int) FW_Shop_Catalog_Mode::count(); ?>)</span></a></li>
				<?php foreach ( $statuses as $key => $label ) : ?>
					<li>| <a href="<?php echo esc_url( add_query_arg( 'status', $key, $base ) ); ?>" class="<?php echo $key === $args['status'] ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?> <span class="count">(<?php echo (int) FW_Shop_Catalog_Mode::count( array( 'status' => $key ) ); ?>)</span></a></li>
				<?php endforeach; ?>
			</ul>
			<form method="get" class="fw-shop-search">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::ENQUIRIES ); ?>">
				<label class="screen-reader-text" for="fw-shop-enq-s"><?php esc_html_e( 'Search enquiries', 'fw' ); ?></label>
				<input id="fw-shop-enq-s" type="search" name="s" value="<?php echo esc_attr( $args['search'] ); ?>" placeholder="<?php esc_attr_e( 'Name, email or product', 'fw' ); ?>">
				<button class="button"><?php esc_html_e( 'Search', 'fw' ); ?></button>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="fw_shop_enquiry">
				<?php wp_nonce_field( 'fw_shop_enquiry' ); ?>
				<table class="wp-list-table widefat striped fw-shop-table">
					<thead><tr><th><?php esc_html_e( 'From', 'fw' ); ?></th><th><?php esc_html_e( 'About', 'fw' ); ?></th><th><?php esc_html_e( 'Message', 'fw' ); ?></th><th><?php esc_html_e( 'Received', 'fw' ); ?></th><th><?php esc_html_e( 'Status', 'fw' ); ?></th><th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'fw' ); ?></span></th></tr></thead>
					<tbody>
						<?php if ( ! $rows ) : ?>
							<tr><td colspan="6" class="fw-shop-empty"><?php echo esc_html( '' !== $args['search'] || '' !== $args['status'] ? __( 'No enquiry matches.', 'fw' ) : __( 'No enquiries yet. They appear here when a visitor uses the button on a product.', 'fw' ) ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $rows as $e ) : ?>
							<?php $reply = 'mailto:' . rawurlencode( $e['email'] ) . '?subject=' . rawurlencode( sprintf( __( 'Your question about %s', 'fw' ), $e['item'] ) ); ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $e['name'] ); ?></strong><br>
									<a href="<?php echo esc_url( 'mailto:' . $e['email'] ); ?>"><?php echo esc_html( $e['email'] ); ?></a>
									<?php echo '' !== $e['phone'] ? '<br>' . esc_html( $e['phone'] ) : ''; ?>
									<?php if ( $e['crm_contact'] && class_exists( 'FW_CRM_Contacts' ) ) : ?>
										<br><span class="description"><?php esc_html_e( 'In the CRM', 'fw' ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo $e['product_id'] && get_post( $e['product_id'] ) ? '<a href="' . esc_url( (string) get_edit_post_link( $e['product_id'] ) ) . '">' . esc_html( $e['item'] ) . '</a>' : esc_html( $e['item'] ); ?><?php echo $e['qty'] > 1 ? '<br><span class="description">' . esc_html( sprintf( __( 'Quantity: %d', 'fw' ), $e['qty'] ) ) . '</span>' : ''; ?></td>
								<td><?php echo nl2br( esc_html( (string) $e['message'] ) ); ?></td>
								<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $e['created_at'] ) ); ?></td>
								<td><span class="fw-shop-tag fw-shop-tag--enq-<?php echo esc_attr( $e['status'] ); ?>"><?php echo esc_html( $statuses[ $e['status'] ] ?? $e['status'] ); ?></span></td>
								<td class="fw-shop-actions">
									<a class="button button-primary" href="<?php echo esc_attr( $reply ); ?>"><?php esc_html_e( 'Reply', 'fw' ); ?></a>
									<?php
									// phpcs:disable WordPress.Security.EscapeOutput -- built and escaped by $do
									echo 'answered' !== $e['status'] ? $do( $e['id'], 'answered', __( 'Mark answered', 'fw' ) ) : '';
									echo 'closed' !== $e['status'] ? $do( $e['id'], 'closed', __( 'Close', 'fw' ) ) : $do( $e['id'], 'new', __( 'Reopen', 'fw' ) );
									// phpcs:enable
									?>
									<button class="button-link button-link-delete" name="do" value="<?php echo esc_attr( 'delete:' . (int) $e['id'] ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this enquiry?', 'fw' ) ); ?>');"><?php esc_html_e( 'Delete', 'fw' ); ?></button>
								</td>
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

	/** @internal */
	public static function _enquiry_action() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fw' ) );
		}
		check_admin_referer( 'fw_shop_enquiry' );
		$parts = explode( ':', isset( $_POST['do'] ) ? sanitize_text_field( wp_unslash( $_POST['do'] ) ) : '' );
		$what  = sanitize_key( $parts[0] );
		$id    = absint( $parts[1] ?? 0 );
		if ( 'delete' === $what ) {
			FW_Shop_Catalog_Mode::delete( $id );
			self::back( self::ENQUIRIES, __( 'Enquiry deleted.', 'fw' ) );
		}
		FW_Shop_Catalog_Mode::set_status( $id, $what );
		self::back( self::ENQUIRIES, __( 'Enquiry updated.', 'fw' ) );
	}

	/* ------------------------------------------------------------------ Settings */

	/**
	 * @internal
	 */
	public static function _settings() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to change shop settings.', 'fw' ) );
		}
		$s      = FW_Shop_Settings::all();
		$shared = class_exists( 'FW_Payments_Gateways' );
		$select = function ( $key, array $choices ) use ( $s ) {
			$html = '<select id="fw-shop-' . esc_attr( $key ) . '" name="s[' . esc_attr( $key ) . ']">';
			foreach ( $choices as $v => $label ) {
				$html .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) $s[ $key ], (string) $v, false ) . '>' . esc_html( $label ) . '</option>';
			}
			return $html . '</select>';
		};
		$text = function ( $key, $class = 'regular-text', $type = 'text', $more = '' ) use ( $s ) {
			return '<input id="fw-shop-' . esc_attr( $key ) . '" type="' . esc_attr( $type ) . '" name="s[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $s[ $key ] ) . '" class="' . esc_attr( $class ) . '" ' . $more . '>';
		};
		?>
		<div class="wrap fw-shop-admin">
			<h1><?php esc_html_e( 'Shop settings', 'fw' ); ?></h1>
			<?php self::notice(); ?>
			<?php
			$selling = ! empty( $s['selling'] );
			$pages   = function ( $key ) use ( $s ) {
				return wp_dropdown_pages( array( 'name' => 's[' . $key . ']', 'id' => 'fw-shop-' . $key, 'selected' => (int) $s[ $key ], 'show_option_none' => esc_html__( 'Choose a page', 'fw' ), 'option_none_value' => '0', 'echo' => 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			};
			?>
			<div class="fw-shop-panel fw-shop-mode">
				<h2><?php esc_html_e( 'What the shop does', 'fw' ); ?> <span class="fw-shop-tag fw-shop-tag--in"><?php echo esc_html( $selling ? __( 'Selling online', 'fw' ) : __( 'Catalog mode', 'fw' ) ); ?></span></h2>
				<?php if ( $selling ) : ?>
					<p><?php esc_html_e( 'Visitors can put products in a cart and pay. Orders arrive under Shop → Orders.', 'fw' ); ?></p>
					<ul class="fw-shop-checklist">
						<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=fw-payments-settings' ) ); ?>"><?php esc_html_e( 'Ways to pay', 'fw' ); ?></a>: <?php echo esc_html( class_exists( 'FW_Payments' ) && FW_Payments::methods( array( 'currency' => FW_Shop_Settings::currency(), 'amount' => 1 ) ) ? __( 'ready', 'fw' ) : __( 'none switched on yet, so nobody can pay', 'fw' ) ); ?></li>
						<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=fw-shop-delivery' ) ); ?>"><?php esc_html_e( 'Delivery', 'fw' ); ?></a>: <?php echo esc_html( FW_Shop_Shipping::zones() ? sprintf( _n( '%d zone', '%d zones', count( FW_Shop_Shipping::zones() ), 'fw' ), count( FW_Shop_Shipping::zones() ) ) : __( 'no zones, so delivery is free everywhere', 'fw' ) ); ?></li>
						<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=fw-payments-tax' ) ); ?>"><?php esc_html_e( 'Tax and invoices', 'fw' ); ?></a></li>
					</ul>
				<?php else : ?>
					<p><?php esc_html_e( 'The shop shows your products without selling them: there is no cart and no checkout. Switch selling on when you are ready; every product stays as it is, and you can switch back.', 'fw' ); ?></p>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fw_shop_selling">
					<?php wp_nonce_field( 'fw_shop_selling' ); ?>
					<?php if ( $selling ) : ?>
						<button class="button" onclick="return confirm('<?php echo esc_js( __( 'Go back to catalog mode? The cart and checkout stop working; orders already placed are kept.', 'fw' ) ); ?>');"><?php esc_html_e( 'Go back to catalog mode', 'fw' ); ?></button>
					<?php else : ?>
						<button class="button button-primary" name="on" value="1"><?php esc_html_e( 'Start selling online', 'fw' ); ?></button>
						<span class="description"><?php esc_html_e( 'Makes a Cart page and a Checkout page, and switches Payments on.', 'fw' ); ?></span>
					<?php endif; ?>
				</form>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="fw_shop_settings">
				<?php wp_nonce_field( 'fw_shop_settings' ); ?>

				<?php if ( $selling ) : ?>
				<div class="fw-shop-panel">
					<h2><?php esc_html_e( 'Checkout', 'fw' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="fw-shop-cart_page"><?php esc_html_e( 'Cart page', 'fw' ); ?></label></th>
							<td><?php echo $pages( 'cart_page' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'The page that holds the Cart element.', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-checkout_page"><?php esc_html_e( 'Checkout page', 'fw' ); ?></label></th>
							<td><?php echo $pages( 'checkout_page' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'The page that holds the Checkout element. A buyer also sees their order on it afterwards.', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-guest_checkout"><?php esc_html_e( 'Who can buy', 'fw' ); ?></label></th>
							<td><?php echo $select( 'guest_checkout', array( 'yes' => __( 'Anyone (an account is offered, not required)', 'fw' ), 'no' => __( 'Only people who are logged in', 'fw' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-terms_url"><?php esc_html_e( 'Terms page', 'fw' ); ?></label></th>
							<td><?php echo $text( 'terms_url', 'regular-text', 'url', 'placeholder="https://"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'When filled in, the buyer must tick "I agree to the terms" to order.', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-order_email"><?php esc_html_e( 'Tell me about new orders at', 'fw' ); ?></label></th>
							<td><?php echo $text( 'order_email', 'regular-text', 'text', 'placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'Empty: the site\'s admin email. Several addresses: separate them with commas.', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-order_prefix"><?php esc_html_e( 'Order numbers start with', 'fw' ); ?></label></th>
							<td><?php echo $text( 'order_prefix', 'small-text', 'text', 'maxlength="12"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'For example S- gives S-1001, S-1002…', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-add_label"><?php esc_html_e( 'Add to cart button', 'fw' ); ?></label></th>
							<td><?php echo $text( 'add_label', 'regular-text', 'text', 'maxlength="60" placeholder="' . esc_attr__( 'Add to cart', 'fw' ) . '"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'The words on a product page\'s button, for example "Add to my pile". The Products element and the header cart have their own.', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-hold_minutes"><?php esc_html_e( 'Keep items for a buyer who is paying', 'fw' ); ?></label></th>
							<td><?php echo $text( 'hold_minutes', 'small-text', 'number', 'min="5" max="1440"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <?php esc_html_e( 'minutes', 'fw' ); ?>
								<p class="description"><?php esc_html_e( 'While someone is on the payment page nobody else can buy their items. After this long they are offered again.', 'fw' ); ?></p></td>
						</tr>
					</table>
				</div>

				<div class="fw-shop-panel">
					<h2><?php esc_html_e( 'Packing slips', 'fw' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Printed from an order, or for several orders at once from Shop → Orders. Invoices are made by Payments (Payments → Tax and invoices).', 'fw' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="fw-shop-slip_address"><?php esc_html_e( 'Return address', 'fw' ); ?></label></th>
							<td><textarea id="fw-shop-slip_address" name="s[slip_address]" rows="3" class="regular-text" maxlength="500"><?php echo esc_textarea( (string) $s['slip_address'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Printed under "From". Empty: the seller address from Payments, when there is one.', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-slip_note"><?php esc_html_e( 'Note at the bottom', 'fw' ); ?></label></th>
							<td><textarea id="fw-shop-slip_note" name="s[slip_note]" rows="2" class="regular-text" maxlength="500" placeholder="<?php esc_attr_e( 'Thank you for your order!', 'fw' ); ?>"><?php echo esc_textarea( (string) $s['slip_note'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'A thank-you, or how to send something back.', 'fw' ); ?></p></td>
						</tr>
					</table>
				</div>
				<?php endif; ?>

				<div class="fw-shop-panel">
					<h2><?php echo esc_html( $selling ? __( 'Prices and products you do not sell online', 'fw' ) : __( 'Catalog mode', 'fw' ) ); ?></h2>
					<p class="description"><?php echo esc_html( $selling ? __( 'Who sees prices. A product marked "Price on request" has no "Add to cart": it shows the button below instead.', 'fw' ) : __( 'What visitors see in place of a cart.', 'fw' ) ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="fw-shop-show_prices"><?php esc_html_e( 'Prices', 'fw' ); ?></label></th>
							<td><?php echo $select( 'show_prices', array( 'yes' => __( 'Show prices to everyone', 'fw' ), 'members' => __( 'Show prices only to people who are logged in', 'fw' ), 'no' => __( 'Hide all prices', 'fw' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'One product can also hide its own price ("Price on request").', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-button"><?php esc_html_e( 'The button on a product', 'fw' ); ?></label></th>
							<td><?php echo $select( 'button', array( 'enquiry' => __( 'An enquiry form ("Ask about this product")', 'fw' ), 'link' => __( 'A link to an address of yours', 'fw' ), 'none' => __( 'No button', 'fw' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-button_label"><?php esc_html_e( 'Button text', 'fw' ); ?></label></th>
							<td><?php echo $text( 'button_label' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'Empty: "Ask about this product", or "Request a quote" where the price is hidden.', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-button_link"><?php esc_html_e( 'Link address', 'fw' ); ?></label></th>
							<td><?php echo $text( 'button_link', 'regular-text', 'url', 'placeholder="https://"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'Used when the button is a link: a contact page, a WhatsApp address, or tel:+63… for a phone number.', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-enquiry_email"><?php esc_html_e( 'Send enquiries to', 'fw' ); ?></label></th>
							<td><?php echo $text( 'enquiry_email', 'regular-text', 'text', 'placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'Empty: the site\'s admin email. Several addresses: separate them with commas. Every enquiry is also kept under Shop → Enquiries, and added to the CRM when it is active.', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-enquiry_note"><?php esc_html_e( 'Message after sending', 'fw' ); ?></label></th>
							<td><?php echo $text( 'enquiry_note', 'large-text' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'Empty: "Thank you. We will be in touch soon."', 'fw' ); ?></p></td>
						</tr>
					</table>
				</div>

				<div class="fw-shop-panel">
					<h2><?php esc_html_e( 'Money and measures', 'fw' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="fw-shop-currency"><?php esc_html_e( 'Currency', 'fw' ); ?></label></th>
							<td>
								<?php if ( $shared ) : ?>
									<strong><?php echo esc_html( FW_Shop_Settings::currency() ); ?></strong>
									<p class="description"><?php echo wp_kses( sprintf( __( 'Set in <a href="%s">Payments → Settings</a>, so prices and payments always agree.', 'fw' ), esc_url( admin_url( 'admin.php?page=fw-payments-settings' ) ) ), array( 'a' => array( 'href' => true ) ) ); ?></p>
								<?php else : ?>
									<?php echo $text( 'currency', 'fw-shop-upper', 'text', 'maxlength="3" size="4"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
									<p class="description"><?php esc_html_e( 'The three-letter code your prices are in: USD, EUR, GBP, PHP…', 'fw' ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-weight_unit"><?php esc_html_e( 'Weight in', 'fw' ); ?></label></th>
							<td><?php echo $select( 'weight_unit', array( 'kg' => 'kg', 'g' => 'g', 'lb' => 'lb', 'oz' => 'oz' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-size_unit"><?php esc_html_e( 'Sizes in', 'fw' ); ?></label></th>
							<td><?php echo $select( 'size_unit', array( 'cm' => 'cm', 'm' => 'm', 'in' => 'in' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						</tr>
					</table>
				</div>

				<div class="fw-shop-panel">
					<h2><?php esc_html_e( 'Stock', 'fw' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="fw-shop-low_stock"><?php esc_html_e( '"Running low" at', 'fw' ); ?></label></th>
							<td><?php echo $text( 'low_stock', 'small-text', 'number', 'min="0"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'A product is running low when this many or fewer are left. A product can have its own level.', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-low_stock_email"><?php esc_html_e( 'Tell me by email', 'fw' ); ?></label></th>
							<td><?php echo $text( 'low_stock_email' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'One email when a product reaches its low level. Empty: no email.', 'fw' ); ?></p></td>
						</tr>
					</table>
				</div>

				<div class="fw-shop-panel">
					<h2><?php esc_html_e( 'The shop page', 'fw' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="fw-shop-shop_title"><?php esc_html_e( 'Heading', 'fw' ); ?></label></th>
							<td><?php echo $text( 'shop_title', 'regular-text', 'text', 'maxlength="190" placeholder="' . esc_attr__( 'Products', 'fw' ) . '"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'The title at the top of the shop page, for example "All the books". A category page shows the category\'s name.', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-columns"><?php esc_html_e( 'Products in a row', 'fw' ); ?></label></th>
							<td><?php echo $text( 'columns', 'small-text', 'number', 'min="1" max="6"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-phone_columns"><?php esc_html_e( 'Products in a row on phones', 'fw' ); ?></label></th>
							<td><?php echo $select( 'phone_columns', array( '1' => '1', '2' => '2' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<p class="description"><?php esc_html_e( 'Two suits small products with short names; one gives each photo the full width.', 'fw' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="fw-shop-per_page"><?php esc_html_e( 'Products on a page', 'fw' ); ?></label></th>
							<td><?php echo $text( 'per_page', 'small-text', 'number', 'min="1" max="100"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Addresses', 'fw' ); ?></th>
							<td>
								<p><label for="fw-shop-shop_base"><?php esc_html_e( 'The shop page', 'fw' ); ?></label><br><code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code><?php echo $text( 'shop_base', 'fw-shop-slug' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
								<p><label for="fw-shop-product_base"><?php esc_html_e( 'A product', 'fw' ); ?></label><br><code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code><?php echo $text( 'product_base', 'fw-shop-slug' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><code>/blue-mug/</code></p>
								<p><label for="fw-shop-category_base"><?php esc_html_e( 'A category', 'fw' ); ?></label><br><code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code><?php echo $text( 'category_base', 'fw-shop-slug' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><code>/mugs/</code></p>
								<p class="description"><?php esc_html_e( 'The three must differ. Changing one changes every product\'s address, so set them before you share links.', 'fw' ); ?></p>
								<p><a href="<?php echo esc_url( (string) get_post_type_archive_link( FW_Shop_Products::POST_TYPE ) ); ?>"><?php esc_html_e( 'View the shop page', 'fw' ); ?></a></p>
							</td>
						</tr>
					</table>
				</div>
				<?php submit_button( __( 'Save settings', 'fw' ) ); ?>
			</form>
		</div>
		<?php
	}

	/** @internal */
	public static function _save_settings() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to change shop settings.', 'fw' ) );
		}
		check_admin_referer( 'fw_shop_settings' );
		FW_Shop_Settings::save( isset( $_POST['s'] ) ? (array) wp_unslash( $_POST['s'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each key is cleaned in save()
		self::back( self::SETTINGS, __( 'Settings saved.', 'fw' ) );
	}
}
