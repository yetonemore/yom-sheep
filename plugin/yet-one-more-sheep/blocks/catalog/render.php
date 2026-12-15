<?php
/**
 * Server render for the Yet One More SheeP Catalog block.
 *
 * @package YomSheep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'yom_sheep_render_catalog_block' ) ) {
	/**
	 * Echo the catalog block.
	 *
	 * @param mixed $attributes Block attributes.
	 */
	function yom_sheep_render_catalog_block( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$dataset_id = isset( $attributes['datasetId'] ) ? absint( $attributes['datasetId'] ) : 0;
		$layout     = isset( $attributes['layoutOverride'] ) ? sanitize_key( (string) $attributes['layoutOverride'] ) : '';
		if ( ! in_array( $layout, array( 'table', 'grid' ), true ) ) {
			$layout = '';
		}

		$full_bleed = '';
		if ( isset( $attributes['fullBleed'] ) ) {
			$raw_bleed = $attributes['fullBleed'];
			if ( true === $raw_bleed ) {
				$full_bleed = '1';
			} elseif ( is_string( $raw_bleed ) ) {
				$token = strtolower( trim( $raw_bleed ) );
				if ( in_array( $token, array( '1', 'true', 'on' ), true ) ) {
					$full_bleed = '1';
				} elseif ( in_array( $token, array( '0', 'false', 'off' ), true ) ) {
					$full_bleed = '0';
				}
			}
		}

		$markup = \YomSheep\Frontend::render_catalog(
			array(
				'id'         => $dataset_id > 0 ? (string) $dataset_id : '',
				'layout'     => $layout,
				'full_bleed' => $full_bleed,
			)
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Frontend::render_catalog() returns already-escaped catalog markup.
		echo $markup;
	}
}

yom_sheep_render_catalog_block( isset( $attributes ) && is_array( $attributes ) ? $attributes : array() );
