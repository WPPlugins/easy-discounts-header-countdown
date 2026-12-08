<?php
/**
 * Per-visitor start timestamps for evergreen countdown campaigns.
 *
 * An evergreen campaign counts down a fixed duration from the first time a
 * visitor sees it, so the start moment has to be remembered per visitor. How a
 * visitor is recognised is the campaign's "detection method":
 *
 *   cookie — a first-party cookie (`ubwc_eg_{campaign_id}`). Cheapest, but a
 *            visitor who clears cookies or switches browser starts again.
 *   ip     — the start is also stored server-side against a salted hash of the
 *            visitor's IP address, so clearing cookies does not reset it.
 *
 * The cookie is always written as well, whatever the method, because it is what
 * lets a cached page and the browser agree.
 *
 * Cookies can only be written before output starts, but timers render deep in
 * the template. So starts are "primed" on `template_redirect` for the campaigns
 * this request is about to show, and cached per request. A timer that renders
 * somewhere priming could not predict (a page-builder widget, say) still gets a
 * correct countdown: the renderer hands the start to the browser, which writes
 * the cookie itself.
 *
 * Restarting: once a visitor's countdown has run out, the campaign's restart
 * policy decides whether a new one begins: never, immediately, or on the next
 * page load.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Timer_Evergreen_Store {

	/** Cookie name prefix. */
	const COOKIE_PREFIX = 'ubwc_eg_';

	/** Transient prefix for IP-detected starts. */
	const TRANSIENT_PREFIX = 'ubwc_eg_';

	/**
	 * Per-request cache of campaign_id => start timestamp (UTC seconds).
	 *
	 * @var array<int,int>
	 */
	private static $starts = array();

	public function hooks() {
		// Priority 1: before anything starts echoing, after the main query resolves.
		add_action( 'template_redirect', array( __CLASS__, 'prime' ), 1 );
	}

	/**
	 * Decide which evergreen campaigns this request is going to show, and make
	 * sure each one has a persisted start timestamp.
	 */
	public static function prime() {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}

		$product      = is_singular( 'product' ) ? wc_get_product( get_queried_object_id() ) : null;
		$content      = is_singular() ? (string) get_post_field( 'post_content', get_queried_object_id() ) : '';
		$in_shortcode = self::shortcode_campaign_ids( $content );

		foreach ( UBWC_Timer_Campaign::query_active() as $campaign ) {
			if ( UBWC_Timer_Campaign::MODE_EVERGREEN !== $campaign->mode() ) {
				continue;
			}

			$will_render = ( $campaign->get( 'show_sticky_bar' ) && UBWC_Timer_Renderer::bar_should_render( $campaign ) )
				|| in_array( $campaign->id, $in_shortcode, true )
				|| ( $product && $campaign->get( 'wc_enabled' ) && $campaign->targets_product( $product ) );

			/**
			 * Filter: should this evergreen campaign's start be primed on this request?
			 *
			 * @param bool                $will_render
			 * @param UBWC_Timer_Campaign $campaign
			 */
			if ( apply_filters( 'ubwc_evergreen_prime_campaign', $will_render, $campaign ) ) {
				self::start_for( $campaign );
			}
		}
	}

	/**
	 * Extract the campaign IDs referenced by [ubwc_timer id="..."] in a chunk of content.
	 *
	 * @param string $content Post content.
	 * @return int[]
	 */
	private static function shortcode_campaign_ids( $content ) {
		$ids = array();

		if ( '' !== $content && has_shortcode( $content, 'ubwc_timer' ) ) {
			$pattern = get_shortcode_regex( array( 'ubwc_timer' ) );
			if ( preg_match_all( '/' . $pattern . '/', $content, $matches, PREG_SET_ORDER ) ) {
				foreach ( $matches as $match ) {
					// Index 3 holds the raw attribute string for the matched shortcode.
					$atts = shortcode_parse_atts( isset( $match[3] ) ? $match[3] : '' );
					if ( is_array( $atts ) && isset( $atts['id'] ) ) {
						$ids[] = (int) $atts['id'];
					}
				}
			}
		}

		// The block stores its campaign as a JSON attribute rather than a shortcode.
		if ( '' !== $content && false !== strpos( $content, 'wp:ubwc/countdown-timer' ) ) {
			if ( preg_match_all( '/wp:ubwc\/countdown-timer\s+\{[^}]*"id":\s*(\d+)/', $content, $block_matches ) ) {
				foreach ( $block_matches[1] as $id ) {
					$ids[] = (int) $id;
				}
			}
		}

		return array_values( array_filter( $ids ) );
	}

	/**
	 * Get this visitor's start timestamp for a campaign, creating it if needed.
	 *
	 * @param UBWC_Timer_Campaign|int $campaign
	 * @return int UTC timestamp in seconds.
	 */
	public static function start_for( $campaign ) {
		if ( ! $campaign instanceof UBWC_Timer_Campaign ) {
			$campaign = UBWC_Timer_Campaign::load( (int) $campaign );
			if ( ! $campaign ) {
				return UBWC_Helpers::now();
			}
		}

		$campaign_id = (int) $campaign->id;
		if ( isset( self::$starts[ $campaign_id ] ) ) {
			return self::$starts[ $campaign_id ];
		}

		$now    = UBWC_Helpers::now();
		$stored = self::lookup( $campaign );

		if ( $stored > 0 && $stored <= $now ) {
			$deadline = $stored + $campaign->duration_seconds();
			if ( $now >= $deadline ) {
				$wait = self::restart_wait( $campaign );
				if ( null !== $wait && $now >= $deadline + $wait ) {
					$stored = 0; // Start a fresh countdown.
				}
			}
		} else {
			$stored = 0;
		}

		if ( $stored > 0 ) {
			self::$starts[ $campaign_id ] = $stored;
			// Keep the cookie in step when the authoritative value came from elsewhere.
			self::write_cookie( $campaign_id, $stored, false );
			return $stored;
		}

		self::$starts[ $campaign_id ] = $now;
		self::persist( $campaign, $now );
		$campaign->reset_window();

		return $now;
	}

	/**
	 * Has this visitor already started this campaign's countdown?
	 *
	 * Unlike start_for() this never creates a start, so server-side checks (is
	 * the add-to-cart button hidden for this product?) cannot start a visitor's
	 * clock on a page where they never saw the timer.
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 * @return bool
	 */
	public static function has_started( $campaign ) {
		if ( isset( self::$starts[ (int) $campaign->id ] ) ) {
			return true;
		}
		return self::lookup( $campaign ) > 0;
	}

	/**
	 * Seconds to wait after a visitor's countdown ends before a new one starts.
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 * @return int|null Null means never restart.
	 */
	private static function restart_wait( $campaign ) {
		switch ( $campaign->get( 'restart' ) ) {
			case 'immediate':
			case 'reload':
				$wait = 0;
				break;
			default:
				$wait = null;
				break;
		}

		/**
		 * Filter: how long after expiry an evergreen countdown restarts.
		 *
		 * @param int|null            $wait     Seconds, or null for never.
		 * @param UBWC_Timer_Campaign $campaign
		 */
		$wait = apply_filters( 'ubwc_evergreen_restart_wait', $wait, $campaign );
		return null === $wait ? null : max( 0, (int) $wait );
	}

	/**
	 * Find a previously stored start for this visitor.
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 * @return int
	 */
	private static function lookup( $campaign ) {
		$campaign_id = (int) $campaign->id;
		$detection   = (string) $campaign->get( 'detection', 'cookie' );
		$cookie_key  = self::COOKIE_PREFIX . $campaign_id;
		$from_cookie = isset( $_COOKIE[ $cookie_key ] ) ? absint( wp_unslash( $_COOKIE[ $cookie_key ] ) ) : 0;
		$stored      = 0;

		if ( 'ip' === $detection ) {
			$key = self::ip_key( $campaign_id );
			if ( $key ) {
				$stored = absint( get_transient( $key ) );
			}
		}

		/**
		 * Filter: a stored evergreen start from a detection method added by an add-on.
		 *
		 * @param int                 $stored   Start found so far (0 = none).
		 * @param UBWC_Timer_Campaign $campaign
		 */
		$stored = absint( apply_filters( 'ubwc_evergreen_stored_start', $stored, $campaign ) );

		// Server-side memory wins; the cookie is the fallback for every method.
		return $stored > 0 ? $stored : $from_cookie;
	}

	/**
	 * Remember a new start for this visitor by every applicable method.
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 * @param int                 $start
	 */
	private static function persist( $campaign, $start ) {
		$campaign_id = (int) $campaign->id;

		self::write_cookie( $campaign_id, $start, true );

		if ( 'ip' === $campaign->get( 'detection' ) ) {
			$key = self::ip_key( $campaign_id );
			if ( $key ) {
				// Long enough to outlive the countdown and any restart wait.
				$ttl = max( $campaign->duration_seconds() + DAY_IN_SECONDS, 30 * DAY_IN_SECONDS );
				set_transient( $key, $start, $ttl );
			}
		}

		/**
		 * Action: a new evergreen start was created for the current visitor.
		 *
		 * @param UBWC_Timer_Campaign $campaign
		 * @param int                 $start
		 */
		do_action( 'ubwc_evergreen_persist_start', $campaign, $start );
	}

	/**
	 * Write the start cookie while headers are still open.
	 *
	 * @param int  $campaign_id
	 * @param int  $start
	 * @param bool $force Write even when an identical cookie already exists.
	 */
	private static function write_cookie( $campaign_id, $start, $force ) {
		$cookie_key = self::COOKIE_PREFIX . $campaign_id;
		$current    = isset( $_COOKIE[ $cookie_key ] ) ? absint( wp_unslash( $_COOKIE[ $cookie_key ] ) ) : 0;
		if ( ! $force && $current === (int) $start ) {
			return;
		}
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			$cookie_key,
			(string) $start,
			array(
				'expires'  => $start + YEAR_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
		// Make it readable within this same request too.
		$_COOKIE[ $cookie_key ] = (string) $start;
	}

	/**
	 * Transient key for this visitor's IP and campaign.
	 *
	 * The address itself is never stored — only a salted hash of it.
	 *
	 * @param int $campaign_id
	 * @return string Empty when the IP is unknown.
	 */
	private static function ip_key( $campaign_id ) {
		$ip = UBWC_Helpers::visitor_ip();
		if ( '' === $ip ) {
			return '';
		}
		return self::TRANSIENT_PREFIX . (int) $campaign_id . '_' . substr( wp_hash( $ip ), 0, 20 );
	}

	/**
	 * Forget a visitor-independent cache (tests, and after a campaign is edited).
	 */
	public static function flush_request_cache() {
		self::$starts = array();
	}
}
