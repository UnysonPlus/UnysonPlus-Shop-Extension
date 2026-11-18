<?php if ( ! defined( 'FW' ) ) {
	die( 'Forbidden' );
}

/**
 * Extra product fields, from the Custom Fields extension.
 *
 * A Custom Fields group whose "Show on post types" includes Products puts its fields on the
 * product editor by itself (Custom Fields does that for any post type). This class is the other
 * half: it reads those fields back for a product as plain label / value pairs, so the product
 * page (and anything else) can show ingredients, materials or specifications without knowing
 * how each field type stores its value.
 *
 *     foreach ( FW_Shop_Fields::specs( $product_id ) as $group ) {
 *         // $group = { title, rows: [ { name, label, value (text), html, type } ] }
 *     }
 *
 * Without Custom Fields active there are simply no specs.
 */
class FW_Shop_Fields {

	/**
	 * The active field groups that are shown on products.
	 *
	 * @return array[] As Custom Fields stores them: { title, fields: [ { label, name, type, … } ], … }
	 */
	public static function groups() {
		$ext = function_exists( 'fw_ext' ) ? fw_ext( 'custom-fields' ) : null;
		if ( ! $ext || ! method_exists( $ext, 'get_field_groups' ) ) {
			return array();
		}
		$rows = array();
		foreach ( (array) $ext->get_field_groups() as $i => $g ) {
			if ( ! is_array( $g ) || ( array_key_exists( 'active', $g ) && ! $g['active'] ) ) {
				continue;
			}
			$where = $g['location'] ?? array();
			$where = array_map( 'sanitize_key', array_map( 'trim', is_array( $where ) ? array_map( 'strval', $where ) : explode( ',', (string) $where ) ) );
			if ( in_array( FW_Shop_Products::POST_TYPE, $where, true ) ) {
				$rows[] = array( 'order' => is_numeric( $g['menu_order'] ?? null ) ? (int) $g['menu_order'] : 0, 'i' => $i, 'group' => $g );
			}
		}
		usort( $rows, function ( $a, $b ) {
			return ( $a['order'] <=> $b['order'] ) ?: ( $a['i'] <=> $b['i'] );
		} );
		return wp_list_pluck( $rows, 'group' );
	}

	/**
	 * A product's extra fields that have a value, ready to show.
	 *
	 * @param int $product_id
	 *
	 * @return array[] [ { title, rows: [ { name, label, value, html, type } ] } ]
	 */
	public static function specs( $product_id ) {
		$out = array();
		if ( ! function_exists( 'fw_get_db_post_option' ) ) {
			return $out;
		}
		foreach ( self::groups() as $g ) {
			$rows = array();
			foreach ( (array) ( $g['fields'] ?? array() ) as $f ) {
				$name = is_array( $f ) ? preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) ( $f['name'] ?? '' ) ) ) : '';
				if ( '' === $name ) {
					continue;
				}
				$type  = (string) ( $f['type'] ?? 'text' );
				$value = fw_get_db_post_option( (int) $product_id, $name, null );
				$shown = self::show( $value, $type, $f );
				if ( '' === $shown['value'] && '' === $shown['html'] ) {
					continue;
				}
				$rows[] = array(
					'name'  => $name,
					'label' => (string) ( $f['label'] ?? $name ),
					'value' => $shown['value'],
					'html'  => '' !== $shown['html'] ? $shown['html'] : esc_html( $shown['value'] ),
					'type'  => $type,
				);
			}
			if ( $rows ) {
				$out[] = array( 'title' => (string) ( $g['display_title'] ?? '' ) !== '' ? (string) $g['display_title'] : (string) ( $g['title'] ?? '' ), 'rows' => $rows );
			}
		}
		/**
		 * Filters a product's extra fields before they are shown (hide one, add your own row).
		 *
		 * @param array[] $out
		 * @param int     $product_id
		 */
		return (array) apply_filters( 'unysonplus_shop_specs', $out, (int) $product_id );
	}

	/**
	 * One field's value as text (and as HTML when text is not enough).
	 *
	 * @return array { value: string, html: string }
	 */
	private static function show( $value, $type, array $field ) {
		$none = array( 'value' => '', 'html' => '' );
		if ( null === $value || '' === $value || array() === $value ) {
			return $none;
		}
		switch ( $type ) {
			case 'switch':
			case 'checkbox':
				$on = true === $value || 'yes' === $value || '1' === (string) $value || 'true' === $value;
				return array( 'value' => $on ? __( 'Yes', 'fw' ) : __( 'No', 'fw' ), 'html' => '' );

			case 'checkboxes':
				$picked = is_array( $value ) ? array_keys( array_filter( $value ) ) : array();
				return array( 'value' => implode( ', ', array_map( function ( $k ) use ( $field ) {
					return self::choice_label( $field, $k );
				}, $picked ) ), 'html' => '' );

			case 'select':
			case 'short-select':
			case 'radio':
			case 'image-choice':
				return is_scalar( $value ) ? array( 'value' => self::choice_label( $field, (string) $value ), 'html' => '' ) : $none;

			case 'wysiwyg':
				return is_string( $value ) ? array( 'value' => trim( wp_strip_all_tags( $value ) ), 'html' => wp_kses_post( wpautop( $value ) ) ) : $none;

			case 'textarea':
				return is_string( $value ) ? array( 'value' => trim( $value ), 'html' => nl2br( esc_html( trim( $value ) ) ) ) : $none;

			case 'url':
				return is_string( $value ) && '' !== trim( $value ) ? array( 'value' => trim( $value ), 'html' => '<a href="' . esc_url( $value ) . '">' . esc_html( preg_replace( '#^https?://#', '', untrailingslashit( trim( $value ) ) ) ) . '</a>' ) : $none;

			case 'email':
				return is_string( $value ) && is_email( trim( $value ) ) ? array( 'value' => trim( $value ), 'html' => '<a href="mailto:' . esc_attr( trim( $value ) ) . '">' . esc_html( trim( $value ) ) . '</a>' ) : $none;

			case 'image':
				$url = is_array( $value ) ? (string) ( $value['url'] ?? '' ) : '';
				$id  = is_array( $value ) ? (int) ( $value['attachment_id'] ?? 0 ) : 0;
				if ( '' === $url ) {
					return $none;
				}
				return array( 'value' => $url, 'html' => $id ? wp_get_attachment_image( $id, 'medium' ) : '<img src="' . esc_url( $url ) . '" alt="" loading="lazy">' );

			case 'file':
				$url = is_array( $value ) ? (string) ( $value['url'] ?? '' ) : '';
				return '' !== $url ? array( 'value' => $url, 'html' => '<a href="' . esc_url( $url ) . '">' . esc_html( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) . '</a>' ) : $none;

			case 'list':
				$items = is_array( $value ) ? array_filter( array_map( function ( $v ) {
					return is_scalar( $v ) ? trim( (string) $v ) : '';
				}, $value ), 'strlen' ) : array();
				return $items ? array( 'value' => implode( ', ', $items ), 'html' => '' ) : $none;

			case 'unit':
				if ( is_array( $value ) && isset( $value['value'] ) && '' !== (string) $value['value'] ) {
					return array( 'value' => trim( $value['value'] . ' ' . ( $value['unit'] ?? '' ) ), 'html' => '' );
				}
				return is_scalar( $value ) ? array( 'value' => (string) $value, 'html' => '' ) : $none;
		}
		// Text, number, date, time and anything else that is a plain value. Fields that need a
		// design of their own (a gallery, a map, a repeater) are left to the page builder.
		return is_scalar( $value ) && '' !== trim( (string) $value ) ? array( 'value' => trim( (string) $value ), 'html' => '' ) : $none;
	}

	/** The label of a choice, from the field's "value : Label" lines. */
	private static function choice_label( array $field, $key ) {
		$raw = $field['choices'] ?? '';
		if ( is_array( $raw ) ) {
			return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : (string) $key;
		}
		foreach ( preg_split( '/\r?\n/', (string) $raw ) as $line ) {
			$parts = array_map( 'trim', explode( ':', $line, 2 ) );
			if ( $parts[0] === (string) $key ) {
				return isset( $parts[1] ) && '' !== $parts[1] ? $parts[1] : $parts[0];
			}
		}
		return (string) $key;
	}
}
