<?php
/**
 * Clipboard system summary for Quick start.
 *
 * Names and versions only. No paths, addresses, or account data.
 *
 * @package YomSheep
 */

namespace YomSheep;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build the support summary shown on Quick start.
 */
class System_Info {

	/**
	 * Full summary for the Quick start textarea.
	 *
	 * @param string $provider Quote provider token from the Published dataset.
	 * @return string
	 */
	public static function clipboard_text( $provider ) {
		$stored    = 0;
		$published = 0;
		if ( class_exists( __NAMESPACE__ . '\\Core' ) ) {
			$stored    = Core::count_datasets();
			$published = count( Core::published_ids() );
		}
		return self::format_summary(
			array(
				'version'       => defined( 'YOM_SHEEP_VERSION' ) ? YOM_SHEEP_VERSION : '',
				'wordpress'     => self::wordpress_version(),
				'php'           => PHP_VERSION,
				'ext_zip'       => extension_loaded( 'zip' ),
				'ext_xml'       => extension_loaded( 'xml' ),
				'stored'        => $stored,
				'published'     => $published,
				'provider'      => $provider,
				'theme'         => self::current_theme_name(),
				'theme_version' => self::current_theme_version(),
			),
			self::active_plugin_records()
		);
	}

	/**
	 * Assemble the summary from already collected fields.
	 *
	 * @param array<string, mixed>                                                $fields  Scalar environment fields.
	 * @param array<int, array{name?:string, version?:string, file?:string}> $plugins Active plugin headers.
	 * @return string
	 */
	public static function format_summary( array $fields, array $plugins ) {
		$lines = array(
			'Yet One More SheeP: ' . self::version_token( isset( $fields['version'] ) ? (string) $fields['version'] : '' ),
			'WordPress: ' . self::wordpress_token( isset( $fields['wordpress'] ) ? (string) $fields['wordpress'] : '' ),
			'PHP: ' . self::version_token( isset( $fields['php'] ) ? (string) $fields['php'] : '' ),
			'ext-zip: ' . ( ! empty( $fields['ext_zip'] ) ? 'true' : 'false' ),
			'ext-xml: ' . ( ! empty( $fields['ext_xml'] ) ? 'true' : 'false' ),
			'Datasets stored: ' . (string) (int) ( $fields['stored'] ?? 0 ),
			'Datasets published: ' . (string) (int) ( $fields['published'] ?? 0 ),
			'Quote provider: ' . self::provider_token( isset( $fields['provider'] ) ? (string) $fields['provider'] : '' ),
			'Theme: ' . self::theme_line(
				isset( $fields['theme'] ) ? (string) $fields['theme'] : '',
				isset( $fields['theme_version'] ) ? (string) $fields['theme_version'] : ''
			),
			self::format_active_plugins( $plugins ),
		);
		return implode( "\n", $lines );
	}

	/**
	 * Indented active-plugin lines, sorted by public name.
	 *
	 * @param array<int, array{name?:string, version?:string, file?:string}> $plugins Plugin headers. `file` is never printed.
	 * @return string
	 */
	public static function format_active_plugins( array $plugins ) {
		$rows = array();
		foreach ( $plugins as $plugin ) {
			if ( ! is_array( $plugin ) ) {
				continue;
			}
			$name = self::public_plugin_name(
				isset( $plugin['name'] ) ? (string) $plugin['name'] : '',
				isset( $plugin['file'] ) ? (string) $plugin['file'] : ''
			);
			if ( '' === $name ) {
				continue;
			}
			$rows[] = array(
				'name'    => $name,
				'version' => self::public_version( isset( $plugin['version'] ) ? (string) $plugin['version'] : '' ),
			);
		}
		usort(
			$rows,
			static function ( $left, $right ) {
				return strcasecmp( $left['name'], $right['name'] );
			}
		);
		if ( array() === $rows ) {
			return 'Active plugins: none';
		}
		$lines = array( 'Active plugins:' );
		foreach ( $rows as $row ) {
			$lines[] = '' === $row['version']
				? '  - ' . $row['name']
				: '  - ' . $row['name'] . ' (' . $row['version'] . ')';
		}
		return implode( "\n", $lines );
	}

	/**
	 * Active plugin headers. Only Name, Version, and the lookup key are read.
	 * The lookup key is not part of the returned public text.
	 *
	 * @return array<int, array{name:string, version:string, file:string}>
	 */
	public static function active_plugin_records() {
		if ( function_exists( 'is_admin' ) && ! is_admin() ) {
			return array();
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			$plugin_api = ABSPATH . 'wp-admin/includes/plugin.php';
			if ( is_readable( $plugin_api ) ) {
				require_once $plugin_api;
			}
		}
		if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'get_option' ) ) {
			return array();
		}
		$files = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( is_string( $file ) && '' !== $file ) {
				$files[] = $file;
			}
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
			$network = array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) );
			foreach ( $network as $file ) {
				if ( is_string( $file ) && '' !== $file ) {
					$files[] = $file;
				}
			}
		}
		$catalog = get_plugins();
		if ( ! is_array( $catalog ) ) {
			$catalog = array();
		}
		$records = array();
		foreach ( array_values( array_unique( $files ) ) as $file ) {
			$header    = ( isset( $catalog[ $file ] ) && is_array( $catalog[ $file ] ) ) ? $catalog[ $file ] : array();
			$records[] = array(
				'name'    => ( isset( $header['Name'] ) && is_string( $header['Name'] ) ) ? $header['Name'] : '',
				'version' => ( isset( $header['Version'] ) && is_string( $header['Version'] ) ) ? $header['Version'] : '',
				'file'    => $file,
			);
		}
		return $records;
	}

	/**
	 * Public plugin label. A missing or private name falls back to the file's basename, without a directory or extension.
	 *
	 * @param string $name Plugin header name.
	 * @param string $file Plugin file key. Never returned as-is.
	 * @return string
	 */
	public static function public_plugin_name( $name, $file ) {
		$label = '';
		if ( ! self::contains_private_marker( $name ) ) {
			$label = self::scrub_public_text( $name, 80 );
		}
		if ( '' !== $label && ! self::looks_like_secret( $label ) ) {
			return $label;
		}
		$base = self::basename_label( $file );
		if ( '' === $base || self::contains_private_marker( $base ) || self::looks_like_secret( $base ) ) {
			return '';
		}
		return $base;
	}

	/**
	 * Version token, or empty when the value is not a version.
	 *
	 * @param string $version Raw version.
	 * @return string
	 */
	public static function public_version( $version ) {
		$version = trim( (string) $version );
		if ( strlen( $version ) > 32 ) {
			return '';
		}
		if ( ! preg_match( '/^v?[0-9]+(?:\.[0-9A-Za-z_+-]+)*$/', $version ) ) {
			return '';
		}
		return $version;
	}

	/**
	 * Theme name, using the same public-text cleanup as before 1.0.1's plugin list.
	 *
	 * @param string $name Raw theme name.
	 * @return string
	 */
	public static function theme_label( $name ) {
		if ( ! is_string( $name ) ) {
			return 'unknown';
		}
		$name = wp_strip_all_tags( $name );
		$name = str_replace( array( "\r", "\n", "\t", '/', '\\', '@' ), ' ', $name );
		$name = (string) preg_replace( '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', ' ', $name );
		$name = trim( (string) preg_replace( '/\s+/', ' ', $name ) );
		if ( function_exists( 'mb_substr' ) ) {
			$name = mb_substr( $name, 0, 80 );
		} else {
			$name = substr( $name, 0, 80 );
		}
		$name = trim( $name );
		if ( '' === $name || self::looks_like_secret( $name ) ) {
			return 'unknown';
		}
		return $name;
	}

	/**
	 * @param string $version Raw version.
	 * @return string
	 */
	private static function version_token( $version ) {
		$token = self::public_version( $version );
		return '' === $token ? 'unknown' : $token;
	}

	/**
	 * @param string $version Raw WordPress version.
	 * @return string
	 */
	private static function wordpress_token( $version ) {
		$version = trim( $version );
		if ( ! preg_match( '/^[0-9A-Za-z._-]{1,32}$/', $version ) ) {
			return 'unknown';
		}
		return $version;
	}

	/**
	 * @param string $provider Raw provider or comma-separated active providers.
	 * @return string
	 */
	private static function provider_token( $provider ) {
		$provider = trim( $provider );
		if ( in_array( $provider, array( 'none', 'off', 'native', 'cf7', 'gf' ), true ) ) {
			return $provider;
		}
		if ( false === strpos( $provider, ',' ) ) {
			return 'none';
		}
		$valid = array();
		foreach ( explode( ',', $provider ) as $part ) {
			$token = trim( $part );
			if ( in_array( $token, array( 'native', 'cf7', 'gf' ), true ) ) {
				$valid[] = $token;
			}
		}
		$valid = array_values( array_unique( $valid ) );
		sort( $valid );
		return empty( $valid ) ? 'none' : implode( ', ', $valid );
	}

	/**
	 * @param string $name    Theme name.
	 * @param string $version Theme version.
	 * @return string
	 */
	private static function theme_line( $name, $version ) {
		$label = self::theme_label( $name );
		$token = self::public_version( $version );
		if ( 'unknown' === $label || '' === $token ) {
			return $label;
		}
		return $label . ' ' . $token;
	}

	/**
	 * @return string
	 */
	private static function wordpress_version() {
		$version = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '';
		return self::wordpress_token( $version );
	}

	/**
	 * @return string
	 */
	private static function current_theme_name() {
		if ( ! function_exists( 'wp_get_theme' ) ) {
			return 'unknown';
		}
		$theme = wp_get_theme();
		$name  = ( $theme && method_exists( $theme, 'get' ) ) ? $theme->get( 'Name' ) : '';
		return self::theme_label( is_string( $name ) ? $name : '' );
	}

	/**
	 * @return string
	 */
	private static function current_theme_version() {
		if ( ! function_exists( 'wp_get_theme' ) ) {
			return '';
		}
		$theme   = wp_get_theme();
		$version = ( $theme && method_exists( $theme, 'get' ) ) ? $theme->get( 'Version' ) : '';
		return self::public_version( is_string( $version ) ? $version : '' );
	}

	/**
	 * @param string $file Plugin file key.
	 * @return string
	 */
	private static function basename_label( $file ) {
		$file = str_replace( '\\', '/', (string) $file );
		$base = basename( $file );
		$base = preg_replace( '/\.php$/i', '', $base );
		if ( ! is_string( $base ) ) {
			return '';
		}
		return self::scrub_public_text( $base, 80 );
	}

	/**
	 * @param string $value Raw text.
	 * @param int    $limit Maximum characters.
	 * @return string
	 */
	private static function scrub_public_text( $value, $limit ) {
		$value = wp_strip_all_tags( (string) $value );
		$value = str_replace( array( "\r", "\n", "\t", "\0", '@' ), ' ', $value );
		$value = trim( (string) preg_replace( '/\s+/', ' ', $value ) );
		if ( function_exists( 'mb_substr' ) ) {
			$value = mb_substr( $value, 0, $limit );
		} else {
			$value = substr( $value, 0, $limit );
		}
		return trim( $value );
	}

	/**
	 * Paths, addresses, and URLs are not plugin names we can print.
	 *
	 * @param string $value Raw text.
	 * @return bool
	 */
	private static function contains_private_marker( $value ) {
		if ( preg_match( '#[\\\\/]#', $value ) ) {
			return true;
		}
		if ( false !== strpos( $value, '@' ) ) {
			return true;
		}
		if ( preg_match( '#https?://#i', $value ) ) {
			return true;
		}
		if ( preg_match( '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', $value ) ) {
			return true;
		}
		return false;
	}

	/**
	 * @param string $value Already scrubbed text.
	 * @return bool
	 */
	private static function looks_like_secret( $value ) {
		if ( preg_match( '/(?:api[_-]?key|secret|password|passwd|token)\s*[:=]\s*\S+/i', $value ) ) {
			return true;
		}
		if ( preg_match( '/\b[A-Fa-f0-9]{32,}\b/', $value ) ) {
			return true;
		}
		return false;
	}
}
