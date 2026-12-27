<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

// The shop's own styles and script (prices, the cart count), then the form's.
if ( class_exists( 'FW_Shop_Render' ) && function_exists( 'fw_ext' ) && fw_ext( 'shop' ) ) {
	FW_Shop_Render::assets();
	$fw_shop_ext = fw_ext( 'shop' );
	$fw_shop_ver = $fw_shop_ext->manifest->get_version();
	wp_enqueue_style( 'fw-shop-product-form', FW_Shop_Render::uri( '/static/css/product-form.css' ), array( 'fw-shop' ), $fw_shop_ver );
	wp_enqueue_script( 'fw-shop-product-form', FW_Shop_Render::uri( '/static/js/product-form.js' ), array( 'fw-shop' ), $fw_shop_ver, true );
}
