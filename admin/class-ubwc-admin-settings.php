<?php
/**
 * Settings page using the WordPress Settings API.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Admin_Settings {

	const OPTION = 'ubwc_settings';
	const GROUP  = 'ubwc_settings_group';

	public function hooks() {
		add_action( 'admin_init', array( $this, 'register' ) );
		// options.php demands manage_options unless told otherwise; the page itself is for shop managers.
		add_filter( 'option_page_capability_' . self::GROUP, array( $this, 'capability' ) );
	}

	/**
	 * @return string
	 */
	public function capability() {
		return 'manage_woocommerce';
	}

	/**
	 * Stored settings merged over defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $stored ) ? $stored : array(),
			array(
				'show_strikeout'       => 'yes',
				'show_bulk_table'      => 'yes',
				'bulk_table_title'     => '',
				'timer_default_labels' => array(),
				'trust_proxy'          => 'no',
			)
		);
	}

	public function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(
					'show_strikeout'  => 'yes',
					'show_bulk_table' => 'yes',
				),
			)
		);

		add_settings_section( 'ubwc_pricing', __( 'Pricing display', 'easy-discounts-header-countdown' ), array( $this, 'section_intro_pricing' ), self::GROUP );
		add_settings_field(
			'show_strikeout',
			__( 'Strikeout original price', 'easy-discounts-header-countdown' ),
			array( $this, 'field_checkbox' ),
			self::GROUP,
			'ubwc_pricing',
			array(
				'key'   => 'show_strikeout',
				'label' => __( 'Show the original price struck through on shop, product and cart pages when a product rule applies.', 'easy-discounts-header-countdown' ),
			)
		);
		add_settings_field(
			'show_bulk_table',
			__( 'Volume price table', 'easy-discounts-header-countdown' ),
			array( $this, 'field_checkbox' ),
			self::GROUP,
			'ubwc_pricing',
			array(
				'key'   => 'show_bulk_table',
				'label' => __( 'Show quantity tiers as a table on product pages (above the add-to-cart button).', 'easy-discounts-header-countdown' ),
			)
		);
		add_settings_field(
			'bulk_table_title',
			__( 'Table heading', 'easy-discounts-header-countdown' ),
			array( $this, 'field_text' ),
			self::GROUP,
			'ubwc_pricing',
			array(
				'key'         => 'bulk_table_title',
				'placeholder' => __( 'Buy more, save more', 'easy-discounts-header-countdown' ),
			)
		);

		add_settings_section( 'ubwc_timers', __( 'Countdown defaults', 'easy-discounts-header-countdown' ), '__return_false', self::GROUP );
		add_settings_field( 'timer_default_labels', __( 'Unit labels', 'easy-discounts-header-countdown' ), array( $this, 'field_labels' ), self::GROUP, 'ubwc_timers' );
		add_settings_field(
			'trust_proxy',
			__( 'Visitor IP behind a proxy', 'easy-discounts-header-countdown' ),
			array( $this, 'field_checkbox' ),
			self::GROUP,
			'ubwc_timers',
			array(
				'key'     => 'trust_proxy',
				'default' => 'no',
				'label'   => __( 'My site is behind Cloudflare or another proxy I control — read the visitor IP from forwarded headers for IP-detected evergreen timers.', 'easy-discounts-header-countdown' ),
			)
		);
	}

	public function section_intro_pricing() {
		echo '<p>' . esc_html__( 'How discounted prices look to shoppers.', 'easy-discounts-header-countdown' ) . '</p>';
	}

	public function field_checkbox( $args ) {
		$option = self::get();
		$value  = isset( $option[ $args['key'] ] ) ? $option[ $args['key'] ] : ( isset( $args['default'] ) ? $args['default'] : 'yes' );
		$name   = self::OPTION . '[' . $args['key'] . ']';
		echo '<label>';
		echo '<input type="checkbox" name="' . esc_attr( $name ) . '" value="yes" ' . checked( $value, 'yes', false ) . ' /> ';
		echo esc_html( $args['label'] );
		echo '</label>';
	}

	public function field_text( $args ) {
		$option = self::get();
		printf(
			'<input type="text" class="regular-text" name="%1$s" value="%2$s" placeholder="%3$s" />',
			esc_attr( self::OPTION . '[' . $args['key'] . ']' ),
			esc_attr( (string) $option[ $args['key'] ] ),
			esc_attr( $args['placeholder'] )
		);
	}

	public function field_labels() {
		$labels   = (array) self::get()['timer_default_labels'];
		$defaults = array(
			'days'    => __( 'Days', 'easy-discounts-header-countdown' ),
			'hours'   => __( 'Hours', 'easy-discounts-header-countdown' ),
			'minutes' => __( 'Minutes', 'easy-discounts-header-countdown' ),
			'seconds' => __( 'Seconds', 'easy-discounts-header-countdown' ),
		);
		echo '<div class="ubwc-label-grid">';
		foreach ( $defaults as $unit => $placeholder ) {
			printf(
				'<label><span>%1$s</span><input type="text" name="%2$s" value="%3$s" placeholder="%4$s" /></label>',
				esc_html( $placeholder ),
				esc_attr( self::OPTION . '[timer_default_labels][' . $unit . ']' ),
				esc_attr( isset( $labels[ $unit ] ) ? (string) $labels[ $unit ] : '' ),
				esc_attr( $placeholder )
			);
		}
		echo '</div><p class="description">' . esc_html__( 'Used by every campaign that does not set its own labels.', 'easy-discounts-header-countdown' ) . '</p>';
	}

	public function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = array(
			'show_strikeout'   => isset( $input['show_strikeout'] ) && 'yes' === $input['show_strikeout'] ? 'yes' : 'no',
			'show_bulk_table'  => isset( $input['show_bulk_table'] ) && 'yes' === $input['show_bulk_table'] ? 'yes' : 'no',
			'bulk_table_title' => isset( $input['bulk_table_title'] ) ? sanitize_text_field( $input['bulk_table_title'] ) : '',
			'trust_proxy'      => isset( $input['trust_proxy'] ) && 'yes' === $input['trust_proxy'] ? 'yes' : 'no',
		);

		$labels = array();
		if ( isset( $input['timer_default_labels'] ) && is_array( $input['timer_default_labels'] ) ) {
			foreach ( array( 'days', 'hours', 'minutes', 'seconds' ) as $unit ) {
				if ( isset( $input['timer_default_labels'][ $unit ] ) ) {
					$labels[ $unit ] = sanitize_text_field( $input['timer_default_labels'][ $unit ] );
				}
			}
		}
		$clean['timer_default_labels'] = $labels;

		return $clean;
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		?>
		<div class="wrap ubwc-settings">
			<h1><?php echo esc_html__( 'Discounts & Countdown Settings', 'easy-discounts-header-countdown' ); ?></h1>
			<form method="post" action="options.php" class="ubwc-settings__form">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::GROUP );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
