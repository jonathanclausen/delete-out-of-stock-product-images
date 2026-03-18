<?php
defined( 'ABSPATH' ) || exit;

/**
 * Core business logic: scanning products and performing image deletion.
 */
class DOSPI_Processor {

	/**
	 * Retrieve IDs of all published, out-of-stock products.
	 *
	 * @return int[]
	 */
	public static function get_oos_product_ids() {
		$args = [
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				[
					'key'   => '_stock_status',
					'value' => 'outofstock',
				],
			],
		];

		return get_posts( $args );
	}

	/**
	 * Build a list of products that have gallery images and are at or approaching the threshold.
	 *
	 * Optimised to use the minimum number of DB queries regardless of catalogue size:
	 *   1. One query — OOS products that already have a gallery (pre-filtered).
	 *   2. One query — prime ALL product meta (no per-product meta queries in the loop).
	 *   3. One query — prime ALL gallery attachment meta.
	 *   4. Per-product loop uses only cache hits + a fast filesize estimate.
	 *
	 * @param  int|null $threshold_days Override threshold (defaults to saved option).
	 * @return array[]
	 */
	public static function get_pending_products( $threshold_days = null ) {
		if ( null === $threshold_days ) {
			$threshold_days = (int) get_option( 'dospi_threshold_days', 30 );
		}

		// Pre-filter at query level: only OOS products that already have gallery images.
		// This avoids loading products we'd immediately skip in the loop.
		$args = [
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'AND',
				[
					'key'   => '_stock_status',
					'value' => 'outofstock',
				],
				[
					'key'     => '_product_image_gallery',
					'value'   => '',
					'compare' => '!=',
				],
			],
		];

		$product_ids = get_posts( $args );

		if ( empty( $product_ids ) ) {
			return [];
		}

		// One DB query primes ALL product meta — subsequent get_post_meta() calls are cache hits.
		update_postmeta_cache( $product_ids );

		// Build gallery map from cache and collect every attachment ID we'll need.
		$gallery_map     = [];
		$all_gallery_ids = [];

		foreach ( $product_ids as $product_id ) {
			$featured_id = (int) get_post_meta( $product_id, '_thumbnail_id', true );
			$gallery_raw = (string) get_post_meta( $product_id, '_product_image_gallery', true );
			$ids         = array_filter( array_map( 'absint', explode( ',', $gallery_raw ) ) );
			$ids         = array_values(
				array_filter( $ids, static fn( $id ) => $id > 0 && $id !== $featured_id )
			);

			if ( ! empty( $ids ) ) {
				$gallery_map[ $product_id ] = $ids;
				foreach ( $ids as $id ) {
					$all_gallery_ids[] = $id;
				}
			}
		}

		if ( empty( $all_gallery_ids ) ) {
			return [];
		}

		// One DB query primes ALL attachment meta — get_attached_file() calls become cache hits.
		update_postmeta_cache( array_unique( $all_gallery_ids ) );

		$pending = [];

		foreach ( $product_ids as $product_id ) {
			if ( empty( $gallery_map[ $product_id ] ) ) {
				continue;
			}

			$product = wc_get_product( $product_id );

			if ( ! $product ) {
				continue;
			}

			$gallery_ids = $gallery_map[ $product_id ];

			// For variable products, include per-variation images (prime their meta too).
			if ( $product->is_type( 'variable' ) ) {
				$variation_ids = $product->get_children();

				if ( ! empty( $variation_ids ) ) {
					update_postmeta_cache( $variation_ids );
					$featured_id = (int) $product->get_image_id();

					foreach ( $variation_ids as $variation_id ) {
						$var_img = (int) get_post_meta( $variation_id, '_thumbnail_id', true );

						if ( $var_img > 0 && $var_img !== $featured_id && ! in_array( $var_img, $gallery_ids, true ) ) {
							$gallery_ids[] = $var_img;
						}
					}
				}
			}

			$days = DOSPI_Tracker::days_out_of_stock( $product_id );

			// Fast size estimate for the listing: original file only, no thumbnail traversal.
			// Full disk size (all generated sizes) is calculated during actual deletion.
			$total_size = self::calculate_gallery_size_fast( $gallery_ids );

			$pending[] = [
				'product_id'  => $product_id,
				'product'     => $product,
				'days_oos'    => $days,
				'oos_since'   => DOSPI_Tracker::get_oos_since( $product_id ),
				'gallery_ids' => $gallery_ids,
				'image_count' => count( $gallery_ids ),
				'total_size'  => $total_size,
				'eligible'    => $days >= $threshold_days,
			];
		}

		usort(
			$pending,
			static function ( $a, $b ) {
				if ( $a['eligible'] !== $b['eligible'] ) {
					return $a['eligible'] ? -1 : 1;
				}
				return $b['days_oos'] - $a['days_oos'];
			}
		);

		return $pending;
	}

	/**
	 * Return all deletable image IDs for a product:
	 *   - Parent gallery images (excluding the featured image)
	 *   - For variable products: each variation's dedicated image (excluding any
	 *     image already accounted for above and the parent featured image)
	 *
	 * @param  int $product_id
	 * @return int[]
	 */
	public static function get_gallery_image_ids( $product_id ) {
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			return [];
		}

		$featured_id = (int) $product->get_image_id();

		// Parent gallery images.
		$gallery = array_map( 'absint', (array) $product->get_gallery_image_ids() );

		// For variable products, collect per-variation images too.
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation_image_id = (int) get_post_meta( $variation_id, '_thumbnail_id', true );

				if ( $variation_image_id > 0 ) {
					$gallery[] = $variation_image_id;
				}
			}
		}

		// Deduplicate and ensure the featured image is never deleted.
		return array_values(
			array_unique(
				array_filter(
					$gallery,
					static function ( $id ) use ( $featured_id ) {
						return $id > 0 && $id !== $featured_id;
					}
				)
			)
		);
	}

	/**
	 * Calculate the total on-disk size (original + all generated sizes) for
	 * a list of attachment IDs. Used during actual deletion for accurate logging.
	 *
	 * @param  int[] $attachment_ids
	 * @return int   Total bytes.
	 */
	public static function calculate_gallery_size( $attachment_ids ) {
		$total = 0;

		foreach ( $attachment_ids as $att_id ) {
			$total += self::get_attachment_disk_size( $att_id );
		}

		return $total;
	}

	/**
	 * Lightweight size estimate for the listing page: original file only, no
	 * thumbnail traversal. get_attached_file() is a cache hit after
	 * update_postmeta_cache(), so this avoids most of the disk I/O overhead.
	 *
	 * @param  int[] $attachment_ids
	 * @return int   Total bytes.
	 */
	public static function calculate_gallery_size_fast( $attachment_ids ) {
		$total = 0;

		foreach ( $attachment_ids as $att_id ) {
			$file = get_attached_file( $att_id );

			if ( $file && file_exists( $file ) ) {
				$total += (int) filesize( $file );
			}
		}

		return $total;
	}

	/**
	 * Return the full on-disk size for a single attachment, including all
	 * generated image sizes (thumbnails etc.).
	 *
	 * @param  int $attachment_id
	 * @return int Bytes.
	 */
	public static function get_attachment_disk_size( $attachment_id ) {
		$file = get_attached_file( $attachment_id );

		if ( ! $file || ! file_exists( $file ) ) {
			return 0;
		}

		$total    = (int) filesize( $file );
		$metadata = wp_get_attachment_metadata( $attachment_id );

		if ( isset( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			$upload_dir = dirname( $file );

			foreach ( $metadata['sizes'] as $size_data ) {
				$size_file = $upload_dir . '/' . $size_data['file'];
				if ( file_exists( $size_file ) ) {
					$total += (int) filesize( $size_file );
				}
			}
		}

		return $total;
	}

	/**
	 * Delete all gallery images for a product, log each deletion, and clear the
	 * product's gallery.
	 *
	 * @param  int    $product_id
	 * @param  string $deletion_type 'manual' | 'bulk' | 'automatic'
	 * @return array{deleted: int, bytes_freed: int, errors: string[]}
	 */
	public static function delete_product_gallery_images( $product_id, $deletion_type = 'manual' ) {
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			return [
				'deleted'     => 0,
				'bytes_freed' => 0,
				'errors'      => [ 'Product not found.' ],
			];
		}

		$gallery_ids  = self::get_gallery_image_ids( $product_id );
		$deleted      = 0;
		$bytes_freed  = 0;
		$errors       = [];
		$product_name = $product->get_name();
		$product_sku  = $product->get_sku();

		foreach ( $gallery_ids as $att_id ) {
			$file      = get_attached_file( $att_id );
			$file_size = self::get_attachment_disk_size( $att_id );
			$file_name = $file ? basename( $file ) : '';

			// Force-delete bypasses the WP trash.
			$result = wp_delete_attachment( $att_id, true );

			if ( $result ) {
				DOSPI_DB::log_deletion(
					$product_id,
					$product_name,
					$product_sku,
					$att_id,
					$file_name,
					$file_size,
					$deletion_type
				);
				$deleted++;
				$bytes_freed += $file_size;
			} else {
				$errors[] = sprintf( 'Failed to delete attachment ID %d.', $att_id );
			}
		}

		if ( $deleted > 0 ) {
			$product->set_gallery_image_ids( [] );
			$product->save();
		}

		return compact( 'deleted', 'bytes_freed', 'errors' );
	}

	/**
	 * Run the automatic cleanup pass. Only operates when auto-delete is enabled.
	 *
	 * @return array{products: int, images: int, bytes: int}
	 */
	public static function run_auto_cleanup() {
		if ( ! get_option( 'dospi_auto_delete', 0 ) ) {
			return [ 'products' => 0, 'images' => 0, 'bytes' => 0 ];
		}

		$threshold = (int) get_option( 'dospi_threshold_days', 30 );
		$pending   = self::get_pending_products( $threshold );
		$summary   = [ 'products' => 0, 'images' => 0, 'bytes' => 0 ];

		foreach ( $pending as $item ) {
			if ( ! $item['eligible'] ) {
				continue;
			}

			$result = self::delete_product_gallery_images( $item['product_id'], 'automatic' );

			if ( $result['deleted'] > 0 ) {
				$summary['products']++;
				$summary['images']  += $result['deleted'];
				$summary['bytes']   += $result['bytes_freed'];
			}
		}

		update_option( 'dospi_last_run', current_time( 'mysql' ) );
		update_option( 'dospi_last_run_summary', $summary );

		return $summary;
	}
}
