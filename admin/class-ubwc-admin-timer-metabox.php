<?php
/**
 * The countdown campaign editor.
 *
 * One "Settings" box with vertical tabs — Schedule, WooCommerce, Expiry Actions,
 * Appearance, Header Bar — plus sidebar boxes for the shortcode and for the
 * discount rules this countdown controls.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Admin_Timer_Metabox {

	const NONCE = 'ubwc_timer_save';

	public function hooks() {
		add_action( 'add_meta_boxes_' . UBWC_CPT_TIMER, array( $this, 'register' ) );
		add_action( 'save_post_' . UBWC_CPT_TIMER, array( $this, 'save' ), 10, 2 );
		add_filter( 'enter_title_here', array( $this, 'title_placeholder' ), 10, 2 );
	}

	public function title_placeholder( $text, $post ) {
		if ( $post instanceof WP_Post && UBWC_CPT_TIMER === $post->post_type ) {
			return esc_html__( 'Campaign name (e.g. Weekend flash sale)', 'easy-discounts-header-countdown' );
		}
		return $text;
	}

	public function register() {
		add_meta_box( 'ubwc_timer_settings', __( 'Countdown Settings', 'easy-discounts-header-countdown' ), array( $this, 'render' ), UBWC_CPT_TIMER, 'normal', 'high' );
		add_meta_box( 'ubwc_timer_shortcode', __( 'Shortcode', 'easy-discounts-header-countdown' ), array( $this, 'render_shortcode_box' ), UBWC_CPT_TIMER, 'side', 'high' );
		add_meta_box( 'ubwc_timer_linked', __( 'Linked Discounts', 'easy-discounts-header-countdown' ), array( $this, 'render_linked_box' ), UBWC_CPT_TIMER, 'side', 'default' );
	}

	/**
	 * @param WP_Post $post
	 */
	public function render( $post ) {
		wp_nonce_field( self::NONCE, 'ubwc_timer_nonce' );
		$campaign = UBWC_Timer_Campaign::load( $post->ID );
		if ( ! $campaign ) {
			echo '<p>' . esc_html__( 'Unable to load this campaign.', 'easy-discounts-header-countdown' ) . '</p>';
			return;
		}
		$v = static function ( $key ) use ( $campaign ) {
			return $campaign->get( $key );
		};

		UBWC_Admin_Fields::panel_open(
			'timer',
			array(
				'schedule'   => array( 'label' => __( 'Schedule', 'easy-discounts-header-countdown' ), 'icon' => 'dashicons-calendar-alt' ),
				'woocommerce' => array( 'label' => __( 'WooCommerce', 'easy-discounts-header-countdown' ), 'icon' => 'dashicons-cart' ),
				'actions'    => array( 'label' => __( 'Expiry Actions', 'easy-discounts-header-countdown' ), 'icon' => 'dashicons-flag' ),
				'appearance' => array( 'label' => __( 'Appearance', 'easy-discounts-header-countdown' ), 'icon' => 'dashicons-admin-appearance' ),
				'bar'        => array( 'label' => __( 'Header Bar', 'easy-discounts-header-countdown' ), 'icon' => 'dashicons-align-wide' ),
			)
		);

		/* ---- Schedule ------------------------------------------------- */
		UBWC_Admin_Fields::section_open( 'schedule', __( 'Schedule', 'easy-discounts-header-countdown' ), __( 'When the countdown runs, and for whom.', 'easy-discounts-header-countdown' ) );

		UBWC_Admin_Fields::row(
			array(
				'key'         => 'enabled',
				'label'       => __( 'Status', 'easy-discounts-header-countdown' ),
				'type'        => 'toggle',
				'value'       => $v( 'enabled' ),
				'placeholder' => __( 'Active', 'easy-discounts-header-countdown' ),
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'         => 'mode',
				'label'       => __( 'Mode', 'easy-discounts-header-countdown' ),
				'type'        => 'segmented',
				'value'       => $v( 'mode' ),
				'options'     => array(
					'fixed'     => __( 'One-time', 'easy-discounts-header-countdown' ),
					'evergreen' => __( 'Evergreen', 'easy-discounts-header-countdown' ),
				),
				'desc'        => __( '<strong>One-time</strong> ends at the same moment for everyone. <strong>Evergreen</strong> gives each visitor their own countdown from their first view.', 'easy-discounts-header-countdown' ),
			)
		);

		// One-time.
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'start_datetime',
				'label'   => __( 'Starts', 'easy-discounts-header-countdown' ),
				'type'    => 'datetime',
				'value'   => $v( 'start_datetime' ),
				'show_if' => 'mode=fixed',
				'desc'    => __( 'Optional. The timer stays hidden until then. Site timezone.', 'easy-discounts-header-countdown' ),
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'end_datetime',
				'label'   => __( 'Ends', 'easy-discounts-header-countdown' ),
				'type'    => 'datetime',
				'value'   => $v( 'end_datetime' ),
				'show_if' => 'mode=fixed',
				/* translators: %s: timezone name */
				'desc'    => sprintf( __( 'Timezone: %s', 'easy-discounts-header-countdown' ), '<code>' . esc_html( wp_timezone_string() ) . '</code>' ),
			)
		);

		// Evergreen.
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'duration',
				'label'   => __( 'Ends after', 'easy-discounts-header-countdown' ),
				'type'    => 'duration',
				'value'   => array(
					'days'    => $v( 'duration_days' ),
					'hours'   => $v( 'duration_hours' ),
					'minutes' => $v( 'duration_minutes' ),
					'seconds' => $v( 'duration_seconds' ),
				),
				'show_if' => 'mode=evergreen',
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'         => 'detection',
				'label'       => __( 'Detection method', 'easy-discounts-header-countdown' ),
				'type'        => 'radio',
				'value'       => $v( 'detection' ),
				'options'     => array(
					'cookie' => __( 'Cookie', 'easy-discounts-header-countdown' ),
					'ip'     => __( 'IP address — survives cleared cookies', 'easy-discounts-header-countdown' ),
				),
				'show_if'     => 'mode=evergreen',
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'         => 'restart',
				'label'       => __( 'When a visitor’s countdown ends', 'easy-discounts-header-countdown' ),
				'type'        => 'radio',
				'value'       => $v( 'restart' ),
				'options'     => array(
					'none'      => __( 'Keep it expired', 'easy-discounts-header-countdown' ),
					'immediate' => __( 'Restart immediately', 'easy-discounts-header-countdown' ),
					'reload'    => __( 'Restart on the next page load', 'easy-discounts-header-countdown' ),
				),
				'show_if'     => 'mode=evergreen',
			)
		);

		/**
		 * Action: extra rows at the end of the Schedule tab.
		 *
		 * @param UBWC_Timer_Campaign $campaign
		 */
		do_action( 'ubwc_timer_metabox_schedule', $campaign );

		UBWC_Admin_Fields::section_close();

		/* ---- WooCommerce ---------------------------------------------- */
		UBWC_Admin_Fields::section_open( 'woocommerce', __( 'WooCommerce', 'easy-discounts-header-countdown' ), __( 'Show the countdown on product pages automatically.', 'easy-discounts-header-countdown' ) );
		UBWC_Admin_Fields::row(
			array(
				'key'         => 'wc_enabled',
				'label'       => __( 'Display on product pages', 'easy-discounts-header-countdown' ),
				'type'        => 'toggle',
				'value'       => $v( 'wc_enabled' ),
				'placeholder' => __( 'On matching product pages', 'easy-discounts-header-countdown' ),
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'show_on',
				'label'   => __( 'Products', 'easy-discounts-header-countdown' ),
				'type'    => 'select',
				'value'   => $v( 'show_on' ),
				'options' => array(
					'all'                => __( 'All products', 'easy-discounts-header-countdown' ),
					'products'           => __( 'Specific products…', 'easy-discounts-header-countdown' ),
					'exclude_products'   => __( 'All products, except…', 'easy-discounts-header-countdown' ),
					'categories'         => __( 'Specific categories…', 'easy-discounts-header-countdown' ),
					'exclude_categories' => __( 'All categories, except…', 'easy-discounts-header-countdown' ),
				),
				'desc'    => __( 'Also used by the shortcode without an id, the block and the Elementor widget.', 'easy-discounts-header-countdown' ),
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'product_ids',
				'label'   => __( 'Choose products', 'easy-discounts-header-countdown' ),
				'type'    => 'products',
				'value'   => $v( 'product_ids' ),
				'show_if' => 'show_on=products|exclude_products',
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'category_ids',
				'label'   => __( 'Choose categories', 'easy-discounts-header-countdown' ),
				'type'    => 'categories',
				'value'   => $v( 'category_ids' ),
				'show_if' => 'show_on=categories|exclude_categories',
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'placement',
				'label'   => __( 'Position', 'easy-discounts-header-countdown' ),
				'type'    => 'select',
				'value'   => $v( 'placement' ),
				'options' => UBWC_Timer_Campaign::placement_labels(),
				'desc'    => __( 'Works with classic, block and page-builder product templates. For full control in Elementor or the Site Editor, use the Countdown Timer widget or block instead.', 'easy-discounts-header-countdown' ),
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'cond_stock',
				'label'   => __( 'Only if stock status is', 'easy-discounts-header-countdown' ),
				'type'    => 'select',
				'value'   => $v( 'cond_stock' ),
				'options' => array(
					'any'         => __( 'Any', 'easy-discounts-header-countdown' ),
					'instock'     => __( 'In stock', 'easy-discounts-header-countdown' ),
					'outofstock'  => __( 'Out of stock', 'easy-discounts-header-countdown' ),
					'onbackorder' => __( 'On backorder', 'easy-discounts-header-countdown' ),
				),
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'cond_sale',
				'label'   => __( 'Only if on sale', 'easy-discounts-header-countdown' ),
				'type'    => 'select',
				'value'   => $v( 'cond_sale' ),
				'options' => array(
					'any' => __( 'Any', 'easy-discounts-header-countdown' ),
					'yes' => __( 'Only products on sale', 'easy-discounts-header-countdown' ),
					'no'  => __( 'Only products not on sale', 'easy-discounts-header-countdown' ),
				),
			)
		);
		UBWC_Admin_Fields::section_close();

		/* ---- Expiry actions ------------------------------------------- */
		UBWC_Admin_Fields::section_open( 'actions', __( 'Expiry Actions', 'easy-discounts-header-countdown' ), __( 'What happens when the countdown reaches zero. Linked discounts always stop at that moment.', 'easy-discounts-header-countdown' ) );
		$this->render_actions( $campaign );
		UBWC_Admin_Fields::section_close();

		/* ---- Appearance ----------------------------------------------- */
		UBWC_Admin_Fields::section_open( 'appearance', __( 'Appearance', 'easy-discounts-header-countdown' ) );
		$this->render_appearance( $campaign );
		UBWC_Admin_Fields::section_close();

		/* ---- Header bar ----------------------------------------------- */
		UBWC_Admin_Fields::section_open( 'bar', __( 'Header Bar', 'easy-discounts-header-countdown' ), __( 'An announcement bar across the top (or bottom) of every page.', 'easy-discounts-header-countdown' ) );
		UBWC_Admin_Fields::row(
			array(
				'key'         => 'show_sticky_bar',
				'label'       => __( 'Announcement bar', 'easy-discounts-header-countdown' ),
				'type'        => 'toggle',
				'value'       => $v( 'show_sticky_bar' ),
				'placeholder' => __( 'Show this countdown as a site-wide bar', 'easy-discounts-header-countdown' ),
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'bar_position',
				'label'   => __( 'Position', 'easy-discounts-header-countdown' ),
				'type'    => 'segmented',
				'value'   => $v( 'bar_position' ),
				'options' => array(
					'top'    => __( 'Header (top)', 'easy-discounts-header-countdown' ),
					'bottom' => __( 'Footer (bottom)', 'easy-discounts-header-countdown' ),
				),
				'show_if' => 'show_sticky_bar=yes',
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'         => 'bar_dismissible',
				'label'       => __( 'Dismissible', 'easy-discounts-header-countdown' ),
				'type'        => 'toggle',
				'value'       => $v( 'bar_dismissible' ),
				'placeholder' => __( 'Show a close button', 'easy-discounts-header-countdown' ),
				'show_if'     => 'show_sticky_bar=yes',
			)
		);
		/**
		 * Action: extra rows at the end of the Header Bar tab.
		 *
		 * @param UBWC_Timer_Campaign $campaign
		 */
		do_action( 'ubwc_timer_metabox_bar', $campaign );

		UBWC_Admin_Fields::section_close();

		UBWC_Admin_Fields::panel_close();
	}

	/**
	 * The expiry-actions repeater: as many actions as the campaign needs.
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 */
	private function render_actions( $campaign ) {
		// A stored row whose action type is not registered on this site (an add-on
		// that has since been removed, say) is not drawn; save_actions() keeps it.
		$actions = self::split_actions( $campaign->get( 'actions' ) );
		$actions = $actions['known'];
		if ( empty( $actions ) ) {
			$actions = array( array( 'type' => UBWC_Timer_Campaign::ACTION_NONE ) );
		}

		echo '<div class="ubwc-actions" data-ubwc-repeater="actions">';
		foreach ( $actions as $index => $action ) {
			$this->render_action_row( (int) $index, (array) $action );
		}
		echo '</div>';

		echo '<template data-ubwc-template="actions">';
		$this->render_action_row( '__i__', array( 'type' => UBWC_Timer_Campaign::ACTION_HIDE ) );
		echo '</template>';

		printf(
			'<p class="ubwc-actions__add"><button type="button" class="button" data-ubwc-add="actions">%s</button></p>',
			esc_html__( 'Add another action', 'easy-discounts-header-countdown' )
		);
	}

	/**
	 * Split stored expiry actions into rows of registered types and the rest.
	 *
	 * @param mixed $actions Stored rows.
	 * @return array{known:array[],other:array[]}
	 */
	private static function split_actions( $actions ) {
		$types = UBWC_Timer_Campaign::action_types();
		$out   = array(
			'known' => array(),
			'other' => array(),
		);
		foreach ( (array) $actions as $action ) {
			if ( ! is_array( $action ) || empty( $action['type'] ) ) {
				continue;
			}
			$out[ isset( $types[ (string) $action['type'] ] ) ? 'known' : 'other' ][] = $action;
		}
		return $out;
	}

	/**
	 * @param int|string $index
	 * @param array      $action
	 */
	private function render_action_row( $index, $action ) {
		$action = wp_parse_args(
			$action,
			array(
				'type'         => UBWC_Timer_Campaign::ACTION_NONE,
				'message'      => '',
				'redirect_url' => '',
				'stock_status' => 'outofstock',
			)
		);
		$base   = 'ubwc[actions][' . $index . ']';
		?>
		<div class="ubwc-action" data-ubwc-row>
			<div class="ubwc-action__head">
				<select name="<?php echo esc_attr( $base . '[type]' ); ?>" class="ubwc-action__type" data-ubwc-action-type>
					<?php foreach ( UBWC_Timer_Campaign::action_types() as $type => $def ) : ?>
						<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $action['type'], $type ); ?>><?php echo esc_html( $def['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="button" class="button-link ubwc-action__remove" data-ubwc-remove aria-label="<?php echo esc_attr__( 'Remove action', 'easy-discounts-header-countdown' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
			</div>
			<div class="ubwc-action__fields">
				<p data-ubwc-action-field="message">
					<label><?php echo esc_html__( 'Message', 'easy-discounts-header-countdown' ); ?>
						<input type="text" class="large-text" name="<?php echo esc_attr( $base . '[message]' ); ?>" value="<?php echo esc_attr( $action['message'] ); ?>" placeholder="<?php echo esc_attr__( 'This offer has ended.', 'easy-discounts-header-countdown' ); ?>" />
					</label>
				</p>
				<p data-ubwc-action-field="redirect">
					<label><?php echo esc_html__( 'Redirect to', 'easy-discounts-header-countdown' ); ?>
						<input type="url" class="large-text" name="<?php echo esc_attr( $base . '[redirect_url]' ); ?>" value="<?php echo esc_attr( $action['redirect_url'] ); ?>" placeholder="https://" />
					</label>
				</p>
				<p data-ubwc-action-field="stock_status">
					<label><?php echo esc_html__( 'Set stock status to', 'easy-discounts-header-countdown' ); ?>
						<select name="<?php echo esc_attr( $base . '[stock_status]' ); ?>">
							<option value="outofstock" <?php selected( $action['stock_status'], 'outofstock' ); ?>><?php echo esc_html__( 'Out of stock', 'easy-discounts-header-countdown' ); ?></option>
							<option value="instock" <?php selected( $action['stock_status'], 'instock' ); ?>><?php echo esc_html__( 'In stock', 'easy-discounts-header-countdown' ); ?></option>
							<option value="onbackorder" <?php selected( $action['stock_status'], 'onbackorder' ); ?>><?php echo esc_html__( 'On backorder', 'easy-discounts-header-countdown' ); ?></option>
						</select>
					</label>
					<span class="ubwc-muted"><?php echo esc_html__( 'Applies once, shortly after the countdown ends, to the specific products or categories chosen on the WooCommerce tab. Not available for evergreen campaigns.', 'easy-discounts-header-countdown' ); ?></span>
				</p>
				<p data-ubwc-action-field="hide_add_to_cart">
					<span class="ubwc-muted"><?php echo esc_html__( 'Targeted products can no longer be added to the cart once the countdown ends.', 'easy-discounts-header-countdown' ); ?></span>
				</p>
				<?php
				/**
				 * Action: extra fields inside one expiry-action row.
				 *
				 * @param int|string $index  Row index, or `__i__` in the JS template.
				 * @param array      $action The stored row.
				 * @param string     $base   Field-name prefix for this row.
				 */
				do_action( 'ubwc_timer_metabox_action_fields', $index, $action, $base );
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Appearance: live preview, then grouped controls.
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 */
	private function render_appearance( $campaign ) {
		$v        = static function ( $key ) use ( $campaign ) {
			return $campaign->get( $key );
		};
		$renderer = new UBWC_Timer_Renderer();

		echo '<div class="ubwc-preview" data-ubwc-preview>';
		echo '<span class="ubwc-preview__label">' . esc_html__( 'Live preview', 'easy-discounts-header-countdown' ) . '</span>';
		echo '<div class="ubwc-preview__stage">';
		echo wp_kses(
			$renderer->render(
				$campaign,
				array(
					'preview' => true,
					'context' => 'preview',
				)
			),
			UBWC_Timer_Renderer::allowed_html()
		);
		echo '</div></div>';

		UBWC_Admin_Fields::group_open( __( 'General', 'easy-discounts-header-countdown' ), true );
		UBWC_Admin_Fields::row( array( 'key' => 'align', 'label' => __( 'Alignment', 'easy-discounts-header-countdown' ), 'type' => 'segmented', 'value' => $v( 'align' ), 'options' => array( 'left' => __( 'Left', 'easy-discounts-header-countdown' ), 'center' => __( 'Center', 'easy-discounts-header-countdown' ), 'right' => __( 'Right', 'easy-discounts-header-countdown' ) ) ) );
		/**
		 * Action: extra rows in the Appearance → General group.
		 *
		 * @param UBWC_Timer_Campaign $campaign
		 */
		do_action( 'ubwc_timer_metabox_appearance_general', $campaign );
		UBWC_Admin_Fields::row( array( 'key' => 'text_color', 'label' => __( 'Text colour', 'easy-discounts-header-countdown' ), 'type' => 'color', 'value' => $v( 'text_color' ), 'desc' => __( 'Leave empty to inherit the theme — the timer adapts to light and dark sections.', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'background_color', 'label' => __( 'Background', 'easy-discounts-header-countdown' ), 'type' => 'color', 'value' => $v( 'background_color' ) ) );
		UBWC_Admin_Fields::group_close();

		UBWC_Admin_Fields::group_open( __( 'Timer digits', 'easy-discounts-header-countdown' ) );
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'units',
				'label'   => __( 'Units', 'easy-discounts-header-countdown' ),
				'type'    => 'checkboxes',
				'value'   => array_keys(
					array_filter(
						array(
							'days'    => $v( 'show_days' ),
							'hours'   => $v( 'show_hours' ),
							'minutes' => $v( 'show_minutes' ),
							'seconds' => $v( 'show_seconds' ),
						)
					)
				),
				'options' => array(
					'days'    => __( 'Days', 'easy-discounts-header-countdown' ),
					'hours'   => __( 'Hours', 'easy-discounts-header-countdown' ),
					'minutes' => __( 'Minutes', 'easy-discounts-header-countdown' ),
					'seconds' => __( 'Seconds', 'easy-discounts-header-countdown' ),
				),
				'desc'    => __( 'Hidden units roll into the next one, so no time disappears.', 'easy-discounts-header-countdown' ),
			)
		);
		UBWC_Admin_Fields::row( array( 'key' => 'digit_color', 'label' => __( 'Digit colour', 'easy-discounts-header-countdown' ), 'type' => 'color', 'value' => $v( 'digit_color' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'digit_size', 'label' => __( 'Digit size', 'easy-discounts-header-countdown' ), 'type' => 'number', 'value' => $v( 'digit_size' ), 'attrs' => array( 'min' => 0, 'max' => 120 ), 'suffix' => 'px', 'desc' => __( '0 = automatic.', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::group_close();

		UBWC_Admin_Fields::group_open( __( 'Timer labels', 'easy-discounts-header-countdown' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'show_labels', 'label' => __( 'Show labels', 'easy-discounts-header-countdown' ), 'type' => 'toggle', 'value' => $v( 'show_labels' ) ) );
		foreach ( array( 'days' => __( 'Days label', 'easy-discounts-header-countdown' ), 'hours' => __( 'Hours label', 'easy-discounts-header-countdown' ), 'minutes' => __( 'Minutes label', 'easy-discounts-header-countdown' ), 'seconds' => __( 'Seconds label', 'easy-discounts-header-countdown' ) ) as $unit => $label ) {
			UBWC_Admin_Fields::row( array( 'key' => 'label_' . $unit, 'label' => $label, 'type' => 'text', 'value' => $v( 'label_' . $unit ), 'placeholder' => __( 'Default', 'easy-discounts-header-countdown' ), 'show_if' => 'show_labels=yes' ) );
		}
		UBWC_Admin_Fields::row( array( 'key' => 'label_color', 'label' => __( 'Label colour', 'easy-discounts-header-countdown' ), 'type' => 'color', 'value' => $v( 'label_color' ), 'show_if' => 'show_labels=yes' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'label_size', 'label' => __( 'Label size', 'easy-discounts-header-countdown' ), 'type' => 'number', 'value' => $v( 'label_size' ), 'attrs' => array( 'min' => 0, 'max' => 40 ), 'suffix' => 'px', 'show_if' => 'show_labels=yes' ) );
		UBWC_Admin_Fields::group_close();

		UBWC_Admin_Fields::group_open( __( 'Headline', 'easy-discounts-header-countdown' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'headline', 'label' => __( 'Headline', 'easy-discounts-header-countdown' ), 'type' => 'text', 'value' => $v( 'headline' ), 'placeholder' => __( 'Hurry! Sale ends in', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'headline_position', 'label' => __( 'Position', 'easy-discounts-header-countdown' ), 'type' => 'segmented', 'value' => $v( 'headline_position' ), 'options' => array( 'above' => __( 'Above timer', 'easy-discounts-header-countdown' ), 'below' => __( 'Below timer', 'easy-discounts-header-countdown' ) ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'headline_color', 'label' => __( 'Colour', 'easy-discounts-header-countdown' ), 'type' => 'color', 'value' => $v( 'headline_color' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'headline_size', 'label' => __( 'Size', 'easy-discounts-header-countdown' ), 'type' => 'number', 'value' => $v( 'headline_size' ), 'attrs' => array( 'min' => 0, 'max' => 60 ), 'suffix' => 'px' ) );
		UBWC_Admin_Fields::group_close();

		UBWC_Admin_Fields::group_open( __( 'Call to action', 'easy-discounts-header-countdown' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'cta_enabled', 'label' => __( 'Button', 'easy-discounts-header-countdown' ), 'type' => 'toggle', 'value' => $v( 'cta_enabled' ), 'placeholder' => __( 'Show a call-to-action button', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'cta_text', 'label' => __( 'Text', 'easy-discounts-header-countdown' ), 'type' => 'text', 'value' => $v( 'cta_text' ), 'placeholder' => __( 'Shop the sale', 'easy-discounts-header-countdown' ), 'show_if' => 'cta_enabled=yes' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'cta_url', 'label' => __( 'Link', 'easy-discounts-header-countdown' ), 'type' => 'url', 'value' => $v( 'cta_url' ), 'placeholder' => 'https://', 'show_if' => 'cta_enabled=yes' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'cta_new_tab', 'label' => __( 'New tab', 'easy-discounts-header-countdown' ), 'type' => 'toggle', 'value' => $v( 'cta_new_tab' ), 'show_if' => 'cta_enabled=yes' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'cta_bg', 'label' => __( 'Button colour', 'easy-discounts-header-countdown' ), 'type' => 'color', 'value' => $v( 'cta_bg' ), 'show_if' => 'cta_enabled=yes' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'cta_color', 'label' => __( 'Button text colour', 'easy-discounts-header-countdown' ), 'type' => 'color', 'value' => $v( 'cta_color' ), 'show_if' => 'cta_enabled=yes' ) );
		UBWC_Admin_Fields::group_close();

		/**
		 * Action: extra groups at the end of the Appearance tab.
		 *
		 * @param UBWC_Timer_Campaign $campaign
		 */
		do_action( 'ubwc_timer_metabox_appearance', $campaign );
	}

	/**
	 * @param WP_Post $post
	 */
	public function render_shortcode_box( $post ) {
		$code = '[ubwc_timer id="' . (int) $post->ID . '"]';
		?>
		<p class="ubwc-side-lede"><?php echo esc_html__( 'Paste into any page, post or text widget:', 'easy-discounts-header-countdown' ); ?></p>
		<div class="ubwc-copy">
			<input type="text" readonly value="<?php echo esc_attr( $code ); ?>" class="ubwc-copy__input" onfocus="this.select()" />
			<button type="button" class="button ubwc-copy__btn" data-ubwc-copy="<?php echo esc_attr( $code ); ?>"><?php echo esc_html__( 'Copy', 'easy-discounts-header-countdown' ); ?></button>
		</div>
		<p class="ubwc-side-note"><?php echo esc_html__( 'In the block editor or Elementor, search for “Countdown Timer”.', 'easy-discounts-header-countdown' ); ?></p>
		<?php
	}

	/**
	 * The fusion, from the timer's side.
	 *
	 * @param WP_Post $post
	 */
	public function render_linked_box( $post ) {
		$rules = 'auto-draft' === $post->post_status ? array() : UBWC_Discount_Timer_Link::rules_linked_to_timer( $post->ID, true );
		if ( empty( $rules ) ) {
			echo '<p class="ubwc-side-lede">' . esc_html__( 'No discount rule follows this countdown yet. Link one and the discount will stop the moment the timer ends.', 'easy-discounts-header-countdown' ) . '</p>';
		} else {
			echo '<ul class="ubwc-linked">';
			foreach ( $rules as $rule ) {
				printf(
					'<li><a href="%1$s">%2$s</a><span class="ubwc-linked__meta">%3$s%4$s</span></li>',
					esc_url( (string) get_edit_post_link( $rule->id ) ),
					esc_html( get_the_title( $rule->id ) ? get_the_title( $rule->id ) : __( '(no title)', 'easy-discounts-header-countdown' ) ),
					esc_html( $rule->summary() ),
					$rule->is_enabled() && 'publish' === get_post_status( $rule->id ) ? '' : ' · ' . esc_html__( 'inactive', 'easy-discounts-header-countdown' )
				);
			}
			echo '</ul>';
		}
		if ( 'auto-draft' !== $post->post_status ) {
			printf(
				'<p><a class="button" href="%1$s">%2$s</a></p>',
				esc_url( admin_url( 'post-new.php?post_type=' . UBWC_CPT_DISCOUNT . '&ubwc_link_timer=' . (int) $post->ID ) ),
				esc_html__( 'Create a linked discount', 'easy-discounts-header-countdown' )
			);
		} else {
			echo '<p class="ubwc-side-note">' . esc_html__( 'Save the campaign first.', 'easy-discounts-header-countdown' ) . '</p>';
		}
	}

	/**
	 * @param int     $post_id
	 * @param WP_Post $post
	 */
	public function save( $post_id, $post ) {
		$input = UBWC_Admin_Fields::verified_input( $post_id, $post, UBWC_CPT_TIMER, 'ubwc_timer_nonce', self::NONCE );
		if ( null === $input ) {
			return;
		}

		// The "Units" checkboxes map onto four booleans.
		$units = isset( $input['units'] ) ? (array) $input['units'] : array();
		foreach ( array( 'days', 'hours', 'minutes', 'seconds' ) as $unit ) {
			$input[ 'show_' . $unit ] = in_array( $unit, $units, true ) ? 'yes' : '';
		}

		UBWC_Admin_Fields::save_schema( $post_id, UBWC_Timer_Campaign::schema(), $input );

		$this->save_actions( $post_id, isset( $input['actions'] ) ? $input['actions'] : array() );

		// Retire 1.0.x keys now that their replacements are stored.
		delete_post_meta( $post_id, '_ubwc_expired_action' );
		delete_post_meta( $post_id, '_ubwc_expired_message' );

		UBWC_Timer_Actions::schedule( $post_id );

		/**
		 * Action: a countdown campaign was saved from its editor.
		 *
		 * @param int   $post_id
		 * @param array $input   The sanitised form values.
		 */
		do_action( 'ubwc_timer_campaign_saved', $post_id, $input );
	}

	/**
	 * @param int   $post_id
	 * @param mixed $raw
	 */
	private function save_actions( $post_id, $raw ) {
		$types   = UBWC_Timer_Campaign::action_types();
		$actions = array();

		foreach ( (array) $raw as $row ) {
			if ( ! is_array( $row ) || empty( $row['type'] ) ) {
				continue;
			}
			$type = sanitize_key( $row['type'] );
			if ( ! isset( $types[ $type ] ) ) {
				continue;
			}
			$clean = array(
				'type'         => $type,
				'message'      => sanitize_text_field( isset( $row['message'] ) ? (string) $row['message'] : '' ),
				'redirect_url' => esc_url_raw( isset( $row['redirect_url'] ) ? trim( (string) $row['redirect_url'] ) : '' ),
				'stock_status' => UBWC_Helpers::enum( isset( $row['stock_status'] ) ? $row['stock_status'] : '', array( 'outofstock', 'instock', 'onbackorder' ), 'outofstock' ),
			);

			/**
			 * Filter: one expiry-action row as it will be stored.
			 *
			 * An add-on that adds fields to a row (`ubwc_timer_metabox_action_fields`)
			 * sanitises and adds them here.
			 *
			 * @param array $clean The sanitised row.
			 * @param array $row   The submitted row.
			 */
			$actions[] = (array) apply_filters( 'ubwc_timer_action_row', $clean, $row );
		}

		// Stored rows of a type that is not registered right now were never in the
		// form. Put them back exactly as they were stored, so removing an add-on
		// for a while does not throw a campaign's settings away.
		$stored  = self::split_actions( get_post_meta( $post_id, '_ubwc_actions', true ) );
		$actions = array_merge( $actions, $stored['other'] );

		update_post_meta( $post_id, '_ubwc_actions', array_values( $actions ) );
	}
}
