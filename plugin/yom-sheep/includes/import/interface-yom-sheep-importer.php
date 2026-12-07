<?php
/**
 * Importer seam.
 *
 * @package YomSheep
 */

namespace YomSheep\Import;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Importer_Interface {

	/**
	 * Whether this importer can handle the given path/extension.
	 *
	 * @param string $path Absolute path.
	 * @param string $extension Lowercase extension without dot.
	 * @return bool
	 */
	public function supports( $path, $extension );

	/**
	 * List worksheet names (CSV/TSV return a single synthetic name).
	 *
	 * @param string $path Absolute path.
	 * @return string[]
	 * @throws \Exception On unreadable/invalid file.
	 */
	public function list_sheets( $path );

	/**
	 * Parse file into a normalized Dataset.
	 *
	 * @param string      $path  Absolute path.
	 * @param string|null $sheet Sheet name or null for first/default.
	 * @return Dataset
	 * @throws \Exception On parse/limit failures.
	 */
	public function import( $path, $sheet = null );
}
