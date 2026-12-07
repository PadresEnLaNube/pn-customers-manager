<?php
/**
 * Slack Conversation Connector.
 *
 * Uses a Slack Bot Token to look up users by email and fetch DM
 * conversation history via the Slack Web API.
 *
 * @since      1.2.212
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes/connectors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PN_CUSTOMERS_MANAGER_Connector_Slack extends PN_CUSTOMERS_MANAGER_Conversation_Connector {

	const API_BASE = 'https://slack.com/api/';

	/** @inheritDoc */
	public static function platform_slug() {
		return 'slack';
	}

	/** @inheritDoc */
	public static function platform_label() {
		return 'Slack';
	}

	/** @inheritDoc */
	public static function platform_icon() {
		return 'tag';
	}

	/** @inheritDoc */
	public static function has_credentials() {
		return ! empty( get_option( 'pn_customers_manager_slack_bot_token', '' ) );
	}

	/** @inheritDoc */
	public static function is_configured() {
		return self::has_credentials();
	}

	/**
	 * Get the bot token.
	 *
	 * @return string
	 */
	private static function get_token() {
		return get_option( 'pn_customers_manager_slack_bot_token', '' );
	}

	/**
	 * Make a request to the Slack Web API.
	 *
	 * @param string $method API method (e.g. 'users.lookupByEmail').
	 * @param array  $params Parameters (sent as query or form body depending on method).
	 * @return array|WP_Error Decoded response or error.
	 */
	private static function api_request( $method, $params = [] ) {
		$token = self::get_token();
		if ( empty( $token ) ) {
			return new WP_Error( 'slack_no_token', __( 'Slack bot token is not configured.', 'pn-customers-manager' ) );
		}

		$url = self::API_BASE . $method;

		$response = wp_remote_post( $url, [
			'headers' => [
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/x-www-form-urlencoded',
			],
			'body'    => $params,
			'timeout' => 30,
		] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body['ok'] ) ) {
			$error = isset( $body['error'] ) ? $body['error'] : 'unknown_error';
			return new WP_Error( 'slack_api_error', $error );
		}

		return $body;
	}

	// ── Connector interface ──────────────────────────────────────────

	/** @inheritDoc */
	public static function test_connection() {
		$result = self::api_request( 'auth.test' );
		if ( is_wp_error( $result ) ) {
			return [ 'success' => false, 'message' => $result->get_error_message() ];
		}
		$team = isset( $result['team'] ) ? $result['team'] : '';
		$user = isset( $result['user'] ) ? $result['user'] : '';
		// translators: %1$s is the Slack bot user, %2$s is the workspace name.
		return [ 'success' => true, 'message' => sprintf( __( 'Connected as %1$s in %2$s', 'pn-customers-manager' ), $user, $team ) ];
	}

	/** @inheritDoc */
	public static function fetch_conversations( $email, $phone, $name ) {
		if ( empty( $email ) ) {
			return [];
		}

		// Look up the Slack user by email.
		$user_result = self::api_request( 'users.lookupByEmail', [ 'email' => $email ] );
		if ( is_wp_error( $user_result ) || empty( $user_result['user']['id'] ) ) {
			return [];
		}

		$slack_user_id = $user_result['user']['id'];

		// Open or find the DM channel.
		$im_result = self::api_request( 'conversations.open', [ 'users' => $slack_user_id ] );
		if ( is_wp_error( $im_result ) || empty( $im_result['channel']['id'] ) ) {
			return [];
		}

		$channel_id = $im_result['channel']['id'];
		$user_name  = isset( $user_result['user']['real_name'] ) ? $user_result['user']['real_name'] : ( $name ?: $email );

		return [
			[
				'external_id'  => $channel_id,
				'contact_name' => $user_name,
				'subject'      => __( 'Slack DM', 'pn-customers-manager' ),
				'updated_at'   => current_time( 'mysql' ),
			],
		];
	}

	/** @inheritDoc */
	public static function fetch_messages( $external_id ) {
		if ( empty( $external_id ) ) {
			return [];
		}

		$result = self::api_request( 'conversations.history', [
			'channel' => $external_id,
			'limit'   => 50,
		] );

		if ( is_wp_error( $result ) || empty( $result['messages'] ) ) {
			return [];
		}

		// Get the bot user ID to determine message role.
		$auth = self::api_request( 'auth.test' );
		$bot_user_id = ( ! is_wp_error( $auth ) && isset( $auth['user_id'] ) ) ? $auth['user_id'] : '';

		$messages = [];

		// Slack returns messages in reverse chronological order.
		$raw = array_reverse( $result['messages'] );

		foreach ( $raw as $msg ) {
			$sender  = isset( $msg['user'] ) ? $msg['user'] : '';
			$text    = isset( $msg['text'] ) ? $msg['text'] : '';
			$ts      = isset( $msg['ts'] ) ? $msg['ts'] : '';
			$is_bot  = ( $sender === $bot_user_id ) || ! empty( $msg['bot_id'] );

			$timestamp = '';
			if ( ! empty( $ts ) ) {
				$timestamp = gmdate( 'Y-m-d H:i:s', intval( $ts ) );
			}

			$messages[] = [
				'role'      => $is_bot ? 'assistant' : 'user',
				'content'   => $text,
				'timestamp' => $timestamp,
			];
		}

		return $messages;
	}

	/**
	 * AJAX handler for test connection button.
	 */
	public static function ajax_test() {
		$result = self::test_connection();

		if ( $result['success'] ) {
			echo wp_json_encode( [ 'error_key' => '', 'message' => $result['message'] ] );
		} else {
			echo wp_json_encode( [ 'error_key' => 'slack_error', 'error_content' => $result['message'] ] );
		}
		exit;
	}
}
