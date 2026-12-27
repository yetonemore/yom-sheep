<?php
/**
 * Native streaming CSV/TSV importer (no PhpSpreadsheet).
 *
 * @package YomSheep
 */

namespace YomSheep\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Csv_Tsv_Importer implements Importer_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function supports( $path, $extension ) {
		$extension = strtolower( (string) $extension );
		return in_array( $extension, array( 'csv', 'tsv', 'txt' ), true );
	}

	/**
	 * {@inheritdoc}
	 */
	public function list_sheets( $path ) {
		return array( 'Sheet1' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function import( $path, $sheet = null ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- WP_Filesystem cannot stream delimited records. fgetcsv() needs a native file handle.
		if ( ! is_readable( $path ) ) {
			throw new \Exception( 'Import file is not readable.' );
		}

		$ext       = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$delimiter = ( $ext === 'tsv' ) ? "\t" : $this->detect_delimiter( $path );
		$format    = ( $delimiter === "\t" ) ? 'tsv' : 'csv';

		$fh = fopen( $path, 'rb' );
		if ( ! $fh ) {
			throw new \Exception( 'Could not open import file.' );
		}

		// Reject UTF-16 BOM up front (fgetcsv is not a reliable decoder for it).
		$probe = fread( $fh, 4 );
		rewind( $fh );
		if ( is_string( $probe ) && (
			0 === strncmp( $probe, "\xFF\xFE", 2 ) ||
			0 === strncmp( $probe, "\xFE\xFF", 2 )
		) ) {
			fclose( $fh );
			throw new \Exception( 'UTF-16 encoded CSV is not supported; please re-save as UTF-8.' );
		}

		// Strip UTF-8 BOM.
		$bom = fread( $fh, 3 );
		if ( $bom !== "\xEF\xBB\xBF" ) {
			rewind( $fh );
		}

		$max_rows    = Import_Limits::max_rows();
		$max_cols    = Import_Limits::max_columns();
		$max_cells   = Import_Limits::max_cells();
		$max_cell    = Import_Limits::max_cell_chars();
		$headers     = null;
		$rows        = array();
		$row_index   = 0;
		$cell_count  = 0;

		while ( ( $raw = fgetcsv( $fh, 0, $delimiter, '"', '\\' ) ) !== false ) {
			// Skip completely empty lines.
			if ( $this->is_empty_row( $raw ) ) {
				continue;
			}

			if ( $headers === null ) {
				if ( count( $raw ) > $max_cols ) {
					fclose( $fh );
					throw new \Exception( esc_html( sprintf( 'Too many columns (max %d).', $max_cols ) ) );
				}
				$headers = Dataset::normalize_headers( $raw );
				foreach ( $headers as $header_label ) {
					if ( strlen( $header_label ) > $max_cell ) {
						fclose( $fh );
						throw new \Exception( esc_html( sprintf( 'Header exceeds maximum size (max %d characters).', $max_cell ) ) );
					}
				}
				continue;
			}

			$row_index++;
			if ( $row_index > $max_rows ) {
				fclose( $fh );
				throw new \Exception( esc_html( sprintf( 'Too many rows (max %d).', $max_rows ) ) );
			}

			// Reject surplus non-empty fields rather than silently truncating.
			if ( count( $raw ) > count( $headers ) ) {
				for ( $extra = count( $headers ); $extra < count( $raw ); $extra++ ) {
					if ( Dataset::sanitize_cell( $raw[ $extra ] ) !== '' ) {
						fclose( $fh );
						throw new \Exception( 'Row has more fields than the header row.' );
					}
				}
			}

			$item = array();
			foreach ( $headers as $i => $key ) {
				$val = isset( $raw[ $i ] ) ? Dataset::sanitize_cell( $raw[ $i ] ) : '';
				if ( strlen( $val ) > $max_cell ) {
					fclose( $fh );
					throw new \Exception( esc_html( sprintf( 'Cell exceeds maximum size (max %d characters).', $max_cell ) ) );
				}
				$item[ $key ] = $val;
				$cell_count++;
			}

			if ( $cell_count > $max_cells ) {
				fclose( $fh );
				throw new \Exception( esc_html( sprintf( 'Too many cells (max %d).', $max_cells ) ) );
			}

			// Skip rows that are empty after sanitization.
			if ( $this->is_empty_assoc( $item ) ) {
				$row_index--;
				$cell_count -= count( $headers );
				continue;
			}

			$rows[] = $item;
		}

		fclose( $fh );

		if ( $headers === null || empty( $headers ) ) {
			throw new \Exception( 'File has no header row.' );
		}

		if ( empty( $rows ) ) {
			throw new \Exception( 'File contains a header but no data rows.' );
		}

		return new Dataset(
			$headers,
			$rows,
			$format,
			'Sheet1',
			array(
				'delimiter' => $delimiter,
				'source'    => basename( $path ),
			)
		);
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}

	/**
	 * Detect comma vs semicolon vs tab by scoring real fgetcsv parses.
	 * Prefers a stable column count (>=2) across multiple logical records so
	 * delimiters inside quoted fields do not win the vote.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private function detect_delimiter( $path ) {
		$candidates = array( ',', ';', "\t" );
		$scores     = array();
		foreach ( $candidates as $delimiter ) {
			$scores[ $delimiter ] = $this->score_delimiter( $path, $delimiter );
		}
		arsort( $scores );
		$best = key( $scores );
		return ( $scores[ $best ] > 0 ) ? $best : ',';
	}

	/**
	 * Score a candidate delimiter by parsing up to several logical records.
	 *
	 * @param string $path      Path.
	 * @param string $delimiter Candidate.
	 * @return float Higher is better.
	 */
	private function score_delimiter( $path, $delimiter ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- WP_Filesystem cannot stream delimited records. fgetcsv() needs a native file handle.
		$fh = fopen( $path, 'rb' );
		if ( ! $fh ) {
			return 0.0;
		}
		$bom = fread( $fh, 3 );
		if ( $bom !== "\xEF\xBB\xBF" ) {
			rewind( $fh );
		}

		$widths     = array();
		$max_sample = 12;
		while ( count( $widths ) < $max_sample && ( $raw = fgetcsv( $fh, 0, $delimiter, '"', '\\' ) ) !== false ) {
			if ( $this->is_empty_row( $raw ) ) {
				continue;
			}
			// Trim trailing empty cells that trailing delimiters create.
			while ( count( $raw ) > 1 && end( $raw ) === '' ) {
				array_pop( $raw );
			}
			$widths[] = count( $raw );
		}
		fclose( $fh );
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( empty( $widths ) ) {
			return 0.0;
		}

		$header_cols = (int) $widths[0];
		if ( $header_cols < 2 ) {
			// Single-column parse is a weak signal (every delimiter "works").
			return 0.1;
		}

		$stable = 0;
		foreach ( $widths as $w ) {
			if ( (int) $w === $header_cols ) {
				$stable++;
			}
		}

		// Prefer more columns and more stable rows; penalize variance.
		$variance_penalty = 0.0;
		foreach ( $widths as $w ) {
			$variance_penalty += abs( (int) $w - $header_cols );
		}

		return ( $stable * 10.0 ) + ( $header_cols * 2.0 ) - $variance_penalty;
	}

	/**
	 * @param array<int, mixed> $row Row.
	 * @return bool
	 */
	private function is_empty_row( array $row ) {
		foreach ( $row as $v ) {
			if ( Dataset::sanitize_cell( $v ) !== '' ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param array<string, string> $item Assoc row.
	 * @return bool
	 */
	private function is_empty_assoc( array $item ) {
		foreach ( $item as $v ) {
			if ( $v !== '' ) {
				return false;
			}
		}
		return true;
	}
}
