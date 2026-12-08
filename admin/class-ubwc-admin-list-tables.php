<?php
/**
 * List screens for campaigns and rules: status, mode, shortcode and schedule
 * columns; Product/Cart rule views; Duplicate and Activate/Deactivate actions.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Admin_List_Tables {

	const ACTION_NONCE = 'ubwc_row_action';

	public function hooks() {
		add_filter( 'manage_' . UBWC_CPT_TIMER . '_posts_columns', array( $this, 'timer_columns' ) );
		add_action( 'manage_' . UBWC_CPT_TIMER . '_posts_custom_column', array( $this, 'timer_column' ), 10, 2 );
		add_filter( 'manage_' . UBWC_CPT_DISCOUNT . '_posts_columns', array( $this, 'discount_columns' ) );
		add_action( 'manage_' . UBWC_CPT_DISCOUNT . '_posts_custom_column', array( $this, 'discount_column' ), 10, 2 );

		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_ubwc_duplicate', array( $this, 'handle_duplicate' ) );
		add_action( 'admin_post_ubwc_toggle', array( $this, 'handle_toggle' ) );

		add_filter( 'views_edit-' . UBWC_CPT_DISCOUNT, array( $this, 'discount_views' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_discount_scope' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
	}

	/* ---------------------------------------------------------------------
	 * Timers
	 * ------------------------------------------------------------------ */

	public function timer_columns( $columns ) {
		return array(
			'cb'             => isset( $columns['cb'] ) ? $columns['cb'] : '',
			'title'          => esc_html__( 'Campaign', 'easy-discounts-header-countdown' ),
			'ubwc_status'    => esc_html__( 'Status', 'easy-discounts-header-countdown' ),
			'ubwc_mode'      => esc_html__( 'Mode', 'easy-discounts-header-countdown' ),
			'ubwc_where'     => esc_html__( 'Shown', 'easy-discounts-header-countdown' ),
			'ubwc_discounts' => esc_html__( 'Linked discounts', 'easy-discounts-header-countdown' ),
			'ubwc_shortcode' => esc_html__( 'Shortcode', 'easy-discounts-header-countdown' ),
			'date'           => esc_html__( 'Date', 'easy-discounts-header-countdown' ),
		);
	}

	public function timer_column( $column, $post_id ) {
		$campaign = UBWC_Timer_Campaign::load( $post_id );
		if ( ! $campaign ) {
			return;
		}
		switch ( $column ) {
			case 'ubwc_status':
				$state = self::timer_state( $campaign );
				printf( '<span class="ubwc-status ubwc-status--%1$s">%2$s</span>', esc_attr( $state['key'] ), esc_html( $state['label'] ) );
				if ( '' !== $state['detail'] ) {
					printf( '<br /><span class="ubwc-muted">%s</span>', esc_html( $state['detail'] ) );
				}
				break;

			case 'ubwc_mode':
				/**
				 * Filter: countdown mode labels for the campaign list.
				 *
				 * @param array $modes mode => label.
				 */
				$modes = (array) apply_filters(
					'ubwc_timer_mode_labels',
					array(
						'fixed'     => __( 'One-time', 'easy-discounts-header-countdown' ),
						'evergreen' => __( 'Evergreen', 'easy-discounts-header-countdown' ),
					)
				);
				echo esc_html( isset( $modes[ $campaign->mode() ] ) ? $modes[ $campaign->mode() ] : $campaign->mode() );
				break;

			case 'ubwc_where':
				$where = array();
				if ( $campaign->get( 'wc_enabled' ) ) {
					$labels  = UBWC_Timer_Campaign::placement_labels();
					$where[] = isset( $labels[ $campaign->get( 'placement' ) ] ) ? $labels[ $campaign->get( 'placement' ) ] : __( 'Product pages', 'easy-discounts-header-countdown' );
				}
				if ( $campaign->get( 'show_sticky_bar' ) ) {
					$where[] = 'bottom' === $campaign->get( 'bar_position' ) ? __( 'Footer bar', 'easy-discounts-header-countdown' ) : __( 'Header bar', 'easy-discounts-header-countdown' );
				}
				echo esc_html( empty( $where ) ? __( 'Shortcode / block only', 'easy-discounts-header-countdown' ) : implode( ' · ', $where ) );
				break;

			case 'ubwc_discounts':
				$rules = UBWC_Discount_Timer_Link::rules_linked_to_timer( $post_id, true );
				if ( empty( $rules ) ) {
					echo '<span class="ubwc-muted">—</span>';
					break;
				}
				$links = array();
				foreach ( $rules as $rule ) {
					$links[] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( (string) get_edit_post_link( $rule->id ) ), esc_html( $rule->summary() ) );
				}
				echo wp_kses_post( implode( '<br />', $links ) );
				break;

			case 'ubwc_shortcode':
				$code = '[ubwc_timer id="' . (int) $post_id . '"]';
				printf(
					'<button type="button" class="ubwc-shortcode" data-ubwc-copy="%1$s" title="%2$s"><code>%3$s</code></button>',
					esc_attr( $code ),
					esc_attr__( 'Click to copy', 'easy-discounts-header-countdown' ),
					esc_html( $code )
				);
				break;
		}
	}

	/**
	 * Where a campaign is in its life, for status pills.
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 * @return array{key:string,label:string,detail:string}
	 */
	public static function timer_state( $campaign ) {
		$status = get_post_status( $campaign->id );
		if ( 'publish' !== $status ) {
			return array(
				'key'    => 'draft',
				'label'  => __( 'Draft', 'easy-discounts-header-countdown' ),
				'detail' => '',
			);
		}
		if ( ! $campaign->is_enabled() ) {
			return array(
				'key'    => 'inactive',
				'label'  => __( 'Inactive', 'easy-discounts-header-countdown' ),
				'detail' => '',
			);
		}

		switch ( $campaign->mode() ) {
			case UBWC_Timer_Campaign::MODE_EVERGREEN:
				return array(
					'key'    => 'running',
					'label'  => __( 'Active', 'easy-discounts-header-countdown' ),
					'detail' => __( 'Each visitor’s own countdown', 'easy-discounts-header-countdown' ),
				);
		}

		if ( $campaign->is_scheduled() ) {
			$start = UBWC_Helpers::parse_site_datetime( $campaign->get( 'start_datetime' ) );
			return array(
				'key'    => 'scheduled',
				'label'  => __( 'Scheduled', 'easy-discounts-header-countdown' ),
				/* translators: %s: date and time */
				'detail' => $start ? sprintf( __( 'Starts %s', 'easy-discounts-header-countdown' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $start ) ) : '',
			);
		}

		$deadline = $campaign->get_deadline_timestamp();
		if ( ! $deadline ) {
			return array(
				'key'    => 'inactive',
				'label'  => __( 'Not set up', 'easy-discounts-header-countdown' ),
				'detail' => __( 'Add an end date on the Schedule tab', 'easy-discounts-header-countdown' ),
			);
		}
		if ( $campaign->is_expired() ) {
			return array(
				'key'    => 'expired',
				'label'  => __( 'Expired', 'easy-discounts-header-countdown' ),
				/* translators: %s: human time difference, e.g. "3 hours" */
				'detail' => sprintf( __( 'Ended %s ago', 'easy-discounts-header-countdown' ), human_time_diff( $deadline ) ),
			);
		}
		return array(
			'key'    => 'running',
			'label'  => __( 'Running', 'easy-discounts-header-countdown' ),
			/* translators: %s: human time difference, e.g. "3 hours" */
			'detail' => sprintf( __( 'Ends in %s', 'easy-discounts-header-countdown' ), human_time_diff( $deadline ) ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Discounts
	 * ------------------------------------------------------------------ */

	public function discount_columns( $columns ) {
		return array(
			'cb'             => isset( $columns['cb'] ) ? $columns['cb'] : '',
			'title'          => esc_html__( 'Name', 'easy-discounts-header-countdown' ),
			'ubwc_enabled'   => esc_html__( 'Status', 'easy-discounts-header-countdown' ),
			'ubwc_type'      => esc_html__( 'Rule type', 'easy-discounts-header-countdown' ),
			'ubwc_discount'  => esc_html__( 'Discount', 'easy-discounts-header-countdown' ),
			'ubwc_schedule'  => esc_html__( 'Schedule', 'easy-discounts-header-countdown' ),
			'ubwc_countdown' => esc_html__( 'Countdown', 'easy-discounts-header-countdown' ),
			'ubwc_priority'  => esc_html__( 'Priority', 'easy-discounts-header-countdown' ),
		);
	}

	public function discount_column( $column, $post_id ) {
		try {
			$rule = new UBWC_Discount_Rule( (int) $post_id );
		} catch ( Exception $e ) {
			return;
		}

		switch ( $column ) {
			case 'ubwc_enabled':
				$live     = 'publish' === get_post_status( $post_id ) && $rule->is_enabled();
				$linked   = $rule->get( 'linked_timer_id' ) ? UBWC_Timer_Campaign::load( (int) $rule->get( 'linked_timer_id' ) ) : null;
				$per_user = $linked && UBWC_Timer_Campaign::MODE_EVERGREEN === $linked->mode(); // Depends on each visitor, not on now.
				if ( $live && ! $per_user && ! $rule->is_within_schedule() ) {
					printf( '<span class="ubwc-status ubwc-status--scheduled">%s</span>', esc_html__( 'Waiting', 'easy-discounts-header-countdown' ) );
				} else {
					printf( '<span class="ubwc-status ubwc-status--%1$s">%2$s</span>', $live ? 'running' : 'inactive', $live ? esc_html__( 'Active', 'easy-discounts-header-countdown' ) : esc_html__( 'Inactive', 'easy-discounts-header-countdown' ) );
				}
				break;

			case 'ubwc_type':
				echo esc_html( UBWC_Discount_Rule::SCOPE_CART === $rule->scope() ? __( 'Cart rule', 'easy-discounts-header-countdown' ) : __( 'Product rule', 'easy-discounts-header-countdown' ) );
				/**
				 * Filter: discount method labels for the rule list.
				 *
				 * @param array $methods method => label.
				 */
				$methods = (array) apply_filters(
					'ubwc_discount_method_labels',
					array(
						'simple' => __( 'Simple', 'easy-discounts-header-countdown' ),
						'bulk'   => __( 'Bulk', 'easy-discounts-header-countdown' ),
					)
				);
				if ( UBWC_Discount_Rule::SCOPE_PRODUCT === $rule->scope() ) {
					printf( '<br /><span class="ubwc-muted">%s</span>', esc_html( isset( $methods[ $rule->method() ] ) ? $methods[ $rule->method() ] : $rule->method() ) );
				}
				break;

			case 'ubwc_discount':
				echo '<strong>' . esc_html( $rule->summary() ) . '</strong>';
				$when = array(
					'with_others' => __( 'Combines with others', 'easy-discounts-header-countdown' ),
					'this_only'   => __( 'Discards others', 'easy-discounts-header-countdown' ),
					'if_none'     => __( 'Only if no other discount', 'easy-discounts-header-countdown' ),
				);
				printf( '<br /><span class="ubwc-muted">%s</span>', esc_html( $when[ $rule->apply_when() ] ) );
				break;

			case 'ubwc_schedule':
				$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
				$start  = UBWC_Helpers::parse_site_datetime( $rule->get( 'start_datetime' ) );
				$end    = UBWC_Helpers::parse_site_datetime( $rule->get( 'end_datetime' ) );
				if ( ! $start && ! $end ) {
					echo '<span class="ubwc-muted">' . esc_html__( 'Always', 'easy-discounts-header-countdown' ) . '</span>';
				} else {
					echo esc_html( ( $start ? wp_date( $format, $start ) : '…' ) . ' → ' . ( $end ? wp_date( $format, $end ) : '…' ) );
				}
				/**
				 * Action: extra lines in a rule's Schedule column.
				 *
				 * @param UBWC_Discount_Rule $rule
				 */
				do_action( 'ubwc_discount_schedule_column', $rule );
				break;

			case 'ubwc_countdown':
				$campaign = $rule->get( 'linked_timer_id' ) ? UBWC_Timer_Campaign::load( (int) $rule->get( 'linked_timer_id' ) ) : null;
				if ( ! $campaign ) {
					echo '<span class="ubwc-muted">—</span>';
					break;
				}
				$state = self::timer_state( $campaign );
				printf(
					'<a href="%1$s">%2$s</a><br /><span class="ubwc-status ubwc-status--%3$s">%4$s</span>',
					esc_url( (string) get_edit_post_link( $campaign->id ) ),
					esc_html( get_the_title( $campaign->id ) ? get_the_title( $campaign->id ) : '#' . $campaign->id ),
					esc_attr( $state['key'] ),
					esc_html( $state['label'] )
				);
				break;

			case 'ubwc_priority':
				echo esc_html( (string) $rule->priority() );
				break;
		}
	}

	/**
	 * "All | Product rules | Cart rules" — the two lists the reference plugin keeps on separate tabs.
	 *
	 * @param array $views
	 * @return array
	 */
	public function discount_views( $views ) {
		$current = isset( $_GET['ubwc_scope'] ) ? sanitize_key( wp_unslash( $_GET['ubwc_scope'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- List filter only.
		$base    = admin_url( 'edit.php?post_type=' . UBWC_CPT_DISCOUNT );
		foreach ( array(
			'product' => __( 'Product rules', 'easy-discounts-header-countdown' ),
			'cart'    => __( 'Cart rules', 'easy-discounts-header-countdown' ),
		) as $scope => $label ) {
			$views[ 'ubwc_' . $scope ] = sprintf(
				'<a href="%1$s"%2$s>%3$s</a>',
				esc_url( add_query_arg( 'ubwc_scope', $scope, $base ) ),
				$current === $scope ? ' class="current" aria-current="page"' : '',
				esc_html( $label )
			);
		}
		return $views;
	}

	/**
	 * @param WP_Query $query
	 */
	public function filter_discount_scope( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || UBWC_CPT_DISCOUNT !== $query->get( 'post_type' ) ) {
			return;
		}
		$scope = isset( $_GET['ubwc_scope'] ) ? sanitize_key( wp_unslash( $_GET['ubwc_scope'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- List filter only.
		if ( ! in_array( $scope, array( 'product', 'cart' ), true ) ) {
			return;
		}
		$clause = array(
			'key'   => '_ubwc_scope',
			'value' => $scope,
		);
		if ( 'product' === $scope ) {
			// Rules saved before the scope field existed are product rules.
			$clause = array(
				'relation' => 'OR',
				$clause,
				array(
					'key'     => '_ubwc_scope',
					'compare' => 'NOT EXISTS',
				),
			);
		}
		$query->set( 'meta_query', array( $clause ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin list filter on a small post type.
	}

	/* ---------------------------------------------------------------------
	 * Row actions
	 * ------------------------------------------------------------------ */

	public function row_actions( $actions, $post ) {
		if ( ! in_array( $post->post_type, array( UBWC_CPT_TIMER, UBWC_CPT_DISCOUNT ), true ) || ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'] );

		$enabled = 'no' !== get_post_meta( $post->ID, '_ubwc_enabled', true );
		$toggle  = wp_nonce_url( admin_url( 'admin-post.php?action=ubwc_toggle&post=' . $post->ID ), self::ACTION_NONCE . $post->ID );
		$copy    = wp_nonce_url( admin_url( 'admin-post.php?action=ubwc_duplicate&post=' . $post->ID ), self::ACTION_NONCE . $post->ID );

		$actions['ubwc_toggle']    = sprintf( '<a href="%1$s">%2$s</a>', esc_url( $toggle ), $enabled ? esc_html__( 'Deactivate', 'easy-discounts-header-countdown' ) : esc_html__( 'Activate', 'easy-discounts-header-countdown' ) );
		$actions['ubwc_duplicate'] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( $copy ), esc_html__( 'Duplicate', 'easy-discounts-header-countdown' ) );
		return $actions;
	}

	/**
	 * @return WP_Post The post the request is about, after nonce + capability checks.
	 */
	private function verified_post() {
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified just below.
		check_admin_referer( self::ACTION_NONCE . $post_id );
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, array( UBWC_CPT_TIMER, UBWC_CPT_DISCOUNT ), true ) || ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'easy-discounts-header-countdown' ) );
		}
		return $post;
	}

	public function handle_toggle() {
		$post    = $this->verified_post();
		$enabled = 'no' !== get_post_meta( $post->ID, '_ubwc_enabled', true );
		update_post_meta( $post->ID, '_ubwc_enabled', $enabled ? 'no' : 'yes' );
		if ( UBWC_CPT_TIMER === $post->post_type ) {
			UBWC_Timer_Actions::schedule( $post->ID );
		}
		wp_safe_redirect( add_query_arg( 'ubwc_notice', $enabled ? 'deactivated' : 'activated', admin_url( 'edit.php?post_type=' . $post->post_type ) ) );
		exit;
	}

	public function handle_duplicate() {
		$post = $this->verified_post();

		$copy_id = wp_insert_post(
			array(
				'post_type'   => $post->post_type,
				'post_status' => 'draft',
				/* translators: %s: original title */
				'post_title'  => sprintf( __( '%s (copy)', 'easy-discounts-header-countdown' ), $post->post_title ),
			),
			true
		);
		if ( is_wp_error( $copy_id ) ) {
			wp_die( esc_html( $copy_id->get_error_message() ) );
		}

		foreach ( array_keys( (array) get_post_meta( $post->ID ) ) as $key ) {
			if ( 0 !== strpos( $key, '_ubwc_' ) || '_ubwc_stock_done' === $key ) {
				continue;
			}
			// Read each key through the API so core decodes it, and slash it again
			// on the way in: add_post_meta() strips one level of slashes.
			foreach ( get_post_meta( $post->ID, $key, false ) as $value ) {
				add_post_meta( $copy_id, $key, wp_slash( $value ) );
			}
		}

		wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . (int) $copy_id ) );
		exit;
	}

	public function notices() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, array( UBWC_CPT_TIMER, UBWC_CPT_DISCOUNT ), true ) || 'edit' !== $screen->base ) {
			return;
		}
		$notice = isset( $_GET['ubwc_notice'] ) ? sanitize_key( wp_unslash( $_GET['ubwc_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$texts  = array(
			'activated'   => __( 'Activated.', 'easy-discounts-header-countdown' ),
			'deactivated' => __( 'Deactivated.', 'easy-discounts-header-countdown' ),
		);
		if ( isset( $texts[ $notice ] ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $texts[ $notice ] ) );
		}
	}
}
