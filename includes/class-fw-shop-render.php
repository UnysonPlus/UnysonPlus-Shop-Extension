<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * What a visitor sees: the product card, the grid, the product page and its parts.
 *
 * Every surface (the shop page, category pages, the Products element, the product page) builds
 * from these methods, so a card looks the same wherever it appears.
 *
 *     echo FW_Shop_Render::grid( array( 'category' => 'mugs', 'per_page' => 6, 'columns' => 3 ) );
 *     echo FW_Shop_Render::price_html( $product );
 *     echo FW_Shop_Render::single( $product );
 *
 * The page never works a price out: the browser is given each variant's finished price text and
 * stock line, and only swaps them when an option is chosen.
 */
class FW_Shop_Render {

	public static function init() {
		add_filter( 'template_include', array( __CLASS__, '_template' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, '_register_assets' ), 5 );
		add_filter( 'get_the_archive_title', array( __CLASS__, '_archive_title' ), 20 );
		add_filter( 'post_type_archive_title', array( __CLASS__, '_post_type_title' ), 20, 2 );
	}

	/**
	 * @internal The shop page's heading (the shop_title setting), and a category page's plain name
	 * (no "Product category:" in front).
	 */
	public static function _post_type_title( $name, $post_type = '' ) {
		$own = trim( (string) FW_Shop_Settings::get( 'shop_title' ) );
		return FW_Shop_Products::POST_TYPE === $post_type && '' !== $own ? $own : $name;
	}

	/** @internal */
	public static function _archive_title( $title ) {
		if ( is_post_type_archive( FW_Shop_Products::POST_TYPE ) ) {
			$own = trim( (string) FW_Shop_Settings::get( 'shop_title' ) );
			return '' !== $own ? esc_html( $own ) : $title;
		}
		if ( is_tax( FW_Shop_Products::CATEGORY ) ) {
			return esc_html( single_term_title( '', false ) );
		}
		return $title;
	}

	/**
	 * The address of one of the shop's static files: its .min copy when there is one, the readable file under
	 * SCRIPT_DEBUG (or when no .min copy exists).
	 *
	 * @param string $rel Relative to the extension, e.g. '/static/js/shop.js'.
	 *
	 * @return string
	 */
	public static function uri( $rel ) {
		$ext = fw_ext( 'shop' );
		if ( ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ) {
			$min = preg_replace( '#\.(js|css)$#', '.min.$1', $rel );
			if ( $min !== $rel && file_exists( $ext->get_path( $min ) ) ) {
				return $ext->get_declared_URI( $min );
			}
		}
		return $ext->get_declared_URI( $rel );
	}

	/** @internal */
	public static function _register_assets() {
		$ext = fw_ext( 'shop' );
		$ver = $ext->manifest->get_version();
		wp_register_style( 'fw-shop', self::uri( '/static/css/shop.css' ), array(), $ver );
		wp_register_script( 'fw-shop', self::uri( '/static/js/shop.js' ), array(), $ver, true );
		if ( is_singular( FW_Shop_Products::POST_TYPE ) || is_post_type_archive( FW_Shop_Products::POST_TYPE ) || is_tax( array( FW_Shop_Products::CATEGORY, FW_Shop_Products::TAG ) ) ) {
			self::assets();
		}
	}

	/** Load the shop's stylesheet and script on this page. */
	public static function assets() {
		if ( ! wp_style_is( 'fw-shop', 'registered' ) ) {
			$ext = fw_ext( 'shop' );
			$ver = $ext->manifest->get_version();
			wp_register_style( 'fw-shop', self::uri( '/static/css/shop.css' ), array(), $ver );
			wp_register_script( 'fw-shop', self::uri( '/static/js/shop.js' ), array(), $ver, true );
		}
		wp_enqueue_style( 'fw-shop' );
		wp_enqueue_script( 'fw-shop' );
		// Much of the shop's markup arrives from the API or its scripts (the small cart, the Product
		// Form's box and states): keep its rules when the Asset Optimizer purges unused CSS.
		if ( ! has_filter( 'fw:ext:asset-optimizer:protected_classes', array( __CLASS__, '_protected' ) ) ) {
			add_filter( 'fw:ext:asset-optimizer:protected_classes', array( __CLASS__, '_protected' ) );
		}
		wp_localize_script( 'fw-shop', 'fwShop', array(
			'enquiry' => esc_url_raw( rest_url( 'fw-shop/v1/enquiry' ) ),
			'sending' => __( 'Sending…', 'fw' ),
			'failed'  => __( 'Your message could not be sent. Please try again.', 'fw' ),
			'choose'  => __( 'Please choose %s.', 'fw' ),
			'api'         => esc_url_raw( rest_url( 'fw-shop/v1/' ) ),
			'ajax'        => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
			'user'        => is_user_logged_in() ? 1 : 0,
			'placing'     => __( 'Placing your order…', 'fw' ),
			'requoted'    => __( 'The delivery and total have been updated for your address. Please check them and place your order again.', 'fw' ),
			'failedCart'  => __( 'That could not be added. Please try again.', 'fw' ),
			'added'       => __( 'Added', 'fw' ),
			'failedOrder' => __( 'Your order could not be placed. Please check your connection and try again.', 'fw' ),
		) );
	}

	/** @internal */
	public static function _protected( $classes ) {
		$classes   = is_array( $classes ) ? $classes : array();
		$classes[] = 'fw-shop';
		return $classes;
	}

	/**
	 * @internal The shop page, category pages and the product page, unless the theme has its own.
	 */
	public static function _template( $template ) {
		$ext  = fw_ext( 'shop' );
		$base = basename( (string) $template );
		if ( is_singular( FW_Shop_Products::POST_TYPE ) ) {
			if ( 'single-' . FW_Shop_Products::POST_TYPE . '.php' === $base ) {
				return $template;
			}
			// A product designed in the page builder is a page of its own: the theme shows it.
			if ( function_exists( 'unysonplus_is_page_builder_post' ) && unysonplus_is_page_builder_post() ) {
				return $template;
			}
			$view = $ext->locate_view_path( 'single' );
			return $view ? $view : $template;
		}
		if ( is_post_type_archive( FW_Shop_Products::POST_TYPE ) || is_tax( array( FW_Shop_Products::CATEGORY, FW_Shop_Products::TAG ) ) ) {
			if ( preg_match( '/^(archive-' . FW_Shop_Products::POST_TYPE . '|taxonomy-fw_product)/', $base ) ) {
				return $template;
			}
			$view = $ext->locate_view_path( 'archive' );
			return $view ? $view : $template;
		}
		return $template;
	}

	/* ------------------------------------------------------------------ Price and stock */

	/**
	 * A product's price as HTML: one price, a range, or the old and the new when it is on sale.
	 *
	 * @param array      $product FW_Shop_Products::get()
	 * @param array|null $variant One variant's price instead of the product's.
	 *
	 * @return string '' when prices are hidden and nothing stands in.
	 */
	public static function price_html( array $product, $variant = null ) {
		if ( ! FW_Shop_Catalog_Mode::shows_price( $product ) ) {
			$note = FW_Shop_Catalog_Mode::price_note( $product );
			return '' !== $note ? '<span class="fw-shop-price fw-shop-price--note">' . esc_html( $note ) . '</span>' : '';
		}
		$m = array( 'FW_Shop_Settings', 'money' );
		if ( $variant ) {
			$html = $variant['on_sale']
				? '<del><span class="screen-reader-text">' . esc_html__( 'Was', 'fw' ) . ' </span>' . esc_html( $m( $variant['price'] ) ) . '</del> <ins><span class="screen-reader-text">' . esc_html__( 'Now', 'fw' ) . ' </span>' . esc_html( $m( $variant['current'] ) ) . '</ins>'
				: esc_html( $m( $variant['current'] ) );
		} elseif ( $product['price_max'] > $product['price_min'] ) {
			/* translators: %s: the lowest price */
			$html = sprintf( esc_html__( 'From %s', 'fw' ), esc_html( $m( $product['price_min'] ) ) );
		} else {
			$one = FW_Shop_Products::default_variant( $product );
			return $one ? self::price_html( $product, $one ) : '';
		}
		/**
		 * Filters a price's HTML.
		 *
		 * @param string     $html
		 * @param array      $product
		 * @param array|null $variant
		 */
		return '<span class="fw-shop-price">' . apply_filters( 'unysonplus_shop_price_html', $html, $product, $variant ) . '</span>';
	}

	/** @return string "In stock", "Only 2 left", "Out of stock", "Available on backorder". */
	public static function stock_label( array $variant, array $product ) {
		switch ( $variant['status'] ) {
			case 'out':
				return __( 'Out of stock', 'fw' );
			case 'backorder':
				return 'notify' === $product['backorders'] ? __( 'Available on backorder', 'fw' ) : __( 'In stock', 'fw' );
			case 'low':
				return sprintf( _n( 'Only %d left', 'Only %d left', (int) $variant['available'], 'fw' ), (int) $variant['available'] );
		}
		return $product['manage_stock'] ? __( 'In stock', 'fw' ) : '';
	}

	/* ------------------------------------------------------------------ Card and grid */

	/**
	 * One product as a card.
	 *
	 * @param array $product
	 * @param array $args heading_tag (h3), show_price, show_category, show_excerpt, image_size, add_button
	 *                    (false; true puts "Add to cart" on products with nothing to choose, and "Choose
	 *                    options" on the rest), add_label, options_label
	 *
	 * @return string
	 */
	public static function card( array $product, array $args = array() ) {
		$args = array_merge( array( 'heading_tag' => 'h3', 'show_price' => true, 'show_category' => false, 'show_excerpt' => false, 'image_size' => 'medium_large', 'add_button' => false, 'add_label' => '', 'options_label' => '' ), $args );
		$tag  = in_array( $args['heading_tag'], array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p' ), true ) ? $args['heading_tag'] : 'h3';
		$img  = $product['image_id'] ? wp_get_attachment_image( $product['image_id'], $args['image_size'], false, array( 'loading' => 'lazy' ) ) : '';
		$flag = '';
		if ( ! $product['in_stock'] ) {
			$flag = '<span class="fw-shop-flag fw-shop-flag--out">' . esc_html__( 'Out of stock', 'fw' ) . '</span>';
		} elseif ( $product['on_sale'] && FW_Shop_Catalog_Mode::shows_price( $product ) ) {
			$flag = '<span class="fw-shop-flag fw-shop-flag--sale">' . esc_html__( 'Sale', 'fw' ) . '</span>';
		}
		$html  = '<article class="fw-shop-card">';
		$html .= '<a class="fw-shop-card__media" href="' . esc_url( $product['url'] ) . '" tabindex="-1" aria-hidden="true">' . ( '' !== $img ? $img : '<span class="fw-shop-card__noimage"></span>' ) . $flag . '</a>';
		$html .= '<div class="fw-shop-card__body">';
		if ( $args['show_category'] && $product['categories'] ) {
			$html .= '<p class="fw-shop-card__cat">' . esc_html( $product['categories'][0]->name ) . '</p>';
		}
		$html .= '<' . $tag . ' class="fw-shop-card__title"><a href="' . esc_url( $product['url'] ) . '">' . esc_html( $product['title'] ) . '</a></' . $tag . '>';
		if ( $args['show_excerpt'] && '' !== trim( $product['excerpt'] ) ) {
			$html .= '<p class="fw-shop-card__excerpt">' . esc_html( wp_trim_words( $product['excerpt'], 18 ) ) . '</p>';
		}
		if ( $args['show_price'] ) {
			$price = self::price_html( $product );
			$html .= '' !== $price ? '<p class="fw-shop-card__price">' . $price . '</p>' : '';
		}
		$html .= ! empty( $args['add_button'] ) ? self::card_button( $product, $args ) : '';
		$html .= '</div></article>';
		/**
		 * Filters a product card's HTML.
		 *
		 * @param string $html
		 * @param array  $product
		 * @param array  $args
		 */
		return (string) apply_filters( 'unysonplus_shop_card', $html, $product, $args );
	}

	/**
	 * A card's button: "Add to cart" for a product with nothing to choose (no options, no add-ons),
	 * "Choose options" (to its page) for the rest. Nothing while the shop is not selling, the price is
	 * hidden, or it is out of stock (the card's flag says so).
	 *
	 * @param array $product
	 * @param array $args add_label, options_label
	 *
	 * @return string
	 */
	public static function card_button( array $product, array $args = array() ) {
		if ( ! FW_Shop_Settings::selling() || ! FW_Shop_Catalog_Mode::shows_price( $product ) || ! $product['in_stock'] ) {
			return '';
		}
		$add  = '' !== trim( (string) ( $args['add_label'] ?? '' ) ) ? (string) $args['add_label'] : __( 'Add to cart', 'fw' );
		$pick = '' !== trim( (string) ( $args['options_label'] ?? '' ) ) ? (string) $args['options_label'] : __( 'Choose options', 'fw' );
		$v    = FW_Shop_Products::default_variant( $product );
		if ( $product['has_options'] || $product['has_addons'] || ! $v || 'out' === $v['status'] ) {
			/* translators: %s: product name */
			return '<p class="fw-shop-card__actions"><a class="btn btn-secondary-outline fw-shop-card__add" href="' . esc_url( $product['url'] ) . '" aria-label="' . esc_attr( sprintf( __( '%1$s: %2$s', 'fw' ), $pick, $product['title'] ) ) . '">' . esc_html( $pick ) . '</a></p>';
		}
		/* translators: 1: "Add to cart", 2: product name */
		return '<p class="fw-shop-card__actions"><button type="button" class="btn btn-primary fw-shop-card__add" data-fw-shop-card-add="' . (int) $v['id'] . '" data-label="' . esc_attr( $add ) . '" aria-label="' . esc_attr( sprintf( __( '%1$s: %2$s', 'fw' ), $add, $product['title'] ) ) . '">' . esc_html( $add ) . '</button>'
			. '<span class="fw-shop-card__note" role="status" aria-live="polite"></span></p>';
	}

	/**
	 * The opening tag of a grid of cards.
	 *
	 * @param int $columns 1-6
	 * @param int $phone   Products in a row on a phone: 1 or 2, never more than $columns.
	 *
	 * @return string
	 */
	public static function grid_open( $columns, $phone = 1 ) {
		$cols  = max( 1, min( 6, (int) $columns ) );
		$phone = max( 1, min( 2, $cols, (int) $phone ) );
		return '<div class="fw-shop-grid' . ( 2 === $phone ? ' fw-shop-grid--phone-2' : '' ) . '" style="--fw-shop-cols:' . $cols . '">';
	}

	/**
	 * A grid of products from a query of its own.
	 *
	 * @param array $args Everything FW_Shop_Products::query() takes, plus columns, phone_columns (1|2), pagination (bool)
	 *                    and the card() arguments.
	 *
	 * @return string '' when nothing matches.
	 */
	public static function grid( array $args = array() ) {
		$paged = ! empty( $args['pagination'] ) ? max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) ) : 1;
		$q     = FW_Shop_Products::query( array( 'page' => $paged ) + $args );
		if ( ! $q->have_posts() ) {
			return '';
		}
		self::assets();
		$html = self::grid_open( $args['columns'] ?? FW_Shop_Settings::get( 'columns' ), $args['phone_columns'] ?? FW_Shop_Settings::get( 'phone_columns' ) );
		foreach ( $q->posts as $post ) {
			$p     = FW_Shop_Products::get( $post->ID );
			$html .= $p ? self::card( $p, $args ) : '';
		}
		$html .= '</div>';
		if ( ! empty( $args['pagination'] ) && $q->max_num_pages > 1 ) {
			$links = paginate_links( array( 'total' => $q->max_num_pages, 'current' => $paged, 'mid_size' => 2, 'prev_text' => __( '&larr; Previous', 'fw' ), 'next_text' => __( 'Next &rarr;', 'fw' ) ) );
			$html .= $links ? '<nav class="fw-shop-pagination" aria-label="' . esc_attr__( 'Products', 'fw' ) . '">' . $links . '</nav>' : '';
		}
		return $html;
	}

	/** The category links above the shop page: real addresses, so they can be crawled. */
	public static function category_links() {
		$terms = get_terms( array( 'taxonomy' => FW_Shop_Products::CATEGORY, 'hide_empty' => true, 'parent' => 0 ) );
		if ( is_wp_error( $terms ) || ! $terms ) {
			return '';
		}
		$now  = is_tax( FW_Shop_Products::CATEGORY ) ? (int) get_queried_object_id() : 0;
		$html = '<nav class="fw-shop-cats" aria-label="' . esc_attr__( 'Product categories', 'fw' ) . '"><ul>';
		$html .= '<li><a href="' . esc_url( (string) get_post_type_archive_link( FW_Shop_Products::POST_TYPE ) ) . '"' . ( $now ? '' : ' aria-current="page"' ) . '>' . esc_html__( 'All', 'fw' ) . '</a></li>';
		foreach ( $terms as $t ) {
			$link  = get_term_link( $t );
			$html .= is_wp_error( $link ) ? '' : '<li><a href="' . esc_url( $link ) . '"' . ( $now === (int) $t->term_id ? ' aria-current="page"' : '' ) . '>' . esc_html( $t->name ) . '</a></li>';
		}
		return $html . '</ul></nav>';
	}

	/* ------------------------------------------------------------------ The product page */

	/**
	 * A product's pictures: the main one and its gallery, with every variant's own picture.
	 *
	 * @return array[] [ { id, thumb, large, full, alt } ] without repeats.
	 */
	public static function images( array $product ) {
		$ids = array_merge( array( $product['image_id'] ), $product['gallery'], wp_list_pluck( $product['variants'], 'image_id' ) );
		$out = array();
		foreach ( array_unique( array_filter( array_map( 'intval', $ids ) ) ) as $id ) {
			$large = wp_get_attachment_image_src( $id, 'large' );
			if ( ! $large ) {
				continue;
			}
			$thumb = wp_get_attachment_image_src( $id, 'thumbnail' );
			$full  = wp_get_attachment_image_src( $id, 'full' );
			$alt   = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
			$out[] = array( 'id' => $id, 'thumb' => $thumb ? $thumb[0] : $large[0], 'large' => $large[0], 'w' => (int) $large[1], 'h' => (int) $large[2], 'full' => $full ? $full[0] : $large[0], 'alt' => '' !== $alt ? $alt : $product['title'] );
		}
		return $out;
	}

	/**
	 * The product page's main block: pictures on one side; name, price, options, stock and the
	 * button on the other. The long description and the specifications are separate (below).
	 *
	 * @param array $product
	 * @param array $args heading_tag (h1)
	 *
	 * @return string
	 */
	public static function single( array $product, array $args = array() ) {
		self::assets();
		$tag     = in_array( $args['heading_tag'] ?? 'h1', array( 'h1', 'h2', 'h3' ), true ) ? ( $args['heading_tag'] ?? 'h1' ) : 'h1';
		$images  = self::images( $product );
		$first   = FW_Shop_Products::default_variant( $product );
		$shows   = FW_Shop_Catalog_Mode::shows_price( $product );
		$data    = array( 'id' => $product['id'], 'options' => wp_list_pluck( $product['options'], 'name' ), 'variants' => array() );
		foreach ( $product['variants'] as $v ) {
			if ( ! $v['enabled'] ) {
				continue;
			}
			$data['variants'][] = array(
				'id'     => $v['id'],
				'attrs'  => (object) $v['attrs'],
				'price'  => self::price_html( $product, $v ),
				'stock'  => self::stock_label( $v, $product ),
				'status' => $v['status'],
				'sku'    => $v['sku'],
				'image'  => $v['image_id'],
			);
		}

		$html = '<div class="fw-shop-product" data-fw-shop-product="' . esc_attr( wp_json_encode( $data ) ) . '">';

		/* Pictures */
		$html .= '<div class="fw-shop-gallery">';
		if ( $images ) {
			$i     = $images[0];
			$html .= '<a class="fw-shop-gallery__main" href="' . esc_url( $i['full'] ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $i['large'] ) . '" width="' . (int) $i['w'] . '" height="' . (int) $i['h'] . '" alt="' . esc_attr( $i['alt'] ) . '"></a>';
			if ( count( $images ) > 1 ) {
				$html .= '<ul class="fw-shop-gallery__thumbs">';
				foreach ( $images as $n => $i ) {
					$html .= '<li><button type="button" data-id="' . (int) $i['id'] . '" data-large="' . esc_url( $i['large'] ) . '" data-full="' . esc_url( $i['full'] ) . '" data-alt="' . esc_attr( $i['alt'] ) . '"' . ( 0 === $n ? ' aria-current="true"' : '' ) . '><img src="' . esc_url( $i['thumb'] ) . '" alt="' . esc_attr( sprintf( __( 'Picture %d', 'fw' ), $n + 1 ) ) . '" loading="lazy"></button></li>';
				}
				$html .= '</ul>';
			}
		} else {
			$html .= '<div class="fw-shop-gallery__main fw-shop-gallery__main--empty"></div>';
		}
		$html .= '</div>';

		/* Summary */
		$html .= '<div class="fw-shop-summary">';
		if ( $product['categories'] ) {
			$link  = get_term_link( $product['categories'][0] );
			$html .= '<p class="fw-shop-summary__cat">' . ( is_wp_error( $link ) ? esc_html( $product['categories'][0]->name ) : '<a href="' . esc_url( $link ) . '">' . esc_html( $product['categories'][0]->name ) . '</a>' ) . '</p>';
		}
		$html .= '<' . $tag . ' class="fw-shop-summary__title">' . esc_html( $product['title'] ) . '</' . $tag . '>';
		$price = $product['has_options'] && $product['price_max'] > $product['price_min'] && ! $first ? self::price_html( $product ) : self::price_html( $product, $shows ? $first : null );
		$html .= '<p class="fw-shop-summary__price" data-fw-shop-price aria-live="polite">' . $price . '</p>';
		if ( '' !== trim( $product['excerpt'] ) ) {
			$html .= '<div class="fw-shop-summary__excerpt">' . wp_kses_post( wpautop( $product['excerpt'] ) ) . '</div>';
		}

		/* Options */
		if ( $product['has_options'] ) {
			$html .= '<div class="fw-shop-options">';
			foreach ( $product['options'] as $n => $o ) {
				$name   = 'fw-shop-opt-' . $product['id'] . '-' . $n;
				$picked = $first ? (string) ( $first['attrs'][ $o['name'] ] ?? '' ) : '';
				if ( 'select' === $o['style'] ) {
					$html .= '<p class="fw-shop-option"><label for="' . esc_attr( $name ) . '">' . esc_html( $o['name'] ) . '</label> <select id="' . esc_attr( $name ) . '" data-fw-shop-option="' . esc_attr( $o['name'] ) . '">';
					foreach ( $o['values'] as $value ) {
						$html .= '<option value="' . esc_attr( $value ) . '"' . selected( $picked, $value, false ) . '>' . esc_html( $value ) . '</option>';
					}
					$html .= '</select></p>';
					continue;
				}
				$html .= '<fieldset class="fw-shop-option fw-shop-option--' . esc_attr( $o['style'] ) . '"><legend>' . esc_html( $o['name'] ) . '</legend><div class="fw-shop-option__values">';
				foreach ( $o['values'] as $k => $value ) {
					$id    = $name . '-' . $k;
					$color = 'swatch' === $o['style'] ? (string) ( $o['colors'][ $value ] ?? '' ) : '';
					$html .= '<span class="fw-shop-choice"><input type="radio" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" data-fw-shop-option="' . esc_attr( $o['name'] ) . '"' . checked( $picked, $value, false ) . '>';
					$html .= '<label for="' . esc_attr( $id ) . '"' . ( '' !== $color ? ' class="fw-shop-choice__swatch" style="--fw-shop-swatch:' . esc_attr( $color ) . '" title="' . esc_attr( $value ) . '"><span class="screen-reader-text">' . esc_html( $value ) . '</span>' : '>' . esc_html( $value ) ) . '</label></span>';
				}
				$html .= '</div></fieldset>';
			}
			$html .= '</div>';
		}

		$stock = $first ? self::stock_label( $first, $product ) : '';
		$html .= '<p class="fw-shop-summary__stock fw-shop-stock--' . esc_attr( $first ? $first['status'] : 'in' ) . '" data-fw-shop-stock aria-live="polite">' . esc_html( $stock ) . '</p>';

		/* The button */
		$html .= self::action( $product, $first );

		/* Small print */
		$meta = array();
		$sku  = $first ? $first['sku'] : '';
		$meta[] = '<span class="fw-shop-meta__sku"' . ( '' === $sku ? ' hidden' : '' ) . '>' . esc_html__( 'SKU:', 'fw' ) . ' <span data-fw-shop-sku>' . esc_html( $sku ) . '</span></span>';
		if ( $product['tags'] ) {
			$tags = array();
			foreach ( $product['tags'] as $t ) {
				$link   = get_term_link( $t );
				$tags[] = is_wp_error( $link ) ? esc_html( $t->name ) : '<a href="' . esc_url( $link ) . '">' . esc_html( $t->name ) . '</a>';
			}
			$meta[] = '<span class="fw-shop-meta__tags">' . esc_html__( 'Tags:', 'fw' ) . ' ' . implode( ', ', $tags ) . '</span>';
		}
		$html .= '<p class="fw-shop-meta">' . implode( ' ', $meta ) . '</p>';
		$html .= '</div></div>';
		/**
		 * Filters the product page's main block.
		 *
		 * @param string $html
		 * @param array  $product
		 */
		return (string) apply_filters( 'unysonplus_shop_single', $html, $product );
	}

	/**
	 * What the product page ends in. In catalog mode: the enquiry form, the owner's link, or nothing.
	 * (The cart's "Add to cart" replaces it when selling is on.)
	 *
	 * @param array      $product
	 * @param array|null $variant The variant shown first.
	 *
	 * @return string
	 */
	public static function action( array $product, $variant = null ) {
		/**
		 * Replace the product page's button (the cart does, when the shop sells). Return HTML to use it.
		 *
		 * @param string|null $html
		 * @param array       $product
		 * @param array|null  $variant
		 */
		$own = apply_filters( 'unysonplus_shop_product_action', null, $product, $variant );
		if ( is_string( $own ) ) {
			return $own;
		}
		$b = FW_Shop_Catalog_Mode::button( $product );
		if ( 'none' === $b['type'] ) {
			return '';
		}
		if ( 'link' === $b['type'] ) {
			return '<p class="fw-shop-action"><a class="btn btn-primary" href="' . esc_url( $b['url'] ) . '">' . esc_html( $b['label'] ) . '</a></p>';
		}
		$id   = 'fw-shop-enquiry-' . $product['id'];
		$user = wp_get_current_user();
		$f    = function ( $label, $name, $type, $value = '', $required = false, $auto = '' ) use ( $id ) {
			return '<p class="fw-shop-field"><label for="' . esc_attr( $id . '-' . $name ) . '">' . esc_html( $label ) . ( $required ? ' <span aria-hidden="true">*</span>' : '' ) . '</label>'
				. '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id . '-' . $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( $required ? ' required' : '' ) . ( '' !== $auto ? ' autocomplete="' . esc_attr( $auto ) . '"' : '' ) . '></p>';
		};
		$html  = '<p class="fw-shop-action"><button type="button" class="btn btn-primary" data-fw-shop-open="' . esc_attr( $id ) . '">' . esc_html( $b['label'] ) . '</button></p>';
		$html .= '<dialog class="fw-shop-dialog" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id ) . '-h">';
		$html .= '<form class="fw-shop-enquiry" method="post" novalidate data-fw-shop-enquiry>';
		$html .= '<h2 id="' . esc_attr( $id ) . '-h">' . esc_html( $b['label'] ) . '</h2>';
		$html .= '<p class="fw-shop-enquiry__item"><strong>' . esc_html( $product['title'] ) . '</strong> <span data-fw-shop-chosen>' . esc_html( $variant && '' !== $variant['label'] ? $variant['label'] : '' ) . '</span></p>';
		$html .= '<input type="hidden" name="product" value="' . (int) $product['id'] . '"><input type="hidden" name="variant" value="' . (int) ( $variant ? $variant['id'] : 0 ) . '"><input type="hidden" name="t" value="' . time() . '">';
		$html .= '<p class="fw-shop-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>';
		$html .= $f( __( 'Your name', 'fw' ), 'name', 'text', $user->ID ? $user->display_name : '', true, 'name' );
		$html .= $f( __( 'Email', 'fw' ), 'email', 'email', $user->ID ? $user->user_email : '', true, 'email' );
		$html .= $f( __( 'Phone (optional)', 'fw' ), 'phone', 'tel', '', false, 'tel' );
		$html .= '<p class="fw-shop-field fw-shop-field--qty"><label for="' . esc_attr( $id ) . '-qty">' . esc_html__( 'How many', 'fw' ) . '</label><input type="number" id="' . esc_attr( $id ) . '-qty" name="qty" value="1" min="1" step="1" inputmode="numeric"></p>';
		$html .= '<p class="fw-shop-field"><label for="' . esc_attr( $id ) . '-message">' . esc_html__( 'Your question (optional)', 'fw' ) . '</label><textarea id="' . esc_attr( $id ) . '-message" name="message" rows="4"></textarea></p>';
		$html .= '<p class="fw-shop-enquiry__result" role="status" aria-live="polite" tabindex="-1"></p>';
		$html .= '<p class="fw-shop-enquiry__buttons"><button type="submit" class="btn btn-primary">' . esc_html__( 'Send', 'fw' ) . '</button> <button type="button" class="btn btn-secondary" data-fw-shop-close>' . esc_html__( 'Close', 'fw' ) . '</button></p>';
		$html .= '</form></dialog>';
		return $html;
	}

	/**
	 * A product's extra fields as specification tables.
	 *
	 * @param int    $product_id
	 * @param string $heading_tag h2-h4
	 *
	 * @return string '' when there are none.
	 */
	public static function specs( $product_id, $heading_tag = 'h2' ) {
		$groups = FW_Shop_Fields::specs( $product_id );
		$meta   = FW_Shop_Products::meta( $product_id );
		$size   = array();
		if ( 'physical' === $meta['type'] ) {
			if ( '' !== $meta['weight'] ) {
				$size[] = array( 'label' => __( 'Weight', 'fw' ), 'html' => esc_html( rtrim( rtrim( number_format( (float) $meta['weight'], 3, '.', '' ), '0' ), '.' ) . ' ' . FW_Shop_Settings::get( 'weight_unit' ) ) );
			}
			$dims = array_filter( array( $meta['length'], $meta['width'], $meta['height'] ), 'strlen' );
			if ( 3 === count( $dims ) ) {
				$size[] = array( 'label' => __( 'Size', 'fw' ), 'html' => esc_html( implode( ' × ', array_map( function ( $d ) {
					return rtrim( rtrim( number_format( (float) $d, 2, '.', '' ), '0' ), '.' );
				}, $dims ) ) . ' ' . FW_Shop_Settings::get( 'size_unit' ) ) );
			}
		}
		if ( $size ) {
			$groups[] = array( 'title' => __( 'Shipping details', 'fw' ), 'rows' => $size );
		}
		if ( ! $groups ) {
			return '';
		}
		$tag  = in_array( $heading_tag, array( 'h2', 'h3', 'h4' ), true ) ? $heading_tag : 'h2';
		$html = '<div class="fw-shop-specs">';
		foreach ( $groups as $g ) {
			$html .= '' !== trim( (string) $g['title'] ) ? '<' . $tag . ' class="fw-shop-specs__title">' . esc_html( $g['title'] ) . '</' . $tag . '>' : '';
			$html .= '<table class="fw-shop-specs__table"><tbody>';
			foreach ( $g['rows'] as $r ) {
				$html .= '<tr><th scope="row">' . esc_html( $r['label'] ) . '</th><td>' . $r['html'] . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}
		return $html . '</div>';
	}

	/**
	 * Other products from the same categories.
	 *
	 * @param array $product
	 * @param int   $count
	 *
	 * @return string
	 */
	public static function related( array $product, $count = 4 ) {
		$cats = wp_list_pluck( $product['categories'], 'term_id' );
		if ( ! $cats ) {
			return '';
		}
		$q = FW_Shop_Products::query( array( 'category' => $cats, 'per_page' => $count + 1, 'orderby' => 'date' ) );
		$n = 0;
		$h = '';
		foreach ( $q->posts as $post ) {
			if ( (int) $post->ID === $product['id'] || $n >= $count ) {
				continue;
			}
			$p = FW_Shop_Products::get( $post->ID );
			if ( $p ) {
				$h .= self::card( $p, array( 'heading_tag' => 'h3' ) );
				$n++;
			}
		}
		return $n ? '<section class="fw-shop-related"><h2 class="fw-shop-related__title">' . esc_html__( 'You may also like', 'fw' ) . '</h2>' . self::grid_open( min( 4, max( 2, $n ) ) ) . $h . '</div></section>' : '';
	}
}
