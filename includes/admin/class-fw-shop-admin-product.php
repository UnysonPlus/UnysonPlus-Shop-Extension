<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * The product editor: one "Product details" box under the description, in tabs.
 *
 *   General     kind of product, featured, price on request, sale dates
 *   Prices and variants   options (Size, Colour) and one row per variant: price, sale price, SKU,
 *               stock, picture. A product without options has one row.
 *   Stock       count it or not, the "running low" level, backorders
 *   Pictures    the gallery (the main picture is WordPress's own "Main picture" box)
 *   Shipping    weight and size
 *   Downloads   the files of a digital product, and their limits
 *
 * Saving goes through FW_Shop_Products::save(). Stock typed here is applied as the DIFFERENCE
 * from what the editor showed, so a sale made while the editor was open is not undone.
 */
class FW_Shop_Admin_Product {

	public static function init() {
		add_action( 'add_meta_boxes_' . FW_Shop_Products::POST_TYPE, array( __CLASS__, '_box' ) );
		add_action( 'save_post_' . FW_Shop_Products::POST_TYPE, array( __CLASS__, '_save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, '_assets' ) );
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, '_classic' ), 20, 2 );
	}

	/** @internal The product editor is a form, not a page of blocks. */
	public static function _classic( $use, $post_type ) {
		return FW_Shop_Products::POST_TYPE === $post_type ? false : $use;
	}

	/** @internal */
	public static function _box() {
		add_meta_box( 'fw-shop-product', __( 'Product details', 'fw' ), array( __CLASS__, '_render' ), FW_Shop_Products::POST_TYPE, 'normal', 'high' );
	}

	/** @internal */
	public static function _assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || FW_Shop_Products::POST_TYPE !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$ext = fw_ext( 'shop' );
		wp_enqueue_media();
		wp_enqueue_script( 'fw-shop-admin-product', FW_Shop_Render::uri( '/static/js/admin-product.js' ), array( 'jquery', 'jquery-ui-sortable' ), $ext->manifest->get_version(), true );
		wp_localize_script( 'fw-shop-admin-product', 'fwShopAdmin', array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'fw_shop_product' ),
			'i18n'  => array(
				'choose'      => __( 'Choose a picture', 'fw' ),
				'use'         => __( 'Use this picture', 'fw' ),
				'gallery'     => __( 'Add pictures to the gallery', 'fw' ),
				'add'         => __( 'Add to the gallery', 'fw' ),
				'remove'      => __( 'Remove', 'fw' ),
				'one'         => __( 'This product', 'fw' ),
				'optionName'  => __( 'Option name, e.g. Size', 'fw' ),
				'optionVals'  => __( 'Values, separated by commas: S, M, L', 'fw' ),
				'buttons'     => __( 'Buttons', 'fw' ),
				'swatch'      => __( 'Colour swatches', 'fw' ),
				'select'      => __( 'A drop-down list', 'fw' ),
				'removeOpt'   => __( 'Remove this option', 'fw' ),
				'colourOf'    => __( 'Colour of %s', 'fw' ),
				'tooMany'     => __( 'That makes more than 200 variants. Use fewer values.', 'fw' ),
				'uploading'   => __( 'Uploading…', 'fw' ),
				'uploadFail'  => __( 'The upload did not work.', 'fw' ),
				'fileName'    => __( 'The name the customer sees', 'fw' ),
				'fileUrl'     => __( 'https://… the address of the file', 'fw' ),
				'stored'      => __( 'Kept on this site, protected', 'fw' ),
				'price'       => __( 'Price', 'fw' ),
				'sale'        => __( 'Sale price', 'fw' ),
				'sku'         => __( 'SKU', 'fw' ),
				'stock'       => __( 'Stock', 'fw' ),
				'picture'     => __( 'Picture', 'fw' ),
				'cutout'      => __( 'Cut-out (optional)', 'fw' ),
				'cutoutNone'  => __( 'Add a cut-out', 'fw' ),
				'variant'     => __( 'Variant', 'fw' ),
				'sell'        => __( 'Offer it', 'fw' ),
				'groupName'   => __( 'Group name, e.g. Toppings', 'fw' ),
				'min'         => __( 'Choose at least', 'fw' ),
				'max'         => __( 'At most (0 = no limit)', 'fw' ),
				'free'        => __( 'Included in the price', 'fw' ),
				'repeat'      => __( 'A choice can be picked more than once', 'fw' ),
				'removeGroup' => __( 'Remove this group', 'fw' ),
				'choice'      => __( 'Choice', 'fw' ),
				'extra'       => __( 'Extra price', 'fw' ),
				'stockFrom'   => __( 'Stock from', 'fw' ),
				'noStock'     => __( 'No stock limit', 'fw' ),
				'offToday'    => __( 'Not today', 'fw' ),
				'addChoice'   => __( 'Add a choice', 'fw' ),
				'up'          => __( 'Move up', 'fw' ),
			),
		) );
	}

	/**
	 * @internal
	 */
	public static function _render( $post ) {
		$m        = FW_Shop_Products::meta( $post->ID );
		$variants = array();
		foreach ( FW_Shop_Variants::for_product( $post->ID ) as $v ) {
			$img        = $v['image_id'] ? wp_get_attachment_image_src( $v['image_id'], 'thumbnail' ) : null;
			$variants[] = array(
				'id'         => $v['id'],
				'attrs'      => (object) $v['attrs'],
				'sku'        => $v['sku'],
				'price'      => $v['price'] > 0 || $v['id'] ? FW_Shop_Settings::plain( $v['price'] ) : '',
				'sale_price' => null === $v['sale_price'] ? '' : FW_Shop_Settings::plain( $v['sale_price'] ),
				'stock'      => $v['stock'],
				'image_id'   => $v['image_id'],
				'image'      => $img ? $img[0] : '',
				'enabled'    => $v['enabled'],
			);
		}
		$gallery = array();
		foreach ( $m['gallery'] as $id ) {
			$img = wp_get_attachment_image_src( $id, 'thumbnail' );
			if ( $img ) {
				$gallery[] = array( 'id' => $id, 'url' => $img[0] );
			}
		}
		$addons = $m['addons'];
		foreach ( $addons as $gi => $g ) {
			foreach ( $g['choices'] as $ci => $c ) {
				$img = $c['image_id'] ? wp_get_attachment_image_src( $c['image_id'], 'thumbnail' ) : null;
				$addons[ $gi ]['choices'][ $ci ]['image'] = $img ? $img[0] : '';
				$heap = ! empty( $c['heap_id'] ) ? wp_get_attachment_image_src( $c['heap_id'], 'thumbnail' ) : null;
				$addons[ $gi ]['choices'][ $ci ]['heap']  = $heap ? $heap[0] : '';
				$addons[ $gi ]['choices'][ $ci ]['price'] = $c['price'] > 0 ? FW_Shop_Settings::plain( $c['price'] ) : '';
			}
		}
		$state = array( 'options' => $m['options'], 'variants' => $variants, 'gallery' => $gallery, 'files' => $m['files'], 'addons' => $addons, 'stock' => self::stock_variants( $post->ID ), 'currency' => FW_Shop_Settings::currency() );
		$tabs  = array(
			'general'  => __( 'General', 'fw' ),
			'variants' => __( 'Prices and variants', 'fw' ),
			'stock'    => __( 'Stock', 'fw' ),
			'pictures' => __( 'Pictures', 'fw' ),
			'shipping' => __( 'Shipping', 'fw' ),
			'files'    => __( 'Downloads', 'fw' ),
			'addons'   => __( 'Add-ons', 'fw' ),
		);
		wp_nonce_field( 'fw_shop_product_' . $post->ID, 'fw_shop_nonce' );
		?>
		<div class="fw-shop-editor" data-state="<?php echo esc_attr( wp_json_encode( $state ) ); ?>">
			<div class="fw-shop-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Product details', 'fw' ); ?>">
				<?php $n = 0; foreach ( $tabs as $key => $label ) : ?>
					<button type="button" role="tab" id="fw-shop-tab-<?php echo esc_attr( $key ); ?>" aria-controls="fw-shop-panel-<?php echo esc_attr( $key ); ?>" aria-selected="<?php echo 0 === $n ? 'true' : 'false'; ?>" <?php echo 0 === $n ? '' : 'tabindex="-1"'; ?> data-tab="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></button>
				<?php $n++; endforeach; ?>
			</div>

			<div class="fw-shop-tabpanel" role="tabpanel" id="fw-shop-panel-general" aria-labelledby="fw-shop-tab-general">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="fw-shop-type"><?php esc_html_e( 'What it is', 'fw' ); ?></label></th>
						<td><select id="fw-shop-type" name="fw_shop[type]">
							<?php foreach ( FW_Shop_Products::types() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $m['type'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Show it off', 'fw' ); ?></th>
						<td><label><input type="checkbox" name="fw_shop[featured]" value="1" <?php checked( ! empty( $m['featured'] ) ); ?>> <?php esc_html_e( 'A featured product (a Products element can show only these)', 'fw' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Price on request', 'fw' ); ?></th>
						<td><label><input type="checkbox" name="fw_shop[price_hidden]" value="1" <?php checked( ! empty( $m['price_hidden'] ) ); ?>> <?php esc_html_e( 'Hide this product\'s price from visitors', 'fw' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Sale runs', 'fw' ); ?></th>
						<td>
							<label><?php esc_html_e( 'From', 'fw' ); ?> <input type="date" name="fw_shop[sale_from]" value="<?php echo esc_attr( $m['sale_from'] ); ?>"></label>
							<label style="margin-left:12px"><?php esc_html_e( 'Last day', 'fw' ); ?> <input type="date" name="fw_shop[sale_to]" value="<?php echo esc_attr( $m['sale_to'] ); ?>"></label>
							<p class="description"><?php esc_html_e( 'The sale prices (next tab) apply between these days. Empty = whenever a sale price is filled in.', 'fw' ); ?></p>
						</td>
					</tr>
				</table>
				<p class="description"><?php esc_html_e( 'The name is the title above, the long description is the big text box, and the short description is WordPress\'s "Excerpt" box. The main picture is the "Main picture" box at the side.', 'fw' ); ?></p>
			</div>

			<div class="fw-shop-tabpanel" role="tabpanel" id="fw-shop-panel-variants" aria-labelledby="fw-shop-tab-variants" hidden>
				<h3><?php esc_html_e( 'Options', 'fw' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Does it come in sizes, colours or another choice? Add up to three options. Every combination becomes a variant below, with its own price, stock and picture. No options = one price.', 'fw' ); ?></p>
				<div class="fw-shop-options-editor" data-options></div>
				<p><button type="button" class="button" data-add-option><?php esc_html_e( 'Add an option', 'fw' ); ?></button></p>

				<h3><?php echo esc_html( sprintf( __( 'Prices (%s)', 'fw' ), FW_Shop_Settings::currency() ) ); ?></h3>
				<p class="fw-shop-bulk" data-bulk hidden>
					<label for="fw-shop-bulk-price"><?php esc_html_e( 'Give every variant this price', 'fw' ); ?></label>
					<input id="fw-shop-bulk-price" type="text" size="8" inputmode="decimal" data-bulk-price>
					<button type="button" class="button" data-bulk-apply><?php esc_html_e( 'Apply', 'fw' ); ?></button>
				</p>
				<div class="fw-shop-variants-wrap"><table class="widefat fw-shop-variants" data-variants></table></div>
				<p class="description"><?php esc_html_e( 'A sale price lower than the price shows the old price crossed out. Stock is only used when the product counts its stock (Stock tab).', 'fw' ); ?></p>
			</div>

			<div class="fw-shop-tabpanel" role="tabpanel" id="fw-shop-panel-stock" aria-labelledby="fw-shop-tab-stock" hidden>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Count it', 'fw' ); ?></th>
						<td><label><input type="checkbox" name="fw_shop[manage_stock]" value="1" data-manage-stock <?php checked( ! empty( $m['manage_stock'] ) ); ?>> <?php esc_html_e( 'Count the stock of this product', 'fw' ); ?></label>
							<p class="description"><?php esc_html_e( 'Off: it is always available (a service, something made to order). On: type how many you have next to each variant, in the Prices and variants tab.', 'fw' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="fw-shop-low"><?php esc_html_e( '"Running low" at', 'fw' ); ?></label></th>
						<td><input id="fw-shop-low" type="number" min="0" class="small-text" name="fw_shop[low_stock]" value="<?php echo esc_attr( (string) $m['low_stock'] ); ?>" placeholder="<?php echo esc_attr( (string) FW_Shop_Settings::get( 'low_stock' ) ); ?>">
							<p class="description"><?php esc_html_e( 'Empty = the shop\'s own level (Shop → Settings).', 'fw' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="fw-shop-back"><?php esc_html_e( 'When it runs out', 'fw' ); ?></label></th>
						<td><select id="fw-shop-back" name="fw_shop[backorders]">
							<option value="no" <?php selected( $m['backorders'], 'no' ); ?>><?php esc_html_e( 'It cannot be ordered ("Out of stock")', 'fw' ); ?></option>
							<option value="notify" <?php selected( $m['backorders'], 'notify' ); ?>><?php esc_html_e( 'It can still be ordered, and the customer is told ("Available on backorder")', 'fw' ); ?></option>
							<option value="yes" <?php selected( $m['backorders'], 'yes' ); ?>><?php esc_html_e( 'It can still be ordered, without saying so', 'fw' ); ?></option>
						</select></td>
					</tr>
				</table>
				<?php if ( 'auto-draft' !== $post->post_status ) : ?>
					<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . FW_Shop_Admin::STOCK ) ); ?>"><?php esc_html_e( 'Open the stock screen (restock, corrections, history)', 'fw' ); ?></a></p>
				<?php endif; ?>
			</div>

			<div class="fw-shop-tabpanel" role="tabpanel" id="fw-shop-panel-pictures" aria-labelledby="fw-shop-tab-pictures" hidden>
				<p class="description"><?php esc_html_e( 'More pictures of the product, shown under the main picture. Drag to change their order.', 'fw' ); ?></p>
				<ul class="fw-shop-gallery-editor" data-gallery></ul>
				<input type="hidden" name="fw_shop[gallery]" value="<?php echo esc_attr( implode( ',', $m['gallery'] ) ); ?>" data-gallery-ids>
				<p><button type="button" class="button" data-add-gallery><?php esc_html_e( 'Add pictures', 'fw' ); ?></button></p>
			</div>

			<div class="fw-shop-tabpanel" role="tabpanel" id="fw-shop-panel-shipping" aria-labelledby="fw-shop-tab-shipping" hidden>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="fw-shop-weight"><?php echo esc_html( sprintf( __( 'Weight (%s)', 'fw' ), FW_Shop_Settings::get( 'weight_unit' ) ) ); ?></label></th>
						<td><input id="fw-shop-weight" type="text" class="small-text" inputmode="decimal" name="fw_shop[weight]" value="<?php echo esc_attr( (string) $m['weight'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html( sprintf( __( 'Size (%s)', 'fw' ), FW_Shop_Settings::get( 'size_unit' ) ) ); ?></th>
						<td>
							<?php foreach ( array( 'length' => __( 'Length', 'fw' ), 'width' => __( 'Width', 'fw' ), 'height' => __( 'Height', 'fw' ) ) as $key => $label ) : ?>
								<label><?php echo esc_html( $label ); ?> <input type="text" class="small-text" inputmode="decimal" name="fw_shop[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $m[ $key ] ); ?>"></label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Shown on the product page, and used for delivery prices once the shop sells.', 'fw' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="fw-shop-tabpanel" role="tabpanel" id="fw-shop-panel-files" aria-labelledby="fw-shop-tab-files" hidden>
				<p class="description"><?php esc_html_e( 'For a digital product: the files the customer gets. A file you upload here is kept where nobody can reach it by its address; customers download it through a link of their own. A large file can stay on a file host: add its address instead.', 'fw' ); ?></p>
				<ul class="fw-shop-files-editor" data-files></ul>
				<p>
					<label class="button"><?php esc_html_e( 'Upload a file', 'fw' ); ?> <input type="file" data-upload-file hidden></label>
					<button type="button" class="button" data-add-url><?php esc_html_e( 'Add a file by its address', 'fw' ); ?></button>
					<span class="fw-shop-upload-status" role="status" aria-live="polite" data-upload-status></span>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="fw-shop-dl-limit"><?php esc_html_e( 'Downloads allowed', 'fw' ); ?></label></th>
						<td><input id="fw-shop-dl-limit" type="number" min="0" class="small-text" name="fw_shop[download_limit]" value="<?php echo esc_attr( $m['download_limit'] ? (string) $m['download_limit'] : '' ); ?>"> <span class="description"><?php esc_html_e( 'Per purchase. Empty = no limit.', 'fw' ); ?></span></td>
					</tr>
					<tr>
						<th scope="row"><label for="fw-shop-dl-days"><?php esc_html_e( 'Link works for', 'fw' ); ?></label></th>
						<td><input id="fw-shop-dl-days" type="number" min="0" class="small-text" name="fw_shop[download_days]" value="<?php echo esc_attr( $m['download_days'] ? (string) $m['download_days'] : '' ); ?>"> <?php esc_html_e( 'days', 'fw' ); ?> <span class="description"><?php esc_html_e( 'Empty = for ever.', 'fw' ); ?></span></td>
					</tr>
				</table>
				<p class="description"><?php esc_html_e( 'Download links are sent with an order, once the shop sells.', 'fw' ); ?></p>
			</div>

			<div class="fw-shop-tabpanel" role="tabpanel" id="fw-shop-panel-addons" aria-labelledby="fw-shop-tab-addons" hidden>
				<p class="description"><?php esc_html_e( 'Extras the customer picks with this product, sold as one line in the cart: toppings for a bowl, flavours for a box. Each group has its own rule (choose exactly 6, up to 3, or none), and its first picks can be included in the price.', 'fw' ); ?></p>
				<div class="fw-shop-addons-editor" data-addons></div>
				<input type="hidden" name="fw_shop[addons]" value="<?php echo esc_attr( (string) wp_json_encode( $m['addons'] ) ); ?>" data-addons-json>
				<p><button type="button" class="button" data-add-group><?php esc_html_e( 'Add a group', 'fw' ); ?></button></p>
				<p class="description"><?php esc_html_e( '"Stock from" takes the stock of another variant, such as the single bun of the same flavour: when it runs out, the choice shows as sold out. "Not today" hides a choice for now without removing it.', 'fw' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * The variants an add-on can draw its stock from: those of products that count their stock.
	 *
	 * @return array [ { id, label } ]
	 */
	private static function stock_variants( $exclude ) {
		$out = array();
		$ids = get_posts( array( 'post_type' => FW_Shop_Products::POST_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => 300, 'fields' => 'ids', 'orderby' => 'title', 'order' => 'ASC', 'post__not_in' => array( (int) $exclude ) ) );
		foreach ( $ids as $id ) {
			if ( ! FW_Shop_Products::meta( $id )['manage_stock'] ) {
				continue;
			}
			foreach ( FW_Shop_Variants::for_product( $id ) as $v ) {
				$label = FW_Shop_Variants::label( $v );
				$out[] = array( 'id' => (int) $v['id'], 'label' => get_the_title( $id ) . ( '' !== $label ? ' - ' . $label : '' ) . ( '' !== $v['sku'] ? ' (' . $v['sku'] . ')' : '' ) );
			}
		}
		return $out;
	}

	/**
	 * @internal
	 */
	public static function _save( $post_id, $post ) {
		if ( ! isset( $_POST['fw_shop_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fw_shop_nonce'] ) ), 'fw_shop_product_' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in   = isset( $_POST['fw_shop'] ) ? (array) wp_unslash( $_POST['fw_shop'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by FW_Shop_Products::clean_meta() and FW_Shop_Variants::sync()
		$data = array(
			'type'           => (string) ( $in['type'] ?? 'physical' ),
			'featured'       => ! empty( $in['featured'] ),
			'price_hidden'   => ! empty( $in['price_hidden'] ),
			'sale_from'      => (string) ( $in['sale_from'] ?? '' ),
			'sale_to'        => (string) ( $in['sale_to'] ?? '' ),
			'manage_stock'   => ! empty( $in['manage_stock'] ),
			'low_stock'      => (string) ( $in['low_stock'] ?? '' ),
			'backorders'     => (string) ( $in['backorders'] ?? 'no' ),
			'weight'         => (string) ( $in['weight'] ?? '' ),
			'length'         => (string) ( $in['length'] ?? '' ),
			'width'          => (string) ( $in['width'] ?? '' ),
			'height'         => (string) ( $in['height'] ?? '' ),
			'gallery'        => array_filter( array_map( 'intval', explode( ',', (string) ( $in['gallery'] ?? '' ) ) ) ),
			'download_limit' => (int) ( $in['download_limit'] ?? 0 ),
			'download_days'  => (int) ( $in['download_days'] ?? 0 ),
			'files'          => array_values( array_filter( (array) ( $in['files'] ?? array() ), 'is_array' ) ),
			'options'        => array_slice( array_values( array_filter( (array) ( $in['options'] ?? array() ), 'is_array' ) ), 0, 3 ),
		);
		if ( isset( $in['addons'] ) ) {
			$data['addons'] = (string) $in['addons']; // JSON, cleaned by FW_Shop_Addons::clean()
		}
		$have = array();
		foreach ( FW_Shop_Variants::for_product( $post_id ) as $v ) {
			$have[ $v['id'] ] = $v;
		}
		$rows   = array();
		$deltas = array();
		foreach ( array_slice( array_values( array_filter( (array) ( $in['variants'] ?? array() ), 'is_array' ) ), 0, 200 ) as $r ) {
			$attrs = json_decode( (string) ( $r['attrs'] ?? '{}' ), true );
			$id    = (int) ( $r['id'] ?? 0 );
			$row   = array(
				'id'         => $id,
				'attrs'      => is_array( $attrs ) ? $attrs : array(),
				'sku'        => (string) ( $r['sku'] ?? '' ),
				'price'      => (string) ( $r['price'] ?? '' ),
				'sale_price' => (string) ( $r['sale_price'] ?? '' ),
				'image_id'   => (int) ( $r['image_id'] ?? 0 ),
				'enabled'    => ! empty( $r['enabled'] ),
			);
			$typed = trim( (string) ( $r['stock'] ?? '' ) );
			if ( '' !== $typed && is_numeric( $typed ) ) {
				if ( $id && isset( $have[ $id ] ) ) {
					// The difference from what the editor showed: a sale made meanwhile stays counted.
					$was = is_numeric( $r['stock_was'] ?? null ) ? (int) $r['stock_was'] : $have[ $id ]['stock'];
					if ( (int) $typed !== $was ) {
						$deltas[ $id ] = (int) $typed - $was;
					}
				} else {
					$row['stock'] = (int) $typed; // a new variant: its first count
				}
			}
			$rows[] = $row;
		}
		$data['variants'] = $rows ? $rows : array( array( 'attrs' => array() ) );
		FW_Shop_Products::save( $post_id, $data );
		foreach ( $deltas as $id => $delta ) {
			if ( FW_Shop_Variants::get( $id ) ) {
				FW_Shop_Stock::change( $id, $delta, 'adjust', __( 'Changed in the product editor', 'fw' ) );
			}
		}
	}
}
