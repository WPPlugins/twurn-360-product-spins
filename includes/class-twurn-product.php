<?php
/**
 * The "360° spin" box on the product edit screen, and its AJAX actions.
 *
 * @package Twurn
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product edit screen.
 */
class Twurn_Product {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'add_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'make', 'status', 'publish', 'delete', 'dismiss' ) as $action ) {
			add_action( 'wp_ajax_twurn_' . $action, array( __CLASS__, 'ajax_' . $action ) );
		}
		add_action( 'before_delete_post', array( __CLASS__, 'product_deleted' ) );
	}

	/**
	 * Adds the box.
	 */
	public static function add_box() {
		add_meta_box( 'twurn-spin', __( '360° spin', 'twurn-360-product-spins' ), array( __CLASS__, 'render' ), 'product', 'normal', 'high' );
	}

	/**
	 * Scripts and styles for the product edit screen.
	 *
	 * @param string $hook Admin page.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'twurn-admin', TWURN_URL . 'assets/admin.css', array(), TWURN_VERSION );
		wp_enqueue_script( 'twurn-spin', TWURN_URL . 'assets/twurn-spin.js', array(), TWURN_VERSION, true );
		wp_enqueue_script( 'twurn-admin', TWURN_URL . 'assets/admin.js', array(), TWURN_VERSION, true );
		wp_localize_script(
			'twurn-admin',
			'twurnAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'twurn_product' ),
				'api'     => TWURN_API_BASE,
				'where'   => array(
					'gallery'   => __( 'Shoppers see it first in the product images.', 'twurn-360-product-spins' ),
					'below'     => __( 'Shoppers see it below the product images.', 'twurn-360-product-spins' ),
					'shortcode' => __( 'It shows where you’ve added the [twurn_spin] shortcode.', 'twurn-360-product-spins' ),
				)[ Twurn_Settings::placement() ],
				'i18n'    => array(
					'making'        => __( 'Making your spin… about a minute. You can keep editing or leave this page; it carries on.', 'twurn-360-product-spins' ),
					'uploading'     => __( 'Uploading photos…', 'twurn-360-product-spins' ),
					'pickBoth'      => __( 'Pick a front photo and a back photo.', 'twurn-360-product-spins' ),
					'confirmDelete' => __( 'Delete this spin? It comes off your product page and can’t be brought back. The spin it used isn’t given back.', 'twurn-360-product-spins' ),
					'confirmRemake' => __( 'Make a new spin for this product? It uses one spin. The current one stays on your product page until the new one is ready.', 'twurn-360-product-spins' ),
					'error'         => __( 'Something went wrong. Please try again.', 'twurn-360-product-spins' ),
				),
			)
		);
	}

	/**
	 * Data the box's script needs for one product.
	 *
	 * @param int $product_id Product.
	 * @return array
	 */
	private static function state( $product_id ) {
		$spin = Twurn_Spins::get( $product_id );
		$prev = Twurn_Spins::previous( $product_id );
		return array(
			'spin'     => $spin,
			'previous' => $prev ? array( 'published' => ! empty( $prev['published'] ) ) : null,
			'live'     => (bool) Twurn_Spins::live( $product_id ),
		);
	}

	/**
	 * The box.
	 *
	 * @param WP_Post $post Product.
	 */
	public static function render( $post ) {
		if ( ! Twurn_Api::connected() ) {
			printf(
				'<p>%1$s</p><p><a class="button button-primary" href="%2$s">%3$s</a></p>',
				esc_html__( 'Turn this product’s front and back photos into a 360° spin shoppers can drag. Connect your store to Twurn first.', 'twurn-360-product-spins' ),
				esc_url( Twurn_Settings::url() ),
				esc_html__( 'Connect to Twurn', 'twurn-360-product-spins' )
			);
			return;
		}
		$refreshed = Twurn_Spins::refresh( $post->ID );
		$images    = array();
		foreach ( Twurn_Spins::product_image_ids( $post->ID ) as $id ) {
			$url = wp_get_attachment_image_url( $id, 'medium' );
			if ( $url ) {
				$images[] = array(
					'id'  => $id,
					'url' => $url,
				);
			}
		}
		$data = array_merge(
			self::state( $post->ID ),
			array(
				'productId' => $post->ID,
				'images'    => $images,
				'editUrl'   => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
				'saved'     => 'auto-draft' !== $post->post_status,
				'viewUrl'   => get_permalink( $post->ID ),
				'error'     => is_wp_error( $refreshed ) ? $refreshed->get_error_message() : '',
			)
		);
		?>
		<div id="twurn-box" class="twurn-box" data-state="<?php echo esc_attr( wp_json_encode( $data ) ); ?>">
			<p class="twurn-loading"><?php esc_html_e( 'Loading…', 'twurn-360-product-spins' ); ?></p>
		</div>
		<template id="twurn-tpl-make">
			<p class="twurn-intro"><?php esc_html_e( 'Pick one photo of the product from the front and one from directly behind. Photos taken from the same distance and height, on a plain background, make the cleanest spin.', 'twurn-360-product-spins' ); ?></p>
			<div class="twurn-pick">
				<div><strong><?php esc_html_e( 'Front', 'twurn-360-product-spins' ); ?></strong><div class="twurn-thumbs" data-side="front"></div></div>
				<div><strong><?php esc_html_e( 'Back', 'twurn-360-product-spins' ); ?></strong><div class="twurn-thumbs" data-side="back"></div></div>
			</div>
			<p class="twurn-actions"><button type="button" class="button button-primary twurn-make" disabled><?php esc_html_e( 'Make spin', 'twurn-360-product-spins' ); ?></button> <span class="description"><?php esc_html_e( 'Uses 1 spin and takes about a minute. Failed spins are never charged.', 'twurn-360-product-spins' ); ?></span></p>
		</template>
		<template id="twurn-tpl-noimages">
			<p><?php esc_html_e( 'Add a front photo and a back photo to this product (as the product image and in the product gallery), then save the product. They’ll appear here to pick from.', 'twurn-360-product-spins' ); ?></p>
		</template>
		<?php
	}

	/**
	 * Checks the AJAX request and returns the product id.
	 *
	 * @return int
	 */
	private static function check() {
		check_ajax_referer( 'twurn_product', 'nonce' );
		$product_id = isset( $_POST['product'] ) ? absint( $_POST['product'] ) : 0;
		if ( ! $product_id || 'product' !== get_post_type( $product_id ) || ! current_user_can( 'edit_post', $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You can’t edit this product.', 'twurn-360-product-spins' ) ), 403 );
		}
		if ( ! Twurn_Api::connected() ) {
			wp_send_json_error( array( 'message' => __( 'Connect your store to Twurn first.', 'twurn-360-product-spins' ) ), 400 );
		}
		return $product_id;
	}

	/**
	 * Sends the product's state, or an error.
	 *
	 * @param int                 $product_id Product.
	 * @param true|array|WP_Error $result     What the action returned.
	 */
	private static function respond( $product_id, $result ) {
		if ( is_wp_error( $result ) ) {
			$data  = $result->get_error_data();
			$extra = 'twurn_no_spins_left' === $result->get_error_code() ? array( 'buyUrl' => TWURN_API_BASE . '/dashboard#buy' ) : array();
			wp_send_json_error( array_merge( array( 'message' => $result->get_error_message() ), $extra, self::state( $product_id ) ), isset( $data['status'] ) && $data['status'] >= 400 && $data['status'] < 500 ? 400 : 502 );
		}
		wp_send_json_success( self::state( $product_id ) );
	}

	/** Starts a spin. */
	public static function ajax_make() {
		$product_id = self::check();
		$front      = isset( $_POST['front'] ) ? absint( $_POST['front'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in check().
		$back       = isset( $_POST['back'] ) ? absint( $_POST['back'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::respond( $product_id, Twurn_Spins::start( $product_id, $front, $back ) );
	}

	/** Checks a spin that's being made. */
	public static function ajax_status() {
		$product_id = self::check();
		self::respond( $product_id, Twurn_Spins::refresh( $product_id ) );
	}

	/** Publishes or unpublishes. */
	public static function ajax_publish() {
		$product_id = self::check();
		$publish    = ! empty( $_POST['publish'] ) && '1' === $_POST['publish']; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- compared only.
		self::respond( $product_id, Twurn_Spins::set_published( $product_id, $publish ) );
	}

	/** Deletes the spin. */
	public static function ajax_delete() {
		$product_id = self::check();
		self::respond( $product_id, Twurn_Spins::delete( $product_id ) );
	}

	/** Clears a failed spin. */
	public static function ajax_dismiss() {
		$product_id = self::check();
		self::respond( $product_id, Twurn_Spins::dismiss_failed( $product_id ) );
	}

	/**
	 * When a product is deleted for good, delete its spin at Twurn too.
	 *
	 * @param int $post_id Post.
	 */
	public static function product_deleted( $post_id ) {
		if ( 'product' !== get_post_type( $post_id ) || ! Twurn_Api::connected() ) {
			return;
		}
		foreach ( array( Twurn_Spins::get( $post_id ), Twurn_Spins::previous( $post_id ) ) as $spin ) {
			if ( $spin && 'working' !== $spin['status'] ) {
				Twurn_Spins::delete_remote( $spin['id'] );
			}
		}
	}
}
