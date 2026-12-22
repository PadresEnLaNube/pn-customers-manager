<?php
/**
 * Transactional email delivery for PN Customers Manager.
 *
 * Single entry point for this plugin's own emails (since 1.2.279),
 * mirroring PN_Learning_Manager_Mailer (Learning Manager 1.0.75).
 * Builds a clean, responsive HTML fragment (greeting, paragraphs,
 * call-to-action button) plus a plain-text equivalent, and delivers
 * it:
 *
 * - Through MailPN when it is installed and active, calling its
 *   public API directly (MAILPN_Mailing::mailpn_sender(), the
 *   pattern this plugin already used in several places). MailPN
 *   wraps the fragment in its own template, applies its
 *   sender/SMTP settings, enforces its suppression list and
 *   records the send as a mailpn_rec post visible in wp-admin.
 * - Through wp_mail() with the plugin's own standalone HTML
 *   template when MailPN is not available, or when MailPN reports
 *   a hard failure (a 'skipped' answer from MailPN is respected
 *   and never falls back: it means suppression or opt-out).
 *
 * Filters (kept stable for site customisations):
 * - pn_customers_manager_email_subject  (subject, type)
 * - pn_customers_manager_email_fragment (fragment HTML, type)
 * - pn_customers_manager_email_html     (bool, send HTML or plain)
 *
 * @package PN_Customers_Manager
 * @since   1.2.279
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PN_CUSTOMERS_MANAGER_Mailer {

	/** Accent colour shared by the standalone template and buttons. */
	const ACCENT = '#2271b1';

	/**
	 * Whether MailPN's sending API is available.
	 *
	 * @return bool
	 */
	public static function mailpn_available() {
		return class_exists( 'MAILPN_Mailing' );
	}

	/**
	 * Whether an address is on MailPN's suppression list.
	 *
	 * @param string $email Email address.
	 * @return bool
	 */
	public static function is_suppressed( $email ) {
		return class_exists( 'MAILPN_Suppression' )
			&& method_exists( 'MAILPN_Suppression', 'is_suppressed' )
			&& MAILPN_Suppression::is_suppressed( $email );
	}

	/**
	 * Build the inner content fragment shared by both transports:
	 * greeting, paragraphs and an optional call-to-action button
	 * (with a plain copyable link under it). Paragraphs are
	 * inserted as-is: callers pass already-escaped HTML.
	 *
	 * @param string   $greeting_name Recipient display name ('' for none).
	 * @param string[] $paragraphs    HTML paragraphs (escaped by the caller).
	 * @param string   $cta_text      Button label ('' for no button).
	 * @param string   $cta_url       Button URL.
	 * @return string HTML fragment.
	 */
	public static function fragment( $greeting_name, $paragraphs, $cta_text = '', $cta_url = '' ) {
		$html = '';
		if ( '' !== $greeting_name ) {
			$html .= '<p style="margin:0 0 16px;">' . sprintf(
				/* translators: %s: Recipient first name. */
				esc_html__( 'Hello %s,', 'pn-customers-manager' ),
				esc_html( $greeting_name )
			) . '</p>';
		}
		foreach ( (array) $paragraphs as $paragraph ) {
			if ( '' !== $paragraph ) {
				$html .= '<p style="margin:0 0 16px;">' . $paragraph . '</p>';
			}
		}
		if ( '' !== $cta_text && '' !== $cta_url ) {
			$html .= '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 16px;"><tr><td style="border-radius:4px;background:' . self::ACCENT . ';">'
				. '<a href="' . esc_url( $cta_url ) . '" style="display:inline-block;padding:12px 24px;color:#ffffff;font-weight:bold;text-decoration:none;border-radius:4px;">' . esc_html( $cta_text ) . '</a>'
				. '</td></tr></table>'
				. '<p style="margin:0 0 16px;font-size:13px;color:#646970;">'
				. sprintf(
					/* translators: %s: Call-to-action URL. */
					esc_html__( 'If the button does not work, copy this link into your browser: %s', 'pn-customers-manager' ),
					esc_url( $cta_url )
				) . '</p>';
		}
		return $html;
	}

	/**
	 * Wrap a fragment in the plugin's standalone HTML template
	 * (used by the wp_mail fallback; MailPN applies its own
	 * template instead, so the fragment is never double-wrapped).
	 *
	 * @param string $subject  Email subject (shown as the heading).
	 * @param string $fragment Fragment HTML from self::fragment().
	 * @return string Full HTML document.
	 */
	public static function wrap( $subject, $fragment ) {
		$site_name = get_bloginfo( 'name' );
		$home_url  = home_url( '/' );
		return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<title>' . esc_html( $subject ) . '</title></head>'
			. '<body style="margin:0;padding:0;background:#f0f0f1;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#1d2327;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f0f0f1;"><tr><td align="center" style="padding:24px 12px;">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:6px;overflow:hidden;">'
			. '<tr><td style="background:' . self::ACCENT . ';padding:20px 28px;color:#ffffff;font-size:18px;font-weight:bold;">' . esc_html( $site_name ) . '</td></tr>'
			. '<tr><td style="padding:28px;font-size:15px;line-height:1.6;">' . $fragment . '</td></tr>'
			. '<tr><td style="padding:16px 28px;background:#f6f7f7;font-size:12px;color:#646970;">'
			. sprintf(
				/* translators: 1: Site name, 2: Site URL. */
				esc_html__( 'This email was sent by %1$s (%2$s).', 'pn-customers-manager' ),
				esc_html( $site_name ),
				esc_url( $home_url )
			)
			. '</td></tr></table></td></tr></table></body></html>';
	}

	/**
	 * Plain-text equivalent of a fragment plus its CTA.
	 *
	 * @param string $fragment Fragment HTML.
	 * @param string $cta_text Button label.
	 * @param string $cta_url  CTA URL.
	 * @return string Plain text.
	 */
	public static function plain_text( $fragment, $cta_text = '', $cta_url = '' ) {
		$text = html_entity_decode( wp_strip_all_tags( str_replace( [ '</p>', '<br>', '<br/>', '<br />' ], "\n", $fragment ) ), ENT_QUOTES, 'UTF-8' );
		$text = trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
		if ( '' !== $cta_url && false === strpos( $text, $cta_url ) ) {
			$text .= "\n\n" . ( '' !== $cta_text ? $cta_text . ': ' : '' ) . $cta_url;
		}
		return $text;
	}

	/**
	 * Deliver an email to an email address.
	 *
	 * MailPN first (direct API, recipient as address); 'skipped'
	 * is honoured as handled. wp_mail() with the standalone
	 * template is the fallback when MailPN is missing or reports
	 * a hard failure.
	 *
	 * @param string $email    Recipient address.
	 * @param string $subject  Subject line.
	 * @param string $fragment Fragment HTML (see self::fragment()).
	 * @param string $type     Event key; the MailPN type becomes
	 *                         'pn_customers_manager_<type>'.
	 * @param int    $post_id  Related post ID for MailPN.
	 * @param string $cta_text CTA label (plain-text version only).
	 * @param string $cta_url  CTA URL (plain-text version only).
	 * @return bool True when handed to a mailer (or suppressed).
	 */
	public static function send_to_email( $email, $subject, $fragment, $type, $post_id = 0, $cta_text = '', $cta_url = '' ) {
		if ( ! is_email( $email ) ) {
			return false;
		}
		if ( self::is_suppressed( $email ) ) {
			return false;
		}
		$subject  = (string) apply_filters( 'pn_customers_manager_email_subject', $subject, $type );
		$fragment = (string) apply_filters( 'pn_customers_manager_email_fragment', $fragment, $type );
		if ( self::mailpn_available() ) {
			try {
				$result = ( new MAILPN_Mailing() )->mailpn_sender(
					[
						'mailpn_user_to' => $email,
						'mailpn_subject' => $subject,
						'mailpn_type'    => 'pn_customers_manager_' . sanitize_key( $type ),
						'post_id'        => absint( $post_id ),
					],
					$fragment
				);
				if ( 'skipped' === $result ) {
					return true; // Suppressed / opted out inside MailPN: respect it.
				}
				if ( $result ) {
					return true;
				}
			} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Fall through to wp_mail.
			}
		}
		return self::deliver_via_wp_mail( $email, $subject, $fragment, $cta_text, $cta_url );
	}

	/**
	 * Deliver an email to a WordPress user.
	 *
	 * With MailPN the recipient is the user ID, so MailPN applies
	 * the UsersPN notification preference, and a false/'skipped'
	 * answer is final; wp_mail() is only used when MailPN is not
	 * available at all. Used for the admin-facing notification
	 * emails (client_created / invoice_created).
	 *
	 * @param int    $user_id  Recipient user ID.
	 * @param string $subject  Subject line.
	 * @param string $fragment Fragment HTML.
	 * @param string $type     MailPN type / dedupe key.
	 * @param int    $post_id  Related post ID.
	 * @param bool   $once     Ask MailPN to send this type only once.
	 * @return bool True when handed to the mailer (not suppressed).
	 */
	public static function send_to_user( $user_id, $subject, $fragment, $type, $post_id = 0, $once = false ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return false;
		}
		if ( self::is_suppressed( $user->user_email ) ) {
			return false;
		}
		$subject  = (string) apply_filters( 'pn_customers_manager_email_subject', $subject, $type );
		$fragment = (string) apply_filters( 'pn_customers_manager_email_fragment', $fragment, $type );
		if ( self::mailpn_available() ) {
			try {
				$result = ( new MAILPN_Mailing() )->mailpn_sender(
					[
						'mailpn_user_to' => absint( $user_id ),
						'mailpn_subject' => $subject,
						'mailpn_type'    => sanitize_key( $type ),
						'post_id'        => absint( $post_id ),
						'mailpn_once'    => $once ? 1 : 0,
					],
					$fragment
				);
				return 'skipped' !== $result && false !== $result;
			} catch ( Exception $e ) {
				return false;
			}
		}
		return self::deliver_via_wp_mail( $user->user_email, $subject, $fragment );
	}

	/**
	 * Deliver a complete, already-designed HTML document (used
	 * by the monthly accounting summary, whose report is a full
	 * HTML document of its own and must not be re-wrapped in the
	 * fragment template). MailPN first with the document as the
	 * content; wp_mail() with an HTML content type as fallback,
	 * exactly as the previous sender did.
	 *
	 * @param string $email   Recipient address.
	 * @param string $subject Subject line.
	 * @param string $html    Full HTML document.
	 * @param string $type    Event key; the MailPN type becomes
	 *                        'pn_customers_manager_<type>'.
	 * @return bool True when handed to a mailer (or suppressed).
	 */
	public static function send_html( $email, $subject, $html, $type ) {
		if ( ! is_email( $email ) ) {
			return false;
		}
		if ( self::is_suppressed( $email ) ) {
			return false;
		}
		$subject = (string) apply_filters( 'pn_customers_manager_email_subject', $subject, $type );
		if ( self::mailpn_available() ) {
			try {
				$result = ( new MAILPN_Mailing() )->mailpn_sender(
					[
						'mailpn_user_to' => $email,
						'mailpn_subject' => $subject,
						'mailpn_type'    => 'pn_customers_manager_' . sanitize_key( $type ),
					],
					$html
				);
				if ( 'skipped' === $result ) {
					return true; // Suppressed / opted out inside MailPN: respect it.
				}
				if ( $result ) {
					return true;
				}
			} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Fall through to wp_mail.
			}
		}
		return (bool) wp_mail( $email, $subject, $html, [ 'Content-Type: text/html; charset=UTF-8' ] );
	}

	/**
	 * wp_mail() delivery with the standalone template (or its
	 * plain-text equivalent when HTML mail is filtered off).
	 * Public because a few call sites keep their own MailPN
	 * branch (their MailPN type predates this mailer) and only
	 * align their wp_mail() fallback with the suite template.
	 *
	 * @param string $email    Recipient address.
	 * @param string $subject  Subject line.
	 * @param string $fragment Fragment HTML.
	 * @param string $cta_text CTA label (plain-text version).
	 * @param string $cta_url  CTA URL (plain-text version).
	 * @return bool
	 */
	public static function deliver_via_wp_mail( $email, $subject, $fragment, $cta_text = '', $cta_url = '' ) {
		if ( ! apply_filters( 'pn_customers_manager_email_html', true ) ) {
			return (bool) wp_mail( $email, $subject, self::plain_text( $fragment, $cta_text, $cta_url ) );
		}
		$html_filter = static function () {
			return 'text/html';
		};
		add_filter( 'wp_mail_content_type', $html_filter );
		try {
			return (bool) wp_mail( $email, $subject, self::wrap( $subject, $fragment ) );
		} finally {
			remove_filter( 'wp_mail_content_type', $html_filter );
		}
	}

	/**
	 * First name used in greetings (falls back to display name).
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function greeting_name( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return '';
		}
		$name = trim( (string) $user->first_name );
		return '' !== $name ? $name : $user->display_name;
	}
}
