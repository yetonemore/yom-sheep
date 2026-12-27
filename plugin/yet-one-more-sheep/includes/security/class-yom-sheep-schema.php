<?php
/**
 * Allow-listed mapper / settings / quote schemas.
 *
 * @package YomSheep
 */

namespace YomSheep\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Schema {

	const LAYOUTS           = array( 'table', 'grid' );
	const QUOTE_MODES       = array( 'redirect', 'modal' );
	const QUOTE_PROVIDERS   = array( 'native', 'cf7', 'gf' );
	const MAX_LABEL         = 200;
	const MIN_PER_PAGE      = 5;
	const MAX_PER_PAGE      = 200;
	const MAX_ITEMS         = 100;
	const DEFAULT_MAX_ITEMS = 50;

	/**
	 * Accept only a PHP integer or a canonical decimal string.
	 *
	 * Rejects floats, hex, leading zeros, leading plus signs, and surrounding
	 * whitespace. `+1` and `+0` are not integers in this grammar.
	 *
	 * @param mixed $value Candidate.
	 * @return int|null
	 */
	public static function strict_non_negative_int( $value ) {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : null;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^(0|[1-9][0-9]*)$/', $value ) ) {
			return null;
		}
		if ( strlen( $value ) > 18 ) {
			return null;
		}
		$number = (int) $value;
		if ( (string) $number !== $value ) {
			return null;
		}
		return $number;
	}

	/**
	 * Human-facing map/settings label: tags stripped, length-bounded.
	 *
	 * @param mixed $label Raw label.
	 * @return string
	 */
	public static function sanitize_label( $label ) {
		if ( ! is_scalar( $label ) ) {
			return '';
		}
		$clean = wp_strip_all_tags( (string) $label );
		$clean = sanitize_text_field( $clean );
		if ( strlen( $clean ) > self::MAX_LABEL ) {
			$clean = substr( $clean, 0, self::MAX_LABEL );
		}
		return $clean;
	}

	/**
	 * Sanitize map columns submitted from admin (legacy field shape preserved).
	 *
	 * Expected keys per column: label, type, role, is_filter, visible, include_in_quote.
	 *
	 * @param mixed       $map     Raw map.
	 * @param string[]|null $headers Optional allow-list of dataset headers; unknown keys dropped.
	 * @return array
	 */
	public static function sanitize_map( $map, $headers = null ) {
		if ( ! is_array( $map ) ) {
			return array();
		}

		$header_set = null;
		if ( is_array( $headers ) ) {
			$header_set = array();
			foreach ( $headers as $h ) {
				$header_set[ (string) $h ] = true;
			}
		}

		$clean = array();
		foreach ( $map as $col_key => $cfg ) {
			$key = sanitize_text_field( (string) $col_key );
			if ( $key === '' || ! is_array( $cfg ) ) {
				continue;
			}
			if ( null !== $header_set && ! isset( $header_set[ $key ] ) ) {
				continue;
			}
			$clean[ $key ] = self::sanitize_map_entry( $cfg, $key );
		}
		return $clean;
	}

	/**
	 * Sanitize a mapper submission keyed by numeric form identities (R2-B2).
	 *
	 * Arbitrary imported header text must never be embedded in PHP form field
	 * names: square brackets in names are reinterpreted as form structure and
	 * headers such as `Size [cm]` silently vanish. The mapper therefore posts
	 * `map[N][...]` where N is a positional identity, and this method maps N
	 * back to the authoritative stored header list server-side. The exact
	 * header text becomes the map key without any transport-driven mutation.
	 *
	 * @param mixed    $map     Raw submitted map (numeric keys expected).
	 * @param string[] $headers Authoritative dataset header list.
	 * @return array Map keyed by exact header text.
	 */
	public static function sanitize_indexed_map( $map, array $headers ) {
		if ( ! is_array( $map ) ) {
			return array();
		}
		$headers = array_values( $headers );
		$count   = count( $headers );
		$clean   = array();
		foreach ( $map as $form_key => $cfg ) {
			if ( ! is_array( $cfg ) ) {
				continue;
			}
			$index = self::strict_non_negative_int( is_int( $form_key ) ? $form_key : ( is_string( $form_key ) ? $form_key : null ) );
			if ( null === $index || $index >= $count ) {
				continue;
			}
			$header = (string) $headers[ $index ];
			if ( $header === '' ) {
				continue;
			}
			$clean[ $header ] = self::finalize_map_entry( $cfg, $header );
		}
		return $clean;
	}

	/**
	 * Read-path map sanitizer.
	 *
	 * Values are validated. Header keys are kept by exact string equality and
	 * are never passed through sanitize_text_field(), which would destroy
	 * tokens such as `<b>` and `A%20B`.
	 *
	 * @param array    $raw_map          Stored map keyed by header text.
	 * @param string[] $allowed_headers  When non-empty, keys must match exactly.
	 * @return array
	 */
	public static function sanitize_stored_map( array $raw_map, array $allowed_headers = array() ) {
		$clean    = array();
		$restrict = array() !== $allowed_headers;
		foreach ( $raw_map as $key => $cfg ) {
			if ( is_int( $key ) ) {
				$key = (string) $key;
			}
			if ( ! is_string( $key ) || $key === '' || ! is_array( $cfg ) ) {
				continue;
			}
			if ( $restrict && ! in_array( $key, $allowed_headers, true ) ) {
				continue;
			}
			$clean[ $key ] = self::finalize_map_entry( $cfg, $key );
		}
		return $clean;
	}

	/**
	 * Sanitize one entry, then keep a header used as its own label verbatim.
	 *
	 * @param array  $cfg Column config.
	 * @param string $key Exact header text.
	 * @return array
	 */
	public static function finalize_map_entry( $cfg, $key ) {
		if ( ! is_array( $cfg ) ) {
			$cfg = array();
		}
		$entry = self::sanitize_map_entry( $cfg, $key );
		$raw = ( isset( $cfg['label'] ) && is_scalar( $cfg['label'] ) ) ? (string) $cfg['label'] : '';
		// Admin input is sanitized before it reaches here. A label that is only
		// the sanitized form of the header (`<b>` -> empty, `A%20B` -> `AB`)
		// is still the unmodified header, so keep the exact stored key.
		$key_as_posted = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( wp_strip_all_tags( (string) $key ) ) : (string) $key;
		if ( $raw === '' || $raw === (string) $key || $raw === $key_as_posted ) {
			$entry['label'] = (string) $key;
		}
		return $entry;
	}

	/**
	 * Sanitize one mapper column entry against allow-lists.
	 *
	 * @param mixed  $cfg Raw entry.
	 * @param string $key Authoritative column identity (header text).
	 * @return array{label: string, type: string, role: string, is_filter: string, visible: string, include_in_quote: string}
	 */
	public static function sanitize_map_entry( $cfg, $key ) {
		$allowed_types = array( 'text', 'number', 'url' );
		$allowed_roles = array( 'detail', 'title', 'image', 'facet', 'search', 'ignore' );

		// Labels are human text only — strip tags entirely (XSS boundary).
		$label = isset( $cfg['label'] ) ? self::sanitize_label( $cfg['label'] ) : '';
		if ( $label === '' ) {
			$label = $key;
		}

		$type = isset( $cfg['type'] ) ? sanitize_key( (string) $cfg['type'] ) : 'text';
		if ( ! in_array( $type, $allowed_types, true ) ) {
			$type = 'text';
		}

		$role = isset( $cfg['role'] ) ? sanitize_key( (string) $cfg['role'] ) : 'detail';
		if ( ! in_array( $role, $allowed_roles, true ) ) {
			$role = 'detail';
		}

		return array(
			'label'            => $label,
			'type'             => $type,
			'role'             => $role,
			'is_filter'        => self::checkbox_flag( $cfg, 'is_filter' ),
			'visible'          => self::checkbox_flag( $cfg, 'visible', '1' ),
			'include_in_quote' => self::checkbox_flag( $cfg, 'include_in_quote' ),
		);
	}

	/**
	 * @param array  $cfg     Config row.
	 * @param string $key     Flag key.
	 * @param string $default Default when key missing ('0' or '1').
	 * @return string '0'|'1'
	 */
	private static function checkbox_flag( array $cfg, $key, $default = '0' ) {
		if ( ! array_key_exists( $key, $cfg ) ) {
			return $default === '1' ? '1' : '0';
		}
		$v = $cfg[ $key ];
		if ( $v === true || $v === 1 || $v === '1' || $v === 'on' || $v === 'yes' ) {
			return '1';
		}
		return '0';
	}

	/**
	 * @param mixed $settings Raw settings.
	 * @return array{layout: string, per_page: int}
	 */
	public static function sanitize_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$layout = isset( $settings['layout'] ) ? sanitize_key( (string) $settings['layout'] ) : 'table';
		if ( ! in_array( $layout, self::LAYOUTS, true ) ) {
			$layout = 'table';
		}
		$per_page = isset( $settings['per_page'] ) ? (int) $settings['per_page'] : 50;
		if ( $per_page < self::MIN_PER_PAGE ) {
			$per_page = self::MIN_PER_PAGE;
		}
		if ( $per_page > self::MAX_PER_PAGE ) {
			$per_page = self::MAX_PER_PAGE;
		}
		return array(
			'layout'     => $layout,
			'per_page'   => $per_page,
			'full_bleed' => self::checkbox_flag( $settings, 'full_bleed' ) === '1',
		);
	}

	/**
	 * @param mixed $quote Raw quote settings.
	 * @return array
	 */
	public static function sanitize_quote_settings( $quote ) {
		if ( ! is_array( $quote ) ) {
			$quote = array();
		}
		$provider = isset( $quote['provider'] ) ? sanitize_key( (string) $quote['provider'] ) : 'native';
		if ( ! in_array( $provider, self::QUOTE_PROVIDERS, true ) ) {
			$provider = 'native';
		}
		$mode = isset( $quote['display_mode'] ) ? sanitize_key( (string) $quote['display_mode'] ) : 'redirect';
		if ( ! in_array( $mode, self::QUOTE_MODES, true ) ) {
			$mode = 'redirect';
		}
		// CSS class used in DOM selectors — only keep pure identifier tokens.
		$raw_class = '';
		if ( isset( $quote['target_class'] ) && is_scalar( $quote['target_class'] ) && (string) $quote['target_class'] !== '' ) {
			$raw_class = (string) $quote['target_class'];
		} elseif ( isset( $quote['gf_target_class'] ) && is_scalar( $quote['gf_target_class'] ) ) {
			$raw_class = (string) $quote['gf_target_class'];
		}
		if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9_-]*$/', $raw_class ) ) {
			$class = 'yom-sheep-quote-data';
		} else {
			$class = $raw_class;
		}
		if ( ! isset( $quote['max_items'] ) || $quote['max_items'] === '' || $quote['max_items'] === null ) {
			$max = self::DEFAULT_MAX_ITEMS;
		} else {
			$parsed = self::strict_non_negative_int(
				is_int( $quote['max_items'] ) ? $quote['max_items'] : ( is_string( $quote['max_items'] ) ? $quote['max_items'] : null )
			);
			$max    = null === $parsed ? self::DEFAULT_MAX_ITEMS : $parsed;
		}
		if ( $max < 1 ) {
			$max = 1;
		}
		if ( $max > self::MAX_ITEMS ) {
			$max = self::MAX_ITEMS;
		}

		$email = '';
		if ( isset( $quote['recipient_email'] ) && is_scalar( $quote['recipient_email'] ) ) {
			$raw_email = trim( (string) $quote['recipient_email'] );
			if ( function_exists( 'sanitize_email' ) ) {
				$email = (string) sanitize_email( $raw_email );
			} elseif ( false !== filter_var( $raw_email, FILTER_VALIDATE_EMAIL ) ) {
				$email = $raw_email;
			}
		}

		$subject = isset( $quote['email_subject'] ) && is_scalar( $quote['email_subject'] ) ? (string) $quote['email_subject'] : '';
		if ( function_exists( 'sanitize_text_field' ) ) {
			$subject = sanitize_text_field( $subject );
		}
		$subject = str_replace( array( "\r", "\n" ), '', $subject );
		if ( $subject === '' ) {
			$subject = 'New Quote Request — {site_name}';
		}
		if ( strlen( $subject ) > self::MAX_LABEL ) {
			$subject = substr( $subject, 0, self::MAX_LABEL );
		}

		return array(
			'enable'          => empty( $quote['enable'] ) || $quote['enable'] === '0' || $quote['enable'] === false ? '0' : '1',
			'provider'        => $provider,
			'display_mode'    => $mode,
			'quote_page_id'   => isset( $quote['quote_page_id'] ) ? absint( $quote['quote_page_id'] ) : 0,
			'target_class'    => $class,
			'gf_target_class' => $class,
			'recipient_email' => $email,
			'email_subject'   => $subject,
			'max_items'       => $max,
		);
	}

	/**
	 * Safe JSON for inline script contexts (no raw script breakout).
	 *
	 * Prefer wp_json_encode + JSON_HEX flags; still escape `</` for older parsers.
	 * Returns a JSON *text* fragment (not a full JS assignment). Prefer
	 * {@see json_boot_expression()} for window.* hydration so keys like
	 * `__proto__` become own data properties via JSON.parse.
	 *
	 * @param mixed $data Data.
	 * @return string
	 */
	public static function json_for_script( $data ) {
		$flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		if ( defined( 'JSON_INVALID_UTF8_SUBSTITUTE' ) ) {
			$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
		}
		$json = wp_json_encode( $data, $flags );
		if ( ! is_string( $json ) ) {
			return 'null';
		}
		// Extra belt: break </script in any residual form.
		return str_replace( '</', '<\/', $json );
	}

	/**
	 * JS expression that evaluates to $data via JSON.parse of a safe string.
	 *
	 * Object-literal hydration (`window.x={...}`) treats `__proto__` as a
	 * prototype setter; JSON.parse creates an own data property instead.
	 *
	 * @param mixed $data Data.
	 * @return string JS expression (e.g. JSON.parse("...") or null).
	 */
	public static function json_boot_expression( $data ) {
		$json = self::json_for_script( $data );
		if ( 'null' === $json ) {
			return 'null';
		}
		// Outer encode produces a JS string literal of the JSON text.
		$flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		if ( defined( 'JSON_INVALID_UTF8_SUBSTITUTE' ) ) {
			$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
		}
		$literal = wp_json_encode( $json, $flags );
		if ( ! is_string( $literal ) ) {
			return 'null';
		}
		return 'JSON.parse(' . $literal . ')';
	}

	/**
	 * Prepare a native (non-JSON) array for update_post_meta().
	 *
	 * WordPress wp_unslash()es meta values on write and recurses into array
	 * values but never into array keys, so an unslashed native array loses
	 * backslashes from header/cell values while associative row keys keep
	 * them — splitting one dataset into two divergent identities (R2-B1).
	 * wp_slash() is the exact inverse on the value axis, so slashing here
	 * makes write -> read round-trip byte-identical for keys and values.
	 *
	 * @param mixed $data Native array (or scalar) destined for metadata storage.
	 * @return mixed Slashed copy suitable for update_post_meta().
	 */
	public static function native_for_post_meta( $data ) {
		return wp_slash( $data );
	}

	/**
	 * JSON-encode a value for update_post_meta().
	 *
	 * WordPress unconditionally wp_unslash()es meta values on write, so a
	 * pre-encoded JSON string must be wp_slash()ed or embedded quotes/backslashes
	 * corrupt the stored document (CLD-N1).
	 *
	 * @param mixed $data  Data.
	 * @param int   $flags Optional json_encode flags (default UNESCAPED_UNICODE).
	 * @return string Slashed JSON suitable for update_post_meta.
	 */
	public static function json_for_post_meta( $data, $flags = null ) {
		if ( null === $flags ) {
			$flags = JSON_UNESCAPED_UNICODE;
		}
		$json = wp_json_encode( $data, $flags );
		if ( ! is_string( $json ) ) {
			return wp_slash( '{}' );
		}
		return wp_slash( $json );
	}

	/**
	 * Assert post is a dataset CPT; returns WP_Post or dies/returns null.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $die     Whether to wp_die on failure.
	 * @return \WP_Post|null
	 */
	public static function require_dataset_post( $post_id, $die = true ) {
		$post_id = absint( $post_id );
		$post    = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || $post->post_type !== 'yom_sheep_dataset' ) {
			if ( $die ) {
				wp_die( esc_html__( 'Invalid dataset.', 'yet-one-more-sheep' ), '', array( 'response' => 403 ) );
			}
			return null;
		}
		return $post;
	}

	/**
	 * Capability used for all plugin admin mutations.
	 *
	 * @return string
	 */
	public static function manage_cap() {
		return (string) apply_filters( 'yom_sheep_manage_capability', 'manage_options' );
	}

	/**
	 * @param bool $die Die on failure.
	 * @return bool
	 */
	public static function require_manage_cap( $die = true ) {
		if ( current_user_can( self::manage_cap() ) ) {
			return true;
		}
		if ( $die ) {
			wp_die( esc_html__( 'You do not have permission to manage datasets.', 'yet-one-more-sheep' ), '', array( 'response' => 403 ) );
		}
		return false;
	}
}
