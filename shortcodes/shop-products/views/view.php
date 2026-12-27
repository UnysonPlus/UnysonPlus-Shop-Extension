<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * @var array $atts
 *
 * A grid of products through FW_Shop_Render::grid(), inside a wrapper that carries the
 * element's Styling / Animation / Advanced classes.
 */

if ( ! class_exists( 'FW_Shop_Render' ) ) {
	return;
}

$fw_shop_att = function ( $key, $default ) use ( $atts ) {
	return isset( $atts[ $key ] ) && '' !== $atts[ $key ] ? $atts[ $key ] : $default;
};

// A switch saved before it had yes/no choices holds true / false: read both.
$fw_shop_on = function ( $key, $default ) use ( $fw_shop_att ) {
	$v = $fw_shop_att( $key, $default );
	return true === $v || in_array( strtolower( (string) $v ), array( 'yes', 'true', '1', 'on' ), true );
};

$fw_shop_show = (string) $fw_shop_att( 'show', 'all' );
$fw_shop_grid = FW_Shop_Render::grid( array(
	'category'      => array_filter( (array) $fw_shop_att( 'categories', array() ) ),
	'featured'      => 'featured' === $fw_shop_show,
	'on_sale'       => 'sale' === $fw_shop_show,
	'in_stock'      => $fw_shop_on( 'in_stock', 'no' ),
	'per_page'      => max( 1, min( 100, (int) $fw_shop_att( 'count', 6 ) ) ),
	'orderby'       => (string) $fw_shop_att( 'orderby', 'menu' ),
	'pagination'    => $fw_shop_on( 'pagination', 'no' ),
	'columns'       => (int) $fw_shop_att( 'columns', 3 ),
	'phone_columns' => (int) $fw_shop_att( 'phone_columns', 1 ),
	'heading_tag'   => (string) $fw_shop_att( 'heading_tag', 'h3' ),
	'show_price'    => $fw_shop_on( 'show_price', 'yes' ),
	'show_category' => $fw_shop_on( 'show_category', 'no' ),
	'show_excerpt'  => $fw_shop_on( 'show_excerpt', 'no' ),
	'image_size'    => (string) $fw_shop_att( 'image_size', 'medium_large' ),
	'add_button'    => $fw_shop_on( 'add_button', 'no' ),
	'add_label'     => (string) $fw_shop_att( 'add_label', '' ),
	'options_label' => (string) $fw_shop_att( 'options_label', '' ),
) );

if ( '' === $fw_shop_grid ) {
	// Editor-only note; a visitor still gets nothing.
	if ( function_exists( 'fw_is_editor_context' ) && fw_is_editor_context() && function_exists( 'sc_editor_notice' ) ) {
		echo sc_editor_notice( __( 'No products match yet. Add products under Shop, or widen the categories.', 'fw' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	return;
}

$atts['base_class']       = 'fw-shop-products-sc';
$atts['unique_id_prefix'] = 'shop-';
$fw_shop_attr             = function_exists( 'sc_build_wrapper_attr' ) ? sc_build_wrapper_attr( $atts ) : array( 'class' => 'fw-shop-products-sc' );
$fw_shop_attr_html        = function_exists( 'fw_attr_to_html' ) ? fw_attr_to_html( $fw_shop_attr ) : 'class="fw-shop-products-sc"';
?>
<div <?php echo $fw_shop_attr_html; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<?php echo $fw_shop_grid; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderer ?>
</div>
