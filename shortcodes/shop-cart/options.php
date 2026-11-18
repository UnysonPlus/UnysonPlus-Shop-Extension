<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

// Nothing to set: what it shows is decided by the shop (Shop → Settings, Delivery, Payments).
$options = array(
	'tab_content' => array(
		'title'   => __( 'Content', 'fw' ),
		'type'    => 'tab',
		'options' => array(
			'about' => array(
				'type'  => 'html',
				'label' => false,
				'html'  => '<p>' . esc_html__( 'This element has no settings of its own. What it shows comes from the shop: Shop → Settings, Shop → Delivery and Payments → Settings.', 'fw' ) . '</p>',
			),
		),
	),
);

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
