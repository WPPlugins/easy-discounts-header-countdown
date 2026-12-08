<?php
/**
 * "About Pro": the one page where this plugin describes its Pro edition.
 *
 * Everything this plugin does is complete and unrestricted on its own. The Pro
 * edition is a separate plugin with additional features; nothing in these files
 * is locked, limited or waiting for a licence. To keep it that way the mention
 * of Pro is confined to this page, its menu entry and one link on the Plugins
 * screen: no notices, no banners on other screens, no boxes in the editors.
 *
 * The Pro edition ships this file as well and never loads it; see the guard in
 * UBWC_Admin::hooks().
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Admin_About_Pro {

	const PAGE = 'ubwc-about-pro';

	public function hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
	}

	public function register_menu() {
		add_submenu_page(
			'ubwc',
			__( 'About Pro', 'easy-discounts-header-countdown' ),
			__( 'About Pro', 'easy-discounts-header-countdown' ),
			'manage_woocommerce',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * One plain link in this plugin's row on the Plugins screen.
	 *
	 * @param string[] $links
	 * @param string   $file
	 * @return string[]
	 */
	public function row_meta( $links, $file ) {
		if ( UBWC_BASENAME === $file && current_user_can( 'manage_woocommerce' ) ) {
			$links[] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ),
				esc_html__( 'About Pro', 'easy-discounts-header-countdown' )
			);
		}
		return $links;
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$features = array(
			__( 'Recurring countdowns: hourly, daily, weekly or monthly.', 'easy-discounts-header-countdown' ),
			__( 'Evergreen countdowns that restart after a waiting period, and that follow logged-in customers across devices.', 'easy-discounts-header-countdown' ),
			__( 'Expiring a WooCommerce coupon when a countdown reaches zero.', 'easy-discounts-header-countdown' ),
			__( 'Header bar page targeting, colours and a "stay closed for N days" memory.', 'easy-discounts-header-countdown' ),
			__( 'Style presets, timer block design, inline display and custom CSS.', 'easy-discounts-header-countdown' ),
			__( 'Buy X Get Y offers, recurring discount days and hours, and free-shipping cart rules.', 'easy-discounts-header-countdown' ),
			__( 'First-order and loyalty discounts.', 'easy-discounts-header-countdown' ),
			__( 'Campaign analytics: views, add-to-carts, orders and revenue for each countdown.', 'easy-discounts-header-countdown' ),
		);
		?>
		<div class="wrap ubwc-about-pro">
			<h1><?php echo esc_html__( 'About the Pro edition', 'easy-discounts-header-countdown' ); ?></h1>
			<div class="ubwc-upsell">
				<div class="ubwc-upsell__mark" aria-hidden="true">
					<span class="dashicons dashicons-clock"></span>
				</div>
				<div class="ubwc-upsell__body">
					<h2><?php echo esc_html__( 'Discounts & Header Countdown Sales Pro', 'easy-discounts-header-countdown' ); ?></h2>
					<p class="ubwc-upsell__lede"><?php echo esc_html__( 'A separate plugin, sold on our website, that adds these features. Everything in the plugin you have now is complete and keeps working without it.', 'easy-discounts-header-countdown' ); ?></p>
					<ul>
						<?php foreach ( $features as $feature ) : ?>
							<li><?php echo esc_html( $feature ); ?></li>
						<?php endforeach; ?>
					</ul>
					<p class="ubwc-upsell__actions">
						<a class="button button-primary" href="<?php echo esc_url( UBWC_Helpers::upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer">
							<?php echo esc_html__( 'See the Pro edition', 'easy-discounts-header-countdown' ); ?>
						</a>
					</p>
				</div>
			</div>
		</div>
		<?php
	}
}
