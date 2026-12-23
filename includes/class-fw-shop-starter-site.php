<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * The shop in a Starter Site: a template of a bakery or a takeaway brings its products with it.
 *
 * The Starter Site carries the Shop file (FW_Shop_Import_Export::export(): settings, categories,
 * products with their variants, stock, pictures and add-ons), the delivery zones, which pages are the
 * cart and the checkout, and whether the shop sold. Importing it runs the same Shop import, so the
 * pictures and the add-ons' stock links come across the same way as a Shop file's.
 *
 * Kept on the site it came from: who gets the order and enquiry emails, the payment providers and
 * their keys (set up in Payments on the new site), orders, enquiries and the stock history.
 */
class FW_Shop_Starter_Site {

	/** Settings that belong to the site, not the template. */
	const PRIVATE_SETTINGS = array( 'enquiry_email', 'low_stock_email', 'order_email' );

	public static function init() {
		add_filter( 'fw_starter_site_parts', array( __CLASS__, '_part' ) );
	}

	/** @internal */
	public static function _part( $parts ) {
		$parts['shop'] = array(
			'extension' => 'shop',
			'label'     => __( 'the shop', 'fw' ),
			'export'    => array( __CLASS__, 'export' ),
			'import'    => array( __CLASS__, 'import' ),
			'describe'  => array( __CLASS__, 'describe' ),
			'terms'     => array( 'shop_products' => array( 'categories' => FW_Shop_Products::CATEGORY ) ),
		);
		return $parts;
	}

	/**
	 * @param array $ctx { page: fn( $id ) => key, need: fn( $slug ) }
	 *
	 * @return array [] when the shop has no products.
	 */
	public static function export( array $ctx ) {
		$file = FW_Shop_Import_Export::export();
		if ( empty( $file['products'] ) ) {
			return array();
		}
		foreach ( self::PRIVATE_SETTINGS as $k ) {
			unset( $file['settings'][ $k ] );
		}
		$pages = array();
		foreach ( array( 'cart_page', 'checkout_page' ) as $k ) {
			$pages[ $k ] = (string) call_user_func( $ctx['page'], (int) ( $file['settings'][ $k ] ?? 0 ) );
			unset( $file['settings'][ $k ] );
		}
		// Copies are all new, so "newest first" would reverse them: carry the order they show in here.
		$shown = get_posts( array(
			'post_type'      => FW_Shop_Products::POST_TYPE,
			'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
			'posts_per_page' => -1,
			'orderby'        => array( 'menu_order' => 'ASC', 'date' => 'DESC' ),
			'fields'         => 'ids',
		) );
		$place = array_flip( array_map( function ( $id ) {
			return (string) get_post_field( 'post_name', $id );
		}, $shown ) );
		foreach ( $file['products'] as $i => $p ) {
			if ( isset( $place[ (string) ( $p['product'] ?? '' ) ] ) ) {
				$file['products'][ $i ]['order'] = $place[ (string) $p['product'] ] + 1;
			}
		}

		$selling = (bool) FW_Shop_Settings::get( 'selling' );
		if ( $selling ) {
			call_user_func( $ctx['need'], 'payments' );
		}
		return array(
			'file'     => $file,
			'pages'    => $pages,
			'selling'  => $selling ? 1 : 0,
			'delivery' => FW_Shop_Shipping::zones(),
		);
	}

	/** "6 shop products" */
	public static function describe( array $data ) {
		$n = count( (array) ( $data['file']['products'] ?? array() ) );
		/* translators: %d: number of products */
		return sprintf( _n( '%d shop product', '%d shop products', $n, 'fw' ), $n );
	}

	/**
	 * @param array $data what export() gave, with this site's addresses in it
	 * @param array $ctx  { page_id: fn( $key ) => id, status }
	 *
	 * @return array|WP_Error { posts, terms, options, warnings }
	 */
	public static function import( array $data, array $ctx ) {
		$file = is_array( $data['file'] ?? null ) ? $data['file'] : array();
		if ( empty( $file['products'] ) ) {
			return array();
		}
		$options = array(
			FW_Shop_Settings::OPTION => get_option( FW_Shop_Settings::OPTION, false ),
			FW_Shop_Shipping::OPTION => get_option( FW_Shop_Shipping::OPTION, false ),
		);
		$had_products = self::product_ids();
		$had_terms    = self::term_ids();

		// The cart and checkout pages are the template's own, now on this site.
		$file['settings'] = (array) ( $file['settings'] ?? array() );
		foreach ( self::PRIVATE_SETTINGS as $k ) {
			unset( $file['settings'][ $k ] );
		}
		foreach ( (array) ( $data['pages'] ?? array() ) as $k => $key ) {
			$id = '' !== (string) $key ? (int) call_user_func( $ctx['page_id'], (string) $key ) : 0;
			if ( $id && in_array( $k, array( 'cart_page', 'checkout_page' ), true ) ) {
				$file['settings'][ $k ] = $id;
			}
		}

		// A shop already selling here keeps its own currency, pages and rules.
		if ( $had_products ) {
			unset( $file['settings'] );
		}

		// Import only adds: a product whose address is taken here comes in under a new one, so
		// the site's own product is never overwritten (Undo could not give it back).
		$renamed = array();
		$in_file = array();
		foreach ( $file['products'] as $p ) {
			$in_file[ sanitize_title( (string) ( $p['product'] ?? '' ) ?: (string) ( $p['title'] ?? '' ) ) ] = true;
		}
		foreach ( $file['products'] as $i => $p ) {
			$h = sanitize_title( (string) ( $p['product'] ?? '' ) ?: (string) ( $p['title'] ?? '' ) );
			if ( '' === $h || ! FW_Shop_Products::find_by_handle( $h ) ) {
				continue;
			}
			$n = 2;
			while ( FW_Shop_Products::find_by_handle( $h . '-' . $n ) || isset( $in_file[ $h . '-' . $n ] ) ) {
				$n++;
			}
			$renamed[ $h ]                    = $h . '-' . $n;
			$in_file[ $h . '-' . $n ]         = true;
			$file['products'][ $i ]['product'] = $h . '-' . $n;
		}
		if ( $renamed ) {
			foreach ( $file['products'] as $i => $p ) {
				foreach ( (array) ( $p['addons'] ?? array() ) as $g => $group ) {
					foreach ( (array) ( $group['choices'] ?? array() ) as $c => $choice ) {
						$to = (string) ( $choice['stock']['product'] ?? '' );
						if ( isset( $renamed[ sanitize_title( $to ) ] ) ) {
							$file['products'][ $i ]['addons'][ $g ]['choices'][ $c ]['stock']['product'] = $renamed[ sanitize_title( $to ) ];
						}
					}
				}
			}
		}

		$r = FW_Shop_Import_Export::import( $file );
		$warnings = array();
		foreach ( (array) ( $r['errors'] ?? array() ) as $e ) {
			$warnings[] = __( 'Shop:', 'fw' ) . ' ' . $e;
		}

		// Delivery: the template's zones, unless this site has its own already.
		if ( ! empty( $data['delivery'] ) && is_array( $data['delivery'] ) && ! FW_Shop_Shipping::zones() ) {
			FW_Shop_Shipping::save( $data['delivery'] );
		}

		// A template that sold sells here too: Payments goes on, the cart and checkout pages are kept.
		if ( ! empty( $data['selling'] ) && ! FW_Shop_Settings::get( 'selling' ) ) {
			$on = FW_Shop_Checkout::start_selling();
			if ( is_wp_error( $on ) ) {
				$warnings[] = $on->get_error_message();
			} else {
				$warnings[] = __( 'The shop is selling: set up a way to take payments under Payments before the first order.', 'fw' );
			}
		}

		$terms = array();
		foreach ( array_diff( self::term_ids(), $had_terms ) as $tid ) {
			$terms[ $tid ] = FW_Shop_Products::CATEGORY;
		}
		return array(
			'posts'    => array_values( array_diff( self::product_ids(), $had_products ) ),
			'terms'    => $terms,
			'options'  => $options,
			'warnings' => $warnings,
		);
	}

	private static function product_ids() {
		return array_map( 'intval', get_posts( array( 'post_type' => FW_Shop_Products::POST_TYPE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
	}

	private static function term_ids() {
		$ids = get_terms( array( 'taxonomy' => FW_Shop_Products::CATEGORY, 'hide_empty' => false, 'fields' => 'ids' ) );
		return is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
	}
}
