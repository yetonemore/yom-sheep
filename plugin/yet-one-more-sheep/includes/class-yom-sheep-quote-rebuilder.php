<?php
/**
 * Server-side quote line builder (BL-014).
 *
 * The browser may submit row indexes, quantities, and a visitor note.
 * Catalog cell text is read only from the stored rows and map passed in.
 * Client price, name, and free-text payloads are not copied into the mailed body.
 *
 * Safe to call from CLI tests. No WordPress dependency.
 *
 * @package YomSheep
 */

namespace YomSheep;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rebuild the plain-text quote body that mail hooks send.
 */
class Quote_Rebuilder {

	const MAX_SCAN = 200;
	const MAX_QTY  = 9999;
	const MAX_NOTE = 200;

	/**
	 * English mail labels. Empty or omitted keys keep these exact strings.
	 *
	 * `{n}` is replaced with the item count or 1-based item number.
	 * Callers may pass translated copies. This class does not call WordPress.
	 *
	 * @return array<string, string>
	 */
	public static function default_mail_labels() {
		return array(
			'quoteBodyHeader'   => '--- Quote Request ---',
			'quoteTotalItems'   => 'Total Items: {n}',
			'quoteItemHeading'  => 'Item {n}',
			'quoteItemQuantity' => 'Quantity',
			'quoteVisitorNote'  => 'Visitor note',
			'quoteRefusal'      => "--- Quote Request ---\nNo catalog lines could be rebuilt. Client-supplied prices and text were not mailed.\n",
		);
	}

	/**
	 * Body used when the client payload cannot be rebuilt.
	 * Must not contain any client-supplied text.
	 *
	 * @param array $labels Optional label overrides. See default_mail_labels().
	 * @return string
	 */
	public static function refusal( array $labels = array() ) {
		$resolved = self::resolve_labels( $labels );
		return $resolved['quoteRefusal'];
	}

	/**
	 * @param array $rows      Stored dataset rows, original index order.
	 * @param array $map       Stored column map keyed by header.
	 * @param mixed $client    JSON string or decoded selection array.
	 * @param int   $max_items Cap on mailed lines.
	 * @param array $labels    Optional label overrides. See default_mail_labels().
	 * @return string Plain-text body for the quote mail field.
	 */
	public static function mail_text( array $rows, array $map, $client, $max_items = 50, array $labels = array() ) {
		$labels    = self::resolve_labels( $labels );
		$selection = self::decode_selection( $client );
		if ( null === $selection ) {
			return $labels['quoteRefusal'];
		}

		$parsed_max = self::strict_non_negative_int( is_int( $max_items ) ? $max_items : ( is_string( $max_items ) ? $max_items : null ) );
		if ( null === $parsed_max || $parsed_max < 1 ) {
			$max_items = 1;
		} elseif ( $parsed_max > 100 ) {
			$max_items = 100;
		} else {
			$max_items = $parsed_max;
		}

		$lines = isset( $selection['lines'] ) && is_array( $selection['lines'] ) ? $selection['lines'] : array();
		$built = array();
		$seen  = array();
		$scan  = 0;

		foreach ( $lines as $line ) {
			if ( $scan >= self::MAX_SCAN || count( $built ) >= $max_items ) {
				break;
			}
			$scan++;
			if ( ! is_array( $line ) ) {
				continue;
			}
			$row_index = self::row_index( $line );
			if ( null === $row_index || isset( $seen[ $row_index ] ) ) {
				continue;
			}
			if ( ! isset( $rows[ $row_index ] ) || ! is_array( $rows[ $row_index ] ) ) {
				continue;
			}
			$qty = self::quantity( $line );
			if ( null === $qty ) {
				continue;
			}
			$seen[ $row_index ] = true;
			$built[]             = self::format_item( count( $built ) + 1, $rows[ $row_index ], $map, $qty, $line, $labels );
		}

		if ( empty( $built ) ) {
			return $labels['quoteRefusal'];
		}

		$body  = $labels['quoteBodyHeader'] . "\n";
		$body .= self::fill_count( $labels['quoteTotalItems'], count( $built ) ) . "\n\n";
		$body .= implode( "\n", $built );
		return $body;
	}

	/**
	 * Keep supplied label strings. Missing or empty keys stay English.
	 *
	 * @param array $labels Caller overrides.
	 * @return array<string, string>
	 */
	private static function resolve_labels( array $labels ) {
		$defaults = self::default_mail_labels();
		$resolved = array();
		foreach ( $defaults as $key => $english ) {
			$value = ( isset( $labels[ $key ] ) && is_string( $labels[ $key ] ) && $labels[ $key ] !== '' ) ? $labels[ $key ] : $english;
			if ( 'quoteRefusal' === $key ) {
				$resolved[ $key ] = $value;
				continue;
			}
			$resolved[ $key ] = self::one_line( $value );
			if ( $resolved[ $key ] === '' ) {
				$resolved[ $key ] = self::one_line( $english );
			}
		}
		return $resolved;
	}

	/**
	 * Replace `{n}` with a count. A template without the token still shows the number.
	 *
	 * @param string $template Label template.
	 * @param int    $number   Count or 1-based item number.
	 * @return string
	 */
	private static function fill_count( $template, $number ) {
		$number = (string) (int) $number;
		if ( false === strpos( $template, '{n}' ) ) {
			return $template . ' ' . $number;
		}
		return str_replace( '{n}', $number, $template );
	}

	/**
	 * @param mixed $client Raw field value.
	 * @return array|null
	 */
	private static function decode_selection( $client ) {
		if ( is_array( $client ) ) {
			$decoded = $client;
		} else {
			$raw     = (string) $client;
			$decoded = json_decode( $raw, true );
			if ( ! is_array( $decoded ) ) {
				$decoded = json_decode( stripslashes( $raw ), true );
			}
		}
		if ( ! is_array( $decoded ) ) {
			return null;
		}
		if ( (int) ( $decoded['v'] ?? 0 ) !== 1 ) {
			return null;
		}
		return $decoded;
	}

	/**
	 * @param array $line One client line.
	 * @return int|null
	 */
	private static function row_index( array $line ) {
		if ( ! array_key_exists( 'row', $line ) ) {
			return null;
		}
		$index = self::strict_non_negative_int( is_int( $line['row'] ) ? $line['row'] : ( is_string( $line['row'] ) ? $line['row'] : null ) );
		if ( null === $index ) {
			return null;
		}
		return $index;
	}

	/**
	 * Missing quantity means 1. Any other non-integer skips the line.
	 *
	 * @param array $line One client line.
	 * @return int|null
	 */
	private static function quantity( array $line ) {
		if ( ! array_key_exists( 'qty', $line ) || $line['qty'] === '' || $line['qty'] === null ) {
			return 1;
		}
		$qty = self::strict_non_negative_int( is_int( $line['qty'] ) ? $line['qty'] : ( is_string( $line['qty'] ) ? $line['qty'] : null ) );
		if ( null === $qty || $qty < 1 ) {
			return null;
		}
		if ( $qty > self::MAX_QTY ) {
			$qty = self::MAX_QTY;
		}
		return $qty;
	}

	/**
	 * @param int    $number 1-based item number.
	 * @param array  $row    Stored row.
	 * @param array  $map    Stored map.
	 * @param int    $qty    Clamped quantity.
	 * @param array  $line   Client line, used only for the visitor note.
	 * @param array  $labels Resolved mail labels.
	 * @return string
	 */
	private static function format_item( $number, array $row, array $map, $qty, array $line, array $labels ) {
		$block = self::fill_count( $labels['quoteItemHeading'], $number ) . ":\n";
		foreach ( $map as $header => $cfg ) {
			if ( ! is_array( $cfg ) || ! self::included( $cfg ) ) {
				continue;
			}
			$header = (string) $header;
			if ( $header === '' || ! array_key_exists( $header, $row ) ) {
				continue;
			}
			$value = self::one_line( $row[ $header ] );
			if ( $value === '' ) {
				continue;
			}
			$label  = isset( $cfg['label'] ) ? self::one_line( $cfg['label'] ) : '';
			if ( $label === '' ) {
				$label = self::one_line( $header );
			}
			$block .= '- ' . $label . ': ' . $value . "\n";
		}
		$block .= '- ' . $labels['quoteItemQuantity'] . ': ' . (int) $qty . "\n";
		if ( array_key_exists( 'note', $line ) ) {
			$note = self::visitor_note( $line['note'] );
			if ( $note !== '' ) {
				$block .= '- ' . $labels['quoteVisitorNote'] . ': ' . $note . "\n";
			}
		}
		return $block;
	}

	/**
	 * @param array $cfg Map entry.
	 * @return bool
	 */
	private static function included( array $cfg ) {
		if ( ! array_key_exists( 'include_in_quote', $cfg ) ) {
			return false;
		}
		$flag = $cfg['include_in_quote'];
		return $flag === '1' || $flag === 1 || $flag === true;
	}

	/**
	 * @param mixed $value Stored cell or label.
	 * @return string
	 */
	private static function one_line( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = str_replace( array( "\r\n", "\r", "\n", "\t" ), ' ', (string) $value );
		return trim( $text );
	}

	/**
	 * Integer or canonical decimal only. Rejects `+1`, `+0`, floats, and spaces.
	 *
	 * @param mixed $value Candidate.
	 * @return int|null
	 */
	private static function strict_non_negative_int( $value ) {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : null;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^(0|[1-9][0-9]*)$/', $value ) ) {
			return null;
		}
		if ( strlen( $value ) > 18 ) {
			return null;
		}
		$number = (int) $value;
		if ( (string) $number !== $value ) {
			return null;
		}
		return $number;
	}

	/**
	 * @param mixed $value Client note.
	 * @return string
	 */
	private static function visitor_note( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			$text = wp_strip_all_tags( (string) $value );
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Portable CLI has no WordPress. The plugin uses wp_strip_all_tags() when it exists.
			$text = strip_tags( (string) $value );
		}
		$text = self::one_line( $text );
		$text = preg_replace( '/\s+/', ' ', $text );
		$text = trim( (string) $text );
		if ( $text === '' ) {
			return '';
		}
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, self::MAX_NOTE );
		}
		return substr( $text, 0, self::MAX_NOTE );
	}
}
