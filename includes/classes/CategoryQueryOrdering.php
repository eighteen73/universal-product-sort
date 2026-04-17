<?php
/**
 * Category query ordering integration.
 *
 * @package Eighteen73\UniversalProductSort
 */

namespace Eighteen73\UniversalProductSort;

use WP_Query;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Applies category-specific product ordering to frontend queries.
 */
class CategoryQueryOrdering {

	/**
	 * Query var key for carrying resolved ordered IDs.
	 */
	private const QUERY_VAR_ORDER_IDS = 'universal_product_sort_order_ids';

	/**
	 * Category order repository.
	 *
	 * @var CategoryOrderRepository
	 */
	private CategoryOrderRepository $repository;

	/**
	 * Constructor.
	 *
	 * @param CategoryOrderRepository $repository Category order repository.
	 */
	public function __construct( CategoryOrderRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Registers query hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'pre_get_posts', [ $this, 'capture_category_ordering' ] );
		add_filter( 'posts_clauses', [ $this, 'apply_category_ordering_clauses' ], 20, 2 );
	}

	/**
	 * Resolves and stores category ordering context on matching product queries.
	 *
	 * @param WP_Query $query Query object.
	 * @return void
	 */
	public function capture_category_ordering( WP_Query $query ): void {
		if ( $query->get( CategoryOrderRepository::INTERNAL_QUERY_VAR ) ) {
			return;
		}

		if ( is_admin() && ! wp_doing_ajax() && ! $this->is_admin_product_sort_request() ) {
			return;
		}

		if ( ! $this->is_product_query( $query ) ) {
			return;
		}

		if ( ! $this->should_apply_custom_order( $query ) ) {
			return;
		}

		$term_id = $this->resolve_category_term_id( $query );
		if ( $term_id <= 0 ) {
			return;
		}

		$ordered_ids = $this->repository->get_resolved_ordered_product_ids( $term_id );
		if ( empty( $ordered_ids ) ) {
			return;
		}

		$query->set( self::QUERY_VAR_ORDER_IDS, $ordered_ids );
	}

	/**
	 * Injects custom ORDER BY clause based on category term order.
	 *
	 * @param array    $clauses SQL clauses.
	 * @param WP_Query $query   Query object.
	 * @return array
	 */
	public function apply_category_ordering_clauses( array $clauses, WP_Query $query ): array {
		if ( $query->get( CategoryOrderRepository::INTERNAL_QUERY_VAR ) ) {
			return $clauses;
		}

		$ordered_ids = $query->get( self::QUERY_VAR_ORDER_IDS );
		if ( ! is_array( $ordered_ids ) || empty( $ordered_ids ) ) {
			return $clauses;
		}

		$ordered_ids = array_values( array_filter( array_map( 'absint', $ordered_ids ) ) );
		if ( empty( $ordered_ids ) ) {
			return $clauses;
		}

		global $wpdb;
		$ordered_ids_sql = implode( ',', $ordered_ids );

		$clauses['orderby'] = sprintf(
			'CASE WHEN %1$s.ID IN (%2$s) THEN 0 ELSE 1 END, FIELD(%1$s.ID, %2$s), %1$s.menu_order ASC, %1$s.post_title ASC',
			$wpdb->posts,
			$ordered_ids_sql
		);

		return $clauses;
	}

	/**
	 * Detects the WooCommerce admin Products "Sorting" list screen, where we want
	 * our per-category order to drive the listed rows.
	 *
	 * @return bool
	 */
	private function is_admin_product_sort_request(): bool {
		if ( ! is_admin() || wp_doing_ajax() ) {
			return false;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$post_type     = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		$orderby_param = isset( $_GET['orderby'] ) ? rawurldecode( sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) ) : '';
		$category_slug = isset( $_GET['product_cat'] ) ? sanitize_title( wp_unslash( $_GET['product_cat'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'product' !== $post_type || 'menu_order title' !== $orderby_param || '' === $category_slug ) {
			return false;
		}

		return true;
	}

	/**
	 * Determines whether query targets WooCommerce products.
	 *
	 * @param WP_Query $query Query object.
	 * @return bool
	 */
	private function is_product_query( WP_Query $query ): bool {
		if ( $query->is_tax( 'product_cat' ) ) {
			return true;
		}

		$post_type = $query->get( 'post_type' );
		if ( is_string( $post_type ) && 'product' === $post_type ) {
			return true;
		}

		if ( is_array( $post_type ) && in_array( 'product', $post_type, true ) ) {
			return true;
		}

		$tax_query = $query->get( 'tax_query' );
		if ( ! is_array( $tax_query ) ) {
			return false;
		}

		foreach ( $tax_query as $clause ) {
			if ( is_array( $clause ) && isset( $clause['taxonomy'] ) && 'product_cat' === $clause['taxonomy'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Determines if query ordering should be overridden by category order.
	 *
	 * @param WP_Query $query Query object.
	 * @return bool
	 */
	private function should_apply_custom_order( WP_Query $query ): bool {
		// If the visitor hasn't explicitly chosen a sort order via the URL, our
		// per-category order should win over the site's default catalog orderby
		// (which WooCommerce may set to 'date', 'popularity', etc.).
		if ( ! isset( $_GET['orderby'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		$orderby = $query->get( 'orderby' );
		if ( ! is_string( $orderby ) || '' === $orderby ) {
			return true;
		}

		$normalized_orderby = strtolower( trim( $orderby ) );
		if ( '' === $normalized_orderby ) {
			return true;
		}

		return in_array(
			$normalized_orderby,
			[
				'menu_order',
				'menu_order title',
				'post__in',
			],
			true
		);
	}

	/**
	 * Resolves a product category term ID from query vars.
	 *
	 * @param WP_Query $query Query object.
	 * @return int
	 */
	private function resolve_category_term_id( WP_Query $query ): int {
		if ( $query->is_tax( 'product_cat' ) ) {
			$queried_object = $query->get_queried_object();
			if ( $queried_object instanceof WP_Term ) {
				return (int) $queried_object->term_id;
			}
		}

		$product_cat_slug = $query->get( 'product_cat' );
		if ( is_string( $product_cat_slug ) && '' !== $product_cat_slug ) {
			$term = get_term_by( 'slug', $product_cat_slug, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				return (int) $term->term_id;
			}
		}

		$tax_query = $query->get( 'tax_query' );
		if ( ! is_array( $tax_query ) ) {
			return 0;
		}

		foreach ( $tax_query as $clause ) {
			if ( ! is_array( $clause ) || ( $clause['taxonomy'] ?? '' ) !== 'product_cat' ) {
				continue;
			}

			$terms = $clause['terms'] ?? [];
			if ( ! is_array( $terms ) || empty( $terms ) ) {
				continue;
			}

			$first_term = reset( $terms );
			if ( is_numeric( $first_term ) ) {
				return absint( $first_term );
			}

			if ( is_string( $first_term ) ) {
				$term = get_term_by( 'slug', sanitize_title( $first_term ), 'product_cat' );
				if ( $term && ! is_wp_error( $term ) ) {
					return (int) $term->term_id;
				}
			}
		}

		return 0;
	}
}
