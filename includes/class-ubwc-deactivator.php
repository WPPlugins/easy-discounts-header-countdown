<?php
/**
 * Plugin deactivation handler.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Deactivator {

	public static function deactivate() {
		// No flush_rewrite_rules() for the same reason as the activator: these post
		// types never registered any rewrite rules to begin with.
		wp_unschedule_hook( 'ubwc_timer_expired' );
		wp_unschedule_hook( 'ubwc_timer_stock_batch' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'ubwc_timer_stock_batch' );
		}
	}
}
