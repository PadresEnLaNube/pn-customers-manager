<?php
/**
 * Visual Funnel Builder.
 *
 * Renders a drag-and-drop canvas for building funnels visually.
 * Each funnel post stores its canvas layout as JSON in post meta.
 *
 * @since   1.0.41
 * @package pn-customers-manager
 */

class PN_CUSTOMERS_MANAGER_Funnel_Builder {

  /**
   * Meta key for storing canvas JSON data.
   */
  const CANVAS_META_KEY = 'pn_cm_funnel_canvas';

  /**
   * Protected meta key holding the automatic canvas snapshots.
   *
   * WordPress revisions never copy post meta, so the canvas (which lives
   * only in CANVAS_META_KEY) had no recoverable history at all: one bad
   * save destroyed the previous configuration. Before every save that
   * overwrites the canvas, the previous canvas is pushed here (newest
   * first, capped at SNAPSHOT_LIMIT) so it can be restored from the
   * builder. The leading underscore keeps the meta protected (hidden
   * from the Custom Fields UI and from REST meta exposure).
   *
   * @since 1.2.269
   */
  const SNAPSHOTS_META_KEY = '_pn_cm_funnel_canvas_snapshots';

  /**
   * Maximum number of canvas snapshots kept per funnel.
   *
   * @since 1.2.269
   */
  const SNAPSHOT_LIMIT = 10;

  /**
   * Render the funnel builder admin page.
   */
  public static function render_page() {
    if (!current_user_can('edit_pn_cm_funnels')) {
      wp_die(esc_html__('You do not have permission to access this page.', 'pn-customers-manager'));
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce not needed for reading a funnel_id from URL.
    $funnel_id = isset($_GET['funnel_id']) ? absint($_GET['funnel_id']) : 0;
    $funnel    = $funnel_id ? get_post($funnel_id) : null;

    // Load all funnels for the selector. IDs only: the selector prints the
    // ID and the title, and full post objects would prime the post meta
    // cache of every funnel on each builder page load.
    $funnels = get_posts([
      'post_type'      => 'pn_cm_funnel',
      'posts_per_page' => -1,
      'orderby'        => 'title',
      'order'          => 'ASC',
      'post_status'    => ['publish', 'draft', 'private'],
      'fields'         => 'ids',
    ]);

    $canvas_data = '';
    if ($funnel) {
      $canvas_data = get_post_meta($funnel_id, self::CANVAS_META_KEY, true);
      if (!$canvas_data) {
        $canvas_data = '';
      }

      // Fix existing data: ensure node config is always a JSON object, not array.
      // PHP json_decode(…, true) turns {} into [], which json_encode outputs as [].
      // In JS, JSON.stringify ignores string-keyed properties on arrays, losing all config.
      $decoded = json_decode($canvas_data, true);
      if ($decoded && isset($decoded['nodes']) && is_array($decoded['nodes'])) {
        $needs_fix = false;
        foreach ($decoded['nodes'] as &$node) {
          if (array_key_exists('config', $node) && is_array($node['config']) && empty($node['config'])) {
            $node['config'] = new \stdClass();
            $needs_fix = true;
          }
        }
        unset($node);
        // Heal funnels that lost their system nodes (Market /
        // Conversion): recreate them with the default configuration
        // and persist the healed canvas like the config fix above.
        list($decoded, $system_nodes_added) = self::ensure_system_nodes($decoded);
        if ($system_nodes_added) {
          $needs_fix = true;
        }
        if ($needs_fix) {
          $canvas_data = wp_json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
          // Persist the fix so it doesn't need to run every page load.
          // Use $wpdb directly to bypass wp_slash/wp_unslash issues.
          global $wpdb;
          // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
          $wpdb->update(
            $wpdb->postmeta,
            ['meta_value' => $canvas_data], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            ['post_id' => $funnel_id, 'meta_key' => self::CANVAS_META_KEY], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            ['%s'],
            ['%d', '%s']
          );
          wp_cache_delete($funnel_id, 'post_meta');
        }
      }
    }

    $nonce    = wp_create_nonce('pn-customers-manager-nonce');
    $ajax_url = admin_url('admin-ajax.php');

    ?>
    <div class="pn-cm-fb-wrap">
      <!-- Top bar -->
      <div class="pn-cm-fb-topbar">
        <div class="pn-cm-fb-topbar-left">
          <span class="material-icons-outlined pn-cm-fb-topbar-icon">account_tree</span>
          <span class="pn-cm-fb-topbar-title"><?php esc_html_e('Funnels', 'pn-customers-manager'); ?></span>
          <select aria-label="funnel Funnel Select" id="pn-cm-fb-funnel-select" class="pn-cm-fb-select">
            <option value=""><?php esc_html_e('-- Select funnel --', 'pn-customers-manager'); ?></option>
            <?php foreach ($funnels as $funnel_option_id): ?>
              <option value="<?php echo esc_attr($funnel_option_id); ?>" <?php selected($funnel_id, $funnel_option_id); ?>>
                <?php echo esc_html(get_the_title($funnel_option_id)); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="pn-cm-fb-topbar-center">
          <span class="material-icons-outlined pn-cm-fb-search-icon">search</span>
          <input aria-label="Filter nodes" type="text" id="pn-cm-fb-search" class="pn-cm-fb-search"
                 placeholder="<?php esc_attr_e('Filter nodes...', 'pn-customers-manager'); ?>" />
        </div>
        <div class="pn-cm-fb-topbar-right">
          <?php
            $pn_cm_fb_is_active = $funnel_id ? get_post_meta($funnel_id, 'pn_cm_funnel_active', true) : '';
            if ($pn_cm_fb_is_active === '') {
              $pn_cm_fb_is_active = '1';
            }
          ?>
          <label class="pn-customers-manager-switch pn-cm-fb-toggle-active pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Enable/Disable funnel', 'pn-customers-manager'); ?>">
            <input aria-label="funnel Btn Toggle Active" type="checkbox" class="pn-customers-manager-checkbox pn-customers-manager-checkbox-switch" id="pn-cm-fb-btn-toggle-active" <?php checked($pn_cm_fb_is_active, '1'); ?> <?php echo !$funnel ? 'disabled' : ''; ?>>
            <span class="pn-customers-manager-slider pn-customers-manager-round"></span>
          </label>
          <button type="button" id="pn-cm-fb-btn-create" class="pn-cm-fb-topbar-icon-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('New funnel', 'pn-customers-manager'); ?>">
            <span class="material-icons-outlined">add</span>
          </button>
          <button type="button" id="pn-cm-fb-btn-snapshots" class="pn-cm-fb-topbar-icon-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Backups', 'pn-customers-manager'); ?>" <?php echo !$funnel ? 'disabled' : ''; ?>>
            <span class="material-icons-outlined">history</span>
          </button>
          <button type="button" id="pn-cm-fb-btn-rename" class="pn-cm-fb-topbar-icon-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Rename funnel', 'pn-customers-manager'); ?>" <?php echo !$funnel ? 'disabled' : ''; ?>>
            <span class="material-icons-outlined">edit</span>
          </button>
          <button type="button" id="pn-cm-fb-btn-delete" class="pn-cm-fb-topbar-icon-btn pn-cm-fb-topbar-icon-btn--danger pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Delete funnel', 'pn-customers-manager'); ?>" <?php echo !$funnel ? 'disabled' : ''; ?>>
            <span class="material-icons-outlined">delete_outline</span>
          </button>
          <button type="button" id="pn-cm-fb-btn-export" class="pn-cm-fb-topbar-icon-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Export funnel', 'pn-customers-manager'); ?>" <?php echo !$funnel ? 'disabled' : ''; ?>>
            <span class="material-icons-outlined">file_download</span>
          </button>
          <button type="button" id="pn-cm-fb-btn-import" class="pn-cm-fb-topbar-icon-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Import funnel', 'pn-customers-manager'); ?>">
            <span class="material-icons-outlined">file_upload</span>
          </button>
          <input aria-label="funnel Import File" type="file" id="pn-cm-fb-import-file" accept=".json" style="display:none;" />
          <button type="button" id="pn-cm-fb-btn-save" class="pn-cm-fb-topbar-icon-btn pn-cm-fb-topbar-icon-btn--primary pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Save', 'pn-customers-manager'); ?>" <?php echo !$funnel ? 'disabled' : ''; ?>>
            <span class="material-icons-outlined">save</span>
          </button>
        </div>
      </div>

      <div class="pn-cm-fb-body">
        <!-- Left sidebar: Element palette -->
        <div class="pn-cm-fb-sidebar-left" id="pn-cm-fb-sidebar-left">
          <div class="pn-cm-fb-sidebar-section">
            <div class="pn-cm-fb-sidebar-heading"><?php esc_html_e('Traffic', 'pn-customers-manager'); ?></div>
            <div class="pn-cm-fb-element" draggable="true" data-type="traffic_source" data-subtype="facebook_ads">
              <span class="material-icons-outlined">campaign</span>
              <span><?php esc_html_e('Facebook Ads', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="traffic_source" data-subtype="google_ads">
              <span class="material-icons-outlined">ads_click</span>
              <span><?php esc_html_e('Google Ads', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="traffic_source" data-subtype="email">
              <span class="material-icons-outlined">email</span>
              <span><?php esc_html_e('Email', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="traffic_source" data-subtype="social_organic">
              <span class="material-icons-outlined">share</span>
              <span><?php esc_html_e('Organic social', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="traffic_source" data-subtype="seo">
              <span class="material-icons-outlined">search</span>
              <span><?php esc_html_e('SEO', 'pn-customers-manager'); ?></span>
            </div>
          </div>

          <div class="pn-cm-fb-sidebar-section">
            <div class="pn-cm-fb-sidebar-heading"><?php esc_html_e('Landing Pages', 'pn-customers-manager'); ?></div>
            <div class="pn-cm-fb-element" draggable="true" data-type="landing_page" data-subtype="opt_in">
              <span class="material-icons-outlined">web</span>
              <span><?php esc_html_e('Opt-in', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="landing_page" data-subtype="webinar">
              <span class="material-icons-outlined">videocam</span>
              <span><?php esc_html_e('Webinar', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="landing_page" data-subtype="sales_page">
              <span class="material-icons-outlined">storefront</span>
              <span><?php esc_html_e('Sales page', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="landing_page" data-subtype="squeeze">
              <span class="material-icons-outlined">description</span>
              <span><?php esc_html_e('Squeeze', 'pn-customers-manager'); ?></span>
            </div>
          </div>

          <div class="pn-cm-fb-sidebar-section">
            <div class="pn-cm-fb-sidebar-heading"><?php esc_html_e('Checkout', 'pn-customers-manager'); ?></div>
            <div class="pn-cm-fb-element" draggable="true" data-type="checkout" data-subtype="order_form">
              <span class="material-icons-outlined">shopping_cart</span>
              <span><?php esc_html_e('Order form', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="checkout" data-subtype="upsell">
              <span class="material-icons-outlined">trending_up</span>
              <span><?php esc_html_e('Upsell', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="checkout" data-subtype="downsell">
              <span class="material-icons-outlined">trending_down</span>
              <span><?php esc_html_e('Downsell', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="checkout" data-subtype="thank_you">
              <span class="material-icons-outlined">celebration</span>
              <span><?php esc_html_e('Thank you', 'pn-customers-manager'); ?></span>
            </div>
          </div>

          <div class="pn-cm-fb-sidebar-section">
            <div class="pn-cm-fb-sidebar-heading"><?php esc_html_e('Follow-up', 'pn-customers-manager'); ?></div>
            <div class="pn-cm-fb-element" draggable="true" data-type="follow_up" data-subtype="retargeting">
              <span class="material-icons-outlined">replay</span>
              <span><?php esc_html_e('Retargeting', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="follow_up" data-subtype="automation">
              <span class="material-icons-outlined">smart_toy</span>
              <span><?php esc_html_e('Automation', 'pn-customers-manager'); ?></span>
            </div>
          </div>

          <div class="pn-cm-fb-sidebar-section">
            <div class="pn-cm-fb-sidebar-heading"><?php esc_html_e('Automations', 'pn-customers-manager'); ?></div>
            <div class="pn-cm-fb-element" draggable="true" data-type="follow_up" data-subtype="ghl_new_contact">
              <span class="material-icons-outlined">webhook</span>
              <span><?php esc_html_e('GHL New Contact', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="follow_up" data-subtype="zoho_new_contact">
              <span class="material-icons-outlined">webhook</span>
              <span><?php esc_html_e('Zoho New Contact', 'pn-customers-manager'); ?></span>
            </div>
          </div>

          <div class="pn-cm-fb-sidebar-section">
            <div class="pn-cm-fb-sidebar-heading"><?php esc_html_e('Communication', 'pn-customers-manager'); ?></div>
            <div class="pn-cm-fb-element" draggable="true" data-type="communication" data-subtype="whatsapp">
              <span class="material-icons-outlined">chat</span>
              <span><?php esc_html_e('WhatsApp', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="communication" data-subtype="whatsapp_ai">
              <span class="material-icons-outlined">psychology</span>
              <span><?php esc_html_e('WhatsApp AI', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="communication" data-subtype="instagram_ai">
              <span class="material-icons-outlined">photo_camera</span>
              <span><?php esc_html_e('Instagram AI', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="communication" data-subtype="chatbot">
              <span class="material-icons-outlined">forum</span>
              <span><?php esc_html_e('Chatbot', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="communication" data-subtype="live_chat">
              <span class="material-icons-outlined">support_agent</span>
              <span><?php esc_html_e('Live chat', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="communication" data-subtype="sms">
              <span class="material-icons-outlined">sms</span>
              <span><?php esc_html_e('SMS', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="communication" data-subtype="call">
              <span class="material-icons-outlined">call</span>
              <span><?php esc_html_e('Call', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="communication" data-subtype="send_email">
              <span class="material-icons-outlined">email</span>
              <span><?php esc_html_e('Email', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="communication" data-subtype="email_sequence">
              <span class="material-icons-outlined">forward_to_inbox</span>
              <span><?php esc_html_e('Email sequence', 'pn-customers-manager'); ?></span>
            </div>
          </div>

          <div class="pn-cm-fb-sidebar-section">
            <div class="pn-cm-fb-sidebar-heading"><?php esc_html_e('Content', 'pn-customers-manager'); ?></div>
            <div class="pn-cm-fb-element" draggable="true" data-type="content" data-subtype="blog_post">
              <span class="material-icons-outlined">article</span>
              <span><?php esc_html_e('Blog / Article', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="content" data-subtype="video_content">
              <span class="material-icons-outlined">play_circle</span>
              <span><?php esc_html_e('Video', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="content" data-subtype="lead_magnet">
              <span class="material-icons-outlined">card_giftcard</span>
              <span><?php esc_html_e('Lead magnet', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="content" data-subtype="form">
              <span class="material-icons-outlined">assignment</span>
              <span><?php esc_html_e('Form', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="content" data-subtype="button">
              <span class="material-icons-outlined">smart_button</span>
              <span><?php esc_html_e('Button', 'pn-customers-manager'); ?></span>
            </div>
            <div class="pn-cm-fb-element" draggable="true" data-type="content" data-subtype="cta">
              <span class="material-icons-outlined">touch_app</span>
              <span><?php esc_html_e('Call to action', 'pn-customers-manager'); ?></span>
            </div>
          </div>
        </div>

        <!-- Center: Canvas -->
        <div class="pn-cm-fb-canvas-wrap" id="pn-cm-fb-canvas-wrap">
          <?php if (!$funnel): ?>
            <div class="pn-cm-fb-canvas-empty">
              <span class="material-icons-outlined">account_tree</span>
              <p><?php esc_html_e('Select a funnel to start designing', 'pn-customers-manager'); ?></p>
            </div>
          <?php endif; ?>
          <!-- Sidebar toggle -->
          <button type="button" id="pn-cm-fb-sidebar-toggle" class="pn-cm-fb-sidebar-toggle pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Toggle blocks panel', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Toggle blocks panel', 'pn-customers-manager'); ?>">
            <span class="material-icons-outlined">chevron_left</span>
          </button>
          <!-- Zoom controls -->
          <div class="pn-cm-fb-zoom-controls">
            <button type="button" id="pn-cm-fb-multi-select" class="pn-cm-fb-zoom-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Multi-select', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Multi-select', 'pn-customers-manager'); ?>">
              <span class="material-icons-outlined">select_all</span>
            </button>
            <span class="pn-cm-fb-zoom-separator"></span>
            <button type="button" id="pn-cm-fb-undo" class="pn-cm-fb-zoom-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Undo', 'pn-customers-manager'); ?> (Ctrl+Z)" aria-label="<?php esc_attr_e('Undo', 'pn-customers-manager'); ?>" disabled>
              <span class="material-icons-outlined">undo</span>
            </button>
            <button type="button" id="pn-cm-fb-redo" class="pn-cm-fb-zoom-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Redo', 'pn-customers-manager'); ?> (Ctrl+Shift+Z)" aria-label="<?php esc_attr_e('Redo', 'pn-customers-manager'); ?>" disabled>
              <span class="material-icons-outlined">redo</span>
            </button>
            <span class="pn-cm-fb-zoom-separator"></span>
            <button type="button" id="pn-cm-fb-zoom-out" class="pn-cm-fb-zoom-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Zoom out', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Zoom out', 'pn-customers-manager'); ?>">
              <span class="material-icons-outlined">remove</span>
            </button>
            <span class="pn-cm-fb-zoom-level" id="pn-cm-fb-zoom-level">100%</span>
            <button type="button" id="pn-cm-fb-zoom-in" class="pn-cm-fb-zoom-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Zoom in', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Zoom in', 'pn-customers-manager'); ?>">
              <span class="material-icons-outlined">add</span>
            </button>
            <button type="button" id="pn-cm-fb-zoom-reset" class="pn-cm-fb-zoom-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Reset view', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Reset view', 'pn-customers-manager'); ?>">
              <span class="material-icons-outlined">center_focus_strong</span>
            </button>
          </div>
          <!-- Zoom / pan layer -->
          <div class="pn-cm-fb-zoom-layer" id="pn-cm-fb-zoom-layer">
            <svg class="pn-cm-fb-canvas-svg" id="pn-cm-fb-canvas-svg"></svg>
            <div class="pn-cm-fb-canvas" id="pn-cm-fb-canvas"></div>
          </div>
        </div>

        <!-- Right sidebar: Properties -->
        <div class="pn-cm-fb-sidebar-right" id="pn-cm-fb-sidebar-right">
          <div class="pn-cm-fb-props-empty">
            <span class="material-icons-outlined">touch_app</span>
            <p><?php esc_html_e('Select an element to see its properties', 'pn-customers-manager'); ?></p>
          </div>
          <div class="pn-cm-fb-props-panel" id="pn-cm-fb-props-panel" style="display:none;">
            <div class="pn-cm-fb-sidebar-heading" id="pn-cm-fb-props-heading"><?php esc_html_e('Properties', 'pn-customers-manager'); ?></div>
            <div class="pn-cm-fb-prop-group">
              <label class="pn-cm-fb-prop-label"><?php esc_html_e('Name', 'pn-customers-manager'); ?></label>
              <input aria-label="Name" type="text" id="pn-cm-fb-prop-label" class="pn-cm-fb-prop-input" />
            </div>

            <!-- Node action buttons (icon-only) -->
            <div class="pn-cm-fb-props-actions">
              <button type="button" id="pn-cm-fb-btn-settings" class="pn-cm-fb-props-icon-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Settings', 'pn-customers-manager'); ?>">
                <span class="material-icons-outlined">settings</span>
              </button>
              <div id="pn-cm-fb-wa-chat-btn-wrap" style="display:none;">
                <button type="button" id="pn-cm-fb-wa-chat-btn" class="pn-cm-fb-props-icon-btn pn-cm-fb-props-icon-btn--whatsapp pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('View conversations', 'pn-customers-manager'); ?>">
                  <span class="material-icons-outlined">chat</span>
                </button>
              </div>
              <div id="pn-cm-fb-wa-stats-btn-wrap" style="display:none;">
                <button type="button" id="pn-cm-fb-wa-stats-btn" class="pn-cm-fb-props-icon-btn pn-cm-fb-props-icon-btn--whatsapp pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Statistics', 'pn-customers-manager'); ?>">
                  <span class="material-icons-outlined">bar_chart</span>
                </button>
              </div>
              <div id="pn-cm-fb-wa-dashboard-btn-wrap" style="display:none;">
                <a id="pn-cm-fb-wa-dashboard-btn" class="pn-cm-fb-props-icon-btn pn-cm-fb-props-icon-btn--whatsapp pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Go to dashboard', 'pn-customers-manager'); ?>" href="<?php echo esc_url(admin_url('admin.php?page=pn_customers_manager_whatsapp_ai')); ?>" target="_blank">
                  <span class="material-icons-outlined">open_in_new</span>
                </a>
              </div>
              <div id="pn-cm-fb-ig-chat-btn-wrap" style="display:none;">
                <button type="button" id="pn-cm-fb-ig-chat-btn" class="pn-cm-fb-props-icon-btn pn-cm-fb-props-icon-btn--instagram pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('View conversations', 'pn-customers-manager'); ?>">
                  <span class="material-icons-outlined">photo_camera</span>
                </button>
              </div>
              <div id="pn-cm-fb-ig-stats-btn-wrap" style="display:none;">
                <button type="button" id="pn-cm-fb-ig-stats-btn" class="pn-cm-fb-props-icon-btn pn-cm-fb-props-icon-btn--instagram pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Statistics', 'pn-customers-manager'); ?>">
                  <span class="material-icons-outlined">bar_chart</span>
                </button>
              </div>
              <div id="pn-cm-fb-ig-dashboard-btn-wrap" style="display:none;">
                <a id="pn-cm-fb-ig-dashboard-btn" class="pn-cm-fb-props-icon-btn pn-cm-fb-props-icon-btn--instagram pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Go to dashboard', 'pn-customers-manager'); ?>" href="<?php echo esc_url(admin_url('admin.php?page=pn_customers_manager_instagram_ai')); ?>" target="_blank">
                  <span class="material-icons-outlined">open_in_new</span>
                </a>
              </div>
              <div id="pn-cm-fb-form-submissions-btn-wrap" style="display:none;">
                <button type="button" id="pn-cm-fb-form-submissions-btn" class="pn-cm-fb-props-icon-btn pn-cm-fb-props-icon-btn--primary pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('View submissions', 'pn-customers-manager'); ?>">
                  <span class="material-icons-outlined">assignment</span>
                </button>
              </div>
              <div id="pn-cm-fb-cb-chat-btn-wrap" style="display:none;">
                <button type="button" id="pn-cm-fb-cb-chat-btn" class="pn-cm-fb-props-icon-btn pn-cm-fb-props-icon-btn--primary pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('View conversations', 'pn-customers-manager'); ?>">
                  <span class="material-icons-outlined">forum</span>
                </button>
              </div>
              <div id="pn-cm-fb-cb-stats-btn-wrap" style="display:none;">
                <button type="button" id="pn-cm-fb-cb-stats-btn" class="pn-cm-fb-props-icon-btn pn-cm-fb-props-icon-btn--primary pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Statistics', 'pn-customers-manager'); ?>">
                  <span class="material-icons-outlined">bar_chart</span>
                </button>
              </div>
              <div id="pn-cm-fb-cb-dashboard-btn-wrap" style="display:none;">
                <a id="pn-cm-fb-cb-dashboard-btn" class="pn-cm-fb-props-icon-btn pn-cm-fb-props-icon-btn--primary pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Go to dashboard', 'pn-customers-manager'); ?>" href="<?php echo esc_url(admin_url('admin.php?page=pn_customers_manager_chatbot')); ?>" target="_blank">
                  <span class="material-icons-outlined">open_in_new</span>
                </a>
              </div>
              <button type="button" id="pn-cm-fb-props-export" class="pn-cm-fb-props-icon-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Export node', 'pn-customers-manager'); ?>">
                <span class="material-icons-outlined">file_download</span>
              </button>
              <button type="button" id="pn-cm-fb-props-import" class="pn-cm-fb-props-icon-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Import node', 'pn-customers-manager'); ?>">
                <span class="material-icons-outlined">file_upload</span>
              </button>
              <input aria-label="funnel Import Node File" type="file" id="pn-cm-fb-import-node-file" accept=".json" style="display:none;" />
              <button type="button" id="pn-cm-fb-btn-delete-node" class="pn-cm-fb-props-icon-btn pn-cm-fb-props-icon-btn--danger pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Delete', 'pn-customers-manager'); ?>">
                <span class="material-icons-outlined">delete</span>
              </button>
            </div>

            <!-- Shortcode quick-copy (shown for button/form nodes) -->
            <div id="pn-cm-fb-props-shortcode-wrap" style="display:none;">
              <div class="pn-cm-fb-prop-group">
                <label class="pn-cm-fb-prop-label"><?php esc_html_e('Shortcode', 'pn-customers-manager'); ?></label>
                <div class="pn-cm-fb-props-shortcode-row">
                  <input aria-label="Shortcode" type="text" id="pn-cm-fb-props-shortcode" class="pn-cm-fb-prop-input pn-cm-fb-props-shortcode-input" readonly />
                  <button type="button" id="pn-cm-fb-props-shortcode-copy" class="pn-cm-fb-props-icon-btn pn-customers-manager-btn-copy pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Copy', 'pn-customers-manager'); ?>" data-pn-customers-manager-copy-text="">
                    <span class="material-icons-outlined">content_copy</span>
                  </button>
                </div>
              </div>
            </div>

            <!-- Webhook URL quick-copy (shown for ghl/zoho nodes) -->
            <div id="pn-cm-fb-props-webhook-wrap" style="display:none;">
              <div class="pn-cm-fb-prop-group">
                <label class="pn-cm-fb-prop-label"><?php esc_html_e('Webhook URL', 'pn-customers-manager'); ?></label>
                <div class="pn-cm-fb-props-shortcode-row">
                  <input aria-label="Webhook URL" type="text" id="pn-cm-fb-props-webhook-url" class="pn-cm-fb-prop-input pn-cm-fb-props-shortcode-input" readonly />
                  <button type="button" id="pn-cm-fb-props-webhook-copy" class="pn-cm-fb-props-icon-btn pn-customers-manager-btn-copy pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Copy', 'pn-customers-manager'); ?>" data-pn-customers-manager-copy-text="">
                    <span class="material-icons-outlined">content_copy</span>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- WhatsApp Chat Popup -->
    <div id="pn-cm-fb-wa-popup" class="pn-customers-manager-popup pn-customers-manager-popup-size-large pn-customers-manager-display-none-soft" data-pn-customers-manager-popup-disable-esc="true" data-pn-customers-manager-popup-disable-overlay-close="true" role="dialog" aria-modal="true" aria-labelledby="pn-cm-fb-wa-popup-title">
      <div class="pn-customers-manager-p-30 pn-cm-fb-conv-popup-inner">
        <div class="pn-cm-fb-conv-popup-header pn-customers-manager-mb-20">
          <button type="button" id="pn-cm-fb-wa-popup-back" class="pn-cm-fb-conv-popup-back" style="display:none;" aria-label="<?php esc_attr_e( 'Go back', 'pn-customers-manager' ); ?>"><span class="material-icons-outlined">arrow_back</span></button>
          <span class="material-icons-outlined pn-cm-fb-conv-popup-icon">chat</span>
          <h3 id="pn-cm-fb-wa-popup-title" class="pn-customers-manager-mt-0 pn-customers-manager-mb-0"><?php esc_html_e('WhatsApp Conversations', 'pn-customers-manager'); ?></h3>
          <a href="<?php echo esc_url(admin_url('admin.php?page=pn_customers_manager_whatsapp_ai')); ?>" target="_blank" class="pn-cm-fb-conv-popup-dashboard-link pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Go to dashboard', 'pn-customers-manager'); ?>">
            <span class="material-icons-outlined">open_in_new</span>
          </a>
          <button type="button" id="pn-cm-fb-wa-popup-close" class="pn-customers-manager-popup-close-wrapper" aria-label="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined">close</i></button>
        </div>
        <div id="pn-cm-fb-wa-popup-body" class="pn-cm-fb-conv-popup-body">
          <div class="pn-customers-manager-loader-circle-wrapper"><div class="pn-customers-manager-text-align-center"><div class="pn-customers-manager-loader-circle"><div></div><div></div><div></div><div></div></div></div></div>
        </div>
      </div>
    </div>

    <!-- Instagram Chat Popup -->
    <div id="pn-cm-fb-ig-popup" class="pn-customers-manager-popup pn-customers-manager-popup-size-large pn-customers-manager-display-none-soft" data-pn-customers-manager-popup-disable-esc="true" data-pn-customers-manager-popup-disable-overlay-close="true" role="dialog" aria-modal="true" aria-labelledby="pn-cm-fb-ig-popup-title">
      <div class="pn-customers-manager-p-30 pn-cm-fb-conv-popup-inner">
        <div class="pn-cm-fb-conv-popup-header pn-customers-manager-mb-20">
          <button type="button" id="pn-cm-fb-ig-popup-back" class="pn-cm-fb-conv-popup-back" style="display:none;" aria-label="<?php esc_attr_e( 'Go back', 'pn-customers-manager' ); ?>"><span class="material-icons-outlined">arrow_back</span></button>
          <span class="material-icons-outlined pn-cm-fb-conv-popup-icon">photo_camera</span>
          <h3 id="pn-cm-fb-ig-popup-title" class="pn-customers-manager-mt-0 pn-customers-manager-mb-0"><?php esc_html_e('Instagram Conversations', 'pn-customers-manager'); ?></h3>
          <a href="<?php echo esc_url(admin_url('admin.php?page=pn_customers_manager_instagram_ai')); ?>" target="_blank" class="pn-cm-fb-conv-popup-dashboard-link pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Go to dashboard', 'pn-customers-manager'); ?>">
            <span class="material-icons-outlined">open_in_new</span>
          </a>
          <button type="button" id="pn-cm-fb-ig-popup-close" class="pn-customers-manager-popup-close-wrapper" aria-label="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined">close</i></button>
        </div>
        <div id="pn-cm-fb-ig-popup-body" class="pn-cm-fb-conv-popup-body">
          <div class="pn-customers-manager-loader-circle-wrapper"><div class="pn-customers-manager-text-align-center"><div class="pn-customers-manager-loader-circle"><div></div><div></div><div></div><div></div></div></div></div>
        </div>
      </div>
    </div>

    <!-- Chatbot Conversations Popup -->
    <div id="pn-cm-fb-cb-popup" class="pn-customers-manager-popup pn-customers-manager-popup-size-large pn-customers-manager-display-none-soft" data-pn-customers-manager-popup-disable-esc="true" data-pn-customers-manager-popup-disable-overlay-close="true" role="dialog" aria-modal="true" aria-labelledby="pn-cm-fb-cb-popup-title">
      <div class="pn-customers-manager-p-30 pn-cm-fb-conv-popup-inner">
        <div class="pn-cm-fb-conv-popup-header pn-customers-manager-mb-20">
          <button type="button" id="pn-cm-fb-cb-popup-back" class="pn-cm-fb-conv-popup-back" style="display:none;" aria-label="<?php esc_attr_e( 'Go back', 'pn-customers-manager' ); ?>"><span class="material-icons-outlined">arrow_back</span></button>
          <span class="material-icons-outlined pn-cm-fb-conv-popup-icon">forum</span>
          <h3 id="pn-cm-fb-cb-popup-title" class="pn-customers-manager-mt-0 pn-customers-manager-mb-0"><?php esc_html_e('Chatbot Conversations', 'pn-customers-manager'); ?></h3>
          <a id="pn-cm-fb-cb-popup-dashboard-link" href="<?php echo esc_url(admin_url('admin.php?page=pn_customers_manager_chatbot')); ?>" target="_blank" class="pn-cm-fb-conv-popup-dashboard-link pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Go to dashboard', 'pn-customers-manager'); ?>">
            <span class="material-icons-outlined">open_in_new</span>
          </a>
          <button type="button" id="pn-cm-fb-cb-popup-close" class="pn-customers-manager-popup-close-wrapper" aria-label="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined">close</i></button>
        </div>
        <div id="pn-cm-fb-cb-popup-body" class="pn-cm-fb-conv-popup-body">
          <div class="pn-customers-manager-loader-circle-wrapper"><div class="pn-customers-manager-text-align-center"><div class="pn-customers-manager-loader-circle"><div></div><div></div><div></div><div></div></div></div></div>
        </div>
      </div>
    </div>

    <!-- Statistics Popup (WhatsApp / Instagram / Chatbot, plugin popup class) pn-cm-plugin-popups-migration-20261221 -->
    <div id="pn-cm-fb-stats-popup" class="pn-customers-manager-popup pn-customers-manager-popup-size-full-size pn-customers-manager-display-none-soft" data-pn-customers-manager-popup-disable-esc="true" data-pn-customers-manager-popup-disable-overlay-close="true" role="dialog" aria-modal="true" aria-labelledby="pn-cm-fb-stats-title">
      <div class="pn-customers-manager-p-30">
      <div class="pn-cm-wa-stats-popup-header">
        <h2>
          <span id="pn-cm-fb-stats-icon" class="material-icons-outlined pn-customers-manager-font-size-20">bar_chart</span>
          <span id="pn-cm-fb-stats-title"><?php esc_html_e('Statistics', 'pn-customers-manager'); ?></span>
        </h2>
        <div class="pn-cm-wa-stats-header-actions">
          <div class="pn-cm-wa-stats-range-group" id="pn-cm-fb-stats-range-group">
            <button type="button" class="pn-cm-wa-stats-range-btn" data-range="today"><?php esc_html_e('Today', 'pn-customers-manager'); ?></button>
            <button type="button" class="pn-cm-wa-stats-range-btn" data-range="7d"><?php esc_html_e('7d', 'pn-customers-manager'); ?></button>
            <button type="button" class="pn-cm-wa-stats-range-btn active" data-range="30d"><?php esc_html_e('30d', 'pn-customers-manager'); ?></button>
            <button type="button" class="pn-cm-wa-stats-range-btn" data-range="90d"><?php esc_html_e('90d', 'pn-customers-manager'); ?></button>
            <button type="button" class="pn-cm-wa-stats-range-btn" data-range="custom"><?php esc_html_e('Custom', 'pn-customers-manager'); ?></button>
          </div>
          <div id="pn-cm-fb-stats-custom-dates" class="pn-cm-wa-stats-custom-dates">
            <input aria-label="funnel Stats Date From" type="date" id="pn-cm-fb-stats-date-from" />
            <span>&ndash;</span>
            <input aria-label="funnel Stats Date To" type="date" id="pn-cm-fb-stats-date-to" />
            <button type="button" class="button" id="pn-cm-fb-stats-apply-custom"><?php esc_html_e('Apply', 'pn-customers-manager'); ?></button>
          </div>
          <button type="button" id="pn-cm-fb-stats-close" class="pn-customers-manager-popup-close-wrapper" aria-label="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>">
            <span class="material-icons-outlined">close</span>
          </button>
        </div>
      </div>
      <div class="pn-cm-wa-stats-popup-body" id="pn-cm-fb-stats-body">
        <div id="pn-cm-fb-stats-kpi" class="pn-cm-wa-stats-kpi-grid"></div>
        <div class="pn-cm-wa-stats-charts-grid">
          <div class="pn-cm-wa-stats-chart-box wide">
            <h3><?php esc_html_e('Messages per day', 'pn-customers-manager'); ?></h3>
            <canvas id="pn-cm-fb-chart-messages-day"></canvas>
          </div>
          <div class="pn-cm-wa-stats-chart-box">
            <h3><?php esc_html_e('Messages by hour', 'pn-customers-manager'); ?></h3>
            <canvas id="pn-cm-fb-chart-messages-hour"></canvas>
          </div>
          <div class="pn-cm-wa-stats-chart-box">
            <h3><?php esc_html_e('Conversations by status', 'pn-customers-manager'); ?></h3>
            <canvas id="pn-cm-fb-chart-status"></canvas>
          </div>
          <div class="pn-cm-wa-stats-chart-box">
            <h3><?php esc_html_e('Top contacts', 'pn-customers-manager'); ?></h3>
            <canvas id="pn-cm-fb-chart-top-contacts"></canvas>
          </div>
          <div class="pn-cm-wa-stats-chart-box">
            <h3><?php esc_html_e('Conversations by funnel', 'pn-customers-manager'); ?></h3>
            <canvas id="pn-cm-fb-chart-funnels"></canvas>
          </div>
        </div>
        <div id="pn-cm-fb-stats-truncated" class="pn-cm-wa-stats-truncated" style="display:none;"></div>
        <div id="pn-cm-fb-stats-subscriptions" style="margin:20px 0 4px;"></div>
      </div>
      </div>
    </div>

    <!-- Canvas backups popup (plugin popup class) -->
    <div id="pn-cm-fb-snapshots-popup" class="pn-customers-manager-popup pn-customers-manager-popup-size-large pn-customers-manager-display-none-soft" data-pn-customers-manager-popup-disable-esc="true" data-pn-customers-manager-popup-disable-overlay-close="true" role="dialog" aria-modal="true" aria-labelledby="pn-cm-fb-snapshots-popup-title">
      <div class="pn-customers-manager-p-30">
        <div class="pn-cm-flex-between pn-customers-manager-mb-20">
          <h3 id="pn-cm-fb-snapshots-popup-title" class="pn-customers-manager-mt-0 pn-customers-manager-mb-0"><?php esc_html_e('Funnel backups', 'pn-customers-manager'); ?></h3>
          <button type="button" id="pn-cm-fb-snapshots-popup-close" class="pn-customers-manager-popup-close-wrapper" aria-label="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined">close</i></button>
        </div>
        <div class="pn-customers-manager-popup-content">
          <p><?php esc_html_e('A backup of the previous configuration is saved automatically before every save. Restoring a backup also saves a backup of the current configuration first.', 'pn-customers-manager'); ?></p>
          <div id="pn-cm-fb-snapshots-body"></div>
        </div>
      </div>
    </div>

    <!-- Popup overlay (shared) -->
    <div class="pn-customers-manager-popup-overlay pn-customers-manager-display-none-soft"></div>

    <!-- Settings Popup (generic plugin popup) -->
    <div id="pn-cm-fb-settings-popup" class="pn-customers-manager-popup pn-customers-manager-popup-size-full-size pn-customers-manager-display-none-soft" data-pn-customers-manager-popup-disable-esc="true" data-pn-customers-manager-popup-disable-overlay-close="true" role="dialog" aria-modal="true" aria-labelledby="pn-cm-fb-settings-popup-title">
      <div class="pn-customers-manager-p-30">
        <div class="pn-cm-flex-between pn-customers-manager-mb-20">
          <h3 id="pn-cm-fb-settings-popup-title" class="pn-customers-manager-mt-0 pn-customers-manager-mb-0"><?php esc_html_e('Settings', 'pn-customers-manager'); ?></h3>
          <button type="button" id="pn-cm-fb-settings-popup-close" class="pn-customers-manager-popup-close-wrapper" aria-label="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined">close</i></button>
        </div>
        <div class="pn-customers-manager-popup-content">
          <div class="pn-customers-manager-loader-circle-wrapper"><div class="pn-customers-manager-text-align-center"><div class="pn-customers-manager-loader-circle"><div></div><div></div><div></div><div></div></div></div></div>
        </div>
      </div>
    </div>

    <?php

    // Enqueue styles
    wp_enqueue_style(
      'pn-customers-manager-funnel-builder',
      PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-funnel-builder.css',
      [],
      PN_CUSTOMERS_MANAGER_VERSION
    );

    // Enqueue WhatsApp AI dashboard CSS for the embedded popup
    wp_enqueue_style(
      'pn-customers-manager-whatsapp-ai',
      PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-whatsapp-ai.css',
      [],
      PN_CUSTOMERS_MANAGER_VERSION
    );

    // Enqueue Chart.js (used by statistics popup)
    wp_enqueue_script(
      'pn-cm-chartjs',
      PN_CUSTOMERS_MANAGER_URL . 'assets/js/vendor/chart.min.js',
      [],
      PN_CUSTOMERS_MANAGER_VERSION,
      true
    );

    // Enqueue script
    wp_enqueue_script(
      'pn-customers-manager-funnel-builder',
      PN_CUSTOMERS_MANAGER_URL . 'assets/js/admin/pn-customers-manager-funnel-builder.js',
      ['pn-cm-chartjs'],
      PN_CUSTOMERS_MANAGER_VERSION,
      true
    );

    // Check API configuration status
    $whatsapp_token  = get_option('pn_customers_manager_whatsapp_access_token', '');
    $whatsapp_phone  = get_option('pn_customers_manager_whatsapp_phone_number_id', '');
    $instagram_token = get_option('pn_customers_manager_instagram_access_token', '');
    $instagram_page  = get_option('pn_customers_manager_instagram_page_id', '');

    // Check if any AI provider has a configured key
    $has_ai_key = false;
    if (method_exists('PN_CUSTOMERS_MANAGER_WhatsApp_AI', 'get_ai_providers')) {
      foreach (PN_CUSTOMERS_MANAGER_WhatsApp_AI::get_ai_providers() as $provider) {
        if (!empty(get_option($provider['key_option'], ''))) {
          $has_ai_key = true;
          break;
        }
      }
    } else {
      $has_ai_key = !empty(get_option('pn_customers_manager_openai_api_key', ''));
    }

    $settings_url = admin_url('admin.php?page=pn-customers-manager');

    wp_localize_script('pn-customers-manager-funnel-builder', 'pnCmFunnelBuilder', [
      'ajaxUrl'    => $ajax_url,
      'nonce'      => $nonce,
      'funnelId'   => $funnel_id,
      'funnelActive' => $funnel_id ? (get_post_meta($funnel_id, 'pn_cm_funnel_active', true) !== '0' ? '1' : '0') : '1',
      'canvasData' => $canvas_data,
      'adminUrl'   => admin_url('admin.php'),
      'wooActive'  => class_exists('WooCommerce'),
      'apiStatus'  => [
        'whatsapp'  => !empty($whatsapp_token) && !empty($whatsapp_phone),
        'openai'    => $has_ai_key,
        'instagram' => !empty($instagram_token) && !empty($instagram_page),
        'ghl'       => !empty(get_option('pn_customers_manager_ghl_api_key', '')),
        'zoho'      => class_exists('PN_CUSTOMERS_MANAGER_Zoho') && PN_CUSTOMERS_MANAGER_Zoho::is_connected(),
      ],
      'apiLinks'   => [
        'whatsapp'  => $settings_url . '&section=pn_customers_manager_api_section_start.pn_customers_manager_whatsapp_section_start',
        'openai'    => $settings_url . '&section=pn_customers_manager_api_section_start.pn_customers_manager_openai_section_start',
        'instagram' => $settings_url . '&section=pn_customers_manager_api_section_start.pn_customers_manager_instagram_section_start',
        'ghl'       => $settings_url . '&section=pn_customers_manager_api_section_start.pn_customers_manager_ghl_section_start',
        'zoho'      => $settings_url . '&section=pn_customers_manager_api_section_start.pn_customers_manager_zoho_section_start',
      ],
      'webhookUrls' => [
        'ghl'  => class_exists('PN_CUSTOMERS_MANAGER_GHL') ? PN_CUSTOMERS_MANAGER_GHL::get_webhook_url() : '',
        'zoho' => class_exists('PN_CUSTOMERS_MANAGER_Zoho') ? PN_CUSTOMERS_MANAGER_Zoho::get_webhook_url() : '',
      ],
      'dashboardUrls' => [
        'whatsapp'  => admin_url('admin.php?page=pn_customers_manager_whatsapp_ai'),
        'instagram' => admin_url('admin.php?page=pn_customers_manager_instagram_ai'),
        'chatbot'   => admin_url('admin.php?page=pn_customers_manager_chatbot'),
      ],
      'i18n'       => [
        'saved'              => __('Funnel saved successfully.', 'pn-customers-manager'),
        'saveError'          => __('Error saving funnel.', 'pn-customers-manager'),
        'confirmDelete'      => __('Delete this element?', 'pn-customers-manager'),
        'market'             => __('Market', 'pn-customers-manager'),
        'conversion'         => __('Conversion', 'pn-customers-manager'),
        'noFunnel'           => __('Select a funnel first.', 'pn-customers-manager'),
        'unsavedChanges'     => __('You have unsaved changes. Do you want to continue?', 'pn-customers-manager'),
        'apiNotConfigured'   => __('API not configured', 'pn-customers-manager'),
        'configureApi'       => __('Configure API', 'pn-customers-manager'),
        'conversations'      => __('WhatsApp Conversations', 'pn-customers-manager'),
        'noConversations'    => __('No conversations yet.', 'pn-customers-manager'),
        'messages'           => __('messages', 'pn-customers-manager'),
        'active'             => __('Active', 'pn-customers-manager'),
        'closed'             => __('Closed', 'pn-customers-manager'),
        'loadError'          => __('Error loading conversations.', 'pn-customers-manager'),
        'settings'           => __('Settings', 'pn-customers-manager'),
        'loadingSettings'    => __('Loading settings...', 'pn-customers-manager'),
        'settingsError'      => __('Error loading settings.', 'pn-customers-manager'),
        'igConversations'    => __('Instagram Conversations', 'pn-customers-manager'),
        'igNoConversations'  => __('No Instagram conversations yet.', 'pn-customers-manager'),
        'close'              => __('Close', 'pn-customers-manager'),
        'reset'              => __('Reset', 'pn-customers-manager'),
        'deleteLabel'        => __('Delete', 'pn-customers-manager'),
        'confirmDeleteConv'  => __('Delete this conversation?', 'pn-customers-manager'),
        'confirmReset'       => __('Reset this conversation? All messages will be cleared.', 'pn-customers-manager'),
        'funnelNameRequired' => __('Funnel name is required.', 'pn-customers-manager'),
        'createError'        => __('Error creating funnel.', 'pn-customers-manager'),
        'renamePrompt'       => __('Enter the new funnel name:', 'pn-customers-manager'),
        'renameSuccess'      => __('Funnel renamed successfully.', 'pn-customers-manager'),
        'renameError'        => __('Error renaming funnel.', 'pn-customers-manager'),
        'newFunnelPrompt'    => __('Enter the name for the new funnel:', 'pn-customers-manager'),
        'deleteFunnelConfirm'=> __('Are you sure you want to delete this funnel? This action cannot be undone.', 'pn-customers-manager'),
        'deleteError'        => __('Error deleting funnel.', 'pn-customers-manager'),
        'deleteSuccess'      => __('Funnel deleted successfully.', 'pn-customers-manager'),
        'formFieldLabel'     => __('Label', 'pn-customers-manager'),
        'formFieldType'      => __('Type', 'pn-customers-manager'),
        'formFieldPlaceholder' => __('Placeholder', 'pn-customers-manager'),
        'formFieldRequired'  => __('Required', 'pn-customers-manager'),
        'formFieldOptions'   => __('Options', 'pn-customers-manager'),
        'formFieldRemove'    => __('Remove', 'pn-customers-manager'),
        'formFieldContent'   => __('Content / Instructions', 'pn-customers-manager'),
        'formFieldAcceptTypes' => __('Accepted types (.pdf, .jpg...)', 'pn-customers-manager'),
        'formAddField'       => __('Add field', 'pn-customers-manager'),
        'formOptValue'       => __('Value', 'pn-customers-manager'),
        'formOptLabel'       => __('Label', 'pn-customers-manager'),
        'formAddOption'      => __('Add option', 'pn-customers-manager'),
        'confirmDeleteMulti' => /* translators: %d is the number of selected elements to delete */ __('Delete %d selected elements?', 'pn-customers-manager'),
        'systemNodeProtected' => __('Market and Conversion are system nodes and cannot be deleted.', 'pn-customers-manager'),
        'properties'         => __('Properties', 'pn-customers-manager'),
        'exportError'        => __('Error exporting funnel.', 'pn-customers-manager'),
        'importError'        => __('Error importing funnel.', 'pn-customers-manager'),
        'importSuccess'      => __('Funnel imported successfully.', 'pn-customers-manager'),
        'confirmImport'      => __('Import this funnel? A new funnel will be created.', 'pn-customers-manager'),
        'invalidFile'        => __('Invalid file. Please select a valid funnel JSON export.', 'pn-customers-manager'),
        'noFunnelExport'     => __('Select a funnel first to export.', 'pn-customers-manager'),
        'statistics'         => __('Statistics', 'pn-customers-manager'),
        'goToDashboard'      => __('Go to dashboard', 'pn-customers-manager'),
        'statsError'         => __('Error loading statistics.', 'pn-customers-manager'),
        'totalConv'          => __('Total Conversations', 'pn-customers-manager'),
        'activeConv'         => __('Active', 'pn-customers-manager'),
        'received'           => __('Received', 'pn-customers-manager'),
        'sent'               => __('Sent', 'pn-customers-manager'),
        'uniqueContacts'     => __('Unique Contacts', 'pn-customers-manager'),
        'avgMsgsConv'        => __('Avg Msgs/Conv', 'pn-customers-manager'),
        'avgRespTime'        => __('Avg Response Time', 'pn-customers-manager'),
        'messagesLabel'      => __('Messages', 'pn-customers-manager'),
        'noFunnelLabel'      => __('No funnel', 'pn-customers-manager'),
        'subsTitle'          => __('Active chatbot subscriptions by product', 'pn-customers-manager'),
        'subsNone'           => __('No active chatbot subscriptions for this funnel yet.', 'pn-customers-manager'),
        'subsProduct'        => __('Product', 'pn-customers-manager'),
        'subsActive'         => __('Active subscriptions', 'pn-customers-manager'),
        'subsUnlimited'      => __('Unlimited access', 'pn-customers-manager'),
        'subsExp7'           => __('Expiring in 7 days', 'pn-customers-manager'),
        'subsExp30'          => __('Expiring in 30 days', 'pn-customers-manager'),
        'subsAvg'            => __('Average days remaining', 'pn-customers-manager'),
        'subsNext'           => __('Next expiry', 'pn-customers-manager'),
        'subsDays'           => __('Days remaining', 'pn-customers-manager'),
        'statsTruncated'     => __('Statistics are based on the most recent 1000 conversations in the selected range. Some data may be approximate.', 'pn-customers-manager'),
        'today'              => __('Today', 'pn-customers-manager'),
        'apply'              => __('Apply', 'pn-customers-manager'),
        'msgPerDay'          => __('Messages per day', 'pn-customers-manager'),
        'msgByHour'          => __('Messages by hour', 'pn-customers-manager'),
        'convByStatus'       => __('Conversations by status', 'pn-customers-manager'),
        'topContacts'        => __('Top contacts', 'pn-customers-manager'),
        'convByFunnel'       => __('Conversations by funnel', 'pn-customers-manager'),
        'cbConversations'    => __('Chatbot Conversations', 'pn-customers-manager'),
        'cbNoCon'            => __('No chatbot conversations yet.', 'pn-customers-manager'),
        'cbTotalConv'        => __('Total Conversations', 'pn-customers-manager'),
        'cbActiveConv'       => __('Active', 'pn-customers-manager'),
        'cbTotalMsgs'        => __('Total Messages', 'pn-customers-manager'),
        'cbAvgMsgs'          => __('Avg Msgs/Conv', 'pn-customers-manager'),
        'cbSession'          => __('Session', 'pn-customers-manager'),
        'cbSource'           => __('Source', 'pn-customers-manager'),
        'cbUser'             => __('User', 'pn-customers-manager'),
        'cbGuest'            => __('Guest', 'pn-customers-manager'),
        'cbLastActivity'     => __('Last activity', 'pn-customers-manager'),
        'cbView'             => __('View', 'pn-customers-manager'),
        'cbConvPerDay'       => __('Conversations per day', 'pn-customers-manager'),
        'cbTopSources'       => __('Top sources', 'pn-customers-manager'),
        'cbByStatus'         => __('By status', 'pn-customers-manager'),
        'cbConfirmDelete'    => __('Delete this chatbot conversation?', 'pn-customers-manager'),
        'snapshotsTitle'     => __('Funnel backups', 'pn-customers-manager'),
        'snapshotsNone'      => __('No backups yet. A backup is created automatically the next time this funnel is saved.', 'pn-customers-manager'),
        'snapshotsError'     => __('Error loading backups.', 'pn-customers-manager'),
        'snapshotRestore'    => __('Restore', 'pn-customers-manager'),
        'snapshotNodes'      => __('nodes', 'pn-customers-manager'),
        'snapshotBy'         => __('by', 'pn-customers-manager'),
        'snapshotConfirm'    => __('Restore this backup? The current configuration will be backed up first, and any unsaved changes will be lost.', 'pn-customers-manager'),
        'snapshotRestored'   => __('Backup restored.', 'pn-customers-manager'),
        'snapshotRestoreErr' => __('Error restoring backup.', 'pn-customers-manager'),
        'emptyCanvasConfirm' => __('This save would replace the current funnel configuration with an empty canvas. Continue?', 'pn-customers-manager'),
        'previous'           => __('Previous', 'pn-customers-manager'),
        'next'               => __('Next', 'pn-customers-manager'),
        'ascending'          => __('Ascending', 'pn-customers-manager'),
        'descending'         => __('Descending', 'pn-customers-manager'),
        'invalidNodeFile'    => __('Invalid node export file.', 'pn-customers-manager'),
        'noNodeSelected'     => __('Select a node first.', 'pn-customers-manager'),
        'nodeImported'       => __('Node imported successfully.', 'pn-customers-manager'),
        'noFunnelDesign'     => __('Select a funnel to start designing', 'pn-customers-manager'),
        'toggleStatusError'  => __('Error toggling funnel status.', 'pn-customers-manager'),
        'cbFunnel'           => __('Funnel', 'pn-customers-manager'),
        'cbCreated'          => __('Created', 'pn-customers-manager'),
        'cbUpdated'          => __('Updated', 'pn-customers-manager'),
        'igNoMessages'       => __('No messages yet.', 'pn-customers-manager'),
        'mediaSelectImage'   => __('Select image', 'pn-customers-manager'),
        'mediaSelectImages'  => __('Select images', 'pn-customers-manager'),
        'subsAdd'            => __('Add days', 'pn-customers-manager'),
        'subsRemove'         => __('Remove days', 'pn-customers-manager'),
        'subsSet'            => __('Set days', 'pn-customers-manager'),
        'subsClear'          => __('Clear adjustment', 'pn-customers-manager'),
        'subsRevoke'         => __('Revoke', 'pn-customers-manager'),
        'subsConfirm'        => __('Apply this access change?', 'pn-customers-manager'),
        'subsDaysPh'         => __('Days', 'pn-customers-manager'),
        'typeTrafficSource'  => __('Traffic source', 'pn-customers-manager'),
        'typeLandingPage'    => __('Landing page', 'pn-customers-manager'),
        'typeCheckout'       => __('Checkout', 'pn-customers-manager'),
        'typeFollowUp'       => __('Follow-up', 'pn-customers-manager'),
        'typeCommunication'  => __('Communication', 'pn-customers-manager'),
        'typeContent'        => __('Content', 'pn-customers-manager'),
        'formTypeText'       => __('Text', 'pn-customers-manager'),
        'formTypeEmail'      => __('Email', 'pn-customers-manager'),
        'formTypeNumber'     => __('Number', 'pn-customers-manager'),
        'formTypeTel'        => __('Tel', 'pn-customers-manager'),
        'formTypeUrl'        => __('URL', 'pn-customers-manager'),
        'formTypeDate'       => __('Date', 'pn-customers-manager'),
        'formTypeTextarea'   => __('Textarea', 'pn-customers-manager'),
        'formTypeSelect'     => __('Select', 'pn-customers-manager'),
        'formTypeCheckbox'   => __('Checkbox', 'pn-customers-manager'),
        'formTypeRadio'      => __('Radio', 'pn-customers-manager'),
        'formTypeFile'       => __('File', 'pn-customers-manager'),
        'formTypeInfo'       => __('Text / Info', 'pn-customers-manager'),
      ],
    ]);
  }

  /**
   * Count nodes/connections in a decoded canvas.
   *
   * @since 1.2.269
   * @param mixed $decoded Decoded canvas.
   * @return array{0:int,1:int} Node count, connection count.
   */
  private static function canvas_counts($decoded) {
    $nodes       = (is_array($decoded) && isset($decoded['nodes']) && is_array($decoded['nodes'])) ? count($decoded['nodes']) : 0;
    $connections = (is_array($decoded) && isset($decoded['connections']) && is_array($decoded['connections'])) ? count($decoded['connections']) : 0;
    return [$nodes, $connections];
  }

  /**
   * Node types that every funnel must always contain.
   *
   * Market and Conversion are the fixed entry and exit points of a
   * funnel; the builder creates them by default for new funnels (see
   * initDefaultNodes() in the builder script, which uses these same
   * type/subtype keys and the node id equal to the type). A funnel
   * that lost them — as the Chatty funnel did — cannot be repaired
   * from the builder, because the palette offers no way to add them
   * back, so the canvas is healed automatically instead.
   *
   * @since 1.2.270
   * @return string[]
   */
  private static function system_node_types() {
    return ['market', 'conversion'];
  }

  /**
   * Build a system node with its default configuration, shaped
   * exactly like the ones the builder creates for a new funnel.
   *
   * @since 1.2.270
   * @param string $type System node type ('market' or 'conversion').
   * @param int    $x    Canvas X position.
   * @param int    $y    Canvas Y position.
   * @return array
   */
  private static function default_system_node($type, $x, $y) {
    $labels = [
      'market'     => __('Market', 'pn-customers-manager'),
      'conversion' => __('Conversion', 'pn-customers-manager'),
    ];
    return [
      'id'      => $type,
      'type'    => $type,
      'subtype' => $type,
      'label'   => $labels[$type],
      'x'       => $x,
      'y'       => $y,
      'config'  => new \stdClass(),
    ];
  }

  /**
   * Guarantee that a decoded canvas contains its system nodes.
   *
   * Missing Market/Conversion nodes are appended with the default
   * configuration, placed on the same row as the existing nodes:
   * Market to the left of the leftmost node, Conversion to the right
   * of the rightmost one (fixed default positions on an empty
   * canvas). Existing system nodes are left untouched, so a healed
   * funnel keeps whatever configuration its nodes already have.
   *
   * @since 1.2.270
   * @param mixed $decoded Decoded canvas.
   * @return array{0:mixed,1:bool} The canvas and whether it changed.
   */
  private static function ensure_system_nodes($decoded) {
    if (!is_array($decoded) || !isset($decoded['nodes']) || !is_array($decoded['nodes'])) {
      return [$decoded, false];
    }

    $present = [];
    $min_x   = null;
    $max_x   = null;
    $min_y   = null;
    foreach ($decoded['nodes'] as $node) {
      if (!is_array($node)) {
        continue;
      }
      if (isset($node['type']) && in_array($node['type'], self::system_node_types(), true)) {
        $present[$node['type']] = true;
      }
      if (isset($node['x']) && is_numeric($node['x'])) {
        $min_x = ($min_x === null) ? (int) $node['x'] : min($min_x, (int) $node['x']);
        $max_x = ($max_x === null) ? (int) $node['x'] : max($max_x, (int) $node['x']);
      }
      if (isset($node['y']) && is_numeric($node['y'])) {
        $min_y = ($min_y === null) ? (int) $node['y'] : min($min_y, (int) $node['y']);
      }
    }

    $missing = array_diff(self::system_node_types(), array_keys($present));
    if (!$missing) {
      return [$decoded, false];
    }

    $y = ($min_y === null) ? 288 : $min_y;
    foreach ($missing as $type) {
      if ('market' === $type) {
        $x = ($min_x === null) ? 96 : max(24, $min_x - 240);
      } else {
        $x = ($max_x === null) ? 1056 : $max_x + 240;
      }
      $decoded['nodes'][] = self::default_system_node($type, $x, $y);
    }

    return [$decoded, true];
  }

  /**
   * Remove credential-looking values from a decoded canvas in place.
   *
   * Node configuration holds no API keys by design (provider keys live
   * in plugin options, never in the canvas), so this is defence in
   * depth for future node types: a value stored under a key named like
   * api_key / secret / password / access_token is blanked in the
   * snapshot and would have to be re-entered after a restore, instead
   * of being copied into every backup. Keys such as cb_max_tokens do
   * not match.
   *
   * @since 1.2.269
   * @param mixed $value Decoded canvas (by reference).
   * @return bool True when something was blanked.
   */
  private static function redact_canvas_secrets(&$value) {
    $changed = false;
    if (!is_array($value)) {
      return false;
    }
    foreach ($value as $key => &$item) {
      if (is_string($key) && is_scalar($item) && '' !== (string) $item
          && preg_match('/(^|_)(api_key|apikey|secret|password|access_token|auth_token|private_key)($|_)/i', $key)) {
        $item    = '';
        $changed = true;
      } elseif (is_array($item)) {
        if (self::redact_canvas_secrets($item)) {
          $changed = true;
        }
      }
    }
    unset($item);
    return $changed;
  }

  /**
   * Push a snapshot of a canvas onto the funnel's backup list.
   *
   * Called BEFORE any write that overwrites the stored canvas, with
   * the canvas that is about to be replaced. Empty canvases and exact
   * duplicates of the newest snapshot are skipped, so repeated saves
   * of the same state do not evict older backups. The list is capped
   * at SNAPSHOT_LIMIT, newest first.
   *
   * The snapshot stores the canvas exactly as stored in
   * CANVAS_META_KEY (same sensitivity, same database): it adds no new
   * kind of data, it is kept in protected meta, and it is only ever
   * read back through the capability-gated endpoints below, which
   * never return canvas contents to the browser.
   *
   * @since 1.2.269
   * @param int    $funnel_id   Funnel post ID.
   * @param string $canvas_json Canvas about to be overwritten.
   * @param string $reason      save|restore|product_sync.
   * @return bool True when a snapshot was stored.
   */
  public static function snapshot_canvas($funnel_id, $canvas_json, $reason = 'save') {
    $funnel_id   = absint($funnel_id);
    $canvas_json = is_string($canvas_json) ? $canvas_json : '';
    if (!$funnel_id || '' === trim($canvas_json)) {
      return false;
    }

    $decoded = json_decode($canvas_json, true);
    list($node_count, $connection_count) = self::canvas_counts($decoded);
    if (0 === $node_count && 0 === $connection_count) {
      // Nothing worth recovering (empty/default canvas).
      return false;
    }

    // Defence in depth: never copy credential-looking values into a
    // backup. Only re-encode when something was actually blanked, so
    // the common case stores the canvas byte for byte.
    if (is_array($decoded) && self::redact_canvas_secrets($decoded)) {
      if (isset($decoded['nodes']) && is_array($decoded['nodes'])) {
        foreach ($decoded['nodes'] as &$node) {
          if (is_array($node) && array_key_exists('config', $node) && is_array($node['config']) && empty($node['config'])) {
            $node['config'] = new \stdClass();
          }
        }
        unset($node);
      }
      $encoded = wp_json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
      if (false === $encoded) {
        return false;
      }
      $canvas_json = $encoded;
    }

    $snapshots = get_post_meta($funnel_id, self::SNAPSHOTS_META_KEY, true);
    if (!is_array($snapshots)) {
      $snapshots = [];
    }

    $hash = hash('sha256', $canvas_json);
    if (!empty($snapshots[0]['hash']) && hash_equals((string) $snapshots[0]['hash'], $hash)) {
      return false;
    }

    $user = wp_get_current_user();
    array_unshift($snapshots, [
      'id'               => wp_generate_uuid4(),
      'created_at'       => time(),
      'user_id'          => $user ? (int) $user->ID : 0,
      'user_name'        => $user ? $user->display_name : '',
      'reason'           => sanitize_key($reason),
      'node_count'       => $node_count,
      'connection_count' => $connection_count,
      'hash'             => $hash,
      'canvas'           => $canvas_json,
    ]);
    $snapshots = array_slice($snapshots, 0, self::SNAPSHOT_LIMIT);

    // wp_slash: update_post_meta() unslashes, and the canvas JSON
    // contains backslash escapes that must survive the roundtrip
    // (same pattern the chatbot product sync already uses).
    return (bool) update_post_meta($funnel_id, self::SNAPSHOTS_META_KEY, wp_slash($snapshots));
  }

  /**
   * Write a canvas JSON string to the funnel, bypassing the
   * wp_slash/wp_unslash roundtrip that silently fails on escaped
   * content (extracted from ajax_save_canvas(), behaviour unchanged).
   *
   * @since 1.2.269
   * @param int    $funnel_id   Funnel post ID.
   * @param string $canvas_json Canvas JSON.
   * @return bool
   */
  private static function write_canvas($funnel_id, $canvas_json) {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $meta_id = $wpdb->get_var($wpdb->prepare(
      "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s LIMIT 1",
      $funnel_id,
      self::CANVAS_META_KEY
    ));

    if ($meta_id) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
      $result = $wpdb->update(
        $wpdb->postmeta,
        ['meta_value' => $canvas_json], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        ['meta_id' => $meta_id],
        ['%s'],
        ['%d']
      );
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
      $result = $wpdb->insert(
        $wpdb->postmeta,
        [
          'post_id'    => $funnel_id,
          'meta_key'   => self::CANVAS_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
          'meta_value' => $canvas_json, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        ],
        ['%d', '%s', '%s']
      );
    }

    wp_cache_delete($funnel_id, 'post_meta');
    return false !== $result;
  }

  /**
   * AJAX: List canvas backups for a funnel (summaries only, the
   * canvas contents never leave the server).
   *
   * Nonce and per-object capability are enforced by the AJAX
   * dispatcher; the capability is re-checked here like in
   * ajax_save_canvas().
   *
   * @since 1.2.269
   * @param int $funnel_id
   */
  public static function ajax_list_snapshots($funnel_id) {
    $funnel = $funnel_id ? get_post($funnel_id) : null;
    if (!$funnel || $funnel->post_type !== 'pn_cm_funnel' || !current_user_can('edit_pn_cm_funnel', $funnel_id)) {
      echo wp_json_encode([
        'error_key'     => 'no_permission',
        'error_content' => esc_html__('You do not have permission to edit this funnel.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $snapshots = get_post_meta($funnel_id, self::SNAPSHOTS_META_KEY, true);
    $list      = [];
    if (is_array($snapshots)) {
      foreach ($snapshots as $snapshot) {
        if (!is_array($snapshot) || empty($snapshot['id'])) {
          continue;
        }
        $created = isset($snapshot['created_at']) ? (int) $snapshot['created_at'] : 0;
        $list[]  = [
          'id'               => (string) $snapshot['id'],
          'date'             => $created ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $created) : '',
          'user_name'        => isset($snapshot['user_name']) ? (string) $snapshot['user_name'] : '',
          'reason'           => isset($snapshot['reason']) ? (string) $snapshot['reason'] : '',
          'node_count'       => isset($snapshot['node_count']) ? (int) $snapshot['node_count'] : 0,
          'connection_count' => isset($snapshot['connection_count']) ? (int) $snapshot['connection_count'] : 0,
        ];
      }
    }

    echo wp_json_encode([
      'error_key' => '',
      'success'   => true,
      'snapshots' => $list,
    ]);
    exit;
  }

  /**
   * AJAX: Restore a canvas backup.
   *
   * The current canvas is snapshotted first (reason "restore"), so a
   * restore is itself reversible. Nonce and per-object capability
   * are enforced by the AJAX dispatcher; the capability is
   * re-checked here like in ajax_save_canvas().
   *
   * @since 1.2.269
   * @param int $funnel_id
   */
  public static function ajax_restore_snapshot($funnel_id) {
    $funnel = $funnel_id ? get_post($funnel_id) : null;
    if (!$funnel || $funnel->post_type !== 'pn_cm_funnel' || !current_user_can('edit_pn_cm_funnel', $funnel_id)) {
      echo wp_json_encode([
        'error_key'     => 'no_permission',
        'error_content' => esc_html__('You do not have permission to edit this funnel.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified at AJAX handler entry.
    $snapshot_id = isset($_POST['snapshot_id']) ? sanitize_text_field(wp_unslash($_POST['snapshot_id'])) : '';

    $snapshots = get_post_meta($funnel_id, self::SNAPSHOTS_META_KEY, true);
    $found     = null;
    if (is_array($snapshots)) {
      foreach ($snapshots as $snapshot) {
        if (is_array($snapshot) && isset($snapshot['id']) && hash_equals((string) $snapshot['id'], $snapshot_id)) {
          $found = $snapshot;
          break;
        }
      }
    }

    if (!$found || !isset($found['canvas']) || !is_string($found['canvas'])
        || null === json_decode($found['canvas'], true)) {
      echo wp_json_encode([
        'error_key'     => 'snapshot_not_found',
        'error_content' => esc_html__('Backup not found.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $current_canvas = (string) get_post_meta($funnel_id, self::CANVAS_META_KEY, true);
    if (hash('sha256', $current_canvas) === hash('sha256', $found['canvas'])) {
      echo wp_json_encode([
        'error_key' => '',
        'success'   => true,
        'unchanged' => true,
      ]);
      exit;
    }

    // Back up the current configuration before replacing it.
    self::snapshot_canvas($funnel_id, $current_canvas, 'restore');

    // Restoring an old backup must not bring back a canvas without
    // its system nodes: heal it before writing.
    $restore_canvas  = $found['canvas'];
    $restore_decoded = json_decode($restore_canvas, true);
    list($restore_decoded, $system_nodes_added) = self::ensure_system_nodes($restore_decoded);
    if ($system_nodes_added) {
      $restore_canvas = wp_json_encode($restore_decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    $ok = self::write_canvas($funnel_id, $restore_canvas);
    if ($ok && class_exists('PN_CUSTOMERS_MANAGER_Chatbot')) {
      PN_CUSTOMERS_MANAGER_Chatbot::sync_funnel_chatbot_products(
        $funnel_id,
        $restore_decoded,
        json_decode($current_canvas, true)
      );
    }

    echo wp_json_encode([
      'error_key'     => $ok ? '' : 'restore_failed',
      'error_content' => $ok ? '' : esc_html__('Failed to restore backup.', 'pn-customers-manager'),
      'success'       => $ok,
    ]);
    exit;
  }

  /**
   * AJAX: Save funnel canvas data.
   *
   * @param int $funnel_id
   */
  public static function ajax_save_canvas($funnel_id) {
    if (empty($funnel_id)) {
      echo wp_json_encode([
        'error_key'     => 'missing_funnel_id',
        'error_content' => esc_html__('No funnel ID provided.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $funnel = get_post($funnel_id);
    if (!$funnel || $funnel->post_type !== 'pn_cm_funnel') {
      echo wp_json_encode([
        'error_key'     => 'invalid_funnel',
        'error_content' => esc_html__('Funnel not found.', 'pn-customers-manager'),
      ]);
      exit;
    }

    if (!current_user_can('edit_pn_cm_funnel', $funnel_id)) {
      echo wp_json_encode([
        'error_key'     => 'no_permission',
        'error_content' => esc_html__('You do not have permission to edit this funnel.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified at method entry via check_ajax_referer; JSON payload parsed and validated below.
    $canvas_json = isset($_POST['canvas_data']) ? wp_unslash($_POST['canvas_data']) : '';

    // Validate JSON.
    $decoded = json_decode($canvas_json, true);
    if ($canvas_json !== '' && $decoded === null) {
      echo wp_json_encode([
        'error_key'     => 'invalid_json',
        'error_content' => esc_html__('Invalid canvas data.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // Re-encode with UNESCAPED_UNICODE to preserve emojis and multi-byte chars.
    // Ensure node config objects stay as objects (not arrays) after roundtrip.
    if ($decoded !== null) {
      if (isset($decoded['nodes']) && is_array($decoded['nodes'])) {
        foreach ($decoded['nodes'] as &$node) {
          if (array_key_exists('config', $node) && is_array($node['config']) && empty($node['config'])) {
            $node['config'] = new \stdClass();
          }
        }
        unset($node);
      }
      $canvas_json = wp_json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    $old_canvas_json    = (string) get_post_meta($funnel_id, self::CANVAS_META_KEY, true);
    $old_canvas_decoded = json_decode($old_canvas_json, true);

    // Empty-canvas guard: never replace a configured funnel with an
    // empty canvas (no nodes) unless the user explicitly confirmed
    // it in the builder. This is the accidental-wipe path: a builder
    // that failed to load the canvas would otherwise save emptiness
    // over the real configuration. Deleting every node on purpose
    // still works, after the confirmation.
    list($old_node_count) = self::canvas_counts($old_canvas_decoded);
    list($new_node_count) = self::canvas_counts($decoded);
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified at AJAX handler entry.
    $confirm_empty = isset($_POST['confirm_empty']) && '1' === sanitize_text_field(wp_unslash($_POST['confirm_empty']));
    if ($old_node_count > 0 && 0 === $new_node_count && !$confirm_empty) {
      echo wp_json_encode([
        'error_key'     => 'empty_canvas_guard',
        'error_content' => esc_html__('This save would replace the current funnel configuration with an empty canvas.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // System nodes: a save can never persist a canvas without its
    // Market and Conversion nodes. If the builder sends a canvas
    // missing them (deleted before this protection existed, removed
    // by hand or by another client), they are recreated with the
    // default configuration before anything is stored. The
    // empty-canvas guard above intentionally runs on the canvas as
    // sent, so wiping every other node still needs its confirmation.
    if ($decoded !== null) {
      list($decoded, $system_nodes_added) = self::ensure_system_nodes($decoded);
      if ($system_nodes_added) {
        $canvas_json = wp_json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
      }
    }

    // Automatic backup of the configuration about to be replaced.
    // Revisions never copy post meta, so without this the previous
    // canvas would be unrecoverable after any save.
    if ($old_canvas_json !== $canvas_json) {
      self::snapshot_canvas($funnel_id, $old_canvas_json, 'save');
    }

    $ok = self::write_canvas($funnel_id, $canvas_json);
    if ($ok && $decoded !== null && class_exists('PN_CUSTOMERS_MANAGER_Chatbot')) {
      PN_CUSTOMERS_MANAGER_Chatbot::sync_funnel_chatbot_products($funnel_id, $decoded, $old_canvas_decoded);
    }

    echo wp_json_encode([
      'error_key'     => $ok ? '' : 'save_failed',
      'error_content' => $ok ? '' : esc_html__('Failed to save canvas data.', 'pn-customers-manager'),
      'success'       => $ok,
    ]);
    exit;
  }

  /**
   * AJAX: Load funnel canvas data.
   *
   * @param int $funnel_id
   */
  public static function ajax_load_canvas($funnel_id) {
    if (empty($funnel_id)) {
      echo wp_json_encode([
        'error_key'     => 'missing_funnel_id',
        'error_content' => esc_html__('No funnel ID provided.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $funnel = get_post($funnel_id);
    if (!$funnel || $funnel->post_type !== 'pn_cm_funnel') {
      echo wp_json_encode([
        'error_key'     => 'invalid_funnel',
        'error_content' => esc_html__('Funnel not found.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $canvas_data = get_post_meta($funnel_id, self::CANVAS_META_KEY, true);
    if (!empty($canvas_data) && json_decode($canvas_data, true) === null) {
      $repaired = preg_replace_callback('/[\x00-\x1f\x7f]/', function($m) {
        $c = $m[0];
        if ($c === "\n") return '\\n';
        if ($c === "\r") return '\\r';
        if ($c === "\t") return '\\t';
        return sprintf('\\u%04x', ord($c));
      }, $canvas_data);
      if (json_decode($repaired, true) !== null) {
        $canvas_data = $repaired;
      }
    }

    // Heal funnels that lost their system nodes (Market /
    // Conversion): serve the canvas with the nodes recreated, and
    // persist the healed canvas when the user may edit the funnel.
    $load_decoded = $canvas_data ? json_decode($canvas_data, true) : null;
    if ($load_decoded !== null) {
      list($load_decoded, $system_nodes_added) = self::ensure_system_nodes($load_decoded);
      if ($system_nodes_added) {
        $canvas_data = wp_json_encode($load_decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (current_user_can('edit_pn_cm_funnel', $funnel_id)) {
          self::write_canvas($funnel_id, $canvas_data);
        }
      }
    }

    echo wp_json_encode([
      'error_key'   => '',
      'canvas_data' => $canvas_data ?: '',
      'title'       => $funnel->post_title,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
  }

  /**
   * AJAX: Create new funnel.
   */
  public static function ajax_create_funnel() {
    if (!current_user_can('edit_pn_cm_funnels')) {
      echo wp_json_encode([
        'error_key'     => 'no_permission',
        'error_content' => esc_html__('You do not have permission to create funnels.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified at AJAX handler entry.
    $funnel_name = isset($_POST['funnel_name']) ? sanitize_text_field(wp_unslash($_POST['funnel_name'])) : '';

    if (empty($funnel_name)) {
      echo wp_json_encode([
        'error_key'     => 'missing_name',
        'error_content' => esc_html__('Funnel name is required.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // Create the funnel post
    $funnel_id = wp_insert_post([
      'post_type'   => 'pn_cm_funnel',
      'post_title'  => $funnel_name,
      'post_status' => 'publish',
    ]);

    if (is_wp_error($funnel_id)) {
      echo wp_json_encode([
        'error_key'     => 'creation_failed',
        'error_content' => esc_html__('Failed to create funnel.', 'pn-customers-manager'),
      ]);
      exit;
    }

    echo wp_json_encode([
      'error_key'  => '',
      'success'    => true,
      'funnel_id'  => $funnel_id,
      'funnel_url' => admin_url('admin.php?page=pn_customers_manager_funnel_builder&funnel_id=' . $funnel_id),
    ]);
    exit;
  }

  /**
   * AJAX: Delete funnel.
   */
  public static function ajax_delete_funnel() {
    if (!current_user_can('delete_pn_cm_funnels')) {
      echo wp_json_encode([
        'error_key'     => 'no_permission',
        'error_content' => esc_html__('You do not have permission to delete funnels.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified at AJAX handler entry.
    $funnel_id = isset($_POST['funnel_id']) ? intval($_POST['funnel_id']) : 0;

    if (!$funnel_id) {
      echo wp_json_encode([
        'error_key'     => 'missing_id',
        'error_content' => esc_html__('Funnel ID is required.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // Verify the funnel exists and is the correct post type
    $funnel = get_post($funnel_id);
    if (!$funnel || $funnel->post_type !== 'pn_cm_funnel') {
      echo wp_json_encode([
        'error_key'     => 'invalid_funnel',
        'error_content' => esc_html__('Invalid funnel.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // Delete the funnel
    $result = wp_delete_post($funnel_id, true);

    if (!$result) {
      echo wp_json_encode([
        'error_key'     => 'deletion_failed',
        'error_content' => esc_html__('Failed to delete funnel.', 'pn-customers-manager'),
      ]);
      exit;
    }

    echo wp_json_encode([
      'error_key' => '',
      'success'   => true,
    ]);
    exit;
  }

  /**
   * AJAX: Rename funnel.
   */
  public static function ajax_rename_funnel() {
    if (!current_user_can('edit_pn_cm_funnels')) {
      echo wp_json_encode([
        'error_key'     => 'no_permission',
        'error_content' => esc_html__('You do not have permission to edit funnels.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified at AJAX handler entry.
    $funnel_id   = isset($_POST['funnel_id']) ? intval($_POST['funnel_id']) : 0;
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified at AJAX handler entry.
    $funnel_name = isset($_POST['funnel_name']) ? sanitize_text_field(wp_unslash($_POST['funnel_name'])) : '';

    if (!$funnel_id || empty($funnel_name)) {
      echo wp_json_encode([
        'error_key'     => 'missing_data',
        'error_content' => esc_html__('Funnel ID and name are required.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $funnel = get_post($funnel_id);
    if (!$funnel || $funnel->post_type !== 'pn_cm_funnel') {
      echo wp_json_encode([
        'error_key'     => 'invalid_funnel',
        'error_content' => esc_html__('Invalid funnel.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $result = wp_update_post([
      'ID'         => $funnel_id,
      'post_title' => $funnel_name,
    ]);

    if (is_wp_error($result)) {
      echo wp_json_encode([
        'error_key'     => 'rename_failed',
        'error_content' => esc_html__('Failed to rename funnel.', 'pn-customers-manager'),
      ]);
      exit;
    }

    echo wp_json_encode([
      'error_key'   => '',
      'success'     => true,
      'funnel_name' => $funnel_name,
    ]);
    exit;
  }

  /**
   * AJAX: Export funnel as JSON.
   *
   * @param int $funnel_id
   */
  public static function ajax_export_funnel($funnel_id) {
    if (empty($funnel_id)) {
      echo wp_json_encode([
        'error_key'     => 'missing_funnel_id',
        'error_content' => esc_html__('No funnel ID provided.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $funnel = get_post($funnel_id);
    if (!$funnel || $funnel->post_type !== 'pn_cm_funnel') {
      echo wp_json_encode([
        'error_key'     => 'invalid_funnel',
        'error_content' => esc_html__('Funnel not found.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $canvas_data = get_post_meta($funnel_id, self::CANVAS_META_KEY, true);
    $canvas_obj  = $canvas_data ? json_decode($canvas_data, true) : null;

    echo wp_json_encode([
      'error_key'       => '',
      'pn_cm_export_type' => 'funnel',
      'version'         => '1.0',
      'title'           => $funnel->post_title,
      'canvas_data'     => $canvas_obj,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
  }

  /**
   * AJAX: Import funnel from JSON.
   */
  public static function ajax_import_funnel() {
    if (!current_user_can('edit_pn_cm_funnels')) {
      echo wp_json_encode([
        'error_key'     => 'no_permission',
        'error_content' => esc_html__('You do not have permission to create funnels.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- JSON payload parsed and validated below; nonce verified at AJAX handler entry.
    $raw_json = isset($_POST['import_data']) ? wp_unslash($_POST['import_data']) : '';

    if (empty($raw_json)) {
      echo wp_json_encode([
        'error_key'     => 'missing_data',
        'error_content' => esc_html__('No import data provided.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $data = json_decode($raw_json, true);

    if (!$data || !isset($data['pn_cm_export_type']) || $data['pn_cm_export_type'] !== 'funnel') {
      echo wp_json_encode([
        'error_key'     => 'invalid_format',
        'error_content' => esc_html__('Invalid funnel export file.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $title = isset($data['title']) ? sanitize_text_field($data['title']) : __('Imported Funnel', 'pn-customers-manager');
    // translators: %s is the original funnel title
    $title = sprintf(__('%s (Import)', 'pn-customers-manager'), $title);

    $funnel_id = wp_insert_post([
      'post_type'   => 'pn_cm_funnel',
      'post_title'  => $title,
      'post_status' => 'publish',
    ]);

    if (is_wp_error($funnel_id)) {
      echo wp_json_encode([
        'error_key'     => 'creation_failed',
        'error_content' => esc_html__('Failed to create funnel.', 'pn-customers-manager'),
      ]);
      exit;
    }

    if (!empty($data['canvas_data'])) {
      $canvas_json = wp_json_encode($data['canvas_data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

      global $wpdb;
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
      $wpdb->insert(
        $wpdb->postmeta,
        [
          'post_id'    => $funnel_id,
          'meta_key'   => self::CANVAS_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
          'meta_value' => $canvas_json, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        ],
        ['%d', '%s', '%s']
      );
      wp_cache_delete($funnel_id, 'post_meta');
      if (class_exists('PN_CUSTOMERS_MANAGER_Chatbot')) {
        PN_CUSTOMERS_MANAGER_Chatbot::sync_funnel_chatbot_products($funnel_id, $data['canvas_data']);
      }
    }

    echo wp_json_encode([
      'error_key'  => '',
      'success'    => true,
      'funnel_id'  => $funnel_id,
      'funnel_url' => admin_url('admin.php?page=pn_customers_manager_funnel_builder&funnel_id=' . $funnel_id),
    ]);
    exit;
  }

  /**
   * Get the settings field definitions for a given node subtype.
   *
   * @param string $subtype
   * @return array
   */
  public static function get_node_settings_fields($subtype) {
    $fields = [];

    // Common fields for all subtypes
    $fields[] = [
      'id'          => 'notes',
      'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input'       => 'textarea',
      'label'       => __('Notes', 'pn-customers-manager'),
    ];

    // Page URL field for landing page and checkout subtypes
    $page_subtypes = ['opt_in', 'webinar', 'sales_page', 'squeeze', 'order_form', 'upsell', 'downsell', 'thank_you'];
    if (in_array($subtype, $page_subtypes, true)) {
      $fields[] = [
        'id'          => 'page_url',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'url',
        'label'       => __('Page URL', 'pn-customers-manager'),
        'placeholder' => 'https://',
      ];
    }

    // Button specific fields
    if ($subtype === 'button') {
      $fields[] = [
        'id'           => 'btn_heading_settings',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Button settings', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'btn_text',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'text',
        'label'       => __('Button text', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'btn_url',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'url',
        'label'       => __('Destination URL', 'pn-customers-manager'),
        'placeholder' => 'https://',
      ];
      $fields[] = [
        'id'     => 'btn_target_blank',
        'class'  => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'  => 'input',
        'type'   => 'checkbox',
        'label'  => __('Open in new tab', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'     => 'btn_nofollow',
        'class'  => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'  => 'input',
        'type'   => 'checkbox',
        'label'  => __('Add rel=nofollow', 'pn-customers-manager'),
      ];

      // Appearance
      $fields[] = [
        'id'           => 'btn_heading_appearance',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Appearance', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'      => 'btn_style',
        'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'   => 'select',
        'type'    => 'select',
        'label'   => __('Style', 'pn-customers-manager'),
        'options' => [
          'solid'       => __('Solid', 'pn-customers-manager'),
          'outline'     => __('Outline', 'pn-customers-manager'),
          'transparent' => __('Transparent', 'pn-customers-manager'),
        ],
      ];
      $fields[] = [
        'id'    => 'btn_color',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type'  => 'color',
        'label' => __('Background color', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'    => 'btn_text_color',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type'  => 'color',
        'label' => __('Text color', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'      => 'btn_size',
        'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'   => 'select',
        'type'    => 'select',
        'label'   => __('Size', 'pn-customers-manager'),
        'options' => [
          'small'  => __('Small', 'pn-customers-manager'),
          'medium' => __('Medium', 'pn-customers-manager'),
          'large'  => __('Large', 'pn-customers-manager'),
        ],
      ];
      $fields[] = [
        'id'      => 'btn_align',
        'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'   => 'select',
        'type'    => 'select',
        'label'   => __('Alignment', 'pn-customers-manager'),
        'options' => [
          'left'   => __('Left', 'pn-customers-manager'),
          'center' => __('Center', 'pn-customers-manager'),
          'right'  => __('Right', 'pn-customers-manager'),
        ],
      ];

      // Icon
      $fields[] = [
        'id'           => 'btn_heading_icon',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Icon', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'btn_icon',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'text',
        'label'       => __('Material Icon name', 'pn-customers-manager'),
        'description' => __('e.g. shopping_cart, arrow_forward. See fonts.google.com/icons', 'pn-customers-manager'),
        'parent'      => 'this',
      ];
      $fields[] = [
        'id'            => 'btn_icon_position',
        'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'         => 'select',
        'type'          => 'select',
        'label'         => __('Icon position', 'pn-customers-manager'),
        'options'       => [
          'left'  => __('Left', 'pn-customers-manager'),
          'right' => __('Right', 'pn-customers-manager'),
        ],
        'parent'        => 'btn_icon',
        'parent_option' => 'dependent',
      ];

      // Image
      $fields[] = [
        'id'           => 'btn_heading_image',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Image', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'     => 'btn_use_image',
        'class'  => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'  => 'input',
        'type'   => 'checkbox',
        'label'  => __('Use image instead of text', 'pn-customers-manager'),
        'parent' => 'this',
      ];
      $fields[] = [
        'id'            => 'btn_image',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'image',
        'label'         => __('Button image', 'pn-customers-manager'),
        'parent'        => 'btn_use_image',
        'parent_option' => 'on',
      ];


      $fields[] = ['id'=>'btn_track_clicks','class'=>'pn-customers-manager-input pn-customers-manager-width-100-percent','input'=>'input','type'=>'checkbox','label'=>__('Track clicks in the CRM funnel', 'pn-customers-manager'),'description'=>__('Records funnel, node, source, referrer and UTM parameters before redirecting.', 'pn-customers-manager')];
      $fields[] = ['id'=>'btn_source','class'=>'pn-customers-manager-input pn-customers-manager-width-100-percent','input'=>'input','type'=>'text','label'=>__('Click source label', 'pn-customers-manager'),'placeholder'=>'landing'];

      // Shortcode preview
      $fields[] = [
        'id'           => 'btn_shortcode_preview',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Shortcode', 'pn-customers-manager') . '</h4>'
          . '<div class="pn-cm-flex-center-gap-8">'
          . '<input aria-label="funnel Btn Shortcode" type="text" id="pn-cm-fb-btn-shortcode" class="pn-customers-manager-input pn-customers-manager-width-80-percent" readonly style="margin-bottom:0;font-size:12px;font-family:monospace" value="" />'
          . '<button type="button" id="pn-cm-fb-btn-shortcode-copy" class="pn-customers-manager-btn pn-customers-manager-btn-copy" data-pn-customers-manager-copy-text="" style="white-space:nowrap;padding:10px 16px;font-size:13px" title="' . esc_attr__('Copy', 'pn-customers-manager') . '"><i class="material-icons-outlined pn-cm-icon-18">content_copy</i></button>'
          . '</div>',
      ];
    }

    // Form specific fields
    if ($subtype === 'form') {
      $fields[] = [
        'id'           => 'form_heading_settings',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Form settings', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'form_title',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'text',
        'label'       => __('Form title', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'form_description',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Form description', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'form_submit_text',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'text',
        'label'       => __('Submit button text', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Submit', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'form_success_message',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'text',
        'label'       => __('Success message', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'form_recipient_email',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'email',
        'label'       => __('Recipient email', 'pn-customers-manager'),
        'placeholder' => 'admin@example.com',
      ];
      $fields[] = [
        'id'          => 'form_redirect_url',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'url',
        'label'       => __('Redirect URL', 'pn-customers-manager'),
        'placeholder' => 'https://',
        'description' => __('Page shown after a successful submission. Leave empty to use the connected Thank you node page, or show the success message when there is none.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'form_ac_tag',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'text',
        'label'       => __('ActiveCampaign tag', 'pn-customers-manager'),
        'description' => __('Optional. Tag applied to the contact in ActiveCampaign after the submission, when the official ActiveCampaign plugin is connected.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'     => 'form_honeypot',
        'class'  => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'  => 'input',
        'type'   => 'checkbox',
        'label'  => __('Enable honeypot anti-spam', 'pn-customers-manager'),
      ];

      $fields[] = [
        'id'           => 'form_display_heading',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Display mode', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'      => 'form_display_mode',
        'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'   => 'select',
        'type'    => 'select',
        'label'   => __('Form style', 'pn-customers-manager'),
        'options' => [
          'basic'      => __('Basic', 'pn-customers-manager'),
          'sequential' => __('Sequential', 'pn-customers-manager'),
          'fullscreen' => __('Full screen (Typeform)', 'pn-customers-manager'),
        ],
      ];
      $fields[] = [
        'id'          => 'form_fullscreen_bg',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'color',
        'label'       => __('Background color', 'pn-customers-manager'),
      ];

      // Form fields editor container
      $fields[] = [
        'id'           => 'form_fields_editor',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Form fields', 'pn-customers-manager') . '</h4>'
          . '<div id="pn-cm-fb-form-fields-editor">'
          . '<div class="pn-cm-fb-form-fields-list"></div>'
          . '<button type="button" class="pn-cm-fb-form-add-field-btn pn-cm-fb-btn pn-cm-fb-btn-transparent"> ' . esc_html__('Add field', 'pn-customers-manager') . '</button>'
          . '</div>',
      ];

      // Shortcode preview
      $fields[] = [
        'id'           => 'form_shortcode_preview',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Shortcode', 'pn-customers-manager') . '</h4>'
          . '<div class="pn-cm-flex-center-gap-8">'
          . '<input aria-label="funnel Form Shortcode" type="text" id="pn-cm-fb-form-shortcode" class="pn-customers-manager-input pn-customers-manager-width-80-percent" readonly style="margin-bottom:0;font-size:12px;font-family:monospace" value="" />'
          . '<button type="button" id="pn-cm-fb-form-shortcode-copy" class="pn-customers-manager-btn pn-customers-manager-btn-copy" data-pn-customers-manager-copy-text="" style="white-space:nowrap;padding:10px 16px;font-size:13px" title="' . esc_attr__('Copy', 'pn-customers-manager') . '"><i class="material-icons-outlined pn-cm-icon-18">content_copy</i></button>'
          . '</div>',
      ];
    }

    // GHL New Contact specific fields
    if ($subtype === 'ghl_new_contact') {
      $fields[] = [
        'id'           => 'ghl_heading_settings',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('GHL New Contact', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'           => 'ghl_webhook_url_display',
        'input'        => 'html',
        'html_content' => '<div style="margin-bottom:12px"><label class="pn-customers-manager-label">' . esc_html__('Webhook URL', 'pn-customers-manager') . '</label>'
          . '<div class="pn-cm-flex-center-gap-8">'
          . '<input aria-label="Webhook URL" type="text" class="pn-customers-manager-input pn-customers-manager-width-80-percent" readonly style="margin-bottom:0;font-size:12px;font-family:monospace" value="' . esc_attr(class_exists('PN_CUSTOMERS_MANAGER_GHL') ? PN_CUSTOMERS_MANAGER_GHL::get_webhook_url() : '') . '" />'
          . '<button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-copy" data-pn-customers-manager-copy-text="' . esc_attr(class_exists('PN_CUSTOMERS_MANAGER_GHL') ? PN_CUSTOMERS_MANAGER_GHL::get_webhook_url() : '') . '" style="white-space:nowrap;padding:10px 16px;font-size:13px" title="' . esc_attr__('Copy', 'pn-customers-manager') . '"><i class="material-icons-outlined pn-cm-icon-18">content_copy</i></button>'
          . '</div>'
          . '<p class="description pn-cm-description-mt-4">' . esc_html__('Configure this URL as a webhook in your GHL account to receive new contacts.', 'pn-customers-manager') . '</p>'
          . '</div>',
      ];
      $fields[] = [
        'id'     => 'ghl_save_to_wp',
        'class'  => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'  => 'input',
        'type'   => 'checkbox',
        'label'  => __('Save contact to WordPress', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'     => 'ghl_send_email',
        'class'  => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'  => 'input',
        'type'   => 'checkbox',
        'label'  => __('Send notification email', 'pn-customers-manager'),
        'parent' => 'this',
      ];
      $fields[] = [
        'id'              => 'ghl_notify_email',
        'class'           => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'           => 'input',
        'type'            => 'email',
        'label'           => __('Notification email', 'pn-customers-manager'),
        'placeholder'     => 'admin@example.com',
        'parent'          => 'ghl_send_email',
        'parent_option'   => 'on',
      ];
      $fields[] = [
        'id'              => 'ghl_notify_subject',
        'class'           => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'           => 'input',
        'type'            => 'text',
        'label'           => __('Email subject', 'pn-customers-manager'),
        'placeholder'     => __('New GHL Contact: {name}', 'pn-customers-manager'),
        'description'     => __('Use {name} as a placeholder for the contact name.', 'pn-customers-manager'),
        'parent'          => 'ghl_send_email',
        'parent_option'   => 'on',
      ];
    }

    // Zoho New Contact specific fields
    if ($subtype === 'zoho_new_contact') {
      $fields[] = [
        'id'           => 'zoho_heading_settings',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Zoho New Contact', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'           => 'zoho_webhook_url_display',
        'input'        => 'html',
        'html_content' => '<div style="margin-bottom:12px"><label class="pn-customers-manager-label">' . esc_html__('Webhook URL', 'pn-customers-manager') . '</label>'
          . '<div class="pn-cm-flex-center-gap-8">'
          . '<input aria-label="Webhook URL" type="text" class="pn-customers-manager-input pn-customers-manager-width-80-percent" readonly style="margin-bottom:0;font-size:12px;font-family:monospace" value="' . esc_attr(class_exists('PN_CUSTOMERS_MANAGER_Zoho') ? PN_CUSTOMERS_MANAGER_Zoho::get_webhook_url() : '') . '" />'
          . '<button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-copy" data-pn-customers-manager-copy-text="' . esc_attr(class_exists('PN_CUSTOMERS_MANAGER_Zoho') ? PN_CUSTOMERS_MANAGER_Zoho::get_webhook_url() : '') . '" style="white-space:nowrap;padding:10px 16px;font-size:13px" title="' . esc_attr__('Copy', 'pn-customers-manager') . '"><i class="material-icons-outlined pn-cm-icon-18">content_copy</i></button>'
          . '</div>'
          . '<p class="description pn-cm-description-mt-4">' . esc_html__('Configure this URL as a webhook in your Zoho CRM account to receive new contacts.', 'pn-customers-manager') . '</p>'
          . '</div>',
      ];
      $fields[] = [
        'id'     => 'zoho_save_to_wp',
        'class'  => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'  => 'input',
        'type'   => 'checkbox',
        'label'  => __('Save contact to WordPress', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'     => 'zoho_send_email',
        'class'  => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'  => 'input',
        'type'   => 'checkbox',
        'label'  => __('Send notification email', 'pn-customers-manager'),
        'parent' => 'this',
      ];
      $fields[] = [
        'id'              => 'zoho_notify_email',
        'class'           => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'           => 'input',
        'type'            => 'email',
        'label'           => __('Notification email', 'pn-customers-manager'),
        'placeholder'     => 'admin@example.com',
        'parent'          => 'zoho_send_email',
        'parent_option'   => 'on',
      ];
      $fields[] = [
        'id'              => 'zoho_notify_subject',
        'class'           => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'           => 'input',
        'type'            => 'text',
        'label'           => __('Email subject', 'pn-customers-manager'),
        'placeholder'     => __('New Zoho Contact: {name}', 'pn-customers-manager'),
        'description'     => __('Use {name} as a placeholder for the contact name.', 'pn-customers-manager'),
        'parent'          => 'zoho_send_email',
        'parent_option'   => 'on',
      ];
    }


    // WhatsApp button node (click-to-chat with funnel click tracking)
    if ($subtype === 'whatsapp') {
      $fields[] = ['id'=>'wa_button_heading','input'=>'html','html_content'=>'<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">'.esc_html__('WhatsApp button', 'pn-customers-manager').'</h4>'];
      $fields[] = ['id'=>'wa_button_phone','class'=>'pn-customers-manager-input pn-customers-manager-width-100-percent','input'=>'input','type'=>'tel','label'=>__('WhatsApp number (international)', 'pn-customers-manager'),'placeholder'=>'34613066854','description'=>__('Digits only, with country code. The button opens wa.me for this number.', 'pn-customers-manager')];
      $fields[] = ['id'=>'wa_button_message','class'=>'pn-customers-manager-input pn-customers-manager-width-100-percent','input'=>'textarea','label'=>__('Prefilled message', 'pn-customers-manager')];
      $fields[] = ['id'=>'wa_style','class'=>'pn-customers-manager-select pn-customers-manager-width-100-percent','input'=>'select','type'=>'select','label'=>__('Button style', 'pn-customers-manager'),'options'=>['minimal'=>__('Minimal (icon only)', 'pn-customers-manager'),'text'=>__('Icon and text', 'pn-customers-manager')]];
      $fields[] = ['id'=>'wa_tooltip','class'=>'pn-customers-manager-input pn-customers-manager-width-100-percent','input'=>'input','type'=>'text','label'=>__('Tooltip', 'pn-customers-manager'),'placeholder'=>__('Send a WhatsApp message', 'pn-customers-manager'),'description'=>__('Shown with the plugin tooltip on hover and focus.', 'pn-customers-manager')];
      $fields[] = ['id'=>'wa_button_text','class'=>'pn-customers-manager-input pn-customers-manager-width-100-percent','input'=>'input','type'=>'text','label'=>__('Button text', 'pn-customers-manager'),'placeholder'=>'WhatsApp'];
      $fields[] = ['id'=>'wa_display','class'=>'pn-customers-manager-select pn-customers-manager-width-100-percent','input'=>'select','type'=>'select','label'=>__('Display', 'pn-customers-manager'),'options'=>['inline'=>__('Inline', 'pn-customers-manager'),'floating'=>__('Floating', 'pn-customers-manager')]];
      $fields[] = ['id'=>'wa_position','class'=>'pn-customers-manager-select pn-customers-manager-width-100-percent','input'=>'select','type'=>'select','label'=>__('Floating position', 'pn-customers-manager'),'options'=>['right'=>__('Bottom right', 'pn-customers-manager'),'left'=>__('Bottom left', 'pn-customers-manager')]];
      $fields[] = ['id'=>'wa_bg_color','class'=>'pn-customers-manager-input pn-customers-manager-width-100-percent','input'=>'input','type'=>'color','label'=>__('Background color', 'pn-customers-manager')];
      $fields[] = ['id'=>'wa_text_color','class'=>'pn-customers-manager-input pn-customers-manager-width-100-percent','input'=>'input','type'=>'color','label'=>__('Text color', 'pn-customers-manager')];
      $fields[] = ['id'=>'wa_source','class'=>'pn-customers-manager-input pn-customers-manager-width-100-percent','input'=>'input','type'=>'text','label'=>__('Click source label', 'pn-customers-manager'),'placeholder'=>'landing','description'=>__('Stored with every click, e.g. landing, pause, instagram.', 'pn-customers-manager')];
      $fields[] = ['id'=>'wa_track_clicks','class'=>'pn-customers-manager-input pn-customers-manager-width-100-percent','input'=>'input','type'=>'checkbox','label'=>__('Track clicks in the CRM funnel', 'pn-customers-manager'),'description'=>__('Records funnel, node, source, referrer and UTM parameters before redirecting to WhatsApp. IP is stored hashed.', 'pn-customers-manager')];
      $fields[] = ['id'=>'wa_shortcode_preview','input'=>'html','html_content'=>'<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">'.esc_html__('Shortcode', 'pn-customers-manager').'</h4><p class="description">'.esc_html__('Copy the shortcode from the node properties panel and paste it on any page.', 'pn-customers-manager').'</p>'];
    }

    // WhatsApp AI specific fields
    if ($subtype === 'whatsapp_ai') {
      $fields[] = [
        'id'           => 'wa_heading_ai',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('WhatsApp AI', 'pn-customers-manager') . '</h4>',
      ];

      $fields[] = [
        'id'          => 'wa_welcome_message',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Welcome message', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Message sent when starting the conversation...', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'wa_error_fallback_message',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Error fallback message', 'pn-customers-manager'),
        'description' => __('Message sent to the customer when the AI model cannot respond (API error, timeout, invalid key, etc.). Leave empty to use the default message.', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Sorry, I cannot respond right now. Please try again later.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'wa_system_prompt',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('System prompt', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Override the global prompt for this node...', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'wa_assistant_personality',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Assistant personality', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Override the global personality for this node...', 'pn-customers-manager'),
        'description' => __('Tone, emotional style, language register, and personality traits.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'           => 'wa_heading_template',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Meta message templates', 'pn-customers-manager') . '</h4><p class="pn-cm-fb-settings-section-desc">' . sprintf(
          /* translators: %s: URL to Meta Business Suite template manager */
          __('Send pre-approved WhatsApp template messages with configurable triggers. Manage your templates in <a href="%s" target="_blank">Meta Business Suite</a>.', 'pn-customers-manager'),
          'https://business.facebook.com/latest/whatsapp_manager/message_templates'
        ) . '</p>',
      ];
      $fields[] = [
        'id'          => 'wa_meta_templates_enabled',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Enable Meta message templates', 'pn-customers-manager'),
        'description' => __('Configure one or more pre-approved templates with different trigger conditions.', 'pn-customers-manager'),
        'parent'      => 'this',
      ];
      $fields[] = [
        'id'                => 'wa_meta_templates',
        'class'             => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'             => 'html_multi',
        'label'             => __('Templates', 'pn-customers-manager'),
        'description'       => __('Each row is a pre-approved template. Set the trigger to control when it is sent automatically.', 'pn-customers-manager'),
        'parent'            => 'wa_meta_templates_enabled',
        'parent_option'     => 'on',
        'html_multi_fields' => [
          [
            'id'          => 'wa_meta_template_name',
            'class'       => 'pn-customers-manager-input',
            'input'       => 'input',
            'type'        => 'text',
            'label'       => __('Template name', 'pn-customers-manager'),
            'placeholder' => 'true_atalaya_wa_welcome',
          ],
          [
            'id'          => 'wa_meta_template_language',
            'class'       => 'pn-customers-manager-input',
            'input'       => 'input',
            'type'        => 'text',
            'label'       => __('Language code', 'pn-customers-manager'),
            'placeholder' => 'es',
          ],
          [
            'id'          => 'wa_meta_template_description',
            'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
            'input'       => 'textarea',
            'label'       => __('Description / preview', 'pn-customers-manager'),
            'placeholder' => __('What this template says (for your reference)', 'pn-customers-manager'),
          ],
          [
            'id'    => 'wa_meta_template_use_vars',
            'class' => 'pn-customers-manager-checkbox',
            'input' => 'input',
            'type'  => 'checkbox',
            'label' => __('Use dynamic variables', 'pn-customers-manager'),
          ],
          [
            'id'      => 'wa_meta_template_vars_mode',
            'class'   => 'pn-customers-manager-select',
            'input'   => 'select',
            'label'   => __('Variables mode', 'pn-customers-manager'),
            'parent'        => 'wa_meta_template_use_vars',
            'parent_option' => 'on',
            'options' => [
              'numbers' => __('By numbers ({{1}}, {{2}}, {{3}}...)', 'pn-customers-manager'),
              'names'   => __('By names ({{display_name}}, {{email}}...)', 'pn-customers-manager'),
            ],
          ],
          [
            'id'          => 'wa_meta_template_vars_config',
            'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
            'input'       => 'template_vars_builder',
            'label'       => __('Variables configuration', 'pn-customers-manager'),
            'description' => __('Configure the variables for this template. The order matters: variables will be sent to Meta in the order shown below.', 'pn-customers-manager'),
            'parent'        => 'wa_meta_template_use_vars',
            'parent_option' => 'on',
          ],
          [
            'id'      => 'wa_meta_template_trigger',
            'class'   => 'pn-customers-manager-select',
            'input'   => 'select',
            'type'    => 'select',
            'label'   => __('Trigger', 'pn-customers-manager'),
            'options' => [
              'on_registration' => __('Immediately on registration', 'pn-customers-manager'),
              'after_delay'     => __('After a delay from registration', 'pn-customers-manager'),
              'on_inactivity'   => __('On client inactivity', 'pn-customers-manager'),
              'manual'          => __('Manual only', 'pn-customers-manager'),
            ],
          ],
          [
            'id'          => 'wa_meta_template_delay',
            'class'       => 'pn-customers-manager-input pn-cm-template-delay-field',
            'input'       => 'input',
            'type'        => 'number',
            'label'       => __('Delay amount', 'pn-customers-manager'),
            'placeholder' => '30',
            'min'         => 1,
          ],
          [
            'id'      => 'wa_meta_template_delay_unit',
            'class'   => 'pn-customers-manager-select pn-cm-template-delay-field',
            'input'   => 'select',
            'type'    => 'select',
            'label'   => __('Delay unit', 'pn-customers-manager'),
            'options' => [
              'minutes' => __('Minutes', 'pn-customers-manager'),
              'hours'   => __('Hours', 'pn-customers-manager'),
              'days'    => __('Days', 'pn-customers-manager'),
            ],
          ],
        ],
      ];

      $fields[] = [
        'id'          => 'wa_audio_transcription_enabled',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Enable audio transcription', 'pn-customers-manager'),
        'description' => __('Automatically transcribe voice notes and process them as text messages.', 'pn-customers-manager'),
        'parent'      => 'this',
      ];

      $transcription_providers = PN_CUSTOMERS_MANAGER_WhatsApp_AI::get_transcription_providers();
      $provider_options = [];
      foreach ($transcription_providers as $key => $p) {
        $provider_options[$key] = $p['label'];
      }
      $fields[] = [
        'id'            => 'wa_transcription_provider',
        'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'         => 'select',
        'type'          => 'select',
        'label'         => __('Transcription provider', 'pn-customers-manager'),
        'options'       => $provider_options,
        'parent'        => 'wa_audio_transcription_enabled',
        'parent_option' => 'on',
      ];
      // Per-provider API key warnings (only rendered when the key is missing)
      $settings_url = add_query_arg([
        'page'    => 'pn_customers_manager_options',
        'section' => 'pn_customers_manager_api_parent_section_start.pn_customers_manager_openai_section_start',
      ], admin_url('admin.php'));
      $wa_key_warning = '<div style="display:flex;align-items:center;gap:6px;padding:8px 12px;border-radius:6px;background:#fef3c7;color:#92400e;font-size:13px">'
        . '<span class="material-icons-outlined pn-customers-manager-font-size-16">warning</span>'
        . '%s - '
        . '<a href="' . esc_url($settings_url) . '" target="_blank" style="color:#92400e;font-weight:500">'
        . esc_html__('Configure in Settings', 'pn-customers-manager') . '</a></div>';

      foreach ($transcription_providers as $pkey => $prov) {
        $key_value = get_option($prov['key_option'], '');
        if (empty($key_value)) {
          $fields[] = [
            'id'            => 'wa_transcription_warn_' . $pkey,
            'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
            'input'         => 'html',
            'html_content'  => sprintf($wa_key_warning, sprintf(
              /* translators: %s: provider name */
              esc_html__('%s API key not configured', 'pn-customers-manager'),
              esc_html($prov['label'])
            )),
            'parent'        => 'wa_transcription_provider',
            'parent_option' => $pkey,
          ];
        }
      }

      $fields[] = [
        'id'            => 'wa_transcription_language',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'input',
        'type'          => 'text',
        'label'         => __('Transcription language', 'pn-customers-manager'),
        'placeholder'   => 'es',
        'description'   => __('ISO 639-1 code (e.g. <code>es</code>, <code>en</code>). Optional - improves accuracy.', 'pn-customers-manager'),
        'parent'        => 'wa_audio_transcription_enabled',
        'parent_option' => 'on',
      ];
      $fields[] = [
        'id'            => 'wa_transcription_settings_link',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'html',
        'html_content'  => '<a href="' . esc_url($settings_url) . '" target="_blank" style="display:inline-flex;align-items:center;gap:4px;font-size:13px;color:var(--pn-customers-manager-color-main,#4f46e5)">'
          . ''
          . esc_html__('Configure API keys in Settings', 'pn-customers-manager')
          . '</a>',
        'parent'        => 'wa_audio_transcription_enabled',
        'parent_option' => 'on',
      ];

      // ── Context ──
      $fields[] = [
        'id'           => 'wa_heading_context',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Context', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'    => 'wa_company_info',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'editor',
        'label' => __('Company information', 'pn-customers-manager'),
        'description' => __('Name, description, address, contact details, etc.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'wa_knowledge_base',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'editor',
        'label'       => __('Knowledge base', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Content the AI will use to respond: business info, hours, policies, prices, etc.', 'pn-customers-manager'),
        'description' => __('Additional information the AI will use as reference to respond.', 'pn-customers-manager'),
      ];

      // ── Follow-up tracking ──
      $fields[] = [
        'id'           => 'wa_heading_followup',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Follow-up tracking', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'wa_enable_followup_tracking',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Enable follow-up tracking', 'pn-customers-manager'),
        'description' => __('The AI will autonomously detect customer commitments and pending actions in the conversation and create follow-up reminder tasks in the CRM. No manual configuration needed - the AI decides what to track and when.', 'pn-customers-manager'),
        'parent'      => 'this',
      ];

      // ── Bot schedule ──
      $fields[] = [
        'id'           => 'wa_heading_schedule',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Bot schedule', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'wa_schedule_enabled',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Enable message scheduling', 'pn-customers-manager'),
        'description' => __('When enabled, bot messages will only be sent during the configured time windows. Messages outside these windows are queued and delivered at the next allowed slot.', 'pn-customers-manager'),
        'parent'      => 'this',
      ];
      $fields[] = [
        'id'           => 'wa_schedule_days',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => self::render_schedule_days_html(),
        'parent'        => 'wa_schedule_enabled',
        'parent_option' => 'on',
      ];
      $fields[] = [
        'id'          => 'wa_schedule_offhours_message_enabled',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Send custom message outside scheduled hours', 'pn-customers-manager'),
        'description' => __('When enabled, the bot will send a custom message to clients who initiate a conversation outside the scheduled hours, instead of staying silent.', 'pn-customers-manager'),
        'parent'        => 'wa_schedule_enabled',
        'parent_option' => 'on',
      ];
      $fields[] = [
        'id'          => 'wa_schedule_offhours_message',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Off-hours message', 'pn-customers-manager'),
        'placeholder' => __('e.g. Thanks for reaching out! We are currently outside our business hours. We will get back to you as soon as possible.', 'pn-customers-manager'),
        'parent'        => 'wa_schedule_offhours_message_enabled',
        'parent_option' => 'on',
      ];
      $fields[] = [
        'id'          => 'wa_schedule_allow_client_initiated',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Allow bot to respond when client initiates', 'pn-customers-manager'),
        'description' => __('When enabled, the bot responds normally outside scheduled hours if it is the client who initiates the conversation. Mutually exclusive with the custom off-hours message option.', 'pn-customers-manager'),
        'parent'        => 'wa_schedule_enabled',
        'parent_option' => 'on',
      ];

      // ── CRM sync ──
      $fields[] = [
        'id'           => 'wa_heading_crm_sync',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('CRM sync', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'wa_sync_ghl',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Sync with GoHighLevel', 'pn-customers-manager'),
        'description' => __('Save conversation interactions, extracted tasks, and follow-up reminders to GoHighLevel via the API. Requires a valid GHL API key in the Integration settings.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'wa_sync_zoho',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Sync with Zoho CRM', 'pn-customers-manager'),
        'description' => __('Save conversation interactions, extracted tasks, and follow-up reminders to Zoho CRM via the API. Requires a valid Zoho connection in the Integration settings.', 'pn-customers-manager'),
      ];

      // ── Include automatic content ──
      $fields[] = [
        'id'           => 'wa_heading_auto',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Include automatic content', 'pn-customers-manager') . '</h4>',
      ];

      $fields[] = [
        'id'          => 'wa_include_posts',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Blog posts', 'pn-customers-manager'),
        'description' => __('Includes titles and excerpts of published posts.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'wa_include_pages',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Website pages', 'pn-customers-manager'),
        'description' => __('Includes titles and excerpts of published pages.', 'pn-customers-manager'),
      ];

      if (class_exists('WooCommerce')) {
        $fields[] = [
          'id'          => 'wa_include_woo',
          'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'       => 'input',
          'type'        => 'checkbox',
          'label'       => __('WooCommerce products', 'pn-customers-manager'),
          'description' => __('Includes product name, price and purchase link.', 'pn-customers-manager'),
          'parent'      => 'this',
        ];
        $fields[] = [
          'id'            => 'wa_include_woo_variations',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Include product variations', 'pn-customers-manager'),
          'description'   => __('Adds all variations with their attributes, prices and direct purchase links. Warning: this can significantly increase AI API call costs.', 'pn-customers-manager'),
          'parent'        => 'wa_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'wa_include_woo_add_to_cart',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Direct add to cart links', 'pn-customers-manager'),
          'description'   => __('Product links will add the product to the cart directly. If disabled, links will point to the product page.', 'pn-customers-manager'),
          'parent'        => 'wa_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'wa_include_woo_images',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Send product images', 'pn-customers-manager'),
          'description'   => __('When a customer asks about a product, send its photos via WhatsApp.', 'pn-customers-manager'),
          'parent'        => 'wa_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'wa_include_woo_categories',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Include product categories', 'pn-customers-manager'),
          'description'   => __('Adds product categories so the AI can classify and reason about product types.', 'pn-customers-manager'),
          'parent'        => 'wa_include_woo',
          'parent_option' => 'on',
        ];
        // Build WooCommerce category options for the multi-select filter
        $wa_woo_cat_options = [];
        $wa_woo_cats = get_terms([
          'taxonomy'   => 'product_cat',
          'hide_empty' => true,
          'orderby'    => 'name',
          'order'      => 'ASC',
        ]);
        if (!is_wp_error($wa_woo_cats)) {
          foreach ($wa_woo_cats as $wa_woo_cat) {
            $wa_woo_cat_options[$wa_woo_cat->term_id] = $wa_woo_cat->name . ' (' . $wa_woo_cat->count . ')';
          }
        }
        $fields[] = [
          'id'            => 'wa_woo_categories_filter',
          'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
          'input'         => 'select',
          'multiple'      => true,
          'label'         => __('Filter by categories', 'pn-customers-manager'),
          'description'   => __('Select which product categories to include. Leave empty to include all categories.', 'pn-customers-manager'),
          'options'       => $wa_woo_cat_options,
          'parent'        => 'wa_include_woo_categories',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'wa_include_woo_tags',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Include product tags', 'pn-customers-manager'),
          'description'   => __('Adds product tags so the AI can identify product features and characteristics.', 'pn-customers-manager'),
          'parent'        => 'wa_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'wa_disable_recommendations',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Disable guided recommendations', 'pn-customers-manager'),
          'description'   => __('By default, the AI asks qualifying questions (budget, preferences) before recommending products. Check this to skip the guided flow and show products immediately.', 'pn-customers-manager'),
          'parent'        => 'wa_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'wa_enable_chat_orders',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Accept orders via chat', 'pn-customers-manager'),
          'description'   => __('Allow the AI to confirm orders during WhatsApp conversations and send an email notification.', 'pn-customers-manager'),
          'parent'        => 'wa_include_woo',
          'parent_option' => 'on',
        ];
        // Build user options for the multi-select (platform users who will receive order notifications)
        $wa_chat_orders_user_options = [];
        $wa_chat_orders_all_users    = get_users([
          'fields'  => ['ID', 'display_name', 'user_email'],
          'orderby' => 'display_name',
          'order'   => 'ASC',
        ]);
        foreach ($wa_chat_orders_all_users as $wa_chat_orders_user) {
          if (empty($wa_chat_orders_user->user_email)) {
            continue;
          }
          $wa_chat_orders_user_options[$wa_chat_orders_user->ID] = $wa_chat_orders_user->display_name . ' (' . $wa_chat_orders_user->user_email . ')';
        }

        $fields[] = [
          'id'            => 'wa_chat_orders_users',
          'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
          'input'         => 'select',
          'multiple'      => true,
          'label'         => __('Order notification recipients (platform users)', 'pn-customers-manager'),
          'description'   => __('Select platform users who will receive order notifications by email. Leave empty to use only external emails or the site admin email.', 'pn-customers-manager'),
          'options'       => $wa_chat_orders_user_options,
          'parent'        => 'wa_enable_chat_orders',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'                => 'wa_chat_orders_external_emails_wrapper',
          'class'             => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'             => 'html_multi',
          'label'             => __('Order notification recipients (external emails)', 'pn-customers-manager'),
          'description'       => __('Add email addresses for people who are not registered users on this site.', 'pn-customers-manager'),
          'html_multi_fields' => [
            [
              'id'          => 'wa_chat_orders_external_emails',
              'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
              'input'       => 'input',
              'type'        => 'email',
              'placeholder' => 'email@example.com',
            ],
          ],
          'parent'        => 'wa_enable_chat_orders',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'wa_chat_orders_payment_link',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Send payment link on order confirmation', 'pn-customers-manager'),
          'description'   => __('When an order is confirmed via chat, append a WooCommerce cart link that automatically adds the chosen products so the customer can pay. Requires WooCommerce.', 'pn-customers-manager'),
          'parent'        => 'wa_enable_chat_orders',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'wa_enable_special_orders',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Forward special orders by email', 'pn-customers-manager'),
          'description'   => __('When the AI detects a request that cannot be fulfilled with a simple purchase link (B2B, bulk, custom products, special shipping), it will collect the details and forward them by email to the selected recipients.', 'pn-customers-manager'),
          'parent'        => 'wa_include_woo',
          'parent_option' => 'on',
        ];
        $wa_special_orders_user_options = [];
        $wa_special_orders_all_users    = get_users([
          'fields'  => ['ID', 'display_name', 'user_email'],
          'orderby' => 'display_name',
          'order'   => 'ASC',
        ]);
        foreach ($wa_special_orders_all_users as $wa_special_orders_user) {
          if (empty($wa_special_orders_user->user_email)) {
            continue;
          }
          $wa_special_orders_user_options[$wa_special_orders_user->ID] = $wa_special_orders_user->display_name . ' (' . $wa_special_orders_user->user_email . ')';
        }
        $fields[] = [
          'id'            => 'wa_special_orders_users',
          'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
          'input'         => 'select',
          'multiple'      => true,
          'label'         => __('Special order recipients (platform users)', 'pn-customers-manager'),
          'description'   => __('Select platform users who will receive special order notifications by email. Leave empty to use only external emails or the site admin email.', 'pn-customers-manager'),
          'options'       => $wa_special_orders_user_options,
          'parent'        => 'wa_enable_special_orders',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'                => 'wa_special_orders_external_emails_wrapper',
          'class'             => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'             => 'html_multi',
          'label'             => __('Special order recipients (external emails)', 'pn-customers-manager'),
          'description'       => __('Add email addresses for people who are not registered users on this site.', 'pn-customers-manager'),
          'html_multi_fields' => [
            [
              'id'          => 'wa_special_orders_external_emails',
              'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
              'input'       => 'input',
              'type'        => 'email',
              'placeholder' => 'email@example.com',
            ],
          ],
          'parent'        => 'wa_enable_special_orders',
          'parent_option' => 'on',
        ];
        // Shipping fields (under WooCommerce products)
        $fields[] = [
          'id'          => 'wa_wc_shipping_zones',
          'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'       => 'input',
          'type'        => 'checkbox',
          'label'       => __('Use WooCommerce shipping zones', 'pn-customers-manager'),
          'description' => __('When a customer asks about shipping and provides a postal code, the plugin bypasses the AI model and uses WooCommerce\'s own shipping functions to match the correct zone and calculate the available methods and prices. The response is sent directly to the customer, ensuring accurate rates and preventing the model from picking the wrong zone or re-asking for the postal code. Configured shipping zones are also passed to the AI model as fallback context for any other shipping-related questions.', 'pn-customers-manager'),
          'parent'      => 'wa_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'          => 'wa_require_postal_code',
          'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'       => 'input',
          'type'        => 'checkbox',
          'label'       => __('Always request postal code', 'pn-customers-manager'),
          'description' => __('The AI will always ask for the postal code before quoting a shipping cost.', 'pn-customers-manager'),
          'parent'      => 'wa_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'    => 'wa_shipping_info',
          'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input' => 'editor',
          'label' => __('Additional shipping information', 'pn-customers-manager'),
          'description' => __('Extra shipping details: delivery times, special conditions, etc.', 'pn-customers-manager'),
          'parent'      => 'wa_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'          => 'wa_schedule_info',
          'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'       => 'editor',
          'label'       => __('Opening hours', 'pn-customers-manager'),
          'description' => __('Business hours, weekdays, weekends, holidays, etc.', 'pn-customers-manager'),
          'parent'      => 'wa_include_woo',
          'parent_option' => 'on',
        ];
      }

      // ── Model configuration ──
      $fields[] = [
        'id'           => 'wa_divider_model',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Model configuration', 'pn-customers-manager') . '</h4>',
      ];

      $fields[] = [
        'id'      => 'wa_ai_model',
        'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'   => 'select',
        'type'    => 'select',
        'label'   => __('AI Model', 'pn-customers-manager'),
        'options' => PN_CUSTOMERS_MANAGER_WhatsApp_AI::get_all_model_options(true),
      ];
      $fields[] = [
        'id'          => 'wa_temperature',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'number',
        'label'       => __('Temperature', 'pn-customers-manager'),
        'min'         => 0,
        'max'         => 2,
        'step'        => 0.1,
        'placeholder' => '0.7',
      ];
    }

    // Instagram AI specific fields
    if ($subtype === 'instagram_ai') {
      $fields[] = [
        'id'           => 'ig_heading_ai',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Instagram AI', 'pn-customers-manager') . '</h4>',
      ];

      $fields[] = [
        'id'          => 'ig_welcome_message',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Welcome message', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Message sent when starting the conversation...', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'ig_error_fallback_message',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Error fallback message', 'pn-customers-manager'),
        'description' => __('Message sent to the customer when the AI model cannot respond (API error, timeout, invalid key, etc.). Leave empty to use the default message.', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Sorry, I cannot respond right now. Please try again later.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'ig_system_prompt',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('System prompt', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Override the global prompt for this node...', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'ig_assistant_personality',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Assistant personality', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Override the global personality for this node...', 'pn-customers-manager'),
        'description' => __('Tone, emotional style, language register, and personality traits.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'ig_audio_transcription_enabled',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Enable audio transcription', 'pn-customers-manager'),
        'description' => __('Automatically transcribe voice notes and process them as text messages.', 'pn-customers-manager'),
        'parent'      => 'this',
      ];

      if (!isset($transcription_providers)) {
        $transcription_providers = PN_CUSTOMERS_MANAGER_WhatsApp_AI::get_transcription_providers();
        $provider_options = [];
        foreach ($transcription_providers as $key => $p) {
          $provider_options[$key] = $p['label'];
        }
      }
      $fields[] = [
        'id'            => 'ig_transcription_provider',
        'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'         => 'select',
        'type'          => 'select',
        'label'         => __('Transcription provider', 'pn-customers-manager'),
        'options'       => $provider_options,
        'parent'        => 'ig_audio_transcription_enabled',
        'parent_option' => 'on',
      ];

      $ig_key_warning = '<div style="display:flex;align-items:center;gap:6px;padding:8px 12px;border-radius:6px;background:#fef3c7;color:#92400e;font-size:13px">'
        . '<span class="material-icons-outlined pn-customers-manager-font-size-16">warning</span>'
        . '%s - '
        . '<a href="' . esc_url($settings_url) . '" target="_blank" style="color:#92400e;font-weight:500">'
        . esc_html__('Configure in Settings', 'pn-customers-manager') . '</a></div>';

      foreach ($transcription_providers as $pkey => $prov) {
        $key_value = get_option($prov['key_option'], '');
        if (empty($key_value)) {
          $fields[] = [
            'id'            => 'ig_transcription_warn_' . $pkey,
            'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
            'input'         => 'html',
            'html_content'  => sprintf($ig_key_warning, sprintf(
              /* translators: %s: provider name */
              esc_html__('%s API key not configured', 'pn-customers-manager'),
              esc_html($prov['label'])
            )),
            'parent'        => 'ig_transcription_provider',
            'parent_option' => $pkey,
          ];
        }
      }

      $fields[] = [
        'id'            => 'ig_transcription_language',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'input',
        'type'          => 'text',
        'label'         => __('Transcription language', 'pn-customers-manager'),
        'placeholder'   => 'es',
        'description'   => __('ISO 639-1 code (e.g. <code>es</code>, <code>en</code>). Optional - improves accuracy.', 'pn-customers-manager'),
        'parent'        => 'ig_audio_transcription_enabled',
        'parent_option' => 'on',
      ];
      if (!isset($settings_url)) {
        $settings_url = add_query_arg([
          'page'    => 'pn_customers_manager_options',
          'section' => 'pn_customers_manager_api_parent_section_start.pn_customers_manager_openai_section_start',
        ], admin_url('admin.php'));
      }
      $fields[] = [
        'id'            => 'ig_transcription_settings_link',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'html',
        'html_content'  => '<a href="' . esc_url($settings_url) . '" target="_blank" style="display:inline-flex;align-items:center;gap:4px;font-size:13px;color:var(--pn-customers-manager-color-main,#4f46e5)">'
          . ''
          . esc_html__('Configure API keys in Settings', 'pn-customers-manager')
          . '</a>',
        'parent'        => 'ig_audio_transcription_enabled',
        'parent_option' => 'on',
      ];

      // ── Context ──
      $fields[] = [
        'id'           => 'ig_heading_context',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Context', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'    => 'ig_company_info',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'editor',
        'label' => __('Company information', 'pn-customers-manager'),
        'description' => __('Name, description, address, contact details, etc.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'ig_knowledge_base',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'editor',
        'label'       => __('Knowledge base', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Content the AI will use to respond: business info, hours, policies, prices, etc.', 'pn-customers-manager'),
        'description' => __('Additional information the AI will use as reference to respond.', 'pn-customers-manager'),
      ];

      // ── Follow-up tracking ──
      $fields[] = [
        'id'           => 'ig_heading_followup',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Follow-up tracking', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'ig_enable_followup_tracking',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Enable follow-up tracking', 'pn-customers-manager'),
        'description' => __('The AI will autonomously detect customer commitments and pending actions in the conversation and create follow-up reminder tasks in the CRM. No manual configuration needed - the AI decides what to track and when.', 'pn-customers-manager'),
        'parent'      => 'this',
      ];

      // ── Bot schedule ──
      $fields[] = [
        'id'           => 'ig_heading_schedule',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Bot schedule', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'ig_schedule_enabled',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Enable message scheduling', 'pn-customers-manager'),
        'description' => __('When enabled, bot messages will only be sent during the configured time windows.', 'pn-customers-manager'),
        'parent'      => 'this',
      ];
      $fields[] = [
        'id'           => 'ig_schedule_days',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => self::render_schedule_days_html('ig'),
        'parent'        => 'ig_schedule_enabled',
        'parent_option' => 'on',
      ];
      $fields[] = [
        'id'          => 'ig_schedule_offhours_message_enabled',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Send custom message outside scheduled hours', 'pn-customers-manager'),
        'description' => __('When enabled, the bot will send a custom message to clients who initiate a conversation outside the scheduled hours, instead of staying silent.', 'pn-customers-manager'),
        'parent'        => 'ig_schedule_enabled',
        'parent_option' => 'on',
      ];
      $fields[] = [
        'id'          => 'ig_schedule_offhours_message',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Off-hours message', 'pn-customers-manager'),
        'placeholder' => __('e.g. Thanks for reaching out! We are currently outside our business hours. We will get back to you as soon as possible.', 'pn-customers-manager'),
        'parent'        => 'ig_schedule_offhours_message_enabled',
        'parent_option' => 'on',
      ];
      $fields[] = [
        'id'          => 'ig_schedule_allow_client_initiated',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Allow bot to respond when client initiates', 'pn-customers-manager'),
        'description' => __('When enabled, the bot responds normally outside scheduled hours if it is the client who initiates the conversation. Mutually exclusive with the custom off-hours message option.', 'pn-customers-manager'),
        'parent'        => 'ig_schedule_enabled',
        'parent_option' => 'on',
      ];

      // ── CRM sync ──
      $fields[] = [
        'id'           => 'ig_heading_crm_sync',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('CRM sync', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'ig_sync_ghl',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Sync with GoHighLevel', 'pn-customers-manager'),
        'description' => __('Save conversation interactions, extracted tasks, and follow-up reminders to GoHighLevel via the API. Requires a valid GHL API key in the Integration settings.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'ig_sync_zoho',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Sync with Zoho CRM', 'pn-customers-manager'),
        'description' => __('Save conversation interactions, extracted tasks, and follow-up reminders to Zoho CRM via the API. Requires a valid Zoho connection in the Integration settings.', 'pn-customers-manager'),
      ];

      // ── Include automatic content ──
      $fields[] = [
        'id'           => 'ig_heading_auto',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Include automatic content', 'pn-customers-manager') . '</h4>',
      ];

      $fields[] = [
        'id'          => 'ig_include_posts',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Blog posts', 'pn-customers-manager'),
        'description' => __('Includes titles and excerpts of published posts.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'ig_include_pages',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Website pages', 'pn-customers-manager'),
        'description' => __('Includes titles and excerpts of published pages.', 'pn-customers-manager'),
      ];

      if (class_exists('WooCommerce')) {
        $fields[] = [
          'id'          => 'ig_include_woo',
          'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'       => 'input',
          'type'        => 'checkbox',
          'label'       => __('WooCommerce products', 'pn-customers-manager'),
          'description' => __('Includes product name, price and purchase link.', 'pn-customers-manager'),
          'parent'      => 'this',
        ];
        $fields[] = [
          'id'            => 'ig_include_woo_variations',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Include product variations', 'pn-customers-manager'),
          'description'   => __('Adds all variations with their attributes, prices and direct purchase links. Warning: this can significantly increase AI API call costs.', 'pn-customers-manager'),
          'parent'        => 'ig_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'ig_include_woo_add_to_cart',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Direct add to cart links', 'pn-customers-manager'),
          'description'   => __('Product links will add the product to the cart directly. If disabled, links will point to the product page.', 'pn-customers-manager'),
          'parent'        => 'ig_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'ig_include_woo_categories',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Include product categories', 'pn-customers-manager'),
          'description'   => __('Adds product categories so the AI can classify and reason about product types.', 'pn-customers-manager'),
          'parent'        => 'ig_include_woo',
          'parent_option' => 'on',
        ];
        $ig_woo_cat_options = [];
        $ig_woo_cats = get_terms([
          'taxonomy'   => 'product_cat',
          'hide_empty' => true,
          'orderby'    => 'name',
          'order'      => 'ASC',
        ]);
        if (!is_wp_error($ig_woo_cats)) {
          foreach ($ig_woo_cats as $ig_woo_cat) {
            $ig_woo_cat_options[$ig_woo_cat->term_id] = $ig_woo_cat->name . ' (' . $ig_woo_cat->count . ')';
          }
        }
        $fields[] = [
          'id'            => 'ig_woo_categories_filter',
          'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
          'input'         => 'select',
          'multiple'      => true,
          'label'         => __('Filter by categories', 'pn-customers-manager'),
          'description'   => __('Select which product categories to include. Leave empty to include all categories.', 'pn-customers-manager'),
          'options'       => $ig_woo_cat_options,
          'parent'        => 'ig_include_woo_categories',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'ig_include_woo_tags',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Include product tags', 'pn-customers-manager'),
          'description'   => __('Adds product tags so the AI can identify product features and characteristics.', 'pn-customers-manager'),
          'parent'        => 'ig_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'ig_disable_recommendations',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Disable guided recommendations', 'pn-customers-manager'),
          'description'   => __('By default, the AI asks qualifying questions (budget, preferences) before recommending products. Check this to skip the guided flow and show products immediately.', 'pn-customers-manager'),
          'parent'        => 'ig_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'ig_enable_special_orders',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Forward special orders by email', 'pn-customers-manager'),
          'description'   => __('When the AI detects a request that cannot be fulfilled with a simple purchase link (B2B, bulk, custom products, special shipping), it will collect the details and forward them by email to the selected recipients.', 'pn-customers-manager'),
          'parent'        => 'ig_include_woo',
          'parent_option' => 'on',
        ];
        $ig_special_orders_user_options = [];
        $ig_special_orders_all_users    = get_users([
          'fields'  => ['ID', 'display_name', 'user_email'],
          'orderby' => 'display_name',
          'order'   => 'ASC',
        ]);
        foreach ($ig_special_orders_all_users as $ig_special_orders_user) {
          if (empty($ig_special_orders_user->user_email)) {
            continue;
          }
          $ig_special_orders_user_options[$ig_special_orders_user->ID] = $ig_special_orders_user->display_name . ' (' . $ig_special_orders_user->user_email . ')';
        }
        $fields[] = [
          'id'            => 'ig_special_orders_users',
          'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
          'input'         => 'select',
          'multiple'      => true,
          'label'         => __('Special order recipients (platform users)', 'pn-customers-manager'),
          'description'   => __('Select platform users who will receive special order notifications by email. Leave empty to use only external emails or the site admin email.', 'pn-customers-manager'),
          'options'       => $ig_special_orders_user_options,
          'parent'        => 'ig_enable_special_orders',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'                => 'ig_special_orders_external_emails_wrapper',
          'class'             => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'             => 'html_multi',
          'label'             => __('Special order recipients (external emails)', 'pn-customers-manager'),
          'description'       => __('Add email addresses for people who are not registered users on this site.', 'pn-customers-manager'),
          'html_multi_fields' => [
            [
              'id'          => 'ig_special_orders_external_emails',
              'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
              'input'       => 'input',
              'type'        => 'email',
              'placeholder' => 'email@example.com',
            ],
          ],
          'parent'        => 'ig_enable_special_orders',
          'parent_option' => 'on',
        ];
        // Shipping fields (under WooCommerce products)
        $fields[] = [
          'id'          => 'ig_wc_shipping_zones',
          'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'       => 'input',
          'type'        => 'checkbox',
          'label'       => __('Use WooCommerce shipping zones', 'pn-customers-manager'),
          'description' => __('When a customer asks about shipping and provides a postal code, the plugin bypasses the AI model and uses WooCommerce\'s own shipping functions to match the correct zone and calculate the available methods and prices. The response is sent directly to the customer, ensuring accurate rates and preventing the model from picking the wrong zone or re-asking for the postal code. Configured shipping zones are also passed to the AI model as fallback context for any other shipping-related questions.', 'pn-customers-manager'),
          'parent'      => 'ig_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'          => 'ig_require_postal_code',
          'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'       => 'input',
          'type'        => 'checkbox',
          'label'       => __('Always request postal code', 'pn-customers-manager'),
          'description' => __('The AI will always ask for the postal code before quoting a shipping cost.', 'pn-customers-manager'),
          'parent'      => 'ig_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'    => 'ig_shipping_info',
          'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input' => 'editor',
          'label' => __('Additional shipping information', 'pn-customers-manager'),
          'description' => __('Extra shipping details: delivery times, special conditions, etc.', 'pn-customers-manager'),
          'parent'      => 'ig_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'          => 'ig_schedule_info',
          'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'       => 'editor',
          'label'       => __('Opening hours', 'pn-customers-manager'),
          'description' => __('Business hours, weekdays, weekends, holidays, etc.', 'pn-customers-manager'),
          'parent'      => 'ig_include_woo',
          'parent_option' => 'on',
        ];
      }

      // ── Model configuration ──
      $fields[] = [
        'id'           => 'ig_divider_model',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Model configuration', 'pn-customers-manager') . '</h4>',
      ];

      $fields[] = [
        'id'      => 'ig_ai_model',
        'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'   => 'select',
        'type'    => 'select',
        'label'   => __('AI Model', 'pn-customers-manager'),
        'options' => PN_CUSTOMERS_MANAGER_WhatsApp_AI::get_all_model_options(true),
      ];
      $fields[] = [
        'id'          => 'ig_temperature',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'number',
        'label'       => __('Temperature', 'pn-customers-manager'),
        'min'         => 0,
        'max'         => 2,
        'step'        => 0.1,
        'placeholder' => '0.7',
      ];
    }

    // Chatbot node specific fields
    if ($subtype === 'chatbot') {

      // ── Chatbot Settings ──
      $fields[] = [
        'id'           => 'cb_heading',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Chatbot', 'pn-customers-manager') . '</h4>',
      ];

      // ── Integration ──
      $fields[] = [
        'id'           => 'cb_heading_integration',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Integration', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'      => 'cb_display_mode',
        'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'   => 'select',
        'type'    => 'select',
        'label'   => __('Display mode', 'pn-customers-manager'),
        'description' => __('How the chatbot is loaded on the page.', 'pn-customers-manager'),
        'parent'  => 'this',
        'options' => [
          'bubble'     => __('Floating bubble', 'pn-customers-manager'),
          'inline'     => __('Inline embed (shortcode / block)', 'pn-customers-manager'),
          'fullpage'   => __('Full page', 'pn-customers-manager'),
        ],
      ];

      // — Floating bubble options —
      $fields[] = [
        'id'            => 'cb_bubble_position',
        'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'         => 'select',
        'type'          => 'select',
        'label'         => __('Bubble position', 'pn-customers-manager'),
        'options'       => [
          'bottom-right' => __('Bottom right', 'pn-customers-manager'),
          'bottom-left'  => __('Bottom left', 'pn-customers-manager'),
          'top-right'    => __('Top right', 'pn-customers-manager'),
          'top-left'     => __('Top left', 'pn-customers-manager'),
        ],
        'parent'        => 'cb_display_mode',
        'parent_option' => 'bubble',
      ];
      $fields[] = [
        'id'            => 'cb_bubble_icon',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'image',
        'label'         => __('Bubble icon', 'pn-customers-manager'),
        'description'   => __('Custom image for the floating bubble. Leave empty to use the default chat icon.', 'pn-customers-manager'),
        'parent'        => 'cb_display_mode',
        'parent_option' => 'bubble',
      ];
      $fields[] = [
        'id'            => 'cb_bubble_size',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'input',
        'type'          => 'number',
        'label'         => __('Bubble size (px)', 'pn-customers-manager'),
        'placeholder'   => '60',
        'min'           => 40,
        'max'           => 120,
        'parent'        => 'cb_display_mode',
        'parent_option' => 'bubble',
      ];
      $fields[] = [
        'id'            => 'cb_bubble_color',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'input',
        'type'          => 'color',
        'label'         => __('Bubble color', 'pn-customers-manager'),
        'parent'        => 'cb_display_mode',
        'parent_option' => 'bubble',
      ];
      $fields[] = [
        'id'            => 'cb_popup_width',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'input',
        'type'          => 'number',
        'label'         => __('Popup width (px)', 'pn-customers-manager'),
        'placeholder'   => '400',
        'min'           => 300,
        'max'           => 800,
        'parent'        => 'cb_display_mode',
        'parent_option' => 'bubble',
      ];
      $fields[] = [
        'id'            => 'cb_popup_height',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'input',
        'type'          => 'number',
        'label'         => __('Popup height (px)', 'pn-customers-manager'),
        'placeholder'   => '600',
        'min'           => 300,
        'max'           => 900,
        'parent'        => 'cb_display_mode',
        'parent_option' => 'bubble',
      ];
      $fields[] = [
        'id'            => 'cb_auto_open',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'input',
        'type'          => 'checkbox',
        'label'         => __('Auto-open on page load', 'pn-customers-manager'),
        'description'   => __('Automatically open the chat popup after a delay.', 'pn-customers-manager'),
        'parent'        => 'cb_display_mode',
        'parent_option' => 'bubble',
      ];
      $fields[] = [
        'id'            => 'cb_auto_open_delay',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'input',
        'type'          => 'number',
        'label'         => __('Auto-open delay (seconds)', 'pn-customers-manager'),
        'placeholder'   => '3',
        'min'           => 0,
        'max'           => 60,
        'parent'        => 'cb_auto_open',
        'parent_option' => 'on',
      ];

      // — Inline embed options —
      $fields[] = [
        'id'            => 'cb_inline_height',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'input',
        'type'          => 'number',
        'label'         => __('Chat height (px)', 'pn-customers-manager'),
        'placeholder'   => '500',
        'min'           => 200,
        'max'           => 1200,
        'parent'        => 'cb_display_mode',
        'parent_option' => 'inline',
      ];
      $fields[] = [
        'id'            => 'cb_inline_shortcode_preview',
        'input'         => 'html',
        'html_content'  => '<div style="margin:4px 0 8px">'
          . '<label style="display:block;font-weight:500;font-size:13px;margin-bottom:6px">' . esc_html__('Shortcode', 'pn-customers-manager') . '</label>'
          . '<div class="pn-cm-flex-center-gap-8">'
          . '<input aria-label="Shortcode" type="text" id="pn-cm-fb-cb-shortcode" class="pn-customers-manager-input pn-customers-manager-width-80-percent" readonly style="margin-bottom:0;font-size:12px;font-family:monospace" value="" />'
          . '<button type="button" id="pn-cm-fb-cb-shortcode-copy" class="pn-customers-manager-btn pn-customers-manager-btn-copy" data-pn-customers-manager-copy-text="" style="white-space:nowrap;padding:10px 16px;font-size:13px" title="' . esc_attr__('Copy', 'pn-customers-manager') . '"><i class="material-icons-outlined pn-cm-icon-18">content_copy</i></button>'
          . '</div>'
          . '<p style="margin:8px 0 0;font-size:12px;color:#64748b"><strong>' . esc_html__('Gutenberg block:', 'pn-customers-manager') . '</strong> '
          . esc_html__('Search for "Chatbot" or "pn-customers-manager" in the block inserter.', 'pn-customers-manager') . '</p>'
          . '</div>',
        'parent'        => 'cb_display_mode',
        'parent_option' => 'inline',
      ];

      // — Full page options —
      $fields[] = [
        'id'            => 'cb_fullpage_bg',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'input',
        'type'          => 'color',
        'label'         => __('Background color', 'pn-customers-manager'),
        'parent'        => 'cb_display_mode',
        'parent_option' => 'fullpage',
      ];
      $fields[] = [
        'id'            => 'cb_fullpage_shortcode_preview',
        'input'         => 'html',
        'html_content'  => '<div style="margin:4px 0 8px">'
          . '<label style="display:block;font-weight:500;font-size:13px;margin-bottom:6px">' . esc_html__('Shortcode', 'pn-customers-manager') . '</label>'
          . '<div class="pn-cm-flex-center-gap-8">'
          . '<input aria-label="Shortcode" type="text" id="pn-cm-fb-cb-shortcode-fp" class="pn-customers-manager-input pn-customers-manager-width-80-percent" readonly style="margin-bottom:0;font-size:12px;font-family:monospace" value="" />'
          . '<button type="button" id="pn-cm-fb-cb-shortcode-fp-copy" class="pn-customers-manager-btn pn-customers-manager-btn-copy" data-pn-customers-manager-copy-text="" style="white-space:nowrap;padding:10px 16px;font-size:13px" title="' . esc_attr__('Copy', 'pn-customers-manager') . '"><i class="material-icons-outlined pn-cm-icon-18">content_copy</i></button>'
          . '</div>'
          . '<p style="margin:8px 0 0;font-size:12px;color:#64748b"><strong>' . esc_html__('Gutenberg block:', 'pn-customers-manager') . '</strong> '
          . esc_html__('Search for "Chatbot" or "pn-customers-manager" in the block inserter.', 'pn-customers-manager') . '</p>'
          . '</div>',
        'parent'        => 'cb_display_mode',
        'parent_option' => 'fullpage',
      ];

      // — Common appearance (all modes) —
      $fields[] = [
        'id'           => 'cb_heading_appearance',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Appearance', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'cb_header_image',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'image',
        'label'       => __('Header avatar / logo', 'pn-customers-manager'),
        'description' => __('Image shown in the chat header next to the title.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'cb_chat_icon',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'image',
        'label'       => __('AI message icon', 'pn-customers-manager'),
        'description' => __('Small icon shown next to each AI response.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'cb_header_title',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'text',
        'label'       => __('Header title', 'pn-customers-manager'),
        'placeholder' => esc_attr(get_bloginfo('name')),
      ];
      $fields[] = [
        'id'          => 'cb_header_subtitle',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'text',
        'label'       => __('Header subtitle', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Online', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'cb_primary_color',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'color',
        'label'       => __('Primary color', 'pn-customers-manager'),
        'description' => __('Used for the header background, send button, and user message bubbles.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'cb_input_placeholder',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'text',
        'label'       => __('Input placeholder', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Type a message...', 'pn-customers-manager'),
      ];

      // ── Identity & Behavior ──
      $fields[] = [
        'id'          => 'cb_welcome_message',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Welcome message', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Message shown to the user on first interaction...', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'cb_error_fallback_message',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Error fallback message', 'pn-customers-manager'),
        'description' => __('Message shown when the AI model cannot respond (API error, timeout, invalid key, etc.). Leave empty to use the default message.', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Sorry, I cannot respond right now. Please try again later.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'cb_system_prompt',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('System prompt', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Override the global prompt for this node...', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'cb_assistant_personality',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Assistant personality', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Override the global personality for this node...', 'pn-customers-manager'),
        'description' => __('Tone, emotional style, language register, and personality traits.', 'pn-customers-manager'),
      ];

      // ── Knowledge Base / RAG ──
      $fields[] = [
        'id'           => 'cb_heading_knowledge',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Knowledge base', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'cb_company_info',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'editor',
        'label'       => __('Company information', 'pn-customers-manager'),
        'description' => __('Name, description, address, contact details, etc.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'cb_knowledge_base',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'editor',
        'label'       => __('Knowledge base', 'pn-customers-manager'),
        'placeholder' => esc_attr__('Content the AI will use to respond: business info, hours, policies, prices, etc.', 'pn-customers-manager'),
        'description' => __('Additional information the AI will use as reference to respond (business info, policies, prices, FAQ, etc.).', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'cb_web_search',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Enable web search', 'pn-customers-manager'),
        'description' => __('Allows the AI to search the internet for additional information when it cannot answer from the knowledge base alone.', 'pn-customers-manager'),
      ];
      // The id is the config key on purpose (no cb_ prefix): the LMS reads
      // config.course_assistant through PN_CUSTOMERS_MANAGER_AI_Bridge.
      $fields[] = [
        'id'          => 'course_assistant',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Use as course assistant', 'pn-customers-manager'),
        'description' => __('When enabled, this chatbot node can be selected as the assistant inside PN Learning Manager courses. The assistant answers students with the course content (lesson texts and media transcriptions) and the node personality, prompt and AI model configured here.', 'pn-customers-manager'),
      ];

      // ── Include automatic content ──
      $fields[] = [
        'id'           => 'cb_heading_auto_content',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Include automatic content', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'cb_include_posts',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Blog posts', 'pn-customers-manager'),
        'description' => __('Includes titles and excerpts of published posts.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'cb_include_pages',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Website pages', 'pn-customers-manager'),
        'description' => __('Includes titles and excerpts of published pages.', 'pn-customers-manager'),
      ];

      if (class_exists('WooCommerce')) {
        $fields[] = [
          'id'          => 'cb_include_woo',
          'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'       => 'input',
          'type'        => 'checkbox',
          'label'       => __('WooCommerce products', 'pn-customers-manager'),
          'description' => __('Includes product name, price and purchase link.', 'pn-customers-manager'),
          'parent'      => 'this',
        ];
        $fields[] = [
          'id'            => 'cb_include_woo_variations',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Include product variations', 'pn-customers-manager'),
          'description'   => __('Adds all variations with their attributes, prices and direct purchase links. Warning: this can significantly increase AI API call costs.', 'pn-customers-manager'),
          'parent'        => 'cb_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'cb_include_woo_categories',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Include product categories', 'pn-customers-manager'),
          'description'   => __('Adds product categories so the AI can classify and reason about product types.', 'pn-customers-manager'),
          'parent'        => 'cb_include_woo',
          'parent_option' => 'on',
        ];
        $fields[] = [
          'id'            => 'cb_include_woo_images',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'checkbox',
          'label'         => __('Send product images', 'pn-customers-manager'),
          'description'   => __('When a customer asks about a product, send its images.', 'pn-customers-manager'),
          'parent'        => 'cb_include_woo',
          'parent_option' => 'on',
        ];
      }

      // ── Conversation settings ──
      $fields[] = [
        'id'           => 'cb_heading_conversation',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Conversation settings', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'cb_enable_memory',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Enable contextual memory', 'pn-customers-manager'),
        'description' => __('Keep conversation history so the AI can reference previous messages.', 'pn-customers-manager'),
        'parent'      => 'this',
      ];
      $fields[] = [
        'id'            => 'cb_memory_window',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'input',
        'type'          => 'number',
        'label'         => __('History window size', 'pn-customers-manager'),
        'description'   => __('Number of previous messages to include as context.', 'pn-customers-manager'),
        'min'           => 1,
        'max'           => 50,
        'placeholder'   => '10',
        'parent'        => 'cb_enable_memory',
        'parent_option' => 'on',
      ];
      $fields[] = [
        'id'          => 'cb_enable_limits',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Enable interaction limits', 'pn-customers-manager'),
        'description' => __('Limit the number of messages a user can send per session.', 'pn-customers-manager'),
        'parent'      => 'this',
      ];
      $fields[] = [
        'id'            => 'cb_max_messages',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'input',
        'type'          => 'number',
        'label'         => __('Max messages per session', 'pn-customers-manager'),
        'min'           => 1,
        'max'           => 100,
        'placeholder'   => '30',
        'parent'        => 'cb_enable_limits',
        'parent_option' => 'on',
      ];
      $fields[] = [
        'id'            => 'cb_limit_reached_message',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'textarea',
        'label'         => __('Limit reached message', 'pn-customers-manager'),
        'placeholder'   => esc_attr__('You have reached the maximum number of messages for this session.', 'pn-customers-manager'),
        'parent'        => 'cb_enable_limits',
        'parent_option' => 'on',
      ];

      // ── UsersPN profile integration (only when UsersPN is active) ──
      if (class_exists('PN_CUSTOMERS_MANAGER_Chatbot_UsersPN') && PN_CUSTOMERS_MANAGER_Chatbot_UsersPN::is_active()) {
        $fields[] = [
          'id'           => 'cb_heading_userspn',
          'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'        => 'html',
          'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('UsersPN profile', 'pn-customers-manager') . '</h4>'
            . '<p class="pn-cm-fb-settings-section-desc">' . esc_html__('The chatbot can complete the visitor\'s UsersPN profile during the conversation. Answers are stored in the user profile, and the known profile data is sent to the AI at the start of every conversation so it is never asked twice.', 'pn-customers-manager') . '</p>',
        ];
        $fields[] = [
          'id'          => 'cb_userspn_profile',
          'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'       => 'input',
          'type'        => 'checkbox',
          'label'       => __('Collect the UsersPN profile in the chat', 'pn-customers-manager'),
          'description' => __('At the start of a conversation, logged-in users are asked for the profile fields they have not filled yet. Only applies to logged-in users; anonymous visitors chat as usual.', 'pn-customers-manager'),
          'parent'      => 'this',
        ];

        $cb_userspn_field_options = [];
        try {
          $cb_upn_fields = PN_CUSTOMERS_MANAGER_Chatbot_UsersPN::get_profile_fields();
        } catch (Throwable $e) {
          // Never let a UsersPN failure break this settings popup.
          $cb_upn_fields = [];
        }
        foreach ($cb_upn_fields as $cb_upn_field) {
          $cb_userspn_field_options[$cb_upn_field['id']] = $cb_upn_field['section'] !== ''
            ? $cb_upn_field['section'] . ' — ' . $cb_upn_field['label']
            : $cb_upn_field['label'];
        }
        $fields[] = [
          'id'            => 'cb_userspn_fields',
          'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
          'input'         => 'select',
          'multiple'      => true,
          'label'         => __('Profile fields', 'pn-customers-manager'),
          'description'   => __('Fields the chatbot will ask for and send as context. Leave empty to use every UsersPN profile field, grouped by its profile section.', 'pn-customers-manager'),
          'options'       => $cb_userspn_field_options,
          'parent'        => 'cb_userspn_profile',
          'parent_option' => 'on',
        ];
      }

      // ── Access restrictions ──
      $fields[] = [
        'id'           => 'cb_heading_access',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Access restrictions', 'pn-customers-manager') . '</h4>'
          . '<p class="pn-cm-fb-settings-section-desc"><span class="material-icons-outlined" style="font-size:14px;vertical-align:text-bottom">admin_panel_settings</span> '
          . esc_html__('Administrators always have access regardless of the selected restriction.', 'pn-customers-manager') . '</p>',
      ];
      $cb_access_options = [
        'everyone'  => __('Everyone (no restrictions)', 'pn-customers-manager'),
        'logged_in' => __('Logged-in users only', 'pn-customers-manager'),
        'roles'     => __('Specific roles', 'pn-customers-manager'),
        'users'     => __('Specific users', 'pn-customers-manager'),
      ];
      if (class_exists('WooCommerce')) {
        $cb_access_options['woo_customers'] = __('WooCommerce customers (any purchase)', 'pn-customers-manager');
        $cb_access_options['woo_product']   = __('Buyers of specific products', 'pn-customers-manager');
        $cb_access_options['woo_category']  = __('Buyers of specific product categories', 'pn-customers-manager');
      }
      if (class_exists('WooCommerce')) {
        $fields[] = [
          'id'            => 'cb_access_woo_how',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'html',
          'html_content'  => '<p class="pn-cm-fb-settings-section-desc">' . esc_html__("How product access works: choosing required products here automatically enables Settings > WooCommerce Integration > Chatbot Product Access and creates the matching row in each product's Chatbot tab (funnel, chatbot and days). Editing that row, or removing it, updates this list too. Buying grants the days set on the product, repurchases add days to any time still remaining, and customers see their remaining time in My Account and in the chatbot. Days count from the purchase date; changing the days (here or on the product) recalculates previous buyers retroactively and adjusts their remaining membership time.", 'pn-customers-manager') . '</p>',
          'parent'        => 'cb_access_mode',
          'parent_option' => 'woo_customers,woo_product,woo_category',
        ];
      }
      $fields[] = [
        'id'          => 'cb_access_mode',
        'class'       => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'       => 'select',
        'type'        => 'select',
        'label'       => __('Who can use the chatbot', 'pn-customers-manager'),
        'description' => __('Controls who can interact with the chatbot. Users who do not meet the criteria see a notice explaining what they need to use it instead of the chat.', 'pn-customers-manager'),
        'parent'      => 'this',
        'options'     => $cb_access_options,
      ];

      // — Logged-in: denied message —
      $fields[] = [
        'id'            => 'cb_access_denied_logged_in',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'textarea',
        'label'         => __('Access denied message', 'pn-customers-manager'),
        'placeholder'   => esc_attr__('Please log in to use the chatbot.', 'pn-customers-manager'),
        'description'   => __('Message shown to guests in the access notice. Leave empty to show the default notice with its call to action.', 'pn-customers-manager'),
        'parent'        => 'cb_access_mode',
        'parent_option' => 'logged_in',
      ];

      // — Specific roles —
      $cb_role_options = [];
      foreach (wp_roles()->roles as $role_slug => $role_data) {
        $cb_role_options[$role_slug] = translate_user_role($role_data['name']);
      }
      $fields[] = [
        'id'            => 'cb_access_roles',
        'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'         => 'select',
        'multiple'      => true,
        'label'         => __('Allowed roles', 'pn-customers-manager'),
        'description'   => __('Only users with one of these roles will have access.', 'pn-customers-manager'),
        'options'       => $cb_role_options,
        'parent'        => 'cb_access_mode',
        'parent_option' => 'roles',
      ];
      $fields[] = [
        'id'            => 'cb_access_denied_roles',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'textarea',
        'label'         => __('Access denied message', 'pn-customers-manager'),
        'placeholder'   => esc_attr__('This chatbot is not available for your account.', 'pn-customers-manager'),
        'description'   => __('Message shown to users without the required role in the access notice. Leave empty to show the default notice with its call to action.', 'pn-customers-manager'),
        'parent'        => 'cb_access_mode',
        'parent_option' => 'roles',
      ];

      // — Specific users —
      $cb_user_options = [];
      $cb_all_users = get_users([
        'fields'  => ['ID', 'display_name', 'user_email'],
        'orderby' => 'display_name',
        'order'   => 'ASC',
      ]);
      foreach ($cb_all_users as $cb_user) {
        $cb_user_options[$cb_user->ID] = $cb_user->display_name . ' (' . $cb_user->user_email . ')';
      }
      $fields[] = [
        'id'            => 'cb_access_users',
        'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'         => 'select',
        'multiple'      => true,
        'label'         => __('Allowed users', 'pn-customers-manager'),
        'description'   => __('Only these specific users will have access.', 'pn-customers-manager'),
        'options'       => $cb_user_options,
        'parent'        => 'cb_access_mode',
        'parent_option' => 'users',
      ];
      $fields[] = [
        'id'            => 'cb_access_denied_users',
        'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'         => 'textarea',
        'label'         => __('Access denied message', 'pn-customers-manager'),
        'placeholder'   => esc_attr__('This chatbot is not available for your account.', 'pn-customers-manager'),
        'description'   => __('Message shown to users not in the allowed list in the access notice. Leave empty to show the default notice with its call to action.', 'pn-customers-manager'),
        'parent'        => 'cb_access_mode',
        'parent_option' => 'users',
      ];

      // — WooCommerce restrictions —
      if (class_exists('WooCommerce')) {
        // Any purchase
        $fields[] = [
          'id'            => 'cb_access_denied_woo_customers',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'textarea',
          'label'         => __('Access denied message', 'pn-customers-manager'),
          'placeholder'   => esc_attr__('This chatbot is available to customers who have made a purchase.', 'pn-customers-manager'),
          'description'   => __('Message shown to users without any completed order in the access notice. Leave empty to show the default notice with its call to action.', 'pn-customers-manager'),
          'parent'        => 'cb_access_mode',
          'parent_option' => 'woo_customers',
        ];

        // Specific products. IDs only: the selector needs the ID and the
        // title; full post objects prime the post meta cache of every
        // product each time the node settings are built.
        $cb_product_options = [];
        $cb_products = get_posts([
          'post_type'   => 'product',
          'numberposts' => -1,
          'post_status' => 'publish',
          'orderby'     => 'title',
          'order'       => 'ASC',
          'fields'      => 'ids',
        ]);
        foreach ($cb_products as $cb_product_id) {
          $cb_product_options[$cb_product_id] = get_the_title($cb_product_id);
        }
        $fields[] = [
          'id'            => 'cb_access_woo_products',
          'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
          'input'         => 'select',
          'multiple'      => true,
          'label'         => __('Required products', 'pn-customers-manager'),
          'description'   => __('User must have purchased at least one of these products. Access lasts for the days set on the product (Chatbot tab), its category or the default below; empty at every level means unlimited.', 'pn-customers-manager'),
          'options'       => $cb_product_options,
          'parent'        => 'cb_access_mode',
          'parent_option' => 'woo_product',
        ];
        $fields[] = [
          'id'            => 'cb_access_denied_woo_product',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'textarea',
          'label'         => __('Access denied message', 'pn-customers-manager'),
          'placeholder'   => esc_attr__('This chatbot is available to buyers of specific products.', 'pn-customers-manager'),
          'description'   => __('Message shown to users who have not purchased the required product in the access notice. Leave empty to show the default notice with its call to action.', 'pn-customers-manager'),
          'parent'        => 'cb_access_mode',
          'parent_option' => 'woo_product',
        ];

        // Specific product categories
        $cb_cat_options = [];
        $cb_woo_cats = get_terms([
          'taxonomy'   => 'product_cat',
          'hide_empty' => false,
          'orderby'    => 'name',
          'order'      => 'ASC',
        ]);
        if (!is_wp_error($cb_woo_cats)) {
          foreach ($cb_woo_cats as $cb_cat) {
            $cb_cat_options[$cb_cat->term_id] = $cb_cat->name . ' (' . $cb_cat->count . ')';
          }
        }
        $fields[] = [
          'id'            => 'cb_access_woo_categories',
          'class'         => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
          'input'         => 'select',
          'multiple'      => true,
          'label'         => __('Required product categories', 'pn-customers-manager'),
          'description'   => __('User must have purchased at least one product from these categories. Access lasts for the days set on the product (Chatbot tab), its category or the default below; empty at every level means unlimited.', 'pn-customers-manager'),
          'options'       => $cb_cat_options,
          'parent'        => 'cb_access_mode',
          'parent_option' => 'woo_category',
        ];
        // Default access days fallback (all WooCommerce modes)
        $fields[] = [
          'id'            => 'cb_access_default_days',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'input',
          'type'          => 'number',
          'label'         => __('Default chatbot access days', 'pn-customers-manager'),
          'min'           => 0,
          'placeholder'   => '0',
          'description'   => __('Fallback for WooCommerce access when neither the product nor its category sets chatbot access days. Leave empty or 0 for unlimited access. Renewals add days to any time still remaining.', 'pn-customers-manager'),
          'parent'        => 'cb_access_mode',
          'parent_option' => 'woo_customers,woo_product,woo_category',
        ];
        $fields[] = [
          'id'            => 'cb_access_denied_woo_category',
          'class'         => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input'         => 'textarea',
          'label'         => __('Access denied message', 'pn-customers-manager'),
          'placeholder'   => esc_attr__('This chatbot is available to buyers of specific product categories.', 'pn-customers-manager'),
          'description'   => __('Message shown to users who have not purchased from the required categories in the access notice. Leave empty to show the default notice with its call to action.', 'pn-customers-manager'),
          'parent'        => 'cb_access_mode',
          'parent_option' => 'woo_category',
        ];
      }

      // ── Interface ──
      $fields[] = [
        'id'           => 'cb_heading_interface',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Interface', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'          => 'cb_thinking_states',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Thinking messages', 'pn-customers-manager'),
        'placeholder' => esc_attr__("Thinking...\nSearching...\nAnalyzing...", 'pn-customers-manager'),
        'description' => __('Rotating messages shown while the AI is processing. One per line.', 'pn-customers-manager'),
      ];
      $fields[] = [
        'id'          => 'cb_enable_file_attachments',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'checkbox',
        'label'       => __('Allow file uploads', 'pn-customers-manager'),
        'description' => __('Allow users to upload files during the conversation.', 'pn-customers-manager'),
      ];

      // ── Model configuration ──
      $fields[] = [
        'id'           => 'cb_heading_model',
        'class'        => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Model configuration', 'pn-customers-manager') . '</h4>',
      ];
      $fields[] = [
        'id'      => 'cb_ai_model',
        'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'   => 'select',
        'type'    => 'select',
        'label'   => __('AI Model', 'pn-customers-manager'),
        'options' => PN_CUSTOMERS_MANAGER_WhatsApp_AI::get_all_model_options(true),
      ];
      $fields[] = [
        'id'          => 'cb_temperature',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'number',
        'label'       => __('Temperature', 'pn-customers-manager'),
        'min'         => 0,
        'max'         => 2,
        'step'        => 0.1,
        'placeholder' => '0.7',
      ];
      $fields[] = [
        'id'          => 'cb_max_tokens',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'number',
        'label'       => __('Max response tokens', 'pn-customers-manager'),
        'min'         => 100,
        'max'         => 16000,
        'step'        => 100,
        'placeholder' => '1000',
      ];
    }

    // Send Email (communication node) specific fields
    if ($subtype === 'send_email') {
      $fields[] = [
        'id'           => 'es_heading_settings',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Email', 'pn-customers-manager') . '</h4>',
      ];

      $mailpn_active = class_exists('PN_CUSTOMERS_MANAGER_Email_Campaigns') && PN_CUSTOMERS_MANAGER_Email_Campaigns::is_mailpn_active();

      if ($mailpn_active) {
        $fields[] = [
          'id'      => 'es_send_mode',
          'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
          'input'   => 'select',
          'type'    => 'select',
          'label'   => __('Send mode', 'pn-customers-manager'),
          'parent'  => 'this',
          'options' => [
            'mailpn_template' => __('MAILPN template', 'pn-customers-manager'),
            'manual'          => __('Manual', 'pn-customers-manager'),
          ],
        ];

        $templates = PN_CUSTOMERS_MANAGER_Email_Campaigns::get_mail_templates();
        $template_options = ['' => '-- ' . __('Select template', 'pn-customers-manager') . ' --'];
        foreach ($templates as $tid => $title) {
          $template_options[$tid] = $title;
        }

        $fields[] = [
          'id'      => 'es_mailpn_template',
          'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
          'input'   => 'select',
          'type'    => 'select',
          'label'   => __('Template', 'pn-customers-manager'),
          'options' => $template_options,
          'parent'  => 'es_send_mode',
          'parent_option' => 'mailpn_template',
        ];
      }

      $manual_parent = $mailpn_active ? ['parent' => 'es_send_mode', 'parent_option' => 'manual'] : [];

      $fields[] = array_merge([
        'id'          => 'es_from_name',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'text',
        'label'       => __('From name', 'pn-customers-manager'),
        'placeholder' => get_bloginfo('name'),
      ], $manual_parent);

      $fields[] = array_merge([
        'id'          => 'es_from_email',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'email',
        'label'       => __('From email', 'pn-customers-manager'),
        'placeholder' => get_option('admin_email'),
      ], $manual_parent);

      $fields[] = array_merge([
        'id'          => 'es_subject',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'text',
        'label'       => __('Email subject', 'pn-customers-manager'),
        'placeholder' => __('Welcome, {name}!', 'pn-customers-manager'),
      ], $manual_parent);

      $fields[] = array_merge([
        'id'          => 'es_body',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'textarea',
        'label'       => __('Email body', 'pn-customers-manager'),
        'placeholder' => __('Write the email content here...', 'pn-customers-manager'),
      ], $manual_parent);

      $fields[] = [
        'id'           => 'es_placeholders_info',
        'input'        => 'html',
        'html_content' => '<p class="description pn-cm-description-mt-0">'
          . esc_html__('Available placeholders:', 'pn-customers-manager')
          . ' <code>{name}</code>, <code>{email}</code>, <code>{phone}</code></p>',
      ];
    }

    // Email Sequence (communication node) specific fields
    if ($subtype === 'email_sequence') {
      $fields[] = [
        'id'           => 'es_heading_settings',
        'input'        => 'html',
        'html_content' => '<hr class="pn-cm-fb-settings-divider"><h4 class="pn-cm-fb-settings-section-title">' . esc_html__('Email sequence', 'pn-customers-manager') . '</h4>',
      ];

      $mailpn_active = class_exists('PN_CUSTOMERS_MANAGER_Email_Campaigns') && PN_CUSTOMERS_MANAGER_Email_Campaigns::is_mailpn_active();

      if ($mailpn_active) {
        $fields[] = [
          'id'      => 'es_send_mode',
          'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
          'input'   => 'select',
          'type'    => 'select',
          'label'   => __('Send mode', 'pn-customers-manager'),
          'parent'  => 'this',
          'options' => [
            'mailpn_template' => __('MAILPN template', 'pn-customers-manager'),
            'manual'          => __('Manual', 'pn-customers-manager'),
          ],
        ];

        $templates = PN_CUSTOMERS_MANAGER_Email_Campaigns::get_mail_templates();
        $template_options = ['' => '-- ' . __('Select template', 'pn-customers-manager') . ' --'];
        foreach ($templates as $tid => $title) {
          $template_options[$tid] = $title;
        }

        $fields[] = [
          'id'    => 'es_mailpn_templates_multi',
          'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input' => 'html_multi',
          'label' => __('Templates', 'pn-customers-manager'),
          'parent'        => 'es_send_mode',
          'parent_option' => 'mailpn_template',
          'html_multi_fields' => [
            [
              'id'      => 'es_mailpn_template_id',
              'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
              'input'   => 'select',
              'type'    => 'select',
              'label'   => __('Template', 'pn-customers-manager'),
              'options' => $template_options,
            ],
          ],
        ];
      }

      $manual_parent = $mailpn_active ? ['parent' => 'es_send_mode', 'parent_option' => 'manual'] : [];

      $fields[] = array_merge([
        'id'          => 'es_from_name',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'text',
        'label'       => __('From name', 'pn-customers-manager'),
        'placeholder' => get_bloginfo('name'),
      ], $manual_parent);

      $fields[] = array_merge([
        'id'          => 'es_from_email',
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input'       => 'input',
        'type'        => 'email',
        'label'       => __('From email', 'pn-customers-manager'),
        'placeholder' => get_option('admin_email'),
      ], $manual_parent);

      $fields[] = array_merge([
        'id'    => 'es_emails_multi',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'html_multi',
        'label' => __('Emails', 'pn-customers-manager'),
        'html_multi_fields' => [
          [
            'id'          => 'es_email_subject',
            'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
            'input'       => 'input',
            'type'        => 'text',
            'label'       => __('Subject', 'pn-customers-manager'),
            'placeholder' => __('Welcome, {name}!', 'pn-customers-manager'),
          ],
          [
            'id'          => 'es_email_body',
            'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
            'input'       => 'textarea',
            'label'       => __('Body', 'pn-customers-manager'),
            'placeholder' => __('Write the email content here...', 'pn-customers-manager'),
          ],
        ],
      ], $manual_parent);

      $fields[] = [
        'id'           => 'es_placeholders_info',
        'input'        => 'html',
        'html_content' => '<p class="description pn-cm-description-mt-0">'
          . esc_html__('Available placeholders:', 'pn-customers-manager')
          . ' <code>{name}</code>, <code>{email}</code>, <code>{phone}</code></p>',
      ];
    }

    return $fields;
  }

  /**
   * Render the schedule days grid HTML for the bot schedule settings.
   *
   * @return string
   */
  private static function render_schedule_days_html($prefix = 'wa') {
    $days = [
      'mon' => __('Mon', 'pn-customers-manager'),
      'tue' => __('Tue', 'pn-customers-manager'),
      'wed' => __('Wed', 'pn-customers-manager'),
      'thu' => __('Thu', 'pn-customers-manager'),
      'fri' => __('Fri', 'pn-customers-manager'),
      'sat' => __('Sat', 'pn-customers-manager'),
      'sun' => __('Sun', 'pn-customers-manager'),
    ];

    $field_id = esc_attr($prefix . '_schedule_days');

    ob_start();
    ?>
    <div class="pn-cm-schedule-grid pn-cm-mt-8" data-prefix="<?php echo esc_attr($prefix); ?>">
      <input type="hidden" name="<?php echo esc_attr( $field_id ); ?>" id="<?php echo esc_attr( $field_id ); ?>" value="" />
      <?php foreach ($days as $key => $label) : ?>
        <div class="pn-cm-schedule-day-row" data-day="<?php echo esc_attr($key); ?>">
          <label class="pn-cm-schedule-day-btn">
            <input aria-label="Schedule Day Toggle" type="checkbox" class="pn-cm-schedule-day-toggle" data-day="<?php echo esc_attr($key); ?>" />
            <span><?php echo esc_html($label); ?></span>
          </label>
          <input aria-label="Schedule From" type="time" class="pn-cm-schedule-from" data-day="<?php echo esc_attr($key); ?>" value="09:00" />
          <span class="pn-cm-schedule-separator">&ndash;</span>
          <input aria-label="Schedule To" type="time" class="pn-cm-schedule-to" data-day="<?php echo esc_attr($key); ?>" value="20:00" />
        </div>
      <?php endforeach; ?>
      <p style="margin:8px 0 0;color:#666;font-size:12px"><?php echo esc_html__('Times are in the contact\'s local timezone, inferred from their phone country code.', 'pn-customers-manager'); ?></p>
    </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Render the settings popup fields HTML for a given subtype.
   * Uses the plugin Forms class for consistent field rendering.
   *
   * @param string $subtype
   * @return string
   */
  public static function render_settings_popup_fields($subtype) {
    $fields = self::get_node_settings_fields($subtype);

    // Extended kses to allow form elements inside html fields (admin-only, developer-controlled content)
    $allowed_html = wp_kses_allowed_html('post');
    $allowed_html['input']  = [
      'type' => true, 'id' => true, 'class' => true, 'style' => true,
      'value' => true, 'readonly' => true, 'name' => true, 'placeholder' => true, 'title' => true,
      'checked' => true, 'data-day' => true,
    ];
    $allowed_html['label'] = [
      'class' => true, 'style' => true, 'for' => true,
    ];
    $allowed_html['button'] = [
      'type' => true, 'id' => true, 'class' => true, 'style' => true, 'title' => true,
    ];
    // Allow data attributes on div for schedule grid
    if (isset($allowed_html['div'])) {
      $allowed_html['div']['data-prefix'] = true;
      $allowed_html['div']['data-day']    = true;
    } else {
      $allowed_html['div'] = [
        'class' => true, 'id' => true, 'style' => true,
        'data-prefix' => true, 'data-day' => true,
      ];
    }

    ob_start();
    foreach ($fields as $field) {
      // HTML-only fields without parent (dividers, headings): output directly
      if (isset($field['input']) && $field['input'] === 'html' && empty($field['parent'])) {
        echo wp_kses($field['html_content'], $allowed_html);
        continue;
      }

      PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder(
        $field,
        'post',  // type context (post meta, but with id=0 returns empty)
        0,       // no post ID - fields will be empty, JS populates them
        0,       // not disabled
        'half'   // half-width layout
      );
    }
    // Save button at the end
    echo '<div class="pn-customers-manager-mt-20 pn-customers-manager-text-align-right">';
    echo '<button type="button" id="pn-cm-fb-settings-popup-save" class="pn-customers-manager-btn pn-customers-manager-btn-primary">';
    echo esc_html__('Save', 'pn-customers-manager');
    echo '</button>';
    echo '</div>';

    return ob_get_clean();
  }

  /**
   * Load a form node's config from canvas JSON.
   *
   * @param int    $funnel_id
   * @param string $node_id
   * @return array|null
   */
  public static function get_form_node_config($funnel_id, $node_id) {
    if (get_post_meta($funnel_id, 'pn_cm_funnel_active', true) === '0') {
      return null;
    }

    $canvas = get_post_meta($funnel_id, self::CANVAS_META_KEY, true);
    if (empty($canvas)) return null;

    $data = json_decode($canvas, true);
    if (empty($data) || empty($data['nodes'])) return null;

    foreach ($data['nodes'] as $node) {
      if (isset($node['id']) && (string) $node['id'] === (string) $node_id && isset($node['subtype']) && $node['subtype'] === 'form') {
        return isset($node['config']) ? $node['config'] : [];
      }
    }

    return null;
  }

  /**
   * Resolve the thank-you page URL connected to a form node.
   *
   * Follows the canvas connections from the form node and returns the
   * Page URL (config key 'page_url') of the first connected node whose
   * subtype is 'thank_you'. Returns '' when the form is not connected
   * to a Thank you node or that node has no page URL configured.
   *
   * @since 1.2.263
   *
   * @param int    $funnel_id
   * @param string $node_id
   * @return string
   */
  public static function get_connected_thank_you_url($funnel_id, $node_id) {
    if (get_post_meta($funnel_id, 'pn_cm_funnel_active', true) === '0') {
      return '';
    }

    $canvas = get_post_meta($funnel_id, self::CANVAS_META_KEY, true);
    if (empty($canvas)) return '';

    $data = json_decode($canvas, true);
    if (empty($data) || empty($data['nodes'])) return '';

    $nodes_by_id = [];
    foreach ($data['nodes'] as $node) {
      if (isset($node['id'])) {
        $nodes_by_id[(string) $node['id']] = $node;
      }
    }

    if (empty($data['connections']) || !is_array($data['connections'])) return '';

    foreach ($data['connections'] as $connection) {
      if (!isset($connection['from'], $connection['to'])) continue;
      if ((string) $connection['from'] !== (string) $node_id) continue;

      $target = isset($nodes_by_id[(string) $connection['to']]) ? $nodes_by_id[(string) $connection['to']] : null;
      if (!$target || !isset($target['subtype']) || $target['subtype'] !== 'thank_you') continue;

      $page_url = isset($target['config']['page_url']) ? esc_url_raw($target['config']['page_url']) : '';
      if ($page_url !== '') {
        return $page_url;
      }
    }

    return '';
  }

  /**
   * Load a chatbot node's config from canvas JSON.
   *
   * @param int    $funnel_id
   * @param string $node_id
   * @return array|null
   */
  public static function get_chatbot_node_config($funnel_id, $node_id) {
    if (get_post_meta($funnel_id, 'pn_cm_funnel_active', true) === '0') {
      return null;
    }

    $canvas = get_post_meta($funnel_id, self::CANVAS_META_KEY, true);
    if (empty($canvas)) return null;

    $data = json_decode($canvas, true);
    if (empty($data) || empty($data['nodes'])) return null;

    foreach ($data['nodes'] as $node) {
      if (isset($node['id']) && (string) $node['id'] === (string) $node_id && isset($node['subtype']) && $node['subtype'] === 'chatbot') {
        return isset($node['config']) ? $node['config'] : [];
      }
    }

    return null;
  }

  /**
   * Get all funnels that contain chatbot nodes (for Gutenberg block).
   *
   * @return array
   */
  public static function get_funnels_with_chatbots() {
    // IDs only: the loop reads the canvas meta per funnel anyway; full
    // post objects would prime the post meta cache of every funnel.
    $funnels = get_posts([
      'post_type'      => 'pn_cm_funnel',
      'posts_per_page' => -1,
      'post_status'    => 'publish',
      'orderby'        => 'title',
      'order'          => 'ASC',
      'fields'         => 'ids',
    ]);

    $result = [];

    foreach ($funnels as $funnel_id) {
      $canvas = get_post_meta($funnel_id, self::CANVAS_META_KEY, true);
      if (empty($canvas)) continue;

      $data = json_decode($canvas, true);
      if (empty($data) || empty($data['nodes'])) continue;

      $chatbot_nodes = [];
      foreach ($data['nodes'] as $node) {
        if (isset($node['subtype']) && $node['subtype'] === 'chatbot') {
          $config = isset($node['config']) ? $node['config'] : [];
          $chatbot_nodes[] = [
            'nodeId' => isset($node['id']) ? $node['id'] : '',
            'label'  => isset($config['cb_header_title']) && $config['cb_header_title'] !== '' ? $config['cb_header_title'] : (isset($node['label']) ? $node['label'] : __('Chatbot', 'pn-customers-manager')),
          ];
        }
      }

      if (!empty($chatbot_nodes)) {
        $result[] = [
          'funnelId'     => $funnel_id,
          'funnelTitle'  => get_the_title($funnel_id),
          'chatbotNodes' => $chatbot_nodes,
        ];
      }
    }

    return $result;
  }
}
