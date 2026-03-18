<?php
defined( 'ABSPATH' ) || exit;

// Stats always reflect the full list, not just the current page.
$eligible_count  = count( $eligible );
$eligible_images = array_sum( array_column( $eligible, 'image_count' ) );
$upcoming_count  = count( $upcoming );

if ( $last_run ) {
	$last_run_label = human_time_diff( strtotime( $last_run ) ) . ' ' . esc_html__( 'ago', 'dospi' );
} else {
	$last_run_label = esc_html__( 'Never', 'dospi' );
}

// Base URL for pagination links — preserves the current page slug.
$base_url = admin_url( 'admin.php?page=dospi' );

/**
 * Helper: render a tablenav pagination bar.
 *
 * @param int    $current_page
 * @param int    $total_pages
 * @param int    $total_items
 * @param string $page_param  URL query key ('ep' or 'up').
 * @param string $anchor      Optional fragment to jump to on click.
 */
$render_pagination = static function ( $current_page, $total_pages, $total_items, $page_param, $anchor = '' ) use ( $base_url, $per_page ) {
	if ( $total_pages <= 1 ) {
		return;
	}

	$base = add_query_arg( $page_param, '%#%', $base_url );
	if ( $anchor ) {
		$base .= '#' . $anchor;
	}

	$links = paginate_links( [
		'base'      => $base,
		'format'    => '',
		'prev_text' => '&laquo;',
		'next_text' => '&raquo;',
		'total'     => $total_pages,
		'current'   => $current_page,
		'type'      => 'plain',
	] );

	?>
	<div class="tablenav">
		<div class="tablenav-pages">
			<span class="displaying-num">
				<?php
				printf(
					/* translators: %s number */
					esc_html( _n( '%s product', '%s products', $total_items, 'dospi' ) ),
					esc_html( number_format_i18n( $total_items ) )
				);
				?>
			</span>
			<?php echo $links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
	</div>
	<?php
};
?>
<div class="wrap dospi-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Stock Image Cleaner', 'dospi' ); ?></h1>
	<?php DOSPI_Admin::render_nav( 'dospi' ); ?>

	<!-- Stats cards -->
	<div class="dospi-cards">
		<div class="dospi-card<?php echo $eligible_count > 0 ? ' dospi-card--alert' : ''; ?>">
			<span class="dospi-card__number"><?php echo esc_html( number_format_i18n( $eligible_count ) ); ?></span>
			<span class="dospi-card__label"><?php esc_html_e( 'Eligible Products', 'dospi' ); ?></span>
		</div>
		<div class="dospi-card">
			<span class="dospi-card__number"><?php echo esc_html( number_format_i18n( $eligible_images ) ); ?></span>
			<span class="dospi-card__label"><?php esc_html_e( 'Images to Delete', 'dospi' ); ?></span>
		</div>
		<div class="dospi-card">
			<span class="dospi-card__number"><?php echo esc_html( $last_run_label ); ?></span>
			<span class="dospi-card__label"><?php esc_html_e( 'Last Cleanup', 'dospi' ); ?></span>
		</div>
	</div><!-- .dospi-cards -->

	<?php if ( ! get_option( 'dospi_auto_delete', 0 ) ) : ?>
	<div class="notice notice-info inline dospi-inline-notice">
		<p>
			<?php esc_html_e( 'Auto-delete is currently disabled. Images are only removed when you click Delete below.', 'dospi' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=dospi-settings' ) ); ?>"><?php esc_html_e( 'Enable auto-delete →', 'dospi' ); ?></a>
		</p>
	</div>
	<?php endif; ?>

	<!-- ================================================================== -->
	<!-- ELIGIBLE SECTION                                                   -->
	<!-- ================================================================== -->
	<div id="dospi-eligible"></div>

	<?php if ( empty( $eligible ) ) : ?>
		<div class="dospi-empty-state">
			<div class="dospi-empty-state__icon">✓</div>
			<h3><?php esc_html_e( 'Nothing to clean up right now.', 'dospi' ); ?></h3>
			<p>
				<?php
				printf(
					/* translators: %d threshold in days */
					esc_html__( 'Products that have been out of stock for more than %d days and still have gallery images will appear here.', 'dospi' ),
					(int) $threshold
				);
				?>
			</p>
		</div>
	<?php else : ?>

		<div class="dospi-section-header">
			<h2>
				<?php esc_html_e( 'Eligible for Deletion', 'dospi' ); ?>
				<span class="dospi-badge dospi-badge--red"><?php echo esc_html( number_format_i18n( $eligible_count ) ); ?></span>
			</h2>
			<p class="description">
				<?php
				printf(
					/* translators: %d days */
					esc_html__( 'These products have been out of stock for more than %d days. Only gallery images will be deleted — the featured image is always kept.', 'dospi' ),
					(int) $threshold
				);
				?>
			</p>
		</div>

		<div class="dospi-toolbar">
			<label class="dospi-select-all-label">
				<input type="checkbox" id="dospi-select-all" />
				<?php esc_html_e( 'Select all on this page', 'dospi' ); ?>
			</label>
			<button
				type="button"
				id="dospi-bulk-delete-page"
				class="button"
			>
				<?php esc_html_e( 'Delete Selected', 'dospi' ); ?>
			</button>
			<button
				type="button"
				id="dospi-bulk-delete"
				class="button button-primary"
				data-ids="<?php echo esc_attr( implode( ',', array_column( $eligible, 'product_id' ) ) ); ?>"
			>
				<?php
				printf(
					/* translators: 1: products, 2: images */
					esc_html__( 'Delete All Eligible (%1$d products / %2$d images)', 'dospi' ),
					(int) $eligible_count,
					(int) $eligible_images
				);
				?>
			</button>
		</div>

		<?php $render_pagination( $eligible_page, $eligible_pages, $eligible_count, 'ep', 'dospi-eligible' ); ?>

		<table class="wp-list-table widefat fixed striped dospi-table" id="dospi-pending-table">
			<thead>
				<tr>
					<th scope="col" class="check-column"></th>
					<th scope="col" class="column-product"><?php esc_html_e( 'Product', 'dospi' ); ?></th>
					<th scope="col" class="column-oos-since"><?php esc_html_e( 'Out of Stock Since', 'dospi' ); ?></th>
					<th scope="col" class="column-days"><?php esc_html_e( 'Days OOS', 'dospi' ); ?></th>
					<th scope="col" class="column-gallery"><?php esc_html_e( 'Gallery Images', 'dospi' ); ?></th>
					<th scope="col" class="column-size"><?php esc_html_e( 'Total Size', 'dospi' ); ?></th>
					<th scope="col" class="column-actions"><?php esc_html_e( 'Actions', 'dospi' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $eligible_paged as $item ) :
					$product   = $item['product'];
					$edit_link = get_edit_post_link( $item['product_id'] );
					$thumb     = get_the_post_thumbnail( $item['product_id'], [ 40, 40 ] );
				?>
				<tr id="dospi-row-<?php echo esc_attr( $item['product_id'] ); ?>" class="dospi-product-row">
					<td class="check-column">
						<input
							type="checkbox"
							class="dospi-product-checkbox"
							value="<?php echo esc_attr( $item['product_id'] ); ?>"
							aria-label="<?php echo esc_attr( $product->get_name() ); ?>"
						/>
					</td>
					<td class="column-product">
						<div class="dospi-product-cell">
							<div class="dospi-product-thumb">
								<?php
								if ( $thumb ) {
									echo $thumb; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								} else {
									echo '<span class="dospi-no-thumb">–</span>';
								}
								?>
							</div>
							<div class="dospi-product-info">
								<strong>
									<a href="<?php echo esc_url( $edit_link ); ?>">
										<?php echo esc_html( $product->get_name() ); ?>
									</a>
								</strong>
								<?php if ( $product->get_sku() ) : ?>
									<span class="dospi-sku">SKU: <?php echo esc_html( $product->get_sku() ); ?></span>
								<?php endif; ?>
							</div>
						</div>
					</td>
					<td class="column-oos-since">
						<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $item['oos_since'] ) ) ); ?>
					</td>
					<td class="column-days">
						<span class="dospi-days dospi-days--red">
							<?php echo esc_html( $item['days_oos'] ); ?> <?php esc_html_e( 'days', 'dospi' ); ?>
						</span>
					</td>
					<td class="column-gallery">
						<div class="dospi-gallery-thumbs">
							<?php foreach ( array_slice( $item['gallery_ids'], 0, 6 ) as $gid ) :
								$img = wp_get_attachment_image( $gid, [ 32, 32 ] );
								if ( $img ) {
									echo $img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								}
							endforeach; ?>
							<?php if ( count( $item['gallery_ids'] ) > 6 ) : ?>
								<span class="dospi-gallery-more">+<?php echo esc_html( count( $item['gallery_ids'] ) - 6 ); ?></span>
							<?php endif; ?>
						</div>
						<span class="dospi-gallery-count">
							<?php echo esc_html( $item['image_count'] ); ?> <?php esc_html_e( 'image(s)', 'dospi' ); ?>
						</span>
					</td>
					<td class="column-size">
						<?php echo esc_html( dospi_format_bytes( $item['total_size'] ) ); ?>
					</td>
					<td class="column-actions">
						<button
							type="button"
							class="button dospi-delete-btn"
							data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>"
							data-product-name="<?php echo esc_attr( $product->get_name() ); ?>"
						>
							<?php esc_html_e( 'Delete Images', 'dospi' ); ?>
						</button>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php $render_pagination( $eligible_page, $eligible_pages, $eligible_count, 'ep', 'dospi-eligible' ); ?>

	<?php endif; // end eligible ?>

	<!-- ================================================================== -->
	<!-- UPCOMING SECTION                                                   -->
	<!-- ================================================================== -->
	<div id="dospi-upcoming"></div>

	<?php if ( ! empty( $upcoming ) ) : ?>
		<div class="dospi-section-header dospi-section-header--upcoming">
			<h2>
				<?php esc_html_e( 'Upcoming', 'dospi' ); ?>
				<span class="dospi-badge dospi-badge--blue"><?php echo esc_html( number_format_i18n( $upcoming_count ) ); ?></span>
			</h2>
			<p class="description">
				<?php
				printf(
					/* translators: %d days */
					esc_html__( 'These products are out of stock but have not yet reached the %d-day threshold.', 'dospi' ),
					(int) $threshold
				);
				?>
			</p>
		</div>

		<?php $render_pagination( $upcoming_page, $upcoming_pages, $upcoming_count, 'up', 'dospi-upcoming' ); ?>

		<table class="wp-list-table widefat fixed striped dospi-table dospi-table--upcoming">
			<thead>
				<tr>
					<th scope="col" class="column-product"><?php esc_html_e( 'Product', 'dospi' ); ?></th>
					<th scope="col" class="column-oos-since"><?php esc_html_e( 'Out of Stock Since', 'dospi' ); ?></th>
					<th scope="col" class="column-days"><?php esc_html_e( 'Days OOS', 'dospi' ); ?></th>
					<th scope="col" class="column-gallery"><?php esc_html_e( 'Gallery Images', 'dospi' ); ?></th>
					<th scope="col" class="column-size"><?php esc_html_e( 'Total Size', 'dospi' ); ?></th>
					<th scope="col" class="column-eligible-in"><?php esc_html_e( 'Eligible In', 'dospi' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $upcoming_paged as $item ) :
					$product    = $item['product'];
					$edit_link  = get_edit_post_link( $item['product_id'] );
					$days_until = max( 0, $threshold - $item['days_oos'] );
				?>
				<tr>
					<td class="column-product">
						<div class="dospi-product-cell">
							<div class="dospi-product-thumb">
								<?php
								$thumb = get_the_post_thumbnail( $item['product_id'], [ 40, 40 ] );
								if ( $thumb ) {
									echo $thumb; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								} else {
									echo '<span class="dospi-no-thumb">–</span>';
								}
								?>
							</div>
							<div class="dospi-product-info">
								<strong>
									<a href="<?php echo esc_url( $edit_link ); ?>">
										<?php echo esc_html( $product->get_name() ); ?>
									</a>
								</strong>
								<?php if ( $product->get_sku() ) : ?>
									<span class="dospi-sku">SKU: <?php echo esc_html( $product->get_sku() ); ?></span>
								<?php endif; ?>
							</div>
						</div>
					</td>
					<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $item['oos_since'] ) ) ); ?></td>
					<td>
						<span class="dospi-days dospi-days--yellow">
							<?php echo esc_html( $item['days_oos'] ); ?> <?php esc_html_e( 'days', 'dospi' ); ?>
						</span>
					</td>
					<td><?php echo esc_html( $item['image_count'] ); ?> <?php esc_html_e( 'image(s)', 'dospi' ); ?></td>
					<td><?php echo esc_html( dospi_format_bytes( $item['total_size'] ) ); ?></td>
					<td>
						<span class="dospi-days dospi-days--yellow">
							<?php echo esc_html( $days_until ); ?> <?php esc_html_e( 'day(s)', 'dospi' ); ?>
						</span>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php $render_pagination( $upcoming_page, $upcoming_pages, $upcoming_count, 'up', 'dospi-upcoming' ); ?>

	<?php endif; ?>

</div><!-- .wrap -->
