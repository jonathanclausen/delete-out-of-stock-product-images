<?php
defined( 'ABSPATH' ) || exit;

/**
 * Tracks when products go out of stock by storing a timestamp in post meta.
 */
class DOSPI_Tracker {

	const META_KEY = '_dospi_oos_since';

	public static function init() {
		add_action( 'woocommerce_product_set_stock_status', [ __CLASS__, 'on_stock_status_change' ], 10, 3 );
	}

	/**
	 * When a product's stock status changes, record or clear the out-of-stock date.
	 *
	 * @param int    $product_id   Product post ID.
	 * @param string $stock_status New stock status ('instock', 'outofstock', 'onbackorder').
	 * @param object $product      WC_Product instance.
	 */
	public static function on_stock_status_change( $product_id, $stock_status, $product ) {
		if ( 'outofstock' === $stock_status ) {
			// Only set once — preserve the original date if already set.
			if ( ! get_post_meta( $product_id, self::META_KEY, true ) ) {
				update_post_meta( $product_id, self::META_KEY, current_time( 'mysql' ) );
			}
		} else {
			// Product is back in stock; clear the tracking date.
			delete_post_meta( $product_id, self::META_KEY );
		}
	}

	/**
	 * Return the datetime string for when the product went out of stock.
	 * Falls back to the post's last modified date for pre-existing OOS products.
	 *
	 * @param  int    $product_id
	 * @return string MySQL datetime string.
	 */
	public static function get_oos_since( $product_id ) {
		$since = get_post_meta( $product_id, self::META_KEY, true );

		if ( ! $since ) {
			$post  = get_post( $product_id );
			$since = $post ? $post->post_modified : current_time( 'mysql' );
			// Persist so the next call is instant.
			update_post_meta( $product_id, self::META_KEY, $since );
		}

		return $since;
	}

	/**
	 * Return the number of whole days a product has been out of stock.
	 *
	 * @param  int $product_id
	 * @return int
	 */
	public static function days_out_of_stock( $product_id ) {
		$since = self::get_oos_since( $product_id );

		if ( ! $since ) {
			return 0;
		}

		$diff = time() - strtotime( $since );

		return (int) floor( $diff / DAY_IN_SECONDS );
	}
}
