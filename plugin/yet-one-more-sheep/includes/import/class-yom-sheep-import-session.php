<?php
/**
 * Cryptographically random, user-bound import sessions.
 *
 * @package YomSheep
 */

namespace YomSheep\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Import_Session {

	const TRANSIENT_PREFIX = 'yom_sheep_imp_';
	const TTL              = 900; // 15 minutes.

	/**
	 * Create a session after a successful upload.
	 *
	 * @param string   $stored_basename Unique file basename in temp dir.
	 * @param string[] $sheets          Worksheet names.
	 * @param string   $original_name   Original client filename (display only).
	 * @param string   $format          Detected format.
	 * @return string Token (hex).
	 */
	public static function create( $stored_basename, array $sheets, $original_name, $format, $replace_id = 0 ) {
		$user_id = get_current_user_id();
		$token   = bin2hex( random_bytes( 16 ) );

		$data = array(
			'user_id'       => (int) $user_id,
			'file'          => (string) $stored_basename,
			'sheets'        => array_values( array_map( 'strval', $sheets ) ),
			'original_name' => (string) $original_name,
			'format'        => (string) $format,
			'replace_id'    => absint( $replace_id ),
			'created'       => time(),
		);

		set_transient( self::TRANSIENT_PREFIX . $token, $data, self::TTL );
		return $token;
	}

	/**
	 * Load and authorize a session for the current user.
	 *
	 * @param string $token Token.
	 * @return array|null Session data or null.
	 */
	public static function get_for_current_user( $token ) {
		$token = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $token ) );
		if ( strlen( $token ) !== 32 ) {
			return null;
		}

		$data = get_transient( self::TRANSIENT_PREFIX . $token );
		if ( ! is_array( $data ) ) {
			return null;
		}

		if ( (int) ( $data['user_id'] ?? 0 ) !== (int) get_current_user_id() ) {
			return null;
		}

		return $data;
	}

	/**
	 * @param string $token Token.
	 */
	public static function delete( $token ) {
		$token = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $token ) );
		if ( $token ) {
			delete_transient( self::TRANSIENT_PREFIX . $token );
		}
	}

	/**
	 * Absolute path to the temp file for a session, if it exists under our temp dir.
	 *
	 * @param array $session Session data.
	 * @return string|null
	 */
	public static function resolve_path( array $session ) {
		$file = isset( $session['file'] ) ? (string) $session['file'] : '';
		// Basename only — reject path traversal.
		$file = basename( $file );
		if ( $file === '' || $file === '.' || $file === '..' ) {
			return null;
		}
		// Only allow our random naming pattern: ys_<hex>.<ext> (legacy sfs_ still resolves).
		if ( ! preg_match( '/^(ys|sfs)_[a-f0-9]{16}\.[a-z0-9]+$/i', $file ) ) {
			return null;
		}

		$dir  = self::temp_dir();
		$path = $dir . $file;
		if ( ! is_file( $path ) ) {
			return null;
		}
		// Confirm realpath stays inside temp dir.
		$real_file = realpath( $path );
		$real_dir  = realpath( $dir );
		if ( ! $real_file || ! $real_dir || strpos( $real_file, $real_dir . DIRECTORY_SEPARATOR ) !== 0 ) {
			return null;
		}
		return $real_file;
	}

	/**
	 * Plugin import temp directory (uploads/yom-sheep-temp/).
	 *
	 * @return string Trailing slash path.
	 */
	public static function temp_dir() {
		$upload = wp_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . 'yom-sheep-temp/';
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
			// Hardening: deny web execution/listing where Apache respects htaccess.
			$htaccess = $dir . '.htaccess';
			if ( ! file_exists( $htaccess ) ) {
				self::write_temp_file(
					$htaccess,
					"# Yet One More SheeP import temp\nOptions -Indexes\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n"
				);
			}
			$index = $dir . 'index.php';
			if ( ! file_exists( $index ) ) {
				self::write_temp_file( $index, "<?php\n// Silence.\n" );
			}
		}
		return $dir;
	}

	/**
	 * Write a small guard file.
	 *
	 * WordPress loads WP_Filesystem. Standalone CLI falls back when that API is unavailable.
	 *
	 * @param string $path     Destination path.
	 * @param string $contents File body.
	 */
	private static function write_temp_file( $path, $contents ) {
		$api = defined( 'ABSPATH' ) ? ABSPATH . 'wp-admin/includes/file.php' : '';
		if ( is_string( $api ) && '' !== $api && is_file( $api ) ) {
			require_once $api;
			if ( function_exists( 'WP_Filesystem' ) ) {
				WP_Filesystem();
				global $wp_filesystem;
				if ( is_object( $wp_filesystem ) && $wp_filesystem->put_contents( $path, $contents ) ) {
					return;
				}
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Standalone CLI has no WP_Filesystem.
		file_put_contents( $path, $contents );
	}

	/**
	 * Delete a temp basename if valid.
	 *
	 * @param string $basename File basename.
	 */
	public static function delete_temp_file( $basename ) {
		$session = array( 'file' => $basename );
		$path    = self::resolve_path( $session );
		if ( $path && is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Best-effort orphan cleanup (files older than TTL*2).
	 */
	public static function cleanup_orphans() {
		$dir = self::temp_dir();
		$ttl = self::TTL * 2;
		$now = time();
		$orphans = array_merge( glob( $dir . 'ys_*' ) ?: array(), glob( $dir . 'sfs_*' ) ?: array() );
		foreach ( $orphans as $path ) {
			if ( is_file( $path ) && ( $now - filemtime( $path ) ) > $ttl ) {
				wp_delete_file( $path );
			}
		}
	}
}
