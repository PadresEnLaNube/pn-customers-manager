<?php
/**
 * Gmail Conversation Connector.
 *
 * Uses OAuth 2.0 to connect to the Gmail API and fetch email threads
 * associated with a client's email address.
 *
 * @since      1.2.212
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes/connectors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PN_CUSTOMERS_MANAGER_Connector_Gmail extends PN_CUSTOMERS_MANAGER_Conversation_Connector {

	const TOKEN_URL = 'https://oauth2.googleapis.com/token';
	const AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
	const API_BASE  = 'https://gmail.googleapis.com/gmail/v1/users/me';

	/** @inheritDoc */
	public static function platform_slug() {
		return 'gmail';
	}

	/** @inheritDoc */
	public static function platform_label() {
		return 'Gmail';
	}

	/** @inheritDoc */
	public static function platform_icon() {
		return 'mail';
	}

	/** @inheritDoc */
	public static function has_credentials() {
		$client_id     = get_option( 'pn_customers_manager_gmail_client_id', '' );
		$client_secret = get_option( 'pn_customers_manager_gmail_client_secret', '' );
		return ! empty( $client_id ) && ! empty( $client_secret );
	}

	/** @inheritDoc */
	public static function is_configured() {
		return self::has_credentials() && ! empty( get_option( 'pn_customers_manager_gmail_access_token', '' ) );
	}

	// ── OAuth 2.0 ──────────────────────────────────────────────────────

	/**
	 * Build the OAuth authorization URL.
	 *
	 * @return string
	 */
	public static function get_oauth_url() {
		$client_id    = get_option( 'pn_customers_manager_gmail_client_id', '' );
		$redirect_uri = admin_url( 'admin.php?page=pn_customers_manager_options&pn_cm_gmail_oauth=1' );

		$params = [
			'scope'         => 'https://www.googleapis.com/auth/gmail.readonly',
			'client_id'     => $client_id,
			'response_type' => 'code',
			'access_type'   => 'offline',
			'redirect_uri'  => $redirect_uri,
			'prompt'        => 'consent',
		];

		return self::AUTH_URL . '?' . http_build_query( $params );
	}

	/**
	 * Check if the current request is a Gmail OAuth callback and handle it.
	 */
	public static function maybe_handle_oauth_callback() {
		if ( ! isset( $_GET['pn_cm_gmail_oauth'] ) || ! isset( $_GET['code'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		self::handle_oauth_callback();
	}

	/**
	 * Handle the OAuth callback: exchange code for tokens.
	 */
	public static function handle_oauth_callback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'pn-customers-manager' ) );
		}

		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( empty( $code ) ) {
			$error = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : 'unknown'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// translators: %s is the OAuth error code returned by Google.
			wp_die( esc_html( sprintf( __( 'Gmail OAuth error: %s', 'pn-customers-manager' ), $error ) ) );
		}

		$client_id     = get_option( 'pn_customers_manager_gmail_client_id', '' );
		$client_secret = get_option( 'pn_customers_manager_gmail_client_secret', '' );
		$redirect_uri  = admin_url( 'admin.php?page=pn_customers_manager_options&pn_cm_gmail_oauth=1' );

		$response = wp_remote_post( self::TOKEN_URL, [
			'body' => [
				'grant_type'    => 'authorization_code',
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
				'redirect_uri'  => $redirect_uri,
				'code'          => $code,
			],
			'timeout' => 30,
		] );

		if ( is_wp_error( $response ) ) {
			wp_die( esc_html( $response->get_error_message() ) );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! empty( $data['error'] ) ) {
			$desc = isset( $data['error_description'] ) ? $data['error_description'] : $data['error'];
			// translators: %s is the error returned by Google when exchanging the authorization code.
			wp_die( esc_html( sprintf( __( 'Gmail token error: %s', 'pn-customers-manager' ), $desc ) ) );
		}

		if ( ! empty( $data['access_token'] ) ) {
			update_option( 'pn_customers_manager_gmail_access_token', $data['access_token'] );
		}
		if ( ! empty( $data['refresh_token'] ) ) {
			update_option( 'pn_customers_manager_gmail_refresh_token', $data['refresh_token'] );
		}
		if ( ! empty( $data['expires_in'] ) ) {
			update_option( 'pn_customers_manager_gmail_token_expires', time() + intval( $data['expires_in'] ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=pn_customers_manager_options&gmail_connected=1' ) );
		exit;
	}

	/**
	 * Refresh the access token using the stored refresh token.
	 *
	 * @return string|WP_Error New access token or error.
	 */
	public static function refresh_access_token() {
		$client_id     = get_option( 'pn_customers_manager_gmail_client_id', '' );
		$client_secret = get_option( 'pn_customers_manager_gmail_client_secret', '' );
		$refresh_token = get_option( 'pn_customers_manager_gmail_refresh_token', '' );

		if ( empty( $refresh_token ) ) {
			return new WP_Error( 'gmail_no_refresh', __( 'Gmail refresh token is not available. Please reconnect.', 'pn-customers-manager' ) );
		}

		$response = wp_remote_post( self::TOKEN_URL, [
			'body' => [
				'grant_type'    => 'refresh_token',
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
				'refresh_token' => $refresh_token,
			],
			'timeout' => 30,
		] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! empty( $data['error'] ) ) {
			// translators: %s is the error returned by Google when refreshing the access token.
			return new WP_Error( 'gmail_refresh_error', sprintf( __( 'Gmail token refresh error: %s', 'pn-customers-manager' ), $data['error'] ) );
		}

		if ( ! empty( $data['access_token'] ) ) {
			update_option( 'pn_customers_manager_gmail_access_token', $data['access_token'] );
			if ( ! empty( $data['expires_in'] ) ) {
				update_option( 'pn_customers_manager_gmail_token_expires', time() + intval( $data['expires_in'] ) );
			}
			return $data['access_token'];
		}

		return new WP_Error( 'gmail_no_token', __( 'No access token in refresh response.', 'pn-customers-manager' ) );
	}

	/**
	 * Get a valid access token, refreshing if necessary.
	 *
	 * @return string|WP_Error
	 */
	private static function get_access_token() {
		$access_token = get_option( 'pn_customers_manager_gmail_access_token', '' );
		if ( empty( $access_token ) ) {
			return new WP_Error( 'gmail_no_token', __( 'Gmail is not connected.', 'pn-customers-manager' ) );
		}

		$expires = intval( get_option( 'pn_customers_manager_gmail_token_expires', 0 ) );
		if ( $expires > 0 && time() >= ( $expires - 60 ) ) {
			$refreshed = self::refresh_access_token();
			if ( is_wp_error( $refreshed ) ) {
				return $refreshed;
			}
			return $refreshed;
		}

		return $access_token;
	}

	/**
	 * Make an authenticated GET request to the Gmail API.
	 *
	 * @param string $endpoint API endpoint (relative to API_BASE).
	 * @param array  $query    Query parameters.
	 * @return array|WP_Error Decoded JSON or error.
	 */
	private static function api_get( $endpoint, $query = [] ) {
		$token = self::get_access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$url = self::API_BASE . $endpoint;
		if ( ! empty( $query ) ) {
			$url .= '?' . http_build_query( $query );
		}

		$response = wp_remote_get( $url, [
			'headers' => [ 'Authorization' => 'Bearer ' . $token ],
			'timeout' => 30,
		] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 400 ) {
			$msg = isset( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . $code;
			return new WP_Error( 'gmail_api_error', $msg );
		}

		return $body;
	}

	// ── Connector interface ──────────────────────────────────────────

	/** @inheritDoc */
	public static function test_connection() {
		$result = self::api_get( '/profile' );
		if ( is_wp_error( $result ) ) {
			return [ 'success' => false, 'message' => $result->get_error_message() ];
		}
		$email = isset( $result['emailAddress'] ) ? $result['emailAddress'] : '';
		// translators: %s is the connected Gmail email address.
		return [ 'success' => true, 'message' => sprintf( __( 'Connected as %s', 'pn-customers-manager' ), $email ) ];
	}

	/** @inheritDoc */
	public static function fetch_conversations( $email, $phone, $name ) {
		if ( empty( $email ) ) {
			return [];
		}

		$query = 'from:' . $email . ' OR to:' . $email;
		$result = self::api_get( '/threads', [
			'q'          => $query,
			'maxResults' => 20,
		] );

		if ( is_wp_error( $result ) || empty( $result['threads'] ) ) {
			return [];
		}

		$conversations = [];
		foreach ( $result['threads'] as $thread ) {
			$thread_id = $thread['id'];
			$snippet   = isset( $thread['snippet'] ) ? $thread['snippet'] : '';

			$conversations[] = [
				'external_id'  => $thread_id,
				'contact_name' => $name ?: $email,
				'subject'      => wp_trim_words( $snippet, 12, '...' ),
				'updated_at'   => current_time( 'mysql' ),
			];
		}

		return $conversations;
	}

	/** @inheritDoc */
	public static function fetch_messages( $external_id ) {
		if ( empty( $external_id ) ) {
			return [];
		}

		$result = self::api_get( '/threads/' . $external_id, [
			'format' => 'full',
		] );

		if ( is_wp_error( $result ) || empty( $result['messages'] ) ) {
			return [];
		}

		$messages = [];
		foreach ( $result['messages'] as $msg ) {
			$headers = isset( $msg['payload']['headers'] ) ? $msg['payload']['headers'] : [];
			$from    = '';
			$subject = '';
			$date    = '';

			foreach ( $headers as $h ) {
				if ( 'From' === $h['name'] ) {
					$from = $h['value'];
				}
				if ( 'Subject' === $h['name'] ) {
					$subject = $h['value'];
				}
				if ( 'Date' === $h['name'] ) {
					$date = $h['value'];
				}
			}

			// Extract plain text body.
			$body = self::extract_body( $msg['payload'] );

			// Determine role: if the connected account sent it, it's 'assistant'.
			$profile_email = get_option( 'pn_customers_manager_gmail_profile_email', '' );
			$is_sent = ! empty( $profile_email ) && stripos( $from, $profile_email ) !== false;

			$timestamp = '';
			if ( ! empty( $date ) ) {
				$ts = strtotime( $date );
				if ( $ts ) {
					$timestamp = gmdate( 'Y-m-d H:i:s', $ts );
				}
			}

			$content = '';
			if ( ! empty( $subject ) && empty( $messages ) ) {
				$content .= '[' . $subject . "]\n";
			}
			$content .= $body;

			$messages[] = [
				'role'      => $is_sent ? 'assistant' : 'user',
				'content'   => $content,
				'timestamp' => $timestamp,
			];
		}

		return $messages;
	}

	/**
	 * Extract plain text body from a Gmail message payload.
	 *
	 * @param array $payload Message payload.
	 * @return string
	 */
	private static function extract_body( $payload ) {
		// Check for plain text part directly.
		if ( isset( $payload['mimeType'] ) && $payload['mimeType'] === 'text/plain' && ! empty( $payload['body']['data'] ) ) {
			return self::decode_body( $payload['body']['data'] );
		}

		// Check parts recursively.
		if ( ! empty( $payload['parts'] ) ) {
			foreach ( $payload['parts'] as $part ) {
				if ( isset( $part['mimeType'] ) && $part['mimeType'] === 'text/plain' && ! empty( $part['body']['data'] ) ) {
					return self::decode_body( $part['body']['data'] );
				}
			}
			// Recurse into multipart.
			foreach ( $payload['parts'] as $part ) {
				$result = self::extract_body( $part );
				if ( ! empty( $result ) ) {
					return $result;
				}
			}
		}

		return '';
	}

	/**
	 * Decode base64url-encoded body data.
	 *
	 * @param string $data Base64url-encoded data.
	 * @return string
	 */
	private static function decode_body( $data ) {
		$data = str_replace( [ '-', '_' ], [ '+', '/' ], $data );
		return base64_decode( $data ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	}

	/**
	 * Disconnect Gmail: remove all stored tokens.
	 */
	public static function disconnect() {
		delete_option( 'pn_customers_manager_gmail_access_token' );
		delete_option( 'pn_customers_manager_gmail_refresh_token' );
		delete_option( 'pn_customers_manager_gmail_token_expires' );
		delete_option( 'pn_customers_manager_gmail_profile_email' );
	}

	/**
	 * AJAX handler for test connection button.
	 */
	public static function ajax_test() {
		$result = self::test_connection();

		if ( $result['success'] ) {
			// Store the profile email for role detection.
			if ( preg_match( '/([^\s<]+@[^\s>]+)/', $result['message'], $m ) ) {
				update_option( 'pn_customers_manager_gmail_profile_email', $m[1] );
			}
			echo wp_json_encode( [ 'error_key' => '', 'message' => $result['message'] ] );
		} else {
			echo wp_json_encode( [ 'error_key' => 'gmail_error', 'error_content' => $result['message'] ] );
		}
		exit;
	}
}
