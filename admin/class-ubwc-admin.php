<?php
/**
 * Admin menu, asset enqueuing, dashboard, and metabox wiring.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Admin {

	/** @var UBWC_Admin_Discount_Metabox */
	private $discount_metabox;

	/** @var UBWC_Admin_Timer_Metabox */
	private $timer_metabox;

	/** @var UBWC_Admin_Settings */
	private $settings;

	/** @var UBWC_Admin_List_Tables */
	private $list_tables;

	/** @var UBWC_Admin_About_Pro|null Null when UBWC_PRO_VERSION is defined. */
	private $about_pro;

	public function hooks() {
		$this->discount_metabox = new UBWC_Admin_Discount_Metabox();
		$this->timer_metabox    = new UBWC_Admin_Timer_Metabox();
		$this->settings         = new UBWC_Admin_Settings();
		$this->list_tables      = new UBWC_Admin_List_Tables();

		$this->discount_metabox->hooks();
		$this->timer_metabox->hooks();
		$this->settings->hooks();
		$this->list_tables->hooks();

		// The About Pro screen is pointless inside the plugin it describes.
		if ( ! defined( 'UBWC_PRO_VERSION' ) ) {
			$this->about_pro = new UBWC_Admin_About_Pro();
			$this->about_pro->hooks();
		}

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
		add_filter( 'plugin_action_links_' . UBWC_BASENAME, array( $this, 'action_links' ) );
		add_action( 'admin_init', array( $this, 'privacy_policy_content' ) );
	}

	/**
	 * Suggested text for the site's privacy policy (Settings → Privacy).
	 *
	 * The plugin sends nothing anywhere, but an evergreen countdown has to
	 * remember when each visitor first saw it, and site owners need to be able
	 * to say so.
	 */
	public function privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$paragraphs = array(
			__( 'When a visitor sees an evergreen countdown, a cookie named ubwc_eg_ followed by the campaign number is stored in their browser for one year. It contains only the time at which their countdown started.', 'easy-discounts-header-countdown' ),
			__( 'If a campaign uses IP address detection, the same start time is also kept on this site for up to 30 days against a salted hash of the visitor\'s IP address. The address itself is never stored.', 'easy-discounts-header-countdown' ),
			__( 'When a visitor closes an announcement bar, that choice is kept in their browser\'s session storage until the browser is closed.', 'easy-discounts-header-countdown' ),
			__( 'None of this is sent to any third party.', 'easy-discounts-header-countdown' ),
		);
		$content = '';
		foreach ( $paragraphs as $paragraph ) {
			$content .= '<p>' . esc_html( $paragraph ) . '</p>';
		}
		wp_add_privacy_policy_content( UBWC_NAME, wp_kses_post( $content ) );
	}

	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%1$s">%2$s</a>', esc_url( admin_url( 'admin.php?page=ubwc' ) ), esc_html__( 'Dashboard', 'easy-discounts-header-countdown' ) )
		);
		return $links;
	}

	public function register_menu() {
		add_menu_page(
			__( 'Discounts & Countdown', 'easy-discounts-header-countdown' ),
			__( 'Discounts & Countdown', 'easy-discounts-header-countdown' ),
			'manage_woocommerce',
			'ubwc',
			array( $this, 'render_dashboard' ),
			'dashicons-clock',
			56
		);

		add_submenu_page( 'ubwc', __( 'Dashboard', 'easy-discounts-header-countdown' ), __( 'Dashboard', 'easy-discounts-header-countdown' ), 'manage_woocommerce', 'ubwc', array( $this, 'render_dashboard' ) );
		add_submenu_page( 'ubwc', __( 'Countdown Campaigns', 'easy-discounts-header-countdown' ), __( 'Countdown Campaigns', 'easy-discounts-header-countdown' ), 'manage_woocommerce', 'edit.php?post_type=' . UBWC_CPT_TIMER );
		add_submenu_page( 'ubwc', __( 'Add Campaign', 'easy-discounts-header-countdown' ), __( 'Add Campaign', 'easy-discounts-header-countdown' ), 'manage_woocommerce', 'post-new.php?post_type=' . UBWC_CPT_TIMER );
		add_submenu_page( 'ubwc', __( 'Discount Rules', 'easy-discounts-header-countdown' ), __( 'Discount Rules', 'easy-discounts-header-countdown' ), 'manage_woocommerce', 'edit.php?post_type=' . UBWC_CPT_DISCOUNT );
		add_submenu_page( 'ubwc', __( 'Add Discount Rule', 'easy-discounts-header-countdown' ), __( 'Add Discount Rule', 'easy-discounts-header-countdown' ), 'manage_woocommerce', 'post-new.php?post_type=' . UBWC_CPT_DISCOUNT );
		add_submenu_page( 'ubwc', __( 'Settings', 'easy-discounts-header-countdown' ), __( 'Settings', 'easy-discounts-header-countdown' ), 'manage_woocommerce', 'ubwc-settings', array( $this->settings, 'render_page' ) );
	}

	/**
	 * @param string $hook
	 */
	public function enqueue_assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$page             = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_cpt           = in_array( $screen->post_type, array( UBWC_CPT_DISCOUNT, UBWC_CPT_TIMER ), true );
		$is_plugin_screen = $is_cpt || in_array( $page, array( 'ubwc', 'ubwc-settings', 'ubwc-about-pro' ), true );
		if ( ! $is_plugin_screen ) {
			return;
		}

		$is_editor = $is_cpt && 'post' === $screen->base;

		$style_deps  = array();
		$script_deps = array( 'jquery' );
		if ( $is_editor ) {
			$style_deps[]  = 'wp-color-picker';
			$script_deps[] = 'wp-color-picker';
			if ( wp_style_is( 'woocommerce_admin_styles', 'registered' ) ) {
				$style_deps[] = 'woocommerce_admin_styles';
			}
			if ( wp_script_is( 'wc-enhanced-select', 'registered' ) ) {
				$script_deps[] = 'wc-enhanced-select';
			}
		}

		wp_enqueue_style( 'ubwc-admin', UBWC_URL . 'admin/assets/css/ubwc-admin.css', $style_deps, UBWC_Helpers::asset_version( 'admin/assets/css/ubwc-admin.css' ) );
		/*
		 * Footer + defer (WordPress 6.3). On 6.2 the array is simply a true value
		 * for $in_footer, so the script still loads in the footer there.
		 */
		wp_enqueue_script(
			'ubwc-admin',
			UBWC_URL . 'admin/assets/js/ubwc-admin.js',
			$script_deps,
			UBWC_Helpers::asset_version( 'admin/assets/js/ubwc-admin.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		$script_data = array(
			'copied' => __( 'Copied!', 'easy-discounts-header-countdown' ),
			'copy'   => __( 'Copy', 'easy-discounts-header-countdown' ),
		);

		/**
		 * Filter: data handed to the admin script as `UBWC_ADMIN`.
		 *
		 * An add-on that adds appearance fields puts a `preview` entry here to
		 * say how they show in the live preview; see ubwc-admin.js.
		 *
		 * @param array $script_data
		 */
		wp_localize_script( 'ubwc-admin', 'UBWC_ADMIN', (array) apply_filters( 'ubwc_admin_script_data', $script_data ) );

		// The Appearance tab previews the real frontend timer, ticking.
		if ( $is_editor && UBWC_CPT_TIMER === $screen->post_type ) {
			wp_enqueue_style( 'ubwc-public', UBWC_URL . 'public/assets/css/ubwc-public.css', array(), UBWC_Helpers::asset_version( 'public/assets/css/ubwc-public.css' ) );
			UBWC_Public::enqueue_script();
			/**
			 * Action: enqueue extra assets for the campaign editor preview.
			 */
			do_action( 'ubwc_enqueue_preview_assets' );
		}
	}

	/**
	 * Numbers for the dashboard.
	 *
	 * @return array{campaigns:int,running:int,rules:int,linked:int}
	 */
	private function stats() {
		$stats = array(
			'campaigns' => 0,
			'running'   => 0,
			'rules'     => 0,
			'linked'    => 0,
		);
		foreach ( UBWC_Timer_Campaign::query_active() as $campaign ) {
			++$stats['campaigns'];
			if ( 'running' === UBWC_Admin_List_Tables::timer_state( $campaign )['key'] ) {
				++$stats['running'];
			}
		}
		foreach ( UBWC_Discount_Rule::query_active() as $rule ) {
			++$stats['rules'];
			if ( $rule->get( 'linked_timer_id' ) ) {
				++$stats['linked'];
			}
		}
		return $stats;
	}

	public function render_dashboard() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$stats = $this->stats();
		?>
		<div class="wrap ubwc-dashboard">
			<hr class="wp-header-end" />
			<div class="ubwc-hero">
				<div class="ubwc-hero__text">
					<p class="ubwc-hero__eyebrow"><?php echo esc_html__( 'Dynamic pricing × countdown timers', 'easy-discounts-header-countdown' ); ?></p>
					<h1><?php echo esc_html( UBWC_NAME ); ?></h1>
					<p><?php echo esc_html__( 'Offers that end when you say they do. Build the price, build the countdown, and link them — the discount stops the second the timer hits zero.', 'easy-discounts-header-countdown' ); ?></p>
				</div>
				<dl class="ubwc-hero__stats">
					<div class="ubwc-stat">
						<dt><?php echo esc_html__( 'Running now', 'easy-discounts-header-countdown' ); ?></dt>
						<dd><?php echo esc_html( number_format_i18n( $stats['running'] ) ); ?></dd>
					</div>
					<div class="ubwc-stat">
						<dt><?php echo esc_html__( 'Active rules', 'easy-discounts-header-countdown' ); ?></dt>
						<dd><?php echo esc_html( number_format_i18n( $stats['rules'] ) ); ?></dd>
					</div>
					<div class="ubwc-stat">
						<dt><?php echo esc_html__( 'Linked offers', 'easy-discounts-header-countdown' ); ?></dt>
						<dd><?php echo esc_html( number_format_i18n( $stats['linked'] ) ); ?></dd>
					</div>
				</dl>
			</div>

			<ol class="ubwc-cards">
				<li class="ubwc-card">
					<h2><?php echo esc_html__( 'Set the clock', 'easy-discounts-header-countdown' ); ?></h2>
					<p><?php echo esc_html__( 'Countdowns to a date, or one per visitor — on product pages, in a header bar, or anywhere with a block, widget or shortcode. Hide the button, redirect or change stock when time runs out.', 'easy-discounts-header-countdown' ); ?></p>
					<p class="ubwc-card__actions">
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . UBWC_CPT_TIMER ) ); ?>"><?php echo esc_html__( 'Add a campaign', 'easy-discounts-header-countdown' ); ?></a>
						<a class="button button-link" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . UBWC_CPT_TIMER ) ); ?>"><?php echo esc_html__( 'All campaigns', 'easy-discounts-header-countdown' ); ?></a>
					</p>
				</li>
				<li class="ubwc-card">
					<h2><?php echo esc_html__( 'Set the price', 'easy-discounts-header-countdown' ); ?></h2>
					<p><?php echo esc_html__( 'Product and cart rules: percentage, fixed or fixed-price discounts, bulk quantity tiers, role and product targeting, and clear rules for how offers combine.', 'easy-discounts-header-countdown' ); ?></p>
					<p class="ubwc-card__actions">
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . UBWC_CPT_DISCOUNT ) ); ?>"><?php echo esc_html__( 'Add a rule', 'easy-discounts-header-countdown' ); ?></a>
						<a class="button button-link" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . UBWC_CPT_DISCOUNT ) ); ?>"><?php echo esc_html__( 'All rules', 'easy-discounts-header-countdown' ); ?></a>
					</p>
				</li>
				<li class="ubwc-card ubwc-card--accent">
					<h2><?php echo esc_html__( 'Tie them together', 'easy-discounts-header-countdown' ); ?></h2>
					<p><?php echo esc_html__( 'Pick a countdown on a rule’s “Schedule & Countdown” tab. Shoppers see “20% off while the timer runs”, and the price really does go back when it ends — even per visitor with evergreen timers.', 'easy-discounts-header-countdown' ); ?></p>
					<p class="ubwc-card__actions">
						<a class="button button-link" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . UBWC_CPT_DISCOUNT ) ); ?>"><?php echo esc_html__( 'Link an existing rule', 'easy-discounts-header-countdown' ); ?></a>
					</p>
				</li>
			</ol>

			<?php
			/**
			 * Action: render extra dashboard sections below the setup cards.
			 *
			 * Add-ons print their own sections here.
			 */
			do_action( 'ubwc_dashboard_after_cards' );
			?>

			<div class="ubwc-dashboard__foot">
				<div>
					<h3><?php echo esc_html__( 'Place a countdown by hand', 'easy-discounts-header-countdown' ); ?></h3>
					<p><code>[ubwc_timer id="123"]</code> <?php echo esc_html__( 'one campaign', 'easy-discounts-header-countdown' ); ?> · <code>[ubwc_timer]</code> <?php echo esc_html__( 'campaigns for the product being viewed', 'easy-discounts-header-countdown' ); ?> · <code>[ubwc_bulk_table]</code> <?php echo esc_html__( 'volume price table', 'easy-discounts-header-countdown' ); ?></p>
				</div>
				<div>
					<h3><?php echo esc_html__( 'Page builders', 'easy-discounts-header-countdown' ); ?></h3>
					<p><?php echo esc_html__( 'Search for “Countdown Timer” in the block editor, the Site Editor or Elementor.', 'easy-discounts-header-countdown' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}
}
