<?php
/**
 * Each product's spin, kept in product meta.
 *
 * _twurn_spin       the current spin: id, status (working|done|failed), published, width,
 *                   height, poster, error.
 * _twurn_spin_prev  while a new spin is being made for a product that already has one, the
 *                   old one. It stays on the product page until the new one is ready, then it's
 *                   deleted (or restored if the new one fails).
 *
 * @package Twurn
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product spins.
 */
class Twurn_Spins {

	const META      = '_twurn_spin';
	const META_PREV = '_twurn_spin_prev';
	const MAX_BYTES = 19000000;

	/**
	 * The product's current spin, or null.
	 *
	 * @param int $product_id Product.
	 * @return array|null
	 */
	public static function get( $product_id ) {
		$spin = get_post_meta( $product_id, self::META, true );
		return is_array( $spin ) && ! empty( $spin['id'] ) ? $spin : null;
	}

	/**
	 * The previous spin while a new one is being made, or null.
	 *
	 * @param int $product_id Product.
	 * @return array|null
	 */
	public static function previous( $product_id ) {
		$spin = get_post_meta( $product_id, self::META_PREV, true );
		return is_array( $spin ) && ! empty( $spin['id'] ) ? $spin : null;
	}

	/**
	 * The spin to show on the product page, or null: the current one if it's ready and
	 * published, otherwise the previous one while a new one is being made.
	 *
	 * @param int $product_id Product.
	 * @return array|null
	 */
	public static function live( $product_id ) {
		foreach ( array( self::get( $product_id ), self::previous( $product_id ) ) as $spin ) {
			if ( $spin && 'done' === $spin['status'] && ! empty( $spin['published'] ) ) {
				return $spin;
			}
		}
		return null;
	}

	/**
	 * The image ids a spin can be made from: the product image, then the gallery.
	 *
	 * @param int $product_id Product.
	 * @return int[]
	 */
	public static function product_image_ids( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array();
		}
		$ids = array_merge( array( (int) $product->get_image_id() ), array_map( 'intval', $product->get_gallery_image_ids() ) );
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * A file of the image to upload: the full image, or the "large" size if the full one is too big.
	 *
	 * @param int $attachment_id Image.
	 * @return string|WP_Error
	 */
	private static function image_file( $attachment_id ) {
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! file_exists( $file ) ) {
			return new WP_Error( 'twurn_file', __( 'One of the photos is missing from your media library.', 'twurn-360-product-spins' ) );
		}
		if ( filesize( $file ) > self::MAX_BYTES ) {
			$meta = wp_get_attachment_metadata( $attachment_id );
			if ( ! empty( $meta['sizes']['large']['file'] ) ) {
				$large = path_join( dirname( $file ), $meta['sizes']['large']['file'] );
				if ( file_exists( $large ) ) {
					return $large;
				}
			}
			return new WP_Error( 'twurn_file', __( 'One of the photos is larger than 20 MB. Use a smaller photo.', 'twurn-360-product-spins' ) );
		}
		return $file;
	}

	/**
	 * Starts a spin for a product from two of its images.
	 *
	 * @param int $product_id Product.
	 * @param int $front_id   Front image.
	 * @param int $back_id    Back image.
	 * @return array|WP_Error The new spin.
	 */
	public static function start( $product_id, $front_id, $back_id ) {
		$allowed = self::product_image_ids( $product_id );
		if ( ! in_array( $front_id, $allowed, true ) || ! in_array( $back_id, $allowed, true ) ) {
			return new WP_Error( 'twurn_images', __( 'Choose a front and a back photo from this product’s images. If you just added them, save the product first.', 'twurn-360-product-spins' ) );
		}
		if ( $front_id === $back_id ) {
			return new WP_Error( 'twurn_images', __( 'The front and back photos must be different photos.', 'twurn-360-product-spins' ) );
		}
		$current = self::get( $product_id );
		if ( $current && 'working' === $current['status'] ) {
			return new WP_Error( 'twurn_busy', __( 'A spin is already being made for this product.', 'twurn-360-product-spins' ) );
		}
		$front = self::image_file( $front_id );
		$back  = self::image_file( $back_id );
		if ( is_wp_error( $front ) ) {
			return $front;
		}
		if ( is_wp_error( $back ) ) {
			return $back;
		}
		$result = Twurn_Api::create_spin(
			$front,
			$back,
			array(
				'name'      => wp_strip_all_tags( get_the_title( $product_id ) ),
				'reference' => 'wc-' . $product_id,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		// Keep the old spin showing until the new one is ready.
		if ( $current && 'done' === $current['status'] ) {
			$old_prev = self::previous( $product_id );
			if ( $old_prev ) {
				self::delete_remote( $old_prev['id'] );
			}
			update_post_meta( $product_id, self::META_PREV, $current );
		} elseif ( $current ) {
			self::delete_remote( $current['id'] );
		}
		$spin = self::from_api( $result, array( 'published' => false ) );
		update_post_meta( $product_id, self::META, $spin );
		delete_transient( 'twurn_account' );
		return $spin;
	}

	/**
	 * Checks a spin that's being made, and records the result.
	 *
	 * @param int $product_id Product.
	 * @return array|null|WP_Error The spin as it now stands.
	 */
	public static function refresh( $product_id ) {
		$spin = self::get( $product_id );
		if ( ! $spin || 'working' !== $spin['status'] ) {
			return $spin;
		}
		$result = Twurn_Api::request( 'GET', '/v1/spins/' . rawurlencode( $spin['id'] ) );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			if ( isset( $data['status'] ) && 404 === $data['status'] ) {
				// Deleted at Twurn (e.g. from the dashboard): forget it.
				delete_post_meta( $product_id, self::META );
				return self::restore_previous( $product_id );
			}
			return $result;
		}
		$prev = self::previous( $product_id );
		$spin = self::from_api( $result, $spin );
		if ( 'done' === $spin['status'] ) {
			if ( $prev ) {
				// The new spin takes the old one's place, published if the old one was.
				$spin['published'] = ! empty( $prev['published'] );
				self::delete_remote( $prev['id'] );
				delete_post_meta( $product_id, self::META_PREV );
			}
			update_post_meta( $product_id, self::META, $spin );
			delete_transient( 'twurn_account' );
		} elseif ( 'failed' === $spin['status'] ) {
			update_post_meta( $product_id, self::META, $spin );
			delete_transient( 'twurn_account' );
		}
		return $spin;
	}

	/**
	 * After a failed or vanished new spin, brings the old one back.
	 *
	 * @param int $product_id Product.
	 * @return array|null
	 */
	private static function restore_previous( $product_id ) {
		$prev = self::previous( $product_id );
		if ( ! $prev ) {
			return null;
		}
		update_post_meta( $product_id, self::META, $prev );
		delete_post_meta( $product_id, self::META_PREV );
		return $prev;
	}

	/**
	 * Clears a failed spin (bringing back the old one, if any).
	 *
	 * @param int $product_id Product.
	 * @return array|null
	 */
	public static function dismiss_failed( $product_id ) {
		$spin = self::get( $product_id );
		if ( $spin && 'failed' === $spin['status'] ) {
			delete_post_meta( $product_id, self::META );
			return self::restore_previous( $product_id );
		}
		return $spin;
	}

	/**
	 * Shows or hides the spin on the product page.
	 *
	 * @param int  $product_id Product.
	 * @param bool $published  Show it.
	 * @return array|WP_Error
	 */
	public static function set_published( $product_id, $published ) {
		$spin = self::get( $product_id );
		if ( ! $spin || 'done' !== $spin['status'] ) {
			return new WP_Error( 'twurn_not_ready', __( 'The spin isn’t ready yet.', 'twurn-360-product-spins' ) );
		}
		$spin['published'] = (bool) $published;
		update_post_meta( $product_id, self::META, $spin );
		return $spin;
	}

	/**
	 * Deletes the product's spin, here and at Twurn.
	 *
	 * @param int $product_id Product.
	 * @return true|WP_Error
	 */
	public static function delete( $product_id ) {
		$spin = self::get( $product_id );
		if ( $spin && 'working' === $spin['status'] ) {
			return new WP_Error( 'twurn_busy', __( 'This spin is still being made. Delete it once it has finished.', 'twurn-360-product-spins' ) );
		}
		foreach ( array( $spin, self::previous( $product_id ) ) as $s ) {
			if ( $s ) {
				self::delete_remote( $s['id'] );
			}
		}
		delete_post_meta( $product_id, self::META );
		delete_post_meta( $product_id, self::META_PREV );
		return true;
	}

	/**
	 * Deletes a spin at Twurn (ignores "already gone").
	 *
	 * @param string $spin_id Spin.
	 */
	public static function delete_remote( $spin_id ) {
		Twurn_Api::request( 'DELETE', '/v1/spins/' . rawurlencode( $spin_id ), array( 'timeout' => 15 ) );
	}

	/**
	 * Our record of a spin, from the API's spin object.
	 *
	 * @param array $api  Spin from the API.
	 * @param array $keep Fields to carry over (published).
	 * @return array
	 */
	private static function from_api( $api, $keep ) {
		return array(
			'id'        => sanitize_text_field( $api['id'] ),
			'status'    => in_array( $api['status'], array( 'working', 'done', 'failed' ), true ) ? $api['status'] : 'failed',
			'published' => ! empty( $keep['published'] ),
			'width'     => isset( $api['width'] ) ? (int) $api['width'] : 0,
			'height'    => isset( $api['height'] ) ? (int) $api['height'] : 0,
			'poster'    => isset( $api['poster'] ) ? esc_url_raw( $api['poster'] ) : '',
			'warning'   => isset( $api['warning'] ) ? sanitize_text_field( $api['warning'] ) : '',
			'error'     => isset( $api['error']['message'] ) ? sanitize_text_field( $api['error']['message'] ) : '',
		);
	}
}
