<?php
/**
 * Shared post-submission side effects for the public forms.
 *
 * Both the contact form and the funnel form call
 * PN_CUSTOMERS_MANAGER_Form_Submissions::process() after a submission
 * has been accepted (stored and not flagged as spam). It:
 *
 * - Creates or updates the CRM client for the sender email
 *   (PN_CUSTOMERS_MANAGER_Clients::create_or_update_client_from_submission()),
 *   so "Client created" automations fire only for genuinely new clients.
 * - Applies the per-form ActiveCampaign tag when one is configured and
 *   the official ActiveCampaign plugin is connected (see
 *   apply_activecampaign_tag() for the exact limits).
 * - Fires the documented public action
 *   'pn_customers_manager_form_submitted' so site code can hook any
 *   other post-submission integration.
 *
 * @since   1.2.263
 * @package pn-customers-manager
 */

class PN_CUSTOMERS_MANAGER_Form_Submissions {

  /**
   * Run every post-submission side effect for an accepted submission.
   *
   * Failures here never fail the submission itself: the message has
   * already been stored and the visitor must see the normal success
   * response, so every step is isolated in its own try/catch.
   *
   * @param array $args {
   *   @type string $form_type          'contact' or 'funnel'.
   *   @type string $email              Sender email (already validated).
   *   @type string $name               Sender full name, when known.
   *   @type array  $fields             Submitted data as id => value pairs.
   *   @type string $activecampaign_tag Optional ActiveCampaign tag name.
   *   @type string $source             Client source label stored on new clients.
   *   @type int    $funnel_id          Funnel post ID (funnel forms only).
   *   @type string $node_id            Funnel node ID (funnel forms only).
   *   @type string $source_url         Page the form was submitted from.
   * }
   * @return array{client_id:int, client_created:bool, activecampaign_applied:bool}
   */
  public static function process($args) {
    $result = [
      'client_id'              => 0,
      'client_created'         => false,
      'activecampaign_applied' => false,
    ];

    $email = isset($args['email']) ? sanitize_email($args['email']) : '';
    $name  = isset($args['name']) ? sanitize_text_field($args['name']) : '';
    $tag   = isset($args['activecampaign_tag']) ? sanitize_text_field($args['activecampaign_tag']) : '';

    if ($email !== '' && is_email($email)) {
      try {
        $client = PN_CUSTOMERS_MANAGER_Clients::create_or_update_client_from_submission(
          $email,
          $name,
          isset($args['fields']) && is_array($args['fields']) ? $args['fields'] : [],
          isset($args['source']) ? (string) $args['source'] : 'form'
        );
        if (is_array($client)) {
          $result['client_id']      = (int) $client['user_id'];
          $result['client_created'] = !empty($client['created']);
        }
      } catch (\Throwable $e) {
        // Never let CRM bookkeeping break a public form submission.
      }

      if ($tag !== '') {
        try {
          $result['activecampaign_applied'] = self::apply_activecampaign_tag($tag, $email, $name);
        } catch (\Throwable $e) {
          $result['activecampaign_applied'] = false;
        }
      }
    }

    /**
     * Fires after a public form submission has been accepted and the
     * CRM client / ActiveCampaign side effects have run.
     *
     * Other plugins (or a site's own code) can use this action to apply
     * an ActiveCampaign tag through a different integration, push the
     * lead to another service, or log the submission.
     *
     * @since 1.2.263
     *
     * @param array $context {
     *   @type string $form_type              'contact' or 'funnel'.
     *   @type string $email                  Sender email.
     *   @type string $name                   Sender full name, when known.
     *   @type array  $fields                 Submitted data as id => value pairs.
     *   @type int    $client_id              CRM client (WP user) ID, 0 when none was created.
     *   @type bool   $client_created         True only when this submission created the client.
     *   @type string $activecampaign_tag     Configured ActiveCampaign tag, '' when none.
     *   @type bool   $activecampaign_applied True when the tag was applied by this plugin.
     *   @type int    $funnel_id              Funnel post ID (funnel forms only).
     *   @type string $node_id                Funnel node ID (funnel forms only).
     *   @type string $source_url             Page the form was submitted from.
     * }
     */
    do_action('pn_customers_manager_form_submitted', [
      'form_type'              => isset($args['form_type']) ? (string) $args['form_type'] : '',
      'email'                  => $email,
      'name'                   => $name,
      'fields'                 => isset($args['fields']) && is_array($args['fields']) ? $args['fields'] : [],
      'client_id'              => $result['client_id'],
      'client_created'         => $result['client_created'],
      'activecampaign_tag'     => $tag,
      'activecampaign_applied' => $result['activecampaign_applied'],
      'funnel_id'              => isset($args['funnel_id']) ? absint($args['funnel_id']) : 0,
      'node_id'                => isset($args['node_id']) ? (string) $args['node_id'] : '',
      'source_url'             => isset($args['source_url']) ? (string) $args['source_url'] : '',
    ]);

    return $result;
  }

  /**
   * Apply an ActiveCampaign tag to a contact, best effort.
   *
   * The official ActiveCampaign WordPress plugin stores its API
   * credentials in the 'settings_activecampaign' option but exposes no
   * public PHP API for tagging a contact, so this talks to the
   * ActiveCampaign API v3 directly with those stored credentials:
   * resolve (or create) the contact by email, resolve the tag by name
   * and attach it. When the plugin is not installed/connected, or any
   * API step fails, it returns false and the caller still fires the
   * 'pn_customers_manager_form_submitted' action, which is the
   * documented hook for sites that integrate ActiveCampaign another way.
   *
   * @param string $tag   Tag name to apply.
   * @param string $email Contact email.
   * @param string $name  Contact full name, used only when creating it.
   * @return bool True when the tag was applied.
   */
  public static function apply_activecampaign_tag($tag, $email, $name = '') {
    $tag   = sanitize_text_field((string) $tag);
    $email = sanitize_email((string) $email);
    if ($tag === '' || $email === '' || !is_email($email)) {
      return false;
    }

    if (!function_exists('is_plugin_active')) {
      require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    if (!is_plugin_active('activecampaign-subscribe-forms/activecampaign.php')) {
      return false;
    }

    $settings = get_option('settings_activecampaign');
    $api_url  = is_array($settings) && !empty($settings['api_url']) ? untrailingslashit(esc_url_raw($settings['api_url'])) : '';
    $api_key  = is_array($settings) && !empty($settings['api_key']) ? trim((string) $settings['api_key']) : '';
    if ($api_url === '' || $api_key === '') {
      return false;
    }

    $headers = [
      'Api-Token'    => $api_key,
      'Content-Type' => 'application/json',
    ];

    // 1. Resolve the contact by email; create it when missing.
    $contact_id = 0;
    $response   = wp_remote_get(
      add_query_arg('email', $email, $api_url . '/api/3/contacts'),
      ['headers' => $headers, 'timeout' => 10]
    );
    if (!is_wp_error($response)) {
      $body = json_decode(wp_remote_retrieve_body($response), true);
      if (!empty($body['contacts'][0]['id'])) {
        $contact_id = (int) $body['contacts'][0]['id'];
      }
    }

    if (!$contact_id) {
      $first_name = $name;
      $last_name  = '';
      if (strpos($name, ' ') !== false) {
        $parts      = explode(' ', $name, 2);
        $first_name = $parts[0];
        $last_name  = $parts[1];
      }
      $response = wp_remote_post(
        $api_url . '/api/3/contacts',
        [
          'headers' => $headers,
          'timeout' => 10,
          'body'    => wp_json_encode([
            'contact' => [
              'email'     => $email,
              'firstName' => $first_name,
              'lastName'  => $last_name,
              'status'    => 1,
            ],
          ]),
        ]
      );
      if (is_wp_error($response)) {
        return false;
      }
      $body = json_decode(wp_remote_retrieve_body($response), true);
      if (!empty($body['contact']['id'])) {
        $contact_id = (int) $body['contact']['id'];
      }
    }

    if (!$contact_id) {
      return false;
    }

    // 2. Resolve the tag by name.
    $tag_id   = 0;
    $response = wp_remote_get(
      add_query_arg('search', $tag, $api_url . '/api/3/tags'),
      ['headers' => $headers, 'timeout' => 10]
    );
    if (is_wp_error($response)) {
      return false;
    }
    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (!empty($body['tags']) && is_array($body['tags'])) {
      foreach ($body['tags'] as $ac_tag) {
        if (isset($ac_tag['tag']) && strcasecmp((string) $ac_tag['tag'], $tag) === 0) {
          $tag_id = (int) $ac_tag['id'];
          break;
        }
      }
    }

    if (!$tag_id) {
      return false;
    }

    // 3. Attach the tag to the contact.
    $response = wp_remote_post(
      $api_url . '/api/3/contactTags',
      [
        'headers' => $headers,
        'timeout' => 10,
        'body'    => wp_json_encode([
          'contactTag' => [
            'contact' => $contact_id,
            'tag'     => $tag_id,
          ],
        ]),
      ]
    );
    if (is_wp_error($response)) {
      return false;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    return $code >= 200 && $code < 300;
  }

  /**
   * Register a one-shot Reply-To for the next PHPMailer send.
   *
   * wp_mail() callers can pass a Reply-To header, but MailPN's
   * MAILPN_Mailing::mailpn_sender() accepts no headers, so both public
   * forms set the reply address through the public 'phpmailer_init'
   * hook instead, which covers both sending paths. The returned
   * callback must be passed to remove_reply_to() right after sending.
   *
   * @param string $email Reply-To email (already validated).
   * @param string $name  Reply-To display name.
   * @return callable|null The registered callback, or null when skipped.
   */
  public static function add_reply_to_once($email, $name = '') {
    $email = sanitize_email((string) $email);
    if ($email === '' || !is_email($email)) {
      return null;
    }
    $name = sanitize_text_field((string) $name);

    $callback = static function ($phpmailer) use ($email, $name) {
      if (is_object($phpmailer) && method_exists($phpmailer, 'addReplyTo')) {
        $phpmailer->addReplyTo($email, $name);
      }
    };

    add_action('phpmailer_init', $callback);
    return $callback;
  }

  /**
   * Remove a callback previously returned by add_reply_to_once().
   *
   * @param callable|null $callback
   */
  public static function remove_reply_to($callback) {
    if ($callback) {
      remove_action('phpmailer_init', $callback);
    }
  }
}
