<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Add-ons: groups of extras chosen on one product and sold as ONE cart line ("Bowl + chicken +
 * guacamole", "Box of 6: 2 × Classic, 3 × Cocoa, 1 × Matcha").
 *
 * Stored in the product's meta `_fw_shop` → `addons`:
 *
 *   [ { key, name, min, max (0 = no limit), free (picks included in the price), repeat 0|1 (a choice
 *       may be picked more than once), choices: [ { key, label, price, image_id, heap_id (an optional cut-out), variant_id (its
 *       stock is drawn from that variant, e.g. the single bun), off 0|1 ("out today") } ] } ]
 *
 * What a customer picked ("picks") is { group key: { choice key: how many } }. The browser sends
 * picks, never prices: price() works the line out on the server from the product as it is now.
 *
 *     $r = FW_Shop_Addons::price( $product, $picks, $qty );
 *     // { picks, lines: [ { group, label, qty, price, variant_id } ], extra, text } or WP_Error
 *
 * Free picks: the first `free` picks of a group cost nothing; when the picks have different prices
 * the dearest ones are the free ones, so the customer always gets the better deal.
 */
class FW_Shop_Addons {

	const MAX_GROUPS  = 12;
	const MAX_CHOICES = 40;

	/* ------------------------------------------------------------------ Saving */

	/**
	 * Clean groups typed in the editor, an import or code.
	 *
	 * @param mixed $groups
	 *
	 * @return array
	 */
	public static function clean( $groups ) {
		if ( is_string( $groups ) ) {
			$groups = json_decode( $groups, true );
		}
		$out   = array();
		$taken = array();
		foreach ( array_slice( is_array( $groups ) ? array_values( array_filter( $groups, 'is_array' ) ) : array(), 0, self::MAX_GROUPS ) as $g ) {
			$name = trim( wp_strip_all_tags( (string) ( $g['name'] ?? '' ) ) );
			if ( '' === $name ) {
				continue;
			}
			$choices = array();
			$ckeys   = array();
			foreach ( array_slice( array_values( array_filter( (array) ( $g['choices'] ?? array() ), 'is_array' ) ), 0, self::MAX_CHOICES ) as $c ) {
				$label = trim( wp_strip_all_tags( (string) ( $c['label'] ?? '' ) ) );
				if ( '' === $label ) {
					continue;
				}
				$price     = FW_Shop_Settings::parse( $c['price'] ?? '' );
				$key       = self::key_or_new( $c['key'] ?? '', $ckeys );
				$ckeys[]   = $key;
				$choices[] = array(
					'key'        => $key,
					'label'      => substr( $label, 0, 80 ),
					'price'      => null !== $price && $price > 0 ? FW_Shop_Settings::round( $price ) : 0.0,
					'image_id'   => max( 0, (int) ( $c['image_id'] ?? 0 ) ),
					// Optional: a see-through cut-out of the choice, for elements that draw it on a picture
					// of the product (the Product Builder). They use the photo when there is none.
					'heap_id'    => max( 0, (int) ( $c['heap_id'] ?? 0 ) ),
					'variant_id' => max( 0, (int) ( $c['variant_id'] ?? 0 ) ),
					'off'        => empty( $c['off'] ) ? 0 : 1,
				);
			}
			if ( ! $choices ) {
				continue;
			}
			$min     = max( 0, (int) ( $g['min'] ?? 0 ) );
			$max     = max( 0, (int) ( $g['max'] ?? 0 ) );
			$max     = $max && $max < $min ? $min : $max;
			$key     = self::key_or_new( $g['key'] ?? '', $taken );
			$taken[] = $key;
			$out[]   = array(
				'key'     => $key,
				'name'    => substr( $name, 0, 60 ),
				'min'     => min( 999, $min ),
				'max'     => min( 999, $max ),
				'free'    => min( 999, max( 0, (int) ( $g['free'] ?? 0 ) ) ),
				'repeat'  => empty( $g['repeat'] ) ? 0 : 1,
				'choices' => $choices,
			);
		}
		return $out;
	}

	private static function key_or_new( $key, array $taken ) {
		$key = strtolower( (string) $key );
		if ( preg_match( '/^[a-z0-9]{3,12}$/', $key ) && ! in_array( $key, $taken, true ) ) {
			return $key;
		}
		do {
			$key = strtolower( wp_generate_password( 6, false ) );
		} while ( in_array( $key, $taken, true ) );
		return $key;
	}

	/* ------------------------------------------------------------------ Reading */

	/**
	 * Picks as the browser or the REST API sent them, in the shape price() reads.
	 * Accepts { group: { choice: n } }, { group: [ choice, … ] } or [ "group:choice", … ].
	 *
	 * @param mixed $in
	 *
	 * @return array
	 */
	public static function picks( $in ) {
		if ( is_string( $in ) ) {
			$in = json_decode( $in, true );
		}
		$out = array();
		$add = function ( $g, $c, $n ) use ( &$out ) {
			$g = strtolower( (string) $g );
			$c = strtolower( (string) $c );
			$n = (int) $n;
			if ( preg_match( '/^[a-z0-9]{3,12}$/', $g ) && preg_match( '/^[a-z0-9]{3,12}$/', $c ) && $n > 0 ) {
				$out[ $g ][ $c ] = min( 999, (int) ( $out[ $g ][ $c ] ?? 0 ) + $n );
			}
		};
		foreach ( is_array( $in ) ? $in : array() as $g => $v ) {
			if ( is_int( $g ) && is_string( $v ) && false !== strpos( $v, ':' ) ) {
				list( $gk, $ck ) = explode( ':', $v, 2 );
				$add( $gk, $ck, 1 );
			} elseif ( is_array( $v ) ) {
				foreach ( $v as $c => $n ) {
					is_int( $c ) ? $add( $g, $n, 1 ) : $add( $g, $c, is_bool( $n ) ? (int) $n : $n );
				}
			}
		}
		foreach ( $out as $g => $cs ) {
			ksort( $out[ $g ] );
		}
		ksort( $out );
		return $out;
	}

	/** @return string A short fingerprint of the picks: the same picks make the same cart line. */
	public static function fingerprint( array $picks ) {
		return $picks ? substr( md5( (string) wp_json_encode( $picks ) ), 0, 10 ) : '';
	}

	/**
	 * How many of a stock variant can still be used by a choice.
	 *
	 * @return int|null null = no limit
	 */
	private static function left( $variant_id ) {
		$v = $variant_id ? FW_Shop_Variants::get( $variant_id ) : null;
		if ( ! $v ) {
			return null;
		}
		$meta = FW_Shop_Products::meta( $v['product_id'] );
		if ( ! $v['enabled'] ) {
			return 0;
		}
		$left = FW_Shop_Stock::available( $v, $meta );
		return null === $left || 'no' !== $meta['backorders'] ? null : (int) $left;
	}

	/**
	 * The groups as the product page shows them: with each choice's picture and what is left.
	 *
	 * @param array $product FW_Shop_Products::get()
	 *
	 * @return array
	 */
	public static function for_page( array $product ) {
		$out = array();
		foreach ( (array) ( $product['addons'] ?? array() ) as $g ) {
			$choices = array();
			foreach ( $g['choices'] as $c ) {
				$left = $c['off'] ? 0 : self::left( $c['variant_id'] );
				// A picture that is far from square (a tall flower stem) would lose its top and bottom to the
				// square thumbnail crop: it gets the uncropped medium size and is shown whole.
				$meta  = $c['image_id'] ? wp_get_attachment_metadata( $c['image_id'] ) : null;
				$ratio = ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ? $meta['width'] / $meta['height'] : 1;
				$whole = $ratio < 0.8 || $ratio > 1.25;
				$img   = $c['image_id'] ? wp_get_attachment_image_src( $c['image_id'], $whole ? 'medium' : 'thumbnail' ) : null;
				$choices[] = $c + array(
					'left'  => $left,
					'out'   => $c['off'] || ( null !== $left && $left <= 0 ),
					'image' => $img ? $img[0] : '',
					'whole' => $whole ? 1 : 0,
				);
			}
			$out[] = array_merge( $g, array( 'choices' => $choices ) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ The product page */

	/**
	 * What a group asks for, in words: "Choose 6", "Choose 1 to 3", "Up to 2, optional" (and the free picks).
	 *
	 * @param array $g A group.
	 *
	 * @return string
	 */
	public static function rule( array $g ) {
		if ( $g['min'] && $g['min'] === $g['max'] ) {
			/* translators: %d: how many to choose */
			$rule = sprintf( _n( 'Choose %d', 'Choose %d', $g['min'], 'fw' ), $g['min'] );
		} elseif ( $g['min'] && $g['max'] ) {
			/* translators: 1: fewest, 2: most */
			$rule = sprintf( __( 'Choose %1$d to %2$d', 'fw' ), $g['min'], $g['max'] );
		} elseif ( $g['min'] ) {
			$rule = sprintf( _n( 'Choose at least %d', 'Choose at least %d', $g['min'], 'fw' ), $g['min'] );
		} elseif ( $g['max'] > 1 ) {
			$rule = sprintf( __( 'Up to %d, optional', 'fw' ), $g['max'] );
		} else {
			$rule = __( 'Optional', 'fw' );
		}
		if ( $g['free'] ) {
			/* translators: %d: how many picks cost nothing */
			$rule .= ' · ' . sprintf( _n( 'the first is included', 'the first %d are included', $g['free'], 'fw' ), $g['free'] );
		}
		return $rule;
	}

	/**
	 * The picker on the product page, inside the "Add to cart" form. One radio list when a group takes
	 * exactly one choice, tick boxes when it takes several, and counters when a choice may be picked more
	 * than once (a box of buns). shop.js keeps the counts, the total and the button.
	 *
	 * @param array $product FW_Shop_Products::get()
	 *
	 * @return string
	 */
	public static function picker( array $product ) {
		$groups = self::for_page( $product );
		if ( ! $groups ) {
			return '';
		}
		$pid  = (int) $product['id'];
		$html = '<div class="fw-shop-addons" data-fw-shop-addons'
			. ' data-of="' . esc_attr__( '%1$d of %2$d chosen', 'fw' ) . '"'
			. ' data-some="' . esc_attr__( '%d chosen', 'fw' ) . '"'
			. ' data-total="' . esc_attr__( 'Total: %s', 'fw' ) . '"'
			. ' data-need="' . esc_attr__( 'Please finish your choices first.', 'fw' ) . '">';
		foreach ( $groups as $gi => $g ) {
			$type = $g['repeat'] ? 'count' : ( 1 === $g['max'] ? 'radio' : 'checkbox' );
			$name = 'fw-shop-addon-' . $pid . '-' . $g['key'];
			$rule = self::rule( $g );
			$html .= '<fieldset class="fw-shop-addon-group fw-shop-addon-group--' . $type . '" data-group="' . esc_attr( $g['key'] ) . '" data-type="' . $type . '" data-min="' . (int) $g['min'] . '" data-max="' . (int) $g['max'] . '">';
			$html .= '<legend><span class="fw-shop-addon-group__name">' . esc_html( $g['name'] ) . '</span> <span class="fw-shop-addon-group__rule">' . esc_html( $rule ) . '</span></legend>';
			$html .= '<p class="fw-shop-addon-group__count" aria-live="polite" data-count></p>';
			$html .= '<div class="fw-shop-addon-group__choices">';
			if ( 'radio' === $type && ! $g['min'] ) {
				$html .= '<label class="fw-shop-addon fw-shop-addon--none"><input type="radio" name="' . esc_attr( $name ) . '" value="" checked> <span class="fw-shop-addon__label">' . esc_html__( 'None', 'fw' ) . '</span></label>';
			}
			foreach ( $g['choices'] as $ci => $c ) {
				$id    = $name . '-' . $c['key'];
				$price = $c['price'] > 0 ? '<span class="fw-shop-addon__price">+' . FW_Shop_Settings::money( $c['price'] ) . '</span>' : '';
				$state = $c['out'] ? '<span class="fw-shop-addon__out">' . esc_html( $c['off'] ? __( 'Not today', 'fw' ) : __( 'Sold out', 'fw' ) ) . '</span>' : '';
				$img   = '' !== $c['image'] ? '<img class="fw-shop-addon__img' . ( empty( $c['whole'] ) ? '' : ' fw-shop-addon__img--whole' ) . '" src="' . esc_url( $c['image'] ) . '" alt="" width="150" height="150" loading="lazy">' : '';
				$cls   = 'fw-shop-addon' . ( '' !== $img ? ' has-img' : '' ) . ( $c['out'] ? ' is-out' : '' );
				$attrs = ' data-choice="' . esc_attr( $c['key'] ) . '" data-price="' . esc_attr( (string) $c['price'] ) . '"' . ( null !== $c['left'] ? ' data-left="' . (int) $c['left'] . '"' : '' ) . ( $c['out'] ? ' disabled' : '' );
				if ( 'count' === $type ) {
					$html .= '<div class="' . $cls . ' fw-shop-addon--count">' . $img . '<span class="fw-shop-addon__text"><label class="fw-shop-addon__label" for="' . esc_attr( $id ) . '">' . esc_html( $c['label'] ) . '</label>' . $price . $state . '</span>';
					$html .= '<span class="fw-shop-addon__stepper"><button type="button" data-step="-1" aria-label="' . esc_attr( sprintf( __( 'One fewer %s', 'fw' ), $c['label'] ) ) . '"' . ( $c['out'] ? ' disabled' : '' ) . '>&minus;</button>';
					$html .= '<input type="number" id="' . esc_attr( $id ) . '" value="0" min="0" step="1" inputmode="numeric"' . $attrs . '>';
					$html .= '<button type="button" data-step="1" aria-label="' . esc_attr( sprintf( __( 'One more %s', 'fw' ), $c['label'] ) ) . '"' . ( $c['out'] ? ' disabled' : '' ) . '>+</button></span></div>';
				} else {
					$html .= '<label class="' . $cls . '" for="' . esc_attr( $id ) . '"><input type="' . $type . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $c['key'] ) . '"' . $attrs . '>' . $img . '<span class="fw-shop-addon__text"><span class="fw-shop-addon__label">' . esc_html( $c['label'] ) . '</span>' . $price . $state . '</span></label>';
				}
			}
			$html .= '</div></fieldset>';
		}
		$html .= '<p class="fw-shop-addons__total" data-fw-shop-addons-total aria-live="polite"></p>';
		return $html . '</div>';
	}

	/**
	 * Work out a line: check the picks against the groups and price them.
	 *
	 * @param array $product FW_Shop_Products::get()
	 * @param mixed $picks
	 * @param int   $qty     How many of the product (stock is checked for all of them).
	 * @param bool  $partial Price picks that are not finished yet (a live receipt): the fewest a group
	 *                       needs is not checked. Never for a line that goes in the cart.
	 *
	 * @return array|WP_Error { picks, lines, extra (per one product), text }
	 */
	public static function price( array $product, $picks, $qty = 1, $partial = false ) {
		$picks  = self::picks( $picks );
		$groups = (array) ( $product['addons'] ?? array() );
		$qty    = max( 1, (int) $qty );
		$clean  = array();
		$lines  = array();
		$extra  = 0.0;
		$parts  = array();
		$known  = array();
		foreach ( $groups as $g ) {
			$known[ $g['key'] ] = true;
			$mine  = (array) ( $picks[ $g['key'] ] ?? array() );
			$units = array(); // one entry per unit picked: its price
			$count = 0;
			$names = array();
			foreach ( $g['choices'] as $c ) {
				$n = (int) ( $mine[ $c['key'] ] ?? 0 );
				if ( $n <= 0 ) {
					continue;
				}
				$n = $g['repeat'] ? $n : 1;
				if ( $c['off'] ) {
					return new WP_Error( 'fw_shop_addons', sprintf( __( '%s is not available today.', 'fw' ), $c['label'] ) );
				}
				$left = self::left( $c['variant_id'] );
				if ( null !== $left && $left < $n * $qty ) {
					return new WP_Error( 'fw_shop_addons', $left > 0
						? sprintf( _n( 'Only %1$d %2$s is left.', 'Only %1$d %2$s are left.', $left, 'fw' ), $left, $c['label'] )
						: sprintf( __( '%s is sold out.', 'fw' ), $c['label'] ) );
				}
				$count += $n;
				for ( $i = 0; $i < $n; $i++ ) {
					$units[] = array( $c['key'], (float) $c['price'] );
				}
				$clean[ $g['key'] ][ $c['key'] ] = $n;
				$lines[ $g['key'] . ':' . $c['key'] ] = array( 'group' => $g['name'], 'label' => $c['label'], 'qty' => $n, 'price' => 0.0, 'variant_id' => (int) $c['variant_id'] );
				$names[] = ( $n > 1 ? $n . ' × ' : '' ) . $c['label'];
			}
			if ( ! $partial && $count < $g['min'] ) {
				return new WP_Error( 'fw_shop_addons', $g['max'] && $g['max'] === $g['min']
					? sprintf( _n( '%2$s: please choose %1$d.', '%2$s: please choose %1$d.', $g['min'], 'fw' ), $g['min'], $g['name'] )
					: sprintf( _n( '%2$s: please choose at least %1$d.', '%2$s: please choose at least %1$d.', $g['min'], 'fw' ), $g['min'], $g['name'] ) );
			}
			if ( $g['max'] && $count > $g['max'] ) {
				return new WP_Error( 'fw_shop_addons', sprintf( _n( '%2$s: choose up to %1$d.', '%2$s: choose up to %1$d.', $g['max'], 'fw' ), $g['max'], $g['name'] ) );
			}
			// The dearest picks are the free ones.
			usort( $units, function ( $a, $b ) {
				return $b[1] <=> $a[1];
			} );
			foreach ( $units as $i => $u ) {
				$cost = $i < $g['free'] ? 0.0 : $u[1];
				$lines[ $g['key'] . ':' . $u[0] ]['price'] += $cost;
				$extra += $cost;
			}
			if ( $names ) {
				$parts[] = $g['name'] . ': ' . implode( ', ', $names );
			}
		}
		foreach ( $picks as $gk => $x ) {
			if ( ! isset( $known[ $gk ] ) ) {
				return new WP_Error( 'fw_shop_addons', __( 'The choices for this product have changed. Please choose again.', 'fw' ) );
			}
		}
		foreach ( $lines as $k => $l ) {
			$lines[ $k ]['price'] = FW_Shop_Settings::round( $l['price'] );
		}
		return array(
			'picks' => $clean,
			'lines' => array_values( $lines ),
			'extra' => FW_Shop_Settings::round( $extra ),
			'text'  => implode( '; ', $parts ),
		);
	}

	/**
	 * The stock a set of order or cart items needs, added up per variant: the item itself and the
	 * variants its add-ons draw from. (A hold per variant replaces the earlier one, so they must be
	 * added up first.)
	 *
	 * @param array $items [ { variant_id, qty, addons? { picks: [ { variant_id, qty } ] } } ]
	 *
	 * @return array variant id => qty
	 */
	public static function stock_needs( array $items ) {
		$out = array();
		foreach ( $items as $i ) {
			$vid         = (int) $i['variant_id'];
			$out[ $vid ] = (int) ( $out[ $vid ] ?? 0 ) + (int) $i['qty'];
			foreach ( (array) ( $i['addons']['picks'] ?? array() ) as $p ) {
				$pv = (int) ( $p['variant_id'] ?? 0 );
				if ( $pv ) {
					$out[ $pv ] = (int) ( $out[ $pv ] ?? 0 ) + (int) $p['qty'] * (int) $i['qty'];
				}
			}
		}
		return $out;
	}

	/**
	 * What an order item keeps of its add-ons (a copy, like its name and price).
	 *
	 * @param array $priced price()
	 *
	 * @return array { text, picks: [ { group, label, qty, price, variant_id } ] }
	 */
	public static function snapshot( array $priced ) {
		return array( 'text' => (string) $priced['text'], 'picks' => (array) $priced['lines'] );
	}

	/**
	 * The add-ons of a line or order item, as HTML for under its name.
	 *
	 * @param array  $addons   snapshot()
	 * @param string $currency The order's currency ('' = the shop's).
	 * @param string $class
	 *
	 * @return string
	 */
	public static function html( $addons, $currency = '', $class = 'fw-shop-addons-list' ) {
		$picks = is_array( $addons ) ? (array) ( $addons['picks'] ?? array() ) : array();
		if ( ! $picks ) {
			return '';
		}
		$by = array();
		foreach ( $picks as $p ) {
			$by[ (string) $p['group'] ][] = ( (int) $p['qty'] > 1 ? (int) $p['qty'] . ' × ' : '' ) . (string) $p['label'] . ( (float) $p['price'] > 0 ? ' (+' . FW_Shop_Settings::money( $p['price'], $currency ) . ')' : '' );
		}
		$html = '<ul class="' . esc_attr( $class ) . '">';
		foreach ( $by as $group => $names ) {
			$html .= '<li><span class="fw-shop-addons-list__group">' . esc_html( $group ) . ':</span> ' . esc_html( implode( ', ', $names ) ) . '</li>';
		}
		return $html . '</ul>';
	}
}
