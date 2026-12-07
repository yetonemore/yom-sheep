<?php
/**
 * Run inside WP via: wp eval-file tests/php/wp-smoke-import.php
 * Or docker: wp eval-file /tmp/wp-smoke-import.php --allow-root
 */

$user = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
if ( $user ) {
	wp_set_current_user( $user[0]->ID );
}

$router = new YomSheep\Import\Import_Router();
foreach ( array( '/tmp/sample.csv', '/tmp/sample.tsv', '/tmp/sample.xlsx', '/tmp/sample.ods' ) as $path ) {
	if ( ! file_exists( $path ) ) {
		echo "skip missing $path\n";
		continue;
	}
	$imp    = $router->for_path( $path );
	$sheets = $imp->list_sheets( $path );
	$sheet  = $sheets[0] ?? null;
	$ds     = $imp->import( $path, $sheet );
	$post_id = wp_insert_post(
		array(
			'post_title'  => 'Test ' . basename( $path ),
			'post_type'   => 'yom_sheep_dataset',
			'post_status' => 'private',
		)
	);
	update_post_meta( $post_id, '_yom_sheep_data', $ds->rows );
	update_post_meta( $post_id, '_yom_sheep_headers', $ds->headers );
	echo basename( $path ) . " post=$post_id rows=" . $ds->row_count() . ' format=' . $ds->format . "\n";
}

$map  = YomSheep\Security\Schema::sanitize_map(
	array(
		'A' => array(
			'label' => '</script><img src=x onerror=alert(1)>',
			'type'  => 'text',
			'role'  => 'title',
		),
	)
);
$json = YomSheep\Security\Schema::json_for_script( array( 'label' => $map['A']['label'] ) );
echo 'label=' . $map['A']['label'] . "\n";
echo 'json_has_raw_script=' . ( strpos( $json, '</script>' ) !== false ? 'YES-BAD' : 'no' ) . "\n";
echo 'manage_cap=' . YomSheep\Security\Schema::manage_cap() . "\n";
echo 'current_can=' . ( current_user_can( 'manage_options' ) ? 'yes' : 'no' ) . "\n";

$src = file_get_contents( YOM_SHEEP_PATH . 'sheet-filter-sorter.php' );
echo 'abspath_vendor_load=' . ( preg_match( '/file_exists\s*\(\s*ABSPATH\s*\.\s*[\'"]vendor/', $src ) ? 'YES-BAD' : 'no' ) . "\n";
echo "smoke_ok\n";
