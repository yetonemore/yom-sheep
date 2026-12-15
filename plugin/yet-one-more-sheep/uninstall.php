<?php
/**
 * Remove Yet One More SheeP storage on uninstall.
 *
 * Deletes plugin options, legacy nyu_sfs options, dataset posts and their meta,
 * and the import temp directory. Does not delete pages created by the site owner
 * and does not delete Gravity Forms or Contact Form 7 forms.
 *
 * @package YomSheep
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete one temp directory only when its real path stays inside uploads.
 *
 * @param string $dir              Absolute directory.
 * @param string $uploads_basedir  Uploads base directory.
 */
function yom_sheep_uninstall_remove_temp( $dir, $uploads_basedir ) {
	$real_base = realpath( $uploads_basedir );
	if ( ! $real_base || ! is_dir( $dir ) ) {
		return;
	}
	$real_dir = realpath( $dir );
	if ( ! $real_dir ) {
		return;
	}
	$allowed = $real_base . DIRECTORY_SEPARATOR;
	if ( 0 !== strpos( $real_dir, $allowed ) ) {
		return;
	}
	if ( ! in_array( basename( $real_dir ), array( 'yom-sheep-temp', 'nyu-sfs-temp' ), true ) ) {
		return;
	}
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	if ( ! WP_Filesystem() ) {
		return;
	}
	global $wp_filesystem;
	if ( ! $wp_filesystem ) {
		return;
	}
	$wp_filesystem->delete( $real_dir, true );
}

/**
 * Drop plugin options, dataset posts, and contained temp directories.
 */
function yom_sheep_uninstall() {
	global $wpdb;

	$option_likes = array(
		$wpdb->esc_like( 'yom_sheep_' ) . '%',
		$wpdb->esc_like( 'nyu_sfs_' ) . '%',
		$wpdb->esc_like( '_transient_yom_sheep_imp_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_yom_sheep_imp_' ) . '%',
		$wpdb->esc_like( '_transient_yom_sheep_rl_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_yom_sheep_rl_' ) . '%',
		$wpdb->esc_like( '_transient_nyu_sfs_imp_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_nyu_sfs_imp_' ) . '%',
	);
	foreach ( $option_likes as $like ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall must delete option and transient names by prefix. Core has no prefix-delete API.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
	}

	$dataset_ids = get_posts(
		array(
			'post_type'   => 'yom_sheep_dataset',
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);
	if ( is_array( $dataset_ids ) ) {
		foreach ( $dataset_ids as $dataset_id ) {
			wp_delete_post( (int) $dataset_id, true );
		}
	}

	$uploads = wp_upload_dir();
	if ( ! empty( $uploads['basedir'] ) ) {
		$base = trailingslashit( $uploads['basedir'] );
		yom_sheep_uninstall_remove_temp( $base . 'yom-sheep-temp', $uploads['basedir'] );
		yom_sheep_uninstall_remove_temp( $base . 'nyu-sfs-temp', $uploads['basedir'] );
	}
}

yom_sheep_uninstall();
