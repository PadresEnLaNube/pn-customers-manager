<?php
/**
 * Outlook Conversation Connector.
 *
 * Uses OAuth 2.0 (Microsoft Identity Platform) to connect to the
 * Microsoft Graph API and fetch email conversations.
 *
 * @since      1.2.212
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes/connectors
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PN_CUSTOMERS_MANAGER_Connector_Outlook extends PN_CUSTOMERS_MANAGER_Conversation_Connector {

	const API_BASE = 'https://graph.microsoft.com/v1.0/me';

	/** @inheritDoc */
	public static function platform_slug() {
		return 'outlook';
	}

	/** @inheritDoc */
	public static function platform_label() {
		return 'Outlook';
	}

	/** @inheritDoc */
	public static function platform_icon() {
		return 'mail_outline';
	}

	/** @inheritDoc */
	public static function has_credentials() {
		$client_id     = get_option( 'pn_customers_manager_outlook_client_id', '' );
		$client_secret = get_option( 'pn_customers_manager_outlook_client_secret', '' );
		return ! empty( $client_id ) && ! empty( $client_secret );
	}

	/** @inheritDoc */
	public static function is_configured() {
		return self::has_credentials() && ! empty( get_option( 'pn_customers_manager_outlook_access_token', '' ) );
	}

	/**
	 * Get the tenant ID (defaults to 'common').
	 *
	 * @return string
	 */
	private static function get_tenant() {
		$tenant = get_option( 'pn_customers_manager_outlook_tenant_id', '' );
		return ! empty( $tenant ) ? $tenant : 'common';
	}

	// ── OAuth 2.0 ──────────────────────────────────────────────────────

	/**
	 * Build the OAuth authorization URL.
	 *
	 * @return string
	 */
	public static function get_oauth_url() {
		$client_id    = get_option( 'pn_customers_manager_outlook_client_id', '' );
		$tenant       = self::get_tenant();
		$redirect_uri = admin_url( 'admin.php?page=pn_customers_manager_options&pn_cm_outlook_oauth=1' );

		// CSRF protection (state) + PKCE (S256), bound to the current user
		// and validated as single-use in the callback.
		// Reuse a still-valid state: this URL is rebuilt on every settings
		// render/save, and regenerating would invalidate the link already
		// shown to the user. The state is still single-use at the callback.
		$saved_oauth = get_transient( 'pn_cm_oauth_state_outlook_' . get_current_user_id() );
		if ( is_array( $saved_oauth ) && ! empty( $saved_oauth['state'] ) && ! empty( $saved_oauth['code_verifier'] ) ) {
			$state         = $saved_oauth['state'];
			$code_verifier = $saved_oauth['code_verifier'];
		} else {
			$state         = wp_generate_password( 32, false );
			$code_verifier = wp_generate_password( 64, false );
			set_transient(
				'pn_cm_oauth_state_outlook_' . get_current_user_id(),
				[ 'state' => $state, 'code_verifier' => $code_verifier ],
				10 * MINUTE_IN_SECONDS
			);
		}
		$code_challenge = rtrim( strtr( base64_encode( hash( 'sha256', $code_verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE code_challenge encoding.

		$params = [
			'client_id'             => $client_id,
			'response_type'         => 'code',
			'redirect_uri'          => $redirect_uri,
			'scope'                 => 'https://graph.microsoft.com/Mail.Read offline_access',
			'response_mode'         => 'query',
			'prompt'                => 'consent',
			'state'                 => $state,
			'code_challenge'        => $code_challenge,
			'code_challenge_method' => 'S256',
		];

		return 'https://login.microsoftonline.com/' . rawurlencode( $tenant ) . '/oauth2/v2.0/authorize?' . http_build_query( $params );
	}

	/**
	 * Check if the current request is an Outlook OAuth callback and handle it.
	 */
	public static function maybe_handle_oauth_callback() {
		if ( ! isset( $_GET['pn_cm_outlook_oauth'] ) || ! isset( $_GET['code'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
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

		// Validate the single-use OAuth state before exchanging the code.
		$saved_state = get_transient( 'pn_cm_oauth_state_outlook_' . get_current_user_id() );
		delete_transient( 'pn_cm_oauth_state_outlook_' . get_current_user_id() );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth state is the CSRF check here.
		$provided_state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		if ( ! is_array( $saved_state ) || empty( $saved_state['state'] ) || empty( $provided_state ) || ! hash_equals( (string) $saved_state['state'], $provided_state ) ) {
			wp_die( esc_html__( 'Invalid OAuth state. Please try connecting again.', 'pn-customers-manager' ) );
		}

		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( empty( $code ) ) {
			$error = isset( $_GET['error_description'] ) ? sanitize_text_field( wp_unslash( $_GET['error_description'] ) ) : 'unknown'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// translators: %s is the OAuth error from Microsoft.
			wp_die( esc_html( sprintf( __( 'Outlook OAuth error: %s', 'pn-customers-manager' ), $error ) ) );
		}

		$client_id     = get_option( 'pn_customers_manager_outlook_client_id', '' );
		$client_secret = get_option( 'pn_customers_manager_outlook_client_secret', '' );
		$tenant        = self::get_tenant();
		$redirect_uri  = admin_url( 'admin.php?page=pn_customers_manager_options&pn_cm_outlook_oauth=1' );
		$token_url     = 'https://login.microsoftonline.com/' . rawurlencode( $tenant ) . '/oauth2/v2.0/token';

		$response = wp_remote_post( $token_url, [
			'body' => [
				'grant_type'    => 'authorization_code',
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
				'redirect_uri'  => $redirect_uri,
				'code'          => $code,
				'code_verifier' => isset( $saved_state['code_verifier'] ) ? $saved_state['code_verifier'] : '',
				'scope'         => 'https://graph.microsoft.com/Mail.Read offline_access',
			],
			'timeout' => 30,
		] );

		if ( is_wp_error( $response ) ) {
			wp_die( esc_html( $response->get_error_message() ) );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! empty( $data['error'] ) ) {
			$desc = isset( $data['error_description'] ) ? $data['error_description'] : $data['error'];
			// translators: %s is the error returned by Microsoft during token exchange.
			wp_die( esc_html( sprintf( __( 'Outlook token error: %s', 'pn-customers-manager' ), $desc ) ) );
		}

		if ( ! empty( $data['access_token'] ) ) {
			update_option( 'pn_customers_manager_outlook_access_token', $data['access_token'] );
		}
		if ( ! empty( $data['refresh_token'] ) ) {
			update_option( 'pn_customers_manager_outlook_refresh_token', $data['refresh_token'] );
		}
		if ( ! empty( $data['expires_in'] ) ) {
			update_option( 'pn_customers_manager_outlook_token_expires', time() + intval( $data['expires_in'] ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=pn_customers_manager_options&outlook_connected=1' ) );
		exit;
	}

	/**
	 * Refresh the access token.
	 *
	 * @return string|WP_Error
	 */
	public static function refresh_access_token() {
		$client_id     = get_option( 'pn_customers_manager_outlook_client_id', '' );
		$client_secret = get_option( 'pn_customers_manager_outlook_client_secret', '' );
		$refresh_token = get_option( 'pn_customers_manager_outlook_refresh_token', '' );
		$tenant        = self::get_tenant();

		if ( empty( $refresh_token ) ) {
			return new WP_Error( 'outlook_no_refresh', __( 'Outlook refresh token is not available. Please reconnect.', 'pn-customers-manager' ) );
		}

		$token_url = 'https://login.microsoftonline.com/' . rawurlencode( $tenant ) . '/oauth2/v2.0/token';

		$response = wp_remote_post( $token_url, [
			'body' => [
				'grant_type'    => 'refresh_token',
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
				'refresh_token' => $refresh_token,
				'scope'         => 'https://graph.microsoft.com/Mail.Read offline_access',
			],
			'timeout' => 30,
		] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! empty( $data['error'] ) ) {
			// translators: %s is the error from Microsoft when refreshing the token.
			return new WP_Error( 'outlook_refresh_error', sprintf( __( 'Outlook token refresh error: %s', 'pn-customers-manager' ), $data['error'] ) );
		}

		if ( ! empty( $data['access_token'] ) ) {
			update_option( 'pn_customers_manager_outlook_access_token', $data['access_token'] );
			if ( ! empty( $data['refresh_token'] ) ) {
				update_option( 'pn_customers_manager_outlook_refresh_token', $data['refresh_token'] );
			}
			if ( ! empty( $data['expires_in'] ) ) {
				update_option( 'pn_customers_manager_outlook_token_expires', time() + intval( $data['expires_in'] ) );
			}
			return $data['access_token'];
		}

		return new WP_Error( 'outlook_no_token', __( 'No access token in refresh response.', 'pn-customers-manager' ) );
	}

	/**
	 * Get a valid access token, refreshing if necessary.
	 *
	 * @return string|WP_Error
	 */
	private static function get_access_token() {
		$access_token = get_option( 'pn_customers_manager_outlook_access_token', '' );
		if ( empty( $access_token ) ) {
			return new WP_Error( 'outlook_no_token', __( 'Outlook is not connected.', 'pn-customers-manager' ) );
		}

		$expires = intval( get_option( 'pn_customers_manager_outlook_token_expires', 0 ) );
		if ( $expires > 0 && time() >= ( $expires - 60 ) ) {
			return self::refresh_access_token();
		}

		return $access_token;
	}

	/**
	 * Make an authenticated GET request to the Microsoft Graph API.
	 *
	 * @param string $endpoint API endpoint (relative to API_BASE).
	 * @param array  $query    Query parameters.
	 * @return array|WP_Error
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
			return new WP_Error( 'outlook_api_error', $msg );
		}

		return $body;
	}

	// ── Connector interface ──────────────────────────────────────────

	/** @inheritDoc */
	public static function test_connection() {
		$result = self::api_get( '' );
		if ( is_wp_error( $result ) ) {
			return [ 'success' => false, 'message' => $result->get_error_message() ];
		}
		$display = isset( $result['displayName'] ) ? $result['displayName'] : '';
		$mail    = isset( $result['mail'] ) ? $result['mail'] : ( isset( $result['userPrincipalName'] ) ? $result['userPrincipalName'] : '' );
		// translators: %s is the connected Outlook account name and email.
		return [ 'success' => true, 'message' => sprintf( __( 'Connected as %s', 'pn-customers-manager' ), $display . ' (' . $mail . ')' ) ];
	}

	/** @inheritDoc */
	public static function fetch_conversations( $email, $phone, $name ) {
		if ( empty( $email ) ) {
			return [];
		}

		$filter = "from/emailAddress/address eq '" . addslashes( $email ) . "' or toRecipients/any(r:r/emailAddress/address eq '" . addslashes( $email ) . "')";
		$result = self::api_get( '/messages', [
			'$filter'  => $filter,
			'$orderby' => 'receivedDateTime desc',
			'$top'     => 50,
			'$select'  => 'id,conversationId,subject,from,receivedDateTime',
		] );

		if ( is_wp_error( $result ) || empty( $result['value'] ) ) {
			return [];
		}

		// Group by conversationId.
		$grouped = [];
		foreach ( $result['value'] as $msg ) {
			$conv_id = isset( $msg['conversationId'] ) ? $msg['conversationId'] : $msg['id'];
			if ( ! isset( $grouped[ $conv_id ] ) ) {
				$grouped[ $conv_id ] = [
					'external_id'  => $conv_id,
					'contact_name' => $name ?: $email,
					'subject'      => isset( $msg['subject'] ) ? $msg['subject'] : '',
					'updated_at'   => isset( $msg['receivedDateTime'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( $msg['receivedDateTime'] ) ) : current_time( 'mysql' ),
				];
			}
		}

		return array_values( $grouped );
	}

	/** @inheritDoc */
	public static function fetch_messages( $external_id ) {
		if ( empty( $external_id ) ) {
			return [];
		}

		$result = self::api_get( '/messages', [
			'$filter'  => "conversationId eq '" . addslashes( $external_id ) . "'",
			'$orderby' => 'receivedDateTime asc',
			'$top'     => 50,
			'$select'  => 'id,from,body,receivedDateTime,subject',
		] );

		if ( is_wp_error( $result ) || empty( $result['value'] ) ) {
			return [];
		}

		$profile_email = get_option( 'pn_customers_manager_outlook_profile_email', '' );
		$messages = [];

		foreach ( $result['value'] as $msg ) {
			$from_email = isset( $msg['from']['emailAddress']['address'] ) ? $msg['from']['emailAddress']['address'] : '';
			$is_sent    = ! empty( $profile_email ) && strcasecmp( $from_email, $profile_email ) === 0;

			$body = '';
			if ( isset( $msg['body']['content'] ) ) {
				$body = wp_strip_all_tags( $msg['body']['content'] );
				$body = preg_replace( '/\s+/', ' ', $body );
				$body = trim( $body );
			}

			$timestamp = '';
			if ( ! empty( $msg['receivedDateTime'] ) ) {
				$timestamp = gmdate( 'Y-m-d H:i:s', strtotime( $msg['receivedDateTime'] ) );
			}

			$messages[] = [
				'role'      => $is_sent ? 'assistant' : 'user',
				'content'   => $body,
				'timestamp' => $timestamp,
			];
		}

		return $messages;
	}

	/**
	 * Disconnect Outlook: remove all stored tokens.
	 */
	public static function disconnect() {
		delete_option( 'pn_customers_manager_outlook_access_token' );
		delete_option( 'pn_customers_manager_outlook_refresh_token' );
		delete_option( 'pn_customers_manager_outlook_token_expires' );
		delete_option( 'pn_customers_manager_outlook_profile_email' );
	}

	/**
	 * AJAX handler for test connection button.
	 */
	public static function ajax_test() {
		$result = self::test_connection();

		if ( $result['success'] ) {
			// Store profile email for role detection.
			if ( preg_match( '/\(([^)]+)\)/', $result['message'], $m ) ) {
				update_option( 'pn_customers_manager_outlook_profile_email', $m[1] );
			}
			echo wp_json_encode( [ 'error_key' => '', 'message' => $result['message'] ] );
		} else {
			echo wp_json_encode( [ 'error_key' => 'outlook_error', 'error_content' => $result['message'] ] );
		}
		exit;
	}
}
