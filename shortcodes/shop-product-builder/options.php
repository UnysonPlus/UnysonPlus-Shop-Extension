<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

$fw_pb_switch = function ( $label, $value, $desc = '' ) {
	return array(
		'label'        => $label,
		'desc'         => $desc,
		'type'         => 'switch',
		'right-choice' => array( 'value' => 'yes', 'label' => __( 'Yes', 'fw' ) ),
		'left-choice'  => array( 'value' => 'no', 'label' => __( 'No', 'fw' ) ),
		'value'        => $value,
	);
};
$fw_pb_upload = function ( $label, $desc ) {
	return array(
		'label'       => $label,
		'desc'        => $desc,
		'type'        => 'upload',
		'images_only' => true,
	);
};

$options = array(

	/* ==========================================
	   TAB 1 — CONTENT
	   ========================================== */
	'tab_content' => array(
		'title'   => __( 'Content', 'fw' ),
		'type'    => 'tab',
		'options' => array(

			'product' => array(
				'label'      => __( 'Product', 'fw' ),
				'desc'       => __( 'A Shop product with add-on groups. Each group becomes a step, each choice a dish in the tray; its prices and pictures are read from the product, so editing the product edits the builder.', 'fw' ),
				'type'       => 'multi-select',
				'population' => 'posts',
				'source'     => array( 'fw_product' ),
				'limit'      => 1,
				'value'      => array(),
			),
			'fill_group' => array(
				'label'   => __( 'The group that fills it', 'fw' ),
				'desc'    => __( 'Its choice covers the whole floor (rice, a pizza base, a salad bed). Only a group that takes one choice.', 'fw' ),
				'type'    => 'select',
				'value'   => 'first',
				'choices' => array(
					'first' => __( 'The first group, when it takes one choice', 'fw' ),
					'none'  => __( 'None', 'fw' ),
				),
			),
			'middle_group' => array(
				'label'   => __( 'The group that lands in the middle', 'fw' ),
				'desc'    => __( 'For sauces and dressings: soft dollops in the centre. Every other group lands in places round the rim.', 'fw' ),
				'type'    => 'select',
				'value'   => 'none',
				'choices' => array(
					'none' => __( 'None', 'fw' ),
					'last' => __( 'The last group', 'fw' ),
				),
			),
			'auto_next' => $fw_pb_switch( __( 'Move on after the first step', 'fw' ), 'yes', __( 'Picking the first choice of the first step opens the next step.', 'fw' ) ),
			'empty_label' => array(
				'label' => __( 'Empty text', 'fw' ),
				'desc'  => __( 'Shown in the empty container. Leave empty for "Pick a …" with the first group\'s name.', 'fw' ),
				'type'  => 'text',
				'value' => '',
			),
			'button_label' => array(
				'label' => __( 'Button text', 'fw' ),
				'desc'  => __( 'The price follows it on the button.', 'fw' ),
				'type'  => 'text',
				'value' => __( 'Add to cart', 'fw' ),
			),
			'undo_label' => array(
				'label' => __( 'Undo text', 'fw' ),
				'type'  => 'text',
				'value' => __( 'Undo', 'fw' ),
			),
			'added_label' => array(
				'label' => __( 'Added message', 'fw' ),
				'desc'  => __( '%s is the price of what was added.', 'fw' ),
				'type'  => 'text',
				'value' => __( 'Added to your cart · %s', 'fw' ),
			),
			'after_add' => array(
				'label'   => __( 'After adding', 'fw' ),
				'type'    => 'select',
				'value'   => 'message',
				'choices' => array(
					'message' => __( 'Fly to the header cart and say it was added', 'fw' ),
					'open'    => __( 'Also open the small cart in the header', 'fw' ),
				),
			),
			'nojs_label' => array(
				'label' => __( 'Link text without JavaScript', 'fw' ),
				'desc'  => __( 'A browser that runs no scripts shows this link to the product\'s own page, where the same add-ons are a form.', 'fw' ),
				'type'  => 'text',
				'value' => __( 'Choose your add-ons', 'fw' ),
			),
		),
	),

	/* ==========================================
	   TAB 2 — LOOK
	   ========================================== */
	'tab_look' => array(
		'title'   => __( 'Look', 'fw' ),
		'type'    => 'tab',
		'options' => array(

			'arrangement' => array(
				'label'   => __( 'Layout', 'fw' ),
				'desc'    => __( 'Bowl: seen from straight above, with the choices landing round the rim. Bouquet: a wrapped bouquet seen from the front; each pick is a stem that slides into the wrap, and a choice can be picked several times when its group allows counts.', 'fw' ),
				'type'    => 'select',
				'value'   => 'bowl',
				'choices' => array(
					'bowl'    => __( 'Bowl, from above', 'fw' ),
					'bouquet' => __( 'Bouquet, from the front', 'fw' ),
				),
			),
			'wrap_back'  => $fw_pb_upload( __( 'Bouquet: wrap, back', 'fw' ), __( 'The whole wrap from the front, see-through around it; the stems are drawn on top of it and kept inside its outline. Leave both wrap pictures empty for a plain drawn kraft wrap.', 'fw' ) ),
			'wrap_front' => $fw_pb_upload( __( 'Bouquet: wrap, front', 'fw' ), __( 'The same picture with only the front fold left (the rest see-through): it is drawn over the stems, so they sit inside the wrap.', 'fw' ) ),
			'wrap_width' => array(
				'type'       => 'slider',
				'label'      => __( 'Bouquet: wrap width (%)', 'fw' ),
				'desc'       => __( 'The wrap pictures\' width, as a share of the stage. They sit at the bottom, centred.', 'fw' ),
				'value'      => 91,
				'properties' => array( 'min' => 40, 'max' => 100, 'step' => 1 ),
			),
			'wrap_open' => array(
				'type'       => 'slider',
				'label'      => __( 'Bouquet: top of the wrap (%)', 'fw' ),
				'desc'       => __( 'Above this line (from the top of the stage) the stems show freely; below it they are kept inside the back picture\'s outline.', 'fw' ),
				'value'      => 45,
				'properties' => array( 'min' => 10, 'max' => 90, 'step' => 1 ),
			),
			'pivot_x' => array(
				'type'       => 'slider',
				'label'      => __( 'Bouquet: tie point across (%)', 'fw' ),
				'desc'       => __( 'Where the stems meet (the twine), from the left of the stage.', 'fw' ),
				'value'      => 51,
				'properties' => array( 'min' => 20, 'max' => 80, 'step' => 0.5 ),
			),
			'pivot_y' => array(
				'type'       => 'slider',
				'label'      => __( 'Bouquet: tie point down (%)', 'fw' ),
				'desc'       => __( 'Where the stems meet, from the top of the stage.', 'fw' ),
				'value'      => 84,
				'properties' => array( 'min' => 40, 'max' => 98, 'step' => 0.5 ),
			),
			'stem_length' => array(
				'type'       => 'slider',
				'label'      => __( 'Bouquet: stem length (%)', 'fw' ),
				'desc'       => __( 'Each stem picture\'s height, as a share of the stage.', 'fw' ),
				'value'      => 69,
				'properties' => array( 'min' => 30, 'max' => 95, 'step' => 1 ),
			),
			'spread' => array(
				'type'       => 'slider',
				'label'      => __( 'Bouquet: widest fan (degrees)', 'fw' ),
				'desc'       => __( 'How far the outer stems lean when the bouquet is full. A few stems fan less.', 'fw' ),
				'value'      => 44,
				'properties' => array( 'min' => 15, 'max' => 70, 'step' => 1 ),
			),
			'behind_group' => array(
				'label'   => __( 'Bouquet: the group that goes behind', 'fw' ),
				'desc'    => __( 'Greenery: its stems take the back and outer places, so the flowers stay in front.', 'fw' ),
				'type'    => 'select',
				'value'   => 'last',
				'choices' => array(
					'last' => __( 'The last group', 'fw' ),
					'none' => __( 'None', 'fw' ),
				),
			),
			'start_with' => array(
				'label' => __( 'Bouquet: start with', 'fw' ),
				'desc'  => __( 'Stems already in the wrap when the page opens, one per line: a choice\'s name and how many, such as "Garden rose 2". Visitors can take them out. Empty = an empty wrap.', 'fw' ),
				'type'  => 'textarea',
				'value' => '',
			),
			'container_image' => $fw_pb_upload( __( 'Container picture', 'fw' ), __( 'Bowl layout: the bowl, plate or box from straight above, square, ideally see-through around it. Leave empty for a plain drawn bowl.', 'fw' ) ),
			'inner_size' => array(
				'type'       => 'slider',
				'label'      => __( 'Inside (%)', 'fw' ),
				'desc'       => __( 'How wide the floor inside the container is, as a share of the picture. The food is kept inside this circle.', 'fw' ),
				'value'      => 90,
				'properties' => array( 'min' => 50, 'max' => 100, 'step' => 1 ),
			),
			'inner_shift' => array(
				'type'       => 'slider',
				'label'      => __( 'Inside, up or down (%)', 'fw' ),
				'desc'       => __( 'Moves the floor down (positive) or up for a container photographed slightly from the side.', 'fw' ),
				'value'      => 0,
				'properties' => array( 'min' => -10, 'max' => 10, 'step' => 0.1 ),
			),
			'heap_size' => array(
				'type'       => 'slider',
				'label'      => __( 'Size of each choice (%)', 'fw' ),
				'desc'       => __( 'How big a choice is drawn, as a share of the floor.', 'fw' ),
				'value'      => 36,
				'properties' => array( 'min' => 20, 'max' => 55, 'step' => 1 ),
			),
			'show_lid'     => $fw_pb_switch( __( 'Lid', 'fw' ), 'yes', __( 'A paper lid that lifts off on Open or the first pick and goes back on when it is added to the cart.', 'fw' ) ),
			'lid_label'    => array(
				'label' => __( 'Lid text', 'fw' ),
				'desc'  => __( 'Leave empty for the site name.', 'fw' ),
				'type'  => 'text',
				'value' => '',
			),
			'lid_sublabel' => array(
				'label' => __( 'Small lid text', 'fw' ),
				'type'  => 'text',
				'value' => '',
			),
			'lid_image'    => $fw_pb_upload( __( 'Lid mark', 'fw' ), __( 'A small logo or mark printed above the lid text (optional).', 'fw' ) ),
			'lid_tab'      => array(
				'label' => __( 'Open tab text', 'fw' ),
				'type'  => 'text',
				'value' => __( 'Open', 'fw' ),
			),
			'lid_color'    => array(
				'label' => __( 'Lid colour', 'fw' ),
				'desc'  => __( 'Leave empty for brown paper.', 'fw' ),
				'type'  => 'color-picker',
				'value' => '',
			),
			'lid_text_color' => array(
				'label' => __( 'Lid text colour', 'fw' ),
				'desc'  => __( 'Leave empty for a darker shade of the lid, printed into the paper. The lid text uses the site\'s heading font.', 'fw' ),
				'type'  => 'color-picker',
				'value' => '',
			),
			'accent_color' => array(
				'label' => __( 'Button colour', 'fw' ),
				'desc'  => __( 'The Add to cart button and the Open tab. Leave empty for the primary colour.', 'fw' ),
				'type'  => 'color-picker',
				'value' => '',
			),
			'step_color'   => array(
				'label' => __( 'Step colour', 'fw' ),
				'desc'  => __( 'The open step and the ticks. Leave empty for the secondary colour.', 'fw' ),
				'type'  => 'color-picker',
				'value' => '',
			),
			'mobile_bar'   => $fw_pb_switch( __( 'Fixed Add to cart bar on phones', 'fw' ), 'yes', __( 'On a phone Undo and Add to cart stay at the bottom of the screen while the builder is in view.', 'fw' ) ),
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
