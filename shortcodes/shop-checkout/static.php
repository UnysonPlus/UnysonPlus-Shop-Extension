<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

// The styles and the script live in the shop extension.
if ( class_exists( 'FW_Shop_Render' ) ) {
	FW_Shop_Render::assets();
}
