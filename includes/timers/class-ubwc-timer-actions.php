<?php
/**
 * Server-side expiry actions.
 *
 * The browser runs actions the moment a countdown hits zero for someone who is
 * watching it. This class runs them for everyone else — the visitor who arrives
 * an hour later, the crawler, the shopper with JavaScript off:
 *
 *   hide_add_to_cart — targeted products stop being purchasable, which removes
 *                      the button *and* stops the product being added by URL.
 *   redirect         — a targeted product page (or a page carrying the timer's
 *                      shortcode) redirects once the countdown has ended.
 *   stock_status     — targeted products switch stock status once, at expiry,
 *                      in small background batches. Not for evergreen
 *                      campaigns: stock is shared by every shopper, so a
 *                      per-visitor countdown cannot sensibly change it.
 *
 * "Hide" and "display a message" are settled in the renderer.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Timer_Actions {

	/** Cron hook fired at a campaign's deadline. */
	const CRON_HOOK = 'ubwc_timer_expired';

	/** Background hook that changes stock status a few products at a time. */
	const BATCH_HOOK = 'ubwc_timer_stock_batch';

	/** Products handled per background batch. */
	const BATCH_SIZE = 25;

	/** @var array<int,bool> product_id => purchasable verdict cache. */
	private $purchasable_cache = array();

	public function hooks() {
		add_filter( 'woocommerce_is_purchasable', array( $this, 'filter_purchasable' ), 20, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( $this, 'filter_purchasable' ), 20, 2 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 5 );
		add_action( self::CRON_HOOK, array( $this, 'run_stock_action' ) );
		add_action( self::BATCH_HOOK, array( $this, 'run_stock_batch' ), 10, 3 );
		add_action( 'wp_loaded', array( $this, 'lazy_stock_check' ) );
	}

	/**
	 * Is this campaign's countdown over for the current visitor?
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 * @return bool
	 */
	public static function expired_for_visitor( $campaign ) {
		if ( $campaign->is_scheduled() ) {
			return false;
		}
		if ( UBWC_Timer_Campaign::MODE_EVERGREEN === $campaign->mode() && ! UBWC_Timer_Evergreen_Store::has_started( $campaign ) ) {
			return false;
		}
		return $campaign->is_expired();
	}

	/**
	 * Campaigns that run a given action type.
	 *
	 * @param string $type
	 * @return UBWC_Timer_Campaign[]
	 */
	private static function campaigns_with( $type ) {
		$out = array();
		foreach ( UBWC_Timer_Campaign::query_active() as $campaign ) {
			if ( $campaign->find_action( $type ) ) {
				$out[] = $campaign;
			}
		}
		return $out;
	}

	/**
	 * Hide the add-to-cart button for targeted products after expiry.
	 *
	 * @param bool       $purchasable
	 * @param WC_Product $product
	 * @return bool
	 */
	public function filter_purchasable( $purchasable, $product ) {
		if ( ! $purchasable || ! $product instanceof WC_Product || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $purchasable;
		}
		$product_id = (int) $product->get_id();
		if ( isset( $this->purchasable_cache[ $product_id ] ) ) {
			return $this->purchasable_cache[ $product_id ];
		}

		$verdict = true;
		foreach ( self::campaigns_with( UBWC_Timer_Campaign::ACTION_HIDE_ADD_TO_CART ) as $campaign ) {
			if ( $campaign->targets_product( $product ) && self::expired_for_visitor( $campaign ) ) {
				$verdict = false;
				break;
			}
		}

		$this->purchasable_cache[ $product_id ] = $verdict;
		return $verdict;
	}

	/**
	 * Redirect away from a page whose countdown has ended.
	 */
	public function maybe_redirect() {
		if ( is_admin() || wp_doing_ajax() || ! is_singular() ) {
			return;
		}
		$campaigns = self::campaigns_with( UBWC_Timer_Campaign::ACTION_REDIRECT );
		if ( empty( $campaigns ) ) {
			return;
		}

		$queried_id = (int) get_queried_object_id();
		$product    = is_singular( 'product' ) ? wc_get_product( $queried_id ) : null;
		$content    = (string) get_post_field( 'post_content', $queried_id );

		foreach ( $campaigns as $campaign ) {
			$on_page = ( $product && $campaign->get( 'wc_enabled' ) && $campaign->targets_product( $product ) )
				|| ( '' !== $content && preg_match( '/\\[ubwc_timer\\s+id=["\']?' . (int) $campaign->id . '["\'\\s\\]]|wp:ubwc\\/countdown-timer\\s+\\{[^}]*"id":\\s*' . (int) $campaign->id . '\\b/', $content ) );
			if ( ! $on_page || ! self::expired_for_visitor( $campaign ) ) {
				continue;
			}

			$action = $campaign->find_action( UBWC_Timer_Campaign::ACTION_REDIRECT );
			$target = esc_url_raw( (string) $action['redirect_url'] );
			if ( '' === $target ) {
				continue;
			}
			$current = home_url( add_query_arg( array() ) );
			if ( untrailingslashit( $target ) === untrailingslashit( $current ) ) {
				continue; // Never redirect a page to itself.
			}

			$host = wp_parse_url( $target, PHP_URL_HOST );
			if ( $host ) {
				add_filter(
					'allowed_redirect_hosts',
					static function ( $hosts ) use ( $host ) {
						$hosts[] = $host;
						return $hosts;
					}
				);
			}
			wp_safe_redirect( $target, 302, UBWC_NAME );
			exit;
		}
	}

	/**
	 * Schedule the stock action for a campaign's deadline (called on save).
	 *
	 * @param int $campaign_id
	 */
	public static function schedule( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		wp_clear_scheduled_hook( self::CRON_HOOK, array( $campaign_id ) );

		UBWC_Timer_Campaign::clear_cache();
		$campaign = UBWC_Timer_Campaign::load( $campaign_id );
		if ( ! $campaign || ! $campaign->is_enabled() || UBWC_Timer_Campaign::MODE_EVERGREEN === $campaign->mode() ) {
			return;
		}
		if ( ! $campaign->find_action( UBWC_Timer_Campaign::ACTION_STOCK_STATUS ) ) {
			return;
		}
		$deadline = $campaign->get_deadline_timestamp();
		if ( $deadline && $deadline > UBWC_Helpers::now() ) {
			wp_schedule_single_event( $deadline + 1, self::CRON_HOOK, array( $campaign_id ) );
		}
	}

	/**
	 * Cron can be late or disabled, so also check at most once a minute on traffic.
	 */
	public function lazy_stock_check() {
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( get_transient( 'ubwc_stock_check' ) ) {
			return;
		}
		set_transient( 'ubwc_stock_check', 1, MINUTE_IN_SECONDS );

		foreach ( self::campaigns_with( UBWC_Timer_Campaign::ACTION_STOCK_STATUS ) as $campaign ) {
			$this->run_stock_action( $campaign->id );
		}
	}

	/**
	 * Start a campaign's stock-status action if its deadline has passed.
	 *
	 * Idempotent: remembers which deadline it last acted on, so a campaign acts
	 * once per deadline. The marker is saved first and the products are then
	 * changed in small background batches, so no visitor's request ever waits
	 * for a catalogue's worth of product saves.
	 *
	 * @param int $campaign_id
	 */
	public function run_stock_action( $campaign_id ) {
		$campaign = UBWC_Timer_Campaign::load( (int) $campaign_id );
		if ( ! $campaign || ! $campaign->is_enabled() || UBWC_Timer_Campaign::MODE_EVERGREEN === $campaign->mode() ) {
			return;
		}
		$action = $campaign->find_action( UBWC_Timer_Campaign::ACTION_STOCK_STATUS );
		if ( ! $action || ! $campaign->is_expired() ) {
			return;
		}

		$deadline = (int) $campaign->get_deadline_timestamp();
		if ( (int) get_post_meta( $campaign->id, '_ubwc_stock_done', true ) === $deadline ) {
			return;
		}
		update_post_meta( $campaign->id, '_ubwc_stock_done', $deadline );

		$status = in_array( $action['stock_status'], array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $action['stock_status'] : 'outofstock';

		self::queue_stock_batch( (int) $campaign->id, $status, 0 );
	}

	/**
	 * Hand one batch to Action Scheduler (bundled with WooCommerce), or to
	 * WP-Cron where that is not available.
	 *
	 * @param int    $campaign_id
	 * @param string $status
	 * @param int    $offset
	 */
	private static function queue_stock_batch( $campaign_id, $status, $offset ) {
		$args = array( (int) $campaign_id, (string) $status, (int) $offset );
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::BATCH_HOOK, $args, 'ubwc' );
			return;
		}
		wp_schedule_single_event( time(), self::BATCH_HOOK, $args );
	}

	/**
	 * Change the stock status of one batch of a campaign's products, then queue
	 * the next batch if there is one.
	 *
	 * @param int    $campaign_id
	 * @param string $status
	 * @param int    $offset
	 */
	public function run_stock_batch( $campaign_id, $status, $offset = 0 ) {
		$campaign = UBWC_Timer_Campaign::load( (int) $campaign_id );
		if ( ! $campaign || ! in_array( $status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			return;
		}
		$offset = max( 0, (int) $offset );
		$ids    = array_values( array_unique( array_map( 'intval', self::targeted_product_ids( $campaign ) ) ) );
		sort( $ids );

		foreach ( array_slice( $ids, $offset, self::BATCH_SIZE ) as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}
			if ( $product->is_type( 'variable' ) ) {
				foreach ( $product->get_children() as $child_id ) {
					$child = wc_get_product( $child_id );
					if ( $child && ! $child->managing_stock() ) {
						$child->set_stock_status( $status );
						$child->save();
					}
				}
				continue;
			}
			if ( ! $product->managing_stock() ) {
				$product->set_stock_status( $status );
				$product->save();
			}
		}

		if ( $offset + self::BATCH_SIZE < count( $ids ) ) {
			self::queue_stock_batch( (int) $campaign_id, $status, $offset + self::BATCH_SIZE );
		}
	}

	/**
	 * The concrete products a stock action may touch.
	 *
	 * Deliberately limited to "specific products" and "specific categories":
	 * a campaign targeting the whole catalogue (or "everything except…") must
	 * never silently mark an entire store out of stock.
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 * @return int[]
	 */
	public static function targeted_product_ids( $campaign ) {
		$show_on = $campaign->get( 'show_on' );
		if ( 'products' === $show_on ) {
			return (array) $campaign->get( 'product_ids' );
		}
		if ( 'categories' === $show_on && ! empty( $campaign->get( 'category_ids' ) ) ) {
			$slugs = array();
			foreach ( (array) $campaign->get( 'category_ids' ) as $term_id ) {
				$term = get_term( (int) $term_id, 'product_cat' );
				if ( $term && ! is_wp_error( $term ) ) {
					$slugs[] = $term->slug;
				}
			}
			if ( empty( $slugs ) ) {
				return array();
			}
			return array_map(
				'intval',
				wc_get_products(
					array(
						'category' => $slugs,
						'limit'    => 500,
						'return'   => 'ids',
						'status'   => 'publish',
					)
				)
			);
		}
		return array();
	}
}
