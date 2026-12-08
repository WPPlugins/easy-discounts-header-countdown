<?php
/**
 * Simple PSR-style autoloader for the UBWC_ class prefix.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Autoloader {

	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	public static function load( $class ) {
		if ( 0 !== strpos( $class, 'UBWC_' ) ) {
			return;
		}

		$file = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';

		$candidates = array(
			UBWC_PATH . 'includes/' . $file,
			UBWC_PATH . 'includes/discounts/' . $file,
			UBWC_PATH . 'includes/timers/' . $file,
			UBWC_PATH . 'includes/integration/' . $file,
			UBWC_PATH . 'admin/' . $file,
			UBWC_PATH . 'public/' . $file,
		);

		foreach ( $candidates as $path ) {
			if ( file_exists( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
}
