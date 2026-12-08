<?php
/**
 * Value object wrapping a discount rule post and its meta.
 *
 * Like timer campaigns, every stored field is declared once in schema(), which
 * the metabox, the save handler and load_meta() all read.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Discount_Rule {

	const TYPE_PERCENTAGE    = 'percentage';
	const TYPE_FIXED         = 'fixed';
	const TYPE_FIXED_PRICE   = 'fixed_price';

	const SCOPE_PRODUCT = 'product';
	const SCOPE_CART    = 'cart';

	const METHOD_SIMPLE = 'simple';
	const METHOD_BULK   = 'bulk';

	/** Combine with every other matching rule. */
	const APPLY_WITH_OTHERS = 'with_others';
	/** Apply this rule alone and discard the others. */
	const APPLY_THIS_ONLY = 'this_only';
	/** Apply only when no other rule matches. */
	const APPLY_IF_NONE = 'if_none';

	/** @var int */
	public $id;

	/** @var WP_Post */
	public $post;

	/** @var array */
	public $meta;

	public function __construct( $post ) {
		if ( is_numeric( $post ) ) {
			$post = get_post( (int) $post );
		}
		if ( ! $post instanceof WP_Post ) {
			throw new InvalidArgumentException( 'Invalid discount rule post.' );
		}
		$this->id   = $post->ID;
		$this->post = $post;
		$this->load_meta();
	}

	/**
	 * Every field a rule stores.
	 *
	 * @return array<string,array>
	 */
	public static function schema() {
		static $schema = null;
		if ( null !== $schema ) {
			return $schema;
		}
		$schema = array(
			// General.
			'enabled'              => array( 'type' => 'bool', 'default' => true ),
			'scope'                => array( 'type' => 'enum', 'default' => self::SCOPE_PRODUCT, 'options' => array( self::SCOPE_PRODUCT, self::SCOPE_CART ) ),
			'method'               => array( 'type' => 'enum', 'default' => self::METHOD_SIMPLE, 'options' => array( self::METHOD_SIMPLE, self::METHOD_BULK ) ),
			'discount_type'        => array( 'type' => 'enum', 'default' => self::TYPE_PERCENTAGE, 'options' => array( self::TYPE_PERCENTAGE, self::TYPE_FIXED, self::TYPE_FIXED_PRICE ) ),
			'discount_amount'      => array( 'type' => 'float', 'default' => 0, 'min' => 0 ),
			'apply_when'           => array( 'type' => 'enum', 'default' => self::APPLY_WITH_OTHERS, 'options' => array( self::APPLY_WITH_OTHERS, self::APPLY_THIS_ONLY, self::APPLY_IF_NONE ) ),
			'priority'             => array( 'type' => 'int', 'default' => 10, 'min' => 0, 'max' => 9999 ),
			'label'                => array( 'type' => 'string', 'default' => '' ),

			// Schedule.
			'start_datetime'       => array( 'type' => 'datetime', 'default' => '' ),
			'end_datetime'         => array( 'type' => 'datetime', 'default' => '' ),
			'linked_timer_id'      => array( 'type' => 'int', 'default' => 0, 'min' => 0 ),

			// Restrictions.
			'require_login'        => array( 'type' => 'bool', 'default' => false ),
			'allowed_roles'        => array( 'type' => 'roles', 'default' => array() ),
			'product_ids'          => array( 'type' => 'ids', 'default' => array() ),
			'exclude_product_ids'  => array( 'type' => 'ids', 'default' => array() ),
			'category_ids'         => array( 'type' => 'ids', 'default' => array() ),
			'exclude_category_ids' => array( 'type' => 'ids', 'default' => array() ),
			'exclude_sale'         => array( 'type' => 'bool', 'default' => false ),
			'skip_with_coupon'     => array( 'type' => 'bool', 'default' => false ),

			// Quantities & cart.
			'min_quantity'         => array( 'type' => 'int', 'default' => 1, 'min' => 1, 'max' => 99999 ),
			'min_cart_total'       => array( 'type' => 'float', 'default' => 0, 'min' => 0 ),
			'max_cart_total'       => array( 'type' => 'float', 'default' => 0, 'min' => 0 ),
			'min_cart_items'       => array( 'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 99999 ),
			'bulk_tiers'           => array( 'type' => 'tiers', 'default' => array() ),

			// Buy X Get Y.
		);

		/**
		 * Filter: the discount rule field schema.
		 *
		 * Each entry is `key => array( 'type' => …, 'default' => … )`. Add an entry
		 * and that key is read, sanitised and stored like any other; the editor
		 * renders whatever rows the `ubwc_discount_metabox_*` actions print.
		 *
		 * @param array $schema
		 */
		$schema = (array) apply_filters( 'ubwc_rule_schema', $schema );

		return $schema;
	}

	private function load_meta() {
		$this->meta = array();
		foreach ( self::schema() as $key => $field ) {
			$raw                = UBWC_Helpers::get_meta( $this->id, '_ubwc_' . $key, null );
			$this->meta[ $key ] = null === $raw ? $field['default'] : self::cast( $raw, $field );
		}

		/**
		 * Filter: a rule's settings as loaded from the database.
		 *
		 * @param array $meta    key => value, already cast to the schema's types.
		 * @param int   $rule_id
		 */
		$this->meta = (array) apply_filters( 'ubwc_rule_loaded_meta', $this->meta, $this->id );

		// 1.0.x: quantity tiers existed without a "bulk" method.
		if ( ! empty( $this->meta['bulk_tiers'] ) && '' === (string) get_post_meta( $this->id, '_ubwc_method', true ) && self::METHOD_SIMPLE === $this->meta['method'] ) {
			$this->meta['method'] = self::METHOD_BULK;
		}
	}

	/**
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
			case 'float':
				return (float) $raw;
			case 'ids':
				return UBWC_Helpers::id_list( $raw );
			case 'roles':
				return array_values( array_filter( array_map( 'sanitize_key', (array) $raw ) ) );
			case 'tiers':
				return is_array( $raw ) ? array_values( $raw ) : array();
			case 'enum':
				$raw = (string) $raw;
				return in_array( $raw, $field['options'], true ) ? $raw : $field['default'];
			case 'string':
			case 'text':
			case 'datetime':
				return (string) $raw;
			default:
				/** This filter is documented in includes/timers/class-ubwc-timer-campaign.php */
				return apply_filters( 'ubwc_cast_field', $raw, $field );
		}
	}

	public function is_enabled() {
		return (bool) $this->meta['enabled'];
	}

	public function scope() {
		return $this->meta['scope'];
	}

	public function method() {
		return $this->meta['method'];
	}

	public function priority() {
		return (int) $this->meta['priority'];
	}

	public function apply_when() {
		return $this->meta['apply_when'];
	}

	public function get( $key, $default = null ) {
		return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : $default;
	}

	/**
	 * The label shoppers see on a cart line: the rule's own, else its title.
	 *
	 * @return string
	 */
	public function customer_label() {
		$label = trim( (string) $this->meta['label'] );
		if ( '' === $label ) {
			$label = wp_strip_all_tags( get_the_title( $this->id ) );
		}
		return '' !== $label ? $label : __( 'Discount', 'easy-discounts-header-countdown' );
	}

	/**
	 * Is the rule's scheduled window open right now?
	 *
	 * @return bool
	 */
	public function is_within_schedule() {
		$now = UBWC_Helpers::now();

		// If a linked timer exists, the discount lives exactly as long as the countdown.
		$linked_timer_id = (int) $this->meta['linked_timer_id'];
		if ( $linked_timer_id > 0 ) {
			$campaign = UBWC_Timer_Campaign::load( $linked_timer_id );
			if ( ! $campaign ) {
				return false; // The countdown was deleted: the offer it protected is over.
			}
			if ( ! $campaign->is_enabled() || 'publish' !== get_post_status( $linked_timer_id ) ) {
				return false;
			}
			// An evergreen offer belongs to the visitors whose countdown is running:
			// someone who has never been shown the timer has no offer to claim yet.
			if ( UBWC_Timer_Campaign::MODE_EVERGREEN === $campaign->mode() && ! UBWC_Timer_Evergreen_Store::has_started( $campaign ) ) {
				return false;
			}
			if ( $campaign->is_scheduled() || ! $campaign->get_window() || $campaign->is_expired() ) {
				return false;
			}
		}

		if ( ! empty( $this->meta['start_datetime'] ) ) {
			$start = UBWC_Helpers::parse_site_datetime( $this->meta['start_datetime'] );
			if ( $start && $now < $start ) {
				return false;
			}
		}
		if ( ! empty( $this->meta['end_datetime'] ) ) {
			$end = UBWC_Helpers::parse_site_datetime( $this->meta['end_datetime'] );
			if ( $end && $now > $end ) {
				return false;
			}
		}

		/**
		 * Filter: final say on whether a rule's schedule is open right now.
		 *
		 * Returning true here cannot revive an expired linked timer: that check
		 * has already returned above.
		 *
		 * @param bool               $within Whether the base schedule is open.
		 * @param UBWC_Discount_Rule $rule   The rule being evaluated.
		 */
		return (bool) apply_filters( 'ubwc_rule_is_within_schedule', true, $this );
	}

	/**
	 * Is the current shopper permitted to receive this discount?
	 *
	 * @return bool
	 */
	public function is_user_allowed() {
		if ( ! empty( $this->meta['require_login'] ) && ! is_user_logged_in() ) {
			return false;
		}
		$allowed_roles = (array) $this->meta['allowed_roles'];
		if ( ! empty( $allowed_roles ) ) {
			$user = wp_get_current_user();
			if ( ! $user || ! $user->exists() || empty( $user->roles ) ) {
				if ( ! in_array( 'guest', $allowed_roles, true ) ) {
					return false;
				}
			} elseif ( ! array_intersect( (array) $user->roles, $allowed_roles ) ) {
				return false;
			}
		}

		/**
		 * Filter: final say on whether the current shopper qualifies.
		 *
		 * @param bool               $allowed
		 * @param UBWC_Discount_Rule $rule
		 */
		return (bool) apply_filters( 'ubwc_rule_is_user_allowed', true, $this );
	}

	/**
	 * Product and category restrictions, without quantity or schedule.
	 *
	 * @param WC_Product $product
	 * @return bool
	 */
	public function matches_product_restrictions( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		if ( $this->meta['exclude_sale'] && $product->is_on_sale( 'edit' ) ) {
			return false;
		}

		$allow_products = (array) $this->meta['product_ids'];
		$allow_cats     = (array) $this->meta['category_ids'];
		if ( ! empty( $allow_products ) || ! empty( $allow_cats ) ) {
			$member = UBWC_Helpers::product_membership( $product, $allow_products, $allow_cats );
			if ( ! $member['product'] && ! $member['category'] ) {
				return false;
			}
		}

		$deny_products = (array) $this->meta['exclude_product_ids'];
		$deny_cats     = (array) $this->meta['exclude_category_ids'];
		if ( ! empty( $deny_products ) || ! empty( $deny_cats ) ) {
			$member = UBWC_Helpers::product_membership( $product, $deny_products, $deny_cats );
			if ( $member['product'] || $member['category'] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Quantity tiers, validated and sorted by minimum quantity.
	 *
	 * @return array[]
	 */
	public function tiers() {
		$tiers = array();
		foreach ( (array) $this->meta['bulk_tiers'] as $tier ) {
			if ( ! is_array( $tier ) || empty( $tier['min_qty'] ) ) {
				continue;
			}
			$tiers[] = array(
				'min_qty' => max( 1, (int) $tier['min_qty'] ),
				'max_qty' => isset( $tier['max_qty'] ) ? max( 0, (int) $tier['max_qty'] ) : 0,
				'type'    => isset( $tier['type'] ) && in_array( $tier['type'], array( self::TYPE_PERCENTAGE, self::TYPE_FIXED, self::TYPE_FIXED_PRICE ), true ) ? $tier['type'] : '',
				'amount'  => isset( $tier['amount'] ) ? (float) $tier['amount'] : 0.0,
			);
		}
		usort(
			$tiers,
			static function ( $a, $b ) {
				return $a['min_qty'] <=> $b['min_qty'];
			}
		);
		return $tiers;
	}

	/**
	 * Human summary of the discount, for list tables and the timer's offer note.
	 *
	 * @return string Plain text.
	 */
	public function summary() {
		if ( self::METHOD_BULK === $this->meta['method'] ) {
			$count   = count( $this->tiers() );
			$summary = sprintf(
				/* translators: %d: number of quantity tiers */
				_n( '%d quantity tier', '%d quantity tiers', $count, 'easy-discounts-header-countdown' ),
				$count
			);
		} else {
			$summary = self::format_amount( $this->meta['discount_type'], (float) $this->meta['discount_amount'] );
		}

		/**
		 * Filter: the one-line summary of a rule.
		 *
		 * An add-on that adds a discount method describes it here.
		 *
		 * @param string             $summary Plain text.
		 * @param UBWC_Discount_Rule $rule
		 */
		return (string) apply_filters( 'ubwc_rule_summary', $summary, $this );
	}

	/**
	 * "20% off", "$5.00 off", "Price $9.99".
	 *
	 * @param string $type
	 * @param float  $amount
	 * @return string Plain text.
	 */
	public static function format_amount( $type, $amount ) {
		switch ( $type ) {
			case self::TYPE_PERCENTAGE:
				/* translators: %s: percentage */
				return sprintf( __( '%s%% off', 'easy-discounts-header-countdown' ), wc_format_localized_decimal( (float) $amount ) );
			case self::TYPE_FIXED:
				/* translators: %s: amount */
				return sprintf( __( '%s off', 'easy-discounts-header-countdown' ), wp_strip_all_tags( wc_price( (float) $amount ) ) );
			case self::TYPE_FIXED_PRICE:
				/* translators: %s: price */
				return sprintf( __( 'Price %s', 'easy-discounts-header-countdown' ), wp_strip_all_tags( wc_price( (float) $amount ) ) );
		}

		/**
		 * Filter: the label of a discount type this class does not know.
		 *
		 * @param string $label  Plain text. Default empty.
		 * @param string $type
		 * @param float  $amount
		 */
		return (string) apply_filters( 'ubwc_discount_amount_label', '', $type, $amount );
	}

	/**
	 * Load all published, enabled rules, ordered by priority (ascending = applied first).
	 *
	 * @param string|null $scope Optional scope filter.
	 * @return self[]
	 */
	public static function query_active( $scope = null ) {
		static $cache = null;

		if ( null === $cache ) {
			// Deliberately no `meta_key`/`meta_value_num` orderby: that makes WP_Query
			// INNER JOIN postmeta, which silently drops any rule with no `_ubwc_priority`
			// row. Ordering in PHP costs nothing at these volumes.
			$query = new WP_Query(
				array(
					'post_type'      => UBWC_CPT_DISCOUNT,
					'post_status'    => 'publish',
					'posts_per_page' => 200,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);

			$cache = array();
			foreach ( $query->posts as $post ) {
				try {
					$rule = new self( $post );
				} catch ( Exception $e ) {
					continue;
				}
				if ( $rule->is_enabled() ) {
					$cache[] = $rule;
				}
			}

			// Lower priority applies first; ties keep a stable order by ID.
			usort(
				$cache,
				static function ( $a, $b ) {
					if ( $a->priority() === $b->priority() ) {
						return $a->id <=> $b->id;
					}
					return $a->priority() <=> $b->priority();
				}
			);
		}

		if ( null === $scope ) {
			return $cache;
		}
		return array_values(
			array_filter(
				$cache,
				static function ( $rule ) use ( $scope ) {
					return $rule->scope() === $scope;
				}
			)
		);
	}
}
