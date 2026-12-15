<?php
/**
 * Resolve the correct importer for a file.
 *
 * @package YomSheep
 */

namespace YomSheep\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Import_Router {

	/** @var Importer_Interface[] */
	private $importers = array();

	public function __construct() {
		$this->importers = array(
			new Csv_Tsv_Importer(),
			new Spreadsheet_Importer(),
		);
	}

	/**
	 * @param Importer_Interface $importer Importer.
	 */
	public function register( Importer_Interface $importer ) {
		$this->importers[] = $importer;
	}

	/**
	 * @param string $path Path.
	 * @return Importer_Interface
	 * @throws \Exception When no importer supports the file.
	 */
	public function for_path( $path ) {
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		foreach ( $this->importers as $importer ) {
			if ( $importer->supports( $path, $ext ) ) {
				return $importer;
			}
		}
		throw new \Exception( esc_html( sprintf( 'Unsupported import format: .%s', $ext ? $ext : '(none)' ) ) );
	}

	/**
	 * Whether extension is supported by any registered importer AND allow-list.
	 *
	 * @param string $extension Extension without dot.
	 * @return bool
	 */
	public function is_allowed_extension( $extension ) {
		$extension = strtolower( ltrim( (string) $extension, '.' ) );
		if ( ! in_array( $extension, Import_Limits::allowed_extensions(), true ) ) {
			return false;
		}
		// Probe with a fake path.
		$fake = 'file.' . $extension;
		foreach ( $this->importers as $importer ) {
			if ( $importer->supports( $fake, $extension ) ) {
				return true;
			}
		}
		return false;
	}
}
