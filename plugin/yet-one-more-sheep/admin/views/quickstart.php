<?php
/**
 * Quick start tab.
 *
 * @package YomSheep
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$yom_sheep_provider      = 'none';
$yom_sheep_published_ids = \YomSheep\Core::published_ids();
if ( ! empty( $yom_sheep_published_ids ) ) {
	$yom_sheep_active_providers = array();
	foreach ( $yom_sheep_published_ids as $yom_sheep_pid ) {
		$yom_sheep_quote_raw = get_post_meta( $yom_sheep_pid, '_yom_sheep_quote_settings', true );
		if ( is_string( $yom_sheep_quote_raw ) && '' !== $yom_sheep_quote_raw ) {
			$yom_sheep_quote_decoded = json_decode( $yom_sheep_quote_raw, true );
			$yom_sheep_quote_raw     = is_array( $yom_sheep_quote_decoded ) ? $yom_sheep_quote_decoded : array();
		}
		$yom_sheep_quote = \YomSheep\Security\Schema::sanitize_quote_settings( is_array( $yom_sheep_quote_raw ) ? $yom_sheep_quote_raw : array() );
		if ( '1' === $yom_sheep_quote['enable'] && in_array( $yom_sheep_quote['provider'], array( 'native', 'cf7', 'gf' ), true ) ) {
			$yom_sheep_active_providers[] = $yom_sheep_quote['provider'];
		}
	}
	$yom_sheep_active_providers = array_values( array_unique( $yom_sheep_active_providers ) );
	sort( $yom_sheep_active_providers );
	$yom_sheep_provider = ! empty( $yom_sheep_active_providers ) ? implode( ', ', $yom_sheep_active_providers ) : 'off';
}

$yom_sheep_system_info = \YomSheep\System_Info::clipboard_text( $yom_sheep_provider );
?>
<div class="yom-sheep-tab-content">
	<h2><?php echo esc_html__( 'Quick start', 'yet-one-more-sheep' ); ?></h2>
	<ol>
		<li><?php echo esc_html__( 'Import a spreadsheet on the Import tab. Every new import starts as Staged so you can map columns and review before publishing.', 'yet-one-more-sheep' ); ?></li>
		<li><?php echo esc_html__( 'Configure the columns, then publish every catalog visitors should see. Staged datasets stay private. Publishing a dataset makes it the default.', 'yet-one-more-sheep' ); ?></li>
		<li><?php echo esc_html__( 'Place the catalog with the shortcode or the Yet One More SheeP Catalog block.', 'yet-one-more-sheep' ); ?></li>
	</ol>
	<h3><?php echo esc_html__( 'Shortcode', 'yet-one-more-sheep' ); ?></h3>
	<p><code>[yet_one_more_sheep]</code> <?php echo esc_html__( 'shows the default published catalog.', 'yet-one-more-sheep' ); ?> <code>[yom_sheep]</code> <?php echo esc_html__( 'does the same.', 'yet-one-more-sheep' ); ?></p>
	<p><code>[yet_one_more_sheep id="123"]</code> <?php echo esc_html__( 'shows that dataset only when its status is Published. Older tags [nyu_sfs], [nyu_sfs_grid], and [nyu_sfs_table] still work.', 'yet-one-more-sheep' ); ?></p>
	<h3><?php echo esc_html__( 'Gutenberg block', 'yet-one-more-sheep' ); ?></h3>
	<p><?php echo esc_html__( 'Insert the Yet One More SheeP Catalog block. Dataset ID 0 uses the default published catalog. A specific ID shows that dataset only when it is Published. Layout and full-bleed controls are optional overrides.', 'yet-one-more-sheep' ); ?></p>
	<h3><?php echo esc_html__( 'Native quote', 'yet-one-more-sheep' ); ?></h3>
	<p><?php echo esc_html__( 'In Configure, enable quotes and choose Native email form. The catalog opens a request form. WordPress emails the recipient you set, or the site admin when that address is empty. A nonce, an empty honeypot, and a limit of 5 requests per IP every 10 minutes protect the form.', 'yet-one-more-sheep' ); ?></p>
	<h3><?php echo esc_html__( 'Contact Form 7', 'yet-one-more-sheep' ); ?></h3>
	<p><?php echo esc_html__( 'Choose the Contact Form 7 provider and select the page that contains the form. Add a field named yom-sheep-payload, or give it the target class yom-sheep-quote-data. The plugin replaces that field with a quote rebuilt from the Published dataset.', 'yet-one-more-sheep' ); ?></p>
	<h3><?php echo esc_html__( 'Gravity Forms', 'yet-one-more-sheep' ); ?></h3>
	<p><?php echo esc_html__( 'Choose the Gravity Forms provider and select the page that contains the form. Set the field input name to yom_sheep_quote_payload, or add the target class. Legacy field names from the alpha plugin are still accepted.', 'yet-one-more-sheep' ); ?></p>

	<h3><?php echo esc_html__( 'Copy system info', 'yet-one-more-sheep' ); ?></h3>
	<p><?php echo esc_html__( 'Copy this summary when you ask for support. It lists versions, extension flags, dataset counts, the quote provider, the theme name, and the names and versions of active plugins. The text stays in your browser until you copy it. Nothing is sent from this page. It does not include file paths, secrets, email addresses, or other user data.', 'yet-one-more-sheep' ); ?></p>
	<p>
		<label class="screen-reader-text" for="ys-admin-system-info"><?php echo esc_html__( 'System info', 'yet-one-more-sheep' ); ?></label>
		<textarea id="ys-admin-system-info" class="large-text code" rows="16" readonly="readonly"><?php echo esc_textarea( $yom_sheep_system_info ); ?></textarea>
	</p>
	<p>
		<button type="button" class="button" id="ys-admin-copy-system-info"><?php echo esc_html__( 'Copy system info', 'yet-one-more-sheep' ); ?></button>
		<span id="ys-admin-copy-system-info-status" role="status" data-copied="<?php echo esc_attr__( 'Copied.', 'yet-one-more-sheep' ); ?>" data-failed="<?php echo esc_attr__( 'Select the summary and copy it manually.', 'yet-one-more-sheep' ); ?>"></span>
	</p>
	<p>
		<a href="<?php echo esc_url( 'https://yetonemore.com/yom-sheep/' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Documentation', 'yet-one-more-sheep' ); ?><span class="screen-reader-text"> <?php echo esc_html__( '(opens in a new tab)', 'yet-one-more-sheep' ); ?></span></a>
		<span aria-hidden="true">|</span>
		<a href="<?php echo esc_url( 'https://github.com/yetonemore/yom-sheep/issues' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Get help (GitHub Issues)', 'yet-one-more-sheep' ); ?><span class="screen-reader-text"> <?php echo esc_html__( '(opens in a new tab)', 'yet-one-more-sheep' ); ?></span></a>
	</p>
</div>
