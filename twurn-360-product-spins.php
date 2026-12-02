<?php
/**
 * Plugin Name:       Twurn – 360° Product Spins for WooCommerce
 * Plugin URI:        https://twurn.com/woocommerce
 * Description:       Turn a product's front and back photos into a 360° spin shoppers can drag, and show it on the product page. No photo shoot, no turntable.
 * Version:           0.1.3
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Twurn
 * Author URI:        https://twurn.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       twurn-360-product-spins
 * WC requires at least: 7.0
 * WC tested up to:   10.3
 *
 * @package Twurn
 */

defined( 'ABSPATH' ) || exit;

define( 'TWURN_VERSION', '0.1.3' );
define( 'TWURN_FILE', __FILE__ );
define( 'TWURN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TWURN_URL', plugin_dir_url( __FILE__ ) );
// The Twurn service. Can be changed in wp-config.php for testing.
if ( ! defined( 'TWURN_API_BASE' ) ) {
	define( 'TWURN_API_BASE', 'https://twurn.com' );
}

require_once TWURN_DIR . 'includes/class-twurn-api.php';
require_once TWURN_DIR . 'includes/class-twurn-spins.php';
require_once TWURN_DIR . 'includes/class-twurn-settings.php';
require_once TWURN_DIR . 'includes/class-twurn-product.php';
require_once TWURN_DIR . 'includes/class-twurn-frontend.php';

// The plugin doesn't touch orders, so it works with WooCommerce's order storage either way.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		Twurn_Settings::init();
		Twurn_Product::init();
		Twurn_Frontend::init();
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		$url = admin_url( 'admin.php?page=twurn' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'twurn-360-product-spins' ) . '</a>' );
		return $links;
	}
);
