<?php
/**
 * [ubwc_timer] shortcode.
 *
 *   [ubwc_timer id="123"]  — one campaign, anywhere.
 *   [ubwc_timer]           — on a product page: every campaign that targets the
 *                            product. Built for page-builder product templates,
 *                            where the store owner places the timer by hand.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Timer_Shortcode {

	/** @var UBWC_Timer_Renderer */
	private $renderer;

	public function __construct( UBWC_Timer_Renderer $renderer ) {
		$this->renderer = $renderer;
	}

	public function hooks() {
		add_shortcode( 'ubwc_timer', array( $this, 'render' ) );
	}

	/**
	 * @param array|string $atts
	 * @return string
	 */
	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts,
			'ubwc_timer'
		);

		$id = (int) $atts['id'];
		if ( $id > 0 ) {
			$campaign = UBWC_Timer_Campaign::load( $id );
			if ( ! $campaign || ! $campaign->is_enabled() || 'publish' !== get_post_status( $id ) ) {
				return '';
			}
			return wp_kses( $this->renderer->render( $campaign, array( 'context' => 'shortcode' ) ), UBWC_Timer_Renderer::allowed_html() );
		}

		$product = UBWC_Product_Slots::current_product();
		if ( ! $product ) {
			return '';
		}
		$html = '';
		foreach ( UBWC_Timer_Campaign::query_active() as $campaign ) {
			// Bar-only and shortcode-only campaigns switch product display off.
			if ( $campaign->get( 'wc_enabled' ) && $campaign->targets_product( $product ) ) {
				$html .= $this->renderer->render( $campaign, array( 'context' => 'product' ) );
			}
		}
		return wp_kses( $html, UBWC_Timer_Renderer::allowed_html() );
	}
}
