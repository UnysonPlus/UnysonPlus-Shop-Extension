<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Import / Export, on one screen (Shop → Import / Export).
 *
 *   A spreadsheet (CSV)  one row per variant, for people: edit prices and stock in a spreadsheet
 *                        and bring them back. A product without options is one row.
 *   A Shop file (JSON)   everything: the settings, categories, every product with its options,
 *                        variants, pictures and extra fields. For moving a store between sites.
 *
 * What is exported imports back in unchanged: export → import → export gives the same file.
 * A product is recognised by its `product` handle (its slug), so importing twice changes
 * nothing the second time.
 *
 *     $rows = FW_Shop_Import_Export::csv_rows();            // [ header, row, row… ]
 *     $file = FW_Shop_Import_Export::export();              // the Shop file, as an array
 *     $r    = FW_Shop_Import_Export::import( $file, $dry ); // { created, updated, variants, errors[] }
 *     $r    = FW_Shop_Import_Export::import( FW_Shop_Import_Export::from_csv( $rows ), $dry );
 *
 * Not carried: files uploaded for digital products (they are protected and stay on the site
 * they were uploaded to; a file given as an address IS carried), and stock history.
 */
class FW_Shop_Import_Export {

	const FORMAT  = 'unysonplus-shop';
	const VERSION = 1;
	const PAGE    = 'fw-shop-import-export';

	const COLUMNS = array(
		'product', 'title', 'status', 'type', 'description', 'short_description', 'categories', 'tags', 'image', 'gallery',
		'featured', 'manage_stock', 'backorders', 'low_stock', 'weight', 'length', 'width', 'height', 'sale_from', 'sale_to', 'price_hidden',
		'option1_name', 'option1_value', 'option2_name', 'option2_value', 'option3_name', 'option3_value',
		'sku', 'price', 'sale_price', 'stock', 'variant_image', 'enabled',
	);

	public static function init() {
		add_action( 'admin_post_fw_shop_export', array( __CLASS__, '_export' ) );
		add_action( 'admin_post_fw_shop_import', array( __CLASS__, '_import' ) );
	}

	/* ------------------------------------------------------------------ Export */

	/**
	 * The Shop file.
	 *
	 * @return array { format, version, settings, categories, products }
	 */
	public static function export() {
		$cats = array();
		$all  = get_terms( array( 'taxonomy' => FW_Shop_Products::CATEGORY, 'hide_empty' => false, 'orderby' => 'term_id' ) );
		foreach ( is_wp_error( $all ) ? array() : $all as $t ) {
			$parent = $t->parent ? get_term( $t->parent, FW_Shop_Products::CATEGORY ) : null;
			$cats[] = array( 'slug' => $t->slug, 'name' => $t->name, 'parent' => $parent && ! is_wp_error( $parent ) ? $parent->slug : '', 'description' => (string) $t->description );
		}
		$products = array();
		foreach ( self::all_ids() as $id ) {
			$products[] = self::product_out( $id );
		}
		$settings = FW_Shop_Settings::all();
		unset( $settings['selling'] ); // switched on by hand, on each site
		return array( 'format' => self::FORMAT, 'version' => self::VERSION, 'settings' => $settings, 'categories' => $cats, 'products' => $products );
	}

	private static function all_ids() {
		return get_posts( array( 'post_type' => FW_Shop_Products::POST_TYPE, 'post_status' => array( 'publish', 'draft', 'private', 'pending' ), 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids' ) );
	}

	private static function url( $attachment_id ) {
		return $attachment_id ? (string) wp_get_attachment_url( (int) $attachment_id ) : '';
	}

	private static function product_out( $id ) {
		$p        = FW_Shop_Products::get( $id );
		$post     = get_post( $id );
		$variants = array();
		foreach ( $p['variants'] as $v ) {
			$variants[] = array(
				'attrs'      => (object) $v['attrs'],
				'sku'        => $v['sku'],
				'price'      => FW_Shop_Settings::plain( $v['price'] ),
				'sale_price' => null === $v['sale_price'] ? '' : FW_Shop_Settings::plain( $v['sale_price'] ),
				'stock'      => $v['stock'],
				'image'      => self::url( $v['image_id'] ),
				'weight'     => null === $v['weight'] ? '' : (string) (float) $v['weight'],
				'enabled'    => $v['enabled'],
			);
		}
		$files = array();
		foreach ( $p['files'] as $f ) {
			if ( '' !== $f['url'] ) {
				$files[] = array( 'name' => $f['name'], 'url' => $f['url'] );
			}
		}
		$fields = array();
		if ( function_exists( 'fw_get_db_post_option' ) ) {
			foreach ( FW_Shop_Fields::groups() as $g ) {
				foreach ( (array) ( $g['fields'] ?? array() ) as $f ) {
					$name = is_array( $f ) ? preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) ( $f['name'] ?? '' ) ) ) : '';
					$val  = '' !== $name ? fw_get_db_post_option( $id, $name, null ) : null;
					if ( null !== $val && '' !== $val && array() !== $val ) {
						$fields[ $name ] = $val;
					}
				}
			}
		}
		return array(
			'product'        => $p['slug'],
			'title'          => $p['title'],
			'status'         => $p['status'],
			'order'          => (int) $post->menu_order,
			'content'        => $p['content'],
			'excerpt'        => $p['excerpt'],
			'type'           => $p['type'],
			'featured'       => $p['featured'],
			'categories'     => wp_list_pluck( $p['categories'], 'slug' ),
			'tags'           => wp_list_pluck( $p['tags'], 'name' ),
			'image'          => self::url( $p['image_id'] ),
			'gallery'        => array_values( array_filter( array_map( array( __CLASS__, 'url' ), $p['gallery'] ) ) ),
			'options'        => $p['options'],
			'manage_stock'   => (bool) $p['manage_stock'],
			'low_stock'      => $p['low_stock'],
			'backorders'     => $p['backorders'],
			'weight'         => $p['weight'],
			'length'         => $p['length'],
			'width'          => $p['width'],
			'height'         => $p['height'],
			'sale_from'      => $p['sale_from'],
			'sale_to'        => $p['sale_to'],
			'price_hidden'   => (bool) $p['price_hidden'],
			'download_limit' => $p['download_limit'],
			'download_days'  => $p['download_days'],
			'files'          => $files,
			'variants'       => $variants,
			'addons'         => self::addons_out( $p['addons'] ),
			'seats'          => $p['seats'] ? $p['seats'] : (object) array(),
			'fields'         => (object) $fields,
		);
	}

	/**
	 * Add-ons as a file carries them: a picture by its address, and a stock link by the product's
	 * handle and the variant's SKU (or options), so it finds the same variant on another site.
	 */
	private static function addons_out( array $groups ) {
		foreach ( $groups as &$g ) {
			foreach ( $g['choices'] as &$c ) {
				$c['image'] = self::url( $c['image_id'] );
				$c['heap']  = ! empty( $c['heap_id'] ) ? self::url( $c['heap_id'] ) : '';
				$c['price'] = FW_Shop_Settings::plain( $c['price'] );
				$v          = $c['variant_id'] ? FW_Shop_Variants::get( $c['variant_id'] ) : null;
				$post       = $v ? get_post( $v['product_id'] ) : null;
				$c['stock'] = $post ? array( 'product' => $post->post_name, 'sku' => $v['sku'], 'attrs' => (object) $v['attrs'] ) : null;
				unset( $c['image_id'], $c['heap_id'], $c['variant_id'] );
			}
			unset( $c );
		}
		unset( $g );
		return $groups;
	}

	/** The other way: pictures and stock links found on this site. */
	private static function addons_in( $groups ) {
		$groups = is_array( $groups ) ? $groups : array();
		foreach ( $groups as &$g ) {
			if ( ! is_array( $g ) ) {
				continue;
			}
			foreach ( (array) ( $g['choices'] ?? array() ) as $i => $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				if ( isset( $c['image'] ) ) {
					$c['image_id'] = self::image_id( (string) $c['image'] );
				}
				$c['heap_id'] = ! empty( $c['heap'] ) ? self::image_id( (string) $c['heap'] ) : 0;
				unset( $c['heap'] );
				$c['variant_id'] = 0;
				$ref             = (array) ( $c['stock'] ?? array() );
				$pid             = ! empty( $ref['product'] ) ? FW_Shop_Products::find_by_handle( sanitize_title( (string) $ref['product'] ) ) : 0;
				foreach ( $pid ? FW_Shop_Variants::for_product( $pid ) : array() as $v ) {
					$sku = (string) ( $ref['sku'] ?? '' );
					if ( '' !== $sku ? $sku === $v['sku'] : (array) ( $ref['attrs'] ?? array() ) == $v['attrs'] ) {
						$c['variant_id'] = (int) $v['id'];
						break;
					}
				}
				$g['choices'][ $i ] = $c;
			}
		}
		unset( $g );
		return $groups;
	}

	/**
	 * The spreadsheet: a header row, then one row per variant.
	 *
	 * @return array[]
	 */
	public static function csv_rows() {
		$yn   = function ( $b ) {
			return $b ? 'yes' : 'no';
		};
		$rows = array( self::COLUMNS );
		foreach ( self::all_ids() as $id ) {
			$p = self::product_out( $id );
			foreach ( $p['variants'] as $n => $v ) {
				$first = 0 === $n;
				$attrs = (array) $v['attrs'];
				$row   = array(
					'product'           => $p['product'],
					'title'             => $first ? $p['title'] : '',
					'status'            => $first ? $p['status'] : '',
					'type'              => $first ? $p['type'] : '',
					'description'       => $first ? $p['content'] : '',
					'short_description' => $first ? $p['excerpt'] : '',
					'categories'        => $first ? implode( ' | ', $p['categories'] ) : '',
					'tags'              => $first ? implode( ' | ', $p['tags'] ) : '',
					'image'             => $first ? $p['image'] : '',
					'gallery'           => $first ? implode( ' | ', $p['gallery'] ) : '',
					'featured'          => $first ? $yn( $p['featured'] ) : '',
					'manage_stock'      => $first ? $yn( $p['manage_stock'] ) : '',
					'backorders'        => $first ? $p['backorders'] : '',
					'low_stock'         => $first ? (string) $p['low_stock'] : '',
					'weight'            => $first ? (string) $p['weight'] : '',
					'length'            => $first ? (string) $p['length'] : '',
					'width'             => $first ? (string) $p['width'] : '',
					'height'            => $first ? (string) $p['height'] : '',
					'sale_from'         => $first ? $p['sale_from'] : '',
					'sale_to'           => $first ? $p['sale_to'] : '',
					'price_hidden'      => $first ? $yn( $p['price_hidden'] ) : '',
					'sku'               => $v['sku'],
					'price'             => $v['price'],
					'sale_price'        => $v['sale_price'],
					'stock'             => (string) $v['stock'],
					'variant_image'     => $v['image'],
					'enabled'           => $yn( $v['enabled'] ),
				);
				$i = 1;
				foreach ( $p['options'] as $o ) {
					if ( $i > 3 ) {
						break;
					}
					$row[ 'option' . $i . '_name' ]  = $o['name'];
					$row[ 'option' . $i . '_value' ] = (string) ( $attrs[ $o['name'] ] ?? '' );
					$i++;
				}
				$line = array();
				foreach ( self::COLUMNS as $c ) {
					$line[] = (string) ( $row[ $c ] ?? '' );
				}
				$rows[] = $line;
			}
		}
		return $rows;
	}

	/* ------------------------------------------------------------------ Import */

	/**
	 * Turn spreadsheet rows into the shape import() takes.
	 *
	 * @param array[] $rows The first row is the header; columns may come in any order.
	 *
	 * @return array|WP_Error { products: [ … ] }
	 */
	public static function from_csv( array $rows ) {
		$head = array_map( function ( $h ) {
			return strtolower( trim( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $h ) ) );
		}, (array) array_shift( $rows ) );
		if ( ! in_array( 'product', $head, true ) && ! in_array( 'title', $head, true ) ) {
			return new WP_Error( 'fw_shop_import', __( 'This spreadsheet has no "product" or "title" column. Download the spreadsheet from this screen to see the columns.', 'fw' ) );
		}
		$yes = function ( $v ) {
			return in_array( strtolower( trim( (string) $v ) ), array( 'yes', 'y', '1', 'true' ), true );
		};
		$list = function ( $v ) {
			return array_values( array_filter( array_map( 'trim', explode( '|', (string) $v ) ), 'strlen' ) );
		};
		$products = array();
		foreach ( $rows as $line ) {
			if ( ! array_filter( (array) $line, 'strlen' ) ) {
				continue;
			}
			$r = array();
			foreach ( $head as $i => $h ) {
				// A cell made safe for spreadsheets on the way out ('=…) comes back as typed.
				$cell    = (string) ( $line[ $i ] ?? '' );
				$r[ $h ] = preg_match( "/^'[=+@\\-]/", $cell ) ? substr( $cell, 1 ) : $cell;
			}
			$handle = sanitize_title( '' !== trim( (string) ( $r['product'] ?? '' ) ) ? $r['product'] : (string) ( $r['title'] ?? '' ) );
			if ( '' === $handle ) {
				continue;
			}
			if ( ! isset( $products[ $handle ] ) ) {
				$products[ $handle ] = array( 'product' => $handle, 'variants' => array(), '_options' => array() );
			}
			$p = &$products[ $handle ];
			// Product columns: taken from whichever row has them (normally the first).
			$map = array( 'title' => 'title', 'status' => 'status', 'type' => 'type', 'description' => 'content', 'short_description' => 'excerpt', 'image' => 'image', 'backorders' => 'backorders', 'low_stock' => 'low_stock', 'weight' => 'weight', 'length' => 'length', 'width' => 'width', 'height' => 'height', 'sale_from' => 'sale_from', 'sale_to' => 'sale_to' );
			foreach ( $map as $col => $key ) {
				if ( isset( $r[ $col ] ) && '' !== trim( $r[ $col ] ) && ! isset( $p[ $key ] ) ) {
					$p[ $key ] = in_array( $col, array( 'description', 'short_description' ), true ) ? $r[ $col ] : trim( $r[ $col ] );
				}
			}
			foreach ( array( 'categories', 'tags', 'gallery' ) as $col ) {
				if ( isset( $r[ $col ] ) && '' !== trim( $r[ $col ] ) && ! isset( $p[ $col ] ) ) {
					$p[ $col ] = $list( $r[ $col ] );
				}
			}
			foreach ( array( 'featured', 'manage_stock', 'price_hidden' ) as $col ) {
				if ( isset( $r[ $col ] ) && '' !== trim( $r[ $col ] ) && ! isset( $p[ $col ] ) ) {
					$p[ $col ] = $yes( $r[ $col ] );
				}
			}
			$attrs = array();
			for ( $i = 1; $i <= 3; $i++ ) {
				$name  = trim( (string) ( $r[ 'option' . $i . '_name' ] ?? '' ) );
				$value = trim( (string) ( $r[ 'option' . $i . '_value' ] ?? '' ) );
				if ( '' !== $name && '' !== $value ) {
					$attrs[ $name ] = $value;
					if ( ! isset( $p['_options'][ $name ] ) ) {
						$p['_options'][ $name ] = array();
					}
					if ( ! in_array( $value, $p['_options'][ $name ], true ) ) {
						$p['_options'][ $name ][] = $value;
					}
				}
			}
			$v = array( 'attrs' => $attrs );
			foreach ( array( 'sku' => 'sku', 'price' => 'price', 'sale_price' => 'sale_price', 'stock' => 'stock', 'variant_image' => 'image' ) as $col => $key ) {
				if ( array_key_exists( $col, $r ) ) {
					$v[ $key ] = trim( $r[ $col ] );
				}
			}
			if ( isset( $r['enabled'] ) && '' !== trim( $r['enabled'] ) ) {
				$v['enabled'] = $yes( $r['enabled'] );
			}
			$p['variants'][] = $v;
			unset( $p );
		}
		foreach ( $products as &$p ) {
			$p['options'] = array();
			foreach ( $p['_options'] as $name => $values ) {
				$p['options'][] = array( 'name' => $name, 'values' => $values );
			}
			$p['_csv'] = true; // keep the styles and colours an existing product's options have
			unset( $p['_options'] );
		}
		return array( 'products' => array_values( $products ) );
	}

	/**
	 * Bring products in. Safe to run twice: a product is found again by its handle.
	 *
	 * @param array $package { settings?, categories?, products: [ … ] } (a Shop file, or from_csv())
	 * @param bool  $dry     Only say what would happen.
	 *
	 * @return array { created, updated, variants, categories, settings, errors: [ text ] }
	 */
	public static function import( array $package, $dry = false ) {
		$out = array( 'created' => 0, 'updated' => 0, 'variants' => 0, 'categories' => 0, 'settings' => false, 'errors' => array() );
		if ( isset( $package['format'] ) && self::FORMAT !== $package['format'] ) {
			$out['errors'][] = __( 'This is not a Shop file.', 'fw' );
			return $out;
		}
		if ( ! empty( $package['settings'] ) && is_array( $package['settings'] ) ) {
			$out['settings'] = true;
			if ( ! $dry ) {
				FW_Shop_Settings::save( $package['settings'] );
			}
		}
		foreach ( (array) ( $package['categories'] ?? array() ) as $c ) {
			$slug = sanitize_title( (string) ( $c['slug'] ?? '' ) );
			if ( '' === $slug || get_term_by( 'slug', $slug, FW_Shop_Products::CATEGORY ) ) {
				continue;
			}
			$out['categories']++;
			if ( $dry ) {
				continue;
			}
			$parent = '' !== (string) ( $c['parent'] ?? '' ) ? get_term_by( 'slug', sanitize_title( $c['parent'] ), FW_Shop_Products::CATEGORY ) : null;
			wp_insert_term( (string) ( $c['name'] ?? $slug ), FW_Shop_Products::CATEGORY, array( 'slug' => $slug, 'parent' => $parent ? (int) $parent->term_id : 0, 'description' => (string) ( $c['description'] ?? '' ) ) );
		}
		$addons = array(); // product id => groups, saved once every product exists (a box draws on the single buns)
		foreach ( (array) ( $package['products'] ?? array() ) as $n => $p ) {
			if ( ! is_array( $p ) ) {
				continue;
			}
			$handle = sanitize_title( '' !== (string) ( $p['product'] ?? '' ) ? $p['product'] : (string) ( $p['title'] ?? '' ) );
			if ( '' === $handle ) {
				$out['errors'][] = sprintf( __( 'Product %d has no name.', 'fw' ), $n + 1 );
				continue;
			}
			$id = FW_Shop_Products::find_by_handle( $handle );
			if ( ! $id && '' === trim( (string) ( $p['title'] ?? '' ) ) ) {
				$out['errors'][] = sprintf( __( '"%s" is new and has no title, so it was left out.', 'fw' ), $handle );
				continue;
			}
			$variants = array_values( array_filter( (array) ( $p['variants'] ?? array() ), 'is_array' ) );
			foreach ( $variants as $v ) {
				$price = FW_Shop_Settings::parse( $v['price'] ?? '' );
				if ( isset( $v['price'] ) && '' !== trim( (string) $v['price'] ) && ( null === $price || $price < 0 ) ) {
					$out['errors'][] = sprintf( __( '"%1$s": "%2$s" is not a price.', 'fw' ), $handle, (string) $v['price'] );
				}
			}
			$id ? $out['updated']++ : $out['created']++;
			$out['variants'] += count( $variants );
			if ( $dry ) {
				continue;
			}
			$data = array();
			foreach ( array( 'title', 'content', 'excerpt', 'order', 'type', 'featured', 'manage_stock', 'low_stock', 'backorders', 'weight', 'length', 'width', 'height', 'sale_from', 'sale_to', 'price_hidden', 'download_limit', 'download_days', 'categories', 'tags', 'seats' ) as $k ) {
				if ( array_key_exists( $k, $p ) ) {
					$data[ $k ] = $p[ $k ];
				}
			}
			if ( isset( $p['status'] ) && in_array( $p['status'], array( 'publish', 'draft', 'private', 'pending' ), true ) ) {
				$data['status'] = $p['status'];
			}
			if ( isset( $p['options'] ) && is_array( $p['options'] ) ) {
				$data['options'] = ! empty( $p['_csv'] ) && $id ? self::keep_styles( $p['options'], FW_Shop_Products::meta( $id )['options'] ) : $p['options'];
			}
			if ( array_key_exists( 'image', $p ) ) {
				$data['image_id'] = self::image_id( (string) $p['image'] );
			}
			if ( isset( $p['gallery'] ) && is_array( $p['gallery'] ) ) {
				$data['gallery'] = array_values( array_filter( array_map( array( __CLASS__, 'image_id' ), array_map( 'strval', $p['gallery'] ) ) ) );
			}
			if ( isset( $p['files'] ) && is_array( $p['files'] ) ) {
				// Files given as an address are carried; uploaded ones stay on the site they belong to.
				$keep = array_values( array_filter( $id ? FW_Shop_Products::meta( $id )['files'] : array(), function ( $f ) {
					return '' !== $f['path'];
				} ) );
				$data['files'] = array_merge( $keep, array_values( array_filter( $p['files'], function ( $f ) {
					return is_array( $f ) && ! empty( $f['url'] );
				} ) ) );
			}
			if ( $variants ) {
				foreach ( $variants as &$v ) {
					$v['attrs'] = (array) ( $v['attrs'] ?? array() );
					if ( array_key_exists( 'image', $v ) ) {
						$v['image_id'] = self::image_id( (string) $v['image'] );
					}
				}
				unset( $v );
				$data['variants'] = $variants;
			}
			if ( ! $id ) {
				$id = FW_Shop_Products::create( array( 'slug' => $handle ) + $data );
				if ( is_wp_error( $id ) ) {
					$out['errors'][] = $handle . ': ' . $id->get_error_message();
					$out['created']--;
					continue;
				}
				// create() saved it with the default reason; the stock it set is "first count" already.
			} else {
				FW_Shop_Products::save( $id, $data, 'import' );
			}
			if ( isset( $p['addons'] ) && is_array( $p['addons'] ) ) {
				$addons[ $id ] = $p['addons'];
			}
			if ( ! empty( $p['fields'] ) && function_exists( 'fw_set_db_post_option' ) ) {
				foreach ( (array) $p['fields'] as $name => $value ) {
					$name = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $name ) );
					if ( '' !== $name ) {
						fw_set_db_post_option( $id, $name, $value );
					}
				}
			}
		}
		foreach ( $addons as $id => $groups ) {
			FW_Shop_Products::save( $id, array( 'addons' => self::addons_in( $groups ) ), 'import' );
		}
		/**
		 * Fires after an import (not after a dry run).
		 *
		 * @param array $out
		 */
		if ( ! $dry ) {
			do_action( 'unysonplus_shop_imported', $out );
		}
		return $out;
	}

	/** A spreadsheet knows an option's name and values; keep the look the product already gave it. */
	private static function keep_styles( array $new, array $old ) {
		$by = array();
		foreach ( $old as $o ) {
			$by[ strtolower( $o['name'] ) ] = $o;
		}
		foreach ( $new as &$o ) {
			$was = $by[ strtolower( (string) $o['name'] ) ] ?? null;
			if ( $was ) {
				$o['style']  = $was['style'];
				$o['colors'] = $was['colors'];
			}
		}
		return $new;
	}

	/** @var array address => attachment id, for the request. */
	private static $images = array();

	/**
	 * The Media Library picture for an address: the one already here, or a copy fetched now.
	 *
	 * @param string $url
	 *
	 * @return int 0 when there is none.
	 */
	public static function image_id( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return 0;
		}
		if ( isset( self::$images[ $url ] ) ) {
			return self::$images[ $url ];
		}
		$id = (int) attachment_url_to_postid( $url );
		if ( ! $id ) {
			$map = (array) get_option( 'fw_ext_shop_import_images', array() );
			$id  = isset( $map[ $url ] ) && get_post( (int) $map[ $url ] ) ? (int) $map[ $url ] : 0;
			if ( ! $id && preg_match( '#^https?://#i', $url ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$tmp = download_url( $url, 30 );
				if ( ! is_wp_error( $tmp ) ) {
					$new = media_handle_sideload( array( 'name' => basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ), 'tmp_name' => $tmp ), 0 );
					if ( is_wp_error( $new ) ) {
						@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
					} else {
						$id          = (int) $new;
						$map[ $url ] = $id;
						update_option( 'fw_ext_shop_import_images', $map, false );
					}
				}
			}
		}
		self::$images[ $url ] = $id;
		return $id;
	}

	/* ------------------------------------------------------------------ The screen */

	/** @internal Rendered by FW_Shop_Admin. */
	public static function page() {
		if ( ! current_user_can( FW_Shop_Admin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fw' ) );
		}
		$report = get_transient( 'fw_shop_import_report_' . get_current_user_id() );
		delete_transient( 'fw_shop_import_report_' . get_current_user_id() );
		$count  = count( self::all_ids() );
		$export = function ( $format ) {
			return wp_nonce_url( add_query_arg( array( 'action' => 'fw_shop_export', 'format' => $format ), admin_url( 'admin-post.php' ) ), 'fw_shop_export' );
		};
		?>
		<div class="wrap fw-shop-admin">
			<h1><?php esc_html_e( 'Import / Export', 'fw' ); ?></h1>
			<?php if ( is_array( $report ) ) : ?>
				<div class="notice notice-<?php echo $report['errors'] ? 'warning' : 'success'; ?>">
					<p><strong><?php echo esc_html( $report['dry'] ? __( 'Nothing was changed. This is what the import would do:', 'fw' ) : __( 'Import finished.', 'fw' ) ); ?></strong></p>
					<p><?php echo esc_html( sprintf( __( '%1$d new products, %2$d changed, %3$d variants, %4$d new categories.', 'fw' ), $report['created'], $report['updated'], $report['variants'], $report['categories'] ) . ( $report['settings'] ? ' ' . __( 'The file also carries the shop settings.', 'fw' ) : '' ) ); ?></p>
					<?php if ( $report['errors'] ) : ?>
						<ul style="list-style:disc;margin-left:20px">
							<?php foreach ( array_slice( $report['errors'], 0, 30 ) as $e ) : ?><li><?php echo esc_html( $e ); ?></li><?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="fw-shop-panel">
				<h2><?php esc_html_e( 'Export', 'fw' ); ?></h2>
				<p><?php echo esc_html( sprintf( _n( '%d product in this shop.', '%d products in this shop.', $count, 'fw' ), $count ) ); ?></p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( $export( 'csv' ) ); ?>"><?php esc_html_e( 'Download the spreadsheet (CSV)', 'fw' ); ?></a>
					<a class="button" href="<?php echo esc_url( $export( 'json' ) ); ?>"><?php esc_html_e( 'Download the Shop file (JSON)', 'fw' ); ?></a>
				</p>
				<p class="description"><?php esc_html_e( 'The spreadsheet has one row per variant: change prices and stock in it and import it back. The Shop file holds everything (settings, categories, options, pictures, extra fields) and is for moving a shop to another site.', 'fw' ); ?></p>
			</div>

			<div class="fw-shop-panel">
				<h2><?php esc_html_e( 'Import', 'fw' ); ?></h2>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fw_shop_import">
					<?php wp_nonce_field( 'fw_shop_import' ); ?>
					<p><label for="fw-shop-import-file"><?php esc_html_e( 'A spreadsheet (.csv) or a Shop file (.json)', 'fw' ); ?></label><br>
						<input id="fw-shop-import-file" type="file" name="file" accept=".csv,.json,text/csv,application/json" required></p>
					<p><label><input type="checkbox" name="dry" value="1" checked> <?php esc_html_e( 'Only check the file and tell me what it would do', 'fw' ); ?></label></p>
					<p><button class="button button-primary"><?php esc_html_e( 'Import', 'fw' ); ?></button></p>
				</form>
				<p class="description"><?php esc_html_e( 'A product is recognised by its "product" column (its address name), so importing the same file twice changes nothing. Pictures are given as addresses: one that is already in the Media Library is reused, any other is copied in. Stock that changes is written to the stock history as "Import".', 'fw' ); ?></p>
			</div>
		</div>
		<?php
	}

	/** @internal */
	public static function _export() {
		if ( ! current_user_can( FW_Shop_Admin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fw' ) );
		}
		check_admin_referer( 'fw_shop_export' );
		$json = isset( $_GET['format'] ) && 'json' === $_GET['format'];
		nocache_headers();
		$name = 'shop-' . sanitize_title( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '-' . wp_date( 'Y-m-d' );
		if ( $json ) {
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $name . '.json"' );
			echo wp_json_encode( self::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '.csv"' );
		$fh = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $fh, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- so a spreadsheet reads accents
		foreach ( self::csv_rows() as $line ) {
			// A cell that starts like a formula is text, not something a spreadsheet should run.
			fputcsv( $fh, array_map( function ( $v ) {
				return preg_match( '/^[=+@\-]/', (string) $v ) && ! is_numeric( $v ) ? "'" . $v : $v;
			}, $line ) );
		}
		exit;
	}

	/** @internal */
	public static function _import() {
		if ( ! current_user_can( FW_Shop_Admin::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fw' ) );
		}
		check_admin_referer( 'fw_shop_import' );
		$dry  = ! empty( $_POST['dry'] );
		$file = isset( $_FILES['file'] ) ? $_FILES['file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$fail = function ( $message ) use ( $dry ) {
			set_transient( 'fw_shop_import_report_' . get_current_user_id(), array( 'dry' => $dry, 'created' => 0, 'updated' => 0, 'variants' => 0, 'categories' => 0, 'settings' => false, 'errors' => array( $message ) ), 300 );
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
			exit;
		};
		if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$fail( __( 'The file did not arrive. It may be larger than this server allows.', 'fw' ) );
		}
		$raw = (string) file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$pkg = null;
		if ( preg_match( '/\.json$/i', (string) $file['name'] ) || '{' === substr( ltrim( $raw ), 0, 1 ) ) {
			$pkg = json_decode( $raw, true );
			if ( ! is_array( $pkg ) ) {
				$fail( __( 'This file could not be read as a Shop file.', 'fw' ) );
			}
		} else {
			$rows = array();
			$fh   = fopen( $file['tmp_name'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			while ( $fh && false !== ( $line = fgetcsv( $fh ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
				$rows[] = $line;
			}
			$pkg = self::from_csv( $rows );
			if ( is_wp_error( $pkg ) ) {
				$fail( $pkg->get_error_message() );
			}
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$r        = self::import( $pkg, $dry );
		$r['dry'] = $dry;
		set_transient( 'fw_shop_import_report_' . get_current_user_id(), $r, 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}
}
