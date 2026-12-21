<?php
/**
 * Plugin Name: Yet One More SheeP
 * Plugin URI: https://yetonemore.com/yom-sheep/
 * Description: Turn CSV, TSV, TXT, XLSX, or ODS spreadsheets into fast, accessible, filterable catalogs with server-verified quote requests.
 * Version: 1.0.2
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Author: Yet One More
 * Author URI: https://yetonemore.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: yet-one-more-sheep
 * Domain Path: /languages
 *
 * @package YomSheep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'YOM_SHEEP_VERSION', '1.0.2' );
define( 'YOM_SHEEP_DB_VERSION', '1.0.0' );
define( 'YOM_SHEEP_PATH', plugin_dir_path( __FILE__ ) );
define( 'YOM_SHEEP_URL', plugin_dir_url( __FILE__ ) );

/**
 * Load plugin-local Composer autoload only (never site-root vendor).
 */
function yom_sheep_load_autoload() {
	$plugin_autoload = YOM_SHEEP_PATH . 'vendor/autoload.php';
	if ( file_exists( $plugin_autoload ) ) {
		require_once $plugin_autoload;
	}
}
yom_sheep_load_autoload();

require_once YOM_SHEEP_PATH . 'includes/import/class-yom-sheep-dataset.php';
require_once YOM_SHEEP_PATH . 'includes/import/class-yom-sheep-import-limits.php';
require_once YOM_SHEEP_PATH . 'includes/import/interface-yom-sheep-importer.php';
require_once YOM_SHEEP_PATH . 'includes/import/class-yom-sheep-csv-tsv-importer.php';
require_once YOM_SHEEP_PATH . 'includes/import/class-yom-sheep-spreadsheet-importer.php';
require_once YOM_SHEEP_PATH . 'includes/import/class-yom-sheep-import-router.php';
require_once YOM_SHEEP_PATH . 'includes/import/class-yom-sheep-import-session.php';
require_once YOM_SHEEP_PATH . 'includes/security/class-yom-sheep-schema.php';
require_once YOM_SHEEP_PATH . 'includes/class-yom-sheep-quote-rebuilder.php';
require_once YOM_SHEEP_PATH . 'includes/class-yom-sheep-quote-mail.php';
require_once YOM_SHEEP_PATH . 'includes/class-yom-sheep-quote-handler.php';
require_once YOM_SHEEP_PATH . 'includes/class-yom-sheep-system-info.php';
require_once YOM_SHEEP_PATH . 'includes/class-yom-sheep-lifecycle.php';
require_once YOM_SHEEP_PATH . 'includes/class-yom-sheep-core.php';
require_once YOM_SHEEP_PATH . 'includes/class-yom-sheep-frontend.php';
require_once YOM_SHEEP_PATH . 'includes/class-yom-sheep-config.php';

register_activation_hook( __FILE__, array( '\\YomSheep\\Lifecycle', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\\YomSheep\\Lifecycle', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\YomSheep\Lifecycle::maybe_upgrade();
		\YomSheep\Quote_Mail::boot();
		\YomSheep\Quote_Handler::boot();
		\YomSheep\Core::instance();
		\YomSheep\Frontend::instance();
		\YomSheep\Config::instance();
	}
);

/**
 * Plugins-screen links. Documentation, and GitHub Issues until the directory forum exists.
 *
 * @param mixed  $links Existing meta links.
 * @param string $file  Plugin basename relative to the plugins directory.
 * @return mixed
 */
function yom_sheep_plugin_row_meta( $links, $file ) {
	if ( plugin_basename( __FILE__ ) !== $file ) {
		return $links;
	}
	if ( ! is_array( $links ) ) {
		$links = array();
	}
	$new_tab = esc_html__( '(opens in a new tab)', 'yet-one-more-sheep' );
	$links[] = '<a href="' . esc_url( 'https://yetonemore.com/yom-sheep/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'yet-one-more-sheep' ) . '<span class="screen-reader-text"> ' . $new_tab . '</span></a>';
	$links[] = '<a href="' . esc_url( 'https://github.com/yetonemore/yom-sheep/issues' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get help', 'yet-one-more-sheep' ) . '<span class="screen-reader-text"> ' . $new_tab . '</span></a>';
	return $links;
}
add_filter( 'plugin_row_meta', 'yom_sheep_plugin_row_meta', 10, 2 );
