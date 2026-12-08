<?php
/**
 * Public-facing controller: enqueues CSS/JS used by timers and discount display.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Public {

	public function hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function enqueue_assets() {
		// Nothing to show, nothing to load: no campaign and no discount rule is live.
		if ( empty( UBWC_Timer_Campaign::query_active() ) && empty( UBWC_Discount_Rule::query_active() ) ) {
			return;
		}
		wp_enqueue_style( 'ubwc-public', UBWC_URL . 'public/assets/css/ubwc-public.css', array(), UBWC_Helpers::asset_version( 'public/assets/css/ubwc-public.css' ) );
		self::enqueue_script();
	}

	/**
	 * The countdown script, in the footer and deferred (WordPress 6.3).
	 *
	 * It has no dependencies and only reads data attributes, so deferring is
	 * safe. On WordPress 6.2 the array is simply a true value for $in_footer.
	 * The campaign editor calls this too, for its live preview.
	 */
	public static function enqueue_script() {
		wp_enqueue_script(
			'ubwc-public',
			UBWC_URL . 'public/assets/js/ubwc-public.js',
			array(),
			UBWC_Helpers::asset_version( 'public/assets/js/ubwc-public.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script( 'ubwc-public', 'UBWC_PUBLIC', self::script_data() );
	}

	/**
	 * Data the countdown script needs, shared with the editor preview.
	 *
	 * @return array
	 */
	public static function script_data() {
		return array(
			'serverTime'   => UBWC_Helpers::now(),
			'cookiePath'   => COOKIEPATH ? COOKIEPATH : '/',
			'cookieDomain' => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
			'secure'       => is_ssl(),
			// Used for the screen-reader summary, which is written in prose rather
			// than read off the digits.
			'i18n'         => array(
				'days'       => __( 'days', 'easy-discounts-header-countdown' ),
				'daysOne'    => __( 'day', 'easy-discounts-header-countdown' ),
				'hours'      => __( 'hours', 'easy-discounts-header-countdown' ),
				'hoursOne'   => __( 'hour', 'easy-discounts-header-countdown' ),
				'minutes'    => __( 'minutes', 'easy-discounts-header-countdown' ),
				'minutesOne' => __( 'minute', 'easy-discounts-header-countdown' ),
				/* translators: %s: a duration, e.g. "2 days, 4 hours, 30 minutes". */
				'remaining'  => __( '%s remaining', 'easy-discounts-header-countdown' ),
				'ended'      => __( 'This offer has ended.', 'easy-discounts-header-countdown' ),
			),
		);
	}
}
