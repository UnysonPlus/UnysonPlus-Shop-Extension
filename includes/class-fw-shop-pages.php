<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * The selling pages: the "Add to cart" form on a product, the cart, the checkout and the page a
 * buyer sees after ordering.
 *
 * Everything is rendered here, on the server. When the buyer changes something (a quantity, a
 * country, a delivery choice) the page asks the REST API, which answers with these same
 * renderings, and the script swaps them in. So there is one template, and no sum is ever done
 * in the browser.
 *
 *     echo FW_Shop_Pages::cart();                   // the [shop_cart] element
 *     echo FW_Shop_Pages::checkout();               // the [shop_checkout] element (also the order page)
 *     echo FW_Shop_Pages::add_to_cart( $product, $variant );
 *     echo FW_Shop_Pages::cart_link();              // "Cart (2)", for a header
 */
class FW_Shop_Pages {

	public static function init() {
		// [shop_cart] and [shop_checkout] are builder elements (shortcodes/shop-cart, shop-checkout).
		add_shortcode( 'shop_cart_link', array( __CLASS__, 'cart_link' ) );
		add_filter( 'display_post_states', array( __CLASS__, '_page_states' ), 10, 2 );
		add_action( 'send_headers', array( __CLASS__, '_no_cache' ) );
		add_filter( 'unysonplus_shop_product_action', array( __CLASS__, '_product_action' ), 10, 3 );
	}

	/** @internal Label the two pages in the Pages list. */
	public static function _page_states( $states, $post ) {
		if ( (int) FW_Shop_Settings::get( 'cart_page' ) === (int) $post->ID ) {
			$states['fw_shop_cart'] = __( 'Shop cart', 'fw' );
		} elseif ( (int) FW_Shop_Settings::get( 'checkout_page' ) === (int) $post->ID ) {
			$states['fw_shop_checkout'] = __( 'Shop checkout', 'fw' );
		}
		return $states;
	}

	/** @internal The cart and checkout are one visitor's: a page cache must never keep them. */
	public static function _no_cache() {
		// phpcs:ignore WordPress.Security.NonceVerification
		$ours = ! empty( $_GET['fw_order'] ) || ( ! is_admin() && self::is_shop_page() );
		if ( $ours ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
		}
	}

	/** Is this request for the cart or the checkout page? (Usable before the main query has run.) */
	private static function is_shop_page() {
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' );
		foreach ( array( 'cart_page', 'checkout_page' ) as $k ) {
			$id = (int) FW_Shop_Settings::get( $k );
			if ( $id && get_post( $id ) && trim( (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH ), '/' ) === $path ) {
				return true;
			}
		}
		return false;
	}

	private static function money( $n ) {
		return esc_html( FW_Shop_Settings::money( $n ) );
	}

	/* ------------------------------------------------------------------ On the product page */

	/** @internal When the shop sells, a product ends in "Add to cart" (unless its price is on request). */
	public static function _product_action( $html, $product, $variant ) {
		if ( null !== $html || ! FW_Shop_Settings::selling() || ! FW_Shop_Catalog_Mode::shows_price( $product ) ) {
			return $html;
		}
		return self::add_to_cart( $product, $variant );
	}

	/**
	 * The "Add to cart" form.
	 *
	 * @param array      $product
	 * @param array|null $variant The variant shown first.
	 *
	 * @return string
	 */
	public static function add_to_cart( array $product, $variant = null ) {
		FW_Shop_Render::assets();
		$out  = ! $variant || 'out' === $variant['status'];
		$id   = 'fw-shop-qty-' . $product['id'];
		$add  = '' !== trim( (string) FW_Shop_Settings::get( 'add_label' ) ) ? (string) FW_Shop_Settings::get( 'add_label' ) : __( 'Add to cart', 'fw' );
		$html = '<form class="fw-shop-buy" method="post" data-fw-shop-buy>';
		$html .= '<input type="hidden" name="variant" value="' . (int) ( $variant ? $variant['id'] : 0 ) . '">';
		$html .= FW_Shop_Addons::picker( $product );
		$html .= '<p class="fw-shop-buy__row"><label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html__( 'Quantity', 'fw' ) . '</label>';
		$html .= '<input type="number" id="' . esc_attr( $id ) . '" name="qty" value="1" min="1" step="1" inputmode="numeric" class="fw-shop-buy__qty"> ';
		$html .= '<button type="submit" class="btn btn-primary"' . ( $out ? ' disabled' : '' ) . ' data-label="' . esc_attr( $add ) . '" data-out="' . esc_attr__( 'Out of stock', 'fw' ) . '">' . esc_html( $out ? __( 'Out of stock', 'fw' ) : $add ) . '</button></p>';
		$html .= '<p class="fw-shop-buy__result" role="status" aria-live="polite"></p>';
		$html .= '</form>';
		return $html;
	}

	/**
	 * A link to the cart with the number of items in it.
	 *
	 * @return string
	 */
	public static function cart_link() {
		if ( ! FW_Shop_Settings::selling() ) {
			return '';
		}
		FW_Shop_Render::assets();
		$n = FW_Shop_Cart::contents( false )['count'];
		/* translators: %s: the number of items */
		return '<a class="fw-shop-cart-link" href="' . esc_url( FW_Shop_Cart::url() ) . '">' . esc_html__( 'Cart', 'fw' ) . ' <span class="fw-shop-cart-link__count" data-fw-shop-count aria-label="' . esc_attr( sprintf( _n( '%s item', '%s items', $n, 'fw' ), number_format_i18n( $n ) ) ) . '">' . (int) $n . '</span></a>';
	}

	/**
	 * The small cart a header Cart element opens: the lines, the subtotal, View cart and Checkout.
	 * Read through GET /cart?mini=1, so a cached page still shows this visitor's own cart.
	 *
	 * @return string
	 */
	public static function mini_cart_inner() {
		$c    = FW_Shop_Cart::contents();
		$html = '';
		foreach ( $c['notices'] as $n ) {
			$html .= '<p class="fw-shop-note fw-shop-note--warn" role="status">' . esc_html( $n ) . '</p>';
		}
		if ( ! $c['lines'] ) {
			return $html . '<p class="fw-shop-mini__empty">' . esc_html__( 'Your cart is empty.', 'fw' ) . '</p><p class="fw-shop-mini__go"><a class="btn btn-primary" href="' . esc_url( (string) get_post_type_archive_link( FW_Shop_Products::POST_TYPE ) ) . '">' . esc_html__( 'Go to the shop', 'fw' ) . '</a></p>';
		}
		$html .= '<ul class="fw-shop-mini__lines">';
		foreach ( $c['lines'] as $l ) {
			$html .= '<li class="fw-shop-mini__line">';
			$html .= '' !== $l['image'] ? '<img class="fw-shop-mini__img" src="' . esc_url( $l['image'] ) . '" alt="" loading="lazy" width="56" height="56">' : '<span class="fw-shop-mini__img" aria-hidden="true"></span>';
			$html .= '<div class="fw-shop-mini__text"><a href="' . esc_url( $l['url'] ) . '">' . esc_html( $l['name'] ) . '</a>';
			$html .= '' !== $l['variant'] ? '<span class="fw-shop-muted">' . esc_html( $l['variant'] ) . '</span>' : '';
			$html .= FW_Shop_Addons::html( $l['addons'] );
			/* translators: 1: quantity, 2: price of one */
			$html .= '<span class="fw-shop-mini__qty">' . sprintf( esc_html__( '%1$s × %2$s', 'fw' ), (int) $l['qty'], self::money( $l['price'] ) ) . '</span></div>';
			/* translators: %s: product name */
			$html .= '<button type="button" class="fw-shop-remove" data-fw-shop-mini-remove="' . esc_attr( $l['key'] ) . '" aria-label="' . esc_attr( sprintf( __( 'Remove %s', 'fw' ), $l['name'] ) ) . '">&times;</button>';
			$html .= '</li>';
		}
		$html .= '</ul>';
		$html .= '<p class="fw-shop-mini__sum"><span>' . esc_html__( 'Subtotal', 'fw' ) . '</span> <strong>' . self::money( $c['subtotal'] ) . '</strong></p>';
		$html .= '<p class="fw-shop-mini__go"><a class="btn btn-secondary" href="' . esc_url( FW_Shop_Cart::url() ) . '">' . esc_html__( 'View cart', 'fw' ) . '</a> <a class="btn btn-primary" href="' . esc_url( FW_Shop_Cart::checkout_url() ) . '">' . esc_html__( 'Checkout', 'fw' ) . '</a></p>';
		return $html;
	}

	/* ------------------------------------------------------------------ The cart */

	/**
	 * The cart page.
	 *
	 * @return string
	 */
	public static function cart() {
		if ( ! FW_Shop_Settings::selling() ) {
			return '';
		}
		FW_Shop_Render::assets();
		return '<div class="fw-shop-cart" data-fw-shop-cart>' . self::cart_inner() . '</div>';
	}

	/**
	 * What is inside the cart page (also what the REST API answers with).
	 *
	 * @param string $message A line to show at the top.
	 * @param bool   $error
	 *
	 * @return string
	 */
	public static function cart_inner( $message = '', $error = false ) {
		$c    = FW_Shop_Cart::contents();
		$html = '';
		foreach ( $c['notices'] as $n ) {
			$html .= '<p class="fw-shop-note fw-shop-note--warn" role="status">' . esc_html( $n ) . '</p>';
		}
		if ( '' !== $message ) {
			$html .= '<p class="fw-shop-note ' . ( $error ? 'fw-shop-note--error' : 'fw-shop-note--ok' ) . '" role="' . ( $error ? 'alert' : 'status' ) . '">' . esc_html( $message ) . '</p>';
		}
		if ( ! $c['lines'] ) {
			return $html . '<p class="fw-shop-empty">' . esc_html__( 'Your cart is empty.', 'fw' ) . '</p><p><a class="btn btn-primary" href="' . esc_url( (string) get_post_type_archive_link( FW_Shop_Products::POST_TYPE ) ) . '">' . esc_html__( 'Go to the shop', 'fw' ) . '</a></p>';
		}
		$t     = FW_Shop_Cart::totals( $c );
		$html .= '<table class="fw-shop-lines"><thead><tr><th scope="col" colspan="2">' . esc_html__( 'Product', 'fw' ) . '</th><th scope="col">' . esc_html__( 'Price', 'fw' ) . '</th><th scope="col">' . esc_html__( 'Quantity', 'fw' ) . '</th><th scope="col" class="fw-shop-n">' . esc_html__( 'Total', 'fw' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Remove', 'fw' ) . '</span></th></tr></thead><tbody>';
		foreach ( $c['lines'] as $l ) {
			$qid   = 'fw-shop-line-' . str_replace( '~', '-', $l['key'] );
			$html .= '<tr>';
			$html .= '<td class="fw-shop-lines__img">' . ( '' !== $l['image'] ? '<img src="' . esc_url( $l['image'] ) . '" alt="" loading="lazy">' : '' ) . '</td>';
			$html .= '<td class="fw-shop-lines__name"><a href="' . esc_url( $l['url'] ) . '">' . esc_html( $l['name'] ) . '</a>' . ( '' !== $l['variant'] ? '<br><span class="fw-shop-muted">' . esc_html( $l['variant'] ) . '</span>' : '' ) . FW_Shop_Addons::html( $l['addons'] ) . '</td>';
			$html .= '<td data-label="' . esc_attr__( 'Price', 'fw' ) . '">' . self::money( $l['price'] ) . '</td>';
			$html .= '<td data-label="' . esc_attr__( 'Quantity', 'fw' ) . '"><label class="screen-reader-text" for="' . esc_attr( $qid ) . '">' . esc_html( sprintf( __( 'Quantity of %s', 'fw' ), $l['name'] ) ) . '</label><input type="number" id="' . esc_attr( $qid ) . '" class="fw-shop-lines__qty" value="' . (int) $l['qty'] . '" min="0"' . ( null !== $l['max'] ? ' max="' . (int) $l['max'] . '"' : '' ) . ' step="1" inputmode="numeric" data-fw-shop-qty="' . esc_attr( $l['key'] ) . '"></td>';
			$html .= '<td class="fw-shop-n" data-label="' . esc_attr__( 'Total', 'fw' ) . '">' . self::money( $l['total'] ) . '</td>';
			$html .= '<td><button type="button" class="fw-shop-remove" data-fw-shop-remove="' . esc_attr( $l['key'] ) . '" aria-label="' . esc_attr( sprintf( __( 'Remove %s', 'fw' ), $l['name'] ) ) . '">&times;</button></td>';
			$html .= '</tr>';
		}
		$html .= '</tbody></table>';

		$html .= '<div class="fw-shop-cart__foot">';
		$html .= self::coupon_form( $c, $t );
		$html .= '<div class="fw-shop-sums">' . self::sums( $t, false );
		$html .= '<p class="fw-shop-muted">' . esc_html( $c['needs_shipping'] ? __( 'Delivery and tax are worked out at checkout.', 'fw' ) : __( 'Tax is worked out at checkout.', 'fw' ) ) . '</p>';
		$html .= '<p><a class="btn btn-primary fw-shop-cart__go" href="' . esc_url( FW_Shop_Cart::checkout_url() ) . '">' . esc_html__( 'Checkout', 'fw' ) . '</a></p></div>';
		$html .= '</div>';
		return $html;
	}

	/** The discount code box (only when the shop has the shared coupon list). */
	private static function coupon_form( array $c, array $t ) {
		if ( ! class_exists( 'FW_Payments_Coupons' ) ) {
			return '<div></div>';
		}
		$html = '<form class="fw-shop-coupon" method="post" data-fw-shop-coupon>';
		if ( '' !== $t['coupon'] ) {
			$html .= '<p>' . esc_html( sprintf( __( 'Code %1$s: %2$s', 'fw' ), $t['coupon'], $t['coupon_label'] ) ) . ' <button type="submit" class="fw-shop-linkish" name="code" value="">' . esc_html__( 'Remove', 'fw' ) . '</button><input type="hidden" name="code" value=""></p>';
		} else {
			if ( '' !== $t['coupon_error'] ) {
				$html .= '<p class="fw-shop-note fw-shop-note--error" role="alert">' . esc_html( $t['coupon_error'] ) . '</p>';
			}
			$html .= '<label for="fw-shop-code">' . esc_html__( 'Discount code', 'fw' ) . '</label><span class="fw-shop-coupon__row"><input type="text" id="fw-shop-code" name="code" autocomplete="off" autocapitalize="characters"> <button type="submit" class="btn btn-secondary">' . esc_html__( 'Apply', 'fw' ) . '</button></span>';
		}
		return $html . '</form>';
	}

	/**
	 * The sums of an order, as rows.
	 *
	 * @param array $t     FW_Shop_Cart::totals()
	 * @param bool  $final With delivery and tax (the checkout); false = the cart's subtotal and discount only.
	 *
	 * @return string
	 */
	public static function sums( array $t, $final = true ) {
		$row  = function ( $label, $value, $class = '' ) {
			return '<tr' . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '><th scope="row">' . esc_html( $label ) . '</th><td>' . $value . '</td></tr>';
		};
		$html = '<table class="fw-shop-sums__table"><tbody>';
		$html .= $row( __( 'Subtotal', 'fw' ), self::money( $t['subtotal'] ), ! $final && $t['discount'] <= 0 ? 'fw-shop-sums__total' : '' );
		if ( $t['discount'] > 0 ) {
			$html .= $row( sprintf( __( 'Discount (%s)', 'fw' ), $t['coupon'] ), '&minus;' . self::money( $t['discount'] ) );
		}
		if ( $final ) {
			if ( '' !== $t['shipping_label'] ) {
				$html .= $row( $t['shipping_label'], $t['shipping'] > 0 ? self::money( $t['shipping'] ) : esc_html__( 'Free', 'fw' ) );
			}
			if ( $t['tax'] > 0 ) {
				$html .= $row( $t['tax_included'] ? sprintf( __( 'Includes %s', 'fw' ), $t['tax_label'] ) : $t['tax_label'], self::money( $t['tax'] ) );
			}
			$html .= $row( __( 'Total', 'fw' ), self::money( $t['total'] ), 'fw-shop-sums__total' );
		} elseif ( $t['discount'] > 0 ) {
			$html .= $row( __( 'Subtotal after discount', 'fw' ), self::money( max( 0, $t['subtotal'] - $t['discount'] ) ), 'fw-shop-sums__total' );
		}
		return $html . '</tbody></table>';
	}

	/* ------------------------------------------------------------------ The checkout */

	/**
	 * The checkout page. With ?fw_order=NUMBER&key=KEY in the address it is that order's page.
	 *
	 * @return string
	 */
	public static function checkout() {
		FW_Shop_Render::assets();
		// phpcs:disable WordPress.Security.NonceVerification
		if ( ! empty( $_GET['fw_order'] ) ) {
			$order = FW_Shop_Orders::find_by_key( sanitize_text_field( wp_unslash( $_GET['fw_order'] ) ), isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '' );
			return $order ? self::order_page( $order ) : '<p class="fw-shop-note fw-shop-note--error">' . esc_html__( 'That order link is not valid.', 'fw' ) . '</p>';
		}
		$cancelled = ! empty( $_GET['fw_order_cancel'] );
		// phpcs:enable
		if ( ! FW_Shop_Settings::selling() ) {
			return '';
		}
		$c = FW_Shop_Cart::contents();
		if ( ! $c['lines'] ) {
			return '<div class="fw-shop-cart">' . self::cart_inner() . '</div>';
		}
		if ( 'no' === FW_Shop_Settings::get( 'guest_checkout' ) && ! is_user_logged_in() ) {
			return '<p class="fw-shop-note">' . esc_html__( 'Please log in to place your order.', 'fw' ) . ' <a href="' . esc_url( wp_login_url( FW_Shop_Cart::checkout_url() ) ) . '">' . esc_html__( 'Log in', 'fw' ) . '</a></p>';
		}
		$user      = wp_get_current_user();
		$countries = $c['needs_shipping'] ? FW_Shop_Shipping::countries() : FW_Shop_Shipping::all_countries();
		$country   = 1 === count( $countries ) ? (string) key( $countries ) : ( class_exists( 'FW_Payments_Tax' ) && isset( $countries[ FW_Payments_Tax::settings()['country'] ] ) ? FW_Payments_Tax::settings()['country'] : '' );
		$field     = function ( $label, $name, $type = 'text', $value = '', $required = false, $auto = '' ) {
			$id = 'fw-shop-co-' . str_replace( array( '[', ']' ), array( '-', '' ), $name );
			return '<p class="fw-shop-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . ( $required ? ' <span aria-hidden="true">*</span>' : '' ) . '</label><input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( $required ? ' required' : '' ) . ( '' !== $auto ? ' autocomplete="' . esc_attr( $auto ) . '"' : '' ) . '></p>';
		};

		$html = '<form class="fw-shop-checkout" method="post" novalidate data-fw-shop-checkout>';
		if ( $cancelled ) {
			$html .= '<p class="fw-shop-note fw-shop-note--warn" role="status">' . esc_html__( 'The payment was not completed and nothing was charged. Your cart is as you left it.', 'fw' ) . '</p>';
		}
		$html .= '<div class="fw-shop-checkout__form">';

		$html .= '<fieldset><legend>' . esc_html__( 'Your details', 'fw' ) . '</legend>';
		$html .= $field( __( 'Email', 'fw' ), 'email', 'email', $user->ID ? $user->user_email : '', true, 'email' );
		$html .= $field( __( 'Full name', 'fw' ), 'name', 'text', $user->ID ? $user->display_name : '', true, 'name' );
		$html .= $field( __( 'Phone (optional)', 'fw' ), 'phone', 'tel', '', false, 'tel' );
		$html .= '</fieldset>';

		$html .= '<fieldset><legend>' . esc_html( $c['needs_shipping'] ? __( 'Delivery address', 'fw' ) : __( 'Where you are', 'fw' ) ) . '</legend>';
		$html .= '<p class="fw-shop-field"><label for="fw-shop-co-country">' . esc_html__( 'Country', 'fw' ) . ' <span aria-hidden="true">*</span></label><select id="fw-shop-co-country" name="address[country]" required autocomplete="country" data-fw-shop-requote>';
		$html .= '<option value="">' . esc_html__( 'Choose…', 'fw' ) . '</option>';
		foreach ( $countries as $code => $name ) {
			$html .= '<option value="' . esc_attr( $code ) . '"' . selected( $country, $code, false ) . '>' . esc_html( $name ) . '</option>';
		}
		$html .= '</select></p>';
		if ( $c['needs_shipping'] ) {
			$html .= $field( __( 'Address', 'fw' ), 'address[line1]', 'text', '', true, 'address-line1' );
			$html .= $field( __( 'Apartment, building (optional)', 'fw' ), 'address[line2]', 'text', '', false, 'address-line2' );
			$html .= '<div class="fw-shop-field-row">' . $field( __( 'Town or city', 'fw' ), 'address[city]', 'text', '', true, 'address-level2' );
			$html .= '<p class="fw-shop-field"><label for="fw-shop-co-address-postcode">' . esc_html__( 'Postcode', 'fw' ) . '</label><input type="text" id="fw-shop-co-address-postcode" name="address[postcode]" autocomplete="postal-code" data-fw-shop-requote></p></div>';
			$html .= $field( __( 'State or province (optional)', 'fw' ), 'address[state]', 'text', '', false, 'address-level1' );
		}
		$html .= '</fieldset>';

		$html .= '<div data-fw-shop-choices>' . self::choices( $c, array( 'address' => array( 'country' => $country ) ) ) . '</div>';

		$html .= '<fieldset><legend>' . esc_html__( 'Anything else?', 'fw' ) . '</legend>';
		$html .= '<p class="fw-shop-field"><label for="fw-shop-co-note">' . esc_html__( 'A note for us (optional)', 'fw' ) . '</label><textarea id="fw-shop-co-note" name="note" rows="3"></textarea></p>';
		if ( ! $user->ID ) {
			$html .= '<p class="fw-shop-check"><label><input type="checkbox" name="create_account" value="1"> ' . esc_html__( 'Make me an account, so I can see my orders later', 'fw' ) . '</label></p>';
		}
		$terms = (string) FW_Shop_Settings::get( 'terms_url' );
		if ( '' !== $terms ) {
			$html .= '<p class="fw-shop-check"><label><input type="checkbox" name="terms" value="1" required> ' . wp_kses( sprintf( __( 'I agree to the <a href="%s" target="_blank" rel="noopener">terms</a>', 'fw' ), esc_url( $terms ) ), array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ) ) ) . ' <span aria-hidden="true">*</span></label></p>';
		}
		$html .= '</fieldset>';
		$html .= '</div>';

		$html .= '<aside class="fw-shop-checkout__side" aria-label="' . esc_attr__( 'Your order', 'fw' ) . '"><div data-fw-shop-summary>' . self::summary( $c, array( 'address' => array( 'country' => $country ) ) ) . '</div>';
		$html .= '<p class="fw-shop-checkout__result" role="alert" aria-live="assertive" tabindex="-1"></p>';
		$html .= '<p><button type="submit" class="btn btn-primary fw-shop-checkout__pay" data-label="' . esc_attr__( 'Place order', 'fw' ) . '">' . esc_html__( 'Place order', 'fw' ) . '</button></p>';
		$html .= '<p class="fw-shop-muted"><a href="' . esc_url( FW_Shop_Cart::url() ) . '">' . esc_html__( 'Change what is in the cart', 'fw' ) . '</a></p></aside>';
		return $html . '</form>';
	}

	/**
	 * The delivery and payment choices for an address (redrawn when the address changes).
	 *
	 * @param array $c   The cart.
	 * @param array $ctx address, shipping_method, payment (what is ticked now), email
	 *
	 * @return string
	 */
	public static function choices( array $c, array $ctx ) {
		$t       = FW_Shop_Cart::totals( $c, $ctx );
		$country = (string) ( $ctx['address']['country'] ?? '' );
		$html    = '';
		if ( $c['needs_shipping'] ) {
			$html .= '<fieldset><legend>' . esc_html__( 'Delivery', 'fw' ) . '</legend>';
			if ( '' === $country ) {
				$html .= '<p class="fw-shop-muted">' . esc_html__( 'Choose your country to see the delivery choices.', 'fw' ) . '</p>';
			} elseif ( '' !== $t['shipping_error'] ) {
				$html .= '<p class="fw-shop-note fw-shop-note--error" role="alert">' . esc_html( $t['shipping_error'] ) . '</p>';
			} else {
				foreach ( $t['methods'] as $m ) {
					$id    = 'fw-shop-ship-' . sanitize_html_class( $m['id'] );
					$html .= '<p class="fw-shop-radio"><input type="radio" id="' . esc_attr( $id ) . '" name="shipping_method" value="' . esc_attr( $m['id'] ) . '"' . checked( $t['shipping_method'], $m['id'], false ) . ' data-fw-shop-requote><label for="' . esc_attr( $id ) . '"><span>' . esc_html( $m['label'] ) . '</span><span>' . ( $m['cost'] > 0 ? self::money( $m['cost'] ) : esc_html__( 'Free', 'fw' ) ) . '</span></label></p>';
				}
			}
			$html .= '</fieldset>';
		}
		if ( $t['total'] > 0 ) {
			$methods = FW_Shop_Checkout::payment_methods( $t['total'], $country );
			$picked  = isset( $methods[ (string) ( $ctx['payment'] ?? '' ) ] ) ? (string) $ctx['payment'] : (string) key( $methods );
			$html   .= '<fieldset><legend>' . esc_html__( 'Payment', 'fw' ) . '</legend>';
			if ( ! $methods ) {
				$html .= '<p class="fw-shop-note fw-shop-note--error" role="alert">' . esc_html__( 'Sorry, payments cannot be taken right now. Please try again later.', 'fw' ) . '</p>';
			}
			foreach ( $methods as $key => $m ) {
				$id    = 'fw-shop-pay-' . sanitize_html_class( str_replace( ':', '-', $key ) );
				$html .= '<p class="fw-shop-radio"><input type="radio" id="' . esc_attr( $id ) . '" name="payment" value="' . esc_attr( $key ) . '"' . checked( $picked, $key, false ) . '><label for="' . esc_attr( $id ) . '"><span>' . esc_html( $m['label'] ) . ( '' !== $m['description'] ? '<br><small class="fw-shop-muted">' . esc_html( $m['description'] ) . '</small>' : '' ) . '</span></label></p>';
			}
			$html .= '</fieldset>';
		}
		return $html;
	}

	/**
	 * The order summary beside the checkout form.
	 *
	 * @return string
	 */
	public static function summary( array $c, array $ctx ) {
		$t    = FW_Shop_Cart::totals( $c, $ctx );
		$html = '<h2 class="fw-shop-checkout__title">' . esc_html__( 'Your order', 'fw' ) . '</h2><ul class="fw-shop-summary-lines">';
		foreach ( $c['lines'] as $l ) {
			$html .= '<li><span>' . esc_html( $l['name'] ) . ( '' !== $l['variant'] ? ' <span class="fw-shop-muted">(' . esc_html( $l['variant'] ) . ')</span>' : '' ) . ' &times; ' . (int) $l['qty'] . FW_Shop_Addons::html( $l['addons'] ) . '</span><span>' . self::money( $l['total'] ) . '</span></li>';
		}
		$html .= '</ul>';
		if ( '' !== $t['coupon_error'] ) {
			$html .= '<p class="fw-shop-note fw-shop-note--error" role="alert">' . esc_html( $t['coupon_error'] ) . '</p>';
		}
		return $html . self::sums( $t, true );
	}

	/* ------------------------------------------------------------------ After ordering */

	/**
	 * A buyer's page for one order: what happens next, what was bought, downloads.
	 *
	 * @param array $order
	 *
	 * @return string
	 */
	public static function order_page( array $order ) {
		$labels = FW_Shop_Orders::statuses();
		$say    = array(
			'pending'   => array( 'warn', __( 'We are waiting to hear from the payment provider. This page will show your order as paid once it is confirmed; you will also get an email.', 'fw' ) ),
			'on_hold'   => array( 'warn', __( 'Thank you. Your order is waiting for your payment.', 'fw' ) ),
			'paid'      => array( 'ok', __( 'Thank you. Your order is paid and we are getting it ready.', 'fw' ) ),
			'packed'    => array( 'ok', __( 'Your order is packed and will be on its way soon.', 'fw' ) ),
			'shipped'   => array( 'ok', __( 'Your order is on its way.', 'fw' ) ),
			'completed' => array( 'ok', __( 'Thank you. Your order is complete.', 'fw' ) ),
			'cancelled' => array( 'error', __( 'This order was cancelled. Nothing was charged for it.', 'fw' ) ),
			'refunded'  => array( 'warn', __( 'This order was refunded.', 'fw' ) ),
		);
		$s    = $say[ $order['status'] ] ?? array( 'ok', '' );
		$html = '<div class="fw-shop-order">';
		$html .= '<h2 class="fw-shop-order__title">' . esc_html( sprintf( __( 'Order %s', 'fw' ), $order['number'] ) ) . '</h2>';
		$html .= '<p class="fw-shop-note fw-shop-note--' . esc_attr( $s[0] ) . '" role="status">' . esc_html( $s[1] ) . '</p>';
		if ( 'on_hold' === $order['status'] && $order['charge_id'] && class_exists( 'FW_Payments' ) ) {
			$charge = FW_Payments::get( $order['charge_id'] );
			$how    = $charge ? FW_Payments::instructions( $charge ) : '';
			if ( '' !== trim( $how ) ) {
				$html .= '<div class="fw-shop-order__how"><h3>' . esc_html__( 'How to pay', 'fw' ) . '</h3><p>' . nl2br( esc_html( $how ) ) . '</p></div>';
			}
		}
		if ( 'shipped' === $order['status'] && '' !== $order['tracking'] ) {
			$html .= '<p>' . esc_html( sprintf( __( 'Tracking: %s', 'fw' ), $order['tracking'] ) ) . '</p>';
		}
		$html .= self::order_table( $order );

		$links = array();
		if ( in_array( $order['status'], FW_Shop_Orders::paid_statuses(), true ) ) {
			foreach ( $order['items'] as $i ) {
				foreach ( '' !== $i['download_token'] ? FW_Shop_Files::links( $i['download_token'] ) : array() as $l ) {
					$links[] = '<li><a href="' . esc_url( $l['url'] ) . '">' . esc_html( $l['name'] ) . '</a></li>';
				}
			}
		}
		if ( $links ) {
			$html .= '<div class="fw-shop-order__files"><h3>' . esc_html__( 'Your downloads', 'fw' ) . '</h3><ul>' . implode( '', $links ) . '</ul></div>';
		}
		if ( $order['charge_id'] && class_exists( 'FW_Payments_Invoices' ) ) {
			$inv = FW_Payments_Invoices::link( $order['charge_id'] );
			if ( '' !== $inv ) {
				$html .= '<p><a href="' . esc_url( $inv ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the invoice', 'fw' ) . '</a></p>';
			}
		}
		$html .= '<div class="fw-shop-order__who"><div><h3>' . esc_html__( 'Your details', 'fw' ) . '</h3><p>' . esc_html( $order['name'] ) . '<br>' . esc_html( $order['email'] ) . ( '' !== $order['phone'] ? '<br>' . esc_html( $order['phone'] ) : '' ) . '</p></div>';
		if ( $order['needs_ship'] ) {
			$html .= '<div><h3>' . esc_html__( 'Delivery', 'fw' ) . '</h3><p>' . nl2br( esc_html( FW_Shop_Orders::address_text( $order['address'] ) ) ) . ( '' !== $order['shipping_label'] ? '<br><span class="fw-shop-muted">' . esc_html( $order['shipping_label'] ) . '</span>' : '' ) . '</p></div>';
		}
		$html .= '</div>';
		$html .= '<p class="fw-shop-muted">' . esc_html( sprintf( __( 'Status: %1$s. Ordered on %2$s.', 'fw' ), $labels[ $order['status'] ] ?? $order['status'], mysql2date( get_option( 'date_format' ), $order['created_at'] ) ) ) . '</p>';
		return $html . '</div>';
	}

	/**
	 * What was bought and its sums, as a table (the order page and the emails).
	 *
	 * @return string
	 */
	public static function order_table( array $order ) {
		$m    = function ( $n ) use ( $order ) {
			return esc_html( FW_Shop_Settings::money( $n, $order['currency'] ) );
		};
		$html = '<table class="fw-shop-lines fw-shop-lines--order"><thead><tr><th scope="col">' . esc_html__( 'Product', 'fw' ) . '</th><th scope="col">' . esc_html__( 'Quantity', 'fw' ) . '</th><th scope="col" class="fw-shop-n">' . esc_html__( 'Total', 'fw' ) . '</th></tr></thead><tbody>';
		foreach ( $order['items'] as $i ) {
			$html .= '<tr><td>' . esc_html( $i['name'] ) . ( '' !== $i['variant'] ? ' <span class="fw-shop-muted">(' . esc_html( $i['variant'] ) . ')</span>' : '' ) . FW_Shop_Addons::html( $i['addons'], $order['currency'] ) . '</td><td>' . (int) $i['qty'] . '</td><td class="fw-shop-n">' . $m( $i['total'] ) . '</td></tr>';
		}
		$html .= '</tbody><tfoot>';
		$foot  = function ( $label, $value, $strong = false ) {
			return '<tr' . ( $strong ? ' class="fw-shop-sums__total"' : '' ) . '><th scope="row" colspan="2">' . esc_html( $label ) . '</th><td class="fw-shop-n">' . $value . '</td></tr>';
		};
		$html .= $foot( __( 'Subtotal', 'fw' ), $m( $order['subtotal'] ) );
		if ( $order['discount'] > 0 ) {
			$html .= $foot( sprintf( __( 'Discount (%s)', 'fw' ), $order['coupon'] ), '&minus;' . $m( $order['discount'] ) );
		}
		if ( '' !== $order['shipping_label'] ) {
			$html .= $foot( $order['shipping_label'], $order['shipping'] > 0 ? $m( $order['shipping'] ) : esc_html__( 'Free', 'fw' ) );
		}
		if ( $order['tax'] > 0 ) {
			$label = (string) ( $order['meta']['tax_label'] ?? __( 'Tax', 'fw' ) );
			$html .= $foot( ! empty( $order['meta']['tax_included'] ) ? sprintf( __( 'Includes %s', 'fw' ), $label ) : $label, $m( $order['tax'] ) );
		}
		$html .= $foot( __( 'Total', 'fw' ), $m( $order['total'] ), true );
		if ( $order['refunded'] > 0 ) {
			$html .= $foot( __( 'Refunded', 'fw' ), '&minus;' . $m( $order['refunded'] ) );
		}
		return $html . '</tfoot></table>';
	}
}
