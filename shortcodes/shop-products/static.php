<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

// The cards, the grid and their script live in the shop extension.
if ( class_exists( 'FW_Shop_Render' ) ) {
	FW_Shop_Render::assets();
}
