<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

$cfg = array();

$cfg['page_builder'] = array(
	'title'       => __( 'Product Builder', 'fw' ),
	'description' => __( 'Build one product from its add-ons and watch it come together: a bowl, plate or box seen from above fills as choices are tapped or dragged in.', 'fw' ),
	'tab'         => __( 'Components', 'fw' ),
	'popup_size'  => 'large',

	'title_template' => '
		{{ if ( o ) {
			var n = ( o["product"] || [] ).length;
		}}
			<div style="margin-top:.5rem; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
				<strong>{{- n ? "Builds the chosen product" : "No product chosen" }}</strong>
				<span style="opacity:.4;">|</span>
				<em style="opacity:.7;">{{- o["show_lid"] === "no" ? "no lid" : "with a lid" }}</em>
			</div>
		{{ } }}
	',
);
