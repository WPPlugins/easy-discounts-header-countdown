<?php
/**
 * Renders countdown timers on the frontend.
 *
 * The server computes the absolute deadline once per request and passes it to
 * the browser; the browser counts down and runs the live expiry actions. The
 * server runs the same actions for anyone who arrives after expiry.
 *
 * Where a timer can appear:
 *   - a product-page position (see UBWC_Product_Slots for why those survive
 *     page builders and block themes);
 *   - the header or footer announcement bar;
 *   - the [ubwc_timer] shortcode, the "Countdown Timer" block, or the Elementor
 *     widget, all of which call render().
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Timer_Renderer {

	/** @var bool */
	private $rendered_any = false;

	/** @var array<string,true> De-duplication for non-slot placements. */
	private $loop_done = array();

	/** @var bool Top bars already printed at wp_body_open. */
	private $top_bars_printed = false;

	public function hooks() {
		add_action( 'wp', array( $this, 'register_product_hooks' ) );
		add_action( 'wp_body_open', array( $this, 'render_top_bars' ), 5 );
		add_action( 'wp_footer', array( $this, 'render_footer_bars' ) );
	}

	/**
	 * Register product-page placements for every enabled campaign.
	 */
	public function register_product_hooks() {
		if ( is_admin() ) {
			return;
		}

		/**
		 * Filter: extra placement key => [hook, priority] pairs.
		 *
		 * The six named product-page positions are handled by UBWC_Product_Slots.
		 * Anything else a campaign's placement names is looked up here.
		 *
		 * @param array $hooks Placement map.
		 */
		$extra_hooks = (array) apply_filters( 'ubwc_timer_placement_hooks', array() );

		foreach ( UBWC_Timer_Campaign::query_active() as $campaign ) {
			if ( ! $campaign->get( 'wc_enabled' ) ) {
				continue;
			}
			$placement   = (string) $campaign->get( 'placement', 'below_price' );
			$campaign_id = (int) $campaign->id;
			$callback    = function ( $product ) use ( $campaign_id ) {
				$this->render_for_product( $campaign_id, $product );
			};

			if ( isset( UBWC_Product_Slots::SLOTS[ $placement ] ) ) {
				UBWC_Product_Slots::register( $placement, 'timer-' . $campaign_id, $callback );
				continue;
			}

			if ( isset( $extra_hooks[ $placement ] ) && is_array( $extra_hooks[ $placement ] ) ) {
				list( $hook, $priority ) = $extra_hooks[ $placement ];
				add_action(
					$hook,
					function () use ( $campaign_id ) {
						$product = UBWC_Product_Slots::current_product();
						if ( ! $product ) {
							return;
						}
						$key = $campaign_id . ':' . $product->get_id() . ':' . current_filter();
						if ( isset( $this->loop_done[ $key ] ) ) {
							return;
						}
						$this->loop_done[ $key ] = true;
						$this->render_for_product( $campaign_id, $product );
					},
					(int) $priority
				);
			}
		}
	}

	/**
	 * Render a campaign's timer for a product if it targets that product.
	 *
	 * @param int        $campaign_id
	 * @param WC_Product $product
	 */
	public function render_for_product( $campaign_id, $product ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$campaign = UBWC_Timer_Campaign::load( $campaign_id );
		if ( ! $campaign || ! $campaign->is_enabled() || ! $campaign->targets_product( $product ) ) {
			return;
		}
		echo wp_kses( $this->render( $campaign, array( 'context' => 'product' ) ), self::allowed_html() );
	}

	/**
	 * Should this campaign's announcement bar appear on the current page?
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 * @return bool
	 */
	public static function bar_should_render( $campaign ) {
		/**
		 * Filter: whether a campaign's announcement bar shows on the current page.
		 *
		 * @param bool                $show
		 * @param UBWC_Timer_Campaign $campaign
		 */
		return (bool) apply_filters( 'ubwc_bar_should_render', (bool) $campaign->get( 'show_sticky_bar' ), $campaign );
	}

	/**
	 * Header bars, printed right after <body> opens so they sit above the site header.
	 */
	public function render_top_bars() {
		if ( is_admin() ) {
			return;
		}
		$this->top_bars_printed = true;
		$this->render_bars( 'top' );
	}

	/**
	 * Footer bars, plus header bars on themes that never call wp_body_open()
	 * (the script moves those to the top of the page).
	 */
	public function render_footer_bars() {
		if ( is_admin() ) {
			return;
		}
		if ( ! $this->top_bars_printed ) {
			$this->render_bars( 'top' );
		}
		$this->render_bars( 'bottom' );
	}

	/**
	 * @param string $position 'top' or 'bottom'.
	 */
	private function render_bars( $position ) {
		foreach ( UBWC_Timer_Campaign::query_active() as $campaign ) {
			if ( $position !== $campaign->get( 'bar_position', 'top' ) ) {
				continue;
			}
			if ( ! self::bar_should_render( $campaign ) ) {
				continue;
			}

			$markup = $this->render(
				$campaign,
				array(
					'sticky'  => true,
					'context' => 'bar',
				)
			);
			if ( '' === $markup ) {
				continue;
			}

			$attributes = array(
				'class'         => 'ubwc-sticky-bar-wrap ubwc-sticky-bar-wrap--' . $position,
				'data-ubwc-bar' => (string) $campaign->id,
			);
			/**
			 * Filter: attributes on an announcement bar's wrapper.
			 *
			 * @param array               $attributes name => value (escaped on output).
			 * @param UBWC_Timer_Campaign $campaign
			 */
			$attributes = (array) apply_filters( 'ubwc_bar_attributes', $attributes, $campaign );

			echo '<div';
			foreach ( $attributes as $name => $value ) {
				printf( ' %s="%s"', esc_attr( sanitize_key( $name ) === $name ? $name : sanitize_key( $name ) ), esc_attr( (string) $value ) );
			}
			echo '>';
			echo wp_kses( $markup, self::allowed_html() );
			if ( $campaign->get( 'bar_dismissible' ) ) {
				printf(
					'<button type="button" class="ubwc-sticky-bar__dismiss" data-ubwc-dismiss aria-label="%s"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false"><path d="M2.5 2.5l11 11m0-11l-11 11" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/></svg></button>',
					esc_attr__( 'Dismiss this offer bar', 'easy-discounts-header-countdown' )
				);
			}
			echo '</div>';
		}
	}

	/**
	 * Render a timer to HTML.
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 * @param array               $args     sticky (bool), context (string).
	 * @return string
	 */
	public function render( $campaign, $args = array() ) {
		if ( ! $campaign instanceof UBWC_Timer_Campaign ) {
			return '';
		}
		$preview = ! empty( $args['preview'] );

		if ( $preview ) {
			// The editor preview: a believable running countdown, whatever the schedule.
			$now    = UBWC_Helpers::now();
			$window = array( $now - 6 * HOUR_IN_SECONDS, $now + 2 * DAY_IN_SECONDS + 5 * HOUR_IN_SECONDS + 42 * MINUTE_IN_SECONDS );
		} else {
			if ( ! $campaign->is_enabled() || $campaign->is_scheduled() ) {
				return '';
			}
			$window = $campaign->get_window();
			if ( ! $window ) {
				return '';
			}
		}
		list( $start_ts, $deadline ) = $window;

		$sticky  = ! empty( $args['sticky'] );
		$context = isset( $args['context'] ) ? (string) $args['context'] : 'shortcode';
		$expired = ! $preview && UBWC_Helpers::now() >= $deadline;
		$actions = $preview ? array() : $campaign->get_actions();

		// Actions the server can settle before anything is sent.
		$message = '';
		foreach ( $actions as $action ) {
			if ( UBWC_Timer_Campaign::ACTION_MESSAGE === $action['type'] && '' === $message ) {
				$message = (string) $action['message'];
			}
		}
		if ( $expired && $campaign->find_action( UBWC_Timer_Campaign::ACTION_HIDE ) ) {
			return '';
		}

		$this->rendered_any = true;

		$classes   = array( 'ubwc-timer' );
		$classes[] = $sticky ? 'ubwc-timer--sticky' : 'ubwc-timer--inline';
		$classes[] = 'ubwc-timer--align-' . $campaign->get( 'align', 'left' );
		$classes[] = 'ubwc-timer--ctx-' . sanitize_html_class( $context );
		if ( ! $campaign->get( 'show_labels' ) ) {
			$classes[] = 'ubwc-timer--no-labels';
		}
		if ( 'below' === $campaign->get( 'headline_position' ) ) {
			$classes[] = 'ubwc-timer--headline-below';
		}
		if ( $expired ) {
			$classes[] = 'is-expired';
		}
		if ( $expired && '' !== $message ) {
			$classes[] = 'has-message';
		}

		/**
		 * Filter: CSS classes on the timer's root element.
		 *
		 * @param string[]            $classes  Class names.
		 * @param UBWC_Timer_Campaign $campaign The campaign being rendered.
		 * @param array               $args     Render arguments.
		 */
		$classes = (array) apply_filters( 'ubwc_timer_classes', $classes, $campaign, $args );

		$vars = array(
			'--ubwc-surface'        => $campaign->get( 'background_color' ),
			'--ubwc-ink'            => $campaign->get( 'text_color' ),
			'--ubwc-digit-color'    => $campaign->get( 'digit_color' ),
			'--ubwc-label-color'    => $campaign->get( 'label_color' ),
			'--ubwc-headline-color' => $campaign->get( 'headline_color' ),
			'--ubwc-cta-bg'         => $campaign->get( 'cta_bg' ),
			'--ubwc-cta-color'      => $campaign->get( 'cta_color' ),
			'--ubwc-digit-size'     => $campaign->get( 'digit_size' ) ? (int) $campaign->get( 'digit_size' ) . 'px' : '',
			'--ubwc-label-size'     => $campaign->get( 'label_size' ) ? (int) $campaign->get( 'label_size' ) . 'px' : '',
			'--ubwc-headline-size'  => $campaign->get( 'headline_size' ) ? (int) $campaign->get( 'headline_size' ) . 'px' : '',
		);
		/**
		 * Filter: CSS custom properties set inline on the timer.
		 *
		 * Values are validated here, so an extension cannot inject declarations.
		 *
		 * @param array               $vars     --name => value.
		 * @param UBWC_Timer_Campaign $campaign
		 * @param array               $args
		 */
		$vars  = (array) apply_filters( 'ubwc_timer_style_vars', $vars, $campaign, $args );
		$style = self::build_style( $vars );

		$headline = (string) $campaign->get( 'headline' );
		$labels   = $this->get_labels( $campaign );
		$groups   = array();
		foreach ( array( 'days', 'hours', 'minutes', 'seconds' ) as $group ) {
			// The preview keeps every unit in the markup so the editor can toggle them live.
			if ( $preview || $campaign->get( 'show_' . $group ) ) {
				$groups[] = $group;
			}
		}
		if ( empty( $groups ) ) {
			$groups = array( 'days', 'hours', 'minutes', 'seconds' );
		}

		// The browser needs the live actions; the server-only ones stay here.
		$client_actions = array();
		foreach ( $actions as $action ) {
			switch ( $action['type'] ) {
				case UBWC_Timer_Campaign::ACTION_HIDE:
					$client_actions[] = array( 'type' => $action['type'] );
					break;
				case UBWC_Timer_Campaign::ACTION_HIDE_ADD_TO_CART:
					// Only where it applies: a header bar expiring on some other product's
					// page must not hide that product's button.
					$current = function_exists( 'is_product' ) && is_product() ? wc_get_product( get_queried_object_id() ) : null;
					if ( $current && $campaign->targets_product( $current ) ) {
						$client_actions[] = array( 'type' => $action['type'] );
					}
					break;
				case UBWC_Timer_Campaign::ACTION_MESSAGE:
					$client_actions[] = array(
						'type'    => $action['type'],
						'message' => (string) $action['message'],
					);
					break;
				case UBWC_Timer_Campaign::ACTION_REDIRECT:
					if ( '' !== $action['redirect_url'] ) {
						$client_actions[] = array(
							'type' => $action['type'],
							'url'  => esc_url_raw( $action['redirect_url'] ),
						);
					}
					break;
				case UBWC_Timer_Campaign::ACTION_STOCK_STATUS:
					// Settled on the server; a reload shows the result.
					$client_actions[] = array( 'type' => 'reload' );
					break;
				default:
					/**
					 * Filter: what the browser does for an action type added by an add-on.
					 *
					 * Return an array such as `array( 'type' => 'reload' )`, or null for
					 * an action that needs nothing from the browser.
					 *
					 * @param array|null          $client   Default null.
					 * @param array               $action   The stored action.
					 * @param UBWC_Timer_Campaign $campaign
					 */
					$client = apply_filters( 'ubwc_timer_client_action', null, $action, $campaign );
					if ( is_array( $client ) && ! empty( $client['type'] ) ) {
						$client_actions[] = array( 'type' => sanitize_key( $client['type'] ) );
					}
					break;
			}
		}

		$data = array(
			'data-ubwc-timer'    => (string) $campaign->id,
			'data-ubwc-deadline' => (string) $deadline,
			'data-ubwc-start'    => $start_ts && $start_ts < $deadline ? (string) $start_ts : '',
			'data-ubwc-actions'  => wp_json_encode( $client_actions ),
			'data-ubwc-message'  => $message,
		);
		if ( ! $preview && UBWC_Timer_Campaign::MODE_EVERGREEN === $campaign->mode() ) {
			// Lets the browser keep the start when the server could no longer set a cookie.
			$data['data-ubwc-eg']       = (string) $start_ts;
			$data['data-ubwc-duration'] = (string) $campaign->duration_seconds();
			if ( 'immediate' === $campaign->get( 'restart' ) ) {
				$data['data-ubwc-restart'] = (string) $campaign->duration_seconds();
			}
		}
		ob_start();
		?>
		<div class="<?php echo esc_attr( implode( ' ', array_map( 'sanitize_html_class', $classes ) ) ); ?>"<?php foreach ( $data as $name => $value ) : ?><?php if ( '' !== $value ) : ?> <?php echo esc_attr( $name ); ?>="<?php echo esc_attr( $value ); ?>"<?php endif; ?><?php endforeach; ?><?php if ( $style ) : ?> style="<?php echo esc_attr( $style ); ?>"<?php endif; ?>>
			<div class="ubwc-timer__inner">
				<?php if ( '' !== $headline || $preview ) : ?>
					<p class="ubwc-timer__headline"<?php echo '' === $headline ? ' hidden' : ''; ?>>
						<span class="ubwc-timer__beacon" aria-hidden="true"></span>
						<span class="ubwc-timer__headline-text"><?php echo esc_html( $headline ); ?></span>
					</p>
				<?php endif; ?>

				<?php /* Digits are decorative: a per-second live region would make screen readers unusable. The text alternative below carries the same information at a humane cadence. */ ?>
				<div class="ubwc-timer__digits" aria-hidden="true">
					<?php foreach ( $groups as $group_index => $group ) : ?>
						<?php if ( $group_index > 0 ) : ?>
							<span class="ubwc-timer__sep"></span>
						<?php endif; ?>
						<span class="ubwc-timer__group" data-ubwc-group="<?php echo esc_attr( $group ); ?>"<?php echo $preview && ! $campaign->get( 'show_' . $group ) ? ' hidden' : ''; ?>>
							<span class="ubwc-timer__cell">
								<span class="ubwc-timer__value"><?php echo $expired ? '00' : '--'; ?></span>
							</span>
							<span class="ubwc-timer__label"><?php echo esc_html( $labels[ $group ] ); ?></span>
						</span>
					<?php endforeach; ?>
				</div>

				<p class="ubwc-timer__a11y" role="status" data-ubwc-a11y></p>

				<?php if ( $expired && '' !== $message ) : ?>
					<p class="ubwc-timer__expired-message"><?php echo esc_html( $message ); ?></p>
				<?php endif; ?>

				<?php
				/**
				 * Filter: content rendered inside the timer body, below the digits.
				 *
				 * Use this for anything that belongs to the timer visually — the
				 * linked-discount note uses it. Whatever comes back is limited to
				 * the tags and attributes in allowed_html().
				 *
				 * @param string              $content  Markup to render. Default empty.
				 * @param UBWC_Timer_Campaign $campaign The campaign being rendered.
				 */
				echo wp_kses( (string) apply_filters( 'ubwc_timer_footer_content', '', $campaign ), self::allowed_html() );
				?>

				<?php echo wp_kses( $this->render_cta( $campaign, $preview ), self::allowed_html() ); ?>
			</div>

			<?php if ( $start_ts && $start_ts < $deadline ) : ?>
				<div class="ubwc-timer__track" aria-hidden="true"><span class="ubwc-timer__fill"></span></div>
			<?php endif; ?>
		</div>
		<?php
		$html = (string) ob_get_clean();

		/**
		 * Filter: the complete timer markup, for wrapping or appending around it.
		 *
		 * To add something *inside* the timer, use `ubwc_timer_footer_content`
		 * instead — content appended here lands outside the bordered container.
		 *
		 * Whatever a filter returns is limited to the tags and attributes in
		 * allowed_html() before it leaves this method.
		 *
		 * @param string              $html
		 * @param UBWC_Timer_Campaign $campaign
		 */
		$html = (string) apply_filters( 'ubwc_timer_after_render', $html, $campaign );

		return wp_kses( $html, self::allowed_html() );
	}

	/**
	 * The tags and attributes a timer is made of.
	 *
	 * Every place that prints timer markup passes it through wp_kses() with this
	 * list, so nothing a filter adds can carry a script or an event handler.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$common = array(
			'class'       => true,
			'id'          => true,
			'style'       => true,
			'hidden'      => true,
			'role'        => true,
			'title'       => true,
			'aria-hidden' => true,
			'aria-label'  => true,
			'aria-live'   => true,
			'data-*'      => true,
		);
		$allowed = array(
			'div'    => $common,
			'p'      => $common,
			'span'   => $common,
			'strong' => $common,
			'em'     => $common,
			'br'     => array(),
			'a'      => $common + array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
		);

		/**
		 * Filter: the tags and attributes allowed in timer markup.
		 *
		 * @param array $allowed A wp_kses() allow-list.
		 */
		return (array) apply_filters( 'ubwc_timer_allowed_html', $allowed );
	}

	/**
	 * The call-to-action button.
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 * @param bool                $preview  Always emit (hidden when off) for the live editor preview.
	 * @return string
	 */
	private function render_cta( $campaign, $preview = false ) {
		$text = trim( (string) $campaign->get( 'cta_text' ) );
		$url  = trim( (string) $campaign->get( 'cta_url' ) );
		$show = $campaign->get( 'cta_enabled' ) && '' !== $text && '' !== $url;
		if ( ! $show && ! $preview ) {
			return '';
		}
		$new_tab = $campaign->get( 'cta_new_tab' );
		return sprintf(
			'<p class="ubwc-timer__cta-wrap"%4$s><a class="ubwc-timer__cta" href="%1$s"%2$s>%3$s</a></p>',
			esc_url( '' !== $url ? $url : '#' ),
			$new_tab ? ' target="_blank" rel="noopener"' : '',
			esc_html( '' !== $text ? $text : __( 'Shop now', 'easy-discounts-header-countdown' ) ),
			$show ? '' : ' hidden'
		);
	}

	/**
	 * Turn validated custom properties into an inline style string.
	 *
	 * @param array $vars
	 * @return string
	 */
	public static function build_style( $vars ) {
		$style = '';
		foreach ( $vars as $name => $value ) {
			$name  = (string) $name;
			$value = trim( (string) $value );
			if ( '' === $value || ! preg_match( '/^--ubwc-[a-z0-9-]+$/', $name ) ) {
				continue;
			}
			// Colours, lengths and plain numbers only.
			if ( ! preg_match( '/^(#[0-9a-fA-F]{3,8}|\d+(\.\d+)?(px|rem|em|%)?)$/', $value ) ) {
				continue;
			}
			$style .= $name . ':' . $value . ';';
		}
		return $style;
	}

	public function has_rendered() {
		return $this->rendered_any;
	}

	/**
	 * Unit labels: the campaign's own, then the site defaults, then built-ins.
	 *
	 * @param UBWC_Timer_Campaign $campaign
	 * @return array<string,string>
	 */
	private function get_labels( $campaign ) {
		$settings = get_option( 'ubwc_settings', array() );
		$defaults = isset( $settings['timer_default_labels'] ) && is_array( $settings['timer_default_labels'] )
			? array_filter( $settings['timer_default_labels'] )
			: array();
		$labels   = wp_parse_args(
			$defaults,
			array(
				'days'    => __( 'Days', 'easy-discounts-header-countdown' ),
				'hours'   => __( 'Hours', 'easy-discounts-header-countdown' ),
				'minutes' => __( 'Minutes', 'easy-discounts-header-countdown' ),
				'seconds' => __( 'Seconds', 'easy-discounts-header-countdown' ),
			)
		);
		foreach ( array_keys( $labels ) as $unit ) {
			$own = trim( (string) $campaign->get( 'label_' . $unit ) );
			if ( '' !== $own ) {
				$labels[ $unit ] = $own;
			}
		}
		return $labels;
	}
}
