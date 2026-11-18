<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * @var array $atts
 *
 * FW_Shop_Pages::checkout() inside a wrapper that carries the element's Animation / Advanced classes.
 */

if ( ! class_exists( 'FW_Shop_Pages' ) ) {
	return;
}

$fw_shop_html = FW_Shop_Pages::checkout();
if ( '' === $fw_shop_html ) {
	// Editor-only note; a visitor gets nothing.
	if ( function_exists( 'fw_is_editor_context' ) && fw_is_editor_context() && function_exists( 'sc_editor_notice' ) ) {
		echo sc_editor_notice( __( 'The checkout shows here once the shop sells (Shop → Settings → Start selling online).', 'fw' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	return;
}

$atts['base_class']       = 'fw-shop-checkout-sc';
$atts['unique_id_prefix'] = 'shop-';
$fw_shop_attr             = function_exists( 'sc_build_wrapper_attr' ) ? sc_build_wrapper_attr( $atts ) : array( 'class' => 'fw-shop-checkout-sc' );
$fw_shop_attr_html        = function_exists( 'fw_attr_to_html' ) ? fw_attr_to_html( $fw_shop_attr ) : 'class="fw-shop-checkout-sc"';
?>
<div <?php echo $fw_shop_attr_html; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<?php echo $fw_shop_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in FW_Shop_Pages ?>
</div>
