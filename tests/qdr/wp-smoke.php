<?php
/**
 * WordPress integration smoke test.
 *
 * Run inside the WP container with wp-cli, fixtures copied to /tmp/sfs-qdr-fixtures/:
 *
 *   wp eval-file /tmp/wp-smoke.php --allow-root
 *
 * Public API used here is the integrated tree (Import_Router, yom_sheep_dataset CPT,
 * Frontend::render_shortcode, Import_Session::temp_dir) — not the QDR-only API.
 */

use YomSheep\Admin;
use YomSheep\Core;
use YomSheep\Frontend;
use YomSheep\Import\Import_Router;
use YomSheep\Import\Import_Session;
use YomSheep\Security\Schema;

// wp eval-file may run inside a function scope — keep counters on $GLOBALS.
$GLOBALS['sfs_smoke_pass'] = 0;
$GLOBALS['sfs_smoke_fail'] = 0;
function smoke( $label, $cond ) {
	echo ( $cond ? 'PASS' : 'FAIL' ) . "  $label\n";
	if ( $cond ) {
		$GLOBALS['sfs_smoke_pass']++;
	} else {
		$GLOBALS['sfs_smoke_fail']++;
	}
}

$fixtures = '/tmp/sfs-qdr-fixtures';
if ( ! is_dir( $fixtures ) ) {
	// Fall back to plugin test fixtures when mounted into the container.
	$alt = defined( 'YOM_SHEEP_PATH' ) ? dirname( YOM_SHEEP_PATH, 2 ) . '/tests/qdr/fixtures' : '';
	if ( $alt && is_dir( $alt ) ) {
		$fixtures = $alt;
	}
}

// Ensure an admin user for capability-gated checks.
$user = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
if ( $user ) {
	wp_set_current_user( $user[0]->ID );
}

// 1. No site-root Composer; plugin-local PhpSpreadsheet present.
smoke( 'no site-root vendor/autoload.php', ! file_exists( ABSPATH . 'vendor/autoload.php' ) );
smoke( 'PhpSpreadsheet loaded plugin-local', class_exists( '\PhpOffice\PhpSpreadsheet\Spreadsheet' ) );

// 2. Dataset CPT is private storage (integrated slug).
$cpt_name = 'yom_sheep_dataset';
$cpt      = get_post_type_object( $cpt_name );
smoke( 'CPT registered', null !== $cpt );
smoke( 'CPT not public', $cpt && false === $cpt->public );
smoke( 'CPT not publicly queryable', $cpt && false === $cpt->publicly_queryable );
smoke( 'CPT not in REST', $cpt && empty( $cpt->show_in_rest ) );

// 3. Native CSV import through the integrated router.
$router = new Import_Router();
$csv_path = $fixtures . '/basic.csv';
if ( ! is_file( $csv_path ) ) {
	// Create a minimal fixture if missing.
	if ( ! is_dir( $fixtures ) ) {
		wp_mkdir_p( $fixtures );
	}
	file_put_contents( $csv_path, "Name,Category,Price\nWidget A,Tools,10\nWidget B,Hardware,20\nWidget C,Tools,30\n" );
}
$importer = $router->for_path( $csv_path );
$dataset  = $importer->import( $csv_path, null );
smoke( 'CSV imported via router', 3 === $dataset->row_count() );
smoke( 'CSV headers present', array( 'Name', 'Category', 'Price' ) === $dataset->headers );

$post_id = wp_insert_post(
	array(
		'post_title'  => 'GRK smoke dataset',
		'post_type'   => $cpt_name,
		'post_status' => 'private',
	)
);
update_post_meta( $post_id, '_yom_sheep_data', $dataset->rows );
update_post_meta( $post_id, '_yom_sheep_headers', $dataset->headers );
update_option( 'yom_sheep_active_id', $post_id );
smoke( 'dataset stored as private post', 'private' === get_post_status( $post_id ) );
smoke( 'Schema::require_dataset_post accepts it', Schema::require_dataset_post( $post_id, false ) );
$page_id = wp_insert_post(
	array(
		'post_title'  => 'x',
		'post_type'   => 'page',
		'post_status' => 'draft',
	)
);
smoke( 'Schema::require_dataset_post rejects page', ! Schema::require_dataset_post( $page_id, false ) );
$round = get_post_meta( $post_id, '_yom_sheep_data', true );
smoke( 'dataset meta round-trip', is_array( $round ) && count( $round ) === 3 );

// 4. XLSX/ODS through the packaged dependency (temp files only).
$tmp_ss = sys_get_temp_dir() . '/sfs-wp-smoke-' . getmypid();
@mkdir( $tmp_ss, 0700, true );
$ss    = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$sheet = $ss->getActiveSheet();
$sheet->setTitle( 'Inventory' );
$sheet->fromArray( array( array( 'SKU', 'Name' ), array( 'S1', 'Smoke Item' ) ), null, 'A1' );
$xlsx = $tmp_ss . '/smoke.xlsx';
$ods  = $tmp_ss . '/smoke.ods';
( new \PhpOffice\PhpSpreadsheet\Writer\Xlsx( $ss ) )->save( $xlsx );
( new \PhpOffice\PhpSpreadsheet\Writer\Ods( $ss ) )->save( $ods );
$ss->disconnectWorksheets();
$x = $router->for_path( $xlsx )->import( $xlsx, 'Inventory' );
$o = $router->for_path( $ods )->import( $ods, 'Inventory' );
smoke( 'XLSX imported from packaged dep', 'Smoke Item' === $x->rows[0]['Name'] );
smoke( 'ODS imported from packaged dep', 'Smoke Item' === $o->rows[0]['Name'] );
@unlink( $xlsx );
@unlink( $ods );
@rmdir( $tmp_ss );

// 5. Shortcode hydration: one safe path, malicious content inert, raw state preserved.
$mal_csv = $fixtures . '/malicious.csv';
if ( ! is_file( $mal_csv ) ) {
	file_put_contents( $mal_csv, "Name,Note\n\"</script><img src=x onerror=alert(1)>\",ok\n" );
}
$malicious = $router->for_path( $mal_csv )->import( $mal_csv, null );
$mal_id    = wp_insert_post(
	array(
		'post_title'  => 'GRK malicious',
		'post_type'   => $cpt_name,
		'post_status' => 'private',
	)
);
update_post_meta( $mal_id, '_yom_sheep_data', $malicious->rows );
update_post_meta( $mal_id, '_yom_sheep_headers', $malicious->headers );
update_post_meta(
	$mal_id,
	'_yom_sheep_map',
	Schema::json_for_post_meta(
		Schema::sanitize_map(
			array(
				$malicious->headers[0] => array(
					'label'   => '</script><script>alert(9)</script>',
					'role'    => 'title',
					'visible' => '1',
				),
			),
			$malicious->headers
		)
	)
);
// Special-char row for raw-state proof.
$special_rows = array(
	array(
		'Name'     => 'A&B "quoted" <tag>',
		'Category' => 'Tools',
	),
);
$special_id = wp_insert_post(
	array(
		'post_title'  => 'GRK special',
		'post_type'   => $cpt_name,
		'post_status' => 'private',
	)
);
update_post_meta( $special_id, '_yom_sheep_data', $special_rows );
update_post_meta( $special_id, '_yom_sheep_headers', array( 'Name', 'Category' ) );
update_post_meta(
	$special_id,
	'_yom_sheep_map',
	Schema::json_for_post_meta(
		Schema::sanitize_map(
			array(
				'Name'     => array( 'label' => 'Name', 'role' => 'title', 'visible' => '1', 'include_in_quote' => '1' ),
				'Category' => array( 'label' => 'Category', 'role' => 'facet', 'is_filter' => '1', 'visible' => '1' ),
			),
			array( 'Name', 'Category' )
		)
	)
);
update_option( 'yom_sheep_active_id', $mal_id );

/**
 * Decode boot payload from window.nyuSFSData=JSON.parse("..."); form.
 *
 * @param string $inline Inline script text.
 * @return array|null
 */
$decode_boot = static function ( $inline ) {
	if ( ! is_string( $inline ) || $inline === '' ) {
		return null;
	}
	// Preferred: JSON.parse("...") boot (CDX N1-safe).
	if ( preg_match( '/window\.nyuSFSData=JSON\.parse\((.*?)\);window\.nyuSFSMap=/s', $inline, $m ) ) {
		$json_text = json_decode( $m[1], true );
		if ( is_string( $json_text ) ) {
			$decoded = json_decode( $json_text, true );
			return is_array( $decoded ) ? $decoded : null;
		}
	}
	// Legacy object-literal boot (should not appear after N1 fix).
	if ( preg_match( '/window\.nyuSFSData=(.*?);window\.nyuSFSMap=/s', $inline, $m ) ) {
		$decoded = json_decode( $m[1], true );
		return is_array( $decoded ) ? $decoded : null;
	}
	return null;
};

wp_enqueue_script( 'yom-sheep-engine' );
$html    = Frontend::instance()->render_shortcode( array( 'id' => $mal_id ) );
$scripts = wp_scripts();
$before  = $scripts->get_data( 'yom-sheep-engine', 'before' );
$inline  = is_array( $before ) ? implode( "\n", $before ) : (string) $before;
smoke( 'shortcode rendered', is_string( $html ) && false !== strpos( $html, 'nyu-layout' ) );
smoke( 'hydration attached to engine handle', false !== strpos( $inline, 'window.nyuSFS' ) );
smoke( 'hydration uses JSON.parse boot', false !== strpos( $inline, 'JSON.parse(' ) );
smoke( 'no literal </script> in hydration', false === stripos( $inline, '</script>' ) );
smoke( 'no raw < in hydration payload', false === strpos( $inline, '<' ) );
smoke( 'shortcode html has no inline json_encode block', false === strpos( $html, 'window.nyuSFSData = [' ) );
smoke( 'malicious label neutralized in map', false === strpos( $inline, '<script>alert(9)' ) );

// Re-render special dataset and prove raw values survive hydration (F2).
// Clear prior inline data so this render's payload is the one we inspect.
$scripts2 = wp_scripts();
$scripts2->add_data( 'yom-sheep-engine', 'before', array() );
wp_enqueue_script( 'yom-sheep-engine' );
Frontend::instance()->render_shortcode( array( 'id' => $special_id ) );
$before2 = wp_scripts()->get_data( 'yom-sheep-engine', 'before' );
$inline2 = is_array( $before2 ) ? implode( "\n", $before2 ) : (string) $before2;
// JSON_HEX_* encodes specials as \uXXXX; json_decode restores raw application state.
$decoded_special = $decode_boot( $inline2 );
$raw_ok          = is_array( $decoded_special )
	&& isset( $decoded_special[0]['Name'] )
	&& 'A&B "quoted" <tag>' === $decoded_special[0]['Name'];
// Must not hydrate HTML-entity-corrupted state (old esc_html path).
smoke( 'special chars raw in hydrated state', $raw_ok && false === strpos( $inline2, 'A&amp;B' ) );

// CLD-N1: quote-bearing header/label survives update_post_meta JSON round-trip.
$quote_header = 'Name" onmouseover="x';
$quote_map    = Schema::sanitize_map(
	array(
		$quote_header => array(
			'label'   => '12" Pipe',
			'role'    => 'title',
			'visible' => '1',
			'is_filter' => '1',
		),
		'Normal'      => array(
			'label'   => 'Normal',
			'role'    => 'detail',
			'visible' => '1',
		),
	),
	array( $quote_header, 'Normal' )
);
$quote_id = wp_insert_post(
	array(
		'post_title'  => 'GRK quote-header map',
		'post_type'   => $cpt_name,
		'post_status' => 'private',
	)
);
update_post_meta(
	$quote_id,
	'_yom_sheep_data',
	array(
		array(
			$quote_header => 'row-a',
			'Normal'      => 'n1',
		),
	)
);
update_post_meta( $quote_id, '_yom_sheep_headers', array( $quote_header, 'Normal' ) );
update_post_meta( $quote_id, '_yom_sheep_map', Schema::json_for_post_meta( $quote_map, JSON_UNESCAPED_UNICODE ) );
$stored_map_json = get_post_meta( $quote_id, '_yom_sheep_map', true );
$stored_map      = is_string( $stored_map_json ) ? json_decode( $stored_map_json, true ) : null;
smoke( 'quote-bearing map meta is valid JSON', is_array( $stored_map ) );
smoke( 'quote-bearing map key preserved in postmeta', is_array( $stored_map ) && array_key_exists( $quote_header, $stored_map ) );
smoke( 'quote-bearing label preserved in postmeta', is_array( $stored_map ) && isset( $stored_map[ $quote_header ]['label'] ) && '12" Pipe' === $stored_map[ $quote_header ]['label'] );

// CDX N1: reserved header keys survive JSON.parse boot as data properties.
$reserved_headers = array( '__proto__', 'constructor', 'Normal' );
$reserved_rows    = array(
	array(
		'__proto__'   => 'proto-value',
		'constructor' => 'constructor-value',
		'Normal'      => 'ok',
	),
);
$reserved_map = Schema::sanitize_map(
	array(
		'__proto__'   => array( 'label' => 'Proto', 'role' => 'facet', 'is_filter' => '1', 'visible' => '1', 'show_table' => '1' ),
		'constructor' => array( 'label' => 'Ctor', 'role' => 'detail', 'visible' => '1', 'show_table' => '1' ),
		'Normal'      => array( 'label' => 'Normal', 'role' => 'title', 'visible' => '1', 'show_table' => '1' ),
	),
	$reserved_headers
);
$reserved_id = wp_insert_post(
	array(
		'post_title'  => 'GRK reserved keys',
		'post_type'   => $cpt_name,
		'post_status' => 'private',
	)
);
update_post_meta( $reserved_id, '_yom_sheep_data', $reserved_rows );
update_post_meta( $reserved_id, '_yom_sheep_headers', $reserved_headers );
update_post_meta( $reserved_id, '_yom_sheep_map', Schema::json_for_post_meta( $reserved_map, JSON_UNESCAPED_UNICODE ) );
wp_scripts()->add_data( 'yom-sheep-engine', 'before', array() );
wp_enqueue_script( 'yom-sheep-engine' );
Frontend::instance()->render_shortcode( array( 'id' => $reserved_id ) );
$before_r = wp_scripts()->get_data( 'yom-sheep-engine', 'before' );
$inline_r = is_array( $before_r ) ? implode( "\n", $before_r ) : (string) $before_r;
$decoded_r = $decode_boot( $inline_r );
smoke( 'reserved-key boot decodes', is_array( $decoded_r ) );
smoke( 'reserved __proto__ value in boot data', is_array( $decoded_r ) && isset( $decoded_r[0]['__proto__'] ) && 'proto-value' === $decoded_r[0]['__proto__'] );
smoke( 'reserved constructor value in boot data', is_array( $decoded_r ) && isset( $decoded_r[0]['constructor'] ) && 'constructor-value' === $decoded_r[0]['constructor'] );

// 6. Temp dir hardening (Import_Session in integrated tree).
$temp_dir = Import_Session::temp_dir();
$htaccess = $temp_dir . '.htaccess';
$uploads  = wp_upload_dir();
smoke( 'temp dir inside uploads', 0 === strpos( $temp_dir, $uploads['basedir'] ) );
smoke( '.htaccess denies access', file_exists( $htaccess ) && false !== strpos( file_get_contents( $htaccess ), 'Require all denied' ) );
smoke( 'index.php guard present', file_exists( $temp_dir . 'index.php' ) );

// 7. Debug shortcode is capability-gated for anonymous users.
$prev = get_current_user_id();
wp_set_current_user( 0 );
smoke( 'debug shortcode empty for anonymous', '' === Core::instance()->render_debug() );
wp_set_current_user( $prev );

// 8. Modal surface markers present when quote modal enabled (structure only).
smoke( 'engine script registered', wp_script_is( 'yom-sheep-engine', 'enqueued' ) || wp_script_is( 'yom-sheep-engine', 'registered' ) );

// 9. R2-B1 — real WordPress persistence via Admin::persist_dataset keeps backslashes.
// Contract: input data === stored data === recovered data for header values,
// associative row keys, and cell values across CSV/XLSX/ODS.
if ( ! class_exists( '\YomSheep\Admin' ) ) {
	// Core loads Admin only under is_admin(); wp-cli is CLI context.
	require_once YOM_SHEEP_PATH . 'includes/class-yom-sheep-admin.php';
}
$persist_dataset = static function ( $dataset, $label ) {
	$admin  = Admin::instance();
	$method = new ReflectionMethod( $admin, 'persist_dataset' );
	$method->setAccessible( true );
	return $method->invoke( $admin, $dataset, $label );
};

$r2_tmp = sys_get_temp_dir() . '/sfs-r2-' . getmypid();
if ( ! is_dir( $r2_tmp ) ) {
	wp_mkdir_p( $r2_tmp );
}

// CSV: backslash header, backslash row key, backslash cell value.
$bs_csv = $r2_tmp . '/backslash.csv';
file_put_contents( $bs_csv, "dir\\Path\\Header,Normal\ndir\\Catalog\\One,ok\n" );
$bs_expected_headers = array( 'dir\Path\Header', 'Normal' );
$bs_expected_rows    = array(
	array(
		'dir\Path\Header' => 'dir\Catalog\One',
		'Normal'         => 'ok',
	),
);
$bs_dataset = $router->for_path( $bs_csv )->import( $bs_csv, null );
smoke( 'R2-B1 CSV import is exact pre-persistence', $bs_dataset->headers === $bs_expected_headers && $bs_dataset->rows === $bs_expected_rows );
$bs_post = $persist_dataset( $bs_dataset, 'backslash.csv' );
smoke( 'R2-B1 CSV persist_dataset returns post', is_int( $bs_post ) && $bs_post > 0 );
$bs_stored_headers = get_post_meta( $bs_post, '_yom_sheep_headers', true );
$bs_stored_rows    = get_post_meta( $bs_post, '_yom_sheep_data', true );
smoke( 'R2-B1 imported header backslash persistence', $bs_stored_headers === $bs_expected_headers );
smoke( 'R2-B1 imported cell backslash persistence', $bs_stored_rows === $bs_expected_rows );
smoke( 'R2-B1 header/row-key identity consistent', is_array( $bs_stored_headers ) && is_array( $bs_stored_rows ) && array_keys( $bs_stored_rows[0] ) === $bs_stored_headers );

// Hydration end-to-end: recovered data must keep the backslash key/value.
wp_scripts()->add_data( 'yom-sheep-engine', 'before', array() );
wp_enqueue_script( 'yom-sheep-engine' );
Frontend::instance()->render_shortcode( array( 'id' => $bs_post ) );
$before_bs = wp_scripts()->get_data( 'yom-sheep-engine', 'before' );
$inline_bs = is_array( $before_bs ) ? implode( "\n", $before_bs ) : (string) $before_bs;
$decoded_bs = $decode_boot( $inline_bs );
smoke( 'R2-B1 hydrated state keeps backslash key/value', is_array( $decoded_bs ) && isset( $decoded_bs[0]['dir\Path\Header'] ) && 'dir\Catalog\One' === $decoded_bs[0]['dir\Path\Header'] );

// XLSX + ODS with backslashes through the packaged PhpSpreadsheet importer.
$ss_r2 = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$sh_r2 = $ss_r2->getActiveSheet();
$sh_r2->setTitle( 'Inventory' );
$sh_r2->fromArray(
	array(
		array( 'dir\Xlsx\Header', 'Normal' ),
		array( 'dir\Xlsx\One', 'ok' ),
	),
	null,
	'A1'
);
$r2_xlsx = $r2_tmp . '/r2.xlsx';
$r2_ods  = $r2_tmp . '/r2.ods';
( new \PhpOffice\PhpSpreadsheet\Writer\Xlsx( $ss_r2 ) )->save( $r2_xlsx );
( new \PhpOffice\PhpSpreadsheet\Writer\Ods( $ss_r2 ) )->save( $r2_ods );
$ss_r2->disconnectWorksheets();
$r2_ss_headers = array( 'dir\Xlsx\Header', 'Normal' );
$r2_ss_rows    = array(
	array(
		'dir\Xlsx\Header' => 'dir\Xlsx\One',
		'Normal'         => 'ok',
	),
);
$xlsx_dataset = $router->for_path( $r2_xlsx )->import( $r2_xlsx, 'Inventory' );
$xlsx_post    = $persist_dataset( $xlsx_dataset, 'r2.xlsx' );
smoke( 'R2-B1 XLSX header backslash persistence', get_post_meta( $xlsx_post, '_yom_sheep_headers', true ) === $r2_ss_headers );
smoke( 'R2-B1 XLSX cell/key backslash persistence', get_post_meta( $xlsx_post, '_yom_sheep_data', true ) === $r2_ss_rows );
$ods_dataset = $router->for_path( $r2_ods )->import( $r2_ods, 'Inventory' );
$ods_post    = $persist_dataset( $ods_dataset, 'r2.ods' );
smoke( 'R2-B1 ODS header backslash persistence', get_post_meta( $ods_post, '_yom_sheep_headers', true ) === $r2_ss_headers );
smoke( 'R2-B1 ODS cell/key backslash persistence', get_post_meta( $ods_post, '_yom_sheep_data', true ) === $r2_ss_rows );

// 10. R2-B2 — mapper save keeps bracketed/hazard headers through the real handler.
$r2_headers = array( 'Size [cm]', '[', ']', '.', '"', '\\', 'Unicode ÄÖÜ 文字', '__proto__', 'constructor', 'toString', 'hasOwnProperty', '12345', 'Normal' );
$r2_row     = array();
foreach ( $r2_headers as $r2_h ) {
	$r2_row[ $r2_h ] = 'v-' . $r2_h;
}
$r2_post = $persist_dataset(
	new \YomSheep\Import\Dataset( $r2_headers, array( $r2_row ), 'csv', 'Sheet1' ),
	'r2-mapper.csv'
);
smoke( 'R2-B2 hazard dataset persisted', is_int( $r2_post ) && $r2_post > 0 );

// Rendered mapper form must use opaque numeric identities only.
ob_start();
\YomSheep\Config::instance()->render_page( $r2_post );
$mapper_html = (string) ob_get_clean();
preg_match_all( '/name="map\[([^"\]]*)\]\[(label|type|role|is_filter|visible|include_in_quote)\]"/', $mapper_html, $r2_names );
$r2_all_numeric = true;
foreach ( $r2_names[1] as $r2_key ) {
	if ( ! ctype_digit( (string) $r2_key ) ) {
		$r2_all_numeric = false;
	}
}
smoke( 'R2-B2 mapper renders one identity set per column', count( $r2_names[1] ) === 6 * count( $r2_headers ) );
smoke( 'R2-B2 no header text inside map field names', $r2_all_numeric );
smoke( 'R2-B2 hazard header visible as form data', false !== strpos( $mapper_html, esc_attr( 'Size [cm]' ) ) && false !== strpos( $mapper_html, esc_attr( 'Unicode ÄÖÜ 文字' ) ) );

// Browser-form-equivalent save through the real admin_post handler. The child
// process reproduces PHP form parsing (parse_str) and wp_magic_quotes slashing,
// then runs the handler to its redirect exit.
if ( ! current_user_can( 'manage_options' ) ) {
	wp_set_current_user( $user[0]->ID );
}
$r2_payload = array(
	'action'          => 'yom_sheep_save_map',
	'yom_sheep_post_id' => (string) $r2_post,
	'yom_sheep_nonce'   => wp_create_nonce( 'yom_sheep_map_nonce' ),
	'settings'        => array(
		'layout'   => 'table',
		'per_page' => '50',
	),
	'quote_settings'  => array( 'display_mode' => 'redirect' ),
	'map'             => array(),
);
foreach ( $r2_headers as $r2_i => $r2_h ) {
	$r2_payload['map'][ (string) $r2_i ] = array(
		'label'            => $r2_h . ' Label',
		'type'             => 'text',
		'role'             => 0 === $r2_i ? 'facet' : 'detail',
		'is_filter'        => '1',
		'visible'          => '1',
		'include_in_quote' => $r2_i < 3 ? '1' : '0',
	);
}
$r2_child = <<<'PHP'
<?php
define( 'WP_USE_THEMES', false );
require '/var/www/html/wp-load.php';
$r2_users = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $r2_users[0]->ID );
parse_str( file_get_contents( $argv[1] ), $r2_parsed );
$_POST    = wp_slash( $r2_parsed ); // wp_magic_quotes() equivalent
$_REQUEST = $_POST;
do_action( 'admin_post_yom_sheep_save_map' );
echo "CHILD_COMPLETED_WITHOUT_EXIT\n";
PHP;
file_put_contents( $r2_tmp . '/child.php', $r2_child );
file_put_contents( $r2_tmp . '/payload.txt', http_build_query( $r2_payload ) );
$r2_out = array();
exec( 'php ' . escapeshellarg( $r2_tmp . '/child.php' ) . ' ' . escapeshellarg( $r2_tmp . '/payload.txt' ) . ' 2>&1', $r2_out, $r2_code );
$r2_out_text = implode( "\n", $r2_out );
// Success path exits silently (redirect + exit); wp_die would emit an error page.
smoke( 'R2-B2 real save handler completes via redirect exit', 0 === $r2_code && false === strpos( $r2_out_text, 'wp-die-message' ) && false === strpos( $r2_out_text, 'CHILD_COMPLETED_WITHOUT_EXIT' ) );

// render_page() primed this post's meta cache before the child process wrote;
// read the storage layer fresh.
wp_cache_delete( $r2_post, 'post_meta' );
$r2_stored_map = json_decode( (string) get_post_meta( $r2_post, '_yom_sheep_map', true ), true );
smoke( 'R2-B2 stored map is valid JSON', is_array( $r2_stored_map ) );
smoke( 'R2-B2 bracket header survives browser-form save', is_array( $r2_stored_map ) && array_key_exists( 'Size [cm]', $r2_stored_map ) );
smoke( 'R2-B2 normal header survives same save', is_array( $r2_stored_map ) && array_key_exists( 'Normal', $r2_stored_map ) );
smoke( 'R2-B2 all hazard headers survive browser-form save', is_array( $r2_stored_map ) && array_map( 'strval', array_keys( $r2_stored_map ) ) === $r2_headers );
smoke( 'R2-B2 bracket header label survives', is_array( $r2_stored_map ) && isset( $r2_stored_map['Size [cm]']['label'] ) && 'Size [cm] Label' === $r2_stored_map['Size [cm]']['label'] );
smoke( 'R2-B2 unicode header label survives', is_array( $r2_stored_map ) && isset( $r2_stored_map['Unicode ÄÖÜ 文字']['label'] ) && 'Unicode ÄÖÜ 文字 Label' === $r2_stored_map['Unicode ÄÖÜ 文字']['label'] );
smoke( 'R2-B2 reserved-word header configs survive', is_array( $r2_stored_map ) && isset( $r2_stored_map['__proto__']['label'], $r2_stored_map['constructor']['label'], $r2_stored_map['toString']['label'], $r2_stored_map['hasOwnProperty']['label'] ) );
$r2_stored_settings = json_decode( (string) get_post_meta( $r2_post, '_yom_sheep_settings', true ), true );
smoke( 'R2-B2 settings survive same save', is_array( $r2_stored_settings ) && 'table' === $r2_stored_settings['layout'] && 50 === $r2_stored_settings['per_page'] );
// Semantic completeness: an incomplete submission must fail loud and leave the
// previously stored complete map intact (no silent contentless shell).
$r2_payload_missing = $r2_payload;
unset( $r2_payload_missing['map']['5'] );
file_put_contents( $r2_tmp . '/payload-missing.txt', http_build_query( $r2_payload_missing ) );
$r2_out2 = array();
exec( 'php ' . escapeshellarg( $r2_tmp . '/child.php' ) . ' ' . escapeshellarg( $r2_tmp . '/payload-missing.txt' ) . ' 2>&1', $r2_out2, $r2_code2 );
$r2_out2_text = implode( "\n", $r2_out2 );
// CLI wp_die may exit 0 after printing the die page; the message is the signal.
smoke( 'R2-B2 incomplete submission rejected loud', false !== strpos( $r2_out2_text, 'wp-die-message' ) && false !== strpos( $r2_out2_text, 'incomplete' ) );
wp_cache_delete( $r2_post, 'post_meta' );
$r2_map_after_reject = json_decode( (string) get_post_meta( $r2_post, '_yom_sheep_map', true ), true );
smoke( 'R2-B2 rejected save leaves complete map intact', is_array( $r2_map_after_reject ) && array_map( 'strval', array_keys( $r2_map_after_reject ) ) === $r2_headers );

@unlink( $bs_csv );
@unlink( $r2_xlsx );
@unlink( $r2_ods );
@unlink( $r2_tmp . '/child.php' );
@unlink( $r2_tmp . '/payload.txt' );
@unlink( $r2_tmp . '/payload-missing.txt' );
@rmdir( $r2_tmp );

$pass = (int) $GLOBALS['sfs_smoke_pass'];
$fail = (int) $GLOBALS['sfs_smoke_fail'];
echo "\nWP smoke: $pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
