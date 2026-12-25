<?php
/**
 * Fired from activate() function.
 *
 * This class defines all post types necessary to run during the plugin's life cycle.
 *
 * @link       padresenlanube.com/
 * @since      1.0.0
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 * @author     Padres en la Nube
 */
class PN_CUSTOMERS_MANAGER_Forms {
  // -- Lazy settings sections (AJAX on first open) -------------------------
  // Opt-in mode used only by settings pages: when enabled, the wrapper
  // renders each top-level collapsible section as header + official loader
  // and skips its fields; the fields are rendered later, per section, by
  // pn_customers_manager_render_settings_section() in reply to the
  // 'pn_customers_manager_settings_section_load' AJAX action. Default off, so every other
  // form (frontend, popups) renders exactly as before.
  public static $pn_customers_manager_deferred_sections = false;
  public static $pn_customers_manager_deferred_depth = 0;
  public static $pn_customers_manager_deferred_top = 0;
  public static $pn_customers_manager_deferred_current = '';
  public static $pn_customers_manager_deferred_autoload = false;

  public static function pn_customers_manager_set_deferred_sections($on) {
    self::$pn_customers_manager_deferred_sections = (bool) $on;
    self::$pn_customers_manager_deferred_depth = 0;
    self::$pn_customers_manager_deferred_top = 0;
    self::$pn_customers_manager_deferred_current = '';
    self::$pn_customers_manager_deferred_autoload = false;
  }

  /**
   * Render only the fields of one top-level settings section (the slice
   * between its 'start' marker and its matching 'end', nested sections
   * included), with the normal wrapper machinery and saved values.
   */
  public static function pn_customers_manager_render_settings_section($options, $section_id) {
    $previous = self::$pn_customers_manager_deferred_sections;
    self::$pn_customers_manager_deferred_sections = false;
    $html = '';
    $depth = 0;
    $inside = false;
    $top = 0;
    $found = false;
    foreach ((array) $options as $option) {
      if (!is_array($option)) {
        continue;
      }
      $marker = isset($option['section']) ? $option['section'] : '';
      if (!$inside) {
        if ($marker === 'start') {
          if ($depth === 0) {
            $top++;
            $effective_id = isset($option['id']) && $option['id'] !== '' ? $option['id'] : 'pn_customers_manager_auto_section_' . $top;
            if ($effective_id === $section_id) {
              $inside = true;
              $found = true;
              $depth = 1;
              continue;
            }
          }
          $depth++;
        } elseif ($marker === 'end' && $depth > 0) {
          $depth--;
        }
        continue;
      }
      if ($marker === 'start') {
        $depth++;
      } elseif ($marker === 'end') {
        $depth--;
        if ($depth === 0) {
          break;
        }
      }
      ob_start();
      $returned = self::pn_customers_manager_input_wrapper_builder($option, 'option', 0, 0, 'half');
      $captured = ob_get_clean();
      $html .= $captured;
      if (is_string($returned)) {
        $html .= $returned;
      }
    }
    self::$pn_customers_manager_deferred_sections = $previous;
    return $found ? $html : null;
  }

  /**
   * Plaform forms.
   *
   * @since    1.0.0
   */

  /**
   * Get the current value of a field based on its type and storage
   * 
   * @param string $field_id The field ID
   * @param string $pn_customers_manager_type The type of field (user, post, option)
   * @param int $pn_customers_manager_id The ID of the user/post/option
   * @param int $pn_customers_manager_meta_array Whether the field is part of a meta array
   * @param int $pn_customers_manager_array_index The index in the meta array
   * @param array $pn_customers_manager_input The input array containing field configuration
   * @return mixed The current value of the field
   */
  private static function pn_customers_manager_get_field_value($field_id, $pn_customers_manager_type, $pn_customers_manager_id = 0, $pn_customers_manager_meta_array = 0, $pn_customers_manager_array_index = 0, $pn_customers_manager_input = []) {
    $current_value = '';

    if ($pn_customers_manager_meta_array) {
      switch ($pn_customers_manager_type) {
        case 'user':
          $meta = get_user_meta($pn_customers_manager_id, $field_id, true);
          if (is_array($meta) && isset($meta[$pn_customers_manager_array_index])) {
            $current_value = $meta[$pn_customers_manager_array_index];
          }
          break;
        case 'post':
          $meta = get_post_meta($pn_customers_manager_id, $field_id, true);
          if (is_array($meta) && isset($meta[$pn_customers_manager_array_index])) {
            $current_value = $meta[$pn_customers_manager_array_index];
          }
          break;
        case 'option':
          $option = get_option($field_id);
          if (is_array($option) && isset($option[$pn_customers_manager_array_index])) {
            $current_value = $option[$pn_customers_manager_array_index];
          }
          break;
      }
    } else {
      switch ($pn_customers_manager_type) {
        case 'user':
          $current_value = get_user_meta($pn_customers_manager_id, $field_id, true);
          break;
        case 'post':
          $current_value = get_post_meta($pn_customers_manager_id, $field_id, true);
          break;
        case 'option':
          $current_value = get_option($field_id);
          break;
      }
    }

    // If no value is found and there's a default value in the input config, use it
    // BUT NOT for checkboxes in multiple fields, as empty string and 'off' are valid states (unchecked)
    if ($current_value === false && !empty($pn_customers_manager_input['value'])) {
      // For checkboxes in multiple fields, don't override empty values or 'off' with default
      if (!($pn_customers_manager_meta_array && isset($pn_customers_manager_input['type']) && $pn_customers_manager_input['type'] === 'checkbox')) {
        $current_value = $pn_customers_manager_input['value'];
      }
    }
    
    // For checkboxes in multiple fields, normalize 'off' to empty string for display
    if ($pn_customers_manager_meta_array && isset($pn_customers_manager_input['type']) && $pn_customers_manager_input['type'] === 'checkbox' && $current_value === 'off') {
      $current_value = '';
    }

    return $current_value;
  }

  private static function pn_customers_manager_upload_icon_for($pn_customers_manager_attachment_id) {
    $pn_customers_manager_mime = (string) get_post_mime_type($pn_customers_manager_attachment_id);
    if (strpos($pn_customers_manager_mime, 'video/') === 0) {
      return 'movie';
    }
    if (strpos($pn_customers_manager_mime, 'audio/') === 0) {
      return 'audiotrack';
    }
    if (strpos($pn_customers_manager_mime, 'image/') === 0) {
      return 'image';
    }
    if ($pn_customers_manager_mime === 'application/pdf') {
      return 'picture_as_pdf';
    }
    return 'insert_drive_file';
  }

  private static function pn_customers_manager_upload_item_html($pn_customers_manager_attachment_id, $pn_customers_manager_type) {
    $pn_customers_manager_attachment_id = (int) $pn_customers_manager_attachment_id;
    if (!$pn_customers_manager_attachment_id) {
      return '';
    }
    $pn_customers_manager_name = get_the_title($pn_customers_manager_attachment_id);
    $pn_customers_manager_file = get_attached_file($pn_customers_manager_attachment_id);
    if ($pn_customers_manager_name === '' && $pn_customers_manager_file) {
      $pn_customers_manager_name = basename($pn_customers_manager_file);
    }
    if ($pn_customers_manager_name === '') {
      $pn_customers_manager_name = basename((string) wp_get_attachment_url($pn_customers_manager_attachment_id));
    }
    $pn_customers_manager_size = '';
    if ($pn_customers_manager_file && file_exists($pn_customers_manager_file)) {
      $pn_customers_manager_size = size_format(filesize($pn_customers_manager_file));
    }
    /* translators: %s: File name. */
    $pn_customers_manager_remove_label = sprintf(__('Remove %s', 'pn-customers-manager'), $pn_customers_manager_name);
    ob_start();
    ?>
      <div class="pn-customers-manager-upload-item" data-pn-customers-manager-upload-id="<?php echo esc_attr($pn_customers_manager_attachment_id); ?>">
        <span class="pn-customers-manager-upload-item-icon">
          <?php if ($pn_customers_manager_type === 'image'): ?>
            <?php echo wp_get_attachment_image($pn_customers_manager_attachment_id, 'thumbnail', false, ['class' => 'pn-customers-manager-upload-item-thumb', 'alt' => '']); ?>
          <?php else: ?>
            <i class="material-icons-outlined" aria-hidden="true"><?php echo esc_html(self::pn_customers_manager_upload_icon_for($pn_customers_manager_attachment_id)); ?></i>
          <?php endif ?>
        </span>
        <span class="pn-customers-manager-upload-item-meta">
          <span class="pn-customers-manager-upload-item-name"><?php echo esc_html($pn_customers_manager_name); ?></span>
          <?php if ($pn_customers_manager_size !== ''): ?>
            <span class="pn-customers-manager-upload-item-size"><?php echo esc_html($pn_customers_manager_size); ?></span>
          <?php endif ?>
        </span>
        <button type="button" class="pn-customers-manager-upload-remove pn-customers-manager-tooltip" data-pn-customers-manager-upload-remove title="<?php echo esc_attr($pn_customers_manager_remove_label); ?>" aria-label="<?php echo esc_attr($pn_customers_manager_remove_label); ?>"><i class="material-icons-outlined" aria-hidden="true">close</i></button>
      </div>
    <?php
    return ob_get_clean();
  }

  private static function pn_customers_manager_upload_field($pn_customers_manager_input, $pn_customers_manager_value, $pn_customers_manager_type, $pn_customers_manager_parent_block, $disabled = 0) {
    $pn_customers_manager_blocks = ['image' => 'images', 'video' => 'videos', 'audio' => 'audios', 'file' => 'files'];
    $pn_customers_manager_block = $pn_customers_manager_blocks[$pn_customers_manager_type];
    $pn_customers_manager_multiple = !empty($pn_customers_manager_input['multiple']);
    $pn_customers_manager_labels = [
      'image' => [__('Upload an image', 'pn-customers-manager'), __('Upload images', 'pn-customers-manager'), __('Edit image', 'pn-customers-manager'), __('Edit images', 'pn-customers-manager'), 'image'],
      'video' => [__('Upload a video', 'pn-customers-manager'), __('Upload videos', 'pn-customers-manager'), __('Edit video', 'pn-customers-manager'), __('Edit videos', 'pn-customers-manager'), 'movie'],
      'audio' => [__('Upload an audio file', 'pn-customers-manager'), __('Upload audio files', 'pn-customers-manager'), __('Edit audio', 'pn-customers-manager'), __('Edit audios', 'pn-customers-manager'), 'audiotrack'],
      'file' => [__('Upload a file', 'pn-customers-manager'), __('Upload files', 'pn-customers-manager'), __('Edit file', 'pn-customers-manager'), __('Edit files', 'pn-customers-manager'), 'upload_file'],
    ];
    list($pn_customers_manager_add_label, $pn_customers_manager_add_label_multiple, $pn_customers_manager_edit_label, $pn_customers_manager_edit_label_multiple, $pn_customers_manager_zone_icon) = $pn_customers_manager_labels[$pn_customers_manager_type];
    $pn_customers_manager_add_text = $pn_customers_manager_multiple ? $pn_customers_manager_add_label_multiple : $pn_customers_manager_add_label;
    $pn_customers_manager_edit_text = $pn_customers_manager_multiple ? $pn_customers_manager_edit_label_multiple : $pn_customers_manager_edit_label;
    $pn_customers_manager_has_value = !empty($pn_customers_manager_value);
    ?>
      <div class="pn-customers-manager-field pn-customers-manager-<?php echo esc_attr($pn_customers_manager_block); ?>-block pn-customers-manager-upload<?php echo $disabled ? ' pn-customers-manager-upload-disabled' : ''; ?>" data-pn-customers-manager-upload-type="<?php echo esc_attr($pn_customers_manager_type); ?>" data-pn-customers-manager-upload-multiple="<?php echo $pn_customers_manager_multiple ? 'true' : 'false'; ?>" <?php echo wp_kses_post($pn_customers_manager_parent_block); ?><?php echo $pn_customers_manager_type === 'image' ? ' data-pn-customers-manager-multiple="' . ($pn_customers_manager_multiple ? 'true' : 'false') . '"' : ''; ?>>
        <div class="pn-customers-manager-upload-list pn-customers-manager-<?php echo esc_attr($pn_customers_manager_block); ?>">
          <?php if ($pn_customers_manager_has_value): ?>
            <?php foreach (explode(',', $pn_customers_manager_value) as $pn_customers_manager_attachment_id): ?>
              <?php echo self::pn_customers_manager_upload_item_html($pn_customers_manager_attachment_id, $pn_customers_manager_type); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Item markup is built internally by the upload item renderer from escaped values. ?>
            <?php endforeach ?>
          <?php endif ?>
        </div>
        <div class="pn-customers-manager-upload-zone pn-customers-manager-<?php echo esc_attr($pn_customers_manager_type); ?>-btn" role="button" tabindex="0" aria-label="<?php echo esc_attr($pn_customers_manager_has_value ? $pn_customers_manager_edit_text : $pn_customers_manager_add_text); ?>" data-pn-customers-manager-upload-add="<?php echo esc_attr($pn_customers_manager_add_text); ?>" data-pn-customers-manager-upload-edit="<?php echo esc_attr($pn_customers_manager_edit_text); ?>">
          <i class="material-icons-outlined pn-customers-manager-upload-zone-icon" aria-hidden="true"><?php echo esc_html($pn_customers_manager_zone_icon); ?></i>
          <span class="pn-customers-manager-upload-zone-label"><?php echo esc_html($pn_customers_manager_has_value ? $pn_customers_manager_edit_text : $pn_customers_manager_add_text); ?></span>
          <span class="pn-customers-manager-upload-zone-hint"><?php echo esc_html($pn_customers_manager_multiple ? __('Click to choose or drag and drop the files here', 'pn-customers-manager') : __('Click to choose or drag and drop the file here', 'pn-customers-manager')); ?></span>
        </div>
        <?php if (class_exists('PN_CUSTOMERS_MANAGER_Data')) { PN_CUSTOMERS_MANAGER_Data::pn_customers_manager_loader(); } ?>
        <input aria-label="<?php echo esc_attr((!empty($pn_customers_manager_input['label']) ? wp_strip_all_tags((string) $pn_customers_manager_input['label']) : (!empty($pn_customers_manager_input['placeholder']) ? (string) $pn_customers_manager_input['placeholder'] : (string) ($pn_customers_manager_input['id'] ?? '')))); ?>" id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" name="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" class="pn-customers-manager-display-none pn-customers-manager-<?php echo esc_attr($pn_customers_manager_type); ?>-input pn-customers-manager-upload-value" type="text" value="<?php echo esc_attr($pn_customers_manager_value); ?>"/>
      </div>
    <?php
  }

  public static function pn_customers_manager_input_builder($pn_customers_manager_input, $pn_customers_manager_type, $pn_customers_manager_id = 0, $disabled = 0, $pn_customers_manager_meta_array = 0, $pn_customers_manager_array_index = 0) {
    // Get the current value using the new function
    $pn_customers_manager_value = self::pn_customers_manager_get_field_value($pn_customers_manager_input['id'], $pn_customers_manager_type, $pn_customers_manager_id, $pn_customers_manager_meta_array, $pn_customers_manager_array_index, $pn_customers_manager_input);

    $pn_customers_manager_parent_block = (!empty($pn_customers_manager_input['parent']) ? 'data-pn-customers-manager-parent="' . $pn_customers_manager_input['parent'] . '"' : '') . ' ' . (!empty($pn_customers_manager_input['parent_option']) ? 'data-pn-customers-manager-parent-option="' . $pn_customers_manager_input['parent_option'] . '"' : '');

    // Mask stored secrets: password option fields render empty with a
    // placeholder instead of echoing the saved value to the browser.
    if (isset($pn_customers_manager_input['type']) && 'password' === $pn_customers_manager_input['type']
        && 'option' === $pn_customers_manager_type
        && !empty($pn_customers_manager_value)
        && empty($pn_customers_manager_input['button_text'])) {
      $pn_customers_manager_value = '';
      if (empty($pn_customers_manager_input['placeholder'])) {
        $pn_customers_manager_input['placeholder'] = __('•••••••• (leave blank to keep current)', 'pn-customers-manager');
      }
    }

    switch ($pn_customers_manager_input['input']) {
      case 'input':        
        switch ($pn_customers_manager_input['type']) {
          case 'file':
            if (!empty($pn_customers_manager_input['upload'])) {
              $pn_customers_manager_upload_accept = !empty($pn_customers_manager_input['accept']) ? $pn_customers_manager_input['accept'] : '';
              $pn_customers_manager_upload_icon = 'cloud_upload';
              $pn_customers_manager_upload_label = __('Upload a file', 'pn-customers-manager');
              if (strpos($pn_customers_manager_upload_accept, 'video') !== false) {
                $pn_customers_manager_upload_icon = 'movie';
                $pn_customers_manager_upload_label = __('Upload a video', 'pn-customers-manager');
              } elseif (strpos($pn_customers_manager_upload_accept, 'audio') !== false) {
                $pn_customers_manager_upload_icon = 'audiotrack';
                $pn_customers_manager_upload_label = __('Upload an audio file', 'pn-customers-manager');
              } elseif (strpos($pn_customers_manager_upload_accept, 'image') !== false) {
                $pn_customers_manager_upload_icon = 'image';
                $pn_customers_manager_upload_label = __('Upload an image', 'pn-customers-manager');
              }
              $pn_customers_manager_upload_is_disabled = ((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled);
              ?>
                <div class="pn-customers-manager-upload pn-customers-manager-upload-raw<?php echo $pn_customers_manager_upload_is_disabled ? ' pn-customers-manager-upload-disabled' : ''; ?>" data-pn-customers-manager-upload-type="raw">
                  <div class="pn-customers-manager-upload-list pn-customers-manager-upload-raw-list"></div>
                  <div class="pn-customers-manager-upload-zone pn-customers-manager-upload-raw-zone" role="button" tabindex="0" aria-label="<?php echo esc_attr($pn_customers_manager_upload_label); ?>" data-pn-customers-manager-upload-add="<?php echo esc_attr($pn_customers_manager_upload_label); ?>" data-pn-customers-manager-upload-edit="<?php esc_attr_e('Replace file', 'pn-customers-manager'); ?>">
                    <i class="material-icons-outlined pn-customers-manager-upload-zone-icon" aria-hidden="true"><?php echo esc_html($pn_customers_manager_upload_icon); ?></i>
                    <span class="pn-customers-manager-upload-zone-label"><?php echo esc_html($pn_customers_manager_upload_label); ?></span>
                    <span class="pn-customers-manager-upload-zone-hint"><?php esc_html_e('Click to choose or drag and drop the file here', 'pn-customers-manager'); ?><?php echo $pn_customers_manager_upload_accept !== '' ? ' (' . esc_html($pn_customers_manager_upload_accept) . ')' : ''; ?></span>
                  </div>
                  <?php if (class_exists('PN_CUSTOMERS_MANAGER_Data')) { PN_CUSTOMERS_MANAGER_Data::pn_customers_manager_loader(); } ?>
                  <input <?php echo !empty($pn_customers_manager_input['label']) ? 'aria-label="' . esc_attr(wp_strip_all_tags($pn_customers_manager_input['label'])) . '"' : ''; ?>
                    id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>"
                    name="<?php echo esc_attr($pn_customers_manager_input['id']); ?>"
                    class="pn-customers-manager-field pn-customers-manager-upload-native <?php echo array_key_exists('class', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['class']) : ''; ?>"
                    type="file"
                    <?php echo (!empty($pn_customers_manager_input['accept']) ? 'accept="' . esc_attr($pn_customers_manager_input['accept']) . '"' : ''); ?>
                    <?php echo ((array_key_exists('required', $pn_customers_manager_input) && $pn_customers_manager_input['required'] == true) ? 'required' : ''); ?>
                    <?php echo ($pn_customers_manager_upload_is_disabled ? 'disabled' : ''); ?>
                  />
                </div>
              <?php
            } else {
              ?>
                <?php if (empty($pn_customers_manager_value)): ?>
                  <p class="pn-customers-manager-m-10"><?php esc_html_e('No file found', 'pn-customers-manager'); ?></p>
                <?php else: ?>
                  <p class="pn-customers-manager-m-10">
                    <a href="<?php echo esc_url(get_post_meta($pn_customers_manager_id, $pn_customers_manager_input['id'], true)['url']); ?>" target="_blank"><?php echo esc_html(basename(get_post_meta($pn_customers_manager_id, $pn_customers_manager_input['id'], true)['url'])); ?></a>
                  </p>
                <?php endif ?>
              <?php
            }
            break;
          case 'checkbox':
            ?>
              <label class="pn-customers-manager-switch">
                <input <?php echo !empty($pn_customers_manager_input['label']) ? 'aria-label="' . esc_attr(wp_strip_all_tags($pn_customers_manager_input['label'])) . '"' : ''; ?> id="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>" name="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>" class="<?php echo array_key_exists('class', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['class']) : ''; ?> pn-customers-manager-checkbox pn-customers-manager-checkbox-switch pn-customers-manager-field" type="checkbox" <?php echo $pn_customers_manager_value == 'on' ? 'checked="checked"' : ''; ?> <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?> <?php echo ((array_key_exists('required', $pn_customers_manager_input) && $pn_customers_manager_input['required'] == true) ? 'required' : ''); ?> <?php echo (array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple'] ? 'multiple' : ''); ?> <?php echo wp_kses_post($pn_customers_manager_parent_block); ?>>
                <span class="pn-customers-manager-slider pn-customers-manager-round"></span>
              </label>
            <?php
            break;
          case 'radio':
            ?>
              <div class="pn-customers-manager-input-radio-wrapper">
                <?php if (!empty($pn_customers_manager_input['radio_options'])): ?>
                  <?php foreach ($pn_customers_manager_input['radio_options'] as $radio_option): ?>
                    <div class="pn-customers-manager-input-radio-item">
                      <label for="<?php echo esc_attr($radio_option['id']); ?>">
                        <?php echo wp_kses_post(wp_specialchars_decode($radio_option['label'])); ?>
                        
                        <input type="<?php echo esc_attr($pn_customers_manager_input['type']); ?>"
                          id="<?php echo esc_attr($radio_option['id']); ?>"
                          name="<?php echo esc_attr($pn_customers_manager_input['id']); ?>"
                          value="<?php echo esc_attr($radio_option['value']); ?>"
                          <?php echo $pn_customers_manager_value == $radio_option['value'] ? 'checked="checked"' : ''; ?>
                          <?php echo ((array_key_exists('required', $pn_customers_manager_input) && $pn_customers_manager_input['required'] == 'true') ? 'required' : ''); ?>>

                        <div class="pn-customers-manager-radio-control"></div>
                      </label>
                    </div>
                  <?php endforeach ?>
                <?php endif ?>
              </div>
            <?php
            break;
          case 'template_vars_builder':
            $vars_data = is_string($pn_customers_manager_value) ? json_decode($pn_customers_manager_value, true) : [];
            if (!is_array($vars_data)) {
              $vars_data = [];
            }
            // Ensure at least one empty row for initial state
            if (empty($vars_data)) {
              $vars_data = [['key' => '', 'field' => '']];
            }

            $wp_fields = [
              'display_name' => __('Display Name (full name)', 'pn-customers-manager'),
              'first_name'   => __('First Name', 'pn-customers-manager'),
              'last_name'    => __('Last Name', 'pn-customers-manager'),
              'email'        => __('Email', 'pn-customers-manager'),
              'phone'        => __('Phone Number', 'pn-customers-manager'),
              'user_login'   => __('Username', 'pn-customers-manager'),
            ];
            ?>
              <div class="pn-customers-manager-template-vars-builder" data-field-id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>">
                <div class="pn-cm-vars-rows">
                  <?php foreach ($vars_data as $index => $var): ?>
                    <div class="pn-cm-var-row">
                      <input aria-label="Variable name" type="text"
                        class="pn-cm-var-key pn-customers-manager-input"
                        placeholder="<?php esc_attr_e('Variable name or number (e.g., "1" or "nombre")', 'pn-customers-manager'); ?>"
                        value="<?php echo esc_attr(isset($var['key']) ? $var['key'] : ''); ?>">
                      <span class="pn-cm-var-arrow">→</span>
                      <select aria-label="WordPress field" class="pn-cm-var-field pn-customers-manager-select">
                        <option value=""><?php esc_html_e('Select WP field', 'pn-customers-manager'); ?></option>
                        <?php foreach ($wp_fields as $field_key => $field_label): ?>
                          <option value="<?php echo esc_attr($field_key); ?>"
                            <?php selected(isset($var['field']) ? $var['field'] : '', $field_key); ?>>
                            <?php echo esc_html($field_label); ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                      <button type="button" class="pn-cm-var-remove" title="<?php esc_attr_e('Remove variable', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Remove variable', 'pn-customers-manager'); ?>">
                        <i class="material-icons-outlined">remove_circle</i>
                      </button>
                      <button type="button" class="pn-cm-var-move-up" title="<?php esc_attr_e('Move up', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Move up', 'pn-customers-manager'); ?>">
                        <i class="material-icons-outlined">arrow_upward</i>
                      </button>
                      <button type="button" class="pn-cm-var-move-down" title="<?php esc_attr_e('Move down', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Move down', 'pn-customers-manager'); ?>">
                        <i class="material-icons-outlined">arrow_downward</i>
                      </button>
                    </div>
                  <?php endforeach; ?>
                </div>
                <button type="button" class="pn-cm-var-add pn-customers-manager-btn pn-customers-manager-btn-mini">
                   <?php esc_html_e('Add variable', 'pn-customers-manager'); ?>
                </button>
                <input type="hidden"
                  id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>"
                  name="<?php echo esc_attr($pn_customers_manager_input['id']); ?>"
                  class="pn-cm-vars-hidden pn-customers-manager-field"
                  value="<?php echo esc_attr(wp_json_encode($vars_data)); ?>">
              </div>
            <?php
            break;
          case 'range':
            ?>
              <div class="pn-customers-manager-input-range-wrapper">
                <div class="pn-customers-manager-width-100-percent">
                  <?php if (!empty($pn_customers_manager_input['pn_customers_manager_label_min'])): ?>
                    <p class="pn-customers-manager-input-range-label-min"><?php echo esc_html($pn_customers_manager_input['pn_customers_manager_label_min']); ?></p>
                  <?php endif ?>

                  <?php if (!empty($pn_customers_manager_input['pn_customers_manager_label_max'])): ?>
                    <p class="pn-customers-manager-input-range-label-max"><?php echo esc_html($pn_customers_manager_input['pn_customers_manager_label_max']); ?></p>
                  <?php endif ?>
                </div>

                <input <?php echo !empty($pn_customers_manager_input['label']) ? 'aria-label="' . esc_attr(wp_strip_all_tags($pn_customers_manager_input['label'])) . '"' : ''; ?> type="<?php echo esc_attr($pn_customers_manager_input['type']); ?>" id="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>" name="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>" class="pn-customers-manager-input-range <?php echo array_key_exists('class', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['class']) : ''; ?>" <?php echo ((array_key_exists('required', $pn_customers_manager_input) && $pn_customers_manager_input['required'] == true) ? 'required' : ''); ?> <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?> <?php echo (isset($pn_customers_manager_input['pn_customers_manager_max']) ? 'max=' . esc_attr($pn_customers_manager_input['pn_customers_manager_max']) : ''); ?> <?php echo (isset($pn_customers_manager_input['pn_customers_manager_min']) ? 'min=' . esc_attr($pn_customers_manager_input['pn_customers_manager_min']) : ''); ?> <?php echo (((array_key_exists('step', $pn_customers_manager_input) && $pn_customers_manager_input['step'] != '')) ? 'step="' . esc_attr($pn_customers_manager_input['step']) . '"' : ''); ?> <?php echo (array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple'] ? 'multiple' : ''); ?> value="<?php echo (!empty($pn_customers_manager_input['button_text']) ? esc_html($pn_customers_manager_input['button_text']) : esc_html($pn_customers_manager_value)); ?>"/>
                <h3 class="pn-customers-manager-input-range-output"></h3>
              </div>
            <?php
            break;
          case 'stars':
            $pn_customers_manager_stars = !empty($pn_customers_manager_input['stars_number']) ? $pn_customers_manager_input['stars_number'] : 5;
            ?>
              <div class="pn-customers-manager-input-stars-wrapper">
                <div class="pn-customers-manager-width-100-percent">
                  <?php if (!empty($pn_customers_manager_input['pn_customers_manager_label_min'])): ?>
                    <p class="pn-customers-manager-input-stars-label-min"><?php echo esc_html($pn_customers_manager_input['pn_customers_manager_label_min']); ?></p>
                  <?php endif ?>

                  <?php if (!empty($pn_customers_manager_input['pn_customers_manager_label_max'])): ?>
                    <p class="pn-customers-manager-input-stars-label-max"><?php echo esc_html($pn_customers_manager_input['pn_customers_manager_label_max']); ?></p>
                  <?php endif ?>
                </div>

                <div class="pn-customers-manager-input-stars pn-customers-manager-text-align-center pn-customers-manager-pt-20">
                  <?php foreach (range(1, $pn_customers_manager_stars) as $index => $star): ?>
                    <i class="material-icons-outlined pn-customers-manager-input-star">
                      <?php echo ($index < intval($pn_customers_manager_value)) ? 'star' : 'star_border'; ?>
                    </i>
                  <?php endforeach ?>
                </div>

                <input <?php echo !empty($pn_customers_manager_input['label']) ? 'aria-label="' . esc_attr(wp_strip_all_tags($pn_customers_manager_input['label'])) . '"' : ''; ?> type="number" <?php echo ((array_key_exists('required', $pn_customers_manager_input) && $pn_customers_manager_input['required'] == true) ? 'required' : ''); ?> <?php echo ((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') ? 'disabled' : ''); ?> id="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>" name="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>" class="pn-customers-manager-input-hidden-stars <?php echo array_key_exists('class', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['class']) : ''; ?>" min="1" max="<?php echo esc_attr($pn_customers_manager_stars) ?>" value="<?php echo esc_attr($pn_customers_manager_value); ?>">
              </div>
            <?php
            break;
          case 'submit':
            $post_id_value = '';
            if (!empty($pn_customers_manager_input['post_id'])) {
              $post_id_value = $pn_customers_manager_input['post_id'];
            } elseif (!empty($pn_customers_manager_id) && $pn_customers_manager_type === 'post') {
              $post_id_value = $pn_customers_manager_id;
            } elseif (!empty(get_the_ID())) {
              $post_id_value = get_the_ID();
            }
            $post_type_value = !empty($pn_customers_manager_input['post_type']) ? $pn_customers_manager_input['post_type'] : '';
            ?>
              <div class="pn-customers-manager-text-align-right">
                <input type="submit" value="<?php echo esc_attr($pn_customers_manager_input['value']); ?>" name="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" class="pn-customers-manager-btn" data-pn-customers-manager-type="<?php echo esc_attr($pn_customers_manager_type); ?>" data-pn-customers-manager-subtype="<?php echo ((array_key_exists('subtype', $pn_customers_manager_input)) ? esc_attr($pn_customers_manager_input['subtype']) : ''); ?>" data-pn-customers-manager-user-id="<?php echo esc_attr($pn_customers_manager_id); ?>" data-pn-customers-manager-post-id="<?php echo esc_attr($post_id_value); ?>" <?php echo !empty($post_type_value) ? 'data-pn-customers-manager-post-type="' . esc_attr($post_type_value) . '"' : ''; ?>/><?php esc_html(PN_CUSTOMERS_MANAGER_Data::pn_customers_manager_loader()); ?>
              </div>
            <?php
            break;
          case 'hidden':
            ?>
              <input type="hidden" id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" name="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" value="<?php echo esc_attr($pn_customers_manager_value); ?>" <?php echo (array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple'] == 'true' ? 'multiple' : ''); ?>>
            <?php
            break;
          case 'nonce':
            ?>
              <input type="hidden" id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" name="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" value="<?php echo esc_attr(wp_create_nonce('pn-customers-manager-nonce')); ?>">
            <?php
            break;
          case 'password':
            ?>
              <div class="pn-customers-manager-password-checker">
                <div class="pn-customers-manager-password-input pn-customers-manager-position-relative">
                  <input <?php echo !empty($pn_customers_manager_input['label']) ? 'aria-label="' . esc_attr(wp_strip_all_tags($pn_customers_manager_input['label'])) . '"' : ''; ?> id="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple'] == 'true') ? '[]' : ''); ?>" name="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple'] == 'true') ? '[]' : ''); ?>" <?php echo (array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple'] == 'true' ? 'multiple' : ''); ?> class="pn-customers-manager-field pn-customers-manager-password-strength <?php echo array_key_exists('class', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['class']) : ''; ?>" type="<?php echo esc_attr($pn_customers_manager_input['type']); ?>" <?php echo ((array_key_exists('required', $pn_customers_manager_input) && $pn_customers_manager_input['required'] == 'true') ? 'required' : ''); ?> <?php echo ((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') ? 'disabled' : ''); ?> value="<?php echo (!empty($pn_customers_manager_input['button_text']) ? esc_html($pn_customers_manager_input['button_text']) : esc_attr($pn_customers_manager_value)); ?>" placeholder="<?php echo (array_key_exists('placeholder', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['placeholder']) : ''); ?>" <?php echo wp_kses_post($pn_customers_manager_parent_block); ?>/>

                  <a href="#" class="pn-customers-manager-show-pass pn-customers-manager-cursor-pointer pn-customers-manager-display-none-soft">
                    <i class="material-icons-outlined pn-customers-manager-font-size-20">visibility</i>
                  </a>
                </div>

                <div id="pn-customers-manager-popover-pass" class="pn-customers-manager-display-none-soft">
                  <div class="pn-customers-manager-progress-bar-wrapper">
                    <div class="pn-customers-manager-password-strength-bar"></div>
                  </div>

                  <h3 class="pn-customers-manager-mt-20"><?php esc_html_e('Password strength checker', 'pn-customers-manager'); ?> <i class="material-icons-outlined pn-customers-manager-cursor-pointer pn-customers-manager-close-icon pn-customers-manager-mt-30">close</i></h3>
                  <ul class="pn-customers-manager-list-style-none">
                    <li class="low-upper-case">
                      <i class="material-icons-outlined pn-customers-manager-font-size-20 pn-customers-manager-vertical-align-middle">radio_button_unchecked</i>
                      <span><?php esc_html_e('Lowercase & Uppercase', 'pn-customers-manager'); ?></span>
                    </li>
                    <li class="one-number">
                      <i class="material-icons-outlined pn-customers-manager-font-size-20 pn-customers-manager-vertical-align-middle">radio_button_unchecked</i>
                      <span><?php esc_html_e('Number (0-9)', 'pn-customers-manager'); ?></span>
                    </li>
                    <li class="one-special-char">
                      <i class="material-icons-outlined pn-customers-manager-font-size-20 pn-customers-manager-vertical-align-middle">radio_button_unchecked</i>
                      <span><?php esc_html_e('Special Character (!@#$%^&*)', 'pn-customers-manager'); ?></span>
                    </li>
                    <li class="eight-character">
                      <i class="material-icons-outlined pn-customers-manager-font-size-20 pn-customers-manager-vertical-align-middle">radio_button_unchecked</i>
                      <span><?php esc_html_e('Atleast 8 Character', 'pn-customers-manager'); ?></span>
                    </li>
                  </ul>
                </div>
              </div>
            <?php
            break;
          case 'color':
            ?>
              <input <?php echo !empty($pn_customers_manager_input['label']) ? 'aria-label="' . esc_attr(wp_strip_all_tags($pn_customers_manager_input['label'])) . '"' : ''; ?> id="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>" name="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>" <?php echo (array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple'] ? 'multiple' : ''); ?> class="pn-customers-manager-field <?php echo array_key_exists('class', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['class']) : ''; ?>" type="<?php echo esc_attr($pn_customers_manager_input['type']); ?>" <?php echo ((array_key_exists('required', $pn_customers_manager_input) && $pn_customers_manager_input['required'] == true) ? 'required' : ''); ?> <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?> value="<?php echo (!empty($pn_customers_manager_value) ? esc_attr($pn_customers_manager_value) : '#000000'); ?>" placeholder="<?php echo (array_key_exists('placeholder', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['placeholder']) : ''); ?>" <?php echo wp_kses_post($pn_customers_manager_parent_block); ?>/>
            <?php
            break;
          default:
            ?>
              <input <?php echo !empty($pn_customers_manager_input['label']) ? 'aria-label="' . esc_attr(wp_strip_all_tags($pn_customers_manager_input['label'])) . '"' : ''; ?> 
                <?php /* ID and name attributes */ ?>
                id="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>" 
                name="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>"
                
                <?php /* Type and styling */ ?>
                class="pn-customers-manager-field <?php echo array_key_exists('class', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['class']) : ''; ?>" 
                type="<?php echo esc_attr($pn_customers_manager_input['type']); ?>"
                
                <?php /* State attributes */ ?>
                <?php echo ((array_key_exists('required', $pn_customers_manager_input) && $pn_customers_manager_input['required'] == true) ? 'required' : ''); ?>
                <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?>
                <?php echo (array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple'] ? 'multiple' : ''); ?>
                
                <?php /* Validation and limits */ ?>
                <?php echo (((array_key_exists('step', $pn_customers_manager_input) && $pn_customers_manager_input['step'] != '')) ? 'step="' . esc_attr($pn_customers_manager_input['step']) . '"' : ''); ?>
                <?php echo (isset($pn_customers_manager_input['max']) ? 'max="' . esc_attr($pn_customers_manager_input['max']) . '"' : ''); ?>
                <?php echo (isset($pn_customers_manager_input['min']) ? 'min="' . esc_attr($pn_customers_manager_input['min']) . '"' : ''); ?>
                <?php echo (isset($pn_customers_manager_input['maxlength']) ? 'maxlength="' . esc_attr($pn_customers_manager_input['maxlength']) . '"' : ''); ?>
                <?php echo (isset($pn_customers_manager_input['pattern']) ? 'pattern="' . esc_attr($pn_customers_manager_input['pattern']) . '"' : ''); ?>
                <?php echo (isset($pn_customers_manager_input['accept']) ? 'accept="' . esc_attr($pn_customers_manager_input['accept']) . '"' : ''); ?>

                <?php /* Content attributes */ ?>
                <?php if ($pn_customers_manager_input['type'] !== 'file'): ?>
                value="<?php echo (!empty($pn_customers_manager_input['button_text']) ? esc_html($pn_customers_manager_input['button_text']) : esc_html($pn_customers_manager_value)); ?>"
                <?php endif; ?>
                placeholder="<?php echo (array_key_exists('placeholder', $pn_customers_manager_input) ? esc_html($pn_customers_manager_input['placeholder']) : ''); ?>"
                
                <?php /* Custom data attributes */ ?>
                <?php echo wp_kses_post($pn_customers_manager_parent_block); ?>
              />
            <?php
            break;
        }
        break;
      case 'select':
        if (!empty($pn_customers_manager_input['options']) && is_array($pn_customers_manager_input['options'])) {
          ?>
          <select <?php echo !empty($pn_customers_manager_input['label']) ? 'aria-label="' . esc_attr(wp_strip_all_tags($pn_customers_manager_input['label'])) . '"' : ''; ?> 
            id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" 
            name="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>" 
            class="pn-customers-manager-field <?php echo array_key_exists('class', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['class']) : ''; ?>"
            <?php echo (array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? 'multiple' : ''; ?>
            <?php echo ((array_key_exists('required', $pn_customers_manager_input) && $pn_customers_manager_input['required'] == true) ? 'required' : ''); ?>
            <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?>
            <?php echo wp_kses_post($pn_customers_manager_parent_block); ?>
          >
            <?php if (array_key_exists('placeholder', $pn_customers_manager_input) && !empty($pn_customers_manager_input['placeholder'])): ?>
              <option value=""><?php echo esc_html($pn_customers_manager_input['placeholder']); ?></option>
            <?php endif; ?>
            
            <?php
            $selected_values = array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple'] ?
              (is_array($pn_customers_manager_value) ? $pn_customers_manager_value : array()) :
              array($pn_customers_manager_value);

            // Support optgroup: if 'optgroups' key exists, render grouped options.
            if ( ! empty( $pn_customers_manager_input['optgroups'] ) && is_array( $pn_customers_manager_input['optgroups'] ) ) :
              foreach ( $pn_customers_manager_input['optgroups'] as $pn_cm_optgroup ) :
                $pn_cm_og_label   = isset( $pn_cm_optgroup['label'] ) ? $pn_cm_optgroup['label'] : '';
                $pn_cm_og_options = isset( $pn_cm_optgroup['options'] ) ? $pn_cm_optgroup['options'] : [];
                if ( empty( $pn_cm_og_options ) ) {
                  continue;
                }
            ?>
              <optgroup label="<?php echo esc_attr( $pn_cm_og_label ); ?>">
                <?php foreach ( $pn_cm_og_options as $value => $label ) :
                  $is_selected = in_array( $value, $selected_values );
                ?>
                  <option
                    value="<?php echo esc_attr( $value ); ?>"
                    <?php echo $is_selected ? 'selected="selected"' : ''; ?>
                  >
                    <?php echo esc_html( $label ); ?>
                  </option>
                <?php endforeach; ?>
              </optgroup>
            <?php
              endforeach;
            else :
              // Flat options (original behavior).
              foreach ($pn_customers_manager_input['options'] as $value => $label):
                $is_selected = in_array($value, $selected_values);
            ?>
              <option
                value="<?php echo esc_attr($value); ?>"
                <?php echo $is_selected ? 'selected="selected"' : ''; ?>
              >
                <?php echo esc_html($label); ?>
              </option>
            <?php endforeach;
            endif; ?>
          </select>
          <?php
        }
        break;
      case 'textarea':
        ?>
          <textarea <?php echo !empty($pn_customers_manager_input['label']) ? 'aria-label="' . esc_attr(wp_strip_all_tags($pn_customers_manager_input['label'])) . '"' : ''; ?> id="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>" name="<?php echo esc_attr($pn_customers_manager_input['id']) . ((array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) ? '[]' : ''); ?>" <?php echo wp_kses_post($pn_customers_manager_parent_block); ?> class="pn-customers-manager-field <?php echo array_key_exists('class', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['class']) : ''; ?>" <?php echo ((array_key_exists('required', $pn_customers_manager_input) && $pn_customers_manager_input['required'] == true) ? 'required' : ''); ?> <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?> <?php echo (array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple'] ? 'multiple' : ''); ?> placeholder="<?php echo (array_key_exists('placeholder', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['placeholder']) : ''); ?>"><?php echo esc_html($pn_customers_manager_value); ?></textarea>
        <?php
        break;
      case 'image':
        self::pn_customers_manager_upload_field($pn_customers_manager_input, $pn_customers_manager_value, 'image', $pn_customers_manager_parent_block, $disabled);
        break;
      case 'video':
        self::pn_customers_manager_upload_field($pn_customers_manager_input, $pn_customers_manager_value, 'video', $pn_customers_manager_parent_block, $disabled);
        break;
      case 'audio':
        self::pn_customers_manager_upload_field($pn_customers_manager_input, $pn_customers_manager_value, 'audio', $pn_customers_manager_parent_block, $disabled);
        break;
      case 'file':
        self::pn_customers_manager_upload_field($pn_customers_manager_input, $pn_customers_manager_value, 'file', $pn_customers_manager_parent_block, $disabled);
        break;
      case 'editor':
        ?>
          <div class="pn-customers-manager-field" <?php echo wp_kses_post($pn_customers_manager_parent_block); ?>>
            <textarea <?php echo !empty($pn_customers_manager_input['label']) ? 'aria-label="' . esc_attr(wp_strip_all_tags($pn_customers_manager_input['label'])) . '"' : ''; ?> id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" name="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" class="pn-customers-manager-input pn-customers-manager-width-100-percent pn-customers-manager-wysiwyg"<?php if ( empty( $pn_customers_manager_value ) && array_key_exists( 'placeholder', $pn_customers_manager_input ) ) { echo ' placeholder="' . esc_attr( $pn_customers_manager_input['placeholder'] ) . '"'; } ?>><?php echo ! empty( $pn_customers_manager_value ) ? esc_html( $pn_customers_manager_value ) : ''; ?></textarea>
          </div>
        <?php
        break;
      case 'html':
        ?>
          <div class="pn-customers-manager-field" <?php echo wp_kses_post($pn_customers_manager_parent_block); ?>>
            <?php echo !empty($pn_customers_manager_input['html_content']) ? wp_kses(do_shortcode($pn_customers_manager_input['html_content']), PN_CUSTOMERS_MANAGER_KSES) : ''; ?>
          </div>
        <?php
        break;
      case 'html_multi':
        switch ($pn_customers_manager_type) {
          case 'user':
            $pn_cm_html_multi_value = get_user_meta($pn_customers_manager_id, $pn_customers_manager_input['html_multi_fields'][0]['id'], true);
            $html_multi_fields_length = !empty($pn_cm_html_multi_value) ? count((array) $pn_cm_html_multi_value) : 0;
            break;
          case 'post':
            $pn_cm_html_multi_value = get_post_meta($pn_customers_manager_id, $pn_customers_manager_input['html_multi_fields'][0]['id'], true);
            $html_multi_fields_length = !empty($pn_cm_html_multi_value) ? count((array) $pn_cm_html_multi_value) : 0;
            break;
          case 'option':
            $pn_cm_html_multi_value = get_option($pn_customers_manager_input['html_multi_fields'][0]['id']);
            $html_multi_fields_length = !empty($pn_cm_html_multi_value) ? count((array) $pn_cm_html_multi_value) : 0;
        }

        ?>
          <div class="pn-customers-manager-field pn-customers-manager-html-multi-wrapper pn-customers-manager-mb-50" <?php echo wp_kses_post($pn_customers_manager_parent_block); ?>>
            <?php if ($html_multi_fields_length): ?>
              <?php foreach (range(0, ($html_multi_fields_length - 1)) as $length_index): ?>
                <div class="pn-customers-manager-html-multi-group pn-customers-manager-display-table pn-customers-manager-width-100-percent pn-customers-manager-mb-10">
                  <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-90-percent">
                    <?php foreach ($pn_customers_manager_input['html_multi_fields'] as $index => $html_multi_field): ?>
                      <div class="pn-customers-manager-html-multi-field-wrapper pn-customers-manager-mb-10">
                        <?php if (isset($html_multi_field['label']) && !empty($html_multi_field['label'])): ?>
                          <label class="pn-customers-manager-html-multi-label pn-cm-multi-field-label">
                            <?php echo esc_html($html_multi_field['label']); ?>
                          </label>
                        <?php endif; ?>
                        <?php self::pn_customers_manager_input_builder($html_multi_field, $pn_customers_manager_type, $pn_customers_manager_id, false, true, $length_index); ?>
                      </div>
                    <?php endforeach ?>
                  </div>
                  <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-10-percent pn-customers-manager-text-align-center">
                    <i class="material-icons-outlined pn-customers-manager-cursor-move pn-customers-manager-multi-sorting pn-customers-manager-vertical-align-super pn-customers-manager-tooltip" title="<?php esc_html_e('Order element', 'pn-customers-manager'); ?>">drag_handle</i>
                  </div>

                  <div class="pn-customers-manager-text-align-right">
                    <a href="#" class="pn-customers-manager-html-multi-remove-btn"><i class="material-icons-outlined pn-customers-manager-cursor-pointer pn-customers-manager-tooltip" title="<?php esc_html_e('Remove element', 'pn-customers-manager'); ?>">remove</i></a>
                  </div>
                </div>
              <?php endforeach ?>
            <?php else: ?>
              <div class="pn-customers-manager-html-multi-group pn-customers-manager-mb-50">
                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-90-percent">
                  <?php foreach ($pn_customers_manager_input['html_multi_fields'] as $html_multi_field): ?>
                    <div class="pn-customers-manager-html-multi-field-wrapper pn-customers-manager-mb-10">
                      <?php if (isset($html_multi_field['label']) && !empty($html_multi_field['label'])): ?>
                        <label class="pn-customers-manager-html-multi-label pn-cm-multi-field-label">
                          <?php echo esc_html($html_multi_field['label']); ?>
                        </label>
                      <?php endif; ?>
                      <?php self::pn_customers_manager_input_builder($html_multi_field, $pn_customers_manager_type); ?>
                    </div>
                  <?php endforeach ?>
                </div>
                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-10-percent pn-customers-manager-text-align-center">
                  <i class="material-icons-outlined pn-customers-manager-cursor-move pn-customers-manager-multi-sorting pn-customers-manager-vertical-align-super pn-customers-manager-tooltip" title="<?php esc_html_e('Order element', 'pn-customers-manager'); ?>">drag_handle</i>
                </div>

                <div class="pn-customers-manager-text-align-right">
                  <a href="#" class="pn-customers-manager-html-multi-remove-btn pn-customers-manager-tooltip" title="<?php esc_html_e('Remove element', 'pn-customers-manager'); ?>" aria-label="<?php esc_html_e('Remove element', 'pn-customers-manager'); ?>"><i class="material-icons-outlined pn-customers-manager-cursor-pointer">remove</i></a>
                </div>
              </div>
            <?php endif ?>

            <div class="pn-customers-manager-text-align-right">
              <a href="#" class="pn-customers-manager-html-multi-add-btn pn-customers-manager-tooltip" title="<?php esc_html_e('Add element', 'pn-customers-manager'); ?>" aria-label="<?php esc_html_e('Add element', 'pn-customers-manager'); ?>"><i class="material-icons-outlined pn-customers-manager-cursor-pointer pn-customers-manager-font-size-40">add</i></a>
            </div>
          </div>
        <?php
        break;
      case 'audio_recorder':
        // Enqueue CSS and JS files for audio recorder
        wp_enqueue_style('pn-customers-manager-audio-recorder', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-audio-recorder.css', array(), '1.0.0');
        wp_enqueue_script('pn-customers-manager-audio-recorder', PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-audio-recorder.js', array('jquery'), '1.0.0', true);
        
        // Localize script with AJAX data
        wp_localize_script('pn-customers-manager-audio-recorder', 'pn_customers_manager_audio_recorder_vars', array(
          'ajax_url' => admin_url('admin-ajax.php'),
          'ajax_nonce' => wp_create_nonce('pn_customers_manager_audio_nonce'),
        ));
        
        ?>
          <div class="pn-customers-manager-audio-recorder-status pn-customers-manager-display-none-soft">
            <p class="pn-customers-manager-recording-status"><?php esc_html_e('Ready to record', 'pn-customers-manager'); ?></p>
          </div>
          
          <div class="pn-customers-manager-audio-recorder-wrapper">
            <div class="pn-customers-manager-audio-recorder-controls">
              <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-50-percent pn-customers-manager-tablet-display-block pn-customers-manager-tablet-width-100-percent pn-customers-manager-text-align-center pn-customers-manager-mb-20">
                  <button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-primary pn-customers-manager-start-recording" <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?>>
                    
                    <?php esc_html_e('Start recording', 'pn-customers-manager'); ?>
                  </button>
                </div>

                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-50-percent pn-customers-manager-tablet-display-block pn-customers-manager-tablet-width-100-percent pn-customers-manager-text-align-center pn-customers-manager-mb-20">
                  <button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-secondary pn-customers-manager-stop-recording" style="display: none;" <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?>>
                    
                    <?php esc_html_e('Stop recording', 'pn-customers-manager'); ?>
                  </button>
                </div>
              </div>

              <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-50-percent pn-customers-manager-tablet-display-block pn-customers-manager-tablet-width-100-percent pn-customers-manager-text-align-center pn-customers-manager-mb-20">
                  <button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-secondary pn-customers-manager-play-audio" style="display: none;" <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?>>
                    
                    <?php esc_html_e('Play audio', 'pn-customers-manager'); ?>
                  </button>
                </div>

                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-50-percent pn-customers-manager-tablet-display-block pn-customers-manager-tablet-width-100-percent pn-customers-manager-text-align-center pn-customers-manager-mb-20">
                  <button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-secondary pn-customers-manager-stop-audio" style="display: none;" <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?>>
                    
                    <?php esc_html_e('Stop audio', 'pn-customers-manager'); ?>
                  </button>
                </div>
              </div>
            </div>

            <div class="pn-customers-manager-audio-recorder-visualizer" style="display: none;">
              <canvas class="pn-customers-manager-audio-canvas" width="300" height="60"></canvas>
            </div>

            <div class="pn-customers-manager-audio-recorder-timer" style="display: none;">
              <span class="pn-customers-manager-recording-time">00:00</span>
            </div>

            <div class="pn-customers-manager-audio-transcription-controls pn-customers-manager-display-none-soft pn-customers-manager-display-table pn-customers-manager-width-100-percent pn-customers-manager-mb-20">
              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-50-percent pn-customers-manager-tablet-display-block pn-customers-manager-tablet-width-100-percent pn-customers-manager-text-align-center">
                <button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-primary pn-customers-manager-transcribe-audio" <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?>>
                  
                  <?php esc_html_e('Transcribe Audio', 'pn-customers-manager'); ?>
                </button>
              </div>

              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-50-percent pn-customers-manager-tablet-display-block pn-customers-manager-tablet-width-100-percent pn-customers-manager-text-align-center">
                <button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-secondary pn-customers-manager-clear-transcription" <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?>>
                  
                  <?php esc_html_e('Clear', 'pn-customers-manager'); ?>
                </button>
              </div>
            </div>

            <div class="pn-customers-manager-audio-transcription-loading">
              <?php echo esc_html(PN_CUSTOMERS_MANAGER_Data::pn_customers_manager_loader()); ?>
            </div>

            <div class="pn-customers-manager-audio-transcription-result">
              <textarea <?php echo !empty($pn_customers_manager_input['label']) ? 'aria-label="' . esc_attr(wp_strip_all_tags($pn_customers_manager_input['label'])) . '"' : ''; ?> 
                id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" 
                name="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" 
                class="pn-customers-manager-field pn-customers-manager-transcription-textarea <?php echo array_key_exists('class', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['class']) : ''; ?>" 
                placeholder="<?php echo (array_key_exists('placeholder', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['placeholder']) : esc_attr__('Transcribed text will appear here...', 'pn-customers-manager')); ?>"
                <?php echo ((array_key_exists('required', $pn_customers_manager_input) && $pn_customers_manager_input['required'] == true) ? 'required' : ''); ?>
                <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?>
                <?php echo wp_kses_post($pn_customers_manager_parent_block); ?>
                rows="4"
                style="width: 100%; margin-top: 10px;"
              ><?php echo esc_textarea($pn_customers_manager_value); ?></textarea>
            </div>

            <div class="pn-customers-manager-audio-transcription-error pn-customers-manager-display-none-soft">
              <p class="pn-customers-manager-error-message"></p>
            </div>

            <div class="pn-customers-manager-audio-transcription-success pn-customers-manager-display-none-soft">
              <p class="pn-customers-manager-success-message"></p>
            </div>

            <!-- Hidden input to store audio data -->
            <input type="hidden" 
                  id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>_audio_data" 
                  name="<?php echo esc_attr($pn_customers_manager_input['id']); ?>_audio_data" 
                  value="" />
          </div>
        <?php
        break;
      case 'tags':
        // Get current tags value
        $current_tags = self::pn_customers_manager_get_field_value($pn_customers_manager_input['id'], $pn_customers_manager_type, $pn_customers_manager_id, 0, 0, $pn_customers_manager_input);
        $tags_array = is_array($current_tags) ? $current_tags : [];
        $tags_string = implode(', ', $tags_array);
        ?>
        <div class="pn-customers-manager-tags-wrapper" <?php echo wp_kses_post($pn_customers_manager_parent_block); ?>>
          <input <?php echo !empty($pn_customers_manager_input['label']) ? 'aria-label="' . esc_attr(wp_strip_all_tags($pn_customers_manager_input['label'])) . '"' : ''; ?> type="text" 
            id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" 
            name="<?php echo esc_attr($pn_customers_manager_input['id']); ?>" 
            class="pn-customers-manager-field pn-customers-manager-tags-input <?php echo array_key_exists('class', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['class']) : ''; ?>" 
            value="<?php echo esc_attr($tags_string); ?>" 
            placeholder="<?php echo (array_key_exists('placeholder', $pn_customers_manager_input) ? esc_attr($pn_customers_manager_input['placeholder']) : ''); ?>"
            <?php echo ((array_key_exists('required', $pn_customers_manager_input) && $pn_customers_manager_input['required'] == true) ? 'required' : ''); ?>
            <?php echo (((array_key_exists('disabled', $pn_customers_manager_input) && $pn_customers_manager_input['disabled'] == 'true') || $disabled) ? 'disabled' : ''); ?> />
          
          <div class="pn-customers-manager-tags-suggestions" style="display: none;">
            <div class="pn-customers-manager-tags-suggestions-list"></div>
          </div>
          
          <div class="pn-customers-manager-tags-display">
            <?php if (!empty($tags_array)): ?>
              <?php foreach ($tags_array as $tag): ?>
                <span class="pn-customers-manager-tag">
                  <?php echo esc_html($tag); ?>
                  <i class="material-icons-outlined pn-customers-manager-tag-remove">close</i>
                </span>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
          
          <input type="hidden" 
            id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>_tags_array" 
            name="<?php echo esc_attr($pn_customers_manager_input['id']); ?>_tags_array" 
            value="<?php echo esc_attr(json_encode($tags_array)); ?>" />
        </div>
        <?php
        break;
      case 'page_manager':
        if (!current_user_can('manage_options')) {
          ?><div class="pn-customers-manager-field"><p class="pn-customers-manager-color-error"><?php esc_html_e('You do not have permission to manage plugin pages.', 'pn-customers-manager'); ?></p></div><?php
          break;
        }
        $page_option = isset($pn_customers_manager_input['page_option']) ? $pn_customers_manager_input['page_option'] : '';
        $shortcode_name = isset($pn_customers_manager_input['shortcode']) ? $pn_customers_manager_input['shortcode'] : '';
        $page_id = !empty($page_option) ? intval(get_option($page_option)) : 0;
        $page = $page_id ? get_post($page_id) : null;
        $page_exists = $page && $page->post_status !== 'trash';
        ?>
        <div class="pn-customers-manager-page-manager-wrapper" data-page-option="<?php echo esc_attr($page_option); ?>" data-shortcode="<?php echo esc_attr($shortcode_name); ?>">
          <?php if ($page_exists): ?>
            <div class="pn-customers-manager-page-manager-info pn-customers-manager-display-flex pn-customers-manager-align-items-center">
              <div class="pn-customers-manager-page-manager-status pn-customers-manager-display-flex pn-customers-manager-align-items-center pn-customers-manager-flex-1">
                <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-color-green pn-customers-manager-mr-10">check</i>
                <strong class="pn-customers-manager-mr-10"><?php echo esc_html($page->post_title); ?></strong>
                <span class="pn-customers-manager-page-manager-badge"><?php echo esc_html(ucfirst($page->post_status)); ?></span>
              </div>
              <div class="pn-customers-manager-page-manager-actions pn-customers-manager-display-flex pn-customers-manager-gap-10">
                <a href="<?php echo esc_url(get_permalink($page_id)); ?>" target="_blank" class="pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('View page', 'pn-customers-manager'); ?>"><i class="material-icons-outlined pn-customers-manager-vertical-align-middle">visibility</i></a>
                <a href="<?php echo esc_url(get_edit_post_link($page_id)); ?>" target="_blank" class="pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Edit page', 'pn-customers-manager'); ?>"><i class="material-icons-outlined pn-customers-manager-vertical-align-middle">edit</i></a>
                <a href="#" class="pn-customers-manager-page-manager-unlink-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e('Unlink page', 'pn-customers-manager'); ?>"><i class="material-icons-outlined pn-customers-manager-vertical-align-middle">link_off</i></a>
              </div>
            </div>
          <?php else: ?>
            <div class="pn-customers-manager-page-manager-create">
              <div class="pn-customers-manager-page-manager-create-form pn-customers-manager-display-flex pn-customers-manager-gap-10" style="position:relative;">
                <input aria-label="<?php esc_attr_e('Page title', 'pn-customers-manager'); ?>" type="text" class="pn-customers-manager-input pn-customers-manager-page-manager-title-input pn-customers-manager-flex-1" placeholder="<?php esc_attr_e('Page title', 'pn-customers-manager'); ?>" value="<?php echo esc_attr(isset($pn_customers_manager_input['label']) ? $pn_customers_manager_input['label'] : ''); ?>" autocomplete="off">
                <div class="pn-customers-manager-page-manager-suggestions" style="display:none;"></div>
                <button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-transparent pn-customers-manager-page-manager-create-btn"><?php esc_html_e('Create page', 'pn-customers-manager'); ?></button>
              </div>
            </div>
          <?php endif; ?>
          <div class="pn-customers-manager-page-manager-message pn-customers-manager-mt-10 pn-customers-manager-display-none-soft"></div>
        </div>
        <?php
        break;
      case 'user_role_selector':
        // Only administrators can use this field
        if (!current_user_can('manage_options')) {
          ?>
          <div class="pn-customers-manager-field">
            <p class="pn-customers-manager-color-error">
              <?php esc_html_e('You do not have permission to manage user roles.', 'pn-customers-manager'); ?>
            </p>
          </div>
          <?php
          break;
        }

        // Get the role to manage from input configuration
        $target_role = isset($pn_customers_manager_input['role']) ? $pn_customers_manager_input['role'] : 'pn_customers_manager_role_manager';
        $role_label = isset($pn_customers_manager_input['role_label']) ? $pn_customers_manager_input['role_label'] : __('PN Customers Manager', 'pn-customers-manager');

        // 1.2.260: role holders come from a role query (was: load every
        // user and filter in PHP, which lazy-loaded roles/meta per user).
        $users_with_role = get_users(['role' => $target_role, 'fields' => ['ID', 'display_name', 'user_email'], 'orderby' => 'display_name', 'order' => 'ASC']);
        $pn_cm_role_holder_ids = array_map(function ($u) { return (int) $u->ID; }, (array) $users_with_role);

        // Selectable users: bounded so huge sites stay usable.
        $users = get_users(['fields' => ['ID', 'display_name', 'user_email'], 'number' => 500, 'orderby' => 'display_name', 'order' => 'ASC']);

        ?>
        <div class="pn-customers-manager-user-role-selector-wrapper" <?php echo wp_kses_post($pn_customers_manager_parent_block); ?>>

          <?php if (!empty($users_with_role)): ?>
            <div class="pn-customers-manager-mb-20 pn-customers-manager-p-15 pn-customers-manager-users-with-role-box">
              <h4 class="pn-customers-manager-mb-10">
                <?php
                // translators: %s is the user role label (e.g. "Editor", "Administrator")
                echo esc_html(sprintf(__('Users with %s Role', 'pn-customers-manager'), $role_label)); ?>
                <span class="pn-customers-manager-role-badge">
                  <?php echo count($users_with_role); ?>
                </span>
              </h4>
              <div class="pn-customers-manager-users-with-role-list">
                <?php foreach ($users_with_role as $user): ?>
                  <div class="pn-customers-manager-user-role-item">
                    <i class="material-icons-outlined">person</i>
                    <strong><?php echo esc_html($user->display_name); ?></strong>
                    <span class="pn-customers-manager-color-gray">
                      (<?php echo esc_html($user->user_email); ?>)
                    </span>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php else: ?>
            <div class="pn-customers-manager-mb-20 pn-customers-manager-p-15 pn-customers-manager-alert-warning">
              <p>
                <i class="material-icons-outlined pn-customers-manager-vertical-align-middle">info</i>
                <?php
                // translators: %s is the user role label (e.g. "Editor", "Administrator")
                echo esc_html(sprintf(__('No users currently have the %s role.', 'pn-customers-manager'), $role_label)); ?>
              </p>
            </div>
          <?php endif; ?>

          <div class="pn-customers-manager-mb-20">
            <label for="pn_customers_manager_user_select_<?php echo esc_attr($pn_customers_manager_input['id']); ?>"
              class="pn-customers-manager-mb-10 pn-customers-manager-display-block">
              <?php esc_html_e('Select Users', 'pn-customers-manager'); ?>
            </label>
            <select id="pn_customers_manager_user_select_<?php echo esc_attr($pn_customers_manager_input['id']); ?>"
              class="pn-customers-manager-select pn-customers-manager-width-100-percent pn-customers-manager-user-role-select" multiple size="10"
              data-role="<?php echo esc_attr($target_role); ?>" data-role-label="<?php echo esc_attr($role_label); ?>">
              <?php foreach ($users as $user):
                $has_role = in_array((int) $user->ID, $pn_cm_role_holder_ids, true);
                ?>
                <option value="<?php echo esc_attr($user->ID); ?>" <?php echo $has_role ? 'data-has-role="true"' : ''; ?>>
                  <?php echo esc_html($user->display_name . ' (' . $user->user_email . ')'); ?>
                  <?php if ($has_role): ?>
                    âœ“
                  <?php endif; ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="pn-customers-manager-role-actions pn-customers-manager-mb-20">
            <input type="hidden" class="pn-customers-manager-role-nonce"
              value="<?php echo esc_attr(wp_create_nonce('pn-customers-manager-role-assignment')); ?>">

            <div class="pn-customers-manager-display-inline-block pn-customers-manager-mr-10">
              <button type="button"
                class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-assign-role-btn"
                data-input-id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>">
                
                <?php
                // translators: %s is the user role label (e.g. "Editor", "Administrator")
                echo esc_html(sprintf(__('Assign %s Role', 'pn-customers-manager'), $role_label)); ?>
              </button>
            </div>

            <div class="pn-customers-manager-display-inline-block">
              <button type="button"
                class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-remove-role-btn"
                data-input-id="<?php echo esc_attr($pn_customers_manager_input['id']); ?>">
                
                <?php
                // translators: %s is the user role label (e.g. "Editor", "Administrator")
                echo esc_html(sprintf(__('Remove %s Role', 'pn-customers-manager'), $role_label)); ?>
              </button>
            </div>
          </div>

          <div class="pn-customers-manager-role-message pn-customers-manager-mt-20 pn-customers-manager-display-none-soft"></div>
        </div>
        <?php
        break;
      case 'button':
        $btn_atts = [];
        if (!empty($pn_customers_manager_input['button_text']))          $btn_atts[] = 'text="'          . esc_attr($pn_customers_manager_input['button_text']) . '"';
        if (!empty($pn_customers_manager_input['button_url']))           $btn_atts[] = 'url="'           . esc_attr($pn_customers_manager_input['button_url']) . '"';
        if (!empty($pn_customers_manager_input['button_target_blank']))  $btn_atts[] = 'target_blank="1"';
        if (!empty($pn_customers_manager_input['button_nofollow']))      $btn_atts[] = 'nofollow="1"';
        if (!empty($pn_customers_manager_input['button_style']))         $btn_atts[] = 'style="'         . esc_attr($pn_customers_manager_input['button_style']) . '"';
        if (!empty($pn_customers_manager_input['button_color']))         $btn_atts[] = 'color="'         . esc_attr($pn_customers_manager_input['button_color']) . '"';
        if (!empty($pn_customers_manager_input['button_text_color']))    $btn_atts[] = 'text_color="'    . esc_attr($pn_customers_manager_input['button_text_color']) . '"';
        if (!empty($pn_customers_manager_input['button_size']))          $btn_atts[] = 'size="'          . esc_attr($pn_customers_manager_input['button_size']) . '"';
        if (!empty($pn_customers_manager_input['button_align']))         $btn_atts[] = 'align="'         . esc_attr($pn_customers_manager_input['button_align']) . '"';
        if (!empty($pn_customers_manager_input['button_icon']))          $btn_atts[] = 'icon="'          . esc_attr($pn_customers_manager_input['button_icon']) . '"';
        if (!empty($pn_customers_manager_input['button_icon_position'])) $btn_atts[] = 'icon_position="' . esc_attr($pn_customers_manager_input['button_icon_position']) . '"';
        echo do_shortcode('[pn-customers-manager-button ' . implode(' ', $btn_atts) . ']');
        break;
    }
  }

  public static function pn_customers_manager_input_wrapper_builder($input_array, $type, $pn_customers_manager_id = 0, $disabled = 0, $cm_pn_format = 'half'){
    // Lazy settings sections: skip everything inside a deferred section.
    $pn_customers_manager_section_marker = (is_array($input_array) && isset($input_array['section'])) ? $input_array['section'] : '';
    if (self::$pn_customers_manager_deferred_sections) {
      if ($pn_customers_manager_section_marker === 'start') {
        if (self::$pn_customers_manager_deferred_depth > 0) {
          self::$pn_customers_manager_deferred_depth++;
          return;
        }
        self::$pn_customers_manager_deferred_depth = 1;
        self::$pn_customers_manager_deferred_top++;
        self::$pn_customers_manager_deferred_current = isset($input_array['id']) && $input_array['id'] !== '' ? $input_array['id'] : 'pn_customers_manager_auto_section_' . self::$pn_customers_manager_deferred_top;
        self::$pn_customers_manager_deferred_autoload = (self::$pn_customers_manager_deferred_top === 1);
      } elseif ($pn_customers_manager_section_marker === 'end') {
        if (self::$pn_customers_manager_deferred_depth > 1) {
          self::$pn_customers_manager_deferred_depth--;
          return;
        }
        if (self::$pn_customers_manager_deferred_depth === 1) {
          self::$pn_customers_manager_deferred_depth = 0;
          // The matching deferred 'start' already printed its closing
          // markup decision: fall through and print the end markup, then
          // clear the current-section flag below.
        }
      } elseif ($pn_customers_manager_section_marker === 'label') {
        if (self::$pn_customers_manager_deferred_depth > 0) {
          return;
        }
      } else {
        if (self::$pn_customers_manager_deferred_depth > 0) {
          return;
        }
      }
    }
    ?>
      <?php if (array_key_exists('section', $input_array) && !empty($input_array['section'])): ?>
        <?php if ($input_array['section'] == 'label'): ?>
              <?php $label_color = !empty($input_array['section_color']) ? $input_array['section_color'] : '#7c3aed'; ?>
              <div class="pn-customers-manager-sections-label" style="background: <?php echo esc_attr($label_color); ?>;">
                <span><?php echo wp_kses_post($input_array['label']); ?></span>
              </div>
        <?php elseif ($input_array['section'] == 'start'): ?>
          <?php $section_color = !empty($input_array['section_color']) ? $input_array['section_color'] : ''; ?>
          <div
            class="pn-customers-manager-toggle-wrapper pn-customers-manager-section-wrapper pn-customers-manager-position-relative pn-customers-manager-mb-10 <?php echo $section_color ? 'pn-customers-manager-section-colored' : ''; ?> <?php echo array_key_exists('class', $input_array) ? esc_attr($input_array['class']) : ''; ?>"
            id="<?php echo array_key_exists('id', $input_array) ? esc_attr($input_array['id']) : ''; ?>"
            <?php echo (self::$pn_customers_manager_deferred_sections && self::$pn_customers_manager_deferred_current !== '') ? ' data-pn_customers_manager-section-lazy="' . esc_attr(self::$pn_customers_manager_deferred_current) . '"' . (self::$pn_customers_manager_deferred_autoload ? ' data-pn_customers_manager-section-autoload="1"' : '') : ''; ?>
            <?php echo !empty($input_array['parent']) ? 'data-pn-customers-manager-parent="' . esc_attr($input_array['parent']) . '"' : ''; ?>
            <?php echo !empty($input_array['parent_option']) ? 'data-pn-customers-manager-parent-option="' . esc_attr($input_array['parent_option']) . '"' : ''; ?>
            <?php echo $section_color ? 'style="--pn-customers-manager-section-color: ' . esc_attr($section_color) . '"' : ''; ?>>
            <a href="#" class="pn-customers-manager-toggle pn-customers-manager-width-100-percent pn-customers-manager-text-decoration-none">
              <?php if ($section_color): ?>
                <div class="pn-customers-manager-section-header">
                  <label class="pn-customers-manager-cursor-pointer"><?php echo wp_kses_post($input_array['label']); ?></label>
                  <i class="material-icons-outlined pn-customers-manager-cursor-pointer">add</i>
                </div>
              <?php else: ?>
                <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent pn-customers-manager-mb-20">
                  <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-90-percent">
                    <label class="pn-customers-manager-cursor-pointer pn-customers-manager-mb-20 pn-customers-manager-color-main-0"><?php echo wp_kses_post($input_array['label']); ?></label>
                  </div>
                  <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-10-percent pn-customers-manager-text-align-right">
                    <i class="material-icons-outlined pn-customers-manager-cursor-pointer pn-customers-manager-color-main-0">add</i>
                  </div>
                </div>
              <?php endif; ?>
            </a>

            <div class="pn-customers-manager-content pn-customers-manager-pl-10 pn-customers-manager-toggle-content pn-customers-manager-mb-20 pn-customers-manager-display-none-soft">
              <?php if (self::$pn_customers_manager_deferred_sections && self::$pn_customers_manager_deferred_current !== ''): ?>
                <div class="pn_customers_manager-section-lazy-placeholder" data-pn_customers_manager-section-lazy-placeholder="<?php echo esc_attr(self::$pn_customers_manager_deferred_current); ?>"><?php PN_CUSTOMERS_MANAGER_Data::pn_customers_manager_loader(true); ?></div>
              <?php endif; ?>
              <?php if (array_key_exists('description', $input_array) && !empty($input_array['description'])): ?>
                <div class="pn-customers-manager-section-info-block pn-customers-manager-mb-20">
                  <i class="material-icons-outlined pn-customers-manager-section-info-icon">info</i>
                  <small><?php echo wp_kses_post($input_array['description']); ?></small>
                </div>
              <?php endif ?>
        <?php elseif ($input_array['section'] == 'end'): ?>
            </div>
          </div>
        <?php endif ?>
      <?php else: ?>
        <div class="pn-customers-manager-input-wrapper <?php echo esc_attr($input_array['id']); ?> <?php echo !empty($input_array['tabs']) ? 'pn-customers-manager-input-tabbed' : ''; ?> pn-customers-manager-input-field-<?php echo esc_attr($input_array['input']); ?> <?php echo (!empty($input_array['required']) && $input_array['required'] == true) ? 'pn-customers-manager-input-field-required' : ''; ?> <?php echo ($disabled) ? 'pn-customers-manager-input-field-disabled' : ''; ?> pn-customers-manager-mb-10">
          <?php if (array_key_exists('label', $input_array) && !empty($input_array['label'])): ?>
            <div class="pn-customers-manager-display-inline-table <?php echo (($cm_pn_format == 'half' && !(array_key_exists('type', $input_array) && $input_array['type'] == 'submit') && !(array_key_exists('input', $input_array) && $input_array['input'] == 'button')) ? 'pn-customers-manager-width-40-percent' : 'pn-customers-manager-width-100-percent'); ?> pn-customers-manager-tablet-display-block pn-customers-manager-tablet-width-100-percent pn-customers-manager-vertical-align-top">
              <div class="pn-customers-manager-p-10 <?php echo (array_key_exists('parent', $input_array) && !empty($input_array['parent']) && $input_array['parent'] != 'this') ? 'pn-customers-manager-pl-30' : ''; ?>">
                <label class="pn-customers-manager-vertical-align-middle pn-customers-manager-display-block <?php echo (array_key_exists('description', $input_array) && !empty($input_array['description'])) ? 'pn-customers-manager-toggle' : ''; ?>" for="<?php echo esc_attr($input_array['id']); ?>"><?php echo wp_kses($input_array['label'], PN_CUSTOMERS_MANAGER_KSES); ?> <?php echo (array_key_exists('required', $input_array) && !empty($input_array['required']) && $input_array['required'] == true) ? '<span class="pn-customers-manager-tooltip" title="' . esc_html(__('Required field', 'pn-customers-manager')) . '">*</span>' : ''; ?><?php echo (array_key_exists('description', $input_array) && !empty($input_array['description'])) ? '<i class="material-icons-outlined pn-customers-manager-cursor-pointer pn-customers-manager-float-right">add</i>' : ''; ?></label>

                <?php if (array_key_exists('description', $input_array) && !empty($input_array['description'])): ?>
                  <div class="pn-customers-manager-toggle-content pn-customers-manager-display-none-soft">
                    <small><?php echo wp_kses_post(wp_specialchars_decode($input_array['description'])); ?></small>
                  </div>
                <?php endif ?>
              </div>
            </div>
          <?php endif ?>

          <div class="pn-customers-manager-display-inline-table <?php echo ((array_key_exists('label', $input_array) && empty($input_array['label'])) ? 'pn-customers-manager-width-100-percent' : (($cm_pn_format == 'half' && !(array_key_exists('type', $input_array) && $input_array['type'] == 'submit') && !(array_key_exists('input', $input_array) && $input_array['input'] == 'button')) ? 'pn-customers-manager-width-60-percent' : 'pn-customers-manager-width-100-percent')); ?> pn-customers-manager-tablet-display-block pn-customers-manager-tablet-width-100-percent pn-customers-manager-vertical-align-top">
            <div class="pn-customers-manager-p-10 <?php echo (array_key_exists('parent', $input_array) && !empty($input_array['parent']) && $input_array['parent'] != 'this') ? 'pn-customers-manager-pl-30' : ''; ?>">
              <div class="pn-customers-manager-input-field"><?php self::pn_customers_manager_input_builder($input_array, $type, $pn_customers_manager_id, $disabled); ?></div>
            </div>
          </div>
        </div>
      <?php endif ?>
    <?php
  }

  /**
   * Display wrapper for field values with format control
   * 
   * @param array $input_array The input array containing field configuration
   * @param string $type The type of field (user, post, option)
   * @param int $pn_customers_manager_id The ID of the user/post/option
   * @param int $pn_customers_manager_meta_array Whether the field is part of a meta array
   * @param int $pn_customers_manager_array_index The index in the meta array
   * @param string $cm_pn_format The display format ('half' or 'full')
   * @return string Formatted HTML output
   */
  public static function pn_customers_manager_input_display_wrapper($input_array, $type, $pn_customers_manager_id = 0, $pn_customers_manager_meta_array = 0, $pn_customers_manager_array_index = 0, $cm_pn_format = 'half') {
    ob_start();
    ?>
    <?php if (array_key_exists('section', $input_array) && !empty($input_array['section'])): ?>
      <?php if ($input_array['section'] == 'label'): ?>
            <?php $label_color = !empty($input_array['section_color']) ? $input_array['section_color'] : '#7c3aed'; ?>
            <div class="pn-customers-manager-sections-label" style="background: <?php echo esc_attr($label_color); ?>;">
              <span><?php echo wp_kses_post($input_array['label']); ?></span>
            </div>
      <?php elseif ($input_array['section'] == 'start'): ?>
        <?php $section_color = !empty($input_array['section_color']) ? $input_array['section_color'] : ''; ?>
        <div
          class="pn-customers-manager-toggle-wrapper pn-customers-manager-section-wrapper pn-customers-manager-position-relative pn-customers-manager-mb-10 <?php echo $section_color ? 'pn-customers-manager-section-colored' : ''; ?> <?php echo array_key_exists('class', $input_array) ? esc_attr($input_array['class']) : ''; ?>"
          id="<?php echo array_key_exists('id', $input_array) ? esc_attr($input_array['id']) : ''; ?>"
          <?php echo !empty($input_array['parent']) ? 'data-pn-customers-manager-parent="' . esc_attr($input_array['parent']) . '"' : ''; ?>
          <?php echo !empty($input_array['parent_option']) ? 'data-pn-customers-manager-parent-option="' . esc_attr($input_array['parent_option']) . '"' : ''; ?>
          <?php echo $section_color ? 'style="--pn-customers-manager-section-color: ' . esc_attr($section_color) . '"' : ''; ?>>
          <a href="#" class="pn-customers-manager-toggle pn-customers-manager-width-100-percent pn-customers-manager-text-decoration-none">
            <?php if ($section_color): ?>
              <div class="pn-customers-manager-section-header">
                <label class="pn-customers-manager-cursor-pointer"><?php echo wp_kses($input_array['label'], PN_CUSTOMERS_MANAGER_KSES); ?></label>
                <i class="material-icons-outlined pn-customers-manager-cursor-pointer">add</i>
              </div>
            <?php else: ?>
              <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent pn-customers-manager-mb-20">
                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-90-percent">
                  <label class="pn-customers-manager-cursor-pointer pn-customers-manager-mb-20 pn-customers-manager-color-main-0"><?php echo wp_kses($input_array['label'], PN_CUSTOMERS_MANAGER_KSES); ?></label>
                </div>
                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-10-percent pn-customers-manager-text-align-right">
                  <i class="material-icons-outlined pn-customers-manager-cursor-pointer pn-customers-manager-color-main-0">add</i>
                </div>
              </div>
            <?php endif; ?>
          </a>

          <div class="pn-customers-manager-content pn-customers-manager-pl-10 pn-customers-manager-toggle-content pn-customers-manager-mb-20 pn-customers-manager-display-none-soft">
            <?php if (array_key_exists('description', $input_array) && !empty($input_array['description'])): ?>
              <div class="pn-customers-manager-section-info-block pn-customers-manager-mb-20">
                <i class="material-icons-outlined pn-customers-manager-section-info-icon">info</i>
                <small><?php echo wp_kses_post($input_array['description']); ?></small>
              </div>
            <?php endif ?>
      <?php elseif ($input_array['section'] == 'end'): ?>
          </div>
        </div>
      <?php endif ?>
    <?php else: ?>
      <div class="pn-customers-manager-input-wrapper <?php echo esc_attr($input_array['id']); ?> pn-customers-manager-input-display-<?php echo esc_attr($input_array['input']); ?> <?php echo (!empty($input_array['required']) && $input_array['required'] == true) ? 'pn-customers-manager-input-field-required' : ''; ?> pn-customers-manager-mb-10">
        <?php if (array_key_exists('label', $input_array) && !empty($input_array['label'])): ?>
          <div class="pn-customers-manager-display-inline-table <?php echo ($cm_pn_format == 'half' ? 'pn-customers-manager-width-40-percent' : 'pn-customers-manager-width-100-percent'); ?> pn-customers-manager-tablet-display-block pn-customers-manager-tablet-width-100-percent pn-customers-manager-vertical-align-top">
            <div class="pn-customers-manager-p-10 <?php echo (array_key_exists('parent', $input_array) && !empty($input_array['parent']) && $input_array['parent'] != 'this') ? 'pn-customers-manager-pl-30' : ''; ?>">
              <label class="pn-customers-manager-vertical-align-middle pn-customers-manager-display-block <?php echo (array_key_exists('description', $input_array) && !empty($input_array['description'])) ? 'pn-customers-manager-toggle' : ''; ?>" for="<?php echo esc_attr($input_array['id']); ?>">
                <?php echo wp_kses($input_array['label'], PN_CUSTOMERS_MANAGER_KSES); ?>
                <?php echo (array_key_exists('required', $input_array) && !empty($input_array['required']) && $input_array['required'] == true) ? '<span class="pn-customers-manager-tooltip" title="' . esc_html(__('Required field', 'pn-customers-manager')) . '">*</span>' : ''; ?>
                <?php echo (array_key_exists('description', $input_array) && !empty($input_array['description'])) ? '<i class="material-icons-outlined pn-customers-manager-cursor-pointer pn-customers-manager-float-right">add</i>' : ''; ?>
              </label>

              <?php if (array_key_exists('description', $input_array) && !empty($input_array['description'])): ?>
                <div class="pn-customers-manager-toggle-content pn-customers-manager-display-none-soft">
                  <small><?php echo wp_kses_post(wp_specialchars_decode($input_array['description'])); ?></small>
                </div>
              <?php endif ?>
            </div>
          </div>
        <?php endif; ?>

        <div class="pn-customers-manager-display-inline-table <?php echo ((array_key_exists('label', $input_array) && empty($input_array['label'])) ? 'pn-customers-manager-width-100-percent' : ($cm_pn_format == 'half' ? 'pn-customers-manager-width-60-percent' : 'pn-customers-manager-width-100-percent')); ?> pn-customers-manager-tablet-display-block pn-customers-manager-tablet-width-100-percent pn-customers-manager-vertical-align-top">
          <div class="pn-customers-manager-p-10 <?php echo (array_key_exists('parent', $input_array) && !empty($input_array['parent']) && $input_array['parent'] != 'this') ? 'pn-customers-manager-pl-30' : ''; ?>">
            <div class="pn-customers-manager-input-field">
              <?php self::pn_customers_manager_input_display($input_array, $type, $pn_customers_manager_id, $pn_customers_manager_meta_array, $pn_customers_manager_array_index); ?>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>
    <?php
    return ob_get_clean();
  }

  /**
   * Display formatted values of pn_customers_manager_input_builder fields in frontend
   * 
   * @param array $pn_customers_manager_input The input array containing field configuration
   * @param string $pn_customers_manager_type The type of field (user, post, option)
   * @param int $pn_customers_manager_id The ID of the user/post/option
   * @param int $pn_customers_manager_meta_array Whether the field is part of a meta array
   * @param int $pn_customers_manager_array_index The index in the meta array
   * @return string Formatted HTML output of field values
   */
  public static function pn_customers_manager_input_display($pn_customers_manager_input, $pn_customers_manager_type, $pn_customers_manager_id = 0, $pn_customers_manager_meta_array = 0, $pn_customers_manager_array_index = 0) {
    // Get the current value using the new function
    $current_value = self::pn_customers_manager_get_field_value($pn_customers_manager_input['id'], $pn_customers_manager_type, $pn_customers_manager_id, $pn_customers_manager_meta_array, $pn_customers_manager_array_index, $pn_customers_manager_input);

    // Start the field value display
    ?>
      <div class="pn-customers-manager-field-value">
        <?php
        switch ($pn_customers_manager_input['input']) {
          case 'input':
            switch ($pn_customers_manager_input['type']) {
              case 'hidden':
                break;
              case 'nonce':
                break;
              case 'file':
                if (!empty($current_value)) {
                  $file_url = wp_get_attachment_url($current_value);
                  ?>
                    <div class="pn-customers-manager-file-display">
                      <a href="<?php echo esc_url($file_url); ?>" target="_blank" class="pn-customers-manager-file-link">
                        <?php echo esc_html(basename($file_url)); ?>
                      </a>
                    </div>
                  <?php
                } else {
                  echo '<span class="pn-customers-manager-no-file">' . esc_html__('No file uploaded', 'pn-customers-manager') . '</span>';
                }
                break;

              case 'checkbox':
                ?>
                  <div class="pn-customers-manager-checkbox-display">
                    <span class="pn-customers-manager-checkbox-status <?php echo $current_value === 'on' ? 'checked' : 'unchecked'; ?>">
                      <?php echo $current_value === 'on' ? esc_html__('Yes', 'pn-customers-manager') : esc_html__('No', 'pn-customers-manager'); ?>
                    </span>
                  </div>
                <?php
                break;

              case 'radio':
                if (!empty($pn_customers_manager_input['radio_options'])) {
                  foreach ($pn_customers_manager_input['radio_options'] as $option) {
                    if ($current_value === $option['value']) {
                      ?>
                        <span class="pn-customers-manager-radio-selected"><?php echo esc_html($option['label']); ?></span>
                      <?php
                    }
                  }
                }
                break;

              case 'color':
                ?>
                  <div class="pn-customers-manager-color-display">
                    <span class="pn-customers-manager-color-preview" style="background-color: <?php echo esc_attr($current_value); ?>"></span>
                    <span class="pn-customers-manager-color-value"><?php echo esc_html($current_value); ?></span>
                  </div>
                <?php
                break;

              default:
                ?>
                  <span class="pn-customers-manager-text-value"><?php echo esc_html($current_value); ?></span>
                <?php
                break;
            }
            break;

          case 'select':
            if (!empty($pn_customers_manager_input['options']) && is_array($pn_customers_manager_input['options'])) {
              if (array_key_exists('multiple', $pn_customers_manager_input) && $pn_customers_manager_input['multiple']) {
                // Handle multiple select
                $selected_values = is_array($current_value) ? $current_value : array();
                if (!empty($selected_values)) {
                  ?>
                  <div class="pn-customers-manager-select-values pn-customers-manager-select-values-column">
                    <?php foreach ($selected_values as $value): ?>
                      <?php if (isset($pn_customers_manager_input['options'][$value])): ?>
                        <div class="pn-customers-manager-select-value-item"><?php echo esc_html($pn_customers_manager_input['options'][$value]); ?></div>
                      <?php endif; ?>
                    <?php endforeach; ?>
                  </div>
                  <?php
                }
              } else {
                // Handle single select
                $current_value = is_scalar($current_value) ? (string)$current_value : '';
                $pn_cm_display_label = '';
                if ( isset( $pn_customers_manager_input['options'][ $current_value ] ) ) {
                  $pn_cm_display_label = $pn_customers_manager_input['options'][ $current_value ];
                } elseif ( ! empty( $pn_customers_manager_input['optgroups'] ) && is_array( $pn_customers_manager_input['optgroups'] ) ) {
                  foreach ( $pn_customers_manager_input['optgroups'] as $pn_cm_og ) {
                    if ( isset( $pn_cm_og['options'][ $current_value ] ) ) {
                      $pn_cm_display_label = $pn_cm_og['options'][ $current_value ];
                      break;
                    }
                  }
                }
                if ( ! empty( $pn_cm_display_label ) ) {
                  ?>
                  <span class="pn-customers-manager-select-value"><?php echo esc_html( $pn_cm_display_label ); ?></span>
                  <?php
                }
              }
            }
            break;

          case 'textarea':
            ?>
              <div class="pn-customers-manager-textarea-value"><?php echo wp_kses_post(nl2br($current_value)); ?></div>
            <?php
            break;
          case 'image':
            if (!empty($current_value)) {
              $image_ids = is_array($current_value) ? $current_value : explode(',', $current_value);
              ?>
                <div class="pn-customers-manager-image-gallery">
                  <?php foreach ($image_ids as $image_id): ?>
                    <div class="pn-customers-manager-image-item">
                      <?php echo wp_get_attachment_image($image_id, 'medium'); ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php
            } else {
              ?>
                <span class="pn-customers-manager-no-image"><?php esc_html_e('No images uploaded', 'pn-customers-manager'); ?></span>
              <?php
            }
            break;
          case 'editor':
            ?>
              <div class="pn-customers-manager-editor-content"><?php echo wp_kses_post($current_value); ?></div>
            <?php
            break;
          case 'html':
            if (!empty($pn_customers_manager_input['html_content'])) {
              ?>
                <div class="pn-customers-manager-html-content"><?php echo wp_kses_post(do_shortcode($pn_customers_manager_input['html_content'])); ?></div>
              <?php
            }
            break;
          case 'html_multi':
            switch ($pn_customers_manager_type) {
              case 'user':
                $pn_cm_html_multi_value = get_user_meta($pn_customers_manager_id, $pn_customers_manager_input['html_multi_fields'][0]['id'], true);
                $html_multi_fields_length = !empty($pn_cm_html_multi_value) ? count((array) $pn_cm_html_multi_value) : 0;
                break;
              case 'post':
                $pn_cm_html_multi_value = get_post_meta($pn_customers_manager_id, $pn_customers_manager_input['html_multi_fields'][0]['id'], true);
                $html_multi_fields_length = !empty($pn_cm_html_multi_value) ? count((array) $pn_cm_html_multi_value) : 0;
                break;
              case 'option':
                $pn_cm_html_multi_value = get_option($pn_customers_manager_input['html_multi_fields'][0]['id']);
                $html_multi_fields_length = !empty($pn_cm_html_multi_value) ? count((array) $pn_cm_html_multi_value) : 0;
            }

            ?>
              <div class="pn-customers-manager-html-multi-content">
                <?php if ($html_multi_fields_length): ?>
                  <?php foreach (range(0, ($html_multi_fields_length - 1)) as $length_index): ?>
                    <div class="pn-customers-manager-html-multi-group pn-customers-manager-display-table pn-customers-manager-width-100-percent pn-customers-manager-mb-10">
                      <?php foreach ($pn_customers_manager_input['html_multi_fields'] as $index => $html_multi_field): ?>
                          <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-60-percent">
                            <label><?php echo esc_html($html_multi_field['label']); ?></label>
                          </div>

                          <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-40-percent">
                            <?php self::pn_customers_manager_input_display($html_multi_field, $pn_customers_manager_type, $pn_customers_manager_id, 1, $length_index); ?>
                          </div>
                      <?php endforeach ?>
                    </div>
                  <?php endforeach ?>
                <?php endif; ?>
              </div>
            <?php
            break;
        }
        ?>
      </div>
    <?php
  }

  public static function pn_customers_manager_sanitizer($value, $node = '', $type = '', $field_config = []) {
    // Use the new validation system
    $result = PN_CUSTOMERS_MANAGER_Validation::pn_customers_manager_validate_and_sanitize($value, $node, $type, $field_config);

    // If validation failed, return empty value and log the error
    if (is_wp_error($result)) {
        return '';
    }

    return $result;
  }

  /**
   * Scan published / draft / private pages looking for a specific shortcode or
   * Gutenberg block.
   *
   * @param string      $shortcode Shortcode tag (without brackets).
   * @param string|null $block     Optional block name (e.g. 'my-plugin/my-block').
   * @return int|false  Page ID on success, false when not found.
   */
  public static function pn_customers_manager_find_page_by_content($shortcode = null, $block = null) {
    $pages = get_posts([
      'post_type'   => 'page',
      'post_status' => ['publish', 'draft', 'private'],
      'numberposts' => -1,
      'fields'      => 'ids',
    ]);

    foreach ($pages as $page_id) {
      $content = get_post_field('post_content', $page_id);

      if (!empty($shortcode) && has_shortcode($content, $shortcode)) {
        return $page_id;
      }

      if ($block && strpos($content, '<!-- wp:' . $block) !== false) {
        return $page_id;
      }
    }

    return false;
  }

  /**
   * For every managed-page entry whose option is empty or points to a trashed
   * page, try to auto-detect the page by scanning site content.  Pages that are
   * found are saved into their option automatically.
   *
   * @param array $managed_pages Associative array keyed by option name.
   *   Each value must contain at least 'shortcode' (string) and may contain
   *   'block' (string|null) and 'label' (string).
   * @return array Subset of $managed_pages that could NOT be auto-detected.
   */
  public static function pn_customers_manager_auto_detect_pages($managed_pages) {
    $missing = [];

    foreach ($managed_pages as $option_key => $cfg) {
      $current = get_option($option_key);

      if ($current) {
        $page = get_post(intval($current));
        if ($page && $page->post_status !== 'trash') {
          continue;
        }
      }

      $block = isset($cfg['block']) ? $cfg['block'] : null;
      $found = self::pn_customers_manager_find_page_by_content($cfg['shortcode'], $block);

      if ($found) {
        update_option($option_key, $found);
      } else {
        $missing[$option_key] = $cfg;
      }
    }

    return $missing;
  }

  /**
   * Render an alert block for every managed page that has not been detected,
   * reusing the page_manager markup so the existing JS handlers work out of
   * the box.
   *
   * Usage from any plugin settings page:
   *   PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_page_manager_alerts($my_managed_pages);
   *
   * @param array $managed_pages Same format accepted by auto_detect_pages().
   */
  public static function pn_customers_manager_page_manager_alerts($managed_pages) {
    $missing = self::pn_customers_manager_auto_detect_pages($managed_pages);

    if (empty($missing)) {
      return;
    }
    ?>
    <div class="pn-customers-manager-options-fields pn-customers-manager-mb-30">
      <div class="pn-customers-manager-p-30">
        <p class="pn-customers-manager-mb-15">
          <i class="material-icons-outlined pn-customers-manager-vertical-align-middle">warning</i>
          <?php esc_html_e('The following plugin pages have not been detected. You can create them below or assign them manually in the Pages section.', 'pn-customers-manager'); ?>
        </p>
        <?php foreach ($missing as $option_key => $cfg):
          $label = isset($cfg['label']) ? $cfg['label'] : '';
        ?>
          <div class="pn-customers-manager-mb-15">
            <h4 class="pn-customers-manager-mb-5"><?php echo esc_html($label); ?></h4>
            <?php
            self::pn_customers_manager_input_builder([
              'id'          => $option_key,
              'input'       => 'page_manager',
              'label'       => $label,
              'shortcode'   => $cfg['shortcode'],
              'page_option' => $option_key,
            ], 'option');
            ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
  }
}
