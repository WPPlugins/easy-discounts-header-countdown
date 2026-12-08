<?php
/**
 * Page-builder entry points for the countdown timer: a block and an Elementor widget.
 *
 * Both are thin wrappers around the [ubwc_timer] shortcode, so every way of
 * placing a timer shares one renderer and one set of rules. They exist because
 * "paste a shortcode into a text widget" is not how people build pages any more,
 * and because a product template built in Elementor or the Site Editor has no
 * other reliable place to put a timer.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Builder_Integrations {

	public function hooks() {
		add_action( 'init', array( $this, 'register_block' ), 20 );
		add_action( 'elementor/widgets/register', array( $this, 'register_elementor_widget' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'localize_block_editor' ) );
	}

	/**
	 * Campaigns offered in the block / widget pickers.
	 *
	 * @return array<int,string> id => title
	 */
	public static function campaign_choices() {
		$posts   = get_posts(
			array(
				'post_type'      => UBWC_CPT_TIMER,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$choices = array();
		foreach ( $posts as $post ) {
			$title                        = get_the_title( $post );
			$choices[ (int) $post->ID ] = '' !== $title ? $title : sprintf(
				/* translators: %d: campaign ID */
				__( 'Campaign #%d', 'easy-discounts-header-countdown' ),
				(int) $post->ID
			);
		}
		return $choices;
	}

	/**
	 * The "Countdown Timer" block (server-rendered).
	 */
	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'ubwc-block-editor',
			UBWC_URL . 'admin/assets/js/ubwc-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
			UBWC_Helpers::asset_version( 'admin/assets/js/ubwc-block.js' ),
			true
		);
		wp_register_style(
			'ubwc-public',
			UBWC_URL . 'public/assets/css/ubwc-public.css',
			array(),
			UBWC_Helpers::asset_version( 'public/assets/css/ubwc-public.css' )
		);

		register_block_type(
			'ubwc/countdown-timer',
			array(
				'api_version'     => 2,
				'title'           => __( 'Countdown Timer', 'easy-discounts-header-countdown' ),
				'category'        => 'widgets',
				'icon'            => 'clock',
				'editor_script'   => 'ubwc-block-editor',
				'editor_style'    => 'ubwc-public',
				'attributes'      => array(
					'id' => array(
						'type'    => 'number',
						'default' => 0,
					),
				),
				'supports'        => array(
					'html'  => false,
					'align' => array( 'left', 'center', 'right', 'wide', 'full' ),
				),
				'render_callback' => array( $this, 'render_block' ),
			)
		);
	}

	/**
	 * Campaign list for the block picker — only on screens that load the editor.
	 */
	public function localize_block_editor() {
		$options = array(
			array(
				'value' => 0,
				'label' => __( 'Every campaign for the current product', 'easy-discounts-header-countdown' ),
			),
		);
		foreach ( self::campaign_choices() as $id => $title ) {
			$options[] = array(
				'value' => $id,
				'label' => $title,
			);
		}
		wp_localize_script(
			'ubwc-block-editor',
			'UBWC_BLOCK',
			array(
				'campaigns' => $options,
				'newUrl'    => admin_url( 'post-new.php?post_type=' . UBWC_CPT_TIMER ),
			)
		);
		wp_set_script_translations( 'ubwc-block-editor', 'easy-discounts-header-countdown' );
	}

	/**
	 * @param array $attributes
	 * @return string
	 */
	public function render_block( $attributes ) {
		$id = isset( $attributes['id'] ) ? (int) $attributes['id'] : 0;
		return wp_kses( do_shortcode( $id > 0 ? '[ubwc_timer id="' . $id . '"]' : '[ubwc_timer]' ), UBWC_Timer_Renderer::allowed_html() );
	}

	/**
	 * @param \Elementor\Widgets_Manager $widgets_manager
	 */
	public function register_elementor_widget( $widgets_manager ) {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once UBWC_PATH . 'includes/integration/class-ubwc-elementor-timer-widget.php';
		$widgets_manager->register( new UBWC_Elementor_Timer_Widget() );
	}
}
