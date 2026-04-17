<?php
/**
 * Plugin Name:       Universal Product Sort
 * Plugin URI:        https://eighteen73.co.uk
 * Update URI:        https://eighteen73.co.uk
 * Description:       Category-specific product ordering for WooCommerce using native admin drag-and-drop sorting.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      7.4
 * Requires Plugins:
 * Author:            eighteen73
 * Author URI:        https://eighteen73.co.uk
 * Text Domain:       universal-product-sort
 * Domain Path:       /languages
 *
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package           Eighteen73\UniversalProductSort
 */

namespace Eighteen73\UniversalProductSort;

defined( 'ABSPATH' ) || exit;

// Useful global constants.
define( 'UNIVERSAL_PRODUCT_SORT_URL', plugin_dir_url( __FILE__ ) );
define( 'UNIVERSAL_PRODUCT_SORT_PATH', plugin_dir_path( __FILE__ ) );
define( 'UNIVERSAL_PRODUCT_SORT_INC', UNIVERSAL_PRODUCT_SORT_PATH . 'includes/' );

// Require the autoloader.
$autoloader = UNIVERSAL_PRODUCT_SORT_PATH . '/vendor/autoload.php';

if ( file_exists( $autoloader ) ) {
	require_once $autoloader;
} else {
	add_action(
		'admin_notices',
		function () {
			printf(
				'<div class="notice notice-error"><p><strong>%s</strong>: %s</p></div>',
				esc_html__( 'Universal Product Sort', 'universal-product-sort' ),
				sprintf(
					/* translators: %s: composer install command */
					esc_html__( 'Composer dependencies not found. Please run %s to install required dependencies.', 'universal-product-sort' ),
					'composer install'
				)
			);
		}
	);
	return;
}

// Initialise the plugin.
Plugin::instance()->setup();

// Register activation and deactivation hooks.
register_activation_hook( __FILE__, [ Plugin::class, 'activation' ] );
register_deactivation_hook( __FILE__, [ Plugin::class, 'deactivation' ] );
