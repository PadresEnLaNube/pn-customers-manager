<?php
/**
 * Minimal client portal (competitor-parity phase 1).
 *
 * Additive feature, intentionally self-contained: it registers the
 * [pn_customer_portal] shortcode (plus a [pn-customers-manager-portal]
 * alias following the plugin's other shortcode names) and only reads
 * existing budget/invoice post meta.
 *
 * A logged-in client sees only their own budgets and invoices, with
 * status, total, a link to view the document (the existing public token
 * URL) and a "Pay now" button when a Stripe payment link exists (see
 * PN_CUSTOMERS_MANAGER_Payments). Ownership is decided on the server for
 * every document, never from request input:
 *
 * - documents assigned to the individual client store the composite
 *   client value "user_<user_id>" in pn_cm_<type>_organization_id;
 * - documents assigned to an organization store "org_<org_id>" and are
 *   visible to users who belong to that organization through any of the
 *   existing links: the organization's contacts list
 *   (pn_cm_organization_contacts), the organization owner meta
 *   (pn_cm_organization_user_id), or the user's organization meta
 *   (pn_cm_organization / pn_cm_organization_id).
 *
 * Drafts are never shown (they have not been sent to the client), and
 * cancelled invoices are hidden too. Visitors who are not logged in see
 * only a login link - no personal data. The portal works with any
 * WordPress session, including UsersPN front-end login (role
 * "Client - PN" / pn_customers_manager_role_client) and the standard
 * WordPress login; sites can point the login link at their UsersPN login
 * page with the "pn_cm_portal_login_url" filter.
 *
 * @link       padresenlanube.com/
 * @since      1.2.218
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 */
class PN_CUSTOMERS_MANAGER_Portal {

  /** Document statuses visible to the client, per type. */
  const VISIBLE_STATUSES = [
    'budget'  => [ 'sent', 'accepted', 'rejected', 'paid' ],
    'invoice' => [ 'sent', 'paid' ],
  ];

  /** Maximum documents listed (newest first). */
  const MAX_DOCUMENTS = 100;

  /**
   * Register all hooks. Called once from the main plugin file.
   */
  public static function register() {
    add_shortcode( 'pn_customer_portal', [ __CLASS__, 'render_shortcode' ] );
    add_shortcode( 'pn-customers-manager-portal', [ __CLASS__, 'render_shortcode' ] );
  }

  // ── Ownership ───────────────────────────────────────────────────────

  /**
   * Organization IDs the user belongs to, through every existing link.
   *
   * @param int $user_id WordPress user ID.
   * @return int[]
   */
  public static function get_user_organization_ids( $user_id ) {
    $user_id = absint( $user_id );
    if ( ! $user_id ) {
      return [];
    }
    $org_ids = [];

    // User -> organization meta (both keys are used by existing screens).
    foreach ( [ 'pn_cm_organization', 'pn_cm_organization_id' ] as $meta_key ) {
      $org_id = absint( get_user_meta( $user_id, $meta_key, true ) );
      if ( $org_id && 'pn_cm_organization' === get_post_type( $org_id ) ) {
        $org_ids[] = $org_id;
      }
    }

    // Organization -> owner user meta.
    $owned = get_posts( [
      'post_type'   => 'pn_cm_organization',
      'post_status' => 'any',
      'numberposts' => -1,
      'fields'      => 'ids',
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Portal ownership lookup.
      'meta_query'  => [ [ 'key' => 'pn_cm_organization_user_id', 'value' => $user_id ] ],
    ] );
    $org_ids = array_merge( $org_ids, array_map( 'absint', $owned ) );

    // Organization contacts list (serialized array of user IDs). The LIKE
    // query only finds candidates; membership is verified exactly below.
    $candidates = get_posts( [
      'post_type'   => 'pn_cm_organization',
      'post_status' => 'any',
      'numberposts' => -1,
      'fields'      => 'ids',
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Portal ownership lookup, verified per object.
      'meta_query'  => [
        'relation' => 'OR',
        [ 'key' => 'pn_cm_organization_contacts', 'value' => 'i:' . $user_id . ';', 'compare' => 'LIKE' ],
        [ 'key' => 'pn_cm_organization_contacts', 'value' => ':"' . $user_id . '";', 'compare' => 'LIKE' ],
      ],
    ] );
    foreach ( $candidates as $org_id ) {
      if ( self::user_is_organization_contact( $user_id, $org_id ) ) {
        $org_ids[] = absint( $org_id );
      }
    }

    return array_values( array_unique( array_filter( $org_ids ) ) );
  }

  /**
   * Exact membership check against an organization's contacts list.
   *
   * @param int $user_id WordPress user ID.
   * @param int $org_id  Organization post ID.
   * @return bool
   */
  public static function user_is_organization_contact( $user_id, $org_id ) {
    $contacts = get_post_meta( absint( $org_id ), 'pn_cm_organization_contacts', true );
    if ( ! is_array( $contacts ) ) {
      return false;
    }
    return in_array( absint( $user_id ), array_map( 'absint', $contacts ), true );
  }

  /**
   * Whether the user belongs to the organization through any existing link.
   * Re-checked per document before it is shown.
   *
   * @param int $user_id WordPress user ID.
   * @param int $org_id  Organization post ID.
   * @return bool
   */
  public static function user_belongs_to_organization( $user_id, $org_id ) {
    $user_id = absint( $user_id );
    $org_id  = absint( $org_id );
    if ( ! $user_id || ! $org_id || 'pn_cm_organization' !== get_post_type( $org_id ) ) {
      return false;
    }
    if ( absint( get_user_meta( $user_id, 'pn_cm_organization', true ) ) === $org_id
      || absint( get_user_meta( $user_id, 'pn_cm_organization_id', true ) ) === $org_id
      || absint( get_post_meta( $org_id, 'pn_cm_organization_user_id', true ) ) === $user_id ) {
      return true;
    }
    return self::user_is_organization_contact( $user_id, $org_id );
  }

  /**
   * Per-object ownership check for one document. This is the authority:
   * the listing query only narrows candidates, every document passes
   * through here before anything about it is rendered.
   *
   * @param int   $user_id WordPress user ID.
   * @param array $info    Document info from
   *                       PN_CUSTOMERS_MANAGER_Payments::get_document_info().
   * @return bool
   */
  public static function user_owns_document( $user_id, $info ) {
    $user_id = absint( $user_id );
    if ( ! $user_id || ! is_array( $info ) || empty( $info['client_raw'] ) ) {
      return false;
    }
    if ( 'user_' . $user_id === $info['client_raw'] ) {
      return true;
    }
    if ( 0 === strpos( $info['client_raw'], 'org_' ) ) {
      return self::user_belongs_to_organization( $user_id, absint( substr( $info['client_raw'], 4 ) ) );
    }
    // Legacy plain numeric value means an organization (see
    // PN_CUSTOMERS_MANAGER_Post_Type_Budget::parse_client_selector_value()).
    if ( is_numeric( $info['client_raw'] ) ) {
      return self::user_belongs_to_organization( $user_id, absint( $info['client_raw'] ) );
    }
    return false;
  }

  /**
   * The user's visible documents (budgets + invoices, newest first).
   *
   * @param int $user_id WordPress user ID.
   * @return array[] Document info arrays.
   */
  public static function get_user_documents( $user_id ) {
    $user_id = absint( $user_id );
    if ( ! $user_id || ! class_exists( 'PN_CUSTOMERS_MANAGER_Payments' ) ) {
      return [];
    }

    $client_values = [ 'user_' . $user_id ];
    foreach ( self::get_user_organization_ids( $user_id ) as $org_id ) {
      $client_values[] = 'org_' . $org_id;
      $client_values[] = (string) $org_id; // Legacy numeric organization value.
    }

    $documents = [];
    foreach ( [ 'budget' => 'pn_cm_budget', 'invoice' => 'pn_cm_invoice' ] as $type => $post_type ) {
      $ids = get_posts( [
        'post_type'   => $post_type,
        // Published only: the public token page also requires publish for
        // non-administrators, and drafts/trash must never leak here.
        'post_status' => 'publish',
        'numberposts' => self::MAX_DOCUMENTS,
        'orderby'     => 'date',
        'order'       => 'DESC',
        'fields'      => 'ids',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Portal listing, verified per object below.
        'meta_query'  => [
          [
            'key'     => 'pn_cm_' . $type . '_organization_id',
            'value'   => $client_values,
            'compare' => 'IN',
          ],
        ],
      ] );
      foreach ( $ids as $post_id ) {
        $info = PN_CUSTOMERS_MANAGER_Payments::get_document_info( $post_id );
        if ( ! $info
          || ! in_array( $info['status'], self::VISIBLE_STATUSES[ $type ], true )
          || ! self::user_owns_document( $user_id, $info ) ) {
          continue;
        }
        $documents[] = $info;
      }
    }

    usort( $documents, function ( $a, $b ) {
      $date_a = '' !== $a['date'] ? $a['date'] : get_post_field( 'post_date', $a['id'] );
      $date_b = '' !== $b['date'] ? $b['date'] : get_post_field( 'post_date', $b['id'] );
      return strcmp( (string) $date_b, (string) $date_a );
    } );

    return array_slice( $documents, 0, self::MAX_DOCUMENTS );
  }

  // ── Rendering ───────────────────────────────────────────────────────

  /**
   * Status label for display.
   *
   * @param string $status Stored status.
   * @return string
   */
  private static function status_label( $status ) {
    $labels = [
      'draft'     => __( 'Draft', 'pn-customers-manager' ),
      'sent'      => __( 'Sent', 'pn-customers-manager' ),
      'accepted'  => __( 'Accepted', 'pn-customers-manager' ),
      'rejected'  => __( 'Rejected', 'pn-customers-manager' ),
      'paid'      => __( 'Paid', 'pn-customers-manager' ),
      'cancelled' => __( 'Cancelled', 'pn-customers-manager' ),
    ];
    return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( $status );
  }

  /**
   * [pn_customer_portal] shortcode.
   *
   * @param array|string $atts Shortcode attributes (unused).
   * @return string HTML.
   */
  public static function render_shortcode( $atts = [] ) {
    if ( ! is_user_logged_in() ) {
      $redirect  = get_permalink() ? get_permalink() : home_url( '/' );
      $login_url = apply_filters( 'pn_cm_portal_login_url', wp_login_url( $redirect ), $redirect );
      return '<div class="pn-cm-portal pn-cm-portal--logged-out">'
        . '<p>' . esc_html__( 'Please log in to view your budgets and invoices.', 'pn-customers-manager' ) . '</p>'
        . '<p><a class="pn-cm-portal__login" href="' . esc_url( $login_url ) . '">'
        . esc_html__( 'Log in', 'pn-customers-manager' ) . '</a></p>'
        . '</div>';
    }

    $user      = wp_get_current_user();
    $documents = self::get_user_documents( $user->ID );
    $currency  = class_exists( 'PN_CUSTOMERS_MANAGER_Payments' )
      ? PN_CUSTOMERS_MANAGER_Payments::get_currency()
      : 'EUR';

    ob_start();
    ?>
    <div class="pn-cm-portal">
      <style>
        .pn-cm-portal table{width:100%;border-collapse:collapse}
        .pn-cm-portal th,.pn-cm-portal td{padding:10px 12px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:middle}
        .pn-cm-portal__status{display:inline-block;padding:2px 10px;border-radius:999px;background:#eef2ff;color:#3730a3;font-size:.85em}
        .pn-cm-portal__status--paid{background:#dcfce7;color:#166534}
        .pn-cm-portal__pay{display:inline-block;background:#635bff;color:#fff;padding:8px 16px;border-radius:6px;text-decoration:none;font-weight:600}
        .pn-cm-portal__actions a{margin-right:12px}
      </style>
      <h2><?php esc_html_e( 'My budgets and invoices', 'pn-customers-manager' ); ?></h2>
      <?php if ( empty( $documents ) ) : ?>
        <p><?php esc_html_e( 'You do not have any budgets or invoices yet. When we send you one, it will appear here.', 'pn-customers-manager' ); ?></p>
      <?php else : ?>
        <table>
          <thead>
            <tr>
              <th><?php esc_html_e( 'Document', 'pn-customers-manager' ); ?></th>
              <th><?php esc_html_e( 'Date', 'pn-customers-manager' ); ?></th>
              <th><?php esc_html_e( 'Status', 'pn-customers-manager' ); ?></th>
              <th><?php esc_html_e( 'Total', 'pn-customers-manager' ); ?></th>
              <th><?php esc_html_e( 'Actions', 'pn-customers-manager' ); ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ( $documents as $info ) : ?>
              <?php
              $view_url = PN_CUSTOMERS_MANAGER_Payments::ensure_public_url( $info['id'] );
              $pay_url  = PN_CUSTOMERS_MANAGER_Payments::get_payment_link_url( $info['id'] );
              $doc_currency = strtoupper( (string) get_post_meta( $info['id'], PN_CUSTOMERS_MANAGER_Payments::META_CURRENCY, true ) ) ?: $currency;
              $date = '' !== $info['date'] ? $info['date'] : get_post_field( 'post_date', $info['id'] );
              ?>
              <tr>
                <td>
                  <strong><?php echo esc_html( PN_CUSTOMERS_MANAGER_Payments::document_label( $info ) ); ?></strong>
                  <?php if ( '' !== $info['title'] ) : ?>
                    <br /><?php echo esc_html( $info['title'] ); ?>
                  <?php endif; ?>
                </td>
                <td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $date ) ); ?></td>
                <td>
                  <span class="pn-cm-portal__status pn-cm-portal__status--<?php echo esc_attr( $info['status'] ); ?>">
                    <?php echo esc_html( self::status_label( $info['status'] ) ); ?>
                  </span>
                </td>
                <td><?php echo esc_html( PN_CUSTOMERS_MANAGER_Payments::format_amount( $info['total'], $doc_currency ) ); ?></td>
                <td class="pn-cm-portal__actions">
                  <?php if ( '' !== $view_url ) : ?>
                    <a href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View document', 'pn-customers-manager' ); ?></a>
                  <?php endif; ?>
                  <?php if ( '' !== $pay_url ) : ?>
                    <a class="pn-cm-portal__pay" href="<?php echo esc_url( $pay_url ); ?>"><?php esc_html_e( 'Pay now', 'pn-customers-manager' ); ?></a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
  }
}
