<?php
/**
 * Conversation Connectors Registry & Orchestrator.
 *
 * Tunages the registration and dispatch of conversation connector classes
 * (Gmail, Outlook, Telegram, Slack). Provides a unified API for fetching
 * conversations and messages across all configured connectors.
 *
 * @since      1.2.212
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PN_CUSTOMERS_MANAGER_Conversation_Connectors {

	/**
	 * Registered connector class names.
	 *
	 * @var string[]
	 */
	private static $connectors = [
		'PN_CUSTOMERS_MANAGER_Connector_Gmail',
		'PN_CUSTOMERS_MANAGER_Connector_Outlook',
		'PN_CUSTOMERS_MANAGER_Connector_Telegram',
		'PN_CUSTOMERS_MANAGER_Connector_Slack',
	];

	/**
	 * Get all connectors that have valid credentials configured.
	 *
	 * @return string[] Array of connector class names.
	 */
	public static function get_enabled_connectors() {
		$enabled = [];
		foreach ( self::$connectors as $class ) {
			if ( class_exists( $class ) && $class::is_configured() ) {
				$enabled[] = $class;
			}
		}
		return $enabled;
	}

	/**
	 * Get connectors that have credentials entered (for UI badge display).
	 * Includes connectors that have credentials but may not be fully connected yet.
	 *
	 * @return string[] Array of connector class names.
	 */
	public static function get_visible_connectors() {
		$visible = [];
		foreach ( self::$connectors as $class ) {
			if ( class_exists( $class ) && $class::has_credentials() ) {
				$visible[] = $class;
			}
		}
		return $visible;
	}

	/**
	 * Get all registered connector classes (regardless of configuration).
	 *
	 * @return string[]
	 */
	public static function get_all_connectors() {
		$available = [];
		foreach ( self::$connectors as $class ) {
			if ( class_exists( $class ) ) {
				$available[] = $class;
			}
		}
		return $available;
	}

	/**
	 * Get the connector class for a given platform slug.
	 *
	 * @param string $platform Platform slug (e.g. 'gmail').
	 * @return string|null Connector class name or null.
	 */
	public static function get_connector_class( $platform ) {
		foreach ( self::$connectors as $class ) {
			if ( class_exists( $class ) && $class::platform_slug() === $platform ) {
				return $class;
			}
		}
		return null;
	}

	/**
	 * Check if a platform slug belongs to a conversation connector.
	 *
	 * @param string $platform Platform slug.
	 * @return bool
	 */
	public static function is_connector_platform( $platform ) {
		return self::get_connector_class( $platform ) !== null;
	}

	/**
	 * Fetch conversations from all enabled connectors for a given client.
	 *
	 * @param string $client_type 'organization' or 'user'.
	 * @param int    $client_id   Post ID or user ID.
	 * @param string $email       Contact email.
	 * @param string $phone       Contact phone.
	 * @param string $name        Contact name.
	 * @param bool   $force       Force re-fetch (bypass cache).
	 * @return array All conversations from all connectors.
	 */
	public static function fetch_all_conversations( $client_type, $client_id, $email, $phone, $name, $force = false ) {
		$all = [];

		foreach ( self::get_enabled_connectors() as $class ) {
			$platform = $class::platform_slug();
			$convs = PN_CUSTOMERS_MANAGER_Conversation_Connector::get_or_fetch_conversations(
				$platform,
				$client_type,
				$client_id,
				$email,
				$phone,
				$name,
				$force
			);
			$all = array_merge( $all, $convs );
		}

		return $all;
	}

	/**
	 * Get cached conversations from all connectors (no API calls).
	 *
	 * @param string $client_type 'organization' or 'user'.
	 * @param int    $client_id   Post ID or user ID.
	 * @return array
	 */
	public static function get_cached_conversations( $client_type, $client_id ) {
		global $wpdb;

		$table  = $wpdb->prefix . 'pn_cm_conversations';
		$id_col = $client_type === 'organization' ? 'org_id' : 'user_id';

		$connector_slugs = [];
		foreach ( self::get_enabled_connectors() as $class ) {
			$connector_slugs[] = $class::platform_slug();
		}

		if ( empty( $connector_slugs ) ) {
			return [];
		}

		$placeholders = implode( ',', array_fill( 0, count( $connector_slugs ), '%s' ) );
		$args = array_merge( [ $client_id ], $connector_slugs );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE {$id_col} = %d AND source IN ({$placeholders}) ORDER BY updated_at DESC",
			...$args
		) );

		$conversations = [];
		foreach ( $rows as $row ) {
			$msg_count = 0;
			if ( ! empty( $row->messages ) ) {
				$decoded = json_decode( $row->messages, true );
				$msg_count = is_array( $decoded ) ? count( $decoded ) : 0;
			}

			$conversations[] = [
				'id'            => (int) $row->id,
				'platform'      => $row->platform,
				'contact_name'  => $row->contact_name,
				'phone'         => $row->identifier,
				'subject'       => $row->subject,
				'status'        => $row->status,
				'source'        => $row->source,
				'updated_at'    => $row->updated_at,
				'message_count' => $msg_count,
			];
		}

		return $conversations;
	}

	/**
	 * Fetch messages for a specific conversation, dispatching to the right connector.
	 *
	 * @param int  $conv_id DB conversation row ID.
	 * @param bool $force   Force re-fetch.
	 * @return array
	 */
	public static function fetch_messages( $conv_id, $force = false ) {
		return PN_CUSTOMERS_MANAGER_Conversation_Connector::get_or_fetch_messages( $conv_id, $force );
	}

	/**
	 * AJAX handler: refresh conversations for a client from all connectors.
	 */
	public static function ajax_refresh() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified at AJAX handler entry.
		$client_type = isset( $_POST['client_type'] ) ? sanitize_text_field( wp_unslash( $_POST['client_type'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$client_id   = isset( $_POST['client_id'] ) ? absint( $_POST['client_id'] ) : 0;

		if ( empty( $client_type ) || empty( $client_id ) ) {
			echo wp_json_encode( [ 'error_key' => 'missing_data', 'error_content' => __( 'Missing required data.', 'pn-customers-manager' ) ] );
			exit;
		}

		// Get contact info.
		$email = '';
		$phone = '';
		$name  = '';

		if ( $client_type === 'organization' ) {
			$email = get_post_meta( $client_id, 'pn_cm_organization_email', true );
			$phone = get_post_meta( $client_id, 'pn_cm_organization_phone', true );
			$name  = get_the_title( $client_id );
		} else {
			$user = get_user_by( 'id', $client_id );
			if ( $user ) {
				$email = $user->user_email;
				$phone = get_user_meta( $client_id, 'phone', true ) ?: get_user_meta( $client_id, 'billing_phone', true );
				$name  = $user->display_name;
			}
		}

		$conversations = self::fetch_all_conversations( $client_type, $client_id, $email, $phone, $name, true );

		// Render the HTML for the conversation items.
		$html = '';
		if ( class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
			foreach ( $conversations as $conv ) {
				$html .= PN_CUSTOMERS_MANAGER_Clients::render_conversation_item_html( $conv );
			}
		}

		echo wp_json_encode( [
			'error_key' => '',
			'html'      => $html,
			'count'     => count( $conversations ),
		] );
		exit;
	}
}
