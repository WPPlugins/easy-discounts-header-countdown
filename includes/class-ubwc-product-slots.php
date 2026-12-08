<?php
/**
 * Named positions on a single product page that survive page builders.
 *
 * The classic way to put something "below the price" is to hook
 * `woocommerce_single_product_summary` at the right priority. That hook only
 * exists in WooCommerce's own single-product template. Elementor, Divi, Bricks,
 * and every block theme replace that template, so on a large share of real
 * stores those placements silently never fired — the bug that made timers and
 * the bulk table invisible on the first live test site.
 *
 * A slot therefore wires three routes to the same output and renders through
 * whichever fires first for that product:
 *
 *   1. the classic summary hook, at the slot's priority;
 *   2. the add-to-cart form hooks, which page-builder "Add to cart" widgets
 *      still fire — used only when the classic summary never ran;
 *   3. `render_block` around the matching block (post title, product rating,
 *      product price, add-to-cart form) for block themes.
 *
 * Output is de-duplicated per owner + product, so a theme that fires more than
 * one route still shows it once.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Product_Slots {

	/**
	 * Slot definitions.
	 *
	 * classic:  [hook, priority] inside the WooCommerce summary.
	 * fallback: [hook, priority] used when the summary hook never fired.
	 * block:    [block name, 'before'|'after'].
	 */
	const SLOTS = array(
		'above_title'       => array(
			'classic'  => array( 'woocommerce_single_product_summary', 4 ),
			'fallback' => array( 'woocommerce_before_add_to_cart_form', 1 ),
			'block'    => array( 'core/post-title', 'before' ),
		),
		'below_title'       => array(
			'classic'  => array( 'woocommerce_single_product_summary', 6 ),
			'fallback' => array( 'woocommerce_before_add_to_cart_form', 2 ),
			'block'    => array( 'core/post-title', 'after' ),
		),
		'below_rating'      => array(
			'classic'  => array( 'woocommerce_single_product_summary', 10 ),
			'fallback' => array( 'woocommerce_before_add_to_cart_form', 3 ),
			'block'    => array( 'woocommerce/product-rating', 'after' ),
		),
		'below_price'       => array(
			'classic'  => array( 'woocommerce_single_product_summary', 11 ),
			'fallback' => array( 'woocommerce_before_add_to_cart_form', 4 ),
			'block'    => array( 'woocommerce/product-price', 'after' ),
		),
		'above_add_to_cart' => array(
			'classic'  => array( 'woocommerce_single_product_summary', 29 ),
			'fallback' => array( 'woocommerce_before_add_to_cart_form', 6 ),
			'block'    => array( 'woocommerce/add-to-cart-form', 'before' ),
		),
		'below_add_to_cart' => array(
			'classic'  => array( 'woocommerce_single_product_summary', 31 ),
			'fallback' => array( 'woocommerce_after_add_to_cart_form', 50 ),
			'block'    => array( 'woocommerce/add-to-cart-form', 'after' ),
		),
	);

	/** @var array<string,true> owner:product keys already rendered this request. */
	private static $done = array();

	/** @var array<string,array<int,array{owner:string,callback:callable}>> slot => registrations. */
	private static $registered = array();

	/** @var bool */
	private static $block_filter_added = false;

	/**
	 * Render `$callback( WC_Product $product )` into a slot on single product pages.
	 *
	 * @param string   $slot           A key of self::SLOTS.
	 * @param string   $owner          Unique key for de-duplication, e.g. "timer-12".
	 * @param callable $callback       Receives the product; must echo escaped HTML.
	 * @param int|null $classic_priority Override the classic summary priority.
	 */
	public static function register( $slot, $owner, $callback, $classic_priority = null ) {
		if ( ! isset( self::SLOTS[ $slot ] ) || ! is_callable( $callback ) ) {
			return;
		}
		$def = self::SLOTS[ $slot ];

		$run = static function () use ( $owner, $callback ) {
			self::run( $owner, $callback, null );
		};

		// 1. Classic template.
		$priority = null === $classic_priority ? $def['classic'][1] : (int) $classic_priority;
		if ( 'below_rating' === $slot && null === $classic_priority ) {
			// Rating and price share priority 10, so "below rating" has to slip in
			// between them: just before the summary reaches 10, move the price
			// callback behind ours. Only done if the theme left the price there.
			add_action(
				'woocommerce_single_product_summary',
				static function () use ( $run ) {
					if ( 10 === has_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_price' ) ) {
						remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_price', 10 );
						add_action( 'woocommerce_single_product_summary', $run, 10 );
						add_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_price', 10 );
					} else {
						add_action( 'woocommerce_single_product_summary', $run, 10 );
					}
				},
				9
			);
		} else {
			add_action( $def['classic'][0], $run, $priority );
		}

		// 2. Page-builder fallback: only when the classic summary is not running.
		add_action(
			$def['fallback'][0],
			static function () use ( $owner, $callback ) {
				if ( did_action( 'woocommerce_single_product_summary' ) ) {
					return;
				}
				if ( ! function_exists( 'is_product' ) || ! is_product() ) {
					return;
				}
				self::run( $owner, $callback, null );
			},
			$def['fallback'][1]
		);

		// 2b. Page builders on products with no add-to-cart form (out of stock):
		// WooCommerce still prints the stock notice, so hang off that.
		add_filter(
			'woocommerce_get_stock_html',
			static function ( $html, $product = null ) use ( $owner, $callback ) {
				if ( did_action( 'woocommerce_single_product_summary' ) || did_action( 'woocommerce_before_add_to_cart_form' ) ) {
					return $html;
				}
				if ( ! function_exists( 'is_product' ) || ! is_product() || ! $product instanceof WC_Product || $product->is_in_stock() ) {
					return $html;
				}
				if ( (int) $product->get_id() !== (int) get_queried_object_id() ) {
					return $html;
				}
				ob_start();
				self::run( $owner, $callback, $product );
				return $html . self::kses( (string) ob_get_clean() );
			},
			20,
			2
		);

		// 3. Block themes.
		self::$registered[ $slot ][] = array(
			'owner'    => $owner,
			'callback' => $callback,
		);
		if ( ! self::$block_filter_added ) {
			add_filter( 'render_block', array( __CLASS__, 'filter_block' ), 10, 3 );
			self::$block_filter_added = true;
		}
	}

	/**
	 * Wrap matching blocks on single product pages.
	 *
	 * @param string        $content
	 * @param array         $block
	 * @param WP_Block|null $instance
	 * @return string
	 */
	public static function filter_block( $content, $block, $instance = null ) {
		if ( empty( $block['blockName'] ) || is_admin() ) {
			return $content;
		}
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return $content;
		}

		// Ignore blocks that belong to some other product (related products, loops).
		$queried_id = (int) get_queried_object_id();
		if ( $instance instanceof WP_Block && isset( $instance->context['postId'] ) && (int) $instance->context['postId'] !== $queried_id ) {
			return $content;
		}

		foreach ( self::SLOTS as $slot => $def ) {
			if ( empty( self::$registered[ $slot ] ) || $def['block'][0] !== $block['blockName'] ) {
				continue;
			}
			$product = wc_get_product( $queried_id );
			if ( ! $product ) {
				return $content;
			}
			foreach ( self::$registered[ $slot ] as $registration ) {
				ob_start();
				self::run( $registration['owner'], $registration['callback'], $product );
				$html = self::kses( (string) ob_get_clean() );
				if ( '' === $html ) {
					continue;
				}
				$content = 'before' === $def['block'][1] ? $html . $content : $content . $html;
			}
		}

		return $content;
	}

	/**
	 * Escape markup a slot produced before it is handed back to a filter.
	 *
	 * Slots hold timers and the volume price table, so the allow-list is what a
	 * post may contain plus the timer's own attributes.
	 *
	 * @param string $html
	 * @return string
	 */
	private static function kses( $html ) {
		return wp_kses( $html, array_merge( wp_kses_allowed_html( 'post' ), UBWC_Timer_Renderer::allowed_html() ) );
	}

	/**
	 * Render once per owner per product.
	 *
	 * @param string          $owner
	 * @param callable        $callback
	 * @param WC_Product|null $given
	 */
	private static function run( $owner, $callback, $given ) {
		$product = $given instanceof WC_Product ? $given : self::current_product();
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$key = $owner . ':' . $product->get_id();
		if ( isset( self::$done[ $key ] ) ) {
			return;
		}
		self::$done[ $key ] = true;

		call_user_func( $callback, $product );
	}

	/**
	 * The product being displayed: the template global, or the queried product.
	 *
	 * @return WC_Product|null
	 */
	public static function current_product() {
		$global = isset( $GLOBALS['product'] ) ? $GLOBALS['product'] : null;
		if ( $global instanceof WC_Product ) {
			return $global;
		}
		if ( function_exists( 'is_product' ) && is_product() ) {
			$queried = wc_get_product( get_queried_object_id() );
			return $queried instanceof WC_Product ? $queried : null;
		}
		return null;
	}
}
