<?php
/**
 * The discount rule editor.
 *
 * Tabs follow how a store owner thinks about an offer: what it is (General),
 * when it runs and which countdown it follows (Schedule & Countdown), what it
 * applies to (Products), who gets it (Customers), and how quantity changes it
 * (Quantity & Cart, Buy X Get Y).
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Admin_Discount_Metabox {

	const NONCE = 'ubwc_discount_save';

	public function hooks() {
		add_action( 'add_meta_boxes_' . UBWC_CPT_DISCOUNT, array( $this, 'register' ) );
		add_action( 'save_post_' . UBWC_CPT_DISCOUNT, array( $this, 'save' ), 10, 2 );
		add_filter( 'enter_title_here', array( $this, 'title_placeholder' ), 10, 2 );
	}

	public function title_placeholder( $text, $post ) {
		if ( $post instanceof WP_Post && UBWC_CPT_DISCOUNT === $post->post_type ) {
			return esc_html__( 'Rule name (e.g. 20% off summer collection)', 'easy-discounts-header-countdown' );
		}
		return $text;
	}

	public function register() {
		add_meta_box( 'ubwc_discount_settings', __( 'Rule Settings', 'easy-discounts-header-countdown' ), array( $this, 'render' ), UBWC_CPT_DISCOUNT, 'normal', 'high' );
		add_meta_box( 'ubwc_discount_countdown', __( 'Countdown', 'easy-discounts-header-countdown' ), array( $this, 'render_countdown_box' ), UBWC_CPT_DISCOUNT, 'side', 'high' );
	}

	/**
	 * @param WP_Post $post
	 */
	public function render( $post ) {
		wp_nonce_field( self::NONCE, 'ubwc_discount_nonce' );
		try {
			$rule = new UBWC_Discount_Rule( $post );
		} catch ( Exception $e ) {
			echo '<p>' . esc_html__( 'Unable to load rule.', 'easy-discounts-header-countdown' ) . '</p>';
			return;
		}
		$v = static function ( $key ) use ( $rule ) {
			return $rule->get( $key );
		};

		// Arriving from a campaign's "Create a linked discount" button.
		$linked_timer = (int) $v( 'linked_timer_id' );
		if ( 'auto-draft' === $post->post_status && isset( $_GET['ubwc_link_timer'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pre-fills a form field only.
			$linked_timer = absint( wp_unslash( $_GET['ubwc_link_timer'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$timers = array( 0 => __( '— No countdown —', 'easy-discounts-header-countdown' ) );
		foreach ( get_posts(
			array(
				'post_type'      => UBWC_CPT_TIMER,
				'posts_per_page' => 200,
				'post_status'    => array( 'publish', 'draft' ),
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		) as $timer ) {
			$timers[ (int) $timer->ID ] = ( '' !== $timer->post_title ? $timer->post_title : '#' . $timer->ID ) . ( 'publish' !== $timer->post_status ? ' (' . __( 'draft', 'easy-discounts-header-countdown' ) . ')' : '' );
		}

		$roles = array( 'guest' => __( 'Guest (not logged in)', 'easy-discounts-header-countdown' ) ) + wp_roles()->get_names();

		$tabs = array(
			'general'   => array( 'label' => __( 'General', 'easy-discounts-header-countdown' ), 'icon' => 'dashicons-tag' ),
			'schedule'  => array( 'label' => __( 'Schedule & Countdown', 'easy-discounts-header-countdown' ), 'icon' => 'dashicons-clock' ),
			'products'  => array( 'label' => __( 'Products', 'easy-discounts-header-countdown' ), 'icon' => 'dashicons-products' ),
			'customers' => array( 'label' => __( 'Customers', 'easy-discounts-header-countdown' ), 'icon' => 'dashicons-groups' ),
			'quantity'  => array( 'label' => __( 'Quantity & Cart', 'easy-discounts-header-countdown' ), 'icon' => 'dashicons-chart-bar' ),
		);

		/**
		 * Filter: the tabs on the discount editor.
		 *
		 * An add-on that adds a tab here also renders its panel on
		 * `ubwc_discount_metabox_sections`.
		 *
		 * @param array $tabs `slug => array( 'label' => …, 'icon' => … )`.
		 */
		UBWC_Admin_Fields::panel_open( 'discount', (array) apply_filters( 'ubwc_discount_panel_tabs', $tabs ) );

		/* ---- General -------------------------------------------------- */
		UBWC_Admin_Fields::section_open( 'general', __( 'General', 'easy-discounts-header-countdown' ), __( 'What the offer is and how it combines with other rules.', 'easy-discounts-header-countdown' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'enabled', 'label' => __( 'Status', 'easy-discounts-header-countdown' ), 'type' => 'toggle', 'value' => $v( 'enabled' ), 'placeholder' => __( 'Enabled', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'scope',
				'label'   => __( 'Rule type', 'easy-discounts-header-countdown' ),
				'type'    => 'segmented',
				'value'   => $v( 'scope' ),
				'options' => array(
					'product' => __( 'Product rule', 'easy-discounts-header-countdown' ),
					'cart'    => __( 'Cart rule', 'easy-discounts-header-countdown' ),
				),
				'desc'    => __( '<strong>Product rules</strong> lower the price of each matching item — shoppers see it struck through. <strong>Cart rules</strong> add a discount line to the cart total.', 'easy-discounts-header-countdown' ),
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'         => 'method',
				'label'       => __( 'Method', 'easy-discounts-header-countdown' ),
				'type'        => 'segmented',
				'value'       => $v( 'method' ),
				'options'     => array(
					'simple' => __( 'Simple', 'easy-discounts-header-countdown' ),
					'bulk'   => __( 'Bulk', 'easy-discounts-header-countdown' ),
				),
				'show_if'     => 'scope=product',
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'         => 'discount_type',
				'label'       => __( 'Discount type', 'easy-discounts-header-countdown' ),
				'type'        => 'select',
				'value'       => $v( 'discount_type' ),
				'options'     => array(
					'percentage'  => __( 'Percentage discount', 'easy-discounts-header-countdown' ),
					'fixed'       => __( 'Fixed discount', 'easy-discounts-header-countdown' ),
					'fixed_price' => __( 'Fixed final price', 'easy-discounts-header-countdown' ),
				),
				'show_if'     => 'scope=cart||method=simple|bulk',
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'discount_amount',
				'label'   => __( 'Discount amount', 'easy-discounts-header-countdown' ),
				'type'    => 'number',
				'value'   => $v( 'discount_amount' ),
				'attrs'   => array( 'min' => 0, 'step' => '0.01' ),
				'show_if' => 'scope=cart;discount_type=percentage|fixed|fixed_price||method=simple|bulk;discount_type=percentage|fixed|fixed_price',
				'desc'    => __( '10 means 10% for a percentage, or 10 in your currency otherwise. On a bulk rule this applies below the first tier — leave 0 for none.', 'easy-discounts-header-countdown' ),
			)
		);
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'apply_when',
				'label'   => __( 'Apply when', 'easy-discounts-header-countdown' ),
				'type'    => 'select',
				'value'   => $v( 'apply_when' ),
				'options' => array(
					'with_others' => __( 'Apply with other discounts', 'easy-discounts-header-countdown' ),
					'this_only'   => __( 'Apply this and discard others', 'easy-discounts-header-countdown' ),
					'if_none'     => __( 'Apply when no other discounts', 'easy-discounts-header-countdown' ),
				),
				'desc'    => __( 'Combined discounts are each worked out on the original price and added together: 10% + 10% = 20%.', 'easy-discounts-header-countdown' ),
			)
		);
		UBWC_Admin_Fields::row( array( 'key' => 'priority', 'label' => __( 'Priority', 'easy-discounts-header-countdown' ), 'type' => 'number', 'value' => $v( 'priority' ), 'attrs' => array( 'min' => 0 ), 'desc' => __( 'Lower numbers win when two “discard others” rules match.', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'label', 'label' => __( 'Label shoppers see', 'easy-discounts-header-countdown' ), 'type' => 'text', 'value' => $v( 'label' ), 'placeholder' => __( 'Defaults to the rule name', 'easy-discounts-header-countdown' ), 'show_if' => 'scope=cart' ) );
		UBWC_Admin_Fields::section_close();

		/* ---- Schedule & countdown ------------------------------------ */
		UBWC_Admin_Fields::section_open( 'schedule', __( 'Schedule & Countdown', 'easy-discounts-header-countdown' ), __( 'Link a countdown and the discount lives exactly as long as it does.', 'easy-discounts-header-countdown' ) );
		UBWC_Admin_Fields::row(
			array(
				'key'     => 'linked_timer_id',
				'label'   => __( 'Linked countdown', 'easy-discounts-header-countdown' ),
				'type'    => 'select',
				'value'   => $linked_timer,
				'options' => $timers,
				'desc'    => sprintf(
					/* translators: %s: link to create a countdown */
					__( 'The discount starts and stops with this countdown — including each visitor’s own evergreen countdown. %s', 'easy-discounts-header-countdown' ),
					'<a href="' . esc_url( admin_url( 'post-new.php?post_type=' . UBWC_CPT_TIMER ) ) . '">' . esc_html__( 'Create a countdown', 'easy-discounts-header-countdown' ) . '</a>'
				),
			)
		);
		UBWC_Admin_Fields::row( array( 'key' => 'start_datetime', 'label' => __( 'Start from', 'easy-discounts-header-countdown' ), 'type' => 'datetime', 'value' => $v( 'start_datetime' ) ) );
		UBWC_Admin_Fields::row(
			array(
				'key'   => 'end_datetime',
				'label' => __( 'End by', 'easy-discounts-header-countdown' ),
				'type'  => 'datetime',
				'value' => $v( 'end_datetime' ),
				/* translators: %s: timezone name */
				'desc'  => sprintf( __( 'Both optional. Timezone: %s', 'easy-discounts-header-countdown' ), '<code>' . esc_html( wp_timezone_string() ) . '</code>' ),
			)
		);
		/**
		 * Action: extra rows at the end of the Schedule tab.
		 *
		 * @param UBWC_Discount_Rule $rule
		 */
		do_action( 'ubwc_discount_metabox_schedule', $rule );
		UBWC_Admin_Fields::section_close();

		/* ---- Products ------------------------------------------------- */
		UBWC_Admin_Fields::section_open( 'products', __( 'Products', 'easy-discounts-header-countdown' ), __( 'Leave everything empty to include the whole catalogue. On a cart rule these decide which items the discount is worked out on.', 'easy-discounts-header-countdown' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'product_ids', 'label' => __( 'Allowed products', 'easy-discounts-header-countdown' ), 'type' => 'products', 'value' => $v( 'product_ids' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'exclude_product_ids', 'label' => __( 'Restricted products', 'easy-discounts-header-countdown' ), 'type' => 'products', 'value' => $v( 'exclude_product_ids' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'category_ids', 'label' => __( 'Allowed categories', 'easy-discounts-header-countdown' ), 'type' => 'categories', 'value' => $v( 'category_ids' ), 'placeholder' => __( 'Any category', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'exclude_category_ids', 'label' => __( 'Restricted categories', 'easy-discounts-header-countdown' ), 'type' => 'categories', 'value' => $v( 'exclude_category_ids' ), 'placeholder' => __( 'No categories', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'exclude_sale', 'label' => __( 'Items on sale', 'easy-discounts-header-countdown' ), 'type' => 'toggle', 'value' => $v( 'exclude_sale' ), 'placeholder' => __( 'Skip products that are already on sale', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::section_close();

		/* ---- Customers ------------------------------------------------ */
		UBWC_Admin_Fields::section_open( 'customers', __( 'Customers', 'easy-discounts-header-countdown' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'require_login', 'label' => __( 'Need login?', 'easy-discounts-header-countdown' ), 'type' => 'toggle', 'value' => $v( 'require_login' ), 'placeholder' => __( 'Logged-in customers only', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'allowed_roles', 'label' => __( 'Allowed roles', 'easy-discounts-header-countdown' ), 'type' => 'checkboxes', 'value' => $v( 'allowed_roles' ), 'options' => $roles, 'desc' => __( 'None ticked = everyone.', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'skip_with_coupon', 'label' => __( 'Coupons', 'easy-discounts-header-countdown' ), 'type' => 'toggle', 'value' => $v( 'skip_with_coupon' ), 'placeholder' => __( 'Don’t apply when a coupon is used', 'easy-discounts-header-countdown' ) ) );
		/**
		 * Action: extra rows at the end of the Customers tab.
		 *
		 * @param UBWC_Discount_Rule $rule
		 */
		do_action( 'ubwc_discount_metabox_customers', $rule );
		UBWC_Admin_Fields::section_close();

		/* ---- Quantity & cart ------------------------------------------ */
		UBWC_Admin_Fields::section_open( 'quantity', __( 'Quantity & Cart', 'easy-discounts-header-countdown' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'min_quantity', 'label' => __( 'Minimum quantity', 'easy-discounts-header-countdown' ), 'type' => 'number', 'value' => $v( 'min_quantity' ), 'attrs' => array( 'min' => 1 ), 'show_if' => 'scope=product', 'desc' => __( 'Of the same item in the cart.', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'min_cart_total', 'label' => __( 'Minimum subtotal', 'easy-discounts-header-countdown' ), 'type' => 'number', 'value' => $v( 'min_cart_total' ), 'attrs' => array( 'min' => 0, 'step' => '0.01' ), 'suffix' => get_woocommerce_currency_symbol(), 'show_if' => 'scope=cart' ) );
		UBWC_Admin_Fields::row( array( 'key' => 'max_cart_total', 'label' => __( 'Maximum subtotal', 'easy-discounts-header-countdown' ), 'type' => 'number', 'value' => $v( 'max_cart_total' ), 'attrs' => array( 'min' => 0, 'step' => '0.01' ), 'suffix' => get_woocommerce_currency_symbol(), 'show_if' => 'scope=cart', 'desc' => __( '0 = no maximum.', 'easy-discounts-header-countdown' ) ) );
		UBWC_Admin_Fields::row( array( 'key' => 'min_cart_items', 'label' => __( 'Minimum items in cart', 'easy-discounts-header-countdown' ), 'type' => 'number', 'value' => $v( 'min_cart_items' ), 'attrs' => array( 'min' => 0 ), 'show_if' => 'scope=cart' ) );

		echo '<div class="ubwc-field ubwc-field--tiers" data-ubwc-show-if="scope=product;method=bulk"><div class="ubwc-field__label"><span class="ubwc-field__name">' . esc_html__( 'Quantity tiers', 'easy-discounts-header-countdown' ) . '</span></div><div class="ubwc-field__control">';
		$this->render_tiers( $rule );
		echo '</div></div>';
		UBWC_Admin_Fields::section_close();

		/**
		 * Action: extra panels, one per tab added through `ubwc_discount_panel_tabs`.
		 *
		 * @param UBWC_Discount_Rule $rule
		 */
		do_action( 'ubwc_discount_metabox_sections', $rule );

		UBWC_Admin_Fields::panel_close();
	}

	/**
	 * @param UBWC_Discount_Rule $rule
	 */
	private function render_tiers( $rule ) {
		$tiers = $rule->tiers();
		if ( empty( $tiers ) ) {
			// One empty row. Example numbers are placeholders only: real values here
			// would be saved (and go live) the next time any field on the rule is saved.
			$tiers = array( array( 'min_qty' => '', 'max_qty' => '', 'type' => '', 'amount' => '' ) );
		}
		?>
		<table class="ubwc-tiers">
			<thead>
				<tr>
					<th><?php echo esc_html__( 'Min qty', 'easy-discounts-header-countdown' ); ?></th>
					<th><?php echo esc_html__( 'Max qty', 'easy-discounts-header-countdown' ); ?></th>
					<th><?php echo esc_html__( 'Type', 'easy-discounts-header-countdown' ); ?></th>
					<th><?php echo esc_html__( 'Amount', 'easy-discounts-header-countdown' ); ?></th>
					<th><span class="screen-reader-text"><?php echo esc_html__( 'Remove', 'easy-discounts-header-countdown' ); ?></span></th>
				</tr>
			</thead>
			<tbody data-ubwc-repeater="tiers">
				<?php
				foreach ( $tiers as $index => $tier ) {
					$this->render_tier_row( (int) $index, $tier );
				}
				?>
			</tbody>
		</table>
		<template data-ubwc-template="tiers"><?php $this->render_tier_row( '__i__', array( 'min_qty' => '', 'max_qty' => '', 'type' => '', 'amount' => '' ) ); ?></template>
		<p><button type="button" class="button" data-ubwc-add="tiers"><?php echo esc_html__( 'Add tier', 'easy-discounts-header-countdown' ); ?></button></p>
		<p class="ubwc-field__desc"><?php echo esc_html__( 'Leave max qty empty for “and above”. The type defaults to the rule’s discount type. Shoppers see these tiers as a table on the product page.', 'easy-discounts-header-countdown' ); ?></p>
		<?php
	}

	/**
	 * @param int|string $index
	 * @param array      $tier
	 */
	private function render_tier_row( $index, $tier ) {
		$base = 'ubwc[bulk_tiers][' . $index . ']';
		$type = isset( $tier['type'] ) ? (string) $tier['type'] : '';
		?>
		<tr data-ubwc-row>
			<td><input type="number" min="1" step="1" name="<?php echo esc_attr( $base . '[min_qty]' ); ?>" value="<?php echo esc_attr( (string) $tier['min_qty'] ); ?>" placeholder="3" /></td>
			<td><input type="number" min="0" step="1" name="<?php echo esc_attr( $base . '[max_qty]' ); ?>" value="<?php echo esc_attr( empty( $tier['max_qty'] ) ? '' : (string) $tier['max_qty'] ); ?>" placeholder="∞" /></td>
			<td>
				<select name="<?php echo esc_attr( $base . '[type]' ); ?>">
					<option value=""><?php echo esc_html__( 'Rule’s type', 'easy-discounts-header-countdown' ); ?></option>
					<option value="percentage" <?php selected( $type, 'percentage' ); ?>><?php echo esc_html__( 'Percentage', 'easy-discounts-header-countdown' ); ?></option>
					<option value="fixed" <?php selected( $type, 'fixed' ); ?>><?php echo esc_html__( 'Fixed off', 'easy-discounts-header-countdown' ); ?></option>
					<option value="fixed_price" <?php selected( $type, 'fixed_price' ); ?>><?php echo esc_html__( 'Fixed price', 'easy-discounts-header-countdown' ); ?></option>
				</select>
			</td>
			<td><input type="number" min="0" step="0.01" name="<?php echo esc_attr( $base . '[amount]' ); ?>" value="<?php echo esc_attr( (string) $tier['amount'] ); ?>" placeholder="10" /></td>
			<td><button type="button" class="button-link ubwc-tiers__remove" data-ubwc-remove aria-label="<?php echo esc_attr__( 'Remove tier', 'easy-discounts-header-countdown' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></td>
		</tr>
		<?php
	}

	/**
	 * The fusion, from the discount's side: what the linked countdown is doing now.
	 *
	 * @param WP_Post $post
	 */
	public function render_countdown_box( $post ) {
		$timer_id = (int) get_post_meta( $post->ID, '_ubwc_linked_timer_id', true );
		if ( ! $timer_id && isset( $_GET['ubwc_link_timer'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
			$timer_id = absint( wp_unslash( $_GET['ubwc_link_timer'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$campaign = $timer_id ? UBWC_Timer_Campaign::load( $timer_id ) : null;

		if ( ! $campaign ) {
			echo '<p class="ubwc-side-lede">' . esc_html__( 'Pair this discount with a countdown so shoppers can see exactly how long the price lasts — and so it really does end on time.', 'easy-discounts-header-countdown' ) . '</p>';
			printf( '<p><a class="button" href="%1$s">%2$s</a></p>', esc_url( admin_url( 'post-new.php?post_type=' . UBWC_CPT_TIMER ) ), esc_html__( 'Create a countdown', 'easy-discounts-header-countdown' ) );
			return;
		}

		$state = UBWC_Admin_List_Tables::timer_state( $campaign );
		printf(
			'<p class="ubwc-side-timer"><a href="%1$s"><strong>%2$s</strong></a> <span class="ubwc-status ubwc-status--%3$s">%4$s</span></p>',
			esc_url( (string) get_edit_post_link( $campaign->id ) ),
			esc_html( get_the_title( $campaign->id ) ? get_the_title( $campaign->id ) : '#' . $campaign->id ),
			esc_attr( $state['key'] ),
			esc_html( $state['label'] )
		);
		if ( '' !== $state['detail'] ) {
			printf( '<p class="ubwc-side-note">%s</p>', esc_html( $state['detail'] ) );
		}
	}

	/**
	 * @param int     $post_id
	 * @param WP_Post $post
	 */
	public function save( $post_id, $post ) {
		$input = UBWC_Admin_Fields::verified_input( $post_id, $post, UBWC_CPT_DISCOUNT, 'ubwc_discount_nonce', self::NONCE );
		if ( null === $input ) {
			return;
		}

		UBWC_Admin_Fields::save_schema( $post_id, UBWC_Discount_Rule::schema(), $input );

		$tiers = array();
		foreach ( isset( $input['bulk_tiers'] ) ? (array) $input['bulk_tiers'] : array() as $tier ) {
			if ( ! is_array( $tier ) ) {
				continue;
			}
			$min = isset( $tier['min_qty'] ) ? (int) $tier['min_qty'] : 0;
			if ( $min < 1 ) {
				continue;
			}
			$max     = isset( $tier['max_qty'] ) ? max( 0, (int) $tier['max_qty'] ) : 0;
			$tiers[] = array(
				'min_qty' => $min,
				'max_qty' => $max > 0 && $max < $min ? $min : $max,
				'type'    => UBWC_Helpers::enum( isset( $tier['type'] ) ? $tier['type'] : '', array( 'percentage', 'fixed', 'fixed_price' ), '' ),
				'amount'  => max( 0, (float) wc_format_decimal( isset( $tier['amount'] ) ? $tier['amount'] : 0 ) ),
			);
		}
		update_post_meta( $post_id, '_ubwc_bulk_tiers', $tiers );

		/**
		 * Action: a discount rule was saved from its editor.
		 *
		 * @param int   $post_id
		 * @param array $input   The sanitised form values.
		 */
		do_action( 'ubwc_discount_rule_saved', $post_id, $input );
	}
}
