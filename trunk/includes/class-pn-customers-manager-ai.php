<?php
/**
 * AI & automation layer (PN Suite AI layer).
 *
 * Additive integration surface for AI agents and automations, following the
 * shared PN Suite design (pn-suite-ai-layer.md):
 *
 * - WordPress Abilities API abilities (WordPress 6.9+, guarded by
 *   function_exists): pn/customers-search, pn/customer-create and
 *   pn/invoice-list, in the shared "pn-suite" category.
 * - REST namespace pn/v1 reusing the same execute callbacks, plus the
 *   suite discovery index (GET /wp-json/pn/v1/abilities) and a generated
 *   OpenAPI 3.0 document (GET /wp-json/pn/v1/openapi.json). Discovery
 *   registration is idempotent: if another PN plugin already registered
 *   those routes, this plugin does not register them again. Every PN
 *   plugin feeds the shared index through the "pn_ai_abilities" filter.
 * - Signed outgoing webhook for customer.created (HMAC SHA-256,
 *   X-PN-Signature header, versioned payload).
 * - Virtual /llms.txt (disableable), fed by the shared
 *   "pn_ai_llms_sections" filter so one document can describe the suite.
 * - Admin-only "AI integrations" settings (master switch, public
 *   discovery toggle, llms.txt toggle, webhook URL + secret).
 *
 * Security model: no personal data is ever exposed to anonymous callers.
 * Customer/invoice data always requires an authenticated user (WordPress
 * Application Passwords are the documented auth method) holding the same
 * capability the admin screens require. Only the discovery index, the
 * OpenAPI document (schemas only) and llms.txt are public-safe, and each
 * can be switched off. The webhook secret is stored encrypted with the
 * suite "enc:v1:" pattern (sodium secretbox, key derived from the
 * wp-config.php salts, same scheme as MailPN/UsersPN), is masked in the
 * UI and is never included in the settings export (the export only walks
 * the options registry in PN_CUSTOMERS_MANAGER_Settings, which does not
 * contain these options).
 *
 * This file is intentionally self-contained: it only reads existing
 * models (PN_CUSTOMERS_MANAGER_Clients::get_clients(), invoice post meta)
 * and mirrors the client-creation semantics of
 * PN_CUSTOMERS_MANAGER_Clients::ajax_add_client() without modifying it.
 *
 * @link       padresenlanube.com/
 * @since      1.2.217
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 */
class PN_CUSTOMERS_MANAGER_AI {

  const OPTION_ENABLED        = 'pn_customers_manager_ai_enabled';
  const OPTION_PUBLIC_READ    = 'pn_customers_manager_ai_public_read';
  const OPTION_LLMS           = 'pn_customers_manager_ai_llms_enabled';
  const OPTION_WEBHOOK_URL    = 'pn_customers_manager_ai_webhook_url';
  const OPTION_WEBHOOK_SECRET = 'pn_customers_manager_ai_webhook_secret';

  const SECRET_PREFIX = 'enc:v1:';

  /** @var bool Whether the abilities have been registered this request. */
  private static $abilities_registered = false;
  private static $category_registered = false;

  /** @var int[] User IDs queued for a customer.created webhook at shutdown. */
  private static $webhook_queue = [];

  /**
   * Register all hooks. Called once from the main plugin file.
   *
   * @param string $plugin_file Main plugin file path (for activation hooks).
   */
  public static function register( $plugin_file = '' ) {
    // Transparent encryption of the webhook secret at rest. Registered
    // unconditionally so the settings screen can always read/write it,
    // even while the AI layer is switched off.
    add_filter( 'pre_update_option_' . self::OPTION_WEBHOOK_SECRET, [ __CLASS__, 'filter_encrypt_secret' ], 10, 3 );
    add_filter( 'pre_add_option_' . self::OPTION_WEBHOOK_SECRET, [ __CLASS__, 'filter_encrypt_secret_new' ], 10, 2 );
    add_filter( 'option_' . self::OPTION_WEBHOOK_SECRET, [ __CLASS__, 'filter_decrypt_secret' ] );

    // Abilities API (WordPress 6.9+). Registration must happen only on
    // the dedicated hooks: registering on 'init' runs before
    // wp_abilities_api_init and triggers "registered too early" notices
    // (which also dirty REST JSON responses). On WordPress versions
    // without the Abilities API these hooks never fire and the pn/v1
    // REST discovery/OpenAPI/llms.txt paths keep working.
    add_action( 'wp_abilities_api_categories_init', [ __CLASS__, 'register_ability_category' ] );
    add_action( 'wp_abilities_api_init', [ __CLASS__, 'register_abilities' ] );

    // REST routes. Priority 20 so the shared discovery routes can detect
    // a registration made by another PN plugin at the default priority.
    add_action( 'rest_api_init', [ __CLASS__, 'register_rest_routes' ], 20 );

    // Shared suite filters: discovery index + llms.txt sections.
    add_filter( 'pn_ai_abilities', [ __CLASS__, 'filter_pn_ai_abilities' ] );
    add_filter( 'pn_ai_llms_sections', [ __CLASS__, 'filter_pn_ai_llms_sections' ] );

    // Virtual /llms.txt.
    add_action( 'init', [ __CLASS__, 'register_llms_rewrite' ] );
    add_filter( 'query_vars', [ __CLASS__, 'filter_query_vars' ] );
    add_action( 'template_redirect', [ __CLASS__, 'serve_llms_txt' ], 1 );

    // Signed outgoing webhook. The stage meta is what turns a WordPress
    // user into a CRM customer (see Clients::ajax_add_client()), so its
    // first addition is the customer.created moment, whichever screen,
    // sync or API created the customer. Sending is deferred to shutdown
    // so phone/company/organization meta written later in the same
    // request is included in the payload.
    add_action( 'added_user_meta', [ __CLASS__, 'queue_customer_created_webhook' ], 10, 4 );
    add_action( 'shutdown', [ __CLASS__, 'flush_customer_created_webhooks' ] );

    // Admin settings screen (administrators only).
    add_action( 'admin_menu', [ __CLASS__, 'register_settings_page' ], 20 );
    add_action( 'admin_post_pn_cm_ai_save_settings', [ __CLASS__, 'handle_save_settings' ] );

    if ( '' !== $plugin_file ) {
      register_activation_hook( $plugin_file, [ __CLASS__, 'activate' ] );
      register_deactivation_hook( $plugin_file, [ __CLASS__, 'deactivate' ] );
    }
  }

  /**
   * Activation: make sure the llms.txt rewrite rule is stored.
   */
  public static function activate() {
    self::register_llms_rewrite();
    flush_rewrite_rules( false );
  }

  /**
   * Deactivation: drop the llms.txt rewrite rule again.
   */
  public static function deactivate() {
    flush_rewrite_rules( false );
  }

  // ── Settings helpers ────────────────────────────────────────────────

  /**
   * Master switch for this plugin's AI integrations (default on).
   *
   * @return bool
   */
  public static function is_enabled() {
    return 'off' !== get_option( self::OPTION_ENABLED, 'on' );
  }

  /**
   * Whether the public-safe discovery index/OpenAPI may be read without
   * authentication (default on). Schemas only, never personal data.
   *
   * @return bool
   */
  public static function public_read_enabled() {
    return 'off' !== get_option( self::OPTION_PUBLIC_READ, 'on' );
  }

  /**
   * Whether the virtual /llms.txt is served (default on).
   *
   * @return bool
   */
  public static function llms_enabled() {
    return self::is_enabled() && 'off' !== get_option( self::OPTION_LLMS, 'on' );
  }

  // ── Permissions ─────────────────────────────────────────────────────
  //
  // The same capabilities the admin screens require:
  // - Customers (read/create): pn_cm_manage_crm (CRM manager role) or
  //   manage_options, exactly like the Clients dashboard AJAX actions.
  // - Invoices (accounting): edit_pn_cm_invoice (granted to the CRM
  //   manager and administrator roles on activation) or manage_options.
  // Never nopriv for personal data.

  /**
   * @return bool
   */
  public static function can_manage_customers() {
    return is_user_logged_in()
      && ( current_user_can( 'pn_cm_manage_crm' ) || current_user_can( 'manage_options' ) );
  }

  /**
   * @return bool
   */
  public static function can_read_invoices() {
    return is_user_logged_in()
      && ( current_user_can( 'edit_pn_cm_invoice' ) || current_user_can( 'manage_options' ) );
  }

  /**
   * Permission result for REST callbacks: true, or a WP_Error with a
   * 401 (not authenticated) / 403 (authenticated, lacking capability,
   * or AI integrations disabled) status.
   *
   * @param bool $allowed Capability check result.
   * @return bool|WP_Error
   */
  private static function permission_result( $allowed ) {
    if ( ! self::is_enabled() ) {
      return new WP_Error(
        'pn_cm_ai_disabled',
        __( 'AI integrations are disabled for PN Customers Manager.', 'pn-customers-manager' ),
        [ 'status' => 403 ]
      );
    }
    if ( $allowed ) {
      return true;
    }
    if ( ! is_user_logged_in() ) {
      return new WP_Error(
        'pn_cm_ai_unauthorized',
        __( 'Authentication is required. Use a WordPress Application Password for a user with the required capability.', 'pn-customers-manager' ),
        [ 'status' => 401 ]
      );
    }
    return new WP_Error(
      'pn_cm_ai_forbidden',
      __( 'Your user does not have the capability required for this PN Customers Manager action.', 'pn-customers-manager' ),
      [ 'status' => 403 ]
    );
  }

  /**
   * @return bool|WP_Error
   */
  public static function rest_permission_customers() {
    return self::permission_result( self::can_manage_customers() );
  }

  /**
   * @return bool|WP_Error
   */
  public static function rest_permission_invoices() {
    return self::permission_result( self::can_read_invoices() );
  }

  /**
   * Discovery index / OpenAPI: public-safe (schemas only) while public
   * read is on; otherwise restricted to CRM managers/administrators.
   * This is suite-level discovery, so it stays available to list other
   * PN plugins even when this plugin's master switch is off.
   *
   * @return bool|WP_Error
   */
  public static function rest_permission_discovery() {
    if ( self::public_read_enabled() || self::can_manage_customers() ) {
      return true;
    }
    if ( ! is_user_logged_in() ) {
      return new WP_Error(
        'pn_cm_ai_unauthorized',
        __( 'Authentication is required to read the PN abilities index on this site.', 'pn-customers-manager' ),
        [ 'status' => 401 ]
      );
    }
    return new WP_Error(
      'pn_cm_ai_forbidden',
      __( 'Your user does not have the capability required to read the PN abilities index.', 'pn-customers-manager' ),
      [ 'status' => 403 ]
    );
  }

  // ── Ability definitions (single source for Abilities API, REST,
  //    discovery index and OpenAPI) ────────────────────────────────────

  /**
   * Definitions of this plugin's abilities.
   *
   * @return array<string,array> Keyed by ability id.
   */
  public static function ability_definitions() {
    $stages = [];
    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
      $stages = PN_CUSTOMERS_MANAGER_Clients::get_stages();
    }
    $stage_hint = ! empty( $stages )
      ? sprintf(
          /* translators: %s: comma-separated list of configured CRM stages. */
          __( 'Configured stages on this site: %s.', 'pn-customers-manager' ),
          implode( ', ', $stages )
        )
      : '';

    $customer_item = [
      'type'                 => 'object',
      'additionalProperties' => false,
      'properties'           => [
        'id'            => [ 'type' => 'integer', 'description' => __( 'WordPress user ID of the customer.', 'pn-customers-manager' ) ],
        'type'          => [ 'type' => 'string', 'enum' => [ 'user' ], 'description' => __( 'Record type. Customers are WordPress users flagged with a CRM stage.', 'pn-customers-manager' ) ],
        'name'          => [ 'type' => 'string', 'description' => __( 'Display name.', 'pn-customers-manager' ) ],
        'email'         => [ 'type' => 'string', 'format' => 'email', 'description' => __( 'Email address.', 'pn-customers-manager' ) ],
        'phone'         => [ 'type' => 'string', 'description' => __( 'Phone number, empty when unknown.', 'pn-customers-manager' ) ],
        'company'       => [ 'type' => 'string', 'description' => __( 'Billing company, empty when unknown.', 'pn-customers-manager' ) ],
        'stage'         => [ 'type' => 'string', 'description' => __( 'Current CRM pipeline stage.', 'pn-customers-manager' ) ],
        'source'        => [ 'type' => 'string', 'description' => __( 'Where the customer came from, e.g. manual, ghl, zoho, whatsapp or ai.', 'pn-customers-manager' ) ],
        'country'       => [ 'type' => 'string', 'description' => __( 'Two-letter billing country code, empty when unknown.', 'pn-customers-manager' ) ],
        'registered_at' => [ 'type' => 'string', 'description' => __( 'When the user account was registered (site timezone, Y-m-d H:i:s).', 'pn-customers-manager' ) ],
      ],
      'required'             => [ 'id', 'type', 'name', 'email', 'phone', 'company', 'stage', 'source', 'country', 'registered_at' ],
    ];

    return [
      'pn/customers-search' => [
        'label'               => __( 'Search CRM customers', 'pn-customers-manager' ),
        'description'         => __( 'Search and list CRM customers (leads/clients) in PN Customers Manager. Use this to find a customer by name, email or login before acting on them, or to list customers in a pipeline stage. Read-only: it never changes data. Returns a paginated list with id, name, email, phone, company, stage and source, plus the total count. Contains personal data, so it requires an authenticated user with the CRM capability (pn_cm_manage_crm or administrator), e.g. via an Application Password.', 'pn-customers-manager' ),
        'rest_route'          => '/pn/v1/customers',
        'rest_method'         => 'GET',
        'permission'          => 'pn_cm_manage_crm or manage_options (authenticated)',
        'readonly'            => true,
        'permission_callback' => [ __CLASS__, 'ability_permission_customers' ],
        'execute_callback'    => [ __CLASS__, 'execute_customers_search' ],
        'input_schema'        => [
          'type'                 => 'object',
          'additionalProperties' => false,
          'properties'           => [
            'search'   => [ 'type' => 'string', 'description' => __( 'Free-text search matched against display name, email and login. Omit to list all customers.', 'pn-customers-manager' ) ],
            'stage'    => [ 'type' => 'string', 'description' => trim( __( 'Only customers in this exact CRM pipeline stage.', 'pn-customers-manager' ) . ' ' . $stage_hint ) ],
            'source'   => [ 'type' => 'string', 'description' => __( 'Only customers from this source, e.g. manual, ghl, zoho, whatsapp or ai.', 'pn-customers-manager' ) ],
            'page'     => [ 'type' => 'integer', 'minimum' => 1, 'default' => 1, 'description' => __( 'Page number, starting at 1.', 'pn-customers-manager' ) ],
            'per_page' => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20, 'description' => __( 'Customers per page (1-100).', 'pn-customers-manager' ) ],
            'orderby'  => [ 'type' => 'string', 'enum' => [ 'name', 'date', 'email', 'company', 'source' ], 'default' => 'name', 'description' => __( 'Sort field.', 'pn-customers-manager' ) ],
            'order'    => [ 'type' => 'string', 'enum' => [ 'ASC', 'DESC' ], 'default' => 'ASC', 'description' => __( 'Sort direction.', 'pn-customers-manager' ) ],
          ],
        ],
        'output_schema'       => [
          'type'                 => 'object',
          'additionalProperties' => false,
          'properties'           => [
            'customers'   => [ 'type' => 'array', 'items' => $customer_item, 'description' => __( 'Customers on this page.', 'pn-customers-manager' ) ],
            'total'       => [ 'type' => 'integer', 'description' => __( 'Total customers matching the filters.', 'pn-customers-manager' ) ],
            'total_pages' => [ 'type' => 'integer', 'description' => __( 'Total number of pages.', 'pn-customers-manager' ) ],
            'page'        => [ 'type' => 'integer', 'description' => __( 'Current page.', 'pn-customers-manager' ) ],
            'per_page'    => [ 'type' => 'integer', 'description' => __( 'Customers per page.', 'pn-customers-manager' ) ],
          ],
          'required'             => [ 'customers', 'total', 'total_pages', 'page', 'per_page' ],
        ],
      ],

      'pn/customer-create' => [
        'label'               => __( 'Create CRM customer', 'pn-customers-manager' ),
        'description'         => __( 'Create a customer (lead/client) in the PN Customers Manager CRM, or link an existing WordPress user with that email as a customer. Use this when a new lead should enter the CRM pipeline. Side effects: creates a WordPress user with the Client - PN role and a random password (no email is sent and the password is never returned), sets the CRM stage/source/phone/company, and creates or reuses an organization record when a company is given. If the email already belongs to a CRM customer, nothing is changed and already_customer is true, so retries are safe. A signed customer.created webhook is sent when a webhook URL is configured. It does not start a WhatsApp conversation. Requires an authenticated user with the CRM capability (pn_cm_manage_crm or administrator), e.g. via an Application Password. Check pn/customers-search first to avoid duplicates.', 'pn-customers-manager' ),
        'rest_route'          => '/pn/v1/customers',
        'rest_method'         => 'POST',
        'permission'          => 'pn_cm_manage_crm or manage_options (authenticated)',
        'readonly'            => false,
        'permission_callback' => [ __CLASS__, 'ability_permission_customers' ],
        'execute_callback'    => [ __CLASS__, 'execute_customer_create' ],
        'input_schema'        => [
          'type'                 => 'object',
          'additionalProperties' => false,
          'properties'           => [
            'first_name' => [ 'type' => 'string', 'minLength' => 1, 'description' => __( 'Customer first name (required).', 'pn-customers-manager' ) ],
            'last_name'  => [ 'type' => 'string', 'description' => __( 'Customer last name.', 'pn-customers-manager' ) ],
            'email'      => [ 'type' => 'string', 'format' => 'email', 'description' => __( 'Customer email address (required). Used to detect an existing user/customer.', 'pn-customers-manager' ) ],
            'phone'      => [ 'type' => 'string', 'description' => __( 'Phone number, ideally in international format (e.g. +34600123456).', 'pn-customers-manager' ) ],
            'company'    => [ 'type' => 'string', 'description' => __( 'Company name. When given, an organization record is created or reused and linked to the customer.', 'pn-customers-manager' ) ],
            'stage'      => [ 'type' => 'string', 'description' => trim( __( 'Initial CRM pipeline stage. Omit for the site default stage; an unknown stage is rejected with the list of valid stages.', 'pn-customers-manager' ) . ' ' . $stage_hint ) ],
          ],
          'required'             => [ 'first_name', 'email' ],
        ],
        'output_schema'       => [
          'type'                 => 'object',
          'additionalProperties' => false,
          'properties'           => [
            'id'               => [ 'type' => 'integer', 'description' => __( 'WordPress user ID of the customer.', 'pn-customers-manager' ) ],
            'name'             => [ 'type' => 'string', 'description' => __( 'Display name.', 'pn-customers-manager' ) ],
            'email'            => [ 'type' => 'string', 'format' => 'email', 'description' => __( 'Email address.', 'pn-customers-manager' ) ],
            'phone'            => [ 'type' => 'string', 'description' => __( 'Phone number, empty when not provided.', 'pn-customers-manager' ) ],
            'company'          => [ 'type' => 'string', 'description' => __( 'Company name, empty when not provided.', 'pn-customers-manager' ) ],
            'stage'            => [ 'type' => 'string', 'description' => __( 'CRM pipeline stage after the call.', 'pn-customers-manager' ) ],
            'source'           => [ 'type' => 'string', 'description' => __( 'Customer source (ai for customers created through this ability).', 'pn-customers-manager' ) ],
            'organization_id'  => [ 'type' => 'integer', 'description' => __( 'Linked organization post ID, or 0 when there is none.', 'pn-customers-manager' ) ],
            'created'          => [ 'type' => 'boolean', 'description' => __( 'True when a new WordPress user was created by this call.', 'pn-customers-manager' ) ],
            'existing_user'    => [ 'type' => 'boolean', 'description' => __( 'True when an existing WordPress user was linked as a customer.', 'pn-customers-manager' ) ],
            'already_customer' => [ 'type' => 'boolean', 'description' => __( 'True when the email already belonged to a CRM customer and nothing was changed.', 'pn-customers-manager' ) ],
            'warnings'         => [ 'type' => 'array', 'items' => [ 'type' => 'string' ], 'description' => __( 'Non-fatal problems, e.g. the organization could not be created although the customer was saved.', 'pn-customers-manager' ) ],
          ],
          'required'             => [ 'id', 'name', 'email', 'phone', 'company', 'stage', 'source', 'organization_id', 'created', 'existing_user', 'already_customer', 'warnings' ],
        ],
      ],

      'pn/invoice-list' => [
        'label'               => __( 'List invoices', 'pn-customers-manager' ),
        'description'         => __( 'List income and expense invoices from PN Customers Manager accounting, newest first. Use this to answer questions about outstanding (sent), paid, draft or cancelled invoices, totals and due dates, optionally filtered by status, type, client or invoice-date range. Read-only: it never changes data and never returns invoice PDFs, public sharing links or payment details. Amounts are plain numbers in the site accounting currency. Contains financial and personal data, so it requires an authenticated user with the accounting capability (edit_pn_cm_invoice or administrator), e.g. via an Application Password.', 'pn-customers-manager' ),
        'rest_route'          => '/pn/v1/invoices',
        'rest_method'         => 'GET',
        'permission'          => 'edit_pn_cm_invoice or manage_options (authenticated)',
        'readonly'            => true,
        'permission_callback' => [ __CLASS__, 'ability_permission_invoices' ],
        'execute_callback'    => [ __CLASS__, 'execute_invoice_list' ],
        'input_schema'        => [
          'type'                 => 'object',
          'additionalProperties' => false,
          'properties'           => [
            'status'    => [ 'type' => 'string', 'enum' => [ 'draft', 'sent', 'paid', 'cancelled' ], 'description' => __( 'Only invoices with this status. Sent means issued and awaiting payment.', 'pn-customers-manager' ) ],
            'type'      => [ 'type' => 'string', 'enum' => [ 'income', 'expense' ], 'description' => __( 'Only income invoices or only expense invoices.', 'pn-customers-manager' ) ],
            'client'    => [ 'type' => 'string', 'pattern' => '^(org_|user_)?[0-9]+$', 'description' => __( 'Only invoices for this client: org_<organization_id>, user_<user_id>, or a plain organization ID.', 'pn-customers-manager' ) ],
            'date_from' => [ 'type' => 'string', 'format' => 'date', 'description' => __( 'Only invoices dated on or after this date (YYYY-MM-DD).', 'pn-customers-manager' ) ],
            'date_to'   => [ 'type' => 'string', 'format' => 'date', 'description' => __( 'Only invoices dated on or before this date (YYYY-MM-DD).', 'pn-customers-manager' ) ],
            'search'    => [ 'type' => 'string', 'description' => __( 'Free-text search matched against the invoice title.', 'pn-customers-manager' ) ],
            'page'      => [ 'type' => 'integer', 'minimum' => 1, 'default' => 1, 'description' => __( 'Page number, starting at 1.', 'pn-customers-manager' ) ],
            'per_page'  => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20, 'description' => __( 'Invoices per page (1-100).', 'pn-customers-manager' ) ],
            'order'     => [ 'type' => 'string', 'enum' => [ 'ASC', 'DESC' ], 'default' => 'DESC', 'description' => __( 'Sort direction by invoice creation date (DESC = newest first).', 'pn-customers-manager' ) ],
          ],
        ],
        'output_schema'       => [
          'type'                 => 'object',
          'additionalProperties' => false,
          'properties'           => [
            'invoices'    => [
              'type'        => 'array',
              'description' => __( 'Invoices on this page.', 'pn-customers-manager' ),
              'items'       => [
                'type'                 => 'object',
                'additionalProperties' => false,
                'properties'           => [
                  'id'              => [ 'type' => 'integer', 'description' => __( 'Invoice post ID.', 'pn-customers-manager' ) ],
                  'number'          => [ 'type' => 'string', 'description' => __( 'Invoice number (income) or supplier invoice number (expense); empty when unset.', 'pn-customers-manager' ) ],
                  'title'           => [ 'type' => 'string', 'description' => __( 'Invoice title.', 'pn-customers-manager' ) ],
                  'type'            => [ 'type' => 'string', 'enum' => [ 'income', 'expense' ], 'description' => __( 'Income or expense invoice.', 'pn-customers-manager' ) ],
                  'status'          => [ 'type' => 'string', 'description' => __( 'draft, sent, paid or cancelled (empty on legacy invoices without a status).', 'pn-customers-manager' ) ],
                  'client'          => [
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'description'          => __( 'Client the invoice belongs to; id 0 and empty name when unassigned.', 'pn-customers-manager' ),
                    'properties'           => [
                      'type' => [ 'type' => 'string', 'enum' => [ 'organization', 'user', '' ], 'description' => __( 'organization, user, or empty when unassigned.', 'pn-customers-manager' ) ],
                      'id'   => [ 'type' => 'integer', 'description' => __( 'Organization post ID or user ID.', 'pn-customers-manager' ) ],
                      'name' => [ 'type' => 'string', 'description' => __( 'Client display name.', 'pn-customers-manager' ) ],
                    ],
                    'required'             => [ 'type', 'id', 'name' ],
                  ],
                  'date'            => [ 'type' => 'string', 'description' => __( 'Invoice date (YYYY-MM-DD), empty when unset.', 'pn-customers-manager' ) ],
                  'due_date'        => [ 'type' => 'string', 'description' => __( 'Due date (YYYY-MM-DD), empty when unset.', 'pn-customers-manager' ) ],
                  'paid_at'         => [ 'type' => 'string', 'description' => __( 'When it was marked paid, empty when not paid.', 'pn-customers-manager' ) ],
                  'category'        => [ 'type' => 'string', 'description' => __( 'Expense category, empty for income invoices.', 'pn-customers-manager' ) ],
                  'subtotal'        => [ 'type' => 'number', 'description' => __( 'Subtotal before discount and tax.', 'pn-customers-manager' ) ],
                  'discount_amount' => [ 'type' => 'number', 'description' => __( 'Discount amount.', 'pn-customers-manager' ) ],
                  'tax_amount'      => [ 'type' => 'number', 'description' => __( 'Tax (VAT) amount.', 'pn-customers-manager' ) ],
                  'irpf_amount'     => [ 'type' => 'number', 'description' => __( 'IRPF withholding amount.', 'pn-customers-manager' ) ],
                  'total'           => [ 'type' => 'number', 'description' => __( 'Invoice total.', 'pn-customers-manager' ) ],
                  'currency'        => [ 'type' => 'string', 'description' => __( 'Accounting currency code (site-wide setting).', 'pn-customers-manager' ) ],
                ],
                'required'             => [ 'id', 'number', 'title', 'type', 'status', 'client', 'date', 'due_date', 'paid_at', 'category', 'subtotal', 'discount_amount', 'tax_amount', 'irpf_amount', 'total', 'currency' ],
              ],
            ],
            'total'       => [ 'type' => 'integer', 'description' => __( 'Total invoices matching the filters.', 'pn-customers-manager' ) ],
            'total_pages' => [ 'type' => 'integer', 'description' => __( 'Total number of pages.', 'pn-customers-manager' ) ],
            'page'        => [ 'type' => 'integer', 'description' => __( 'Current page.', 'pn-customers-manager' ) ],
            'per_page'    => [ 'type' => 'integer', 'description' => __( 'Invoices per page.', 'pn-customers-manager' ) ],
          ],
          'required'             => [ 'invoices', 'total', 'total_pages', 'page', 'per_page' ],
        ],
      ],
    ];
  }

  /**
   * @return bool
   */
  public static function ability_permission_customers() {
    return self::is_enabled() && self::can_manage_customers();
  }

  /**
   * @return bool
   */
  public static function ability_permission_invoices() {
    return self::is_enabled() && self::can_read_invoices();
  }

  /**
   * Register the shared pn-suite ability category. Runs only on
   * wp_abilities_api_categories_init; another PN plugin may have
   * registered it first, which is detected without notices.
   */
  public static function register_ability_category() {
    if ( self::$category_registered || ! self::is_enabled() || ! function_exists( 'wp_register_ability_category' ) ) {
      return;
    }
    if ( ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( 'pn-suite' ) )
      || ( function_exists( 'wp_get_ability_category' ) && wp_get_ability_category( 'pn-suite' ) ) ) {
      self::$category_registered = true;
      return;
    }
    $result = wp_register_ability_category( 'pn-suite', [
      'label'       => __( 'PN Suite', 'pn-customers-manager' ),
      'description' => __( 'Abilities provided by the PN suite of plugins (CRM, MailPN, UsersPN, Tasks, Cookies, Learning).', 'pn-customers-manager' ),
    ] );
    if ( ! is_wp_error( $result ) ) {
      self::$category_registered = true;
    }
  }

  /**
   * Register the abilities with the WordPress Abilities API when it is
   * available (WordPress 6.9+). Safe to call more than once.
   */
  public static function register_abilities() {
    if ( self::$abilities_registered || ! self::is_enabled() ) {
      return;
    }
    if ( ! function_exists( 'wp_register_ability' ) ) {
      return;
    }

    $all_registered = true;
    foreach ( self::ability_definitions() as $id => $definition ) {
      if ( ( function_exists( 'wp_has_ability' ) && wp_has_ability( $id ) )
        || ( function_exists( 'wp_get_ability' ) && wp_get_ability( $id ) ) ) {
        continue;
      }
      $result = wp_register_ability( $id, [
        'label'               => $definition['label'],
        'description'         => $definition['description'],
        'category'            => 'pn-suite',
        'input_schema'        => $definition['input_schema'],
        'output_schema'       => $definition['output_schema'],
        'execute_callback'    => $definition['execute_callback'],
        'permission_callback' => $definition['permission_callback'],
        'meta'                => [
          'show_in_rest' => true,
          'annotations'  => [
            'readonly'    => (bool) $definition['readonly'],
            'destructive' => false,
            'idempotent'  => (bool) $definition['readonly'],
          ],
        ],
      ] );
      if ( is_wp_error( $result ) ) {
        // Do not mark as registered on failure, so a later legitimate
        // registration is never blocked by an earlier WP_Error.
        $all_registered = false;
      }
    }

    self::$abilities_registered = $all_registered;
  }

  // ── Execute callbacks (shared by Abilities API and REST) ────────────

  /**
   * Normalize pagination input.
   *
   * @param array $input Raw input.
   * @return array{page:int,per_page:int}
   */
  private static function pagination( $input ) {
    $page     = isset( $input['page'] ) ? (int) $input['page'] : 1;
    $per_page = isset( $input['per_page'] ) ? (int) $input['per_page'] : 20;
    return [
      'page'     => max( 1, $page ),
      'per_page' => max( 1, min( 100, $per_page ) ),
    ];
  }


  /**
   * Short-lived transient cache for the read-only list abilities.
   *
   * Personal data (customers/invoices) is only ever cached when the
   * current user passes the same capability check as the ability
   * itself, and the key includes the user ID plus the capability
   * flags, so a cached result can never be served to another user or
   * to a user whose capabilities changed. Callers that fail the
   * permission check bypass the cache entirely (previous behaviour).
   * TTL is deliberately short (60s): repeated agent pagination is
   * served from cache, while edits show up within a minute.
   *
   * @param string $ability  Ability slug used in the key.
   * @param array  $args     Normalized query arguments.
   * @param bool   $allowed  Whether the current user may read this data.
   * @return string Transient key, or '' when caching must be skipped.
   */
  private static function list_cache_key( $ability, $args, $allowed ) {
    if ( ! $allowed || ! is_user_logged_in() ) {
      return '';
    }
    $scope = [
      'user'       => get_current_user_id(),
      'crm'        => current_user_can( 'pn_cm_manage_crm' ) ? 1 : 0,
      'invoices'   => current_user_can( 'edit_pn_cm_invoice' ) ? 1 : 0,
      'admin'      => current_user_can( 'manage_options' ) ? 1 : 0,
      'locale'     => function_exists( 'get_locale' ) ? get_locale() : '',
      'args'       => $args,
    ];
    return 'pn_cm_ai_' . $ability . '_' . md5( wp_json_encode( $scope ) );
  }

  /**
   * pn/customers-search.
   *
   * @param array $input Ability/REST input.
   * @return array|WP_Error
   */
  public static function execute_customers_search( $input ) {
    if ( ! is_array( $input ) ) {
      $input = [];
    }
    if ( ! class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
      return new WP_Error(
        'pn_cm_ai_unavailable',
        __( 'The CRM clients module is not available.', 'pn-customers-manager' ),
        [ 'status' => 500 ]
      );
    }

    $pagination = self::pagination( $input );
    $orderby    = isset( $input['orderby'] ) ? sanitize_key( $input['orderby'] ) : 'name';
    if ( ! in_array( $orderby, [ 'name', 'date', 'email', 'company', 'source' ], true ) ) {
      $orderby = 'name';
    }
    $order = isset( $input['order'] ) && 'DESC' === strtoupper( (string) $input['order'] ) ? 'DESC' : 'ASC';

    $query_args = [
      'search'   => isset( $input['search'] ) ? sanitize_text_field( $input['search'] ) : '',
      'stage'    => isset( $input['stage'] ) ? sanitize_text_field( $input['stage'] ) : '',
      'source'   => isset( $input['source'] ) ? sanitize_key( $input['source'] ) : '',
      'page'     => $pagination['page'],
      'per_page' => $pagination['per_page'],
      'orderby'  => $orderby,
      'order'    => $order,
    ];

    $cache_key = self::list_cache_key( 'customers', $query_args, self::ability_permission_customers() );
    if ( '' !== $cache_key ) {
      $cached = get_transient( $cache_key );
      if ( is_array( $cached ) ) {
        return $cached;
      }
    }

    $result = PN_CUSTOMERS_MANAGER_Clients::get_clients( $query_args );

    $customers = [];
    foreach ( (array) $result['clients'] as $client ) {
      $customers[] = [
        'id'            => (int) $client['id'],
        'type'          => 'user',
        'name'          => (string) $client['name'],
        'email'         => (string) $client['email'],
        'phone'         => (string) $client['phone'],
        'company'       => (string) $client['company'],
        'stage'         => (string) $client['stage'],
        'source'        => (string) $client['source'],
        'country'       => (string) $client['country'],
        'registered_at' => (string) $client['date'],
      ];
    }

    $response = [
      'customers'   => $customers,
      'total'       => (int) $result['total'],
      'total_pages' => (int) $result['total_pages'],
      'page'        => (int) $result['page'],
      'per_page'    => (int) $result['per_page'],
    ];
    if ( '' !== $cache_key ) {
      set_transient( $cache_key, $response, MINUTE_IN_SECONDS );
    }
    return $response;
  }

  /**
   * pn/customer-create.
   *
   * Mirrors the semantics of Clients::ajax_add_client() (which echoes
   * and exits, so it cannot be reused from an API): an existing user
   * with the email is linked as a customer instead of failing, the
   * client role is added, CRM meta is set, and a company creates or
   * reuses an organization. Differences, by design: no password input
   * (a random one is generated and never returned), no WhatsApp
   * template conversation is started, an unknown stage is an error
   * instead of a silent fallback, and an email that already belongs to
   * a CRM customer is a no-op success so agent retries are safe.
   *
   * @param array $input Ability/REST input.
   * @return array|WP_Error
   */
  public static function execute_customer_create( $input ) {
    if ( ! is_array( $input ) ) {
      $input = [];
    }
    if ( ! class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
      return new WP_Error(
        'pn_cm_ai_unavailable',
        __( 'The CRM clients module is not available.', 'pn-customers-manager' ),
        [ 'status' => 500 ]
      );
    }

    $first_name = isset( $input['first_name'] ) ? sanitize_text_field( $input['first_name'] ) : '';
    $last_name  = isset( $input['last_name'] ) ? sanitize_text_field( $input['last_name'] ) : '';
    $email      = isset( $input['email'] ) ? sanitize_email( $input['email'] ) : '';
    $phone      = isset( $input['phone'] ) ? sanitize_text_field( $input['phone'] ) : '';
    $company    = isset( $input['company'] ) ? sanitize_text_field( $input['company'] ) : '';
    $stage      = isset( $input['stage'] ) ? sanitize_text_field( $input['stage'] ) : '';

    if ( '' === $first_name ) {
      return new WP_Error( 'pn_cm_ai_invalid_input', __( 'first_name is required.', 'pn-customers-manager' ), [ 'status' => 400 ] );
    }
    if ( '' === $email || ! is_email( $email ) ) {
      return new WP_Error( 'pn_cm_ai_invalid_input', __( 'A valid email is required.', 'pn-customers-manager' ), [ 'status' => 400 ] );
    }
    if ( '' === $stage ) {
      $stage = PN_CUSTOMERS_MANAGER_Clients::get_default_stage();
    } elseif ( ! in_array( $stage, PN_CUSTOMERS_MANAGER_Clients::get_stages(), true ) ) {
      return new WP_Error(
        'pn_cm_ai_invalid_stage',
        sprintf(
          /* translators: 1: requested stage, 2: comma-separated list of valid stages. */
          __( 'Unknown stage "%1$s". Valid stages: %2$s.', 'pn-customers-manager' ),
          $stage,
          implode( ', ', PN_CUSTOMERS_MANAGER_Clients::get_stages() )
        ),
        [ 'status' => 400 ]
      );
    }

    $full_name   = trim( $first_name . ' ' . $last_name );
    $client_role = get_role( 'pn_customers_manager_role_client' )
      ? 'pn_customers_manager_role_client'
      : get_option( 'default_role', 'subscriber' );

    $warnings        = [];
    $user_id         = 0;
    $created         = false;
    $existing_user   = false;
    $already_customer = false;
    $existing_id     = email_exists( $email );

    if ( $existing_id ) {
      $existing_obj = get_userdata( $existing_id );
      if ( ! $existing_obj
        || ( user_can( $existing_obj, 'manage_options' ) && ! current_user_can( 'manage_options' ) ) ) {
        return new WP_Error(
          'pn_cm_ai_email_exists',
          __( 'A user with this email already exists and cannot be added as a client.', 'pn-customers-manager' ),
          [ 'status' => 409 ]
        );
      }

      $user_id       = (int) $existing_id;
      $existing_user = true;

      if ( '' !== (string) get_user_meta( $user_id, 'pn_cm_client_stage', true ) ) {
        // Already a CRM customer: change nothing, report current state.
        $already_customer = true;
        return self::customer_create_result( $user_id, false, true, true, $warnings );
      }

      // Fill in missing name fields without overwriting the profile.
      $user_update = [ 'ID' => $user_id ];
      if ( ! get_user_meta( $user_id, 'first_name', true ) ) {
        $user_update['first_name'] = $first_name;
      }
      if ( ! get_user_meta( $user_id, 'last_name', true ) && '' !== $last_name ) {
        $user_update['last_name'] = $last_name;
      }
      if ( count( $user_update ) > 1 ) {
        $updated = wp_update_user( $user_update );
        if ( is_wp_error( $updated ) ) {
          return new WP_Error( 'pn_cm_ai_create_failed', $updated->get_error_message(), [ 'status' => 500 ] );
        }
      }

      if ( ! user_can( $existing_obj, 'manage_options' )
        && ! in_array( $client_role, (array) $existing_obj->roles, true ) ) {
        $existing_obj->add_role( $client_role );
      }
    } else {
      $email_parts = explode( '@', $email );
      $username    = sanitize_user( $email_parts[0], true );
      if ( '' === $username ) {
        $username = 'client';
      }
      if ( username_exists( $username ) ) {
        $suffix = 2;
        while ( username_exists( $username . $suffix ) ) {
          $suffix++;
        }
        $username = $username . $suffix;
      }

      $new_user_id = wp_insert_user( [
        'user_login'   => $username,
        'user_pass'    => wp_generate_password( 24 ),
        'user_email'   => $email,
        'first_name'   => $first_name,
        'last_name'    => $last_name,
        'display_name' => $full_name,
        'role'         => $client_role,
      ] );
      if ( is_wp_error( $new_user_id ) || empty( $new_user_id ) ) {
        $message = is_wp_error( $new_user_id )
          ? $new_user_id->get_error_message()
          : __( 'The client could not be created. Please try again.', 'pn-customers-manager' );
        return new WP_Error( 'pn_cm_ai_create_failed', $message, [ 'status' => 500 ] );
      }
      $user_id = (int) $new_user_id;
      $created = true;
    }

    // CRM meta: pn_cm_client_stage is what makes the user appear in the
    // clients dashboard and in the stage counts. Adding it also queues
    // the customer.created webhook (sent at shutdown).
    update_user_meta( $user_id, 'pn_cm_client_stage', $stage );
    if ( ! get_user_meta( $user_id, 'pn_cm_client_source', true ) ) {
      update_user_meta( $user_id, 'pn_cm_client_source', 'ai' );
    }
    if ( '' !== $phone ) {
      update_user_meta( $user_id, 'phone', $phone );
      update_user_meta( $user_id, 'billing_phone', $phone );
    }
    if ( '' !== $company ) {
      update_user_meta( $user_id, 'billing_company', $company );
    }

    if ( get_user_meta( $user_id, 'pn_cm_client_stage', true ) !== $stage ) {
      if ( $created ) {
        wp_delete_user( $user_id );
      }
      return new WP_Error(
        'pn_cm_ai_create_failed',
        __( 'The client could not be saved. Please try again.', 'pn-customers-manager' ),
        [ 'status' => 500 ]
      );
    }

    // Organization: only when a company was given, reusing the linked
    // organization (or one already registered with this email) instead
    // of creating duplicates. Failure here is a warning, not an error:
    // the customer itself was saved.
    if ( '' !== $company ) {
      $org_result = self::link_or_create_organization( $user_id, $company, $email, $phone, $first_name, $last_name, $stage );
      if ( is_wp_error( $org_result ) ) {
        $warnings[] = sprintf(
          /* translators: %s: error message returned by WordPress. */
          __( 'The client was saved, but the organization could not be created. %s', 'pn-customers-manager' ),
          $org_result->get_error_message()
        );
      }
    }

    PN_CUSTOMERS_MANAGER_Clients::invalidate_stage_counts_cache();

    return self::customer_create_result( $user_id, $created, $existing_user, $already_customer, $warnings );
  }

  /**
   * Build the pn/customer-create output from stored data.
   *
   * @param int      $user_id          Customer user ID.
   * @param bool     $created          A new WP user was created.
   * @param bool     $existing_user    An existing WP user was linked.
   * @param bool     $already_customer Already a CRM customer, unchanged.
   * @param string[] $warnings         Non-fatal problems.
   * @return array
   */
  private static function customer_create_result( $user_id, $created, $existing_user, $already_customer, $warnings ) {
    $user = get_userdata( $user_id );
    return [
      'id'               => (int) $user_id,
      'name'             => $user ? (string) $user->display_name : '',
      'email'            => $user ? (string) $user->user_email : '',
      'phone'            => (string) ( get_user_meta( $user_id, 'phone', true ) ?: get_user_meta( $user_id, 'billing_phone', true ) ),
      'company'          => (string) get_user_meta( $user_id, 'billing_company', true ),
      'stage'            => (string) get_user_meta( $user_id, 'pn_cm_client_stage', true ),
      'source'           => (string) ( get_user_meta( $user_id, 'pn_cm_client_source', true ) ?: 'manual' ),
      'organization_id'  => (int) get_user_meta( $user_id, 'pn_cm_organization_id', true ),
      'created'          => (bool) $created,
      'existing_user'    => (bool) $existing_user,
      'already_customer' => (bool) $already_customer,
      'warnings'         => array_values( (array) $warnings ),
    ];
  }

  /**
   * Create or reuse the organization for a company and link the
   * customer to it. Mirrors the organization block of
   * Clients::ajax_add_client().
   *
   * @return int|WP_Error Organization post ID.
   */
  private static function link_or_create_organization( $user_id, $company, $email, $phone, $first_name, $last_name, $stage ) {
    $org_id = 0;

    $linked_org_id = (int) get_user_meta( $user_id, 'pn_cm_organization_id', true );
    if ( $linked_org_id && 'pn_cm_organization' === get_post_type( $linked_org_id ) ) {
      $org_id = $linked_org_id;
    }

    if ( ! $org_id ) {
      $existing_orgs = get_posts( [
        'post_type'      => 'pn_cm_organization',
        'post_status'    => [ 'publish', 'private', 'draft' ],
        'posts_per_page' => 1,
        'fields'         => 'ids',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        'meta_key'       => 'pn_cm_organization_email',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        'meta_value'     => $email,
      ] );
      if ( ! empty( $existing_orgs ) ) {
        $org_id = (int) $existing_orgs[0];
      }
    }

    if ( ! $org_id ) {
      $new_org_id = wp_insert_post( [
        'post_type'   => 'pn_cm_organization',
        'post_title'  => $company,
        'post_status' => 'publish',
      ], true );
      if ( is_wp_error( $new_org_id ) || empty( $new_org_id ) ) {
        return is_wp_error( $new_org_id )
          ? $new_org_id
          : new WP_Error( 'pn_cm_ai_org_failed', __( 'The organization could not be created.', 'pn-customers-manager' ) );
      }
      $org_id = (int) $new_org_id;
    }

    update_post_meta( $org_id, 'pn_cm_organization_client_stage', $stage );
    update_post_meta( $org_id, 'pn_cm_client_source', 'ai' );
    update_post_meta( $org_id, 'pn_cm_organization_email', $email );
    if ( '' !== $phone ) {
      update_post_meta( $org_id, 'pn_cm_organization_phone', $phone );
    }
    update_post_meta( $org_id, 'pn_cm_organization_first_name', $first_name );
    update_post_meta( $org_id, 'pn_cm_organization_last_name', $last_name );

    $contacts = get_post_meta( $org_id, 'pn_cm_organization_contacts', true );
    if ( ! is_array( $contacts ) ) {
      $contacts = [];
    }
    $contacts = array_map( 'intval', $contacts );
    if ( ! in_array( $user_id, $contacts, true ) ) {
      $contacts[] = $user_id;
      update_post_meta( $org_id, 'pn_cm_organization_contacts', $contacts );
    }
    update_post_meta( $org_id, 'pn_cm_organization_user_id', $user_id );
    update_user_meta( $user_id, 'pn_cm_organization_id', $org_id );

    return $org_id;
  }

  /**
   * Validate a YYYY-MM-DD date input.
   *
   * @param string $value Raw value.
   * @return bool
   */
  private static function is_valid_date( $value ) {
    if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $value, $matches ) ) {
      return false;
    }
    return checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] );
  }

  /**
   * pn/invoice-list.
   *
   * @param array $input Ability/REST input.
   * @return array|WP_Error
   */
  public static function execute_invoice_list( $input ) {
    if ( ! is_array( $input ) ) {
      $input = [];
    }

    $status    = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : '';
    $type      = isset( $input['type'] ) ? sanitize_key( $input['type'] ) : '';
    $client    = isset( $input['client'] ) ? sanitize_text_field( $input['client'] ) : '';
    $date_from = isset( $input['date_from'] ) ? sanitize_text_field( $input['date_from'] ) : '';
    $date_to   = isset( $input['date_to'] ) ? sanitize_text_field( $input['date_to'] ) : '';
    $search    = isset( $input['search'] ) ? sanitize_text_field( $input['search'] ) : '';
    $order     = isset( $input['order'] ) && 'ASC' === strtoupper( (string) $input['order'] ) ? 'ASC' : 'DESC';

    if ( '' !== $status && ! in_array( $status, [ 'draft', 'sent', 'paid', 'cancelled' ], true ) ) {
      return new WP_Error( 'pn_cm_ai_invalid_input', __( 'status must be draft, sent, paid or cancelled.', 'pn-customers-manager' ), [ 'status' => 400 ] );
    }
    if ( '' !== $type && ! in_array( $type, [ 'income', 'expense' ], true ) ) {
      return new WP_Error( 'pn_cm_ai_invalid_input', __( 'type must be income or expense.', 'pn-customers-manager' ), [ 'status' => 400 ] );
    }
    if ( '' !== $client && ! preg_match( '/^(org_|user_)?[0-9]+$/', $client ) ) {
      return new WP_Error( 'pn_cm_ai_invalid_input', __( 'client must be org_<id>, user_<id> or a plain organization ID.', 'pn-customers-manager' ), [ 'status' => 400 ] );
    }
    foreach ( [ 'date_from' => $date_from, 'date_to' => $date_to ] as $field => $value ) {
      if ( '' !== $value && ! self::is_valid_date( $value ) ) {
        return new WP_Error(
          'pn_cm_ai_invalid_input',
          sprintf(
            /* translators: %s: field name (date_from or date_to). */
            __( '%s must be a date in YYYY-MM-DD format.', 'pn-customers-manager' ),
            $field
          ),
          [ 'status' => 400 ]
        );
      }
    }
    if ( '' !== $date_from && '' !== $date_to && $date_from > $date_to ) {
      return new WP_Error( 'pn_cm_ai_invalid_input', __( 'date_from must not be after date_to.', 'pn-customers-manager' ), [ 'status' => 400 ] );
    }

    $pagination = self::pagination( $input );

    $cache_key = self::list_cache_key(
      'invoices',
      [
        'status'    => $status,
        'type'      => $type,
        'client'    => $client,
        'date_from' => $date_from,
        'date_to'   => $date_to,
        'search'    => $search,
        'order'     => $order,
        'page'      => $pagination['page'],
        'per_page'  => $pagination['per_page'],
        'currency'  => (string) get_option( 'pn_customers_manager_budget_currency', 'EUR' ),
      ],
      self::ability_permission_invoices()
    );
    if ( '' !== $cache_key ) {
      $cached = get_transient( $cache_key );
      if ( is_array( $cached ) ) {
        return $cached;
      }
    }

    $meta_query = [];

    if ( '' !== $status ) {
      $meta_query[] = [ 'key' => 'pn_cm_invoice_status', 'value' => $status ];
    }
    if ( '' !== $type ) {
      if ( 'income' === $type ) {
        // Legacy invoices may have no type meta; empty means income
        // (same fallback as the invoice list screen).
        $meta_query[] = [
          'relation' => 'OR',
          [ 'key' => 'pn_cm_invoice_type', 'value' => 'income' ],
          [ 'key' => 'pn_cm_invoice_type', 'compare' => 'NOT EXISTS' ],
          [ 'key' => 'pn_cm_invoice_type', 'value' => '' ],
        ];
      } else {
        $meta_query[] = [ 'key' => 'pn_cm_invoice_type', 'value' => 'expense' ];
      }
    }
    if ( '' !== $client ) {
      if ( preg_match( '/^user_([0-9]+)$/', $client, $matches ) ) {
        $values = [ 'user_' . (int) $matches[1] ];
      } else {
        $org_id = (int) preg_replace( '/^org_/', '', $client );
        // Stored value is composite org_<id>; legacy rows may still hold
        // the plain numeric ID.
        $values = [ 'org_' . $org_id, (string) $org_id ];
      }
      $meta_query[] = [
        'key'     => 'pn_cm_invoice_organization_id',
        'value'   => $values,
        'compare' => 'IN',
      ];
    }
    if ( '' !== $date_from && '' !== $date_to ) {
      $meta_query[] = [
        'key'     => 'pn_cm_invoice_date',
        'value'   => [ $date_from, $date_to ],
        'compare' => 'BETWEEN',
        'type'    => 'DATE',
      ];
    } elseif ( '' !== $date_from ) {
      $meta_query[] = [ 'key' => 'pn_cm_invoice_date', 'value' => $date_from, 'compare' => '>=', 'type' => 'DATE' ];
    } elseif ( '' !== $date_to ) {
      $meta_query[] = [ 'key' => 'pn_cm_invoice_date', 'value' => $date_to, 'compare' => '<=', 'type' => 'DATE' ];
    }
    if ( count( $meta_query ) > 1 ) {
      $meta_query = array_merge( [ 'relation' => 'AND' ], $meta_query );
    }

    $query_args = [
      'post_type'      => 'pn_cm_invoice',
      // Same visibility as the invoice list screen: any post status
      // except trash/auto-draft; the business status is post meta.
      'post_status'    => 'any',
      'posts_per_page' => $pagination['per_page'],
      'paged'          => $pagination['page'],
      'orderby'        => 'date',
      'order'          => $order,
      'no_found_rows'  => false,
    ];
    if ( ! empty( $meta_query ) ) {
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
      $query_args['meta_query'] = $meta_query;
    }
    if ( '' !== $search ) {
      $query_args['s'] = $search;
    }

    $query    = new WP_Query( $query_args );
    $currency = (string) get_option( 'pn_customers_manager_budget_currency', 'EUR' );
    if ( '' === $currency ) {
      $currency = 'EUR';
    }

    $invoices = [];
    foreach ( $query->posts as $post ) {
      $invoice_id   = (int) $post->ID;
      $invoice_type = (string) get_post_meta( $invoice_id, 'pn_cm_invoice_type', true );
      if ( '' === $invoice_type ) {
        $invoice_type = 'income';
      }
      $number = 'expense' === $invoice_type
        ? (string) get_post_meta( $invoice_id, 'pn_cm_invoice_supplier_number', true )
        : (string) get_post_meta( $invoice_id, 'pn_cm_invoice_number', true );

      $invoices[] = [
        'id'              => $invoice_id,
        'number'          => $number,
        'title'           => (string) $post->post_title,
        'type'            => $invoice_type,
        'status'          => (string) get_post_meta( $invoice_id, 'pn_cm_invoice_status', true ),
        'client'          => self::invoice_client( (string) get_post_meta( $invoice_id, 'pn_cm_invoice_organization_id', true ) ),
        'date'            => (string) get_post_meta( $invoice_id, 'pn_cm_invoice_date', true ),
        'due_date'        => (string) get_post_meta( $invoice_id, 'pn_cm_invoice_due_date', true ),
        'paid_at'         => (string) get_post_meta( $invoice_id, 'pn_cm_invoice_paid_at', true ),
        'category'        => (string) get_post_meta( $invoice_id, 'pn_cm_invoice_category', true ),
        'subtotal'        => (float) get_post_meta( $invoice_id, 'pn_cm_invoice_subtotal', true ),
        'discount_amount' => (float) get_post_meta( $invoice_id, 'pn_cm_invoice_discount_amount', true ),
        'tax_amount'      => (float) get_post_meta( $invoice_id, 'pn_cm_invoice_tax_amount', true ),
        'irpf_amount'     => (float) get_post_meta( $invoice_id, 'pn_cm_invoice_irpf_amount', true ),
        'total'           => (float) get_post_meta( $invoice_id, 'pn_cm_invoice_total', true ),
        'currency'        => $currency,
      ];
    }

    $response = [
      'invoices'    => $invoices,
      'total'       => (int) $query->found_posts,
      'total_pages' => (int) $query->max_num_pages,
      'page'        => $pagination['page'],
      'per_page'    => $pagination['per_page'],
    ];
    if ( '' !== $cache_key ) {
      set_transient( $cache_key, $response, MINUTE_IN_SECONDS );
    }
    return $response;
  }

  /**
   * Resolve the composite client selector value stored on invoices
   * (org_<id> / user_<id> / legacy plain organization ID) to a
   * type/id/name triple. Name only: no billing or contact details.
   *
   * @param string $raw Stored pn_cm_invoice_organization_id value.
   * @return array{type:string,id:int,name:string}
   */
  private static function invoice_client( $raw ) {
    $empty = [ 'type' => '', 'id' => 0, 'name' => '' ];
    if ( '' === $raw ) {
      return $empty;
    }
    if ( preg_match( '/^user_([0-9]+)$/', $raw, $matches ) ) {
      $user_id = (int) $matches[1];
      $user    = get_userdata( $user_id );
      return [
        'type' => 'user',
        'id'   => $user_id,
        'name' => $user ? (string) $user->display_name : '',
      ];
    }
    $org_id = (int) preg_replace( '/^org_/', '', $raw );
    if ( $org_id <= 0 ) {
      return $empty;
    }
    return [
      'type' => 'organization',
      'id'   => $org_id,
      'name' => (string) get_the_title( $org_id ),
    ];
  }

  // ── REST API (pn/v1) ────────────────────────────────────────────────

  /**
   * Feed this plugin's abilities into the shared suite index. Other PN
   * plugins add theirs through the same filter; the discovery index and
   * OpenAPI document are generated from the combined list. Each entry:
   * id, label, description, input_schema, output_schema, rest_route,
   * rest_method, permission, readonly, plugin.
   *
   * @param array $abilities Abilities collected so far.
   * @return array
   */
  public static function filter_pn_ai_abilities( $abilities ) {
    if ( ! is_array( $abilities ) ) {
      $abilities = [];
    }
    if ( ! self::is_enabled() ) {
      return $abilities;
    }
    foreach ( self::ability_definitions() as $id => $definition ) {
      $abilities[] = [
        'id'            => $id,
        'label'         => $definition['label'],
        'description'   => $definition['description'],
        'input_schema'  => $definition['input_schema'],
        'output_schema' => $definition['output_schema'],
        'rest_route'    => $definition['rest_route'],
        'rest_method'   => $definition['rest_method'],
        'permission'    => $definition['permission'],
        'readonly'      => (bool) $definition['readonly'],
        'plugin'        => 'pn-customers-manager',
      ];
    }
    return $abilities;
  }

  /**
   * All PN abilities registered on this site, deduplicated by id and
   * stripped of malformed entries from other plugins.
   *
   * @return array<int,array>
   */

  /** Canonical ability route: /pn/v1/... regardless of how a plugin declared it. */
  private static function normalize_ability_route($route) {
    $route = '/' . ltrim((string) $route, '/');
    if (strpos($route, '/wp-json/') === 0) {
      $route = substr($route, strlen('/wp-json'));
    }
    if ($route !== '/pn/v1' && strpos($route, '/pn/v1/') !== 0) {
      $route = '/pn/v1' . $route;
    }
    return $route;
  }

  public static function collected_abilities() {
    $collected = apply_filters( 'pn_ai_abilities', [] );
    if ( ! is_array( $collected ) ) {
      return [];
    }
    $seen   = [];
    $result = [];
    foreach ( $collected as $entry ) {
      if ( ! is_array( $entry ) || empty( $entry['id'] ) || ! is_string( $entry['id'] ) ) {
        continue;
      }
      if ( isset( $seen[ $entry['id'] ] ) ) {
        continue;
      }
      $seen[ $entry['id'] ] = true;
      $result[] = [
        'id'            => $entry['id'],
        'label'         => isset( $entry['label'] ) ? (string) $entry['label'] : $entry['id'],
        'description'   => isset( $entry['description'] ) ? (string) $entry['description'] : '',
        'input_schema'  => isset( $entry['input_schema'] ) && is_array( $entry['input_schema'] ) ? $entry['input_schema'] : [ 'type' => 'object', 'properties' => new stdClass() ],
        'output_schema' => isset( $entry['output_schema'] ) && is_array( $entry['output_schema'] ) ? $entry['output_schema'] : [ 'type' => 'object', 'properties' => new stdClass() ],
        'rest_route'    => ! empty( $entry['rest_route'] ) ? self::normalize_ability_route( $entry['rest_route'] ) : '',
        'rest_method'   => isset( $entry['rest_method'] ) ? strtoupper( (string) $entry['rest_method'] ) : 'GET',
        'permission'    => isset( $entry['permission'] ) ? (string) $entry['permission'] : '',
        'readonly'      => ! empty( $entry['readonly'] ),
        'plugin'        => isset( $entry['plugin'] ) ? (string) $entry['plugin'] : '',
      ];
    }
    return $result;
  }

  /**
   * Whether a REST route is already registered (by another PN plugin).
   *
   * @param string $route Route path, e.g. /pn/v1/abilities.
   * @return bool
   */
  private static function rest_route_exists( $route ) {
    $server = rest_get_server();
    if ( ! $server ) {
      return false;
    }
    $routes = $server->get_routes();
    return isset( $routes[ $route ] );
  }

  /**
   * Build REST args from an ability input schema.
   *
   * @param array $schema JSON Schema for the ability input.
   * @return array
   */
  private static function rest_args_from_schema( $schema ) {
    $args       = [];
    $properties = isset( $schema['properties'] ) && is_array( $schema['properties'] ) ? $schema['properties'] : [];
    $required   = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : [];
    foreach ( $properties as $name => $property ) {
      if ( ! is_array( $property ) ) {
        continue;
      }
      $type = isset( $property['type'] ) ? $property['type'] : 'string';
      $arg  = [
        'type'        => $type,
        'required'    => in_array( $name, $required, true ),
        'description' => isset( $property['description'] ) ? $property['description'] : '',
      ];
      foreach ( [ 'enum', 'default', 'minimum', 'maximum', 'minLength', 'pattern', 'format' ] as $key ) {
        if ( isset( $property[ $key ] ) ) {
          $arg[ $key ] = $property[ $key ];
        }
      }
      if ( 'integer' === $type ) {
        $arg['sanitize_callback'] = 'absint';
      } elseif ( 'boolean' === $type ) {
        $arg['sanitize_callback'] = 'rest_sanitize_boolean';
      } elseif ( isset( $property['format'] ) && 'email' === $property['format'] ) {
        $arg['sanitize_callback'] = 'sanitize_email';
      } elseif ( 'string' === $type ) {
        $arg['sanitize_callback'] = 'sanitize_text_field';
      }
      $arg['validate_callback'] = 'rest_validate_request_arg';
      $args[ $name ] = $arg;
    }
    return $args;
  }

  /**
   * Register pn/v1 routes. Data routes only while the master switch is
   * on; the shared discovery routes are registered idempotently so the
   * suite index works whichever PN plugin loads first.
   */
  public static function register_rest_routes() {
    if ( self::is_enabled() ) {
      $definitions = self::ability_definitions();

      if ( ! self::rest_route_exists( '/pn/v1/customers' ) ) {
        register_rest_route( 'pn/v1', '/customers', [
          [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [ __CLASS__, 'rest_customers_search' ],
            'permission_callback' => [ __CLASS__, 'rest_permission_customers' ],
            'args'                => self::rest_args_from_schema( $definitions['pn/customers-search']['input_schema'] ),
          ],
          [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ __CLASS__, 'rest_customer_create' ],
            'permission_callback' => [ __CLASS__, 'rest_permission_customers' ],
            'args'                => self::rest_args_from_schema( $definitions['pn/customer-create']['input_schema'] ),
          ],
        ] );
      }

      if ( ! self::rest_route_exists( '/pn/v1/invoices' ) ) {
        register_rest_route( 'pn/v1', '/invoices', [
          'methods'             => WP_REST_Server::READABLE,
          'callback'            => [ __CLASS__, 'rest_invoice_list' ],
          'permission_callback' => [ __CLASS__, 'rest_permission_invoices' ],
          'args'                => self::rest_args_from_schema( $definitions['pn/invoice-list']['input_schema'] ),
        ] );
      }
    }

    // Shared suite discovery. If another PN plugin already registered
    // these, its handler serves the same pn_ai_abilities filter output.
    if ( ! self::rest_route_exists( '/pn/v1/abilities' ) ) {
      register_rest_route( 'pn/v1', '/abilities', [
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => [ __CLASS__, 'rest_abilities_index' ],
        'permission_callback' => [ __CLASS__, 'rest_permission_discovery' ],
      ] );
    }
    if ( ! self::rest_route_exists( '/pn/v1/openapi.json' ) ) {
      register_rest_route( 'pn/v1', '/openapi.json', [
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => [ __CLASS__, 'rest_openapi' ],
        'permission_callback' => [ __CLASS__, 'rest_permission_discovery' ],
      ] );
    }
  }

  /**
   * Extract only the schema-declared parameters from a REST request.
   *
   * @param WP_REST_Request $request Request.
   * @param array           $schema  Ability input schema.
   * @return array
   */
  private static function rest_input( $request, $schema ) {
    $input      = [];
    $properties = isset( $schema['properties'] ) && is_array( $schema['properties'] ) ? $schema['properties'] : [];
    foreach ( array_keys( $properties ) as $name ) {
      $value = $request->get_param( $name );
      if ( null !== $value ) {
        $input[ $name ] = $value;
      }
    }
    return $input;
  }

  /**
   * @param WP_REST_Request $request Request.
   * @return WP_REST_Response|WP_Error
   */
  public static function rest_customers_search( $request ) {
    $definitions = self::ability_definitions();
    $result      = self::execute_customers_search( self::rest_input( $request, $definitions['pn/customers-search']['input_schema'] ) );
    return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
  }

  /**
   * @param WP_REST_Request $request Request.
   * @return WP_REST_Response|WP_Error
   */
  public static function rest_customer_create( $request ) {
    $definitions = self::ability_definitions();
    $result      = self::execute_customer_create( self::rest_input( $request, $definitions['pn/customer-create']['input_schema'] ) );
    if ( is_wp_error( $result ) ) {
      return $result;
    }
    $response = rest_ensure_response( $result );
    // 201 when a customer entered the CRM, 200 for the no-op retry.
    $response->set_status( ! empty( $result['already_customer'] ) ? 200 : 201 );
    return $response;
  }

  /**
   * @param WP_REST_Request $request Request.
   * @return WP_REST_Response|WP_Error
   */
  public static function rest_invoice_list( $request ) {
    $definitions = self::ability_definitions();
    $result      = self::execute_invoice_list( self::rest_input( $request, $definitions['pn/invoice-list']['input_schema'] ) );
    return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
  }

  /**
   * GET /wp-json/pn/v1/abilities — discovery index (schemas only).
   *
   * @return WP_REST_Response
   */
  public static function rest_abilities_index() {
    $abilities = [];
    foreach ( self::collected_abilities() as $ability ) {
      $ability['rest_url'] = '' !== $ability['rest_route'] ? rest_url( ltrim( $ability['rest_route'], '/' ) ) : '';
      $abilities[]         = $ability;
    }
    return rest_ensure_response( [
      'version'   => 1,
      'site'      => home_url( '/' ),
      'abilities' => $abilities,
      'openapi'   => rest_url( 'pn/v1/openapi.json' ),
      'auth'      => __( 'WordPress Application Passwords (HTTP Basic) for a user with the capability listed per ability. No personal data is available anonymously.', 'pn-customers-manager' ),
    ] );
  }

  /**
   * GET /wp-json/pn/v1/openapi.json — OpenAPI 3.0 generated from the
   * registered PN abilities.
   *
   * @return WP_REST_Response
   */
  public static function rest_openapi() {
    $paths = [];
    foreach ( self::collected_abilities() as $ability ) {
      if ( '' === $ability['rest_route'] ) {
        continue;
      }
      $method = strtolower( $ability['rest_method'] );
      if ( ! in_array( $method, [ 'get', 'post', 'put', 'patch', 'delete' ], true ) ) {
        $method = 'get';
      }

      $operation = [
        'operationId' => str_replace( [ '/', '-' ], '_', $ability['id'] ),
        'summary'     => $ability['label'],
        'description' => $ability['description']
          . ( '' !== $ability['permission'] ? "\n\nRequired permission: " . $ability['permission'] . '.' : '' ),
        'tags'        => [ 'PN Suite' ],
        'responses'   => [
          '200' => [
            'description' => __( 'Success.', 'pn-customers-manager' ),
            'content'     => [
              'application/json' => [ 'schema' => $ability['output_schema'] ],
            ],
          ],
          '400' => [ 'description' => __( 'Invalid input.', 'pn-customers-manager' ) ],
          '401' => [ 'description' => __( 'Authentication required (Application Password).', 'pn-customers-manager' ) ],
          '403' => [ 'description' => __( 'Authenticated user lacks the required capability, or AI integrations are disabled.', 'pn-customers-manager' ) ],
        ],
      ];
      if ( 'post' === $method ) {
        $operation['responses']['201'] = $operation['responses']['200'];
        $operation['responses']['201']['description'] = __( 'Created.', 'pn-customers-manager' );
      }

      $input_schema = $ability['input_schema'];
      $properties   = isset( $input_schema['properties'] ) && is_array( $input_schema['properties'] ) ? $input_schema['properties'] : [];
      if ( 'get' === $method ) {
        $parameters = [];
        $required   = isset( $input_schema['required'] ) && is_array( $input_schema['required'] ) ? $input_schema['required'] : [];
        foreach ( $properties as $name => $property ) {
          $parameters[] = [
            'name'        => $name,
            'in'          => 'query',
            'required'    => in_array( $name, $required, true ),
            'description' => isset( $property['description'] ) ? $property['description'] : '',
            'schema'      => $property,
          ];
        }
        if ( ! empty( $parameters ) ) {
          $operation['parameters'] = $parameters;
        }
      } elseif ( ! empty( $properties ) ) {
        $operation['requestBody'] = [
          'required' => true,
          'content'  => [
            'application/json' => [ 'schema' => $input_schema ],
          ],
        ];
      }

      if ( ! isset( $paths[ $ability['rest_route'] ] ) ) {
        $paths[ $ability['rest_route'] ] = [];
      }
      $paths[ $ability['rest_route'] ][ $method ] = $operation;
    }

    $document = [
      'openapi' => '3.0.3',
      'info'    => [
        'title'       => sprintf(
          /* translators: %s: site name. */
          __( '%s — PN Suite API', 'pn-customers-manager' ),
          get_bloginfo( 'name' )
        ),
        'version'     => '1.0.0',
        'description' => __( 'Abilities exposed by the PN suite of WordPress plugins for AI agents and automations. Authenticate with a WordPress Application Password (HTTP Basic) belonging to a user with the capability each operation requires. Discovery index: /wp-json/pn/v1/abilities.', 'pn-customers-manager' ),
      ],
      'servers' => [
        [ 'url' => rest_url(), 'description' => __( 'This site (WordPress REST API root). Paths below are relative to it.', 'pn-customers-manager' ) ],
      ],
      'paths'   => empty( $paths ) ? new stdClass() : $paths,
      'components' => [
        'securitySchemes' => [
          'applicationPassword' => [
            'type'        => 'http',
            'scheme'      => 'basic',
            'description' => __( 'WordPress username + Application Password (Users → Profile → Application Passwords).', 'pn-customers-manager' ),
          ],
        ],
      ],
      'security' => [
        [ 'applicationPassword' => [] ],
      ],
    ];

    return rest_ensure_response( $document );
  }

  // ── Webhook secret encryption (suite "enc:v1:" pattern) ────────────
  //
  // Same scheme as MAILPN_Secrets / UsersPN: sodium_crypto_secretbox
  // with a key derived from the wp-config.php salts, stored with an
  // "enc:v1:" prefix, transparent through option filters. If the salts
  // are rotated the stored secret can no longer be decrypted and must
  // be re-entered. Unlike MailPN, a secret is never stored in plain
  // text here: the settings handler refuses to save one when sodium is
  // unavailable.

  /**
   * @return bool
   */
  public static function secret_encryption_available() {
    return function_exists( 'sodium_crypto_secretbox' )
      && function_exists( 'sodium_crypto_secretbox_open' )
      && defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' )
      && defined( 'SODIUM_CRYPTO_SECRETBOX_KEYBYTES' );
  }

  /**
   * @return string 32 raw bytes for SODIUM_CRYPTO_SECRETBOX_KEYBYTES.
   */
  private static function secret_key() {
    return hash( 'sha256', wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ) . '|pn-customers-manager-secrets-v1', true );
  }

  /**
   * @param mixed $value Plain secret.
   * @return mixed Encrypted value, or the input when empty/already encrypted.
   */
  public static function encrypt_secret( $value ) {
    if ( ! is_string( $value ) || '' === $value || 0 === strpos( $value, self::SECRET_PREFIX ) ) {
      return $value;
    }
    if ( ! self::secret_encryption_available() ) {
      return $value;
    }
    $nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    $cipher = sodium_crypto_secretbox( $value, $nonce, self::secret_key() );
    return self::SECRET_PREFIX . base64_encode( $nonce . $cipher );
  }

  /**
   * @param mixed $value Stored value.
   * @return mixed Plain secret, or '' when it cannot be decrypted.
   */
  public static function decrypt_secret( $value ) {
    if ( ! is_string( $value ) || 0 !== strpos( $value, self::SECRET_PREFIX ) ) {
      return $value;
    }
    if ( ! self::secret_encryption_available() ) {
      return '';
    }
    $raw = base64_decode( substr( $value, strlen( self::SECRET_PREFIX ) ), true );
    if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
      return '';
    }
    $nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    $cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    $plain  = sodium_crypto_secretbox_open( $cipher, $nonce, self::secret_key() );
    return false === $plain ? '' : $plain;
  }

  /**
   * pre_update_option filter.
   *
   * @param mixed $value New value.
   * @return mixed
   */
  public static function filter_encrypt_secret( $value ) {
    return self::encrypt_secret( $value );
  }

  /**
   * pre_add_option filter.
   *
   * @param mixed $value New value.
   * @return mixed
   */
  public static function filter_encrypt_secret_new( $value ) {
    return self::encrypt_secret( $value );
  }

  /**
   * option_ filter: get_option() returns the plain secret.
   *
   * @param mixed $value Stored value.
   * @return mixed
   */
  public static function filter_decrypt_secret( $value ) {
    return self::decrypt_secret( $value );
  }

  // ── Signed outgoing webhook: customer.created ───────────────────────

  /**
   * Queue a customer.created webhook when a user first becomes a CRM
   * customer (stage meta added). Covers the admin dashboard, this AI
   * layer, organization linking and GHL/Zoho sync alike.
   *
   * @param int    $meta_id    Meta row ID.
   * @param int    $user_id    User ID.
   * @param string $meta_key   Meta key.
   * @param mixed  $meta_value Meta value.
   */
  public static function queue_customer_created_webhook( $meta_id, $user_id, $meta_key, $meta_value ) {
    if ( 'pn_cm_client_stage' !== $meta_key || '' === (string) $meta_value ) {
      return;
    }
    if ( ! self::is_enabled() ) {
      return;
    }
    $user_id = (int) $user_id;
    if ( $user_id > 0 && ! in_array( $user_id, self::$webhook_queue, true ) ) {
      self::$webhook_queue[] = $user_id;
    }
  }

  /**
   * Send queued customer.created webhooks at shutdown, once all meta
   * written during the request (phone, company, organization) exists.
   * Delivery is best-effort and non-blocking, with no retries: the
   * receiver should verify the signature and deduplicate on the
   * payload "id". Nothing is sent unless both a URL and a secret are
   * configured; unsigned webhooks are never sent.
   */
  public static function flush_customer_created_webhooks() {
    if ( empty( self::$webhook_queue ) ) {
      return;
    }
    $queue                = self::$webhook_queue;
    self::$webhook_queue  = [];

    $url    = (string) get_option( self::OPTION_WEBHOOK_URL, '' );
    $secret = (string) get_option( self::OPTION_WEBHOOK_SECRET, '' );
    if ( '' === $url || '' === $secret ) {
      return;
    }

    foreach ( $queue as $user_id ) {
      $user = get_userdata( $user_id );
      // The customer may have been rolled back/deleted in the same
      // request, or the stage removed again: then there is no event.
      if ( ! $user || '' === (string) get_user_meta( $user_id, 'pn_cm_client_stage', true ) ) {
        continue;
      }

      $payload = [
        'version'   => 1,
        'id'        => wp_generate_uuid4(),
        'event'     => 'customer.created',
        'site'      => home_url( '/' ),
        'timestamp' => gmdate( 'c' ),
        'data'      => [
          'id'              => (int) $user_id,
          'name'            => (string) $user->display_name,
          'first_name'      => (string) get_user_meta( $user_id, 'first_name', true ),
          'last_name'       => (string) get_user_meta( $user_id, 'last_name', true ),
          'email'           => (string) $user->user_email,
          'phone'           => (string) ( get_user_meta( $user_id, 'phone', true ) ?: get_user_meta( $user_id, 'billing_phone', true ) ),
          'company'         => (string) get_user_meta( $user_id, 'billing_company', true ),
          'stage'           => (string) get_user_meta( $user_id, 'pn_cm_client_stage', true ),
          'source'          => (string) ( get_user_meta( $user_id, 'pn_cm_client_source', true ) ?: 'manual' ),
          'organization_id' => (int) get_user_meta( $user_id, 'pn_cm_organization_id', true ),
          'registered_at'   => (string) $user->user_registered,
        ],
      ];

      $body = wp_json_encode( $payload );
      if ( false === $body ) {
        continue;
      }

      $response = wp_remote_post( $url, [
        'timeout'     => 5,
        'redirection' => 3,
        'blocking'    => false,
        'headers'     => [
          'Content-Type'   => 'application/json',
          'X-PN-Event'     => 'customer.created',
          'X-PN-Signature' => 'sha256=' . hash_hmac( 'sha256', $body, $secret ),
          'User-Agent'     => 'PN-Customers-Manager/' . ( defined( 'PN_CUSTOMERS_MANAGER_VERSION' ) ? PN_CUSTOMERS_MANAGER_VERSION : '1.0.0' ) . '; ' . home_url( '/' ),
        ],
        'body'        => $body,
      ] );

      /**
       * Fires after a customer.created webhook delivery attempt.
       * Delivery is non-blocking, so $response carries no HTTP status.
       * No personal data beyond the customer user ID is passed.
       *
       * @param int              $user_id  Customer user ID.
       * @param array|WP_Error   $response wp_remote_post() result.
       */
      do_action( 'pn_cm_ai_webhook_customer_created_sent', $user_id, $response );
    }
  }

  // ── Virtual /llms.txt ───────────────────────────────────────────────

  /**
   * Rewrite rule for /llms.txt. The template_redirect handler also
   * matches the request path directly, so the document works even
   * before rewrite rules are flushed.
   */
  public static function register_llms_rewrite() {
    add_rewrite_rule( '^llms\.txt$', 'index.php?pn_cm_llms_txt=1', 'top' );
  }

  /**
   * @param string[] $vars Public query vars.
   * @return string[]
   */
  public static function filter_query_vars( $vars ) {
    $vars[] = 'pn_cm_llms_txt';
    return $vars;
  }

  /**
   * This plugin's llms.txt section, contributed to the shared suite
   * document. Contains no personal data.
   *
   * @param string[] $sections Sections collected so far.
   * @return string[]
   */
  public static function filter_pn_ai_llms_sections( $sections ) {
    if ( ! is_array( $sections ) ) {
      $sections = [];
    }
    if ( ! self::llms_enabled() ) {
      return $sections;
    }
    $sections[] = implode( "\n", [
      '## PN Customers Manager – CRM',
      '',
      'This site uses PN Customers Manager, a WordPress CRM with a sales pipeline, organizations, budgets and invoices. AI agents and automations can operate it through authenticated abilities; customer and invoice data is never public.',
      '',
      '- Abilities: `pn/customers-search` (search CRM customers), `pn/customer-create` (create/link a CRM customer), `pn/invoice-list` (list income/expense invoices).',
      '- Discovery index (schemas only): ' . rest_url( 'pn/v1/abilities' ),
      '- OpenAPI 3.0 document: ' . rest_url( 'pn/v1/openapi.json' ),
      '- REST endpoints: `GET ' . rest_url( 'pn/v1/customers' ) . '`, `POST ' . rest_url( 'pn/v1/customers' ) . '`, `GET ' . rest_url( 'pn/v1/invoices' ) . '`',
      '- Authentication: WordPress Application Passwords (HTTP Basic) for a user holding the CRM capability (`pn_cm_manage_crm`) for customers or the accounting capability (`edit_pn_cm_invoice`) for invoices.',
      '- Webhooks: a signed `customer.created` event (HMAC SHA-256, `X-PN-Signature` header) can be sent to an admin-configured URL when a customer enters the CRM.',
    ] );
    return $sections;
  }

  /**
   * Whether the current request is for /llms.txt at the site root
   * (accounting for subdirectory installs), via rewrite query var or
   * direct path match.
   *
   * @return bool
   */
  private static function is_llms_request() {
    if ( get_query_var( 'pn_cm_llms_txt' ) ) {
      return true;
    }
    if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
      return false;
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared against a fixed path below.
    $path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
    if ( ! is_string( $path ) ) {
      return false;
    }
    $home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
    if ( is_string( $home_path ) && '/' !== $home_path && 0 === strpos( $path, $home_path ) ) {
      $path = '/' . substr( $path, strlen( $home_path ) );
    }
    return '/llms.txt' === $path;
  }

  /**
   * Serve the combined PN Suite llms.txt document. Whichever PN plugin
   * handles the request first outputs the sections every enabled PN
   * plugin contributed through the pn_ai_llms_sections filter.
   */
  public static function serve_llms_txt() {
    if ( ! self::llms_enabled() || ! self::is_llms_request() ) {
      return;
    }
    $method = isset( $_SERVER['REQUEST_METHOD'] )
      ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
      : 'GET';
    if ( 'GET' !== $method && 'HEAD' !== $method ) {
      return;
    }

    $site_name        = get_bloginfo( 'name' );
    $site_description = get_bloginfo( 'description' );

    $lines   = [];
    $lines[] = '# ' . $site_name;
    $lines[] = '';
    if ( '' !== $site_description ) {
      $lines[] = '> ' . $site_description;
      $lines[] = '';
    }
    $lines[] = '- Home: ' . home_url( '/' );
    $lines[] = '- Sitemap: ' . home_url( '/wp-sitemap.xml' );
    $lines[] = '- PN Suite abilities index (schemas only, no personal data): ' . rest_url( 'pn/v1/abilities' );
    $lines[] = '- PN Suite OpenAPI document: ' . rest_url( 'pn/v1/openapi.json' );
    $lines[] = '';

    $sections = apply_filters( 'pn_ai_llms_sections', [] );
    if ( is_array( $sections ) ) {
      foreach ( $sections as $section ) {
        if ( is_string( $section ) && '' !== trim( $section ) ) {
          $lines[] = trim( $section );
          $lines[] = '';
        }
      }
    }

    $lines[] = '## Notes for AI agents';
    $lines[] = '';
    $lines[] = '- Authenticate with a WordPress Application Password belonging to a user with the capability each ability requires; anonymous access to personal or financial data is not available.';
    $lines[] = '- Start from the abilities index or the OpenAPI document above: they describe inputs, outputs, side effects and required permissions.';
    $lines[] = '';

    status_header( 200 );
    header( 'Content-Type: text/plain; charset=utf-8' );
    header( 'X-Robots-Tag: noindex' );
    header( 'X-Content-Type-Options: nosniff' );
    if ( 'HEAD' !== $method ) {
      // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text llms.txt document built from escaped site values and plugin sections.
      echo implode( "\n", $lines );
    }
    exit;
  }

  // ── Admin settings: "AI integrations" ───────────────────────────────

  /**
   * Settings submenu under PN Customers Manager. Administrators only:
   * it holds the webhook secret and the public-exposure toggles.
   */
  public static function register_settings_page() {
    add_submenu_page(
      'pn_customers_manager_options',
      esc_html__( 'AI integrations', 'pn-customers-manager' ),
      esc_html__( 'AI integrations', 'pn-customers-manager' ),
      'manage_options',
      'pn_customers_manager_ai',
      [ __CLASS__, 'render_settings_page' ]
    );
  }

  /**
   * Handle the settings form (admin-post.php). Capability + nonce
   * checked; the secret is only replaced when a new one is typed, and
   * is stored encrypted through the option filters above.
   */
  public static function handle_save_settings() {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'You do not have permission to change AI integration settings.', 'pn-customers-manager' ) );
    }
    check_admin_referer( 'pn_cm_ai_save_settings' );

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
    $input = isset( $_POST['pn_cm_ai'] ) && is_array( $_POST['pn_cm_ai'] )
      ? wp_unslash( $_POST['pn_cm_ai'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field sanitized below.
      : [];

    update_option( self::OPTION_ENABLED, ! empty( $input['enabled'] ) ? 'on' : 'off' );
    update_option( self::OPTION_PUBLIC_READ, ! empty( $input['public_read'] ) ? 'on' : 'off' );
    update_option( self::OPTION_LLMS, ! empty( $input['llms'] ) ? 'on' : 'off' );

    $notice = 'saved';

    $webhook_url = isset( $input['webhook_url'] ) ? esc_url_raw( trim( (string) $input['webhook_url'] ) ) : '';
    if ( '' !== $webhook_url ) {
      $scheme = wp_parse_url( $webhook_url, PHP_URL_SCHEME );
      if ( 'https' !== $scheme && 'http' !== $scheme ) {
        $webhook_url = '';
        $notice      = 'invalid_url';
      }
    }
    update_option( self::OPTION_WEBHOOK_URL, $webhook_url );

    if ( ! empty( $input['clear_secret'] ) ) {
      update_option( self::OPTION_WEBHOOK_SECRET, '' );
    } elseif ( isset( $input['webhook_secret'] ) && '' !== trim( (string) $input['webhook_secret'] ) ) {
      if ( ! self::secret_encryption_available() ) {
        // Never store the secret in plain text.
        $notice = 'no_sodium';
      } else {
        // The pre_update_option filter encrypts it (enc:v1:).
        update_option( self::OPTION_WEBHOOK_SECRET, trim( (string) $input['webhook_secret'] ) );
      }
    }

    // Pick up llms.txt toggle/rewrite changes immediately.
    self::register_llms_rewrite();
    flush_rewrite_rules( false );

    wp_safe_redirect( add_query_arg(
      [ 'page' => 'pn_customers_manager_ai', 'pn_cm_ai_notice' => $notice ],
      admin_url( 'admin.php' )
    ) );
    exit;
  }

  /**
   * Render the AI integrations settings screen.
   */
  public static function render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'You do not have permission to view AI integration settings.', 'pn-customers-manager' ) );
    }

    $enabled     = self::is_enabled();
    $public_read = self::public_read_enabled();
    $llms        = 'off' !== get_option( self::OPTION_LLMS, 'on' );
    $webhook_url = (string) get_option( self::OPTION_WEBHOOK_URL, '' );
    $has_secret  = '' !== (string) get_option( self::OPTION_WEBHOOK_SECRET, '' );

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag from our own redirect.
    $notice = isset( $_GET['pn_cm_ai_notice'] ) ? sanitize_key( wp_unslash( $_GET['pn_cm_ai_notice'] ) ) : '';
    $notices = [
      'saved'       => [ 'success', __( 'AI integration settings saved.', 'pn-customers-manager' ) ],
      'invalid_url' => [ 'error', __( 'The webhook URL was not saved: it must be a valid http(s) URL.', 'pn-customers-manager' ) ],
      'no_sodium'   => [ 'error', __( 'The webhook secret was not saved: the PHP sodium extension is unavailable, so it cannot be stored encrypted. Ask your host to enable sodium, then enter the secret again.', 'pn-customers-manager' ) ],
    ];
    ?>
    <div class="wrap">
      <h1><?php esc_html_e( 'PN Customers Manager — AI integrations', 'pn-customers-manager' ); ?></h1>
      <p>
        <?php esc_html_e( 'Let AI agents and automations discover and safely operate this CRM through the WordPress Abilities API and the pn/v1 REST namespace. Customer and invoice data always requires an authenticated user with the CRM/accounting capability (use a WordPress Application Password); only the discovery index, the OpenAPI document (schemas only) and llms.txt can be public, and each can be switched off below.', 'pn-customers-manager' ); ?>
      </p>

      <?php if ( isset( $notices[ $notice ] ) ) : ?>
        <div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> is-dismissible">
          <p><?php echo esc_html( $notices[ $notice ][1] ); ?></p>
        </div>
      <?php endif; ?>

      <?php if ( ! self::secret_encryption_available() ) : ?>
        <div class="notice notice-warning">
          <p><?php esc_html_e( 'The PHP sodium extension is not available on this server, so a webhook secret cannot be stored encrypted and will not be saved. Everything else on this screen still works.', 'pn-customers-manager' ); ?></p>
        </div>
      <?php endif; ?>

      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="pn_cm_ai_save_settings" />
        <?php wp_nonce_field( 'pn_cm_ai_save_settings' ); ?>

        <table class="form-table" role="presentation">
          <tr>
            <th scope="row"><?php esc_html_e( 'AI integrations', 'pn-customers-manager' ); ?></th>
            <td>
              <label>
                <input type="checkbox" name="pn_cm_ai[enabled]" value="1" <?php checked( $enabled ); ?> />
                <?php esc_html_e( 'Enable AI integrations for PN Customers Manager (abilities, pn/v1 REST endpoints, llms.txt section and the customer.created webhook)', 'pn-customers-manager' ); ?>
              </label>
              <p class="description"><?php esc_html_e( 'Write abilities always require an authenticated user with the CRM capability, even when this is on. Turning it off removes this plugin\'s abilities and data endpoints; other PN plugins are unaffected.', 'pn-customers-manager' ); ?></p>
            </td>
          </tr>
          <tr>
            <th scope="row"><?php esc_html_e( 'Public discovery', 'pn-customers-manager' ); ?></th>
            <td>
              <label>
                <input type="checkbox" name="pn_cm_ai[public_read]" value="1" <?php checked( $public_read ); ?> />
                <?php esc_html_e( 'Allow anonymous read of the PN abilities index and OpenAPI document (schemas only, no personal data)', 'pn-customers-manager' ); ?>
              </label>
              <p class="description">
                <?php
                printf(
                  /* translators: 1: abilities index URL, 2: OpenAPI URL. */
                  esc_html__( 'Index: %1$s — OpenAPI: %2$s. When off, both require a CRM manager or administrator account.', 'pn-customers-manager' ),
                  esc_html( rest_url( 'pn/v1/abilities' ) ),
                  esc_html( rest_url( 'pn/v1/openapi.json' ) )
                );
                ?>
              </p>
            </td>
          </tr>
          <tr>
            <th scope="row"><?php esc_html_e( 'llms.txt', 'pn-customers-manager' ); ?></th>
            <td>
              <label>
                <input type="checkbox" name="pn_cm_ai[llms]" value="1" <?php checked( $llms ); ?> />
                <?php esc_html_e( 'Serve a virtual /llms.txt describing this site and its PN abilities for AI search engines and agents', 'pn-customers-manager' ); ?>
              </label>
              <p class="description">
                <?php
                printf(
                  /* translators: %s: llms.txt URL. */
                  esc_html__( 'URL: %s. It contains no personal data. AI crawlers are not blocked by default; to opt out of AI crawling entirely, disallow the crawlers you do not want in your robots.txt (for example "User-agent: GPTBot" followed by "Disallow: /").', 'pn-customers-manager' ),
                  esc_html( home_url( '/llms.txt' ) )
                );
                ?>
              </p>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="pn-cm-ai-webhook-url"><?php esc_html_e( 'customer.created webhook URL', 'pn-customers-manager' ); ?></label></th>
            <td>
              <input type="url" class="regular-text" id="pn-cm-ai-webhook-url" name="pn_cm_ai[webhook_url]" value="<?php echo esc_attr( $webhook_url ); ?>" placeholder="https://example.com/hooks/pn" />
              <p class="description"><?php esc_html_e( 'When a customer enters the CRM (admin dashboard, AI ability, organization linking or GHL/Zoho sync), a signed JSON POST is sent here. Leave empty to disable. Delivery is best-effort with no retries, so bulk imports will send one webhook per new customer — clear the URL during large imports if that is not wanted.', 'pn-customers-manager' ); ?></p>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="pn-cm-ai-webhook-secret"><?php esc_html_e( 'Webhook signing secret', 'pn-customers-manager' ); ?></label></th>
            <td>
              <input type="password" class="regular-text" id="pn-cm-ai-webhook-secret" name="pn_cm_ai[webhook_secret]" value="" autocomplete="new-password" placeholder="<?php echo $has_secret ? esc_attr__( '•••••••• (stored, encrypted — type to replace)', 'pn-customers-manager' ) : esc_attr__( 'Type or generate a secret', 'pn-customers-manager' ); ?>" />
              <button type="button" class="button" id="pn-cm-ai-generate-secret"><?php esc_html_e( 'Generate', 'pn-customers-manager' ); ?></button>
              <?php if ( $has_secret ) : ?>
                <label style="margin-left:12px;">
                  <input type="checkbox" name="pn_cm_ai[clear_secret]" value="1" />
                  <?php esc_html_e( 'Remove stored secret', 'pn-customers-manager' ); ?>
                </label>
              <?php endif; ?>
              <p class="description">
                <?php esc_html_e( 'Stored encrypted, shown masked, and never included in the settings export. If the security keys/salts in wp-config.php are rotated, the stored secret can no longer be decrypted and must be entered again. No webhook is sent until both a URL and a secret are set. The receiver must verify the X-PN-Signature header: "sha256=" followed by the hex HMAC SHA-256 of the raw request body using this secret. Payload: {version: 1, id, event: "customer.created", site, timestamp, data: {id, name, first_name, last_name, email, phone, company, stage, source, organization_id, registered_at}}. Deduplicate on the payload id.', 'pn-customers-manager' ); ?>
              </p>
            </td>
          </tr>
        </table>

        <?php submit_button( __( 'Save AI integration settings', 'pn-customers-manager' ) ); ?>
      </form>

      <h2><?php esc_html_e( 'Abilities and endpoints', 'pn-customers-manager' ); ?></h2>
      <table class="widefat striped" style="max-width:1000px;">
        <thead>
          <tr>
            <th><?php esc_html_e( 'Ability', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'REST endpoint', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Required capability', 'pn-customers-manager' ); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ( self::ability_definitions() as $ability_id => $definition ) : ?>
            <tr>
              <td><code><?php echo esc_html( $ability_id ); ?></code><br /><?php echo esc_html( $definition['label'] ); ?></td>
              <td><code><?php echo esc_html( $definition['rest_method'] . ' ' . rest_url( ltrim( $definition['rest_route'], '/' ) ) ); ?></code></td>
              <td><?php echo esc_html( $definition['permission'] ); ?></td>
            </tr>
          <?php endforeach; ?>
          <tr>
            <td><?php esc_html_e( 'Discovery index (all PN plugins)', 'pn-customers-manager' ); ?></td>
            <td><code><?php echo esc_html( 'GET ' . rest_url( 'pn/v1/abilities' ) ); ?></code></td>
            <td><?php esc_html_e( 'Public-safe schemas only, unless public discovery is off above.', 'pn-customers-manager' ); ?></td>
          </tr>
          <tr>
            <td><?php esc_html_e( 'OpenAPI 3.0 document', 'pn-customers-manager' ); ?></td>
            <td><code><?php echo esc_html( 'GET ' . rest_url( 'pn/v1/openapi.json' ) ); ?></code></td>
            <td><?php esc_html_e( 'Public-safe schemas only, unless public discovery is off above.', 'pn-customers-manager' ); ?></td>
          </tr>
        </tbody>
      </table>
      <p class="description" style="max-width:1000px;">
        <?php esc_html_e( 'Authentication: create an Application Password for a CRM manager or administrator user under Users → Profile → Application Passwords, and send it as HTTP Basic credentials. Abilities are also registered with the WordPress Abilities API (category "pn-suite") on WordPress 6.9+.', 'pn-customers-manager' ); ?>
      </p>
    </div>
    <script>
    (function () {
      var button = document.getElementById('pn-cm-ai-generate-secret');
      var field = document.getElementById('pn-cm-ai-webhook-secret');
      if (!button || !field || !window.crypto || !window.crypto.getRandomValues) { return; }
      button.addEventListener('click', function () {
        var bytes = new Uint8Array(32);
        window.crypto.getRandomValues(bytes);
        var secret = '';
        bytes.forEach(function (b) { secret += ('0' + b.toString(16)).slice(-2); });
        field.type = 'text';
        field.value = secret;
        field.focus();
        field.select();
      });
    })();
    </script>
    <?php
  }
}
