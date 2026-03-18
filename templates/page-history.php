<?php
defined( 'ABSPATH' ) || exit;

$total_images   = $totals ? (int) $totals->total_images   : 0;
$total_bytes    = $totals ? (int) $totals->total_bytes     : 0;
$total_products = $totals ? (int) $totals->total_products  : 0;

$deletion_type_labels = [
	'manual'    => __( 'Manual', 'dospi' ),
	'bulk'      => __( 'Bulk', 'dospi' ),
	'automatic' => __( 'Automatic', 'dospi' ),
];
?>
<div class="wrap dospi-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Image Deletion History', 'dospi' ); ?></h1>
	<?php DOSPI_Admin::render_nav( 'dospi-history' ); ?>

	<!-- Stats cards -->
	<div class="dospi-cards">
		<div class="dospi-card">
			<span class="dospi-card__number"><?php echo esc_html( number_format_i18n( $total_images ) ); ?></span>
			<span class="dospi-card__label"><?php esc_html_e( 'Total Images Deleted', 'dospi' ); ?></span>
		</div>
		<div class="dospi-card dospi-card--green">
			<span class="dospi-card__number"><?php echo esc_html( dospi_format_bytes( $total_bytes ) ); ?></span>
			<span class="dospi-card__label"><?php esc_html_e( 'Total Space Freed', 'dospi' ); ?></span>
		</div>
		<div class="dospi-card">
			<span class="dospi-card__number"><?php echo esc_html( number_format_i18n( $total_products ) ); ?></span>
			<span class="dospi-card__label"><?php esc_html_e( 'Products Cleaned', 'dospi' ); ?></span>
		</div>
	</div><!-- .dospi-cards -->

	<?php if ( empty( $history ) ) : ?>
		<div class="dospi-empty-state">
			<div class="dospi-empty-state__icon">📋</div>
			<h3><?php esc_html_e( 'No deletions recorded yet.', 'dospi' ); ?></h3>
			<p><?php esc_html_e( 'When gallery images are deleted, each one will appear here.', 'dospi' ); ?></p>
		</div>
	<?php else : ?>

		<!-- Pagination (top) -->
		<?php if ( $total_pages > 1 ) : ?>
		<div class="tablenav top">
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php
					printf(
						/* translators: %s number of items */
						esc_html( _n( '%s item', '%s items', $total_count, 'dospi' ) ),
						esc_html( number_format_i18n( $total_count ) )
					);
					?>
				</span>
				<?php
				$pagination_args = [
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
					'total'     => $total_pages,
					'current'   => $page,
				];
				echo paginate_links( $pagination_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
		</div>
		<?php endif; ?>

		<table class="wp-list-table widefat fixed striped dospi-table dospi-table--history">
			<thead>
				<tr>
					<th scope="col" class="column-date"><?php esc_html_e( 'Date', 'dospi' ); ?></th>
					<th scope="col" class="column-product"><?php esc_html_e( 'Product', 'dospi' ); ?></th>
					<th scope="col" class="column-sku"><?php esc_html_e( 'SKU', 'dospi' ); ?></th>
					<th scope="col" class="column-filename"><?php esc_html_e( 'File', 'dospi' ); ?></th>
					<th scope="col" class="column-size"><?php esc_html_e( 'Size Freed', 'dospi' ); ?></th>
					<th scope="col" class="column-type"><?php esc_html_e( 'Type', 'dospi' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $history as $row ) :
					$edit_link = get_edit_post_link( (int) $row->product_id );
					$type_key  = sanitize_key( $row->deletion_type );
					$type_label = $deletion_type_labels[ $type_key ] ?? esc_html( $row->deletion_type );
				?>
				<tr>
					<td class="column-date">
						<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row->deleted_at ) ) ); ?>
					</td>
					<td class="column-product">
						<?php if ( $edit_link ) : ?>
							<a href="<?php echo esc_url( $edit_link ); ?>">
								<?php echo esc_html( $row->product_name ); ?>
							</a>
						<?php else : ?>
							<?php echo esc_html( $row->product_name ); ?>
							<span class="dospi-deleted-label"><?php esc_html_e( '(deleted)', 'dospi' ); ?></span>
						<?php endif; ?>
					</td>
					<td class="column-sku"><?php echo esc_html( $row->product_sku ?: '—' ); ?></td>
					<td class="column-filename dospi-filename"><?php echo esc_html( $row->file_name ); ?></td>
					<td class="column-size"><?php echo esc_html( dospi_format_bytes( (int) $row->file_size ) ); ?></td>
					<td class="column-type">
						<span class="dospi-type-badge dospi-type-badge--<?php echo esc_attr( $type_key ); ?>">
							<?php echo esc_html( $type_label ); ?>
						</span>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<!-- Pagination (bottom) -->
		<?php if ( $total_pages > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<?php echo paginate_links( $pagination_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</div>
		<?php endif; ?>

	<?php endif; // end if history ?>

</div><!-- .wrap -->
