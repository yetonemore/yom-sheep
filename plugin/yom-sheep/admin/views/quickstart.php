<?php
/**
 * Quick start tab.
 *
 * @package YomSheep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$yom_sheep_provider = 'none';
$yom_sheep_published_id = \YomSheep\Core::get_published_dataset_id();
if ( $yom_sheep_published_id > 0 ) {
	$yom_sheep_quote_raw = get_post_meta( $yom_sheep_published_id, '_yom_sheep_quote_settings', true );
	if ( is_string( $yom_sheep_quote_raw ) && '' !== $yom_sheep_quote_raw ) {
		$yom_sheep_quote_decoded = json_decode( $yom_sheep_quote_raw, true );
		$yom_sheep_quote_raw     = is_array( $yom_sheep_quote_decoded ) ? $yom_sheep_quote_decoded : array();
	}
	$yom_sheep_quote = \YomSheep\Security\Schema::sanitize_quote_settings( is_array( $yom_sheep_quote_raw ) ? $yom_sheep_quote_raw : array() );
	if ( '1' === $yom_sheep_quote['enable'] && in_array( $yom_sheep_quote['provider'], array( 'native', 'cf7', 'gf' ), true ) ) {
		$yom_sheep_provider = $yom_sheep_quote['provider'];
	} else {
		$yom_sheep_provider = 'off';
	}
}

$yom_sheep_wp_version = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '';
if ( ! preg_match( '/^[0-9A-Za-z._-]{1,32}$/', $yom_sheep_wp_version ) ) {
	$yom_sheep_wp_version = 'unknown';
}

$yom_sheep_theme_name = 'unknown';
if ( function_exists( 'wp_get_theme' ) ) {
	$yom_sheep_theme = wp_get_theme();
	$yom_sheep_name  = ( $yom_sheep_theme && method_exists( $yom_sheep_theme, 'get' ) ) ? $yom_sheep_theme->get( 'Name' ) : '';
	if ( is_string( $yom_sheep_name ) ) {
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			$yom_sheep_name = wp_strip_all_tags( $yom_sheep_name );
		}
		$yom_sheep_name = str_replace( array( "\r", "\n", "\t", '/', '\\', '@' ), ' ', $yom_sheep_name );
		$yom_sheep_name = trim( (string) preg_replace( '/\s+/', ' ', $yom_sheep_name ) );
		if ( function_exists( 'mb_substr' ) ) {
			$yom_sheep_name = mb_substr( $yom_sheep_name, 0, 80 );
		} else {
			$yom_sheep_name = substr( $yom_sheep_name, 0, 80 );
		}
		if ( '' !== $yom_sheep_name ) {
			$yom_sheep_theme_name = $yom_sheep_name;
		}
	}
}

$yom_sheep_system_info = implode(
	"\n",
	array(
		'Yet One More SheeP: ' . YOM_SHEEP_VERSION,
		'WordPress: ' . $yom_sheep_wp_version,
		'PHP: ' . PHP_VERSION,
		'ext-zip: ' . ( extension_loaded( 'zip' ) ? 'true' : 'false' ),
		'ext-xml: ' . ( extension_loaded( 'xml' ) ? 'true' : 'false' ),
		'Datasets stored: ' . (string) (int) \YomSheep\Core::count_datasets(),
		'Datasets published: ' . (string) count( \YomSheep\Core::published_ids() ),
		'Quote provider: ' . $yom_sheep_provider,
		'Theme: ' . $yom_sheep_theme_name,
	)
);
?>
<div class="yom-sheep-tab-content">
	<h2><?php echo esc_html__( 'Quick start', 'yom-sheep' ); ?></h2>
	<ol>
		<li><?php echo esc_html__( 'Import a spreadsheet on the Import tab. Free stores up to 3 datasets. A new import is Staged.', 'yom-sheep' ); ?></li>
		<li><?php echo esc_html__( 'Configure the columns, then set one dataset to Published. Staged datasets stay private. At most one dataset is Published.', 'yom-sheep' ); ?></li>
		<li><?php echo esc_html__( 'Place the catalog with the shortcode or the Yet One More SheeP Catalog block.', 'yom-sheep' ); ?></li>
	</ol>
	<h3><?php echo esc_html__( 'Shortcode', 'yom-sheep' ); ?></h3>
	<p><code>[yom_sheep]</code> <?php echo esc_html__( 'shows the Published dataset.', 'yom-sheep' ); ?></p>
	<p><code>[yom_sheep id="123"]</code> <?php echo esc_html__( 'shows that dataset only when its status is Published. Older tags [nyu_sfs], [nyu_sfs_grid], and [nyu_sfs_table] still work.', 'yom-sheep' ); ?></p>
	<h3><?php echo esc_html__( 'Gutenberg block', 'yom-sheep' ); ?></h3>
	<p><?php echo esc_html__( 'Insert the Yet One More SheeP Catalog block. Dataset ID 0 uses the Published dataset. Layout and full-bleed controls are optional overrides.', 'yom-sheep' ); ?></p>
	<h3><?php echo esc_html__( 'Native quote', 'yom-sheep' ); ?></h3>
	<p><?php echo esc_html__( 'In Configure, enable quotes and choose Native email form. The catalog opens a request form. WordPress emails the recipient you set, or the site admin when that address is empty. A nonce, an empty honeypot, and a limit of 5 requests per IP every 10 minutes protect the form.', 'yom-sheep' ); ?></p>
	<h3><?php echo esc_html__( 'Contact Form 7', 'yom-sheep' ); ?></h3>
	<p><?php echo esc_html__( 'Choose the Contact Form 7 provider and select the page that contains the form. Add a field named yom-sheep-payload, or give it the target class yom-sheep-quote-data. The plugin replaces that field with a quote rebuilt from the Published dataset.', 'yom-sheep' ); ?></p>
	<h3><?php echo esc_html__( 'Gravity Forms', 'yom-sheep' ); ?></h3>
	<p><?php echo esc_html__( 'Choose the Gravity Forms provider and select the page that contains the form. Set the field input name to yom_sheep_quote_payload, or add the target class. Legacy field names from the alpha plugin are still accepted.', 'yom-sheep' ); ?></p>

	<h3><?php echo esc_html__( 'Copy system info', 'yom-sheep' ); ?></h3>
	<p><?php echo esc_html__( 'Copy this summary when you ask for support. It lists versions, extension flags, dataset counts, the quote provider, and the theme name. It does not include paths, secrets, or email addresses.', 'yom-sheep' ); ?></p>
	<p>
		<label class="screen-reader-text" for="ys-admin-system-info"><?php echo esc_html__( 'System info', 'yom-sheep' ); ?></label>
		<textarea id="ys-admin-system-info" class="large-text code" rows="10" readonly="readonly"><?php echo esc_textarea( $yom_sheep_system_info ); ?></textarea>
	</p>
	<p>
		<button type="button" class="button" id="ys-admin-copy-system-info"><?php echo esc_html__( 'Copy system info', 'yom-sheep' ); ?></button>
		<span id="ys-admin-copy-system-info-status" role="status" data-copied="<?php echo esc_attr__( 'Copied.', 'yom-sheep' ); ?>" data-failed="<?php echo esc_attr__( 'Select the summary and copy it manually.', 'yom-sheep' ); ?>"></span>
	</p>
	<p>
		<a href="<?php echo esc_url( 'https://yetonemore.com/yom-sheep/' ); ?>"><?php echo esc_html__( 'Documentation', 'yom-sheep' ); ?></a>
		|
		<a href="<?php echo esc_url( 'https://wordpress.org/support/plugin/yom-sheep/' ); ?>"><?php echo esc_html__( 'Support forum', 'yom-sheep' ); ?></a>
	</p>
</div>
