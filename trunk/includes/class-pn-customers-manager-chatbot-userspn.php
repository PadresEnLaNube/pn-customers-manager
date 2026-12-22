<?php

/**
 * Chatbot <> UsersPN profile integration.
 *
 * Lets a chatbot node collect the profile fields defined in UsersPN
 * during the conversation and keep them in the user's profile:
 *
 * - Fields are read through UsersPN's own public sections API
 *   (userspn_get_profile_field_sections() /
 *   USERSPN_Functions_User::userspn_user_register_get_field_sections(),
 *   UsersPN 1.1.114+), which returns the profile sections in display
 *   order — the reserved "general" section first — with each field
 *   carrying its section id, label and order and its 'id' being the
 *   user meta key. Older UsersPN versions fall back to
 *   userspn_user_register_get_fields() and then to the raw
 *   "userspn_user_register_fields" option.
 * - Values are written with update_user_meta() under the exact meta
 *   key UsersPN's profile save derives for each field, sanitized with
 *   UsersPN's own sanitizer (USERSPN_Forms::userspn_sanitizer()) when
 *   it accepts the value. Nothing is stored in CRM tables or CRM
 *   options: after the conversation the data is visible in the
 *   UsersPN profile exactly as if the user had typed it there.
 * - Fields may carry a "section" (UsersPN profile sections); the
 *   section order and grouping are respected when asking and when
 *   the known data is injected into the chatbot system prompt.
 *
 * @since 1.2.265
 */
class PN_CUSTOMERS_MANAGER_Chatbot_UsersPN {

  /** Transient lifetime for the per-session collection state. */
  const STATE_TTL = 2 * HOUR_IN_SECONDS;

  /**
   * Whether UsersPN is installed and active.
   *
   * @return bool
   */
  public static function is_active() {
    if (!function_exists('is_plugin_active')) {
      include_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    if (function_exists('is_plugin_active') && is_plugin_active('userspn/userspn.php')) {
      return true;
    }

    // Fallback: the plugin is loaded even if the basename differs.
    return class_exists('USERSPN_Functions_User') && class_exists('USERSPN_Forms');
  }

  /**
   * Whether the integration is enabled for a chatbot node config.
   *
   * @param array $config Chatbot node config.
   * @return bool
   */
  public static function is_enabled_for($config) {
    return self::is_active() && !empty($config['cb_userspn_profile']);
  }

  /**
   * The meta key UsersPN uses for a field.
   *
   * Mirrors USERSPN_Functions_User::userspn_profile_save_fields():
   * the field id without a trailing "[]", passed through UsersPN's
   * own sanitizer (sanitize_key() as fallback).
   *
   * @param array $field Normalized field (needs "id").
   * @return string
   */
  public static function meta_key_for($field) {
    $id = isset($field['id']) ? (string) $field['id'] : '';
    $id = str_replace('[]', '', $id);

    if (class_exists('USERSPN_Forms') && method_exists('USERSPN_Forms', 'userspn_sanitizer')) {
      try {
        $key = USERSPN_Forms::userspn_sanitizer($id);
        if (is_string($key) && $key !== '') {
          return $key;
        }
      } catch (Throwable $e) {
        // A failure inside UsersPN must never break the CRM.
      }
    }

    return sanitize_key($id);
  }

  /**
   * Raw field entries with their section data, in profile order.
   *
   * Primary source: the UsersPN 1.1.114 sections API
   * (userspn_get_profile_field_sections() /
   * USERSPN_Functions_User::userspn_user_register_get_field_sections()),
   * which returns every section in display order (the reserved
   * "general" section first) with its fields; each field config
   * carries 'section' (section id), 'section_label' and
   * 'section_order', and its 'id' is the user meta key.
   *
   * Fallbacks for older UsersPN versions: the instance method
   * userspn_user_register_get_fields() (which also normalizes the
   * section keys when available), then the raw
   * "userspn_user_register_fields" option.
   *
   * Each entry: ['field' => array, 'section_id' => string,
   * 'section_label' => string, 'section_order' => int].
   *
   * @return array
   */
  private static function raw_fields_with_sections() {
    $entries = [];

    // ── UsersPN sections API (1.1.114+) ──
    // The call is wrapped defensively: in UsersPN 1.1.114 the
    // (static) sections API internally calls the non-static
    // userspn_user_register_get_fields() in a static context, which
    // throws an Error on PHP 8 ("Non-static method ... cannot be
    // called statically"). Any failure here must degrade to the
    // flat fallback below, never break the caller (e.g. the chatbot
    // node settings popup in the Funnel Builder).
    $sections = null;
    try {
      if (function_exists('userspn_get_profile_field_sections')) {
        $sections = userspn_get_profile_field_sections();
      } elseif (class_exists('USERSPN_Functions_User') && method_exists('USERSPN_Functions_User', 'userspn_user_register_get_field_sections')) {
        $sections = USERSPN_Functions_User::userspn_user_register_get_field_sections();
      }
    } catch (Throwable $e) {
      $sections = null;
    }

    if (is_array($sections) && !empty($sections)) {
      foreach ($sections as $section) {
        if (!is_array($section) || empty($section['fields']) || !is_array($section['fields'])) {
          continue;
        }
        $section_id    = isset($section['id']) ? (string) $section['id'] : 'general';
        $section_label = isset($section['label']) ? (string) $section['label'] : '';
        $section_order = isset($section['order']) ? (int) $section['order'] : 0;
        foreach ($section['fields'] as $field) {
          if (!is_array($field) || empty($field['id'])) {
            continue;
          }
          $entries[] = [
            'field'         => $field,
            'section_id'    => isset($field['section']) && (string) $field['section'] !== '' ? (string) $field['section'] : $section_id,
            'section_label' => isset($field['section_label']) && (string) $field['section_label'] !== '' ? (string) $field['section_label'] : $section_label,
            'section_order' => isset($field['section_order']) ? (int) $field['section_order'] : $section_order,
          ];
        }
      }
      return $entries;
    }

    // ── Fallback: flat field list ──
    $raw = [];

    if (class_exists('USERSPN_Functions_User') && method_exists('USERSPN_Functions_User', 'userspn_user_register_get_fields')) {
      try {
        $functions_user = new USERSPN_Functions_User();
        $raw = $functions_user->userspn_user_register_get_fields([]);
      } catch (Throwable $e) {
        $raw = [];
      }
    }

    if (!is_array($raw) || empty($raw)) {
      $raw = get_option('userspn_user_register_fields', []);
      if (!is_array($raw)) {
        $raw = [];
      }
      // The option only holds the custom fields; add the base name
      // fields the same way UsersPN does when its setting is on.
      if (get_option('userspn_user_name') === 'on') {
        $base = [
          'first_name' => [
            'id'       => 'first_name',
            'input'    => 'input',
            'type'     => 'text',
            'required' => (bool) get_option('userspn_user_name_compulsory'),
            'label'    => __('Name', 'pn-customers-manager'),
          ],
          'last_name'  => [
            'id'       => 'last_name',
            'input'    => 'input',
            'type'     => 'text',
            'required' => (bool) get_option('userspn_user_surname_compulsory'),
            'label'    => __('Surname', 'pn-customers-manager'),
          ],
        ];
        $raw = $base + $raw;
      }
    }

    // Older field lists may steer sections with marker entries
    // (input "section", section start/end) instead of per-field keys.
    $current_id    = 'general';
    $current_label = '';
    $current_order = 0;

    foreach ($raw as $field) {
      if (!is_array($field) || empty($field['id'])) {
        continue;
      }

      $input = isset($field['input']) ? (string) $field['input'] : 'input';

      if ($input === 'section') {
        if (isset($field['section']) && $field['section'] === 'start') {
          $current_id    = isset($field['id']) && (string) $field['id'] !== '' ? (string) $field['id'] : $current_id;
          $current_label = isset($field['label']) && $field['label'] !== ''
            ? (string) $field['label']
            : (isset($field['title']) ? (string) $field['title'] : '');
        } elseif (isset($field['section']) && $field['section'] === 'end') {
          $current_id    = 'general';
          $current_label = '';
        }
        continue;
      }

      $entries[] = [
        'field'         => $field,
        'section_id'    => isset($field['section']) && is_string($field['section']) && $field['section'] !== '' ? $field['section'] : $current_id,
        'section_label' => isset($field['section_label']) && (string) $field['section_label'] !== '' ? (string) $field['section_label'] : $current_label,
        'section_order' => isset($field['section_order']) ? (int) $field['section_order'] : $current_order,
      ];
    }

    return $entries;
  }

  /**
   * All collectable UsersPN profile fields, in profile order.
   *
   * Each item: id, meta_key, label, description ('' when the field
   * has none), input, type, required, multiple, options
   * (value => label), section (display label, '' when section
   * titles do not apply), section_id, section_order.
   *
   * Password, file/image, hidden and honeypot fields are excluded:
   * they cannot (or must not) be collected through a chat.
   *
   * Section titles follow the UsersPN rule: they are only used when
   * there is more than one section with fields, or the single
   * section is not the reserved "general" one.
   *
   * @return array
   */
  public static function get_profile_fields() {
    try {
      return self::build_profile_fields();
    } catch (Throwable $e) {
      // The integration must degrade to "no fields" instead of
      // breaking whatever screen asked (node popup, chat request).
      return [];
    }
  }

  /**
   * Worker for get_profile_fields(); may throw on a broken
   * UsersPN API, the public wrapper above contains the failure.
   *
   * @return array
   */
  private static function build_profile_fields() {
    $entries = self::raw_fields_with_sections();

    // Decide whether section titles apply, like UsersPN does.
    $group_ids = [];
    foreach ($entries as $entry) {
      $group_ids[$entry['section_id']] = true;
    }
    $show_titles = count($group_ids) > 1 || (count($group_ids) === 1 && !isset($group_ids['general']));

    $fields = [];

    foreach ($entries as $entry) {
      $raw_field = $entry['field'];
      $input     = isset($raw_field['input']) ? (string) $raw_field['input'] : 'input';
      $type      = isset($raw_field['type']) ? (string) $raw_field['type'] : 'text';

      // Never collect these through a chat conversation.
      if ($type === 'password' || $input === 'file' || $input === 'image' || $type === 'file' || $type === 'hidden' || $input === 'section') {
        continue;
      }
      if (strpos((string) $raw_field['id'], 'honeypot') !== false) {
        continue;
      }

      $label = isset($raw_field['label']) && trim((string) $raw_field['label']) !== ''
        ? trim((string) $raw_field['label'])
        : (string) $raw_field['id'];

      $options = [];
      if (!empty($raw_field['options']) && is_array($raw_field['options'])) {
        foreach ($raw_field['options'] as $opt_value => $opt_label) {
          if (is_array($opt_label)) {
            $opt_label = isset($opt_label['label']) ? $opt_label['label'] : (isset($opt_label['value']) ? $opt_label['value'] : '');
          }
          // Line-based option lists store the text as the value.
          if (is_int($opt_value)) {
            $options[(string) $opt_label] = (string) $opt_label;
          } else {
            $options[(string) $opt_value] = (string) $opt_label;
          }
        }
      }

      $field = [
        'id'            => (string) $raw_field['id'],
        'label'         => $label,
        'description'   => isset($raw_field['description']) ? trim((string) $raw_field['description']) : '',
        'input'         => $input,
        'type'          => $type,
        'required'      => !empty($raw_field['required']),
        'multiple'      => !empty($raw_field['multiple']),
        'options'       => $options,
        'section'       => $show_titles ? $entry['section_label'] : '',
        'section_id'    => $entry['section_id'],
        'section_order' => $entry['section_order'],
        'raw'           => $raw_field,
      ];
      $field['meta_key'] = self::meta_key_for($field);

      if ($field['meta_key'] === '') {
        continue;
      }

      $fields[] = $field;
    }

    return $fields;
  }

  /**
   * Fields taking part in a node's collection, per its config.
   *
   * Config "cb_userspn_fields" empty means every profile field.
   *
   * @param array $config Chatbot node config.
   * @return array
   */
  public static function participating_fields($config) {
    $fields = self::get_profile_fields();

    if (empty($config['cb_userspn_fields']) || !is_array($config['cb_userspn_fields'])) {
      return $fields;
    }

    $selected = array_map('strval', (array) $config['cb_userspn_fields']);

    return array_values(array_filter($fields, function ($field) use ($selected) {
      return in_array($field['id'], $selected, true);
    }));
  }

  /**
   * The stored profile value of a field for a user.
   *
   * UsersPN stores every profile field (including first/last name)
   * as user meta, but not always under the same key: field ids built
   * from labels with symbols or non-ASCII characters carry
   * percent-encoded sequences (e.g. "userspn_user_venus_%e2%99%80_diseno"),
   * and each save path derives its storage key with a different
   * sanitizer, so the same value can live under several key variants.
   * Reading therefore mirrors the fallback chain of UsersPN's own
   * profile popup reader (USERSPN_Forms::userspn_get_field_value(),
   * which is private static and cannot be called from here):
   *
   *   1. The field id verbatim (the UsersPN CSV importer and older
   *      saves write there).
   *   2. sanitize_key(field id) — the key the UsersPN AJAX profile
   *      save writes; for the field above that is
   *      "userspn_user_venus_e29980_diseno".
   *   3. This integration's own meta key (meta_key_for()) — where
   *      save_value() writes, and where wp-admin profile saves of
   *      these fields land too.
   *
   * A candidate only wins when it holds a non-empty value, exactly
   * like the popup reader; the popup-visible keys come first so the
   * chatbot sees the same value the profile popup shows. Writing is
   * unchanged: save_value() keeps using meta_key_for() only.
   *
   * @param int   $user_id User ID.
   * @param array $field   Normalized field.
   * @return mixed '' when empty.
   */
  public static function get_value($user_id, $field) {
    $keys = [];

    $id = isset($field['id']) ? (string) $field['id'] : '';
    $id = str_replace('[]', '', $id);
    if ($id !== '') {
      $keys[] = $id;

      $sanitized = sanitize_key($id);
      if ($sanitized !== '') {
        $keys[] = $sanitized;
      }
    }

    if (!empty($field['meta_key'])) {
      $keys[] = (string) $field['meta_key'];
    }

    foreach (array_unique($keys) as $key) {
      $value = get_user_meta($user_id, $key, true);
      if ($value !== '' && $value !== false && $value !== null && $value !== []) {
        return $value;
      }
    }

    return '';
  }

  /**
   * Whether a stored value counts as filled.
   *
   * @param mixed $value Stored value.
   * @return bool
   */
  private static function is_filled($value) {
    if (is_array($value)) {
      return !empty(array_filter($value, function ($v) {
        return $v !== '' && $v !== null;
      }));
    }
    return $value !== '' && $value !== null && $value !== false;
  }

  /**
   * Participating fields the user has not filled yet.
   *
   * @param int   $user_id User ID.
   * @param array $fields  Participating fields.
   * @param array $exclude Field ids to skip (session-skipped).
   * @return array
   */
  public static function missing_fields($user_id, $fields, $exclude = []) {
    $missing = [];
    foreach ($fields as $field) {
      if (in_array($field['id'], $exclude, true)) {
        continue;
      }
      if (!self::is_filled(self::get_value($user_id, $field))) {
        $missing[] = $field;
      }
    }
    return $missing;
  }

  /**
   * Known profile values grouped by section, for the system prompt.
   *
   * @param int   $user_id User ID.
   * @param array $fields  Participating fields.
   * @return array section => [ ['label' => ..., 'value' => ...], ... ]
   */
  public static function known_values($user_id, $fields) {
    $grouped = [];
    foreach ($fields as $field) {
      $value = self::get_value($user_id, $field);
      if (!self::is_filled($value)) {
        continue;
      }
      if (is_array($value)) {
        $labels = [];
        foreach ($value as $v) {
          $labels[] = isset($field['options'][(string) $v]) ? $field['options'][(string) $v] : (string) $v;
        }
        $value = implode(', ', $labels);
      } elseif (isset($field['options'][(string) $value])) {
        $value = $field['options'][(string) $value];
      }
      $section = $field['section'] !== '' ? $field['section'] : __('Profile', 'pn-customers-manager');
      $grouped[$section][] = [
        'label' => $field['label'],
        'value' => (string) $value,
      ];
    }
    return $grouped;
  }

  /**
   * Validate and sanitize a chat answer for a field.
   *
   * @param array  $field Normalized field.
   * @param string $raw   Raw answer typed in the chat.
   * @return array ['ok' => bool, 'value' => mixed, 'error' => string]
   */
  public static function sanitize_answer($field, $raw) {
    $raw = trim((string) $raw);

    if ($raw === '') {
      return ['ok' => false, 'value' => null, 'error' => __('Please provide a value.', 'pn-customers-manager')];
    }

    $input = $field['input'];
    $type  = $field['type'];

    // Multiple choice fields: comma separated answers.
    if ($input === 'select' && !empty($field['multiple']) && !empty($field['options'])) {
      $parts    = array_filter(array_map('trim', explode(',', $raw)));
      $resolved = [];
      foreach ($parts as $part) {
        $one = self::resolve_option($field['options'], $part);
        if ($one === null) {
          return [
            'ok'    => false,
            'value' => null,
            'error' => sprintf(
              /* translators: %s: comma separated list of valid options. */
              __('Please choose from: %s (separated by commas).', 'pn-customers-manager'),
              implode(', ', array_values($field['options']))
            ),
          ];
        }
        $resolved[] = $one;
      }
      return ['ok' => true, 'value' => array_values(array_unique($resolved)), 'error' => ''];
    }

    // Choice fields: resolve the answer against values and labels.
    if (($input === 'select' || $input === 'radio' || $input === 'checkbox' && !empty($field['options'])) && !empty($field['options'])) {
      $resolved = self::resolve_option($field['options'], $raw);
      if ($resolved === null) {
        return [
          'ok'    => false,
          'value' => null,
          'error' => sprintf(
            /* translators: %s: comma separated list of valid options. */
            __('Please choose one of: %s.', 'pn-customers-manager'),
            implode(', ', array_values($field['options']))
          ),
        ];
      }
      return ['ok' => true, 'value' => $resolved, 'error' => ''];
    }

    if ($input === 'checkbox' && $type === 'checkbox' && empty($field['options'])) {
      $yes = ['yes', 'y', 'true', 'on', '1', 'sí', 'si'];
      $no  = ['no', 'n', 'false', 'off', '0'];
      $low = function_exists('mb_strtolower') ? mb_strtolower($raw) : strtolower($raw);
      if (in_array($low, $yes, true)) {
        return ['ok' => true, 'value' => 'on', 'error' => ''];
      }
      if (in_array($low, $no, true)) {
        return ['ok' => true, 'value' => '', 'error' => ''];
      }
      return ['ok' => false, 'value' => null, 'error' => __('Please answer yes or no.', 'pn-customers-manager')];
    }

    switch ($type) {
      case 'email':
        $value = sanitize_email($raw);
        if (!is_email($value)) {
          return ['ok' => false, 'value' => null, 'error' => __('Please provide a valid email address.', 'pn-customers-manager')];
        }
        return ['ok' => true, 'value' => $value, 'error' => ''];

      case 'number':
      case 'range':
        if (!is_numeric(str_replace(',', '.', $raw))) {
          return ['ok' => false, 'value' => null, 'error' => __('Please provide a number.', 'pn-customers-manager')];
        }
        $num = str_replace(',', '.', $raw);
        return ['ok' => true, 'value' => $num + 0 == (int) ($num + 0) ? (string) (int) ($num + 0) : (string) ($num + 0), 'error' => ''];

      case 'date':
        $ts = strtotime($raw);
        if ($ts === false) {
          return ['ok' => false, 'value' => null, 'error' => __('Please provide a valid date (YYYY-MM-DD).', 'pn-customers-manager')];
        }
        return ['ok' => true, 'value' => gmdate('Y-m-d', $ts), 'error' => ''];

      case 'url':
        $value = esc_url_raw($raw);
        if ($value === '') {
          return ['ok' => false, 'value' => null, 'error' => __('Please provide a valid URL.', 'pn-customers-manager')];
        }
        return ['ok' => true, 'value' => $value, 'error' => ''];

      case 'tel':
        return ['ok' => true, 'value' => sanitize_text_field($raw), 'error' => ''];

      default:
        if ($input === 'textarea' || $type === 'textarea') {
          return ['ok' => true, 'value' => sanitize_textarea_field($raw), 'error' => ''];
        }
        return ['ok' => true, 'value' => sanitize_text_field($raw), 'error' => ''];
    }
  }

  /**
   * Whether a field is a choice field with a fixed option list.
   *
   * @param array $field Normalized field.
   * @return bool
   */
  public static function is_choice_field($field) {
    return !empty($field['options']) && isset($field['input'])
      && in_array($field['input'], ['select', 'radio', 'checkbox'], true);
  }

  /**
   * Normalize a text for option matching: lowercase, strip accents,
   * drop punctuation and collapse whitespace, so "Generador",
   * "generador" and "¡Generador!" all compare the same.
   *
   * @param string $text Text to normalize.
   * @return string
   */
  private static function normalize_for_match($text) {
    $text = (string) $text;

    if (function_exists('remove_accents')) {
      $text = remove_accents($text);
    } else {
      $text = strtr($text, [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'Á' => 'A', 'À' => 'A', 'Ä' => 'A', 'Â' => 'A',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'É' => 'E', 'È' => 'E', 'Ë' => 'E', 'Ê' => 'E',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'Í' => 'I', 'Ì' => 'I', 'Ï' => 'I', 'Î' => 'I',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'Ó' => 'O', 'Ò' => 'O', 'Ö' => 'O', 'Ô' => 'O',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'Ú' => 'U', 'Ù' => 'U', 'Ü' => 'U', 'Û' => 'U',
        'ñ' => 'n', 'Ñ' => 'N', 'ç' => 'c', 'Ç' => 'C',
      ]);
    }

    $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);
    $text = preg_replace('/\s+/u', ' ', (string) $text);

    return trim((string) $text);
  }

  /**
   * Match a free-text answer to an option value.
   *
   * First pass: exact match (after normalization) against the option
   * values and labels. Second pass: containment — the answer mentions
   * one option ("I am a Generator, I think") or is a shortened form
   * of it; the longest matching form wins, so "Generador
   * Manifestante" beats "Generador" when both are contained in the
   * answer, and a tie between different options is ambiguous and
   * returns null.
   *
   * @param array  $options value => label.
   * @param string $raw     Answer.
   * @return string|null Option value or null when there is no match.
   */
  public static function resolve_option($options, $raw) {
    $needle = self::normalize_for_match($raw);
    if ($needle === '') {
      return null;
    }

    $candidates = [];
    foreach ($options as $value => $label) {
      $forms = array_values(array_unique(array_filter([
        self::normalize_for_match($value),
        self::normalize_for_match($label),
      ])));
      if (!empty($forms)) {
        $candidates[] = ['value' => (string) $value, 'forms' => $forms];
      }
    }

    // Exact match against a value or a label.
    foreach ($candidates as $candidate) {
      if (in_array($needle, $candidate['forms'], true)) {
        return $candidate['value'];
      }
    }

    // Containment match; the longest matching form wins.
    $best     = null;
    $best_len = -1;
    $tied     = false;
    foreach ($candidates as $candidate) {
      foreach ($candidate['forms'] as $form) {
        $len = -1;
        if (strpos($needle, $form) !== false) {
          $len = function_exists('mb_strlen') ? mb_strlen($form, 'UTF-8') : strlen($form);
        } elseif ((function_exists('mb_strlen') ? mb_strlen($needle, 'UTF-8') : strlen($needle)) >= 3 && strpos($form, $needle) !== false) {
          $len = function_exists('mb_strlen') ? mb_strlen($needle, 'UTF-8') : strlen($needle);
        }
        if ($len > $best_len) {
          $best     = $candidate['value'];
          $best_len = $len;
          $tied     = false;
        } elseif ($len === $best_len && $len >= 0 && $best !== $candidate['value']) {
          $tied = true;
        }
      }
    }

    if ($best !== null && !$tied) {
      return $best;
    }

    return null;
  }

  /**
   * Save an answer into the user's UsersPN profile.
   *
   * Writes the user meta with the exact key and sanitization route
   * UsersPN's own profile save uses, so the value shows up in the
   * UsersPN profile as if the user had filled it in there.
   *
   * @param int   $user_id User ID.
   * @param array $field   Normalized field.
   * @param mixed $value   Sanitized value from sanitize_answer().
   * @return bool
   */
  public static function save_value($user_id, $field, $value) {
    // Prefer UsersPN's own sanitizer for the final value, like its
    // profile save does; keep our sanitized value when UsersPN's
    // validator rejects a value it would store differently (e.g.
    // line-based select options).
    if (class_exists('USERSPN_Forms') && method_exists('USERSPN_Forms', 'userspn_sanitizer') && !is_array($value)) {
      try {
        $userspn_value = USERSPN_Forms::userspn_sanitizer($value, $field['input'], $field['type'], isset($field['raw']) ? $field['raw'] : []);
        if (is_string($userspn_value) && $userspn_value !== '') {
          $value = $userspn_value;
        }
      } catch (Throwable $e) {
        // Keep our own sanitized value when UsersPN fails.
      }
    }

    $same_value = static function ($a, $b) {
      return (is_array($a) || is_array($b)) ? ($a == $b) : ((string) $a === (string) $b);
    };

    // update_user_meta() returns false when the new value is identical
    // to the one already stored ("no change"), and that is not a
    // storage error: the answer is already in the profile, so it
    // counts as saved instead of making the chatbot apologize for a
    // failure that never happened.
    $current = get_user_meta($user_id, $field['meta_key'], true);
    if ($same_value($current, $value)) {
      return true;
    }

    $saved = update_user_meta($user_id, $field['meta_key'], $value);

    if ($saved === false) {
      // Only trust the failure if the stored value really differs
      // from the one that had to be saved.
      $saved = $same_value(get_user_meta($user_id, $field['meta_key'], true), $value);
    }

    if ($saved) {
      /**
       * Fires after a chatbot answer is stored in a UsersPN profile field.
       *
       * @param int    $user_id User ID.
       * @param string $field_id UsersPN field id.
       * @param string $meta_key User meta key written.
       * @param mixed  $value    Stored value.
       */
      do_action('pn_customers_manager_chatbot_userspn_saved', $user_id, $field['id'], $field['meta_key'], $value);
    }

    return $saved;
  }

  /* ── Collection state (per user, node and chat session) ─────── */

  private static function state_key($user_id, $funnel_id, $node_id, $session_id) {
    return 'pn_cm_cbupn_' . md5($user_id . '|' . $funnel_id . '|' . $node_id . '|' . $session_id);
  }

  /**
   * @return array ['pending' => string, 'done' => bool, 'skipped' => string[],
   *                'attempts' => int] "attempts" counts the exchanges spent on
   *                the pending field without a valid answer (anti-loop guard).
   */
  public static function get_state($user_id, $funnel_id, $node_id, $session_id) {
    if ($session_id === '') {
      return ['pending' => '', 'done' => false, 'skipped' => [], 'attempts' => 0];
    }
    $state = get_transient(self::state_key($user_id, $funnel_id, $node_id, $session_id));
    if (!is_array($state)) {
      return ['pending' => '', 'done' => false, 'skipped' => [], 'attempts' => 0];
    }
    return [
      'pending'  => isset($state['pending']) ? (string) $state['pending'] : '',
      'done'     => !empty($state['done']),
      'skipped'  => isset($state['skipped']) && is_array($state['skipped']) ? array_map('strval', $state['skipped']) : [],
      'attempts' => isset($state['attempts']) ? max(0, (int) $state['attempts']) : 0,
    ];
  }

  public static function set_state($user_id, $funnel_id, $node_id, $session_id, $state) {
    if ($session_id === '') {
      return;
    }
    set_transient(self::state_key($user_id, $funnel_id, $node_id, $session_id), $state, self::STATE_TTL);
  }

  public static function clear_state($user_id, $funnel_id, $node_id, $session_id) {
    if ($session_id === '') {
      return;
    }
    delete_transient(self::state_key($user_id, $funnel_id, $node_id, $session_id));
  }

  /**
   * Whether the message means "skip this question".
   *
   * @param string $message User message.
   * @return bool
   */
  public static function is_skip_message($message) {
    $low = function_exists('mb_strtolower') ? mb_strtolower(trim((string) $message)) : strtolower(trim((string) $message));
    $words = ['skip', 'skip it', 'pass', 'next', 'saltar', 'omitir', 'pasar', 'siguiente', 'prefiero no decirlo', 'prefiero no contestar'];
    return in_array($low, $words, true);
  }

  /**
   * Whether the message says "I don't know" (Spanish or English).
   *
   * Such an answer must never be stored as the value of a field —
   * in a free-text field it would otherwise be saved verbatim. The
   * collection flow treats it like a skip, with a friendlier note.
   *
   * Matching runs on the normalized text (lowercase, no accents,
   * no punctuation) and is deliberately conservative: the whole
   * message must be a "don't know" phrase, start with one, or
   * contain one of a few very specific longer phrases, so a real
   * answer that merely mentions not knowing something else is not
   * swallowed.
   *
   * @param string $message User message.
   * @return bool
   */
  public static function is_dont_know_message($message) {
    $text = self::normalize_for_match($message);
    if ($text === '') {
      return false;
    }

    // The whole message is a "don't know" phrase.
    $exact = [
      'no lo se', 'no se', 'nose', 'ni idea', 'no tengo idea', 'no tengo ni idea',
      'desconozco', 'no lo tengo', 'no lo se todavia', 'aun no lo se', 'todavia no lo se',
      'no estoy seguro', 'no estoy segura', 'no estoy seguro de eso', 'no estoy segura de eso',
      'no me acuerdo', 'no recuerdo', 'no lo recuerdo', 'no se cual', 'no se cual es',
      'no se que poner', 'no se que responder', 'no se que contestar',
      'no se como responder', 'no se como contestar',
      'no tengo el dato', 'no tengo ese dato', 'no lo conozco', 'no conozco eso',
      'ni lo se', 'yo no lo se', 'pues no lo se', 'es que no lo se', 'no lo tengo claro',
      'i don t know', 'i dont know', 'dont know', 'do not know',
      'no idea', 'i have no idea', 'not sure', 'i am not sure', 'i m not sure', 'im not sure',
      'no clue', 'i have no clue', 'dunno', 'idk',
    ];
    if (in_array($text, $exact, true)) {
      return true;
    }

    // The message starts by saying it ("es que no sé cuál es ese centro").
    $starts = [
      'no lo se', 'es que no se', 'es que no lo se', 'no se cual', 'no se que ',
      'no tengo idea', 'no tengo ni idea', 'ni idea', 'no me acuerdo', 'no recuerdo',
      'no estoy segur', 'i don t know', 'i have no idea',
    ];
    foreach ($starts as $phrase) {
      if (strpos($text, $phrase) === 0) {
        return true;
      }
    }

    // A few very specific phrases anywhere in the message.
    $contains = [
      'no se cual es', 'no se que poner', 'no se que responder', 'no se que contestar',
      'no tengo ni idea', 'i don t know',
    ];
    foreach ($contains as $phrase) {
      if (strpos($text, $phrase) !== false) {
        return true;
      }
    }

    return false;
  }

  /**
   * Broad "I don't know" detection for the collection step only.
   *
   * Inside userspn_collection_step() the visitor is answering one
   * specific pending field, so the context disambiguates: it is
   * enough for the message to CONTAIN one of these stems anywhere
   * ("Es que no sé cuál es ese centro" contains "no se") for the
   * answer to count as "I don't know" for that field. This is
   * deliberately broader than is_dont_know_message(), whose
   * conservative whole-message/start matching stays in place for
   * any use outside the guided collection, where a real answer
   * could merely mention not knowing something else.
   *
   * A match is never stored as a field value: the step treats it
   * as a friendly skip of the pending field.
   *
   * @param string $message User message.
   * @return bool
   */
  public static function is_dont_know_in_collection($message) {
    $text = self::normalize_for_match($message);
    if ($text === '') {
      return false;
    }

    $stems = [
      'no se', 'no lo se', 'ni idea', 'no tengo idea', 'no tengo ni idea',
      'desconozco', 'no estoy segur', 'no lo tengo claro', 'no me acuerdo', 'no recuerdo',
      'don t know', 'do not know', 'no idea', 'not sure',
    ];
    foreach ($stems as $stem) {
      if (strpos($text, $stem) !== false) {
        return true;
      }
    }

    return false;
  }

  /**
   * Whether the message is a question rather than an answer.
   *
   * True when the message ends with a question mark or starts with
   * an interrogative word (Spanish or English). While a field is
   * being collected, a question must be answered with a short
   * explanation — never stored as the field value and never met
   * with the bare "please choose one of" error.
   *
   * @param string $message User message.
   * @return bool
   */
  public static function is_question_message($message) {
    $raw = trim((string) $message);
    if ($raw === '') {
      return false;
    }

    // Ends with a question mark (the opening "¿" is optional in Spanish).
    if (preg_match('/[?\x{FF1F}]\s*$/u', $raw)) {
      return true;
    }

    $text = self::normalize_for_match($raw);
    if ($text === '') {
      return false;
    }

    $starters = [
      'que', 'cual', 'cuales', 'como', 'donde', 'cuando', 'quien', 'quienes',
      'cuanto', 'cuanta', 'cuantos', 'cuantas', 'por que', 'para que',
      'what', 'which', 'how', 'where', 'when', 'who', 'whom', 'why',
    ];
    foreach ($starters as $starter) {
      if ($text === $starter || strpos($text, $starter . ' ') === 0) {
        return true;
      }
    }

    return false;
  }

  /**
   * The question the bot asks for a field.
   *
   * @param array $field           Normalized field.
   * @param bool  $section_changed Whether this field opens a new section.
   * @return string
   */
  public static function question_for($field, $section_changed = false) {
    $question = '';

    if ($section_changed && $field['section'] !== '') {
      $question .= $field['section'] . "\n\n";
    }

    $question .= sprintf(
      /* translators: %s: profile field label. */
      __('What is your %s?', 'pn-customers-manager'),
      $field['label']
    );

    if (!empty($field['options'])) {
      $question .= "\n" . sprintf(
        /* translators: %s: comma separated list of valid options. */
        __('Options: %s.', 'pn-customers-manager'),
        implode(', ', array_values($field['options']))
      );
      if (!empty($field['multiple'])) {
        $question .= ' ' . __('You can choose more than one, separated by commas.', 'pn-customers-manager');
      }
    } elseif ($field['type'] === 'date') {
      $question .= ' ' . __('(Format: YYYY-MM-DD)', 'pn-customers-manager');
    }

    if (empty($field['required'])) {
      $question .= "\n" . __('You can type "skip" if you prefer not to answer.', 'pn-customers-manager');
    }

    return $question;
  }

  /**
   * System prompt block with the known profile data.
   *
   * @param int   $user_id User ID.
   * @param array $fields  Participating fields.
   * @return string Empty when there is nothing to inject.
   */
  public static function context_block($user_id, $fields) {
    $known = self::known_values($user_id, $fields);
    $missing = self::missing_fields($user_id, $fields);

    if (empty($known) && empty($missing)) {
      return '';
    }

    $lines = [];
    $lines[] = 'USER PROFILE DATA (from the user account profile managed by UsersPN):';

    if (!empty($known)) {
      $lines[] = 'Already known about this user — use it to personalize your answers and NEVER ask for it again:';
      foreach ($known as $section => $items) {
        $lines[] = '[' . $section . ']';
        foreach ($items as $item) {
          $lines[] = '- ' . $item['label'] . ': ' . $item['value'];
        }
      }
    }

    if (!empty($missing)) {
      $labels = [];
      foreach ($missing as $field) {
        $labels[] = $field['label'] . ' (field_id: ' . $field['id'] . ')';
      }
      $lines[] = 'Profile fields still empty: ' . implode(', ', $labels) . '.';
    }

    $lines[] = 'If the user tells you a value for any profile field (new or changed), call the update_user_profile tool to save it to their profile before confirming the change. Never say you saved something without calling the tool.';

    return implode("\n", $lines);
  }

  /**
   * OpenAI-style tool definition for profile updates.
   *
   * @param array $fields Participating fields.
   * @return array One tool definition (list with one item).
   */
  public static function tool_definition($fields) {
    $ids = [];
    $desc = [];
    foreach ($fields as $field) {
      $ids[] = $field['id'];
      $desc[] = $field['id'] . ' = ' . $field['label'];
    }

    return [
      [
        'type'     => 'function',
        'function' => [
          'name'        => 'update_user_profile',
          'description' => 'Save a value the user provided for one of their account profile fields (UsersPN), so it is stored in their profile and remembered in future conversations. Profile fields: ' . implode('; ', $desc) . '.',
          'parameters'  => [
            'type'       => 'object',
            'properties' => [
              'field_id' => [
                'type'        => 'string',
                'enum'        => $ids,
                'description' => 'The profile field to update.',
              ],
              'value'    => [
                'type'        => 'string',
                'description' => 'The value the user provided for that field.',
              ],
            ],
            'required' => ['field_id', 'value'],
          ],
        ],
      ],
    ];
  }

  /**
   * Execute an update_user_profile tool call.
   *
   * @param int   $user_id User ID.
   * @param array $fields  Participating fields.
   * @param array $args    Tool arguments (field_id, value).
   * @return string Result message for the model.
   */
  public static function execute_tool($user_id, $fields, $args) {
    if (!$user_id) {
      return 'The visitor is not logged in, so the value could not be saved to a profile.';
    }

    $field_id = isset($args['field_id']) ? (string) $args['field_id'] : '';
    $value    = isset($args['value']) ? (string) $args['value'] : '';

    foreach ($fields as $field) {
      if ($field['id'] !== $field_id) {
        continue;
      }
      $check = self::sanitize_answer($field, $value);
      if (!$check['ok']) {
        return 'The value was not saved: ' . $check['error'];
      }
      if (self::save_value($user_id, $field, $check['value'])) {
        return 'Saved: ' . $field['label'] . ' is now stored in the user profile.';
      }
      return 'The value could not be saved due to a storage error.';
    }

    return 'Unknown profile field; nothing was saved.';
  }
}
