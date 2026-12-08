<?php
/**
 * Shared utility helpers.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Helpers {

	/** The web page the About Pro screen links to. */
	const PRICING_URL = 'https://excesspronet.com/plugins/discounts-and-header-countdown-sales';

	/**
	 * Get a stored meta value with a sensible default.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get_meta( $post_id, $key, $default = '' ) {
		$value = get_post_meta( $post_id, $key, true );
		if ( '' === $value || null === $value ) {
			return $default;
		}
		return $value;
	}

	/**
	 * Capabilities for the plugin's post types.
	 *
	 * A discount rule or a campaign can change every price or redirect every
	 * product page, so the screens must not be reachable with plain `edit_posts`
	 * (Authors and Editors have that). Every primitive capability maps to
	 * `manage_woocommerce`; with map_meta_cap on, edit_post / delete_post for a
	 * single item resolve through these as well.
	 *
	 * @return array<string,string>
	 */
	public static function post_type_capabilities() {
		$cap = 'manage_woocommerce';
		return array(
			'edit_post'              => 'edit_post',
			'read_post'              => 'read_post',
			'delete_post'            => 'delete_post',
			'edit_posts'             => $cap,
			'edit_others_posts'      => $cap,
			'edit_private_posts'     => $cap,
			'edit_published_posts'   => $cap,
			'publish_posts'          => $cap,
			'read_private_posts'     => $cap,
			'delete_posts'           => $cap,
			'delete_private_posts'   => $cap,
			'delete_published_posts' => $cap,
			'delete_others_posts'    => $cap,
			'create_posts'           => $cap,
			'read'                   => 'read',
		);
	}

	/**
	 * The address the About Pro screen links to.
	 *
	 * @return string
	 */
	public static function upgrade_url() {
		return (string) apply_filters( 'ubwc_upgrade_url', self::PRICING_URL );
	}

	/**
	 * Cache-busting version for a bundled asset: the plugin version plus the
	 * file's modification time.
	 *
	 * Shipping changed CSS or JS under an unchanged version string once left
	 * browsers and page caches serving the old files; tying the query string to
	 * the file itself makes that impossible.
	 *
	 * @param string $relative Path inside the plugin, e.g. 'public/assets/js/ubwc-public.js'.
	 * @return string
	 */
	public static function asset_version( $relative ) {
		$file = UBWC_PATH . ltrim( (string) $relative, '/' );
		return file_exists( $file ) ? UBWC_VERSION . '.' . filemtime( $file ) : UBWC_VERSION;
	}

	/**
	 * Current UTC timestamp.
	 *
	 * @return int
	 */
	public static function now() {
		return time();
	}

	/**
	 * Parse a date/time string in the site's timezone into a UTC timestamp.
	 *
	 * @param string $datetime Date time string in `Y-m-d H:i` or `Y-m-d\TH:i` format.
	 * @return int|false
	 */
	public static function parse_site_datetime( $datetime ) {
		if ( empty( $datetime ) ) {
			return false;
		}
		try {
			$tz = wp_timezone();
			$dt = new DateTime( str_replace( 'T', ' ', $datetime ), $tz );
			return $dt->getTimestamp();
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Compare two floats with tolerance.
	 *
	 * @param float $a
	 * @param float $b
	 * @param float $epsilon
	 * @return int
	 */
	public static function float_compare( $a, $b, $epsilon = 0.00001 ) {
		$diff = (float) $a - (float) $b;
		if ( abs( $diff ) < $epsilon ) {
			return 0;
		}
		return $diff < 0 ? -1 : 1;
	}

	/**
	 * Sanitize a hex color, returning empty string if invalid.
	 *
	 * @param string $color
	 * @return string
	 */
	public static function sanitize_hex_color( $color ) {
		if ( '' === $color || null === $color ) {
			return '';
		}
		$color = sanitize_hex_color( trim( (string) $color ) );
		return is_string( $color ) ? $color : '';
	}

	/**
	 * Accept "Y-m-d\TH:i" or "Y-m-d H:i" (seconds optional); anything else is empty.
	 *
	 * @param string $value
	 * @return string
	 */
	public static function sanitize_datetime_local( $value ) {
		$value = sanitize_text_field( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $value ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Keep only values that appear in an allowlist.
	 *
	 * @param mixed    $value
	 * @param string[] $allowed
	 * @param string   $default
	 * @return string
	 */
	public static function enum( $value, $allowed, $default ) {
		$value = sanitize_key( (string) $value );
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	/**
	 * A list of positive integer IDs, de-duplicated.
	 *
	 * Accepts an array (from a select) or a comma-separated string (legacy forms).
	 *
	 * @param mixed $value
	 * @return int[]
	 */
	public static function id_list( $value ) {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		return array_values( array_unique( array_filter( array_map( 'absint', (array) $value ) ) ) );
	}

	/**
	 * Integer clamped to a range.
	 *
	 * @param mixed $value
	 * @param int   $min
	 * @param int   $max
	 * @return int
	 */
	public static function clamp_int( $value, $min, $max ) {
		return max( $min, min( $max, (int) $value ) );
	}

	/**
	 * The visitor's IP address, used for IP-based evergreen detection.
	 *
	 * REMOTE_ADDR only, by default: forwarded headers are trivially spoofed, and
	 * trusting them would let any visitor reset their own countdown. Sites behind
	 * a proxy or CDN they control can opt in through the settings screen (which
	 * feeds this filter).
	 *
	 * @return string Empty string if no usable address.
	 */
	public static function visitor_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		$settings = get_option( 'ubwc_settings', array() );
		if ( is_array( $settings ) && isset( $settings['trust_proxy'] ) && 'yes' === $settings['trust_proxy'] ) {
			foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ) as $header ) {
				if ( empty( $_SERVER[ $header ] ) ) {
					continue;
				}
				$candidates = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) );
				$first      = trim( (string) reset( $candidates ) );
				if ( filter_var( $first, FILTER_VALIDATE_IP ) ) {
					$ip = $first;
					break;
				}
			}
		}

		/**
		 * Filter: the IP address used to identify a visitor for evergreen timers.
		 *
		 * @param string $ip
		 */
		$ip = (string) apply_filters( 'ubwc_visitor_ip', $ip );

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Does a product fall inside a products/categories targeting choice?
	 *
	 * Shared by discount rules and timer campaigns so "specific categories" means
	 * exactly the same thing in both halves of the plugin. Variations are matched
	 * by their own ID or their parent's, and categories are read from the parent.
	 *
	 * @param WC_Product $product
	 * @param int[]      $product_ids
	 * @param int[]      $category_ids
	 * @return array{product:bool,category:bool}
	 */
	public static function product_membership( $product, $product_ids, $category_ids ) {
		$out = array(
			'product'  => false,
			'category' => false,
		);
		if ( ! $product instanceof WC_Product ) {
			return $out;
		}

		$parent_id  = $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : (int) $product->get_id();
		$candidates = array_unique( array( (int) $product->get_id(), $parent_id ) );

		if ( ! empty( $product_ids ) ) {
			$out['product'] = (bool) array_intersect( $candidates, array_map( 'intval', (array) $product_ids ) );
		}
		if ( ! empty( $category_ids ) ) {
			$cats            = wc_get_product_term_ids( $parent_id, 'product_cat' );
			$out['category'] = is_array( $cats ) && (bool) array_intersect( $cats, array_map( 'intval', (array) $category_ids ) );
		}
		return $out;
	}
}
