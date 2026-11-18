<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

$cfg = array();

$cfg['page_builder'] = array(
	'title'       => __( 'Checkout', 'fw' ),
	'description' => __( 'The checkout form: who is buying, delivery, the ways to pay and the order summary. After ordering it shows the order.', 'fw' ),
	'tab'         => __( 'Components', 'fw' ),
	'popup_size'  => 'medium',
);
