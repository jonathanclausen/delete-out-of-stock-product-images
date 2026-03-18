<?php
/**
 * Plugin Name: Delete Out-of-Stock Product Images
 * Plugin URI:  https://github.com/
 * Description: Automatically removes WooCommerce product gallery images after products have been out of stock for a configurable number of days, keeping only the featured image. Includes a dashboard for reviewing pending deletions and a full deletion history with storage savings.
 * Version:     1.0.0
 * Author:      Your Name
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: dospi
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * WC requires at least: 5.0
 */

defined( 'ABSPATH' ) || exit;

define( 'DOSPI_VERSION',    '1.0.0' );
define( 'DOSPI_PLUGIN_FILE', __FILE__ );
define( 'DOSPI_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'DOSPI_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );

require_once DOSPI_PLUGIN_DIR . 'includes/class-dospi-db.php';
require_once DOSPI_PLUGIN_DIR . 'includes/class-dospi-tracker.php';
require_once DOSPI_PLUGIN_DIR . 'includes/class-dospi-processor.php';
require_once DOSPI_PLUGIN_DIR . 'includes/class-dospi-cron.php';
require_once DOSPI_PLUGIN_DIR . 'includes/class-dospi-admin.php';

register_activation_hook( __FILE__, 'dospi_activate' );
register_deactivation_hook( __FILE__, 'dospi_deactivate' );

function dospi_activate() {
	DOSPI_DB::create_tables();
	DOSPI_Cron::schedule();
}

function dospi_deactivate() {
	DOSPI_Cron::unschedule();
}

add_action( 'plugins_loaded', 'dospi_init' );

function dospi_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'dospi_wc_missing_notice' );
		return;
	}

	DOSPI_Tracker::init();
	DOSPI_Cron::init();
	DOSPI_Admin::init();
}

function dospi_wc_missing_notice() {
	echo '<div class="notice notice-error"><p>'
		. esc_html__( 'Delete Out-of-Stock Product Images requires WooCommerce to be active.', 'dospi' )
		. '</p></div>';
}

/**
 * Format bytes into a human-readable string.
 */
function dospi_format_bytes( $bytes, $precision = 2 ) {
	if ( $bytes <= 0 ) {
		return '0 B';
	}
	$units = [ 'B', 'KB', 'MB', 'GB', 'TB' ];
	$i     = (int) floor( log( $bytes, 1024 ) );
	$i     = min( $i, count( $units ) - 1 );
	return round( $bytes / pow( 1024, $i ), $precision ) . ' ' . $units[ $i ];
}
