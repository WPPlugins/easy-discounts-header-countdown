<?php
/**
 * Plugin Name:       Easy Discounts & Header Countdown for WooCommerce
 * Plugin URI:        https://excesspronet.com/discounts-and-header-countdown-sales
 * Description:       Dynamic pricing & discount rules combined with countdown timers to create real urgency on your WooCommerce store. Link discounts to timers so offers expire automatically.
 * Version:           1.2.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Excess Pro Net LLC
 * Author URI:        https://excesspronet.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       easy-discounts-header-countdown
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:      11.1
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * The Pro edition bundles this entire feature set under the same UBWC_* class
 * names, so the two must never boot together.
 *
 * Load order decides which guard fires, and it is not the obvious one:
 * WordPress loads active plugins in alphabetical order of their folders, so the
 * Pro edition ("discounts-and-…") loads before this one ("easy-…") and this is the
 * guard that runs. Pro carries the mirror-image guard for any environment that
 * loads them the other way round.
 *
 * Standing down means declaring nothing at all — no constants, no classes, no
 * menu. Registering a second `ubwc` menu page alongside Pro's is what previously
 * sent wp-admin into a redirect loop.
 */
if ( defined( 'UBWC_PRO_VERSION' ) ) {
	return;
}

define( 'UBWC_VERSION', '1.2.1' );
define( 'UBWC_NAME', 'Easy Discounts & Header Countdown for WooCommerce' );
define( 'UBWC_FILE', __FILE__ );
define( 'UBWC_PATH', plugin_dir_path( __FILE__ ) );
define( 'UBWC_URL', plugin_dir_url( __FILE__ ) );
define( 'UBWC_BASENAME', plugin_basename( __FILE__ ) );
define( 'UBWC_SLUG', 'easy-discounts-header-countdown' );
define( 'UBWC_CPT_DISCOUNT', 'ubwc_discount' );
define( 'UBWC_CPT_TIMER', 'ubwc_timer' );

// Tell WooCommerce this plugin works with HPOS and with the Cart and Checkout blocks.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', UBWC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', UBWC_FILE, true );
		}
	}
);

require_once UBWC_PATH . 'includes/class-ubwc-autoloader.php';
UBWC_Autoloader::register();

register_activation_hook( UBWC_FILE, array( 'UBWC_Activator', 'activate' ) );
register_deactivation_hook( UBWC_FILE, array( 'UBWC_Deactivator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			/*
			 * Stay idle. WordPress 6.5 and later already refuse to activate this
			 * plugin without WooCommerce (the "Requires Plugins" header); this notice
			 * covers 6.2 to 6.4, on the Plugins screen only and only for people who
			 * can do something about it.
			 */
			add_action(
				'admin_notices',
				static function () {
					$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
					if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-warning"><p>';
					/* translators: %s: plugin name */
					printf( esc_html__( '%s needs WooCommerce to be installed and active. It does nothing until then.', 'easy-discounts-header-countdown' ), esc_html( UBWC_NAME ) );
					echo '</p></div>';
				}
			);
			return;
		}
		UBWC_Plugin::instance()->run();
	}
);
