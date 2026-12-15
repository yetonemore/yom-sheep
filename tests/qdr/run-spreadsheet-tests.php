<?php
/**
 * XLSX/ODS importer tests against the scoped PhpSpreadsheet build.
 *
 * Resolves a vendor autoload in this order:
 *   1. First argument: extracted plugin directory, or a vendor/autoload.php path
 *   2. YOM_SHEEP_AUTOLOAD
 *   3. dist/stage/yet-one-more-sheep/vendor/autoload.php (after bin/build-plugin-zip.sh)
 *   4. plugin/yet-one-more-sheep/vendor/autoload.php
 *
 * The autoload must provide YomSheep\Vendor\PhpOffice\PhpSpreadsheet\IOFactory
 * and must not load the global PhpOffice\ name.
 *
 *   php tests/qdr/run-spreadsheet-tests.php
 *   php tests/qdr/run-spreadsheet-tests.php /tmp/yom-sheep-zip-verify/yom-sheep
 */

require __DIR__ . '/bootstrap.php';

$autoload = '';
if ( isset( $argv[1] ) && is_string( $argv[1] ) && $argv[1] !== '' ) {
	$arg = $argv[1];
	if ( is_dir( $arg ) ) {
		$autoload = rtrim( $arg, '/' ) . '/vendor/autoload.php';
	} else {
		$autoload = $arg;
	}
}
$env_autoload = getenv( 'YOM_SHEEP_AUTOLOAD' );
if ( $autoload === '' && is_string( $env_autoload ) && $env_autoload !== '' ) {
	$autoload = $env_autoload;
}
if ( $autoload === '' ) {
	$candidates = array(
		dirname( __DIR__, 2 ) . '/dist/stage/yet-one-more-sheep/vendor/autoload.php',
		dirname( __DIR__, 2 ) . '/plugin/yet-one-more-sheep/vendor/autoload.php',
	);
	foreach ( $candidates as $candidate ) {
		if ( is_file( $candidate ) ) {
			$autoload = $candidate;
			break;
		}
	}
}
if ( $autoload === '' || ! is_file( $autoload ) ) {
	echo "SKIP: scoped vendor autoload not found (build the ZIP or pass an extracted plugin path)\n";
	exit( 2 );
}
require $autoload;

$scoped_io = 'YomSheep\\Vendor\\PhpOffice\\PhpSpreadsheet\\IOFactory';
qdr_check( 'scoped IOFactory autoloads from ' . $autoload, class_exists( $scoped_io ) );
qdr_check( 'scoped ZipStream class autoloads', class_exists( 'YomSheep\\Vendor\\ZipStream\\ZipStream' ) );
qdr_check( 'scoped ZipStream OperationMode enum autoloads', enum_exists( 'YomSheep\\Vendor\\ZipStream\\OperationMode' ) );
qdr_check( 'global PhpOffice IOFactory is not aliased', ! class_exists( 'PhpOffice\\PhpSpreadsheet\\IOFactory', false ) && ! class_exists( 'PhpOffice\\PhpSpreadsheet\\IOFactory' ) );
if ( ! class_exists( $scoped_io ) ) {
	fwrite( STDERR, "Scoped PhpSpreadsheet is not available from $autoload\n" );
	qdr_summary( 'XLSX/ODS (adapted QDR)' );
}

$spreadsheet_class = 'YomSheep\\Vendor\\PhpOffice\\PhpSpreadsheet\\Spreadsheet';
$xlsx_writer       = 'YomSheep\\Vendor\\PhpOffice\\PhpSpreadsheet\\Writer\\Xlsx';
$ods_writer        = 'YomSheep\\Vendor\\PhpOffice\\PhpSpreadsheet\\Writer\\Ods';

use YomSheep\Import\Spreadsheet_Importer;
use YomSheep\Security\Schema;

// Hermetic fixtures: write into a disposable temp directory so tracked sample.xlsx/ods stay clean.
$dir = sys_get_temp_dir() . '/sfs-qdr-ss-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) );
if ( ! mkdir( $dir, 0700, true ) && ! is_dir( $dir ) ) {
	fwrite( STDERR, "Could not create temp fixture dir\n" );
	exit( 1 );
}
register_shutdown_function(
	static function () use ( $dir ) {
		foreach ( glob( $dir . '/*' ) ?: array() as $f ) {
			@unlink( $f );
		}
		@rmdir( $dir );
	}
);

echo "== Fixture generation (scoped PhpSpreadsheet, temp dir) ==\n";
$ss = new $spreadsheet_class();
$sheet = $ss->getActiveSheet();
$sheet->setTitle( 'Inventory' );
$sheet->fromArray(
	array(
		array( 'SKU', 'Name', 'Price', 'Qty' ),
		array( 'A-1', 'Alpha Widget', 9.99, 14.0 ),
		array( 'A-2', 'Beta "Deluxe"', 25, 3 ),
		array( 'A-3', '<script>alert(1)</script>', 1, 0 ),
	),
	null,
	'A1'
);
$sheet2 = $ss->createSheet();
$sheet2->setTitle( 'Notes' );
$sheet2->fromArray( array( array( 'Note' ), array( 'secondary sheet' ) ), null, 'A1' );
( new $xlsx_writer( $ss ) )->save( $dir . '/sample.xlsx' );
( new $ods_writer( $ss ) )->save( $dir . '/sample.ods' );
$ss->disconnectWorksheets();
qdr_check( 'xlsx fixture written', is_file( $dir . '/sample.xlsx' ) );
qdr_check( 'ods fixture written', is_file( $dir . '/sample.ods' ) );
qdr_check( 'temp dir is not tracked fixtures/', 0 !== strpos( $dir, __DIR__ . '/fixtures' ) );

$imp = new Spreadsheet_Importer();

echo "== Sheet listing ==\n";
qdr_check( 'xlsx sheets listed', $imp->list_sheets( $dir . '/sample.xlsx' ) === array( 'Inventory', 'Notes' ) );
qdr_check( 'ods sheets listed', $imp->list_sheets( $dir . '/sample.ods' ) === array( 'Inventory', 'Notes' ) );

echo "== XLSX read ==\n";
$d = $imp->import( $dir . '/sample.xlsx', 'Inventory' );
qdr_check( 'headers', $d->headers === array( 'SKU', 'Name', 'Price', 'Qty' ) );
qdr_check( 'row count', 3 === $d->row_count() );
qdr_check( 'float cell kept', '9.99' === $d->rows[0]['Price'] );
qdr_check( 'integer float normalized', '14' === $d->rows[0]['Qty'] );
qdr_check( 'quoted cell preserved', 'Beta "Deluxe"' === $d->rows[1]['Name'] );
$notes = $imp->import( $dir . '/sample.xlsx', 'Notes' );
qdr_check( 'secondary sheet readable', 'secondary sheet' === $notes->rows[0]['Note'] );

echo "== ODS read ==\n";
$d = $imp->import( $dir . '/sample.ods', 'Inventory' );
qdr_check( 'ods headers', $d->headers === array( 'SKU', 'Name', 'Price', 'Qty' ) );
qdr_check( 'ods rows', 3 === $d->row_count() );

echo "== Tracked tests/fixtures samples ==\n";
$tracked_xlsx = dirname( __DIR__ ) . '/fixtures/sample.xlsx';
$tracked_ods  = dirname( __DIR__ ) . '/fixtures/sample.ods';
$tracked_x    = $imp->import( $tracked_xlsx );
$tracked_o    = $imp->import( $tracked_ods );
qdr_check( 'tracked xlsx imports', $tracked_x->row_count() > 0 && count( $tracked_x->headers ) > 0 );
qdr_check( 'tracked ods imports', $tracked_o->row_count() > 0 && count( $tracked_o->headers ) > 0 );
qdr_check( 'tracked xlsx and ods share headers', $tracked_x->headers === $tracked_o->headers );

echo "== Failures ==\n";
qdr_expect_exception(
	'unknown sheet rejected',
	function () use ( $imp, $dir ) {
		$imp->import( $dir . '/sample.xlsx', 'Nope' );
	}
);
qdr_expect_exception(
	'missing file rejected',
	function () use ( $imp ) {
		$imp->import( __DIR__ . '/fixtures/missing.xlsx', 'X' );
	}
);
qdr_with_filter(
	'yom_sheep_max_import_rows',
	function () {
		return 1;
	},
	function () use ( $imp, $dir ) {
		qdr_expect_exception(
			'row limit enforced',
			function () use ( $imp, $dir ) {
				$imp->import( $dir . '/sample.xlsx', 'Inventory' );
			}
		);
	}
);

echo "== Malicious cells stay data ==\n";
$d = $imp->import( $dir . '/sample.xlsx', 'Inventory' );
$payload = Schema::json_for_script( $d->to_array() );
qdr_check( 'no literal </script> after hydration encode', false === stripos( $payload, '</script>' ) );

qdr_summary( 'XLSX/ODS (adapted QDR)' );
