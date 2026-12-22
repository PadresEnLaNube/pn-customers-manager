<?php
/**
 * Funnel Form helper.
 *
 * Renders dynamic forms defined in the Funnel Builder (shortcode + Gutenberg block),
 * handles AJAX submissions with Akismet integration and email notifications.
 *
 * @since   1.2.19
 * @package pn-customers-manager
 */

class PN_CUSTOMERS_MANAGER_Funnel_Form {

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
      'pn-customers-manager-funnel-form-block',
      PN_CUSTOMERS_MANAGER_URL . 'assets/js/blocks/pn-customers-manager-funnel-form.js',
      ['wp-blocks', 'wp-element', 'wp-i18n', 'wp-components', 'wp-block-editor', 'pn-customers-manager-block-preview'],
      $this->version,
      true
    );

    if (function_exists('wp_set_script_translations')) {
      wp_set_script_translations('pn-customers-manager-funnel-form-block', 'pn-customers-manager', PN_CUSTOMERS_MANAGER_DIR . 'languages');
    }

    wp_localize_script('pn-customers-manager-funnel-form-block', 'pnCmFunnelFormBlock', [
      'funnels' => self::get_funnels_with_forms(),
    ]);

    register_block_type('pn-customers-manager/funnel-form', [
      'editor_script'   => 'pn-customers-manager-funnel-form-block',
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

    return self::render_form($atts);
  }

  /**
   * Render the public funnel form (used by shortcode and block).
   *
   * @param array $atts Shortcode attributes.
   * @return string
   */
  public static function render_form($atts = []) {
    $defaults = [
      'funnel_id' => 0,
      'node_id'   => '',
    ];

    $atts = shortcode_atts($defaults, $atts, 'pn-customers-manager-funnel-form');
    $funnel_id = absint($atts['funnel_id']);
    $node_id   = sanitize_text_field($atts['node_id']);

    if (empty($funnel_id) || empty($node_id)) {
      return '';
    }

    $config = PN_CUSTOMERS_MANAGER_Funnel_Builder::get_form_node_config($funnel_id, $node_id);
    if (!$config) {
      return '';
    }

    $form_fields   = isset($config['form_fields']) ? $config['form_fields'] : [];
    $form_title    = isset($config['form_title']) ? $config['form_title'] : '';
    $form_desc     = isset($config['form_description']) ? $config['form_description'] : '';
    $submit_text   = isset($config['form_submit_text']) && $config['form_submit_text'] !== '' ? $config['form_submit_text'] : __('Send', 'pn-customers-manager');
    $success_msg   = isset($config['form_success_message']) && $config['form_success_message'] !== '' ? $config['form_success_message'] : __('Form submitted successfully. Thank you.', 'pn-customers-manager');
    $honeypot      = !empty($config['form_honeypot']);

    $display_mode  = isset($config['form_display_mode']) && in_array($config['form_display_mode'], ['basic', 'sequential', 'fullscreen'], true)
                     ? $config['form_display_mode'] : 'basic';
    $fullscreen_bg = isset($config['form_fullscreen_bg']) && $config['form_fullscreen_bg'] !== ''
                     ? sanitize_hex_color($config['form_fullscreen_bg']) : '#ffffff';
    $is_stepped    = ($display_mode !== 'basic');

    if (empty($form_fields)) {
      return '';
    }

    $fields   = self::build_field_definitions($form_fields);
    $form_uid = 'pn-cm-funnel-form-' . $funnel_id . '-' . esc_attr($node_id) . '-' . wp_rand(1000, 99999);
    $nonce    = wp_create_nonce('pn-customers-manager-nonce');
    $ajax_url = admin_url('admin-ajax.php');

    // Check if any field is a file upload to add enctype
    $has_file_field = false;
    foreach ($form_fields as $ff) {
      if (isset($ff['type']) && $ff['type'] === 'file') {
        $has_file_field = true;
        break;
      }
    }

    // Enqueue the main plugin CSS so form wrapper classes are styled on any page
    if (!wp_style_is('pn-customers-manager', 'enqueued')) {
      wp_enqueue_style('pn-customers-manager', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager.css', [], ( defined( 'PN_CUSTOMERS_MANAGER_DIR' ) && file_exists( PN_CUSTOMERS_MANAGER_DIR . 'assets/css/pn-customers-manager.css' ) ? filemtime( PN_CUSTOMERS_MANAGER_DIR . 'assets/css/pn-customers-manager.css' ) : ( PN_CUSTOMERS_MANAGER_VERSION ) ), 'all');
    }

    ob_start();
    ?>
    <div class="pn-cm-funnel-form-wrap">
      <?php if (!empty($form_title)): ?>
        <h3 class="pn-cm-funnel-form-title"><?php echo esc_html($form_title); ?></h3>
      <?php endif; ?>

      <?php if (!empty($form_desc)): ?>
        <p class="pn-cm-funnel-form-description"><?php echo esc_html($form_desc); ?></p>
      <?php endif; ?>

      <form id="<?php echo esc_attr($form_uid); ?>" class="pn-customers-manager-form pn-cm-funnel-form" autocomplete="off" novalidate<?php echo $has_file_field ? ' enctype="multipart/form-data"' : ''; ?> data-ajax-url="<?php echo esc_attr($ajax_url); ?>" data-nonce="<?php echo esc_attr($nonce); ?>" data-success-message="<?php echo esc_attr($success_msg); ?>" data-display-mode="<?php echo esc_attr($display_mode); ?>"<?php if ($display_mode === 'fullscreen'): ?> data-fullscreen-bg="<?php echo esc_attr($fullscreen_bg); ?>"<?php endif; ?>>
        <?php $step_index = 0; ?>
        <?php foreach ($fields as $field): ?>
          <?php if ($is_stepped): ?>
            <div class="pn-cm-funnel-form-step" data-step="<?php echo esc_attr($step_index); ?>"<?php echo $step_index > 0 ? ' style="display:none"' : ''; ?>>
          <?php endif; ?>
          <?php
            ob_start();
            PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder($field, 'post', 0, 0, 'full');
            $field_html = ob_get_clean();
            echo wp_kses($field_html, PN_CUSTOMERS_MANAGER_KSES);
          ?>
          <?php if ($is_stepped): ?>
            </div>
          <?php endif; ?>
          <?php $step_index++; ?>
        <?php endforeach; ?>

        <input type="hidden" name="pn_cm_funnel_id" value="<?php echo esc_attr($funnel_id); ?>" />
        <input type="hidden" name="pn_cm_node_id" value="<?php echo esc_attr($node_id); ?>" />

        <?php if ($honeypot): ?>
          <div style="position:absolute;left:-9999px" aria-hidden="true">
            <input type="text" name="pn_cm_ff_website" value="" tabindex="-1" autocomplete="off" />
          </div>
        <?php endif; ?>

        <input type="hidden" name="pn_customers_manager_ajax_nonce" value="<?php echo esc_attr($nonce); ?>" />

        <div class="pn-customers-manager-text-align-right">
          <button type="submit" class="pn-customers-manager-btn"><?php echo esc_html($submit_text); ?></button>
        </div>

        <div class="pn-cm-funnel-form-feedback" role="alert"></div>
      </form>
    </div>

    <?php
    static $script_enqueued = false;
    if (!$script_enqueued) {
      wp_enqueue_script(
        'pn-customers-manager-funnel-form-handler',
        PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-funnel-form-handler.js',
        [],
        PN_CUSTOMERS_MANAGER_VERSION,
        true
      );

      wp_localize_script('pn-customers-manager-funnel-form-handler', 'pnCmFunnelForm', [
        'requiredFields'  => __('Please complete all required fields.', 'pn-customers-manager'),
        'invalidEmail'    => __('Enter a valid email address.', 'pn-customers-manager'),
        'sending'         => __('Sending...', 'pn-customers-manager'),
        'success'         => __('Form submitted successfully. Thank you.', 'pn-customers-manager'),
        'genericError'    => __('An error has occurred. Please try again.', 'pn-customers-manager'),
        'connectionError' => __('Connection error. Please try again.', 'pn-customers-manager'),
        'next'            => __('Next', 'pn-customers-manager'),
        'back'            => __('Back', 'pn-customers-manager'),
        'stepOf'          => __('of', 'pn-customers-manager'),
        'closeForm'       => __('Close', 'pn-customers-manager'),
      ]);

      $script_enqueued = true;
    }
    ?>
    <?php
    return ob_get_clean();
  }

  /**
   * Convert stored form_fields array to basepn field definitions.
   *
   * @param array $form_fields
   * @return array
   */
  public static function build_field_definitions($form_fields) {
    $fields = [];

    foreach ($form_fields as $field) {
      $id          = isset($field['id']) ? sanitize_key($field['id']) : '';
      $label       = isset($field['label']) ? $field['label'] : '';
      $type        = isset($field['type']) ? $field['type'] : 'text';
      $placeholder = isset($field['placeholder']) ? $field['placeholder'] : '';
      $required    = !empty($field['required']);
      $options_raw = isset($field['options']) ? $field['options'] : '';
      $content     = isset($field['content']) ? $field['content'] : '';

      if (empty($id)) continue;

      $off = [
        'id'          => $id,
        'label'       => $label,
        'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'required'    => $required,
        'placeholder' => $placeholder,
      ];

      switch ($type) {
        case 'textarea':
          $off['input'] = 'textarea';
          break;

        case 'select':
          $off['input']   = 'select';
          $off['type']    = 'select';
          $off['options'] = self::parse_options($options_raw);
          break;

        case 'checkbox':
          $off['input'] = 'input';
          $off['type']  = 'checkbox';
          break;

        case 'radio':
          $off['input']   = 'select';
          $off['type']    = 'select';
          $off['options'] = self::parse_options($options_raw);
          break;

        case 'info':
          $info_html = '';
          if (!empty($content)) {
            $info_html = '<p style="margin:0">' . wp_kses_post(nl2br(esc_html($content))) . '</p>';
          }
          $off = [
            'id'           => $id,
            'label'        => $label,
            'input'        => 'html',
            'html_content' => $info_html,
          ];
          break;

        case 'file':
          $off['input']  = 'input';
          $off['type']   = 'file';
          $off['upload'] = true;
          if (!empty($placeholder)) {
            $off['accept'] = $placeholder;
          }
          $off['placeholder'] = '';
          break;

        default:
          // text, email, number, tel, url, date
          $off['input'] = 'input';
          $off['type']  = in_array($type, ['text', 'email', 'number', 'tel', 'url', 'date'], true) ? $type : 'text';
          break;
      }

      $fields[] = $off;
    }

    return $fields;
  }

  /**
   * Parse "value|label\nvalue2|label2" into ['value' => 'label', ...].
   *
   * @param string $str
   * @return array
   */
  public static function parse_options($input) {
    $options = [];
    if (empty($input)) return $options;

    // New array format: [{value: "...", label: "..."}, ...]
    if (is_array($input)) {
      foreach ($input as $item) {
        if (is_array($item) && isset($item['value'])) {
          $val   = (string) $item['value'];
          $label = isset($item['label']) ? (string) $item['label'] : $val;
          if ($val === '' && $label === '') continue;
          $options[$val] = $label;
        }
      }
      return $options;
    }

    // Legacy string format: "value|label\n..."
    if (!is_string($input)) return $options;

    $lines = preg_split('/\r?\n/', trim($input));
    foreach ($lines as $line) {
      $line = trim($line);
      if ($line === '') continue;
      if (strpos($line, '|') !== false) {
        list($val, $label) = explode('|', $line, 2);
        $options[trim($val)] = trim($label);
      } else {
        $options[$line] = $line;
      }
    }

    return $options;
  }

  /**
   * Handle AJAX form submission.
   */
  public static function handle_submission() {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public form; honeypot and Akismet provide protection.
    $funnel_id = isset($_POST['pn_cm_funnel_id']) ? absint($_POST['pn_cm_funnel_id']) : 0;
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $node_id   = isset($_POST['pn_cm_node_id']) ? sanitize_text_field(wp_unslash($_POST['pn_cm_node_id'])) : '';

    if (empty($funnel_id) || empty($node_id)) {
      echo wp_json_encode([
        'error_key'     => 'pn_cm_ff_missing_ids',
        'error_content' => esc_html__('Invalid form.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $config = PN_CUSTOMERS_MANAGER_Funnel_Builder::get_form_node_config($funnel_id, $node_id);
    if (!$config) {
      echo wp_json_encode([
        'error_key'     => 'pn_cm_ff_not_found',
        'error_content' => esc_html__('Form not found.', 'pn-customers-manager'),
      ]);
      exit;
    }

    $form_fields     = isset($config['form_fields']) ? $config['form_fields'] : [];
    $form_title      = isset($config['form_title']) ? $config['form_title'] : '';
    $recipient_email = isset($config['form_recipient_email']) ? sanitize_email($config['form_recipient_email']) : '';
    $honeypot        = !empty($config['form_honeypot']);

    // Post-submission behaviour configured on the form node. The form's
    // own Redirect URL wins; when it is empty, the Page URL of a
    // connected Thank you node is used; with neither, the visitor stays
    // on the page and sees the success message, as before.
    $redirect_url = isset($config['form_redirect_url']) ? esc_url_raw($config['form_redirect_url']) : '';
    if ($redirect_url === '') {
      $redirect_url = PN_CUSTOMERS_MANAGER_Funnel_Builder::get_connected_thank_you_url($funnel_id, $node_id);
    }
    $ac_tag = isset($config['form_ac_tag']) ? sanitize_text_field($config['form_ac_tag']) : '';

    // Honeypot check
    if ($honeypot) {
      // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public form submission.
      $honey_val = isset($_POST['pn_cm_ff_website']) ? sanitize_text_field(wp_unslash($_POST['pn_cm_ff_website'])) : '';
      if (!empty($honey_val)) {
        echo wp_json_encode(['error_key' => '']);
        exit;
      }
    }

    // Validate required fields and collect submitted data
    $submitted_data = [];
    $sender_email   = '';

    foreach ($form_fields as $field) {
      $fid      = isset($field['id']) ? sanitize_key($field['id']) : '';
      $type     = isset($field['type']) ? $field['type'] : 'text';
      $required = !empty($field['required']);
      $label    = isset($field['label']) ? $field['label'] : $fid;

      if (empty($fid)) continue;

      // Info fields are display-only, skip them
      if ($type === 'info') continue;

      // File upload handling
      if ($type === 'file') {
        $value = '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Public form; file validated below.
        if (!empty($_FILES[$fid]) && $_FILES[$fid]['error'] === UPLOAD_ERR_OK) {
          // Validate file extension against accepted types
          $accept_str = isset($field['placeholder']) ? $field['placeholder'] : '';
          if (!empty($accept_str)) {
            $accepted = array_map('trim', explode(',', $accept_str));
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- File name used for extension check only.
            $file_ext = '.' . strtolower(pathinfo($_FILES[$fid]['name'], PATHINFO_EXTENSION));
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- tmp_name used for MIME type detection.
            $file_mime = mime_content_type($_FILES[$fid]['tmp_name']);
            $allowed = false;
            foreach ($accepted as $acc) {
              $acc = strtolower(trim($acc));
              if ($acc === '') continue;
              // Normalize: if it looks like an extension without dot, prepend dot
              if ($acc[0] !== '.' && strpos($acc, '/') === false) {
                $acc = '.' . $acc;
              }
              // Check extension match (e.g. .pdf) or MIME wildcard (e.g. image/*)
              if ($acc === $file_ext) {
                $allowed = true;
                break;
              }
              if (strpos($acc, '/') !== false && $file_mime) {
                if ($acc === $file_mime) {
                  $allowed = true;
                  break;
                }
                // Handle wildcards like image/*
                if (substr($acc, -2) === '/*' && strpos($file_mime, substr($acc, 0, -1)) === 0) {
                  $allowed = true;
                  break;
                }
              }
            }
            if (!$allowed) {
              echo wp_json_encode([
                'error_key'     => 'pn_cm_ff_invalid_file_type',
                'error_content' => sprintf(
                  /* translators: %s: accepted file types */
                  esc_html__('File type not allowed. Accepted types: %s', 'pn-customers-manager'),
                  esc_html($accept_str)
                ),
              ]);
              exit;
            }
          }

          // Global ceiling: regardless of the field configuration, public
          // forms may only receive safe document/image types up to 10 MB.
          $pn_cm_safe_mimes = [
            'pdf'  => 'application/pdf',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls'  => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'csv'  => 'text/csv',
            'txt'  => 'text/plain',
          ];
          $pn_cm_max_bytes = (int) apply_filters('pn_cm_public_form_file_max_bytes', 10 * MB_IN_BYTES);
          // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Public form; file validated here.
          $pn_cm_file_size = isset($_FILES[$fid]['size']) ? (int) $_FILES[$fid]['size'] : 0;
          // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public form; validated by wp_check_filetype_and_ext.
          $pn_cm_file_check = wp_check_filetype_and_ext($_FILES[$fid]['tmp_name'], $_FILES[$fid]['name'], $pn_cm_safe_mimes);
          if (empty($pn_cm_file_size) || $pn_cm_file_size > $pn_cm_max_bytes || empty($pn_cm_file_check['ext']) || empty($pn_cm_file_check['type'])) {
            echo wp_json_encode([
              'error_key'     => 'pn_cm_ff_invalid_file_type',
              'error_content' => esc_html__('File type not allowed or file too large.', 'pn-customers-manager'),
            ]);
            exit;
          }

          require_once ABSPATH . 'wp-admin/includes/file.php';
          // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public form submission.
          $upload = wp_handle_upload($_FILES[$fid], ['test_form' => false, 'mimes' => $pn_cm_safe_mimes]);
          if (!empty($upload['url'])) {
            $value = $upload['url'];
          }
        }

        if ($required && $value === '') {
          echo wp_json_encode([
            'error_key'     => 'pn_cm_ff_missing_fields',
            'error_content' => esc_html__('Please complete all required fields.', 'pn-customers-manager'),
          ]);
          exit;
        }

        $submitted_data[] = [
          'id'    => $fid,
          'label' => $label,
          'type'  => $type,
          'value' => $value,
        ];
        continue;
      }

      // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Public form; value sanitized per type below.
      $raw_value = isset($_POST[$fid]) ? wp_unslash($_POST[$fid]) : '';

      // Sanitize by type
      switch ($type) {
        case 'email':
          $value = sanitize_email($raw_value);
          if (empty($sender_email) && !empty($value)) {
            $sender_email = $value;
          }
          break;
        case 'textarea':
          $value = sanitize_textarea_field($raw_value);
          break;
        case 'url':
          $value = esc_url_raw($raw_value);
          break;
        case 'number':
          $value = is_numeric($raw_value) ? $raw_value : '';
          break;
        default:
          $value = sanitize_text_field($raw_value);
          break;
      }

      // Required validation
      if ($required && $value === '') {
        echo wp_json_encode([
          'error_key'     => 'pn_cm_ff_missing_fields',
          'error_content' => esc_html__('Please complete all required fields.', 'pn-customers-manager'),
        ]);
        exit;
      }

      $submitted_data[] = [
        'id'    => $fid,
        'label' => $label,
        'type'  => $type,
        'value' => $value,
      ];
    }

    // Email validation
    if (!empty($sender_email) && !is_email($sender_email)) {
      echo wp_json_encode([
        'error_key'     => 'pn_cm_ff_invalid_email',
        'error_content' => esc_html__('Please enter a valid email address.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public form submission.
    $source_url   = isset($_POST['pn_cm_ff_source_url']) ? esc_url_raw(wp_unslash($_POST['pn_cm_ff_source_url'])) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $source_title = isset($_POST['pn_cm_ff_source_title']) ? sanitize_text_field(wp_unslash($_POST['pn_cm_ff_source_title'])) : '';

    // Akismet bot detection
    $is_spam = 0;
    $akismet_enabled = get_option('pn_customers_manager_akismet_enabled') === 'on';
    $akismet_discard = get_option('pn_customers_manager_akismet_discard') === 'on';

    // Build a content string from all submitted data for Akismet
    $content_for_akismet = '';
    foreach ($submitted_data as $datum) {
      $content_for_akismet .= $datum['label'] . ': ' . $datum['value'] . "\n";
    }

    if ($akismet_enabled && class_exists('Akismet') && method_exists('Akismet', 'get_api_key') && Akismet::get_api_key()) {
      $akismet_params = [
        'blog'                 => home_url(),
        'user_ip'              => sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ),
        'user_agent'           => sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ),
        'referrer'             => sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) ),
        'permalink'            => $source_url,
        'comment_type'         => 'contact-form',
        'comment_author_email' => $sender_email,
        'comment_content'      => $content_for_akismet,
        'blog_lang'            => get_locale(),
        'blog_charset'         => get_bloginfo('charset'),
      ];

      try {
        $akismet_response = Akismet::http_post(http_build_query($akismet_params), 'comment-check');

        if (is_array($akismet_response) && isset($akismet_response[1])) {
          $akismet_body = trim((string) $akismet_response[1]);

          $is_discard = false;
          if (isset($akismet_response[0]) && is_array($akismet_response[0])) {
            foreach ($akismet_response[0] as $h_key => $h_val) {
              if (strtolower((string) $h_key) === 'x-akismet-pro-tip' && strtolower(trim((string) $h_val)) === 'discard') {
                $is_discard = true;
                break;
              }
            }
          }

          if ($akismet_body === 'true') {
            $is_spam = 1;

            if ($is_discard && $akismet_discard) {
              echo wp_json_encode(['error_key' => '']);
              exit;
            }
          }
        }
      } catch (\Exception $e) {
        $is_spam = 0;
      }
    }

    // Save to database
    global $wpdb;
    $user_id = get_current_user_id();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->insert(
      $wpdb->prefix . 'pn_cm_funnel_form_submissions',
      [
        'funnel_id'      => $funnel_id,
        'node_id'        => $node_id,
        'form_title'     => $form_title,
        'submitted_data' => wp_json_encode($submitted_data),
        'sender_email'   => $sender_email,
        'source_url'     => $source_url,
        'source_title'   => $source_title,
        'ip_address'     => sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ),
        'user_id'        => $user_id,
        'is_read'        => 0,
        'is_spam'        => $is_spam,
        'created_at'     => current_time('mysql'),
      ],
      ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s']
    );

    // Su not send notification emails for spam
    if ($is_spam) {
      echo wp_json_encode(['error_key' => '']);
      exit;
    }

    // Determine recipient
    $to = !empty($recipient_email) && is_email($recipient_email) ? $recipient_email : get_option('admin_email');

    $site_name = get_option('blogname', '');
    if (empty($site_name)) {
      $site_name = wp_parse_url(home_url(), PHP_URL_HOST);
    }

    $subject = !empty($form_title)
      ? sprintf('[%s] %s', $site_name, $form_title)
      : sprintf('[%s] %s', $site_name, esc_html__('New form submission', 'pn-customers-manager'));

    // Build email body (HTML)
    ob_start();
    foreach ($submitted_data as $datum) {
      ?>
      <p><strong><?php echo esc_html($datum['label']); ?>:</strong> <?php echo esc_html($datum['value']); ?></p>
      <?php
    }
    if (!empty($source_url)) {
      ?>
      <p><strong><?php echo esc_html__('Page', 'pn-customers-manager'); ?>:</strong> <?php echo esc_html($source_url); ?></p>
      <?php
    }
    $html_body = ob_get_clean();

    // Build the fallback fragment (same data as the old plain
    // text body, as mailer paragraphs) for the wp_mail() path.
    $fallback_paragraphs = [];
    foreach ($submitted_data as $datum) {
      $fallback_paragraphs[] = sprintf('<strong>%s:</strong> %s', esc_html($datum['label']), esc_html($datum['value']));
    }
    if (!empty($source_url)) {
      $fallback_paragraphs[] = sprintf('<strong>%s:</strong> %s', esc_html(__('Page', 'pn-customers-manager')), esc_html($source_url));
    }
    $fallback_fragment = PN_CUSTOMERS_MANAGER_Mailer::fragment( '', $fallback_paragraphs );

    // Sender name for the CRM client and the Reply-To header.
    //
    // Funnel form fields keep whatever id the builder gave them: fields
    // added in the editor get generated ids ("field_<timestamp>"), so
    // looking the name up by conventional ids alone almost never matched
    // and funnel clients were created with an empty name. The resolver
    // therefore matches by field id, by field label and by field type.
    $fields_by_id = [];
    foreach ($submitted_data as $datum) {
      $fields_by_id[$datum['id']] = $datum['value'];
    }
    $client_fields = self::resolve_submission_client_fields($submitted_data);
    $sender_name   = $client_fields['name'];

    // Hand the CRM client factory the canonical keys it understands
    // (name, first_name, last_name, phone, company), without dropping
    // the values the form actually submitted under its own field ids.
    $process_fields = $fields_by_id;
    foreach ($client_fields as $canonical_key => $canonical_value) {
      if ($canonical_value !== '' && empty($process_fields[$canonical_key])) {
        $process_fields[$canonical_key] = $canonical_value;
      }
    }

    // Reply-To with the sender address on every sending path (MailPN's
    // sender accepts no headers, so it goes through phpmailer_init).
    $pn_cm_ff_reply_to_cb = !empty($sender_email)
      ? PN_CUSTOMERS_MANAGER_Form_Submissions::add_reply_to_once($sender_email, $sender_name)
      : null;

    // Try sending via mailpn if available, otherwise fallback to
    // wp_mail through the plugin mailer (same standalone template
    // as the rest of the suite instead of the old plain text). The
    // Reply-To header is not passed here: the phpmailer_init
    // callback registered above already adds it on both paths.
    if (class_exists('MAILPN_Mailing')) {
      $mailing = new MAILPN_Mailing();
      $sent = $mailing->mailpn_sender([
        'mailpn_user_to' => $to,
        'mailpn_subject' => $subject,
        'mailpn_type'    => 'pn_cm_funnel_form',
      ], $html_body);
    } else {
      $sent = PN_CUSTOMERS_MANAGER_Mailer::deliver_via_wp_mail($to, $subject, $fallback_fragment);
    }

    PN_CUSTOMERS_MANAGER_Form_Submissions::remove_reply_to($pn_cm_ff_reply_to_cb);

    if (!$sent) {
      echo wp_json_encode([
        'error_key'     => 'pn_cm_ff_send_failed',
        'error_content' => esc_html__('Could not send the message. Please try again later.', 'pn-customers-manager'),
      ]);
      exit;
    }

    // Accepted submission: create/update the CRM client for the sender,
    // apply the configured ActiveCampaign tag and fire the public
    // pn_customers_manager_form_submitted action.
    if (!empty($sender_email)) {
      PN_CUSTOMERS_MANAGER_Form_Submissions::process([
        'form_type'          => 'funnel',
        'email'              => $sender_email,
        'name'               => $sender_name,
        'fields'             => $process_fields,
        'activecampaign_tag' => $ac_tag,
        'source'             => 'funnel_form',
        'funnel_id'          => $funnel_id,
        'node_id'            => $node_id,
        'source_url'         => $source_url,
      ]);
    }

    $response = ['error_key' => ''];
    if ($redirect_url !== '') {
      $response['redirect_url'] = $redirect_url;
    }
    echo wp_json_encode($response);
    exit;
  }

  /**
   * Map a funnel form submission to the canonical client fields.
   *
   * Funnel form fields are identified by the id stored in the node
   * config, and the builder assigns generated ids ("field_<timestamp>")
   * to fields added in the editor, so a name field rarely carries the
   * conventional id "name". Each datum is therefore matched three ways,
   * in this order: by normalized field id, by normalized field label,
   * and (for the phone) by the field type "tel". Labels are matched in
   * English and Spanish, mirroring the key lists the contact form and
   * PN_CUSTOMERS_MANAGER_Clients::create_or_update_client_from_submission()
   * already accept.
   *
   * @since 1.2.264
   *
   * @param array $submitted_data Rows of id/label/type/value, as built
   *                              by handle_submission().
   * @return array{name:string, first_name:string, last_name:string, phone:string, company:string}
   */
  public static function resolve_submission_client_fields($submitted_data) {
    $resolved = [
      'name'       => '',
      'first_name' => '',
      'last_name'  => '',
      'phone'      => '',
      'company'    => '',
    ];

    if (!is_array($submitted_data)) {
      return $resolved;
    }

    $normalize = static function ($text) {
      $text = function_exists('remove_accents') ? remove_accents((string) $text) : (string) $text;
      $text = strtolower(trim($text));
      $text = preg_replace('/[^a-z0-9]+/', '_', $text);
      return trim((string) $text, '_');
    };

    // Candidate keys, already normalized. The full name list is checked
    // before first/last name so a single "Name" / "Nombre" field wins
    // over any split fields, exactly like the previous id-only lookup.
    $candidates = [
      'name'       => ['name', 'full_name', 'fullname', 'your_name', 'nombre', 'nombre_completo', 'nombre_y_apellidos'],
      'first_name' => ['first_name', 'firstname', 'given_name'],
      'last_name'  => ['last_name', 'lastname', 'surname', 'family_name', 'apellido', 'apellidos'],
      'phone'      => ['phone', 'phone_number', 'tel', 'telefono', 'telephone', 'mobile', 'mobile_phone', 'movil', 'whatsapp', 'numero_de_telefono'],
      'company'    => ['company', 'company_name', 'empresa', 'organization', 'organisation', 'business', 'negocio', 'nombre_de_la_empresa'],
    ];

    $by_id    = [];
    $by_label = [];
    $by_type  = [];
    foreach ($submitted_data as $datum) {
      if (!isset($datum['value']) || !is_scalar($datum['value'])) {
        continue;
      }
      $value = trim((string) $datum['value']);
      if ($value === '') {
        continue;
      }
      $id_key    = isset($datum['id']) ? $normalize($datum['id']) : '';
      $label_key = isset($datum['label']) ? $normalize($datum['label']) : '';
      $type      = isset($datum['type']) ? (string) $datum['type'] : '';
      if ($id_key !== '' && !isset($by_id[$id_key])) {
        $by_id[$id_key] = $value;
      }
      if ($label_key !== '' && !isset($by_label[$label_key])) {
        $by_label[$label_key] = $value;
      }
      if ($type !== '' && !isset($by_type[$type])) {
        $by_type[$type] = $value;
      }
    }

    foreach ($candidates as $target => $keys) {
      foreach ($keys as $key) {
        if (isset($by_id[$key])) {
          $resolved[$target] = $by_id[$key];
          break;
        }
      }
      if ($resolved[$target] === '') {
        foreach ($keys as $key) {
          if (isset($by_label[$key])) {
            $resolved[$target] = $by_label[$key];
            break;
          }
        }
      }
    }

    // A telephone field is the phone number whatever its id or label.
    if ($resolved['phone'] === '' && isset($by_type['tel'])) {
      $resolved['phone'] = $by_type['tel'];
    }

    // Split fields combine into the full name; a full name field is
    // split back into first/last so the client stores both parts.
    if ($resolved['name'] === '' && ($resolved['first_name'] !== '' || $resolved['last_name'] !== '')) {
      $resolved['name'] = trim($resolved['first_name'] . ' ' . $resolved['last_name']);
    }
    if ($resolved['name'] !== '' && $resolved['first_name'] === '' && $resolved['last_name'] === '') {
      $name_parts          = explode(' ', $resolved['name'], 2);
      $resolved['first_name'] = $name_parts[0];
      $resolved['last_name']  = isset($name_parts[1]) ? $name_parts[1] : '';
    }

    return $resolved;
  }

  /**
   * Query all funnels and find form nodes, returning structured data
   * for the Gutenberg block selector.
   *
   * @return array
   */
  public static function get_funnels_with_forms() {
    $funnels = get_posts([
      'post_type'      => 'pn_cm_funnel',
      'posts_per_page' => -1,
      'post_status'    => 'publish',
      'orderby'        => 'title',
      'order'          => 'ASC',
    ]);

    $result = [];

    foreach ($funnels as $funnel) {
      $canvas = get_post_meta($funnel->ID, PN_CUSTOMERS_MANAGER_Funnel_Builder::CANVAS_META_KEY, true);
      if (empty($canvas)) continue;

      $data = json_decode($canvas, true);
      if (empty($data) || empty($data['nodes'])) continue;

      $form_nodes = [];
      foreach ($data['nodes'] as $node) {
        if (isset($node['subtype']) && $node['subtype'] === 'form') {
          $config = isset($node['config']) ? $node['config'] : [];
          $form_nodes[] = [
            'nodeId' => isset($node['id']) ? $node['id'] : '',
            'label'  => isset($config['form_title']) && $config['form_title'] !== '' ? $config['form_title'] : (isset($node['label']) ? $node['label'] : __('Form', 'pn-customers-manager')),
          ];
        }
      }

      if (!empty($form_nodes)) {
        $result[] = [
          'funnelId'    => $funnel->ID,
          'funnelTitle' => $funnel->post_title,
          'formNodes'   => $form_nodes,
        ];
      }
    }

    return $result;
  }
}
