<?php
/**
 * Main plugin bootstrap. Wires modules together and registers hooks.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class UBWC_Plugin {

	/** @var UBWC_Plugin */
	private static $instance;

	/** @var UBWC_Discount_Engine */
	public $discount_engine;

	/** @var UBWC_Discount_Display */
	public $discount_display;

	/** @var UBWC_Timer_Renderer */
	public $timer_renderer;

	/** @var UBWC_Timer_Shortcode */
	public $timer_shortcode;

	/** @var UBWC_Timer_Evergreen_Store */
	public $timer_evergreen_store;

	/** @var UBWC_Admin */
	public $admin;

	/** @var UBWC_Public */
	public $public;

	/** @var UBWC_Discount_Timer_Link */
	public $discount_timer_link;

	/** @var UBWC_Timer_Actions */
	public $timer_actions;

	/** @var UBWC_Builder_Integrations */
	public $builder_integrations;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function run() {
		add_action( 'init', array( 'UBWC_I18n', 'load' ) );
		add_action( 'init', array( 'UBWC_Discount_Post_Type', 'register' ) );
		add_action( 'init', array( 'UBWC_Timer_Post_Type', 'register' ) );

		$this->discount_engine       = new UBWC_Discount_Engine();
		$this->discount_display      = new UBWC_Discount_Display( $this->discount_engine );
		$this->timer_renderer        = new UBWC_Timer_Renderer();
		$this->timer_shortcode       = new UBWC_Timer_Shortcode( $this->timer_renderer );
		$this->timer_evergreen_store = new UBWC_Timer_Evergreen_Store();
		$this->discount_timer_link   = new UBWC_Discount_Timer_Link();
		$this->timer_actions         = new UBWC_Timer_Actions();
		$this->builder_integrations  = new UBWC_Builder_Integrations();

		$this->discount_engine->hooks();
		$this->discount_display->hooks();
		$this->timer_renderer->hooks();
		$this->timer_shortcode->hooks();
		$this->timer_evergreen_store->hooks();
		$this->discount_timer_link->hooks();
		$this->timer_actions->hooks();
		$this->builder_integrations->hooks();

		if ( is_admin() ) {
			$this->admin = new UBWC_Admin();
			$this->admin->hooks();
		}

		$this->public = new UBWC_Public();
		$this->public->hooks();
	}
}
