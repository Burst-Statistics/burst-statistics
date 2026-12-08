<?php
namespace Burst\TeamUpdraft\RestResponse;

defined( 'ABSPATH' ) || die();

/**
 * Builds the standardized REST response.
 */
trait Rest_Response_Builder {

	/**
	 * Standardized response format
	 */
	protected function response( bool $success = false, array $data = [], string $message = '', int $code = 200 ): \WP_REST_Response {
		if ( ob_get_length() ) {
			ob_clean();
		}

		return new \WP_REST_Response(
			[
				'success'         => $success,
				'message'         => $message,
				'data'            => $data,
				// can be used to check if the response in react actually contains this array.
				'request_success' => true,
			],
			$code
		);
	}
}
