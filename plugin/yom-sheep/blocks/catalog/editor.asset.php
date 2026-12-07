<?php
/**
 * Dependencies for the zero-build catalog editor script.
 *
 * @package YomSheep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array(
		'wp-blocks',
		'wp-element',
		'wp-i18n',
		'wp-block-editor',
		'wp-components',
		'wp-server-side-render',
	),
	'version'      => '1.0.0',
);
