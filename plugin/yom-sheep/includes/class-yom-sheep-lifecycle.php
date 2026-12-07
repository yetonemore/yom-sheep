<?php
/**
 * Activation, upgrade, and idempotent nyu_sfs -> yom_sheep migration (BL-016, BL-022).
 *
 * @package YomSheep
 */

namespace YomSheep;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One-way data migration. Re-running never duplicates posts or overwrites newer meta.
 */
class Lifecycle {

	/**
	 * Plugin activation.
	 */
	public static function activate() {
		Core::register_post_type();
		self::migrate();
		flush_rewrite_rules( false );
	}

	/**
	 * Deactivation keeps datasets, pages, and third-party forms.
	 */
	public static function deactivate() {
		flush_rewrite_rules( false );
	}

	/**
	 * plugins_loaded upgrade gate.
	 */
	public static function maybe_upgrade() {
		$current = (string) get_option( 'yom_sheep_db_version', '0' );
		if ( version_compare( $current, YOM_SHEEP_DB_VERSION, '<' ) ) {
			self::migrate();
		}
	}

	/**
	 * Idempotent legacy migration.
	 */
	public static function migrate() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Byte-preserving legacy post-type rename. No core API renames a post type in place.
		$legacy_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s",
				'nyu_sfs_dataset'
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Byte-preserving legacy post-type rename. No core API renames a post type in place.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->posts} SET post_type = %s WHERE post_type = %s",
				'yom_sheep_dataset',
				'nyu_sfs_dataset'
			)
		);
		if ( is_array( $legacy_ids ) ) {
			foreach ( $legacy_ids as $legacy_id ) {
				clean_post_cache( (int) $legacy_id );
			}
		}

		$pairs = array(
			'_nyu_sfs_data'            => '_yom_sheep_data',
			'_nyu_sfs_headers'         => '_yom_sheep_headers',
			'_nyu_sfs_map'             => '_yom_sheep_map',
			'_nyu_sfs_settings'        => '_yom_sheep_settings',
			'_nyu_sfs_quote_settings'  => '_yom_sheep_quote_settings',
			'_nyu_sfs_import_meta'     => '_yom_sheep_import_meta',
			'_nyu_sfs_status'          => '_yom_sheep_status',
		);
		foreach ( $pairs as $old_key => $new_key ) {
			self::copy_meta_key( $old_key, $new_key );
		}

		$active = absint( get_option( 'nyu_sfs_active_id' ) );
		$ids    = get_posts(
			array(
				'post_type'   => 'yom_sheep_dataset',
				'post_status' => array( 'private', 'publish', 'draft', 'pending' ),
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $ids as $post_id ) {
			$post_id = (int) $post_id;
			$status  = (string) get_post_meta( $post_id, '_yom_sheep_status', true );
			if ( 'published' === $status || 'staged' === $status ) {
				continue;
			}
			$next = ( $active && $post_id === $active ) ? 'published' : 'staged';
			update_post_meta( $post_id, '_yom_sheep_status', $next );
		}

		if ( $active && 'yom_sheep_dataset' === get_post_type( $active ) && ! get_option( 'yom_sheep_published_id' ) ) {
			if ( 'published' === (string) get_post_meta( $active, '_yom_sheep_status', true ) ) {
				update_option( 'yom_sheep_published_id', $active );
			}
		}

		update_option( 'yom_sheep_db_version', YOM_SHEEP_DB_VERSION );
	}

	/**
	 * Copy post meta bytes without wp_unslash() so backslashes survive.
	 *
	 * @param string $old_key Legacy meta key.
	 * @param string $new_key New meta key.
	 */
	private static function copy_meta_key( $old_key, $new_key ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Byte-preserving legacy meta copy. update_post_meta() unslashes and would corrupt stored sheet JSON.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
				SELECT src.post_id, %s, src.meta_value
				FROM {$wpdb->postmeta} src
				INNER JOIN {$wpdb->posts} p ON p.ID = src.post_id
				WHERE src.meta_key = %s
					AND p.post_type = %s
					AND NOT EXISTS (
						SELECT 1 FROM {$wpdb->postmeta} dst
						WHERE dst.post_id = src.post_id AND dst.meta_key = %s
					)",
				$new_key,
				$old_key,
				'yom_sheep_dataset',
				$new_key
			)
		);
	}
}
