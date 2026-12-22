<?php
/**
 * Stripe payment links for budgets and invoices (competitor-parity phase 1).
 *
 * Additive feature, intentionally self-contained like the AI layer
 * (class-pn-customers-manager-ai.php): it only reads existing budget/invoice
 * post meta and adds its own options, post meta, admin screens and REST
 * route. Nothing here runs until an administrator stores a Stripe secret
 * key: without a key the metabox explains that payments are not configured
 * and no payment link is ever shown on public documents or in the client
 * portal.
 *
 * Flow:
 * 1. An administrator stores the Stripe secret key and the webhook signing
 *    secret under PN Customers Manager -> Stripe payments. Both secrets are
 *    stored encrypted with the suite "enc:v1:" pattern (sodium secretbox,
 *    key derived from the wp-config.php salts, same scheme/key derivation
 *    as the AI layer), are masked in the UI and are never included in the
 *    settings export (the export only walks the options registry in
 *    PN_CUSTOMERS_MANAGER_Settings, which does not contain these options).
 * 2. From a budget/invoice edit screen, a user who can edit the document
 *    clicks "Create payment link". A Stripe Payment Link is created through
 *    the Stripe API with wp_remote_post() (no SDK) for the document total,
 *    with the document ID/type in the metadata (also copied to the
 *    PaymentIntent metadata). The URL is stored in post meta and shown in
 *    admin, on the public token document page and in the client portal; it
 *    can also be emailed to the client from the same metabox. (The plugin
 *    has no pre-existing "email document to client" flow - sending a
 *    budget/invoice only changes its status - so this metabox provides the
 *    email action for the payment link.)
 * 3. Stripe calls POST /wp-json/pn-cm/v1/stripe-webhook. The Stripe
 *    signature is verified (HMAC SHA-256 over "timestamp.raw-body" with a
 *    5-minute tolerance, compared with hash_equals()) before anything is
 *    processed. A verified payment records an income payment entry on the
 *    document (the existing payments system), marks the document as paid,
 *    writes an activity-log note and ofactivates the payment link so it
 *    cannot be paid twice. Processing is idempotent: Stripe retries and
 *    the checkout.session.completed + payment_intent.succeeded pair for
 *    the same payment are deduplicated by event ID and PaymentIntent ID.
 *
 * Amounts are sent to Stripe in the smallest currency unit (cents for
 * EUR/USD/...; zero-decimal currencies such as JPY are handled). The
 * currency is configurable and defaults to EUR (or the existing budget
 * currency setting when that is set).
 *
 * @link       padresenlanube.com/
 * @since      1.2.218
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 */
class PN_CUSTOMERS_MANAGER_Payments {

  const OPTION_ENABLED        = 'pn_customers_manager_stripe_enabled';
  const OPTION_SECRET_KEY     = 'pn_customers_manager_stripe_secret_key';
  const OPTION_WEBHOOK_SECRET = 'pn_customers_manager_stripe_webhook_secret';
  const OPTION_CURRENCY       = 'pn_customers_manager_stripe_currency';

  const META_LINK_URL      = 'pn_cm_stripe_payment_link_url';
  const META_LINK_ID       = 'pn_cm_stripe_payment_link_id';
  const META_AMOUNT_CENTS  = 'pn_cm_stripe_amount_cents';
  const META_CURRENCY      = 'pn_cm_stripe_currency';
  const META_CREATED_AT    = 'pn_cm_stripe_link_created_at';
  const META_PAID_AT       = 'pn_cm_stripe_paid_at';
  const META_PAYMENT_INTENT = 'pn_cm_stripe_payment_intent_id';
  const META_EVENT_IDS     = 'pn_cm_stripe_event_ids';

  const SECRET_PREFIX = 'enc:v1:';
  const REST_NAMESPACE = 'pn-cm/v1';
  const WEBHOOK_ROUTE  = '/stripe-webhook';
  const STRIPE_API     = 'https://api.stripe.com/v1/';
  const STRIPE_VERSION = '2024-06-20';
  const SIGNATURE_TOLERANCE = 300; // Seconds, Stripe's recommended default.

  /**
   * Register all hooks. Called once from the main plugin file.
   */
  public static function register() {
    // Transparent encryption of both secrets at rest. Registered
    // unconditionally so the settings screen can always read/write them.
    foreach ( [ self::OPTION_SECRET_KEY, self::OPTION_WEBHOOK_SECRET ] as $option ) {
      add_filter( 'pre_update_option_' . $option, [ __CLASS__, 'filter_encrypt_secret' ], 10, 3 );
      add_filter( 'pre_add_option_' . $option, [ __CLASS__, 'filter_encrypt_secret_new' ], 10, 2 );
      add_filter( 'option_' . $option, [ __CLASS__, 'filter_decrypt_secret' ] );
    }

    // Settings screen + form handler (administrators only).
    add_action( 'admin_menu', [ __CLASS__, 'register_settings_page' ], 21 );
    add_action( 'admin_post_pn_cm_stripe_save_settings', [ __CLASS__, 'handle_save_settings' ] );

    // Document metabox + actions (capability + nonce checked per action).
    add_action( 'add_meta_boxes', [ __CLASS__, 'register_meta_boxes' ] );
    add_action( 'admin_post_pn_cm_stripe_create_link', [ __CLASS__, 'handle_create_link' ] );
    add_action( 'admin_post_pn_cm_stripe_email_link', [ __CLASS__, 'handle_email_link' ] );
    add_action( 'admin_post_pn_cm_stripe_deactivate_link', [ __CLASS__, 'handle_deactivate_link' ] );
    add_action( 'admin_notices', [ __CLASS__, 'render_admin_notice' ] );

    // Stripe webhook. The route is public because Stripe cannot log in;
    // authenticity comes from the verified Stripe signature, checked
    // before any processing. No personal data is returned.
    add_action( 'rest_api_init', [ __CLASS__, 'register_rest_routes' ] );

    // "Pay now" banner on the public token document pages (the templates
    // call wp_footer()). Only rendered when a payment link exists for an
    // unpaid document and Stripe is configured.
    add_action( 'wp_footer', [ __CLASS__, 'render_public_pay_banner' ] );
  }

  // ── Settings helpers ────────────────────────────────────────────────

  /**
   * Master switch (default on; a secret key is still required).
   *
   * @return bool
   */
  public static function is_enabled() {
    return 'off' !== get_option( self::OPTION_ENABLED, 'on' );
  }

  /**
   * @return string Plain Stripe secret key, or '' when not stored/ofcryptable.
   */
  public static function get_secret_key() {
    return trim( (string) get_option( self::OPTION_SECRET_KEY, '' ) );
  }

  /**
   * @return string Plain webhook signing secret, or ''.
   */
  public static function get_webhook_secret() {
    return trim( (string) get_option( self::OPTION_WEBHOOK_SECRET, '' ) );
  }

  /**
   * Whether payment links can be created/shown at all.
   *
   * @return bool
   */
  public static function is_configured() {
    return self::is_enabled() && '' !== self::get_secret_key();
  }

  /**
   * Configured ISO currency code (uppercase). Defaults to the existing
   * budget currency setting, then EUR.
   *
   * @return string
   */
  public static function get_currency() {
    $currency = strtoupper( trim( (string) get_option( self::OPTION_CURRENCY, '' ) ) );
    if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
      $currency = strtoupper( trim( (string) get_option( 'pn_customers_manager_budget_currency', 'EUR' ) ) );
    }
    return preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : 'EUR';
  }

  /**
   * Zero-decimal currencies (amounts are already in the smallest unit).
   * Source: Stripe's zero-decimal currency list.
   *
   * @param string $currency Uppercase ISO code.
   * @return bool
   */
  public static function is_zero_decimal_currency( $currency ) {
    return in_array( strtoupper( $currency ), [
      'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA',
      'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ], true );
  }

  /**
   * Convert a major-unit amount (e.g. 121.00 EUR) to Stripe's smallest unit.
   *
   * @param float  $amount   Major units.
   * @param string $currency Uppercase ISO code.
   * @return int
   */
  public static function amount_to_cents( $amount, $currency ) {
    $factor = self::is_zero_decimal_currency( $currency ) ? 1 : 100;
    return (int) round( floatval( $amount ) * $factor );
  }

  /**
   * Convert Stripe's smallest unit back to major units.
   *
   * @param int    $cents    Smallest unit.
   * @param string $currency Uppercase ISO code.
   * @return float
   */
  public static function cents_to_amount( $cents, $currency ) {
    $factor = self::is_zero_decimal_currency( $currency ) ? 1 : 100;
    return round( intval( $cents ) / $factor, 2 );
  }

  /**
   * @return string Public webhook URL to paste into the Stripe dashboard.
   */
  public static function webhook_url() {
    return rest_url( self::REST_NAMESPACE . self::WEBHOOK_ROUTE );
  }

  // ── Document helpers (shared with the client portal) ────────────────

  /**
   * Normalized budget/invoice data, or null for any other post type.
   *
   * @param int $post_id Document post ID.
   * @return array|null { id, type ('budget'|'invoice'), post_type, title,
   *                      number, date, status, total, client_raw }
   */
  public static function get_document_info( $post_id ) {
    $post_id   = absint( $post_id );
    $post_type = $post_id ? get_post_type( $post_id ) : false;
    if ( 'pn_cm_budget' === $post_type ) {
      $type = 'budget';
    } elseif ( 'pn_cm_invoice' === $post_type ) {
      $type = 'invoice';
    } else {
      return null;
    }
    $prefix = 'pn_cm_' . $type . '_';
    return [
      'id'         => $post_id,
      'type'       => $type,
      'post_type'  => $post_type,
      'title'      => get_the_title( $post_id ),
      'number'     => (string) get_post_meta( $post_id, $prefix . 'number', true ),
      'date'       => (string) get_post_meta( $post_id, $prefix . 'date', true ),
      'status'     => (string) get_post_meta( $post_id, $prefix . 'status', true ),
      'total'      => floatval( get_post_meta( $post_id, $prefix . 'total', true ) ),
      'client_raw' => (string) get_post_meta( $post_id, $prefix . 'organization_id', true ),
    ];
  }

  /**
   * Whether a document can still be paid online.
   *
   * @param array|null $info From get_document_info().
   * @return bool
   */
  public static function is_payable( $info ) {
    return is_array( $info )
      && $info['total'] > 0
      && ! in_array( $info['status'], [ 'paid', 'cancelled', 'rejected' ], true );
  }

  /**
   * Stored payment link URL for display to the client. Empty when Stripe
   * is not configured (feature hidden), the document is not payable, or
   * no link has been created yet.
   *
   * @param int $post_id Document post ID.
   * @return string
   */
  public static function get_payment_link_url( $post_id ) {
    if ( ! self::is_configured() || ! self::is_payable( self::get_document_info( $post_id ) ) ) {
      return '';
    }
    $url = (string) get_post_meta( absint( $post_id ), self::META_LINK_URL, true );
    return ( $url && 0 === strpos( $url, 'https://' ) ) ? $url : '';
  }

  /**
   * Public token URL of a document, generating and storing a token when
   * the document does not have one yet (same generator the document
   * classes use on save).
   *
   * @param int $post_id Document post ID.
   * @return string '' when the post is not a budget/invoice.
   */
  public static function ensure_public_url( $post_id ) {
    $info = self::get_document_info( $post_id );
    if ( ! $info ) {
      return '';
    }
    $token_key = 'pn_cm_' . $info['type'] . '_token';
    $token     = (string) get_post_meta( $info['id'], $token_key, true );
    if ( '' === $token ) {
      $token = wp_generate_password( 32, false );
      update_post_meta( $info['id'], $token_key, $token );
    }
    if ( 'budget' === $info['type'] && class_exists( 'PN_CUSTOMERS_MANAGER_Post_Type_Budget' ) ) {
      return PN_CUSTOMERS_MANAGER_Post_Type_Budget::pn_cm_budget_get_public_url( $token );
    }
    if ( 'invoice' === $info['type'] && class_exists( 'PN_CUSTOMERS_MANAGER_Post_Type_Invoice' ) ) {
      return PN_CUSTOMERS_MANAGER_Post_Type_Invoice::pn_cm_invoice_get_public_url( $token );
    }
    return home_url( $info['type'] . '/' . $token );
  }

  /**
   * Client billing name/email for a document, using the existing billing
   * resolver (organization post or individual WordPress user).
   *
   * @param array $info From get_document_info().
   * @return array { name, email } (either may be '').
   */
  public static function get_client_contact( $info ) {
    $contact = [ 'name' => '', 'email' => '' ];
    if ( ! class_exists( 'PN_CUSTOMERS_MANAGER_Post_Type_Budget' ) || empty( $info['client_raw'] ) ) {
      return $contact;
    }
    $parsed = PN_CUSTOMERS_MANAGER_Post_Type_Budget::parse_client_selector_value( $info['client_raw'] );
    if ( empty( $parsed['id'] ) ) {
      return $contact;
    }
    $billing = PN_CUSTOMERS_MANAGER_Post_Type_Budget::get_billing_data( $parsed['type'], $parsed['id'] );
    $contact['name']  = isset( $billing['name'] ) ? (string) $billing['name'] : '';
    $contact['email'] = isset( $billing['email'] ) ? (string) $billing['email'] : '';
    return $contact;
  }

  /**
   * Human label like "Invoice INV-00012".
   *
   * @param array $info From get_document_info().
   * @return string
   */
  public static function document_label( $info ) {
    $kind = 'invoice' === $info['type']
      ? __( 'Invoice', 'pn-customers-manager' )
      : __( 'Budget', 'pn-customers-manager' );
    $number = '' !== $info['number'] ? $info['number'] : '#' . $info['id'];
    return $kind . ' ' . $number;
  }

  /**
   * Formatted total with currency code, e.g. "1.210,00 EUR".
   *
   * @param float  $amount   Major units.
   * @param string $currency Uppercase ISO code.
   * @return string
   */
  public static function format_amount( $amount, $currency ) {
    $decimals = self::is_zero_decimal_currency( $currency ) ? 0 : 2;
    return number_format_i18n( floatval( $amount ), $decimals ) . ' ' . strtoupper( $currency );
  }

  // ── Secret encryption (suite "enc:v1:" pattern) ─────────────────────
  //
  // Same scheme and key derivation as PN_CUSTOMERS_MANAGER_AI (and
  // MailPN/UsersPN): sodium_crypto_secretbox with a key derived from the
  // wp-config.php salts, stored with an "enc:v1:" prefix, transparent
  // through option filters. A secret is never stored in plain text: the
  // settings handler refuses to save one when sodium is unavailable.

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

  // ── Stripe API (wp_remote_post, no SDK) ─────────────────────────────

  /**
   * POST to the Stripe API with form-encoded parameters.
   *
   * @param string $path   API path below /v1/, e.g. 'payment_links'.
   * @param array  $params Nested parameters (Stripe bracket notation is
   *                       produced by the HTTP layer's form encoding).
   * @return array|WP_Error Decoded response body, or WP_Error with a
   *                        client-safe message (never the secret key).
   */
  private static function stripe_post( $path, $params ) {
    $secret = self::get_secret_key();
    if ( '' === $secret ) {
      return new WP_Error( 'pn_cm_stripe_no_key', __( 'Stripe is not configured: no secret key is stored.', 'pn-customers-manager' ) );
    }
    $response = wp_remote_post( self::STRIPE_API . $path, [
      'timeout' => 20,
      'headers' => [
        'Authorization'   => 'Bearer ' . $secret,
        'Stripe-Version'  => self::STRIPE_VERSION,
        'Idempotency-Key' => wp_generate_password( 32, false ),
      ],
      'body'    => $params,
    ] );
    if ( is_wp_error( $response ) ) {
      return new WP_Error( 'pn_cm_stripe_http', __( 'Could not reach Stripe. Please try again.', 'pn-customers-manager' ) );
    }
    $code = (int) wp_remote_retrieve_response_code( $response );
    $body = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
      $message = ( is_array( $body ) && ! empty( $body['error']['message'] ) )
        ? sanitize_text_field( $body['error']['message'] )
        : __( 'Stripe rejected the request.', 'pn-customers-manager' );
      return new WP_Error( 'pn_cm_stripe_api', $message, [ 'status' => $code ] );
    }
    return $body;
  }

  /**
   * Best-effort deactivation of a payment link so it cannot be paid again.
   * Failures are ignored: the document is already marked paid and the link
   * is hidden everywhere in the plugin.
   *
   * @param string $link_id Stripe payment link ID (plink_...).
   */
  private static function deactivate_link_remote( $link_id ) {
    if ( '' === $link_id || '' === self::get_secret_key() ) {
      return;
    }
    self::stripe_post( 'payment_links/' . rawurlencode( $link_id ), [ 'active' => 'false' ] );
  }

  // ── Admin: settings screen ──────────────────────────────────────────

  /**
   * Settings submenu under PN Customers Manager. Administrators only:
   * it holds the Stripe secrets.
   */
  public static function register_settings_page() {
    add_submenu_page(
      'pn_customers_manager_options',
      esc_html__( 'Stripe payments', 'pn-customers-manager' ),
      esc_html__( 'Stripe payments', 'pn-customers-manager' ),
      'manage_options',
      'pn_customers_manager_stripe',
      [ __CLASS__, 'render_settings_page' ]
    );
  }

  /**
   * Handle the settings form (admin-post.php). Capability + nonce checked;
   * each secret is only replaced when a new one is typed, and is stored
   * encrypted through the option filters above.
   */
  public static function handle_save_settings() {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'You do not have permission to change Stripe payment settings.', 'pn-customers-manager' ) );
    }
    check_admin_referer( 'pn_cm_stripe_save_settings' );

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
    $input = isset( $_POST['pn_cm_stripe'] ) && is_array( $_POST['pn_cm_stripe'] )
      ? wp_unslash( $_POST['pn_cm_stripe'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field sanitized below.
      : [];

    update_option( self::OPTION_ENABLED, ! empty( $input['enabled'] ) ? 'on' : 'off' );

    $notice = 'saved';

    $currency = isset( $input['currency'] ) ? strtoupper( sanitize_text_field( $input['currency'] ) ) : '';
    if ( preg_match( '/^[A-Z]{3}$/', $currency ) ) {
      update_option( self::OPTION_CURRENCY, $currency );
    } elseif ( '' !== $currency ) {
      $notice = 'invalid_currency';
    }

    $secrets = [
      'secret_key'     => [ self::OPTION_SECRET_KEY, '/^(sk|rk)_(test|live)_/' ],
      'webhook_secret' => [ self::OPTION_WEBHOOK_SECRET, '/^whsec_/' ],
    ];
    foreach ( $secrets as $field => $config ) {
      list( $option, $pattern ) = $config;
      if ( ! empty( $input[ 'clear_' . $field ] ) ) {
        update_option( $option, '' );
      } elseif ( isset( $input[ $field ] ) && '' !== trim( (string) $input[ $field ] ) ) {
        $value = trim( (string) $input[ $field ] );
        if ( ! preg_match( $pattern, $value ) ) {
          $notice = 'invalid_secret';
        } elseif ( ! self::secret_encryption_available() ) {
          // Never store a secret in plain text.
          $notice = 'no_sodium';
        } else {
          // The pre_update_option filter encrypts it (enc:v1:).
          update_option( $option, $value );
        }
      }
    }

    wp_safe_redirect( add_query_arg(
      [ 'page' => 'pn_customers_manager_stripe', 'pn_cm_stripe_notice' => $notice ],
      admin_url( 'admin.php' )
    ) );
    exit;
  }

  /**
   * Render the Stripe payments settings screen.
   */
  public static function render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
      wp_die( esc_html__( 'You do not have permission to view Stripe payment settings.', 'pn-customers-manager' ) );
    }

    $enabled       = self::is_enabled();
    $currency      = self::get_currency();
    $has_key       = '' !== self::get_secret_key();
    $has_webhook   = '' !== self::get_webhook_secret();
    $is_test_mode  = $has_key && false !== strpos( self::get_secret_key(), '_test_' );

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag from our own redirect.
    $notice = isset( $_GET['pn_cm_stripe_notice'] ) ? sanitize_key( wp_unslash( $_GET['pn_cm_stripe_notice'] ) ) : '';
    $notices = [
      'saved'            => [ 'success', __( 'Stripe payment settings saved.', 'pn-customers-manager' ) ],
      'invalid_currency' => [ 'error', __( 'The currency was not saved: use a 3-letter ISO code such as EUR or USD.', 'pn-customers-manager' ) ],
      'invalid_secret'   => [ 'error', __( 'A secret was not saved: the secret key must start with sk_test_, sk_live_, rk_test_ or rk_live_, and the webhook signing secret with whsec_.', 'pn-customers-manager' ) ],
      'no_sodium'        => [ 'error', __( 'The secret was not saved: the PHP sodium extension is unavailable, so it cannot be stored encrypted. Ask your host to enable sodium, then enter the secret again.', 'pn-customers-manager' ) ],
    ];
    ?>
    <div class="wrap">
      <h1><?php esc_html_e( 'PN Customers Manager — Stripe payments', 'pn-customers-manager' ); ?></h1>
      <p>
        <?php esc_html_e( 'Create a Stripe payment link for any budget or invoice and let the client pay online. The link appears in the document edit screen, on the public document page and in the client portal ([pn_customer_portal] shortcode). When Stripe confirms the payment, the document is automatically marked as paid and the payment is recorded in its payments list. Nothing is active until a secret key is stored below.', 'pn-customers-manager' ); ?>
      </p>

      <?php if ( isset( $notices[ $notice ] ) ) : ?>
        <div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> is-dismissible">
          <p><?php echo esc_html( $notices[ $notice ][1] ); ?></p>
        </div>
      <?php endif; ?>

      <?php if ( ! self::secret_encryption_available() ) : ?>
        <div class="notice notice-warning">
          <p><?php esc_html_e( 'The PHP sodium extension is not available on this server, so Stripe secrets cannot be stored encrypted and will not be saved. Ask your host to enable sodium.', 'pn-customers-manager' ); ?></p>
        </div>
      <?php endif; ?>

      <?php if ( $has_key && ! $has_webhook ) : ?>
        <div class="notice notice-warning">
          <p><?php esc_html_e( 'A secret key is stored but no webhook signing secret yet: payment links can be created, but paid documents will not be marked as paid automatically until the webhook below is configured in Stripe and its signing secret is stored here.', 'pn-customers-manager' ); ?></p>
        </div>
      <?php endif; ?>

      <h2><?php esc_html_e( 'How to configure Stripe', 'pn-customers-manager' ); ?></h2>
      <ol style="max-width:1000px;">
        <li><?php esc_html_e( 'In the Stripe dashboard, go to Developers → API keys and copy the Secret key (use a test-mode key, sk_test_…, while testing). Paste it below. A restricted key (rk_…) also works if it can write Payment Links and PaymentIntents.', 'pn-customers-manager' ); ?></li>
        <li>
          <?php esc_html_e( 'In the Stripe dashboard, go to Developers → Webhooks → Add endpoint, paste this webhook URL and select the events checkout.session.completed, checkout.session.async_payment_succeeded and payment_intent.succeeded:', 'pn-customers-manager' ); ?>
          <br /><code><?php echo esc_html( self::webhook_url() ); ?></code>
        </li>
        <li><?php esc_html_e( 'Copy the endpoint Signing secret (whsec_…) shown by Stripe and paste it below. Use the signing secret of the same mode (test/live) as the secret key.', 'pn-customers-manager' ); ?></li>
        <li><?php esc_html_e( 'Open any budget or invoice and use the "Stripe payment link" box to create the link, then share it or email it to the client from that box.', 'pn-customers-manager' ); ?></li>
      </ol>

      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="pn_cm_stripe_save_settings" />
        <?php wp_nonce_field( 'pn_cm_stripe_save_settings' ); ?>

        <table class="form-table" role="presentation">
          <tr>
            <th scope="row"><?php esc_html_e( 'Stripe payments', 'pn-customers-manager' ); ?></th>
            <td>
              <label>
                <input type="checkbox" name="pn_cm_stripe[enabled]" value="1" <?php checked( $enabled ); ?> />
                <?php esc_html_e( 'Enable Stripe payment links for budgets and invoices', 'pn-customers-manager' ); ?>
              </label>
              <p class="description">
                <?php
                if ( ! $has_key ) {
                  esc_html_e( 'Currently inactive: no secret key is stored, so no payment button is shown anywhere.', 'pn-customers-manager' );
                } elseif ( $is_test_mode ) {
                  esc_html_e( 'Currently in test mode (test secret key): payments use Stripe test cards and no real money moves.', 'pn-customers-manager' );
                } else {
                  esc_html_e( 'Currently in live mode.', 'pn-customers-manager' );
                }
                ?>
              </p>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="pn-cm-stripe-secret-key"><?php esc_html_e( 'Stripe secret key', 'pn-customers-manager' ); ?></label></th>
            <td>
              <input type="password" class="regular-text" id="pn-cm-stripe-secret-key" name="pn_cm_stripe[secret_key]" value="" autocomplete="new-password" placeholder="<?php echo $has_key ? esc_attr__( '•••••••• (stored, encrypted — type to replace)', 'pn-customers-manager' ) : esc_attr__( 'sk_test_… or sk_live_…', 'pn-customers-manager' ); ?>" />
              <?php if ( $has_key ) : ?>
                <label style="margin-left:12px;">
                  <input type="checkbox" name="pn_cm_stripe[clear_secret_key]" value="1" />
                  <?php esc_html_e( 'Remove stored key', 'pn-customers-manager' ); ?>
                </label>
              <?php endif; ?>
              <p class="description"><?php esc_html_e( 'Stored encrypted, shown masked, and never included in the settings export. If the security keys/salts in wp-config.php are rotated, the stored key can no longer be decrypted and must be entered again.', 'pn-customers-manager' ); ?></p>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="pn-cm-stripe-webhook-secret"><?php esc_html_e( 'Webhook signing secret', 'pn-customers-manager' ); ?></label></th>
            <td>
              <input type="password" class="regular-text" id="pn-cm-stripe-webhook-secret" name="pn_cm_stripe[webhook_secret]" value="" autocomplete="new-password" placeholder="<?php echo $has_webhook ? esc_attr__( '•••••••• (stored, encrypted — type to replace)', 'pn-customers-manager' ) : esc_attr__( 'whsec_…', 'pn-customers-manager' ); ?>" />
              <?php if ( $has_webhook ) : ?>
                <label style="margin-left:12px;">
                  <input type="checkbox" name="pn_cm_stripe[clear_webhook_secret]" value="1" />
                  <?php esc_html_e( 'Remove stored secret', 'pn-customers-manager' ); ?>
                </label>
              <?php endif; ?>
              <p class="description"><?php esc_html_e( 'From the webhook endpoint you create in Stripe (see the steps above). Every webhook call is signature-verified with this secret before anything is processed. Stored encrypted and masked, like the secret key.', 'pn-customers-manager' ); ?></p>
            </td>
          </tr>
          <tr>
            <th scope="row"><label for="pn-cm-stripe-currency"><?php esc_html_e( 'Currency', 'pn-customers-manager' ); ?></label></th>
            <td>
              <input type="text" class="small-text" id="pn-cm-stripe-currency" name="pn_cm_stripe[currency]" value="<?php echo esc_attr( $currency ); ?>" maxlength="3" style="text-transform:uppercase;" />
              <p class="description"><?php esc_html_e( '3-letter ISO code charged by the payment links (EUR by default). It must be a currency your Stripe account can charge. Existing links keep the currency they were created with.', 'pn-customers-manager' ); ?></p>
            </td>
          </tr>
        </table>

        <?php submit_button( __( 'Save Stripe payment settings', 'pn-customers-manager' ) ); ?>
      </form>

      <h2><?php esc_html_e( 'Client portal', 'pn-customers-manager' ); ?></h2>
      <p style="max-width:1000px;">
        <?php esc_html_e( 'Add the [pn_customer_portal] shortcode to any page. Logged-in clients (for example with the Client - PN role, signing in through UsersPN or the normal WordPress login) see only their own budgets and invoices there, with status, total, a link to view each document and a Pay now button when a payment link exists. Visitors who are not logged in only see a login link.', 'pn-customers-manager' ); ?>
      </p>
    </div>
    <?php
  }

  // ── Admin: document metabox + actions ───────────────────────────────

  /**
   * Add the payment link metabox to budget and invoice edit screens.
   */
  public static function register_meta_boxes() {
    foreach ( [ 'pn_cm_budget', 'pn_cm_invoice' ] as $post_type ) {
      add_meta_box(
        'pn_cm_stripe_payment_link',
        esc_html__( 'Stripe payment link', 'pn-customers-manager' ),
        [ __CLASS__, 'render_meta_box' ],
        $post_type,
        'side',
        'default'
      );
    }
  }

  /**
   * Nonce-protected admin-post URL for a document action. Links (instead
   * of nested forms) are used because the metabox sits inside the post
   * edit form; the nonce + capability check run in each handler.
   *
   * @param string $action  admin-post action suffix.
   * @param int    $post_id Document post ID.
   * @param array  $extra   Extra query args.
   * @return string
   */
  private static function action_url( $action, $post_id, $extra = [] ) {
    $url = add_query_arg(
      array_merge( [ 'action' => 'pn_cm_stripe_' . $action, 'post_id' => absint( $post_id ) ], $extra ),
      admin_url( 'admin-post.php' )
    );
    return wp_nonce_url( $url, 'pn_cm_stripe_' . $action . '_' . absint( $post_id ) );
  }

  /**
   * Render the metabox.
   *
   * @param WP_Post $post Document being edited.
   */
  public static function render_meta_box( $post ) {
    $info = self::get_document_info( $post->ID );
    if ( ! $info ) {
      return;
    }

    if ( ! self::is_configured() ) {
      echo '<p>' . esc_html__( 'Stripe payments are not configured, so clients cannot pay this document online yet.', 'pn-customers-manager' ) . '</p>';
      if ( current_user_can( 'manage_options' ) ) {
        printf(
          '<p><a href="%s">%s</a></p>',
          esc_url( admin_url( 'admin.php?page=pn_customers_manager_stripe' ) ),
          esc_html__( 'Configure Stripe payments', 'pn-customers-manager' )
        );
      }
      return;
    }

    $currency = self::get_currency();
    echo '<p>' . esc_html( sprintf(
      /* translators: %s: formatted document total with currency. */
      __( 'Document total: %s', 'pn-customers-manager' ),
      self::format_amount( $info['total'], $currency )
    ) ) . '</p>';

    if ( 'paid' === $info['status'] ) {
      $paid_at = (string) get_post_meta( $info['id'], self::META_PAID_AT, true );
      echo '<p><strong>' . esc_html__( 'Paid', 'pn-customers-manager' ) . '</strong>';
      if ( '' !== $paid_at ) {
        echo ' — ' . esc_html( sprintf(
          /* translators: %s: payment date/time. */
          __( 'Stripe payment received on %s.', 'pn-customers-manager' ),
          $paid_at
        ) );
      }
      echo '</p>';
      return;
    }

    if ( 'publish' !== get_post_status( $info['id'] ) ) {
      echo '<p>' . esc_html__( 'Publish/save this document first; then you can create its Stripe payment link here.', 'pn-customers-manager' ) . '</p>';
      return;
    }

    if ( ! self::is_payable( $info ) ) {
      echo '<p>' . esc_html__( 'This document cannot be paid online (no total, or it is cancelled/rejected).', 'pn-customers-manager' ) . '</p>';
      return;
    }

    $link_url   = (string) get_post_meta( $info['id'], self::META_LINK_URL, true );
    $link_cents = (int) get_post_meta( $info['id'], self::META_AMOUNT_CENTS, true );
    $link_curr  = (string) get_post_meta( $info['id'], self::META_CURRENCY, true );
    $current_cents = self::amount_to_cents( $info['total'], $currency );
    $link_stale = '' !== $link_url && ( $link_cents !== $current_cents || strtoupper( $link_curr ) !== $currency );

    if ( '' !== $link_url ) {
      echo '<p><label for="pn-cm-stripe-link-url">' . esc_html__( 'Payment link', 'pn-customers-manager' ) . '</label>';
      echo '<input type="text" id="pn-cm-stripe-link-url" class="widefat" readonly value="' . esc_attr( $link_url ) . '" onclick="this.select();" /></p>';
      if ( $link_stale ) {
        echo '<p><strong>' . esc_html( sprintf(
          /* translators: %s: formatted amount the existing link charges. */
          __( 'The total or currency changed since this link was created (it charges %s). Create a new link to charge the current total.', 'pn-customers-manager' ),
          self::format_amount( self::cents_to_amount( $link_cents, $link_curr ? $link_curr : $currency ), $link_curr ? $link_curr : $currency )
        ) ) . '</strong></p>';
      } else {
        echo '<p class="description">' . esc_html__( 'Shown on the public document page and in the client portal until the document is paid.', 'pn-customers-manager' ) . '</p>';
      }
    }

    echo '<p>';
    if ( '' === $link_url ) {
      printf(
        '<a class="button button-primary" href="%s">%s</a>',
        esc_url( self::action_url( 'create_link', $info['id'] ) ),
        esc_html__( 'Create payment link', 'pn-customers-manager' )
      );
    } else {
      printf(
        '<a class="button" href="%s" target="_blank" rel="noopener noreferrer">%s</a> ',
        esc_url( $link_url ),
        esc_html__( 'Open link', 'pn-customers-manager' )
      );
      printf(
        '<a class="button" href="%s">%s</a>',
        esc_url( self::action_url( 'create_link', $info['id'], [ 'force' => 1 ] ) ),
        esc_html__( 'Create new link', 'pn-customers-manager' )
      );
    }
    echo '</p>';

    if ( '' !== $link_url ) {
      $contact = self::get_client_contact( $info );
      echo '<p>';
      if ( '' !== $contact['email'] && is_email( $contact['email'] ) ) {
        printf(
          '<a class="button" href="%s">%s</a> ',
          esc_url( self::action_url( 'email_link', $info['id'] ) ),
          esc_html( sprintf(
            /* translators: %s: client email address. */
            __( 'Email link to %s', 'pn-customers-manager' ),
            $contact['email']
          ) )
        );
      } else {
        echo '<span class="description">' . esc_html__( 'No client email on file, so the link cannot be emailed from here.', 'pn-customers-manager' ) . '</span> ';
      }
      printf(
        '<a class="button-link-delete" href="%s">%s</a>',
        esc_url( self::action_url( 'deactivate_link', $info['id'] ) ),
        esc_html__( 'Deactivate link', 'pn-customers-manager' )
      );
      echo '</p>';
    }
  }

  /**
   * Shared guard for document actions: valid document, user can edit it,
   * nonce verified. Dies with a permission message otherwise.
   *
   * @param string $action Action suffix used in the nonce.
   * @return array Document info.
   */
  private static function guard_document_action( $action ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below.
    $post_id = isset( $_REQUEST['post_id'] ) ? absint( wp_unslash( $_REQUEST['post_id'] ) ) : 0;
    $info    = self::get_document_info( $post_id );
    if ( ! $info || ! current_user_can( 'edit_post', $post_id ) ) {
      wp_die( esc_html__( 'You do not have permission to manage payment links for this document.', 'pn-customers-manager' ) );
    }
    check_admin_referer( 'pn_cm_stripe_' . $action . '_' . $post_id );
    return $info;
  }

  /**
   * Redirect back to the document edit screen with a notice code.
   *
   * @param int    $post_id Document post ID.
   * @param string $notice  Notice code (see render_admin_notice()).
   * @param string $detail  Optional detail shown to the acting user only
   *                        (kept in a short-lived per-user transient).
   */
  private static function redirect_with_notice( $post_id, $notice, $detail = '' ) {
    if ( '' !== $detail ) {
      set_transient( 'pn_cm_stripe_notice_detail_' . get_current_user_id(), sanitize_text_field( $detail ), MINUTE_IN_SECONDS );
    }
    $url = add_query_arg(
      [ 'post' => absint( $post_id ), 'action' => 'edit', 'pn_cm_stripe_notice' => $notice ],
      admin_url( 'post.php' )
    );
    wp_safe_redirect( $url );
    exit;
  }

  /**
   * Admin notice after a document action (edit screen only).
   */
  public static function render_admin_notice() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag from our own redirect.
    $notice = isset( $_GET['pn_cm_stripe_notice'] ) ? sanitize_key( wp_unslash( $_GET['pn_cm_stripe_notice'] ) ) : '';
    if ( '' === $notice ) {
      return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only.
    $post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
    if ( ! $post_id || ! self::get_document_info( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
      return;
    }
    $messages = [
      'link_created'    => [ 'success', __( 'Stripe payment link created. It is now shown on the public document page and in the client portal.', 'pn-customers-manager' ) ],
      'link_exists'     => [ 'info', __( 'A payment link for the current total already exists, so it was kept. Use "Create new link" to replace it.', 'pn-customers-manager' ) ],
      'link_emailed'    => [ 'success', __( 'Payment link emailed to the client.', 'pn-customers-manager' ) ],
      'link_ofactivated' => [ 'success', __( 'Payment link deactivated and removed from the document.', 'pn-customers-manager' ) ],
      'not_configured'  => [ 'error', __( 'Stripe is not configured: store a secret key under Stripe payments first.', 'pn-customers-manager' ) ],
      'not_payable'     => [ 'error', __( 'This document cannot be paid online (already paid/cancelled/rejected, or its total is zero).', 'pn-customers-manager' ) ],
      'no_client_email' => [ 'error', __( 'No client email is on file for this document, so the payment link was not emailed.', 'pn-customers-manager' ) ],
      'email_failed'    => [ 'error', __( 'The email could not be sent. Check the site mail configuration and try again.', 'pn-customers-manager' ) ],
      'stripe_error'    => [ 'error', __( 'Stripe could not create the payment link.', 'pn-customers-manager' ) ],
    ];
    if ( ! isset( $messages[ $notice ] ) ) {
      return;
    }
    list( $type, $message ) = $messages[ $notice ];
    $detail = get_transient( 'pn_cm_stripe_notice_detail_' . get_current_user_id() );
    if ( $detail ) {
      delete_transient( 'pn_cm_stripe_notice_detail_' . get_current_user_id() );
      $message .= ' ' . $detail;
    }
    printf(
      '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
      esc_attr( $type ),
      esc_html( $message )
    );
  }

  /**
   * Create (or reuse) the Stripe Payment Link for a document.
   */
  public static function handle_create_link() {
    $info = self::guard_document_action( 'create_link' );
    if ( ! self::is_configured() ) {
      self::redirect_with_notice( $info['id'], 'not_configured' );
    }
    if ( ! self::is_payable( $info ) || 'publish' !== get_post_status( $info['id'] ) ) {
      self::redirect_with_notice( $info['id'], 'not_payable' );
    }

    $currency = self::get_currency();
    $cents    = self::amount_to_cents( $info['total'], $currency );
    if ( $cents < 1 ) {
      self::redirect_with_notice( $info['id'], 'not_payable' );
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in guard_document_action().
    $force = ! empty( $_REQUEST['force'] );
    $existing_url   = (string) get_post_meta( $info['id'], self::META_LINK_URL, true );
    $existing_id    = (string) get_post_meta( $info['id'], self::META_LINK_ID, true );
    $existing_cents = (int) get_post_meta( $info['id'], self::META_AMOUNT_CENTS, true );
    $existing_curr  = strtoupper( (string) get_post_meta( $info['id'], self::META_CURRENCY, true ) );
    if ( ! $force && '' !== $existing_url && $existing_cents === $cents && $existing_curr === $currency ) {
      self::redirect_with_notice( $info['id'], 'link_exists' );
    }

    $label = self::document_label( $info );
    $name  = $label . ( '' !== $info['title'] ? ' — ' . $info['title'] : '' );
    $metadata = [
      'pn_cm_document_id'   => (string) $info['id'],
      'pn_cm_document_type' => $info['type'],
      'pn_cm_site'          => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
    ];

    $params = [
      'line_items' => [
        [
          'quantity'   => 1,
          'price_data' => [
            'currency'     => strtolower( $currency ),
            'unit_amount'  => $cents,
            'product_data' => [ 'name' => mb_substr( $name, 0, 250 ) ],
          ],
        ],
      ],
      'metadata'            => $metadata,
      // Copied onto the PaymentIntent, so payment_intent.succeeded can be
      // matched to the document even without a checkout session.
      'payment_intent_data' => [ 'metadata' => $metadata ],
      'after_completion'    => [
        'type'     => 'redirect',
        'redirect' => [ 'url' => self::ensure_public_url( $info['id'] ) ],
      ],
    ];

    $result = self::stripe_post( 'payment_links', $params );
    if ( is_wp_error( $result ) || empty( $result['url'] ) || empty( $result['id'] ) ) {
      $detail = is_wp_error( $result ) ? $result->get_error_message() : '';
      self::redirect_with_notice( $info['id'], 'stripe_error', $detail );
    }

    update_post_meta( $info['id'], self::META_LINK_URL, esc_url_raw( $result['url'] ) );
    update_post_meta( $info['id'], self::META_LINK_ID, sanitize_text_field( $result['id'] ) );
    update_post_meta( $info['id'], self::META_AMOUNT_CENTS, $cents );
    update_post_meta( $info['id'], self::META_CURRENCY, $currency );
    update_post_meta( $info['id'], self::META_CREATED_AT, current_time( 'mysql' ) );

    // Retire the replaced link so only one live link exists per document.
    if ( '' !== $existing_id && $existing_id !== $result['id'] ) {
      self::deactivate_link_remote( $existing_id );
    }

    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Activity_Log' ) ) {
      PN_CUSTOMERS_MANAGER_Activity_Log::log(
        'payment_link_created',
        $info['type'],
        $info['id'],
        $info['title'],
        sprintf(
          /* translators: 1: document label, 2: formatted amount. */
          __( 'Stripe payment link created for %1$s (%2$s)', 'pn-customers-manager' ),
          $label,
          self::format_amount( $info['total'], $currency )
        )
      );
    }

    self::redirect_with_notice( $info['id'], 'link_created' );
  }

  /**
   * Email the existing payment link to the document's client.
   */
  public static function handle_email_link() {
    $info = self::guard_document_action( 'email_link' );
    $link_url = self::get_payment_link_url( $info['id'] );
    if ( '' === $link_url ) {
      self::redirect_with_notice( $info['id'], self::is_configured() ? 'not_payable' : 'not_configured' );
    }
    $contact = self::get_client_contact( $info );
    if ( '' === $contact['email'] || ! is_email( $contact['email'] ) ) {
      self::redirect_with_notice( $info['id'], 'no_client_email' );
    }

    $label       = self::document_label( $info );
    $currency    = strtoupper( (string) get_post_meta( $info['id'], self::META_CURRENCY, true ) ) ?: self::get_currency();
    $amount      = self::format_amount( $info['total'], $currency );
    $public_url  = self::ensure_public_url( $info['id'] );
    $site_name   = get_bloginfo( 'name' );

    $subject = sprintf(
      /* translators: 1: document label, 2: formatted amount. */
      __( 'Payment link for %1$s (%2$s)', 'pn-customers-manager' ),
      $label,
      $amount
    );
    $greeting = '' !== $contact['name']
      ? sprintf(
          /* translators: %s: client name. */
          __( 'Hello %s,', 'pn-customers-manager' ),
          $contact['name']
        )
      : __( 'Hello,', 'pn-customers-manager' );

    // Same content and order as before, delivered through the
    // plugin mailer (MailPN when active, templated wp_mail()
    // otherwise); the pay link becomes the template's button.
    $cta_text = __( 'Pay now with Stripe', 'pn-customers-manager' );
    $fragment = PN_CUSTOMERS_MANAGER_Mailer::fragment(
      '',
      [
        esc_html( $greeting ),
        esc_html( sprintf(
          /* translators: 1: document label, 2: formatted amount, 3: site name. */
          __( 'You can pay %1$s (%2$s) online by card through our secure Stripe payment page:', 'pn-customers-manager' ),
          $label,
          $amount
        ) ),
      ],
      $cta_text,
      $link_url
    );
    if ( '' !== $public_url ) {
      $fragment .= '<p style="margin:0 0 16px;">' . esc_html__( 'You can view the document here:', 'pn-customers-manager' )
        . ' <a href="' . esc_url( $public_url ) . '">' . esc_html( $public_url ) . '</a></p>';
    }
    $fragment .= '<p style="margin:0 0 16px;">' . esc_html( $site_name ) . '</p>';

    $sent = PN_CUSTOMERS_MANAGER_Mailer::send_to_email(
      $contact['email'],
      $subject,
      $fragment,
      'payment_link',
      (int) $info['id'],
      $cta_text,
      $link_url
    );
    if ( ! $sent ) {
      self::redirect_with_notice( $info['id'], 'email_failed' );
    }

    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Activity_Log' ) ) {
      PN_CUSTOMERS_MANAGER_Activity_Log::log(
        'payment_link_emailed',
        $info['type'],
        $info['id'],
        $info['title'],
        sprintf(
          /* translators: 1: document label, 2: client email. */
          __( 'Stripe payment link for %1$s emailed to %2$s', 'pn-customers-manager' ),
          $label,
          $contact['email']
        )
      );
    }

    self::redirect_with_notice( $info['id'], 'link_emailed' );
  }

  /**
   * Deactivate the payment link at Stripe and remove it from the document.
   */
  public static function handle_deactivate_link() {
    $info    = self::guard_document_action( 'deactivate_link' );
    $link_id = (string) get_post_meta( $info['id'], self::META_LINK_ID, true );
    self::deactivate_link_remote( $link_id );
    delete_post_meta( $info['id'], self::META_LINK_URL );
    delete_post_meta( $info['id'], self::META_LINK_ID );
    delete_post_meta( $info['id'], self::META_AMOUNT_CENTS );
    delete_post_meta( $info['id'], self::META_CURRENCY );
    delete_post_meta( $info['id'], self::META_CREATED_AT );

    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Activity_Log' ) ) {
      PN_CUSTOMERS_MANAGER_Activity_Log::log(
        'payment_link_ofactivated',
        $info['type'],
        $info['id'],
        $info['title'],
        sprintf(
          /* translators: %s: document label. */
          __( 'Stripe payment link deactivated for %s', 'pn-customers-manager' ),
          self::document_label( $info )
        )
      );
    }

    self::redirect_with_notice( $info['id'], 'link_ofactivated' );
  }

  // ── Public document page: pay banner ────────────────────────────────

  /**
   * Render a fixed "Pay now" banner on public token document pages.
   * The document ID comes from the query vars the existing template
   * redirects set (pn_cm_budget_id / pn_cm_invoice_id), so this only
   * appears on those pages. The link itself is the capability: anyone
   * who can already view the document can pay it, exactly like the
   * token URL they arrived with.
   */
  public static function render_public_pay_banner() {
    $post_id = absint( get_query_var( 'pn_cm_budget_id' ) );
    if ( ! $post_id ) {
      $post_id = absint( get_query_var( 'pn_cm_invoice_id' ) );
    }
    if ( ! $post_id ) {
      return;
    }
    $info = self::get_document_info( $post_id );
    if ( ! $info ) {
      return;
    }

    if ( 'paid' === $info['status'] && '' !== (string) get_post_meta( $post_id, self::META_PAID_AT, true ) ) {
      ?>
      <div class="pn-cm-stripe-pay-banner" style="position:fixed;left:0;right:0;bottom:0;z-index:9999;background:#14532d;color:#fff;padding:14px 20px;text-align:center;font-family:inherit;">
        <?php esc_html_e( 'Paid — thank you. This document has been paid online.', 'pn-customers-manager' ); ?>
      </div>
      <?php
      return;
    }

    $link_url = self::get_payment_link_url( $post_id );
    if ( '' === $link_url ) {
      return;
    }
    $currency = strtoupper( (string) get_post_meta( $post_id, self::META_CURRENCY, true ) ) ?: self::get_currency();
    ?>
    <div class="pn-cm-stripe-pay-banner" style="position:fixed;left:0;right:0;bottom:0;z-index:9999;background:#1f2937;color:#fff;padding:14px 20px;text-align:center;font-family:inherit;box-shadow:0 -2px 12px rgba(0,0,0,.25);">
      <span style="margin-right:16px;">
        <?php
        echo esc_html( sprintf(
          /* translators: 1: document label, 2: formatted amount. */
          __( 'Pay %1$s online: %2$s', 'pn-customers-manager' ),
          self::document_label( $info ),
          self::format_amount( $info['total'], $currency )
        ) );
        ?>
      </span>
      <a href="<?php echo esc_url( $link_url ); ?>" style="display:inline-block;background:#635bff;color:#fff;padding:10px 22px;border-radius:6px;text-decoration:none;font-weight:600;">
        <?php esc_html_e( 'Pay securely with Stripe', 'pn-customers-manager' ); ?>
      </a>
    </div>
    <?php
  }

  // ── Stripe webhook ──────────────────────────────────────────────────

  /**
   * Register the webhook route.
   */
  public static function register_rest_routes() {
    register_rest_route( self::REST_NAMESPACE, self::WEBHOOK_ROUTE, [
      'methods'             => 'POST',
      'callback'            => [ __CLASS__, 'handle_webhook' ],
      // Stripe cannot authenticate as a WordPress user. Authenticity is
      // established by verifying the Stripe signature inside the handler,
      // before any processing; nothing is returned but an acknowledgement.
      'permission_callback' => '__return_true',
    ] );
  }

  /**
   * Verify a Stripe-Signature header against the raw payload.
   *
   * @param string $payload   Raw request body.
   * @param string $header    Stripe-Signature header value.
   * @param string $secret    Webhook signing secret (whsec_...).
   * @param int    $now       Current Unix timestamp (injectable for tests).
   * @return bool
   */
  public static function verify_stripe_signature( $payload, $header, $secret, $now = null ) {
    if ( '' === $payload || '' === $header || '' === $secret ) {
      return false;
    }
    $timestamp  = null;
    $signatures = [];
    foreach ( explode( ',', $header ) as $part ) {
      $pair = explode( '=', trim( $part ), 2 );
      if ( 2 !== count( $pair ) ) {
        continue;
      }
      if ( 't' === $pair[0] ) {
        $timestamp = $pair[1];
      } elseif ( 'v1' === $pair[0] ) {
        $signatures[] = $pair[1];
      }
    }
    if ( null === $timestamp || ! ctype_digit( (string) $timestamp ) || empty( $signatures ) ) {
      return false;
    }
    $now = null === $now ? time() : (int) $now;
    if ( abs( $now - (int) $timestamp ) > self::SIGNATURE_TOLERANCE ) {
      return false;
    }
    $expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
    foreach ( $signatures as $signature ) {
      if ( hash_equals( $expected, $signature ) ) {
        return true;
      }
    }
    return false;
  }

  /**
   * Webhook handler. Signature first, then idempotent processing.
   * Always acknowledges verified events for other documents/systems with
   * 200 so Stripe does not retry events this site does not own (the same
   * Stripe account may serve other sites).
   *
   * @param WP_REST_Request $request Request.
   * @return WP_REST_Response|WP_Error
   */
  public static function handle_webhook( $request ) {
    $secret = self::get_webhook_secret();
    if ( '' === $secret ) {
      // Not configured yet: 503 so Stripe retries once it is.
      return new WP_Error(
        'pn_cm_stripe_webhook_not_configured',
        __( 'Stripe webhook is not configured on this site.', 'pn-customers-manager' ),
        [ 'status' => 503 ]
      );
    }

    $payload   = (string) $request->get_body();
    $signature = (string) $request->get_header( 'stripe-signature' );
    if ( ! self::verify_stripe_signature( $payload, $signature, $secret ) ) {
      return new WP_Error(
        'pn_cm_stripe_bad_signature',
        __( 'Invalid Stripe signature.', 'pn-customers-manager' ),
        [ 'status' => 400 ]
      );
    }

    $event = json_decode( $payload, true );
    if ( ! is_array( $event ) || empty( $event['type'] ) || empty( $event['data']['object'] ) || ! is_array( $event['data']['object'] ) ) {
      return new WP_Error(
        'pn_cm_stripe_bad_payload',
        __( 'Invalid Stripe event payload.', 'pn-customers-manager' ),
        [ 'status' => 400 ]
      );
    }

    $ack = function ( $result ) {
      return rest_ensure_response( [ 'received' => true, 'result' => $result ] );
    };

    // Ignore test events on a live key and vice versa.
    $key = self::get_secret_key();
    if ( isset( $event['livemode'] ) && '' !== $key ) {
      $key_is_test = false !== strpos( $key, '_test_' );
      if ( $key_is_test === (bool) $event['livemode'] && ( false !== strpos( $key, '_test_' ) || false !== strpos( $key, '_live_' ) ) ) {
        return $ack( 'ignored_mode_mismatch' );
      }
    }

    $type   = (string) $event['type'];
    $object = $event['data']['object'];
    if ( ! in_array( $type, [ 'checkout.session.completed', 'checkout.session.async_payment_succeeded', 'payment_intent.succeeded' ], true ) ) {
      return $ack( 'ignored_event_type' );
    }

    // Extract payment facts per event shape.
    $metadata       = isset( $object['metadata'] ) && is_array( $object['metadata'] ) ? $object['metadata'] : [];
    $payment_link   = '';
    $payment_intent = '';
    $amount_cents   = 0;
    $currency       = '';
    if ( 'payment_intent.succeeded' === $type ) {
      if ( isset( $object['status'] ) && 'succeeded' !== $object['status'] ) {
        return $ack( 'ignored_not_succeeded' );
      }
      $payment_intent = isset( $object['id'] ) ? sanitize_text_field( $object['id'] ) : '';
      $amount_cents   = isset( $object['amount_received'] ) ? (int) $object['amount_received'] : ( isset( $object['amount'] ) ? (int) $object['amount'] : 0 );
      $currency       = isset( $object['currency'] ) ? strtoupper( sanitize_text_field( $object['currency'] ) ) : '';
    } else {
      // Checkout session: only act once Stripe says it is actually paid
      // (async methods complete the session before the money arrives;
      // their async_payment_succeeded event is handled here too).
      if ( 'checkout.session.completed' === $type && isset( $object['payment_status'] ) && 'paid' !== $object['payment_status'] ) {
        return $ack( 'ignored_not_paid_yet' );
      }
      $payment_link   = isset( $object['payment_link'] ) ? sanitize_text_field( $object['payment_link'] ) : '';
      $payment_intent = isset( $object['payment_intent'] ) && is_string( $object['payment_intent'] ) ? sanitize_text_field( $object['payment_intent'] ) : '';
      $amount_cents   = isset( $object['amount_total'] ) ? (int) $object['amount_total'] : 0;
      $currency       = isset( $object['currency'] ) ? strtoupper( sanitize_text_field( $object['currency'] ) ) : '';
    }

    // Find the document: metadata first, then the stored payment link ID.
    $info = null;
    if ( ! empty( $metadata['pn_cm_document_id'] ) ) {
      $candidate = self::get_document_info( absint( $metadata['pn_cm_document_id'] ) );
      if ( $candidate && ( empty( $metadata['pn_cm_document_type'] ) || $metadata['pn_cm_document_type'] === $candidate['type'] ) ) {
        $info = $candidate;
      }
    }
    if ( ! $info && '' !== $payment_link ) {
      $found = get_posts( [
        'post_type'   => [ 'pn_cm_budget', 'pn_cm_invoice' ],
        'post_status' => 'any',
        'numberposts' => 1,
        'fields'      => 'ids',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Webhook lookup by unique link ID.
        'meta_query'  => [ [ 'key' => self::META_LINK_ID, 'value' => $payment_link ] ],
      ] );
      if ( ! empty( $found ) ) {
        $info = self::get_document_info( $found[0] );
      }
    }
    if ( ! $info ) {
      return $ack( 'ignored_unknown_document' );
    }

    $event_id = isset( $event['id'] ) ? sanitize_text_field( $event['id'] ) : '';

    // Idempotency: same event retried, or the session + PaymentIntent
    // event pair for one payment, must only be recorded once.
    $seen_events = get_post_meta( $info['id'], self::META_EVENT_IDS, true );
    $seen_events = is_array( $seen_events ) ? $seen_events : [];
    if ( '' !== $event_id && in_array( $event_id, $seen_events, true ) ) {
      return $ack( 'duplicate_event' );
    }
    if ( '' !== $payment_intent
      && $payment_intent === (string) get_post_meta( $info['id'], self::META_PAYMENT_INTENT, true )
      && 'paid' === $info['status'] ) {
      return $ack( 'duplicate_payment' );
    }
    if ( '' !== $payment_intent && class_exists( 'PN_CUSTOMERS_MANAGER_Post_Type_Budget' ) ) {
      foreach ( PN_CUSTOMERS_MANAGER_Post_Type_Budget::get_payments( $info['id'], $info['type'] ) as $payment ) {
        if ( ! empty( $payment['notes'] ) && false !== strpos( (string) $payment['notes'], $payment_intent ) ) {
          return $ack( 'duplicate_payment' );
        }
      }
    }

    // Currency guard: never mark paid on a mismatched currency.
    $expected_currency = strtoupper( (string) get_post_meta( $info['id'], self::META_CURRENCY, true ) ) ?: self::get_currency();
    if ( '' !== $currency && $currency !== $expected_currency ) {
      self::log_activity( $info, sprintf(
        /* translators: 1: document label, 2: received currency, 3: expected currency. */
        __( 'Stripe payment for %1$s ignored: currency %2$s does not match the expected %3$s.', 'pn-customers-manager' ),
        self::document_label( $info ),
        $currency,
        $expected_currency
      ) );
      self::remember_event( $info['id'], $seen_events, $event_id );
      return $ack( 'ignored_currency_mismatch' );
    }
    $currency = $expected_currency;

    $expected_cents = max(
      (int) get_post_meta( $info['id'], self::META_AMOUNT_CENTS, true ),
      self::amount_to_cents( $info['total'], $currency )
    );
    $amount = self::cents_to_amount( $amount_cents, $currency );

    // Record the income payment in the existing payments system.
    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Post_Type_Budget' ) && $amount > 0 ) {
      PN_CUSTOMERS_MANAGER_Post_Type_Budget::add_payment( $info['id'], [
        'date'     => current_time( 'Y-m-d' ),
        'amount'   => $amount,
        'concept'  => __( 'Stripe payment', 'pn-customers-manager' ),
        'type'     => 'income',
        'category' => 'client_payment',
        'recipient' => '',
        'method'   => 'Stripe',
        'notes'    => $payment_intent,
        'visible'  => 1,
      ], $info['type'] );
      // Let the existing logic flip the status when payments cover the
      // total (and keep budget/invoice payment sync consistent).
      PN_CUSTOMERS_MANAGER_Post_Type_Budget::maybe_mark_as_paid( $info['id'], $info['type'] );
    }

    self::remember_event( $info['id'], $seen_events, $event_id );

    if ( $amount_cents >= $expected_cents && $expected_cents > 0 ) {
      update_post_meta( $info['id'], 'pn_cm_' . $info['type'] . '_status', 'paid' );
      update_post_meta( $info['id'], self::META_PAID_AT, current_time( 'mysql' ) );
      if ( 'invoice' === $info['type'] && '' === (string) get_post_meta( $info['id'], 'pn_cm_invoice_paid_at', true ) ) {
        update_post_meta( $info['id'], 'pn_cm_invoice_paid_at', current_time( 'mysql' ) );
      }
      if ( '' !== $payment_intent ) {
        update_post_meta( $info['id'], self::META_PAYMENT_INTENT, $payment_intent );
      }
      // The link must not be payable a second time.
      $link_id = '' !== $payment_link ? $payment_link : (string) get_post_meta( $info['id'], self::META_LINK_ID, true );
      self::deactivate_link_remote( $link_id );

      self::log_activity( $info, sprintf(
        /* translators: 1: document label, 2: formatted amount. */
        __( '%1$s marked as paid: Stripe payment of %2$s received.', 'pn-customers-manager' ),
        self::document_label( $info ),
        self::format_amount( $amount, $currency )
      ) );
      return $ack( 'marked_paid' );
    }

    // Partial payment: recorded above, document stays unpaid.
    self::log_activity( $info, sprintf(
      /* translators: 1: document label, 2: formatted amount received, 3: formatted amount expected. */
      __( 'Partial Stripe payment recorded for %1$s: %2$s of %3$s. The document was not marked as paid.', 'pn-customers-manager' ),
      self::document_label( $info ),
      self::format_amount( $amount, $currency ),
      self::format_amount( self::cents_to_amount( $expected_cents, $currency ), $currency )
    ) );
    return $ack( 'partial_payment_recorded' );
  }

  /**
   * Remember a processed webhook event ID (bounded list).
   *
   * @param int    $post_id     Document post ID.
   * @param array  $seen_events Previously stored event IDs.
   * @param string $event_id    New event ID.
   */
  private static function remember_event( $post_id, $seen_events, $event_id ) {
    if ( '' === $event_id ) {
      return;
    }
    $seen_events[] = $event_id;
    update_post_meta( $post_id, self::META_EVENT_IDS, array_slice( array_values( array_unique( $seen_events ) ), -50 ) );
  }

  /**
   * Activity-log note (when the activity log is available).
   *
   * @param array  $info        Document info.
   * @param string $description Note text.
   */
  private static function log_activity( $info, $description ) {
    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Activity_Log' ) ) {
      PN_CUSTOMERS_MANAGER_Activity_Log::log( 'status_change', $info['type'], $info['id'], $info['title'], $description );
    }
  }
}
