<?php
/**
 * Cleanup on uninstall: remove the posts, post meta, options and scheduled
 * events this plugin created.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/*
 * The Pro edition is a separate plugin that works on the same campaigns, rules
 * and settings. Someone who moved to Pro and is now deleting this plugin wants
 * to keep all of it, so leave the data alone while Pro is installed.
 */
if ( file_exists( WP_PLUGIN_DIR . '/discounts-and-header-countdown-sales-pro/discounts-and-header-countdown-sales-pro.php' ) ) {
	return;
}

if ( ! function_exists( 'ubwc_uninstall_site' ) ) {
	/**
	 * Remove this plugin's data from the current site.
	 */
	function ubwc_uninstall_site() {
		global $wpdb;

		foreach ( array( 'ubwc_discount', 'ubwc_timer' ) as $post_type ) {
			$post_ids = get_posts(
				array(
					'post_type'   => $post_type,
					'post_status' => array( 'any', 'trash', 'auto-draft' ),
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			);
			foreach ( $post_ids as $post_id ) {
				wp_delete_post( (int) $post_id, true );
			}
		}

		delete_option( 'ubwc_settings' );
		delete_option( 'ubwc_version' );
		delete_transient( 'ubwc_stock_check' );

		wp_unschedule_hook( 'ubwc_timer_expired' );
		wp_unschedule_hook( 'ubwc_timer_stock_batch' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'ubwc_timer_stock_batch' );
		}

		// Evergreen starts remembered per IP address (transients named ubwc_eg_{campaign}_{hash}).
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_ubwc\\_eg\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ubwc\\_eg\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-time cleanup on uninstall; there is no API to delete transients by prefix.
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $ubwc_site_id ) {
		switch_to_blog( (int) $ubwc_site_id );
		ubwc_uninstall_site();
		restore_current_blog();
	}
} else {
	ubwc_uninstall_site();
}

// A per-user "hide this message" flag written by 1.1.1 and earlier.
delete_metadata( 'user', 0, 'ubwc_hide_upgrade_banner', '', true );
