<?php
/**
 * CLI tests for native CSV/TSV importer + schema JSON safety.
 * Run: php tests/php/test-csv-tsv-importer.php
 * Exit 0 on success.
 */

require_once __DIR__ . '/bootstrap-cli.php';

use YomSheep\Import\Csv_Tsv_Importer;
use YomSheep\Import\Import_Limits;
use YomSheep\Security\Schema;

$fail = 0;
function assert_true( $cond, $msg ) {
	global $fail;
	if ( ! $cond ) {
		echo "FAIL: $msg\n";
		$fail++;
	} else {
		echo "OK:   $msg\n";
	}
}

$fixtures = __DIR__ . '/../fixtures';
$imp      = new Csv_Tsv_Importer();

// CSV basic + quoted fields
$ds = $imp->import( $fixtures . '/sample.csv' );
assert_true( $ds->format === 'csv', 'format is csv' );
assert_true( $ds->column_count() === 4, '4 columns' );
assert_true( $ds->row_count() === 3, '3 data rows' );
assert_true( $ds->rows[0]['Name'] === 'Widget, Pro', 'quoted comma field' );
assert_true( $ds->rows[2]['Name'] === 'Quoted "Name"', 'escaped quotes' );

// TSV
$ds = $imp->import( $fixtures . '/sample.tsv' );
assert_true( $ds->format === 'tsv', 'format is tsv' );
assert_true( $ds->row_count() === 2, 'tsv 2 rows' );
assert_true( $ds->rows[0]['SKU'] === 'T1', 'tsv first sku' );

// BOM
$ds = $imp->import( $fixtures . '/sample-bom.csv' );
assert_true( $ds->headers[0] === 'SKU', 'BOM stripped from header' );
assert_true( $ds->rows[0]['Name'] === 'With BOM', 'BOM row ok' );

// Malicious label cell content is data text (not executed) — still stored as text
$ds = $imp->import( $fixtures . '/malicious-label.csv' );
$cell = $ds->rows[0]['Label'];
assert_true( strpos( $cell, '<script>' ) !== false || strpos( $cell, 'script' ) !== false, 'raw cell preserved as text payload' );

// Schema strips script from map labels
$map = Schema::sanitize_map(
	array(
		'SKU' => array(
			'label' => '</script><script>alert(1)</script>',
			'type'  => 'text',
			'role'  => 'title',
		),
	)
);
assert_true( strpos( $map['SKU']['label'], '<' ) === false, 'map label tags stripped' );
assert_true( strpos( $map['SKU']['label'], '>' ) === false, 'map label has no angle brackets' );
// Remaining plaintext (e.g. alert(1)) is OK — it is not executable HTML/JS context when escaped.

// JSON for script escapes tags
$json = Schema::json_for_script( array( 'x' => '</script><img onerror=alert(1)>' ) );
assert_true( strpos( $json, '</script>' ) === false, 'no raw </script> in JSON' );
assert_true( strpos( $json, '<\/' ) !== false || strpos( $json, '\\u003C' ) !== false || strpos( $json, '\u003C' ) !== false, 'script-safe encoding present' );

// Row limit
add_filter_stub(
	'yom_sheep_max_import_rows',
	function () {
		return 1;
	}
);
// Without WP filters, apply_filters is passthrough — test via reflection of limit constant path:
// Create a temp oversized CSV and temporarily monkey by writing many rows then catching.
$tmp = sys_get_temp_dir() . '/sfs-test-rows.csv';
$fh  = fopen( $tmp, 'wb' );
fwrite( $fh, "A,B\n" );
for ( $i = 0; $i < Import_Limits::DEFAULT_MAX_ROWS + 5; $i++ ) {
	fwrite( $fh, "r$i,v\n" );
}
fclose( $fh );
try {
	$imp->import( $tmp );
	assert_true( false, 'should throw on too many rows' );
} catch ( Exception $e ) {
	assert_true( strpos( $e->getMessage(), 'Too many rows' ) !== false, 'row limit enforced' );
}
@unlink( $tmp );

// Unsupported extension via router
$router = new \YomSheep\Import\Import_Router();
assert_true( $router->is_allowed_extension( 'csv' ), 'csv allowed' );
assert_true( ! $router->is_allowed_extension( 'php' ), 'php not allowed' );

if ( $fail > 0 ) {
	echo "\n$fail failure(s)\n";
	exit( 1 );
}
echo "\nAll tests passed.\n";
exit( 0 );

// Unused helper placeholder for future WP filter stubs.
function add_filter_stub( $tag, $cb ) {}
