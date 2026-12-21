<?php
/**
 * Active-plugin lines in the Quick start summary stay names and versions only.
 * Run: php tests/php/test-system-info.php
 * Exit 0 on success.
 */

define( 'ABSPATH', __DIR__ . '/../../' );

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	/**
	 * @param string $string Raw text.
	 * @return string
	 */
	function wp_strip_all_tags( $string ) {
		return trim( strip_tags( (string) $string ) );
	}
}

require_once __DIR__ . '/../../plugin/yet-one-more-sheep/includes/class-yom-sheep-system-info.php';

use YomSheep\System_Info;

$fail = 0;

/**
 * @param bool   $cond Condition.
 * @param string $msg  Label.
 */
function assert_true( $cond, $msg ) {
	global $fail;
	if ( ! $cond ) {
		echo "FAIL: $msg\n";
		$fail++;
		return;
	}
	echo "OK:   $msg\n";
}

$plugins = array(
	array(
		'name'    => 'Hello Dolly',
		'version' => '1.7.2',
		'file'    => 'hello.php',
	),
	array(
		'name'    => 'Yet One More SheeP',
		'version' => '1.0.2',
		'file'    => 'yet-one-more-sheep/yet-one-more-sheep.php',
	),
	array(
		'name'    => 'Akismet Anti-spam',
		'version' => '5.3',
		'file'    => 'akismet/akismet.php',
	),
	array(
		'name'    => '',
		'version' => '1.2.3',
		'file'    => 'custom-folder/custom-plugin.php',
	),
	array(
		'name'    => 'Leak admin@example.com',
		'version' => '2.0',
		'file'    => 'leak/leak.php',
	),
	array(
		'name'    => 'See https://secret.example/key',
		'version' => '9',
		'file'    => 'see/see.php',
	),
	array(
		'name'    => 'Path /var/www/html/wp-content/plugins/x',
		'version' => '1',
		'file'    => 'x/x.php',
	),
	array(
		'name'    => 'Broken Version',
		'version' => 'sk-live-secret',
		'file'    => 'broken/broken.php',
	),
	array(
		'name'    => 'token=abc123',
		'version' => '1.0',
		'file'    => 'tok/tok.php',
	),
);

$text = System_Info::format_active_plugins( $plugins );
assert_true( str_starts_with( $text, "Active plugins:\n" ), 'plugin block has a heading' );
assert_true( false !== strpos( $text, '  - Akismet Anti-spam (5.3)' ), 'named plugin keeps its version' );
assert_true( false !== strpos( $text, '  - Hello Dolly (1.7.2)' ), 'hello dolly is listed' );
assert_true( false !== strpos( $text, '  - Yet One More SheeP (1.0.2)' ), 'this plugin is listed' );
assert_true( false !== strpos( $text, '  - custom-plugin (1.2.3)' ), 'missing name uses the basename only' );
assert_true( false !== strpos( $text, '  - leak (2.0)' ), 'an address in the name falls back to the basename' );
assert_true( false !== strpos( $text, '  - see (9)' ), 'a URL in the name falls back to the basename' );
assert_true( false !== strpos( $text, '  - x (1)' ), 'a path in the name falls back to the basename' );
assert_true( false !== strpos( $text, '  - Broken Version' . "\n" ) || str_ends_with( $text, '  - Broken Version' ), 'a non-version string is omitted' );
assert_true( false === strpos( $text, 'token=abc123' ), 'a secret-shaped name is omitted' );
assert_true( false === strpos( $text, 'tok.php' ) && false === strpos( $text, 'tok/tok' ), 'the secret-shaped entry does not leak its file' );

$forbidden = array(
	'akismet/akismet.php',
	'yet-one-more-sheep/yet-one-more-sheep.php',
	'custom-folder',
	'hello.php',
	'admin@example.com',
	'https://',
	'http://',
	'/var/www',
	'wp-content',
	'sk-live-secret',
	'@',
);
foreach ( $forbidden as $needle ) {
	assert_true( false === strpos( $text, $needle ), 'plugin block omits ' . $needle );
}

$akismet = strpos( $text, 'Akismet Anti-spam' );
$custom  = strpos( $text, 'custom-plugin' );
$hello   = strpos( $text, 'Hello Dolly' );
$sheep   = strpos( $text, 'Yet One More SheeP' );
assert_true( false !== $akismet && false !== $custom && false !== $hello && $akismet < $custom && $custom < $hello && $hello < $sheep, 'names sort alphabetically without case' );

$empty = System_Info::format_active_plugins( array() );
assert_true( 'Active plugins: none' === $empty, 'no active plugins is an explicit empty line' );

$summary = System_Info::format_summary(
	array(
		'version'       => '1.0.2',
		'wordpress'     => '7.2',
		'php'           => '8.3.37',
		'ext_zip'       => true,
		'ext_xml'       => false,
		'stored'        => 2,
		'published'     => 1,
		'provider'      => 'native',
		'theme'         => 'Ipsum',
		'theme_version' => '1.4',
	),
	array(
		array(
			'name'    => 'Yet One More SheeP',
			'version' => '1.0.2',
			'file'    => 'yet-one-more-sheep/yet-one-more-sheep.php',
		),
	)
);
$expected_head = array(
	'Yet One More SheeP: 1.0.2',
	'WordPress: 7.2',
	'PHP: 8.3.37',
	'ext-zip: true',
	'ext-xml: false',
	'Datasets stored: 2',
	'Datasets published: 1',
	'Quote provider: native',
	'Theme: Ipsum 1.4',
);
foreach ( $expected_head as $line ) {
	assert_true( false !== strpos( $summary, $line ), 'summary keeps ' . $line );
}
assert_true( false === strpos( $summary, 'yet-one-more-sheep/yet-one-more-sheep.php' ), 'summary does not print the plugin file' );
$theme_only = System_Info::format_summary(
	array(
		'theme'         => 'Ipsum',
		'theme_version' => 'not a version',
	),
	array()
);
assert_true( false !== strpos( $theme_only, 'Theme: Ipsum' ), 'theme name stays when the version is not a version' );
assert_true( false === strpos( $theme_only, 'not a version' ), 'a theme version that is not a version is left off' );

assert_true( 'unknown' === System_Info::theme_label( '' ), 'an empty theme name stays unknown' );
assert_true( 'Northwind secret' === System_Info::theme_label( "Northwind\n/secret@" ), 'theme cleanup collapses newlines, slashes, and @' );
$local_at = System_Info::format_active_plugins(
	array(
		array(
			'name'    => 'admin@localhost',
			'version' => '1.0.0',
			'file'    => 'local-mail/local-mail.php',
		),
		array(
			'name'    => 'Slack @team',
			'version' => '2.0',
			'file'    => 'slack-team/slack-team.php',
		),
	)
);
assert_true( false === strpos( $local_at, '@' ), 'admin@localhost and Slack @team do not leak @' );
assert_true( false !== strpos( $local_at, 'local-mail' ), 'a local address falls back to the basename' );
assert_true( false !== strpos( $local_at, 'slack-team' ), 'a bare @ mention falls back to the basename' );
$theme_ip = System_Info::theme_label( 'Ipsum 10.9.8.7' );
assert_true( false === strpos( $theme_ip, '10.9.8.7' ), 'theme label redacts an IPv4 address' );
assert_true( false !== strpos( $theme_ip, 'Ipsum' ), 'theme label keeps the words around an IPv4 address' );
assert_true( 'unknown' === System_Info::theme_label( 'api_key=supersecret' ), 'theme label rejects a secret-shaped name' );
assert_true( 'unknown' === System_Info::theme_label( str_repeat( 'ab', 16 ) ), 'theme label rejects a 32-hex token' );

$multi_provider = System_Info::format_summary(
	array(
		'version'  => '1.0.2',
		'provider' => 'native, cf7, evil@secret',
	),
	array()
);
assert_true( false !== strpos( $multi_provider, 'Quote provider: cf7, native' ), 'multi-catalog active providers sort and drop untrusted tokens' );
assert_true( false === strpos( $multi_provider, 'evil@secret' ), 'untrusted provider token is not leaked' );

echo "\n" . ( 0 === $fail ? 'passed' : 'failed' ) . ": $fail failures\n";
exit( 0 === $fail ? 0 : 1 );
