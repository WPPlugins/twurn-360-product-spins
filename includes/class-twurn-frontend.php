<?php
/**
 * Shows published spins on product pages: first in the product images, below them, or
 * where the [twurn_spin] shortcode is placed.
 *
 * @package Twurn
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product page display.
 */
class Twurn_Frontend {

	/**
	 * Products whose spin is already in the gallery on this page.
	 *
	 * @var int[]
	 */
	private static $in_gallery = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'twurn_spin', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'woocommerce_single_product_image_thumbnail_html', array( __CLASS__, 'gallery_slide' ), 5, 2 );
		add_action( 'woocommerce_before_single_product_summary', array( __CLASS__, 'below_images' ), 25 );
	}

	/**
	 * The spin element for a product, or ''.
	 *
	 * @param int $product_id Product.
	 * @return string
	 */
	public static function spin_html( $product_id ) {
		$spin = Twurn_Spins::live( $product_id );
		if ( ! $spin ) {
			return '';
		}
		self::enqueue();
		$ratio = $spin['width'] && $spin['height'] ? round( $spin['width'] / $spin['height'], 4 ) : 0.75;
		/* translators: %s: product name */
		$alt = sprintf( __( '%s, 360° view', 'twurn-360-product-spins' ), wp_strip_all_tags( get_the_title( $product_id ) ) );
		return sprintf(
			'<twurn-spin spin="%1$s" alt="%2$s" ratio="%3$s" api="%4$s"></twurn-spin>',
			esc_attr( $spin['id'] ),
			esc_attr( $alt ),
			esc_attr( $ratio ),
			esc_url( TWURN_API_BASE )
		);
	}

	/**
	 * The markup spin_html() makes, for wp_kses().
	 *
	 * @return array
	 */
	private static function allowed_html() {
		return array(
			'twurn-spin' => array(
				'spin'  => true,
				'alt'   => true,
				'ratio' => true,
				'api'   => true,
			),
		);
	}

	/**
	 * Loads the viewer and our small script.
	 */
	private static function enqueue() {
		wp_enqueue_style( 'twurn-frontend', TWURN_URL . 'assets/frontend.css', array(), TWURN_VERSION );
		wp_enqueue_script( 'twurn-spin', TWURN_URL . 'assets/twurn-spin.js', array(), TWURN_VERSION, true );
		wp_enqueue_script( 'twurn-frontend', TWURN_URL . 'assets/frontend.js', array(), TWURN_VERSION, true );
	}

	/**
	 * On a product page with a live spin, load the scripts early.
	 */
	public static function assets() {
		if ( function_exists( 'is_product' ) && is_product() && Twurn_Spins::live( get_queried_object_id() ) ) {
			self::enqueue();
		}
	}

	/**
	 * [twurn_spin] or [twurn_spin product="123"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts       = shortcode_atts( array( 'product' => 0 ), $atts, 'twurn_spin' );
		$product_id = absint( $atts['product'] ) ? absint( $atts['product'] ) : get_the_ID();
		$html       = $product_id ? self::spin_html( $product_id ) : '';
		return $html ? '<div class="twurn-shortcode">' . $html . '</div>' : '';
	}

	/**
	 * "First in the product images": adds the spin as the first slide, before the main image.
	 *
	 * @param string $html          The image's HTML.
	 * @param int    $attachment_id The image (unused: the first image rendered is the main one).
	 * @return string
	 */
	public static function gallery_slide( $html, $attachment_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		global $product;
		if ( 'gallery' !== Twurn_Settings::placement() || ! is_object( $product ) || ! is_callable( array( $product, 'get_id' ) ) ) {
			return $html;
		}
		$product_id = $product->get_id();
		if ( in_array( $product_id, self::$in_gallery, true ) ) {
			return $html;
		}
		// The first image WooCommerce renders is the main one (or the placeholder).
		self::$in_gallery[] = $product_id;
		$spin               = Twurn_Spins::live( $product_id );
		$el                 = self::spin_html( $product_id );
		if ( ! $spin || ! $el ) {
			return $html;
		}
		// The hidden image keeps WooCommerce's lightbox in step with the slides; the spin is what shows.
		$slide = sprintf(
			'<div class="woocommerce-product-gallery__image twurn-slide" data-thumb="%1$s" data-thumb-alt="%2$s">%3$s<img class="twurn-slide-img" src="%1$s" data-large_image="%1$s" data-large_image_width="%4$d" data-large_image_height="%5$d" alt="%2$s" hidden style="display:none !important"></div>',
			esc_url( $spin['poster'] ),
			esc_attr__( '360° view', 'twurn-360-product-spins' ),
			$el,
			(int) $spin['width'],
			(int) $spin['height']
		);
		// On variable products WooCommerce swaps the first slide's image when a variation is picked,
		// so the spin goes second there.
		return $product->is_type( 'variable' ) ? $html . $slide : $slide . $html;
	}

	/**
	 * "Below the product images": the script moves this under the gallery.
	 */
	public static function below_images() {
		global $product;
		if ( 'below' !== Twurn_Settings::placement() || ! is_object( $product ) || ! is_callable( array( $product, 'get_id' ) ) ) {
			return;
		}
		$el = self::spin_html( $product->get_id() );
		if ( $el ) {
			echo '<div class="twurn-below">' . wp_kses( $el, self::allowed_html() ) . '</div>';
		}
	}
}
