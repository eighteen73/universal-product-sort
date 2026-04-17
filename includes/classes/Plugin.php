<?php
/**
 * Main plugin class.
 *
 * @package Eighteen73\UniversalProductSort
 */

namespace Eighteen73\UniversalProductSort;

defined( 'ABSPATH' ) || exit;

/**
 * Main Plugin class.
 */
class Plugin {

	use Singleton;

	/**
	 * Category order repository service.
	 *
	 * @var CategoryOrderRepository
	 */
	private CategoryOrderRepository $category_order_repository;

	/**
	 * Admin ordering service.
	 *
	 * @var AdminOrdering
	 */
	private AdminOrdering $admin_ordering;

	/**
	 * Frontend query ordering service.
	 *
	 * @var CategoryQueryOrdering
	 */
	private CategoryQueryOrdering $category_query_ordering;

	/**
	 * Setup the plugin.
	 *
	 * @return void
	 */
	public function setup(): void {
		$this->category_order_repository = new CategoryOrderRepository();
		$this->admin_ordering            = new AdminOrdering( $this->category_order_repository );
		$this->category_query_ordering   = new CategoryQueryOrdering( $this->category_order_repository );

		add_action( 'init', [ $this, 'load_textdomain' ] );
		add_action( 'wp', [ $this->category_query_ordering, 'register_hooks' ] );
		add_action( 'admin_init', [ $this->admin_ordering, 'register_hooks' ] );
	}

	/**
	 * Load plugin textdomain.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'universal-product-sort',
			false,
			UNIVERSAL_PRODUCT_SORT_PATH . '/languages'
		);
	}

	/**
	 * Plugin activation.
	 *
	 * @return void
	 */
	public static function activation(): void {}

	/**
	 * Plugin deactivation.
	 *
	 * @return void
	 */
	public static function deactivation(): void {}
}
