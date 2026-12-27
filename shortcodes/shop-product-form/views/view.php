<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * @var array $atts
 *
 * The Product form: one product (or several, as size tabs) ordered on any page. Each add-on group
 * becomes a set of photo cards with − / + buttons; a receipt and, for a fixed-size box, a box that
 * fills as choices are picked. Everything is printed here; static/js/product-form.js keeps the
 * counts, the box and the receipt (a first sum from the card prices at once, then the price from the API) and adds to the cart.
 */

if ( ! class_exists( 'FW_Shop_Products' ) || ! class_exists( 'FW_Shop_Addons' ) ) {
	return;
}

$fw_pf_att = function ( $key, $default ) use ( $atts ) {
	return isset( $atts[ $key ] ) && '' !== $atts[ $key ] && array() !== $atts[ $key ] ? $atts[ $key ] : $default;
};
$fw_pf_on = function ( $key, $default ) use ( $fw_pf_att ) {
	$v = $fw_pf_att( $key, $default );
	return true === $v || in_array( strtolower( (string) $v ), array( 'yes', 'true', '1', 'on' ), true );
};
$fw_pf_editor = function_exists( 'fw_is_editor_context' ) && fw_is_editor_context();
$fw_pf_note   = function ( $text ) use ( $fw_pf_editor ) {
	if ( $fw_pf_editor && function_exists( 'sc_editor_notice' ) ) {
		echo sc_editor_notice( $text ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
};

if ( ! FW_Shop_Settings::selling() ) {
	$fw_pf_note( __( 'The Product form needs the shop to sell: turn on the cart under Shop → Settings.', 'fw' ) );
	return;
}

/* The products, in the order chosen. */
$fw_pf_ids = $fw_pf_att( 'products', array() );
$fw_pf_ids = is_array( $fw_pf_ids ) ? $fw_pf_ids : array_filter( array_map( 'trim', explode( ',', (string) $fw_pf_ids ) ) );
$fw_pf_products = array();
foreach ( array_slice( array_map( 'intval', $fw_pf_ids ), 0, 8 ) as $fw_pf_id ) {
	$p = $fw_pf_id ? FW_Shop_Products::get( $fw_pf_id ) : null;
	if ( ! $p || 'publish' !== $p['status'] || ! FW_Shop_Catalog_Mode::shows_price( $p ) ) {
		continue;
	}
	$v = FW_Shop_Products::default_variant( $p );
	if ( ! $v ) {
		continue;
	}
	$fw_pf_products[] = array( 'p' => $p, 'v' => $v );
}
if ( ! $fw_pf_products ) {
	$fw_pf_note( __( 'Choose a product in the Product form\'s settings (one that is published and shows its price).', 'fw' ) );
	return;
}

$fw_pf_site     = get_bloginfo( 'name' );
$fw_pf_tag      = in_array( $fw_pf_att( 'heading_tag', 'h3' ), array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p' ), true ) ? $fw_pf_att( 'heading_tag', 'h3' ) : 'h3';
$fw_pf_excerpt  = $fw_pf_on( 'show_excerpt', 'yes' );
$fw_pf_box      = $fw_pf_on( 'show_box', 'yes' );
$fw_pf_receipt  = $fw_pf_on( 'show_receipt', 'yes' );
$fw_pf_cols     = max( 2, min( 6, (int) $fw_pf_att( 'columns', 4 ) ) );
$fw_pf_start    = 'last' === $fw_pf_att( 'start', 'first' ) ? count( $fw_pf_products ) - 1 : 0;
$fw_pf_by_size  = 'title' !== $fw_pf_att( 'tab_label', 'size' );
$fw_pf_button   = (string) $fw_pf_att( 'button_label', __( 'Add box to basket', 'fw' ) );
$fw_pf_reset    = isset( $atts['reset_label'] ) ? (string) $atts['reset_label'] : __( 'Start again', 'fw' );
$fw_pf_money    = array( 'FW_Shop_Settings', 'money' );
$fw_pf_hex      = function ( $c ) {
	return is_string( $c ) && preg_match( '/^(#[0-9a-f]{3,8}|rgba?\([0-9., %]+\))$/i', trim( $c ) ) ? trim( $c ) : '';
};

/** The first group that takes a fixed number, repeatable: the one the box shows. */
$fw_pf_box_group = function ( array $groups ) {
	foreach ( $groups as $g ) {
		if ( $g['repeat'] && $g['max'] > 0 && $g['max'] <= 24 ) {
			return $g;
		}
	}
	return null;
};
/** Slots in columns × rows: 2 = 2×1, 4 = 2×2, 6 = 3×2, 8 = 4×2, 12 = 4×3. */
$fw_pf_grid = function ( $n ) {
	$rows = $n <= 3 ? 1 : ( $n <= 8 ? 2 : (int) ceil( $n / 4 ) );
	return array( (int) ceil( $n / $rows ), $rows );
};

/* A picture and a line for each choice, from the choice or the product it draws its stock from. */
$fw_pf_choice_extra = function ( array $c ) use ( $fw_pf_excerpt ) {
	static $seen = array();
	$key = (int) $c['image_id'] . ':' . (int) $c['variant_id'];
	if ( isset( $seen[ $key ] ) ) {
		return $seen[ $key ];
	}
	$id   = $c['image_id'] ? (int) $c['image_id'] : 0;
	$src  = $id ? wp_get_attachment_image_src( $id, 'medium' ) : null;
	$line = '';
	$from = $c['variant_id'] && class_exists( 'FW_Shop_Variants' ) ? FW_Shop_Variants::get( $c['variant_id'] ) : null;
	$prod = $from ? FW_Shop_Products::get( $from['product_id'] ) : null;
	if ( ! $src && $prod && $prod['image_id'] ) {
		$id  = (int) $prod['image_id'];
		$src = wp_get_attachment_image_src( $id, 'medium' );
	}
	if ( $fw_pf_excerpt && $prod && '' !== trim( $prod['excerpt'] ) ) {
		$line = wp_trim_words( wp_strip_all_tags( $prod['excerpt'] ), 14 );
	}
	return $seen[ $key ] = array( 'src' => $src ? $src[0] : '', 'id' => $src ? $id : 0, 'line' => $line );
};

$atts['base_class']       = 'fw-shop-pf';
$atts['unique_id_prefix'] = 'shop-pf-';
$fw_pf_attr               = function_exists( 'sc_build_wrapper_attr' ) ? sc_build_wrapper_attr( $atts ) : array( 'class' => 'fw-shop-pf' );
$fw_pf_uid                = ! empty( $fw_pf_attr['id'] ) ? $fw_pf_attr['id'] : 'shop-pf-' . wp_rand( 1000, 99999 );
$fw_pf_attr['id']         = $fw_pf_uid;
$fw_pf_style              = '--fw-shop-pf-cols:' . $fw_pf_cols . ';';
if ( '' !== $fw_pf_hex( $fw_pf_att( 'box_color', '' ) ) ) {
	$fw_pf_style .= '--fw-shop-pf-card:' . $fw_pf_hex( $fw_pf_att( 'box_color', '' ) ) . ';';
}
if ( '' !== $fw_pf_hex( $fw_pf_att( 'band_color', '' ) ) ) {
	$fw_pf_style .= '--fw-shop-pf-band:' . $fw_pf_hex( $fw_pf_att( 'band_color', '' ) ) . ';';
}
$fw_pf_attr['style']           = trim( ( isset( $fw_pf_attr['style'] ) ? $fw_pf_attr['style'] . ';' : '' ) . $fw_pf_style, ';' );
$fw_pf_attr['data-fw-shop-pf'] = '';
// How money is written here, so the receipt can show a price the moment a pick is made (the
// server's answer, a moment later, is the one that counts).
$fw_pf_code                  = FW_Shop_Settings::currency();
$fw_pf_attr['data-money']    = wp_json_encode( array(
	's' => FW_Shop_Settings::SYMBOLS[ $fw_pf_code ] ?? $fw_pf_code . ' ',
	'd' => FW_Shop_Settings::decimals( $fw_pf_code ),
	'p' => isset( $GLOBALS['wp_locale'] ) ? $GLOBALS['wp_locale']->number_format['decimal_point'] : '.',
	't' => isset( $GLOBALS['wp_locale'] ) ? $GLOBALS['wp_locale']->number_format['thousands_sep'] : ',',
) );
$fw_pf_attr['data-after']      = 'message' === $fw_pf_att( 'after_add', 'open' ) ? 'message' : 'open';
$fw_pf_attr['data-of']         = __( '%1$d of %2$d chosen', 'fw' );
$fw_pf_attr['data-some']       = __( '%d chosen', 'fw' );
$fw_pf_attr['data-added']      = __( 'Added', 'fw' );
$fw_pf_attr['data-failed']     = __( 'That could not be added. Please try again.', 'fw' );
$fw_pf_attr_html               = function_exists( 'fw_attr_to_html' ) ? fw_attr_to_html( $fw_pf_attr ) : 'class="fw-shop-pf" data-fw-shop-pf';

/* Does any product have a box? (The side column is printed once and shared by the tabs.) */
$fw_pf_any_box = false;
foreach ( $fw_pf_products as $fw_pf_item ) {
	if ( $fw_pf_box_group( (array) $fw_pf_item['p']['addons'] ) ) {
		$fw_pf_any_box = true;
	}
}
$fw_pf_any_box = $fw_pf_box && $fw_pf_any_box;
$fw_pf_lid     = (string) $fw_pf_att( 'lid_label', $fw_pf_site );
$fw_pf_lid_sm  = (string) $fw_pf_att( 'lid_sublabel', '' );
?>
<div <?php echo $fw_pf_attr_html; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<?php if ( count( $fw_pf_products ) > 1 ) : ?>
		<div class="fw-shop-pf__sizes" role="group" aria-label="<?php esc_attr_e( 'Choose a size', 'fw' ); ?>">
			<?php foreach ( $fw_pf_products as $i => $fw_pf_item ) :
				$g    = $fw_pf_box_group( (array) $fw_pf_item['p']['addons'] );
				$name = $fw_pf_by_size && $g ? (string) $g['max'] : $fw_pf_item['p']['title'];
				?>
				<button type="button" data-fw-shop-pf-tab="<?php echo (int) $i; ?>" aria-pressed="<?php echo $i === $fw_pf_start ? 'true' : 'false'; ?>"<?php echo $fw_pf_by_size && $g ? ' aria-label="' . esc_attr( $fw_pf_item['p']['title'] ) . '"' : ''; ?>><?php echo esc_html( $name ); ?> <small><?php echo esc_html( $fw_pf_money( $fw_pf_item['v']['current'] ) ); ?></small></button>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<div class="fw-shop-pf__bench<?php echo $fw_pf_any_box ? ' has-box' : ''; ?>">
		<div class="fw-shop-pf__main">
			<?php foreach ( $fw_pf_products as $i => $fw_pf_item ) :
				$p      = $fw_pf_item['p'];
				$v      = $fw_pf_item['v'];
				$groups = FW_Shop_Addons::for_page( $p );
				$bg     = $fw_pf_box_group( $groups );
				$grid   = $bg ? $fw_pf_grid( (int) $bg['max'] ) : array( 0, 0 );
				?>
				<div class="fw-shop-pf__panel" data-fw-shop-pf-panel="<?php echo (int) $i; ?>"
					data-variant="<?php echo (int) $v['id']; ?>"
					data-out="<?php echo 'out' === $v['status'] ? 1 : 0; ?>"
					data-title="<?php echo esc_attr( $p['title'] ); ?>"
					data-base="<?php echo esc_attr( $fw_pf_money( $v['current'] ) ); ?>"
					data-base-n="<?php echo esc_attr( (float) $v['current'] ); ?>"
					data-box="<?php echo $bg ? esc_attr( $bg['key'] ) : ''; ?>"
					data-slots="<?php echo $bg ? (int) $bg['max'] : 0; ?>"
					data-cols="<?php echo (int) $grid[0]; ?>" data-rows="<?php echo (int) $grid[1]; ?>"
					<?php echo $i === $fw_pf_start ? '' : 'hidden'; ?>>
					<?php if ( ! $groups ) : ?>
						<p class="fw-shop-pf__plain"><?php esc_html_e( 'Nothing to choose for this one: add it as it is.', 'fw' ); ?></p>
					<?php endif; ?>
					<?php foreach ( $groups as $g ) : ?>
						<fieldset class="fw-shop-pf__group" data-group="<?php echo esc_attr( $g['key'] ); ?>" data-min="<?php echo (int) $g['min']; ?>" data-max="<?php echo (int) $g['max']; ?>" data-repeat="<?php echo $g['repeat'] ? 1 : 0; ?>" data-free="<?php echo (int) $g['free']; ?>">
							<legend><span class="fw-shop-pf__gname"><?php echo esc_html( $g['name'] ); ?></span> <span class="fw-shop-pf__rule"><?php echo esc_html( FW_Shop_Addons::rule( $g ) ); ?></span></legend>
							<div class="fw-shop-pf__cards">
								<?php foreach ( $g['choices'] as $c ) :
									$x     = $fw_pf_choice_extra( $c );
									$left  = null === $c['left'] ? '' : (int) $c['left'];
									$state = '';
									if ( $c['out'] ) {
										$state = $c['off'] ? __( 'Not today', 'fw' ) : __( 'Sold out', 'fw' );
									} elseif ( '' !== $left ) {
										/* translators: %d: how many are left */
										$state = sprintf( __( '%d left', 'fw' ), $left );
									}
									?>
									<article class="fw-shop-pf__card<?php echo $c['out'] ? ' is-out' : ''; ?>" data-choice="<?php echo esc_attr( $c['key'] ); ?>" data-label="<?php echo esc_attr( $c['label'] ); ?>" data-price="<?php echo esc_attr( (float) $c['price'] ); ?>"<?php echo '' !== $left ? ' data-left="' . (int) $left . '"' : ''; ?> data-img="<?php echo esc_url( $x['src'] ); ?>">
										<?php if ( $c['price'] > 0 ) : ?>
											<span class="fw-shop-pf__tag">+<?php echo esc_html( $fw_pf_money( $c['price'] ) ); ?></span>
										<?php endif; ?>
										<span class="fw-shop-pf__n" aria-hidden="true">0</span>
										<?php if ( '' !== $x['src'] ) : ?>
											<?php
											// With srcset, and sizes that follow the columns: two to a row up to 900px
											// wide, the element's column count beside the box above that.
											echo wp_get_attachment_image( $x['id'], 'medium', false, array( // phpcs:ignore WordPress.Security.EscapeOutput
												'class'   => 'fw-shop-pf__img',
												'alt'     => '',
												'loading' => 'lazy',
												'sizes'   => '(max-width: 900px) 42vw, ' . (int) ceil( 820 / max( 2, $fw_pf_cols ) ) . 'px',
											) );
											?>
										<?php else : ?>
											<span class="fw-shop-pf__img fw-shop-pf__img--none"></span>
										<?php endif; ?>
										<<?php echo $fw_pf_tag; // phpcs:ignore WordPress.Security.EscapeOutput -- from a fixed list ?> class="fw-shop-pf__name"><?php echo esc_html( $c['label'] ); ?></<?php echo $fw_pf_tag; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
										<?php if ( '' !== $x['line'] ) : ?>
											<p class="fw-shop-pf__line"><?php echo esc_html( $x['line'] ); ?></p>
										<?php endif; ?>
										<div class="fw-shop-pf__row">
											<span class="fw-shop-pf__stock<?php echo '' !== $left && $left > 0 && $left < 6 ? ' is-low' : ''; ?>"><?php echo esc_html( $state ); ?></span>
											<span class="fw-shop-pf__step">
												<button type="button" data-step="-1" disabled aria-label="<?php echo esc_attr( sprintf( __( 'One fewer %s', 'fw' ), $c['label'] ) ); ?>">&minus;</button>
												<button type="button" data-step="1"<?php echo $c['out'] ? ' disabled' : ''; ?> aria-label="<?php echo esc_attr( sprintf( __( 'One more %s', 'fw' ), $c['label'] ) ); ?>">+</button>
											</span>
										</div>
									</article>
								<?php endforeach; ?>
							</div>
						</fieldset>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="fw-shop-pf__side">
			<?php if ( $fw_pf_any_box ) : ?>
				<div class="fw-shop-pf__scene" aria-hidden="true">
					<div class="fw-shop-pf__shadow"></div>
					<div class="fw-shop-pf__box">
						<div class="fw-shop-pf__floor"></div>
						<div class="fw-shop-pf__wall fw-shop-pf__wall--b"></div><div class="fw-shop-pf__wall fw-shop-pf__wall--l"></div><div class="fw-shop-pf__wall fw-shop-pf__wall--r"></div>
						<div class="fw-shop-pf__slots"></div>
						<div class="fw-shop-pf__wall fw-shop-pf__wall--f"></div>
						<div class="fw-shop-pf__lid"><?php if ( '' !== $fw_pf_lid || '' !== $fw_pf_lid_sm ) : ?><span class="fw-shop-pf__stamp"><?php echo esc_html( $fw_pf_lid ); ?><?php if ( '' !== $fw_pf_lid_sm ) : ?><small><?php echo esc_html( $fw_pf_lid_sm ); ?></small><?php endif; ?></span><?php endif; ?></div>
					</div>
				</div>
			<?php endif; ?>
			<p class="fw-shop-pf__tally" aria-live="polite" data-fw-shop-pf-tally></p>
			<?php if ( $fw_pf_receipt ) : ?>
				<div class="fw-shop-pf__receipt">
					<p class="fw-shop-pf__rhead"><?php echo esc_html( (string) $fw_pf_att( 'receipt_title', $fw_pf_site ) ); ?></p>
					<ul class="fw-shop-pf__lines" data-fw-shop-pf-lines></ul>
					<p class="fw-shop-pf__note" data-fw-shop-pf-note></p>
					<p class="fw-shop-pf__total"><span><?php esc_html_e( 'Total', 'fw' ); ?></span> <span data-fw-shop-pf-total></span></p>
				</div>
			<?php endif; ?>
			<div class="fw-shop-pf__buy">
				<button type="button" class="btn btn-primary" data-fw-shop-pf-add disabled data-label="<?php echo esc_attr( $fw_pf_button ); ?>" data-out="<?php esc_attr_e( 'Out of stock', 'fw' ); ?>"><?php echo esc_html( $fw_pf_button ); ?></button>
				<?php if ( '' !== $fw_pf_reset ) : ?>
					<button type="button" class="btn btn-secondary-outline" data-fw-shop-pf-reset><?php echo esc_html( $fw_pf_reset ); ?></button>
				<?php endif; ?>
			</div>
			<p class="fw-shop-pf__result" role="status" aria-live="polite" data-fw-shop-pf-result></p>
		</div>
	</div>
</div>
