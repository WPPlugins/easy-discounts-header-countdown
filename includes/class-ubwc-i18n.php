<?php
/**
 * Text domain loader.
 *
 * Since WordPress 4.6, translations hosted on WordPress.org are auto-loaded
 * by core for plugins whose slug matches the text domain, so no explicit
 * call to load_plugin_textdomain() is required. This stub exists only as
 * an extension point if a future release needs to force-load from a bundled
 * /languages/ directory for non-wp.org distributions.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_I18n {

	public static function load() {
		// Intentionally empty. See class docblock.
	}
}
