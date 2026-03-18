<?php
defined( 'ABSPATH' ) || exit;

/**
 * Registers admin menus, enqueues assets, handles AJAX and form submissions,
 * and delegates page rendering to template files.
 */
class DOSPI_Admin {

	public static function init() {
		add_action( 'admin_menu',            [ __CLASS__, 'register_menus' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
		add_action( 'admin_notices',         [ __CLASS__, 'admin_notices' ] );
		add_action( 'wp_ajax_dospi_delete_product_images', [ __CLASS__, 'ajax_delete_product_images' ] );
		add_action( 'wp_ajax_dospi_bulk_delete',           [ __CLASS__, 'ajax_bulk_delete' ] );
		add_action( 'admin_post_dospi_save_settings',      [ __CLASS__, 'save_settings' ] );
		add_action( 'admin_post_dospi_run_scan',           [ __CLASS__, 'run_manual_scan' ] );
	}

	// -------------------------------------------------------------------------
	// Menu registration
	// -------------------------------------------------------------------------

	public static function register_menus() {
		$cap = 'manage_woocommerce';

		add_submenu_page(
			'woocommerce',
			__( 'Stock Image Cleaner', 'dospi' ),
			__( 'Stock Image Cleaner', 'dospi' ),
			$cap,
			'dospi',
			[ __CLASS__, 'render_pending_page' ]
		);

		add_submenu_page(
			'woocommerce',
			__( 'Image Deletion History', 'dospi' ),
			__( 'IC History', 'dospi' ),
			$cap,
			'dospi-history',
			[ __CLASS__, 'render_history_page' ]
		);

		add_submenu_page(
			'woocommerce',
			__( 'Image Cleaner Settings', 'dospi' ),
			__( 'IC Settings', 'dospi' ),
			$cap,
			'dospi-settings',
			[ __CLASS__, 'render_settings_page' ]
		);
	}

	// -------------------------------------------------------------------------
	// Assets
	// -------------------------------------------------------------------------

	public static function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, 'dospi' ) ) {
			return;
		}

		wp_enqueue_style(
			'dospi-admin',
			DOSPI_PLUGIN_URL . 'assets/css/admin.css',
			[],
			DOSPI_VERSION
		);

		wp_enqueue_script(
			'dospi-admin',
			DOSPI_PLUGIN_URL . 'assets/js/admin.js',
			[ 'jquery' ],
			DOSPI_VERSION,
			true
		);

		wp_localize_script(
			'dospi-admin',
			'dospiData',
			[
				'nonce'       => wp_create_nonce( 'dospi_nonce' ),
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'confirmOne'  => __( 'Delete all gallery images for this product? This cannot be undone.', 'dospi' ),
				'confirmBulk' => __( 'Delete gallery images from ALL selected / eligible products? This cannot be undone.', 'dospi' ),
				'deleting'    => __( 'Deleting…', 'dospi' ),
				'deleteBtn'   => __( 'Delete Images', 'dospi' ),
			]
		);
	}

	// -------------------------------------------------------------------------
	// AJAX handlers
	// -------------------------------------------------------------------------

	public static function ajax_delete_product_images() {
		check_ajax_referer( 'dospi_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'dospi' ) ], 403 );
		}

		$product_id = absint( $_POST['product_id'] ?? 0 );

		if ( ! $product_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid product ID.', 'dospi' ) ], 400 );
		}

		$result = DOSPI_Processor::delete_product_gallery_images( $product_id, 'manual' );

		wp_send_json_success( [
			'deleted'     => $result['deleted'],
			'bytes_freed' => $result['bytes_freed'],
			'mb_freed'    => round( $result['bytes_freed'] / 1048576, 2 ),
			'message'     => sprintf(
				/* translators: 1: count, 2: MB */
				__( 'Deleted %1$d image(s) — freed %2$s.', 'dospi' ),
				$result['deleted'],
				dospi_format_bytes( $result['bytes_freed'] )
			),
		] );
	}

	public static function ajax_bulk_delete() {
		check_ajax_referer( 'dospi_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'dospi' ) ], 403 );
		}

		$raw_ids     = $_POST['product_ids'] ?? [];
		$product_ids = array_filter( array_map( 'absint', (array) $raw_ids ) );

		if ( empty( $product_ids ) ) {
			wp_send_json_error( [ 'message' => __( 'No products selected.', 'dospi' ) ], 400 );
		}

		$total_deleted = 0;
		$total_bytes   = 0;

		foreach ( $product_ids as $product_id ) {
			$result         = DOSPI_Processor::delete_product_gallery_images( $product_id, 'bulk' );
			$total_deleted += $result['deleted'];
			$total_bytes   += $result['bytes_freed'];
		}

		wp_send_json_success( [
			'deleted'     => $total_deleted,
			'bytes_freed' => $total_bytes,
			'message'     => sprintf(
				/* translators: 1: images, 2: products, 3: size */
				__( 'Deleted %1$d image(s) from %2$d product(s) — freed %3$s.', 'dospi' ),
				$total_deleted,
				count( $product_ids ),
				dospi_format_bytes( $total_bytes )
			),
		] );
	}

	// -------------------------------------------------------------------------
	// Form handlers
	// -------------------------------------------------------------------------

	public static function save_settings() {
		check_admin_referer( 'dospi_save_settings' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'dospi' ) );
		}

		$threshold   = max( 1, absint( $_POST['dospi_threshold_days'] ?? 30 ) );
		$auto_delete = isset( $_POST['dospi_auto_delete'] ) ? 1 : 0;
		$frequency   = sanitize_text_field( $_POST['dospi_cron_frequency'] ?? 'daily' );

		$allowed_freqs = [ 'hourly', 'twicedaily', 'daily', 'dospi_weekly' ];
		if ( ! in_array( $frequency, $allowed_freqs, true ) ) {
			$frequency = 'daily';
		}

		update_option( 'dospi_threshold_days',  $threshold );
		update_option( 'dospi_auto_delete',      $auto_delete );
		update_option( 'dospi_cron_frequency',   $frequency );

		DOSPI_Cron::reschedule( $frequency );

		wp_safe_redirect(
			add_query_arg( [ 'page' => 'dospi-settings', 'saved' => '1' ], admin_url( 'admin.php' ) )
		);
		exit;
	}

	public static function run_manual_scan() {
		check_admin_referer( 'dospi_run_scan' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'dospi' ) );
		}

		// Temporarily enable auto-delete for this one run.
		$was_enabled = get_option( 'dospi_auto_delete', 0 );
		update_option( 'dospi_auto_delete', 1 );

		$summary = DOSPI_Processor::run_auto_cleanup();

		update_option( 'dospi_auto_delete', $was_enabled );

		wp_safe_redirect(
			add_query_arg(
				[
					'page'    => 'dospi',
					'scanned' => '1',
					'deleted' => absint( $summary['images'] ),
					'freed'   => rawurlencode( dospi_format_bytes( $summary['bytes'] ) ),
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	// -------------------------------------------------------------------------
	// Admin notices
	// -------------------------------------------------------------------------

	public static function admin_notices() {
		$screen = get_current_screen();

		if ( ! $screen || false === strpos( $screen->id, 'dospi' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>'
				. esc_html__( 'Settings saved.', 'dospi' )
				. '</p></div>';
		}

		if ( ! empty( $_GET['scanned'] ) ) {
			$deleted = absint( $_GET['deleted'] ?? 0 );
			$freed   = sanitize_text_field( rawurldecode( $_GET['freed'] ?? '0 B' ) );
			echo '<div class="notice notice-success is-dismissible"><p>'
				. sprintf(
					/* translators: 1: count, 2: size */
					esc_html__( 'Cleanup complete. Deleted %1$d image(s), freed %2$s.', 'dospi' ),
					$deleted,
					esc_html( $freed )
				)
				. '</p></div>';
		}
		// phpcs:enable
	}

	// -------------------------------------------------------------------------
	// Page rendering
	// -------------------------------------------------------------------------

	public static function render_pending_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$threshold  = (int) get_option( 'dospi_threshold_days', 30 );
		$all_items  = DOSPI_Processor::get_pending_products();
		$totals     = DOSPI_DB::get_totals();
		$last_run   = get_option( 'dospi_last_run', '' );

		// Full arrays (used for stats cards + "Delete All" IDs list).
		$eligible = array_values( array_filter( $all_items, static fn( $i ) => $i['eligible'] ) );
		$upcoming = array_values( array_filter( $all_items, static fn( $i ) => ! $i['eligible'] ) );

		// Pagination.
		$per_page        = 50;
		$eligible_page   = max( 1, absint( $_GET['ep'] ?? 1 ) );
		$upcoming_page   = max( 1, absint( $_GET['up'] ?? 1 ) );
		$eligible_pages  = max( 1, (int) ceil( count( $eligible ) / $per_page ) );
		$upcoming_pages  = max( 1, (int) ceil( count( $upcoming ) / $per_page ) );

		// Sliced arrays for the current page view.
		$eligible_paged  = array_slice( $eligible, ( $eligible_page - 1 ) * $per_page, $per_page );
		$upcoming_paged  = array_slice( $upcoming, ( $upcoming_page - 1 ) * $per_page, $per_page );
		// phpcs:enable

		include DOSPI_PLUGIN_DIR . 'templates/page-pending.php';
	}

	public static function render_history_page() {
		$per_page    = 25;
		$page        = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$history     = DOSPI_DB::get_history( $per_page, $page );
		$total_count = DOSPI_DB::get_history_count();
		$totals      = DOSPI_DB::get_totals();
		$total_pages = (int) ceil( $total_count / $per_page );

		include DOSPI_PLUGIN_DIR . 'templates/page-history.php';
	}

	public static function render_settings_page() {
		$threshold   = (int) get_option( 'dospi_threshold_days', 30 );
		$auto_delete = (int) get_option( 'dospi_auto_delete', 0 );
		$frequency   = get_option( 'dospi_cron_frequency', 'daily' );
		$next_run    = DOSPI_Cron::next_run_label();

		include DOSPI_PLUGIN_DIR . 'templates/page-settings.php';
	}

	// -------------------------------------------------------------------------
	// Shared helper
	// -------------------------------------------------------------------------

	/**
	 * Render the navigation tabs shared by all three pages.
	 *
	 * @param string $active Slug of the currently active tab.
	 */
	public static function render_nav( $active ) {
		$tabs = [
			'dospi'          => __( 'Pending Deletions', 'dospi' ),
			'dospi-history'  => __( 'History', 'dospi' ),
			'dospi-settings' => __( 'Settings', 'dospi' ),
		];

		echo '<nav class="nav-tab-wrapper dospi-nav" aria-label="' . esc_attr__( 'Plugin sections', 'dospi' ) . '">';

		foreach ( $tabs as $slug => $label ) {
			$class = ( $active === $slug ) ? 'nav-tab nav-tab-active' : 'nav-tab';
			printf(
				'<a href="%s" class="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . $slug ) ),
				esc_attr( $class ),
				esc_html( $label )
			);
		}

		echo '</nav>';
	}
}
