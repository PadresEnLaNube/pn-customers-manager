<?php
/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @link       padresenlanube.com/
 * @since      1.0.0
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 * @author     Padres en la Nube
 */
class PN_CUSTOMERS_MANAGER_Activator {
	/**
   * Plugin activation functions
   *
   * Functions to be loaded on plugin activation. This actions creates roles, options and post information attached to the plugin.
	 *
	 * @since    1.0.0
	 */
	public static function pn_customers_manager_activate() {
    require_once PN_CUSTOMERS_MANAGER_DIR . 'includes/class-pn-customers-manager-functions-post.php';
    require_once PN_CUSTOMERS_MANAGER_DIR . 'includes/class-pn-customers-manager-functions-attachment.php';

    $post_functions = new PN_CUSTOMERS_MANAGER_Functions_Post();
    $attachment_functions = new PN_CUSTOMERS_MANAGER_Functions_Attachment();

    add_role('pn_customers_manager_role_manager', esc_html(__('PN Customers Manager', 'pn-customers-manager')));
    add_role('pn_customers_manager_role_client', esc_html(__('Client - PN', 'pn-customers-manager')));
    add_role('pn_customers_manager_role_commercial', esc_html(__('Comercial - PN', 'pn-customers-manager')));

    $pn_customers_manager_role_commercial = get_role('pn_customers_manager_role_commercial');
    if ($pn_customers_manager_role_commercial instanceof WP_Role) {
      $pn_customers_manager_role_commercial->add_cap('read');
    }

    $pn_customers_manager_role_admin = get_role('administrator');
    $pn_customers_manager_role_manager = get_role('pn_customers_manager_role_manager');
    $pn_customers_manager_role_client = get_role('pn_customers_manager_role_client');

    $pn_customers_manager_role_manager->add_cap('upload_files');
    $pn_customers_manager_role_manager->add_cap('read');
    $pn_customers_manager_role_manager->add_cap('pn_cm_manage_crm');
    $pn_customers_manager_role_admin->add_cap('pn_cm_manage_crm');
    // High-impact capabilities: administrators only by default. The CRM
    // Manager role deliberately does not get them; grant per role if needed.
    $pn_customers_manager_role_admin->add_cap('pn_cm_export_crm');
    $pn_customers_manager_role_admin->add_cap('pn_cm_manage_integrations');
    if ($pn_customers_manager_role_client instanceof WP_Role) {
      $pn_customers_manager_role_client->add_cap('read');
    }

    foreach (PN_CUSTOMERS_MANAGER_CPTS as $cpt_key => $cpt_name) { 
      // Assign all custom capabilities for the CPT to both admin and manager roles to ensure menu visibility
      $capabilities = constant('PN_CUSTOMERS_MANAGER_ROLE_' . strtoupper($cpt_key) . '_CAPABILITIES');
      foreach ($capabilities as $cap) {
        $pn_customers_manager_role_admin->add_cap($cap);
        $pn_customers_manager_role_manager->add_cap($cap);
      }
      
      // Additionally, assign the management option      
      $pn_customers_manager_role_admin->add_cap('manage_' . $cpt_key . '_options');
      $pn_customers_manager_role_manager->add_cap('manage_' . $cpt_key . '_options');
    }

    if (empty(get_posts(['fields' => 'ids', 'numberposts' => -1, 'post_type' => 'pn_cm_funnel', 'post_status' => 'any', ]))) {
      $pn_customers_manager_title = __('Funnel Test', 'pn-customers-manager');
      $pn_customers_manager_post_content = '';
      $pn_customers_manager_id = $post_functions->pn_customers_manager_insert_post(esc_html($pn_customers_manager_title), $pn_customers_manager_post_content, '', sanitize_title(esc_html($pn_customers_manager_title)), 'pn_cm_funnel', 'publish', 1);

      if (class_exists('Polylang') && function_exists('pll_default_language')) {
        $language = pll_default_language();
        pll_set_post_language($pn_customers_manager_id, $language);
        $locales = pll_languages_list(['hide_empty' => false]);

        if (!empty($locales)) {
          foreach ($locales as $locale) {
            if ($locale != $language) {
              $pn_customers_manager_title = __('Funnel Test', 'pn-customers-manager') . ' ' . $locale;
              $pn_customers_manager_post_content = '';
              $translated_pn_customers_manager_id = $post_functions->pn_customers_manager_insert_post(esc_html($pn_customers_manager_title), $pn_customers_manager_post_content, '', sanitize_title(esc_html($pn_customers_manager_title)), 'pn_cm_funnel', 'publish', 1);

              pll_set_post_language($translated_pn_customers_manager_id, $locale);

              pll_save_post_translations([
                $language => $pn_customers_manager_id,
                $locale => $translated_pn_customers_manager_id,
              ]);
            }
          }
        }
      }
    }

    update_option('pn_customers_manager_options_changed', true);

    self::pn_customers_manager_create_tables();
  }

  /**
   * Create custom database tables.
   *
   * @since 1.0.7
   */
  public static function pn_customers_manager_create_tables() {
    global $wpdb;

    $installed_version = get_option('pn_customers_manager_db_version', '0');

    if ($installed_version === PN_CUSTOMERS_MANAGER_DB_VERSION) {
      return;
    }

    $charset_collate = $wpdb->get_charset_collate();

    $table_messages = $wpdb->prefix . 'pn_cm_contact_messages';

    $sql = "CREATE TABLE {$table_messages} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      contact_name VARCHAR(255) NOT NULL,
      contact_email VARCHAR(255) NOT NULL,
      contact_subject VARCHAR(255) DEFAULT '',
      contact_message LONGTEXT NOT NULL,
      recipient_email VARCHAR(255) DEFAULT '',
      source_url VARCHAR(2083) DEFAULT '',
      source_title VARCHAR(255) DEFAULT '',
      ip_address VARCHAR(45) DEFAULT '',
      is_read TINYINT(1) DEFAULT 0,
      is_spam TINYINT(1) DEFAULT 0,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY  (id),
      KEY is_spam (is_spam)
    ) {$charset_collate};";

    $table_wa = $wpdb->prefix . 'pn_cm_whatsapp_conversations';

    $sql .= "\nCREATE TABLE {$table_wa} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      wa_conversation_id VARCHAR(255) DEFAULT '',
      phone_number VARCHAR(20) NOT NULL,
      contact_name VARCHAR(255) DEFAULT '',
      funnel_id BIGINT(20) UNSIGNED DEFAULT 0,
      node_id VARCHAR(255) DEFAULT '',
      messages LONGTEXT NOT NULL,
      system_prompt TEXT,
      ai_model VARCHAR(50) DEFAULT 'gpt-4o-mini',
      status VARCHAR(10) DEFAULT 'active',
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY  (id),
      KEY phone_number (phone_number),
      KEY funnel_node (funnel_id, node_id),
      KEY status (status)
    ) {$charset_collate};";

    $table_ig = $wpdb->prefix . 'pn_cm_instagram_conversations';

    $sql .= "\nCREATE TABLE {$table_ig} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      ig_conversation_id VARCHAR(255) DEFAULT '',
      ig_user_id VARCHAR(255) NOT NULL,
      contact_name VARCHAR(255) DEFAULT '',
      funnel_id BIGINT(20) UNSIGNED DEFAULT 0,
      node_id VARCHAR(255) DEFAULT '',
      messages LONGTEXT NOT NULL,
      system_prompt TEXT,
      ai_model VARCHAR(50) DEFAULT 'gpt-4o-mini',
      status VARCHAR(10) DEFAULT 'active',
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY  (id),
      KEY ig_user_id (ig_user_id),
      KEY funnel_node (funnel_id, node_id),
      KEY status (status)
    ) {$charset_collate};";

    $table_projections = $wpdb->prefix . 'pn_cm_projections_snapshots';

    $sql .= "\nCREATE TABLE {$table_projections} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      snapshot_date DATE NOT NULL,
      metric_source VARCHAR(50) NOT NULL,
      metric_key VARCHAR(100) NOT NULL,
      metric_value DECIMAL(15,2) NOT NULL DEFAULT 0,
      metadata LONGTEXT DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY  (id),
      UNIQUE KEY source_key_date (metric_source, metric_key, snapshot_date),
      KEY metric_source (metric_source),
      KEY snapshot_date (snapshot_date)
    ) {$charset_collate};";

    $table_projections_manual = $wpdb->prefix . 'pn_cm_projections_manual';

    $sql .= "\nCREATE TABLE {$table_projections_manual} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      metric_source VARCHAR(50) NOT NULL,
      metric_key VARCHAR(100) NOT NULL,
      target_date DATE NOT NULL,
      projected_value DECIMAL(15,2) NOT NULL DEFAULT 0,
      notes TEXT DEFAULT NULL,
      created_by BIGINT(20) UNSIGNED DEFAULT 0,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY  (id),
      KEY metric_lookup (metric_source, metric_key),
      KEY target_date (target_date)
    ) {$charset_collate};";

    $table_funnel_form_submissions = $wpdb->prefix . 'pn_cm_funnel_form_submissions';

    $sql .= "\nCREATE TABLE {$table_funnel_form_submissions} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      funnel_id BIGINT(20) UNSIGNED NOT NULL,
      node_id VARCHAR(255) NOT NULL,
      form_title VARCHAR(255) DEFAULT '',
      submitted_data LONGTEXT NOT NULL,
      sender_email VARCHAR(255) DEFAULT '',
      source_url VARCHAR(2083) DEFAULT '',
      source_title VARCHAR(255) DEFAULT '',
      ip_address VARCHAR(45) DEFAULT '',
      user_id BIGINT(20) UNSIGNED DEFAULT 0,
      is_read TINYINT(1) DEFAULT 0,
      is_spam TINYINT(1) DEFAULT 0,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY  (id),
      KEY funnel_node (funnel_id, node_id),
      KEY is_spam (is_spam),
      KEY user_id (user_id)
    ) {$charset_collate};";

    $table_bis = $wpdb->prefix . 'pn_cm_woo_back_in_stock';

    $sql .= "\nCREATE TABLE {$table_bis} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      product_id BIGINT(20) UNSIGNED NOT NULL,
      email VARCHAR(255) NOT NULL,
      user_id BIGINT(20) UNSIGNED DEFAULT 0,
      status VARCHAR(20) DEFAULT 'pending',
      notified_at DATETIME DEFAULT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY  (id),
      KEY product_id (product_id),
      KEY email (email),
      KEY status (status),
      UNIQUE KEY product_email (product_id, email)
    ) {$charset_collate};";

    $table_fila_cero = $wpdb->prefix . 'pn_cm_woo_fila_cero';

    $sql .= "\nCREATE TABLE {$table_fila_cero} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      product_id BIGINT(20) UNSIGNED NOT NULL,
      order_id BIGINT(20) UNSIGNED NOT NULL,
      display_name VARCHAR(255) NOT NULL,
      status VARCHAR(20) DEFAULT 'active',
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY  (id),
      KEY product_id (product_id),
      KEY order_id (order_id),
      KEY status (status)
    ) {$charset_collate};";

    $table_mockup_comments = $wpdb->prefix . 'pn_cm_mockup_comments';

    $sql .= "\nCREATE TABLE {$table_mockup_comments} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      mockup_flow_id BIGINT(20) UNSIGNED NOT NULL,
      mockup_id VARCHAR(100) NOT NULL,
      user_id BIGINT(20) UNSIGNED DEFAULT NULL,
      user_name VARCHAR(255) NOT NULL,
      comment_text LONGTEXT NOT NULL,
      is_resolved TINYINT(1) DEFAULT 0,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY  (id),
      KEY mockup_flow_id (mockup_flow_id),
      KEY mockup_id (mockup_id)
    ) {$charset_collate};";

    $table_wa_queue = $wpdb->prefix . 'pn_cm_whatsapp_message_queue';

    $sql .= "\nCREATE TABLE {$table_wa_queue} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      phone_number VARCHAR(20) NOT NULL,
      message_text LONGTEXT NOT NULL,
      message_images LONGTEXT DEFAULT NULL,
      conversation_id BIGINT(20) UNSIGNED DEFAULT 0,
      funnel_id BIGINT(20) UNSIGNED DEFAULT 0,
      node_id VARCHAR(255) DEFAULT '',
      scheduled_for DATETIME NOT NULL,
      status VARCHAR(10) DEFAULT 'pending',
      attempts TINYINT UNSIGNED DEFAULT 0,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      sent_at DATETIME DEFAULT NULL,
      error_message TEXT DEFAULT NULL,
      PRIMARY KEY  (id),
      KEY phone_number (phone_number),
      KEY status_scheduled (status, scheduled_for),
      KEY conversation_id (conversation_id)
    ) {$charset_collate};";

    $table_conversations = $wpdb->prefix . 'pn_cm_conversations';

    $sql .= "\nCREATE TABLE {$table_conversations} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      org_id BIGINT(20) UNSIGNED DEFAULT 0,
      user_id BIGINT(20) UNSIGNED DEFAULT 0,
      platform VARCHAR(50) NOT NULL,
      identifier VARCHAR(255) DEFAULT '',
      contact_name VARCHAR(255) DEFAULT '',
      subject VARCHAR(255) DEFAULT '',
      notes LONGTEXT DEFAULT NULL,
      external_id VARCHAR(255) DEFAULT '',
      source VARCHAR(50) DEFAULT 'manual',
      messages LONGTEXT DEFAULT NULL,
      cached_at DATETIME DEFAULT NULL,
      status VARCHAR(20) DEFAULT 'active',
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY  (id),
      KEY org_id (org_id),
      KEY user_id (user_id),
      KEY platform (platform),
      KEY status (status),
      KEY external_lookup (platform, external_id(191))
    ) {$charset_collate};";

    $table_activity_log = $wpdb->prefix . 'pn_cm_activity_log';

    $sql .= "\nCREATE TABLE {$table_activity_log} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT(20) UNSIGNED DEFAULT 0,
      user_name VARCHAR(255) DEFAULT '',
      action_type VARCHAR(50) NOT NULL,
      object_type VARCHAR(50) DEFAULT '',
      object_id BIGINT(20) UNSIGNED DEFAULT 0,
      object_title VARCHAR(255) DEFAULT '',
      description TEXT NOT NULL,
      ip_address VARCHAR(45) DEFAULT '',
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY  (id),
      KEY action_type (action_type),
      KEY object_type (object_type),
      KEY user_id (user_id),
      KEY created_at (created_at)
    ) {$charset_collate};";

    $table_chatbot_conversations = $wpdb->prefix . 'pn_cm_chatbot_conversations';

    $sql .= "\nCREATE TABLE {$table_chatbot_conversations} (
      id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      funnel_id BIGINT(20) UNSIGNED NOT NULL,
      node_id VARCHAR(100) NOT NULL,
      session_id VARCHAR(100) NOT NULL,
      user_id BIGINT(20) UNSIGNED DEFAULT NULL,
      source_url TEXT DEFAULT NULL,
      source_title VARCHAR(255) DEFAULT NULL,
      messages LONGTEXT NOT NULL,
      message_count INT UNSIGNED DEFAULT 0,
      status VARCHAR(20) DEFAULT 'active',
      created_at DATETIME NOT NULL,
      updated_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY idx_session_funnel_node (session_id, funnel_id, node_id),
      KEY idx_funnel_node (funnel_id, node_id),
      KEY idx_updated (updated_at)
    ) {$charset_collate};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    // One-time migration: repair corrupted JSON in funnel canvas data.
    self::pn_customers_manager_repair_funnel_canvas_json();

    update_option('pn_customers_manager_db_version', PN_CUSTOMERS_MANAGER_DB_VERSION);
  }

  /**
   * Repair corrupted JSON in funnel canvas meta by escaping control characters.
   *
   * Previously this ran on every page load in the funnel builder; now it runs
   * only during DB migration so the cost is paid once.
   */
  private static function pn_customers_manager_repair_funnel_canvas_json() {
    global $wpdb;

    $meta_key = 'pn_cm_funnel_canvas';

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results( $wpdb->prepare(
      "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value != ''",
      $meta_key
    ) );

    if ( empty( $rows ) ) {
      return;
    }

    foreach ( $rows as $row ) {
      $canvas_data = $row->meta_value;

      // Skip if JSON is already valid.
      if ( json_decode( $canvas_data, true ) !== null ) {
        continue;
      }

      // Attempt to repair by escaping control characters.
      $repaired = preg_replace_callback( '/[\x00-\x1f\x7f]/', function( $m ) {
        $c = $m[0];
        if ( $c === "\n" ) return '\\n';
        if ( $c === "\r" ) return '\\r';
        if ( $c === "\t" ) return '\\t';
        return sprintf( '\\u%04x', ord( $c ) );
      }, $canvas_data );

      if ( json_decode( $repaired, true ) !== null ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
          $wpdb->postmeta,
          // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Direct update of meta_value is required here
          [ 'meta_value' => $repaired ],
          // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Direct update with meta_key is required here
          [ 'post_id' => $row->post_id, 'meta_key' => $meta_key ],
          [ '%s' ],
          [ '%d', '%s' ]
        );
      }
    }
  }

}