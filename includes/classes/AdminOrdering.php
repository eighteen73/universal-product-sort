<?php
/**
 * Admin sorting integration.
 *
 * @package Eighteen73\UniversalProductSort
 */

namespace Eighteen73\UniversalProductSort;

use WP_Screen;

defined( 'ABSPATH' ) || exit;

/**
 * Integrates category-specific sorting into WooCommerce's native drag-and-drop screen.
 */
class AdminOrdering {

	/**
	 * AJAX nonce action name.
	 */
	private const NONCE_ACTION = 'universal_product_sort_ordering';

	/**
	 * Category order repository.
	 *
	 * @var CategoryOrderRepository
	 */
	private CategoryOrderRepository $repository;

	/**
	 * Constructor.
	 *
	 * @param CategoryOrderRepository $repository Category order repository service.
	 */
	public function __construct( CategoryOrderRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_enqueue_scripts', [ $this, 'maybe_enqueue_sorting_script' ] );
		add_action( 'wp_ajax_universal_product_sort_ordering', [ $this, 'handle_category_sorting' ] );

		add_action( 'set_object_terms', [ $this, 'maybe_invalidate_cache_for_product_terms' ], 10, 6 );
		add_action( 'created_product_cat', [ $this, 'invalidate_term_cache' ], 10, 1 );
		add_action( 'edited_product_cat', [ $this, 'invalidate_term_cache' ], 10, 1 );
		add_action( 'delete_product_cat', [ $this, 'invalidate_term_cache' ], 10, 1 );
	}

	/**
	 * Enqueues category-aware product ordering script on sorting screen.
	 *
	 * @return void
	 */
	public function maybe_enqueue_sorting_script(): void {
		$category_slug = $this->get_current_product_category_slug();
		if ( '' === $category_slug || ! $this->is_sorting_screen() ) {
			return;
		}

		wp_dequeue_script( 'woocommerce_product_ordering' );
		wp_deregister_script( 'woocommerce_product_ordering' );

		wp_enqueue_script(
			'universal-product-sort-ordering',
			UNIVERSAL_PRODUCT_SORT_URL . 'assets/js/admin-product-ordering.js',
			[ 'jquery', 'jquery-ui-sortable' ],
			'0.1.0',
			true
		);

		wp_localize_script(
			'universal-product-sort-ordering',
			'universalProductSortOrdering',
			[
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( self::NONCE_ACTION ),
				'categorySlug' => $category_slug,
			]
		);
	}

	/**
	 * Handles category-specific drag-and-drop product sorting.
	 *
	 * @return void
	 */
	public function handle_category_sorting(): void {
		if ( ! current_user_can( 'edit_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			wp_send_json_error( [ 'message' => esc_html__( 'You are not allowed to reorder products.', 'universal-product-sort' ) ], 403 );
		}

		check_ajax_referer( self::NONCE_ACTION, 'security' );

		$product_id    = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$previous_id   = isset( $_POST['previd'] ) ? absint( wp_unslash( $_POST['previd'] ) ) : 0;
		$next_id       = isset( $_POST['nextid'] ) ? absint( wp_unslash( $_POST['nextid'] ) ) : 0;
		$category_slug = isset( $_POST['product_cat'] ) ? sanitize_title( wp_unslash( $_POST['product_cat'] ) ) : '';

		if ( $product_id <= 0 || '' === $category_slug ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Missing required sorting data.', 'universal-product-sort' ) ], 400 );
		}

		$term = get_term_by( 'slug', $category_slug, 'product_cat' );
		if ( ! $term || is_wp_error( $term ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Unable to determine product category for sorting.', 'universal-product-sort' ) ], 400 );
		}

		$term_id = (int) $term->term_id;

		if ( ! has_term( $term_id, 'product_cat', $product_id ) ) {
			wp_send_json_error( [ 'message' => esc_html__( 'Selected product is not in the chosen category.', 'universal-product-sort' ) ], 400 );
		}

		$current_order = $this->repository->get_resolved_ordered_product_ids( $term_id );
		$new_order     = $this->move_product_within_order( $current_order, $product_id, $previous_id, $next_id );
		$saved_order   = $this->repository->save_order( $term_id, $new_order );

		$menu_orders = [];
		foreach ( $saved_order as $index => $ordered_product_id ) {
			$menu_orders[ $ordered_product_id ] = (string) $index;
		}

		wp_send_json_success(
			[
				'menu_orders' => $menu_orders,
			]
		);
	}

	/**
	 * Invalidates affected category cache when product terms are changed.
	 *
	 * @param int          $object_id  Object ID.
	 * @param array|string $terms      Term IDs/slugs.
	 * @param int[]        $tt_ids     Term taxonomy IDs.
	 * @param string       $taxonomy   Taxonomy name.
	 * @param bool         $append     Whether terms are appended.
	 * @param int[]        $old_tt_ids Previous term taxonomy IDs.
	 * @return void
	 */
	public function maybe_invalidate_cache_for_product_terms( int $object_id, $terms, array $tt_ids, string $taxonomy, bool $append, array $old_tt_ids ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( 'product_cat' !== $taxonomy || 'product' !== get_post_type( $object_id ) ) {
			return;
		}

		// Product term relations changed; invalidate in-memory category caches.
		$this->repository->invalidate_all_caches();
		$this->clear_compatibility_transients();
	}

	/**
	 * Invalidates cache when category terms are edited/deleted/created.
	 *
	 * @param int $term_id Category term ID.
	 * @return void
	 */
	public function invalidate_term_cache( int $term_id ): void {
		$this->repository->invalidate_term_order_cache( $term_id );
		$this->clear_compatibility_transients();
	}

	/**
	 * Checks whether current screen is Woo's manual sorting list view.
	 *
	 * @return bool
	 */
	private function is_sorting_screen(): bool {
		$screen = get_current_screen();
		if ( ! $screen instanceof WP_Screen || 'edit-product' !== $screen->id ) {
			return false;
		}

		$orderby = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$orderby = rawurldecode( $orderby );

		return 'menu_order title' === $orderby;
	}

	/**
	 * Gets current category filter slug from admin query string.
	 *
	 * @return string
	 */
	private function get_current_product_category_slug(): string {
		if ( ! isset( $_GET['product_cat'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}

		$category_slug = sanitize_title( wp_unslash( $_GET['product_cat'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $category_slug ) {
			return '';
		}

		$term = get_term_by( 'slug', $category_slug, 'product_cat' );
		if ( ! $term || is_wp_error( $term ) ) {
			return '';
		}

		return $category_slug;
	}

	/**
	 * Repositions a moved product within an ordered product ID list.
	 *
	 * @param int[] $ordered_ids Existing ordered IDs.
	 * @param int   $product_id  Product being moved.
	 * @param int   $previous_id Product directly above moved row.
	 * @param int   $next_id     Product directly below moved row.
	 * @return int[]
	 */
	private function move_product_within_order( array $ordered_ids, int $product_id, int $previous_id, int $next_id ): array {
		$ordered_ids = array_values( array_unique( array_map( 'absint', $ordered_ids ) ) );

		if ( ! in_array( $product_id, $ordered_ids, true ) ) {
			$ordered_ids[] = $product_id;
		}

		$ordered_ids = array_values(
			array_filter(
				$ordered_ids,
				static function ( int $id ) use ( $product_id ): bool {
					return $id !== $product_id;
				}
			)
		);

		$inserted = false;

		if ( $previous_id > 0 ) {
			$previous_index = array_search( $previous_id, $ordered_ids, true );
			if ( false !== $previous_index ) {
				array_splice( $ordered_ids, $previous_index + 1, 0, [ $product_id ] );
				$inserted = true;
			}
		}

		if ( ! $inserted && $next_id > 0 ) {
			$next_index = array_search( $next_id, $ordered_ids, true );
			if ( false !== $next_index ) {
				array_splice( $ordered_ids, $next_index, 0, [ $product_id ] );
				$inserted = true;
			}
		}

		if ( ! $inserted ) {
			$ordered_ids[] = $product_id;
		}

		return array_values( $ordered_ids );
	}
}
