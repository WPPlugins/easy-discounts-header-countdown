<?php
/**
 * Registers the `ubwc_timer` custom post type for countdown campaigns.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Timer_Post_Type {

	public static function register() {
		$labels = array(
			'name'               => __( 'Countdown Campaigns', 'easy-discounts-header-countdown' ),
			'singular_name'      => __( 'Countdown Campaign', 'easy-discounts-header-countdown' ),
			'add_new'            => __( 'Add New', 'easy-discounts-header-countdown' ),
			'add_new_item'       => __( 'Add New Campaign', 'easy-discounts-header-countdown' ),
			'edit_item'          => __( 'Edit Campaign', 'easy-discounts-header-countdown' ),
			'new_item'           => __( 'New Campaign', 'easy-discounts-header-countdown' ),
			'view_item'          => __( 'View Campaign', 'easy-discounts-header-countdown' ),
			'search_items'       => __( 'Search Campaigns', 'easy-discounts-header-countdown' ),
			'not_found'          => __( 'No campaigns found.', 'easy-discounts-header-countdown' ),
			'not_found_in_trash' => __( 'No campaigns found in trash.', 'easy-discounts-header-countdown' ),
			'menu_name'          => __( 'Countdown Campaigns', 'easy-discounts-header-countdown' ),
		);

		register_post_type(
			UBWC_CPT_TIMER,
			array(
				'labels'              => $labels,
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => false,
				'capability_type'     => 'post',
				'capabilities'        => UBWC_Helpers::post_type_capabilities(),
				'map_meta_cap'        => true,
				'hierarchical'        => false,
				'supports'            => array( 'title' ),
				'has_archive'         => false,
				'rewrite'             => false,
				'exclude_from_search' => true,
				'query_var'           => false,
			)
		);
	}
}
