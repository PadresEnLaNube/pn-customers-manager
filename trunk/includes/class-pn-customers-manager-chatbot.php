<?php
/**
 * Chatbot helper.
 *
 * Renders an AI chatbot widget defined in the Funnel Builder (shortcode + Gutenberg block),
 * handles AJAX message exchange with the configured AI provider.
 *
 * @since   1.3.0
 * @package pn-customers-manager
 */

class PN_CUSTOMERS_MANAGER_Chatbot {

  /**
   * Plugin slug.
   *
   * @var string
   */
  private $plugin_name;

  /**
   * Plugin version.
   *
   * @var string
   */
  private $version;

  public function __construct($plugin_name, $version) {
    $this->plugin_name = $plugin_name;
    $this->version     = $version;
  }

  /**
   * Register the Gutenberg block.
   */
  public function register_block() {
    if (!function_exists('register_block_type')) {
      return;
    }

    wp_register_script(
      'pn-customers-manager-chatbot-block',
      PN_CUSTOMERS_MANAGER_URL . 'assets/js/blocks/pn-customers-manager-chatbot.js',
      ['wp-blocks', 'wp-element', 'wp-i18n', 'wp-components', 'wp-block-editor', 'pn-customers-manager-block-preview'],
      $this->version,
      true
    );

    if (function_exists('wp_set_script_translations')) {
      wp_set_script_translations('pn-customers-manager-chatbot-block', 'pn-customers-manager');
    }

    wp_localize_script('pn-customers-manager-chatbot-block', 'pnCmChatbotBlock', [
      'funnels' => PN_CUSTOMERS_MANAGER_Funnel_Builder::get_funnels_with_chatbots(),
    ]);

    register_block_type('pn-customers-manager/chatbot', [
      'editor_script'   => 'pn-customers-manager-chatbot-block',
      'render_callback' => [__CLASS__, 'render_block'],
      'attributes'      => [
        'funnelId' => [
          'type'    => 'number',
          'default' => 0,
        ],
        'nodeId' => [
          'type'    => 'string',
          'default' => '',
        ],
      ],
    ]);
  }

  /**
   * Render callback for the Gutenberg block.
   *
   * @param array $attributes Block attributes.
   * @return string
   */
  public static function render_block($attributes = []) {
    $atts = [
      'funnel_id' => isset($attributes['funnelId']) ? $attributes['funnelId'] : 0,
      'node_id'   => isset($attributes['nodeId']) ? $attributes['nodeId'] : '',
    ];

    return self::render_chatbot($atts);
  }

  /**
   * Render the chatbot widget.
   *
   * @param array $atts Shortcode attributes.
   * @return string
   */
  public static function render_chatbot($atts = []) {
    $defaults = [
      'funnel_id' => 0,
      'node_id'   => '',
    ];

    $atts      = shortcode_atts($defaults, $atts, 'pn-customers-manager-chatbot');
    $funnel_id = absint($atts['funnel_id']);
    $node_id   = sanitize_text_field($atts['node_id']);

    if (empty($funnel_id) || empty($node_id)) {
      return '';
    }

    $config = PN_CUSTOMERS_MANAGER_Funnel_Builder::get_chatbot_node_config($funnel_id, $node_id);
    if (!$config) {
      return '';
    }

    // ── Access control ──
    $access_result = self::check_access($config);
    if ($access_result !== true) {
      if (is_string($access_result) && $access_result !== '') {
        return '<div class="pn-cm-chatbot-access-denied"><p>' . esc_html($access_result) . '</p></div>';
      }
      return '';
    }

    // ── Config values ──
    $display_mode   = isset($config['cb_display_mode']) && in_array($config['cb_display_mode'], ['bubble', 'inline', 'fullpage'], true) ? $config['cb_display_mode'] : 'bubble';
    $header_title   = isset($config['cb_header_title']) ? $config['cb_header_title'] : '';
    $header_subtitle = isset($config['cb_header_subtitle']) ? $config['cb_header_subtitle'] : '';
    $header_image_raw = isset($config['cb_header_image']) ? $config['cb_header_image'] : '';
    $header_image     = (!empty($header_image_raw) && is_numeric($header_image_raw)) ? (wp_get_attachment_url((int) $header_image_raw) ?: '') : $header_image_raw;
    $chat_icon_raw    = isset($config['cb_chat_icon']) ? $config['cb_chat_icon'] : '';
    $chat_icon        = (!empty($chat_icon_raw) && is_numeric($chat_icon_raw)) ? (wp_get_attachment_url((int) $chat_icon_raw) ?: '') : $chat_icon_raw;
    $primary_color  = isset($config['cb_primary_color']) && $config['cb_primary_color'] !== '' ? sanitize_hex_color($config['cb_primary_color']) : '#4f46e5';
    $placeholder    = isset($config['cb_input_placeholder']) && $config['cb_input_placeholder'] !== '' ? $config['cb_input_placeholder'] : __('Type a message...', 'pn-customers-manager');
    $welcome_msg    = isset($config['cb_welcome_message']) ? $config['cb_welcome_message'] : '';
    $error_msg      = isset($config['cb_error_fallback_message']) && $config['cb_error_fallback_message'] !== '' ? $config['cb_error_fallback_message'] : __('Sorry, something went wrong. Please try again.', 'pn-customers-manager');

    // Thinking states
    $thinking_raw   = isset($config['cb_thinking_states']) ? $config['cb_thinking_states'] : '';
    $thinking_states = array_filter(array_map('trim', explode("\n", $thinking_raw)));
    if (empty($thinking_states)) {
      $thinking_states = [
        __('Thinking...', 'pn-customers-manager'),
        __('Searching...', 'pn-customers-manager'),
        __('Analyzing...', 'pn-customers-manager'),
      ];
    }

    // Memory & limits
    $enable_memory  = !empty($config['cb_enable_memory']);
    $memory_window  = isset($config['cb_memory_window']) ? absint($config['cb_memory_window']) : 20;
    $enable_limits  = !empty($config['cb_enable_limits']);
    $max_messages   = isset($config['cb_max_messages']) ? absint($config['cb_max_messages']) : 50;
    $limit_msg      = isset($config['cb_limit_reached_message']) && $config['cb_limit_reached_message'] !== '' ? $config['cb_limit_reached_message'] : __('You have reached the message limit for this session.', 'pn-customers-manager');

    // Bubble-specific
    $bubble_position = isset($config['cb_bubble_position']) ? $config['cb_bubble_position'] : 'bottom-right';
    $bubble_icon_raw = isset($config['cb_bubble_icon']) ? $config['cb_bubble_icon'] : '';
    $bubble_icon     = (!empty($bubble_icon_raw) && is_numeric($bubble_icon_raw)) ? (wp_get_attachment_url((int) $bubble_icon_raw) ?: '') : $bubble_icon_raw;
    $bubble_size     = isset($config['cb_bubble_size']) && $config['cb_bubble_size'] !== '' ? absint($config['cb_bubble_size']) : 60;
    $bubble_color    = isset($config['cb_bubble_color']) && $config['cb_bubble_color'] !== '' ? sanitize_hex_color($config['cb_bubble_color']) : $primary_color;
    $popup_width     = isset($config['cb_popup_width']) && $config['cb_popup_width'] !== '' ? absint($config['cb_popup_width']) : 400;
    $popup_height    = isset($config['cb_popup_height']) && $config['cb_popup_height'] !== '' ? absint($config['cb_popup_height']) : 600;
    $auto_open       = !empty($config['cb_auto_open']);
    $auto_open_delay = isset($config['cb_auto_open_delay']) && $config['cb_auto_open_delay'] !== '' ? absint($config['cb_auto_open_delay']) : 3;

    // Inline / fullpage
    $inline_height   = isset($config['cb_inline_height']) && $config['cb_inline_height'] !== '' ? absint($config['cb_inline_height']) : 500;
    $fullpage_bg     = isset($config['cb_fullpage_bg']) && $config['cb_fullpage_bg'] !== '' ? sanitize_hex_color($config['cb_fullpage_bg']) : '#ffffff';

    $widget_id = 'pn-cm-chatbot-' . $funnel_id . '-' . esc_attr($node_id);
    $nonce     = wp_create_nonce('pn-customers-manager-nonce');
    $ajax_url  = admin_url('admin-ajax.php');

    // ── Enqueue assets (once) ──
    static $assets_enqueued = false;
    if (!$assets_enqueued) {
      wp_enqueue_style(
        'pn-customers-manager-chatbot',
        PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-chatbot.css',
        [],
        defined('PN_CUSTOMERS_MANAGER_VERSION') ? PN_CUSTOMERS_MANAGER_VERSION : '1.0.0',
        'all'
      );
      wp_enqueue_script(
        'pn-customers-manager-chatbot',
        PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-chatbot.js',
        [],
        defined('PN_CUSTOMERS_MANAGER_VERSION') ? PN_CUSTOMERS_MANAGER_VERSION : '1.0.0',
        true
      );
      wp_localize_script('pn-customers-manager-chatbot', 'pnCmChatbot', [
        'ajaxUrl' => $ajax_url,
        'nonce'   => $nonce,
        'i18n'    => [
          'send'             => __('Send', 'pn-customers-manager'),
          'close'            => __('Close', 'pn-customers-manager'),
          'connectionError'  => __('Connection error. Please try again.', 'pn-customers-manager'),
        ],
      ]);
      $assets_enqueued = true;
    }

    // ── Build data attributes ──
    $data_attrs = [
      'data-funnel-id'       => $funnel_id,
      'data-node-id'         => $node_id,
      'data-display-mode'    => $display_mode,
      'data-primary-color'   => $primary_color,
      'data-welcome-message' => $welcome_msg,
      'data-error-message'   => $error_msg,
      'data-placeholder'     => $placeholder,
      'data-thinking-states' => wp_json_encode($thinking_states),
      'data-enable-memory'   => $enable_memory ? '1' : '0',
      'data-memory-window'   => $memory_window,
      'data-enable-limits'   => $enable_limits ? '1' : '0',
      'data-max-messages'    => $max_messages,
      'data-limit-message'   => $limit_msg,
    ];

    if ($display_mode === 'bubble') {
      $data_attrs['data-bubble-position'] = $bubble_position;
      $data_attrs['data-bubble-size']     = $bubble_size;
      $data_attrs['data-bubble-color']    = $bubble_color;
      $data_attrs['data-popup-width']     = $popup_width;
      $data_attrs['data-popup-height']    = $popup_height;
      $data_attrs['data-auto-open']       = $auto_open ? '1' : '0';
      $data_attrs['data-auto-open-delay'] = $auto_open_delay;
    }

    if ($display_mode === 'inline') {
      $data_attrs['data-inline-height'] = $inline_height;
    }

    if ($display_mode === 'fullpage') {
      $data_attrs['data-fullpage-bg'] = $fullpage_bg;
    }

    $data_str = '';
    foreach ($data_attrs as $key => $val) {
      $data_str .= ' ' . esc_attr($key) . '="' . esc_attr($val) . '"';
    }

    // ── Render HTML ──
    ob_start();
    ?>
    <div id="<?php echo esc_attr($widget_id); ?>" class="pn-cm-chatbot pn-cm-chatbot--<?php echo esc_attr($display_mode); ?>"<?php echo $data_str; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped above ?>>

      <?php if ($display_mode === 'bubble'): ?>
        <button type="button" class="pn-cm-chatbot-bubble" aria-label="<?php echo esc_attr__('Open chat', 'pn-customers-manager'); ?>" style="--pn-cm-cb-bubble-size:<?php echo esc_attr($bubble_size); ?>px;--pn-cm-cb-bubble-color:<?php echo esc_attr($bubble_color); ?>">
          <?php if (!empty($bubble_icon)): ?>
            <img src="<?php echo esc_url($bubble_icon); ?>" alt="" class="pn-cm-chatbot-bubble-img" />
          <?php else: ?>
            <svg class="pn-cm-chatbot-bubble-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          <?php endif; ?>
        </button>
      <?php endif; ?>

      <div class="pn-cm-chatbot-container"<?php if ($display_mode === 'bubble'): ?> style="--pn-cm-cb-popup-w:<?php echo esc_attr($popup_width); ?>px;--pn-cm-cb-popup-h:<?php echo esc_attr($popup_height); ?>px"<?php endif; ?><?php if ($display_mode === 'inline'): ?> style="height:<?php echo esc_attr($inline_height); ?>px"<?php endif; ?><?php if ($display_mode === 'fullpage'): ?> style="--pn-cm-cb-fullpage-bg:<?php echo esc_attr($fullpage_bg); ?>"<?php endif; ?>>

        <div class="pn-cm-chatbot-header" style="--pn-cm-cb-primary:<?php echo esc_attr($primary_color); ?>">
          <?php if (!empty($header_image)): ?>
            <img src="<?php echo esc_url($header_image); ?>" alt="" class="pn-cm-chatbot-header-img" />
          <?php elseif (!empty($chat_icon)): ?>
            <img src="<?php echo esc_url($chat_icon); ?>" alt="" class="pn-cm-chatbot-header-img" />
          <?php endif; ?>
          <div class="pn-cm-chatbot-header-text">
            <?php if (!empty($header_title)): ?>
              <div class="pn-cm-chatbot-header-title"><?php echo esc_html($header_title); ?></div>
            <?php endif; ?>
            <?php if (!empty($header_subtitle)): ?>
              <div class="pn-cm-chatbot-header-subtitle"><?php echo esc_html($header_subtitle); ?></div>
            <?php endif; ?>
          </div>
          <?php if ($display_mode === 'bubble'): ?>
            <button type="button" class="pn-cm-chatbot-close" aria-label="<?php echo esc_attr__('Close', 'pn-customers-manager'); ?>">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
          <?php endif; ?>
        </div>

        <div class="pn-cm-chatbot-messages"></div>

        <div class="pn-cm-chatbot-input-bar">
          <input type="text" class="pn-cm-chatbot-input" placeholder="<?php echo esc_attr($placeholder); ?>" autocomplete="off" />
          <button type="button" class="pn-cm-chatbot-send" aria-label="<?php echo esc_attr__('Send', 'pn-customers-manager'); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
          </button>
        </div>

      </div>
    </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Check access control for the chatbot.
   *
   * @param array $config Node config.
   * @return true|string True if allowed, or the denied message string (empty string = hide completely).
   */
  private static function check_access($config) {
    // Administrators always have access.
    if (current_user_can('manage_options')) {
      return true;
    }

    $mode = isset($config['cb_access_mode']) ? $config['cb_access_mode'] : 'everyone';

    switch ($mode) {
      case 'everyone':
        return true;

      case 'logged_in':
        if (is_user_logged_in()) {
          return true;
        }
        return isset($config['cb_access_denied_logged_in']) ? $config['cb_access_denied_logged_in'] : '';

      case 'roles':
        if (!is_user_logged_in()) {
          return isset($config['cb_access_denied_roles']) ? $config['cb_access_denied_roles'] : '';
        }
        $allowed_roles = isset($config['cb_access_roles']) ? (array) $config['cb_access_roles'] : [];
        $user = wp_get_current_user();
        if (!empty(array_intersect($allowed_roles, $user->roles))) {
          return true;
        }
        return isset($config['cb_access_denied_roles']) ? $config['cb_access_denied_roles'] : '';

      case 'users':
        if (!is_user_logged_in()) {
          return isset($config['cb_access_denied_users']) ? $config['cb_access_denied_users'] : '';
        }
        $allowed_users = isset($config['cb_access_users']) ? (array) $config['cb_access_users'] : [];
        if (in_array((string) get_current_user_id(), array_map('strval', $allowed_users), true)) {
          return true;
        }
        return isset($config['cb_access_denied_users']) ? $config['cb_access_denied_users'] : '';

      case 'woo_customers':
        if (!is_user_logged_in() || !class_exists('WooCommerce')) {
          return isset($config['cb_access_denied_woo_customers']) ? $config['cb_access_denied_woo_customers'] : '';
        }
        $customer_orders = wc_get_orders([
          'customer_id' => get_current_user_id(),
          'status'      => ['wc-completed', 'wc-processing'],
          'limit'       => 1,
          'return'       => 'ids',
        ]);
        if (!empty($customer_orders)) {
          return true;
        }
        return isset($config['cb_access_denied_woo_customers']) ? $config['cb_access_denied_woo_customers'] : '';

      case 'woo_product':
        if (!is_user_logged_in() || !class_exists('WooCommerce')) {
          return isset($config['cb_access_denied_woo_product']) ? $config['cb_access_denied_woo_product'] : '';
        }
        $required_products = isset($config['cb_access_woo_products']) ? (array) $config['cb_access_woo_products'] : [];
        if (empty($required_products)) {
          return true;
        }
        $customer_orders = wc_get_orders([
          'customer_id' => get_current_user_id(),
          'status'      => ['wc-completed', 'wc-processing'],
          'limit'       => -1,
          'return'       => 'ids',
        ]);
        foreach ($customer_orders as $order_id) {
          $order = wc_get_order($order_id);
          if (!$order) continue;
          foreach ($order->get_items() as $item) {
            if (in_array((string) $item->get_product_id(), array_map('strval', $required_products), true)) {
              return true;
            }
          }
        }
        return isset($config['cb_access_denied_woo_product']) ? $config['cb_access_denied_woo_product'] : '';

      case 'woo_category':
        if (!is_user_logged_in() || !class_exists('WooCommerce')) {
          return isset($config['cb_access_denied_woo_category']) ? $config['cb_access_denied_woo_category'] : '';
        }
        $required_cats = isset($config['cb_access_woo_categories']) ? (array) $config['cb_access_woo_categories'] : [];
        if (empty($required_cats)) {
          return true;
        }
        $customer_orders = wc_get_orders([
          'customer_id' => get_current_user_id(),
          'status'      => ['wc-completed', 'wc-processing'],
          'limit'       => -1,
          'return'       => 'ids',
        ]);
        foreach ($customer_orders as $order_id) {
          $order = wc_get_order($order_id);
          if (!$order) continue;
          foreach ($order->get_items() as $item) {
            $product_cats = wp_get_post_terms($item->get_product_id(), 'product_cat', ['fields' => 'ids']);
            if (!is_wp_error($product_cats) && !empty(array_intersect(array_map('strval', $required_cats), array_map('strval', $product_cats)))) {
              return true;
            }
          }
        }
        return isset($config['cb_access_denied_woo_category']) ? $config['cb_access_denied_woo_category'] : '';

      default:
        return true;
    }
  }

  /**
   * AJAX handler for chatbot messages.
   */
  public static function handle_message() {
    // Nonce is already verified by the nopriv AJAX router.

    $funnel_id  = isset($_POST['funnel_id']) ? absint($_POST['funnel_id']) : 0;
    $node_id    = isset($_POST['node_id']) ? sanitize_text_field(wp_unslash($_POST['node_id'])) : '';
    $message    = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
    $history    = isset($_POST['history']) ? sanitize_textarea_field(wp_unslash($_POST['history'])) : '[]';
    $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';

    if (empty($funnel_id) || empty($node_id) || $message === '') {
      wp_send_json_error(['message' => esc_html__('Invalid request.', 'pn-customers-manager')]);
    }

    if (strlen($message) > 4000) {
      wp_send_json_error(['message' => esc_html__('Message too long.', 'pn-customers-manager')]);
    }

    // Rate limiting: 30 messages per 5 minutes per IP+funnel. The
    // session ID is visitor-controlled, so it must not be part of the
    // key (rotating it would bypass the limit and burn AI quota).
    $rate_key = 'pn_cm_cb_rate_' . md5($funnel_id . '|' . self::get_client_ip());
    $rate_count = (int) get_transient($rate_key);
    if ($rate_count >= 30) {
      wp_send_json_error(['message' => esc_html__('Too many messages. Please wait a moment.', 'pn-customers-manager')]);
    }
    set_transient($rate_key, $rate_count + 1, 5 * MINUTE_IN_SECONDS);

    // Load config.
    $config = PN_CUSTOMERS_MANAGER_Funnel_Builder::get_chatbot_node_config($funnel_id, $node_id);
    if (!$config) {
      wp_send_json_error(['message' => esc_html__('Chatbot not found.', 'pn-customers-manager')]);
    }

    // Check access server-side.
    $access = self::check_access($config);
    if ($access !== true) {
      wp_send_json_error(['message' => esc_html__('Access denied.', 'pn-customers-manager')]);
    }

    // Message limits.
    $enable_limits = !empty($config['cb_enable_limits']);
    $max_messages  = isset($config['cb_max_messages']) ? absint($config['cb_max_messages']) : 50;
    $history_arr   = json_decode($history, true);
    if (!is_array($history_arr)) {
      $history_arr = [];
    }

    if ($enable_limits) {
      $user_msg_count = 0;
      foreach ($history_arr as $msg) {
        if (isset($msg['role']) && $msg['role'] === 'user') {
          $user_msg_count++;
        }
      }
      if ($user_msg_count >= $max_messages) {
        $limit_msg = isset($config['cb_limit_reached_message']) && $config['cb_limit_reached_message'] !== '' ? $config['cb_limit_reached_message'] : __('You have reached the message limit for this session.', 'pn-customers-manager');
        wp_send_json_error(['message' => $limit_msg]);
      }
    }

    // ── Build system prompt ──
    $system_parts = [];

    // Date and time.
    $tz  = wp_timezone();
    $now = new DateTimeImmutable('now', $tz);
    $system_parts[] = 'Current date and time: ' . wp_date('l, j F Y, H:i', null, $tz) . ' (' . wp_timezone_string() . ').';

    // Web formatting rules.
    $system_parts[] = "FORMAT RULES:\n- Use Markdown for formatting: **bold**, *italic*, [link text](url), `code`.\n- Use bullet points (- ) for lists.\n- Keep answers concise and well-structured.\n- Use line breaks to separate paragraphs.";

    // Custom system prompt.
    if (!empty($config['cb_system_prompt'])) {
      $system_parts[] = $config['cb_system_prompt'];
    }

    // Personality.
    if (!empty($config['cb_assistant_personality'])) {
      $system_parts[] = "PERSONALITY AND TONE:\n" . $config['cb_assistant_personality'];
    }

    // Company info.
    if (!empty($config['cb_company_info'])) {
      $system_parts[] = "COMPANY INFORMATION:\n" . $config['cb_company_info'];
    }

    // Knowledge base.
    if (!empty($config['cb_knowledge_base'])) {
      $system_parts[] = "KNOWLEDGE BASE:\n" . $config['cb_knowledge_base'];
    }

    // Auto-content: WooCommerce products.
    if (!empty($config['cb_include_woo']) && class_exists('WooCommerce')) {
      $woo_args = [
        'post_type'      => 'product',
        'posts_per_page' => 100,
        'post_status'    => 'publish',
        'orderby'        => 'title',
        'order'          => 'ASC',
      ];

      // Filter by categories if set.
      if (!empty($config['cb_include_woo_categories'])) {
        $woo_args['tax_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
          [
            'taxonomy' => 'product_cat',
            'field'    => 'term_id',
            'terms'    => array_map('absint', (array) $config['cb_include_woo_categories']),
          ],
        ];
      }

      $products = get_posts($woo_args);
      if (!empty($products)) {
        $product_lines = [];
        foreach ($products as $p) {
          $wc_product = wc_get_product($p->ID);
          if (!$wc_product) continue;
          $line = '- ' . $wc_product->get_name() . ': ' . wp_strip_all_tags($wc_product->get_short_description());
          $price = $wc_product->get_price();
          if ($price !== '' && $price !== null) {
            $line .= ' | ' . strip_tags(wc_price($price)); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- wc_price returns safe HTML
          }
          $permalink = get_permalink($p->ID);
          if ($permalink) {
            $line .= ' | ' . $permalink;
          }

          // Include variations if enabled.
          if (!empty($config['cb_include_woo_variations']) && $wc_product->is_type('variable')) {
            $variations = $wc_product->get_available_variations();
            foreach ($variations as $var) {
              $var_attrs = [];
              foreach ($var['attributes'] as $attr_key => $attr_val) {
                $var_attrs[] = str_replace('attribute_', '', $attr_key) . ': ' . $attr_val;
              }
              $line .= "\n  - Variation: " . implode(', ', $var_attrs);
              if (!empty($var['display_price'])) {
                $line .= ' | ' . strip_tags(wc_price($var['display_price'])); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
              }
            }
          }

          // Include images if enabled.
          if (!empty($config['cb_include_woo_images'])) {
            $image_url = wp_get_attachment_url($wc_product->get_image_id());
            if ($image_url) {
              $line .= ' | Image: ' . $image_url;
            }
          }

          $product_lines[] = $line;
        }
        if (!empty($product_lines)) {
          $system_parts[] = "AVAILABLE PRODUCTS:\n" . implode("\n", $product_lines);
        }
      }
    }

    // Auto-content: Blog posts.
    if (!empty($config['cb_include_posts'])) {
      $posts = get_posts([
        'post_type'      => 'post',
        'posts_per_page' => 50,
        'post_status'    => 'publish',
        'orderby'        => 'date',
        'order'          => 'DESC',
      ]);
      if (!empty($posts)) {
        $post_lines = [];
        foreach ($posts as $p) {
          $post_lines[] = '- ' . $p->post_title . ': ' . wp_trim_words($p->post_content, 30, '...') . ' | ' . get_permalink($p->ID);
        }
        $system_parts[] = "BLOG POSTS:\n" . implode("\n", $post_lines);
      }
    }

    // Auto-content: Pages.
    if (!empty($config['cb_include_pages'])) {
      $pages = get_posts([
        'post_type'      => 'page',
        'posts_per_page' => 50,
        'post_status'    => 'publish',
        'orderby'        => 'title',
        'order'          => 'ASC',
      ]);
      if (!empty($pages)) {
        $page_lines = [];
        foreach ($pages as $p) {
          $page_lines[] = '- ' . $p->post_title . ': ' . wp_trim_words($p->post_content, 30, '...') . ' | ' . get_permalink($p->ID);
        }
        $system_parts[] = "WEBSITE PAGES:\n" . implode("\n", $page_lines);
      }
    }

    // Web search capability.
    if (!empty($config['cb_web_search'])) {
      $system_parts[] = "WEB SEARCH:\nYou have access to a web_search tool. Use it when the user asks about current events, real-time data, or information you are not confident about. Do not guess — search instead. After receiving search results, synthesize the information into a helpful answer and cite sources when relevant.";
    }

    $system_prompt = implode("\n\n", $system_parts);

    // ── Build messages array ──
    $enable_memory = !empty($config['cb_enable_memory']);
    $memory_window = isset($config['cb_memory_window']) ? absint($config['cb_memory_window']) : 20;

    $messages = [];
    $messages[] = ['role' => 'system', 'content' => $system_prompt];

    // Add history (trimmed by memory window).
    if ($enable_memory && !empty($history_arr)) {
      $history_trimmed = $memory_window > 0 ? array_slice($history_arr, -$memory_window) : $history_arr;
      foreach ($history_trimmed as $msg) {
        if (isset($msg['role']) && in_array($msg['role'], ['user', 'assistant'], true) && isset($msg['content'])) {
          $messages[] = [
            'role'    => $msg['role'],
            'content' => mb_substr($msg['content'], 0, 2000),
          ];
        }
      }
    }

    // Add current user message.
    $messages[] = ['role' => 'user', 'content' => mb_substr($message, 0, 2000)];

    // ── Call AI provider ──
    $model       = isset($config['cb_ai_model']) && $config['cb_ai_model'] !== '' ? $config['cb_ai_model'] : 'gpt-4o-mini';
    $temperature = isset($config['cb_temperature']) && $config['cb_temperature'] !== '' ? (float) $config['cb_temperature'] : 0.7;
    $max_tokens  = isset($config['cb_max_tokens']) && $config['cb_max_tokens'] !== '' ? absint($config['cb_max_tokens']) : 1000;
    $web_search  = !empty($config['cb_web_search']);

    $tools = $web_search ? self::get_web_search_tool_definition() : [];
    $reply = self::call_ai($messages, $model, $temperature, $max_tokens, $tools);

    // Handle tool call loop (web search).
    if ($web_search && is_array($reply) && !empty($reply['tool_calls'])) {
      $tool_results = self::execute_tool_calls($reply['tool_calls']);

      // Append assistant message with tool calls.
      $messages[] = $reply['full_message'];

      // Append tool results.
      foreach ($tool_results as $tr) {
        $messages[] = $tr;
      }

      // Second call without tools to get the final answer.
      $reply = self::call_ai($messages, $model, $temperature, $max_tokens);
    }

    if ($reply === false || is_array($reply)) {
      $error_fallback = isset($config['cb_error_fallback_message']) && $config['cb_error_fallback_message'] !== '' ? $config['cb_error_fallback_message'] : __('Sorry, something went wrong. Please try again.', 'pn-customers-manager');
      wp_send_json_error(['message' => $error_fallback]);
    }

    // Persist conversation server-side.
    $source_url   = isset($_POST['source_url']) ? esc_url_raw(wp_unslash($_POST['source_url'])) : '';
    $source_title = isset($_POST['source_title']) ? sanitize_text_field(wp_unslash($_POST['source_title'])) : '';

    // Build the full conversation history including this exchange.
    $save_history = $history_arr;
    $save_history[] = ['role' => 'user', 'content' => $message, 'timestamp' => gmdate('Y-m-d H:i:s')];
    $save_history[] = ['role' => 'assistant', 'content' => $reply, 'timestamp' => gmdate('Y-m-d H:i:s')];

    self::save_conversation($funnel_id, $node_id, $session_id, $save_history, $source_url, $source_title);

    wp_send_json_success(['message' => $reply]);
  }

  /**
   * Call the AI provider API.
   *
   * @param array  $messages     Messages array.
   * @param string $model        Model identifier.
   * @param float  $temperature  Temperature.
   * @param int    $max_tokens   Max tokens.
   * @param array  $tools        Optional tools definitions.
   * @return string|array|false Response content, tool call array, or false on failure.
   */
  private static function call_ai($messages, $model, $temperature, $max_tokens, $tools = []) {
    if (!class_exists('PN_CUSTOMERS_MANAGER_WhatsApp_AI')) {
      return false;
    }

    $provider = PN_CUSTOMERS_MANAGER_WhatsApp_AI::resolve_provider_for_model($model);
    $api_key  = get_option($provider['key_option'], '');

    if (empty($api_key)) {
      return false;
    }

    $body_params = [
      'model'      => $model,
      'messages'   => $messages,
      'max_tokens' => $max_tokens,
    ];

    // DeepSeek R1 (deepseek-reasoner) does not support the temperature parameter.
    if ($model !== 'deepseek-reasoner') {
      $body_params['temperature'] = $temperature;
    }

    if (!empty($tools)) {
      $body_params['tools']       = $tools;
      $body_params['tool_choice'] = 'auto';
    }

    $response = wp_remote_post($provider['url'], [
      'timeout' => 60,
      'headers' => [
        'Content-Type'  => 'application/json',
        'Authorization' => 'Bearer ' . $api_key,
      ],
      'body' => wp_json_encode($body_params),
    ]);

    if (is_wp_error($response)) {
      return false;
    }

    $body_raw = wp_remote_retrieve_body($response);
    $body     = json_decode($body_raw, true);

    $msg = isset($body['choices'][0]['message']) ? $body['choices'][0]['message'] : null;
    if (!$msg) {
      return false;
    }

    // Check for tool calls.
    if (!empty($msg['tool_calls'])) {
      return [
        'tool_calls'   => $msg['tool_calls'],
        'full_message' => $msg,
      ];
    }

    $content = isset($msg['content']) ? $msg['content'] : null;

    // DeepSeek R1 may return reasoning_content.
    if (empty($content) && !empty($msg['reasoning_content'])) {
      $content = $msg['reasoning_content'];
    }

    if (!empty($content)) {
      return $content;
    }

    return false;
  }

  /**
   * Get the tool definition for web search (OpenAI function calling format).
   *
   * @return array
   */
  private static function get_web_search_tool_definition() {
    return [
      [
        'type'     => 'function',
        'function' => [
          'name'        => 'web_search',
          'description' => 'Search the internet for current information. Use this when the user asks about something you do not know or when up-to-date information is needed.',
          'parameters'  => [
            'type'       => 'object',
            'properties' => [
              'query' => [
                'type'        => 'string',
                'description' => 'The search query.',
              ],
            ],
            'required' => ['query'],
          ],
        ],
      ],
    ];
  }

  /**
   * Execute tool calls returned by the AI model.
   *
   * @param array $tool_calls Tool calls from the model response.
   * @return array Messages with tool results.
   */
  private static function execute_tool_calls($tool_calls) {
    $results = [];

    foreach ($tool_calls as $tc) {
      $fn_name = isset($tc['function']['name']) ? $tc['function']['name'] : '';
      $args    = isset($tc['function']['arguments']) ? json_decode($tc['function']['arguments'], true) : [];
      $call_id = isset($tc['id']) ? $tc['id'] : '';

      $output = '';

      if ($fn_name === 'web_search' && !empty($args['query'])) {
        $output = self::perform_web_search($args['query']);
      } else {
        $output = 'Unknown tool.';
      }

      $results[] = [
        'role'         => 'tool',
        'tool_call_id' => $call_id,
        'content'      => $output,
      ];
    }

    return $results;
  }

  /**
   * Perform a web search and return a text summary of results.
   *
   * Uses the WordPress.org search-compatible approach via DuckDuckGo lite HTML.
   *
   * @param string $query Search query.
   * @return string Formatted search results.
   */
  private static function perform_web_search($query) {
    $url = 'https://html.duckduckgo.com/html/?q=' . rawurlencode($query);

    $response = wp_remote_get($url, [
      'timeout'    => 15,
      'user-agent' => 'Mozilla/5.0 (compatible; PNCustomersManager/1.0)',
      'headers'    => [
        'Accept'          => 'text/html',
        'Accept-Language'  => 'en-US,en;q=0.9',
      ],
    ]);

    if (is_wp_error($response)) {
      return 'Web search failed: ' . $response->get_error_message();
    }

    $html = wp_remote_retrieve_body($response);
    if (empty($html)) {
      return 'No search results found.';
    }

    // Parse DuckDuckGo lite results.
    $results = [];

    // Match result blocks: title + snippet + URL.
    if (preg_match_all('/<a[^>]+class="result__a"[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/si', $html, $title_matches, PREG_SET_ORDER)) {
      $snippets = [];
      if (preg_match_all('/<a[^>]+class="result__snippet"[^>]*>(.*?)<\/a>/si', $html, $snippet_matches)) {
        $snippets = $snippet_matches[1];
      }

      $count = min(count($title_matches), 5);
      for ($i = 0; $i < $count; $i++) {
        $title   = wp_strip_all_tags($title_matches[$i][2]);
        $url_raw = $title_matches[$i][1];
        $snippet = isset($snippets[$i]) ? wp_strip_all_tags($snippets[$i]) : '';

        // DuckDuckGo wraps URLs in a redirect — extract the actual URL.
        if (preg_match('/uddg=([^&]+)/', $url_raw, $url_match)) {
          $url_raw = rawurldecode($url_match[1]);
        }

        $result_line = ($i + 1) . '. ' . $title;
        if ($snippet) {
          $result_line .= "\n   " . $snippet;
        }
        $result_line .= "\n   URL: " . $url_raw;
        $results[] = $result_line;
      }
    }

    if (empty($results)) {
      return 'No relevant search results found for: ' . $query;
    }

    return "Web search results for \"" . $query . "\":\n\n" . implode("\n\n", $results);
  }

  /**
   * Get client IP address.
   *
   * @return string
   */
  private static function get_client_ip() {
    $ip = '';
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
      $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_CLIENT_IP']));
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
      $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
      $ip = explode(',', $ip);
      $ip = trim($ip[0]);
    } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
      $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
    }
    return $ip;
  }

  /* ================================================================
   *  Server-side conversation persistence
   * ================================================================ */

  /**
   * Save (upsert) a chatbot conversation.
   *
   * @param int    $funnel_id   Funnel post ID.
   * @param string $node_id     Node identifier.
   * @param string $session_id  Client session UUID.
   * @param array  $messages    Full conversation messages array.
   * @param string $source_url  Page URL where the chatbot is embedded.
   * @param string $source_title Page title.
   */
  private static function save_conversation($funnel_id, $node_id, $session_id, $messages, $source_url = '', $source_title = '') {
    global $wpdb;

    if (empty($session_id) || empty($funnel_id) || empty($node_id)) {
      return;
    }

    $table = $wpdb->prefix . 'pn_cm_chatbot_conversations';
    $now   = gmdate('Y-m-d H:i:s');

    $user_msg_count = 0;
    foreach ($messages as $msg) {
      if (isset($msg['role']) && $msg['role'] === 'user') {
        $user_msg_count++;
      }
    }

    $user_id = get_current_user_id();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $existing = $wpdb->get_var($wpdb->prepare(
      "SELECT id FROM {$table} WHERE session_id = %s AND funnel_id = %d AND node_id = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
      $session_id,
      $funnel_id,
      $node_id
    ));

    if ($existing) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
      $wpdb->update(
        $table,
        [
          'messages'      => wp_json_encode($messages),
          'message_count' => $user_msg_count,
          'user_id'       => $user_id ? $user_id : null,
          'source_url'    => $source_url,
          'source_title'  => $source_title,
          'updated_at'    => $now,
        ],
        ['id' => $existing],
        ['%s', '%d', '%d', '%s', '%s', '%s'],
        ['%d']
      );
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
      $wpdb->insert(
        $table,
        [
          'funnel_id'     => $funnel_id,
          'node_id'       => $node_id,
          'session_id'    => $session_id,
          'user_id'       => $user_id ? $user_id : null,
          'source_url'    => $source_url,
          'source_title'  => $source_title,
          'messages'      => wp_json_encode($messages),
          'message_count' => $user_msg_count,
          'status'        => 'active',
          'created_at'    => $now,
          'updated_at'    => $now,
        ],
        ['%d', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s']
      );
    }
  }

  /* ================================================================
   *  Admin AJAX: get conversations list (paginated)
   * ================================================================ */

  /**
   * Get paginated conversations for a funnel/node.
   *
   * Called via AJAX from the funnel builder conversations popup.
   */
  public static function ajax_get_conversations() {
    global $wpdb;

    $funnel_id = isset($_POST['funnel_id']) ? absint($_POST['funnel_id']) : 0;
    $node_id   = isset($_POST['node_id']) ? sanitize_text_field(wp_unslash($_POST['node_id'])) : '';
    $page      = isset($_POST['page']) ? max(1, absint($_POST['page'])) : 1;
    $per_page  = isset($_POST['per_page']) ? min(100, max(1, absint($_POST['per_page']))) : 20;
    $status    = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : '';
    $search    = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';

    $table  = $wpdb->prefix . 'pn_cm_chatbot_conversations';
    $where  = 'WHERE 1=1';
    $params = [];

    if ($funnel_id) {
      $where .= ' AND funnel_id = %d';
      $params[] = $funnel_id;
    }
    if ($node_id !== '') {
      $where .= ' AND node_id = %s';
      $params[] = $node_id;
    }
    if ($status !== '') {
      $where .= ' AND status = %s';
      $params[] = $status;
    }
    if ($search !== '') {
      $like = '%' . $wpdb->esc_like($search) . '%';
      $where .= ' AND (session_id LIKE %s OR source_title LIKE %s OR source_url LIKE %s)';
      $params[] = $like;
      $params[] = $like;
      $params[] = $like;
    }

    $offset = ($page - 1) * $per_page;

    // Count total.
    $count_sql = "SELECT COUNT(*) FROM {$table} {$where}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if (!empty($params)) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $total = (int) $wpdb->get_var($wpdb->prepare($count_sql, $params));
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $total = (int) $wpdb->get_var($count_sql);
    }

    // Fetch rows.
    $sql = "SELECT id, funnel_id, node_id, session_id, user_id, source_url, source_title, message_count, status, created_at, updated_at FROM {$table} {$where} ORDER BY updated_at DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $params[] = $per_page;
    $params[] = $offset;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
    $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);

    // Add display names for users.
    foreach ($rows as &$row) {
      $row['user_name'] = '';
      if (!empty($row['user_id'])) {
        $user = get_userdata((int) $row['user_id']);
        if ($user) {
          $row['user_name'] = $user->display_name;
        }
      }
    }
    unset($row);

    echo wp_json_encode([
      'error_key'     => '',
      'conversations' => $rows,
      'total'         => $total,
      'page'          => $page,
      'per_page'      => $per_page,
      'total_pages'   => ceil($total / $per_page),
    ]);
    exit;
  }

  /* ================================================================
   *  Admin AJAX: get single conversation detail
   * ================================================================ */

  /**
   * Get a single conversation with decoded messages.
   */
  public static function ajax_get_conversation_detail() {
    global $wpdb;

    $conversation_id = isset($_POST['conversation_id']) ? absint($_POST['conversation_id']) : 0;
    if (!$conversation_id) {
      echo wp_json_encode(['error_key' => 'missing_id', 'error_content' => esc_html__('Missing conversation ID.', 'pn-customers-manager')]);
      exit;
    }

    $table = $wpdb->prefix . 'pn_cm_chatbot_conversations';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $conversation_id), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    if (!$row) {
      echo wp_json_encode(['error_key' => 'not_found', 'error_content' => esc_html__('Conversation not found.', 'pn-customers-manager')]);
      exit;
    }

    $row['messages'] = json_decode($row['messages'], true);
    if (!is_array($row['messages'])) {
      $row['messages'] = [];
    }

    $row['user_name'] = '';
    if (!empty($row['user_id'])) {
      $user = get_userdata((int) $row['user_id']);
      if ($user) {
        $row['user_name'] = $user->display_name;
      }
    }

    $row['funnel_title'] = get_the_title((int) $row['funnel_id']);

    echo wp_json_encode(['error_key' => '', 'conversation' => $row]);
    exit;
  }

  /* ================================================================
   *  Admin AJAX: statistics
   * ================================================================ */

  /**
   * Get chatbot conversation statistics for charts and KPIs.
   */
  public static function ajax_get_statistics() {
    global $wpdb;

    $funnel_id = isset($_POST['funnel_id']) ? absint($_POST['funnel_id']) : 0;
    $node_id   = isset($_POST['node_id']) ? sanitize_text_field(wp_unslash($_POST['node_id'])) : '';
    $date_from = isset($_POST['date_from']) ? sanitize_text_field(wp_unslash($_POST['date_from'])) : '';
    $date_to   = isset($_POST['date_to']) ? sanitize_text_field(wp_unslash($_POST['date_to'])) : '';

    $table  = $wpdb->prefix . 'pn_cm_chatbot_conversations';
    $where  = 'WHERE 1=1';
    $params = [];

    if ($funnel_id) {
      $where .= ' AND funnel_id = %d';
      $params[] = $funnel_id;
    }
    if ($node_id !== '') {
      $where .= ' AND node_id = %s';
      $params[] = $node_id;
    }
    if ($date_from !== '') {
      $where .= ' AND created_at >= %s';
      $params[] = $date_from . ' 00:00:00';
    }
    if ($date_to !== '') {
      $where .= ' AND created_at <= %s';
      $params[] = $date_to . ' 23:59:59';
    }

    // KPIs.
    $kpi_sql = "SELECT COUNT(*) AS total, SUM(message_count) AS total_messages, AVG(message_count) AS avg_messages, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count FROM {$table} {$where}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if (!empty($params)) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $kpi = $wpdb->get_row($wpdb->prepare($kpi_sql, $params), ARRAY_A);
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $kpi = $wpdb->get_row($kpi_sql, ARRAY_A);
    }

    // Conversations per day.
    $daily_sql = "SELECT DATE(created_at) AS day, COUNT(*) AS count FROM {$table} {$where} GROUP BY DATE(created_at) ORDER BY day ASC"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if (!empty($params)) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $daily = $wpdb->get_results($wpdb->prepare($daily_sql, $params), ARRAY_A);
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $daily = $wpdb->get_results($daily_sql, ARRAY_A);
    }

    // Messages per day (sum of message_count * 2 to include assistant replies roughly).
    $msg_daily_sql = "SELECT DATE(updated_at) AS day, SUM(message_count) AS count FROM {$table} {$where} GROUP BY DATE(updated_at) ORDER BY day ASC"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if (!empty($params)) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $msg_daily = $wpdb->get_results($wpdb->prepare($msg_daily_sql, $params), ARRAY_A);
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $msg_daily = $wpdb->get_results($msg_daily_sql, ARRAY_A);
    }

    // Top sources.
    $src_sql = "SELECT source_title, source_url, COUNT(*) AS count FROM {$table} {$where} AND source_title != '' GROUP BY source_title, source_url ORDER BY count DESC LIMIT 10"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if (!empty($params)) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $top_sources = $wpdb->get_results($wpdb->prepare($src_sql, $params), ARRAY_A);
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $top_sources = $wpdb->get_results($src_sql, ARRAY_A);
    }

    // Conversations by status.
    $status_sql = "SELECT status, COUNT(*) AS count FROM {$table} {$where} GROUP BY status"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if (!empty($params)) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $by_status = $wpdb->get_results($wpdb->prepare($status_sql, $params), ARRAY_A);
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $by_status = $wpdb->get_results($status_sql, ARRAY_A);
    }

    echo wp_json_encode([
      'error_key' => '',
      'kpi'       => [
        'total'             => (int) ($kpi['total'] ?? 0),
        'active'            => (int) ($kpi['active_count'] ?? 0),
        'received'          => (int) ($kpi['total_messages'] ?? 0),
        'sent'              => (int) ($kpi['total_messages'] ?? 0),
        'unique_contacts'   => (int) ($kpi['total'] ?? 0),
        'avg_msgs_per_conv' => round((float) ($kpi['avg_messages'] ?? 0), 1),
        'avg_response_time' => '-',
        'total_messages'    => (int) ($kpi['total_messages'] ?? 0),
        'avg_messages'      => round((float) ($kpi['avg_messages'] ?? 0), 1),
      ],
      'charts'    => [
        'messages_day' => [
          'labels' => array_column($daily, 'day'),
          'values' => array_map('intval', array_column($daily, 'count')),
        ],
        'messages_hour' => [
          'labels' => array_map('strval', range(0, 23)),
          'values' => array_fill(0, 24, 0),
        ],
        'by_status' => [
          'labels' => array_column($by_status, 'status'),
          'values' => array_map('intval', array_column($by_status, 'count')),
        ],
        'top_contacts' => [
          'labels' => array_column($top_sources, 'source_title'),
          'values' => array_map('intval', array_column($top_sources, 'count')),
        ],
        'by_funnel' => [
          'labels' => [],
          'values' => [],
        ],
      ],
    ]);
    exit;
  }

  /* ================================================================
   *  Admin AJAX: delete conversation
   * ================================================================ */

  /**
   * Delete a single conversation.
   */
  public static function ajax_delete_conversation() {
    global $wpdb;

    $conversation_id = isset($_POST['conversation_id']) ? absint($_POST['conversation_id']) : 0;
    if (!$conversation_id) {
      echo wp_json_encode(['error_key' => 'missing_id', 'error_content' => esc_html__('Missing conversation ID.', 'pn-customers-manager')]);
      exit;
    }

    $table = $wpdb->prefix . 'pn_cm_chatbot_conversations';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->delete($table, ['id' => $conversation_id], ['%d']);

    echo wp_json_encode(['error_key' => '', 'deleted' => true]);
    exit;
  }

  /* ================================================================
   *  Admin AJAX: export conversations CSV
   * ================================================================ */

  /**
   * Stream a CSV export of chatbot conversations.
   */
  public static function ajax_export_conversations_csv() {
    global $wpdb;

    $funnel_id = isset($_POST['funnel_id']) ? absint($_POST['funnel_id']) : 0;
    $node_id   = isset($_POST['node_id']) ? sanitize_text_field(wp_unslash($_POST['node_id'])) : '';
    $status    = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : '';

    $table  = $wpdb->prefix . 'pn_cm_chatbot_conversations';
    $where  = 'WHERE 1=1';
    $params = [];

    if ($funnel_id) {
      $where .= ' AND funnel_id = %d';
      $params[] = $funnel_id;
    }
    if ($node_id !== '') {
      $where .= ' AND node_id = %s';
      $params[] = $node_id;
    }
    if ($status !== '') {
      $where .= ' AND status = %s';
      $params[] = $status;
    }

    $sql = "SELECT * FROM {$table} {$where} ORDER BY updated_at DESC"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if (!empty($params)) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $rows = $wpdb->get_results($sql, ARRAY_A);
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="chatbot-conversations-' . gmdate('Y-m-d') . '.csv"');

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
    $output = fopen('php://output', 'w');
    // UTF-8 BOM for Excel.
    fwrite($output, "\xEF\xBB\xBF"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

    fputcsv($output, ['ID', 'Funnel ID', 'Node ID', 'Session ID', 'User ID', 'Source URL', 'Source Title', 'Message Count', 'Status', 'Created', 'Updated', 'Messages']);

    foreach ($rows as $row) {
      $messages_text = '';
      $msgs = json_decode($row['messages'], true);
      if (is_array($msgs)) {
        $lines = [];
        foreach ($msgs as $m) {
          $role    = isset($m['role']) ? $m['role'] : '?';
          $content = isset($m['content']) ? $m['content'] : '';
          $lines[] = '[' . $role . '] ' . $content;
        }
        $messages_text = implode("\n", $lines);
      }

      fputcsv($output, [
        $row['id'],
        $row['funnel_id'],
        $row['node_id'],
        $row['session_id'],
        $row['user_id'],
        $row['source_url'],
        $row['source_title'],
        $row['message_count'],
        $row['status'],
        $row['created_at'],
        $row['updated_at'],
        $messages_text,
      ]);
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
    fclose($output);
    exit;
  }

  /* ================================================================
   *  Admin Dashboard Page
   * ================================================================ */

  /**
   * Render the chatbot conversations admin dashboard page.
   */
  public static function render_dashboard() {
    if (!current_user_can('manage_options') && !current_user_can('pn_cm_manage_crm')) {
      wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'pn-customers-manager'));
    }

    // Enqueue assets.
    wp_enqueue_style('pn-customers-manager-admin');
    wp_enqueue_script('chart-js', 'https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js', [], '4.0', true);

    $ajax_url = admin_url('admin-ajax.php');
    $nonce    = wp_create_nonce('pn-customers-manager-nonce');

    // Get funnels with chatbot nodes for the filter dropdown.
    $funnels = [];
    if (class_exists('PN_CUSTOMERS_MANAGER_Funnel_Builder')) {
      $funnels = PN_CUSTOMERS_MANAGER_Funnel_Builder::get_funnels_with_chatbots();
    }

    // Pre-filter from URL params.
    $filter_funnel_id = isset($_GET['funnel_id']) ? absint($_GET['funnel_id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $filter_node_id   = isset($_GET['node_id']) ? sanitize_text_field(wp_unslash($_GET['node_id'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

    ?>
    <div class="wrap pn-cm-chatbot-dashboard">
      <h1><?php esc_html_e('Chatbot Conversations', 'pn-customers-manager'); ?></h1>

      <!-- Filter bar -->
      <div class="pn-cm-chatbot-dashboard-filters" style="display:flex;gap:10px;align-items:center;margin:15px 0;flex-wrap:wrap;">
        <select id="pn-cm-cbd-funnel-filter">
          <option value=""><?php esc_html_e('All funnels', 'pn-customers-manager'); ?></option>
          <?php foreach ($funnels as $f) : ?>
            <option value="<?php echo esc_attr($f['funnelId']); ?>" <?php selected($filter_funnel_id, (int) $f['funnelId']); ?>>
              <?php echo esc_html($f['funnelTitle']); ?>
            </option>
          <?php endforeach; ?>
        </select>

        <select id="pn-cm-cbd-node-filter">
          <option value=""><?php esc_html_e('All nodes', 'pn-customers-manager'); ?></option>
          <?php
          if ($filter_funnel_id) {
            foreach ($funnels as $f) {
              if ((int) $f['funnelId'] === $filter_funnel_id && !empty($f['chatbotNodes'])) {
                foreach ($f['chatbotNodes'] as $n) {
                  echo '<option value="' . esc_attr($n['nodeId']) . '"' . selected($filter_node_id, $n['nodeId'], false) . '>' . esc_html($n['label']) . '</option>';
                }
              }
            }
          }
          ?>
        </select>

        <select id="pn-cm-cbd-status-filter">
          <option value=""><?php esc_html_e('All statuses', 'pn-customers-manager'); ?></option>
          <option value="active"><?php esc_html_e('Active', 'pn-customers-manager'); ?></option>
          <option value="closed"><?php esc_html_e('Closed', 'pn-customers-manager'); ?></option>
        </select>

        <input type="text" id="pn-cm-cbd-search" placeholder="<?php esc_attr_e('Search...', 'pn-customers-manager'); ?>" style="min-width:200px;" />

        <button type="button" id="pn-cm-cbd-export-csv" class="button"><?php esc_html_e('Export CSV', 'pn-customers-manager'); ?></button>
      </div>

      <!-- KPI cards -->
      <div id="pn-cm-cbd-kpi" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px;margin-bottom:20px;"></div>

      <!-- Charts -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px;">
        <div style="background:#fff;padding:16px;border:1px solid #ddd;border-radius:4px;">
          <h3 style="margin-top:0;"><?php esc_html_e('Conversations per day', 'pn-customers-manager'); ?></h3>
          <canvas id="pn-cm-cbd-chart-conv-day"></canvas>
        </div>
        <div style="background:#fff;padding:16px;border:1px solid #ddd;border-radius:4px;">
          <h3 style="margin-top:0;"><?php esc_html_e('Top sources', 'pn-customers-manager'); ?></h3>
          <canvas id="pn-cm-cbd-chart-top-sources"></canvas>
        </div>
      </div>

      <!-- Conversations table -->
      <div id="pn-cm-cbd-table-wrap" style="background:#fff;padding:16px;border:1px solid #ddd;border-radius:4px;">
        <table class="wp-list-table widefat fixed striped" id="pn-cm-cbd-table">
          <thead>
            <tr>
              <th style="width:50px;">ID</th>
              <th><?php esc_html_e('Session', 'pn-customers-manager'); ?></th>
              <th><?php esc_html_e('Source', 'pn-customers-manager'); ?></th>
              <th><?php esc_html_e('User', 'pn-customers-manager'); ?></th>
              <th style="width:80px;"><?php esc_html_e('Messages', 'pn-customers-manager'); ?></th>
              <th style="width:80px;"><?php esc_html_e('Status', 'pn-customers-manager'); ?></th>
              <th><?php esc_html_e('Last activity', 'pn-customers-manager'); ?></th>
              <th style="width:80px;"><?php esc_html_e('Actions', 'pn-customers-manager'); ?></th>
            </tr>
          </thead>
          <tbody id="pn-cm-cbd-tbody">
            <tr><td colspan="8" style="text-align:center;"><?php esc_html_e('Loading...', 'pn-customers-manager'); ?></td></tr>
          </tbody>
        </table>
        <div id="pn-cm-cbd-pagination" style="display:flex;justify-content:space-between;align-items:center;margin-top:10px;">
          <span id="pn-cm-cbd-total-info"></span>
          <div>
            <button type="button" id="pn-cm-cbd-prev" class="button" disabled>&laquo; <?php esc_html_e('Previous', 'pn-customers-manager'); ?></button>
            <span id="pn-cm-cbd-page-info"></span>
            <button type="button" id="pn-cm-cbd-next" class="button"><?php esc_html_e('Next', 'pn-customers-manager'); ?> &raquo;</button>
          </div>
        </div>
      </div>

      <!-- Conversation detail overlay -->
      <div id="pn-cm-cbd-detail-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:100000;">
        <div id="pn-cm-cbd-detail-panel" style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);background:#fff;border-radius:8px;width:700px;max-width:90vw;max-height:80vh;display:flex;flex-direction:column;">
          <div style="display:flex;justify-content:space-between;align-items:center;padding:16px 20px;border-bottom:1px solid #ddd;">
            <h3 id="pn-cm-cbd-detail-title" style="margin:0;"><?php esc_html_e('Conversation', 'pn-customers-manager'); ?></h3>
            <button type="button" id="pn-cm-cbd-detail-close" class="button">&times;</button>
          </div>
          <div id="pn-cm-cbd-detail-body" style="padding:20px;overflow-y:auto;flex:1;"></div>
        </div>
      </div>
    </div>

    <script>
    (function() {
      var ajaxUrl = <?php echo wp_json_encode($ajax_url); ?>;
      var nonce   = <?php echo wp_json_encode($nonce); ?>;
      var funnelsData = <?php echo wp_json_encode($funnels); ?>;
      var currentPage = 1;
      var perPage = 20;
      var charts = {};

      var funnelFilter = document.getElementById('pn-cm-cbd-funnel-filter');
      var nodeFilter   = document.getElementById('pn-cm-cbd-node-filter');
      var statusFilter = document.getElementById('pn-cm-cbd-status-filter');
      var searchInput  = document.getElementById('pn-cm-cbd-search');
      var tbody        = document.getElementById('pn-cm-cbd-tbody');
      var prevBtn      = document.getElementById('pn-cm-cbd-prev');
      var nextBtn      = document.getElementById('pn-cm-cbd-next');
      var pageInfo     = document.getElementById('pn-cm-cbd-page-info');
      var totalInfo    = document.getElementById('pn-cm-cbd-total-info');
      var exportBtn    = document.getElementById('pn-cm-cbd-export-csv');

      function esc(str) {
        var d = document.createElement('div');
        d.appendChild(document.createTextNode(str || ''));
        return d.innerHTML;
      }

      // Update node dropdown when funnel changes.
      funnelFilter.addEventListener('change', function() {
        var fid = parseInt(this.value, 10);
        nodeFilter.innerHTML = '<option value="">All nodes</option>';
        if (fid) {
          for (var i = 0; i < funnelsData.length; i++) {
            if (parseInt(funnelsData[i].funnelId, 10) === fid && funnelsData[i].chatbotNodes) {
              for (var j = 0; j < funnelsData[i].chatbotNodes.length; j++) {
                var n = funnelsData[i].chatbotNodes[j];
                nodeFilter.innerHTML += '<option value="' + esc(n.nodeId) + '">' + esc(n.label) + '</option>';
              }
            }
          }
        }
        currentPage = 1;
        loadAll();
      });

      nodeFilter.addEventListener('change', function() { currentPage = 1; loadAll(); });
      statusFilter.addEventListener('change', function() { currentPage = 1; loadAll(); });
      var searchTimer;
      searchInput.addEventListener('input', function() {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function() { currentPage = 1; loadAll(); }, 400);
      });
      prevBtn.addEventListener('click', function() { if (currentPage > 1) { currentPage--; loadConversations(); } });
      nextBtn.addEventListener('click', function() { currentPage++; loadConversations(); });

      function getFilters() {
        return {
          funnel_id: funnelFilter.value,
          node_id: nodeFilter.value,
          status: statusFilter.value,
          search: searchInput.value,
        };
      }

      function loadAll() {
        loadConversations();
        loadStats();
      }

      function loadConversations() {
        var f = getFilters();
        var fd = new FormData();
        fd.append('action', 'pn_customers_manager_ajax');
        fd.append('pn_customers_manager_ajax_nonce', nonce);
        fd.append('pn_customers_manager_ajax_type', 'pn_cm_chatbot_conversations');
        fd.append('funnel_id', f.funnel_id);
        fd.append('node_id', f.node_id);
        fd.append('status', f.status);
        fd.append('search', f.search);
        fd.append('page', currentPage);
        fd.append('per_page', perPage);

        tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;">Loading...</td></tr>';

        fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
          .then(function(r) { return r.json(); })
          .then(function(res) {
            if (res.error_key) {
              tbody.innerHTML = '<tr><td colspan="8">' + esc(res.error_content || 'Error') + '</td></tr>';
              return;
            }
            var rows = res.conversations || [];
            if (!rows.length) {
              tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;">No conversations found.</td></tr>';
              totalInfo.textContent = '0 conversations';
              pageInfo.textContent = '';
              prevBtn.disabled = true;
              nextBtn.disabled = true;
              return;
            }

            var html = '';
            for (var i = 0; i < rows.length; i++) {
              var r = rows[i];
              var shortSession = r.session_id ? r.session_id.substring(0, 8) + '...' : '';
              var statusBadge = r.status === 'active'
                ? '<span style="color:#00a32a;font-weight:600;">&#9679; Active</span>'
                : '<span style="color:#999;">&#9679; ' + esc(r.status) + '</span>';

              html += '<tr data-id="' + r.id + '">' +
                '<td>' + r.id + '</td>' +
                '<td title="' + esc(r.session_id) + '">' + esc(shortSession) + '</td>' +
                '<td>' + (r.source_title ? esc(r.source_title) : '<em>' + esc(r.source_url || '-') + '</em>') + '</td>' +
                '<td>' + esc(r.user_name || (r.user_id ? '#' + r.user_id : 'Guest')) + '</td>' +
                '<td>' + r.message_count + '</td>' +
                '<td>' + statusBadge + '</td>' +
                '<td>' + esc(r.updated_at) + '</td>' +
                '<td>' +
                  '<button type="button" class="button button-small pn-cm-cbd-view" data-id="' + r.id + '" title="View"><span class="dashicons dashicons-visibility" style="line-height:1.4;"></span></button> ' +
                  '<button type="button" class="button button-small pn-cm-cbd-delete" data-id="' + r.id + '" title="Delete" style="color:#d63638;"><span class="dashicons dashicons-trash" style="line-height:1.4;"></span></button>' +
                '</td>' +
                '</tr>';
            }
            tbody.innerHTML = html;

            totalInfo.textContent = res.total + ' conversations';
            pageInfo.textContent = ' Page ' + res.page + ' / ' + res.total_pages + ' ';
            prevBtn.disabled = res.page <= 1;
            nextBtn.disabled = res.page >= res.total_pages;

            // Bind row actions.
            tbody.querySelectorAll('.pn-cm-cbd-view').forEach(function(btn) {
              btn.addEventListener('click', function() { openDetail(this.getAttribute('data-id')); });
            });
            tbody.querySelectorAll('.pn-cm-cbd-delete').forEach(function(btn) {
              btn.addEventListener('click', function() { deleteConversation(this.getAttribute('data-id')); });
            });
          })
          .catch(function() {
            tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:#d63638;">Connection error.</td></tr>';
          });
      }

      function loadStats() {
        var f = getFilters();
        var fd = new FormData();
        fd.append('action', 'pn_customers_manager_ajax');
        fd.append('pn_customers_manager_ajax_nonce', nonce);
        fd.append('pn_customers_manager_ajax_type', 'pn_cm_chatbot_statistics');
        fd.append('funnel_id', f.funnel_id);
        fd.append('node_id', f.node_id);

        fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
          .then(function(r) { return r.json(); })
          .then(function(res) {
            if (res.error_key) return;

            // KPI cards.
            var kpiEl = document.getElementById('pn-cm-cbd-kpi');
            var cards = [
              { icon: 'forum', value: res.kpi.total, label: 'Total Conversations' },
              { icon: 'radio_button_checked', value: res.kpi.active, label: 'Active' },
              { icon: 'chat', value: res.kpi.total_messages, label: 'Total Messages' },
              { icon: 'analytics', value: res.kpi.avg_messages, label: 'Avg Msgs/Conv' },
            ];
            var kpiHtml = '';
            for (var c = 0; c < cards.length; c++) {
              kpiHtml += '<div style="background:#fff;border:1px solid #ddd;border-radius:6px;padding:16px;text-align:center;">' +
                '<span class="dashicons dashicons-' + (cards[c].icon === 'forum' ? 'format-chat' : cards[c].icon === 'radio_button_checked' ? 'yes-alt' : cards[c].icon === 'chat' ? 'admin-comments' : 'chart-area') + '" style="font-size:28px;color:#4f46e5;"></span>' +
                '<div style="font-size:24px;font-weight:700;margin:6px 0;">' + cards[c].value + '</div>' +
                '<div style="color:#666;font-size:12px;">' + esc(cards[c].label) + '</div>' +
                '</div>';
            }
            kpiEl.innerHTML = kpiHtml;

            // Charts.
            if (typeof Chart !== 'undefined') {
              Object.keys(charts).forEach(function(k) { if (charts[k]) charts[k].destroy(); });

              var ctxConv = document.getElementById('pn-cm-cbd-chart-conv-day');
              if (ctxConv && res.charts.conversations_per_day) {
                charts.convDay = new Chart(ctxConv.getContext('2d'), {
                  type: 'line',
                  data: {
                    labels: res.charts.conversations_per_day.labels,
                    datasets: [{
                      label: 'Conversations',
                      data: res.charts.conversations_per_day.data,
                      borderColor: '#4f46e5',
                      backgroundColor: 'rgba(79,70,229,0.1)',
                      fill: true,
                      tension: 0.3,
                    }]
                  },
                  options: { responsive: true, plugins: { legend: { display: false } } }
                });
              }

              var ctxSrc = document.getElementById('pn-cm-cbd-chart-top-sources');
              if (ctxSrc && res.charts.top_sources) {
                charts.topSources = new Chart(ctxSrc.getContext('2d'), {
                  type: 'bar',
                  data: {
                    labels: res.charts.top_sources.labels,
                    datasets: [{
                      label: 'Conversations',
                      data: res.charts.top_sources.data,
                      backgroundColor: 'rgba(79,70,229,0.6)',
                    }]
                  },
                  options: { responsive: true, indexAxis: 'y', plugins: { legend: { display: false } } }
                });
              }
            }
          })
          .catch(function() {});
      }

      function openDetail(id) {
        var overlay = document.getElementById('pn-cm-cbd-detail-overlay');
        var body    = document.getElementById('pn-cm-cbd-detail-body');
        var title   = document.getElementById('pn-cm-cbd-detail-title');

        overlay.style.display = 'block';
        body.innerHTML = '<p style="text-align:center;">Loading...</p>';

        var fd = new FormData();
        fd.append('action', 'pn_customers_manager_ajax');
        fd.append('pn_customers_manager_ajax_nonce', nonce);
        fd.append('pn_customers_manager_ajax_type', 'pn_cm_chatbot_conversation_detail');
        fd.append('conversation_id', id);

        fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
          .then(function(r) { return r.json(); })
          .then(function(res) {
            if (res.error_key) {
              body.innerHTML = '<p style="color:#d63638;">' + esc(res.error_content || 'Error') + '</p>';
              return;
            }
            var conv = res.conversation;
            title.textContent = 'Conversation #' + conv.id + ' - ' + (conv.source_title || conv.session_id.substring(0, 8));

            var html = '<div style="margin-bottom:12px;font-size:13px;color:#666;">' +
              '<strong>Session:</strong> ' + esc(conv.session_id) + '<br>' +
              '<strong>Funnel:</strong> ' + esc(conv.funnel_title) + ' (Node: ' + esc(conv.node_id) + ')<br>' +
              '<strong>User:</strong> ' + esc(conv.user_name || 'Guest') + '<br>' +
              '<strong>Source:</strong> ' + (conv.source_url ? '<a href="' + esc(conv.source_url) + '" target="_blank">' + esc(conv.source_title || conv.source_url) + '</a>' : '-') + '<br>' +
              '<strong>Created:</strong> ' + esc(conv.created_at) + ' &mdash; <strong>Updated:</strong> ' + esc(conv.updated_at) +
              '</div>';

            html += '<div style="display:flex;flex-direction:column;gap:8px;">';
            var msgs = conv.messages || [];
            for (var i = 0; i < msgs.length; i++) {
              var m = msgs[i];
              var isUser = m.role === 'user';
              html += '<div style="display:flex;justify-content:' + (isUser ? 'flex-end' : 'flex-start') + ';">' +
                '<div style="max-width:80%;padding:10px 14px;border-radius:12px;font-size:14px;line-height:1.5;' +
                (isUser ? 'background:#4f46e5;color:#fff;border-bottom-right-radius:4px;' : 'background:#f0f0f0;color:#333;border-bottom-left-radius:4px;') + '">' +
                esc(m.content) +
                (m.timestamp ? '<div style="font-size:10px;opacity:.6;margin-top:4px;">' + esc(m.timestamp) + '</div>' : '') +
                '</div></div>';
            }
            html += '</div>';

            body.innerHTML = html;
          })
          .catch(function() {
            body.innerHTML = '<p style="color:#d63638;">Connection error.</p>';
          });
      }

      document.getElementById('pn-cm-cbd-detail-close').addEventListener('click', function() {
        document.getElementById('pn-cm-cbd-detail-overlay').style.display = 'none';
      });
      document.getElementById('pn-cm-cbd-detail-overlay').addEventListener('click', function(e) {
        if (e.target === this) this.style.display = 'none';
      });

      function deleteConversation(id) {
        if (!confirm('Delete this conversation? This cannot be undone.')) return;

        var fd = new FormData();
        fd.append('action', 'pn_customers_manager_ajax');
        fd.append('pn_customers_manager_ajax_nonce', nonce);
        fd.append('pn_customers_manager_ajax_type', 'pn_cm_chatbot_delete_conversation');
        fd.append('conversation_id', id);

        fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
          .then(function(r) { return r.json(); })
          .then(function() { loadAll(); })
          .catch(function() { alert('Error deleting conversation.'); });
      }

      // Export CSV.
      exportBtn.addEventListener('click', function() {
        var f = getFilters();
        var form = document.createElement('form');
        form.method = 'POST';
        form.action = ajaxUrl;
        form.style.display = 'none';

        var fields = {
          'action': 'pn_customers_manager_ajax',
          'pn_customers_manager_ajax_nonce': nonce,
          'pn_customers_manager_ajax_type': 'pn_cm_chatbot_export_csv',
          'funnel_id': f.funnel_id,
          'node_id': f.node_id,
          'status': f.status,
        };
        for (var key in fields) {
          var input = document.createElement('input');
          input.type = 'hidden';
          input.name = key;
          input.value = fields[key];
          form.appendChild(input);
        }
        document.body.appendChild(form);
        form.submit();
        setTimeout(function() { form.remove(); }, 1000);
      });

      // Initial load.
      loadAll();
    })();
    </script>
    <?php
  }
}
