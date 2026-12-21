<?php
/**
 * Mail-hook adapter for BL-012 (CF7) and BL-013 (Gravity Forms).
 *
 * The posted quote field is replaced with Quote_Rebuilder::mail_text()
 * from a published dataset. Client prices are not copied into the mail.
 *
 * @package YomSheep
 */

namespace YomSheep;

use YomSheep\Security\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Replace the posted quote field with the server-built body.
 */
class Quote_Mail {

	/**
	 * Translated copies of Quote_Rebuilder::default_mail_labels().
	 * `{n}` must stay in the total and item heading strings.
	 *
	 * @return array<string, string>
	 */
	public static function mail_labels() {
		if ( ! function_exists( '__' ) ) {
			return array();
		}
		return array(
			'quoteBodyHeader'   => __( '--- Quote Request ---', 'yet-one-more-sheep' ),
			'quoteTotalItems'   => __( 'Total Items: {n}', 'yet-one-more-sheep' ),
			'quoteItemHeading'  => __( 'Item {n}', 'yet-one-more-sheep' ),
			'quoteItemQuantity' => __( 'Quantity', 'yet-one-more-sheep' ),
			'quoteVisitorNote'  => __( 'Visitor note', 'yet-one-more-sheep' ),
			'quoteRefusal'      => __( "--- Quote Request ---\nNo catalog lines could be rebuilt. Client-supplied prices and text were not mailed.\n", 'yet-one-more-sheep' ),
		);
	}

	/**
	 * Register the two form hooks. Neither runs unless that plugin submits.
	 */
	public static function boot() {
		add_filter( 'gform_save_field_value', array( __CLASS__, 'gravity_save_field_value' ), 10, 4 );
		add_filter( 'wpcf7_posted_data', array( __CLASS__, 'cf7_posted_data' ), 10, 1 );
	}

	/**
	 * @param mixed  $value Submitted field value.
	 * @param array  $entry Unused.
	 * @param object $field Gravity Forms field.
	 * @param array  $form  Unused.
	 * @return mixed
	 */
	public static function gravity_save_field_value( $value, $entry, $field, $form ) {
		unset( $entry, $form );
		if ( ! is_object( $field ) || ! self::is_quote_field( $field ) ) {
			return $value;
		}
		return self::replace_posted( $value );
	}

	/**
	 * @param mixed $posted CF7 posted data.
	 * @return mixed
	 */
	public static function cf7_posted_data( $posted ) {
		if ( ! is_array( $posted ) ) {
			return $posted;
		}
		$replaced = array();
		foreach ( array( 'yom-sheep-payload', 'nyu-sfs-payload' ) as $key ) {
			if ( array_key_exists( $key, $posted ) ) {
				$posted[ $key ]   = self::replace_posted( $posted[ $key ] );
				$replaced[ $key ] = true;
			}
		}
		if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
			return $posted;
		}
		$form = \WPCF7_ContactForm::get_current();
		if ( ! is_object( $form ) || ! method_exists( $form, 'scan_form_tags' ) ) {
			return $posted;
		}
		$tags = $form->scan_form_tags();
		if ( ! is_array( $tags ) ) {
			return $posted;
		}
		$classes = self::cf7_quote_classes();
		foreach ( $tags as $tag ) {
			if ( ! is_object( $tag ) || ! isset( $tag->name ) ) {
				continue;
			}
			$name = (string) $tag->name;
			if ( $name === '' || isset( $replaced[ $name ] ) || ! array_key_exists( $name, $posted ) ) {
				continue;
			}
			$options = isset( $tag->options ) && is_array( $tag->options ) ? $tag->options : array();
			foreach ( $options as $option ) {
				if ( ! is_string( $option ) || strpos( $option, 'class:' ) !== 0 ) {
					continue;
				}
				$class = substr( $option, 6 );
				if ( in_array( $class, $classes, true ) ) {
					$posted[ $name ]   = self::replace_posted( $posted[ $name ] );
					$replaced[ $name ] = true;
					break;
				}
			}
		}
		return $posted;
	}

	/**
	 * Classes that mark a Contact Form 7 field as the quote payload.
	 *
	 * @return string[]
	 */
	private static function cf7_quote_classes() {
		$classes = array_merge(
			array( 'yom-sheep-quote-data', 'nyu-sfs-quote-data' ),
			self::published_target_classes()
		);
		return array_values( array_unique( array_filter( $classes ) ) );
	}

	/**
	 * Target classes stored across all published datasets.
	 *
	 * @return string[]
	 */
	private static function published_target_classes() {
		if ( ! class_exists( Core::class ) || ! function_exists( 'get_post_meta' ) ) {
			return array();
		}
		$ids     = method_exists( Core::class, 'published_ids' ) ? Core::published_ids() : array();
		$default = Core::get_published_dataset_id();
		if ( $default > 0 && ! in_array( $default, $ids, true ) ) {
			$ids[] = $default;
		}
		$classes = array();
		foreach ( $ids as $published ) {
			$published = absint( $published );
			if ( $published < 1 ) {
				continue;
			}
			$quote = self::decode_meta( get_post_meta( $published, '_yom_sheep_quote_settings', true ) );
			$quote = Schema::sanitize_quote_settings( is_array( $quote ) ? $quote : array() );
			if ( ! empty( $quote['target_class'] ) ) {
				$classes[] = (string) $quote['target_class'];
			}
		}
		return array_values( array_unique( $classes ) );
	}

	/**
	 * A dataset can be quoted only when it is a published Yet One More SheeP dataset.
	 *
	 * @param string $post_type Post type slug.
	 * @param string $status    `_yom_sheep_status` value.
	 * @return bool
	 */
	public static function dataset_is_quotable( $post_type, $status ) {
		return 'yom_sheep_dataset' === $post_type && 'published' === $status;
	}

	/**
	 * @param object $field Form field.
	 * @return bool
	 */
	private static function is_quote_field( $field ) {
		$name  = isset( $field->inputName ) ? (string) $field->inputName : '';
		$class = isset( $field->cssClass ) ? (string) $field->cssClass : '';
		if ( in_array( $name, array( 'yom_sheep_quote_payload', 'nyu_sfs_quote_payload' ), true ) ) {
			return true;
		}
		$needles = array_values(
			array_unique(
				array_merge(
					array( 'yom-sheep-quote-data', 'nyu-sfs-quote-data' ),
					self::published_target_classes()
				)
			)
		);
		foreach ( $needles as $needle ) {
			if ( $needle !== '' && false !== strpos( $class, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param mixed $raw Posted quote field.
	 * @return string Mailed body. Never returns the raw client string.
	 */
	public static function replace_posted( $raw ) {
		$labels  = self::mail_labels();
		$decoded = json_decode( is_string( $raw ) ? $raw : '', true );
		if ( ! is_array( $decoded ) && is_string( $raw ) ) {
			$decoded = json_decode( stripslashes( $raw ), true );
		}
		if ( ! is_array( $decoded ) || (int) ( $decoded['v'] ?? 0 ) !== 1 ) {
			return Quote_Rebuilder::refusal( $labels );
		}
		$catalog = self::catalog_for_dataset( $decoded['dataset_id'] ?? 0 );
		if ( null === $catalog ) {
			return Quote_Rebuilder::refusal( $labels );
		}
		if ( '1' !== ( $catalog['quote']['enable'] ?? '0' ) ) {
			return Quote_Rebuilder::refusal( $labels );
		}
		return Quote_Rebuilder::mail_text( $catalog['rows'], $catalog['map'], $decoded, $catalog['max'], $labels );
	}

	/**
	 * Load stored rows for a published dataset only.
	 *
	 * @param mixed $dataset_id Client-supplied dataset id.
	 * @return array{rows: array, map: array, max: int, quote: array}|null
	 */
	public static function catalog_for_dataset( $dataset_id ) {
		$dataset_id = absint( $dataset_id );
		if ( $dataset_id < 1 || ! function_exists( 'get_post' ) ) {
			return null;
		}
		$post = get_post( $dataset_id );
		if ( ! $post ) {
			return null;
		}
		$status = function_exists( 'get_post_meta' ) ? (string) get_post_meta( $dataset_id, '_yom_sheep_status', true ) : '';
		if ( ! self::dataset_is_quotable( $post->post_type, $status ) ) {
			return null;
		}
		$rows    = self::decode_meta( get_post_meta( $dataset_id, '_yom_sheep_data', true ) );
		$map     = self::decode_meta( get_post_meta( $dataset_id, '_yom_sheep_map', true ) );
		$headers = self::decode_meta( get_post_meta( $dataset_id, '_yom_sheep_headers', true ) );
		if ( ! is_array( $rows ) || ! is_array( $map ) ) {
			return null;
		}
		$allowed = is_array( $headers ) ? array_map( 'strval', $headers ) : array();
		$map     = Schema::sanitize_stored_map( $map, $allowed );
		$quote   = self::decode_meta( get_post_meta( $dataset_id, '_yom_sheep_quote_settings', true ) );
		$quote   = Schema::sanitize_quote_settings( is_array( $quote ) ? $quote : array() );
		$max     = (int) $quote['max_items'];
		if ( $max < 1 || $max > Schema::MAX_ITEMS ) {
			$max = Schema::DEFAULT_MAX_ITEMS;
		}
		return array(
			'rows'  => $rows,
			'map'   => $map,
			'max'   => $max,
			'quote' => $quote,
		);
	}

	/**
	 * @param mixed $raw Post meta value.
	 * @return mixed
	 */
	private static function decode_meta( $raw ) {
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( ! is_string( $raw ) || $raw === '' ) {
			return null;
		}
		$decoded = json_decode( $raw, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}
		$decoded = json_decode( stripslashes( $raw ), true );
		return is_array( $decoded ) ? $decoded : null;
	}
}
