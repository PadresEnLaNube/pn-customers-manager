<?php
/**
 * PN Customers Manager - notification events for the PN suite.
 *
 * Suite contract (shared by every PN plugin): each plugin registers
 * its event catalog on the `pn_notification_catalog` filter as
 *   [ plugin_slug => [ 'label' => ..., 'events' => [
 *       event_slug => [ 'label' => ..., 'default_channels' => [...] ],
 *   ] ] ]
 * and fires
 *   do_action( 'pn_notification_event', $plugin, $event, $user_id,
 *              $title, $body, $url )
 * at the real moment the event happens. $user_id is the recipient
 * whose notification preferences apply (0 when there is no account,
 * e.g. a guest). This plugin never sends anything itself: MailPN
 * listens, applies the recipient's preferences and decides the
 * channel (email, in-app, ...). With MailPN inactive the events
 * simply have no listener and nothing changes.
 *
 * Events here are admin-facing, so the recipient is the site admin
 * user (the account behind the admin email, else the first
 * administrator, else 0).
 *
 * @package PN_Customers_Manager
 * @since   1.2.230
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PN_CUSTOMERS_MANAGER_Notifications {

	const PLUGIN = 'pn-customers-manager';

	/** @var int[] Client user IDs queued for shutdown emission. */
	private static $pending_clients = [];

	/** @var int[] Invoice post IDs queued for shutdown emission. */
	private static $pending_invoices = [];

	/** @var bool Whether the shutdown flush is already hooked. */
	private static $flush_hooked = false;

	/**
	 * Register the catalog and the event listeners.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'pn_notification_catalog', [ __CLASS__, 'catalog' ] );

		// A client exists in the CRM from the moment the stage meta is
		// first written (manual add, CSV import, form, ...); stage
		// changes afterwards are updates, not creations.
		add_action( 'added_user_meta', [ __CLASS__, 'on_added_user_meta' ], 10, 4 );

		// An invoice is real once it reaches publish (created directly
		// as publish, duplicated, imported, converted from a budget or
		// published from draft); autosaves/revisions never publish.
		add_action( 'transition_post_status', [ __CLASS__, 'on_transition_post_status' ], 10, 3 );
	}

	/**
	 * Add this plugin's events to the suite notification catalog.
	 *
	 * @param array $catalog Catalog accumulated so far.
	 * @return array
	 */
	public static function catalog( $catalog ) {
		if ( ! is_array( $catalog ) ) {
			$catalog = [];
		}
		$catalog[ self::PLUGIN ] = [
			'label'  => __( 'Customers Manager', 'pn-customers-manager' ),
			'events' => [
				'client_created'  => [
					'label'            => __( 'New client created', 'pn-customers-manager' ),
					'default_channels' => [ 'email', 'in_app' ],
				],
				'invoice_created' => [
					'label'            => __( 'Invoice created', 'pn-customers-manager' ),
					'default_channels' => [ 'email', 'in_app' ],
				],
			],
		];
		return $catalog;
	}

	/**
	 * Queue client_created when the CRM stage meta first appears.
	 *
	 * Emission is deferred to shutdown so the rest of the creation
	 * flow (source, phone, organization) has finished and the body
	 * can carry the final data.
	 *
	 * @param int    $meta_id    Meta row ID (unused).
	 * @param int    $user_id    Client user ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value (unused).
	 * @return void
	 */
	public static function on_added_user_meta( $meta_id, $user_id, $meta_key, $meta_value ) {
		if ( 'pn_cm_client_stage' !== $meta_key || ! $user_id ) {
			return;
		}
		self::$pending_clients[ (int) $user_id ] = (int) $user_id;
		self::hook_flush();
	}

	/**
	 * Queue invoice_created on the first transition to publish.
	 *
	 * Deferred to shutdown for the same reason as clients: number,
	 * total and organization meta are written after the post insert
	 * in the duplicate/import/conversion flows.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Previous post status.
	 * @param WP_Post $post       Post object.
	 * @return void
	 */
	public static function on_transition_post_status( $new_status, $old_status, $post ) {
		// Only a first publication counts: restoring from trash or
		// re-publishing must not notify again.
		if ( 'publish' !== $new_status
			|| ! in_array( $old_status, [ 'new', 'auto-draft', 'draft', 'pending', 'future' ], true )
			|| ! $post || 'pn_cm_invoice' !== $post->post_type ) {
			return;
		}
		self::$pending_invoices[ (int) $post->ID ] = (int) $post->ID;
		self::hook_flush();
	}

	/**
	 * Hook the shutdown flush once per request.
	 *
	 * @return void
	 */
	private static function hook_flush() {
		if ( ! self::$flush_hooked ) {
			self::$flush_hooked = true;
			add_action( 'shutdown', [ __CLASS__, 'flush' ] );
		}
	}

	/**
	 * Emit every queued event with its final data.
	 *
	 * @return void
	 */
	public static function flush() {
		$clients  = self::$pending_clients;
		$invoices = self::$pending_invoices;
		self::$pending_clients  = [];
		self::$pending_invoices = [];

		foreach ( $clients as $user_id ) {
			self::emit_client_created( $user_id );
		}
		foreach ( $invoices as $invoice_id ) {
			self::emit_invoice_created( $invoice_id );
		}
	}

	/**
	 * Fire client_created for one client.
	 *
	 * @param int $user_id Client user ID.
	 * @return void
	 */
	private static function emit_client_created( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$name  = $user->display_name ? $user->display_name : $user->user_login;
		$stage = (string) get_user_meta( $user_id, 'pn_cm_client_stage', true );

		$body = sprintf(
			/* translators: 1: Client name, 2: Client email. */
			__( 'A new client, %1$s (%2$s), was added to the CRM.', 'pn-customers-manager' ),
			$name,
			$user->user_email
		);
		if ( '' !== $stage ) {
			$body .= ' ' . sprintf(
				/* translators: %s: Pipeline stage. */
				__( 'Stage: %s.', 'pn-customers-manager' ),
				$stage
			);
		}

		do_action(
			'pn_notification_event',
			self::PLUGIN,
			'client_created',
			self::admin_recipient_id(),
			__( 'New client created', 'pn-customers-manager' ),
			$body,
			admin_url( 'admin.php?page=pn_customers_manager_clients' )
		);
	}

	/**
	 * Fire invoice_created for one invoice.
	 *
	 * @param int $invoice_id Invoice post ID.
	 * @return void
	 */
	private static function emit_invoice_created( $invoice_id ) {
		$post = get_post( $invoice_id );
		if ( ! $post || 'pn_cm_invoice' !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}
		$number = (string) get_post_meta( $invoice_id, 'pn_cm_invoice_number', true );
		$total  = (float) get_post_meta( $invoice_id, 'pn_cm_invoice_total', true );
		$org_id = (int) get_post_meta( $invoice_id, 'pn_cm_invoice_organization_id', true );
		$org    = $org_id ? get_the_title( $org_id ) : '';

		$body = '' !== $number
			? sprintf(
				/* translators: %s: Invoice number. */
				__( 'Invoice %s was created.', 'pn-customers-manager' ),
				$number
			)
			: __( 'A new invoice was created.', 'pn-customers-manager' );
		if ( '' !== $org ) {
			$body .= ' ' . sprintf(
				/* translators: %s: Organization name. */
				__( 'Organization: %s.', 'pn-customers-manager' ),
				$org
			);
		}
		if ( $total > 0 ) {
			$symbol = (string) get_option( 'pn_customers_manager_budget_currency_symbol', '' );
			$body  .= ' ' . sprintf(
				/* translators: %s: Invoice total. */
				__( 'Total: %s.', 'pn-customers-manager' ),
				trim( number_format_i18n( $total, 2 ) . ' ' . $symbol )
			);
		}

		$url = get_edit_post_link( $invoice_id, 'raw' );
		do_action(
			'pn_notification_event',
			self::PLUGIN,
			'invoice_created',
			self::admin_recipient_id(),
			__( 'Invoice created', 'pn-customers-manager' ),
			$body,
			$url ? $url : admin_url( 'admin.php?page=pn_customers_manager_options' )
		);
	}

	/**
	 * Recipient for admin-facing events: the account behind the
	 * admin email, else the first administrator, else 0.
	 *
	 * @return int
	 */
	private static function admin_recipient_id() {
		static $recipient = null;
		if ( null !== $recipient ) {
			return $recipient;
		}
		$recipient = 0;
		$admin     = get_user_by( 'email', get_option( 'admin_email' ) );
		if ( $admin ) {
			$recipient = (int) $admin->ID;
		} else {
			$admins = get_users(
				[
					'role'    => 'administrator',
					'number'  => 1,
					'fields'  => 'ID',
					'orderby' => 'ID',
					'order'   => 'ASC',
				]
			);
			if ( $admins ) {
				$recipient = (int) $admins[0];
			}
		}
		return $recipient;
	}
}
