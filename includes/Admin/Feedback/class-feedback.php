<?php
namespace Burst\Admin\Feedback;

use Burst\Admin\Data_Sharing\Data_Aggregation;
use Burst\Traits\Helper;

defined( 'ABSPATH' ) || die();

/**
 * Sends feedback about a dashboard block or page to the Burst team.
 *
 * The send_feedback action is registered for manage_burst_statistics in
 * App::get_action_capabilities(), so the dispatcher has checked the
 * capability and the nonce before this handler runs. Feedback is the one
 * place where the dashboard sends text the user wrote off the site, so the
 * payload holds only what the form lists: the answers, the block id and
 * page, the anonymous site hash that telemetry also uses, and the plugin
 * and WordPress versions. No statistics, block title or site URL.
 */
class Feedback {
	use Helper;

	/**
	 * Longest message the endpoint accepts, in characters. Matches the textarea's maxLength.
	 */
	private const MAX_MESSAGE_LENGTH = 2000;

	/**
	 * Longest page path, in characters.
	 */
	private const MAX_PAGE_LENGTH = 200;

	/**
	 * Longest block id, in characters.
	 */
	private const MAX_BLOCK_ID_LENGTH = 100;

	/**
	 * Feedback endpoint. Feedback is a deliberate submit, so it is sent from every environment type.
	 */
	private const API_URL = 'https://api.burst-statistics.com/v2/feedback';

	/**
	 * Register the action handler.
	 */
	public function init(): void {
		add_filter( 'burst_do_action', [ $this, 'handle_do_action' ], 10, 3 );
	}

	/**
	 * Handle the send_feedback action.
	 *
	 * @param array  $output The output of earlier handlers.
	 * @param string $action The requested action.
	 * @param array  $data   The action data from the form.
	 * @return array The result: success, or a refusal with a message.
	 */
	public function handle_do_action( array $output, string $action, array $data ): array {
		if ( 'send_feedback' !== $action ) {
			return $output;
		}

		$payload = $this->build_payload( $data );
		if ( null === $payload ) {
			return [
				'success' => false,
				'message' => __( 'Answer the question or write a message before sending.', 'burst-statistics' ),
			];
		}

		$response = wp_remote_post(
			self::API_URL,
			[
				'timeout'    => 10,
				// WordPress's default user agent ends with the site URL, which the form promises not to send.
				'user-agent' => 'Burst Statistics',
				'headers'    => [
					'Content-Type'           => 'application/json',
					'Accept'                 => 'application/json',
					'HTTP_X_BURST_SIGNATURE' => defined( 'BURST_PUBLIC_KEY' ) ? BURST_PUBLIC_KEY : '',
				],
				'body'       => wp_json_encode( $payload ),
			]
		);

		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			self::error_log( 'Burst feedback could not be sent: ' . ( is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . $code ) );
			return [
				'success' => false,
				'message' => __( 'Your feedback could not be sent. Try again later.', 'burst-statistics' ),
			];
		}

		return [ 'success' => true ];
	}

	/**
	 * Sanitize the form data into the payload for the feedback endpoint.
	 *
	 * @param array $data The action data from the form.
	 * @return array|null The payload, or null when it has neither an answer nor a message.
	 */
	public function build_payload( array $data ): ?array {
		$helpful = match ( $data['helpful'] ?? '' ) {
			'yes'   => true,
			'no'    => false,
			default => null,
		};

		$message = mb_substr( trim( sanitize_textarea_field( $this->get_string( $data, 'message' ) ) ), 0, self::MAX_MESSAGE_LENGTH );
		if ( null === $helpful && '' === $message ) {
			return null;
		}

		$email = sanitize_email( $this->get_string( $data, 'email' ) );

		return [
			'type'           => 'page' === $this->get_string( $data, 'type' ) ? 'page' : 'block',
			'block_id'       => $this->sanitize_block_id( $this->get_string( $data, 'block_id' ) ),
			'page'           => $this->sanitize_page( $this->get_string( $data, 'page' ) ),
			'helpful'        => $helpful,
			'message'        => $message,
			'email'          => is_email( $email ) ? $email : '',
			'site_hash'      => Data_Aggregation::generate_site_hash(),
			'plugin_version' => defined( 'BURST_VERSION' ) ? BURST_VERSION : '',
			'is_pro'         => $this->is_pro(),
			'wp_version'     => get_bloginfo( 'version' ),
		];
	}

	/**
	 * Read a field as a string. A field of another type, such as an array, is
	 * refused as empty instead of cast to "Array".
	 *
	 * @param array  $data The action data from the form.
	 * @param string $key  The field name.
	 * @return string The value, or an empty string when it is missing or not a scalar.
	 */
	private function get_string( array $data, string $key ): string {
		$value = $data[ $key ] ?? '';

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Keep a block id such as statistics_pages, the key the Burst team groups
	 * feedback by. Anything else is dropped rather than cleaned up.
	 *
	 * @param string $block_id The id of the block the feedback is about.
	 * @return string The id, or an empty string.
	 */
	private function sanitize_block_id( string $block_id ): string {
		if ( strlen( $block_id ) > self::MAX_BLOCK_ID_LENGTH || 1 !== preg_match( '#^[a-z0-9_\-]+$#', $block_id ) ) {
			return '';
		}

		return $block_id;
	}

	/**
	 * Keep a dashboard route such as /statistics or /goals/12. Anything else,
	 * a full URL or a query string, is dropped rather than cleaned up.
	 *
	 * @param string $page The route the form was opened on.
	 * @return string The route, or an empty string.
	 */
	private function sanitize_page( string $page ): string {
		if ( strlen( $page ) > self::MAX_PAGE_LENGTH || 1 !== preg_match( '#^/[a-z0-9/_\-]*$#i', $page ) ) {
			return '';
		}

		return $page;
	}
}
