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

			'show' => array(
				'label'   => __( 'Show', 'fw' ),
				'type'    => 'select',
				'value'   => 'all',
				'choices' => array(
					'all'      => __( 'All products', 'fw' ),
					'featured' => __( 'Featured products only', 'fw' ),
					'sale'     => __( 'Products on sale only', 'fw' ),
				),
			),
			'categories' => array(
				'label'      => __( 'Categories', 'fw' ),
				'desc'       => __( 'Limit the grid to these product categories. Leave empty to include all.', 'fw' ),
				'type'       => 'multi-select',
				'population' => 'taxonomy',
				'source'     => 'fw_product_cat',
				'value'      => array(),
			),
			'in_stock' => array(
				'label' => __( 'Hide what is out of stock', 'fw' ),
				'type'  => 'switch',
				'right-choice' => array( 'value' => 'yes', 'label' => __( 'Yes', 'fw' ) ),
				'left-choice'  => array( 'value' => 'no', 'label' => __( 'No', 'fw' ) ),
				'value' => 'no',
			),
			'count' => array(
				'label' => __( 'Number of products', 'fw' ),
				'desc'  => __( 'How many to show. With pages switched on, this many per page.', 'fw' ),
				'type'  => 'short-text',
				'value' => '6',
			),
			'orderby' => array(
				'label'   => __( 'Order by', 'fw' ),
				'type'    => 'select',
				'value'   => 'menu',
				'choices' => array(
					'menu'       => __( 'Your own order, then newest', 'fw' ),
					'date'       => __( 'Newest first', 'fw' ),
					'title'      => __( 'Name', 'fw' ),
					'price'      => __( 'Price, lowest first', 'fw' ),
					'price-desc' => __( 'Price, highest first', 'fw' ),
					'rand'       => __( 'Random', 'fw' ),
				),
			),
			'pagination' => array(
				'label' => __( 'Pages', 'fw' ),
				'desc'  => __( 'Add numbered pages under the grid when there are more products than the number above.', 'fw' ),
				'type'  => 'switch',
				'right-choice' => array( 'value' => 'yes', 'label' => __( 'Yes', 'fw' ) ),
				'left-choice'  => array( 'value' => 'no', 'label' => __( 'No', 'fw' ) ),
				'value' => 'no',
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
				'label'   => __( 'Products in a row', 'fw' ),
				'desc'    => __( 'On a wide screen. Tablets show at most two.', 'fw' ),
				'type'    => 'select',
				'value'   => '3',
				'choices' => array( '1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5', '6' => '6' ),
			),
			'phone_columns' => array(
				'label'   => __( 'Products in a row on phones', 'fw' ),
				'desc'    => __( 'Two suits small products with short names; one gives each photo the full width. Never more than the row above.', 'fw' ),
				'type'    => 'select',
				'value'   => '1',
				'choices' => array( '1' => '1', '2' => '2' ),
			),
			'heading_tag' => array(
				'label'   => __( 'Heading tag of a product name', 'fw' ),
				'desc'    => __( 'Pick by position in the page outline (no skipped levels), not by size.', 'fw' ),
				'type'    => 'select',
				'value'   => 'h3',
				'choices' => array( 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'h5' => 'H5', 'h6' => 'H6', 'p' => 'p' ),
			),
			'show_price' => array(
				'label' => __( 'Show the price', 'fw' ),
				'desc'  => __( 'The shop\'s own price setting still applies: a hidden price stays hidden.', 'fw' ),
				'type'  => 'switch',
				'right-choice' => array( 'value' => 'yes', 'label' => __( 'Yes', 'fw' ) ),
				'left-choice'  => array( 'value' => 'no', 'label' => __( 'No', 'fw' ) ),
				'value' => 'yes',
			),
			'show_category' => array(
				'label' => __( 'Show the category', 'fw' ),
				'type'  => 'switch',
				'right-choice' => array( 'value' => 'yes', 'label' => __( 'Yes', 'fw' ) ),
				'left-choice'  => array( 'value' => 'no', 'label' => __( 'No', 'fw' ) ),
				'value' => 'no',
			),
			'show_excerpt' => array(
				'label' => __( 'Show the short description', 'fw' ),
				'type'  => 'switch',
				'right-choice' => array( 'value' => 'yes', 'label' => __( 'Yes', 'fw' ) ),
				'left-choice'  => array( 'value' => 'no', 'label' => __( 'No', 'fw' ) ),
				'value' => 'no',
			),
			'add_button' => array(
				'label' => __( 'Add to cart button', 'fw' ),
				'desc'  => __( 'Products with nothing to choose go in the cart from the card; the rest get "Choose options", which opens their page. Shown only while the shop is selling.', 'fw' ),
				'type'  => 'switch',
				'right-choice' => array( 'value' => 'yes', 'label' => __( 'Yes', 'fw' ) ),
				'left-choice'  => array( 'value' => 'no', 'label' => __( 'No', 'fw' ) ),
				'value' => 'no',
			),
			'add_label' => array(
				'label' => __( 'Button text', 'fw' ),
				'desc'  => __( 'Empty: "Add to cart".', 'fw' ),
				'type'  => 'text',
				'value' => '',
			),
			'options_label' => array(
				'label' => __( 'Button text for products with choices', 'fw' ),
				'desc'  => __( 'Empty: "Choose options".', 'fw' ),
				'type'  => 'text',
				'value' => '',
			),
			'image_size' => array(
				'label'   => __( 'Picture size', 'fw' ),
				'type'    => 'select',
				'value'   => 'medium_large',
				'choices' => array(
					'medium'       => __( 'Medium', 'fw' ),
					'medium_large' => __( 'Medium Large', 'fw' ),
					'large'        => __( 'Large', 'fw' ),
				),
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
