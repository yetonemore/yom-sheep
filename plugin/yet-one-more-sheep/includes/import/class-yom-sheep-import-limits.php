<?php
/**
 * Practical import guardrails for small-business scope.
 *
 * @package YomSheep
 */

namespace YomSheep\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Size/row/column/cell guardrails to protect PHP memory and browser responsiveness (developer-filterable).
 */
class Import_Limits {

	/** Max upload bytes (default 8 MiB). */
	const DEFAULT_MAX_UPLOAD_BYTES = 8388608;

	/** Max data rows (excluding header). */
	const DEFAULT_MAX_ROWS = 15000;

	/** Max columns. */
	const DEFAULT_MAX_COLUMNS = 100;

	/** Max cells = rows * columns hard cap. */
	const DEFAULT_MAX_CELLS = 500000;

	/** Max single cell characters. */
	const DEFAULT_MAX_CELL_CHARS = 4000;

	/**
	 * @return int
	 */
	public static function max_upload_bytes() {
		$v = (int) apply_filters( 'yom_sheep_max_upload_bytes', self::DEFAULT_MAX_UPLOAD_BYTES );
		return $v > 0 ? $v : self::DEFAULT_MAX_UPLOAD_BYTES;
	}

	/**
	 * @return int
	 */
	public static function max_rows() {
		$v = (int) apply_filters( 'yom_sheep_max_import_rows', self::DEFAULT_MAX_ROWS );
		return $v > 0 ? $v : self::DEFAULT_MAX_ROWS;
	}

	/**
	 * @return int
	 */
	public static function max_columns() {
		$v = (int) apply_filters( 'yom_sheep_max_import_columns', self::DEFAULT_MAX_COLUMNS );
		return $v > 0 ? $v : self::DEFAULT_MAX_COLUMNS;
	}

	/**
	 * @return int
	 */
	public static function max_cells() {
		$v = (int) apply_filters( 'yom_sheep_max_import_cells', self::DEFAULT_MAX_CELLS );
		return $v > 0 ? $v : self::DEFAULT_MAX_CELLS;
	}

	/**
	 * @return int
	 */
	public static function max_cell_chars() {
		$v = (int) apply_filters( 'yom_sheep_max_cell_chars', self::DEFAULT_MAX_CELL_CHARS );
		return $v > 0 ? $v : self::DEFAULT_MAX_CELL_CHARS;
	}

	/**
	 * Allowed file extensions (lowercase, no dot).
	 *
	 * @return string[]
	 */
	public static function allowed_extensions() {
		return (array) apply_filters(
			'yom_sheep_allowed_import_extensions',
			array( 'csv', 'tsv', 'txt', 'xlsx', 'ods' )
		);
	}

	/**
	 * Allowed MIME types (best-effort; extension is authoritative with MIME check).
	 *
	 * @return string[]
	 */
	public static function allowed_mimes() {
		return (array) apply_filters(
			'yom_sheep_allowed_import_mimes',
			array(
				'text/csv',
				'text/plain',
				'text/tab-separated-values',
				'application/csv',
				'application/vnd.ms-excel',
				'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'application/vnd.oasis.opendocument.spreadsheet',
				'application/octet-stream', // some browsers
				'application/zip', // xlsx/ods containers
			)
		);
	}
}
