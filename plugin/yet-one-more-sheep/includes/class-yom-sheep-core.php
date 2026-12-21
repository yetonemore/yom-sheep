<?php
/**
 * Plugin core: dataset storage and publish state.
 *
 * @package YomSheep
 */

namespace YomSheep;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core plugin services.
 */
class Core {

	/**
	 * @var self|null
	 */
	protected static $instance = null;

	/**
	 * @return self
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'init' ) );
		if ( is_admin() ) {
			require_once YOM_SHEEP_PATH . 'includes/class-yom-sheep-admin.php';
			Admin::instance();
		}
	}

	/**
	 * Register storage and the catalog block.
	 */
	public function init() {
		self::register_post_type();
		if ( function_exists( 'register_block_type' ) ) {
			register_block_type( YOM_SHEEP_PATH . 'blocks/catalog' );
		}
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'yom-sheep-catalog-editor-script', 'yet-one-more-sheep', YOM_SHEEP_PATH . 'languages' );
		}
	}

	/**
	 * @return string
	 */
	public static function cpt() {
		return 'yom_sheep_dataset';
	}

	/**
	 * @return int
	 */
	public static function count_datasets() {
		if ( ! function_exists( 'get_posts' ) ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'   => self::cpt(),
				'post_status' => array( 'private', 'publish', 'draft', 'pending' ),
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		return is_array( $ids ) ? count( $ids ) : 0;
	}

	/**
	 * Register the private dataset storage type.
	 */
	public static function register_post_type() {
		register_post_type(
			self::cpt(),
			array(
				'label'               => __( 'Yet One More SheeP Datasets', 'yet-one-more-sheep' ),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'exclude_from_search' => true,
				'show_in_menu'        => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false,
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'hierarchical'        => false,
				'supports'            => array( 'title' ),
				'rewrite'             => false,
				'query_var'           => false,
			)
		);
	}

	/**
	 * @param int $post_id Dataset id.
	 * @return bool
	 */
	public static function is_dataset_published( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || ! function_exists( 'get_post_type' ) ) {
			return false;
		}
		if ( get_post_type( $post_id ) !== self::cpt() ) {
			return false;
		}
		return 'published' === (string) get_post_meta( $post_id, '_yom_sheep_status', true );
	}

	/**
	 * Default published dataset for a bare shortcode or block ID 0.
	 *
	 * @return int Post ID, or 0 when none is published.
	 */
	public static function get_published_dataset_id() {
		$id = (int) get_option( 'yom_sheep_published_id' );
		if ( self::is_dataset_published( $id ) ) {
			return $id;
		}
		if ( ! function_exists( 'get_posts' ) ) {
			return 0;
		}
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded default lookup of private catalog CPTs when yom_sheep_published_id is missing or unpublished.
		$found = get_posts(
			array(
				'post_type'   => self::cpt(),
				'post_status' => array( 'private', 'publish', 'draft', 'pending' ),
				'numberposts' => 1,
				'orderby'     => 'ID',
				'order'       => 'DESC',
				'fields'      => 'ids',
				'meta_key'    => '_yom_sheep_status',
				'meta_value'  => 'published',
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		$candidate = ( is_array( $found ) && isset( $found[0] ) ) ? (int) $found[0] : 0;
		if ( self::is_dataset_published( $candidate ) ) {
			update_option( 'yom_sheep_published_id', $candidate );
			return $candidate;
		}
		return 0;
	}

	/**
	 * Visitor and admin visibility for a catalog id.
	 *
	 * @param int  $post_id    Dataset id.
	 * @param bool $can_manage Whether the viewer can manage datasets.
	 * @return string render|admin-notice|hidden
	 */
	public static function catalog_visibility( $post_id, $can_manage ) {
		if ( self::is_dataset_published( $post_id ) ) {
			return 'render';
		}
		return $can_manage ? 'admin-notice' : 'hidden';
	}

	/**
	 * @return int[]
	 */
	public static function published_ids() {
		if ( ! function_exists( 'get_posts' ) ) {
			return array();
		}
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded admin lookup of private catalog CPTs.
		$ids = get_posts(
			array(
				'post_type'   => self::cpt(),
				'post_status' => array( 'private', 'publish', 'draft', 'pending' ),
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => '_yom_sheep_status',
				'meta_value'  => 'published',
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		if ( ! is_array( $ids ) ) {
			return array();
		}
		$clean = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( self::is_dataset_published( $id ) ) {
				$clean[] = $id;
			}
		}
		return $clean;
	}

	/**
	 * Publish a dataset and make it the default for a bare shortcode or block ID 0.
	 *
	 * Other published datasets stay published.
	 *
	 * @param int $post_id Dataset id.
	 * @return bool
	 */
	public static function publish_dataset( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! function_exists( 'get_post_type' ) || get_post_type( $post_id ) !== self::cpt() ) {
			return false;
		}
		update_post_meta( $post_id, '_yom_sheep_status', 'published' );
		update_option( 'yom_sheep_published_id', $post_id );
		return true;
	}

	/**
	 * @param int $post_id Dataset id.
	 * @return bool
	 */
	public static function unpublish_dataset( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! function_exists( 'get_post_type' ) || get_post_type( $post_id ) !== self::cpt() ) {
			return false;
		}
		update_post_meta( $post_id, '_yom_sheep_status', 'staged' );
		if ( (int) get_option( 'yom_sheep_published_id' ) === $post_id ) {
			delete_option( 'yom_sheep_published_id' );
		}
		return true;
	}

	/**
	 * @param int $post_id Dataset id.
	 * @return bool
	 */
	public static function delete_dataset( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! function_exists( 'get_post_type' ) || get_post_type( $post_id ) !== self::cpt() ) {
			return false;
		}
		$deleted = wp_delete_post( $post_id, true );
		if ( (int) get_option( 'yom_sheep_published_id' ) === $post_id ) {
			delete_option( 'yom_sheep_published_id' );
		}
		return (bool) $deleted;
	}

	/**
	 * @param string $message Debug line.
	 */
	public static function log( $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
