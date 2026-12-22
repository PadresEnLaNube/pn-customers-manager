<?php
/**
 * Reusable funnel click tracking for actionable nodes (WhatsApp, button, CTA, call, SMS, email).
 */
class PN_CUSTOMERS_MANAGER_Funnel_Clicks {
  const TABLE_SUFFIX = 'pn_cm_funnel_clicks';
  const DB_VERSION = '1';

  public static function register() {
    add_action('init', [__CLASS__, 'maybe_create_table'], 5);
    add_action('init', [__CLASS__, 'handle_click'], 6);
    add_shortcode('pn-customers-manager-whatsapp-button', [__CLASS__, 'render_whatsapp_button']);
    add_shortcode('pn-customers-manager-funnel-button', [__CLASS__, 'render_funnel_button']);
    add_action('init', [__CLASS__, 'register_meta']);
    add_action('rest_api_init', [__CLASS__, 'register_routes']);
  }

  public static function register_meta() {
    add_post_type_support('pn_cm_funnel', 'custom-fields');
    foreach (['pn_cm_funnel_canvas', 'pn_cm_funnel_active'] as $key) {
      register_post_meta('pn_cm_funnel', $key, [
        'type' => 'string', 'single' => true, 'show_in_rest' => true,
        'auth_callback' => function () { return current_user_can('edit_pn_cm_funnels') || current_user_can('manage_options'); },
      ]);
    }
  }

  public static function register_routes() {
    register_rest_route('pn-cm/v1', '/funnel-clicks', [
      'methods' => 'GET',
      'permission_callback' => function () { return current_user_can('edit_pn_cm_funnels') || current_user_can('manage_options'); },
      'callback' => function ($request) {
        global $wpdb;
        $funnel_id = absint($request->get_param('funnel_id'));
        $node_id = sanitize_text_field($request->get_param('node_id'));
        $table = self::table_name();
        $where = $funnel_id ? $wpdb->prepare('WHERE funnel_id=%d', $funnel_id) : '';
        if ($node_id !== '') $where .= ($where ? ' AND ' : 'WHERE ') . $wpdb->prepare('node_id=%s', $node_id);
        $rows = $wpdb->get_results("SELECT funnel_id,node_id,node_subtype,source,COUNT(*) AS clicks,MAX(created_at) AS last_click FROM {$table} {$where} GROUP BY funnel_id,node_id,node_subtype,source ORDER BY clicks DESC", ARRAY_A); // phpcs:ignore
        return rest_ensure_response(['clicks' => $rows]);
      },
    ]);
  }

  public static function table_name() {
    global $wpdb;
    return $wpdb->prefix . self::TABLE_SUFFIX;
  }

  public static function maybe_create_table() {
    if (get_option('pn_cm_funnel_clicks_db_version') === self::DB_VERSION) return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = self::table_name();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      funnel_id BIGINT(20) UNSIGNED NOT NULL,
      node_id VARCHAR(255) NOT NULL,
      node_subtype VARCHAR(64) NOT NULL DEFAULT '',
      source VARCHAR(120) NOT NULL DEFAULT '',
      source_url VARCHAR(2083) DEFAULT '',
      referrer VARCHAR(2083) DEFAULT '',
      utm_source VARCHAR(190) DEFAULT '',
      utm_medium VARCHAR(190) DEFAULT '',
      utm_campaign VARCHAR(190) DEFAULT '',
      utm_term VARCHAR(190) DEFAULT '',
      utm_content VARCHAR(190) DEFAULT '',
      user_id BIGINT(20) UNSIGNED DEFAULT 0,
      ip_hash VARCHAR(64) DEFAULT '',
      user_agent VARCHAR(255) DEFAULT '',
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY  (id),
      KEY funnel_node (funnel_id, node_id),
      KEY source (source),
      KEY created_at (created_at)
    ) {$charset};");
    update_option('pn_cm_funnel_clicks_db_version', self::DB_VERSION, false);
  }

  public static function get_node($funnel_id, $node_id) {
    $funnel_id = absint($funnel_id);
    if (!$funnel_id || get_post_type($funnel_id) !== 'pn_cm_funnel') return null;
    if (get_post_meta($funnel_id, 'pn_cm_funnel_active', true) === '0') return null;
    $canvas = get_post_meta($funnel_id, 'pn_cm_funnel_canvas', true);
    $data = is_string($canvas) ? json_decode($canvas, true) : $canvas;
    if (empty($data['nodes']) || !is_array($data['nodes'])) return null;
    foreach ($data['nodes'] as $node) {
      if (isset($node['id']) && (string) $node['id'] === (string) $node_id) return $node;
    }
    return null;
  }

  public static function destination_url($node) {
    $c = isset($node['config']) && is_array($node['config']) ? $node['config'] : [];
    $subtype = isset($node['subtype']) ? $node['subtype'] : '';
    if ($subtype === 'whatsapp') {
      $phone = preg_replace('/\D+/', '', isset($c['wa_button_phone']) ? $c['wa_button_phone'] : '');
      if (!$phone) return '';
      $message = isset($c['wa_button_message']) ? $c['wa_button_message'] : '';
      return 'https://wa.me/' . $phone . ($message !== '' ? '?text=' . rawurlencode($message) : '');
    }
    if ($subtype === 'call') {
      $phone = preg_replace('/[^0-9+]/', '', isset($c['phone']) ? $c['phone'] : '');
      return $phone ? 'tel:' . $phone : '';
    }
    if ($subtype === 'sms') {
      $phone = preg_replace('/[^0-9+]/', '', isset($c['phone']) ? $c['phone'] : '');
      return $phone ? 'sms:' . $phone : '';
    }
    if ($subtype === 'send_email') {
      $email = sanitize_email(isset($c['email']) ? $c['email'] : '');
      return $email ? 'mailto:' . $email : '';
    }
    $url = isset($c['btn_url']) ? $c['btn_url'] : (isset($c['url']) ? $c['url'] : '');
    return $url ? esc_url_raw($url) : '';
  }

  public static function tracking_enabled($node) {
    $c = isset($node['config']) && is_array($node['config']) ? $node['config'] : [];
    foreach (['track_clicks', 'wa_track_clicks', 'btn_track_clicks'] as $key) {
      if (array_key_exists($key, $c)) return !empty($c[$key]) && $c[$key] !== '0' && $c[$key] !== 'off';
    }
    return true;
  }

  public static function tracked_url($funnel_id, $node_id, $source = '') {
    $args = [
      'pn_cm_funnel_click' => 1,
      'funnel_id' => absint($funnel_id),
      'node_id' => sanitize_text_field($node_id),
      'source' => sanitize_key($source),
    ];
    $args['sig'] = hash_hmac('sha256', implode('|', $args), wp_salt());
    return add_query_arg($args, home_url('/'));
  }

  public static function handle_click() {
    if (empty($_GET['pn_cm_funnel_click'])) return;
    $funnel_id = isset($_GET['funnel_id']) ? absint($_GET['funnel_id']) : 0;
    $node_id = isset($_GET['node_id']) ? sanitize_text_field(wp_unslash($_GET['node_id'])) : '';
    $source = isset($_GET['source']) ? sanitize_key(wp_unslash($_GET['source'])) : '';
    $sig = isset($_GET['sig']) ? sanitize_text_field(wp_unslash($_GET['sig'])) : '';
    $expected = hash_hmac('sha256', implode('|', [1, $funnel_id, $node_id, $source]), wp_salt());
    $node = self::get_node($funnel_id, $node_id);
    if (!$node || !hash_equals($expected, $sig)) wp_die(esc_html__('Invalid funnel link.', 'pn-customers-manager'), '', ['response' => 403]);
    $destination = self::destination_url($node);
    if (!$destination) wp_die(esc_html__('This funnel node has no destination configured.', 'pn-customers-manager'), '', ['response' => 404]);
    if (self::tracking_enabled($node)) self::record_click($funnel_id, $node, $source);
    wp_redirect($destination, 302);
    exit;
  }

  private static function record_click($funnel_id, $node, $source) {
    self::maybe_create_table();
    global $wpdb;
    $utm = [];
    foreach (['utm_source','utm_medium','utm_campaign','utm_term','utm_content'] as $key) {
      $utm[$key] = isset($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : '';
    }
    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    $wpdb->insert(self::table_name(), [
      'funnel_id' => absint($funnel_id),
      'node_id' => sanitize_text_field($node['id']),
      'node_subtype' => sanitize_key(isset($node['subtype']) ? $node['subtype'] : ''),
      'source' => sanitize_key($source),
      'source_url' => isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '',
      'referrer' => isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '',
      'utm_source' => $utm['utm_source'], 'utm_medium' => $utm['utm_medium'],
      'utm_campaign' => $utm['utm_campaign'], 'utm_term' => $utm['utm_term'], 'utm_content' => $utm['utm_content'],
      'user_id' => get_current_user_id(),
      'ip_hash' => $ip ? hash_hmac('sha256', $ip, wp_salt()) : '',
      'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])), 0, 255) : '',
      'created_at' => current_time('mysql'),
    ]);
    do_action('pn_cm_funnel_click', $funnel_id, $node, $source, $utm);
  }

  public static function stats($funnel_id, $node_id = '') {
    global $wpdb;
    $table = self::table_name();
    if ($node_id !== '') {
      return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE funnel_id=%d AND node_id=%s", absint($funnel_id), $node_id)); // phpcs:ignore
    }
    return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE funnel_id=%d", absint($funnel_id))); // phpcs:ignore
  }

  public static function render_whatsapp_button($atts = []) {
    $atts = shortcode_atts(['funnel_id'=>0,'node_id'=>'','source'=>'landing','class'=>'','tooltip'=>'','style'=>''], $atts);
    return self::render_node_button($atts, 'whatsapp');
  }

  public static function render_funnel_button($atts = []) {
    $atts = shortcode_atts(['funnel_id'=>0,'node_id'=>'','source'=>'landing','class'=>'','text'=>'','tooltip'=>'','style'=>''], $atts);
    return self::render_node_button($atts, '');
  }

  private static function render_node_button($atts, $required_subtype) {
    $node = self::get_node($atts['funnel_id'], $atts['node_id']);
    if (!$node || ($required_subtype && ($node['subtype'] ?? '') !== $required_subtype)) return '';
    $c = isset($node['config']) && is_array($node['config']) ? $node['config'] : [];
    $source = $atts['source'] !== '' ? $atts['source'] : (isset($c['wa_source']) ? $c['wa_source'] : (isset($c['btn_source']) ? $c['btn_source'] : 'landing'));
    $href = self::tracking_enabled($node) ? self::tracked_url($atts['funnel_id'], $atts['node_id'], $source) : self::destination_url($node);
    if (!$href) return '';
    $is_wa = ($node['subtype'] ?? '') === 'whatsapp';
    $text = !empty($atts['text']) ? $atts['text'] : (isset($c['wa_button_text']) && $c['wa_button_text'] !== '' ? $c['wa_button_text'] : (isset($c['btn_text']) && $c['btn_text'] !== '' ? $c['btn_text'] : ($is_wa ? __('WhatsApp', 'pn-customers-manager') : __('Open', 'pn-customers-manager'))));
    $display = isset($c['wa_display']) ? $c['wa_display'] : 'inline';
    $position = isset($c['wa_position']) && $c['wa_position'] === 'left' ? 'left' : 'right';
    $bg = isset($c['wa_bg_color']) && $c['wa_bg_color'] !== '' ? sanitize_hex_color($c['wa_bg_color']) : ($is_wa ? '#25d366' : '#111827');
    $fg = isset($c['wa_text_color']) && $c['wa_text_color'] !== '' ? sanitize_hex_color($c['wa_text_color']) : '#ffffff';
    // WhatsApp nodes are minimal icon-only buttons by default; wa_style=text restores the labelled pill.
    $wa_style = !empty($atts['style']) ? sanitize_key($atts['style']) : (isset($c['wa_style']) ? sanitize_key($c['wa_style']) : 'minimal');
    $minimal = $is_wa && $wa_style !== 'text';
    $tooltip = !empty($atts['tooltip']) ? $atts['tooltip'] : (isset($c['wa_tooltip']) && $c['wa_tooltip'] !== '' ? $c['wa_tooltip'] : ($is_wa ? __('Send a WhatsApp message', 'pn-customers-manager') : ''));
    if ($tooltip !== '' && defined('PN_CUSTOMERS_MANAGER_URL')) {
      $ver = defined('PN_CUSTOMERS_MANAGER_VERSION') ? PN_CUSTOMERS_MANAGER_VERSION : false;
      wp_enqueue_style('pn-customers-manager-tooltips', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-tooltips.css', [], $ver);
      wp_enqueue_script('pn-customers-manager-tooltips', PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-tooltips.js', ['jquery'], $ver, true);
    }
    if ($minimal) {
      $style = 'display:inline-flex;align-items:center;justify-content:center;width:52px;height:52px;background:' . $bg . ';color:' . $fg . ';text-decoration:none;border-radius:50%;box-shadow:0 6px 18px rgba(0,0,0,.20);line-height:1;';
    } else {
      $style = 'display:inline-flex;align-items:center;gap:9px;background:' . $bg . ';color:' . $fg . ';text-decoration:none;font-weight:700;padding:13px 18px;border-radius:999px;box-shadow:0 8px 24px rgba(0,0,0,.22);font-size:15px;line-height:1.2;';
    }
    if ($display === 'floating') $style .= 'position:fixed;' . $position . ':18px;bottom:18px;z-index:9999;';
    $icon = '';
    if ($is_wa && defined('PN_CUSTOMERS_MANAGER_URL')) {
      $icon = '<img src="' . esc_url(PN_CUSTOMERS_MANAGER_URL . 'assets/media/socials/white/whatsapp.svg') . '" alt="" aria-hidden="true" width="26" height="26" style="width:26px;height:26px;display:block" loading="lazy" decoding="async">';
    }
    $label = $minimal ? '<span class="screen-reader-text">' . esc_html($tooltip !== '' ? $tooltip : $text) . '</span>' : '<span>' . esc_html($text) . '</span>';
    $classes = 'pn-cm-funnel-node-button' . ($minimal ? ' pn-cm-funnel-node-button--minimal' : '') . ($tooltip !== '' ? ' pn-customers-manager-tooltip' : '') . ($atts['class'] !== '' ? ' ' . $atts['class'] : '');
    $tooltip_attr = $tooltip !== '' ? ' data-pn-customers-manager-tooltip="' . esc_attr($tooltip) . '"' : '';
    return '<a class="' . esc_attr($classes) . '" href="' . esc_url($href) . '" target="_blank" rel="noopener" aria-label="' . esc_attr($tooltip !== '' ? $tooltip : $text) . '"' . $tooltip_attr . ' data-pn-cm-funnel-id="' . esc_attr($atts['funnel_id']) . '" data-pn-cm-node-id="' . esc_attr($atts['node_id']) . '" data-pn-cm-source="' . esc_attr($source) . '" style="' . esc_attr($style) . '">' . $icon . $label . '</a>';
  }
}
