<?php
/**
 * XLSX/ODS via the prefixed plugin-local PhpSpreadsheet.
 *
 * Classes live under YomSheep\Vendor after the PHP-Scoper release build.
 * The global PhpOffice\ name is intentionally not aliased.
 *
 * @package YomSheep
 */

namespace YomSheep\Import;

use YomSheep\Vendor\PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use YomSheep\Vendor\PhpOffice\PhpSpreadsheet\IOFactory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Spreadsheet_Importer implements Importer_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function supports( $path, $extension ) {
		$extension = strtolower( (string) $extension );
		return in_array( $extension, array( 'xlsx', 'ods', 'xls' ), true );
	}

	/**
	 * {@inheritdoc}
	 */
	public function list_sheets( $path ) {
		$this->require_library();
		$reader = IOFactory::createReaderForFile( $path );
		return $reader->listWorksheetNames( $path );
	}

	/**
	 * {@inheritdoc}
	 */
	public function import( $path, $sheet = null ) {
		$this->require_library();

		if ( ! is_readable( $path ) ) {
			throw new \Exception( 'Import file is not readable.' );
		}

		$ext    = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$format = in_array( $ext, array( 'xlsx', 'ods', 'xls' ), true ) ? $ext : 'xlsx';

		$reader = IOFactory::createReaderForFile( $path );
		$reader->setReadDataOnly( true );

		if ( $sheet ) {
			$available = $reader->listWorksheetNames( $path );
			if ( ! in_array( $sheet, $available, true ) ) {
				throw new \Exception( esc_html( sprintf( 'Worksheet not found: %s', $sheet ) ) );
			}
			$reader->setLoadSheetsOnly( $sheet );
		}

		$spreadsheet = $reader->load( $path );
		$worksheet   = $spreadsheet->getActiveSheet();
		$sheet_name  = $sheet ? $sheet : $worksheet->getTitle();

		$max_rows  = Import_Limits::max_rows();
		$max_cols  = Import_Limits::max_columns();
		$max_cells = Import_Limits::max_cells();
		$max_cell  = Import_Limits::max_cell_chars();

		// Limit range read if possible.
		$highest_row = (int) $worksheet->getHighestDataRow();
		$highest_col = Coordinate::columnIndexFromString(
			$worksheet->getHighestDataColumn()
		);

		if ( $highest_col > $max_cols ) {
			$spreadsheet->disconnectWorksheets();
			unset( $spreadsheet );
			throw new \Exception( esc_html( sprintf( 'Too many columns (max %d).', $max_cols ) ) );
		}

		// Header + data rows.
		if ( $highest_row < 1 ) {
			$spreadsheet->disconnectWorksheets();
			unset( $spreadsheet );
			throw new \Exception( 'Worksheet is empty.' );
		}

		if ( ( $highest_row - 1 ) > $max_rows ) {
			$spreadsheet->disconnectWorksheets();
			unset( $spreadsheet );
			throw new \Exception( esc_html( sprintf( 'Too many rows (max %d).', $max_rows ) ) );
		}

		$raw_matrix = $worksheet->rangeToArray(
			'A1:' . Coordinate::stringFromColumnIndex( $highest_col ) . $highest_row,
			null,
			true,
			false,
			false
		);

		$spreadsheet->disconnectWorksheets();
		unset( $spreadsheet, $worksheet, $reader );

		if ( empty( $raw_matrix ) ) {
			throw new \Exception( 'Worksheet is empty.' );
		}

		$header_raw = array_shift( $raw_matrix );
		$headers    = Dataset::normalize_headers( is_array( $header_raw ) ? $header_raw : array() );

		if ( empty( $headers ) ) {
			throw new \Exception( 'File has no header row.' );
		}

		foreach ( $headers as $header_label ) {
			if ( strlen( $header_label ) > $max_cell ) {
				throw new \Exception( esc_html( sprintf( 'Header exceeds maximum size (max %d characters).', $max_cell ) ) );
			}
		}

		$rows       = array();
		$cell_count = 0;
		foreach ( $raw_matrix as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			// Reject surplus non-empty fields rather than silently truncating.
			if ( count( $raw ) > count( $headers ) ) {
				for ( $extra = count( $headers ); $extra < count( $raw ); $extra++ ) {
					if ( Dataset::sanitize_cell( $raw[ $extra ] ) !== '' ) {
						throw new \Exception( 'Row has more fields than the header row.' );
					}
				}
			}
			$item = array();
			$empty = true;
			foreach ( $headers as $i => $key ) {
				$val = isset( $raw[ $i ] ) ? Dataset::sanitize_cell( $raw[ $i ] ) : '';
				if ( strlen( $val ) > $max_cell ) {
					throw new \Exception( esc_html( sprintf( 'Cell exceeds maximum size (max %d characters).', $max_cell ) ) );
				}
				if ( $val !== '' ) {
					$empty = false;
				}
				$item[ $key ] = $val;
				$cell_count++;
			}
			if ( $empty ) {
				continue;
			}
			if ( $cell_count > $max_cells ) {
				throw new \Exception( esc_html( sprintf( 'Too many cells (max %d).', $max_cells ) ) );
			}
			if ( count( $rows ) >= $max_rows ) {
				throw new \Exception( esc_html( sprintf( 'Too many rows (max %d).', $max_rows ) ) );
			}
			$rows[] = $item;
		}

		return new Dataset(
			$headers,
			$rows,
			$format,
			$sheet_name,
			array( 'source' => basename( $path ) )
		);
	}

	/**
	 * @throws \Exception When library missing.
	 */
	private function require_library() {
		if ( ! class_exists( IOFactory::class ) ) {
			throw new \Exception(
				'PhpSpreadsheet is not available. Rebuild the plugin release ZIP so the scoped vendor/ is packaged.'
			);
		}
	}
}
