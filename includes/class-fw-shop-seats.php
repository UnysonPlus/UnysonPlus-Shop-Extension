<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Seats: a product that is one performance of a show, with one variant per seat.
 *
 * A seat is an ordinary variant (option "Seat", stock 1, stock counted, no backorders), so the cart,
 * the checkout hold and the refund restock work for seats with no change: two buyers cannot both
 * pay for the same seat, and a refunded seat is free again. This class only adds what a seating
 * plan needs on top:
 *
 *     FW_Shop_Seats::plan( $product_id );        // sections, rows and seats as the layout reads
 *     FW_Shop_Seats::generate( $product_id );    // make the variants match the layout
 *     FW_Shop_Seats::copy( $from_id, $to_id );   // the same room for another performance
 *     FW_Shop_Seats::map( $product_id );         // what the public map needs: free / taken per seat
 *
 * The layout is plain text, one row per line (see parse()):
 *
 *     section Stalls
 *     A 1-14 band Standard gap 7
 *     B 1-16 band Standard gap 8 restricted 1,16 wheelchair 3 companion 4
 *     C 1-16 band Premium offset 1 house 9-10
 *
 * The meta key "seats" holds { on, show, label, layout, bands [{ key, name, price, color }], stage, limit,
 * standing { name, count, price }, prefix, built { standing, seats, at } }.
 *
 * show and label (1.0.14) name the performance in short: label "Thu 8 Jan, 7.30pm" is what a Seat Map's
 * picker shows (empty: the product's title), and the cart line reads "<show>, <label>" (show empty: the
 * product's category when it has exactly one).
 *
 *     GET  fw-shop/v1/seats?product=ID          the map: bands, sections, rows, seats with state
 *     POST fw-shop/v1/seats/add                 product, seats [variant ids], standing (a count)
 *
 * Seats are not held while they sit in the cart (holds start at checkout, like every product). The
 * map reads the taken seats again whenever it is asked, and adding a seat someone else has just
 * bought answers "That seat was just taken".
 */
class FW_Shop_Seats {

	const OPTION = 'Seat';

	const KINDS = array( 'seat', 'wheelchair', 'companion' );

	/** @var array product id => plan, this request */
	private static $plans = array();

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, '_routes' ) );
		add_filter( 'unysonplus_shop_cart', array( __CLASS__, '_limit' ), 20 );
		add_filter( 'unysonplus_shop_low_stock_mail', array( __CLASS__, '_no_low_mail' ), 10, 2 );
	}

	/* ------------------------------------------------------------------ Settings */

	/** @return array */
	public static function defaults() {
		return array(
			'on'       => 0,
			'show'     => '',
			'label'    => '',
			'layout'   => '',
			'bands'    => array(),
			'stage'    => '',
			'limit'    => 0,
			'standing' => array( 'name' => '', 'count' => 0, 'price' => '' ),
			'prefix'   => '',
			'built'    => array( 'standing' => 0, 'seats' => 0, 'at' => '' ),
		);
	}

	/**
	 * @param mixed $s
	 *
	 * @return array The seats settings, cleaned. Bands may come as rows or as text
	 *               ("Premium | 65 | #c0392b", one per line).
	 */
	public static function clean( $s ) {
		$s   = is_array( $s ) ? $s : array();
		$out = self::defaults();
		if ( ! $s ) {
			return $out;
		}
		$out['on']     = empty( $s['on'] ) ? 0 : 1;
		$out['layout'] = substr( str_replace( "\r", '', sanitize_textarea_field( (string) ( $s['layout'] ?? '' ) ) ), 0, 20000 );
		$bands         = $s['bands'] ?? array();
		if ( is_string( $bands ) ) {
			$rows = array();
			foreach ( preg_split( '/\n/', str_replace( "\r", '', $bands ) ) as $line ) {
				$p = array_map( 'trim', explode( '|', $line ) );
				if ( '' !== $p[0] ) {
					$rows[] = array( 'name' => $p[0], 'price' => $p[1] ?? '', 'color' => $p[2] ?? '' );
				}
			}
			$bands = $rows;
		}
		$seen = array();
		foreach ( (array) $bands as $b ) {
			$name = trim( wp_strip_all_tags( (string) ( $b['name'] ?? '' ) ) );
			$key  = sanitize_title( $name );
			if ( '' === $name || isset( $seen[ $key ] ) || count( $out['bands'] ) >= 12 ) {
				continue;
			}
			$seen[ $key ]    = true;
			$price           = FW_Shop_Settings::parse( $b['price'] ?? '' );
			$color           = strtolower( trim( (string) ( $b['color'] ?? '' ) ) );
			$out['bands'][]  = array(
				'key'   => $key,
				'name'  => substr( $name, 0, 40 ),
				'price' => null !== $price && $price >= 0 ? $price : 0,
				'color' => preg_match( '/^#[0-9a-f]{3}([0-9a-f]{3})?$/', $color ) ? $color : '',
			);
		}
		$out['show']  = substr( sanitize_text_field( (string) ( $s['show'] ?? '' ) ), 0, 120 );
		$out['label'] = substr( sanitize_text_field( (string) ( $s['label'] ?? '' ) ), 0, 80 );
		$out['stage'] = substr( sanitize_text_field( (string) ( $s['stage'] ?? '' ) ), 0, 60 );
		$out['limit'] = min( 100, max( 0, (int) ( $s['limit'] ?? 0 ) ) );
		$st           = (array) ( $s['standing'] ?? array() );
		$price        = FW_Shop_Settings::parse( $st['price'] ?? '' );
		$out['standing'] = array(
			'name'  => substr( sanitize_text_field( (string) ( $st['name'] ?? '' ) ), 0, 40 ),
			'count' => min( 100000, max( 0, (int) ( $st['count'] ?? 0 ) ) ),
			'price' => null !== $price && $price >= 0 ? $price : '',
		);
		$out['prefix'] = strtoupper( substr( preg_replace( '/[^A-Za-z0-9-]/', '', (string) ( $s['prefix'] ?? '' ) ), 0, 30 ) );
		$built         = (array) ( $s['built'] ?? array() );
		$out['built']  = array(
			'standing' => max( 0, (int) ( $built['standing'] ?? 0 ) ),
			'seats'    => max( 0, (int) ( $built['seats'] ?? 0 ) ),
			'at'       => preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) ( $built['at'] ?? '' ) ) ? (string) $built['at'] : '',
		);
		return $out;
	}

	/** @return array|null The product's seats settings when it is a seated product. */
	public static function settings( $product_id ) {
		$meta = FW_Shop_Products::meta( (int) $product_id );
		$s    = self::clean( $meta['seats'] ?? array() );
		return $s['on'] ? $s : null;
	}

	/**
	 * The performance in words.
	 *
	 * @return array { show: the show's name or '', label: the short label or the title, name: what a cart line says }
	 */
	public static function names( $product_id ) {
		$product_id = (int) $product_id;
		$s          = self::settings( $product_id );
		$title      = html_entity_decode( get_the_title( $product_id ), ENT_QUOTES, 'UTF-8' );
		if ( ! $s ) {
			return array( 'show' => '', 'label' => $title, 'name' => $title );
		}
		$show = $s['show'];
		if ( '' === $show ) {
			$terms = get_the_terms( $product_id, FW_Shop_Products::CATEGORY );
			$show  = is_array( $terms ) && 1 === count( $terms ) ? html_entity_decode( $terms[0]->name, ENT_QUOTES, 'UTF-8' ) : '';
		}
		$label = '' !== $s['label'] ? $s['label'] : $title;
		// A title that already starts with the show's name is not given it twice.
		$name = '' !== $show && 0 !== stripos( $label, $show ) ? $show . ', ' . $label : $label;
		return array( 'show' => $show, 'label' => $label, 'name' => $name );
	}

	public static function is_seated( $product_id ) {
		return null !== self::settings( $product_id );
	}

	/* ------------------------------------------------------------------ The layout */

	/**
	 * Read the layout text.
	 *
	 * One row per line: its name, the seat numbers ("1-14", "1-6,9-14", "14-1" to number them from
	 * the right), then any of:
	 *   band <name> [numbers]   the price band of the row, or of only those seats
	 *   gap <numbers>           an aisle after each of those seats
	 *   offset <n>              move the row right by n seat widths (half seats: 0.5)
	 *   restricted <numbers>    restricted view (the map says so on hover)
	 *   wheelchair <numbers>    a wheelchair space
	 *   companion <numbers>     a companion seat beside one
	 *   house <numbers>         kept back by the house: shown, never sold
	 * Other lines: "section <name>" starts a section, "space" leaves an empty row, "#" a comment.
	 * A band name with spaces goes in quotes: band "Upper Circle".
	 *
	 * @param string $text
	 * @param array  $bands The cleaned bands (the first is the default).
	 *
	 * @return array { sections: [{ name, rows: [{ name, offset, seats: [{ n, label, x, band, kind,
	 *               restricted, house }] }] }], seats (count), errors: [ "line 4: ..." ] }
	 */
	public static function parse( $text, array $bands ) {
		$by_name = array();
		foreach ( $bands as $b ) {
			$by_name[ strtolower( $b['name'] ) ] = $b['key'];
			$by_name[ $b['key'] ]                 = $b['key'];
		}
		$first    = $bands ? $bands[0]['key'] : '';
		$sections = array();
		$section  = array( 'name' => '', 'rows' => array() );
		$errors   = array();
		$labels   = array();
		$count    = 0;
		foreach ( explode( "\n", str_replace( "\r", '', (string) $text ) ) as $i => $line ) {
			$line = trim( $line );
			$at   = sprintf( __( 'Line %d', 'fw' ), $i + 1 );
			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}
			preg_match_all( '/"[^"]*"|\S+/', $line, $m );
			$tok = array_map( function ( $t ) {
				return trim( $t, '"' );
			}, $m[0] );
			$head = strtolower( $tok[0] );
			if ( 'section' === $head ) {
				if ( $section['rows'] || '' !== $section['name'] ) {
					$sections[] = $section;
				}
				$section = array( 'name' => substr( trim( implode( ' ', array_slice( $tok, 1 ) ) ), 0, 40 ), 'rows' => array() );
				continue;
			}
			if ( 'space' === $head ) {
				$section['rows'][] = array( 'name' => '', 'offset' => 0, 'seats' => array() );
				continue;
			}
			$name = substr( preg_replace( '/[^A-Za-z0-9]/', '', $tok[0] ), 0, 6 );
			$nums = isset( $tok[1] ) ? self::numbers( $tok[1] ) : null;
			if ( '' === $name || ! $nums ) {
				$errors[] = $at . ': ' . __( 'a row needs a name and its seat numbers, like "A 1-14".', 'fw' );
				continue;
			}
			$row_band = $first;
			$per_band = array();
			$flags    = array( 'gap' => array(), 'restricted' => array(), 'wheelchair' => array(), 'companion' => array(), 'house' => array() );
			$offset   = 0;
			for ( $k = 2, $n = count( $tok ); $k < $n; $k++ ) {
				$word = strtolower( $tok[ $k ] );
				if ( 'band' === $word && isset( $tok[ $k + 1 ] ) ) {
					$bkey = $by_name[ strtolower( $tok[ $k + 1 ] ) ] ?? null;
					if ( null === $bkey ) {
						$errors[] = $at . ': ' . sprintf( __( 'there is no price band called "%s".', 'fw' ), $tok[ $k + 1 ] );
						$k++;
						continue;
					}
					$k++;
					$some = isset( $tok[ $k + 1 ] ) ? self::numbers( $tok[ $k + 1 ] ) : null;
					if ( $some ) {
						foreach ( $some as $s ) {
							$per_band[ $s ] = $bkey;
						}
						$k++;
					} else {
						$row_band = $bkey;
					}
					continue;
				}
				if ( 'offset' === $word && isset( $tok[ $k + 1 ] ) && is_numeric( $tok[ $k + 1 ] ) ) {
					$offset = max( 0, min( 60, round( (float) $tok[ ++$k ] * 2 ) / 2 ) );
					continue;
				}
				if ( isset( $flags[ $word ] ) && isset( $tok[ $k + 1 ] ) && ( $some = self::numbers( $tok[ $k + 1 ] ) ) ) {
					$flags[ $word ] = array_merge( $flags[ $word ], $some );
					$k++;
					continue;
				}
				$errors[] = $at . ': ' . sprintf( __( '"%s" is not understood.', 'fw' ), $tok[ $k ] );
			}
			$row = array( 'name' => $name, 'offset' => $offset, 'seats' => array() );
			$x   = $offset;
			foreach ( $nums as $num ) {
				$label = ( '' !== $section['name'] ? $section['name'] . ' ' : '' ) . $name . $num;
				if ( isset( $labels[ strtolower( $label ) ] ) ) {
					$errors[] = $at . ': ' . sprintf( __( 'seat %s is listed twice.', 'fw' ), $label );
					continue;
				}
				$labels[ strtolower( $label ) ] = true;
				$kind = in_array( $num, $flags['wheelchair'], true ) ? 'wheelchair' : ( in_array( $num, $flags['companion'], true ) ? 'companion' : 'seat' );
				$row['seats'][] = array(
					'n'          => $num,
					'label'      => $label,
					'x'          => $x,
					'band'       => $per_band[ $num ] ?? $row_band,
					'kind'       => $kind,
					'restricted' => in_array( $num, $flags['restricted'], true ),
					'house'      => in_array( $num, $flags['house'], true ),
				);
				$x += in_array( $num, $flags['gap'], true ) ? 2 : 1;
				$count++;
				if ( $count >= 3000 ) {
					$errors[] = __( 'A plan can have up to 3000 seats: the rest were left out.', 'fw' );
					break 2;
				}
			}
			$section['rows'][] = $row;
		}
		if ( $section['rows'] || '' !== $section['name'] ) {
			$sections[] = $section;
		}
		return array( 'sections' => $sections, 'seats' => $count, 'errors' => array_values( array_unique( $errors ) ) );
	}

	/** "1-14", "14-1", "1-6,9-14", "3" → [ints], in the order written. Null when not numbers. */
	private static function numbers( $s ) {
		if ( ! preg_match( '/^\d+(-\d+)?(,\d+(-\d+)?)*$/', (string) $s ) ) {
			return null;
		}
		$out = array();
		foreach ( explode( ',', $s ) as $part ) {
			$ab = array_map( 'intval', explode( '-', $part ) );
			$a  = $ab[0];
			$b  = $ab[1] ?? $a;
			if ( abs( $b - $a ) > 400 ) {
				return null;
			}
			foreach ( range( $a, $b ) as $n ) {
				$out[] = $n;
			}
		}
		return $out;
	}

	/** @return array|null The product's plan (parse() of its layout), null when not seated. */
	public static function plan( $product_id ) {
		$product_id = (int) $product_id;
		if ( ! array_key_exists( $product_id, self::$plans ) ) {
			$s                        = self::settings( $product_id );
			self::$plans[ $product_id ] = $s ? self::parse( $s['layout'], $s['bands'] ) : null;
		}
		return self::$plans[ $product_id ];
	}

	/* ------------------------------------------------------------------ Making the variants */

	/**
	 * Make the product's variants match its layout: one per seat (stock 1 when new, an existing seat
	 * keeps its stock, so a sold seat stays sold), plus one for standing room when it has a count.
	 *
	 * @param int  $product_id
	 * @param bool $confirm Remove seats that were sold, when the new layout no longer has them.
	 *
	 * @return array|WP_Error { seats, standing, added, removed, errors } or WP_Error "fw_shop_seats_sold"
	 *                        (data: the labels of the sold seats that would go).
	 */
	public static function generate( $product_id, $confirm = false ) {
		$product_id = (int) $product_id;
		$s          = self::settings( $product_id );
		if ( ! $s ) {
			return new WP_Error( 'fw_shop_seats', __( 'This product has no seating plan.', 'fw' ) );
		}
		if ( ! $s['bands'] ) {
			return new WP_Error( 'fw_shop_seats', __( 'Add at least one price band first.', 'fw' ) );
		}
		unset( self::$plans[ $product_id ] );
		$plan = self::parse( $s['layout'], $s['bands'] );
		$have = array();
		foreach ( FW_Shop_Variants::for_product( $product_id ) as $v ) {
			$have[ strtolower( (string) ( $v['attrs'][ self::OPTION ] ?? '' ) ) ] = $v;
		}
		$price = array();
		foreach ( $s['bands'] as $b ) {
			$price[ $b['key'] ] = $b['price'];
		}
		$rows   = array();
		$labels = array();
		$added  = 0;
		foreach ( $plan['sections'] as $sec ) {
			foreach ( $sec['rows'] as $r ) {
				foreach ( $r['seats'] as $seat ) {
					$old      = $have[ strtolower( $seat['label'] ) ] ?? null;
					$labels[] = $seat['label'];
					$row      = array(
						'attrs'      => array( self::OPTION => $seat['label'] ),
						'sku'        => ( '' !== $s['prefix'] ? $s['prefix'] . '-' : '' ) . strtoupper( str_replace( ' ', '-', $seat['label'] ) ),
						'price'      => $price[ $seat['band'] ] ?? 0,
						'sale_price' => '',
						'enabled'    => $seat['house'] ? 0 : 1,
					);
					if ( $old ) {
						$row['id'] = $old['id'];
					} else {
						$row['stock'] = 1;
						$added++;
					}
					$rows[] = $row;
				}
			}
		}
		$standing = 0;
		if ( '' !== $s['standing']['name'] && $s['standing']['count'] > 0 && ! in_array( strtolower( $s['standing']['name'] ), array_map( 'strtolower', $labels ), true ) ) {
			$old      = $have[ strtolower( $s['standing']['name'] ) ] ?? null;
			$standing = $s['standing']['count'];
			$row      = array(
				'attrs'      => array( self::OPTION => $s['standing']['name'] ),
				'sku'        => ( '' !== $s['prefix'] ? $s['prefix'] . '-' : '' ) . 'STANDING',
				'price'      => '' !== $s['standing']['price'] ? $s['standing']['price'] : ( $s['bands'][ count( $s['bands'] ) - 1 ]['price'] ),
				'sale_price' => '',
				'enabled'    => 1,
			);
			if ( $old ) {
				$row['id'] = $old['id'];
				// A change of the count moves the places left by the same amount; sold places stay sold.
				$row['stock'] = max( 0, (int) $old['stock'] + $standing - (int) $s['built']['standing'] );
			} else {
				$row['stock'] = $standing;
			}
			$rows[]   = $row;
			$labels[] = $s['standing']['name'];
		}
		$keep = array_flip( array_map( 'strtolower', $labels ) );
		$sold = array();
		$gone = 0;
		foreach ( $have as $key => $v ) {
			if ( ! isset( $keep[ $key ] ) ) {
				$gone++;
				if ( $v['enabled'] && (int) $v['stock'] <= 0 && '' !== $key ) {
					$sold[] = (string) $v['attrs'][ self::OPTION ];
				}
			}
		}
		if ( $sold && ! $confirm ) {
			return new WP_Error( 'fw_shop_seats_sold', sprintf(
				/* translators: %s: seat labels */
				__( 'These seats were sold and are not in the new layout: %s. Tick "Remove sold seats" to remove them anyway.', 'fw' ),
				implode( ', ', array_slice( $sold, 0, 40 ) ) . ( count( $sold ) > 40 ? '…' : '' )
			), $sold );
		}
		if ( ! $rows ) {
			return new WP_Error( 'fw_shop_seats', __( 'The layout has no seats yet.', 'fw' ) );
		}
		$s['built'] = array( 'standing' => $standing, 'seats' => (int) $plan['seats'], 'at' => current_time( 'mysql' ) );
		$ok         = FW_Shop_Products::save( $product_id, array(
			'options'      => array( array( 'name' => self::OPTION, 'values' => $labels, 'style' => 'select' ) ),
			'manage_stock' => 1,
			'backorders'   => 'no',
			'seats'        => $s,
			'variants'     => $rows,
		), 'first' );
		unset( self::$plans[ $product_id ] );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		return array( 'seats' => (int) $plan['seats'], 'standing' => $standing, 'added' => $added, 'removed' => $gone, 'errors' => $plan['errors'] );
	}

	/**
	 * The same room for another performance: copy the seats settings (layout, bands, stage, limit,
	 * standing; not what was sold) and make its seats.
	 *
	 * @return array|WP_Error What generate() returns.
	 */
	public static function copy( $from_id, $to_id, $confirm = false ) {
		$from = self::settings( (int) $from_id );
		if ( ! $from || FW_Shop_Products::POST_TYPE !== get_post_type( (int) $to_id ) || (int) $from_id === (int) $to_id ) {
			return new WP_Error( 'fw_shop_seats', __( 'Choose another product that has a seating plan.', 'fw' ) );
		}
		$to            = self::clean( FW_Shop_Products::meta( (int) $to_id )['seats'] ?? array() );
		$from['built'] = $to['built']; // what the target already made, so its standing count moves right
		$from['prefix'] = '' !== $to['prefix'] ? $to['prefix'] : $from['prefix'];
		$from['label']  = $to['label']; // the date is the target's own
		FW_Shop_Products::save( (int) $to_id, array( 'seats' => $from ) );
		return self::generate( (int) $to_id, $confirm );
	}

	/* ------------------------------------------------------------------ What the map shows */

	/**
	 * Every seat's state, read fresh. Taken = sold or held by someone paying now (available 0).
	 * Never says who bought it.
	 *
	 * @return array|null { product, title, label, show, url, stage, limit, currency, bands [{ key, name, price,
	 *                    price_html, color }], sections [{ name, rows [{ name, offset, seats [{ id,
	 *                    label, n, x, band, kind, restricted, state: free|taken|house }] }] }],
	 *                    standing { id, name, left, price, price_html } | null, free, total }
	 */
	public static function map( $product_id ) {
		$product_id = (int) $product_id;
		$s          = self::settings( $product_id );
		$plan       = $s ? self::plan( $product_id ) : null;
		if ( ! $plan || 'publish' !== get_post_status( $product_id ) ) {
			return null;
		}
		$vars = array();
		foreach ( FW_Shop_Variants::for_product( $product_id ) as $v ) {
			$vars[ strtolower( (string) ( $v['attrs'][ self::OPTION ] ?? '' ) ) ] = $v;
		}
		FW_Shop_Stock::prime_held( wp_list_pluck( $vars, 'id' ) );
		$meta  = FW_Shop_Products::meta( $product_id );
		$names = self::names( $product_id );
		$sale  = FW_Shop_Products::sale_runs( $meta );
		$p     = FW_Shop_Products::get( $product_id );
		$show  = ! class_exists( 'FW_Shop_Catalog_Mode' ) || FW_Shop_Catalog_Mode::shows_price( $p );
		$bands = array();
		foreach ( $s['bands'] as $b ) {
			$bands[] = $b + array( 'price_html' => $show ? FW_Shop_Settings::money( $b['price'] ) : '' );
		}
		$free  = 0;
		$total = 0;
		$out   = array();
		foreach ( $plan['sections'] as $sec ) {
			$rows = array();
			foreach ( $sec['rows'] as $r ) {
				$seats = array();
				foreach ( $r['seats'] as $seat ) {
					$v = $vars[ strtolower( $seat['label'] ) ] ?? null;
					if ( ! $v ) {
						continue; // not made yet (the layout changed and Make seats was not clicked)
					}
					$left  = (int) $v['stock'] - FW_Shop_Stock::held( (int) $v['id'] );
					$state = ! $v['enabled'] ? 'house' : ( $left > 0 ? 'free' : 'taken' );
					$total += 'house' === $state ? 0 : 1;
					$free  += 'free' === $state ? 1 : 0;
					$seats[] = array(
						'id'         => (int) $v['id'],
						'label'      => $seat['label'],
						'n'          => $seat['n'],
						'x'          => $seat['x'],
						'band'       => $seat['band'],
						'kind'       => $seat['kind'],
						'restricted' => $seat['restricted'],
						'state'      => $state,
						'price'      => $show ? (float) ( $sale && null !== $v['sale_price'] && $v['sale_price'] < $v['price'] ? $v['sale_price'] : $v['price'] ) : null,
					);
				}
				$rows[] = array( 'name' => $r['name'], 'offset' => $r['offset'], 'seats' => $seats );
			}
			$out[] = array( 'name' => $sec['name'], 'rows' => $rows );
		}
		$standing = null;
		$sv       = '' !== $s['standing']['name'] ? ( $vars[ strtolower( $s['standing']['name'] ) ] ?? null ) : null;
		if ( $sv && $sv['enabled'] ) {
			$standing = array(
				'id'         => (int) $sv['id'],
				'name'       => $s['standing']['name'],
				'left'       => max( 0, (int) $sv['stock'] - FW_Shop_Stock::held( (int) $sv['id'] ) ),
				'price'      => $show ? (float) $sv['price'] : null,
				'price_html' => $show ? FW_Shop_Settings::money( (float) $sv['price'] ) : '',
			);
		}
		return array(
			'product'  => $product_id,
			'title'    => html_entity_decode( get_the_title( $product_id ), ENT_QUOTES, 'UTF-8' ),
			'label'    => $names['label'],
			'show'     => $names['show'],
			'url'      => get_permalink( $product_id ),
			'stage'    => '' !== $s['stage'] ? $s['stage'] : __( 'Stage', 'fw' ),
			'limit'    => (int) $s['limit'],
			'bands'    => $bands,
			'sections' => $out,
			'standing' => $standing,
			'free'     => $free,
			'total'    => $total,
		);
	}

	/* ------------------------------------------------------------------ The cart */

	/**
	 * Put seats in the cart: each seat once, standing places by count, within the seat limit.
	 *
	 * @return array { ok, added [ids], taken [ids], message }
	 */
	public static function add( $product_id, array $seat_ids, $standing = 0 ) {
		$product_id = (int) $product_id;
		$map        = self::map( $product_id );
		if ( ! $map ) {
			return array( 'ok' => false, 'added' => array(), 'taken' => array(), 'message' => __( 'Sorry, that is not available any more.', 'fw' ) );
		}
		$ids = array();
		foreach ( $map['sections'] as $sec ) {
			foreach ( $sec['rows'] as $r ) {
				foreach ( $r['seats'] as $seat ) {
					$ids[ $seat['id'] ] = $seat;
				}
			}
		}
		$in_cart  = self::in_cart( $product_id );
		$want     = array_values( array_unique( array_filter( array_map( 'intval', $seat_ids ), function ( $id ) use ( $ids, $in_cart ) {
			return isset( $ids[ $id ] ) && ! isset( $in_cart['seats'][ $id ] );
		} ) ) );
		$standing = max( 0, (int) $standing );
		if ( $map['limit'] && $in_cart['count'] + count( $want ) + $standing > $map['limit'] ) {
			return array( 'ok' => false, 'added' => array(), 'taken' => array(), 'message' => sprintf(
				/* translators: %d: the seat limit */
				_n( 'You can book up to %d seat for this performance.', 'You can book up to %d seats for this performance.', $map['limit'], 'fw' ),
				$map['limit']
			) );
		}
		$added = array();
		$taken = array();
		foreach ( $want as $id ) {
			$ok = FW_Shop_Cart::add( $id, 1 );
			if ( is_wp_error( $ok ) ) {
				$taken[] = $id;
			} else {
				$added[] = $id;
			}
		}
		$msg = '';
		if ( $standing && $map['standing'] ) {
			$ok = FW_Shop_Cart::add( $map['standing']['id'], $standing );
			if ( is_wp_error( $ok ) ) {
				$msg = $ok->get_error_message();
			} else {
				$added[] = $map['standing']['id'];
			}
		}
		if ( $taken ) {
			$names = array();
			foreach ( $taken as $id ) {
				$names[] = $ids[ $id ]['label'];
			}
			$msg = sprintf(
				/* translators: %s: seat labels */
				_n( 'Seat %s was just taken. Please choose another.', 'Seats %s were just taken. Please choose others.', count( $taken ), 'fw' ),
				implode( ', ', $names )
			);
		}
		return array( 'ok' => (bool) $added && ! $taken && '' === $msg, 'added' => $added, 'taken' => $taken, 'message' => '' !== $msg ? $msg : __( 'Added to your cart.', 'fw' ) );
	}

	/** @return array { seats: [variant id => true], count } The seats of a performance in this cart. */
	public static function in_cart( $product_id ) {
		$out = array( 'seats' => array(), 'count' => 0 );
		foreach ( FW_Shop_Cart::items() as $item ) {
			$v = FW_Shop_Variants::get( (int) $item['v'] );
			if ( $v && (int) $v['product_id'] === (int) $product_id ) {
				$out['seats'][ (int) $v['id'] ] = true;
				$out['count']                  += (int) $item['q'];
			}
		}
		return $out;
	}

	/**
	 * @internal The seat limit, checked as the cart is read: over it, the checkout is refused with
	 * a notice that says what to take out. Carts without seated products pass straight through.
	 */
	public static function _limit( $cart ) {
		if ( empty( $cart['lines'] ) ) {
			return $cart;
		}
		$per = array();
		foreach ( $cart['lines'] as $l ) {
			$per[ (int) $l['product_id'] ] = ( $per[ (int) $l['product_id'] ] ?? 0 ) + (int) $l['qty'];
		}
		foreach ( $per as $pid => $n ) {
			$meta = FW_Shop_Products::meta( $pid );
			if ( empty( $meta['seats']['on'] ) || empty( $meta['seats']['limit'] ) || $n <= (int) $meta['seats']['limit'] ) {
				continue;
			}
			$over               = $n - (int) $meta['seats']['limit'];
			$cart['notices'][]  = sprintf(
				/* translators: 1: how many to take out, 2: the performance, 3: the limit */
				_n( 'Please take %1$d seat out of %2$s: you can book up to %3$d.', 'Please take %1$d seats out of %2$s: you can book up to %3$d.', $over, 'fw' ),
				$over,
				html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ),
				(int) $meta['seats']['limit']
			);
		}
		return $cart;
	}

	/** @internal A sold seat is not "running low": no email for seated products. */
	public static function _no_low_mail( $mail, $variant ) {
		return is_array( $variant ) && self::is_seated( (int) $variant['product_id'] ) ? false : $mail;
	}

	/* ------------------------------------------------------------------ REST */

	/** @internal */
	public static function _routes() {
		register_rest_route( FW_Shop_Rest::NS, '/seats', array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => array( __CLASS__, '_get' ),
		) );
		register_rest_route( FW_Shop_Rest::NS, '/seats/add', array(
			'methods'             => 'POST',
			'permission_callback' => array( 'FW_Shop_Rest', '_open' ),
			'callback'            => array( __CLASS__, '_add' ),
		) );
	}

	private static function answer( array $data, $status = 200 ) {
		$r = new WP_REST_Response( $data, $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/** @internal */
	public static function _get( WP_REST_Request $r ) {
		$map = self::map( (int) $r->get_param( 'product' ) );
		if ( ! $map ) {
			return self::answer( array( 'ok' => false, 'message' => __( 'No seating plan here.', 'fw' ) ), 404 );
		}
		$map['in_cart'] = array_keys( self::in_cart( $map['product'] )['seats'] );
		$map['selling'] = FW_Shop_Settings::selling();
		return self::answer( array( 'ok' => true ) + $map );
	}

	/** @internal */
	public static function _add( WP_REST_Request $r ) {
		$res          = self::add( (int) $r->get_param( 'product' ), (array) $r->get_param( 'seats' ), (int) $r->get_param( 'standing' ) );
		$res['count'] = (int) FW_Shop_Cart::contents( false )['count'];
		$res['cart_url']   = FW_Shop_Cart::url();
		$res['cart_label'] = __( 'View cart', 'fw' );
		return self::answer( $res, $res['added'] || $res['ok'] ? 200 : 409 );
	}
}
