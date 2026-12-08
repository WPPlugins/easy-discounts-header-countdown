<?php
/**
 * Value object describing a countdown timer campaign.
 *
 * Modes:
 *   - fixed:     "One-time" — counts down to a specific site-timezone datetime,
 *                optionally only appearing from a start datetime.
 *   - evergreen: counts down a fixed duration from the first time a visitor sees
 *                the timer. The per-visitor start is owned by
 *                UBWC_Timer_Evergreen_Store (cookie or IP address).
 *
 * Every stored field is declared once in schema(). The metabox renders from it,
 * the save handler validates against it, and load_meta() reads through it, so a
 * field cannot exist in one of those places and be forgotten in another.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Timer_Campaign {

	const MODE_FIXED     = 'fixed';
	const MODE_EVERGREEN = 'evergreen';

	const ACTION_NONE             = 'none';
	const ACTION_HIDE             = 'hide';
	const ACTION_MESSAGE          = 'message';
	const ACTION_REDIRECT         = 'redirect';
	const ACTION_STOCK_STATUS     = 'stock_status';
	const ACTION_HIDE_ADD_TO_CART = 'hide_add_to_cart';

	/** @var int */
	public $id;

	/** @var WP_Post */
	public $post;

	/** @var array */
	public $meta;

	/** @var array{0:int,1:int}|false|null Memoized [start, deadline]. */
	private $window = null;

	/**
	 * Memoized result of query_active() for this request.
	 *
	 * @var self[]|null
	 */
	private static $active_cache = null;

	/** @var array<int,self> Per-request instance cache for load(). */
	private static $instances = array();

	public function __construct( $post ) {
		if ( is_numeric( $post ) ) {
			$post = get_post( (int) $post );
		}
		if ( ! $post instanceof WP_Post || UBWC_CPT_TIMER !== $post->post_type ) {
			throw new InvalidArgumentException( 'Invalid timer post.' );
		}
		$this->id   = $post->ID;
		$this->post = $post;
		$this->load_meta();
	}

	/**
	 * Load a campaign by ID. Returns the same instance for the rest of the request,
	 * so a per-visitor evergreen start is resolved once.
	 *
	 * @param int $post_id
	 * @return self|null
	 */
	public static function load( $post_id ) {
		$post_id = (int) $post_id;
		if ( isset( self::$instances[ $post_id ] ) ) {
			return self::$instances[ $post_id ];
		}
		$post = get_post( $post_id );
		if ( ! $post || UBWC_CPT_TIMER !== $post->post_type ) {
			return null;
		}
		try {
			self::$instances[ $post_id ] = new self( $post );
		} catch ( Exception $e ) {
			return null;
		}
		return self::$instances[ $post_id ];
	}

	/**
	 * Every field a campaign stores.
	 *
	 * type: bool | int | string | text | color | url | ids | datetime | enum | actions
	 *
	 * Add-ons extend the schema through the `ubwc_timer_schema` filter; a key that
	 * is not in the schema is never read from or written to the database.
	 *
	 * @return array<string,array>
	 */
	public static function schema() {
		static $schema = null;
		if ( null !== $schema ) {
			return $schema;
		}

		$schema = array(
			// Schedule.
			'enabled'                => array( 'type' => 'bool', 'default' => true ),
			'mode'                   => array( 'type' => 'enum', 'default' => self::MODE_FIXED, 'options' => array( self::MODE_FIXED, self::MODE_EVERGREEN ) ),
			'start_datetime'         => array( 'type' => 'datetime', 'default' => '' ),
			'end_datetime'           => array( 'type' => 'datetime', 'default' => '' ),
			'duration_days'          => array( 'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 365 ),
			'duration_hours'         => array( 'type' => 'int', 'default' => 1, 'min' => 0, 'max' => 23 ),
			'duration_minutes'       => array( 'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 59 ),
			'duration_seconds'       => array( 'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 59 ),
			'detection'              => array( 'type' => 'enum', 'default' => 'cookie', 'options' => array( 'cookie', 'ip' ) ),
			'restart'                => array( 'type' => 'enum', 'default' => 'none', 'options' => array( 'none', 'immediate', 'reload' ) ),

			// WooCommerce.
			'wc_enabled'             => array( 'type' => 'bool', 'default' => true ),
			'show_on'                => array( 'type' => 'enum', 'default' => 'all', 'options' => array( 'all', 'products', 'exclude_products', 'categories', 'exclude_categories' ) ),
			'product_ids'            => array( 'type' => 'ids', 'default' => array() ),
			'category_ids'           => array( 'type' => 'ids', 'default' => array() ),
			'placement'              => array( 'type' => 'enum', 'default' => 'below_price', 'options' => array_keys( self::placement_labels() ) ),
			'cond_stock'             => array( 'type' => 'enum', 'default' => 'any', 'options' => array( 'any', 'instock', 'outofstock', 'onbackorder' ) ),
			'cond_sale'              => array( 'type' => 'enum', 'default' => 'any', 'options' => array( 'any', 'yes', 'no' ) ),

			// Expiry actions.
			'actions'                => array( 'type' => 'actions', 'default' => array() ),

			// Appearance.
			'align'                  => array( 'type' => 'enum', 'default' => 'left', 'options' => array( 'left', 'center', 'right' ) ),
			'show_days'              => array( 'type' => 'bool', 'default' => true ),
			'show_hours'             => array( 'type' => 'bool', 'default' => true ),
			'show_minutes'           => array( 'type' => 'bool', 'default' => true ),
			'show_seconds'           => array( 'type' => 'bool', 'default' => true ),
			'show_labels'            => array( 'type' => 'bool', 'default' => true ),
			'label_days'             => array( 'type' => 'string', 'default' => '' ),
			'label_hours'            => array( 'type' => 'string', 'default' => '' ),
			'label_minutes'          => array( 'type' => 'string', 'default' => '' ),
			'label_seconds'          => array( 'type' => 'string', 'default' => '' ),
			'text_color'             => array( 'type' => 'color', 'default' => '' ),
			'background_color'       => array( 'type' => 'color', 'default' => '' ),
			'digit_color'            => array( 'type' => 'color', 'default' => '' ),
			'digit_size'             => array( 'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 120 ),
			'label_color'            => array( 'type' => 'color', 'default' => '' ),
			'label_size'             => array( 'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 40 ),
			'headline'               => array( 'type' => 'string', 'default' => '' ),
			'headline_color'         => array( 'type' => 'color', 'default' => '' ),
			'headline_size'          => array( 'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 60 ),
			'headline_position'      => array( 'type' => 'enum', 'default' => 'above', 'options' => array( 'above', 'below' ) ),
			'cta_enabled'            => array( 'type' => 'bool', 'default' => false ),
			'cta_text'               => array( 'type' => 'string', 'default' => '' ),
			'cta_url'                => array( 'type' => 'url', 'default' => '' ),
			'cta_bg'                 => array( 'type' => 'color', 'default' => '' ),
			'cta_color'              => array( 'type' => 'color', 'default' => '' ),
			'cta_new_tab'            => array( 'type' => 'bool', 'default' => false ),

			// Header / footer announcement bar.
			'show_sticky_bar'        => array( 'type' => 'bool', 'default' => false ),
			'bar_position'           => array( 'type' => 'enum', 'default' => 'top', 'options' => array( 'top', 'bottom' ) ),
			'bar_dismissible'        => array( 'type' => 'bool', 'default' => true ),
		);

		/**
		 * Filter: the countdown campaign field schema.
		 *
		 * Each entry is `key => array( 'type' => …, 'default' => … )`. Add an entry
		 * and that key is read, sanitised and stored like any other; the editor
		 * renders whatever rows the `ubwc_timer_metabox_*` actions print.
		 *
		 * @param array $schema
		 */
		$schema = (array) apply_filters( 'ubwc_timer_schema', $schema );

		return $schema;
	}

	private function load_meta() {
		$this->meta = array();
		foreach ( self::schema() as $key => $field ) {
			$raw                = UBWC_Helpers::get_meta( $this->id, '_ubwc_' . $key, null );
			$this->meta[ $key ] = null === $raw ? $field['default'] : self::cast( $raw, $field );
		}
		$this->migrate_legacy();
	}

	/**
	 * Read-side upgrades for campaigns saved by 1.0.x, so nobody has to re-save.
	 */
	private function migrate_legacy() {
		// 1.0.x targeting: "included" / "excluded" matched products OR categories.
		$raw_show_on = (string) get_post_meta( $this->id, '_ubwc_show_on', true );
		if ( in_array( $raw_show_on, array( 'included', 'excluded' ), true ) ) {
			$has_products       = ! empty( $this->meta['product_ids'] );
			$this->meta['show_on'] = 'included' === $raw_show_on
				? ( $has_products ? 'products' : 'categories' )
				: ( $has_products ? 'exclude_products' : 'exclude_categories' );
		}

		// 1.0.x placement key that no longer exists.
		if ( 'above_price' === (string) get_post_meta( $this->id, '_ubwc_placement', true ) ) {
			$this->meta['placement'] = 'below_rating';
		}

		// 1.0.x single expiry action.
		if ( empty( $this->meta['actions'] ) ) {
			$legacy = (string) get_post_meta( $this->id, '_ubwc_expired_action', true );
			if ( in_array( $legacy, array( self::ACTION_HIDE, self::ACTION_MESSAGE ), true ) ) {
				$this->meta['actions'] = array(
					array(
						'type'    => $legacy,
						'message' => (string) get_post_meta( $this->id, '_ubwc_expired_message', true ),
					),
				);
			}
		}

		// 1.0.x sticky bars were always at the bottom.
		if ( $this->meta['show_sticky_bar'] && '' === (string) get_post_meta( $this->id, '_ubwc_bar_position', true ) ) {
			$this->meta['bar_position'] = 'bottom';
		}
	}

	/**
	 * Cast a stored value to its declared type.
	 *
	 * @param mixed $raw
	 * @param array $field
	 * @return mixed
	 */
	private static function cast( $raw, $field ) {
		switch ( $field['type'] ) {
			case 'bool':
				return 'yes' === $raw || true === $raw || '1' === $raw;
			case 'int':
				return (int) $raw;
			case 'ids':
				return UBWC_Helpers::id_list( $raw );
			case 'actions':
				return is_array( $raw ) ? array_values( $raw ) : array();
			case 'enum':
				$raw = (string) $raw;
				return in_array( $raw, $field['options'], true ) ? $raw : $field['default'];
			case 'string':
			case 'text':
			case 'color':
			case 'url':
			case 'datetime':
				return (string) $raw;
			default:
				/**
				 * Filter: cast a stored value of a field type added by an add-on.
				 *
				 * @param mixed $raw   The stored value.
				 * @param array $field The schema entry.
				 */
				return apply_filters( 'ubwc_cast_field', $raw, $field );
		}
	}

	/**
	 * Product-page positions, keyed by placement.
	 *
	 * @return array<string,string>
	 */
	public static function placement_labels() {
		$labels = array(
			'above_title'       => __( 'Above title', 'easy-discounts-header-countdown' ),
			'below_title'       => __( 'Below title', 'easy-discounts-header-countdown' ),
			'below_rating'      => __( 'Below review rating', 'easy-discounts-header-countdown' ),
			'below_price'       => __( 'Below price', 'easy-discounts-header-countdown' ),
			'above_add_to_cart' => __( 'Above “Add to cart” button', 'easy-discounts-header-countdown' ),
			'below_add_to_cart' => __( 'Below “Add to cart” button', 'easy-discounts-header-countdown' ),
		);
		/**
		 * Filter: the placement choices a campaign can pick.
		 *
		 * Must stay in step with `ubwc_timer_placement_hooks`, which decides where
		 * each key actually renders.
		 *
		 * @param array $labels key => label.
		 */
		return (array) apply_filters( 'ubwc_timer_placement_options', $labels );
	}

	/**
	 * Expiry action types, keyed by type.
	 *
	 * @return array<string,array{label:string}>
	 */
	public static function action_types() {
		$types = array(
			self::ACTION_NONE             => array( 'label' => __( 'Do nothing (show 00:00:00)', 'easy-discounts-header-countdown' ) ),
			self::ACTION_HIDE             => array( 'label' => __( 'Hide the timer', 'easy-discounts-header-countdown' ) ),
			self::ACTION_MESSAGE          => array( 'label' => __( 'Display a message', 'easy-discounts-header-countdown' ) ),
			self::ACTION_REDIRECT         => array( 'label' => __( 'Redirect to a URL', 'easy-discounts-header-countdown' ) ),
			self::ACTION_STOCK_STATUS     => array( 'label' => __( 'Change product stock status', 'easy-discounts-header-countdown' ) ),
			self::ACTION_HIDE_ADD_TO_CART => array( 'label' => __( 'Hide “Add to cart” button', 'easy-discounts-header-countdown' ) ),
		);

		/**
		 * Filter: the expiry action types a campaign can run.
		 *
		 * @param array $types `type => array( 'label' => … )`.
		 */
		return (array) apply_filters( 'ubwc_timer_action_types', $types );
	}

	public function is_enabled() {
		return (bool) $this->meta['enabled'];
	}

	public function mode() {
		return $this->meta['mode'];
	}

	public function get( $key, $default = null ) {
		return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : $default;
	}

	/**
	 * Evergreen duration in seconds.
	 *
	 * @return int
	 */
	public function duration_seconds() {
		return (int) (
			$this->meta['duration_days'] * DAY_IN_SECONDS
			+ $this->meta['duration_hours'] * HOUR_IN_SECONDS
			+ $this->meta['duration_minutes'] * MINUTE_IN_SECONDS
			+ $this->meta['duration_seconds']
		);
	}

	/**
	 * The countdown window for the current visitor: [start, deadline] in UTC seconds.
	 *
	 * False when the campaign has nothing to count down right now: a one-time
	 * campaign with no end date, or one whose start date is still in the future.
	 *
	 * @return array{0:int,1:int}|false
	 */
	public function get_window() {
		if ( null !== $this->window ) {
			return $this->window;
		}

		$window = false;

		switch ( $this->meta['mode'] ) {
			case self::MODE_EVERGREEN:
				if ( $this->duration_seconds() > 0 ) {
					$start  = UBWC_Timer_Evergreen_Store::start_for( $this );
					$window = array( $start, $start + $this->duration_seconds() );
				}
				break;

			case self::MODE_FIXED:
				$end = UBWC_Helpers::parse_site_datetime( $this->meta['end_datetime'] );
				if ( $end ) {
					$start = UBWC_Helpers::parse_site_datetime( $this->meta['start_datetime'] );
					if ( ! $start ) {
						$published = get_post_time( 'U', true, $this->post );
						$start     = false === $published ? $end : min( (int) $published, $end );
					}
					$window = array( (int) $start, (int) $end );
				}
				break;

			default:
				/**
				 * Filter: the countdown window of a campaign whose mode was added
				 * by an add-on (see `ubwc_timer_schema`).
				 *
				 * Return [start, deadline] in UTC seconds, or false for none.
				 *
				 * @param array|false         $window
				 * @param UBWC_Timer_Campaign $campaign
				 */
				$window = apply_filters( 'ubwc_timer_window', false, $this );
				if ( ! is_array( $window ) || count( $window ) < 2 ) {
					$window = false;
				}
				break;
		}

		$this->window = $window ? array( (int) $window[0], (int) $window[1] ) : false;
		return $this->window;
	}

	/**
	 * Drop the memoized window (after an evergreen restart in the same request).
	 */
	public function reset_window() {
		$this->window = null;
	}

	/**
	 * Expiry timestamp (UTC) that drives the client-side countdown.
	 *
	 * @return int|false
	 */
	public function get_deadline_timestamp() {
		$window = $this->get_window();
		return $window ? $window[1] : false;
	}

	/**
	 * When this campaign's current window opened for the current visitor.
	 *
	 * @return int|false
	 */
	public function get_start_timestamp() {
		$window = $this->get_window();
		return $window ? $window[0] : false;
	}

	/**
	 * A one-time campaign whose start date has not arrived yet.
	 *
	 * @return bool
	 */
	public function is_scheduled() {
		if ( self::MODE_FIXED !== $this->meta['mode'] || '' === $this->meta['start_datetime'] ) {
			return false;
		}
		$start = UBWC_Helpers::parse_site_datetime( $this->meta['start_datetime'] );
		return $start && UBWC_Helpers::now() < $start;
	}

	/**
	 * Is the countdown currently running?
	 *
	 * @return bool
	 */
	public function is_running() {
		if ( ! $this->is_enabled() || $this->is_scheduled() ) {
			return false;
		}
		$window = $this->get_window();
		if ( ! $window ) {
			return false;
		}
		$now = UBWC_Helpers::now();
		return $now >= $window[0] && $now < $window[1];
	}

	public function is_expired() {
		$deadline = $this->get_deadline_timestamp();
		if ( ! $deadline ) {
			return false;
		}
		return UBWC_Helpers::now() >= $deadline;
	}

	/**
	 * The expiry actions that run when the countdown reaches zero: every stored
	 * row of a known type, in order.
	 *
	 * @return array[]
	 */
	public function get_actions() {
		$actions = array();
		$types   = self::action_types();

		foreach ( (array) $this->meta['actions'] as $action ) {
			if ( ! is_array( $action ) || empty( $action['type'] ) || ! isset( $types[ $action['type'] ] ) ) {
				continue;
			}
			if ( self::ACTION_NONE === $action['type'] ) {
				continue;
			}
			$actions[] = wp_parse_args(
				$action,
				array(
					'type'         => self::ACTION_NONE,
					'message'      => '',
					'redirect_url' => '',
					'stock_status' => 'outofstock',
				)
			);
		}
		return $actions;
	}

	/**
	 * Does this campaign run an action of the given type?
	 *
	 * @param string $type
	 * @return array|null The first matching action.
	 */
	public function find_action( $type ) {
		foreach ( $this->get_actions() as $action ) {
			if ( $type === $action['type'] ) {
				return $action;
			}
		}
		return null;
	}

	/**
	 * Does this campaign target the given product?
	 *
	 * @param WC_Product|null $product
	 * @return bool
	 */
	public function targets_product( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return 'all' === $this->meta['show_on'];
		}

		$member = UBWC_Helpers::product_membership( $product, $this->meta['product_ids'], $this->meta['category_ids'] );

		switch ( $this->meta['show_on'] ) {
			case 'products':
				$matched = $member['product'];
				break;
			case 'exclude_products':
				$matched = ! $member['product'];
				break;
			case 'categories':
				$matched = $member['category'];
				break;
			case 'exclude_categories':
				$matched = ! $member['category'];
				break;
			case 'all':
			default:
				$matched = true;
				break;
		}

		return $matched && $this->passes_conditions( $product );
	}

	/**
	 * "Display if" conditions: stock status and sale state.
	 *
	 * @param WC_Product $product
	 * @return bool
	 */
	public function passes_conditions( $product ) {
		if ( 'any' !== $this->meta['cond_stock'] && $product->get_stock_status() !== $this->meta['cond_stock'] ) {
			return false;
		}
		if ( 'yes' === $this->meta['cond_sale'] && ! $product->is_on_sale() ) {
			return false;
		}
		if ( 'no' === $this->meta['cond_sale'] && $product->is_on_sale() ) {
			return false;
		}
		return true;
	}

	/**
	 * Load all published, enabled campaigns.
	 *
	 * Memoized: this is consulted several times per request (placement hooks,
	 * bars, evergreen priming, expiry actions) and cannot change mid-request.
	 *
	 * @return self[]
	 */
	public static function query_active() {
		if ( null !== self::$active_cache ) {
			return self::$active_cache;
		}

		$query = new WP_Query(
			array(
				'post_type'      => UBWC_CPT_TIMER,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'no_found_rows'  => true,
				'fields'         => 'ids',
			)
		);

		$campaigns = array();
		foreach ( $query->posts as $post_id ) {
			$campaign = self::load( (int) $post_id );
			if ( $campaign && $campaign->is_enabled() ) {
				$campaigns[] = $campaign;
			}
		}

		self::$active_cache = $campaigns;
		return $campaigns;
	}

	/**
	 * Drop the memoized campaign list (useful in tests and after bulk edits).
	 */
	public static function clear_cache() {
		self::$active_cache = null;
		self::$instances    = array();
	}
}
