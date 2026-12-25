<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin admin area. This file also includes all of the dependencies used by the plugin, registers the activation and deactivation functions, and defines a function that starts the plugin.
 *
 * @link              padresenlanube.com/
 * @since             1.0.0
 * @package           PN_CUSTOMERS_MANAGER
 *
 * @wordpress-plugin
 * Plugin Name:       PN Customers Manager – CRM
 * Plugin URI:        https://padresenlanube.com/plugins/pn-customers-manager/
 * Description:       WordPress CRM with WhatsApp and Instagram chat, sales pipeline, quotes, invoices and WooCommerce customer history in one place.
 * Version:           1.2.321
 * Requires at least: 5.9
 * Requires PHP:      7.2
 * Author:            Padres en la Nube
 * Author URI:        https://padresenlanube.com/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       pn-customers-manager
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
	die;
}

// Load Composer autoloader (DOMPDF and other dependencies).
if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
}

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
define('PN_CUSTOMERS_MANAGER_VERSION', '1.2.321');
define('PN_CUSTOMERS_MANAGER_DB_VERSION', '1.3.8');
define('PN_CUSTOMERS_MANAGER_DIR', plugin_dir_path(__FILE__));
define('PN_CUSTOMERS_MANAGER_URL', plugin_dir_url(__FILE__));
define('PN_CUSTOMERS_MANAGER_CPTS', [
	'pn_cm_funnel' => 'Funnel',
	'pn_cm_organization' => 'Organization',
	'pn_cm_budget' => 'Budget',
	'pn_cm_invoice' => 'Invoice',
	'pn_cm_mockup_flow' => 'Mockup Flow',
]);

/**
 * Plugin role capabilities
 */
$pn_customers_manager_role_cpt_capabilities = [];

foreach (PN_CUSTOMERS_MANAGER_CPTS as $pn_customers_manager_cpt_key => $pn_customers_manager_cpt_value) {
	$pn_customers_manager_role_cpt_capabilities[$pn_customers_manager_cpt_key] = [
		'edit_post' => 'edit_' . $pn_customers_manager_cpt_key,
		// Plural primitives must differ from the singular meta-cap
		// primitives (edit_post/read_post/delete_post): sharing one
		// makes current_user_can() on the menu/generic capability
		// resolve as a meta-cap check without a post and trigger a
		// map_meta_cap _doing_it_wrong notice on admin screens.
		'edit_posts' => 'edit_' . $pn_customers_manager_cpt_key . 's',
		'create_posts' => 'edit_' . $pn_customers_manager_cpt_key . 's',
		'edit_private_posts' => 'edit_private_' . $pn_customers_manager_cpt_key,
		'edit_published_posts' => 'edit_published_' . $pn_customers_manager_cpt_key,
		'edit_others_posts' => 'edit_others_' . $pn_customers_manager_cpt_key,
		'publish_posts' => 'publish_' . $pn_customers_manager_cpt_key,

		// Post reading capabilities
		'read_post' => 'read_' . $pn_customers_manager_cpt_key,
		'read_private_posts' => 'read_private_' . $pn_customers_manager_cpt_key,

		// Post deletion capabilities
		'delete_post' => 'delete_' . $pn_customers_manager_cpt_key,
		'delete_posts' => 'delete_' . $pn_customers_manager_cpt_key . 's',
		'delete_private_posts' => 'delete_private_' . $pn_customers_manager_cpt_key,
		'delete_published_posts' => 'delete_published_' . $pn_customers_manager_cpt_key,
		'delete_others_posts' => 'delete_others_' . $pn_customers_manager_cpt_key,

		// Media capabilities
		'upload_files' => 'upload_files',

		// Taxonomy capabilities
		'manage_terms' => 'manage_' . $pn_customers_manager_cpt_key . '_category',
		'edit_terms' => 'edit_' . $pn_customers_manager_cpt_key . '_category',
		'delete_terms' => 'delete_' . $pn_customers_manager_cpt_key . '_category',
		'assign_terms' => 'assign_' . $pn_customers_manager_cpt_key . '_category',

		// Options capabilities
		'manage_options' => 'manage_' . $pn_customers_manager_cpt_key . '_options'
	];

	define('PN_CUSTOMERS_MANAGER_ROLE_' . strtoupper($pn_customers_manager_cpt_key) . '_CAPABILITIES', $pn_customers_manager_role_cpt_capabilities[$pn_customers_manager_cpt_key]);
}

/**
 * Plugin KSES allowed HTML elements and attributes
 */
$pn_customers_manager_kses = [
	// Basic text elements
	'div' => [
		'id' => [],
		'class' => [],
		'style' => [],
		'data-pn-customers-manager-popup-disable-esc' => [],
		'data-pn-customers-manager-popup-disable-overlay-close' => [],
		'data-pn_cm_organization_alt-id' => [],
		'data-pn_cm_budget-id' => [],
		'data-pn_cm_invoice-id' => [],
		'data-product-id' => [],
		'data-type' => [],
		'data-post-id' => [],
		'data-total-income' => [],
		'data-total-expense' => [],
		'data-remaining' => [],
		'data-net-result' => [],
		'data-expense-categories' => [],
		'data-category-labels' => [],
		'data-invoice-id' => [],
	],
	'section' => ['id' => [], 'class' => []],
	'article' => ['id' => [], 'class' => []],
	'aside' => ['id' => [], 'class' => []],
	'footer' => ['id' => [], 'class' => []],
	'header' => ['id' => [], 'class' => []],
	'main' => ['id' => [], 'class' => []],
	'nav' => ['id' => [], 'class' => [], 'aria-label' => []],
	'p' => ['id' => [], 'class' => [], 'style' => []],
	'span' => ['id' => [], 'class' => [], 'style' => []],
	'small' => ['id' => [], 'class' => [], 'style' => []],
	'em' => [],
	'strong' => [],
	'br' => [],

	// Headings
	'h1' => ['id' => [], 'class' => [], 'style' => []],
	'h2' => ['id' => [], 'class' => [], 'style' => []],
	'h3' => ['id' => [], 'class' => [], 'style' => []],
	'h4' => ['id' => [], 'class' => [], 'style' => []],
	'h5' => ['id' => [], 'class' => [], 'style' => []],
	'h6' => ['id' => [], 'class' => [], 'style' => []],

	// Lists
	'ul' => ['id' => [], 'class' => []],
	'ol' => ['id' => [], 'class' => []],
	'li' => [
		'id' => [],
		'class' => [],
	],

	// Links and media
	'a' => [
		'id' => [],
		'class' => [],
		'href' => [],
		'title' => [],
		'aria-label' => [],
		'target' => [],
		'data-pn-customers-manager-ajax-type' => [],
		'data-pn-customers-manager-popup-id' => [],
		'data-pn-customers-manager-copy-text' => [],
		'data-pn_cm_organization_alt-id' => [],
		'data-contact-id' => [],
		'data-org-alt-id' => [],
	],
	'img' => [
		'id' => [],
		'class' => [],
		'src' => [],
		'alt' => [],
		'title' => [],
	],
	'video' => [
		'id' => [],
		'class' => [],
		'style' => [],
		'width' => [],
		'height' => [],
		'autoplay' => [],
		'playsinline' => [],
		'muted' => [],
	],
	'i' => [
		'id' => [],
		'class' => [],
		'title' => []
	],

	// Forms and inputs
	'form' => [
		'id' => [],
		'class' => [],
		'action' => [],
		'method' => [],
	],
	'input' => [
		'name' => [],
		'id' => [],
		'class' => [],
		'type' => [],
		'checked' => [],
		'multiple' => [],
		'disabled' => [],
		'readonly' => [],
		'required' => [],
		'accept' => [],
		'value' => [],
		'placeholder' => [],
		'step' => [],
		'min' => [],
		'max' => [],
		'tabindex' => [],
		'autocomplete' => [],
		'style' => [],
		'title' => [],
		'data-pn-customers-manager-parent' => [],
		'data-pn-customers-manager-parent-option' => [],
		'data-pn-customers-manager-type' => [],
		'data-pn-customers-manager-subtype' => [],
		'data-pn-customers-manager-user-id' => [],
		'data-pn-customers-manager-post-id' => [],
		'data-pn-customers-manager-post-type' => [],
		'data-day' => [],
		'data-cpt' => [],
		'data-field' => [],
	],
	'select' => [
		'name' => [],
		'id' => [],
		'class' => [],
		'type' => [],
		'checked' => [],
		'multiple' => [],
		'disabled' => [],
		'value' => [],
		'placeholder' => [],
		'data-placeholder' => [],
		'data-pn-customers-manager-parent' => [],
		'data-pn-customers-manager-parent-option' => [],
	],
	'option' => [
		'name' => [],
		'id' => [],
		'class' => [],
		'disabled' => [],
		'selected' => [],
		'value' => [],
		'placeholder' => [],
	],
	'textarea' => [
		'name' => [],
		'id' => [],
		'class' => [],
		'type' => [],
		'multiple' => [],
		'disabled' => [],
		'value' => [],
		'placeholder' => [],
		'data-pn-customers-manager-parent' => [],
		'data-pn-customers-manager-parent-option' => [],
	],
	'label' => [
		'id' => [],
		'class' => [],
		'for' => [],
	],
	'button' => [
		'name' => [],
		'id' => [],
		'class' => [],
		'type' => [],
		'value' => [],
		'disabled' => [],
		'style' => [],
		'title' => [],
		'aria-label' => [],
		'data-pn-customers-manager-ajax-type' => [],
		'data-pn-customers-manager-id' => [],
		'data-page-id' => [],
		'data-cpt' => [],
		'data-label' => [],
		'data-popup' => [],
	],

	// Table elements
	'table' => ['id' => [], 'class' => [], 'style' => []],
	'thead' => ['id' => [], 'class' => []],
	'tbody' => ['id' => [], 'class' => []],
	'tfoot' => ['id' => [], 'class' => []],
	'tr' => ['id' => [], 'class' => [], 'style' => [], 'data-item-id' => [], 'data-invoice-type' => [], 'data-invoice-status' => [], 'data-invoice-org' => [], 'data-invoice-date' => [], 'data-file-id' => [], 'data-payment-id' => [], 'data-date' => [], 'data-concept' => [], 'data-type' => [], 'data-category' => [], 'data-recipient' => [], 'data-amount' => [], 'data-method' => [], 'data-notes' => [], 'data-visible' => []],
	'th' => ['id' => [], 'class' => [], 'style' => [], 'colspan' => [], 'rowspan' => [], 'title' => [], 'data-sort-field' => []],
	'td' => ['id' => [], 'class' => [], 'style' => [], 'colspan' => [], 'rowspan' => [], 'data-label' => []],
	'canvas' => ['id' => [], 'class' => [], 'width' => [], 'height' => []],
];

foreach (PN_CUSTOMERS_MANAGER_CPTS as $pn_customers_manager_cpt_key => $pn_customers_manager_cpt_value) {
	$pn_customers_manager_custom_data_attr = 'data-' . $pn_customers_manager_cpt_key . '-id';
	$pn_customers_manager_kses['li'][$pn_customers_manager_custom_data_attr] = [];
	$pn_customers_manager_kses['a'][$pn_customers_manager_custom_data_attr] = [];
	$pn_customers_manager_kses['tr'][$pn_customers_manager_custom_data_attr] = [];
}

// Now define the constant with the complete array
define('PN_CUSTOMERS_MANAGER_KSES', $pn_customers_manager_kses);

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/class-pn-customers-manager-activator.php
 */
function pn_customers_manager_activation_hook()
{
	require_once plugin_dir_path(__FILE__) . 'includes/class-pn-customers-manager-activator.php';
	PN_CUSTOMERS_MANAGER_Activator::pn_customers_manager_activate();

	// Clear any previous state
	delete_option('pn_customers_manager_redirecting');

	// Set transient only if it doesn't exist
	if (!get_transient('pn_customers_manager_just_activated')) {
		set_transient('pn_customers_manager_just_activated', true, 30);
	}

	// Schedule referral reminders cron
	if (!wp_next_scheduled('pn_cm_referral_reminders_cron')) {
		wp_schedule_event(time(), 'twicedaily', 'pn_cm_referral_reminders_cron');
	}

	// Schedule projections snapshot cron
	pn_customers_manager_reschedule_projections_cron();

	// Schedule recurring invoices cron
	if (!wp_next_scheduled('pn_cm_recurring_invoices_cron')) {
		wp_schedule_event(time(), 'daily', 'pn_cm_recurring_invoices_cron');
	}

	// Schedule WhatsApp message queue processing cron
	if (!wp_next_scheduled('pn_cm_whatsapp_queue_cron')) {
		wp_schedule_event(time(), 'every_five_minutes', 'pn_cm_whatsapp_queue_cron');
	}

	// Schedule activity log pruning cron
	if (!wp_next_scheduled('pn_cm_activity_log_prune_cron')) {
		wp_schedule_event(time(), 'daily', 'pn_cm_activity_log_prune_cron');
	}

	// Schedule overdue invoice payment reminders cron
	if (!wp_next_scheduled('pn_cm_invoice_payment_reminders_cron')) {
		wp_schedule_event(time(), 'daily', 'pn_cm_invoice_payment_reminders_cron');
	}

	// Schedule phase 2 automation queue + lead scoring crons
	if (!wp_next_scheduled('pn_cm_automation_queue_cron')) {
		wp_schedule_event(time() + MINUTE_IN_SECONDS, 'every_five_minutes', 'pn_cm_automation_queue_cron');
	}
	if (!wp_next_scheduled('pn_cm_lead_score_cron')) {
		wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'pn_cm_lead_score_cron');
	}
}

/**
 * (Re)schedule the projections snapshot cron with the configured frequency.
 * Reads the `pn_customers_manager_projection_frequency` option and applies it.
 * If projections are disabled, clears the scheduled cron.
 */
function pn_customers_manager_reschedule_projections_cron()
{
	$projections_enabled = get_option('pn_customers_manager_projections_enabled', 'off');

	// If projections are disabled, clear the cron and return
	if ($projections_enabled !== 'on') {
		wp_clear_scheduled_hook('pn_cm_projections_snapshot_cron');
		return;
	}

	$frequency = get_option('pn_customers_manager_projection_frequency', 'daily');
	$valid = ['hourly', 'twicedaily', 'daily', 'weekly'];
	if (!in_array($frequency, $valid, true)) {
		$frequency = 'daily';
	}

	$current = wp_get_scheduled_event('pn_cm_projections_snapshot_cron');
	if ($current && $current->schedule === $frequency) {
		return;
	}

	wp_clear_scheduled_hook('pn_cm_projections_snapshot_cron');
	wp_schedule_event(time(), $frequency, 'pn_cm_projections_snapshot_cron');
}

// Register activation hook
register_activation_hook(__FILE__, 'pn_customers_manager_activation_hook');

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/class-pn-customers-manager-ofactivator.php
 */
function pn_customers_manager_deactivation_cleanup()
{
	delete_option('pn_customers_manager_redirecting');
	wp_clear_scheduled_hook('pn_cm_referral_reminders_cron');
	wp_clear_scheduled_hook('pn_cm_projections_snapshot_cron');
	wp_clear_scheduled_hook('pn_cm_recurring_invoices_cron');
	wp_clear_scheduled_hook('pn_cm_whatsapp_queue_cron');
	wp_clear_scheduled_hook('pn_cm_activity_log_prune_cron');
	wp_clear_scheduled_hook('pn_cm_invoice_payment_reminders_cron');
	wp_clear_scheduled_hook('pn_cm_automation_queue_cron');
	wp_clear_scheduled_hook('pn_cm_lead_score_cron');
}
register_deactivation_hook(__FILE__, 'pn_customers_manager_deactivation_cleanup');

/**
 * The core plugin class that is used to define internationalization, admin-specific hooks, and public-facing site hooks.
 */
require plugin_dir_path(__FILE__) . 'includes/class-pn-customers-manager.php';

/**
 * Register custom cron schedule for WhatsApp message queue processing.
 */
add_filter('cron_schedules', function ($schedules) {
	$schedules['every_five_minutes'] = [
		'interval' => 5 * MINUTE_IN_SECONDS,
		'display'  => 'Every Five Minutes',
	];
	return $schedules;
});

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks, then kicking off the plugin from this point in the file does not affect the page life cycle.
 *
 * @since    1.0.0
 */
function pn_customers_manager_run()
{
	$plugin = new PN_CUSTOMERS_MANAGER();
	$plugin->pn_customers_manager_run();
}

// Initialize the plugin on init hook instead of plugins_loaded
add_action('init', 'pn_customers_manager_run', 0);

/**
 * AI & automation layer (PN Suite): Abilities API abilities, pn/v1 REST
 * endpoints with discovery/OpenAPI, signed customer.created webhook,
 * virtual llms.txt and the admin-only "AI integrations" settings.
 * Additive: see includes/class-pn-customers-manager-ai.php.
 */
require_once plugin_dir_path(__FILE__) . 'includes/class-pn-customers-manager-ai.php';
PN_CUSTOMERS_MANAGER_AI::register(__FILE__);

/**
 * Stripe payment links + client portal (competitor-parity phase 1):
 * payment link per budget/invoice with a signature-verified webhook that
 * marks documents as paid, and the [pn_customer_portal] shortcode.
 * Additive: see includes/class-pn-customers-manager-payments.php and
 * includes/class-pn-customers-manager-portal.php. Inactive until an
 * administrator stores a Stripe secret key.
 */
require_once plugin_dir_path(__FILE__) . 'includes/class-pn-customers-manager-payments.php';
PN_CUSTOMERS_MANAGER_Payments::register();

/**
 * Encryption at rest for the integration credentials stored by the
 * settings screen and the connectors (AI providers, messaging
 * channels, Go High Level, Zoho, Gmail/Outlook OAuth): the
 * "enc:v1:" option filters are registered for every secret option
 * name the settings class inventories (CRM-3). Registered
 * unconditionally, like the Payments and AI secrets, so reads and
 * writes are transparent in every context. The settings class is
 * required here directly (it is otherwise loaded later, from the
 * main class constructor on init; require_once keeps that a no-op).
 */
require_once plugin_dir_path(__FILE__) . 'includes/class-pn-customers-manager-settings.php';
PN_CUSTOMERS_MANAGER_Settings::register_secret_filters();
require_once plugin_dir_path(__FILE__) . 'includes/class-pn-customers-manager-portal.php';
PN_CUSTOMERS_MANAGER_Portal::register();

/**
 * Hide developer-only admin links (devtools / OpenSpecs / API reference)
 * in production. They make no sense for site administrators and should
 * not ship visible; with WP_DEBUG enabled they stay available for
 * development. Defensive: matches by slug/title, so it also covers
 * menus registered by newer/older builds of this plugin.
 */
if (!function_exists('pn_customers_manager_hide_ofv_admin_links')) {
    function pn_customers_manager_hide_ofv_admin_links() {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            return;
        }
        global $submenu;
        if (!is_array($submenu)) {
            return;
        }
        $needles = array('openspecs', 'open-specs', 'devtools', 'api-reference', 'api reference');
        foreach ($submenu as $parent => $items) {
            if (!is_array($items)) {
                continue;
            }
            foreach ($items as $item) {
                $title = isset($item[0]) ? wp_strip_all_tags((string) $item[0]) : '';
                $slug = isset($item[2]) ? (string) $item[2] : '';
                $haystack = strtolower($title . ' ' . $slug);
                foreach ($needles as $needle) {
                    if (false !== strpos($haystack, $needle)) {
                        remove_submenu_page($parent, $slug);
                        break;
                    }
                }
            }
        }
    }
    add_action('admin_menu', 'pn_customers_manager_hide_ofv_admin_links', 999);

    function pn_customers_manager_hide_ofv_plugin_links($links) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            return $links;
        }
        $needles = array('openspecs', 'open-specs', 'devtools', 'api-reference', 'api reference');
        foreach ((array) $links as $key => $link) {
            $haystack = strtolower((string) $key . ' ' . (string) $link);
            foreach ($needles as $needle) {
                if (false !== strpos($haystack, $needle)) {
                    unset($links[$key]);
                    break;
                }
            }
        }
        return $links;
    }
    add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'pn_customers_manager_hide_ofv_plugin_links');
    add_filter('plugin_row_meta', function ($links, $file) {
        if (plugin_basename(__FILE__) !== $file) {
            return $links;
        }
        return pn_customers_manager_hide_ofv_plugin_links($links);
    }, 10, 2);
}

/**
 * Phase 2 (competitor parity): shared CRM + MailPN automation engine
 * (pn_automation_trigger contract), pipeline kanban with weighted
 * forecast, activity lead scoring and assisted duplicate merge.
 * Additive: see includes/class-pn-customers-manager-phase2.php.
 */
$pn_cm_phase2_file = plugin_dir_path(__FILE__) . 'includes/class-pn-customers-manager-phase2.php';
if (file_exists($pn_cm_phase2_file)) {
  require_once $pn_cm_phase2_file;
  PN_CUSTOMERS_MANAGER_Phase2::register();
}

/**
 * Transactional email delivery for this plugin's own emails
 * (HTML template, MailPN when active, wp_mail() otherwise).
 * Additive: see includes/class-pn-customers-manager-mailer.php.
 */
require_once plugin_dir_path(__FILE__) . 'includes/class-pn-customers-manager-mailer.php';

/**
 * Suite notification events (pn_notification_catalog /
 * pn_notification_event): client_created and invoice_created.
 * Additive: see includes/class-pn-customers-manager-notifications.php.
 * The events still fire for the in-app and messaging channels;
 * since 1.2.279 this plugin sends the email copy itself through
 * PN_CUSTOMERS_MANAGER_Mailer and removes the central queue's
 * 'email' channel for its own events, so no plain-text duplicate
 * is sent.
 */
require_once plugin_dir_path(__FILE__) . 'includes/class-pn-customers-manager-notifications.php';
PN_CUSTOMERS_MANAGER_Notifications::register();
