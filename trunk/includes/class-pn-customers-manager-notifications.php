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
 * e.g. a guest). MailPN listens, applies the recipient's
 * preferences and decides the channel (email, in-app, ...).
 *
 * Since 1.2.279 the plugin also sends its own rich HTML email for
 * these two events through PN_CUSTOMERS_MANAGER_Mailer (via MailPN
 * when active, wp_mail() otherwise), with the same recipient,
 * subject and content as the event. To avoid a second, plain-text
 * copy from the central queue, the 'email' channel of this
 * plugin's own events is removed from
 * `mailpn_notification_event_channels`: this plugin is the sender
 * of record for its emails, while the other channels (in-app,
 * Telegram, ...) keep flowing through the central system and the
 * UsersPN preferences. Same pattern as PN Learning Manager 1.0.75.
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

		// The email copy of this plugin's events is sent by the
		// plugin itself (see the file header): keep the central
		// queue from sending its plain-text email duplicate.
		add_filter( 'mailpn_notification_event_channels', [ __CLASS__, 'suppress_central_email_channel' ], 10, 4 );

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
	 * Remove the 'email' channel for this plugin's own events in
	 * the central notification queue (see the file header).
	 *
	 * @param array  $channels Channels MailPN may use.
	 * @param string $plugin   Firing plugin slug.
	 * @param string $event    Event slug.
	 * @param int    $user_id  Recipient user ID.
	 * @return array
	 */
	public static function suppress_central_email_channel( $channels, $plugin, $event, $user_id ) {
		if ( self::PLUGIN !== $plugin || ! is_array( $channels ) ) {
			return $channels;
		}
		return array_values( array_diff( $channels, [ 'email' ] ) );
	}

	/**
	 * Queue client_created when the CRM stage meta first appears.
	 *
	 * Emission is offerred to shutdown so the rest of the creation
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
	 * Offerred to shutdown for the same reason as clients: number,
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

		$title = __( 'New client created', 'pn-customers-manager' );
		$url   = admin_url( 'admin.php?page=pn_customers_manager_clients' );

		do_action(
			'pn_notification_event',
			self::PLUGIN,
			'client_created',
			self::admin_recipient_id(),
			$title,
			$body,
			$url
		);

		self::send_admin_email(
			$title,
			$body,
			$url,
			__( 'View clients', 'pn-customers-manager' ),
			'client_created'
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

		$title = __( 'Invoice created', 'pn-customers-manager' );
		$url   = get_edit_post_link( $invoice_id, 'raw' );
		$url   = $url ? $url : admin_url( 'admin.php?page=pn_customers_manager_options' );

		do_action(
			'pn_notification_event',
			self::PLUGIN,
			'invoice_created',
			self::admin_recipient_id(),
			$title,
			$body,
			$url
		);

		self::send_admin_email(
			$title,
			$body,
			$url,
			__( 'View invoice', 'pn-customers-manager' ),
			'invoice_created'
		);
	}

	/**
	 * Send this plugin's own HTML copy of an admin notification.
	 *
	 * The central queue keeps the in-app and messaging channels
	 * (its 'email' channel is suppressed for this plugin's events,
	 * see suppress_central_email_channel()); the email of record is
	 * this one, delivered through PN_CUSTOMERS_MANAGER_Mailer:
	 * MailPN when active (recorded in its sendings), wp_mail()
	 * with the same template when not. Recipient, subject and
	 * content are the event's own.
	 *
	 * The admin is addressed by EMAIL ADDRESS, never by user ID
	 * (fixed in 1.2.281). MailPN's mailpn_sender() only delivers
	 * to a user ID when that user's UsersPN 'userspn_notifications'
	 * preference is exactly 'on' (MAILPN_Phase2::can_send_to()
	 * and the recipient gate in MAILPN_Mailing::mailpn_sender_run());
	 * otherwise it answers false/'skipped' BEFORE creating any
	 * mailpn_rec record, and the mailer's send_to_user() treats
	 * that answer as final, so the notification vanished without
	 * a trace: no email, no record, no fallback. Addressing the
	 * admin email takes MailPN's address path, which delivers
	 * and records the send (MailPN's suppression and exception
	 * lists still apply inside MailPN) — the same pattern
	 * PN Learning Manager's notification class uses for its
	 * administrator copies.
	 *
	 * @param string $title      Email subject (the event title).
	 * @param string $body       Plain-text body (the event body).
	 * @param string $url        Call-to-action URL (the event URL).
	 * @param string $cta_text   Call-to-action button label.
	 * @param string $email_type Mailer type key for the send.
	 * @return void
	 */
	private static function send_admin_email( $title, $body, $url, $cta_text, $email_type ) {
		if ( ! class_exists( 'PN_CUSTOMERS_MANAGER_Mailer' ) ) {
			return;
		}
		$admin_id    = self::admin_recipient_id();
		$admin_email = (string) get_option( 'admin_email' );
		if ( $admin_id ) {
			$admin_user = get_userdata( $admin_id );
			if ( $admin_user && is_email( $admin_user->user_email ) ) {
				$admin_email = $admin_user->user_email;
			}
		}
		$fragment = PN_CUSTOMERS_MANAGER_Mailer::fragment(
			$admin_id ? PN_CUSTOMERS_MANAGER_Mailer::greeting_name( $admin_id ) : '',
			[ esc_html( $body ) ],
			$cta_text,
			$url
		);
		PN_CUSTOMERS_MANAGER_Mailer::send_to_email( $admin_email, $title, $fragment, $email_type, 0, $cta_text, $url );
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
