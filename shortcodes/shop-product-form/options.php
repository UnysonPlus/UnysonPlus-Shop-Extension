<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

$options = array(

	/* ==========================================
	   TAB 1 — CONTENT
	   ========================================== */
	'tab_content' => array(
		'title'   => __( 'Content', 'fw' ),
		'type'    => 'tab',
		'options' => array(

			'products' => array(
				'label'      => __( 'Products', 'fw' ),
				'desc'       => __( 'One product, or several to show as tabs (a box of 2, 4 and 6), in this order. The add-ons of each become the cards.', 'fw' ),
				'type'       => 'multi-select',
				'population' => 'posts',
				'source'     => array( 'fw_product' ),
				'value'      => array(),
			),
			'start' => array(
				'label'   => __( 'Tab open at first', 'fw' ),
				'type'    => 'select',
				'value'   => 'first',
				'choices' => array(
					'first' => __( 'The first product', 'fw' ),
					'last'  => __( 'The last product', 'fw' ),
				),
			),
			'tab_label' => array(
				'label'   => __( 'Tab text', 'fw' ),
				'desc'    => __( 'A box size is how many its first add-on group takes (6 for a box of six).', 'fw' ),
				'type'    => 'select',
				'value'   => 'size',
				'choices' => array(
					'size'  => __( 'The box size and the price', 'fw' ),
					'title' => __( 'The product name and the price', 'fw' ),
				),
			),
			'show_excerpt' => array(
				'label' => __( 'Show a line about each choice', 'fw' ),
				'desc'  => __( 'Taken from the short description of the product a choice draws its stock from.', 'fw' ),
				'type'  => 'switch',
				'right-choice' => array( 'value' => 'yes', 'label' => __( 'Yes', 'fw' ) ),
				'left-choice'  => array( 'value' => 'no', 'label' => __( 'No', 'fw' ) ),
				'value' => 'yes',
			),
			'heading_tag' => array(
				'label'   => __( 'Heading tag of a choice name', 'fw' ),
				'desc'    => __( 'Pick by position in the page outline (no skipped levels), not by size.', 'fw' ),
				'type'    => 'select',
				'value'   => 'h3',
				'choices' => array( 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'h5' => 'H5', 'h6' => 'H6', 'p' => 'p' ),
			),
			'button_label' => array(
				'label' => __( 'Button text', 'fw' ),
				'type'  => 'text',
				'value' => __( 'Add box to basket', 'fw' ),
			),
			'reset_label' => array(
				'label' => __( 'Start-again text', 'fw' ),
				'desc'  => __( 'Leave empty to leave the button out.', 'fw' ),
				'type'  => 'text',
				'value' => __( 'Start again', 'fw' ),
			),
			'after_add' => array(
				'label'   => __( 'After adding', 'fw' ),
				'type'    => 'select',
				'value'   => 'open',
				'choices' => array(
					'open'    => __( 'Open the small cart in the header (when the header has a Shop Cart)', 'fw' ),
					'message' => __( 'Only say it was added', 'fw' ),
				),
			),
		),
	),

	/* ==========================================
	   TAB 2 — LAYOUT
	   ========================================== */
	'tab_layout' => array(
		'title'   => __( 'Layout', 'fw' ),
		'type'    => 'tab',
		'options' => array(

			'columns' => array(
				'label'   => __( 'Cards in a row', 'fw' ),
				'desc'    => __( 'On a wide screen. Tablets and phones show two.', 'fw' ),
				'type'    => 'select',
				'value'   => '4',
				'choices' => array( '2' => '2', '3' => '3', '4' => '4', '5' => '5', '6' => '6' ),
			),
			'show_box' => array(
				'label' => __( 'Show the box', 'fw' ),
				'desc'  => __( 'A box beside the cards that fills as choices are picked and closes once it is in the cart. Only for a product whose first add-on group takes a fixed number (up to 24).', 'fw' ),
				'type'  => 'switch',
				'right-choice' => array( 'value' => 'yes', 'label' => __( 'Yes', 'fw' ) ),
				'left-choice'  => array( 'value' => 'no', 'label' => __( 'No', 'fw' ) ),
				'value' => 'yes',
			),
			'lid_label' => array(
				'label' => __( 'Lid text', 'fw' ),
				'desc'  => __( 'Printed on the lid. Leave empty for the site name.', 'fw' ),
				'type'  => 'text',
				'value' => '',
			),
			'lid_sublabel' => array(
				'label' => __( 'Small lid text', 'fw' ),
				'type'  => 'text',
				'value' => '',
			),
			'box_color' => array(
				'label' => __( 'Box colour', 'fw' ),
				'type'  => 'color-picker',
				'value' => '',
				'desc'  => __( 'Leave empty for white card.', 'fw' ),
			),
			'band_color' => array(
				'label' => __( 'Band colour', 'fw' ),
				'desc'  => __( 'The band across the closed lid. Leave empty for the primary colour.', 'fw' ),
				'type'  => 'color-picker',
				'value' => '',
			),
			'show_receipt' => array(
				'label' => __( 'Show the receipt', 'fw' ),
				'desc'  => __( 'What is in the box and the total, kept up to date on every pick.', 'fw' ),
				'type'  => 'switch',
				'right-choice' => array( 'value' => 'yes', 'label' => __( 'Yes', 'fw' ) ),
				'left-choice'  => array( 'value' => 'no', 'label' => __( 'No', 'fw' ) ),
				'value' => 'yes',
			),
			'receipt_title' => array(
				'label' => __( 'Receipt heading', 'fw' ),
				'desc'  => __( 'Leave empty for the site name.', 'fw' ),
				'type'  => 'text',
				'value' => '',
			),
		),
	),
);

/*
|--------------------------------------------------------------------------
| Shared Styling / Animations / Advanced tabs (from the shortcodes extension).
|--------------------------------------------------------------------------
*/
if ( function_exists( 'sc_color_field_compact' ) && function_exists( 'sc_font_size_field' ) ) {
	$options['tab_styling'] = array(
		'title'   => __( 'Styling', 'fw' ),
		'type'    => 'tab',
		'options' => array(
			'group_colors' => array(
				'type'    => 'group',
				'options' => array(
					'text_color'       => sc_color_field_compact( array( 'label' => __( 'Text Color', 'fw' ), 'kind' => 'text' ) ),
					'bg_color'         => sc_color_field_compact( array( 'label' => __( 'Background Color', 'fw' ), 'kind' => 'bg' ) ),
					'font_size_preset' => sc_font_size_field(),
				),
			),
			'group_spacings' => array(
				'type'    => 'group',
				'options' => array(
					'spacing' => array(
						'type'  => 'spacing',
						'label' => __( 'Margin & Padding', 'fw' ),
						'desc'  => __( 'All Sides applies to every side at once; any per-side value overrides it for that direction.', 'fw' ),
					),
				),
			),
		),
	);
}

if ( function_exists( 'sc_get_animation_fields' ) ) {
	$options['tab_animation'] = array(
		'title'   => __( 'Animations', 'fw' ),
		'type'    => 'tab',
		'options' => sc_get_animation_fields(),
	);
}

if ( function_exists( 'sc_get_advanced_tab' ) ) {
	$options['tab_advanced'] = array(
		'title'   => __( 'Advanced', 'fw' ),
		'type'    => 'tab',
		'options' => array(
			'advanced_settings' => array(
				'type'    => 'group',
				'options' => sc_get_advanced_tab(),
			),
		),
	);
}
