<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Digital products: files nobody can reach by guessing an address, and the right to download them.
 *
 * FILES are kept in uploads/unysonplus/shop-files/, under random names, in a folder the web
 * server is told not to serve. They only ever leave through serve(), which checks a GRANT first.
 * A file can also be an address elsewhere (a big video on a file host): the customer is sent
 * there after the same check.
 *
 * A GRANT is one customer's right to one product's files (table fw_shop_downloads): how many
 * downloads, until when. The order that sells the product makes it (roadmap Phase 2); an owner
 * can also make one by hand.
 *
 *     $token = FW_Shop_Files::grant( $product_id, array( 'email' => 'a@b.c', 'ref' => 'S-1042' ) );
 *     foreach ( FW_Shop_Files::links( $token ) as $l ) { echo $l['name'], ' ', $l['url']; }
 */
class FW_Shop_Files {

	public static function init() {
		add_action( 'init', array( __CLASS__, '_serve' ), 1 );
		add_action( 'wp_ajax_fw_shop_upload_file', array( __CLASS__, '_upload' ) );
	}

	/**
	 * The protected folder (made on first use).
	 *
	 * @return string Its path, no trailing slash.
	 */
	public static function dir() {
		$base = function_exists( 'fw_upw_uploads_dir' )
			? fw_upw_uploads_dir( 'shop-files' )['path']
			: trailingslashit( wp_upload_dir()['basedir'] ) . 'unysonplus/shop-files';
		if ( ! is_dir( $base ) ) {
			wp_mkdir_p( $base );
		}
		if ( is_dir( $base ) && ! file_exists( $base . '/.htaccess' ) ) {
			// phpcs:disable WordPress.WP.AlternativeFunctions
			file_put_contents( $base . '/.htaccess', "# Files are served by the shop after it checks who is asking.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
			file_put_contents( $base . '/index.php', "<?php // Silence is golden.\n" );
			// phpcs:enable
		}
		return $base;
	}

	/**
	 * Keep an uploaded file in the protected folder.
	 *
	 * @param array $file One entry of $_FILES.
	 *
	 * @return array|WP_Error { key, name, path, url: '' }
	 */
	public static function store( array $file ) {
		if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'fw_shop_file', __( 'The file did not arrive. It may be larger than this server allows.', 'fw' ) );
		}
		$name = sanitize_file_name( (string) $file['name'] );
		$type = wp_check_filetype( $name );
		if ( empty( $type['ext'] ) ) {
			return new WP_Error( 'fw_shop_file', __( 'This kind of file is not allowed on this site.', 'fw' ) );
		}
		$key  = strtolower( wp_generate_password( 12, false ) );
		$path = $key . '-' . strtolower( wp_generate_password( 20, false ) ) . '.' . $type['ext'];
		if ( ! @move_uploaded_file( $file['tmp_name'], self::dir() . '/' . $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, Generic.PHP.ForbiddenFunctions
			return new WP_Error( 'fw_shop_file', __( 'The file could not be saved on this server.', 'fw' ) );
		}
		return array( 'key' => $key, 'name' => $name, 'path' => $path, 'url' => '' );
	}

	/** @internal The product editor's upload. */
	public static function _upload() {
		check_ajax_referer( 'fw_shop_product', 'nonce' );
		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to upload files.', 'fw' ) ), 403 );
		}
		$r = self::store( isset( $_FILES['file'] ) ? $_FILES['file'] : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		is_wp_error( $r ) ? wp_send_json_error( array( 'message' => $r->get_error_message() ) ) : wp_send_json_success( $r );
	}

	/* ------------------------------------------------------------------ Grants */

	/**
	 * Give someone the right to download a product's files.
	 *
	 * @param int   $product_id
	 * @param array $who email, user_id, ref (an order number); max_downloads and days override the product's.
	 *
	 * @return string|WP_Error The grant's token.
	 */
	public static function grant( $product_id, array $who = array() ) {
		global $wpdb;
		$meta = FW_Shop_Products::meta( $product_id );
		if ( FW_Shop_Products::POST_TYPE !== get_post_type( $product_id ) || ! $meta['files'] ) {
			return new WP_Error( 'fw_shop_file', __( 'This product has no files to download.', 'fw' ) );
		}
		$days  = isset( $who['days'] ) ? (int) $who['days'] : (int) $meta['download_days'];
		$token = strtolower( wp_generate_password( 40, false ) );
		$now   = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
		$ok    = $wpdb->insert( FW_Shop_Installer::table( 'downloads' ), array(
			'product_id'    => (int) $product_id,
			'token'         => $token,
			'email'         => sanitize_email( (string) ( $who['email'] ?? '' ) ),
			'user_id'       => max( 0, (int) ( $who['user_id'] ?? 0 ) ),
			'ref'           => substr( sanitize_text_field( (string) ( $who['ref'] ?? '' ) ), 0, 60 ),
			'max_downloads' => max( 0, isset( $who['max_downloads'] ) ? (int) $who['max_downloads'] : (int) $meta['download_limit'] ),
			'expires_at'    => $days > 0 ? gmdate( 'Y-m-d H:i:s', $now + $days * DAY_IN_SECONDS ) : null,
			'created_at'    => gmdate( 'Y-m-d H:i:s', $now ),
		) );
		return $ok ? $token : new WP_Error( 'fw_shop_file', 'Could not save the download.' );
	}

	/** @return array|null { id, product_id, token, email, user_id, ref, max_downloads, used, expires_at, revoked } */
	public static function get_grant( $token ) {
		global $wpdb;
		$token = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $token ) );
		if ( '' === $token ) {
			return null;
		}
		$t   = FW_Shop_Installer::table( 'downloads' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE token = %s", $token ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $row ) {
			return null;
		}
		foreach ( array( 'id', 'product_id', 'user_id', 'max_downloads', 'used', 'revoked' ) as $k ) {
			$row[ $k ] = (int) $row[ $k ];
		}
		return $row;
	}

	/**
	 * @param array $grant
	 *
	 * @return true|WP_Error Why it cannot be used, in words for the customer.
	 */
	public static function usable( array $grant ) {
		if ( $grant['revoked'] ) {
			return new WP_Error( 'fw_shop_file', __( 'This download link has been switched off.', 'fw' ) );
		}
		if ( $grant['expires_at'] && strtotime( $grant['expires_at'] ) < current_time( 'timestamp' ) ) { // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp
			return new WP_Error( 'fw_shop_file', __( 'This download link has expired.', 'fw' ) );
		}
		if ( $grant['max_downloads'] && $grant['used'] >= $grant['max_downloads'] ) {
			return new WP_Error( 'fw_shop_file', __( 'This download link has been used as many times as it allows.', 'fw' ) );
		}
		return true;
	}

	/** Switch a grant off (an order was refunded). */
	public static function revoke( $token ) {
		global $wpdb;
		return (bool) $wpdb->update( FW_Shop_Installer::table( 'downloads' ), array( 'revoked' => 1 ), array( 'token' => (string) $token ) );
	}

	/**
	 * The links of a grant, one per file.
	 *
	 * @param string $token
	 *
	 * @return array[] { name, url }
	 */
	public static function links( $token ) {
		$grant = self::get_grant( $token );
		$out   = array();
		foreach ( $grant ? FW_Shop_Products::meta( $grant['product_id'] )['files'] : array() as $f ) {
			$out[] = array( 'name' => $f['name'], 'url' => add_query_arg( array( 'fw_shop_download' => $grant['token'], 'f' => $f['key'] ), home_url( '/' ) ) );
		}
		return $out;
	}

	/**
	 * @internal ?fw_shop_download=TOKEN&f=FILEKEY
	 */
	public static function _serve() {
		if ( empty( $_GET['fw_shop_download'] ) || empty( $_GET['f'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$grant = self::get_grant( sanitize_text_field( wp_unslash( $_GET['fw_shop_download'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$key   = sanitize_key( wp_unslash( $_GET['f'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$ok    = $grant ? self::usable( $grant ) : new WP_Error( 'fw_shop_file', __( 'This download link is not valid.', 'fw' ) );
		$file  = null;
		foreach ( $grant ? FW_Shop_Products::meta( $grant['product_id'] )['files'] : array() as $f ) {
			if ( $f['key'] === $key ) {
				$file = $f;
			}
		}
		if ( true === $ok && ! $file ) {
			$ok = new WP_Error( 'fw_shop_file', __( 'That file is no longer part of this product.', 'fw' ) );
		}
		$full = $file && '' !== $file['path'] ? self::dir() . '/' . $file['path'] : '';
		if ( true === $ok && '' !== $full && ! is_file( $full ) ) {
			$ok = new WP_Error( 'fw_shop_file', __( 'The file is missing on the server. Please contact us.', 'fw' ) );
		}
		if ( is_wp_error( $ok ) ) {
			wp_die( esc_html( $ok->get_error_message() ), esc_html__( 'Download', 'fw' ), array( 'response' => 403 ) );
		}
		global $wpdb;
		$t = FW_Shop_Installer::table( 'downloads' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET used = used + 1 WHERE id = %d", $grant['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		/**
		 * Fires when a customer downloads a file.
		 *
		 * @param array $grant
		 * @param array $file { key, name, path, url }
		 */
		do_action( 'unysonplus_shop_downloaded', $grant, $file );
		if ( '' === $full ) {
			wp_redirect( $file['url'] ); // phpcs:ignore WordPress.Security.SafeRedirect -- the owner's own file host
			exit;
		}
		nocache_headers();
		$type = wp_check_filetype( $file['name'] );
		header( 'Content-Type: ' . ( $type['type'] ? $type['type'] : 'application/octet-stream' ) );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $file['name'] ) . '"' );
		header( 'Content-Length: ' . filesize( $full ) );
		header( 'X-Robots-Tag: noindex, nofollow' );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $full ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
