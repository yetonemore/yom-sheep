<?php
/**
 * Minimal stubs so import classes can run outside WordPress for unit checks.
 */

// ABSPATH guard.
define( 'ABSPATH', __DIR__ . '/../../' );

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		return $value;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $options = 0, $depth = 512 ) {
		return json_encode( $data, $options, $depth ); // phpcs:ignore
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $string ) {
		return trim( strip_tags( $string ) );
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

require_once __DIR__ . '/../../plugin/yet-one-more-sheep/includes/import/class-yom-sheep-dataset.php';
require_once __DIR__ . '/../../plugin/yet-one-more-sheep/includes/import/class-yom-sheep-import-limits.php';
require_once __DIR__ . '/../../plugin/yet-one-more-sheep/includes/import/interface-yom-sheep-importer.php';
require_once __DIR__ . '/../../plugin/yet-one-more-sheep/includes/import/class-yom-sheep-csv-tsv-importer.php';
require_once __DIR__ . '/../../plugin/yet-one-more-sheep/includes/import/class-yom-sheep-spreadsheet-importer.php';
require_once __DIR__ . '/../../plugin/yet-one-more-sheep/includes/import/class-yom-sheep-import-router.php';
require_once __DIR__ . '/../../plugin/yet-one-more-sheep/includes/security/class-yom-sheep-schema.php';
