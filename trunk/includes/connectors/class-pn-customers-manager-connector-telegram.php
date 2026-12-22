<?php
/**
 * Telegram Conversation Connector.
 *
 * Uses a Telegram Bot Token to receive and store messages via webhook.
 * Since the Telegram Bot API does not support searching by email/phone,
 * conversations are stored locally and linked via a pn_cm_telegram_chat_id
 * meta field on organizations/users.
 *
 * @since      1.2.212
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes/connectors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PN_CUSTOMERS_MANAGER_Connector_Telegram extends PN_CUSTOMERS_MANAGER_Conversation_Connector {

	const API_BASE = 'https://api.telegram.org/bot';

	/** @inheritSuc */
	public static function platform_slug() {
		return 'telegram';
	}

	/** @inheritSuc */
	public static function platform_label() {
		return 'Telegram';
	}

	/** @inheritSuc */
	public static function platform_icon() {
		return 'send';
	}

	/** @inheritSuc */
	public static function has_credentials() {
		return ! empty( get_option( 'pn_customers_manager_telegram_bot_token', '' ) );
	}

	/** @inheritSuc */
	public static function is_configured() {
		return self::has_credentials();
	}

	/**
	 * Get the bot token.
	 *
	 * @return string
	 */
	private static function get_token() {
		return get_option( 'pn_customers_manager_telegram_bot_token', '' );
	}

	/**
	 * Make a request to the Telegram Bot API.
	 *
	 * @param string $method API method.
	 * @param array  $params Parameters.
	 * @return array|WP_Error
	 */
	private static function api_request( $method, $params = [] ) {
		$token = self::get_token();
		if ( empty( $token ) ) {
			return new WP_Error( 'telegram_no_token', __( 'Telegram bot token is not configured.', 'pn-customers-manager' ) );
		}

		$url = self::API_BASE . $token . '/' . $method;

		$response = wp_remote_post( $url, [
			'body'    => $params,
			'timeout' => 30,
		] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body['ok'] ) ) {
			$desc = isset( $body['description'] ) ? $body['description'] : 'Unknown error';
			return new WP_Error( 'telegram_api_error', $desc );
		}

		return $body['result'];
	}

	// ── Connector interface ──────────────────────────────────────────

	/** @inheritSuc */
	public static function test_connection() {
		$result = self::api_request( 'getMe' );
		if ( is_wp_error( $result ) ) {
			return [ 'success' => false, 'message' => $result->get_error_message() ];
		}
		$name = isset( $result['first_name'] ) ? $result['first_name'] : '';
		$username = isset( $result['username'] ) ? '@' . $result['username'] : '';
		// translators: %s is the Telegram bot name.
		return [ 'success' => true, 'message' => sprintf( __( 'Connected as %s', 'pn-customers-manager' ), trim( $name . ' ' . $username ) ) ];
	}

	/**
	 * Fetch conversations for a contact.
	 *
	 * Telegram Bot API has no search capability, so we just read locally
	 * stored conversations. Messages arrive via webhook and are stored
	 * in the pn_cm_conversations table.
	 *
	 * @inheritSuc
	 */
	public static function fetch_conversations( $email, $phone, $name ) {
		// Telegram conversations are populated via webhook, not on-demand fetch.
		// Return empty so the cache reader returns whatever is already stored.
		return [];
	}

	/**
	 * Fetch messages for a conversation.
	 *
	 * Since messages are stored locally via the webhook, we read from DB.
	 * Optionally, we could use getUpdates as a fallback.
	 *
	 * @inheritSuc
	 */
	public static function fetch_messages( $external_id ) {
		// Messages are stored locally via webhook. Return empty to use cached data.
		return [];
	}

	// ── Webhook ──────────────────────────────────────────────────────

	/**
	 * Register the REST API route for Telegram webhook.
	 */
	public static function register_routes() {
		register_rest_route( 'pn-cm/v1', '/telegram-webhook', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'handle_webhook' ],
			'permission_callback' => '__return_true',
		] );
	}

	/**
	 * Handle incoming Telegram webhook update.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response
	 */
	public static function handle_webhook( $request ) {
		global $wpdb;

		// Verify the secret token Telegram sends back in the
		// X-Telegram-Bot-Api-Secret-Token header. Fail closed: without a
		// registered secret the endpoint accepts nothing. Re-register the
		// webhook from settings to generate and send the secret.
		$webhook_secret = get_option( 'pn_customers_manager_telegram_webhook_secret', '' );
		if ( empty( $webhook_secret ) ) {
			return new WP_REST_Response( [ 'ok' => false, 'error' => 'webhook_secret_not_configured' ], 503 );
		}
		$provided = $request->get_header( 'x-telegram-bot-api-secret-token' );
		if ( ! $provided || ! hash_equals( (string) $webhook_secret, (string) $provided ) ) {
			return new WP_REST_Response( [ 'ok' => false, 'error' => 'invalid_secret_token' ], 403 );
		}

		$body = $request->get_json_params();
		if ( empty( $body ) || empty( $body['message'] ) ) {
			return new WP_REST_Response( [ 'ok' => true ], 200 );
		}

		$message = $body['message'];
		$chat_id = isset( $message['chat']['id'] ) ? (string) $message['chat']['id'] : '';
		$text    = isset( $message['text'] ) ? $message['text'] : '';
		$from    = isset( $message['from'] ) ? $message['from'] : [];

		if ( empty( $chat_id ) || empty( $text ) ) {
			return new WP_REST_Response( [ 'ok' => true ], 200 );
		}

		$contact_name = '';
		if ( ! empty( $from['first_name'] ) ) {
			$contact_name = $from['first_name'];
			if ( ! empty( $from['last_name'] ) ) {
				$contact_name .= ' ' . $from['last_name'];
			}
		}

		$table = $wpdb->prefix . 'pn_cm_conversations';
		$now   = current_time( 'mysql' );

		// Find or create conversation by external_id = chat_id.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$conv = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, messages FROM {$table} WHERE platform = 'telegram' AND external_id = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
			$chat_id
		) );

		$new_msg = [
			'role'      => 'user',
			'content'   => $text,
			'timestamp' => gmdate( 'Y-m-d H:i:s', isset( $message['date'] ) ? $message['date'] : time() ),
		];

		if ( $conv ) {
			$existing = json_decode( $conv->messages, true );
			if ( ! is_array( $existing ) ) {
				$existing = [];
			}
			$existing[] = $new_msg;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				[
					'messages'     => wp_json_encode( $existing ),
					'contact_name' => ! empty( $contact_name ) ? sanitize_text_field( $contact_name ) : $conv->contact_name ?? '',
					'updated_at'   => $now,
					'cached_at'    => $now,
				],
				[ 'id' => $conv->id ]
			);
		} else {
			// Try to link to an organization or user via pn_cm_telegram_chat_id meta.
			$org_id  = 0;
			$user_id = 0;

			// Check post meta (organizations).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$meta_post = $wpdb->get_var( $wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'pn_cm_telegram_chat_id' AND meta_value = %s LIMIT 1",
				$chat_id
			) );
			if ( $meta_post ) {
				$org_id = intval( $meta_post );
			}

			// Check user meta.
			if ( ! $org_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$meta_user = $wpdb->get_var( $wpdb->prepare(
					"SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'pn_cm_telegram_chat_id' AND meta_value = %s LIMIT 1",
					$chat_id
				) );
				if ( $meta_user ) {
					$user_id = intval( $meta_user );
				}
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->insert( $table, [
				'platform'     => 'telegram',
				'external_id'  => $chat_id,
				'source'       => 'telegram',
				'org_id'       => $org_id,
				'user_id'      => $user_id,
				'contact_name' => sanitize_text_field( $contact_name ),
				'subject'      => '',
				'identifier'   => ! empty( $from['username'] ) ? '@' . sanitize_text_field( $from['username'] ) : '',
				'messages'     => wp_json_encode( [ $new_msg ] ),
				'status'       => 'active',
				'created_at'   => $now,
				'updated_at'   => $now,
				'cached_at'    => $now,
			] );
		}

		return new WP_REST_Response( [ 'ok' => true ], 200 );
	}

	/**
	 * Register the webhook with Telegram, including a random secret token.
	 *
	 * The secret is generated once, stored in options, and sent to Telegram
	 * as `secret_token`; Telegram then echoes it in the
	 * X-Telegram-Bot-Api-Secret-Token header of every update, which
	 * handle_webhook() verifies.
	 *
	 * @return array{success:bool,message:string}
	 */
	public static function register_webhook() {
		$secret = get_option( 'pn_customers_manager_telegram_webhook_secret', '' );
		if ( empty( $secret ) ) {
			$secret = wp_generate_password( 32, false );
			update_option( 'pn_customers_manager_telegram_webhook_secret', $secret );
		}

		$result = self::api_request( 'setWebhook', [
			'url'          => rest_url( 'pn-cm/v1/telegram-webhook' ),
			'secret_token' => $secret,
		] );

		if ( is_wp_error( $result ) ) {
			return [ 'success' => false, 'message' => $result->get_error_message() ];
		}

		return [ 'success' => true, 'message' => __( 'Telegram webhook registered with secret token.', 'pn-customers-manager' ) ];
	}

	/**
	 * AJAX handler for the register-webhook button.
	 */
	public static function ajax_register_webhook() {
		$result = self::register_webhook();
		if ( $result['success'] ) {
			echo wp_json_encode( [ 'error_key' => '', 'message' => $result['message'] ] );
		} else {
			echo wp_json_encode( [ 'error_key' => 'telegram_error', 'error_content' => $result['message'] ] );
		}
		exit;
	}

	/**
	 * AJAX handler for test connection button.
	 */
	public static function ajax_test() {
		$result = self::test_connection();

		if ( $result['success'] ) {
			echo wp_json_encode( [ 'error_key' => '', 'message' => $result['message'] ] );
		} else {
			echo wp_json_encode( [ 'error_key' => 'telegram_error', 'error_content' => $result['message'] ] );
		}
		exit;
	}
}
