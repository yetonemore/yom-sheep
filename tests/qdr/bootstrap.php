<?php
/**
 * Adapted QDR foundation-alpha CLI test bootstrap for GRK-integrated public API.
 * No WordPress required.
 */

define( 'YOM_SHEEP_CLI_TEST', 1 );
define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		global $yom_sheep_test_filters;
		if ( isset( $yom_sheep_test_filters[ $tag ] ) && is_callable( $yom_sheep_test_filters[ $tag ] ) ) {
			return call_user_func( $yom_sheep_test_filters[ $tag ], $value );
		}
		return $value;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $options = 0, $depth = 512 ) {
		return json_encode( $data, $options, $depth ); // phpcs:ignore
	}
}

// Minimal WP slash helpers used by Schema::json_for_post_meta (CLD-N1).
if ( ! function_exists( 'wp_slash' ) ) {
	function wp_slash( $value ) {
		if ( is_array( $value ) ) {
			return array_map( 'wp_slash', $value );
		}
		return is_string( $value ) ? addslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		if ( is_array( $value ) ) {
			return array_map( 'wp_unslash', $value );
		}
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $string ) {
		return trim( strip_tags( (string) $string ) );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		$str = (string) $str;
		$str = strip_tags( $str );
		$str = preg_replace( '/[\r\n\t]+/', ' ', $str );
		return trim( $str );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		$key = strtolower( (string) $key );
		return preg_replace( '/[^a-z0-9_\-]/', '', $key );
	}
}

if ( ! function_exists( 'sanitize_html_class' ) ) {
	function sanitize_html_class( $class ) {
		return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class );
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( $n ) {
		return abs( (int) $n );
	}
}

$plugin = dirname( __DIR__, 2 ) . '/plugin/yet-one-more-sheep';

require_once $plugin . '/includes/import/class-yom-sheep-dataset.php';
require_once $plugin . '/includes/import/class-yom-sheep-import-limits.php';
require_once $plugin . '/includes/import/interface-yom-sheep-importer.php';
require_once $plugin . '/includes/import/class-yom-sheep-csv-tsv-importer.php';
require_once $plugin . '/includes/import/class-yom-sheep-spreadsheet-importer.php';
require_once $plugin . '/includes/import/class-yom-sheep-import-router.php';
require_once $plugin . '/includes/security/class-yom-sheep-schema.php';
require_once $plugin . '/includes/class-yom-sheep-frontend.php';

$GLOBALS['qdr_pass'] = 0;
$GLOBALS['qdr_fail'] = 0;
$GLOBALS['yom_sheep_test_filters'] = array();

function qdr_check( $label, $condition ) {
	if ( $condition ) {
		$GLOBALS['qdr_pass']++;
		echo "  PASS  $label\n";
	} else {
		$GLOBALS['qdr_fail']++;
		echo "  FAIL  $label\n";
	}
}

function qdr_expect_exception( $label, callable $fn ) {
	try {
		$fn();
		qdr_check( $label, false );
	} catch ( \Throwable $e ) {
		qdr_check( $label . ' [' . get_class( $e ) . ']', true );
	}
}

function qdr_fixture( $name ) {
	return __DIR__ . '/fixtures/' . $name;
}

function qdr_with_filter( $tag, $callback, callable $body ) {
	global $yom_sheep_test_filters;
	$prev = isset( $yom_sheep_test_filters[ $tag ] ) ? $yom_sheep_test_filters[ $tag ] : null;
	$yom_sheep_test_filters[ $tag ] = $callback;
	try {
		return $body();
	} finally {
		if ( null === $prev ) {
			unset( $yom_sheep_test_filters[ $tag ] );
		} else {
			$yom_sheep_test_filters[ $tag ] = $prev;
		}
	}
}

function qdr_summary( $suite ) {
	echo "\n[$suite] {$GLOBALS['qdr_pass']} passed, {$GLOBALS['qdr_fail']} failed\n";
	exit( $GLOBALS['qdr_fail'] > 0 ? 1 : 0 );
}
