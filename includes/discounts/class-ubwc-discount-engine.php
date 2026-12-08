<?php
/**
 * Applies discount rules against the cart.
 *
 * Product rules change cart-line prices before totals are calculated. Cart rules
 * are added as labelled negative fees.
 *
 * How several matching rules combine is each rule's "Apply when" setting:
 *
 *   this_only   — "Apply this and discard others": if it matches, it is the only
 *                 rule used (the highest-priority such rule wins).
 *   with_others — "Apply with other discounts": every matching rule of this kind
 *                 contributes. Each is worked out against the ORIGINAL price and
 *                 the savings are added, so 10% + 10% is 20% — not the 19% that
 *                 chaining one discount onto another produces.
 *   if_none     — "Apply when no other discounts": used only when nothing else
 *                 matched.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Discount_Engine {

	/**
	 * Pre-discount prices of cart products, keyed by object id.
	 *
	 * Kept in memory rather than on the product (as meta) or the cart item (in
	 * the session): a product object only lives for this request, so this can
	 * never go stale or be saved to the database by someone else's save() call.
	 *
	 * @var array<int,float>
	 */
	private static $original_prices = array();

	public function hooks() {
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_product_rules' ), 20, 1 );
		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'apply_cart_rules' ), 20, 1 );
	}

	/**
	 * Active rules for a scope, cached for the request.
	 *
	 * @param string $scope
	 * @return UBWC_Discount_Rule[]
	 */
	public function load_rules( $scope ) {
		return UBWC_Discount_Rule::query_active( $scope );
	}

	/**
	 * Keep only the rules that should apply, per their "Apply when" settings.
	 *
	 * @param UBWC_Discount_Rule[] $matches Matching rules, in priority order.
	 * @return UBWC_Discount_Rule[]
	 */
	public static function select_rules( $matches ) {
		foreach ( $matches as $rule ) {
			if ( UBWC_Discount_Rule::APPLY_THIS_ONLY === $rule->apply_when() ) {
				return array( $rule );
			}
		}

		$stack = array_values(
			array_filter(
				$matches,
				static function ( $rule ) {
					return UBWC_Discount_Rule::APPLY_WITH_OTHERS === $rule->apply_when();
				}
			)
		);
		if ( ! empty( $stack ) ) {
			return $stack;
		}

		foreach ( $matches as $rule ) {
			if ( UBWC_Discount_Rule::APPLY_IF_NONE === $rule->apply_when() ) {
				return array( $rule );
			}
		}
		return array();
	}

	/**
	 * Does a product rule apply to this product and quantity right now?
	 *
	 * @param UBWC_Discount_Rule $rule
	 * @param WC_Product         $product
	 * @param int                $quantity
	 * @return bool
	 */
	public function rule_matches_product( $rule, $product, $quantity ) {
		if ( UBWC_Discount_Rule::SCOPE_PRODUCT !== $rule->scope() ) {
			return false;
		}
		if ( $quantity < (int) $rule->get( 'min_quantity', 1 ) ) {
			return false;
		}
		if ( ! $rule->matches_product_restrictions( $product ) ) {
			return false;
		}
		if ( $rule->get( 'skip_with_coupon' ) && self::cart_has_coupons() ) {
			return false;
		}
		return $rule->is_within_schedule() && $rule->is_user_allowed();
	}

	/**
	 * Per-unit saving one rule gives on a price.
	 *
	 * @param UBWC_Discount_Rule $rule
	 * @param float              $base_price
	 * @param int                $quantity
	 * @return float Saving (>= 0, never more than the price).
	 */
	public function unit_saving( $rule, $base_price, $quantity ) {
		$type   = $rule->get( 'discount_type' );
		$amount = (float) $rule->get( 'discount_amount' );

		if ( UBWC_Discount_Rule::METHOD_BULK === $rule->method() ) {
			$tier = self::tier_for( $rule, $quantity );
			if ( $tier ) {
				$amount = (float) $tier['amount'];
				if ( '' !== $tier['type'] ) {
					$type = $tier['type'];
				}
			}
		}

		switch ( $type ) {
			case UBWC_Discount_Rule::TYPE_PERCENTAGE:
				$saving = $base_price * ( min( 100, max( 0, $amount ) ) / 100 );
				break;
			case UBWC_Discount_Rule::TYPE_FIXED:
				$saving = $amount;
				break;
			case UBWC_Discount_Rule::TYPE_FIXED_PRICE:
				$saving = $base_price - $amount;
				break;
			default:
				$saving = 0.0;
		}

		return max( 0.0, min( (float) $base_price, (float) $saving ) );
	}

	/**
	 * The quantity tier a line quantity falls into.
	 *
	 * @param UBWC_Discount_Rule $rule
	 * @param int                $quantity
	 * @return array|null
	 */
	public static function tier_for( $rule, $quantity ) {
		$found = null;
		foreach ( $rule->tiers() as $tier ) {
			if ( $quantity < $tier['min_qty'] ) {
				continue;
			}
			if ( $tier['max_qty'] > 0 && $quantity > $tier['max_qty'] ) {
				continue;
			}
			$found = $tier; // Tiers are sorted; the highest qualifying one wins.
		}
		return $found;
	}

	/**
	 * Best unit price for a product under the current conditions.
	 *
	 * @param int|WC_Product $product_id A product, or its ID.
	 * @param float $base_price
	 * @param int   $quantity
	 * @return float|null Discounted price, or null if no rule applied.
	 */
	public function calculate_product_price( $product_id, $base_price, $quantity = 1 ) {
		$product = $product_id instanceof WC_Product ? $product_id : wc_get_product( $product_id );
		if ( ! $product ) {
			return null;
		}
		$base_price = (float) $base_price;

		$matches = array();
		foreach ( $this->load_rules( UBWC_Discount_Rule::SCOPE_PRODUCT ) as $rule ) {
			if ( ! in_array( $rule->method(), array( UBWC_Discount_Rule::METHOD_SIMPLE, UBWC_Discount_Rule::METHOD_BULK ), true ) ) {
				continue; // Only these two methods change a unit price.
			}
			if ( $this->rule_matches_product( $rule, $product, $quantity ) ) {
				$matches[] = $rule;
			}
		}

		$selected = self::select_rules( $matches );
		if ( empty( $selected ) ) {
			return null;
		}

		$saving = 0.0;
		foreach ( $selected as $rule ) {
			$saving += $this->unit_saving( $rule, $base_price, $quantity );
		}
		$price = max( 0.0, $base_price - $saving );

		/**
		 * Filter: the discounted unit price for a product.
		 *
		 * @param float                $price
		 * @param WC_Product           $product
		 * @param float                $base_price
		 * @param int                  $quantity
		 * @param UBWC_Discount_Rule[] $selected
		 */
		return (float) apply_filters( 'ubwc_discounted_price', $price, $product, $base_price, $quantity, $selected );
	}

	/**
	 * Hooked into `woocommerce_before_calculate_totals`.
	 *
	 * @param WC_Cart $cart
	 */
	public function apply_product_rules( $cart ) {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$quantity = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 1;

			// Recalculating twice in one request must never discount twice.
			$object_id = spl_object_id( $product );
			if ( ! isset( self::$original_prices[ $object_id ] ) ) {
				self::$original_prices[ $object_id ] = (float) $product->get_price( 'edit' );
			}
			$original = self::$original_prices[ $object_id ];

			$new_price = $this->calculate_product_price( $product, $original, $quantity );
			if ( null === $new_price || 0 === UBWC_Helpers::float_compare( $new_price, $original ) ) {
				$product->set_price( $original );
				continue;
			}

			$product->set_price( $new_price );
		}
	}

	/**
	 * Does a cart rule apply to this cart right now?
	 *
	 * @param UBWC_Discount_Rule $rule
	 * @param WC_Cart            $cart
	 * @return bool
	 */
	public function cart_rule_matches( $rule, $cart ) {
		if ( UBWC_Discount_Rule::SCOPE_CART !== $rule->scope() ) {
			return false;
		}
		$subtotal = self::shown_subtotal( $cart );
		if ( $subtotal < (float) $rule->get( 'min_cart_total' ) ) {
			return false;
		}
		if ( (float) $rule->get( 'max_cart_total' ) > 0 && $subtotal > (float) $rule->get( 'max_cart_total' ) ) {
			return false;
		}
		if ( (int) $rule->get( 'min_cart_items' ) > 0 && (int) $cart->get_cart_contents_count() < (int) $rule->get( 'min_cart_items' ) ) {
			return false;
		}
		if ( $rule->get( 'skip_with_coupon' ) && ! empty( $cart->get_applied_coupons() ) ) {
			return false;
		}
		if ( self::has_product_restrictions( $rule ) && $this->matching_subtotal( $rule, $cart ) <= 0 ) {
			return false;
		}
		return $rule->is_within_schedule() && $rule->is_user_allowed();
	}

	/**
	 * Subtotal of the cart lines a cart rule's product restrictions allow.
	 *
	 * @param UBWC_Discount_Rule $rule
	 * @param WC_Cart            $cart
	 * @return float
	 */
	public function matching_subtotal( $rule, $cart ) {
		if ( ! self::has_product_restrictions( $rule ) ) {
			return (float) $cart->get_subtotal();
		}
		$total = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			$product = isset( $item['data'] ) ? $item['data'] : null;
			if ( $product instanceof WC_Product && $rule->matches_product_restrictions( $product ) ) {
				$total += isset( $item['line_subtotal'] ) ? (float) $item['line_subtotal'] : (float) $product->get_price() * (int) $item['quantity'];
			}
		}
		return $total;
	}

	/**
	 * Are catalogue prices entered including tax (and is tax on)?
	 *
	 * @return bool
	 */
	private static function prices_include_tax() {
		return function_exists( 'wc_tax_enabled' ) && wc_tax_enabled() && wc_prices_include_tax();
	}

	/**
	 * The subtotal a store owner thinks in: including tax when they enter prices
	 * with tax, so "minimum $100" means the $100 the shopper sees.
	 *
	 * @param WC_Cart $cart
	 * @return float
	 */
	private static function shown_subtotal( $cart ) {
		$subtotal = (float) $cart->get_subtotal();
		return self::prices_include_tax() ? $subtotal + (float) $cart->get_subtotal_tax() : $subtotal;
	}

	/**
	 * Cart tax as a fraction of the ex-tax subtotal.
	 *
	 * WooCommerce adds a proportional tax share on top of a negative fee, so on
	 * stores with tax-inclusive prices an amount the owner typed must be taken
	 * back to ex-tax first — otherwise "$10 off" removes $12 at 20% VAT.
	 *
	 * @param WC_Cart $cart
	 * @return float
	 */
	private static function tax_ratio( $cart ) {
		$subtotal = (float) $cart->get_subtotal();
		return $subtotal > 0 ? (float) $cart->get_subtotal_tax() / $subtotal : 0.0;
	}

	/**
	 * @param UBWC_Discount_Rule $rule
	 * @return bool
	 */
	private static function has_product_restrictions( $rule ) {
		return ! empty( $rule->get( 'product_ids' ) ) || ! empty( $rule->get( 'category_ids' ) )
			|| ! empty( $rule->get( 'exclude_product_ids' ) ) || ! empty( $rule->get( 'exclude_category_ids' ) )
			|| $rule->get( 'exclude_sale' );
	}

	/**
	 * Hooked into `woocommerce_cart_calculate_fees`.
	 *
	 * @param WC_Cart $cart
	 */
	public function apply_cart_rules( $cart ) {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}

		$matches = array();
		foreach ( $this->load_rules( UBWC_Discount_Rule::SCOPE_CART ) as $rule ) {
			if ( $this->cart_rule_matches( $rule, $cart ) ) {
				$matches[] = $rule;
			}
		}

		$remaining = (float) $cart->get_subtotal();
		$incl_tax  = self::prices_include_tax();
		$to_ex_tax = 1 + ( $incl_tax ? self::tax_ratio( $cart ) : 0.0 );

		foreach ( self::select_rules( $matches ) as $rule ) {
			$base   = $this->matching_subtotal( $rule, $cart ); // Ex-tax, as fees are.
			$amount = (float) $rule->get( 'discount_amount' );

			switch ( $rule->get( 'discount_type' ) ) {
				case UBWC_Discount_Rule::TYPE_PERCENTAGE:
					// WooCommerce adds the matching tax share, so this is the right
					// percentage of the shown total in both tax modes.
					$value = $base * ( min( 100, $amount ) / 100 );
					break;
				case UBWC_Discount_Rule::TYPE_FIXED:
					$value = min( $base, $amount / $to_ex_tax );
					break;
				case UBWC_Discount_Rule::TYPE_FIXED_PRICE:
					// "Fixed price" at cart scope: the qualifying items come down to this
					// amount, as shown to the shopper.
					$value = max( 0, ( $base * $to_ex_tax - $amount ) / $to_ex_tax );
					break;
				default:
					$value = 0; // A type this class does not turn into a fee.
			}

			// Stacked fees can never take the cart below zero.
			$value = round( min( (float) $value, $remaining ), wc_get_price_decimals() );
			if ( $value <= 0 ) {
				continue;
			}
			$remaining -= $value;

			$cart->add_fee( $rule->customer_label(), -1 * $value, false );
		}
	}

	/**
	 * @return bool
	 */
	private static function cart_has_coupons() {
		return function_exists( 'WC' ) && WC()->cart && ! empty( WC()->cart->get_applied_coupons() );
	}

	/**
	 * The price a cart product had before this plugin discounted it.
	 *
	 * @param WC_Product $product
	 * @return float|null Null when the product was not discounted.
	 */
	public static function original_price( $product ) {
		$object_id = spl_object_id( $product );
		if ( ! isset( self::$original_prices[ $object_id ] ) ) {
			return null;
		}
		$original = self::$original_prices[ $object_id ];
		return 0 === UBWC_Helpers::float_compare( $original, (float) $product->get_price( 'edit' ) ) ? null : $original;
	}
}
