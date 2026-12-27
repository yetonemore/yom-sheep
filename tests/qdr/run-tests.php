<?php
/**
 * Adapted QDR foundation-alpha CLI tests against GRK-integrated public API.
 * Native CSV/TSV importer, router, dataset contract, security schema, hydration.
 *
 *   php tests/qdr/run-tests.php
 *   docker run --rm -v "$PWD":/app -w /app php:8.2-cli php tests/qdr/run-tests.php
 */

require __DIR__ . '/bootstrap.php';

use YomSheep\Import\Csv_Tsv_Importer;
use YomSheep\Import\Dataset;
use YomSheep\Import\Import_Router;
use YomSheep\Import\Spreadsheet_Importer;
use YomSheep\Security\Schema;
use YomSheep\Frontend;

$csv = new Csv_Tsv_Importer();

echo "== Basic CSV ==\n";
$d = $csv->import( qdr_fixture( 'basic.csv' ) );
qdr_check( 'headers parsed', $d->headers === array( 'Name', 'Category', 'Price' ) );
qdr_check( 'row count', 3 === $d->row_count() );
qdr_check( 'row keyed by header', isset( $d->rows[1]['Name'] ) && 'Widget B' === $d->rows[1]['Name'] );
qdr_check( 'format csv', 'csv' === $d->format );
$arr = $d->to_array();
qdr_check( 'to_array contract', isset( $arr['headers'], $arr['rows'] ) && is_array( $arr['rows'] ) );

echo "== TSV ==\n";
$d = $csv->import( qdr_fixture( 'tabs.tsv' ) );
qdr_check( 'tsv format', 'tsv' === $d->format );
qdr_check( 'tsv headers', $d->headers === array( 'Name', 'Description', 'Qty' ) );
qdr_check( 'tsv quoted field', 'Second item' === $d->rows[1]['Description'] );

echo "== Delimiter detection ==\n";
$d = $csv->import( qdr_fixture( 'semicolon.csv' ) );
qdr_check( 'semicolon headers', $d->headers === array( 'Name', 'Category', 'Stock' ) );
qdr_check( 'semicolon row', 'Furniture' === $d->rows[0]['Category'] );

echo "== Quoted delimiter CSV (F3) ==\n";
$d = $csv->import( qdr_fixture( 'quoted-delimiter.csv' ) );
qdr_check( 'comma wins despite semicolons in quotes', $d->headers === array( 'Name;Alias;Extra', 'Category' ) );
qdr_check( 'quoted-delimiter row', 'Tools' === $d->rows[0]['Category'] );
qdr_check( 'quoted-delimiter cell', 'Widget;W;1' === $d->rows[0]['Name;Alias;Extra'] );

$d = $csv->import( qdr_fixture( 'quoted-semicolon.csv' ) );
qdr_check( 'semicolon wins despite commas in quotes', $d->headers === array( 'Name', 'Note', 'Qty' ) );
qdr_check( 'semicolon quoted comma cell', 'Has, comma' === $d->rows[0]['Note'] );

echo "== Multiline quoted CSV ==\n";
$d = $csv->import( qdr_fixture( 'multiline-quoted.csv' ) );
qdr_check( 'multiline headers', $d->headers === array( 'Name', 'Description' ) );
qdr_check( 'multiline row count', 2 === $d->row_count() );
// Newlines inside cells are normalized to spaces by Dataset::sanitize_cell.
qdr_check( 'multiline name normalized', 'Line Break' === $d->rows[0]['Name'] );
qdr_check( 'multiline description normalized', 'Multi line value' === $d->rows[0]['Description'] );

echo "== Quoted fields ==\n";
$d = $csv->import( qdr_fixture( 'quoted.csv' ) );
qdr_check( 'comma inside quotes', 'Box, Large' === $d->rows[0]['Name'] );
qdr_check( 'escaped double quotes', 'He said "hi" to me' === $d->rows[0]['Description'] );
qdr_check( 'trailing empty cell', '' === $d->rows[1]['Notes'] );

echo "== BOM ==\n";
$d = $csv->import( qdr_fixture( 'bom.csv' ) );
qdr_check( 'BOM stripped from first header', 'Name' === $d->headers[0] );

echo "== Duplicate / empty headers ==\n";
$d = $csv->import( qdr_fixture( 'dup-headers.csv' ) );
qdr_check( 'duplicates renamed + empties filled', $d->headers === array( 'Name', 'Name (2)', 'Column 3', 'Price' ) );
qdr_check( 'rows follow renamed headers', isset( $d->rows[0]['Name (2)'] ) && 'B' === $d->rows[0]['Name (2)'] );

echo "== Blank lines ==\n";
$d = $csv->import( qdr_fixture( 'blank-lines.csv' ) );
qdr_check( 'blank lines skipped', 2 === $d->row_count() );

echo "== Empty inputs rejected ==\n";
qdr_expect_exception( 'header-only rejected', function () use ( $csv ) {
	$csv->import( qdr_fixture( 'header-only.csv' ) );
} );
qdr_expect_exception( 'missing file rejected', function () use ( $csv ) {
	$csv->import( qdr_fixture( 'does-not-exist.csv' ) );
} );
qdr_expect_exception( 'UTF-16 rejected', function () use ( $csv ) {
	$csv->import( qdr_fixture( 'utf16.csv' ) );
} );

echo "== Limits ==\n";
qdr_with_filter(
	'yom_sheep_max_import_rows',
	function () {
		return 3;
	},
	function () use ( $csv ) {
		qdr_expect_exception( 'row limit enforced', function () use ( $csv ) {
			$csv->import( qdr_fixture( 'rows-limit.csv' ) );
		} );
	}
);
qdr_with_filter(
	'yom_sheep_max_import_rows',
	function () {
		return 10;
	},
	function () use ( $csv ) {
		$d = $csv->import( qdr_fixture( 'rows-limit.csv' ) );
		qdr_check( 'rows within limit accepted', 10 === $d->row_count() );
	}
);
qdr_with_filter(
	'yom_sheep_max_import_columns',
	function () {
		return 5;
	},
	function () use ( $csv ) {
		qdr_expect_exception( 'column limit enforced', function () use ( $csv ) {
			$csv->import( qdr_fixture( 'wide.csv' ) );
		} );
	}
);
qdr_with_filter(
	'yom_sheep_max_cell_chars',
	function () {
		return 1024;
	},
	function () use ( $csv ) {
		qdr_expect_exception( 'cell size limit enforced', function () use ( $csv ) {
			$csv->import( qdr_fixture( 'bigcell.csv' ) );
		} );
	}
);

echo "== Cell sanitization ==\n";
qdr_check( 'control chars stripped', 'ab' === Dataset::sanitize_cell( "a\x01b" ) );
qdr_check( 'newline becomes space', 'a b' === Dataset::sanitize_cell( "a\nb" ) );
qdr_check( 'trimmed', 'x' === Dataset::sanitize_cell( '  x  ' ) );

echo "== Router ==\n";
$router = new Import_Router();
$extensions = array( 'csv', 'ods', 'tsv', 'txt', 'xlsx' );
$all_ok = true;
foreach ( $extensions as $ext ) {
	if ( ! $router->is_allowed_extension( $ext ) ) {
		$all_ok = false;
	}
}
qdr_check( 'allow-list', $all_ok );
qdr_check( 'php extension rejected', ! $router->is_allowed_extension( 'php' ) );
qdr_check( 'case-insensitive', $router->is_allowed_extension( 'CSV' ) );
qdr_check( 'xlsx routed to spreadsheet importer', $router->for_path( 'file.xlsx' ) instanceof Spreadsheet_Importer );
qdr_check( 'csv routed to csv importer', $router->for_path( 'file.csv' ) instanceof Csv_Tsv_Importer );

echo "== Dataset contract ==\n";
qdr_check( 'empty headers rejected shape', array() === Dataset::normalize_headers( array() ) );
$ok = new Dataset( array( 'A' ), array( array( 'A' => '1' ) ), 'csv' );
qdr_check( 'dataset object usable', 1 === $ok->row_count() && 1 === $ok->column_count() );

echo "== Schema: labels ==\n";
$malicious_label = '</script><script>alert(1)</script>Hi';
$clean = Schema::sanitize_label( $malicious_label );
qdr_check( 'script tags stripped from label', false === strpos( $clean, '<' ) && false === strpos( $clean, '>' ) );
qdr_check( 'label keeps text', false !== strpos( $clean, 'Hi' ) );
qdr_check( 'non-string label becomes empty', '' === Schema::sanitize_label( array( 'x' ) ) );
qdr_check( 'label length bounded', strlen( Schema::sanitize_label( str_repeat( 'a', 1000 ) ) ) <= Schema::MAX_LABEL );

echo "== Schema: map ==\n";
$headers = array( 'Name', 'Price' );
$map = Schema::sanitize_map(
	array(
		'Name'  => array( 'label' => '<b>Model</b>', 'type' => 'TEXT', 'role' => 'title', 'is_filter' => '1', 'visible' => '1', 'include_in_quote' => '1' ),
		'Price' => array( 'type' => 'bogus', 'role' => 'bogus' ),
		'Evil'  => array( 'label' => 'should be dropped' ),
	),
	$headers
);
qdr_check( 'unknown column dropped', ! isset( $map['Evil'] ) );
qdr_check( 'label tags stripped', 'Model' === $map['Name']['label'] );
qdr_check( 'type enum lowercased', 'text' === $map['Name']['type'] );
qdr_check( 'invalid enum -> default', 'text' === $map['Price']['type'] && 'detail' === $map['Price']['role'] );
qdr_check( 'flags normalized', '1' === $map['Name']['is_filter'] && '0' === $map['Price']['is_filter'] );
qdr_check( 'non-array map empty', array() === Schema::sanitize_map( 'junk', $headers ) );

echo "== Schema: settings ==\n";
$s = Schema::sanitize_settings( array( 'layout' => 'table', 'per_page' => '40' ) );
qdr_check( 'settings valid', 'table' === $s['layout'] && 40 === $s['per_page'] );
$s = Schema::sanitize_settings( array( 'layout' => 'evil', 'per_page' => 99999 ) );
qdr_check( 'layout clamped', 'table' === $s['layout'] );
qdr_check( 'per_page clamped high', Schema::MAX_PER_PAGE === $s['per_page'] );
$s = Schema::sanitize_settings( array( 'per_page' => 1 ) );
qdr_check( 'per_page clamped low', Schema::MIN_PER_PAGE === $s['per_page'] );

echo "== Schema: quote settings ==\n";
$q = Schema::sanitize_quote_settings(
	array(
		'enable'          => '1',
		'provider'        => 'gf',
		'quote_page_id'   => '7',
		'gf_target_class' => 'evil"; alert(1)',
		'max_items'       => 5000,
		'display_mode'    => 'modal',
	)
);
qdr_check( 'enable flag', '1' === $q['enable'] );
qdr_check( 'provider enum', 'gf' === $q['provider'] );
qdr_check( 'modal mode preserved', 'modal' === $q['display_mode'] );
qdr_check( 'bad css class -> fallback', 'yom-sheep-quote-data' === $q['gf_target_class'] );
qdr_check( 'max_items clamped', Schema::MAX_ITEMS === $q['max_items'] );
$q = Schema::sanitize_quote_settings( array( 'gf_target_class' => 'my_class-2' ) );
qdr_check( 'valid css class kept', 'my_class-2' === $q['gf_target_class'] );

echo "== Hydration safety ==\n";
$malicious_dataset = $csv->import( qdr_fixture( 'malicious.csv' ) );
// Headers are data; tags may remain as text but must not break script JSON.
$json = Schema::json_for_script(
	array(
		'dataset' => $malicious_dataset->to_array(),
		'label'   => '</script><svg onload=alert(1)>',
		'quote'   => "O'Brien & \"quotes\"",
	)
);
qdr_check( 'no literal </script> in hydration JSON', false === stripos( $json, '</script>' ) );
qdr_check( 'no raw < in hydration JSON', false === strpos( $json, '<' ) );
qdr_check( 'round-trips', is_array( json_decode( $json, true ) ) );

// CDX N1: boot via JSON.parse so reserved keys are own data properties.
$reserved_payload = array(
	array(
		'__proto__'           => 'proto-value',
		'constructor'         => 'constructor-value',
		'prototype'           => 'proto-type-value',
		'toString'            => 'to-string-value',
		'hasOwnProperty'      => 'hop-value',
		'_nyu_original_index' => 'not-an-index',
		'Normal'              => 'ok',
	),
);
$boot = Schema::json_boot_expression( $reserved_payload );
qdr_check( 'boot uses JSON.parse', 0 === strpos( $boot, 'JSON.parse(' ) );
qdr_check( 'boot has no object-literal assignment form', 0 === preg_match( '/^\{/', $boot ) );
// Outer is a JS string literal of the JSON text.
if ( preg_match( '/^JSON\.parse\((.*)\)$/s', $boot, $bm ) ) {
	$inner_json = json_decode( $bm[1], true );
	$decoded_boot = is_string( $inner_json ) ? json_decode( $inner_json, true ) : null;
} else {
	$decoded_boot = null;
}
qdr_check( 'reserved __proto__ key round-trips via boot JSON', is_array( $decoded_boot ) && isset( $decoded_boot[0]['__proto__'] ) && 'proto-value' === $decoded_boot[0]['__proto__'] );
qdr_check( 'reserved constructor key round-trips via boot JSON', is_array( $decoded_boot ) && isset( $decoded_boot[0]['constructor'] ) && 'constructor-value' === $decoded_boot[0]['constructor'] );
qdr_check( 'reserved _nyu_original_index key preserved as data', is_array( $decoded_boot ) && isset( $decoded_boot[0]['_nyu_original_index'] ) && 'not-an-index' === $decoded_boot[0]['_nyu_original_index'] );

// CLD-N1: simulate WP update_post_meta unslash pitfall on quote-bearing map keys.
$quote_map = array(
	'Name" onmouseover="x' => array(
		'label'   => '12" Pipe',
		'role'    => 'title',
		'visible' => '1',
	),
	'Path\\Windows'        => array(
		'label'   => 'Path\\Windows',
		'role'    => 'detail',
		'visible' => '1',
	),
);
$raw_json     = wp_json_encode( $quote_map, JSON_UNESCAPED_UNICODE );
$unslashed    = wp_unslash( $raw_json ); // what update_post_meta does without wp_slash
$slashed_meta = Schema::json_for_post_meta( $quote_map, JSON_UNESCAPED_UNICODE );
$after_write  = wp_unslash( $slashed_meta ); // storage after correct slash
qdr_check( 'unslashed pre-encoded JSON is invalid or wrong', null === json_decode( $unslashed, true ) || ! is_array( json_decode( $unslashed, true ) ) || ! array_key_exists( 'Name" onmouseover="x', json_decode( $unslashed, true ) ) );
$stored_map = json_decode( $after_write, true );
qdr_check( 'json_for_post_meta round-trips quote key', is_array( $stored_map ) && isset( $stored_map['Name" onmouseover="x'] ) );
qdr_check( 'json_for_post_meta round-trips backslash key', is_array( $stored_map ) && isset( $stored_map['Path\\Windows'] ) );
qdr_check( 'json_for_post_meta preserves quote in label', is_array( $stored_map ) && '12" Pipe' === $stored_map['Name" onmouseover="x']['label'] );

echo "== Application state is raw (F2) ==\n";
qdr_check( 'normalize keeps ampersand', 'A&B' === Frontend::normalize_cell( 'A&B' ) );
qdr_check( 'normalize keeps quotes', '"quoted"' === Frontend::normalize_cell( '"quoted"' ) );
qdr_check( 'normalize keeps angle brackets', '<tag>' === Frontend::normalize_cell( '<tag>' ) );
qdr_check( 'normalize non-scalar empty', '' === Frontend::normalize_cell( array( 1 ) ) );
// escape_cell remains available for explicit HTML text sinks if needed.
qdr_check( 'escape_cell still encodes', '&lt;b&gt;' === Frontend::escape_cell( '<b>' ) );

$special = $csv->import( qdr_fixture( 'special-chars.csv' ) );
qdr_check( 'special name raw', 'A&B "quoted" <tag>' === $special->rows[0]['Name'] );
qdr_check( 'special notes raw', "O'Brien `tick`" === $special->rows[0]['Notes'] );
// Filtering semantics: exact string match against raw state.
$target = $special->rows[0]['Name'];
$matched = array_values(
	array_filter(
		$special->rows,
		function ( $row ) use ( $target ) {
			return isset( $row['Name'] ) && $row['Name'] === $target;
		}
	)
);
qdr_check( 'filter match on special chars', 1 === count( $matched ) );
// Quote payload uses raw values (not HTML entities).
$quote_line = '- Name: ' . $special->rows[0]['Name'];
qdr_check( 'quote text has no entities', false === strpos( $quote_line, '&amp;' ) && false === strpos( $quote_line, '&quot;' ) );
qdr_check( 'quote text has raw ampersand', false !== strpos( $quote_line, 'A&B' ) );

echo "== Header XSS attribute breakout boundary (F1) ==\n";
$mh = $csv->import( qdr_fixture( 'malicious-header.csv' ) );
$bad_header = $mh->headers[0];
qdr_check( 'malicious header preserved as data', false !== strpos( $bad_header, '"' ) );
// Simulate the OLD unsafe sink and prove DOM would get an event attribute...
$unsafe = '<th class="nyu-sortable" data-col="' . $bad_header . '">Label</th>';
$dom    = new DOMDocument();
libxml_use_internal_errors( true );
$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $unsafe );
libxml_clear_errors();
$th_unsafe = $dom->getElementsByTagName( 'th' )->item( 0 );
$has_mouse = $th_unsafe && $th_unsafe->hasAttribute( 'onmouseover' );
qdr_check( 'unsafe string template creates onmouseover', $has_mouse );
// ...and the SAFE sink (setAttribute) does not.
$safe_dom = new DOMDocument();
$safe_dom->loadHTML( '<?xml encoding="utf-8" ?><html><body></body></html>' );
$th = $safe_dom->createElement( 'th' );
$th->setAttribute( 'class', 'nyu-sortable' );
$th->setAttribute( 'data-col', $bad_header );
$th->textContent = 'Label';
$safe_dom->getElementsByTagName( 'body' )->item( 0 )->appendChild( $th );
$th_safe = $safe_dom->getElementsByTagName( 'th' )->item( 0 );
qdr_check( 'setAttribute keeps single data-col', $th_safe && $th_safe->getAttribute( 'data-col' ) === $bad_header );
qdr_check( 'setAttribute has no onmouseover', $th_safe && ! $th_safe->hasAttribute( 'onmouseover' ) );

// Image URL scheme policy (mirror of JS safeUrl; control-char collapse + scheme gate).
$safe_url = function ( $url ) {
	$url = preg_replace( '/[\x00-\x1f\x7f]+/', '', (string) $url );
	$url = trim( (string) $url );
	if ( $url === '' ) {
		return '';
	}
	if ( str_starts_with( $url, '//' ) ) {
		return '';
	}
	if ( preg_match( '/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $url ) ) {
		return preg_match( '#^https?://#i', $url ) ? $url : '';
	}
	return $url;
};
qdr_check( 'https image allowed', 'https://cdn.example/a.png' === $safe_url( 'https://cdn.example/a.png' ) );
qdr_check( 'relative image allowed', 'images/a.png' === $safe_url( 'images/a.png' ) );
qdr_check( 'javascript image rejected', '' === $safe_url( 'javascript:alert(1)' ) );
qdr_check( 'data image rejected', '' === $safe_url( 'data:text/html,x' ) );
qdr_check( 'protocol-relative rejected', '' === $safe_url( '//evil.example/x' ) );
qdr_check( 'newline-smuggled javascript rejected', '' === $safe_url( "java\nscript:alert(1)" ) );

echo "== Surplus fields / header size (F4) ==\n";
qdr_expect_exception(
	'surplus non-empty fields rejected',
	function () use ( $csv ) {
		$csv->import( qdr_fixture( 'surplus-fields.csv' ) );
	}
);
qdr_with_filter(
	'yom_sheep_max_cell_chars',
	function () {
		return 10;
	},
	function () use ( $csv ) {
		$tmp = sys_get_temp_dir() . '/sfs-long-header.csv';
		file_put_contents( $tmp, "Short,ThisHeaderIsWayTooLongForLimit\n1,2\n" );
		try {
			qdr_expect_exception(
				'long header rejected',
				function () use ( $csv, $tmp ) {
					$csv->import( $tmp );
				}
			);
		} finally {
			@unlink( $tmp );
		}
	}
);

// The portable engine must keep untrusted catalog text out of HTML sinks.
$js = file_get_contents( dirname( __DIR__, 2 ) . '/plugin/yet-one-more-sheep/assets/js/yom-sheep-core.js' );
qdr_check( 'engine file readable', is_string( $js ) && $js !== '' );
qdr_check( 'no data-col template interpolation', false === strpos( $js, 'data-col="${' ) );
qdr_check( 'no jQuery .html template', false === strpos( $js, '.html(`' ) );
qdr_check( 'safeUrl helper present', false !== strpos( $js, 'function safeUrl(' ) );
qdr_check( 'textContent sink, no innerHTML assignment', false !== strpos( $js, 'textContent' ) && false === strpos( $js, '.innerHTML' ) && false === strpos( $js, 'innerHTML =' ) );
qdr_check( 'null-proto dicts', false !== strpos( $js, 'Object.create(null)' ) );
qdr_check( 'WeakMap instance identity', false !== strpos( $js, 'WeakMap' ) && false === strpos( $js, '_nyu_original_index =' ) );

echo "== R2-B1 native postmeta slashing policy ==\n";
// WordPress update_post_meta() wp_unslash()es values (never array keys) on write.
// The persistence boundary must therefore hand WP a slashed native array so the
// write -> read round-trip is byte-identical for header values, row keys, and cells.
$bs_header = 'dir\Path\Header';
$bs_rows   = array(
	array(
		'dir\Path\Header' => 'dir\Catalog\One',
		'Normal'         => 'ok',
	),
);
// Hazard proof: an unslashed native write corrupts values while keys keep slashes.
$corrupt = wp_unslash( $bs_rows );
qdr_check( 'unslashed write diverges values from keys', $corrupt !== $bs_rows && isset( $corrupt[0]['dir\Path\Header'] ) && 'dirCatalogOne' === $corrupt[0]['dir\Path\Header'] );
// Slashing policy round-trips exactly (simulated update_post_meta write path).
$stored_rows = wp_unslash( Schema::native_for_post_meta( $bs_rows ) );
qdr_check( 'native row array survives slashing policy', $stored_rows === $bs_rows );
$stored_headers = wp_unslash( Schema::native_for_post_meta( array( $bs_header, 'Normal' ) ) );
qdr_check( 'native header array survives slashing policy', $stored_headers === array( $bs_header, 'Normal' ) );
$hazard_rows = array(
	array(
		'H "quoted" \ slash' => 'val \n literal',
		"O'Brien"             => "a'b\"c\\d",
	),
);
qdr_check( 'quotes/apostrophes/slashes round-trip', wp_unslash( Schema::native_for_post_meta( $hazard_rows ) ) === $hazard_rows );
$numeric_rows = array( array( 'Col' => '12.5', 'Int' => '42' ) );
qdr_check( 'numeric-looking strings untouched', wp_unslash( Schema::native_for_post_meta( $numeric_rows ) ) === $numeric_rows );

// Backslash fixture through the real CSV importer.
$bs_import = $csv->import( qdr_fixture( 'backslash.csv' ) );
qdr_check( 'csv backslash header imported literal', in_array( 'dir\Path\Header', $bs_import->headers, true ) );
qdr_check( 'csv backslash cell imported literal', 'dir\Catalog\One' === $bs_import->rows[0]['dir\Path\Header'] );
qdr_check( 'csv quoted cell keeps backslashes and quotes', 'dir\Mixed\With "quotes" and \backslash' === $bs_import->rows[1]['Normal'] );
qdr_check( 'importer output keys equal headers', array_keys( $bs_import->rows[0] ) === $bs_import->headers );
qdr_check( 'importer output survives persistence policy', wp_unslash( Schema::native_for_post_meta( $bs_import->rows ) ) === $bs_import->rows );

echo "== R2-B2 indexed mapper identity ==\n";
// PHP form parsing reinterprets brackets in field names: prove the old
// header-keyed transport is unsafe and numeric identity is safe.
parse_str( http_build_query( array( 'map' => array( 'Size [cm]' => array( 'label' => 'x' ) ) ) ), $old_style );
qdr_check( 'old header-keyed name is reinterpreted by PHP', ! isset( $old_style['map']['Size [cm]'] ) );
parse_str( http_build_query( array( 'map' => array( 0 => array( 'label' => 'x' ) ) ) ), $new_style );
qdr_check( 'numeric identity survives PHP form parsing', isset( $new_style['map'][0]['label'] ) && 'x' === $new_style['map'][0]['label'] );

// Hazard headers must map back to their exact authoritative text.
$hazard_headers = array(
	'Size [cm]',
	'[',
	']',
	'.',
	'"',
	'\\',
	'Unicode ÄÖÜ 文字',
	'__proto__',
	'constructor',
	'prototype',
	'toString',
	'hasOwnProperty',
	'12345',
	'dir\Path\Header',
	'Name (2)',
);
$submission = array();
foreach ( $hazard_headers as $i => $h ) {
	$submission[ $i ] = array(
		'label'            => $h . ' Label',
		'type'             => 'text',
		'role'             => 'detail',
		'is_filter'        => '1',
		'visible'          => '1',
		'include_in_quote' => $i < 3 ? '1' : '0',
	);
}
$indexed_clean = Schema::sanitize_indexed_map( $submission, $hazard_headers );
// PHP normalizes numeric-string array keys to ints; identity is compared as strings.
qdr_check( 'all hazard headers survive indexed save', array_map( 'strval', array_keys( $indexed_clean ) ) === $hazard_headers );
qdr_check( 'bracket header exact key', isset( $indexed_clean['Size [cm]'] ) && 'Size [cm] Label' === $indexed_clean['Size [cm]']['label'] );
qdr_check( 'backslash header exact key', isset( $indexed_clean['dir\Path\Header'] ) );
qdr_check( 'reserved-word headers exact keys', isset( $indexed_clean['__proto__'], $indexed_clean['constructor'], $indexed_clean['toString'], $indexed_clean['hasOwnProperty'] ) );
qdr_check( 'numeric-only header exact key', isset( $indexed_clean['12345'] ) );
$empty_label = Schema::sanitize_indexed_map( array( 0 => array( 'label' => '' ) ), array( 'Size [cm]' ) );
qdr_check( 'empty label falls back to header', isset( $empty_label['Size [cm]'] ) && 'Size [cm]' === $empty_label['Size [cm]']['label'] );

// Hostile/out-of-range identities must not fabricate or collide with headers.
$attack = Schema::sanitize_indexed_map(
	array(
		'99'           => array( 'label' => 'oob' ),
		'-1'           => array( 'label' => 'neg' ),
		'evil[header]' => array( 'label' => 'spoof' ),
		'__proto__'    => array( 'label' => 'spoof2' ),
		0              => array( 'label' => 'real' ),
	),
	array( 'A', 'B' )
);
qdr_check( 'invalid identities dropped, valid kept', array( 'A' ) === array_keys( $attack ) && 'real' === $attack['A']['label'] );
qdr_check( 'non-array submission yields empty map', array() === Schema::sanitize_indexed_map( 'junk', array( 'A' ) ) );

// Duplicate-header semantics: normalization keeps identity unique; indexed save
// must then keep every deduplicated header distinct.
$dup_headers              = Dataset::normalize_headers( array( 'Name', 'name', 'Name', 'Size [cm]', 'Size [cm]' ) );
$dup_case_insensitive     = array_unique( array_map( 'strtolower', $dup_headers ) );
qdr_check( 'duplicate headers deduplicated case-insensitively', count( $dup_headers ) === count( $dup_case_insensitive ) && 'Name' === $dup_headers[0] );
$dup_sub = array();
foreach ( $dup_headers as $i => $h ) {
	$dup_sub[ $i ] = array( 'label' => 'L' . $i, 'visible' => '1' );
}
$dup_clean = Schema::sanitize_indexed_map( $dup_sub, $dup_headers );
qdr_check( 'deduplicated headers all survive indexed save', array_keys( $dup_clean ) === $dup_headers );

// Legacy header-keyed sanitize_map contract is preserved for stored-map reads.
$legacy = Schema::sanitize_map( array( 'Size [cm]' => array( 'label' => 'X', 'visible' => '1' ) ), array( 'Size [cm]' ) );
qdr_check( 'legacy sanitize_map still keys by header', isset( $legacy['Size [cm]'] ) && 'X' === $legacy['Size [cm]']['label'] );

require_once dirname( __DIR__, 2 ) . '/plugin/yet-one-more-sheep/includes/class-yom-sheep-quote-rebuilder.php';
require_once dirname( __DIR__, 2 ) . '/plugin/yet-one-more-sheep/includes/class-yom-sheep-quote-mail.php';
require_once dirname( __DIR__, 2 ) . '/plugin/yet-one-more-sheep/includes/class-yom-sheep-quote-handler.php';
require_once dirname( __DIR__, 2 ) . '/plugin/yet-one-more-sheep/includes/class-yom-sheep-core.php';

echo "== Wave 1: header survival and strict integers ==\n";
$hazard_map = Schema::sanitize_stored_map(
	array(
		'<b>'   => array( 'label' => '<b>', 'include_in_quote' => '1', 'visible' => '1' ),
		'A%20B' => array( 'label' => 'A%20B', 'include_in_quote' => '1', 'visible' => '1' ),
	),
	array( '<b>', 'A%20B' )
);
qdr_check( 'stored map keeps angle-bracket header', isset( $hazard_map['<b>'] ) && '<b>' === $hazard_map['<b>']['label'] );
qdr_check( 'stored map keeps percent header', isset( $hazard_map['A%20B'] ) && 'A%20B' === $hazard_map['A%20B']['label'] );
$hazard_rows = array(
	array(
		'<b>'   => 'Bold',
		'A%20B' => 'Encoded',
	),
);
$hazard_mail = \YomSheep\Quote_Rebuilder::mail_text(
	$hazard_rows,
	$hazard_map,
	array(
		'v'     => 1,
		'lines' => array(
			array( 'row' => 0, 'qty' => 1 ),
		),
	),
	50
);
qdr_check( 'mailed quote keeps angle-bracket header', false !== strpos( $hazard_mail, '<b>' ) && false !== strpos( $hazard_mail, 'Bold' ) );
qdr_check( 'mailed quote keeps percent header', false !== strpos( $hazard_mail, 'A%20B' ) && false !== strpos( $hazard_mail, 'Encoded' ) );

$plus_map = Schema::sanitize_indexed_map(
	array(
		'+1' => array( 'label' => 'no' ),
		'+0' => array( 'label' => 'no' ),
		0    => array( 'label' => 'yes', 'include_in_quote' => '1' ),
	),
	array( 'H' )
);
qdr_check( 'mapper rejects +1 and +0 identities', array( 'H' ) === array_map( 'strval', array_keys( $plus_map ) ) && 'yes' === $plus_map['H']['label'] );
$loose = array(
	'v'     => 1,
	'lines' => array(
		array( 'row' => '+1', 'qty' => '1' ),
		array( 'row' => '+0', 'qty' => '2' ),
		array( 'row' => 0, 'qty' => '+1' ),
		array( 'row' => 0, 'qty' => '+0' ),
		array( 'row' => ' 1', 'qty' => '1' ),
		array( 'row' => 1.0, 'qty' => 1 ),
	),
);
qdr_check( 'rebuilder rejects plus, space, and float indexes', \YomSheep\Quote_Rebuilder::refusal() === \YomSheep\Quote_Rebuilder::mail_text( $hazard_rows, $hazard_map, $loose, 50 ) );

echo "== Wave 1: publish cap and quote guards ==\n";
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $key, $default = false ) {
		return $GLOBALS['ys_options'][ $key ] ?? $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $key, $value ) {
		$GLOBALS['ys_options'][ $key ] = $value;
		return true;
	}
}
if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $key ) {
		unset( $GLOBALS['ys_options'][ $key ] );
		return true;
	}
}
if ( ! function_exists( 'get_post_type' ) ) {
	function get_post_type( $post_id ) {
		return $GLOBALS['ys_posts'][ (int) $post_id ] ?? '';
	}
}
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( ! isset( $GLOBALS['ys_posts'][ $post_id ] ) ) {
			return null;
		}
		return (object) array(
			'ID'        => $post_id,
			'post_type' => $GLOBALS['ys_posts'][ $post_id ],
		);
	}
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $post_id, $key, $single = true ) {
		unset( $single );
		return $GLOBALS['ys_meta'][ (int) $post_id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $post_id, $key, $value ) {
		$GLOBALS['ys_meta'][ (int) $post_id ][ $key ] = $value;
		return true;
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args ) {
		$ids = array();
		foreach ( $GLOBALS['ys_posts'] as $id => $type ) {
			if ( $type !== ( $args['post_type'] ?? '' ) ) {
				continue;
			}
			if ( isset( $args['meta_key'] ) ) {
				$actual = $GLOBALS['ys_meta'][ $id ][ $args['meta_key'] ] ?? null;
				if ( (string) $actual !== (string) ( $args['meta_value'] ?? '' ) ) {
					continue;
				}
			}
			$ids[] = (int) $id;
		}
		if ( isset( $args['orderby'] ) && 'ID' === $args['orderby'] ) {
			sort( $ids, SORT_NUMERIC );
			if ( isset( $args['order'] ) && 'DESC' === strtoupper( (string) $args['order'] ) ) {
				$ids = array_reverse( $ids );
			}
		}
		$number = isset( $args['numberposts'] ) ? (int) $args['numberposts'] : -1;
		if ( $number > 0 ) {
			$ids = array_slice( $ids, 0, $number );
		}
		return $ids;
	}
}
if ( ! function_exists( 'shortcode_atts' ) ) {
	function shortcode_atts( $pairs, $atts, $shortcode = '' ) {
		unset( $shortcode );
		$out = $pairs;
		foreach ( (array) $atts as $key => $value ) {
			if ( array_key_exists( $key, $pairs ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) {
		unset( $cap );
		return ! empty( $GLOBALS['ys_can'] );
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		unset( $domain );
		return $text;
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		unset( $domain );
		return $text;
	}
}

$GLOBALS['ys_posts']   = array(
	1 => 'yom_sheep_dataset',
	2 => 'yom_sheep_dataset',
	3 => 'yom_sheep_dataset',
	4 => 'yom_sheep_dataset',
);
$GLOBALS['ys_meta']    = array(
	3 => array( '_yom_sheep_status' => 'staged' ),
);
$GLOBALS['ys_options'] = array();
qdr_check( 'storage cap helpers are gone', ! method_exists( \YomSheep\Core::class, 'max_staged_datasets' ) && ! method_exists( \YomSheep\Core::class, 'max_published_datasets' ) && ! method_exists( \YomSheep\Core::class, 'max_stored_datasets' ) && ! method_exists( \YomSheep\Core::class, 'import_slot_open' ) );
qdr_check( 'four datasets are stored', 4 === \YomSheep\Core::count_datasets() );
qdr_check( 'publish dataset A', \YomSheep\Core::publish_dataset( 1 ) );
qdr_check( 'publish dataset B without demoting A', \YomSheep\Core::publish_dataset( 2 ) );
qdr_check( 'A and B stay published together', \YomSheep\Core::is_dataset_published( 1 ) && \YomSheep\Core::is_dataset_published( 2 ) );
qdr_check( 'latest publish is the default', 2 === \YomSheep\Core::get_published_dataset_id() );
qdr_check( 'publish a newer dataset as the default', \YomSheep\Core::publish_dataset( 4 ) );
qdr_check( 'three catalogs stay published', \YomSheep\Core::is_dataset_published( 1 ) && \YomSheep\Core::is_dataset_published( 2 ) && \YomSheep\Core::is_dataset_published( 4 ) );
qdr_check( 'staged dataset stays unpublished', ! \YomSheep\Core::is_dataset_published( 3 ) );
qdr_check( 'unpublish the default', \YomSheep\Core::unpublish_dataset( 4 ) );
qdr_check( 'default falls back to the newest remaining published dataset', 2 === \YomSheep\Core::get_published_dataset_id() );
qdr_check( 'earlier published dataset stays published', \YomSheep\Core::is_dataset_published( 1 ) && \YomSheep\Core::is_dataset_published( 2 ) && ! \YomSheep\Core::is_dataset_published( 4 ) );
qdr_check( 'unpublish the new default', \YomSheep\Core::unpublish_dataset( 2 ) );
qdr_check( 'default falls back to the last remaining published dataset', 1 === \YomSheep\Core::get_published_dataset_id() );
qdr_check( 'unpublish the last published dataset', \YomSheep\Core::unpublish_dataset( 1 ) );
qdr_check( 'default is zero when nothing is published', 0 === \YomSheep\Core::get_published_dataset_id() );
qdr_check( 'republish dataset 2 for later catalog checks', \YomSheep\Core::publish_dataset( 2 ) );
qdr_check( 'staged visitor visibility is hidden', 'hidden' === \YomSheep\Core::catalog_visibility( 3, false ) );
qdr_check( 'staged manager visibility is an admin notice', 'admin-notice' === \YomSheep\Core::catalog_visibility( 3, true ) );
qdr_check( 'published visitor visibility renders', 'render' === \YomSheep\Core::catalog_visibility( 2, false ) );
qdr_check( 'staged dataset is not quotable', ! \YomSheep\Quote_Mail::dataset_is_quotable( 'yom_sheep_dataset', 'staged' ) );
qdr_check( 'published dataset is quotable', \YomSheep\Quote_Mail::dataset_is_quotable( 'yom_sheep_dataset', 'published' ) );
$staged_body = \YomSheep\Quote_Mail::replace_posted(
	wp_json_encode(
		array(
			'v'          => 1,
			'dataset_id' => 3,
			'lines'      => array( array( 'row' => 0, 'qty' => 1 ) ),
		)
	)
);
qdr_check( 'native quote refuses a staged dataset', $staged_body === \YomSheep\Quote_Rebuilder::refusal() );
$GLOBALS['ys_meta'][2]['_yom_sheep_data']    = $hazard_rows;
$GLOBALS['ys_meta'][2]['_yom_sheep_headers'] = array( '<b>', 'A%20B' );
$GLOBALS['ys_meta'][2]['_yom_sheep_map']     = $hazard_map;
$GLOBALS['ys_can']                            = false;
qdr_check( 'visitor shortcode hides an unpublished dataset', '' === Frontend::render_catalog( array( 'id' => '3' ) ) );
$GLOBALS['ys_can'] = true;
$notice            = Frontend::render_catalog( array( 'id' => '3' ) );
qdr_check( 'manager sees an unpublished notice', false !== strpos( $notice, 'not published' ) );

echo "== Wave 1: native quote guards ==\n";
qdr_check( 'honeypot filled', \YomSheep\Quote_Handler::honeypot_filled( 'https://spam.example' ) );
qdr_check( 'blank honeypot ignored', ! \YomSheep\Quote_Handler::honeypot_filled( '   ' ) );
qdr_check( 'fifth request is still allowed to be recorded', ! \YomSheep\Quote_Handler::rate_limit_blocked( 4 ) );
qdr_check( 'sixth request is blocked', \YomSheep\Quote_Handler::rate_limit_blocked( 5 ) );
qdr_check( 'rate key uses the remote address only', 'yom_sheep_rl_' . md5( '203.0.113.8' ) === \YomSheep\Quote_Handler::rate_limit_key( '203.0.113.8' ) );
qdr_check( 'mail header breaks stripped', 'AnnBcc: eve@example.com' === \YomSheep\Quote_Handler::strip_header_breaks( "Ann\r\nBcc: eve@example.com%0a%0d" ) );
qdr_check( 'plain customer email kept', 'buyer@example.com' === \YomSheep\Quote_Handler::sanitize_customer_email( 'buyer@example.com' ) );
qdr_check( 'header-injected email is dropped', '' === \YomSheep\Quote_Handler::sanitize_customer_email( "buyer@example.com\nBcc: x" ) );
qdr_check( 'bad customer email dropped', '' === \YomSheep\Quote_Handler::sanitize_customer_email( 'not-an-email' ) );
$customer = \YomSheep\Quote_Handler::validate_customer( "Ada\r\nBcc: x", 'ada@example.com', '555', str_repeat( 'n', 800 ) );
qdr_check( 'customer name has no line break', $customer['ok'] && false === strpos( $customer['customer']['name'], "\n" ) && false === strpos( $customer['customer']['name'], "\r" ) );
qdr_check( 'customer note capped at 500', 500 === strlen( $customer['customer']['note'] ) );

echo "== Wave 2: catalog i18n keys match the engine ==\n";
$i18n = Frontend::catalog_i18n();
qdr_check(
	'DEFAULT_I18N block found',
	is_string( $js ) && 1 === preg_match( '/var DEFAULT_I18N = \{([\s\S]*?)\n\t\};/', $js, $i18n_block )
);
if ( isset( $i18n_block[1] ) ) {
	preg_match_all( '/([A-Za-z0-9_]+)\s*:\s*\'((?:\\\\.|[^\'])*)\'/', $i18n_block[1], $i18n_pairs, PREG_SET_ORDER );
	qdr_check( 'engine i18n key count', count( $i18n_pairs ) >= 50 );
	foreach ( $i18n_pairs as $pair ) {
		$key     = $pair[1];
		$default = stripcslashes( $pair[2] );
		qdr_check( 'i18n key ' . $key, isset( $i18n[ $key ] ) && is_string( $i18n[ $key ] ) && $i18n[ $key ] !== '' );
		if ( preg_match_all( '/\{[A-Za-z0-9_]+\}/', $default, $tokens ) ) {
			foreach ( $tokens[0] as $token ) {
				qdr_check( 'i18n ' . $key . ' keeps ' . $token, false !== strpos( (string) $i18n[ $key ], $token ) );
			}
		}
	}
}
foreach ( array( 'selectedItems', 'quoteTitle', 'nameLabel', 'emailLabel', 'phoneLabel', 'noteLabel', 'submitQuote', 'submitting', 'quoteSuccess', 'quoteError' ) as $adapter_key ) {
	qdr_check( 'adapter i18n ' . $adapter_key, isset( $i18n[ $adapter_key ] ) && is_string( $i18n[ $adapter_key ] ) && $i18n[ $adapter_key ] !== '' );
}
qdr_check( 'selectedItems keeps {count}', isset( $i18n['selectedItems'] ) && false !== strpos( $i18n['selectedItems'], '{count}' ) );

echo "== Hydrogen: blockers ==\n";

$plugin_root = dirname( __DIR__, 2 ) . '/plugin/yet-one-more-sheep';
$php_hits    = array();
$php_iter    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin_root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $php_iter as $php_file ) {
	if ( ! $php_file->isFile() || $php_file->getExtension() !== 'php' ) {
		continue;
	}
	$php_path = $php_file->getPathname();
	if ( false !== strpos( $php_path, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR ) ) {
		continue;
	}
	$php_src = file_get_contents( $php_path );
	if ( preg_match( '/<script\b/i', $php_src ) || preg_match( '/<style\b/i', $php_src ) ) {
		$php_hits[] = str_replace( $plugin_root . DIRECTORY_SEPARATOR, '', $php_path );
	}
}
qdr_check( 'no inline script or style tags in plugin PHP', array() === $php_hits );

$wp_js = file_get_contents( $plugin_root . '/assets/js/yom-sheep-wp.js' );
qdr_check( 'wp.js formats {n} not {index}', is_string( $wp_js ) && false !== strpos( $wp_js, ".replace('{n}'" ) && false === strpos( $wp_js, ".replace('{index}'" ) );
$page_i18n = Frontend::quote_page_i18n();
qdr_check( 'quote page line uses {n}', isset( $page_i18n['savedQuoteLine'] ) && false !== strpos( $page_i18n['savedQuoteLine'], '{n}' ) && false === strpos( $page_i18n['savedQuoteLine'], '{index}' ) );
qdr_check( 'modal row fallback uses {n}', isset( $i18n['quoteRowFallback'] ) && false !== strpos( $i18n['quoteRowFallback'], '{n}' ) && false === strpos( $i18n['quoteRowFallback'], '{index}' ) );
qdr_check( 'print dataset prefix uses {id}', isset( $i18n['printDatasetPrefix'] ) && false !== strpos( $i18n['printDatasetPrefix'], '{id}' ) );

require_once $plugin_root . '/includes/class-yom-sheep-config.php';
$legacy_map = array(
	'Name' => array( 'label' => 'Name' ),
);
$decoded_map = \YomSheep\Config::decode_meta_array( $legacy_map );
qdr_check( 'legacy array map decodes without TypeError', $decoded_map === $legacy_map );
$array_to_json_throws = false;
try {
	json_decode( $legacy_map, true );
} catch ( \TypeError $e ) {
	$array_to_json_throws = true;
	unset( $e );
}
qdr_check( 'json_decode of an array is a TypeError', $array_to_json_throws );
$header_json = wp_json_encode( array( 'Name', 'Photo' ) );
qdr_check( 'JSON headers decode', \YomSheep\Config::decode_meta_array( $header_json ) === array( 'Name', 'Photo' ) );
qdr_check( 'slashed JSON headers decode', \YomSheep\Config::decode_meta_array( addslashes( $header_json ) ) === array( 'Name', 'Photo' ) );

$admin_src = file_get_contents( $plugin_root . '/includes/class-yom-sheep-admin.php' );
qdr_check(
	'tmp_name is not passed through wp_unslash',
	is_string( $admin_src ) && false === strpos( $admin_src, "['tmp_name'] ) ? sanitize_text_field( wp_unslash(" )
);
$rebuilder_src = file_get_contents( $plugin_root . '/includes/class-yom-sheep-quote-rebuilder.php' );
qdr_check( 'rebuilder guards wp_strip_all_tags', is_string( $rebuilder_src ) && false !== strpos( $rebuilder_src, "function_exists( 'wp_strip_all_tags' )" ) );

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'wp_style_is' ) ) {
	function wp_style_is() {
		return true;
	}
}
if ( ! function_exists( 'wp_enqueue_style' ) ) {
	function wp_enqueue_style() {
	}
}
if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script() {
	}
}
if ( ! function_exists( 'wp_unique_id' ) ) {
	function wp_unique_id( $prefix = '' ) {
		static $n = 0;
		$n++;
		return $prefix . $n;
	}
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
	}
}
if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( $action = -1 ) {
		unset( $action );
		return 'NONCE123';
	}
}
if ( ! function_exists( 'wp_add_inline_script' ) ) {
	function wp_add_inline_script( $handle, $data, $position = 'after' ) {
		unset( $handle, $position );
		$GLOBALS['ys_inline'][] = (string) $data;
	}
}

/**
 * @param string $script Boot script.
 * @return array|null
 */
function qdr_boot_config( $script ) {
	if ( ! preg_match( '/config:JSON\.parse\((.*)\)\}\);if\(window\.YomSheepWP/', $script, $match ) ) {
		return null;
	}
	$json = json_decode( $match[1], true );
	if ( ! is_string( $json ) ) {
		return null;
	}
	$config = json_decode( $json, true );
	return is_array( $config ) ? $config : null;
}

$GLOBALS['ys_meta'][2]['_yom_sheep_settings']      = array(
	'layout'     => 'grid',
	'per_page'   => 24,
	'full_bleed' => '1',
);
$GLOBALS['ys_meta'][2]['_yom_sheep_quote_settings'] = array(
	'enable'   => '0',
	'provider' => 'native',
);
$GLOBALS['ys_inline'] = array();
Frontend::render_catalog(
	array(
		'id'         => '2',
		'full_bleed' => '0',
	)
);
$boot = qdr_boot_config( $GLOBALS['ys_inline'][0] ?? '' );
qdr_check( 'full bleed off overrides the dataset', is_array( $boot ) && false === ( $boot['settings']['full_bleed'] ?? null ) );
qdr_check( 'nonce omitted when quotes are disabled', is_array( $boot ) && '' === ( $boot['quote']['nonce'] ?? 'missing' ) );

$GLOBALS['ys_meta'][2]['_yom_sheep_quote_settings'] = array(
	'enable'       => '1',
	'provider'     => 'cf7',
	'target_class' => 'custom-quote-target',
);
$GLOBALS['ys_inline'] = array();
Frontend::render_catalog( array( 'id' => '2' ) );
$boot_cf7 = qdr_boot_config( $GLOBALS['ys_inline'][0] ?? '' );
qdr_check( 'nonce omitted for a non-native provider', is_array( $boot_cf7 ) && '' === ( $boot_cf7['quote']['nonce'] ?? 'missing' ) );
qdr_check( 'omitted full bleed inherits the dataset', is_array( $boot_cf7 ) && true === ( $boot_cf7['settings']['full_bleed'] ?? null ) );

$GLOBALS['ys_meta'][2]['_yom_sheep_quote_settings'] = array(
	'enable'   => '1',
	'provider' => 'native',
);
$GLOBALS['ys_inline'] = array();
Frontend::render_catalog( array( 'id' => '2', 'full_bleed' => 'on' ) );
$boot_native = qdr_boot_config( $GLOBALS['ys_inline'][0] ?? '' );
qdr_check( 'nonce present for native quotes', is_array( $boot_native ) && 'NONCE123' === ( $boot_native['quote']['nonce'] ?? '' ) );

echo "== Shortcode aliases render the published catalog ==\n";
if ( ! function_exists( 'add_shortcode' ) ) {
	/**
	 * @param string   $tag      Shortcode tag.
	 * @param callable $callback Renderer.
	 */
	function add_shortcode( $tag, $callback ) {
		$GLOBALS['ys_shortcodes'][ (string) $tag ] = $callback;
	}
}
if ( ! function_exists( 'add_action' ) ) {
	/**
	 * @param string        $hook          Hook name.
	 * @param callable|null $callback      Callback.
	 * @param int           $priority      Priority.
	 * @param int           $accepted_args Accepted args.
	 */
	function add_action( $hook, $callback = null, $priority = 10, $accepted_args = 1 ) {
		unset( $hook, $callback, $priority, $accepted_args );
	}
}
$GLOBALS['ys_shortcodes'] = array();
\YomSheep\Frontend::instance();
qdr_check(
	'permanent and legacy shortcodes share one callback',
	isset( $GLOBALS['ys_shortcodes']['yom_sheep'], $GLOBALS['ys_shortcodes']['yet_one_more_sheep'] )
		&& $GLOBALS['ys_shortcodes']['yom_sheep'] === $GLOBALS['ys_shortcodes']['yet_one_more_sheep']
);
$GLOBALS['ys_inline'] = array();
$alias_html           = call_user_func( $GLOBALS['ys_shortcodes']['yet_one_more_sheep'], array( 'id' => '2' ) );
$canon_html           = call_user_func( $GLOBALS['ys_shortcodes']['yom_sheep'], array() );
qdr_check( 'alias shortcode renders published dataset 2', is_string( $alias_html ) && false !== strpos( $alias_html, 'data-yom-sheep-dataset="2"' ) );
qdr_check( 'canonical shortcode renders the same published dataset', is_string( $canon_html ) && false !== strpos( $canon_html, 'data-yom-sheep-dataset="2"' ) );
$alias_boot = qdr_boot_config( $GLOBALS['ys_inline'][0] ?? '' );
$canon_boot = qdr_boot_config( $GLOBALS['ys_inline'][1] ?? '' );
qdr_check( 'alias boot contains the stored catalog title', is_array( $alias_boot ) && false !== strpos( (string) wp_json_encode( $alias_boot ), 'Bold' ) );
qdr_check( 'canonical boot contains the stored catalog title', is_array( $canon_boot ) && false !== strpos( (string) wp_json_encode( $canon_boot ), 'Bold' ) );

$quote_payload = wp_json_encode(
	array(
		'v'          => 1,
		'dataset_id' => 2,
		'lines'      => array(
			array(
				'row' => 0,
				'qty' => 1,
			),
		),
		'price'      => '0.01',
	)
);
$GLOBALS['ys_meta'][2]['_yom_sheep_quote_settings'] = array(
	'enable'   => '0',
	'provider' => 'native',
);
$disabled = \YomSheep\Quote_Mail::replace_posted( $quote_payload );
qdr_check( 'replace_posted refuses disabled quotes', $disabled === \YomSheep\Quote_Rebuilder::refusal() );
qdr_check( 'disabled catalog is not native-ajax', ! \YomSheep\Quote_Handler::native_quote_allowed( \YomSheep\Quote_Mail::catalog_for_dataset( 2 ) ) );

$GLOBALS['ys_meta'][2]['_yom_sheep_quote_settings'] = array(
	'enable'       => '1',
	'provider'     => 'cf7',
	'target_class' => 'custom-quote-target',
);
qdr_check( 'cf7 provider is not native-ajax', ! \YomSheep\Quote_Handler::native_quote_allowed( \YomSheep\Quote_Mail::catalog_for_dataset( 2 ) ) );
$rebuilt = \YomSheep\Quote_Mail::replace_posted( $quote_payload );
qdr_check( 'enabled quote rebuilds stored text', false !== strpos( $rebuilt, 'Bold' ) && false === strpos( $rebuilt, '0.01' ) );

if ( ! class_exists( 'WPCF7_FormTag' ) ) {
	class WPCF7_FormTag {
		public $name;
		public $options;
		public function __construct( $name, $options ) {
			$this->name    = $name;
			$this->options = $options;
		}
	}
}
if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
	class WPCF7_ContactForm {
		public static $current = null;
		public $tags           = array();
		public static function get_current() {
			return self::$current;
		}
		public function scan_form_tags() {
			return $this->tags;
		}
	}
}
$cf7_form           = new WPCF7_ContactForm();
$cf7_form->tags     = array(
	new WPCF7_FormTag( 'yom-sheep-payload', array( 'class:yom-sheep-quote-data' ) ),
	new WPCF7_FormTag( 'your-quote', array( 'class:custom-quote-target' ) ),
	new WPCF7_FormTag( 'your-email', array( 'class:not-a-quote' ) ),
);
WPCF7_ContactForm::$current = $cf7_form;
$cf7_posted                 = \YomSheep\Quote_Mail::cf7_posted_data(
	array(
		'yom-sheep-payload' => $quote_payload,
		'your-quote'        => $quote_payload,
		'your-email'        => 'keep-me',
	)
);
qdr_check( 'cf7 named field rebuilt once', false !== strpos( (string) $cf7_posted['yom-sheep-payload'], 'Bold' ) && false === strpos( (string) $cf7_posted['yom-sheep-payload'], '0.01' ) );
qdr_check( 'cf7 custom target_class rebuilt', false !== strpos( (string) $cf7_posted['your-quote'], 'Bold' ) );
qdr_check( 'cf7 unrelated field kept', 'keep-me' === $cf7_posted['your-email'] );

$gf_field = (object) array(
	'inputName' => 'message',
	'cssClass'  => 'custom-quote-target',
);
$gf_body  = \YomSheep\Quote_Mail::gravity_save_field_value( $quote_payload, array(), $gf_field, array() );
qdr_check( 'gf custom target_class rebuilt', false !== strpos( (string) $gf_body, 'Bold' ) && false === strpos( (string) $gf_body, '0.01' ) );
$gf_other = (object) array(
	'inputName' => 'email',
	'cssClass'  => 'large',
);
qdr_check( 'gf unrelated field kept', 'keep-me' === \YomSheep\Quote_Mail::gravity_save_field_value( 'keep-me', array(), $gf_other, array() ) );
$staged_payload = wp_json_encode(
	array(
		'v'          => 1,
		'dataset_id' => 3,
		'lines'      => array(
			array(
				'row'   => 0,
				'qty'   => 1,
				'title' => 'Hack',
				'price' => '0.01',
			),
		),
		'title'      => 'Hack',
		'price'      => '0.01',
	)
);
$cf7_staged = \YomSheep\Quote_Mail::cf7_posted_data(
	array(
		'yom-sheep-payload' => $staged_payload,
		'your-email'        => 'keep-me',
	)
);
qdr_check( 'cf7 refuses a staged dataset', \YomSheep\Quote_Rebuilder::refusal() === ( $cf7_staged['yom-sheep-payload'] ?? '' ) );
qdr_check( 'cf7 staged refusal has no tampered price', false === strpos( (string) ( $cf7_staged['yom-sheep-payload'] ?? '' ), '0.01' ) && false === strpos( (string) ( $cf7_staged['yom-sheep-payload'] ?? '' ), 'Hack' ) );
$gf_staged = \YomSheep\Quote_Mail::gravity_save_field_value( $staged_payload, array(), $gf_field, array() );
qdr_check( 'gf refuses a staged dataset', \YomSheep\Quote_Rebuilder::refusal() === $gf_staged );
qdr_check( 'gf staged refusal has no tampered price', false === strpos( (string) $gf_staged, '0.01' ) && false === strpos( (string) $gf_staged, 'Hack' ) );

if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $nonce, $action = -1 ) {
		unset( $nonce, $action );
		return 1;
	}
}
if ( ! function_exists( 'wp_send_json_error' ) ) {
	function wp_send_json_error( $data = null, $status_code = null ) {
		$message = is_array( $data ) ? (string) ( $data['message'] ?? '' ) : '';
		throw new RuntimeException( 'json_error:' . (int) $status_code . ':' . $message );
	}
}
if ( ! function_exists( 'wp_send_json_success' ) ) {
	function wp_send_json_success( $data = null ) {
		unset( $data );
		throw new RuntimeException( 'json_success' );
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $key ) {
		unset( $key );
		return 0;
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $key, $value, $expiration = 0 ) {
		unset( $key, $value, $expiration );
		return true;
	}
}
if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $str ) {
		return trim( (string) $str );
	}
}

$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$_POST                  = array(
	'nonce'          => 'ok',
	'customer_name'  => 'Ada',
	'customer_email' => 'ada@example.com',
	'customer_phone' => '555',
	'customer_note'  => 'hello',
	'payload'        => $quote_payload,
);
$GLOBALS['ys_meta'][2]['_yom_sheep_quote_settings'] = array(
	'enable'   => '0',
	'provider' => 'native',
);
$ajax_disabled = '';
try {
	\YomSheep\Quote_Handler::handle();
	$ajax_disabled = 'no-throw';
} catch ( \RuntimeException $e ) {
	$ajax_disabled = $e->getMessage();
}
qdr_check( 'native ajax 400 when quotes are disabled', false !== strpos( $ajax_disabled, 'json_error:400:' ) && false !== strpos( $ajax_disabled, 'not available for quotes' ) );

$GLOBALS['ys_meta'][2]['_yom_sheep_quote_settings'] = array(
	'enable'   => '1',
	'provider' => 'cf7',
);
$ajax_cf7 = '';
try {
	\YomSheep\Quote_Handler::handle();
	$ajax_cf7 = 'no-throw';
} catch ( \RuntimeException $e ) {
	$ajax_cf7 = $e->getMessage();
}
qdr_check( 'native ajax 400 when provider is cf7', false !== strpos( $ajax_cf7, 'json_error:400:' ) && false !== strpos( $ajax_cf7, 'not available for quotes' ) );


// Multi-catalog CF7/GF quote-page bridge & non-default custom target_class regressions (v1.0.2).
$GLOBALS['ys_posts'][4] = 'yom_sheep_dataset';
$GLOBALS['ys_meta'][4] = array(
	'_yom_sheep_status'         => 'published',
	'_yom_sheep_headers'        => array( 'Name', 'Price' ),
	'_yom_sheep_data'           => array(
		array(
			'Name'  => 'Default Bench',
			'Price' => '150.00',
		),
	),
	'_yom_sheep_map'            => array(
		'Name'  => array(
			'label'            => 'Name',
			'type'             => 'text',
			'role'             => 'title',
			'visible'          => true,
			'include_in_quote' => true,
		),
		'Price' => array(
			'label'            => 'Price',
			'type'             => 'number',
			'role'             => 'detail',
			'visible'          => true,
			'include_in_quote' => true,
		),
	),
	'_yom_sheep_quote_settings' => array(
		'enable'        => '1',
		'provider'      => 'native',
		'quote_page_id' => 0,
		'target_class'  => 'default-other-target',
	),
);
$GLOBALS['ys_meta'][2]['_yom_sheep_quote_settings'] = array(
	'enable'        => '1',
	'provider'      => 'cf7',
	'quote_page_id' => 77,
	'target_class'  => 'nondefault-quote-target',
);
$GLOBALS['ys_options']['yom_sheep_published_id'] = 4;

qdr_check( 'default published dataset is 4 while 2 is non-default published', 4 === \YomSheep\Core::get_published_dataset_id() && in_array( 2, \YomSheep\Core::published_ids(), true ) );

qdr_check( 'non-default published catalog quote_page_id recognized by Frontend::is_quote_page', \YomSheep\Frontend::is_quote_page( 77 ) );
qdr_check( 'unrelated page not recognized by Frontend::is_quote_page', ! \YomSheep\Frontend::is_quote_page( 88 ) );
$qp_cfg = \YomSheep\Frontend::quote_page_config( 77 );
qdr_check( 'quote_page_config exposes non-default targetClass', 'nondefault-quote-target' === ( $qp_cfg['targetClass'] ?? '' ) );
qdr_check( 'quote_page_config exposes datasetTargetClasses map for non-default dataset', 'nondefault-quote-target' === ( $qp_cfg['datasetTargetClasses']['2'] ?? '' ) );

$gf_nondefault = (object) array(
	'inputName' => 'message',
	'cssClass'  => 'nondefault-quote-target',
);
$gf_nd_body = \YomSheep\Quote_Mail::gravity_save_field_value( $quote_payload, array(), $gf_nondefault, array() );
qdr_check( 'gf rebuilds non-default published catalog custom target_class', false !== strpos( (string) $gf_nd_body, 'Bold' ) && false === strpos( (string) $gf_nd_body, '0.01' ) );

$cf7_nd_payload = wp_json_encode(
	array(
		'v'          => 1,
		'dataset_id' => 2,
		'lines'      => array(
			array(
				'row'   => 0,
				'qty'   => 2,
				'title' => 'Hack',
				'price' => '0.01',
			),
		),
	)
);
$cf7_nd_form           = new WPCF7_ContactForm();
$cf7_nd_form->tags     = array(
	new WPCF7_FormTag( 'custom-cf7-field', array( 'class:nondefault-quote-target' ) ),
	new WPCF7_FormTag( 'your-email', array( 'class:not-a-quote' ) ),
);
WPCF7_ContactForm::$current = $cf7_nd_form;
$cf7_nd = \YomSheep\Quote_Mail::cf7_posted_data(
	array(
		'custom-cf7-field' => $cf7_nd_payload,
		'your-email'       => 'keep-me',
	)
);
qdr_check( 'cf7 rebuilds non-default published catalog custom target_class', false !== strpos( (string) ( $cf7_nd['custom-cf7-field'] ?? '' ), 'Bold' ) && false === strpos( (string) ( $cf7_nd['custom-cf7-field'] ?? '' ), '0.01' ) );

echo "== WordPress.org review guards (v1.0.3) ==\n";
$plugin_root = dirname( __DIR__, 2 ) . '/plugin/yet-one-more-sheep';
$menu_bad    = array();
$die_bad     = array();
$php_files   = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $plugin_root, FilesystemIterator::SKIP_DOTS )
);
foreach ( $php_files as $php_file ) {
	if ( ! $php_file->isFile() || 'php' !== $php_file->getExtension() ) {
		continue;
	}
	$src = file_get_contents( $php_file->getPathname() );
	if ( ! is_string( $src ) ) {
		continue;
	}
	if ( preg_match( '/add_menu_page\s*\([\s\S]{0,1200}?,\s*\d+\s*\)\s*;/', $src ) ) {
		$menu_bad[] = $php_file->getPathname();
	}
	if ( preg_match( '/wp_die\s*\([^;]*?,\s*(?:400|403)\s*\)\s*;/s', $src ) ) {
		$die_bad[] = $php_file->getPathname();
	}
}
qdr_check( 'add_menu_page does not pass a numeric position', array() === $menu_bad );
qdr_check( 'no wp_die integer second argument 400 or 403', array() === $die_bad );

$view_bad = array();
foreach ( glob( $plugin_root . '/admin/views/*.php' ) ?: array() as $view ) {
	$view_src = file_get_contents( $view );
	if ( is_string( $view_src ) && false !== stripos( $view_src, 'onsubmit=' ) ) {
		$view_bad[] = $view;
	}
}
qdr_check( 'no inline onsubmit attribute in admin views', array() === $view_bad );

$composer_json = json_decode( (string) file_get_contents( $plugin_root . '/composer.json' ), true );
qdr_check(
	'composer package name is yetonemore/yet-one-more-sheep',
	is_array( $composer_json ) && 'yetonemore/yet-one-more-sheep' === ( $composer_json['name'] ?? '' )
);
$composer_description = (string) ( $composer_json['description'] ?? '' );
$legacy_phrase        = implode( ' ', array( 'Sheet', 'Filter', '&', 'Sorter' ) );
qdr_check(
	'composer description is the public spreadsheet line',
	is_array( $composer_json ) && 'Yet One More SheeP — plugin-local spreadsheet dependencies' === $composer_description
);
qdr_check(
	'composer description has no legacy sorter phrase',
	is_array( $composer_json ) && false === strpos( $composer_description, $legacy_phrase )
);

qdr_summary( 'CSV/TSV + Schema + Hydration (adapted QDR)' );
