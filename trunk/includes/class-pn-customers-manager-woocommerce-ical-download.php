<?php
/**
 * iCalendar Download Handler
 *
 * Handles iCalendar file downloads
 *
 * @link       padresenlanube.com/
 * @since      1.1.75
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 * @author     Padres en la Nube
 */

if (!defined('ABSPATH')) exit;

class PN_CUSTOMERS_MANAGER_WooCommerce_iCal_Download {

	public function __construct() {
		add_action('init', [$this, 'handle_download']);
	}

	public function handle_download() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public iCal download URL; no state change; inputs sanitized below.
		if (isset($_GET['pn_cm_ical'])) {
			header('Content-Type: text/calendar; charset=utf-8');
			header('Content-Disposition: attachment; filename=invite.ics');

			$ics = new PN_CUSTOMERS_MANAGER_ICS(array(
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'location'    => isset($_GET['location']) ? sanitize_text_field(wp_unslash($_GET['location'])) : '',
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'description' => isset($_GET['description']) ? sanitize_text_field(wp_unslash($_GET['description'])) : '',
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'dtstart'     => isset($_GET['date_start']) ? sanitize_text_field(wp_unslash($_GET['date_start'])) : '',
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'dtend'       => isset($_GET['date_end']) ? sanitize_text_field(wp_unslash($_GET['date_end'])) : '',
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'summary'     => isset($_GET['summary']) ? sanitize_text_field(wp_unslash($_GET['summary'])) : '',
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'url'         => isset($_GET['url']) ? esc_url_raw(wp_unslash($_GET['url'])) : ''
			));

			echo $ics->to_string(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ICS calendar data output with Content-Type: text/calendar header; inputs are sanitized above.
			exit;
		}
	}
}
