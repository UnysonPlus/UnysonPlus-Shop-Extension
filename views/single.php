<?php
/**
 * The product page.
 *
 * Used when the theme has no single-fw_product.php of its own and the product is not designed
 * in the page builder. A theme overrides this file at
 * framework-customizations/extensions/shop/views/single.php.
 *
 * Renders: pictures + name, price, options, stock and the button → the long description →
 * specifications (extra fields, weight and size) → other products from the same categories.
 */

if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

get_header();

$fw_shop_wrap = function_exists( 'unysonplus_main_wrapper_open' ) && function_exists( 'unysonplus_main_wrapper_close' );
if ( $fw_shop_wrap ) {
	unysonplus_main_wrapper_open( 'content-area fw-shop-single-area' );
} else {
	echo '<div class="fw-shop-wrap">';
}

while ( have_posts() ) {
	the_post();
	$fw_shop_product = FW_Shop_Products::get( get_the_ID() );
	if ( ! $fw_shop_product ) {
		continue;
	}
	echo '<article id="post-' . (int) get_the_ID() . '" class="' . esc_attr( implode( ' ', get_post_class( 'fw-shop-single' ) ) ) . '">';

	/** Fires before the product page's main block. */
	do_action( 'unysonplus_shop_before_single', $fw_shop_product );
	echo FW_Shop_Render::single( $fw_shop_product ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderer

	if ( '' !== trim( (string) get_the_content() ) ) {
		echo '<section class="fw-shop-description"><h2 class="fw-shop-description__title">' . esc_html__( 'Description', 'fw' ) . '</h2><div class="entry-content">';
		the_content();
		echo '</div></section>';
	}

	echo FW_Shop_Render::specs( $fw_shop_product['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo FW_Shop_Render::related( $fw_shop_product ); // phpcs:ignore WordPress.Security.EscapeOutput

	/** Fires after everything on the product page. */
	do_action( 'unysonplus_shop_after_single', $fw_shop_product );
	echo '</article>';
}

if ( $fw_shop_wrap ) {
	unysonplus_main_wrapper_close();
} else {
	echo '</div>';
}

get_footer();
