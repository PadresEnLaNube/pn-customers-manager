<?php
/**
 * Abstract base class for conversation connectors.
 *
 * Each connector (Gmail, Outlook, Telegram, Slack) extends this class
 * and implements the required methods to fetch conversations and messages
 * from an external service.
 *
 * @since      1.2.212
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class PN_CUSTOMERS_MANAGER_Conversation_Connector {

	/** Cache TTL for conversation lists (15 minutes). */
	const LIST_CACHE_TTL = 900;

	/** Cache TTL for message threads (5 minutes). */
	const MESSAGE_CACHE_TTL = 300;

	/**
	 * Platform slug used in DB and identifiers (e.g. 'gmail').
	 *
	 * @return string
	 */
	abstract public static function platform_slug();

	/**
	 * Human-readable platform label (e.g. 'Gmail').
	 *
	 * @return string
	 */
	abstract public static function platform_label();

	/**
	 * Material icon name for the platform badge.
	 *
	 * @return string
	 */
	abstract public static function platform_icon();

	/**
	 * Whether the connector has credentials entered (client_id/secret or token).
	 * Used for displaying badges in the UI even before OAuth is completed.
	 *
	 * @return bool
	 */
	abstract public static function has_credentials();

	/**
	 * Whether the connector is fully connected and can make API calls.
	 * For OAuth connectors this requires a valid access_token.
	 *
	 * @return bool
	 */
	abstract public static function is_configured();

	/**
	 * Test the connection. Returns array with 'success' (bool) and 'message' (string).
	 *
	 * @return array{success: bool, message: string}
	 */
	abstract public static function test_connection();

	/**
	 * Fetch conversations for a contact from the external service.
	 *
	 * @param string $email Contact email.
	 * @param string $phone Contact phone.
	 * @param string $name  Contact name.
	 * @return array Array of conversation arrays.
	 */
	abstract public static function fetch_conversations( $email, $phone, $name );

	/**
	 * Fetch messages for a conversation thread from the external service.
	 *
	 * @param string $external_id External thread/conversation ID.
	 * @return array Array of message arrays [{role, content, timestamp}].
	 */
	abstract public static function fetch_messages( $external_id );

	// ── Shared cache helpers ──────────────────────────────────────────

	/**
	 * Get cached conversations or fetch from API if cache is stale.
	 *
	 * @param string $platform    Platform slug.
	 * @param string $client_type 'organization' or 'user'.
	 * @param int    $client_id   Post ID or user ID.
	 * @param string $email       Contact email.
	 * @param string $phone       Contact phone.
	 * @param string $name        Contact name.
	 * @param bool   $force       Force re-fetch ignoring cache.
	 * @return array
	 */
	public static function get_or_fetch_conversations( $platform, $client_type, $client_id, $email, $phone, $name, $force = false ) {
		global $wpdb;

		$table = $wpdb->prefix . 'pn_cm_conversations';
		$id_col = $client_type === 'organization' ? 'org_id' : 'user_id';

		if ( ! $force ) {
			// Check if we have recent cache.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$oldest = $wpdb->get_var( $wpdb->prepare(
				"SELECT MIN(cached_at) FROM {$table} WHERE {$id_col} = %d AND source = %s AND cached_at IS NOT NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$client_id,
				$platform
			) );

			if ( $oldest && ( time() - strtotime( $oldest ) ) < self::LIST_CACHE_TTL ) {
				return self::read_cached_conversations( $platform, $client_type, $client_id );
			}
		}

		// Fetch from API via the concrete connector.
		$class = static::class;
		$conversations = $class::fetch_conversations( $email, $phone, $name );

		if ( empty( $conversations ) ) {
			return self::read_cached_conversations( $platform, $client_type, $client_id );
		}

		$now = current_time( 'mysql' );

		foreach ( $conversations as $conv ) {
			$external_id = isset( $conv['external_id'] ) ? $conv['external_id'] : '';
			if ( empty( $external_id ) ) {
				continue;
			}

			// Upsert: check if exists by platform + external_id.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$existing_id = $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM {$table} WHERE platform = %s AND external_id = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
				$platform,
				$external_id
			) );

			$data = [
				'platform'     => $platform,
				'external_id'  => $external_id,
				'source'       => $platform,
				$id_col        => $client_id,
				'contact_name' => isset( $conv['contact_name'] ) ? sanitize_text_field( $conv['contact_name'] ) : '',
				'subject'      => isset( $conv['subject'] ) ? sanitize_text_field( $conv['subject'] ) : '',
				'status'       => 'active',
				'updated_at'   => isset( $conv['updated_at'] ) ? $conv['updated_at'] : $now,
				'cached_at'    => $now,
			];

			if ( isset( $conv['messages'] ) ) {
				$data['messages'] = wp_json_encode( $conv['messages'] );
			}

			if ( $existing_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $table, $data, [ 'id' => $existing_id ] );
			} else {
				$data['created_at'] = $now;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->insert( $table, $data );
			}
		}

		return self::read_cached_conversations( $platform, $client_type, $client_id );
	}

	/**
	 * Get cached messages or fetch from API if cache is stale.
	 *
	 * @param int  $conv_id DB conversation row ID.
	 * @param bool $force   Force re-fetch.
	 * @return array
	 */
	public static function get_or_fetch_messages( $conv_id, $force = false ) {
		global $wpdb;
		$table = $wpdb->prefix . 'pn_cm_conversations';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT external_id, source, messages, cached_at FROM {$table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix.
			$conv_id
		) );

		if ( ! $row ) {
			return [];
		}

		// Return cached messages if still fresh.
		if ( ! $force && ! empty( $row->messages ) && ! empty( $row->cached_at ) ) {
			$age = time() - strtotime( $row->cached_at );
			if ( $age < self::MESSAGE_CACHE_TTL ) {
				$cached = json_decode( $row->messages, true );
				return is_array( $cached ) ? $cached : [];
			}
		}

		// Fetch from API.
		$connector_class = PN_CUSTOMERS_MANAGER_Conversation_Connectors::get_connector_class( $row->source );
		if ( ! $connector_class ) {
			$cached = json_decode( $row->messages, true );
			return is_array( $cached ) ? $cached : [];
		}

		$messages = $connector_class::fetch_messages( $row->external_id );

		if ( ! empty( $messages ) ) {
			$now = current_time( 'mysql' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				[
					'messages'  => wp_json_encode( $messages ),
					'cached_at' => $now,
				],
				[ 'id' => $conv_id ]
			);
		}

		return is_array( $messages ) ? $messages : [];
	}

	/**
	 * Read conversations from the local cache table.
	 *
	 * @param string $platform    Platform slug.
	 * @param string $client_type 'organization' or 'user'.
	 * @param int    $client_id   Post ID or user ID.
	 * @return array
	 */
	protected static function read_cached_conversations( $platform, $client_type, $client_id ) {
		global $wpdb;
		$table  = $wpdb->prefix . 'pn_cm_conversations';
		$id_col = $client_type === 'organization' ? 'org_id' : 'user_id';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE {$id_col} = %d AND source = %s ORDER BY updated_at DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$client_id,
			$platform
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
}
