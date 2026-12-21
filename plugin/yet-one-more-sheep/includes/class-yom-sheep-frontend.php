<?php
/**
 * Catalog mount for the shortcode and the Gutenberg block.
 *
 * The browser engine (Wave 2) reads YomSheepBoot. This class only emits
 * the container, the boot record, and the quote-page bridge.
 *
 * @package YomSheep
 */

namespace YomSheep;

use YomSheep\Security\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontend display.
 */
class Frontend {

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

	/**
	 * Normalize a cell for application state (raw text, not HTML-encoded).
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function normalize_cell( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return (string) $value;
	}

	/**
	 * @deprecated Use normalize_cell for state; encode only at DOM sinks.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function escape_cell( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
	}

	private function __construct() {
		add_shortcode( 'yom_sheep', array( $this, 'render_shortcode' ) );
		add_shortcode( 'yet_one_more_sheep', array( $this, 'render_shortcode' ) );
		add_shortcode( 'nyu_sfs', array( $this, 'render_shortcode' ) );
		add_shortcode( 'nyu_sfs_grid', array( $this, 'render_shortcode' ) );
		add_shortcode( 'nyu_sfs_table', array( $this, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_quote_page_bridge' ) );
	}

	/**
	 * Register engine handles. Footer scripts, no jQuery.
	 */
	public function register_assets() {
		$css = plugins_url( 'assets/css/yom-sheep.css', dirname( __FILE__ ) );
		$core = plugins_url( 'assets/js/yom-sheep-core.js', dirname( __FILE__ ) );
		$wp   = plugins_url( 'assets/js/yom-sheep-wp.js', dirname( __FILE__ ) );
		wp_register_style( 'yom-sheep-css', $css, array(), YOM_SHEEP_VERSION );
		wp_register_script( 'yom-sheep-core', $core, array(), YOM_SHEEP_VERSION, true );
		wp_register_script( 'yom-sheep-wp', $wp, array( 'yom-sheep-core' ), YOM_SHEEP_VERSION, true );
	}

	/**
	 * Shortcode entry. [yom_sheep] and [yet_one_more_sheep] share this renderer; legacy tags stay as aliases.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function render_shortcode( $atts ) {
		return self::render_catalog( is_array( $atts ) ? $atts : array() );
	}

	/**
	 * Render one catalog mount, or nothing when the dataset is not published.
	 *
	 * @param array $atts id, layout, full_bleed.
	 * @return string
	 */
	public static function render_catalog( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'         => '',
				'layout'     => '',
				'full_bleed' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'yom_sheep'
		);

		$requested = absint( $atts['id'] );
		$post_id   = $requested > 0 ? $requested : Core::get_published_dataset_id();
		$can       = function_exists( 'current_user_can' ) && current_user_can( Schema::manage_cap() );
		$access    = Core::catalog_visibility( $post_id, $can );
		if ( 'render' !== $access ) {
			if ( 'admin-notice' === $access ) {
				return '<p class="yom-sheep-admin-notice">' . esc_html__( 'This Yet One More SheeP catalog is not published.', 'yet-one-more-sheep' ) . '</p>';
			}
			return '';
		}

		$rows    = self::read_meta_array( $post_id, '_yom_sheep_data' );
		$headers = self::read_meta_array( $post_id, '_yom_sheep_headers' );
		$map     = Schema::sanitize_stored_map( self::read_meta_array( $post_id, '_yom_sheep_map' ), array_map( 'strval', $headers ) );
		$settings = Schema::sanitize_settings( self::read_meta_array( $post_id, '_yom_sheep_settings' ) );
		$quote    = Schema::sanitize_quote_settings( self::read_meta_array( $post_id, '_yom_sheep_quote_settings' ) );

		if ( in_array( $atts['layout'], Schema::LAYOUTS, true ) ) {
			$settings['layout'] = $atts['layout'];
		}
		$bleed = strtolower( trim( (string) $atts['full_bleed'] ) );
		if ( in_array( $bleed, array( '1', 'true', 'on' ), true ) ) {
			$settings['full_bleed'] = true;
		} elseif ( in_array( $bleed, array( '0', 'false', 'off' ), true ) ) {
			$settings['full_bleed'] = false;
		}

		$normalized = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$clean_row = array();
			foreach ( $row as $col_key => $cell_value ) {
				if ( is_int( $col_key ) ) {
					$col_key = (string) $col_key;
				}
				if ( ! is_string( $col_key ) || ! is_scalar( $cell_value ) ) {
					continue;
				}
				$clean_row[ $col_key ] = self::normalize_cell( $cell_value );
			}
			$normalized[] = $clean_row;
		}

		$header_list = array();
		foreach ( $headers as $header ) {
			if ( is_scalar( $header ) ) {
				$header_list[] = (string) $header;
			}
		}

		$page_url = '';
		if ( ! empty( $quote['quote_page_id'] ) && function_exists( 'get_permalink' ) ) {
			$permalink = get_permalink( (int) $quote['quote_page_id'] );
			$page_url  = is_string( $permalink ) ? $permalink : '';
		}

		self::enqueue_catalog_assets();
		$instance = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'ys-' ) : 'ys-' . wp_rand( 1, 999999 );
		$config   = array(
			'schemaVersion' => 1,
			'datasetId'     => (int) $post_id,
			'headers'       => $header_list,
			'rows'          => $normalized,
			'map'           => $map,
			'settings'      => array(
				'layout'     => $settings['layout'],
				'per_page'   => (int) $settings['per_page'],
				'full_bleed' => ! empty( $settings['full_bleed'] ),
			),
			'quote'         => array(
				'enable'         => '1' === $quote['enable'],
				'provider'       => $quote['provider'],
				'quote_page_url' => $page_url,
				'target_class'   => $quote['target_class'],
				'max_items'      => (int) $quote['max_items'],
				'endpoint_url'   => admin_url( 'admin-ajax.php' ),
				'ajax_action'    => 'yom_sheep_submit_quote',
				'nonce'          => ( '1' === $quote['enable'] && 'native' === $quote['provider'] ) ? wp_create_nonce( 'yom_sheep_quote_nonce' ) : '',
			),
			'i18n'          => self::catalog_i18n(),
		);

		$boot = '(window.YomSheepBoot=window.YomSheepBoot||[]).push({instanceId:'
			. wp_json_encode( $instance )
			. ',config:' . Schema::json_boot_expression( $config )
			. '});if(window.YomSheepWP&&typeof window.YomSheepWP.boot==="function"){window.YomSheepWP.boot();}';
		wp_add_inline_script( 'yom-sheep-wp', $boot, 'after' );

		return '<div class="yom-sheep" data-yom-sheep-instance="' . esc_attr( $instance )
			. '" data-yom-sheep-dataset="' . esc_attr( (string) absint( $post_id ) ) . '"></div>';
	}

	/**
	 * Quote pages without a catalog still need the payload bridge.
	 */
	public function enqueue_quote_page_bridge() {
		if ( ! function_exists( 'is_singular' ) || ! is_singular() ) {
			return;
		}
		$page_id = (int) get_queried_object_id();
		if ( $page_id < 1 || ! self::is_quote_page( $page_id ) ) {
			return;
		}
		self::enqueue_catalog_assets();
		$config = self::quote_page_config( $page_id );
		$boot   = 'window.YomSheepQuotePage=' . Schema::json_boot_expression( $config ) . ';';
		wp_add_inline_script( 'yom-sheep-wp', $boot, 'before' );
	}

	/**
	 * Build the browser quote-page bridge configuration for a given page ID.
	 *
	 * @param int $page_id Current page ID.
	 * @return array<string, mixed>
	 */
	public static function quote_page_config( $page_id ) {
		$page_id          = (int) $page_id;
		$matched_targets  = array();
		$fallback_targets = array();
		$dataset_targets  = array();

		foreach ( self::published_dataset_ids() as $pid ) {
			$quote  = Schema::sanitize_quote_settings( self::read_meta_array( $pid, '_yom_sheep_quote_settings' ) );
			$target = isset( $quote['target_class'] ) ? (string) $quote['target_class'] : '';
			if ( '' !== $target ) {
				$dataset_targets[ (string) $pid ] = $target;
				$fallback_targets[]               = $target;
				if ( (int) $quote['quote_page_id'] === $page_id ) {
					$matched_targets[] = $target;
				}
			}
		}

		$target_classes = ! empty( $matched_targets ) ? $matched_targets : $fallback_targets;
		$target_classes = array_values( array_unique( array_filter( $target_classes ) ) );
		$primary_target = ! empty( $target_classes ) ? $target_classes[0] : 'yom-sheep-quote-data';

		return array(
			'targetClass'            => $primary_target,
			'targetClasses'          => $target_classes,
			'datasetTargetClasses'   => $dataset_targets,
			'payloadFieldName'       => 'yom-sheep-payload',
			'legacyPayloadFieldName' => 'nyu-sfs-payload',
			'storageKey'             => 'yom_sheep_quote_payload',
			'i18n'                   => array_merge( self::catalog_i18n(), self::quote_page_i18n() ),
		);
	}

	/**
	 * @param int $page_id Current page.
	 * @return bool
	 */
	public static function is_quote_page( $page_id ) {
		$page_id = (int) $page_id;
		if ( $page_id < 1 ) {
			return false;
		}
		$candidates = array(
			(int) get_option( 'yom_sheep_quote_page_id' ),
			(int) get_option( 'yom_sheep_auto_gf_page_id' ),
			(int) get_option( 'yom_sheep_auto_cf7_page_id' ),
			(int) get_option( 'nyu_sfs_auto_gf_page_id' ),
			(int) get_option( 'nyu_sfs_auto_cf7_page_id' ),
		);
		foreach ( self::published_dataset_ids() as $pid ) {
			$quote   = Schema::sanitize_quote_settings( self::read_meta_array( $pid, '_yom_sheep_quote_settings' ) );
			$qp_id   = (int) $quote['quote_page_id'];
			if ( $qp_id > 0 ) {
				$candidates[] = $qp_id;
			}
		}
		return in_array( $page_id, $candidates, true );
	}

	/**
	 * Published dataset IDs, including the default fallback when present.
	 *
	 * @return int[]
	 */
	private static function published_dataset_ids() {
		$ids     = method_exists( Core::class, 'published_ids' ) ? Core::published_ids() : array();
		$default = Core::get_published_dataset_id();
		if ( $default > 0 && ! in_array( $default, $ids, true ) ) {
			array_unshift( $ids, $default );
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	/**
	 * Enqueue the Wave 2 filenames. Handles are registered on wp_enqueue_scripts.
	 */
	private static function enqueue_catalog_assets() {
		if ( ! wp_style_is( 'yom-sheep-css', 'registered' ) ) {
			$frontend = self::instance();
			$frontend->register_assets();
		}
		wp_enqueue_style( 'yom-sheep-css' );
		wp_enqueue_script( 'yom-sheep-core' );
		wp_enqueue_script( 'yom-sheep-wp' );
	}

	/**
	 * @param int    $post_id Dataset id.
	 * @param string $key     Meta key.
	 * @return array
	 */
	private static function read_meta_array( $post_id, $key ) {
		$raw = get_post_meta( $post_id, $key, true );
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( ! is_string( $raw ) || $raw === '' ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}
		$decoded = json_decode( stripslashes( $raw ), true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Strings the portable engine and the WordPress adapter render.
	 *
	 * Keys and `{placeholder}` tokens match yom-sheep-core.js DEFAULT_I18N,
	 * the modal keys read by yom-sheep-wp.js, and Quote_Rebuilder mail labels.
	 * Do not switch these to sprintf.
	 *
	 * @return array<string, string>
	 */
	public static function catalog_i18n() {
		return array(
			'catalog_title'      => __( 'Catalog', 'yet-one-more-sheep' ),
			'search_label'       => __( 'Search catalog', 'yet-one-more-sheep' ),
			'search_placeholder' => __( 'Search items…', 'yet-one-more-sheep' ),
			'filters'            => __( 'Filters', 'yet-one-more-sheep' ),
			'filters_title'      => __( 'Filter by', 'yet-one-more-sheep' ),
			'filters_open'       => __( 'Show filters', 'yet-one-more-sheep' ),
			'filters_close'      => __( 'Close filters', 'yet-one-more-sheep' ),
			'filter_column'      => __( 'Filter {column}', 'yet-one-more-sheep' ),
			'clear_filters'      => __( 'Clear all filters', 'yet-one-more-sheep' ),
			'results'            => __( 'Results', 'yet-one-more-sheep' ),
			'count_zero'         => __( 'No items match your search.', 'yet-one-more-sheep' ),
			'count_range'        => __( 'Showing {from}–{to} of {total} items', 'yet-one-more-sheep' ),
			'count_one'          => __( 'Showing 1 of 1 item', 'yet-one-more-sheep' ),
			'pagination'         => __( 'Pagination', 'yet-one-more-sheep' ),
			'page_prev'          => __( 'Previous page', 'yet-one-more-sheep' ),
			'page_next'          => __( 'Next page', 'yet-one-more-sheep' ),
			'page_n'             => __( 'Page {n}', 'yet-one-more-sheep' ),
			'per_page'           => __( 'Items per page', 'yet-one-more-sheep' ),
			'layout_label'       => __( 'Layout', 'yet-one-more-sheep' ),
			'layout_grid'        => __( 'Card grid', 'yet-one-more-sheep' ),
			'layout_table'       => __( 'Sortable table', 'yet-one-more-sheep' ),
			'sort_asc'           => __( 'Sort ascending', 'yet-one-more-sheep' ),
			'sort_desc'          => __( 'Sort descending', 'yet-one-more-sheep' ),
			'sort_by'            => __( 'Sort by {column}', 'yet-one-more-sheep' ),
			'add_quote'          => __( 'Add to quote', 'yet-one-more-sheep' ),
			'in_quote'           => __( 'In quote', 'yet-one-more-sheep' ),
			'remove_quote'       => __( 'Remove from quote', 'yet-one-more-sheep' ),
			'row_quote'          => __( 'Add {title} to quote', 'yet-one-more-sheep' ),
			'quote_bar'          => __( 'Quote selection', 'yet-one-more-sheep' ),
			'quote_count'        => __( '{n} items in quote', 'yet-one-more-sheep' ),
			'quote_view'         => __( 'View quote', 'yet-one-more-sheep' ),
			'quote_title'        => __( 'Your quote', 'yet-one-more-sheep' ),
			'quote_empty'        => __( 'Your quote is empty. Add items from the catalog.', 'yet-one-more-sheep' ),
			'quote_total'        => __( 'Total Items: {n}', 'yet-one-more-sheep' ),
			'quote_units'        => __( 'Total units: {n}', 'yet-one-more-sheep' ),
			'quantity'           => __( 'Quantity', 'yet-one-more-sheep' ),
			'qty_dec'            => __( 'Decrease quantity', 'yet-one-more-sheep' ),
			'qty_inc'            => __( 'Increase quantity', 'yet-one-more-sheep' ),
			'qty_for'            => __( 'Quantity for {title}', 'yet-one-more-sheep' ),
			'request_quote'      => __( 'Request Quote', 'yet-one-more-sheep' ),
			'print_quote'        => __( 'Print Quote', 'yet-one-more-sheep' ),
			'clear_quote'        => __( 'Clear quote', 'yet-one-more-sheep' ),
			'quote_cleared'      => __( 'Quote cleared.', 'yet-one-more-sheep' ),
			'quote_added'        => __( 'Added to quote.', 'yet-one-more-sheep' ),
			'quote_removed'      => __( 'Removed from quote.', 'yet-one-more-sheep' ),
			'quote_max'          => __( 'You can request up to {n} items.', 'yet-one-more-sheep' ),
			'quote_emitted'      => __( 'Quote request prepared ({n} items).', 'yet-one-more-sheep' ),
			'quote_empty_warn'   => __( 'Add at least one item first.', 'yet-one-more-sheep' ),
			'close'              => __( 'Close', 'yet-one-more-sheep' ),
			'image_view'         => __( 'View image of {title}', 'yet-one-more-sheep' ),
			'image_alt'          => __( 'Product image: {title}', 'yet-one-more-sheep' ),
			'image_fallback'     => __( 'Product image', 'yet-one-more-sheep' ),
			'item_n'             => __( 'Item {n}', 'yet-one-more-sheep' ),
			'no_results_title'   => __( 'Nothing found', 'yet-one-more-sheep' ),
			'no_results_hint'    => __( 'Try a different search term or clear some filters.', 'yet-one-more-sheep' ),
			'table_caption'      => __( 'Catalog data table', 'yet-one-more-sheep' ),
			'quote_drawer'       => __( 'Quote drawer', 'yet-one-more-sheep' ),
			'selectedItems'      => __( '{count} item(s) selected', 'yet-one-more-sheep' ),
			'quoteTitle'         => __( 'Request a quote', 'yet-one-more-sheep' ),
			'nameLabel'          => __( 'Name', 'yet-one-more-sheep' ),
			'emailLabel'         => __( 'Email', 'yet-one-more-sheep' ),
			'phoneLabel'         => __( 'Phone', 'yet-one-more-sheep' ),
			'noteLabel'          => __( 'Note', 'yet-one-more-sheep' ),
			'submitQuote'        => __( 'Send quote request', 'yet-one-more-sheep' ),
			'submitting'         => __( 'Sending…', 'yet-one-more-sheep' ),
			'quoteSuccess'         => __( 'Thanks. Your quote request was sent.', 'yet-one-more-sheep' ),
			'quoteSent'            => __( 'Sent', 'yet-one-more-sheep' ),
			'quoteError'           => __( 'The quote could not be sent. Please try again.', 'yet-one-more-sheep' ),
			'quoteNetworkError'    => __( 'The quote could not be sent because of a network error. Please try again.', 'yet-one-more-sheep' ),
			'quoteEndpointMissing' => __( 'Quote endpoint is not configured. Please contact the site owner.', 'yet-one-more-sheep' ),
			'quoteRowFallback'     => __( 'Row {n}', 'yet-one-more-sheep' ),
			'quoteBodyHeader'      => __( '--- Quote Request ---', 'yet-one-more-sheep' ),
			'quoteTotalItems'      => __( 'Total Items: {count}', 'yet-one-more-sheep' ),
			'quoteItemHeading'     => __( 'Item {index}:', 'yet-one-more-sheep' ),
			'quoteItemQuantity'    => __( 'Quantity: {qty}', 'yet-one-more-sheep' ),
			'quoteVisitorNote'     => __( 'Visitor note: {note}', 'yet-one-more-sheep' ),
			'quoteRefusal'         => __( 'No catalog lines could be rebuilt. Client-supplied prices and text were not mailed.', 'yet-one-more-sheep' ),
			'printDatasetPrefix'   => __( 'Dataset {id}', 'yet-one-more-sheep' ),
		);
	}

	/**
	 * Saved-quote card strings for window.YomSheepQuotePage.i18n.
	 *
	 * `{placeholder}` tokens are replaced by the quote-page script.
	 *
	 * @return array<string, string>
	 */
	public static function quote_page_i18n() {
		return array(
			'savedQuoteLabel'   => __( 'Saved quote selection', 'yet-one-more-sheep' ),
			'savedQuoteTitle'   => __( 'Your saved quote', 'yet-one-more-sheep' ),
			'savedQuoteMeta'    => __( 'Dataset {dataset} · {items} items · {units} units total', 'yet-one-more-sheep' ),
			'savedQuoteLine'    => __( 'Item {n} — catalog row {row}, quantity {qty}', 'yet-one-more-sheep' ),
			'savedQuoteHint'    => __( 'The selection has been filled into the quote form below. Submit the form to send your request.', 'yet-one-more-sheep' ),
			'savedQuoteClear'   => __( 'Clear saved quote', 'yet-one-more-sheep' ),
			'savedQuoteCleared' => __( 'Saved quote cleared.', 'yet-one-more-sheep' ),
		);
	}
}
