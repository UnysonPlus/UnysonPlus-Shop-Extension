<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

// The shop's own styles and script (window.fwShop: the REST address, the cart count), then the builder's.
if ( class_exists( 'FW_Shop_Render' ) && function_exists( 'fw_ext' ) && fw_ext( 'shop' ) ) {
	FW_Shop_Render::assets();
	$fw_shop_ver = fw_ext( 'shop' )->manifest->get_version();
	wp_enqueue_style( 'fw-shop-product-builder', FW_Shop_Render::uri( '/static/css/product-builder.css' ), array( 'fw-shop' ), $fw_shop_ver );
	wp_enqueue_script( 'fw-shop-product-builder', FW_Shop_Render::uri( '/static/js/product-builder.js' ), array( 'fw-shop' ), $fw_shop_ver, true );
}
