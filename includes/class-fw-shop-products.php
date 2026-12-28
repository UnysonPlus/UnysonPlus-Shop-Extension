<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Products: the post type, its categories and tags, and one product read or written as a whole.
 *
 * A product is a post (title, long description = content, short description = excerpt, main
 * image = featured image) plus:
 *
 *   meta `_fw_shop`   type physical|digital|service · featured · options [ { name, values[],
 *                     style: buttons|swatch|select, colors: { value: '#hex' } } ] · gallery [ ids ]
 *                     · manage_stock · low_stock ('' = the shop's level) · backorders no|notify|yes
 *                     · weight, length, width, height · sale_from, sale_to (Y-m-d) · price_hidden
 *                     · files [ { key, name, path|url } ], download_limit, download_days
 *                     · addons [ groups of extras chosen with the product: FW_Shop_Addons ]
 *   its variants      FW_Shop_Variants (price, sale price, SKU, stock, image per combination)
 *
 *     $p  = FW_Shop_Products::get( $id );                 // everything, prices worked out for today
 *     $id = FW_Shop_Products::create( array( 'title' => 'Mug', 'price' => 12, 'stock' => 20 ) );
 *     FW_Shop_Products::save( $id, array( 'options' => …, 'variants' => … ) );
 *
 * Mirrors for queries (kept by refresh_mirrors()): `_fw_shop_price` (the lowest price today),
 * `_fw_shop_max_price`, `_fw_shop_on_sale` 1|0, `_fw_shop_stock_status` instock|outofstock,
 * `_fw_shop_featured` 1|0, `_fw_shop_sku` (every SKU, space-separated, for search).
 */
class FW_Shop_Products {

	const POST_TYPE = 'fw_product';
	const CATEGORY  = 'fw_product_cat';
	const TAG       = 'fw_product_tag';
	const META      = '_fw_shop';
	const TYPES     = array( 'physical', 'digital', 'service' );
	const CRON      = 'fw_shop_refresh_sales';

	/** @var array id => product, for the request. */
	private static $cache = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, '_register' ), 5 );
		add_action( 'init', array( __CLASS__, '_maybe_flush' ), 99 );
		add_action( 'before_delete_post', array( __CLASS__, '_deleted' ) );
		add_action( self::CRON, array( __CLASS__, 'refresh_sales' ) );
		add_action( 'init', array( __CLASS__, '_schedule' ) );
		add_action( 'pre_get_posts', array( __CLASS__, '_archive_query' ) );
	}

	/** @return array type => label */
	public static function types() {
		return array(
			'physical' => __( 'Physical: something you ship or hand over', 'fw' ),
			'digital'  => __( 'Digital: files the customer downloads', 'fw' ),
			'service'  => __( 'Service: work you do, nothing to ship', 'fw' ),
		);
	}

	/**
	 * @internal
	 */
	public static function _register() {
		$s = FW_Shop_Settings::all();
		register_post_type( self::POST_TYPE, array(
			'labels'       => array(
				'name'               => __( 'Products', 'fw' ),
				'singular_name'      => __( 'Product', 'fw' ),
				'add_new'            => __( 'Add product', 'fw' ),
				'add_new_item'       => __( 'Add product', 'fw' ),
				'edit_item'          => __( 'Edit product', 'fw' ),
				'new_item'           => __( 'New product', 'fw' ),
				'view_item'          => __( 'View product', 'fw' ),
				'search_items'       => __( 'Search products', 'fw' ),
				'not_found'          => __( 'No products yet.', 'fw' ),
				'not_found_in_trash' => __( 'No products in the bin.', 'fw' ),
				'all_items'          => __( 'Products', 'fw' ),
				'archives'           => __( 'Shop', 'fw' ),
				'featured_image'     => __( 'Main picture', 'fw' ),
				'set_featured_image' => __( 'Choose the main picture', 'fw' ),
			),
			'public'       => true,
			'show_in_menu' => 'fw-shop',
			'show_in_rest' => true,
			'menu_icon'    => 'dashicons-cart',
			'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'page-attributes' ),
			'has_archive'  => $s['shop_base'],
			'rewrite'      => array( 'slug' => $s['product_base'], 'with_front' => false ),
			'taxonomies'   => array( self::CATEGORY, self::TAG ),
		) );
		register_taxonomy( self::CATEGORY, self::POST_TYPE, array(
			'labels'            => array(
				'name'          => __( 'Product categories', 'fw' ),
				'singular_name' => __( 'Product category', 'fw' ),
				'menu_name'     => __( 'Categories', 'fw' ),
				'all_items'     => __( 'All categories', 'fw' ),
				'add_new_item'  => __( 'Add category', 'fw' ),
				'edit_item'     => __( 'Edit category', 'fw' ),
				'search_items'  => __( 'Search categories', 'fw' ),
			),
			'hierarchical'      => true,
			'public'            => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'rewrite'           => array( 'slug' => $s['category_base'], 'with_front' => false, 'hierarchical' => true ),
		) );
		register_taxonomy( self::TAG, self::POST_TYPE, array(
			'labels'            => array(
				'name'          => __( 'Product tags', 'fw' ),
				'singular_name' => __( 'Product tag', 'fw' ),
				'menu_name'     => __( 'Tags', 'fw' ),
				'add_new_item'  => __( 'Add tag', 'fw' ),
			),
			'hierarchical'      => false,
			'public'            => true,
			'show_in_rest'      => true,
			'show_admin_column' => false,
			'rewrite'           => array( 'slug' => $s['product_base'] . '-tag', 'with_front' => false ),
		) );
	}

	/**
	 * @internal New addresses only work after WordPress rebuilds its rules: after the shop's
	 * settings are saved, and once whenever the shop's version or its addresses change (a new
	 * install, an update, or WooCommerce switched on or off, which moves the default bases).
	 */
	public static function _maybe_flush() {
		$s   = FW_Shop_Settings::all();
		$ext = function_exists( 'fw_ext' ) ? fw_ext( 'shop' ) : null;
		$sig = implode( '|', array( $ext ? $ext->manifest->get_version() : '', $s['shop_base'], $s['product_base'], $s['category_base'] ) );
		if ( get_option( 'fw_ext_shop_flush' ) || get_option( 'fw_ext_shop_rewrite_sig' ) !== $sig ) {
			delete_option( 'fw_ext_shop_flush' );
			update_option( 'fw_ext_shop_rewrite_sig', $sig, true );
			flush_rewrite_rules( false );
		}
	}

	/** @internal */
	public static function _schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 900, 'daily', self::CRON );
		}
	}

	/** @internal */
	public static function _deleted( $post_id ) {
		if ( self::POST_TYPE === get_post_type( $post_id ) ) {
			FW_Shop_Variants::delete_for_product( $post_id );
			unset( self::$cache[ (int) $post_id ] );
		}
	}

	/** @internal The shop page and category pages: the shop's page size and order. */
	public static function _archive_query( $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! ( $q->is_post_type_archive( self::POST_TYPE ) || $q->is_tax( array( self::CATEGORY, self::TAG ) ) ) ) {
			return;
		}
		$q->set( 'posts_per_page', (int) FW_Shop_Settings::get( 'per_page' ) );
		if ( ! $q->get( 'orderby' ) ) {
			$q->set( 'orderby', array( 'menu_order' => 'ASC', 'date' => 'DESC' ) );
		}
	}

	/* ------------------------------------------------------------------ Reading */

	/** @return array */
	public static function meta_defaults() {
		return array(
			'type'           => 'physical',
			'featured'       => 0,
			'options'        => array(),
			'gallery'        => array(),
			'manage_stock'   => 0,
			'low_stock'      => '',
			'backorders'     => 'no',
			'weight'         => '',
			'length'         => '',
			'width'          => '',
			'height'         => '',
			'sale_from'      => '',
			'sale_to'        => '',
			'price_hidden'   => 0,
			'files'          => array(),
			'download_limit' => 0,
			'download_days'  => 0,
			'addons'         => array(),
			'seats'          => array(),
		);
	}

	/**
	 * A product's own settings, without its variants (cheap).
	 *
	 * @param int $id
	 *
	 * @return array
	 */
	public static function meta( $id ) {
		$m = get_post_meta( (int) $id, self::META, true );
		return array_merge( self::meta_defaults(), is_array( $m ) ? array_intersect_key( $m, self::meta_defaults() ) : array() );
	}

	/** @return bool The product's sale dates include today (no dates = always). */
	public static function sale_runs( array $meta ) {
		$today = wp_date( 'Y-m-d' );
		return ( '' === $meta['sale_from'] || $today >= $meta['sale_from'] ) && ( '' === $meta['sale_to'] || $today <= $meta['sale_to'] );
	}

	/**
	 * One product, whole, with today's prices.
	 *
	 * @param int $id
	 *
	 * @return array|null Null when it is not a product.
	 */
	public static function get( $id ) {
		$id = (int) $id;
		if ( isset( self::$cache[ $id ] ) ) {
			return self::$cache[ $id ];
		}
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$meta     = self::meta( $id );
		$sale_on  = self::sale_runs( $meta );
		$variants = array();
		$rows     = FW_Shop_Variants::for_product( $id );
		FW_Shop_Stock::prime_held( wp_list_pluck( $rows, 'id' ) );
		foreach ( $rows as $v ) {
			$v['on_sale']   = $sale_on && null !== $v['sale_price'] && $v['sale_price'] < $v['price'];
			$v['current']   = $v['on_sale'] ? $v['sale_price'] : $v['price'];
			$v['available'] = FW_Shop_Stock::available( $v, $meta );
			$v['status']    = FW_Shop_Stock::status( $v, $meta );
			$v['label']     = FW_Shop_Variants::label( $v );
			$variants[]     = $v;
		}
		$live   = array_values( array_filter( $variants, function ( $v ) {
			return $v['enabled'];
		} ) );
		$prices = wp_list_pluck( $live, 'current' );
		$terms  = function ( $tax ) use ( $id ) {
			$t = get_the_terms( $id, $tax );
			return is_array( $t ) ? array_values( $t ) : array();
		};
		$p = array_merge( $meta, array(
			'id'          => $id,
			'title'       => get_the_title( $post ),
			'slug'        => '' !== $post->post_name ? $post->post_name : sanitize_title( $post->post_title ),
			'status'      => $post->post_status,
			'url'         => get_permalink( $post ),
			'excerpt'     => (string) $post->post_excerpt,
			'content'     => (string) $post->post_content,
			'image_id'    => (int) get_post_thumbnail_id( $id ),
			'featured'    => (bool) $meta['featured'],
			'variants'    => $variants,
			'has_options' => (bool) $meta['options'] && count( $live ) > 0 && ( count( $live ) > 1 || (bool) $live[0]['attrs'] ),
			'has_addons'  => (bool) $meta['addons'],
			'price_min'   => $prices ? (float) min( $prices ) : 0.0,
			'price_max'   => $prices ? (float) max( $prices ) : 0.0,
			'on_sale'     => (bool) array_filter( wp_list_pluck( $live, 'on_sale' ) ),
			'in_stock'    => (bool) array_filter( $live, function ( $v ) {
				return 'out' !== $v['status'];
			} ),
			'categories'  => $terms( self::CATEGORY ),
			'tags'        => $terms( self::TAG ),
		) );
		/**
		 * Filters a product as it is read.
		 *
		 * @param array $p
		 */
		$p                  = (array) apply_filters( 'unysonplus_shop_product', $p );
		self::$cache[ $id ] = $p;
		return $p;
	}

	/**
	 * The first variant a customer can pick: in stock if one is.
	 *
	 * @param array $product
	 *
	 * @return array|null
	 */
	public static function default_variant( array $product ) {
		$first = null;
		foreach ( $product['variants'] as $v ) {
			if ( ! $v['enabled'] ) {
				continue;
			}
			$first = $first ? $first : $v;
			if ( 'out' !== $v['status'] ) {
				return $v;
			}
		}
		return $first;
	}

	/**
	 * Find products.
	 *
	 * @param array $args category (slug|id|[]), tag, featured, on_sale, in_stock, ids [], search,
	 *                    orderby menu|date|title|price|price-desc|rand, per_page, page, status
	 *
	 * @return WP_Query
	 */
	public static function query( array $args = array() ) {
		$q = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => $args['status'] ?? 'publish',
			'posts_per_page' => isset( $args['per_page'] ) ? (int) $args['per_page'] : (int) FW_Shop_Settings::get( 'per_page' ),
			'paged'          => max( 1, (int) ( $args['page'] ?? 1 ) ),
			'tax_query'      => array(), // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_query'     => array(), // phpcs:ignore WordPress.DB.SlowDBQuery
		);
		foreach ( array( 'category' => self::CATEGORY, 'tag' => self::TAG ) as $key => $tax ) {
			$terms = array_filter( (array) ( $args[ $key ] ?? array() ) );
			if ( $terms ) {
				$ids            = array_filter( $terms, 'is_numeric' );
				$q['tax_query'][] = array( 'taxonomy' => $tax, 'field' => count( $ids ) === count( $terms ) ? 'term_id' : 'slug', 'terms' => array_values( $terms ) );
			}
		}
		foreach ( array( 'featured' => '_fw_shop_featured', 'on_sale' => '_fw_shop_on_sale' ) as $key => $meta ) {
			if ( ! empty( $args[ $key ] ) ) {
				$q['meta_query'][] = array( 'key' => $meta, 'value' => '1' );
			}
		}
		if ( ! empty( $args['in_stock'] ) ) {
			$q['meta_query'][] = array( 'key' => '_fw_shop_stock_status', 'value' => 'instock' );
		}
		if ( ! empty( $args['ids'] ) ) {
			$q['post__in'] = array_map( 'intval', (array) $args['ids'] );
			$q['orderby']  = 'post__in';
		}
		if ( isset( $args['search'] ) && '' !== trim( (string) $args['search'] ) ) {
			$q['s'] = (string) $args['search'];
		}
		switch ( (string) ( $args['orderby'] ?? ( empty( $args['ids'] ) ? 'menu' : '' ) ) ) {
			case 'date':
				$q['orderby'] = array( 'date' => 'DESC' );
				break;
			case 'title':
				$q['orderby'] = array( 'title' => 'ASC' );
				break;
			case 'price':
			case 'price-desc':
				$q['meta_key'] = '_fw_shop_price'; // phpcs:ignore WordPress.DB.SlowDBQuery
				$q['orderby']  = 'meta_value_num';
				$q['order']    = 'price' === $args['orderby'] ? 'ASC' : 'DESC';
				break;
			case 'rand':
				$q['orderby'] = 'rand';
				break;
			case 'menu':
				$q['orderby'] = array( 'menu_order' => 'ASC', 'date' => 'DESC' );
				break;
		}
		/**
		 * Filters the query for a list of products.
		 *
		 * @param array $q    WP_Query arguments.
		 * @param array $args
		 */
		return new WP_Query( (array) apply_filters( 'unysonplus_shop_products_query', $q, $args ) );
	}

	/**
	 * The product with this handle (its address name). A draft made in the editor has no address
	 * name yet: it is found by the one its title would give.
	 *
	 * @param string $handle
	 *
	 * @return int 0 when there is none.
	 */
	public static function find_by_handle( $handle ) {
		global $wpdb;
		$handle = sanitize_title( (string) $handle );
		if ( '' === $handle ) {
			return 0;
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_name = %s AND post_status NOT IN ('trash','auto-draft') ORDER BY ID ASC LIMIT 1", self::POST_TYPE, $handle ) );
		if ( $id ) {
			return $id;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_name = '' AND post_status NOT IN ('trash','auto-draft') ORDER BY ID ASC", self::POST_TYPE ) );
		foreach ( (array) $rows as $r ) {
			if ( sanitize_title( $r->post_title ) === $handle ) {
				return (int) $r->ID;
			}
		}
		return 0;
	}

	/* ------------------------------------------------------------------ Writing */

	/**
	 * Add a product.
	 *
	 * @param array $data title, and anything save() takes; status (default publish), slug, content, excerpt.
	 *
	 * @return int|WP_Error
	 */
	public static function create( array $data ) {
		$title = trim( (string) ( $data['title'] ?? '' ) );
		if ( '' === $title ) {
			return new WP_Error( 'fw_shop_product', __( 'A product needs a name.', 'fw' ) );
		}
		$id = wp_insert_post( array(
			'post_type'    => self::POST_TYPE,
			'post_title'   => $title,
			// A draft gets its address name too, so an export can name it and an import can find it again.
			'post_name'    => sanitize_title( '' !== (string) ( $data['slug'] ?? '' ) ? (string) $data['slug'] : $title ),
			'post_status'  => in_array( $data['status'] ?? '', array( 'publish', 'draft', 'private', 'pending' ), true ) ? $data['status'] : 'publish',
			'post_content' => (string) ( $data['content'] ?? '' ),
			'post_excerpt' => (string) ( $data['excerpt'] ?? '' ),
			'menu_order'   => (int) ( $data['order'] ?? 0 ),
		), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		unset( $data['title'], $data['content'], $data['excerpt'], $data['slug'], $data['status'] );
		self::save( $id, $data );
		return (int) $id;
	}

	/**
	 * Change a product. Only the keys given are touched.
	 *
	 * @param int   $id
	 * @param array $data Any meta key; title, content, excerpt, status, order; image_id; categories
	 *                    and tags (names, slugs or ids); variants [ … ] (see FW_Shop_Variants::sync);
	 *                    or, for a product without options: price, sale_price, sku, stock.
	 * @param string $stock_reason Why stock changes, for the history.
	 *
	 * @return true|WP_Error
	 */
	public static function save( $id, array $data, $stock_reason = 'adjust' ) {
		$id = (int) $id;
		if ( self::POST_TYPE !== get_post_type( $id ) ) {
			return new WP_Error( 'fw_shop_product', 'Not a product.' );
		}
		$post = array();
		foreach ( array( 'title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt', 'status' => 'post_status', 'order' => 'menu_order' ) as $k => $col ) {
			if ( isset( $data[ $k ] ) ) {
				$post[ $col ] = $data[ $k ];
			}
		}
		if ( $post ) {
			wp_update_post( array( 'ID' => $id ) + $post );
		}
		if ( isset( $data['image_id'] ) ) {
			(int) $data['image_id'] ? set_post_thumbnail( $id, (int) $data['image_id'] ) : delete_post_thumbnail( $id );
		}
		foreach ( array( 'categories' => self::CATEGORY, 'tags' => self::TAG ) as $k => $tax ) {
			if ( isset( $data[ $k ] ) ) {
				wp_set_object_terms( $id, self::term_ids( (array) $data[ $k ], $tax ), $tax );
			}
		}

		$meta = self::clean_meta( array_merge( self::meta( $id ), array_intersect_key( $data, self::meta_defaults() ) ) );
		update_post_meta( $id, self::META, $meta );

		if ( isset( $data['variants'] ) && is_array( $data['variants'] ) ) {
			FW_Shop_Variants::sync( $id, $data['variants'], $stock_reason );
		} elseif ( array_intersect_key( $data, array_flip( array( 'price', 'sale_price', 'sku', 'stock', 'weight' ) ) ) || ! FW_Shop_Variants::for_product( $id ) ) {
			// A product without options: its one variant.
			$one = FW_Shop_Variants::for_product( $id );
			$row = array( 'attrs' => array() ) + ( $one ? array( 'id' => $one[0]['id'] ) : array() );
			foreach ( array( 'price', 'sale_price', 'sku', 'stock' ) as $k ) {
				if ( array_key_exists( $k, $data ) ) {
					$row[ $k ] = $data[ $k ];
				}
			}
			if ( ! $meta['options'] || ! $one ) {
				FW_Shop_Variants::sync( $id, array( $row ), $stock_reason );
			}
		}
		unset( self::$cache[ $id ] );
		self::refresh_mirrors( $id );
		/**
		 * Fires after a product was saved through the shop (the editor, an import, code).
		 *
		 * @param int $id
		 */
		do_action( 'unysonplus_shop_product_saved', $id );
		return true;
	}

	/** Names, slugs or ids → term ids (a name that does not exist yet is added). */
	private static function term_ids( array $terms, $tax ) {
		$ids = array();
		foreach ( $terms as $t ) {
			if ( is_numeric( $t ) ) {
				$ids[] = (int) $t;
				continue;
			}
			$t = trim( (string) $t );
			if ( '' === $t ) {
				continue;
			}
			$found = get_term_by( 'slug', sanitize_title( $t ), $tax );
			$found = $found ? $found : get_term_by( 'name', $t, $tax );
			if ( ! $found ) {
				$new   = wp_insert_term( $t, $tax );
				$found = is_wp_error( $new ) ? null : get_term( $new['term_id'], $tax );
			}
			if ( $found ) {
				$ids[] = (int) $found->term_id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/** @return array The meta, cleaned. */
	public static function clean_meta( array $m ) {
		$out             = self::meta_defaults();
		$out['type']     = in_array( $m['type'] ?? '', self::TYPES, true ) ? $m['type'] : 'physical';
		$out['featured'] = empty( $m['featured'] ) ? 0 : 1;
		foreach ( (array) ( $m['options'] ?? array() ) as $o ) {
			$name   = trim( wp_strip_all_tags( (string) ( $o['name'] ?? '' ) ) );
			$values = $o['values'] ?? array();
			$values = is_array( $values ) ? $values : preg_split( '/\s*[,\n]\s*/', (string) $values );
			$values = array_values( array_unique( array_filter( array_map( function ( $v ) {
				return trim( wp_strip_all_tags( (string) $v ) );
			}, $values ), 'strlen' ) ) );
			if ( '' === $name || ! $values ) {
				continue;
			}
			$colors = array();
			foreach ( (array) ( $o['colors'] ?? array() ) as $value => $hex ) {
				if ( in_array( (string) $value, $values, true ) && preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $hex ) ) {
					$colors[ (string) $value ] = strtolower( (string) $hex );
				}
			}
			$out['options'][] = array(
				'name'   => substr( $name, 0, 60 ),
				'values' => $values,
				'style'  => in_array( $o['style'] ?? '', array( 'buttons', 'swatch', 'select' ), true ) ? $o['style'] : 'buttons',
				'colors' => $colors,
			);
		}
		$out['gallery']      = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $m['gallery'] ?? array() ) ) ) ) );
		$out['manage_stock'] = empty( $m['manage_stock'] ) ? 0 : 1;
		$out['low_stock']    = isset( $m['low_stock'] ) && '' !== trim( (string) $m['low_stock'] ) && is_numeric( $m['low_stock'] ) ? max( 0, (int) $m['low_stock'] ) : '';
		$out['backorders']   = in_array( $m['backorders'] ?? '', array( 'no', 'notify', 'yes' ), true ) ? $m['backorders'] : 'no';
		foreach ( array( 'weight', 'length', 'width', 'height' ) as $k ) {
			$n         = FW_Shop_Settings::parse( $m[ $k ] ?? '' );
			$out[ $k ] = null !== $n && $n > 0 ? $n : '';
		}
		foreach ( array( 'sale_from', 'sale_to' ) as $k ) {
			$out[ $k ] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $m[ $k ] ?? '' ) ) ? (string) $m[ $k ] : '';
		}
		$out['price_hidden'] = empty( $m['price_hidden'] ) ? 0 : 1;
		foreach ( (array) ( $m['files'] ?? array() ) as $f ) {
			$name = trim( sanitize_text_field( (string) ( $f['name'] ?? '' ) ) );
			$path = (string) ( $f['path'] ?? '' );
			$url  = esc_url_raw( (string) ( $f['url'] ?? '' ) );
			if ( '' === $path && '' === $url ) {
				continue;
			}
			$out['files'][] = array(
				'key'  => preg_match( '/^[a-z0-9]{6,32}$/', (string) ( $f['key'] ?? '' ) ) ? (string) $f['key'] : strtolower( wp_generate_password( 12, false ) ),
				'name' => '' !== $name ? substr( $name, 0, 190 ) : basename( '' !== $path ? $path : (string) wp_parse_url( $url, PHP_URL_PATH ) ),
				'path' => ltrim( str_replace( array( '..', '\\' ), array( '', '/' ), $path ), '/' ),
				'url'  => $url,
			);
		}
		$out['download_limit'] = max( 0, (int) ( $m['download_limit'] ?? 0 ) );
		$out['download_days']  = max( 0, (int) ( $m['download_days'] ?? 0 ) );
		$out['addons']         = FW_Shop_Addons::clean( $m['addons'] ?? array() );
		$out['seats']          = class_exists( 'FW_Shop_Seats' ) && ! empty( $m['seats'] ) ? FW_Shop_Seats::clean( $m['seats'] ) : array();
		return $out;
	}

	/**
	 * Recompute the meta that lists are sorted and filtered by.
	 *
	 * @param int $id
	 */
	public static function refresh_mirrors( $id ) {
		$id = (int) $id;
		unset( self::$cache[ $id ] );
		FW_Shop_Variants::forget( $id );
		$p = self::get( $id );
		if ( ! $p ) {
			return;
		}
		$skus = array_filter( wp_list_pluck( $p['variants'], 'sku' ), 'strlen' );
		$set  = array(
			'_fw_shop_price'        => $p['price_min'],
			'_fw_shop_max_price'    => $p['price_max'],
			'_fw_shop_on_sale'      => $p['on_sale'] ? '1' : '0',
			'_fw_shop_stock_status' => $p['in_stock'] ? 'instock' : 'outofstock',
			'_fw_shop_featured'     => $p['featured'] ? '1' : '0',
			'_fw_shop_sku'          => implode( ' ', $skus ),
		);
		foreach ( $set as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
	}

	/** Daily: a sale that starts or ends today changes the lowest price and the "on sale" flag. */
	public static function refresh_sales() {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND ( meta_value LIKE %s OR meta_value LIKE %s )", self::META, '%"sale_from";s:10:%', '%"sale_to";s:10:%' ) );
		foreach ( (array) $ids as $id ) {
			self::refresh_mirrors( (int) $id );
		}
		return count( (array) $ids );
	}

	/** Forget what was read this request. */
	public static function forget( $id = 0 ) {
		if ( $id ) {
			unset( self::$cache[ (int) $id ] );
		} else {
			self::$cache = array();
		}
	}
}
