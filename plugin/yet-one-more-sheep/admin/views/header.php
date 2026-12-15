<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'yom_sheep_render_admin_header' ) ) {
	/**
	 * Admin screen title and section tabs.
	 *
	 * @param string $yom_sheep_active_tab datasets|import|quickstart.
	 */
	function yom_sheep_render_admin_header( $yom_sheep_active_tab ) {
		if ( ! in_array( $yom_sheep_active_tab, array( 'datasets', 'import', 'quickstart' ), true ) ) {
			$yom_sheep_active_tab = 'datasets';
		}
		$yom_sheep_page_url = admin_url( 'admin.php?page=yom-sheep' );
		?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Yet One More SheeP', 'yet-one-more-sheep' ); ?></h1>
	<nav class="nav-tab-wrapper" aria-label="<?php echo esc_attr__( 'Yet One More SheeP sections', 'yet-one-more-sheep' ); ?>">
		<a href="<?php echo esc_url( $yom_sheep_page_url . '&tab=datasets' ); ?>" class="nav-tab <?php echo 'datasets' === $yom_sheep_active_tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__( 'Datasets', 'yet-one-more-sheep' ); ?></a>
		<a href="<?php echo esc_url( $yom_sheep_page_url . '&tab=import' ); ?>" class="nav-tab <?php echo 'import' === $yom_sheep_active_tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__( 'Import', 'yet-one-more-sheep' ); ?></a>
		<a href="<?php echo esc_url( $yom_sheep_page_url . '&tab=quickstart' ); ?>" class="nav-tab <?php echo 'quickstart' === $yom_sheep_active_tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__( 'Quick start', 'yet-one-more-sheep' ); ?></a>
	</nav>
	<p class="yom-sheep-admin-help">
		<a href="<?php echo esc_url( 'https://yetonemore.com/yom-sheep/' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Docs', 'yet-one-more-sheep' ); ?><span class="screen-reader-text"> <?php echo esc_html__( '(opens in a new tab)', 'yet-one-more-sheep' ); ?></span></a>
		<span aria-hidden="true"> · </span>
		<a href="<?php echo esc_url( 'https://github.com/yetonemore/yom-sheep/issues' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Get help', 'yet-one-more-sheep' ); ?><span class="screen-reader-text"> <?php echo esc_html__( '(opens in a new tab)', 'yet-one-more-sheep' ); ?></span></a>
	</p>
		<?php
	}
}

yom_sheep_render_admin_header( isset( $active_tab ) ? (string) $active_tab : 'datasets' );
