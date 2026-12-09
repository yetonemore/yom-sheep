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
	 * Shortcode entry. Canonical tag is [yom_sheep]; legacy tags stay as aliases.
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
				return '<p class="yom-sheep-admin-notice">' . esc_html__( 'This Yet One More SheeP catalog is not published.', 'yom-sheep' ) . '</p>';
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
		$target = 'yom-sheep-quote-data';
		$published = Core::get_published_dataset_id();
		if ( $published ) {
			$quote  = Schema::sanitize_quote_settings( self::read_meta_array( $published, '_yom_sheep_quote_settings' ) );
			$target = $quote['target_class'];
		}
		$config = array(
			'targetClass'             => $target,
			'payloadFieldName'        => 'yom-sheep-payload',
			'legacyPayloadFieldName'  => 'nyu-sfs-payload',
			'storageKey'              => 'yom_sheep_quote_payload',
			'i18n'                    => array_merge( self::catalog_i18n(), self::quote_page_i18n() ),
		);
		$boot = 'window.YomSheepQuotePage=' . Schema::json_boot_expression( $config ) . ';';
		wp_add_inline_script( 'yom-sheep-wp', $boot, 'before' );
	}

	/**
	 * @param int $page_id Current page.
	 * @return bool
	 */
	private static function is_quote_page( $page_id ) {
		$candidates = array(
			(int) get_option( 'yom_sheep_quote_page_id' ),
			(int) get_option( 'yom_sheep_auto_gf_page_id' ),
			(int) get_option( 'yom_sheep_auto_cf7_page_id' ),
			(int) get_option( 'nyu_sfs_auto_gf_page_id' ),
			(int) get_option( 'nyu_sfs_auto_cf7_page_id' ),
		);
		$published = Core::get_published_dataset_id();
		if ( $published ) {
			$quote        = Schema::sanitize_quote_settings( self::read_meta_array( $published, '_yom_sheep_quote_settings' ) );
			$candidates[] = (int) $quote['quote_page_id'];
		}
		return in_array( (int) $page_id, $candidates, true );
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
			'catalog_title'      => __( 'Catalog', 'yom-sheep' ),
			'search_label'       => __( 'Search catalog', 'yom-sheep' ),
			'search_placeholder' => __( 'Search items…', 'yom-sheep' ),
			'filters'            => __( 'Filters', 'yom-sheep' ),
			'filters_title'      => __( 'Filter by', 'yom-sheep' ),
			'filters_open'       => __( 'Show filters', 'yom-sheep' ),
			'filters_close'      => __( 'Close filters', 'yom-sheep' ),
			'filter_column'      => __( 'Filter {column}', 'yom-sheep' ),
			'clear_filters'      => __( 'Clear all filters', 'yom-sheep' ),
			'results'            => __( 'Results', 'yom-sheep' ),
			'count_zero'         => __( 'No items match your search.', 'yom-sheep' ),
			'count_range'        => __( 'Showing {from}–{to} of {total} items', 'yom-sheep' ),
			'count_one'          => __( 'Showing 1 of 1 item', 'yom-sheep' ),
			'pagination'         => __( 'Pagination', 'yom-sheep' ),
			'page_prev'          => __( 'Previous page', 'yom-sheep' ),
			'page_next'          => __( 'Next page', 'yom-sheep' ),
			'page_n'             => __( 'Page {n}', 'yom-sheep' ),
			'per_page'           => __( 'Items per page', 'yom-sheep' ),
			'layout_label'       => __( 'Layout', 'yom-sheep' ),
			'layout_grid'        => __( 'Card grid', 'yom-sheep' ),
			'layout_table'       => __( 'Sortable table', 'yom-sheep' ),
			'sort_asc'           => __( 'Sort ascending', 'yom-sheep' ),
			'sort_desc'          => __( 'Sort descending', 'yom-sheep' ),
			'sort_by'            => __( 'Sort by {column}', 'yom-sheep' ),
			'add_quote'          => __( 'Add to quote', 'yom-sheep' ),
			'in_quote'           => __( 'In quote', 'yom-sheep' ),
			'remove_quote'       => __( 'Remove from quote', 'yom-sheep' ),
			'row_quote'          => __( 'Add {title} to quote', 'yom-sheep' ),
			'quote_bar'          => __( 'Quote selection', 'yom-sheep' ),
			'quote_count'        => __( '{n} items in quote', 'yom-sheep' ),
			'quote_view'         => __( 'View quote', 'yom-sheep' ),
			'quote_title'        => __( 'Your quote', 'yom-sheep' ),
			'quote_empty'        => __( 'Your quote is empty. Add items from the catalog.', 'yom-sheep' ),
			'quote_total'        => __( 'Total Items: {n}', 'yom-sheep' ),
			'quote_units'        => __( 'Total units: {n}', 'yom-sheep' ),
			'quantity'           => __( 'Quantity', 'yom-sheep' ),
			'qty_dec'            => __( 'Decrease quantity', 'yom-sheep' ),
			'qty_inc'            => __( 'Increase quantity', 'yom-sheep' ),
			'qty_for'            => __( 'Quantity for {title}', 'yom-sheep' ),
			'request_quote'      => __( 'Request Quote', 'yom-sheep' ),
			'print_quote'        => __( 'Print Quote', 'yom-sheep' ),
			'clear_quote'        => __( 'Clear quote', 'yom-sheep' ),
			'quote_cleared'      => __( 'Quote cleared.', 'yom-sheep' ),
			'quote_added'        => __( 'Added to quote.', 'yom-sheep' ),
			'quote_removed'      => __( 'Removed from quote.', 'yom-sheep' ),
			'quote_max'          => __( 'You can request up to {n} items.', 'yom-sheep' ),
			'quote_emitted'      => __( 'Quote request prepared ({n} items).', 'yom-sheep' ),
			'quote_empty_warn'   => __( 'Add at least one item first.', 'yom-sheep' ),
			'close'              => __( 'Close', 'yom-sheep' ),
			'image_view'         => __( 'View image of {title}', 'yom-sheep' ),
			'image_alt'          => __( 'Product image: {title}', 'yom-sheep' ),
			'image_fallback'     => __( 'Product image', 'yom-sheep' ),
			'item_n'             => __( 'Item {n}', 'yom-sheep' ),
			'no_results_title'   => __( 'Nothing found', 'yom-sheep' ),
			'no_results_hint'    => __( 'Try a different search term or clear some filters.', 'yom-sheep' ),
			'table_caption'      => __( 'Catalog data table', 'yom-sheep' ),
			'quote_drawer'       => __( 'Quote drawer', 'yom-sheep' ),
			'selectedItems'      => __( '{count} item(s) selected', 'yom-sheep' ),
			'quoteTitle'         => __( 'Request a quote', 'yom-sheep' ),
			'nameLabel'          => __( 'Name', 'yom-sheep' ),
			'emailLabel'         => __( 'Email', 'yom-sheep' ),
			'phoneLabel'         => __( 'Phone', 'yom-sheep' ),
			'noteLabel'          => __( 'Note', 'yom-sheep' ),
			'submitQuote'        => __( 'Send quote request', 'yom-sheep' ),
			'submitting'         => __( 'Sending…', 'yom-sheep' ),
			'quoteSuccess'         => __( 'Thanks. Your quote request was sent.', 'yom-sheep' ),
			'quoteSent'            => __( 'Sent', 'yom-sheep' ),
			'quoteError'           => __( 'The quote could not be sent. Please try again.', 'yom-sheep' ),
			'quoteNetworkError'    => __( 'The quote could not be sent because of a network error. Please try again.', 'yom-sheep' ),
			'quoteEndpointMissing' => __( 'Quote endpoint is not configured. Please contact the site owner.', 'yom-sheep' ),
			'quoteRowFallback'     => __( 'Row {n}', 'yom-sheep' ),
			'quoteBodyHeader'      => __( '--- Quote Request ---', 'yom-sheep' ),
			'quoteTotalItems'      => __( 'Total Items: {count}', 'yom-sheep' ),
			'quoteItemHeading'     => __( 'Item {index}:', 'yom-sheep' ),
			'quoteItemQuantity'    => __( 'Quantity: {qty}', 'yom-sheep' ),
			'quoteVisitorNote'     => __( 'Visitor note: {note}', 'yom-sheep' ),
			'quoteRefusal'         => __( 'No catalog lines could be rebuilt. Client-supplied prices and text were not mailed.', 'yom-sheep' ),
			'printDatasetPrefix'   => __( 'Dataset {id}', 'yom-sheep' ),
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
			'savedQuoteLabel'   => __( 'Saved quote selection', 'yom-sheep' ),
			'savedQuoteTitle'   => __( 'Your saved quote', 'yom-sheep' ),
			'savedQuoteMeta'    => __( 'Dataset {dataset} · {items} items · {units} units total', 'yom-sheep' ),
			'savedQuoteLine'    => __( 'Item {n} — catalog row {row}, quantity {qty}', 'yom-sheep' ),
			'savedQuoteHint'    => __( 'The selection has been filled into the quote form below. Submit the form to send your request.', 'yom-sheep' ),
			'savedQuoteClear'   => __( 'Clear saved quote', 'yom-sheep' ),
			'savedQuoteCleared' => __( 'Saved quote cleared.', 'yom-sheep' ),
		);
	}
}
