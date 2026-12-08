<?php
/**
 * Customer-facing display of discounts:
 *   - original price struck through on shop and product pages;
 *   - original price struck through on cart lines;
 *   - the volume-discount table on product pages (and via [ubwc_bulk_table]).
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Discount_Display {

	/** @var UBWC_Discount_Engine */
	private $engine;

	public function __construct( UBWC_Discount_Engine $engine ) {
		$this->engine = $engine;
	}

	public function hooks() {
		$settings = get_option( 'ubwc_settings', array() );
		if ( ! isset( $settings['show_strikeout'] ) || 'yes' === $settings['show_strikeout'] ) {
			add_filter( 'woocommerce_get_price_html', array( $this, 'maybe_strikeout_price_html' ), 20, 2 );
			add_filter( 'woocommerce_cart_item_price', array( $this, 'cart_item_price' ), 20, 2 );
		}
		if ( ! isset( $settings['show_bulk_table'] ) || 'yes' === $settings['show_bulk_table'] ) {
			add_action( 'wp', array( $this, 'register_bulk_table' ) );
		}
		add_shortcode( 'ubwc_bulk_table', array( $this, 'bulk_table_shortcode' ) );
	}

	/**
	 * Place the table between the excerpt and the add-to-cart button, through the
	 * page-builder-proof slot system.
	 */
	public function register_bulk_table() {
		if ( is_admin() || ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		UBWC_Product_Slots::register( 'above_add_to_cart', 'bulk-table', array( $this, 'render_bulk_table' ), 25 );
	}

	/**
	 * Strike through the original price when a product rule applies.
	 *
	 * @param string     $price_html
	 * @param WC_Product $product
	 * @return string
	 */
	public function maybe_strikeout_price_html( $price_html, $product ) {
		if ( ! $product instanceof WC_Product || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $price_html;
		}
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) {
			return $price_html;
		}
		if ( $product->is_type( array( 'variable', 'grouped' ) ) ) {
			return $price_html;
		}

		$base_price = (float) $product->get_price( 'edit' );
		if ( $base_price <= 0 ) {
			return $price_html;
		}

		$discounted = $this->engine->calculate_product_price( $product, $base_price, 1 );
		if ( null === $discounted || 0 === UBWC_Helpers::float_compare( $discounted, $base_price ) ) {
			return $price_html;
		}

		$regular = (float) $product->get_regular_price( 'edit' );
		$from    = $regular > $base_price ? $regular : $base_price;

		return wp_kses_post(
			wc_format_sale_price(
				wc_get_price_to_display( $product, array( 'price' => $from ) ),
				wc_get_price_to_display( $product, array( 'price' => $discounted ) )
			) . $product->get_price_suffix()
		);
	}

	/**
	 * Show the saving on the cart line itself.
	 *
	 * @param string $price_html
	 * @param array  $cart_item
	 * @return string
	 */
	public function cart_item_price( $price_html, $cart_item ) {
		$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
		if ( ! $product instanceof WC_Product ) {
			return $price_html;
		}
		$original = UBWC_Discount_Engine::original_price( $product );
		if ( null === $original ) {
			return $price_html;
		}
		return wp_kses_post(
			wc_format_sale_price(
				wc_get_price_to_display( $product, array( 'price' => $original ) ),
				wc_get_price_to_display( $product )
			)
		);
	}

	/**
	 * [ubwc_bulk_table] — the volume-discount table for the current product.
	 *
	 * @param array|string $atts
	 * @return string
	 */
	public function bulk_table_shortcode( $atts ) {
		$atts    = shortcode_atts( array( 'product' => 0 ), $atts, 'ubwc_bulk_table' );
		$product = (int) $atts['product'] > 0 ? wc_get_product( (int) $atts['product'] ) : UBWC_Product_Slots::current_product();
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		ob_start();
		$this->render_bulk_table( $product );
		return wp_kses_post( (string) ob_get_clean() );
	}

	/**
	 * Render the quantity tiers of every bulk rule that applies to a product.
	 *
	 * @param WC_Product|null $product
	 */
	public function render_bulk_table( $product = null ) {
		if ( ! $product instanceof WC_Product ) {
			$product = UBWC_Product_Slots::current_product();
		}
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$base = (float) $product->get_price( 'edit' );
		$rows = array();
		foreach ( UBWC_Discount_Rule::query_active( UBWC_Discount_Rule::SCOPE_PRODUCT ) as $rule ) {
			if ( UBWC_Discount_Rule::METHOD_BULK !== $rule->method() ) {
				continue;
			}
			$tiers = $rule->tiers();
			if ( empty( $tiers ) || ! $rule->matches_product_restrictions( $product ) ) {
				continue;
			}
			if ( ! $rule->is_within_schedule() || ! $rule->is_user_allowed() ) {
				continue;
			}
			foreach ( $tiers as $tier ) {
				$type   = '' !== $tier['type'] ? $tier['type'] : $rule->get( 'discount_type' );
				$rows[] = array(
					'min_qty' => $tier['min_qty'],
					'max_qty' => $tier['max_qty'],
					'label'   => UBWC_Discount_Rule::format_amount( $type, $tier['amount'] ),
					'price'   => $base > 0 ? max( 0, $base - $this->engine->unit_saving( $rule, $base, max( $tier['min_qty'], (int) $rule->get( 'min_quantity' ) ) ) ) : null,
				);
			}
		}

		if ( empty( $rows ) ) {
			return;
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return $a['min_qty'] <=> $b['min_qty'];
			}
		);

		$settings = get_option( 'ubwc_settings', array() );
		$title    = isset( $settings['bulk_table_title'] ) && '' !== $settings['bulk_table_title']
			? $settings['bulk_table_title']
			: __( 'Buy more, save more', 'easy-discounts-header-countdown' );

		echo '<div class="ubwc-bulk-table-wrap">';
		echo '<h4>' . esc_html( $title ) . '</h4>';
		echo '<table class="ubwc-bulk-table">';
		echo '<thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Quantity', 'easy-discounts-header-countdown' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Discount', 'easy-discounts-header-countdown' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Unit price', 'easy-discounts-header-countdown' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			if ( $row['max_qty'] > 0 && $row['max_qty'] !== $row['min_qty'] ) {
				/* translators: 1: minimum quantity, 2: maximum quantity */
				$qty = sprintf( __( '%1$d – %2$d', 'easy-discounts-header-countdown' ), $row['min_qty'], $row['max_qty'] );
			} elseif ( $row['max_qty'] > 0 ) {
				$qty = (string) $row['min_qty'];
			} else {
				/* translators: %d: quantity */
				$qty = sprintf( __( '%d +', 'easy-discounts-header-countdown' ), $row['min_qty'] );
			}
			echo '<tr>';
			echo '<td>' . esc_html( $qty ) . '</td>';
			echo '<td>' . esc_html( $row['label'] ) . '</td>';
			echo '<td>' . ( null === $row['price'] ? '' : wp_kses_post( wc_price( wc_get_price_to_display( $product, array( 'price' => $row['price'] ) ) ) ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}
}
