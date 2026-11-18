<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

$cfg = array();

$cfg['page_builder'] = array(
	'title'       => __( 'Cart', 'fw' ),
	'description' => __( 'What the visitor has put in their cart, with quantities, a discount code and the way to the checkout.', 'fw' ),
	'tab'         => __( 'Components', 'fw' ),
	'popup_size'  => 'medium',
);
