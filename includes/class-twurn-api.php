<?php
/**
 * Talks to the Twurn API (https://twurn.com/developers).
 *
 * @package Twurn
 */

defined( 'ABSPATH' ) || exit;

/**
 * Twurn API client.
 */
class Twurn_Api {

	const OPTION_KEY = 'twurn_api_key';

	/**
	 * The saved API key, or ''.
	 *
	 * @return string
	 */
	public static function key() {
		return (string) get_option( self::OPTION_KEY, '' );
	}

	/**
	 * Whether the store is connected.
	 *
	 * @return bool
	 */
	public static function connected() {
		return '' !== self::key();
	}

	/**
	 * Saves the key (not autoloaded: it's only needed in the admin).
	 *
	 * @param string $key API key.
	 */
	public static function save_key( $key ) {
		update_option( self::OPTION_KEY, $key, false );
		delete_transient( 'twurn_account' );
	}

	/**
	 * Forgets the key.
	 */
	public static function forget_key() {
		delete_option( self::OPTION_KEY );
		delete_transient( 'twurn_account' );
	}

	/**
	 * Whether a string looks like a Twurn key.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function valid_key_format( $key ) {
		return (bool) preg_match( '/^tw_live_[A-Za-z0-9]{32}$/', $key );
	}

	/**
	 * Sends a request. Returns the decoded body, or WP_Error with Twurn's message.
	 *
	 * @param string $method  HTTP method.
	 * @param string $path    Path under the API base, e.g. /v1/account.
	 * @param array  $args    Extra wp_remote_request arguments (body, headers, timeout).
	 * @param string $key     Key to use (defaults to the saved one; '' for none).
	 * @return array|WP_Error
	 */
	public static function request( $method, $path, $args = array(), $key = null ) {
		$key     = null === $key ? self::key() : $key;
		$headers = isset( $args['headers'] ) ? $args['headers'] : array();
		if ( '' !== $key ) {
			$headers['Authorization'] = 'Bearer ' . $key;
		}
		$headers['Accept'] = 'application/json';
		$response          = wp_remote_request(
			TWURN_API_BASE . $path,
			array_merge(
				array(
					'method'     => $method,
					'timeout'    => 30,
					'user-agent' => 'Twurn-WooCommerce/' . TWURN_VERSION,
				),
				$args,
				array( 'headers' => $headers )
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'twurn_unreachable', __( 'Couldn’t reach Twurn. Check your internet connection and try again.', 'twurn-360-product-spins' ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status >= 200 && $status < 300 && is_array( $data ) ) {
			return $data;
		}
		$code    = isset( $data['error']['code'] ) ? $data['error']['code'] : 'http_' . $status;
		$message = isset( $data['error']['message'] ) ? $data['error']['message'] : __( 'Something went wrong at Twurn. Please try again.', 'twurn-360-product-spins' );
		if ( 'invalid_key' === $code ) {
			$message = __( 'Your Twurn connection is no longer valid. Connect again on the Twurn settings page.', 'twurn-360-product-spins' );
		}
		return new WP_Error( 'twurn_' . $code, $message, array( 'status' => $status ) );
	}

	/**
	 * The account (name, spins left), cached for a minute.
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array|WP_Error
	 */
	public static function account( $fresh = false ) {
		$cached = get_transient( 'twurn_account' );
		if ( ! $fresh && is_array( $cached ) ) {
			return $cached;
		}
		$account = self::request( 'GET', '/v1/account' );
		if ( ! is_wp_error( $account ) ) {
			set_transient( 'twurn_account', $account, MINUTE_IN_SECONDS );
		}
		return $account;
	}

	/**
	 * Swaps a one-time code from twurn.com/connect for a key.
	 *
	 * @param string $code Code.
	 * @return array|WP_Error
	 */
	public static function exchange_code( $code ) {
		return self::request(
			'POST',
			'/v1/connect/exchange',
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'code' => $code ) ),
			),
			''
		);
	}

	/**
	 * Starts a spin from two image files.
	 *
	 * @param string $front_path Front photo file.
	 * @param string $back_path  Back photo file.
	 * @param array  $fields     name, reference.
	 * @return array|WP_Error The spin.
	 */
	public static function create_spin( $front_path, $back_path, $fields ) {
		$boundary = 'twurn' . wp_generate_password( 24, false );
		$body     = '';
		foreach ( $fields as $name => $value ) {
			$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
		}
		foreach ( array(
			'front' => $front_path,
			'back'  => $back_path,
		) as $name => $path ) {
			$type     = wp_check_filetype( $path );
			$mime     = $type['type'] ? $type['type'] : 'image/jpeg';
			$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local upload, not a URL.
			if ( false === $contents ) {
				return new WP_Error( 'twurn_file', __( 'One of the photos couldn’t be read from your media library.', 'twurn-360-product-spins' ) );
			}
			$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"; filename=\"" . basename( $path ) . "\"\r\nContent-Type: {$mime}\r\n\r\n{$contents}\r\n";
		}
		$body .= "--{$boundary}--\r\n";
		return self::request(
			'POST',
			'/v1/spins',
			array(
				'headers' => array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ),
				'body'    => $body,
				'timeout' => 90,
			)
		);
	}
}
