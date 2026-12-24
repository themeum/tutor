<?php
/**
 * Trait for re-useable JSON response helper.
 *
 * @package Tutor\Traits
 * @since 2.5.0
 */

namespace Tutor\Traits;

use Tutor\Helpers\HttpHelper;

/**
 * JsonResponse trait
 *
 * @since 2.5.0
 */
trait JsonResponse {

	/**
	 * JSON response
	 *
	 * @since 3.0.0
	 *
	 * @param string  $message message.
	 * @param mixed   $data data.
	 * @param integer $status_code status code.
	 *
	 * @return void   JSON data response.
	 */
	public function json_response( string $message = '', $data = null, int $status_code = 200 ) {
		wp_send_json(
			array(
				'status_code' => $status_code,
				'message'     => $message,
				'data'        => $data,
			),
			$status_code
		);
	}

	/**
	 * Send a WP_Error as a JSON response.
	 *
	 * Reads the HTTP status from the error data `status` key and the
	 * response payload from the error data `data` key.
	 *
	 * @since 4.3.0
	 *
	 * @param \WP_Error $error               Error to send.
	 * @param int       $default_status_code Status used when the error data has no `status`.
	 *
	 * @return void
	 */
	public function json_error_response( \WP_Error $error, int $default_status_code = HttpHelper::STATUS_BAD_REQUEST ) {
		$error_data  = $error->get_error_data();
		$status_code = is_array( $error_data ) && ! empty( $error_data['status'] ) ? (int) $error_data['status'] : $default_status_code;
		$data        = is_array( $error_data ) ? ( $error_data['data'] ?? null ) : null;

		$this->json_response( $error->get_error_message(), $data, $status_code );
	}

	/**
	 * JSON response for bad request
	 *
	 * @param string $message message.
	 *
	 * @return void
	 */
	public function response_bad_request( ?string $message = null ) {
		$this->json_response( $message ?? __( 'Bad request', 'tutor' ), null, 400 );
	}

	/**
	 * Response JSON success message.
	 *
	 * @param string $message success message.
	 * @param int    $status_code status code.
	 *
	 * @return void
	 */
	public function response_success( $message, $status_code = 200 ) {
		wp_send_json(
			array(
				'status_code' => $status_code,
				'success'     => true,
				'message'     => $message,
			),
			$status_code
		);
	}

	/**
	 * Response JSON fail message.
	 *
	 * @param string $message fail message.
	 * @param int    $status_code status code.
	 *
	 * @return void
	 */
	public function response_fail( $message, $status_code = 200 ) {
		wp_send_json(
			array(
				'status_code' => $status_code,
				'success'     => false,
				'message'     => $message,
			),
			$status_code
		);
	}

	/**
	 * Response JSON data.
	 *
	 * @param array $data data.
	 * @param int   $status_code status code.
	 *
	 * @return void
	 */
	public function response_data( $data, $status_code = 200 ) {
		wp_send_json(
			array(
				'status_code' => $status_code,
				'success'     => true,
				'data'        => $data,
			),
			$status_code
		);
	}
}
