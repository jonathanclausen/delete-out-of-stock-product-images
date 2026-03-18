<?php
defined( 'ABSPATH' ) || exit;

$last_run = get_option( 'dospi_last_run', '' );
$last_run_summary = get_option( 'dospi_last_run_summary', [] );
?>
<div class="wrap dospi-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Image Cleaner Settings', 'dospi' ); ?></h1>
	<?php DOSPI_Admin::render_nav( 'dospi-settings' ); ?>

	<div class="dospi-settings-layout">

		<!-- ============================================================ -->
		<!-- Settings form                                                -->
		<!-- ============================================================ -->
		<div class="dospi-settings-main">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="dospi-settings-form">
				<?php wp_nonce_field( 'dospi_save_settings' ); ?>
				<input type="hidden" name="action" value="dospi_save_settings" />

				<table class="form-table" role="presentation">
					<tbody>

						<!-- Threshold -->
						<tr>
							<th scope="row">
								<label for="dospi_threshold_days">
									<?php esc_html_e( 'Delete images after', 'dospi' ); ?>
								</label>
							</th>
							<td>
								<input
									type="number"
									id="dospi_threshold_days"
									name="dospi_threshold_days"
									value="<?php echo esc_attr( $threshold ); ?>"
									min="1"
									max="3650"
									class="small-text"
								/>
								<span><?php esc_html_e( 'days out of stock', 'dospi' ); ?></span>
								<p class="description">
									<?php esc_html_e( 'Gallery images will be flagged for deletion once a product has been continuously out of stock for at least this many days.', 'dospi' ); ?>
								</p>
							</td>
						</tr>

						<!-- Auto-delete -->
						<tr>
							<th scope="row"><?php esc_html_e( 'Auto-delete', 'dospi' ); ?></th>
							<td>
								<label for="dospi_auto_delete">
									<input
										type="checkbox"
										id="dospi_auto_delete"
										name="dospi_auto_delete"
										value="1"
										<?php checked( 1, $auto_delete ); ?>
									/>
									<?php esc_html_e( 'Automatically delete eligible images on schedule', 'dospi' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'When disabled, images are only deleted when you click the Delete button on the Pending Deletions page, or run a manual cleanup below.', 'dospi' ); ?>
								</p>
							</td>
						</tr>

						<!-- Cron frequency -->
						<tr>
							<th scope="row">
								<label for="dospi_cron_frequency">
									<?php esc_html_e( 'Cleanup schedule', 'dospi' ); ?>
								</label>
							</th>
							<td>
								<select id="dospi_cron_frequency" name="dospi_cron_frequency">
									<option value="hourly"       <?php selected( 'hourly',       $frequency ); ?>><?php esc_html_e( 'Hourly', 'dospi' ); ?></option>
									<option value="twicedaily"   <?php selected( 'twicedaily',   $frequency ); ?>><?php esc_html_e( 'Twice Daily', 'dospi' ); ?></option>
									<option value="daily"        <?php selected( 'daily',        $frequency ); ?>><?php esc_html_e( 'Daily', 'dospi' ); ?></option>
									<option value="dospi_weekly" <?php selected( 'dospi_weekly', $frequency ); ?>><?php esc_html_e( 'Weekly', 'dospi' ); ?></option>
								</select>
								<p class="description">
									<?php
									printf(
										/* translators: time label e.g. "In 3 hours" */
										esc_html__( 'Next scheduled run: %s', 'dospi' ),
										'<strong>' . esc_html( $next_run ) . '</strong>'
									);
									?>
								</p>
							</td>
						</tr>

					</tbody>
				</table>

				<?php submit_button( __( 'Save Settings', 'dospi' ) ); ?>
			</form>
		</div><!-- .dospi-settings-main -->

		<!-- ============================================================ -->
		<!-- Sidebar: manual run + last run info                         -->
		<!-- ============================================================ -->
		<div class="dospi-settings-sidebar">

			<div class="dospi-sidebar-box">
				<h3><?php esc_html_e( 'Manual Cleanup', 'dospi' ); ?></h3>
				<p class="description">
					<?php esc_html_e( 'Run the cleanup right now for all eligible products, regardless of the auto-delete setting.', 'dospi' ); ?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'dospi_run_scan' ); ?>
					<input type="hidden" name="action" value="dospi_run_scan" />
					<?php
					submit_button(
						__( 'Run Cleanup Now', 'dospi' ),
						'secondary',
						'dospi_manual_run',
						false
					);
					?>
				</form>
			</div>

			<?php if ( $last_run ) : ?>
			<div class="dospi-sidebar-box">
				<h3><?php esc_html_e( 'Last Cleanup Run', 'dospi' ); ?></h3>
				<ul class="dospi-last-run-info">
					<li>
						<span class="dospi-last-run-info__label"><?php esc_html_e( 'Date:', 'dospi' ); ?></span>
						<span><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $last_run ) ) ); ?></span>
					</li>
					<?php if ( ! empty( $last_run_summary ) ) : ?>
					<li>
						<span class="dospi-last-run-info__label"><?php esc_html_e( 'Products:', 'dospi' ); ?></span>
						<span><?php echo esc_html( (int) ( $last_run_summary['products'] ?? 0 ) ); ?></span>
					</li>
					<li>
						<span class="dospi-last-run-info__label"><?php esc_html_e( 'Images:', 'dospi' ); ?></span>
						<span><?php echo esc_html( (int) ( $last_run_summary['images'] ?? 0 ) ); ?></span>
					</li>
					<li>
						<span class="dospi-last-run-info__label"><?php esc_html_e( 'Freed:', 'dospi' ); ?></span>
						<span><?php echo esc_html( dospi_format_bytes( (int) ( $last_run_summary['bytes'] ?? 0 ) ) ); ?></span>
					</li>
					<?php endif; ?>
				</ul>
			</div>
			<?php endif; ?>

			<div class="dospi-sidebar-box dospi-sidebar-box--info">
				<h3><?php esc_html_e( 'How It Works', 'dospi' ); ?></h3>
				<ul>
					<li><?php esc_html_e( 'When a product goes out of stock, the date is recorded.', 'dospi' ); ?></li>
					<li><?php esc_html_e( 'After the configured number of days, non-featured gallery images become eligible for deletion.', 'dospi' ); ?></li>
					<li><?php esc_html_e( 'The featured (main) image is always preserved.', 'dospi' ); ?></li>
					<li><?php esc_html_e( 'If a product comes back in stock, its deletion timer resets.', 'dospi' ); ?></li>
					<li><?php esc_html_e( 'All deletions are logged with the product name, file, size, and date.', 'dospi' ); ?></li>
				</ul>
			</div>

		</div><!-- .dospi-settings-sidebar -->

	</div><!-- .dospi-settings-layout -->

</div><!-- .wrap -->
