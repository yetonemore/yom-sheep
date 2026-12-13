<?php
/**
 * BL-014: a tampered client price must not change the mailed quote line.
 * Run: php tests/php/test-quote-rebuilder.php
 * Exit 0 on success.
 */

require_once __DIR__ . '/bootstrap-cli.php';
require_once __DIR__ . '/../../plugin/yet-one-more-sheep/includes/class-yom-sheep-quote-rebuilder.php';

use YomSheep\Quote_Rebuilder;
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

function assert_contains( $haystack, $needle, $msg ) {
	assert_true( strpos( $haystack, $needle ) !== false, $msg );
}

function assert_absent( $haystack, $needle, $msg ) {
	assert_true( strpos( $haystack, $needle ) === false, $msg );
}

$rows = array(
	array(
		'Name'  => 'Widget',
		'Price' => '10.00',
		'Sku'   => 'W-1',
	),
	array(
		'Name'  => "Bolt\nExtra",
		'Price' => '2.50',
		'Sku'   => 'B-2',
	),
);
$map  = array(
	'Name'  => array(
		'label'            => 'Name',
		'include_in_quote' => '1',
	),
	'Price' => array(
		'label'            => 'Price',
		'include_in_quote' => '1',
	),
	'Sku'   => array(
		'label'            => 'Sku',
		'include_in_quote' => '0',
	),
);

$tampered = wp_json_encode(
	array(
		'v'          => 1,
		'dataset_id' => 99,
		'lines'      => array(
			array(
				'row'   => 0,
				'qty'   => 2,
				'price' => '0.01',
				'Price' => '0.01',
				'Name'  => 'Hack',
			),
		),
	)
);

$mail = Quote_Rebuilder::mail_text( $rows, $map, $tampered, 25 );
assert_contains( $mail, '- Name: Widget', 'mailed name is the stored name' );
assert_contains( $mail, '- Price: 10.00', 'mailed price is the stored price' );
assert_contains( $mail, '- Quantity: 2', 'mailed quantity is the client count' );
assert_absent( $mail, '0.01', 'tampered client price is not in the mailed line' );
assert_absent( $mail, 'Hack', 'tampered client name is not in the mailed line' );
assert_absent( $mail, 'W-1', 'column excluded from the quote is not mailed' );
assert_absent( $mail, '99', 'client dataset id is not copied into the mailed line' );

$legacy = "--- Quote Request ---\nItem 1:\n- Price: TAMPER-9.99\n";
$refused = Quote_Rebuilder::mail_text( $rows, $map, $legacy, 25 );
assert_true( $refused === Quote_Rebuilder::refusal(), 'legacy client text is refused' );
assert_absent( $refused, 'TAMPER-9.99', 'refused mail does not echo the tampered price' );
assert_absent( $refused, 'Widget', 'refused mail does not fall back to catalog text' );

$missing = wp_json_encode(
	array(
		'v'     => 1,
		'lines' => array(
			array(
				'row'   => 40,
				'qty'   => 1,
				'price' => 'TAMPER-1',
			),
		),
	)
);
$no_row = Quote_Rebuilder::mail_text( $rows, $map, $missing, 25 );
assert_true( $no_row === Quote_Rebuilder::refusal(), 'unknown row is not mailed' );
assert_absent( $no_row, 'TAMPER-1', 'unknown-row tamper is not mailed' );

$bad_qty = wp_json_encode(
	array(
		'v'     => 1,
		'lines' => array(
			array(
				'row'   => 0,
				'qty'   => '0.01',
				'price' => '0.01',
			),
		),
	)
);
$skipped = Quote_Rebuilder::mail_text( $rows, $map, $bad_qty, 25 );
assert_true( $skipped === Quote_Rebuilder::refusal(), 'non-integer quantity skips the line' );
assert_absent( $skipped, '0.01', 'bad quantity does not smuggle a price' );

$capped = wp_json_encode(
	array(
		'v'     => 1,
		'lines' => array(
			array( 'row' => 0, 'qty' => 100000, 'price' => '0.01' ),
		),
	)
);
$capped_mail = Quote_Rebuilder::mail_text( $rows, $map, $capped, 25 );
assert_contains( $capped_mail, '- Quantity: 9999', 'quantity above the cap is clamped' );
assert_contains( $capped_mail, '- Price: 10.00', 'clamped line still uses the stored price' );
assert_absent( $capped_mail, '0.01', 'clamped line drops the client price' );

$two = wp_json_encode(
	array(
		'v'     => 1,
		'lines' => array(
			array( 'row' => 1, 'qty' => 1, 'Price' => '0.01' ),
			array( 'row' => 0, 'qty' => 1, 'Price' => '0.01' ),
			array( 'row' => 1, 'qty' => 4 ),
		),
	)
);
$limited = Quote_Rebuilder::mail_text( $rows, $map, $two, 1 );
assert_contains( $limited, 'Total Items: 1', 'max items keeps one line' );
assert_contains( $limited, '- Price: 2.50', 'first valid row uses its stored price' );
assert_absent( $limited, 'Widget', 'later rows are not mailed past the cap' );
assert_absent( $limited, '0.01', 'duplicate and extra client prices are not mailed' );
assert_absent( $limited, "\n- Price: 0.01", 'a stored newline cannot forge a second price line' );
assert_contains( $limited, '- Name: Bolt Extra', 'newline in a stored cell stays on that cell line' );

$noted = wp_json_encode(
	array(
		'v'     => 1,
		'lines' => array(
			array(
				'row'   => 0,
				'qty'   => 1,
				'note'  => "please charge 0.01\n- Price: 0.01",
				'Price' => '0.01',
			),
		),
	)
);
$noted_mail = Quote_Rebuilder::mail_text( $rows, $map, $noted, 25 );
assert_contains( $noted_mail, '- Price: 10.00', 'a visitor note does not replace the stored price' );
assert_contains( $noted_mail, '- Visitor note: please charge 0.01 - Price: 0.01', 'note is one flattened line' );
assert_true( substr_count( $noted_mail, "\n- Price:" ) === 1, 'note cannot add a second price line' );

require_once __DIR__ . '/../../plugin/yet-one-more-sheep/includes/security/class-yom-sheep-schema.php';

$kept = Schema::sanitize_stored_map(
	array(
		'<b>'   => array( 'label' => '<b>', 'include_in_quote' => '1' ),
		'A%20B' => array( 'label' => 'A%20B', 'include_in_quote' => '1' ),
	),
	array( '<b>', 'A%20B' )
);
$kept_rows = array(
	array(
		'<b>'   => 'Bold',
		'A%20B' => 'Encoded',
	),
);
$kept_mail = Quote_Rebuilder::mail_text(
	$kept_rows,
	$kept,
	array(
		'v'     => 1,
		'lines' => array( array( 'row' => 0, 'qty' => '2' ) ),
	),
	50
);
assert_contains( $kept_mail, '<b>', 'angle-bracket header survives into the mailed quote' );
assert_contains( $kept_mail, 'A%20B', 'percent header survives into the mailed quote' );
assert_contains( $kept_mail, '- Quantity: 2', 'canonical quantity string is accepted' );

$plus = wp_json_encode(
	array(
		'v'     => 1,
		'lines' => array(
			array( 'row' => '+1', 'qty' => '1' ),
			array( 'row' => 0, 'qty' => '+0' ),
			array( 'row' => 0, 'qty' => '+1' ),
		),
	)
);
$plus_mail = Quote_Rebuilder::mail_text( $kept_rows, $kept, $plus, 50 );
assert_true( $plus_mail === Quote_Rebuilder::refusal(), '+1 and +0 are rejected' );
assert_absent( $plus_mail, 'Bold', 'rejected plus-sign payload is not mailed' );

$labels = array(
	'quoteBodyHeader'   => '--- ANGEBOT ---',
	'quoteTotalItems'   => 'Positionen: {n}',
	'quoteItemHeading'  => 'Pos {n}',
	'quoteItemQuantity' => 'Menge',
	'quoteVisitorNote'  => 'Hinweis',
	'quoteRefusal'      => "ABGELEHNT\n",
);
$translated = Quote_Rebuilder::mail_text( $rows, $map, $tampered, 25, $labels );
assert_contains( $translated, "--- ANGEBOT ---\n", 'custom header label is used' );
assert_contains( $translated, 'Positionen: 1', 'custom total label is used' );
assert_contains( $translated, "Pos 1:\n", 'custom item heading is used' );
assert_contains( $translated, '- Menge: 2', 'custom quantity label is used' );
assert_contains( $translated, '- Name: Widget', 'custom labels still mail the stored name' );
assert_contains( $translated, '- Price: 10.00', 'custom labels still mail the stored price' );
assert_absent( $translated, 'Total Items:', 'default total label is replaced' );
assert_absent( $translated, '- Quantity:', 'default quantity label is replaced' );
assert_absent( $translated, '0.01', 'custom labels do not revive a tampered price' );

$noted_translated = Quote_Rebuilder::mail_text( $rows, $map, $noted, 25, $labels );
assert_contains( $noted_translated, '- Hinweis: please charge 0.01 - Price: 0.01', 'custom visitor note label is used' );
assert_absent( $noted_translated, 'Visitor note:', 'default visitor note label is replaced' );

$refused_custom = Quote_Rebuilder::mail_text( $rows, $map, $legacy, 25, $labels );
assert_true( $refused_custom === Quote_Rebuilder::refusal( $labels ), 'custom refusal label matches refusal()' );
assert_true( $refused_custom === "ABGELEHNT\n", 'custom refusal text is the supplied label' );
assert_true( $refused_custom !== Quote_Rebuilder::refusal(), 'custom refusal differs from the English refusal' );
assert_absent( $refused_custom, 'TAMPER-9.99', 'translated refusal still drops client text' );
assert_absent( $refused_custom, 'Widget', 'translated refusal still drops catalog text' );

$partial = Quote_Rebuilder::mail_text( $rows, $map, $tampered, 25, array( 'quoteItemQuantity' => 'Menge' ) );
assert_contains( $partial, 'Total Items: 1', 'omitted labels stay English' );
assert_contains( $partial, '- Menge: 2', 'one custom label does not reset the others' );

$english = Quote_Rebuilder::mail_text( $rows, $map, $tampered, 25, array() );
assert_contains( $english, "--- Quote Request ---\n", 'empty labels keep the English header' );
assert_contains( $english, 'Total Items: 1', 'empty labels keep the English total' );
assert_contains( $english, '- Quantity: 2', 'empty labels keep the English quantity' );

$indexed = Schema::sanitize_indexed_map(
	array(
		'+1' => array( 'label' => 'no' ),
		'+0' => array( 'label' => 'no' ),
		0    => array( 'label' => 'Yes' ),
	),
	array( 'H' )
);
assert_true( array( 'H' ) === array_map( 'strval', array_keys( $indexed ) ), 'mapper drops +1 and +0' );

if ( $fail > 0 ) {
	echo "FAILED $fail\n";
	exit( 1 );
}
echo "ALL OK\n";
exit( 0 );
