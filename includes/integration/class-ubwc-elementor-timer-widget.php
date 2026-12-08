<?php
/**
 * Elementor widget: Countdown Timer.
 *
 * Loaded only from the `elementor/widgets/register` action, so Elementor's base
 * class is guaranteed to exist when this file is parsed.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Elementor_Timer_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'ubwc_countdown_timer';
	}

	public function get_title() {
		return __( 'Countdown Timer', 'easy-discounts-header-countdown' );
	}

	public function get_icon() {
		return 'eicon-countdown';
	}

	public function get_categories() {
		return array( 'woocommerce-elements-single', 'woocommerce-elements', 'general' );
	}

	public function get_keywords() {
		return array( 'countdown', 'timer', 'sale', 'discount', 'urgency' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'ubwc_content',
			array(
				'label' => __( 'Countdown', 'easy-discounts-header-countdown' ),
			)
		);

		$options = array( '0' => __( 'Every campaign for the current product', 'easy-discounts-header-countdown' ) );
		foreach ( UBWC_Builder_Integrations::campaign_choices() as $id => $title ) {
			$options[ (string) $id ] = $title;
		}

		$this->add_control(
			'campaign',
			array(
				'label'       => __( 'Campaign', 'easy-discounts-header-countdown' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'options'     => $options,
				'default'     => '0',
				'description' => __( 'Design, schedule and expiry actions are set on the campaign itself.', 'easy-discounts-header-countdown' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		$id = (int) $this->get_settings_for_display( 'campaign' );
		echo wp_kses( do_shortcode( $id > 0 ? '[ubwc_timer id="' . $id . '"]' : '[ubwc_timer]' ), UBWC_Timer_Renderer::allowed_html() );
	}
}
