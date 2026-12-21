<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'yom_sheep_dataset_action_form' ) ) {
	/**
	 * Nonce-gated dataset action.
	 *
	 * @param string $action  admin-post action.
	 * @param string $nonce   Nonce action.
	 * @param int    $post_id Dataset id.
	 * @param string $label   Button label.
	 * @param bool   $confirm Ask before submit.
	 */
	function yom_sheep_dataset_action_form( $action, $nonce, $post_id, $label, $confirm = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 4px 4px 0;"';
		if ( $confirm ) {
			$confirm_js = 'return window.confirm(' . wp_json_encode( __( 'Delete this dataset? This cannot be undone.', 'yet-one-more-sheep' ) ) . ');';
			echo ' onsubmit="' . esc_attr( $confirm_js ) . '"';
		}
		echo '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="post_id" value="' . esc_attr( (string) absint( $post_id ) ) . '">';
		wp_nonce_field( $nonce, 'yom_sheep_nonce' );
		echo '<button type="submit" class="button" style="min-height:24px;">' . esc_html( $label ) . '</button>';
		echo '</form>';
	}
}

if ( ! function_exists( 'yom_sheep_render_datasets_tab' ) ) {
	/**
	 * Datasets tab markup.
	 */
	function yom_sheep_render_datasets_tab() {
		$datasets = get_posts(
			array(
				'post_type'   => 'yom_sheep_dataset',
				'post_status' => array( 'private', 'publish', 'draft', 'pending' ),
				'numberposts' => -1,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
		$datasets        = is_array( $datasets ) ? $datasets : array();
		$published_ids   = \YomSheep\Core::published_ids();
		$default_id      = \YomSheep\Core::get_published_dataset_id();
		$multi_published = count( $published_ids ) > 1;
		?>
<div class="yom-sheep-tab-content">
	<h2><?php echo esc_html__( 'Datasets', 'yet-one-more-sheep' ); ?></h2>
	<p><?php echo esc_html__( 'Store and publish as many catalogs as this site needs. Embed any published dataset with its shortcode, such as [yet_one_more_sheep id="123"], or with the Yet One More SheeP Catalog block. A bare [yet_one_more_sheep] or [yom_sheep], and a block with dataset ID 0, displays the default published catalog. Publishing a dataset makes it the default.', 'yet-one-more-sheep' ); ?></p>
		<?php if ( empty( $datasets ) ) : ?>
		<div class="notice notice-warning inline">
			<p><?php echo esc_html__( 'No datasets yet. Import a spreadsheet to create the first staged dataset.', 'yet-one-more-sheep' ); ?></p>
		</div>
	<?php else : ?>
		<div class="yom-sheep-dataset-scroll" role="region" tabindex="0" aria-labelledby="yom-sheep-dataset-caption">
			<table class="widefat striped">
				<caption id="yom-sheep-dataset-caption"><?php echo esc_html__( 'Stored Yet One More SheeP datasets', 'yet-one-more-sheep' ); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php echo esc_html__( 'Dataset', 'yet-one-more-sheep' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Status', 'yet-one-more-sheep' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Rows', 'yet-one-more-sheep' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Shortcode', 'yet-one-more-sheep' ); ?></th>
						<th scope="col"><?php echo esc_html__( 'Actions', 'yet-one-more-sheep' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $datasets as $dataset ) : ?>
						<?php
						$post_id = (int) $dataset->ID;
						$status  = (string) get_post_meta( $post_id, '_yom_sheep_status', true );
						if ( 'published' !== $status ) {
							$status = 'staged';
						}
						$rows = get_post_meta( $post_id, '_yom_sheep_data', true );
						if ( is_string( $rows ) ) {
							$decoded = json_decode( $rows, true );
							$rows    = is_array( $decoded ) ? $decoded : array();
						}
						$count        = is_array( $rows ) ? count( $rows ) : 0;
						$code         = '[yet_one_more_sheep id="' . $post_id . '"]';
						$status_label = 'published' === $status ? __( 'Published', 'yet-one-more-sheep' ) : __( 'Staged', 'yet-one-more-sheep' );
						if ( 'published' === $status && $multi_published && $post_id === $default_id ) {
							$status_label .= ' ' . __( '(Default)', 'yet-one-more-sheep' );
						}
						?>
						<tr>
							<th scope="row"><?php echo esc_html( $dataset->post_title ); ?></th>
							<td><span role="status"><?php echo esc_html( $status_label ); ?></span></td>
							<td><?php echo esc_html( (string) $count ); ?></td>
							<td>
								<code id="yom-sheep-sc-<?php echo esc_attr( (string) $post_id ); ?>"><?php echo esc_html( $code ); ?></code>
								<button type="button" class="button yom-sheep-copy" style="min-height:24px;" data-copy-target="yom-sheep-sc-<?php echo esc_attr( (string) $post_id ); ?>" data-copied="<?php echo esc_attr__( 'Copied', 'yet-one-more-sheep' ); ?>"><?php echo esc_html__( 'Copy', 'yet-one-more-sheep' ); ?></button>
							</td>
							<td>
								<?php if ( 'published' === $status ) : ?>
									<?php yom_sheep_dataset_action_form( 'yom_sheep_unpublish_dataset', 'yom_sheep_unpublish_dataset', $post_id, __( 'Unpublish', 'yet-one-more-sheep' ) ); ?>
								<?php else : ?>
									<?php yom_sheep_dataset_action_form( 'yom_sheep_publish_dataset', 'yom_sheep_publish_dataset', $post_id, __( 'Publish', 'yet-one-more-sheep' ) ); ?>
								<?php endif; ?>
								<a class="button" style="min-height:24px;" href="<?php echo esc_url( admin_url( 'admin.php?page=yom-sheep&action=config&post_id=' . $post_id ) ); ?>"><?php echo esc_html__( 'Configure', 'yet-one-more-sheep' ); ?></a>
								<a class="button" style="min-height:24px;" href="<?php echo esc_url( admin_url( 'admin.php?page=yom-sheep&tab=import&replace_dataset_id=' . $post_id ) ); ?>"><?php echo esc_html__( 'Replace', 'yet-one-more-sheep' ); ?></a>
								<?php yom_sheep_dataset_action_form( 'yom_sheep_delete_dataset', 'yom_sheep_delete_dataset', $post_id, __( 'Delete', 'yet-one-more-sheep' ), true ); ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</div>
		<?php
	}
}

yom_sheep_render_datasets_tab();
