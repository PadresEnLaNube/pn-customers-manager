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

    // WooCommerce product/category chatbot access days (hooks only fire
    // in the WooCommerce product and product-category editors).
    add_filter('woocommerce_product_data_tabs', [$this, 'product_data_tab']);
    add_action('woocommerce_product_data_panels', [$this, 'product_data_panel']);
    add_action('woocommerce_process_product_meta', [$this, 'save_product_meta']);
    add_action('product_cat_add_form_fields', [$this, 'category_add_field']);
    add_action('product_cat_edit_form_fields', [$this, 'category_edit_field']);
    add_action('created_product_cat', [$this, 'save_category_meta']);
    add_action('edited_product_cat', [$this, 'save_category_meta']);
    add_action('admin_init', [$this, 'migrate_product_access_setting']);
    add_action('init', [$this, 'register_account_endpoint']);
    add_filter('query_vars', [$this, 'account_query_vars']);
    add_filter('woocommerce_account_menu_items', [$this, 'account_menu_items']);
    add_action('woocommerce_account_chatbot-access_endpoint', [$this, 'render_account_endpoint']);
    add_shortcode('pn-customers-manager-chatbot-access', [__CLASS__, 'render_access_overview']);
  }

  /* ================================================================
   *  WooCommerce: chatbot access days per product / category
   * ================================================================ */

  /** Product meta and product_cat term meta key for access days. */
  const ACCESS_DAYS_META = '_pn_cm_chatbot_access_days';

  const GRANTS_META = '_pn_cm_chatbot_access_grants';
  const FEATURE_OPTION = 'pn_customers_manager_woocommerce_chatbot_products_enabled';

  /** Whether purchase-based chatbot access is enabled (null = legacy, pre-setting). */
  public static function product_access_enabled() {
    $value = get_option(self::FEATURE_OPTION, null);
    return $value === null || $value === 'on';
  }

  public static function enable_product_access() {
    if (get_option(self::FEATURE_OPTION, null) !== 'on') {
      update_option(self::FEATURE_OPTION, 'on');
    }
  }

  /** Migrate legacy installs: existing WooCommerce chatbot use turns the setting on. */
  public function migrate_product_access_setting() {
    if (get_option(self::FEATURE_OPTION, null) !== null) {
      return;
    }
    $legacy = get_posts(['post_type' => 'product', 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => self::ACCESS_DAYS_META]); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
    if (!$legacy) {
      $legacy = get_posts(['post_type' => 'product', 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => self::GRANTS_META]); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
    }
    if (!$legacy) {
      foreach (get_posts(['post_type' => 'pn_cm_funnel', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids']) as $funnel_id) {
        if (strpos((string) get_post_meta($funnel_id, 'pn_cm_funnel_canvas', true), 'woo_') !== false) {
          $legacy = [$funnel_id];
          break;
        }
      }
    }
    update_option(self::FEATURE_OPTION, $legacy ? 'on' : 'off');
  }

  /** All funnel chatbot nodes that a product can grant access to. */
  public static function get_chatbot_targets() {
    $targets = [];
    // IDs only: the loop reads the canvas meta per funnel anyway; full
    // post objects would prime the post meta cache of every funnel.
    foreach (get_posts(['post_type' => 'pn_cm_funnel', 'post_status' => ['publish', 'draft', 'private'], 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids']) as $funnel_id) {
      $data = json_decode((string) get_post_meta($funnel_id, 'pn_cm_funnel_canvas', true), true);
      if (empty($data['nodes']) || !is_array($data['nodes'])) {
        continue;
      }
      foreach ($data['nodes'] as $node) {
        if (($node['subtype'] ?? '') !== 'chatbot' || empty($node['id'])) {
          continue;
        }
        $config = isset($node['config']) && is_array($node['config']) ? $node['config'] : [];
        $targets[] = [
          'funnel_id'    => (int) $funnel_id,
          'funnel_title' => get_the_title($funnel_id),
          'node_id'      => (string) $node['id'],
          'node_label'   => !empty($config['cb_header_title']) ? $config['cb_header_title'] : (!empty($node['label']) ? $node['label'] : __('Chatbot', 'pn-customers-manager')),
          'config'       => $config,
        ];
      }
    }
    return $targets;
  }

  /** Normalized product grants: [['funnel_id'=>int,'node_id'=>string,'days'=>int], ...] */
  public static function get_product_grants($product_id) {
    $grants = get_post_meta($product_id, self::GRANTS_META, true);
    $out = [];
    foreach ((array) $grants as $grant) {
      if (!is_array($grant) || empty($grant['funnel_id']) || empty($grant['node_id'])) {
        continue;
      }
      $key = (int) $grant['funnel_id'] . '|' . (string) $grant['node_id'];
      $out[$key] = ['funnel_id' => (int) $grant['funnel_id'], 'node_id' => (string) $grant['node_id'], 'days' => isset($grant['days']) ? absint($grant['days']) : 0, 'source' => isset($grant['source']) ? sanitize_key($grant['source']) : ''];
    }
    return array_values($out);
  }

  private static function save_product_grants($product_id, $grants) {
    if ($grants) {
      update_post_meta($product_id, self::GRANTS_META, array_values($grants));
    } else {
      delete_post_meta($product_id, self::GRANTS_META);
    }
  }

  /** Add/remove a product in a chatbot node's required products (product -> funnel sync). */
  private static function update_node_required_product($funnel_id, $node_id, $product_id, $add) {
    $data = json_decode((string) get_post_meta($funnel_id, 'pn_cm_funnel_canvas', true), true);
    if (empty($data['nodes']) || !is_array($data['nodes'])) {
      return;
    }
    $changed = false;
    foreach ($data['nodes'] as &$node) {
      if (($node['subtype'] ?? '') !== 'chatbot' || (string) ($node['id'] ?? '') !== (string) $node_id) {
        continue;
      }
      if (!isset($node['config']) || !is_array($node['config'])) {
        $node['config'] = [];
      }
      $required = isset($node['config']['cb_access_woo_products']) ? array_map('absint', (array) $node['config']['cb_access_woo_products']) : [];
      if ($add) {
        if (!in_array((int) $product_id, $required, true)) {
          $required[] = (int) $product_id;
          $changed = true;
        }
        if (($node['config']['cb_access_mode'] ?? '') !== 'woo_product') {
          $node['config']['cb_access_mode'] = 'woo_product';
          $changed = true;
        }
      } elseif (in_array((int) $product_id, $required, true)) {
        $required = array_values(array_diff($required, [(int) $product_id]));
        $changed = true;
      }
      $node['config']['cb_access_woo_products'] = array_values($required);
    }
    unset($node);
    if ($changed) {
      // Automatic backup before overwriting the canvas, like every
      // other canvas writer (the builder save and snapshot restore).
      if (class_exists('PN_CUSTOMERS_MANAGER_Funnel_Builder')) {
        PN_CUSTOMERS_MANAGER_Funnel_Builder::snapshot_canvas(
          $funnel_id,
          (string) get_post_meta($funnel_id, 'pn_cm_funnel_canvas', true),
          'product_sync'
        );
      }
      foreach ($data['nodes'] as &$node) {
        if (isset($node['config']) && is_array($node['config']) && empty($node['config'])) {
          $node['config'] = new \stdClass();
        }
      }
      unset($node);
      update_post_meta($funnel_id, 'pn_cm_funnel_canvas', wp_slash(wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)));
    }
  }

  /** Product grants saved: reflect them in each funnel node, including removals. */
  public static function sync_product_grants_to_funnels($product_id, $old_grants, $new_grants) {
    $new_keys = [];
    foreach ($new_grants as $grant) {
      $new_keys[$grant['funnel_id'] . '|' . $grant['node_id']] = true;
      self::update_node_required_product($grant['funnel_id'], $grant['node_id'], $product_id, true);
    }
    foreach ($old_grants as $grant) {
      if (!isset($new_keys[$grant['funnel_id'] . '|' . $grant['node_id']])) {
        self::update_node_required_product($grant['funnel_id'], $grant['node_id'], $product_id, false);
      }
    }
  }

  /** Funnel saved: reflect required products in each product's Chatbot tab. */
  public static function sync_funnel_chatbot_products($funnel_id, $decoded = null, $old_decoded = null) {
    if (!is_array($decoded)) {
      $decoded = json_decode((string) get_post_meta($funnel_id, 'pn_cm_funnel_canvas', true), true);
    }
    if (empty($decoded['nodes']) || !is_array($decoded['nodes'])) {
      return;
    }
    foreach ($decoded['nodes'] as $node) {
      if (($node['subtype'] ?? '') !== 'chatbot' || empty($node['id'])) {
        continue;
      }
      $config = isset($node['config']) && is_array($node['config']) ? $node['config'] : [];
      $mode = $config['cb_access_mode'] ?? 'everyone';
      if (in_array($mode, ['woo_customers', 'woo_product', 'woo_category'], true)) {
        self::enable_product_access();
      }
      $required = ($mode === 'woo_product' && isset($config['cb_access_woo_products'])) ? array_map('absint', (array) $config['cb_access_woo_products']) : [];
      // Grant rows live on the product and are the product's own
      // configuration. Only reconcile (delete) them when this node's
      // required list is authoritative, i.e. mode 'woo_product'. In
      // any other mode a funnel save used to wipe the grant of the
      // configured product, unlinking it so Statistics counted 0
      // subscriptions for a product with real sales. pn-cm-chatbot-subs-count-fix-20261221
      // Retroactive default-days change: grants created from the node
      // default follow the new value, so previous buyers are recalculated
      // from their purchase date. Product-edited rows keep their days.
      $old_default_days = null;
      if (is_array($old_decoded) && !empty($old_decoded['nodes'])) {
        foreach ($old_decoded['nodes'] as $old_node) {
          if (($old_node['subtype'] ?? '') === 'chatbot' && (string) ($old_node['id'] ?? '') === (string) $node['id']) {
            $old_default_days = isset($old_node['config']['cb_access_default_days']) ? absint($old_node['config']['cb_access_default_days']) : 0;
            break;
          }
        }
      }
      $new_default_days = isset($config['cb_access_default_days']) ? absint($config['cb_access_default_days']) : 0;
      // Remove this target's grant from products no longer required here.
      // Only in 'woo_product' mode: see the note above. pn-cm-chatbot-subs-count-fix-20261221
      if ($mode === 'woo_product') {
        $with_grants = get_posts(['post_type' => 'product', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => self::GRANTS_META]); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        foreach ($with_grants as $pid) {
          if (in_array((int) $pid, $required, true)) {
            continue;
          }
          $grants = self::get_product_grants($pid);
          $kept = array_values(array_filter($grants, function ($g) use ($funnel_id, $node) {
            return !($g['funnel_id'] === (int) $funnel_id && $g['node_id'] === (string) $node['id']);
          }));
          if (count($kept) !== count($grants)) {
            self::save_product_grants($pid, $kept);
          }
        }
      }
      // Ensure every required product has its grant row (the product field).
      foreach ($required as $pid) {
        if (get_post_type($pid) !== 'product') {
          continue;
        }
        $grants = self::get_product_grants($pid);
        $found = false;
        foreach ($grants as &$grant) {
          if ($grant['funnel_id'] === (int) $funnel_id && $grant['node_id'] === (string) $node['id']) {
            $found = true;
            if ($old_default_days !== null && $old_default_days !== $new_default_days
              && (($grant['source'] ?? '') === 'node_default' || (($grant['source'] ?? '') === '' && (int) $grant['days'] === $old_default_days))) {
              $grant['days'] = $new_default_days;
              $grant['source'] = 'node_default';
              self::save_product_grants($pid, $grants);
            }
            break;
          }
        }
        unset($grant);
        if (!$found) {
          $days = absint(get_post_meta($pid, self::ACCESS_DAYS_META, true));
          $source = 'product';
          if ($days <= 0) {
            $days = $new_default_days;
            $source = 'node_default';
          }
          $grants[] = ['funnel_id' => (int) $funnel_id, 'node_id' => (string) $node['id'], 'days' => $days, 'source' => $source];
          self::save_product_grants($pid, $grants);
        }
      }
    }
  }

  /**
   * Add the Chatbot tab to the WooCommerce product editor.
   *
   * @param array $tabs Product data tabs.
   * @return array
   */
  public function product_data_tab($tabs) {
    $tabs['pn_cm_chatbot'] = [
      'label'    => __('Chatbot', 'pn-customers-manager'),
      'target'   => 'pn_cm_chatbot_data',
      'class'    => [],
      'priority' => 82,
    ];
    return $tabs;
  }

  /**
   * Render the Chatbot panel in the product editor.
   */
  public function product_data_panel() {
    global $post;
    $product_id = $post ? (int) $post->ID : 0;
    $targets = self::get_chatbot_targets();
    $grants = $product_id ? self::get_product_grants($product_id) : [];
    $rows = $grants;
    $rows[] = ['funnel_id' => 0, 'node_id' => '', 'days' => 0];
    ?>
    <div id="pn_cm_chatbot_data" class="panel woocommerce_options_panel">
      <div class="options_group">
        <?php if (get_option(self::FEATURE_OPTION, null) === 'on') : ?>
          <p class="form-field"><?php esc_html_e('Chatbot product access is enabled in Settings > WooCommerce Integration.', 'pn-customers-manager'); ?></p>
        <?php else : ?>
          <?php woocommerce_wp_checkbox([
            'id' => 'pn_cm_chatbot_enable_feature',
            'label' => __('Enable chatbot product access when saving this product', 'pn-customers-manager'),
            'value' => 'yes',
          ]); ?>
        <?php endif; ?>
        <p class="form-field"><?php esc_html_e("Choose which funnel chatbot buying this product unlocks, and for how many days (empty or 0 = unlimited). Saving adds this product to that chatbot's required products and switches it to buyers of specific products; removing a row removes it there too. Repurchases add days to any time still remaining. Days are counted from the purchase date and changing them recalculates previous buyers retroactively, adjusting their remaining time.", 'pn-customers-manager'); ?></p>
        <?php if (!$targets) : ?>
          <p class="form-field"><?php esc_html_e('No funnel chatbot found yet. Create a chatbot node in a funnel first, or choose required products in the chatbot node and it will appear here.', 'pn-customers-manager'); ?></p>
        <?php endif; ?>
        <div id="pn-cm-chatbot-grants">
          <?php foreach ($rows as $row) :
            $selected = $row['funnel_id'] ? $row['funnel_id'] . '|' . $row['node_id'] : '';
            ?>
            <p class="form-field pn-cm-chatbot-grant-row">
              <label><?php esc_html_e('Funnel chatbot', 'pn-customers-manager'); ?></label>
              <select aria-label="Funnel chatbot" name="pn_cm_chatbot_grant_target[]" class="select short">
                <option value=""><?php esc_html_e('Do not grant chatbot access', 'pn-customers-manager'); ?></option>
                <?php foreach ($targets as $target) :
                  $value = $target['funnel_id'] . '|' . $target['node_id'];
                  ?>
                  <option value="<?php echo esc_attr($value); ?>" <?php selected($selected, $value); ?>><?php echo esc_html($target['funnel_title'] . ' — ' . $target['node_label']); ?></option>
                <?php endforeach; ?>
              </select>
              <input type="number" name="pn_cm_chatbot_grant_days[]" min="0" step="1" placeholder="0" value="<?php echo esc_attr($row['days'] ? $row['days'] : ''); ?>" style="width:90px" aria-label="<?php esc_attr_e('Chatbot access days', 'pn-customers-manager'); ?>" />
            </p>
          <?php endforeach; ?>
        </div>
        <p class="form-field">
          <button type="button" class="button" id="pn-cm-chatbot-grant-add"><?php esc_html_e('Add chatbot', 'pn-customers-manager'); ?></button>
        </p>
        <script>
        document.getElementById('pn-cm-chatbot-grant-add').addEventListener('click', function () {
          var rows = document.querySelectorAll('#pn-cm-chatbot-grants .pn-cm-chatbot-grant-row');
          if (!rows.length) return;
          var clone = rows[rows.length - 1].cloneNode(true);
          clone.querySelector('select').value = '';
          clone.querySelector('input[type="number"]').value = '';
          document.getElementById('pn-cm-chatbot-grants').appendChild(clone);
        });
        </script>
        <?php
        woocommerce_wp_text_input([
          'id'                => self::ACCESS_DAYS_META,
          'label'             => __('Default days for other WooCommerce modes', 'pn-customers-manager'),
          'description'       => __('Fallback days when access comes from any purchase or a product category instead of a funnel chatbot row above. Empty or 0 = unlimited.', 'pn-customers-manager'),
          'type'              => 'number',
          'custom_attributes' => ['min' => '0', 'step' => '1'],
          'placeholder'       => '0',
          'value'             => $product_id ? get_post_meta($product_id, self::ACCESS_DAYS_META, true) : '',
        ]);
        ?>
      </div>
    </div>
    <?php
  }

  /**
   * Save the product chatbot access days.
   *
   * @param int $product_id Product ID.
   */
  public function save_product_meta($product_id) {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by WooCommerce in its save_post hook.
    if (!current_user_can('edit_post', $product_id)) {
      return;
    }
    // Only touch chatbot grants/days when the Chatbot panel was
    // actually submitted. Saves without its fields (quick edit, bulk
    // edit, REST, imports, other plugins) used to delete every grant
    // row and unlink the product from its chatbots. pn-cm-chatbot-subs-count-fix-20261221
    if (!isset($_POST['pn_cm_chatbot_grant_target']) && !isset($_POST[self::ACCESS_DAYS_META])) {
      return;
    }
    // phpcs:disable WordPress.Security.NonceVerification.Missing
    $days = isset($_POST[self::ACCESS_DAYS_META]) ? absint(wp_unslash($_POST[self::ACCESS_DAYS_META])) : 0;
    if ($days > 0) {
      update_post_meta($product_id, self::ACCESS_DAYS_META, $days);
    } else {
      delete_post_meta($product_id, self::ACCESS_DAYS_META);
    }
    $old_grants = self::get_product_grants($product_id);
    $new_grants = [];
    if (isset($_POST['pn_cm_chatbot_grant_target']) && is_array($_POST['pn_cm_chatbot_grant_target'])) {
      $targets = wp_unslash($_POST['pn_cm_chatbot_grant_target']); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value parsed/sanitized below.
      $grant_days = isset($_POST['pn_cm_chatbot_grant_days']) && is_array($_POST['pn_cm_chatbot_grant_days']) ? wp_unslash($_POST['pn_cm_chatbot_grant_days']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint below.
      $valid = [];
      foreach (self::get_chatbot_targets() as $target) {
        $valid[$target['funnel_id'] . '|' . $target['node_id']] = $target;
      }
      foreach ($targets as $i => $value) {
        $value = sanitize_text_field($value);
        if ($value === '' || !isset($valid[$value])) {
          continue;
        }
        $new_grants[$value] = [
          'funnel_id' => $valid[$value]['funnel_id'],
          'node_id'   => $valid[$value]['node_id'],
          'days'      => isset($grant_days[$i]) ? absint($grant_days[$i]) : 0,
          'source'    => 'product',
        ];
      }
    }
    $new_grants = array_values($new_grants);
    self::save_product_grants($product_id, $new_grants);
    if ($new_grants || $days > 0 || !empty($_POST['pn_cm_chatbot_enable_feature'])) {
      self::enable_product_access();
    }
    self::sync_product_grants_to_funnels($product_id, $old_grants, $new_grants);
    // phpcs:enable WordPress.Security.NonceVerification.Missing
  }

  /**
   * Category add-form field: chatbot access days fallback.
   */
  public function category_add_field() {
    ?>
    <div class="form-field">
      <label for="pn-cm-chatbot-access-days"><?php esc_html_e('Chatbot access days', 'pn-customers-manager'); ?></label>
      <input type="number" id="pn-cm-chatbot-access-days" name="<?php echo esc_attr(self::ACCESS_DAYS_META); ?>" min="0" step="1" placeholder="0" />
      <p><?php esc_html_e('Fallback used when a product in this category has no chatbot access days of its own. Leave empty or 0 for unlimited access.', 'pn-customers-manager'); ?></p>
      <?php wp_nonce_field('pn_cm_chatbot_access_days', 'pn_cm_chatbot_access_days_nonce'); ?>
    </div>
    <?php
  }

  /**
   * Category edit-form field: chatbot access days fallback.
   *
   * @param WP_Term $term Category term.
   */
  public function category_edit_field($term) {
    ?>
    <tr class="form-field">
      <th scope="row"><label for="pn-cm-chatbot-access-days"><?php esc_html_e('Chatbot access days', 'pn-customers-manager'); ?></label></th>
      <td>
        <input type="number" id="pn-cm-chatbot-access-days" name="<?php echo esc_attr(self::ACCESS_DAYS_META); ?>" min="0" step="1" placeholder="0" value="<?php echo esc_attr(get_term_meta($term->term_id, self::ACCESS_DAYS_META, true)); ?>" />
        <p class="description"><?php esc_html_e('Fallback used when a product in this category has no chatbot access days of its own. Leave empty or 0 for unlimited access.', 'pn-customers-manager'); ?></p>
        <?php wp_nonce_field('pn_cm_chatbot_access_days', 'pn_cm_chatbot_access_days_nonce'); ?>
      </td>
    </tr>
    <?php
  }

  /**
   * Save the category chatbot access days.
   *
   * @param int $term_id Category term ID.
   */
  public function save_category_meta($term_id) {
    if (!isset($_POST['pn_cm_chatbot_access_days_nonce'], $_POST[self::ACCESS_DAYS_META])) {
      return;
    }
    if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pn_cm_chatbot_access_days_nonce'])), 'pn_cm_chatbot_access_days')) {
      return;
    }
    if (!current_user_can('edit_term', $term_id)) {
      return;
    }
    $days = absint(wp_unslash($_POST[self::ACCESS_DAYS_META]));
    if ($days > 0) {
      update_term_meta($term_id, self::ACCESS_DAYS_META, $days);
    } else {
      delete_term_meta($term_id, self::ACCESS_DAYS_META);
    }
  }

  /**
   * Resolve the access days granted by one purchased item.
   *
   * Product (variation first) wins, then the longest category fallback
   * among $category_ids, then the chatbot node default. 0 = unlimited.
   *
   * @param int   $product_id   Product ID.
   * @param int   $variation_id Variation ID, 0 if none.
   * @param int[] $category_ids Categories to consider for the fallback.
   * @param array $config       Chatbot node config.
   * @return int
   */
  private static function resolve_access_days($product_id, $variation_id, $category_ids, $config) {
    if ($variation_id) {
      $days = absint(get_post_meta($variation_id, self::ACCESS_DAYS_META, true));
      if ($days > 0) {
        return $days;
      }
    }
    $days = absint(get_post_meta($product_id, self::ACCESS_DAYS_META, true));
    if ($days > 0) {
      return $days;
    }
    $category_days = 0;
    foreach ((array) $category_ids as $category_id) {
      $category_days = max($category_days, absint(get_term_meta((int) $category_id, self::ACCESS_DAYS_META, true)));
    }
    if ($category_days > 0) {
      return $category_days;
    }
    return isset($config['cb_access_default_days']) ? absint($config['cb_access_default_days']) : 0;
  }

  /**
   * Purchase-based access status, stacking every qualifying grant so
   * repurchases add days to any time still remaining.
   *
   * @return array{access:bool,unlimited:bool,expiry:?int,remaining_days:int}
   */
  public static function woo_access_status($config, $mode, $funnel_id = 0, $node_id = '', $user_id = 0, $only_product_id = 0) {
    $status = ['access' => false, 'unlimited' => false, 'expiry' => null, 'remaining_days' => 0];
    $user_id = $user_id ? (int) $user_id : get_current_user_id();
    if (!$user_id || !class_exists('WooCommerce') || !self::product_access_enabled()) {
      return $status;
    }
    // Admin adjustment override (Statistics > edit access) wins.
    $adjustment = ($funnel_id && $node_id !== '') ? self::get_access_adjustment($user_id, (int) $funnel_id, (string) $node_id) : null;
    if (is_array($adjustment) && isset($adjustment['override'])) {
      if ($adjustment['override'] === 'unlimited') {
        return ['access' => true, 'unlimited' => true, 'expiry' => null, 'remaining_days' => 0];
      }
      if ($adjustment['override'] === 'none') {
        return $status;
      }
      if (is_numeric($adjustment['override'])) {
        $override_ts = (int) $adjustment['override'];
        $override_now = time();
        return [
          'access' => $override_ts >= $override_now,
          'unlimited' => false,
          'expiry' => $override_ts,
          'remaining_days' => $override_ts >= $override_now ? max(1, (int) ceil(($override_ts - $override_now) / DAY_IN_SECONDS)) : 0,
        ];
      }
    }
    $required_products = isset($config['cb_access_woo_products']) ? array_map('absint', (array) $config['cb_access_woo_products']) : [];
    $required_cats     = isset($config['cb_access_woo_categories']) ? array_map('absint', (array) $config['cb_access_woo_categories']) : [];
    if (($mode === 'woo_product' && empty($required_products)) || ($mode === 'woo_category' && empty($required_cats))) {
      // Legacy behaviour: an empty required list does not restrict.
      return ['access' => true, 'unlimited' => true, 'expiry' => null, 'remaining_days' => 0];
    }
    $orders = wc_get_orders([
      'customer_id' => $user_id,
      'status'      => ['completed', 'processing'],
      'limit'       => -1,
      'orderby'     => 'date',
      'order'       => 'ASC',
    ]);
    $now = time();
    $expiry = null;
    foreach ($orders as $order) {
      if (!$order) {
        continue;
      }
      // Count from the purchase date (paid, else order creation), never completion.
      $start_date = $order->get_date_paid() ?: $order->get_date_created();
      $start = $start_date ? $start_date->getTimestamp() : $now;
      if ($start > $now) {
        continue;
      }
      foreach ($order->get_items() as $item) {
        $product_id   = (int) $item->get_product_id();
        $variation_id = (int) $item->get_variation_id();
        $product_cats = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']);
        $product_cats = is_wp_error($product_cats) ? [] : array_map('absint', $product_cats);
        $fallback_cats = $product_cats;
        $qualifies = false;
        if ($only_product_id > 0) {
          // Strict per-product counting (statistics): only this exact
          // product/variation (or a variation of it) qualifies, and no
          // category-fallback days apply. pn-cm-chatbot-conversations-fix-20261221
          $parent_id = $variation_id ? (int) get_post_field('post_parent', $variation_id) : 0;
          $qualifies = ($product_id === (int) $only_product_id || $variation_id === (int) $only_product_id || $parent_id === (int) $only_product_id);
          $fallback_cats = [];
        } elseif ($mode === 'woo_customers') {
          $qualifies = true;
        } elseif ($mode === 'woo_product') {
          $qualifies = in_array($product_id, $required_products, true) || in_array($variation_id, $required_products, true);
        } elseif ($mode === 'woo_category') {
          $fallback_cats = array_values(array_intersect($required_cats, $product_cats));
          $qualifies = !empty($fallback_cats);
        }
        // A product grant for this exact funnel chatbot always qualifies.
        $grant_days = null;
        if ($funnel_id && $node_id !== '' && ($only_product_id <= 0 || $qualifies)) {
          foreach (array_filter([$variation_id, $product_id]) as $pid) {
            foreach (self::get_product_grants($pid) as $grant) {
              if ($grant['funnel_id'] === (int) $funnel_id && $grant['node_id'] === (string) $node_id) {
                $qualifies = true;
                $grant_days = $grant['days'];
                break 2;
              }
            }
          }
        }
        if (!$qualifies) {
          continue;
        }
        $days = $grant_days !== null ? $grant_days : self::resolve_access_days($product_id, $variation_id, $fallback_cats, $config);
        if ($days <= 0) {
          // Unlimited for buyers of this qualifying product only.
          $unlimited_grant = true;
          break 2;
        }
        $grant_seconds = $days * DAY_IN_SECONDS * max(1, (int) $item->get_quantity());
        $expiry = ($expiry === null || $start > $expiry) ? $start + $grant_seconds : $expiry + $grant_seconds;
      }
    }
    if (!empty($unlimited_grant)) {
      return ['access' => true, 'unlimited' => true, 'expiry' => null, 'remaining_days' => 0];
    }
    if (is_array($adjustment) && !empty($adjustment['offset']) && $expiry !== null) {
      $expiry += (int) $adjustment['offset'];
    }
    $status['expiry'] = $expiry;
    $status['access'] = $expiry !== null && $expiry >= $now;
    $status['remaining_days'] = $status['access'] ? max(1, (int) ceil(($expiry - $now) / DAY_IN_SECONDS)) : 0;
    return $status;
  }

  const ADJUST_META = '_pn_cm_chatbot_access_adjustments';

  /** Stored admin adjustment for one user + funnel chatbot, or null. */
  public static function get_access_adjustment($user_id, $funnel_id, $node_id) {
    $all = get_user_meta((int) $user_id, self::ADJUST_META, true);
    $key = (int) $funnel_id . '|' . (string) $node_id;
    return (is_array($all) && isset($all[$key]) && is_array($all[$key])) ? $all[$key] : null;
  }

  private static function save_access_adjustment($user_id, $funnel_id, $node_id, $adjustment) {
    $all = get_user_meta((int) $user_id, self::ADJUST_META, true);
    if (!is_array($all)) {
      $all = [];
    }
    $key = (int) $funnel_id . '|' . (string) $node_id;
    if ($adjustment === null) {
      unset($all[$key]);
    } else {
      $all[$key] = $adjustment;
    }
    if ($all) {
      update_user_meta((int) $user_id, self::ADJUST_META, $all);
    } else {
      delete_user_meta((int) $user_id, self::ADJUST_META);
    }
  }

  /**
   * Admin AJAX: edit a subscriber's remaining chatbot access for one
   * funnel chatbot (add/remove/set days, unlimited, revoke, clear).
   * Called via the main dispatcher (manage_options only).
   */
  public static function ajax_adjust_access() {
    $user_id   = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    $funnel_id = isset($_POST['funnel_id']) ? absint($_POST['funnel_id']) : 0;
    $node_id   = isset($_POST['node_id']) ? sanitize_text_field(wp_unslash($_POST['node_id'])) : '';
    $action    = isset($_POST['adjust_action']) ? sanitize_key(wp_unslash($_POST['adjust_action'])) : '';
    $days      = isset($_POST['days']) ? absint($_POST['days']) : 0;
    if (!$user_id || !$funnel_id || $node_id === '' || !get_userdata($user_id)) {
      echo wp_json_encode(['error_key' => 'invalid_request', 'error_content' => esc_html__('Invalid user or chatbot.', 'pn-customers-manager')]);
      exit;
    }
    $target = null;
    foreach (self::get_chatbot_targets() as $candidate) {
      if ($candidate['funnel_id'] === $funnel_id && $candidate['node_id'] === $node_id) {
        $target = $candidate;
        break;
      }
    }
    if (!$target) {
      echo wp_json_encode(['error_key' => 'not_found', 'error_content' => esc_html__('Chatbot not found.', 'pn-customers-manager')]);
      exit;
    }
    $config = $target['config'];
    $mode = $config['cb_access_mode'] ?? 'everyone';
    $adjustment = self::get_access_adjustment($user_id, $funnel_id, $node_id);
    if (!is_array($adjustment)) {
      $adjustment = [];
    }
    $now = time();
    if ($action === 'clear') {
      $adjustment = null;
    } elseif ($action === 'unlimited') {
      $adjustment = ['override' => 'unlimited'];
    } elseif ($action === 'revoke') {
      $adjustment = ['override' => 'none'];
    } elseif ($action === 'set') {
      $adjustment = $days > 0 ? ['override' => $now + $days * DAY_IN_SECONDS] : ['override' => 'none'];
    } elseif ($action === 'add' || $action === 'remove') {
      if ($days <= 0) {
        echo wp_json_encode(['error_key' => 'missing_days', 'error_content' => esc_html__('Enter a number of days first.', 'pn-customers-manager')]);
        exit;
      }
      $delta = ($action === 'add' ? 1 : -1) * $days * DAY_IN_SECONDS;
      $status = self::woo_access_status($config, $mode, $funnel_id, $node_id, $user_id);
      if (!empty($status['unlimited'])) {
        echo wp_json_encode(['error_key' => 'unlimited', 'error_content' => esc_html__('Access is unlimited: set an exact number of remaining days or revoke it instead.', 'pn-customers-manager')]);
        exit;
      }
      if (isset($adjustment['override']) && is_numeric($adjustment['override'])) {
        $new_ts = (int) $adjustment['override'] + $delta;
        $adjustment = $new_ts > $now ? ['override' => $new_ts] : ['override' => 'none'];
      } elseif (!empty($status['expiry'])) {
        $adjustment['offset'] = (isset($adjustment['offset']) ? (int) $adjustment['offset'] : 0) + $delta;
        if ((int) $status['expiry'] + $delta <= $now && $action === 'remove') {
          $adjustment = ['override' => 'none'];
        }
      } elseif ($action === 'add') {
        $adjustment = ['override' => $now + $delta];
      } else {
        $adjustment = ['override' => 'none'];
      }
    } else {
      echo wp_json_encode(['error_key' => 'invalid_action', 'error_content' => esc_html__('Invalid action.', 'pn-customers-manager')]);
      exit;
    }
    self::save_access_adjustment($user_id, $funnel_id, $node_id, $adjustment);
    $status = self::woo_access_status($config, $mode, $funnel_id, $node_id, $user_id);
    echo wp_json_encode([
      'error_key' => '',
      'unlimited' => !empty($status['unlimited']),
      'access' => !empty($status['access']),
      'remaining_days' => !empty($status['unlimited']) ? null : (int) $status['remaining_days'],
      'expiry' => !empty($status['expiry']) ? date_i18n(get_option('date_format'), $status['expiry']) : '',
    ]);
    exit;
  }

  private static function has_woo_access($config, $mode, $funnel_id = 0, $node_id = '') {
    $status = self::woo_access_status($config, $mode, $funnel_id, $node_id);
    return $status['access'];
  }

  /** Human remaining-time label for a status array. */
  public static function access_status_label($status) {
    if (!empty($status['unlimited'])) {
      return __('Unlimited access', 'pn-customers-manager');
    }
    if (empty($status['expiry'])) {
      return '';
    }
    $date = date_i18n(get_option('date_format'), $status['expiry']);
    if (empty($status['access'])) {
      /* translators: %s: expiry date */
      return sprintf(__('Expired on %s', 'pn-customers-manager'), $date);
    }
    if ((int) $status['remaining_days'] === 1) {
      /* translators: %s: expiry date */
      return sprintf(__('1 day remaining (until %s)', 'pn-customers-manager'), $date);
    }
    /* translators: 1: days remaining, 2: expiry date */
    return sprintf(__('%1$d days remaining (until %2$s)', 'pn-customers-manager'), (int) $status['remaining_days'], $date);
  }

  /* ================================================================
   *  My Account endpoint + shortcode: remaining chatbot access
   * ================================================================ */

  public function register_account_endpoint() {
    add_rewrite_endpoint('chatbot-access', EP_ROOT | EP_PAGES);
    if (get_option('pn_cm_chatbot_endpoint_version') !== '1.2.249') {
      flush_rewrite_rules(false);
      update_option('pn_cm_chatbot_endpoint_version', '1.2.249');
    }
  }

  public function account_query_vars($vars) {
    $vars[] = 'chatbot-access';
    return $vars;
  }

  public function account_menu_items($items) {
    if (!self::product_access_enabled()) {
      return $items;
    }
    $logout = $items['customer-logout'] ?? null;
    unset($items['customer-logout']);
    $items['chatbot-access'] = __('Chatbot access', 'pn-customers-manager');
    if ($logout !== null) {
      $items['customer-logout'] = $logout;
    }
    return $items;
  }

  public function render_account_endpoint() {
    echo self::render_access_overview(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in renderer.
  }

  /** Remaining purchase-based access per funnel chatbot for the current user. */
  public static function render_access_overview() {
    if (!is_user_logged_in() || !class_exists('WooCommerce')) {
      return '';
    }
    $rows = '';
    foreach (self::get_chatbot_targets() as $target) {
      $config = $target['config'];
      $mode = $config['cb_access_mode'] ?? 'everyone';
      $status = self::woo_access_status($config, $mode, $target['funnel_id'], $target['node_id']);
      if (empty($status['unlimited']) && empty($status['expiry'])) {
        continue;
      }
      // Unlimited via an empty required list is not a purchase grant.
      if (!empty($status['unlimited']) && (($mode === 'woo_product' && empty($config['cb_access_woo_products'])) || ($mode === 'woo_category' && empty($config['cb_access_woo_categories'])))) {
        continue;
      }
      $rows .= '<tr><td>' . esc_html($target['funnel_title'] . ' — ' . $target['node_label']) . '</td><td>' . esc_html(self::access_status_label($status)) . '</td></tr>';
    }
    if ($rows === '') {
      return '<p>' . esc_html__('You do not have chatbot access from a purchase yet.', 'pn-customers-manager') . '</p>';
    }
    return '<table class="woocommerce-table shop_table"><tbody>' . $rows . '</tbody></table>';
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
      wp_set_script_translations('pn-customers-manager-chatbot-block', 'pn-customers-manager', PN_CUSTOMERS_MANAGER_DIR . 'languages');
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
    $access_result = self::check_access($config, $funnel_id, $node_id);
    if ($access_result !== true) {
      return self::render_access_notice($config, $funnel_id, $node_id, is_string($access_result) ? $access_result : '');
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
            <?php
          if (is_user_logged_in() && !current_user_can('manage_options') && class_exists('WooCommerce')) {
            $pn_cm_status = self::woo_access_status($config, isset($config['cb_access_mode']) ? $config['cb_access_mode'] : 'everyone', $funnel_id, $node_id);
            if (!empty($pn_cm_status['access']) && (!empty($pn_cm_status['unlimited']) || !empty($pn_cm_status['expiry']))) {
              $pn_cm_remaining = !empty($pn_cm_status['unlimited'])
                ? __('unlimited', 'pn-customers-manager')
                : ((int) $pn_cm_status['remaining_days'] === 1
                  ? __('1 day remaining', 'pn-customers-manager')
                  : sprintf(__('%d days remaining', 'pn-customers-manager'), (int) $pn_cm_status['remaining_days'])); // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
              echo '<div class="pn-cm-chatbot-access-remaining" style="font-size:12px;opacity:.85">' . esc_html(sprintf(__('Chatbot access: %s', 'pn-customers-manager'), $pn_cm_remaining)) . '</div>'; // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment
            }
          }
          ?>
          </div>
          <?php if ($display_mode === 'bubble'): ?>
            <button type="button" class="pn-cm-chatbot-close" aria-label="<?php echo esc_attr__('Close', 'pn-customers-manager'); ?>">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
          <?php endif; ?>
        </div>

        <div class="pn-cm-chatbot-messages"></div>

        <div class="pn-cm-chatbot-input-bar">
          <textarea aria-label="Chatbot Message" name="pn_cm_chatbot_message" class="pn-cm-chatbot-input" rows="1" placeholder="<?php echo esc_attr($placeholder); ?>" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-bwignore="true"></textarea>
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
  private static function check_access($config, $funnel_id = 0, $node_id = '') {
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
        if (!empty(array_intersect($allowed_roles, $user->roles)) || self::has_product_grant_access($config, $funnel_id, $node_id)) {
          return true;
        }
        return isset($config['cb_access_denied_roles']) ? $config['cb_access_denied_roles'] : '';

      case 'users':
        if (!is_user_logged_in()) {
          return isset($config['cb_access_denied_users']) ? $config['cb_access_denied_users'] : '';
        }
        $allowed_users = isset($config['cb_access_users']) ? (array) $config['cb_access_users'] : [];
        if (in_array((string) get_current_user_id(), array_map('strval', $allowed_users), true) || self::has_product_grant_access($config, $funnel_id, $node_id)) {
          return true;
        }
        return isset($config['cb_access_denied_users']) ? $config['cb_access_denied_users'] : '';

      case 'woo_customers':
      case 'woo_product':
      case 'woo_category':
        $denied_key = 'cb_access_denied_' . $mode;
        if (!is_user_logged_in() || !class_exists('WooCommerce')) {
          return isset($config[$denied_key]) ? $config[$denied_key] : '';
        }
        if (self::has_woo_access($config, $mode, $funnel_id, $node_id)) {
          return true;
        }
        return isset($config[$denied_key]) ? $config[$denied_key] : '';

      default:
        return true;
    }
  }

  /**
   * Notice shown instead of the chatbot when the visitor cannot use it.
   *
   * Built with the plugin's own call to action (the
   * [pn-customers-manager-call-to-action] shortcode, the same block the
   * Organizations and Invoices sections use for their access notices),
   * with the text and button that match the reason access is missing:
   * guests get a log in button back to this page, buyers-to-be get the
   * product or category that includes access, and role/user
   * restrictions get a plain explanation.
   *
   * @param array  $config         Node config.
   * @param int    $funnel_id      Funnel ID.
   * @param string $node_id        Node ID.
   * @param string $custom_message The node's own access denied message
   *                               (cb_access_denied_* setting), if set.
   * @return string CTA HTML.
   */
  /**
   * Whether the UsersPN login popup can be opened in place: UsersPN
   * is active, its profile popup is not disabled, and its "redirect
   * to a page" mode is not active with a valid page (in that mode
   * UsersPN itself sends guests to that page instead of printing
   * the popup, mirroring its own guest template conditions).
   *
   * @return bool
   */
  private static function userspn_login_popup_available() {
    if (!defined('USERSPN_VERSION')) {
      return false;
    }
    if (get_option('userspn_disabled') === 'on') {
      return false;
    }
    if (get_option('userspn_profile_redirect_page') === 'on') {
      $redirect_page_id = get_option('userspn_profile_redirect_page_id');
      if (!empty($redirect_page_id) && get_permalink($redirect_page_id)) {
        return false;
      }
    }
    return true;
  }

  private static function render_access_notice($config, $funnel_id, $node_id, $custom_message = '') {
    $mode = isset($config['cb_access_mode']) ? $config['cb_access_mode'] : 'everyone';
    $content = trim((string) $custom_message);

    $icon        = 'lock';
    $title       = '';
    $button_text = '';
    $button_link = '';
    $button_userspn_popup = false;

    if (!is_user_logged_in()) {
      // Guests: log in first; when access comes with a purchase, say
      // what includes it so the requirement is clear before logging in.
      $title = __('Log in to use this chatbot', 'pn-customers-manager');
      if ($content === '') {
        $content   = __('Please log in to use the chatbot.', 'pn-customers-manager');
        $inclusion = self::access_inclusion_sentence($config, $funnel_id, $node_id);
        if ($inclusion !== '') {
          $content .= ' ' . $inclusion;
        }
      }
      $current_url = get_permalink();
      $button_text = __('Log in', 'pn-customers-manager');
      if (self::userspn_login_popup_available()) {
        // UsersPN is active and prints its profile popup (login tab)
        // in the footer of every page: open it in place through its
        // official trigger instead of leaving for wp-login.php.
        $button_link = '#';
        $button_userspn_popup = true;
      } else {
        $button_link = wp_login_url($current_url ? $current_url : home_url('/'));
      }
    } elseif ($mode === 'woo_product' || $mode === 'woo_category' || $mode === 'woo_customers') {
      // Logged in but without the purchase that grants access.
      $icon    = 'shopping_bag';
      $title   = __('Access restricted', 'pn-customers-manager');
      $product = ($mode === 'woo_product') ? self::access_notice_product($config, $funnel_id, $node_id) : null;
      if ($mode === 'woo_category' && !$product) {
        // Category-mode nodes can also carry required products (the
        // Chatty node in production does); they name the access too.
        $product = self::access_notice_product($config, $funnel_id, $node_id);
      }
      $category = ($mode === 'woo_category') ? self::access_notice_category($config) : null;
      if ($product) {
        if ($content === '') {
          /* translators: %s: product name */
          $content = sprintf(__('Access is included with %s.', 'pn-customers-manager'), $product['title']);
        }
        $button_text = __('Buy product', 'pn-customers-manager');
        $button_link = $product['url'];
      } elseif ($category) {
        if ($content === '') {
          /* translators: %s: product category name */
          $content = sprintf(__('Access is included with products from the %s category.', 'pn-customers-manager'), $category['name']);
        }
        $button_text = __('View category', 'pn-customers-manager');
        $button_link = $category['url'];
      } else {
        // Any-purchase mode, or the required product/category no longer
        // exists: fall back to the shop.
        if ($content === '') {
          if ($mode === 'woo_product') {
            $content = __('This chatbot is available to buyers of specific products.', 'pn-customers-manager');
          } elseif ($mode === 'woo_category') {
            $content = __('This chatbot is available to buyers of specific product categories.', 'pn-customers-manager');
          } else {
            $content = __('This chatbot is available to customers who have made a purchase.', 'pn-customers-manager');
          }
        }
        if (class_exists('WooCommerce')) {
          $shop_url = wc_get_page_permalink('shop');
          if ($shop_url) {
            $button_text = __('Visit our shop', 'pn-customers-manager');
            $button_link = $shop_url;
          }
        }
      }
    } else {
      // Roles / specific users: nothing to buy and already logged in,
      // so the notice is a plain explanation with no button.
      $icon  = 'admin_panel_settings';
      $title = __('Access restricted', 'pn-customers-manager');
      if ($content === '') {
        $content = __('This chatbot is not available for your account.', 'pn-customers-manager');
      }
    }

    $cta = '[pn-customers-manager-call-to-action'
      . ' pn_customers_manager_call_to_action_icon="' . esc_attr($icon) . '"'
      . ' pn_customers_manager_call_to_action_title="' . esc_attr($title) . '"';
    if ($content !== '') {
      $cta .= ' pn_customers_manager_call_to_action_content="' . esc_attr($content) . '"';
    }
    if ($button_text !== '' && $button_link !== '') {
      $cta .= ' pn_customers_manager_call_to_action_button_link="' . esc_url($button_link) . '"'
        . ' pn_customers_manager_call_to_action_button_text="' . esc_attr($button_text) . '"';
      if ($button_userspn_popup) {
        $cta .= ' pn_customers_manager_call_to_action_button_class="userspn-profile-popup-btn"'
          . ' pn_customers_manager_call_to_action_button_data_key="data-userspn-action"'
          . ' pn_customers_manager_call_to_action_button_data_value="login"';
      }
    }
    $cta .= ']';

    // The notice reuses the call-to-action markup, whose styles live in
    // the main stylesheet. That stylesheet is only enqueued on pages
    // detected as CRM pages, and a denied chatbot can be the only CRM
    // element on a page (or be embedded outside the post content, where
    // the detection cannot see it), so enqueue it here as well; styles
    // enqueued while content renders are printed in the footer, and
    // WordPress deduplicates by handle when it is already on its way.
    if (!wp_style_is('pn-customers-manager', 'enqueued')) {
      $pn_customers_manager_main_css_path = PN_CUSTOMERS_MANAGER_DIR . 'assets/css/pn-customers-manager.css';
      wp_enqueue_style('pn-customers-manager', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager.css', [], file_exists($pn_customers_manager_main_css_path) ? filemtime($pn_customers_manager_main_css_path) : PN_CUSTOMERS_MANAGER_VERSION);
    }
    if (!wp_style_is('wph-material-icons-outlined', 'enqueued')) {
      wp_enqueue_style('wph-material-icons-outlined', PN_CUSTOMERS_MANAGER_URL . 'assets/css/material-icons-outlined.min.css', [], PN_CUSTOMERS_MANAGER_VERSION, 'all');
    }

    return do_shortcode($cta);
  }

  /**
   * "Access is included with ..." sentence for guests, matching the
   * purchase requirement of the node (empty when access is not
   * purchase-based).
   *
   * @param array  $config    Node config.
   * @param int    $funnel_id Funnel ID.
   * @param string $node_id   Node ID.
   * @return string
   */
  private static function access_inclusion_sentence($config, $funnel_id, $node_id) {
    $mode = isset($config['cb_access_mode']) ? $config['cb_access_mode'] : 'everyone';

    if ($mode === 'woo_customers') {
      return __('Access is included with any purchase.', 'pn-customers-manager');
    }

    if ($mode === 'woo_product' || $mode === 'woo_category') {
      $product = self::access_notice_product($config, $funnel_id, $node_id);
      if ($product) {
        /* translators: %s: product name */
        return sprintf(__('Access is included with %s.', 'pn-customers-manager'), $product['title']);
      }
      if ($mode === 'woo_category') {
        $category = self::access_notice_category($config);
        if ($category) {
          /* translators: %s: product category name */
          return sprintf(__('Access is included with products from the %s category.', 'pn-customers-manager'), $category['name']);
        }
      }
    }

    return '';
  }

  /**
   * First product linked to the node: the node's required products
   * first, then products that grant this chatbot from their own
   * Chatbot tab.
   *
   * @param array  $config    Node config.
   * @param int    $funnel_id Funnel ID.
   * @param string $node_id   Node ID.
   * @return array|null ['id' => int, 'title' => string, 'url' => string]
   */
  private static function access_notice_product($config, $funnel_id, $node_id) {
    $ids = isset($config['cb_access_woo_products']) ? array_map('absint', (array) $config['cb_access_woo_products']) : [];
    foreach ($ids as $product_id) {
      if ($product_id && get_post_type($product_id) === 'product' && get_post_status($product_id) === 'publish') {
        $url = get_permalink($product_id);
        if ($url) {
          return ['id' => $product_id, 'title' => get_the_title($product_id), 'url' => $url];
        }
      }
    }

    if ($funnel_id && $node_id !== '') {
      $grant_ids = get_posts([
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'orderby'        => 'title',
        'order'          => 'ASC',
      ]);
      foreach ((array) $grant_ids as $product_id) {
        foreach (self::get_product_grants($product_id) as $grant) {
          if ($grant['funnel_id'] === (int) $funnel_id && $grant['node_id'] === (string) $node_id) {
            $url = get_permalink($product_id);
            if ($url) {
              return ['id' => (int) $product_id, 'title' => get_the_title($product_id), 'url' => $url];
            }
          }
        }
      }
    }

    return null;
  }

  /**
   * First required product category of the node.
   *
   * @param array $config Node config.
   * @return array|null ['id' => int, 'name' => string, 'url' => string]
   */
  private static function access_notice_category($config) {
    $ids = isset($config['cb_access_woo_categories']) ? array_map('absint', (array) $config['cb_access_woo_categories']) : [];
    foreach ($ids as $term_id) {
      if (!$term_id) {
        continue;
      }
      $term = get_term($term_id, 'product_cat');
      if ($term && !is_wp_error($term)) {
        $url = get_term_link($term, 'product_cat');
        if ($url && !is_wp_error($url)) {
          return ['id' => $term_id, 'name' => $term->name, 'url' => $url];
        }
      }
    }

    return null;
  }

  /** Product-grant access as an alternative to role/user restrictions. */
  private static function has_product_grant_access($config, $funnel_id, $node_id) {
    if (!is_user_logged_in() || !$funnel_id || $node_id === '') {
      return false;
    }
    $status = self::woo_access_status($config, 'product_grant', $funnel_id, $node_id);
    return $status['access'];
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
    $access = self::check_access($config, $funnel_id, $node_id);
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

    // ── UsersPN profile integration ──
    // When the node enables it and the visitor is a logged-in user,
    // the bot first collects the UsersPN profile fields the user has
    // not filled yet (answers are stored in the UsersPN profile) and
    // the known profile data is injected as context below.
    $upn_fields  = [];
    $upn_user_id = get_current_user_id();
    if ($upn_user_id && class_exists('PN_CUSTOMERS_MANAGER_Chatbot_UsersPN') && PN_CUSTOMERS_MANAGER_Chatbot_UsersPN::is_enabled_for($config)) {
      $upn_fields = PN_CUSTOMERS_MANAGER_Chatbot_UsersPN::participating_fields($config);
    }

    if (!empty($upn_fields)) {
      // May answer the request directly with the next profile
      // question (and exit); returns normally when the conversation
      // should continue with the AI.
      self::userspn_collection_step($upn_user_id, $funnel_id, $node_id, $session_id, $message, $history_arr, $upn_fields, $config);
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

    // UsersPN profile context: known data is sent with every
    // conversation so the bot never has to ask for it again.
    if (!empty($upn_fields)) {
      $upn_block = PN_CUSTOMERS_MANAGER_Chatbot_UsersPN::context_block($upn_user_id, $upn_fields);
      if ($upn_block !== '') {
        $system_parts[] = $upn_block;
      }
    }

    // Web search capability.
    if (!empty($config['cb_web_search'])) {
      $system_parts[] = "WEB SEARCH:\nYou have access to a web_search tool. Use it when the user asks about current events, real-time data, or information you are not confiofnt about. Su not guess — search instead. After receiving search results, synthesize the information into a helpful answer and cite sources when relevant.";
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

    $tools = [];
    if ($web_search) {
      $tools = array_merge($tools, self::get_web_search_tool_definition());
    }
    if (!empty($upn_fields)) {
      // Lets the model store profile values the user volunteers or
      // corrects mid-conversation in the UsersPN profile.
      $tools = array_merge($tools, PN_CUSTOMERS_MANAGER_Chatbot_UsersPN::tool_definition($upn_fields));
    }
    $reply = self::call_ai($messages, $model, $temperature, $max_tokens, $tools);

    // Handle tool call loop (web search, profile updates).
    if (!empty($tools) && is_array($reply) && !empty($reply['tool_calls'])) {
      $tool_results = self::execute_tool_calls($reply['tool_calls'], ['user_id' => $upn_user_id, 'upn_fields' => $upn_fields]);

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
   * UsersPN profile collection step.
   *
   * Drives the "ask for the missing profile fields" flow at the
   * start of a conversation. When the step answers the request with
   * a profile question it sends the JSON response and exits (via
   * userspn_server_reply()); when the profile is complete, or the
   * last pending answer was just stored, it simply returns and the
   * message continues to the AI with the profile context.
   *
   * @param int    $user_id     Logged-in user ID.
   * @param int    $funnel_id   Funnel ID.
   * @param string $node_id     Chatbot node ID.
   * @param string $session_id  Chat session ID.
   * @param string $message     Current user message.
   * @param array  $history_arr Decoded history sent by the client.
   * @param array  $fields      Participating UsersPN profile fields.
   * @param array  $config      Chatbot node config (for AI fallback).
   */
  private static function userspn_collection_step($user_id, $funnel_id, $node_id, $session_id, $message, $history_arr, $fields, $config = []) {
    $upn = 'PN_CUSTOMERS_MANAGER_Chatbot_UsersPN';

    $by_id = [];
    foreach ($fields as $field) {
      $by_id[$field['id']] = $field;
    }

    $state = $upn::get_state($user_id, $funnel_id, $node_id, $session_id);

    // ── The user is answering a pending profile question ──
    if ($state['pending'] !== '' && isset($by_id[$state['pending']])) {
      $field    = $by_id[$state['pending']];
      $attempts = isset($state['attempts']) ? (int) $state['attempts'] : 0;

      // How this exchange ends: 'saved' or 'skipped' advance to the
      // next field. $prefix is a note prepended to the next question
      // ('' keeps the previous behaviour for a plain save or skip).
      $outcome = '';
      $prefix  = '';

      $skip_note = __('No problem, we will leave that one for now. You can complete it whenever you want from your profile.', 'pn-customers-manager');

      if ($upn::is_skip_message($message)) {
        $outcome = 'skipped';
      } elseif ($upn::is_dont_know_in_collection($message)) {
        // "I don't know" is never stored as a value, in any field
        // type: it skips the field, with a friendlier note than a
        // plain skip. Inside the collection step the broad
        // contains-a-stem detector is used, and it runs BEFORE any
        // validation or AI interpretation, so the answer can never
        // be matched against the options, interpreted or explained
        // away by the AI instead of skipping.
        $outcome = 'skipped';
        $prefix  = $skip_note;
      } elseif ($attempts >= 2) {
        // Hard anti-loop cap, enforced by construction: two
        // exchanges were already spent on this field without a
        // saved value, so the field is skipped BEFORE validating,
        // interpreting or generating any other reply.
        $outcome = 'skipped';
        $prefix  = $skip_note;
      } else {
        if ($upn::is_choice_field($field)) {
          $check = $upn::sanitize_answer($field, $message);
          if (!$check['ok']) {
            // Deterministic matching was not enough: let the node's own
            // AI model interpret the free-text answer against the full
            // option list. Only a validated canonical option value is
            // ever accepted — free text is never stored in a choice
            // field.
            $interpreted = self::userspn_interpret_choice_answer($field, $message, $config);
            if ($interpreted !== null) {
              $check = ['ok' => true, 'value' => $interpreted, 'error' => ''];
            }
          }
        } elseif ($upn::is_question_message($message)) {
          // A question about the field is not an answer: never store
          // it as the value of a free-text field.
          $check = ['ok' => false, 'value' => null, 'error' => ''];
        } else {
          $check = $upn::sanitize_answer($field, $message);
        }

        if ($check['ok']) {
          $upn::save_value($user_id, $field, $check['value']);
          $outcome = 'saved';
        } else {
          // Every path that neither saves nor skips spends one
          // exchange on this field — failed validation, an AI
          // interpretation that produced no value, a question
          // answered with help — and they all converge here, so
          // this is the single place where the counter grows.
          $attempts++;

          if ($attempts >= 2) {
            // The cap is reached: skip the field now, BEFORE the
            // help or the validation error for this exchange is
            // generated. No reply path can outrun the cap.
            $outcome = 'skipped';
            $prefix  = $skip_note;
          } else {
            // First exchange without a valid answer: help (when
            // the message is a question) or explain the error, and
            // ask the field once more. The spent attempt is
            // recorded, so the next miss reaches the cap above and
            // skips the field instead of looping.
            $state['attempts'] = $attempts;
            $upn::set_state($user_id, $funnel_id, $node_id, $session_id, $state);

            if ($upn::is_question_message($message)) {
              $reply = self::userspn_field_help($field, $message, $config) . "\n\n" . $upn::question_for($field);
            } else {
              $reply = $check['error'] . "\n\n" . $upn::question_for($field);
            }
            self::userspn_server_reply(
              $funnel_id,
              $node_id,
              $session_id,
              $history_arr,
              $message,
              $reply
            );
          }
        }
      }

      if ($outcome === 'skipped' && !in_array($field['id'], $state['skipped'], true)) {
        $state['skipped'][] = $field['id'];
      }

      $state['pending']  = '';
      $state['attempts'] = 0;

      $missing = $upn::missing_fields($user_id, $fields, $state['skipped']);
      if (!empty($missing)) {
        $next             = $missing[0];
        $state['pending'] = $next['id'];
        $upn::set_state($user_id, $funnel_id, $node_id, $session_id, $state);

        $reply = $upn::question_for($next, $next['section'] !== '' && $next['section'] !== $field['section']);
        if ($outcome === 'saved') {
          $reply = __('Thanks, saved.', 'pn-customers-manager') . "\n\n" . $reply;
        } elseif ($prefix !== '') {
          $reply = $prefix . "\n\n" . $reply;
        }
        self::userspn_server_reply($funnel_id, $node_id, $session_id, $history_arr, $message, $reply);
      }

      // No missing fields remain: mark the session as done.
      $state['done'] = true;
      $upn::set_state($user_id, $funnel_id, $node_id, $session_id, $state);

      if ($outcome === 'skipped') {
        // The skipped field was the last missing one, so there is
        // no next question to attach the closing note to. The step
        // sends the note itself and exits: returning here would
        // hand the visitor's message to the node's general AI,
        // whose own prompt can explain the field again and re-ask
        // it. In 1.2.289 that fall-through is exactly what made a
        // detected "I don't know" — and the attempt cap — look as
        // if nothing had happened: the skip was recorded, but the
        // flow was already marked done, so the counter never saw
        // another message and the AI kept asking.
        self::userspn_server_reply(
          $funnel_id,
          $node_id,
          $session_id,
          $history_arr,
          $message,
          $prefix !== '' ? $prefix : $skip_note
        );
      }

      // A value was just stored for the last field: let this
      // message continue to the AI, as before.
      return;
    }

    // ── Conversation start: ask the first missing field ──
    if ($state['done'] || $session_id === '') {
      return;
    }

    foreach ($history_arr as $msg) {
      if (isset($msg['role']) && $msg['role'] === 'user') {
        // Not a fresh conversation; never hijack it mid-way. The
        // known data is still injected as context by the caller.
        $state['done'] = true;
        $upn::set_state($user_id, $funnel_id, $node_id, $session_id, $state);
        return;
      }
    }

    $missing = $upn::missing_fields($user_id, $fields, $state['skipped']);
    if (empty($missing)) {
      $state['done'] = true;
      $upn::set_state($user_id, $funnel_id, $node_id, $session_id, $state);
      return;
    }

    $first              = $missing[0];
    $state['pending']   = $first['id'];
    $state['attempts']  = 0;
    $upn::set_state($user_id, $funnel_id, $node_id, $session_id, $state);

    $reply = __('Before we start, I would like to complete your profile so I can help you better.', 'pn-customers-manager')
      . "\n\n" . $upn::question_for($first, true);

    self::userspn_server_reply($funnel_id, $node_id, $session_id, $history_arr, $message, $reply);
  }

  /**
   * Interpret a free-text answer to a choice field with the node's
   * own AI model.
   *
   * The model gets a short, closed prompt (the field question, the
   * full option list and the visitor's answer) and must answer with
   * only the option — or options, for multiple-choice fields — the
   * visitor meant, or NONE. Its output is validated token by token
   * against the real options through the same deterministic matcher
   * used for typed answers, and only canonical option values are
   * returned: free text is never stored in a choice field.
   *
   * @param array  $field   Normalized UsersPN profile field (choice).
   * @param string $message Visitor's free-text answer.
   * @param array  $config  Chatbot node config.
   * @return string|array|null Canonical option value (array for
   *                           multiple-choice fields), or null when
   *                           the AI is not configured, fails, or its
   *                           answer does not match any real option.
   */
  private static function userspn_interpret_choice_answer($field, $message, $config) {
    $options = isset($field['options']) && is_array($field['options']) ? $field['options'] : [];
    if (empty($options)) {
      return null;
    }

    $model = isset($config['cb_ai_model']) && $config['cb_ai_model'] !== '' ? $config['cb_ai_model'] : 'gpt-4o-mini';

    $list = implode("\n", array_map(function ($label) {
      return '- ' . $label;
    }, array_values($options)));

    $multiple = !empty($field['multiple']);

    $system = 'You match a visitor\'s free-text answer to a multiple-choice profile question. '
      . 'Reply with ONLY the exact option text the visitor means, copied verbatim from the option list. '
      . ($multiple ? 'If the visitor clearly means more than one option, reply with those options separated by commas. ' : '')
      . 'If the answer does not clearly match any option, reply with the single word NONE. '
      . 'No explanations, no extra words, no quotes.';

    $user = 'Question: What is your ' . $field['label'] . "?\n"
      . "Options:\n" . $list . "\n"
      . 'Visitor answer: "' . $message . '"';

    $reply = self::call_ai([
      ['role' => 'system', 'content' => $system],
      ['role' => 'user', 'content' => $user],
    ], $model, 0, 120);

    if (!is_string($reply)) {
      return null;
    }

    $reply = trim(trim($reply), "\"'“”‘’");
    if ($reply === '' || strtoupper($reply) === 'NONE') {
      return null;
    }

    $tokens = array_filter(array_map(function ($token) {
      return trim(ltrim(trim($token), '-'));
    }, preg_split('/[,\n]+/', $reply)));
    if (empty($tokens)) {
      return null;
    }

    $values = [];
    foreach ($tokens as $token) {
      $resolved = PN_CUSTOMERS_MANAGER_Chatbot_UsersPN::resolve_option($options, $token);
      if ($resolved === null) {
        // The model invented or garbled an option: reject the whole
        // interpretation rather than storing anything free-form.
        return null;
      }
      if (!in_array($resolved, $values, true)) {
        $values[] = $resolved;
      }
    }

    if ($multiple) {
      return $values;
    }

    return count($values) === 1 ? $values[0] : null;
  }

  /**
   * A short, helpful answer when the visitor asks a question about
   * the field being collected instead of answering it.
   *
   * Sources, in order: the field's own description in UsersPN when
   * it has one; a brief explanation generated by the node's own AI
   * model with the field context (the same call_ai() the choice
   * interpreter uses); and a template built from the field label
   * and its options. The caller appends the field question again
   * after this text.
   *
   * @param array  $field   Normalized UsersPN profile field.
   * @param string $message Visitor's question.
   * @param array  $config  Chatbot node config.
   * @return string Help text (without the repeated question).
   */
  private static function userspn_field_help($field, $message, $config) {
    // 1) The field's own description in UsersPN, when it has one.
    $description = isset($field['description']) ? trim((string) $field['description']) : '';
    if ($description === '' && isset($field['raw']['description'])) {
      $description = trim((string) $field['raw']['description']);
    }
    if ($description !== '') {
      return $description;
    }

    // 2) A brief explanation from the node's own AI model.
    $model = isset($config['cb_ai_model']) && $config['cb_ai_model'] !== '' ? $config['cb_ai_model'] : 'gpt-4o-mini';

    $context = 'Profile field: ' . $field['label'];
    if (!empty($field['section'])) {
      $context .= ' (section: ' . $field['section'] . ')';
    }
    if (!empty($field['options'])) {
      $context .= "\nPossible values: " . implode(', ', array_values($field['options']));
    }

    $system = 'You are helping a visitor complete a profile field during a chat conversation. '
      . 'The visitor asked a question about the field instead of answering it. '
      . 'Reply with a brief, friendly explanation: at most three short sentences, in the same language as the visitor\'s question, using the informal "you" form (tú in Spanish). '
      . 'Explain what the field means and where the visitor can find their own value; if it is a Human Design field, mention their Human Design chart (bodygraph). '
      . 'Do not ask the field question again, do not invent a value for the visitor, and do not say the value was saved.';

    $reply = self::call_ai([
      ['role' => 'system', 'content' => $system],
      ['role' => 'user', 'content' => $context . "\nVisitor question: \"" . $message . '"'],
    ], $model, 0.3, 220);

    if (is_string($reply)) {
      $reply  = trim($reply);
      $length = function_exists('mb_strlen') ? mb_strlen($reply, 'UTF-8') : strlen($reply);
      if ($length >= 10 && $length <= 900) {
        return $reply;
      }
    }

    // 3) Template built from the label and the options.
    $help = sprintf(
      /* translators: %s: profile field label. */
      __('This question is about your "%s".', 'pn-customers-manager'),
      $field['label']
    );
    if (!empty($field['options'])) {
      $help .= ' ' . sprintf(
        /* translators: %s: comma separated list of valid options. */
        __('Options: %s.', 'pn-customers-manager'),
        implode(', ', array_values($field['options']))
      );
    }
    $help .= ' ' . __('If you do not know yours yet, you can find it in your Human Design chart; or you can skip this question and complete it later from your profile.', 'pn-customers-manager');

    return $help;
  }

  /**
   * Send a bot reply generated by the server (profile collection),
   * persisting the exchange exactly like an AI reply.
   *
   * @param int    $funnel_id   Funnel ID.
   * @param string $node_id     Chatbot node ID.
   * @param string $session_id  Chat session ID.
   * @param array  $history_arr Decoded history sent by the client.
   * @param string $message     Current user message.
   * @param string $reply       Bot reply.
   */
  private static function userspn_server_reply($funnel_id, $node_id, $session_id, $history_arr, $message, $reply) {
    $source_url   = isset($_POST['source_url']) ? esc_url_raw(wp_unslash($_POST['source_url'])) : '';
    $source_title = isset($_POST['source_title']) ? sanitize_text_field(wp_unslash($_POST['source_title'])) : '';

    $save_history   = $history_arr;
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
   *
   * Public since 1.2.298 so PN_CUSTOMERS_MANAGER_AI_Bridge::chat() can
   * reuse it for the rest of the suite; behaviour is unchanged.
   */
  public static function call_ai($messages, $model, $temperature, $max_tokens, $tools = []) {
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
  private static function execute_tool_calls($tool_calls, $context = []) {
    $results = [];

    foreach ($tool_calls as $tc) {
      $fn_name = isset($tc['function']['name']) ? $tc['function']['name'] : '';
      $args    = isset($tc['function']['arguments']) ? json_decode($tc['function']['arguments'], true) : [];
      $call_id = isset($tc['id']) ? $tc['id'] : '';

      $output = '';

      if ($fn_name === 'web_search' && !empty($args['query'])) {
        $output = self::perform_web_search($args['query']);
      } elseif ($fn_name === 'update_user_profile' && !empty($context['upn_fields'])) {
        $output = PN_CUSTOMERS_MANAGER_Chatbot_UsersPN::execute_tool(
          isset($context['user_id']) ? (int) $context['user_id'] : 0,
          $context['upn_fields'],
          is_array($args) ? $args : []
        );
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
          $url_raw = rawurlofcode($url_match[1]);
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


  /**
   * Active purchase subscriptions for funnel chatbot statistics:
   * per product, active subscribers with remaining days / expiry.
   * Repurchases are stacked by woo_access_status(), so remaining time
   * already includes renewals bought before expiry.
   */
  public static function subscription_statistics($funnel_id = 0, $node_id = '') {
    $result = ['totals' => ['active' => 0, 'unique_users' => 0, 'unlimited' => 0, 'expiring_7' => 0, 'expiring_30' => 0], 'products' => []];
    if (!class_exists('WooCommerce') || !self::product_access_enabled()) {
      return $result;
    }
    $targets = array_filter(self::get_chatbot_targets(), function ($t) use ($funnel_id, $node_id) {
      return (!$funnel_id || $t['funnel_id'] === (int) $funnel_id) && ($node_id === '' || $t['node_id'] === (string) $node_id);
    });
    if (!$targets) {
      return $result;
    }
    // One order scan: candidate buyers per product.
    $buyers = [];
    try {
      $all_orders = wc_get_orders(['status' => ['completed', 'processing'], 'limit' => -1]);
    } catch (Throwable $e) {
      $all_orders = [];
    }
    foreach ((array) $all_orders as $order) {
      if (!is_object($order)) {
        continue;
      }
      $uid = (int) $order->get_customer_id();
      if (!$uid) {
        continue;
      }
      foreach ($order->get_items() as $item) {
        $buyers[(int) $item->get_product_id()][$uid] = true;
        if ($item->get_variation_id()) {
          $buyers[(int) $item->get_variation_id()][$uid] = true;
        }
      }
    }
    $unique = [];
    // Debug counters: make a zero diagnosable from the AJAX response
    // (linked_products 0 = product<->node link gone; buyers_found 0
    // with real sales = orders not completed/processing or guests).
    // pn-cm-chatbot-subs-count-fix-20261221
    $result['debug'] = ['orders_scanned' => is_array($all_orders) ? count($all_orders) : 0, 'linked_products' => 0];
    foreach ($targets as $target) {
      $config = $target['config'];
      $product_ids = isset($config['cb_access_woo_products']) ? array_map('absint', (array) $config['cb_access_woo_products']) : [];
      $with_grants = get_posts(['post_type' => 'product', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => self::GRANTS_META]); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
      foreach ($with_grants as $pid) {
        foreach (self::get_product_grants($pid) as $grant) {
          if ($grant['funnel_id'] === $target['funnel_id'] && $grant['node_id'] === $target['node_id']) {
            $product_ids[] = (int) $pid;
          }
        }
      }
      foreach (array_unique($product_ids) as $pid) {
        if (get_post_type($pid) !== 'product' && get_post_type($pid) !== 'product_variation') {
          continue;
        }
        $row = [
          'product_id' => $pid,
          'product_title' => get_the_title($pid),
          'funnel_id' => $target['funnel_id'],
          'funnel_title' => $target['funnel_title'],
          'node_id' => $target['node_id'],
          'node_label' => $target['node_label'],
          'active' => 0, 'unlimited' => 0, 'expiring_7' => 0, 'expiring_30' => 0,
          'avg_remaining_days' => 0, 'next_expiry' => '', 'subscribers' => [],
        ];
        $result['debug']['linked_products']++;
        $row['buyers_found'] = isset($buyers[$pid]) ? count($buyers[$pid]) : 0;
        $finite_days = [];
        $next_expiry = null;
        $product_config = $config;
        $product_config['cb_access_woo_products'] = [$pid];
        foreach (array_keys($buyers[$pid] ?? []) as $uid) {
          try {
            $status = self::woo_access_status($product_config, 'woo_product', $target['funnel_id'], $target['node_id'], $uid, $pid);
          } catch (Throwable $e) {
            continue;
          }
          if (!is_array($status) || empty($status['access'])) {
            continue;
          }
          $user = get_userdata($uid);
          $row['active']++;
          $unique[$uid] = true;
          $subscriber = [
            'user_id' => $uid,
            'name' => $user ? $user->display_name : ('#' . $uid),
            'email' => $user ? $user->user_email : '',
            'unlimited' => !empty($status['unlimited']),
            'remaining_days' => !empty($status['unlimited']) ? null : (int) $status['remaining_days'],
            'expiry' => !empty($status['expiry']) ? date_i18n(get_option('date_format'), $status['expiry']) : '',
            'expiry_ts' => !empty($status['expiry']) ? (int) $status['expiry'] : null,
          ];
          if ($subscriber['unlimited']) {
            $row['unlimited']++;
          } else {
            $finite_days[] = $subscriber['remaining_days'];
            if ($subscriber['remaining_days'] <= 7) {
              $row['expiring_7']++;
            }
            if ($subscriber['remaining_days'] <= 30) {
              $row['expiring_30']++;
            }
            if ($next_expiry === null || $subscriber['expiry_ts'] < $next_expiry) {
              $next_expiry = $subscriber['expiry_ts'];
            }
          }
          $row['subscribers'][] = $subscriber;
        }
        if (!$row['active']) {
          continue;
        }
        usort($row['subscribers'], function ($a, $b) {
          if ($a['unlimited'] !== $b['unlimited']) {
            return $a['unlimited'] ? 1 : -1;
          }
          return ($a['expiry_ts'] ?? PHP_INT_MAX) <=> ($b['expiry_ts'] ?? PHP_INT_MAX);
        });
        $row['subscribers'] = array_slice($row['subscribers'], 0, 100);
        $row['avg_remaining_days'] = $finite_days ? round(array_sum($finite_days) / count($finite_days), 1) : 0;
        $row['next_expiry'] = $next_expiry ? date_i18n(get_option('date_format'), $next_expiry) : '';
        $result['products'][] = $row;
        $result['totals']['active'] += $row['active'];
        $result['totals']['unlimited'] += $row['unlimited'];
        $result['totals']['expiring_7'] += $row['expiring_7'];
        $result['totals']['expiring_30'] += $row['expiring_30'];
      }
    }
    $result['totals']['unique_users'] = count($unique);
    return $result;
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
    $node_id_for_subs = isset($_POST['node_id']) ? sanitize_text_field(wp_unslash($_POST['node_id'])) : '';
    // Subscriptions first and on their own: a failure in the
    // conversation queries must never take the buyers list down.
    // pn-cm-chatbot-stats-fix-20261220
    try {
      $subscriptions = self::subscription_statistics($funnel_id, $node_id_for_subs);
    } catch (Throwable $e) {
      $subscriptions = ['totals' => ['active' => 0, 'unique_users' => 0, 'unlimited' => 0, 'expiring_7' => 0, 'expiring_30' => 0], 'products' => []];
    }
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
    try {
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

    } catch (Throwable $e) {
      $kpi = null;
      $daily = [];
      $msg_daily = [];
      $top_sources = [];
      $by_status = [];
    }
    $kpi = is_array($kpi ?? null) ? $kpi : [];
    $daily = is_array($daily ?? null) ? $daily : [];
    $top_sources = is_array($top_sources ?? null) ? $top_sources : [];
    $by_status = is_array($by_status ?? null) ? $by_status : [];

    // Conversations by status.
    $status_sql = "SELECT status, COUNT(*) AS count FROM {$table} {$where} GROUP BY status"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if (!empty($params)) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $by_status = $wpdb->get_results($wpdb->prepare($status_sql, $params), ARRAY_A);
    } else {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
      $by_status = $wpdb->get_results($status_sql, ARRAY_A);
    }

    $daily = is_array($daily) ? $daily : [];
    $top_sources = is_array($top_sources) ? $top_sources : [];
    $by_status = is_array($by_status) ? $by_status : [];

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
      'subscriptions' => $subscriptions,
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
    // Plugin popup class assets (conversation detail popup). pn-cm-plugin-popups-migration-20261221
    wp_enqueue_style('pn-customers-manager-popups', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-popups.css', [], PN_CUSTOMERS_MANAGER_VERSION);
    wp_enqueue_script('pn-customers-manager-popups', PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-popups.js', ['jquery'], PN_CUSTOMERS_MANAGER_VERSION, true);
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
        <select aria-label="Filter by funnel" id="pn-cm-cbd-funnel-filter">
          <option value=""><?php esc_html_e('All funnels', 'pn-customers-manager'); ?></option>
          <?php foreach ($funnels as $f) : ?>
            <option value="<?php echo esc_attr($f['funnelId']); ?>" <?php selected($filter_funnel_id, (int) $f['funnelId']); ?>>
              <?php echo esc_html($f['funnelTitle']); ?>
            </option>
          <?php endforeach; ?>
        </select>

        <select aria-label="Filter by node" id="pn-cm-cbd-node-filter">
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

        <select aria-label="Filter by status" id="pn-cm-cbd-status-filter">
          <option value=""><?php esc_html_e('All statuses', 'pn-customers-manager'); ?></option>
          <option value="active"><?php esc_html_e('Active', 'pn-customers-manager'); ?></option>
          <option value="closed"><?php esc_html_e('Closed', 'pn-customers-manager'); ?></option>
        </select>

        <input aria-label="Search" type="text" id="pn-cm-cbd-search" placeholder="<?php esc_attr_e('Search...', 'pn-customers-manager'); ?>" style="min-width:200px;" />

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
            <tr><td colspan="8" style="text-align:center;"><?php PN_CUSTOMERS_MANAGER_Data::pn_customers_manager_loader(true); ?></td></tr>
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

      <!-- Active chatbot subscriptions by product: at the very end. pn-cm-chatbot-conversations-fix-20261221 -->
      <div id="pn-cm-cbd-subscriptions" style="background:#fff;padding:16px;border:1px solid #ddd;border-radius:4px;margin-bottom:20px;"></div>

      <!-- Conversation detail popup (plugin popup class) pn-cm-plugin-popups-migration-20261221 -->
      <div id="pn-cm-cbd-detail-popup" class="pn-customers-manager-popup pn-customers-manager-popup-size-large pn-customers-manager-display-none-soft" data-pn-customers-manager-popup-disable-esc="true" data-pn-customers-manager-popup-disable-overlay-close="true" role="dialog" aria-modal="true" aria-labelledby="pn-cm-cbd-detail-title">
        <div class="pn-customers-manager-p-30">
          <div class="pn-cm-flex-between pn-customers-manager-mb-20">
            <h3 id="pn-cm-cbd-detail-title" class="pn-customers-manager-mt-0 pn-customers-manager-mb-0"><?php esc_html_e('Conversation', 'pn-customers-manager'); ?></h3>
            <button type="button" id="pn-cm-cbd-detail-close" class="pn-customers-manager-popup-close-wrapper" aria-label="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined">close</i></button>
          </div>
          <div id="pn-cm-cbd-detail-body"></div>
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

      // Safe Markdown subset for message content: the text is HTML
      // escaped FIRST (quotes neutralised too), and only then are
      // **bold**, *italic*, _italic_, ~~strike~~, `code`,
      // [label](https://...) links and lists converted. Raw HTML
      // from a message can never reach the DOM. pn-cm-chatbot-subs-count-fix-20261221
      function mdInline(text) {
        var codes = [];
        text = text.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        text = text.replace(/`([^`\n]+)`/g, function (m, c) { codes.push(c); return '\u0001' + (codes.length - 1) + '\u0002'; });
        text = text.replace(/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
        text = text.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>');
        text = text.replace(/~~([^~\n]+)~~/g, '<del>$1</del>');
        text = text.replace(/(^|[^*\w])\*([^*\n]+)\*/g, '$1<em>$2</em>');
        text = text.replace(/(^|[^_\w])_([^_\n]+)_/g, '$1<em>$2</em>');
        text = text.replace(/\u0001(\d+)\u0002/g, function (m, i) { return '<code>' + codes[parseInt(i, 10)] + '</code>'; });
        return text;
      }

      function mdText(raw) {
        var lines = esc(raw == null ? '' : String(raw)).split('\n');
        var html = '', listType = null;
        function closeList() { if (listType) { html += listType === 'ul' ? '</ul>' : '</ol>'; listType = null; } }
        for (var i = 0; i < lines.length; i++) {
          var mUl = lines[i].match(/^\s*[-*\u2022]\s+(.*)$/);
          var mOl = lines[i].match(/^\s*\d{1,3}[.)]\s+(.*)$/);
          if (mUl || mOl) {
            var type = mUl ? 'ul' : 'ol';
            if (listType !== type) { closeList(); html += type === 'ul' ? '<ul style="margin:4px 0;padding-left:18px;">' : '<ol style="margin:4px 0;padding-left:18px;">'; listType = type; }
            html += '<li>' + mdInline(mUl ? mUl[1] : mOl[1]) + '</li>';
          } else {
            closeList();
            html += mdInline(lines[i]) + '<br>';
          }
        }
        closeList();
        return html.replace(/(<br>)+$/, '');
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

        tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;"><div class="pn-customers-manager-waiting pn-customers-manager-display-block"><div class="pn-customers-manager-loader-circle-waiting"><div></div><div></div><div></div><div></div></div></div></td></tr>';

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

      function renderSubscriptions(subs) {
        var el = document.getElementById('pn-cm-cbd-subscriptions');
        if (!el) return;
        var title = <?php echo wp_json_encode(__('Active chatbot subscriptions by product', 'pn-customers-manager')); ?>;
        if (!subs || !subs.products || !subs.products.length) {
          el.innerHTML = '<h3 style="margin-top:0;">' + esc(title) + '</h3><p>' + esc(<?php echo wp_json_encode(__('No active chatbot subscriptions for this funnel yet.', 'pn-customers-manager')); ?>) + '</p>';
          return;
        }
        var html = '<h3 style="margin-top:0;">' + esc(title) + ' (' + subs.totals.active + ')</h3>';
        // Mobile: horizontal scroll, never stacked/crushed columns. pn-cm-chatbot-conversations-fix-20261221
        html += '<div class="pn-cm-subs-scroll" style="overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%;">';
        html += '<table class="wp-list-table widefat fixed striped" style="min-width:640px;"><thead><tr><th>' + esc(<?php echo wp_json_encode(__('Product', 'pn-customers-manager')); ?>) + '</th><th>' + esc(<?php echo wp_json_encode(__('Active subscriptions', 'pn-customers-manager')); ?>) + '</th><th>' + esc(<?php echo wp_json_encode(__('Unlimited access', 'pn-customers-manager')); ?>) + '</th><th>' + esc(<?php echo wp_json_encode(__('Expiring in 7 days', 'pn-customers-manager')); ?>) + '</th><th>' + esc(<?php echo wp_json_encode(__('Expiring in 30 days', 'pn-customers-manager')); ?>) + '</th><th>' + esc(<?php echo wp_json_encode(__('Average days remaining', 'pn-customers-manager')); ?>) + '</th><th>' + esc(<?php echo wp_json_encode(__('Next expiry', 'pn-customers-manager')); ?>) + '</th></tr></thead><tbody>';
        subs.products.forEach(function(pr) {
          html += '<tr><td>' + esc(pr.product_title) + '<br><small>' + esc(pr.funnel_title + ' — ' + pr.node_label) + '</small></td><td>' + pr.active + '</td><td>' + pr.unlimited + '</td><td>' + pr.expiring_7 + '</td><td>' + pr.expiring_30 + '</td><td>' + (pr.avg_remaining_days || '-') + '</td><td>' + esc(pr.next_expiry || '-') + '</td></tr>';
          (pr.subscribers || []).forEach(function(su) {
            html += '<tr><td style="padding-left:24px;">' + esc(su.name) + (su.email ? ' <small>(' + esc(su.email) + ')</small>' : '') + '</td><td colspan="6">' + (su.unlimited ? esc(<?php echo wp_json_encode(__('Unlimited access', 'pn-customers-manager')); ?>) : su.remaining_days + ' ' + esc(<?php echo wp_json_encode(__('Days remaining', 'pn-customers-manager')); ?>) + ' — ' + esc(su.expiry)) + subsEditHtml(pr, su) + '</td></tr>';
          });
        });
        el.innerHTML = html + '</tbody></table></div>';
      }

      function subsEditHtml(pr, su) {
        var attrs = ' data-uid="' + su.user_id + '" data-funnel="' + pr.funnel_id + '" data-node="' + esc(pr.node_id) + '"';
        return '<div class="pn-cm-subs-edit" style="margin-top:6px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">' +
          '<input aria-label="Days" type="number" min="0" step="1" class="pn-cm-subs-days" placeholder="' + esc(<?php echo wp_json_encode(__('Days', 'pn-customers-manager')); ?>) + '" style="width:76px;" />' +
          '<button type="button" class="button button-small pn-cm-subs-act pn-customers-manager-tooltip" data-act="add"' + attrs + ' data-pn-customers-manager-tooltip="' + esc(<?php echo wp_json_encode(__('Add days', 'pn-customers-manager')); ?>) + '" title="' + esc(<?php echo wp_json_encode(__('Add days', 'pn-customers-manager')); ?>) + '" aria-label="' + esc(<?php echo wp_json_encode(__('Add days', 'pn-customers-manager')); ?>) + '"><span class="material-icons-outlined" style="font-size:18px;line-height:1;vertical-align:middle;">add_circle</span></button>' +
          '<button type="button" class="button button-small pn-cm-subs-act pn-customers-manager-tooltip" data-act="remove"' + attrs + ' data-pn-customers-manager-tooltip="' + esc(<?php echo wp_json_encode(__('Remove days', 'pn-customers-manager')); ?>) + '" title="' + esc(<?php echo wp_json_encode(__('Remove days', 'pn-customers-manager')); ?>) + '" aria-label="' + esc(<?php echo wp_json_encode(__('Remove days', 'pn-customers-manager')); ?>) + '"><span class="material-icons-outlined" style="font-size:18px;line-height:1;vertical-align:middle;">remove_circle</span></button>' +
          '<button type="button" class="button button-small pn-cm-subs-act pn-customers-manager-tooltip" data-act="set"' + attrs + ' data-pn-customers-manager-tooltip="' + esc(<?php echo wp_json_encode(__('Set days', 'pn-customers-manager')); ?>) + '" title="' + esc(<?php echo wp_json_encode(__('Set days', 'pn-customers-manager')); ?>) + '" aria-label="' + esc(<?php echo wp_json_encode(__('Set days', 'pn-customers-manager')); ?>) + '"><span class="material-icons-outlined" style="font-size:18px;line-height:1;vertical-align:middle;">edit_calendar</span></button>' +
          '<button type="button" class="button button-small pn-cm-subs-act pn-customers-manager-tooltip" data-act="unlimited"' + attrs + ' data-pn-customers-manager-tooltip="' + esc(<?php echo wp_json_encode(__('Unlimited', 'pn-customers-manager')); ?>) + '" title="' + esc(<?php echo wp_json_encode(__('Unlimited', 'pn-customers-manager')); ?>) + '" aria-label="' + esc(<?php echo wp_json_encode(__('Unlimited', 'pn-customers-manager')); ?>) + '"><span class="material-icons-outlined" style="font-size:18px;line-height:1;vertical-align:middle;">all_inclusive</span></button>' +
          '<button type="button" class="button button-small pn-cm-subs-act pn-customers-manager-tooltip" data-act="revoke"' + attrs + ' style="color:#d63638;" data-pn-customers-manager-tooltip="' + esc(<?php echo wp_json_encode(__('Revoke', 'pn-customers-manager')); ?>) + '" title="' + esc(<?php echo wp_json_encode(__('Revoke', 'pn-customers-manager')); ?>) + '" aria-label="' + esc(<?php echo wp_json_encode(__('Revoke', 'pn-customers-manager')); ?>) + '"><span class="material-icons-outlined" style="font-size:18px;line-height:1;vertical-align:middle;">block</span></button>' +
          '<button type="button" class="button button-small pn-cm-subs-act pn-customers-manager-tooltip" data-act="clear"' + attrs + ' data-pn-customers-manager-tooltip="' + esc(<?php echo wp_json_encode(__('Clear adjustment', 'pn-customers-manager')); ?>) + '" title="' + esc(<?php echo wp_json_encode(__('Clear adjustment', 'pn-customers-manager')); ?>) + '" aria-label="' + esc(<?php echo wp_json_encode(__('Clear adjustment', 'pn-customers-manager')); ?>) + '"><span class="material-icons-outlined" style="font-size:18px;line-height:1;vertical-align:middle;">delete</span></button>' +
          '</div>';
      }

      document.addEventListener('click', function(ev) {
        var btn = ev.target.closest ? ev.target.closest('.pn-cm-subs-act') : null;
        if (!btn) return;
        var wrap = btn.closest('.pn-cm-subs-edit');
        var input = wrap ? wrap.querySelector('.pn-cm-subs-days') : null;
        var act = btn.getAttribute('data-act');
        if ((act === 'revoke' || act === 'clear') && !confirm(<?php echo wp_json_encode(__('Apply this access change?', 'pn-customers-manager')); ?>)) return;
        var fd = new FormData();
        fd.append('action', 'pn_customers_manager_ajax');
        fd.append('pn_customers_manager_ajax_nonce', nonce);
        fd.append('pn_customers_manager_ajax_type', 'pn_cm_chatbot_access_adjust');
        fd.append('user_id', btn.getAttribute('data-uid'));
        fd.append('funnel_id', btn.getAttribute('data-funnel'));
        fd.append('node_id', btn.getAttribute('data-node'));
        fd.append('adjust_action', act);
        fd.append('days', input ? (input.value || '0') : '0');
        btn.disabled = true;
        fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
          .then(function(r) { return r.json(); })
          .then(function(res) {
            btn.disabled = false;
            if (res && res.error_key) { alert(res.error_content || 'Error'); return; }
            loadStats();
          })
          .catch(function() { btn.disabled = false; alert('Error'); });
      });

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
            // Buyers list first: it must stay visible even if
            // another part of the response failed. pn-cm-chatbot-stats-fix-20261220
            renderSubscriptions(res ? res.subscriptions : null);
            if (!res || res.error_key) return;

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
            renderSubscriptions(res.subscriptions);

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
        var body    = document.getElementById('pn-cm-cbd-detail-body');
        var title   = document.getElementById('pn-cm-cbd-detail-title');

        if (typeof window.pn_customers_manager_Popups !== 'undefined') {
          window.pn_customers_manager_Popups.open('pn-cm-cbd-detail-popup');
        }
        body.innerHTML = '<div class="pn-customers-manager-waiting pn-customers-manager-display-block"><div class="pn-customers-manager-loader-circle-waiting"><div></div><div></div><div></div><div></div></div></div>';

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
                mdText(m.content) +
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
        if (typeof window.pn_customers_manager_Popups !== 'undefined') {
          window.pn_customers_manager_Popups.close();
        }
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
