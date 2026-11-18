<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

$cfg = array();

$cfg['page_builder'] = array(
	'title'       => __( 'Products', 'fw' ),
	'description' => __( 'A grid of products from the shop: all of them, a category, the featured ones or the ones on sale.', 'fw' ),
	'tab'         => __( 'Components', 'fw' ),
	'popup_size'  => 'large',

	'title_template' => '
		{{ if ( o ) {
			var cols = o["columns"] || 3;
			var labels = { all: "All products", featured: "Featured products", sale: "Products on sale" };
			var what = labels[ o["show"] ] || labels.all;
		}}
			<div style="margin-top:.5rem; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
				<strong>{{- what }}</strong>
				<span style="opacity:.4;">|</span>
				<em style="opacity:.7;">{{- cols }} in a row</em>
			</div>
		{{ } }}
	',
);
