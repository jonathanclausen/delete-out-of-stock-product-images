<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles all database operations: table creation and history CRUD.
 */
class DOSPI_DB {

	const TABLE_SUFFIX = 'dospi_history';

	public static function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	public static function create_tables() {
		global $wpdb;

		$table           = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE IF NOT EXISTS {$table} (
			id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			product_id      BIGINT UNSIGNED NOT NULL,
			product_name    VARCHAR(255)    NOT NULL DEFAULT '',
			product_sku     VARCHAR(100)    NOT NULL DEFAULT '',
			attachment_id   BIGINT UNSIGNED NOT NULL,
			file_name       VARCHAR(255)    NOT NULL DEFAULT '',
			file_size       BIGINT UNSIGNED NOT NULL DEFAULT 0,
			deleted_at      DATETIME        NOT NULL,
			deletion_type   VARCHAR(20)     NOT NULL DEFAULT 'manual',
			PRIMARY KEY  (id),
			KEY product_id (product_id),
			KEY deleted_at (deleted_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'dospi_db_version', DOSPI_VERSION );
	}

	/**
	 * Log a single deleted attachment to the history table.
	 */
	public static function log_deletion( $product_id, $product_name, $product_sku, $attachment_id, $file_name, $file_size, $deletion_type = 'manual' ) {
		global $wpdb;

		$wpdb->insert(
			self::get_table_name(),
			[
				'product_id'    => absint( $product_id ),
				'product_name'  => sanitize_text_field( $product_name ),
				'product_sku'   => sanitize_text_field( $product_sku ),
				'attachment_id' => absint( $attachment_id ),
				'file_name'     => sanitize_text_field( $file_name ),
				'file_size'     => absint( $file_size ),
				'deleted_at'    => current_time( 'mysql' ),
				'deletion_type' => sanitize_text_field( $deletion_type ),
			],
			[ '%d', '%s', '%s', '%d', '%s', '%d', '%s', '%s' ]
		);
	}

	/**
	 * Retrieve paginated history rows, newest first.
	 */
	public static function get_history( $per_page = 20, $page = 1 ) {
		global $wpdb;

		$table  = self::get_table_name();
		$offset = ( max( 1, $page ) - 1 ) * $per_page;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} ORDER BY deleted_at DESC LIMIT %d OFFSET %d", // phpcs:ignore
				$per_page,
				$offset
			)
		);
	}

	/**
	 * Total number of history rows.
	 */
	public static function get_history_count() {
		global $wpdb;
		$table = self::get_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore
	}

	/**
	 * Aggregate totals: total images deleted and total bytes freed.
	 */
	public static function get_totals() {
		global $wpdb;
		$table = self::get_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( "SELECT COUNT(*) AS total_images, SUM(file_size) AS total_bytes, COUNT(DISTINCT product_id) AS total_products FROM {$table}" ); // phpcs:ignore
	}

	/**
	 * History rows for a single product.
	 */
	public static function get_history_by_product( $product_id ) {
		global $wpdb;
		$table = self::get_table_name();

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE product_id = %d ORDER BY deleted_at DESC", // phpcs:ignore
				$product_id
			)
		);
	}
}
