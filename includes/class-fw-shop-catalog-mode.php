<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Catalog mode: a shop that shows products without selling them.
 *
 * Until selling is switched on (FW_Shop_Settings::selling()), every product page ends in the
 * shop's BUTTON instead of "Add to cart":
 *
 *   enquiry   a short form on the product ("Ask about this product"); what is sent is kept in
 *             Shop → Enquiries, emailed to the owner, and added to the CRM when it is active
 *   link      the owner's own address (a contact page, WhatsApp, a phone number)
 *   none      nothing
 *
 * and PRICES are shown to everyone, to nobody, or only to people who are logged in. No cart, no
 * checkout and no payment code is loaded: nothing here touches the Payments extension.
 *
 *     $b = FW_Shop_Catalog_Mode::button( $product );   // { type, label, url }
 *     if ( FW_Shop_Catalog_Mode::shows_price( $product ) ) { … }
 *
 * REST: POST /wp-json/fw-shop/v1/enquiry { product, variant?, qty?, name, email, phone?, message? }
 */
class FW_Shop_Catalog_Mode {

	const STATUSES = array( 'new', 'answered', 'closed' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, '_routes' ) );
	}

	/**
	 * @param array $product FW_Shop_Products::get()
	 *
	 * @return bool
	 */
	public static function shows_price( array $product ) {
		$show = (string) FW_Shop_Settings::get( 'show_prices' );
		$yes  = ! $product['price_hidden'] && ( 'yes' === $show || ( 'members' === $show && is_user_logged_in() ) );
		/**
		 * Filters whether a product's price is shown to the current visitor.
		 *
		 * @param bool  $yes
		 * @param array $product
		 */
		return (bool) apply_filters( 'unysonplus_shop_shows_price', $yes, $product );
	}

	/** @return string What stands in for a hidden price ('' = nothing). */
	public static function price_note( array $product ) {
		if ( 'members' === FW_Shop_Settings::get( 'show_prices' ) && ! is_user_logged_in() && ! $product['price_hidden'] ) {
			return __( 'Log in to see the price', 'fw' );
		}
		return 'none' === FW_Shop_Settings::get( 'button' ) ? '' : __( 'Price on request', 'fw' );
	}

	/**
	 * The button a product page ends in, in catalog mode.
	 *
	 * @param array $product
	 *
	 * @return array { type: enquiry|link|none, label, url }
	 */
	public static function button( array $product ) {
		$type  = (string) FW_Shop_Settings::get( 'button' );
		$label = trim( (string) FW_Shop_Settings::get( 'button_label' ) );
		$url   = (string) FW_Shop_Settings::get( 'button_link' );
		if ( 'link' === $type && '' === $url ) {
			$type = 'none';
		}
		if ( '' === $label ) {
			$label = 'link' === $type ? __( 'Contact us', 'fw' ) : ( self::shows_price( $product ) ? __( 'Ask about this product', 'fw' ) : __( 'Request a quote', 'fw' ) );
		}
		$b = array( 'type' => in_array( $type, array( 'enquiry', 'link', 'none' ), true ) ? $type : 'none', 'label' => $label, 'url' => 'link' === $type ? $url : '' );
		/**
		 * Filters the catalog-mode button of a product.
		 *
		 * @param array $b       { type, label, url }
		 * @param array $product
		 */
		return (array) apply_filters( 'unysonplus_shop_catalog_button', $b, $product );
	}

	/* ------------------------------------------------------------------ Enquiries */

	/** @return array status => label */
	public static function statuses() {
		return array( 'new' => __( 'New', 'fw' ), 'answered' => __( 'Answered', 'fw' ), 'closed' => __( 'Closed', 'fw' ) );
	}

	/**
	 * Take an enquiry: keep it, tell the owner, add it to the CRM.
	 *
	 * @param array $d product (id), variant (id)?, qty?, name, email, phone?, message?
	 *
	 * @return int|WP_Error The enquiry's id.
	 */
	public static function enquire( array $d ) {
		global $wpdb;
		$product = FW_Shop_Products::get( (int) ( $d['product'] ?? 0 ) );
		if ( ! $product || 'publish' !== $product['status'] ) {
			return new WP_Error( 'fw_shop_enquiry', __( 'That product is no longer available.', 'fw' ) );
		}
		$name  = trim( sanitize_text_field( (string) ( $d['name'] ?? '' ) ) );
		$email = sanitize_email( (string) ( $d['email'] ?? '' ) );
		if ( '' === $name ) {
			return new WP_Error( 'fw_shop_enquiry', __( 'Please tell us your name.', 'fw' ) );
		}
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'fw_shop_enquiry', __( 'Please give an email address we can answer.', 'fw' ) );
		}
		$variant = null;
		foreach ( $product['variants'] as $v ) {
			if ( $v['id'] === (int) ( $d['variant'] ?? 0 ) ) {
				$variant = $v;
			}
		}
		$item = $product['title'] . ( $variant && '' !== $variant['label'] ? ' (' . $variant['label'] . ')' : '' );
		$row  = array(
			'product_id' => $product['id'],
			'variant_id' => $variant ? $variant['id'] : 0,
			'item'       => substr( $item, 0, 255 ),
			'qty'        => max( 1, min( 100000, (int) ( $d['qty'] ?? 1 ) ) ),
			'name'       => substr( $name, 0, 190 ),
			'email'      => $email,
			'phone'      => substr( sanitize_text_field( (string) ( $d['phone'] ?? '' ) ), 0, 60 ),
			'message'    => substr( sanitize_textarea_field( (string) ( $d['message'] ?? '' ) ), 0, 5000 ),
			'status'     => 'new',
			'user_id'    => get_current_user_id(),
			'created_at' => current_time( 'mysql' ),
		);
		if ( ! $wpdb->insert( FW_Shop_Installer::table( 'enquiries' ), $row ) ) {
			return new WP_Error( 'fw_shop_enquiry', __( 'Your message could not be saved. Please try again.', 'fw' ) );
		}
		$id      = (int) $wpdb->insert_id;
		$enquiry = self::get( $id );
		self::to_crm( $enquiry, $product );
		self::mail( $enquiry, $product );
		/**
		 * Fires after a visitor asked about a product.
		 *
		 * @param array $enquiry
		 * @param array $product
		 */
		do_action( 'unysonplus_shop_enquiry', self::get( $id ), $product );
		return $id;
	}

	/** @return array|null */
	public static function get( $id ) {
		global $wpdb;
		$t   = FW_Shop_Installer::table( 'enquiries' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $row ? self::shape( $row ) : null;
	}

	/**
	 * @param array $args status, product_id, search, per_page, page
	 *
	 * @return array[] Newest first.
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		list( $where, $params ) = self::where( $args );
		$per      = max( 1, min( 500, (int) ( $args['per_page'] ?? 30 ) ) );
		$params[] = $per;
		$params[] = max( 0, ( (int) ( $args['page'] ?? 1 ) - 1 ) * $per );
		$t        = FW_Shop_Installer::table( 'enquiries' );
		$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array_map( array( __CLASS__, 'shape' ), (array) $rows );
	}

	/** @return int */
	public static function count( array $args = array() ) {
		global $wpdb;
		list( $where, $params ) = self::where( $args );
		$t   = FW_Shop_Installer::table( 'enquiries' );
		$sql = "SELECT COUNT(*) FROM {$t} WHERE {$where}";
		return (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_var( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	private static function where( array $args ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $args['status'] ) && in_array( $args['status'], self::STATUSES, true ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( ! empty( $args['product_id'] ) ) {
			$where[]  = 'product_id = %d';
			$params[] = (int) $args['product_id'];
		}
		if ( isset( $args['search'] ) && '' !== trim( (string) $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
			$where[]  = '(name LIKE %s OR email LIKE %s OR item LIKE %s OR message LIKE %s)';
			$params   = array_merge( $params, array( $like, $like, $like, $like ) );
		}
		return array( implode( ' AND ', $where ), $params );
	}

	private static function shape( array $row ) {
		foreach ( array( 'id', 'product_id', 'variant_id', 'qty', 'user_id', 'crm_contact' ) as $k ) {
			$row[ $k ] = (int) $row[ $k ];
		}
		return $row;
	}

	/** @return bool */
	public static function set_status( $id, $status ) {
		global $wpdb;
		return in_array( $status, self::STATUSES, true ) && false !== $wpdb->update( FW_Shop_Installer::table( 'enquiries' ), array( 'status' => $status ), array( 'id' => (int) $id ) );
	}

	/** @return bool */
	public static function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( FW_Shop_Installer::table( 'enquiries' ), array( 'id' => (int) $id ) );
	}

	/** The enquiry as a few lines of text. */
	public static function summary( array $e ) {
		$lines = array( sprintf( __( 'Product: %s', 'fw' ), $e['item'] ) );
		if ( $e['qty'] > 1 ) {
			$lines[] = sprintf( __( 'Quantity: %d', 'fw' ), $e['qty'] );
		}
		$lines[] = sprintf( __( 'From: %1$s <%2$s>', 'fw' ), $e['name'], $e['email'] );
		if ( '' !== $e['phone'] ) {
			$lines[] = sprintf( __( 'Phone: %s', 'fw' ), $e['phone'] );
		}
		if ( '' !== trim( (string) $e['message'] ) ) {
			$lines[] = '';
			$lines[] = (string) $e['message'];
		}
		return implode( "\n", $lines );
	}

	private static function mail( array $e, array $product ) {
		$to = trim( (string) FW_Shop_Settings::get( 'enquiry_email' ) );
		$to = '' !== $to ? $to : (string) get_option( 'admin_email' );
		$mail = array(
			'to'      => $to,
			'subject' => sprintf( __( 'Enquiry: %s', 'fw' ), $e['item'] ),
			'body'    => self::summary( $e ) . "\n\n" . sprintf( __( 'The product: %s', 'fw' ), $product['url'] ) . "\n" . sprintf( __( 'All enquiries: %s', 'fw' ), admin_url( 'admin.php?page=fw-shop-enquiries' ) ),
			'headers' => array( 'Reply-To: ' . $e['name'] . ' <' . $e['email'] . '>' ),
		);
		/** Filters the email the owner gets for an enquiry ({ to, subject, body, headers }); false sends nothing. */
		$mail = apply_filters( 'unysonplus_shop_enquiry_mail', $mail, $e, $product );
		if ( is_array( $mail ) && '' !== (string) $mail['to'] ) {
			wp_mail( $mail['to'], $mail['subject'], $mail['body'], $mail['headers'] ?? array() );
		}
	}

	/** The person becomes a CRM contact, and the enquiry a line on their timeline. */
	private static function to_crm( array $e, array $product ) {
		global $wpdb;
		if ( ! class_exists( 'FW_CRM_Contacts' ) || ! class_exists( 'FW_CRM_Subscribers' ) ) {
			return;
		}
		/** Whether shop enquiries go to the CRM. */
		if ( ! apply_filters( 'unysonplus_shop_enquiry_to_crm', true, $e ) ) {
			return;
		}
		try {
			$found = FW_CRM_Subscribers::find_by_email( FW_CRM_Subscribers::normalize_email( $e['email'] ) );
			$cid   = $found && empty( $found->deleted_at ) ? (int) $found->id : 0;
			if ( ! $cid ) {
				$parts = preg_split( '/\s+/', trim( $e['name'] ), 2 );
				$new   = FW_CRM_Contacts::create( array( 'email' => $e['email'], 'first_name' => (string) $parts[0], 'last_name' => (string) ( $parts[1] ?? '' ), 'phone' => $e['phone'], 'source' => 'shop' ) );
				$cid   = is_wp_error( $new ) ? 0 : (int) $new;
			}
			if ( ! $cid ) {
				return;
			}
			$wpdb->update( FW_Shop_Installer::table( 'enquiries' ), array( 'crm_contact' => $cid ), array( 'id' => $e['id'] ) );
			if ( class_exists( 'FW_CRM_Activity' ) ) {
				$body = '<p>' . nl2br( esc_html( self::summary( $e ) ) ) . '</p><p><a href="' . esc_url( $product['url'] ) . '">' . esc_html__( 'Open the product', 'fw' ) . '</a></p>';
				FW_CRM_Activity::log( 'contact', $cid, 'shop_enquiry', sprintf( __( 'Asked about %s', 'fw' ), $e['item'] ), array( 'body' => $body, 'actor_id' => 0, 'meta' => array( 'enquiry_id' => $e['id'], 'product_id' => $e['product_id'] ) ) );
			}
		} catch ( \Throwable $err ) {
			// The CRM is a bonus: an enquiry is never lost because of it.
			unset( $err );
		}
	}

	/* ------------------------------------------------------------------ REST */

	/** @internal */
	public static function _routes() {
		register_rest_route( 'fw-shop/v1', '/enquiry', array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => array( __CLASS__, '_rest_enquiry' ),
		) );
	}

	/** @internal */
	public static function _rest_enquiry( WP_REST_Request $r ) {
		$say = function ( $ok, $message, $status = 200 ) {
			return new WP_REST_Response( array( 'ok' => $ok, 'message' => $message ), $status );
		};
		// (A shop that sells still takes enquiries: for its "Price on request" products.)
		if ( 'enquiry' !== FW_Shop_Settings::get( 'button' ) ) {
			return $say( false, __( 'Enquiries are switched off.', 'fw' ), 403 );
		}
		// A field people never see and never fill; and a form sent within two seconds of being made.
		if ( '' !== trim( (string) $r->get_param( 'website' ) ) || ( (int) $r->get_param( 't' ) && time() - (int) $r->get_param( 't' ) < 2 ) ) {
			return $say( true, __( 'Thank you. We will be in touch soon.', 'fw' ) );
		}
		// A brake on bulk sending: 5 per address per 10 minutes.
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'x';
		$key = 'fw_shop_enq_' . md5( wp_salt( 'nonce' ) . $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= 5 && ! current_user_can( 'edit_posts' ) ) {
			return $say( false, __( 'Too many messages. Please wait a few minutes.', 'fw' ), 429 );
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		$id = self::enquire( array(
			'product' => $r->get_param( 'product' ),
			'variant' => $r->get_param( 'variant' ),
			'qty'     => $r->get_param( 'qty' ),
			'name'    => $r->get_param( 'name' ),
			'email'   => $r->get_param( 'email' ),
			'phone'   => $r->get_param( 'phone' ),
			'message' => $r->get_param( 'message' ),
		) );
		if ( is_wp_error( $id ) ) {
			return $say( false, $id->get_error_message(), 400 );
		}
		$note = trim( (string) FW_Shop_Settings::get( 'enquiry_note' ) );
		return $say( true, '' !== $note ? $note : __( 'Thank you. We will be in touch soon.', 'fw' ) );
	}
}
