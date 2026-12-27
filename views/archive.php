<?php
/**
 * The shop page, and product category and tag pages.
 *
 * Used when the theme has no archive-fw_product.php / taxonomy-fw_product_cat.php of its own. A
 * theme overrides this file at framework-customizations/extensions/shop/views/archive.php.
 *
 * Renders: the title and description → category links (real addresses) → the product grid from
 * the main query (page size and order are set by the shop) → numbered pages.
 */

if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

get_header();

$fw_shop_wrap = function_exists( 'unysonplus_main_wrapper_open' ) && function_exists( 'unysonplus_main_wrapper_close' );
if ( $fw_shop_wrap ) {
	unysonplus_main_wrapper_open( 'content-area fw-shop-archive-area' );
} else {
	echo '<div class="fw-shop-wrap">';
}

if ( function_exists( 'unysonplus_render_archive_header' ) ) {
	do_action( 'unysonplus_before_archive_title' );
	unysonplus_render_archive_header();
	do_action( 'unysonplus_after_archive_title' );
} else {
	echo '<header class="page-header">';
	the_archive_title( '<h1 class="page-title">', '</h1>' );
	the_archive_description( '<div class="archive-description">', '</div>' );
	echo '</header>';
}

echo '<div class="fw-shop-archive">';
echo FW_Shop_Render::category_links(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderer

if ( have_posts() ) {
	echo FW_Shop_Render::grid_open( FW_Shop_Settings::get( 'columns' ), FW_Shop_Settings::get( 'phone_columns' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	while ( have_posts() ) {
		the_post();
		$fw_shop_product = FW_Shop_Products::get( get_the_ID() );
		if ( $fw_shop_product ) {
			echo FW_Shop_Render::card( $fw_shop_product, array( 'heading_tag' => 'h2' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}
	echo '</div>';
	the_posts_pagination( array( 'mid_size' => 2, 'prev_text' => __( '&larr; Previous', 'fw' ), 'next_text' => __( 'Next &rarr;', 'fw' ) ) );
} else {
	echo '<p class="fw-shop-empty">' . esc_html__( 'There are no products here yet.', 'fw' ) . '</p>';
}
echo '</div>';

if ( $fw_shop_wrap ) {
	unysonplus_main_wrapper_close();
} else {
	echo '</div>';
}

get_footer();
