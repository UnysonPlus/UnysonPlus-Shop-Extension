<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

$cfg = array();

$cfg['page_builder'] = array(
	'title'       => __( 'Product Form', 'fw' ),
	'description' => __( 'Order a product on any page: pick its add-ons as photo cards, see a live receipt, and fill a box you can watch. Several products become size tabs.', 'fw' ),
	'tab'         => __( 'Components', 'fw' ),
	'popup_size'  => 'large',

	'title_template' => '
		{{ if ( o ) {
			var n = ( o["products"] || [] ).length;
			var box = o["show_box"] === "no" ? "no box view" : "with the box view";
		}}
			<div style="margin-top:.5rem; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
				<strong>{{- n === 1 ? "1 product" : ( n ? n + " products as tabs" : "No product chosen" ) }}</strong>
				<span style="opacity:.4;">|</span>
				<em style="opacity:.7;">{{- box }}</em>
			</div>
		{{ } }}
	',
);
