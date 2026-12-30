<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * @var array $atts
 *
 * The Product Builder: one product built from its add-ons, seen from straight above. PHP prints a
 * link to the product's own page (the add-ons form, for a browser without scripts) and the product
 * as JSON; static/js/product-builder.js draws the container, the steps, the tray, Undo and Add to
 * cart. The browser sends only the picks: the Shop prices the line on the server.
 */

if ( ! class_exists( 'FW_Shop_Products' ) || ! class_exists( 'FW_Shop_Addons' ) ) {
	return;
}

$fw_pb_att = function ( $key, $default ) use ( $atts ) {
	return isset( $atts[ $key ] ) && '' !== $atts[ $key ] && array() !== $atts[ $key ] ? $atts[ $key ] : $default;
};
$fw_pb_on = function ( $key, $default ) use ( $fw_pb_att ) {
	$v = $fw_pb_att( $key, $default );
	return true === $v || in_array( strtolower( (string) $v ), array( 'yes', 'true', '1', 'on' ), true );
};
$fw_pb_editor = function_exists( 'fw_is_editor_context' ) && fw_is_editor_context();
$fw_pb_note   = function ( $text ) use ( $fw_pb_editor ) {
	if ( $fw_pb_editor && function_exists( 'sc_editor_notice' ) ) {
		echo sc_editor_notice( $text ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
};
$fw_pb_hex = function ( $c ) {
	return is_string( $c ) && preg_match( '/^(#[0-9a-f]{3,8}|rgba?\([0-9., %]+\))$/i', trim( $c ) ) ? trim( $c ) : '';
};
/** An upload value ({attachment_id, url}), an id or a URL → a URL at the given size. */
$fw_pb_img = function ( $v, $size = 'large' ) {
	if ( is_array( $v ) && ! empty( $v['attachment_id'] ) ) {
		$s = wp_get_attachment_image_src( (int) $v['attachment_id'], $size );
		return $s ? $s[0] : ( isset( $v['url'] ) ? (string) $v['url'] : '' );
	}
	if ( is_array( $v ) && ! empty( $v['url'] ) ) {
		return (string) $v['url'];
	}
	if ( is_numeric( $v ) && (int) $v > 0 ) {
		$s = wp_get_attachment_image_src( (int) $v, $size );
		return $s ? $s[0] : '';
	}
	return is_string( $v ) ? $v : '';
};

if ( ! FW_Shop_Settings::selling() ) {
	$fw_pb_note( __( 'The Product Builder needs the shop to sell: turn on the cart under Shop → Settings.', 'fw' ) );
	return;
}

$fw_pb_ids = $fw_pb_att( 'product', array() );
$fw_pb_ids = is_array( $fw_pb_ids ) ? $fw_pb_ids : array_filter( array_map( 'trim', explode( ',', (string) $fw_pb_ids ) ) );
$fw_pb_p   = $fw_pb_ids ? FW_Shop_Products::get( (int) reset( $fw_pb_ids ) ) : null;
$fw_pb_v   = $fw_pb_p ? FW_Shop_Products::default_variant( $fw_pb_p ) : null;
if ( ! $fw_pb_p || ! $fw_pb_v || 'publish' !== $fw_pb_p['status'] || ! FW_Shop_Catalog_Mode::shows_price( $fw_pb_p ) ) {
	$fw_pb_note( __( 'Choose a product in the Product Builder\'s settings (one that is published, shows its price and has add-on groups).', 'fw' ) );
	return;
}
$fw_pb_groups = FW_Shop_Addons::for_page( $fw_pb_p );
if ( ! $fw_pb_groups ) {
	$fw_pb_note( __( 'This product has no add-on groups to build it from. Add them under the product\'s Add-ons.', 'fw' ) );
	return;
}

/* Which group fills the floor, which lands in the middle; every other group goes round the rim. A bouquet has
   neither: every pick is a stem. */
$fw_pb_bq    = 'bouquet' === $fw_pb_att( 'arrangement', 'bowl' );
$fw_pb_last  = count( $fw_pb_groups ) - 1;
$fw_pb_fill  = ! $fw_pb_bq && 'none' !== $fw_pb_att( 'fill_group', 'first' ) && 1 === (int) $fw_pb_groups[0]['max'] ? 0 : -1;
$fw_pb_mid   = ! $fw_pb_bq && 'last' === $fw_pb_att( 'middle_group', 'none' ) && $fw_pb_last > 0 && $fw_pb_last !== $fw_pb_fill ? $fw_pb_last : -1;
$fw_pb_out   = array();
$fw_pb_slots = 0;
foreach ( $fw_pb_groups as $gi => $g ) {
	$role    = $gi === $fw_pb_fill ? 'fill' : ( $gi === $fw_pb_mid ? 'middle' : 'rim' );
	$choices = array();
	foreach ( $g['choices'] as $c ) {
		$photo_id = (int) $c['image_id'];
		if ( ! $photo_id && $c['variant_id'] && class_exists( 'FW_Shop_Variants' ) ) {
			$from     = FW_Shop_Variants::get( $c['variant_id'] );
			$prod     = $from ? FW_Shop_Products::get( $from['product_id'] ) : null;
			$photo_id = $prod ? (int) $prod['image_id'] : 0;
		}
		$heap_id   = isset( $c['heap_id'] ) ? (int) $c['heap_id'] : 0;
		/**
		 * One choice as the builder draws it. `heap` is the cut-out picture (see-through, whole) that
		 * lands in the container; without one the photo lands as a soft round dollop.
		 *
		 * @param array $choice  { key, label, price, img, big, heap, out }
		 * @param array $c       The add-on choice as the Shop stores it.
		 * @param array $product The product.
		 */
		$choices[] = (array) apply_filters( 'unysonplus_shop_builder_choice', array(
			'key'   => $c['key'],
			'label' => $c['label'],
			'price' => (float) $c['price'],
			'img'   => $photo_id ? $fw_pb_img( $photo_id, 'medium' ) : '',
			// The floor is drawn big, so it gets a larger copy of the photo.
			'big'   => 'fill' === $role && $photo_id ? $fw_pb_img( $photo_id, 'large' ) : '',
			'heap'  => $heap_id ? $fw_pb_img( $heap_id, 'medium' ) : '',
			'out'   => $c['out'] ? 1 : 0,
		), $c, $fw_pb_p );
		// A bouquet's tray shows the stem itself.
		if ( $fw_pb_bq && '' !== (string) end( $choices )['heap'] ) {
			$choices[ count( $choices ) - 1 ]['img'] = end( $choices )['heap'];
		}
	}
	$fw_pb_rep = $fw_pb_bq && ! empty( $g['repeat'] );
	$max       = (int) $g['max'] ? (int) $g['max'] : ( $fw_pb_rep ? 99 : count( $choices ) );
	if ( 'rim' === $role ) {
		$fw_pb_slots += $max;
	}
	$fw_pb_out[] = array(
		'key'     => $g['key'],
		'name'    => $g['name'],
		'min'     => (int) $g['min'],
		'max'     => $max,
		'role'    => $role,
		'repeat'  => $fw_pb_rep ? 1 : 0,
		'rule'    => FW_Shop_Addons::rule( $g ),
		'choices' => $choices,
	);
}

$fw_pb_code  = FW_Shop_Settings::currency();
$fw_pb_site  = get_bloginfo( 'name' );
$fw_pb_first = $fw_pb_fill >= 0 ? $fw_pb_groups[0]['name'] : '';
$fw_pb_data  = array(
	'variant' => (int) $fw_pb_v['id'],
	'price'   => (float) $fw_pb_v['current'],
	'out'     => 'out' === $fw_pb_v['status'] ? 1 : 0,
	'money'   => array(
		's' => FW_Shop_Settings::SYMBOLS[ $fw_pb_code ] ?? $fw_pb_code . ' ',
		'd' => FW_Shop_Settings::decimals( $fw_pb_code ),
		'p' => isset( $GLOBALS['wp_locale'] ) ? $GLOBALS['wp_locale']->number_format['decimal_point'] : '.',
		't' => isset( $GLOBALS['wp_locale'] ) ? $GLOBALS['wp_locale']->number_format['thousands_sep'] : ',',
	),
	'groups'  => $fw_pb_out,
	'bouquet' => $fw_pb_bq ? array(
		'px'     => max( 20, min( 80, (float) $fw_pb_att( 'pivot_x', 51 ) ) ),
		'py'     => max( 40, min( 98, (float) $fw_pb_att( 'pivot_y', 84 ) ) ),
		'len'    => max( 30, min( 95, (float) $fw_pb_att( 'stem_length', 69 ) ) ),
		'spread' => max( 15, min( 70, (float) $fw_pb_att( 'spread', 44 ) ) ),
		'behind' => 'none' !== $fw_pb_att( 'behind_group', 'last' ) && $fw_pb_last > 0 ? $fw_pb_last : -1,
		'start'  => array(),
	) : null,
	'slots'   => max( 1, min( 12, $fw_pb_slots ) ),
	'rim'     => $fw_pb_slots,
	'heap'    => max( 20, min( 55, (float) $fw_pb_att( 'heap_size', 36 ) ) ),
	'next'    => $fw_pb_on( 'auto_next', 'yes' ) ? 1 : 0,
	'after'   => 'open' === $fw_pb_att( 'after_add', 'message' ) ? 'open' : 'message',
	'text'    => array(
		/* translators: %s: the first step's name, e.g. Base */
		'empty'    => (string) $fw_pb_att( 'empty_label', $fw_pb_first ? sprintf( __( 'Pick a %s to start.', 'fw' ), strtolower( $fw_pb_first ) ) : __( 'Pick something to start.', 'fw' ) ),
		'button'   => (string) $fw_pb_att( 'button_label', __( 'Add to cart', 'fw' ) ),
		'undo'     => (string) $fw_pb_att( 'undo_label', __( 'Undo', 'fw' ) ),
		'added'    => (string) $fw_pb_att( 'added_label', __( 'Added to your cart · %s', 'fw' ) ),
		'open'     => __( 'Open', 'fw' ),
		'steps'    => __( 'Steps', 'fw' ),
		'included' => __( 'Included', 'fw' ),
		'inside'   => __( '%s, in it', 'fw' ),
		/* translators: %s: the first step's name */
		'first'    => __( 'Start with the %s, then come back.', 'fw' ),
		'chosen'   => __( '%1$d chosen · %2$d more if you like.', 'fw' ),
		'most'     => $fw_pb_bq ? __( 'That is the most for this step. Tap − to take one out.', 'fw' ) : __( 'That is the most for this step. Tap one to take it out.', 'fw' ),
		/* translators: %s: a choice's name, e.g. Garden rose */
		'less'     => __( 'Take one %s out', 'fw' ),
		/* translators: 1: a choice's name, 2: how many are in it */
		'count'    => __( '%1$s, %2$d in it', 'fw' ),
		/* translators: %s: a step's name */
		'need'     => __( 'Add a %s to finish.', 'fw' ),
		'failed'   => __( 'That could not be added. Please try again.', 'fw' ),
		'soldout'  => __( 'Sold out', 'fw' ),
		'opened'   => __( 'Open the lid', 'fw' ),
	),
);

/* "Garden rose 2" lines → stems already in the bouquet (matched by name, case ignored). */
if ( $fw_pb_bq ) {
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $fw_pb_att( 'start_with', '' ) ) as $fw_pb_line ) {
		if ( ! preg_match( '/^\s*(.+?)[\s,×*]*(\d+)?\s*$/u', $fw_pb_line, $fw_pb_m ) ) {
			continue;
		}
		$fw_pb_name = strtolower( trim( $fw_pb_m[1], " \t,×*" ) );
		$fw_pb_n    = isset( $fw_pb_m[2] ) && '' !== $fw_pb_m[2] ? max( 1, min( 30, (int) $fw_pb_m[2] ) ) : 1;
		foreach ( $fw_pb_out as $fw_pb_g ) {
			foreach ( $fw_pb_g['choices'] as $fw_pb_c ) {
				if ( '' !== $fw_pb_name && strtolower( $fw_pb_c['label'] ) === $fw_pb_name && ! $fw_pb_c['out'] ) {
					$fw_pb_data['bouquet']['start'][] = array( $fw_pb_g['key'] . ':' . $fw_pb_c['key'], $fw_pb_g['repeat'] ? $fw_pb_n : 1 );
					break 2;
				}
			}
		}
	}
}

$fw_pb_lid    = ! $fw_pb_bq && $fw_pb_on( 'show_lid', 'yes' );
$fw_pb_cont   = $fw_pb_img( $fw_pb_att( 'container_image', '' ), 'large' );
// A library picture gets srcset + sizes, so a phone downloads a small copy of the bowl (it is drawn at most 340px there, 560px wide).
$fw_pb_cv     = $fw_pb_att( 'container_image', '' );
$fw_pb_cid    = is_array( $fw_pb_cv ) && ! empty( $fw_pb_cv['attachment_id'] ) ? (int) $fw_pb_cv['attachment_id'] : ( is_numeric( $fw_pb_cv ) ? (int) $fw_pb_cv : 0 );
$fw_pb_cset   = $fw_pb_cid ? (string) wp_get_attachment_image_srcset( $fw_pb_cid, 'large' ) : '';
$fw_pb_mark   = $fw_pb_img( $fw_pb_att( 'lid_image', '' ), 'medium' );
$fw_pb_inner  = max( 50, min( 100, (float) $fw_pb_att( 'inner_size', 90 ) ) );
$fw_pb_shift  = max( -10, min( 10, (float) $fw_pb_att( 'inner_shift', 0 ) ) );

$atts['base_class']       = 'fw-shop-pb';
$atts['unique_id_prefix'] = 'shop-pb-';
$fw_pb_attr               = function_exists( 'sc_build_wrapper_attr' ) ? sc_build_wrapper_attr( $atts ) : array( 'class' => 'fw-shop-pb' );
$fw_pb_attr['id']         = ! empty( $fw_pb_attr['id'] ) ? $fw_pb_attr['id'] : 'shop-pb-' . wp_rand( 1000, 99999 );
/* The bouquet's wrap: two pictures (back + front fold), or a plain drawn kraft wrap. */
$fw_pb_wb = $fw_pb_bq ? $fw_pb_img( $fw_pb_att( 'wrap_back', '' ), 'large' ) : '';
$fw_pb_wf = $fw_pb_bq ? $fw_pb_img( $fw_pb_att( 'wrap_front', '' ), 'large' ) : '';
if ( $fw_pb_bq && '' === $fw_pb_wb ) {
	$fw_pb_svg = function ( $inner ) {
		return 'data:image/svg+xml,' . rawurlencode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 420 368" width="420" height="368">' . $inner . '</svg>' );
	};
	$fw_pb_wb = $fw_pb_svg( '<path d="M8 58Q210-14 412 50L262 318 248 368h-76l-14-50Z" fill="#b8865a"/><path d="M8 58Q210-14 412 50" fill="none" stroke="#a37349" stroke-width="3"/>' );
	$fw_pb_wf = $fw_pb_svg( '<path d="M34 118Q120 96 210 104 300 96 388 112L258 320 246 368h-72l-12-48Z" fill="#d3a676"/><path d="M34 118Q120 96 210 104 300 96 388 112" fill="none" stroke="#e6c296" stroke-width="3"/><path d="M146 285h128" stroke="#7a4b2c" stroke-width="7" stroke-linecap="round"/><path d="M210 285c-26-18-40-6-30 6 8 8 30-6 30-6s22 14 30 6c10-12-4-24-30-6Z" fill="none" stroke="#7a4b2c" stroke-width="5" stroke-linejoin="round"/>' );
}
$fw_pb_style              = '--fw-shop-pb-in:' . $fw_pb_inner . '%;--fw-shop-pb-shift:' . $fw_pb_shift . '%;';
foreach ( array( 'lid_color' => 'lid', 'lid_text_color' => 'lid-text', 'accent_color' => 'accent', 'step_color' => 'step' ) as $fw_pb_k => $fw_pb_var ) {
	if ( '' !== $fw_pb_hex( $fw_pb_att( $fw_pb_k, '' ) ) ) {
		$fw_pb_style .= '--fw-shop-pb-' . $fw_pb_var . ':' . $fw_pb_hex( $fw_pb_att( $fw_pb_k, '' ) ) . ';';
	}
}
if ( $fw_pb_bq ) {
	$fw_pb_style .= '--fw-shop-pb-wrap:' . max( 40, min( 100, (float) $fw_pb_att( 'wrap_width', 91 ) ) ) . '%;--fw-shop-pb-open:' . max( 10, min( 90, (float) $fw_pb_att( 'wrap_open', 45 ) ) ) . '%;';
	$fw_pb_attr['class'] = trim( ( isset( $fw_pb_attr['class'] ) ? $fw_pb_attr['class'] : '' ) . ' fw-shop-pb--bouquet' );
}
$fw_pb_attr['style']           = trim( ( isset( $fw_pb_attr['style'] ) ? $fw_pb_attr['style'] . ';' : '' ) . $fw_pb_style, ';' );
$fw_pb_attr['data-fw-shop-pb'] = '';
if ( '' !== $fw_pb_hex( $fw_pb_att( 'lid_text_color', '' ) ) ) {
	$fw_pb_attr['class'] = trim( ( isset( $fw_pb_attr['class'] ) ? $fw_pb_attr['class'] : '' ) . ' has-lid-text' );
}
if ( $fw_pb_on( 'mobile_bar', 'yes' ) ) {
	$fw_pb_attr['class'] = trim( ( isset( $fw_pb_attr['class'] ) ? $fw_pb_attr['class'] : '' ) . ' fw-shop-pb--bar' );
}
$fw_pb_attr_html = function_exists( 'fw_attr_to_html' ) ? fw_attr_to_html( $fw_pb_attr ) : 'class="fw-shop-pb" data-fw-shop-pb';
?>
<div <?php echo $fw_pb_attr_html; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<div class="fw-shop-pb__grid">
	<div class="fw-shop-pb__stage">
		<?php if ( $fw_pb_bq ) : ?>
		<div class="fw-shop-pb__bowl fw-shop-pb__vase">
			<div class="fw-shop-pb__pad">
				<img class="fw-shop-pb__wrap fw-shop-pb__wrap--back" src="<?php echo esc_attr( $fw_pb_wb ); ?>" alt="" width="420" height="368" decoding="async">
				<div class="fw-shop-pb__stems" style="--fw-shop-pb-mask:url('<?php echo esc_attr( $fw_pb_wb ); ?>')"></div>
				<?php if ( '' !== $fw_pb_wf ) : ?><img class="fw-shop-pb__wrap fw-shop-pb__wrap--front" src="<?php echo esc_attr( $fw_pb_wf ); ?>" alt="" width="420" height="368" decoding="async"><?php endif; ?>
			</div>
			<p class="fw-shop-pb__empty"><?php echo esc_html( $fw_pb_data['text']['empty'] ); ?></p>
		</div>
		<?php else : ?>
		<div class="fw-shop-pb__bowl<?php echo '' === $fw_pb_cont ? ' is-drawn' : ''; ?>">
			<div class="fw-shop-pb__shadow"></div>
			<?php if ( '' !== $fw_pb_cont ) : ?>
				<img class="fw-shop-pb__container" src="<?php echo esc_url( $fw_pb_cont ); ?>"<?php if ( '' !== $fw_pb_cset ) : ?> srcset="<?php echo esc_attr( $fw_pb_cset ); ?>" sizes="(max-width: 759px) min(92vw, 340px), 560px"<?php endif; ?> alt="" width="900" height="900" decoding="async">
			<?php endif; ?>
			<div class="fw-shop-pb__in">
				<p class="fw-shop-pb__empty"><?php echo esc_html( $fw_pb_data['text']['empty'] ); ?></p>
			</div>
			<?php if ( $fw_pb_lid ) : ?>
				<button class="fw-shop-pb__lid" type="button" hidden aria-label="<?php echo esc_attr( $fw_pb_data['text']['opened'] ); ?>">
					<span class="fw-shop-pb__paper"></span>
					<span class="fw-shop-pb__stamp">
						<?php if ( '' !== $fw_pb_mark ) : ?><img src="<?php echo esc_url( $fw_pb_mark ); ?>" alt=""><?php endif; ?>
						<?php echo esc_html( (string) $fw_pb_att( 'lid_label', $fw_pb_site ) ); ?>
						<?php if ( '' !== (string) $fw_pb_att( 'lid_sublabel', '' ) ) : ?><small><?php echo esc_html( (string) $fw_pb_att( 'lid_sublabel', '' ) ); ?></small><?php endif; ?>
					</span>
					<span class="fw-shop-pb__tab"><?php echo esc_html( (string) $fw_pb_att( 'lid_tab', __( 'Open', 'fw' ) ) ); ?></span>
				</button>
			<?php endif; ?>
		</div>
		<?php endif; ?>
	</div>
	<?php
	/*
	 * The panel as the script first draws it (step 1 on, its dishes, Undo and the price), so its room is
	 * taken before the script runs and nothing below moves (layout shift). It stays invisible until the
	 * script takes it over; without a script the link to the product page shows over it instead.
	 */
	$fw_pb_money = function ( $v ) use ( $fw_pb_data ) {
		$m = $fw_pb_data['money'];
		return ( $v < 0 ? '-' : '' ) . $m['s'] . number_format( abs( (float) $v ), (int) $m['d'], $m['p'], $m['t'] );
	};
	$fw_pb_g0   = $fw_pb_out[0];
	$fw_pb_hint = esc_html( (string) $fw_pb_g0['rule'] );
	if ( $fw_pb_fill < 0 ) {
		foreach ( $fw_pb_out as $fw_pb_gi => $fw_pb_g ) {
			if ( $fw_pb_gi > 0 && $fw_pb_g['min'] > 0 ) {
				/* translators: %s: a step's name */
				$fw_pb_hint .= ' <span class="fw-shop-pb__need">' . esc_html( sprintf( $fw_pb_data['text']['need'], strtolower( $fw_pb_g['name'] ) ) ) . '</span>';
				break;
			}
		}
	}
	?>
	<div class="fw-shop-pb__panel">
		<div class="fw-shop-pb__steps" role="tablist" aria-label="<?php echo esc_attr( $fw_pb_data['text']['steps'] ); ?>" style="--n:<?php echo (int) count( $fw_pb_out ); ?>">
			<?php foreach ( $fw_pb_out as $fw_pb_gi => $fw_pb_g ) : ?><button type="button" role="tab" class="fw-shop-pb__step<?php echo 0 === $fw_pb_gi ? ' is-on' : ''; ?>" data-step="<?php echo (int) $fw_pb_gi; ?>" aria-selected="<?php echo 0 === $fw_pb_gi ? 'true' : 'false'; ?>"><i><?php echo (int) $fw_pb_gi + 1; ?></i><?php echo esc_html( $fw_pb_g['name'] ); ?></button><?php endforeach; ?>
		</div>
		<p class="fw-shop-pb__hint" aria-live="polite"><?php echo $fw_pb_hint; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above ?></p>
		<div class="fw-shop-pb__tray" role="tabpanel">
			<?php foreach ( $fw_pb_g0['choices'] as $fw_pb_ci => $fw_pb_c ) : ?><?php echo $fw_pb_bq ? '<div class="fw-shop-pb__cell">' : ''; ?><button type="button" class="fw-shop-pb__dish<?php echo $fw_pb_c['out'] ? ' is-out' : ''; ?>" style="--i:<?php echo (int) $fw_pb_ci; ?>"<?php echo $fw_pb_c['out'] ? ' disabled' : ''; ?>><span class="fw-shop-pb__pot"><?php if ( '' !== (string) $fw_pb_c['img'] ) : ?><img src="<?php echo esc_url( $fw_pb_c['img'] ); ?>" alt="" width="200" height="200" draggable="false" loading="lazy"><?php endif; ?></span><span class="fw-shop-pb__name"><?php echo esc_html( $fw_pb_c['label'] ); ?></span><span class="fw-shop-pb__cost"><?php echo esc_html( $fw_pb_c['out'] ? $fw_pb_data['text']['soldout'] : ( $fw_pb_c['price'] ? '+' . $fw_pb_money( $fw_pb_c['price'] ) : $fw_pb_data['text']['included'] ) ); ?></span></button><?php echo $fw_pb_bq ? '</div>' : ''; ?><?php endforeach; ?>
		</div>
		<div class="fw-shop-pb__dock"><div class="fw-shop-pb__actions">
			<button class="fw-shop-pb__undo" type="button" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4 4 9l5 5M4 9h10a6 6 0 0 1 0 12h-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><?php echo esc_html( $fw_pb_data['text']['undo'] ); ?></button>
			<button class="fw-shop-pb__add" type="button" disabled><span><?php echo esc_html( $fw_pb_data['text']['button'] ); ?></span> <b class="fw-shop-pb__price"><?php echo esc_html( $fw_pb_money( $fw_pb_data['price'] ) ); ?></b></button>
		</div></div>
		<p class="fw-shop-pb__nojs">
			<a class="btn btn-primary" href="<?php echo esc_url( $fw_pb_p['url'] ); ?>"><?php echo esc_html( (string) $fw_pb_att( 'nojs_label', __( 'Choose your add-ons', 'fw' ) ) ); ?></a>
		</p>
	</div>
	</div>
	<script type="application/json" class="fw-shop-pb__data"><?php echo wp_json_encode( $fw_pb_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); ?></script>
</div>
