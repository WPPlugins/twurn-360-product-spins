<?php
/**
 * WooCommerce > Twurn spins: connecting to Twurn, the balance, and where spins show.
 *
 * @package Twurn
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
class Twurn_Settings {

	const PAGE          = 'twurn';
	const OPT_PLACEMENT = 'twurn_placement';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'handle' ) );
		add_action( 'admin_notices', array( __CLASS__, 'connect_notice' ) );
	}

	/**
	 * Where spins show: gallery (first in the product images), below (under the images), or
	 * shortcode (only where [twurn_spin] is placed).
	 *
	 * @return string
	 */
	public static function placement() {
		$p = get_option( self::OPT_PLACEMENT, 'gallery' );
		return in_array( $p, array( 'gallery', 'below', 'shortcode' ), true ) ? $p : 'gallery';
	}

	/**
	 * Adds the page under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Twurn 360° spins', 'twurn-360-product-spins' ),
			__( 'Twurn spins', 'twurn-360-product-spins' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * The page's address.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	/**
	 * Where "Connect to Twurn" goes: twurn.com/connect, which sends the owner back here with a
	 * one-time code.
	 *
	 * @return string
	 */
	private static function connect_url() {
		$state = wp_generate_password( 32, false );
		set_transient( 'twurn_connect_' . get_current_user_id(), $state, 30 * MINUTE_IN_SECONDS );
		return add_query_arg(
			array(
				'return'   => rawurlencode( self::url() ),
				'state'    => $state,
				'platform' => 'woocommerce',
				'name'     => rawurlencode( wp_strip_all_tags( get_bloginfo( 'name' ) ) ),
			),
			TWURN_API_BASE . '/connect'
		);
	}

	/**
	 * Handles coming back from twurn.com/connect, and the forms on the page.
	 */
	public static function handle() {
		if ( isset( $_GET['twurn_dismiss_notice'] ) && current_user_can( 'manage_woocommerce' ) && check_admin_referer( 'twurn_dismiss_notice' ) ) {
			update_user_meta( get_current_user_id(), 'twurn_notice_dismissed', 1 );
			wp_safe_redirect( remove_query_arg( array( 'twurn_dismiss_notice', '_wpnonce' ) ) );
			exit;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the connect return is checked with its own one-time state instead.
		if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( isset( $_GET['twurn_error'] ) ) {
			wp_safe_redirect( self::url( array( 'twurn_msg' => 'cancelled' ) ) );
			exit;
		}
		if ( isset( $_GET['twurn_code'], $_GET['state'] ) ) {
			$state    = sanitize_text_field( wp_unslash( $_GET['state'] ) );
			$code     = sanitize_text_field( wp_unslash( $_GET['twurn_code'] ) );
			$expected = get_transient( 'twurn_connect_' . get_current_user_id() );
			delete_transient( 'twurn_connect_' . get_current_user_id() );
			if ( ! $expected || ! hash_equals( (string) $expected, $state ) ) {
				wp_safe_redirect( self::url( array( 'twurn_msg' => 'state' ) ) );
				exit;
			}
			$result = Twurn_Api::exchange_code( $code );
			if ( is_wp_error( $result ) || empty( $result['api_key'] ) || ! Twurn_Api::valid_key_format( $result['api_key'] ) ) {
				set_transient( 'twurn_error_' . get_current_user_id(), is_wp_error( $result ) ? $result->get_error_message() : __( 'Twurn sent an unexpected answer.', 'twurn-360-product-spins' ), MINUTE_IN_SECONDS );
				wp_safe_redirect( self::url( array( 'twurn_msg' => 'error' ) ) );
				exit;
			}
			Twurn_Api::save_key( $result['api_key'] );
			wp_safe_redirect( self::url( array( 'twurn_msg' => 'connected' ) ) );
			exit;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || ! isset( $_POST['twurn_action'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only.
			return;
		}
		check_admin_referer( 'twurn_settings' );
		$action = sanitize_key( wp_unslash( $_POST['twurn_action'] ) );
		if ( 'disconnect' === $action ) {
			Twurn_Api::request( 'DELETE', '/v1/key', array( 'timeout' => 15 ) ); // Delete the key at Twurn too; fine if it fails.
			Twurn_Api::forget_key();
			wp_safe_redirect( self::url( array( 'twurn_msg' => 'disconnected' ) ) );
			exit;
		}
		if ( 'key' === $action ) {
			$key = isset( $_POST['twurn_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['twurn_key'] ) ) ) : '';
			if ( ! Twurn_Api::valid_key_format( $key ) ) {
				wp_safe_redirect( self::url( array( 'twurn_msg' => 'badkey' ) ) );
				exit;
			}
			$account = Twurn_Api::request( 'GET', '/v1/account', array(), $key );
			if ( is_wp_error( $account ) ) {
				set_transient( 'twurn_error_' . get_current_user_id(), $account->get_error_message(), MINUTE_IN_SECONDS );
				wp_safe_redirect( self::url( array( 'twurn_msg' => 'error' ) ) );
				exit;
			}
			Twurn_Api::save_key( $key );
			wp_safe_redirect( self::url( array( 'twurn_msg' => 'connected' ) ) );
			exit;
		}
		if ( 'placement' === $action ) {
			$placement = isset( $_POST['twurn_placement'] ) ? sanitize_key( wp_unslash( $_POST['twurn_placement'] ) ) : 'gallery';
			update_option( self::OPT_PLACEMENT, in_array( $placement, array( 'gallery', 'below', 'shortcode' ), true ) ? $placement : 'gallery' );
			wp_safe_redirect( self::url( array( 'twurn_msg' => 'saved' ) ) );
			exit;
		}
	}

	/**
	 * Until the store is connected, a notice on WooCommerce screens pointing to the page.
	 */
	public static function connect_notice() {
		if ( Twurn_Api::connected() || ! current_user_can( 'manage_woocommerce' ) || get_user_meta( get_current_user_id(), 'twurn_notice_dismissed', true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( 'plugins' !== $screen->id && 'product' !== $screen->post_type ) || false !== strpos( (string) $screen->id, self::PAGE ) ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a> &nbsp;·&nbsp; <a href="%5$s">%6$s</a></p></div>',
			esc_html__( 'Twurn 360° spins:', 'twurn-360-product-spins' ),
			esc_html__( 'connect your store to start making spins.', 'twurn-360-product-spins' ),
			esc_url( self::url() ),
			esc_html__( 'Connect to Twurn', 'twurn-360-product-spins' ),
			esc_url( wp_nonce_url( add_query_arg( 'twurn_dismiss_notice', '1' ), 'twurn_dismiss_notice' ) ),
			esc_html__( 'Dismiss', 'twurn-360-product-spins' )
		);
	}

	/**
	 * The page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		wp_enqueue_style( 'twurn-admin', TWURN_URL . 'assets/admin.css', array(), TWURN_VERSION );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$msg      = isset( $_GET['twurn_msg'] ) ? sanitize_key( wp_unslash( $_GET['twurn_msg'] ) ) : '';
		$messages = array(
			'connected'    => array( 'success', __( 'Connected to Twurn. You can now make spins on any product’s edit page.', 'twurn-360-product-spins' ) ),
			'disconnected' => array( 'info', __( 'Disconnected from Twurn. Spins you published stay on your product pages.', 'twurn-360-product-spins' ) ),
			'cancelled'    => array( 'warning', __( 'Connecting was cancelled.', 'twurn-360-product-spins' ) ),
			'state'        => array( 'error', __( 'That connection link has expired. Press Connect to Twurn again.', 'twurn-360-product-spins' ) ),
			'badkey'       => array( 'error', __( 'That doesn’t look like a Twurn API key. Keys start with tw_live_.', 'twurn-360-product-spins' ) ),
			'saved'        => array( 'success', __( 'Settings saved.', 'twurn-360-product-spins' ) ),
		);
		if ( 'error' === $msg ) {
			$err      = get_transient( 'twurn_error_' . get_current_user_id() );
			$messages = array( 'error' => array( 'error', $err ? $err : __( 'Something went wrong. Please try again.', 'twurn-360-product-spins' ) ) );
		}
		$connected = Twurn_Api::connected();
		$account   = $connected ? Twurn_Api::account( true ) : null;
		$placement = self::placement();
		?>
		<div class="wrap twurn-wrap">
			<h1><?php esc_html_e( 'Twurn 360° spins', 'twurn-360-product-spins' ); ?></h1>
			<?php if ( isset( $messages[ $msg ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $messages[ $msg ][0] ); ?> is-dismissible"><p><?php echo esc_html( $messages[ $msg ][1] ); ?></p></div>
			<?php endif; ?>

			<div class="twurn-card">
				<?php if ( ! $connected ) : ?>
					<h2><?php esc_html_e( 'Connect your store', 'twurn-360-product-spins' ); ?></h2>
					<p><?php esc_html_e( 'Twurn turns a product’s front and back photos into a 360° spin shoppers can drag. Connect your store to your Twurn account to start. New accounts get free spins to try it.', 'twurn-360-product-spins' ); ?></p>
					<p><a class="button button-primary button-hero" href="<?php echo esc_url( self::connect_url() ); ?>"><?php esc_html_e( 'Connect to Twurn', 'twurn-360-product-spins' ); ?></a></p>
					<p class="description"><?php esc_html_e( 'You’ll sign in at twurn.com and come straight back here.', 'twurn-360-product-spins' ); ?></p>
					<details class="twurn-manual">
						<summary><?php esc_html_e( 'Have an API key? Enter it instead', 'twurn-360-product-spins' ); ?></summary>
						<form method="post">
							<?php wp_nonce_field( 'twurn_settings' ); ?>
							<input type="hidden" name="twurn_action" value="key">
							<p><input type="password" name="twurn_key" class="regular-text" placeholder="tw_live_…" autocomplete="off" aria-label="<?php esc_attr_e( 'API key', 'twurn-360-product-spins' ); ?>"> <button class="button"><?php esc_html_e( 'Save key', 'twurn-360-product-spins' ); ?></button></p>
							<p class="description"><?php esc_html_e( 'Make one in your Twurn dashboard, under API.', 'twurn-360-product-spins' ); ?></p>
						</form>
					</details>
				<?php else : ?>
					<h2><?php esc_html_e( 'Your Twurn account', 'twurn-360-product-spins' ); ?></h2>
					<?php if ( is_wp_error( $account ) ) : ?>
						<div class="notice notice-error inline"><p><?php echo esc_html( $account->get_error_message() ); ?></p></div>
					<?php else : ?>
						<p class="twurn-balance"><strong><?php echo esc_html( number_format_i18n( (int) $account['spins_left'] ) ); ?></strong> <?php echo esc_html( _n( 'spin left', 'spins left', (int) $account['spins_left'], 'twurn-360-product-spins' ) ); ?></p>
						<?php if ( ! empty( $account['name'] ) ) : ?>
							<p class="description"><?php echo esc_html( $account['name'] ); ?></p>
						<?php endif; ?>
					<?php endif; ?>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( TWURN_API_BASE . '/dashboard#buy' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Buy spins', 'twurn-360-product-spins' ); ?></a>
						<a class="button" href="<?php echo esc_url( TWURN_API_BASE . '/dashboard' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Twurn dashboard', 'twurn-360-product-spins' ); ?></a>
					</p>
					<p class="description"><?php esc_html_e( 'Each spin uses one spin from your balance. Spins never expire, and a spin that fails is never charged.', 'twurn-360-product-spins' ); ?></p>
					<h3><?php esc_html_e( 'How to make a spin', 'twurn-360-product-spins' ); ?></h3>
					<ol>
						<li><?php esc_html_e( 'Open a product and make sure it has a front photo and a back photo (as the product image or in the product gallery).', 'twurn-360-product-spins' ); ?></li>
						<li><?php esc_html_e( 'In the “360° spin” box, pick the front and back photos and press Make spin.', 'twurn-360-product-spins' ); ?></li>
						<li><?php esc_html_e( 'About a minute later, check the preview and press Publish.', 'twurn-360-product-spins' ); ?></li>
					</ol>
					<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>"><?php esc_html_e( 'Go to products', 'twurn-360-product-spins' ); ?></a></p>
					<form method="post" class="twurn-disconnect">
						<?php wp_nonce_field( 'twurn_settings' ); ?>
						<input type="hidden" name="twurn_action" value="disconnect">
						<button class="button-link button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'Disconnect from Twurn? Published spins stay on your product pages, but you won’t be able to make new ones until you connect again.', 'twurn-360-product-spins' ) ); ?>');"><?php esc_html_e( 'Disconnect', 'twurn-360-product-spins' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

			<div class="twurn-card">
				<h2><?php esc_html_e( 'Where spins show', 'twurn-360-product-spins' ); ?></h2>
				<form method="post">
					<?php wp_nonce_field( 'twurn_settings' ); ?>
					<input type="hidden" name="twurn_action" value="placement">
					<fieldset>
						<p><label><input type="radio" name="twurn_placement" value="gallery" <?php checked( $placement, 'gallery' ); ?>> <strong><?php esc_html_e( 'First in the product images', 'twurn-360-product-spins' ); ?></strong> <?php esc_html_e( '(recommended)', 'twurn-360-product-spins' ); ?></label></p>
						<p><label><input type="radio" name="twurn_placement" value="below" <?php checked( $placement, 'below' ); ?>> <strong><?php esc_html_e( 'Below the product images', 'twurn-360-product-spins' ); ?></strong></label></p>
						<p><label><input type="radio" name="twurn_placement" value="shortcode" <?php checked( $placement, 'shortcode' ); ?>> <strong><?php esc_html_e( 'Only where I add the shortcode', 'twurn-360-product-spins' ); ?></strong></label><br>
						<span class="description">
						<?php
						/* translators: %s: the shortcode */
						printf( esc_html__( 'Put %s in a product description, or in your theme’s product template.', 'twurn-360-product-spins' ), '<code>[twurn_spin]</code>' );
						?>
						</span></p>
					</fieldset>
					<p><button class="button button-primary"><?php esc_html_e( 'Save', 'twurn-360-product-spins' ); ?></button></p>
				</form>
			</div>
		</div>
		<?php
	}
}
