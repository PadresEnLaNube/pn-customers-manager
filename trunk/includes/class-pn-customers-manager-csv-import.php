<?php
/**
 * CSV Import for Organizations.
 *
 * Adds an "Import CSV" button to the Organizations admin list page
 * with template download, preview table and bulk import.
 *
 * @link       padresenlanube.com/
 * @since      1.0.0
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 * @author     Padres en la Nube
 */
class PN_CUSTOMERS_MANAGER_Csv_Import {

  const NONCE_ACTION = 'pn_customers_manager_csv_import';

  /**
   * Sanitize a CSV cell value to prevent formula injection.
   *
   * Cells starting with =, +, -, @, tab, or carriage return can execute
   * formulas when opened in Excel/LibreOffice. Prefix with apostrophe to neutralize.
   *
   * @param string $value The raw cell value.
   * @return string Sanitized value.
   */
  private static function sanitize_csv_cell( $value ) {
    if ( is_string( $value ) && preg_match( '/^[=+\-@\t\r]/', $value ) ) {
      $value = "'" . $value;
    }
    return $value;
  }

  /**
   * Meta fields available for CSV import.
   * key => [ label, type ]
   */
  private static function pn_customers_manager_get_csv_meta_fields() {
    return [
      'pn_cm_organization_legal_name'          => [__('Legal name', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_traof_name'          => [__('Trade name', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_segment'             => [__('Segment', 'pn-customers-manager'), 'select'],
      'pn_cm_organization_industry'            => [__('Industry', 'pn-customers-manager'), 'select'],
      'pn_cm_organization_team_size'           => [__('Team size', 'pn-customers-manager'), 'select'],
      'pn_cm_organization_annual_revenue'      => [__('Annual revenue', 'pn-customers-manager'), 'select'],
      'pn_cm_organization_phone'               => [__('Phone', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_email'               => [__('Email', 'pn-customers-manager'), 'email'],
      'pn_cm_organization_website'             => [__('Website', 'pn-customers-manager'), 'url'],
      'pn_cm_organization_linkedin'            => [__('LinkedIn', 'pn-customers-manager'), 'url'],
      'pn_cm_organization_country'             => [__('Country', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_region'              => [__('Region', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_city'                => [__('City', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_address'             => [__('Address', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_postal_code'         => [__('Postal code', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_fiscal_id'           => [__('Tax ID', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_lead_source'         => [__('Lead source', 'pn-customers-manager'), 'select'],
      'pn_cm_organization_lifecycle_stage'     => [__('Lifecycle stage', 'pn-customers-manager'), 'select'],
      'pn_cm_organization_pipeline_stage'      => [__('Pipeline stage', 'pn-customers-manager'), 'select'],
      'pn_cm_organization_priority'            => [__('Priority', 'pn-customers-manager'), 'select'],
      'pn_cm_organization_health'              => [__('Account health', 'pn-customers-manager'), 'select'],
      'pn_cm_organization_lead_score'          => [__('Lead score', 'pn-customers-manager'), 'number'],
      'pn_cm_organization_owner'               => [__('Owner (user ID)', 'pn-customers-manager'), 'number'],
      'pn_cm_organization_last_contact_date'   => [__('Last contact date', 'pn-customers-manager'), 'date'],
      'pn_cm_organization_last_contact_channel'=> [__('Last contact channel', 'pn-customers-manager'), 'select'],
      'pn_cm_organization_next_action'         => [__('Next action', 'pn-customers-manager'), 'textarea'],
      'pn_cm_organization_billing_email'       => [__('Billing email', 'pn-customers-manager'), 'email'],
      'pn_cm_organization_billing_phone'       => [__('Billing phone', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_billing_address'     => [__('Billing address', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_tags'                => [__('Tags (comma-separated)', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_notes'               => [__('Internal notes', 'pn-customers-manager'), 'textarea'],
      'pn_cm_organization_funnel_id'           => [__('Funnel ID', 'pn-customers-manager'), 'number'],
      'pn_cm_organization_funnel_stage'        => [__('Funnel stage', 'pn-customers-manager'), 'text'],
      'pn_cm_organization_funnel_status'       => [__('Funnel status', 'pn-customers-manager'), 'select'],
    ];
  }

  /**
   * Example row for the CSV template (indexed by labels).
   * Select fields show all valid options separated by " | ".
   */
  private static function pn_customers_manager_get_csv_example_row() {
    $select_options = self::pn_customers_manager_get_csv_select_options();
    $meta           = self::pn_customers_manager_get_csv_meta_fields();

    // Base examples indexed by internal key
    $raw = [
      'post_title'   => 'Acme Corp',
      'post_content' => 'Leading provider of innovative solutions.',
      'post_excerpt' => 'Tech company',
      'post_status'  => 'publish',
      'pn_cm_organization_legal_name'          => 'Acme Corporation S.L.',
      'pn_cm_organization_traof_name'          => 'Acme',
      'pn_cm_organization_phone'               => '+34 600 123 456',
      'pn_cm_organization_email'               => 'info@acme.com',
      'pn_cm_organization_website'             => 'https://acme.com',
      'pn_cm_organization_linkedin'            => 'https://linkedin.com/company/acme',
      'pn_cm_organization_country'             => 'Spain',
      'pn_cm_organization_region'              => 'Madrid',
      'pn_cm_organization_city'                => 'Madrid',
      'pn_cm_organization_address'             => 'Calle Gran Fra 1',
      'pn_cm_organization_postal_code'         => '28001',
      'pn_cm_organization_fiscal_id'           => 'B12345678',
      'pn_cm_organization_lead_score'          => '60',
      'pn_cm_organization_owner'               => '1',
      'pn_cm_organization_last_contact_date'   => '2026-01-15',
      'pn_cm_organization_next_action'         => 'Send proposal next week',
      'pn_cm_organization_billing_email'       => 'billing@acme.com',
      'pn_cm_organization_billing_phone'       => '+34 600 789 012',
      'pn_cm_organization_billing_address'     => 'Calle Gran Fra 1, 28001 Madrid',
      'pn_cm_organization_tags'                => 'VIP, Renewal',
      'pn_cm_organization_notes'               => 'Key account - assigned to sales team A.',
      'pn_cm_organization_funnel_id'           => '',
      'pn_cm_organization_funnel_stage'        => '',
    ];

    // Override select fields with their valid options
    foreach ($select_options as $key => $options) {
      $raw[$key] = implode(' | ', $options);
    }

    // Reindex by labels
    $label_map = [
      'post_title'   => __('Title', 'pn-customers-manager'),
      'post_content' => __('Content', 'pn-customers-manager'),
      'post_excerpt' => __('Excerpt', 'pn-customers-manager'),
      'post_status'  => __('Status', 'pn-customers-manager'),
    ];
    foreach ($meta as $key => $info) {
      $label_map[$key] = $info[0];
    }

    $row = [];
    foreach ($label_map as $key => $label) {
      $row[$label] = isset($raw[$key]) ? $raw[$key] : '';
    }

    // Taxonomies
    $taxonomies = get_object_taxonomies('pn_cm_organization', 'objects');
    foreach ($taxonomies as $tax) {
      $row[$tax->label] = ($tax->name === 'pn_cm_organization_category') ? 'Technology, SaaS' : '';
    }

    return $row;
  }

  /**
   * Valid options for select-type meta fields.
   */
  private static function pn_customers_manager_get_csv_select_options() {
    return [
      'pn_cm_organization_segment'             => ['startup', 'smb', 'enterprise', 'nonprofit', 'government'],
      'pn_cm_organization_industry'            => ['software', 'services', 'manufacturing', 'education', 'health', 'finance', 'retail', 'other'],
      'pn_cm_organization_team_size'           => ['1-10', '11-50', '51-200', '201-500', '500+'],
      'pn_cm_organization_annual_revenue'      => ['<250k', '250k-1m', '1m-5m', '5m-20m', '>20m'],
      'pn_cm_organization_lead_source'         => ['website', 'ads', 'event', 'referral', 'outbound', 'partner', 'other'],
      'pn_cm_organization_lifecycle_stage'     => ['lead', 'marketing_qualified', 'sales_qualified', 'opportunity', 'customer', 'churned'],
      'pn_cm_organization_pipeline_stage'      => ['qualification', 'discovery', 'proposal', 'negotiation', 'closed_won', 'closed_lost'],
      'pn_cm_organization_priority'            => ['high', 'medium', 'low'],
      'pn_cm_organization_health'              => ['healthy', 'risk', 'churn'],
      'pn_cm_organization_last_contact_channel'=> ['email', 'call', 'meeting', 'chat', 'event', 'other'],
      'pn_cm_organization_funnel_status'       => self::get_funnel_status_ids(),
    ];
  }

  /**
   * Get enabled funnel status IDs from config or return defaults.
   */
  private static function get_funnel_status_ids() {
    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Settings' ) && method_exists( 'PN_CUSTOMERS_MANAGER_Settings', 'pn_customers_manager_get_funnel_states_config' ) ) {
      $ids = [];
      foreach ( PN_CUSTOMERS_MANAGER_Settings::pn_customers_manager_get_funnel_states_config() as $s ) {
        if ( ! empty( $s['enabled'] ) ) {
          $ids[] = $s['id'];
        }
      }
      if ( ! empty( $ids ) ) {
        return $ids;
      }
    }
    return [ 'not_started', 'in_progress', 'stalled', 'won', 'lost' ];
  }

  /**
   * Inverse map: label → key for translating CSV headers back to internal keys.
   */
  private static function pn_customers_manager_get_csv_label_to_key_map() {
    // English fallbacks (always present for retrocompatibility)
    $map = [
      'Title'   => 'post_title',
      'Content' => 'post_content',
      'Excerpt' => 'post_excerpt',
      'Status'  => 'post_status',
    ];

    // Translated labels (override English if different)
    $map[__('Title', 'pn-customers-manager')]   = 'post_title';
    $map[__('Content', 'pn-customers-manager')] = 'post_content';
    $map[__('Excerpt', 'pn-customers-manager')] = 'post_excerpt';
    $map[__('Status', 'pn-customers-manager')]  = 'post_status';

    $meta = self::pn_customers_manager_get_csv_meta_fields();
    foreach ($meta as $key => $info) {
      // $info[0] is already translated via __()
      $map[$info[0]] = $key;
    }

    // English fallback labels for meta fields
    $english_labels = [
      'Legal name' => 'pn_cm_organization_legal_name', 'Trade name' => 'pn_cm_organization_traof_name',
      'Segment' => 'pn_cm_organization_segment', 'Industry' => 'pn_cm_organization_industry',
      'Team size' => 'pn_cm_organization_team_size', 'Annual revenue' => 'pn_cm_organization_annual_revenue',
      'Phone' => 'pn_cm_organization_phone', 'Email' => 'pn_cm_organization_email',
      'Website' => 'pn_cm_organization_website', 'LinkedIn' => 'pn_cm_organization_linkedin',
      'Country' => 'pn_cm_organization_country', 'Region' => 'pn_cm_organization_region',
      'City' => 'pn_cm_organization_city', 'Address' => 'pn_cm_organization_address',
      'Postal code' => 'pn_cm_organization_postal_code', 'Tax ID' => 'pn_cm_organization_fiscal_id',
      'Lead source' => 'pn_cm_organization_lead_source', 'Lifecycle stage' => 'pn_cm_organization_lifecycle_stage',
      'Pipeline stage' => 'pn_cm_organization_pipeline_stage', 'Priority' => 'pn_cm_organization_priority',
      'Account health' => 'pn_cm_organization_health', 'Lead score' => 'pn_cm_organization_lead_score',
      'Owner (user ID)' => 'pn_cm_organization_owner', 'Last contact date' => 'pn_cm_organization_last_contact_date',
      'Last contact channel' => 'pn_cm_organization_last_contact_channel', 'Next action' => 'pn_cm_organization_next_action',
      'Billing email' => 'pn_cm_organization_billing_email', 'Billing phone' => 'pn_cm_organization_billing_phone',
      'Billing address' => 'pn_cm_organization_billing_address', 'Tags (comma-separated)' => 'pn_cm_organization_tags',
      'Internal notes' => 'pn_cm_organization_notes', 'Funnel ID' => 'pn_cm_organization_funnel_id',
      'Funnel stage' => 'pn_cm_organization_funnel_stage', 'Funnel status' => 'pn_cm_organization_funnel_status',
    ];
    foreach ($english_labels as $en_label => $key) {
      if (!isset($map[$en_label])) {
        $map[$en_label] = $key;
      }
    }

    $taxonomies = get_object_taxonomies('pn_cm_organization', 'objects');
    foreach ($taxonomies as $tax) {
      $map[$tax->label] = 'tax:' . $tax->name;
    }

    return $map;
  }

  /**
   * Key → translated label map for display purposes.
   */
  private static function pn_customers_manager_get_csv_key_to_label_map() {
    $map = [
      'post_title'   => __('Title', 'pn-customers-manager'),
      'post_content' => __('Content', 'pn-customers-manager'),
      'post_excerpt' => __('Excerpt', 'pn-customers-manager'),
      'post_status'  => __('Status', 'pn-customers-manager'),
    ];

    $meta = self::pn_customers_manager_get_csv_meta_fields();
    foreach ($meta as $key => $info) {
      $map[$key] = $info[0];
    }

    $taxonomies = get_object_taxonomies('pn_cm_organization', 'objects');
    foreach ($taxonomies as $tax) {
      $map['tax:' . $tax->name] = $tax->label;
    }

    return $map;
  }

  /* ───────────────────────────────────────────────
   *  BUTTON + MODAL INJECTION (admin_head on edit.php)
   * ─────────────────────────────────────────────── */

  public function pn_customers_manager_csv_inject_button() {
    $screen = get_current_screen();

    if (!$screen || $screen->post_type !== 'pn_cm_organization') {
      return;
    }

    if (!current_user_can('edit_pn_cm_organizations')) {
      return;
    }

    $nonce = wp_create_nonce(self::NONCE_ACTION);
    $ajax_url = admin_url('admin-ajax.php');
    $template_url = add_query_arg([
      'action'   => 'pn_customers_manager_csv_template',
      '_wpnonce' => $nonce,
    ], $ajax_url);

    self::pn_customers_manager_csv_render_css();
    self::pn_customers_manager_csv_render_modal($template_url);
    self::pn_customers_manager_csv_render_js($ajax_url, $nonce);
  }

  /* ───────────────────────────────────────────────
   *  INLINE CSS
   * ─────────────────────────────────────────────── */

  private static function pn_customers_manager_csv_render_css() {
    // Styles moved to assets/css/admin/pn-customers-manager-admin.css
  }

  /* ───────────────────────────────────────────────
   *  MODAL HTML
   * ─────────────────────────────────────────────── */

  private static function pn_customers_manager_csv_render_modal($template_url) {
    ?>
    <div id="pn-cm-csv-overlay" class="pn-cm-csv-overlay">
      <div class="pn-cm-csv-modal" role="dialog" aria-modal="true" aria-labelledby="pn-cm-csv-modal-title">
        <div class="pn-cm-csv-header">
          <h2 id="pn-cm-csv-modal-title"><?php esc_html_e('Import Organizations from CSV', 'pn-customers-manager'); ?></h2>
          <button type="button" class="pn-cm-csv-close" id="pn-cm-csv-close" aria-label="<?php esc_attr_e('Close', 'pn-customers-manager'); ?>">&times;</button>
        </div>

        <div class="pn-cm-csv-body">
          <!-- Step 1: Upload -->
          <div id="pn-cm-csv-step-1" class="pn-cm-csv-step pn-cm-csv-active">
            <p><?php esc_html_e('Upload a CSV file to import organizations. The file must include at least a "post_title" column.', 'pn-customers-manager'); ?></p>
            <p>
              <a href="<?php echo esc_url($template_url); ?>" class="pn-cm-csv-template-link" target="_blank">
                
                <?php esc_html_e('Download CSV template', 'pn-customers-manager'); ?>
              </a>
            </p>
            <div class="pn-cm-csv-file-zone" id="pn-cm-csv-file-zone">
              <input type="file" id="pn-cm-csv-file" accept=".csv" />
              <label for="pn-cm-csv-file">
                <span class="dashicons dashicons-upload" style="font-size:28px;width:28px;height:28px;display:block;margin:0 auto 8px"></span>
                <?php esc_html_e('Click to select a CSV file or drag & drop it here', 'pn-customers-manager'); ?>
              </label>
              <div class="pn-cm-csv-file-name" id="pn-cm-csv-file-name"></div>
            </div>
          </div>

          <!-- Step 2: Preview -->
          <div id="pn-cm-csv-step-2" class="pn-cm-csv-step">
            <div class="pn-cm-csv-preview-wrap" id="pn-cm-csv-preview-wrap"></div>
            <div class="pn-cm-csv-row-count" id="pn-cm-csv-row-count"></div>
          </div>

          <!-- Step 3: Results -->
          <div id="pn-cm-csv-step-3" class="pn-cm-csv-step">
            <div id="pn-cm-csv-results"></div>
          </div>

          <!-- Loader -->
          <div class="pn-cm-csv-loader" id="pn-cm-csv-loader">
            <?php PN_CUSTOMERS_MANAGER_Data::pn_customers_manager_loader(true); ?>
            <p id="pn-cm-csv-loader-text"><?php esc_html_e('Processing…', 'pn-customers-manager'); ?></p>
          </div>
        </div>

        <div class="pn-cm-csv-footer" id="pn-cm-csv-footer"></div>
      </div>
    </div>
    <?php
  }

  /* ───────────────────────────────────────────────
   *  INLINE JS
   * ─────────────────────────────────────────────── */

  private static function pn_customers_manager_csv_render_js($ajax_url, $nonce) {
    wp_enqueue_script(
      'pn-customers-manager-csv-import',
      PN_CUSTOMERS_MANAGER_URL . 'assets/js/admin/pn-customers-manager-csv-import.js',
      [],
      PN_CUSTOMERS_MANAGER_VERSION,
      true
    );

    wp_localize_script('pn-customers-manager-csv-import', 'pnCmCsvImport', [
      'ajaxUrl' => $ajax_url,
      'nonce'   => $nonce,
      'context' => 'admin',
      'i18n'    => self::pn_customers_manager_csv_get_i18n(),
    ]);
  }

  /* ───────────────────────────────────────────────
   *  AJAX: Download CSV Template
   * ─────────────────────────────────────────────── */

  public function pn_customers_manager_csv_download_template() {
    if (!current_user_can('edit_pn_cm_organizations')) {
      wp_die(esc_html__('Forbidden', 'pn-customers-manager'), 403);
    }

    check_admin_referer(self::NONCE_ACTION);

    $meta = self::pn_customers_manager_get_csv_meta_fields();
    $taxonomies = get_object_taxonomies('pn_cm_organization', 'objects');

    // Header with readable translated labels
    $header = [
      __('Title', 'pn-customers-manager'),
      __('Content', 'pn-customers-manager'),
      __('Excerpt', 'pn-customers-manager'),
      __('Status', 'pn-customers-manager'),
    ];
    foreach ($meta as $key => $info) {
      $header[] = $info[0];
    }
    foreach ($taxonomies as $tax) {
      $header[] = $tax->label;
    }

    // Example row (already indexed by labels)
    $example = self::pn_customers_manager_get_csv_example_row();
    $example_row = [];
    foreach ($header as $label) {
      $example_row[] = isset($example[$label]) ? $example[$label] : '';
    }

    $filename = 'organizations-import-template.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    // BOM for Excel UTF-8
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($output, $header);
    fputcsv($output, $example_row);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Writing CSV to php://output stream.
    fclose($output);
    exit;
  }

  /* ───────────────────────────────────────────────
   *  AJAX: Preview CSV
   * ─────────────────────────────────────────────── */

  public function pn_customers_manager_csv_preview() {
    if (!current_user_can('manage_options') && !current_user_can('pn_cm_export_crm')) {
      wp_send_json_error(__('Permission denied.', 'pn-customers-manager'));
    }

    check_ajax_referer(self::NONCE_ACTION);

    if (empty($_FILES['csv_file']['tmp_name'])) {
      wp_send_json_error(__('No file uploaded.', 'pn-customers-manager'));
    }

    $file = sanitize_text_field($_FILES['csv_file']['tmp_name']);

    // Validate MIME
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file);
    finfo_close($finfo);

    $allowed = ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel', 'text/x-csv'];
    if (!in_array($mime, $allowed, true)) {
      wp_send_json_error(__('Invalid file type. Please upload a CSV file.', 'pn-customers-manager'));
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading uploaded CSV temp file.
    $handle = fopen($file, 'r');
    if ($handle === false) {
      wp_send_json_error(__('Could not open the file.', 'pn-customers-manager'));
    }

    // Skip BOM
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reading BOM bytes from CSV stream.
    $bom = fread($handle, 3);
    if ($bom !== "\xEF\xBB\xBF") {
      rewind($handle);
    }

    $header = fgetcsv($handle);
    if (!$header) {
      // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing CSV file handle on error.
      fclose($handle);
      wp_send_json_error(__('Could not read CSV headers.', 'pn-customers-manager'));
    }

    $header = array_map('trim', $header);

    // Translate label headers to internal keys (supports both labels and legacy keys)
    $label_to_key = self::pn_customers_manager_get_csv_label_to_key_map();
    foreach ($header as &$col) {
      if (isset($label_to_key[$col])) {
        $col = $label_to_key[$col];
      }
    }
    unset($col);

    if (!in_array('post_title', $header, true)) {
      // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing CSV file handle on validation error.
      fclose($handle);
      wp_send_json_error(__('Missing required column: post_title (or Title)', 'pn-customers-manager'));
    }

    $rows = [];
    while (($data = fgetcsv($handle)) !== false) {
      $filtered = array_filter($data, function($v) { return $v !== '' && $v !== null; });
      if (empty($filtered)) {
        continue;
      }
      if (count($header) === count($data)) {
        // Sanitize each cell to prevent CSV formula injection.
        $data = array_map( [ __CLASS__, 'sanitize_csv_cell' ], $data );
        $rows[] = array_combine($header, $data);
      }
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing CSV file handle after reading rows.
    fclose($handle);

    // Build display headers (translated labels) for preview table
    $key_to_label = self::pn_customers_manager_get_csv_key_to_label_map();
    $display_header = [];
    foreach ($header as $key) {
      $display_header[] = isset($key_to_label[$key]) ? $key_to_label[$key] : $key;
    }

    wp_send_json_success([
      'header'         => $header,
      'display_header' => $display_header,
      'rows'           => $rows,
    ]);
  }

  /* ───────────────────────────────────────────────
   *  AJAX: Import
   * ─────────────────────────────────────────────── */

  public function pn_customers_manager_csv_import() {
    if (!current_user_can('manage_options') && !current_user_can('pn_cm_export_crm')) {
      wp_send_json_error(__('Permission denied.', 'pn-customers-manager'));
    }

    check_ajax_referer(self::NONCE_ACTION);

    $raw  = isset($_POST['rows']) ? sanitize_text_field(wp_unslash($_POST['rows'])) : '';
    $rows = json_decode($raw, true);

    if (empty($rows) || !is_array($rows)) {
      wp_send_json_error(__('No data to import.', 'pn-customers-manager'));
    }

    $meta_fields = self::pn_customers_manager_get_csv_meta_fields();
    $taxonomies  = get_object_taxonomies('pn_cm_organization', 'objects');
    $tax_slugs   = [];
    foreach ($taxonomies as $tax) {
      $tax_slugs['tax:' . $tax->name] = $tax->name;
    }

    $results = [
      'created' => 0,
      'errors'  => [],
    ];

    $post_fields = ['post_title', 'post_content', 'post_excerpt', 'post_status'];

    foreach ($rows as $index => $row) {
      $row_num = $index + 1;

      $title = isset($row['post_title']) ? sanitize_text_field(trim($row['post_title'])) : '';
      if (empty($title)) {
        // translators: %d is the CSV row number
        $results['errors'][] = sprintf(__('Row %d: post_title is empty, skipped.', 'pn-customers-manager'), $row_num);
        continue;
      }

      $post_data = [
        'post_title'   => $title,
        'post_content' => isset($row['post_content']) ? wp_kses_post($row['post_content']) : '',
        'post_excerpt' => isset($row['post_excerpt']) ? sanitize_text_field($row['post_excerpt']) : '',
        'post_status'  => 'publish',
        'post_type'    => 'pn_cm_organization',
      ];

      if (!empty($row['post_status'])) {
        $status = sanitize_text_field($row['post_status']);
        if (in_array($status, ['publish', 'draft', 'pending', 'private'], true)) {
          $post_data['post_status'] = $status;
        }
      }

      $post_id = wp_insert_post($post_data, true);

      if (is_wp_error($post_id)) {
        // translators: %1$d is the CSV row number, %2$s is the error message
        $results['errors'][] = sprintf(
          /* translators: 1: row number, 2: error message. */
          __('Row %1$d: Error creating post - %2$s', 'pn-customers-manager'),
          $row_num,
          $post_id->get_error_message()
        );
        continue;
      }

      // Meta fields
      foreach ($row as $col => $value) {
        if (in_array($col, $post_fields, true)) {
          continue;
        }
        if (isset($tax_slugs[$col])) {
          continue;
        }
        if (!isset($meta_fields[$col])) {
          continue;
        }

        $value = trim($value);
        if ($value === '') {
          continue;
        }

        $field_type = $meta_fields[$col][1];

        switch ($field_type) {
          case 'email':
            $value = sanitize_email($value);
            break;
          case 'url':
            $value = esc_url_raw($value);
            break;
          case 'number':
            $value = is_numeric($value) ? $value : '';
            break;
          case 'textarea':
            $value = wp_kses_post($value);
            break;
          default:
            $value = sanitize_text_field($value);
            break;
        }

        if ($value !== '') {
          update_post_meta($post_id, $col, $value);
        }
      }

      // Taxonomy terms
      foreach ($tax_slugs as $csv_col => $tax_name) {
        if (empty($row[$csv_col])) {
          continue;
        }

        $terms = array_map('trim', explode(',', $row[$csv_col]));
        $terms = array_filter($terms);

        if (!empty($terms)) {
          $term_ids = [];
          foreach ($terms as $term_name) {
            $existing = get_term_by('name', $term_name, $tax_name);
            if ($existing) {
              $term_ids[] = $existing->term_id;
            } else {
              $inserted = wp_insert_term($term_name, $tax_name);
              if (!is_wp_error($inserted)) {
                $term_ids[] = $inserted['term_id'];
              }
            }
          }

          if (!empty($term_ids)) {
            wp_set_object_terms($post_id, $term_ids, $tax_name);
          }
        }
      }

      $results['created']++;
    }

    wp_send_json_success($results);
  }

  /* ───────────────────────────────────────────────
   *  FRONT-END MODAL + ASSETS (called from shortcode)
   * ─────────────────────────────────────────────── */

  public static function pn_customers_manager_csv_render_frontend() {
    if (!current_user_can('edit_pn_cm_organizations')) {
      return;
    }

    $nonce = wp_create_nonce(self::NONCE_ACTION);
    $ajax_url = admin_url('admin-ajax.php');
    $template_url = add_query_arg([
      'action'   => 'pn_customers_manager_csv_template',
      '_wpnonce' => $nonce,
    ], $ajax_url);

    self::pn_customers_manager_csv_render_css();
    self::pn_customers_manager_csv_render_modal($template_url);
    self::pn_customers_manager_csv_render_js_frontend($ajax_url, $nonce);
  }

  /* ───────────────────────────────────────────────
   *  INLINE JS (front-end variant)
   * ─────────────────────────────────────────────── */

  private static function pn_customers_manager_csv_render_js_frontend($ajax_url, $nonce) {
    wp_enqueue_script(
      'pn-customers-manager-csv-import',
      PN_CUSTOMERS_MANAGER_URL . 'assets/js/admin/pn-customers-manager-csv-import.js',
      [],
      PN_CUSTOMERS_MANAGER_VERSION,
      true
    );

    wp_localize_script('pn-customers-manager-csv-import', 'pnCmCsvImport', [
      'ajaxUrl' => $ajax_url,
      'nonce'   => $nonce,
      'context' => 'frontend',
      'i18n'    => self::pn_customers_manager_csv_get_i18n(),
    ]);
  }

  /**
   * Shared i18n strings for the CSV import JS.
   */
  private static function pn_customers_manager_csv_get_i18n() {
    return [
      'importCsv'              => __('Import CSV', 'pn-customers-manager'),
      'preview'                => __('Preview', 'pn-customers-manager'),
      'back'                   => __('Back', 'pn-customers-manager'),
      'importBtn'              => __('Import', 'pn-customers-manager'),
      'closeReload'            => __('Close & reload', 'pn-customers-manager'),
      'selectFile'             => __('Please select a CSV file first.', 'pn-customers-manager'),
      'parsingCsv'             => __('Parsing CSV…', 'pn-customers-manager'),
      'processing'             => __('Processing…', 'pn-customers-manager'),
      'noDataRows'             => __('The CSV file has no data rows.', 'pn-customers-manager'),
      'rowsFound'              => __('rows found', 'pn-customers-manager'),
      'showingFirst50'         => __('showing first 50', 'pn-customers-manager'),
      'importingOrganizations' => __('Importing organizations…', 'pn-customers-manager'),
      'organizationsCreated'   => __('organizations created successfully.', 'pn-customers-manager'),
      'errors'                 => __('Errors:', 'pn-customers-manager'),
    ];
  }
}
