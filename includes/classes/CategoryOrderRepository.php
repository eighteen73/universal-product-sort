<?php
/**
 * Category product order repository.
 *
 * @package Eighteen73\UniversalProductSort
 */

namespace Eighteen73\UniversalProductSort;

defined( 'ABSPATH' ) || exit;

/**
 * Handles persisted category-specific product ordering.
 */
class CategoryOrderRepository {

	/**
	 * Product order term meta key.
	 */
	public const META_KEY = '_universal_product_sort_category_order';

	/**
	 * Query var marker used to bypass our own pre_get_posts / posts_clauses hooks
	 * when issuing the category's backing product lookup (prevents recursion).
	 */
	public const INTERNAL_QUERY_VAR = 'universal_product_sort_internal';

	/**
	 * Runtime cache group for category order lookups.
	 */
	private const CACHE_GROUP = 'universal_product_sort';

	/**
	 * Returns category product IDs in persisted order with reconciliation.
	 *
	 * @param int $term_id Product category term ID.
	 * @return int[]
	 */
	public function get_resolved_ordered_product_ids( int $term_id ): array {
		$cache_key = $this->get_cache_key( $term_id );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$current_product_ids = $this->get_category_product_ids( $term_id );
		$stored_product_ids  = get_term_meta( $term_id, self::META_KEY, true );
		$stored_product_ids  = is_array( $stored_product_ids ) ? $this->sanitize_id_list( $stored_product_ids ) : [];

		if ( empty( $current_product_ids ) ) {
			wp_cache_set( $cache_key, [], self::CACHE_GROUP );
			return [];
		}

		$stored_product_ids = array_values(
			array_filter(
				$stored_product_ids,
				static function ( int $product_id ) use ( $current_product_ids ): bool {
					return in_array( $product_id, $current_product_ids, true );
				}
			)
		);

		$missing_product_ids = array_values( array_diff( $current_product_ids, $stored_product_ids ) );
		$resolved_order      = array_values( array_merge( $stored_product_ids, $missing_product_ids ) );

		wp_cache_set( $cache_key, $resolved_order, self::CACHE_GROUP );

		return $resolved_order;
	}

	/**
	 * Saves a category's ordered product IDs.
	 *
	 * @param int   $term_id      Product category term ID.
	 * @param int[] $product_ids  Ordered product IDs.
	 * @return int[] Saved ordered IDs after reconciliation.
	 */
	public function save_order( int $term_id, array $product_ids ): array {
		$current_product_ids = $this->get_category_product_ids( $term_id );
		$ordered_product_ids = $this->sanitize_id_list( $product_ids );

		$ordered_product_ids = array_values(
			array_filter(
				$ordered_product_ids,
				static function ( int $product_id ) use ( $current_product_ids ): bool {
					return in_array( $product_id, $current_product_ids, true );
				}
			)
		);

		$missing_product_ids = array_values( array_diff( $current_product_ids, $ordered_product_ids ) );
		$saved_order         = array_values( array_merge( $ordered_product_ids, $missing_product_ids ) );

		update_term_meta( $term_id, self::META_KEY, $saved_order );
		$this->invalidate_term_order_cache( $term_id );

		return $saved_order;
	}

	/**
	 * Invalidates cached ordering data for one category.
	 *
	 * @param int $term_id Product category term ID.
	 * @return void
	 */
	public function invalidate_term_order_cache( int $term_id ): void {
		wp_cache_delete( $this->get_cache_key( $term_id ), self::CACHE_GROUP );
	}

	/**
	 * Invalidates all category ordering caches.
	 *
	 * @return void
	 */
	public function invalidate_all_caches(): void {
		$term_ids = get_terms(
			[
				'taxonomy'   => 'product_cat',
				'fields'     => 'ids',
				'hide_empty' => false,
			]
		);

		if ( is_wp_error( $term_ids ) ) {
			return;
		}

		foreach ( $term_ids as $term_id ) {
			$this->invalidate_term_order_cache( (int) $term_id );
		}
	}

	/**
	 * Gets all products in a category using Woo's default sorting fallback.
	 *
	 * @param int $term_id Product category term ID.
	 * @return int[]
	 */
	private function get_category_product_ids( int $term_id ): array {
		$products = get_posts(
			[
				'post_type'              => 'product',
				'post_status'            => [ 'publish', 'private', 'draft', 'pending' ],
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'orderby'                => 'menu_order title',
				'order'                  => 'ASC',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				self::INTERNAL_QUERY_VAR => true,
				'tax_query'              => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					[
						'taxonomy' => 'product_cat',
						'field'    => 'term_id',
						'terms'    => $term_id,
					],
				],
			]
		);

		return $this->sanitize_id_list( $products );
	}

	/**
	 * Sanitizes a product ID list and removes duplicates.
	 *
	 * @param array<int|string> $ids Product IDs.
	 * @return int[]
	 */
	private function sanitize_id_list( array $ids ): array {
		$ids = array_map( 'absint', $ids );
		$ids = array_filter(
			$ids,
			static function ( int $id ): bool {
				return $id > 0;
			}
		);

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Generates a category cache key.
	 *
	 * @param int $term_id Product category term ID.
	 * @return string
	 */
	private function get_cache_key( int $term_id ): string {
		return 'category_order_' . $term_id;
	}
}
