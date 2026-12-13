<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'yom_sheep_render_import_tab' ) ) {
	/**
	 * Import tab markup.
	 */
	function yom_sheep_render_import_tab() {
		$datasets = get_posts(
			array(
				'post_type'   => 'yom_sheep_dataset',
				'post_status' => array( 'private', 'publish', 'draft', 'pending' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		if ( ! is_array( $datasets ) ) {
			$datasets = array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin link. Capability is checked by the screen. The id is sanitized and must match a stored dataset. A nonce would break bookmarkable Replace links.
		$requested = isset( $_GET['replace_dataset_id'] ) ? absint( wp_unslash( $_GET['replace_dataset_id'] ) ) : 0;
		$valid_ids = array();
		foreach ( $datasets as $dataset ) {
			$valid_ids[] = (int) $dataset->ID;
		}
		if ( ! in_array( $requested, $valid_ids, true ) ) {
			$requested = 0;
		}
		$at_cap = count( $datasets ) >= \YomSheep\Core::max_stored_datasets();
		?>
<div class="yom-sheep-tab-content">
	<div class="card" style="max-width: 640px; padding: 20px;">
		<h2><?php echo esc_html__( 'Import a spreadsheet', 'yet-one-more-sheep' ); ?></h2>
		<p><?php echo esc_html__( 'Upload a CSV, TSV, TXT, XLSX, or ODS file. The first row must be the column headers.', 'yet-one-more-sheep' ); ?></p>
		<?php if ( $at_cap ) : ?>
			<div class="notice notice-warning inline">
				<p><?php echo esc_html__( 'The Free storage cap is full. Choose a dataset to replace, or delete one on the Datasets tab.', 'yet-one-more-sheep' ); ?></p>
			</div>
		<?php endif; ?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" enctype="multipart/form-data">
			<input type="hidden" name="action" value="yom_sheep_import">
			<?php wp_nonce_field( 'yom_sheep_import_nonce', 'yom_sheep_nonce' ); ?>
			<?php if ( ! empty( $datasets ) ) : ?>
				<p>
					<label for="yom-sheep-replace-dataset"><strong><?php echo esc_html__( 'Replace an existing dataset', 'yet-one-more-sheep' ); ?></strong></label><br>
					<select name="replace_dataset_id" id="yom-sheep-replace-dataset" <?php echo $at_cap ? 'required' : ''; ?>>
						<?php if ( ! $at_cap ) : ?>
							<option value="0" <?php selected( $requested, 0 ); ?>><?php echo esc_html__( 'Create a new staged dataset', 'yet-one-more-sheep' ); ?></option>
						<?php endif; ?>
						<?php foreach ( $datasets as $dataset ) : ?>
							<option value="<?php echo esc_attr( (string) $dataset->ID ); ?>" <?php selected( $requested, (int) $dataset->ID ); ?>><?php echo esc_html( $dataset->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			<?php endif; ?>
			<p>
				<label for="yom-sheep-file"><?php echo esc_html__( 'Spreadsheet file', 'yet-one-more-sheep' ); ?></label><br>
				<input id="yom-sheep-file" type="file" name="yom_sheep_file" accept=".csv,.tsv,.txt,.xlsx,.ods" required>
			</p>
			<p>
				<input type="submit" class="button button-primary button-large" value="<?php echo esc_attr__( 'Upload and analyze', 'yet-one-more-sheep' ); ?>">
			</p>
		</form>
	</div>
	<div class="notice notice-info inline" style="max-width:640px;">
		<p><?php echo esc_html__( 'Workbooks with more than one sheet ask you to choose a sheet. CSV, TSV, and TXT files import immediately. Replacing a dataset updates its rows in place and keeps its published or staged status.', 'yet-one-more-sheep' ); ?></p>
	</div>
</div>
		<?php
	}
}

yom_sheep_render_import_tab();
