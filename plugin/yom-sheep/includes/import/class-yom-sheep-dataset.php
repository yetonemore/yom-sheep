<?php
/**
 * Host-neutral normalized dataset contract.
 *
 * @package YomSheep
 */

namespace YomSheep\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable-ish row/header dataset used by importers and persistence.
 */
class Dataset {

	/** @var string[] */
	public $headers = array();

	/** @var array<int, array<string, string>> */
	public $rows = array();

	/** @var string Source format: csv|tsv|xlsx|ods */
	public $format = '';

	/** @var string|null Sheet name when multi-sheet workbook */
	public $sheet_name = null;

	/** @var array<string, mixed> */
	public $meta = array();

	/**
	 * @param string[]                           $headers Column headers (unique, non-empty).
	 * @param array<int, array<string, string>>  $rows    Associative rows keyed by header.
	 * @param string                             $format  Source format.
	 * @param string|null                        $sheet   Sheet name.
	 * @param array<string, mixed>               $meta    Extra metadata.
	 */
	public function __construct( array $headers, array $rows, $format = '', $sheet = null, array $meta = array() ) {
		$this->headers    = array_values( $headers );
		$this->rows       = array_values( $rows );
		$this->format     = (string) $format;
		$this->sheet_name = $sheet;
		$this->meta       = $meta;
	}

	/**
	 * @return int
	 */
	public function row_count() {
		return count( $this->rows );
	}

	/**
	 * @return int
	 */
	public function column_count() {
		return count( $this->headers );
	}

	/**
	 * Serialize for WP post meta (array storage; WP handles serialization).
	 *
	 * @return array{headers: string[], rows: array, format: string, sheet_name: ?string, meta: array}
	 */
	public function to_array() {
		return array(
			'headers'    => $this->headers,
			'rows'       => $this->rows,
			'format'     => $this->format,
			'sheet_name' => $this->sheet_name,
			'meta'       => $this->meta,
		);
	}

	/**
	 * Normalize raw header list: trim, UTF-8, empty → Column N, de-dupe with suffix.
	 *
	 * @param array<int, mixed> $raw Headers.
	 * @return string[]
	 */
	public static function normalize_headers( array $raw ) {
		$out    = array();
		$seen   = array();
		$index  = 0;
		foreach ( $raw as $h ) {
			$index++;
			$label = is_scalar( $h ) ? (string) $h : '';
			$label = self::sanitize_cell( $label );
			if ( $label === '' ) {
				$label = 'Column ' . $index;
			}
			$base = $label;
			$n    = 2;
			while ( isset( $seen[ strtolower( $label ) ] ) ) {
				$label = $base . ' (' . $n . ')';
				$n++;
			}
			$seen[ strtolower( $label ) ] = true;
			$out[]                        = $label;
		}
		return $out;
	}

	/**
	 * Force UTF-8 string, strip control chars (except tab), trim.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function sanitize_cell( $value ) {
		if ( $value === null ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			// Preserve numeric as plain string without scientific notation for ints.
			if ( is_float( $value ) && floor( $value ) != $value ) {
				$str = rtrim( rtrim( sprintf( '%.12F', $value ), '0' ), '.' );
			} else {
				$str = (string) $value;
			}
		} else {
			$str = (string) $value;
		}

		// Strip UTF-8 BOM if present on a lone cell.
		if ( strncmp( $str, "\xEF\xBB\xBF", 3 ) === 0 ) {
			$str = substr( $str, 3 );
		}

		// Drop C0 controls except tab/newline (we collapse later).
		$str = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $str );
		if ( ! is_string( $str ) ) {
			$str = '';
		}

		// Ensure valid UTF-8.
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $str, 'UTF-8' ) ) {
			if ( function_exists( 'mb_convert_encoding' ) ) {
				$str = mb_convert_encoding( $str, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252' );
			} elseif ( function_exists( 'iconv' ) ) {
				$converted = iconv( 'UTF-8', 'UTF-8//IGNORE', $str );
				$str       = is_string( $converted ) ? $converted : '';
			} else {
				$str = '';
			}
		}

		// Normalize newlines/tabs inside cells to space for catalog display safety.
		$str = str_replace( array( "\r\n", "\r", "\n", "\t" ), ' ', $str );

		return trim( $str );
	}
}
