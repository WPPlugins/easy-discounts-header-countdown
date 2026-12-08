<?php
/**
 * Plugin activation handler.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Activator {

	public static function activate() {
		/*
		 * Deliberately no flush_rewrite_rules() here.
		 *
		 * Both post types are registered with 'public' => false, 'rewrite' => false
		 * and 'query_var' => false, so they contribute no rewrite rules and there is
		 * nothing to flush. flush_rewrite_rules() is one of the most expensive calls
		 * in WordPress, and paying it on every activation to rebuild rules we never
		 * added is pure cost.
		 */
		UBWC_Discount_Post_Type::register();
		UBWC_Timer_Post_Type::register();

		if ( false === get_option( 'ubwc_settings' ) ) {
			add_option(
				'ubwc_settings',
				array(
					'show_strikeout'  => 'yes',
					'show_bulk_table' => 'yes',
					// Unit labels are left empty on purpose: the translated defaults are
					// used at render time, in the visitor's language, until an admin
					// sets their own. Storing translations here froze them in whatever
					// language the site had on activation day.
				)
			);
		}

		add_option( 'ubwc_version', UBWC_VERSION );
	}
}
