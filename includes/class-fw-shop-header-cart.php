<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * The "Shop Cart" header / footer element: a cart icon with a count that opens a small cart
 * (or links to the cart page). Registered through the theme's unysonplus_hf_elements API, so it
 * shows in Theme Settings > Header (and Footer) > Add element. Renders nothing while the shop is
 * not selling (catalog mode has no cart).
 *
 * The count and the panel are read from the REST API in the browser, so a cached page still
 * shows the visitor's own cart.
 */
class FW_Shop_Header_Cart {

	const SLUG = 'shop_header_cart';

	public static function init() {
		add_filter( 'unysonplus_hf_elements', array( __CLASS__, '_register' ) );
		add_action( 'unysonplus_render_hf_element_' . self::SLUG, array( __CLASS__, 'render' ), 10, 3 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, '_assets' ), 20 );
	}

	/** The default glyph: a shopping bag from the icon library. */
	public static function default_icon() {
		return array( 'type' => 'svg', 'svg-source' => 'library', 'svg-id' => 'lucide/shopping-bag' );
	}

	/** @internal */
	public static function _register( $els ) {
		$els[ self::SLUG ] = array(
			'label'   => __( 'Shop Cart', 'fw' ),
			'context' => 'both',
			'options' => array(
				'cart_icon'  => array(
					'type'         => 'icon',
					'label'        => __( 'Icon', 'fw' ),
					'help'         => __( 'The cart picture. Pick any icon from the library (a shopping bag unless you choose another).', 'fw' ),
					'value'        => self::default_icon(),
					'preview_size' => 'small',
					'modal_size'   => 'medium',
				),
				'cart_label' => array(
					'type'  => 'text',
					'label' => __( 'Label', 'fw' ),
					'desc'  => __( 'Words next to the icon, such as "Cart" or "Basket". Leave empty for the icon alone (screen readers still hear "Cart").', 'fw' ),
					'value' => '',
				),
				'cart_count' => array(
					'type'    => 'select',
					'label'   => __( 'Item Count', 'fw' ),
					'desc'    => __( 'The number of items, in a small badge on the icon.', 'fw' ),
					'choices' => array(
						'items'  => __( 'Only when the cart has items', 'fw' ),
						'always' => __( 'Always (shows 0 when empty)', 'fw' ),
						'never'  => __( 'Never', 'fw' ),
					),
					'value'   => 'items',
				),
				'cart_open'  => array(
					'type'    => 'select',
					'label'   => __( 'On Click', 'fw' ),
					'desc'    => __( 'Open a small cart under the icon (its items, the subtotal, View cart and Checkout), or go straight to the cart page.', 'fw' ),
					'choices' => array(
						'panel' => __( 'Open the small cart', 'fw' ),
						'link'  => __( 'Go to the cart page', 'fw' ),
					),
					'value'   => 'panel',
				),
				'cart_title' => array(
					'type'  => 'text',
					'label' => __( 'Small Cart Title', 'fw' ),
					'desc'  => __( 'The heading at the top of the small cart. Empty: "Your cart".', 'fw' ),
					'value' => '',
				),
			),
		);
		return $els;
	}

	/** @internal Load the shop's CSS and JS in the head when a header or footer holds the element. */
	public static function _assets() {
		if ( is_admin() || ! FW_Shop_Settings::selling() || ! function_exists( 'fw_get_db_settings_option' ) ) {
			return;
		}
		foreach ( array( 'header_main', 'header_topbar', 'header_bottombar', 'pre_footer_columns', 'main_footer_columns', 'post_footer_columns', 'copyright_settings' ) as $opt ) {
			$v = fw_get_db_settings_option( $opt, null );
			if ( is_array( $v ) && false !== strpos( (string) wp_json_encode( $v ), '"' . self::SLUG . '"' ) ) {
				FW_Shop_Render::assets();
				return;
			}
		}
	}

	/**
	 * @param array  $s     The element's settings (cart_* keys).
	 * @param array  $item  The whole element item (unused).
	 * @param string $where 'header' | 'footer'.
	 */
	public static function render( $s, $item = array(), $where = 'header' ) {
		if ( ! FW_Shop_Settings::selling() ) {
			return;
		}
		$s     = is_array( $s ) ? $s : array();
		$count = in_array( $s['cart_count'] ?? '', array( 'items', 'always', 'never' ), true ) ? $s['cart_count'] : 'items';
		$panel = 'link' !== ( $s['cart_open'] ?? 'panel' );
		$label = trim( (string) ( $s['cart_label'] ?? '' ) );
		$title = trim( (string) ( $s['cart_title'] ?? '' ) );
		$title = '' !== $title ? $title : __( 'Your cart', 'fw' );
		static $n_el = 0;
		$id = 'fw-shop-hcart-' . ( ++$n_el );

		FW_Shop_Render::assets();
		$n = (int) FW_Shop_Cart::contents( false )['count'];

		$icon = '';
		if ( function_exists( 'sc_icon_render' ) ) {
			$icon = (string) sc_icon_render( isset( $s['cart_icon'] ) && $s['cart_icon'] ? $s['cart_icon'] : self::default_icon(), array( 'class' => 'fw-shop-hcart__glyph' ) );
		}
		if ( '' === trim( $icon ) ) {
			$icon = '<svg class="fw-shop-hcart__glyph" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>';
		}

		$html  = '<div class="fw-shop-hcart fw-shop-hcart--' . esc_attr( $where ) . ' fw-shop-hcart--count-' . esc_attr( $count ) . '"' . ( $panel ? ' data-fw-shop-hcart' : '' ) . '>';
		$html .= '<a class="fw-shop-hcart__btn" href="' . esc_url( FW_Shop_Cart::url() ) . '"' . ( $panel ? ' aria-expanded="false" aria-controls="' . esc_attr( $id ) . '"' : '' ) . '>';
		$html .= '<span class="fw-shop-hcart__icon" aria-hidden="true">' . $icon . '</span>';
		$html .= '' !== $label ? '<span class="fw-shop-hcart__label">' . esc_html( $label ) . '</span>' : '<span class="screen-reader-text">' . esc_html__( 'Cart', 'fw' ) . '</span>';
		if ( 'never' !== $count ) {
			$html .= '<span class="fw-shop-hcart__count" data-fw-shop-count data-n="' . $n . '">' . $n . '</span>';
			$html .= '<span class="screen-reader-text"> ' . esc_html__( 'items', 'fw' ) . '</span>';
		}
		$html .= '</a>';
		if ( $panel ) {
			$html .= '<div class="fw-shop-hcart__panel" id="' . esc_attr( $id ) . '" role="dialog" aria-label="' . esc_attr( $title ) . '" hidden>';
			$html .= '<p class="fw-shop-hcart__title">' . esc_html( $title ) . '</p>';
			$html .= '<div class="fw-shop-mini" data-fw-shop-mini aria-live="polite"><p class="fw-shop-muted">' . esc_html__( 'Loading…', 'fw' ) . '</p></div>';
			$html .= '</div>';
		}
		$html .= '</div>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above; the icon comes from the icon renderer
	}
}
