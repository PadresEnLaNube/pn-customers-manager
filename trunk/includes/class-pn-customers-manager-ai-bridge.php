<?php
/**
 * Suite AI bridge.
 *
 * Thin, stable public API so other plugins of the PN suite (e.g. PN
 * Learning Manager, for its course assistant) can request AI services
 * from this plugin without touching its internals: chat completions,
 * OpenAI embeddings and audio transcription. Provider keys stay in this
 * plugin's settings; nothing is copied to the calling plugin.
 *
 * Every method is static, never throws and reports failures as WP_Error
 * so callers can degrade gracefully. Callers should still guard with
 * class_exists('PN_CUSTOMERS_MANAGER_AI_Bridge').
 *
 * @since   1.2.298
 * @package pn-customers-manager
 */

class PN_CUSTOMERS_MANAGER_AI_Bridge {

  /** OpenAI embeddings endpoint and model (the only configured provider with embeddings). */
  const EMBEDDINGS_URL   = 'https://api.openai.com/v1/embeddings'; // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration
  const EMBEDDINGS_MODEL = 'text-embedding-3-small';

  /** Max texts per embeddings request. */
  const EMBEDDINGS_BATCH = 100;

  /** Deepgram pre-recorded endpoint, with paragraph/utterance segments enabled. */
  const DEEPGRAM_URL = 'https://api.deepgram.com/v1/listen?model=nova-2&smart_format=true&paragraphs=true&utterances=true';

  /**
   * Whether at least one chat provider has an API key configured.
   *
   * @return bool
   */
  public static function is_available() {
    if (!class_exists('PN_CUSTOMERS_MANAGER_WhatsApp_AI')) {
      return false;
    }

    $providers = PN_CUSTOMERS_MANAGER_WhatsApp_AI::get_ai_providers();
    if (!is_array($providers)) {
      return false;
    }

    foreach ($providers as $provider) {
      if (!empty($provider['key_option']) && trim((string) get_option($provider['key_option'], '')) !== '') {
        return true;
      }
    }

    return false;
  }

  /**
   * Run a chat completion through the provider configured for the model.
   *
   * Delegates to PN_CUSTOMERS_MANAGER_Chatbot::call_ai(), which resolves
   * the provider with PN_CUSTOMERS_MANAGER_WhatsApp_AI::resolve_provider_for_model(),
   * reads the key from the provider's key_option and POSTs to the
   * provider endpoint.
   *
   * @param array  $messages    OpenAI-style messages ([['role' => ..., 'content' => ...], ...]).
   * @param string $model       Model identifier.
   * @param float  $temperature Temperature.
   * @param int    $max_tokens  Max response tokens.
   * @return string|WP_Error Assistant reply text, or WP_Error on failure.
   */
  public static function chat($messages, $model = 'gpt-4o-mini', $temperature = 0.3, $max_tokens = 900) {
    if (!is_array($messages) || empty($messages)) {
      return new WP_Error('pn_cm_ai_bridge_invalid_messages', __('A non-empty messages array is required.', 'pn-customers-manager'));
    }

    if (!class_exists('PN_CUSTOMERS_MANAGER_Chatbot')) {
      return new WP_Error('pn_cm_ai_bridge_unavailable', __('The CRM chatbot engine is not available.', 'pn-customers-manager'));
    }

    $model = is_string($model) && $model !== '' ? $model : 'gpt-4o-mini';

    $result = PN_CUSTOMERS_MANAGER_Chatbot::call_ai($messages, $model, (float) $temperature, (int) $max_tokens);

    if (is_array($result)) {
      // call_ai() only returns an array for tool calls; the bridge sends
      // no tools, so this is not an expected plain-chat response.
      return new WP_Error('pn_cm_ai_bridge_tool_calls', __('The AI provider returned tool calls instead of a text reply.', 'pn-customers-manager'));
    }

    if (!is_string($result) || trim($result) === '') {
      return new WP_Error('pn_cm_ai_bridge_chat_failed', __('The AI provider did not return a reply. Check that an API key is configured for the model provider.', 'pn-customers-manager'));
    }

    return $result;
  }

  /**
   * Resolve the OpenAI API key used for embeddings.
   *
   * First non-empty value of the WhatsApp OpenAI key option, then the
   * generic OpenAI key option (same precedence as the rest of the plugin).
   *
   * @return string API key, or '' when none is configured.
   */
  private static function openai_api_key() {
    foreach (['pn_customers_manager_whatsapp_openai_key', 'pn_customers_manager_openai_api_key'] as $option) {
      $key = trim((string) get_option($option, ''));
      if ($key !== '') {
        return $key;
      }
    }

    return '';
  }

  /**
   * Create embeddings for a list of texts with OpenAI text-embedding-3-small.
   *
   * Texts are sent in batches of up to 100; the returned vectors keep
   * the input order.
   *
   * @param array $texts List of strings.
   * @return array|WP_Error Array of vectors (each an array of floats) in
   *                        the same order as $texts, or WP_Error.
   */
  public static function embeddings($texts) {
    if (!is_array($texts) || empty($texts)) {
      return new WP_Error('pn_cm_ai_bridge_invalid_texts', __('A non-empty array of texts is required.', 'pn-customers-manager'));
    }

    $api_key = self::openai_api_key();
    if ($api_key === '') {
      return new WP_Error('pn_cm_ai_bridge_no_openai_key', __('No OpenAI API key is configured in the CRM settings.', 'pn-customers-manager'));
    }

    $texts   = array_values($texts);
    $vectors = [];

    foreach (array_chunk($texts, self::EMBEDDINGS_BATCH) as $batch) {
      $response = wp_remote_post(self::EMBEDDINGS_URL, [
        'timeout' => 60,
        'headers' => [
          'Content-Type'  => 'application/json',
          'Authorization' => 'Bearer ' . $api_key,
        ],
        'body' => wp_json_encode([
          'model' => self::EMBEDDINGS_MODEL,
          'input' => array_map('strval', $batch),
        ]),
      ]);

      if (is_wp_error($response)) {
        return $response;
      }

      $code = (int) wp_remote_retrieve_response_code($response);
      $body = json_decode(wp_remote_retrieve_body($response), true);

      if ($code < 200 || $code >= 300 || empty($body['data']) || !is_array($body['data'])) {
        $message = isset($body['error']['message']) ? (string) $body['error']['message'] : sprintf('HTTP %d', $code);
        return new WP_Error('pn_cm_ai_bridge_embeddings_failed', sprintf(/* translators: %s: provider error message. */ __('Embeddings request failed: %s', 'pn-customers-manager'), $message));
      }

      // The API returns one item per input, tagged with its index.
      $batch_vectors = array_fill(0, count($batch), null);
      foreach ($body['data'] as $item) {
        if (isset($item['index'], $item['embedding']) && is_array($item['embedding'])) {
          $batch_vectors[(int) $item['index']] = array_map('floatval', $item['embedding']);
        }
      }

      foreach ($batch_vectors as $vector) {
        if ($vector === null) {
          return new WP_Error('pn_cm_ai_bridge_embeddings_incomplete', __('The embeddings response did not include a vector for every text.', 'pn-customers-manager'));
        }
        $vectors[] = $vector;
      }
    }

    return $vectors;
  }

  /**
   * Transcribe a local audio/video file.
   *
   * Provider order (registry: PN_CM_AI_Chat_Common::get_transcription_providers(),
   * exposed via PN_CUSTOMERS_MANAGER_WhatsApp_AI): Deepgram first, then
   * Whisper on OpenAI, then Whisper on Groq. The first provider with a
   * configured key whose request succeeds wins; a provider failure
   * falls through to the next one.
   *
   * @param string $file_path Absolute path of the local media file.
   * @param string $mime      MIME type of the file (e.g. 'audio/mpeg', 'video/mp4').
   * @param string $language  Optional ISO 639-1 language code ('' = auto-detect).
   * @return array|WP_Error ['text' => string, 'segments' => [['start' => float, 'end' => float, 'text' => string], ...], 'provider' => slug] or WP_Error.
   */
  public static function transcribe($file_path, $mime, $language = '') {
    if (!is_string($file_path) || $file_path === '' || !is_file($file_path) || !is_readable($file_path)) {
      return new WP_Error('pn_cm_ai_bridge_file_not_found', __('The media file to transcribe does not exist or is not readable.', 'pn-customers-manager'));
    }

    if (!class_exists('PN_CUSTOMERS_MANAGER_WhatsApp_AI')) {
      return new WP_Error('pn_cm_ai_bridge_unavailable', __('The CRM transcription providers are not available.', 'pn-customers-manager'));
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local media file to send it to the transcription provider.
    $data = file_get_contents($file_path);
    if ($data === false || $data === '') {
      return new WP_Error('pn_cm_ai_bridge_file_unreadable', __('The media file to transcribe could not be read.', 'pn-customers-manager'));
    }

    $mime      = is_string($mime) && $mime !== '' ? $mime : 'application/octet-stream';
    $language  = is_string($language) ? trim($language) : '';
    $providers = PN_CUSTOMERS_MANAGER_WhatsApp_AI::get_transcription_providers();

    $attempt_order = [];
    foreach (['deepgram', 'openai', 'groq'] as $slug) {
      if (isset($providers[$slug])) {
        $attempt_order[$slug] = $providers[$slug];
      }
    }

    $last_error = null;

    foreach ($attempt_order as $slug => $provider) {
      $api_key = isset($provider['key_option']) ? trim((string) get_option($provider['key_option'], '')) : '';
      if ($api_key === '') {
        continue;
      }

      $result = ($slug === 'deepgram')
        ? self::transcribe_with_deepgram($data, $mime, $language, $api_key)
        : self::transcribe_with_whisper($slug, $provider, $data, $mime, $language, $api_key);

      if (!is_wp_error($result)) {
        return $result;
      }

      $last_error = $result;
    }

    if ($last_error instanceof WP_Error) {
      return $last_error;
    }

    return new WP_Error('pn_cm_ai_bridge_no_transcription_provider', __('No transcription provider (Deepgram, OpenAI or Groq) has an API key configured in the CRM settings.', 'pn-customers-manager'));
  }

  /**
   * Transcribe raw media bytes with Deepgram (nova-2).
   *
   * @param string $data     Raw file bytes.
   * @param string $mime     MIME type, sent as Content-Type.
   * @param string $language Optional language code.
   * @param string $api_key  Deepgram API key.
   * @return array|WP_Error
   */
  private static function transcribe_with_deepgram($data, $mime, $language, $api_key) {
    $url = self::DEEPGRAM_URL;
    if ($language !== '') {
      $url .= '&language=' . urlencode($language);
    }

    $response = wp_remote_post($url, [
      // Course media is far larger than a voice note: allow more time.
      'timeout' => 300,
      'headers' => [
        'Authorization' => 'Token ' . $api_key,
        'Content-Type'  => $mime,
      ],
      'body' => $data,
    ]);

    if (is_wp_error($response)) {
      return $response;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode(wp_remote_retrieve_body($response), true);

    if ($code < 200 || $code >= 300 || !is_array($body)) {
      $message = isset($body['err_msg']) ? (string) $body['err_msg'] : sprintf('HTTP %d', $code);
      return new WP_Error('pn_cm_ai_bridge_deepgram_failed', sprintf(/* translators: %s: provider error message. */ __('Deepgram transcription failed: %s', 'pn-customers-manager'), $message));
    }

    $alternative = isset($body['results']['channels'][0]['alternatives'][0]) ? $body['results']['channels'][0]['alternatives'][0] : [];
    $text        = isset($alternative['transcript']) ? trim((string) $alternative['transcript']) : '';

    $segments = [];

    if (!empty($body['results']['utterances']) && is_array($body['results']['utterances'])) {
      foreach ($body['results']['utterances'] as $utterance) {
        if (!isset($utterance['start'], $utterance['end'], $utterance['transcript'])) {
          continue;
        }
        $segments[] = [
          'start' => (float) $utterance['start'],
          'end'   => (float) $utterance['end'],
          'text'  => trim((string) $utterance['transcript']),
        ];
      }
    } elseif (!empty($alternative['paragraphs']['paragraphs']) && is_array($alternative['paragraphs']['paragraphs'])) {
      foreach ($alternative['paragraphs']['paragraphs'] as $paragraph) {
        if (!isset($paragraph['start'], $paragraph['end'])) {
          continue;
        }
        $parts = [];
        if (!empty($paragraph['sentences']) && is_array($paragraph['sentences'])) {
          foreach ($paragraph['sentences'] as $sentence) {
            if (isset($sentence['text'])) {
              $parts[] = trim((string) $sentence['text']);
            }
          }
        }
        $segments[] = [
          'start' => (float) $paragraph['start'],
          'end'   => (float) $paragraph['end'],
          'text'  => trim(implode(' ', $parts)),
        ];
      }
    }

    if ($text === '' && empty($segments)) {
      return new WP_Error('pn_cm_ai_bridge_deepgram_empty', __('Deepgram returned an empty transcription.', 'pn-customers-manager'));
    }

    if ($text === '') {
      $texts = [];
      foreach ($segments as $segment) {
        $texts[] = $segment['text'];
      }
      $text = trim(implode(' ', $texts));
    }

    return [
      'text'     => $text,
      'segments' => $segments,
      'provider' => 'deepgram',
    ];
  }

  /**
   * Transcribe raw media bytes with a Whisper-compatible endpoint
   * (OpenAI whisper-1 or Groq whisper, per the provider registry).
   *
   * @param string $slug     Provider slug ('openai' or 'groq'), returned in the result.
   * @param array  $provider Provider config from get_transcription_providers().
   * @param string $data     Raw file bytes.
   * @param string $mime     MIME type of the file.
   * @param string $language Optional language code.
   * @param string $api_key  Provider API key.
   * @return array|WP_Error
   */
  private static function transcribe_with_whisper($slug, $provider, $data, $mime, $language, $api_key) {
    $ext_map = [
      'audio/ogg'        => 'ogg',
      'audio/mpeg'       => 'mp3',
      'audio/mp4'        => 'm4a',
      'audio/wav'        => 'wav',
      'audio/x-wav'      => 'wav',
      'audio/webm'       => 'webm',
      'audio/amr'        => 'amr',
      'audio/flac'       => 'flac',
      'video/mp4'        => 'mp4',
      'video/webm'       => 'webm',
      'video/quicktime'  => 'mov',
    ];
    $ext = isset($ext_map[$mime]) ? $ext_map[$mime] : 'mp3';

    // Multipart body, built the same way as the trait's transcribe_audio().
    $boundary = wp_generate_password(24, false);
    $body     = '';

    $body .= '--' . $boundary . "\r\n";
    $body .= 'Content-Disposition: form-data; name="model"' . "\r\n\r\n";
    $body .= $provider['model'] . "\r\n";

    $body .= '--' . $boundary . "\r\n";
    $body .= 'Content-Disposition: form-data; name="response_format"' . "\r\n\r\n";
    $body .= 'verbose_json' . "\r\n";

    $body .= '--' . $boundary . "\r\n";
    $body .= 'Content-Disposition: form-data; name="file"; filename="media.' . $ext . '"' . "\r\n";
    $body .= 'Content-Type: ' . $mime . "\r\n\r\n";
    $body .= $data . "\r\n";

    if ($language !== '') {
      $body .= '--' . $boundary . "\r\n";
      $body .= 'Content-Disposition: form-data; name="language"' . "\r\n\r\n";
      $body .= $language . "\r\n";
    }

    $body .= '--' . $boundary . '--' . "\r\n";

    $response = wp_remote_post($provider['url'], [
      // Course media is far larger than a voice note: allow more time.
      'timeout' => 300,
      'headers' => [
        'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
        'Authorization' => 'Bearer ' . $api_key,
      ],
      'body' => $body,
    ]);

    if (is_wp_error($response)) {
      return $response;
    }

    $code     = (int) wp_remote_retrieve_response_code($response);
    $body_raw = wp_remote_retrieve_body($response);
    $decoded  = json_decode($body_raw, true);

    if ($code < 200 || $code >= 300 || !is_array($decoded)) {
      $message = isset($decoded['error']['message']) ? (string) $decoded['error']['message'] : sprintf('HTTP %d', $code);
      return new WP_Error(
        'pn_cm_ai_bridge_whisper_failed',
        sprintf(/* translators: 1: provider label, 2: provider error message. */ __('%1$s transcription failed: %2$s', 'pn-customers-manager'), isset($provider['label']) ? $provider['label'] : $slug, $message)
      );
    }

    $text = isset($decoded['text']) ? trim((string) $decoded['text']) : '';
    if ($text === '') {
      return new WP_Error('pn_cm_ai_bridge_whisper_empty', __('The transcription provider returned an empty transcription.', 'pn-customers-manager'));
    }

    $segments = [];
    if (!empty($decoded['segments']) && is_array($decoded['segments'])) {
      foreach ($decoded['segments'] as $segment) {
        if (!isset($segment['start'], $segment['end'], $segment['text'])) {
          continue;
        }
        $segments[] = [
          'start' => (float) $segment['start'],
          'end'   => (float) $segment['end'],
          'text'  => trim((string) $segment['text']),
        ];
      }
    }

    return [
      'text'     => $text,
      'segments' => $segments,
      'provider' => $slug,
    ];
  }

  /**
   * Whether a stored node config value counts as "on" for a switch field.
   *
   * The funnel builder stores checkboxes as 'on' / '', but imported or
   * hand-edited canvases may carry other truthy spellings.
   *
   * @param mixed $value Stored config value.
   * @return bool
   */
  private static function is_switch_on($value) {
    if ($value === true) {
      return true;
    }
    if (is_string($value)) {
      return in_array(strtolower(trim($value)), ['on', '1', 'true', 'yes'], true);
    }
    return !empty($value);
  }

  /**
   * List the chatbot nodes marked as course assistants.
   *
   * Scans the published funnels' canvases for nodes with subtype
   * 'chatbot' whose config has a non-empty 'course_assistant' switch.
   *
   * @return array List of ['funnel_id' => int, 'node_id' => string, 'label' => string (funnel title)].
   */
  public static function course_assistant_nodes() {
    if (!class_exists('PN_CUSTOMERS_MANAGER_Funnel_Builder')) {
      return [];
    }

    $funnel_ids = get_posts([
      'post_type'      => 'pn_cm_funnel',
      'post_status'    => 'publish',
      'posts_per_page' => -1,
      'orderby'        => 'title',
      'order'          => 'ASC',
      'fields'         => 'ids',
    ]);

    if (!is_array($funnel_ids)) {
      return [];
    }

    $result = [];

    foreach ($funnel_ids as $funnel_id) {
      $canvas = get_post_meta($funnel_id, PN_CUSTOMERS_MANAGER_Funnel_Builder::CANVAS_META_KEY, true);
      if (empty($canvas) || !is_string($canvas)) {
        continue;
      }

      $data = json_decode($canvas, true);
      if (empty($data['nodes']) || !is_array($data['nodes'])) {
        continue;
      }

      foreach ($data['nodes'] as $node) {
        if (!isset($node['subtype']) || $node['subtype'] !== 'chatbot') {
          continue;
        }
        if (empty($node['config']) || !is_array($node['config'])) {
          continue;
        }
        if (!isset($node['config']['course_assistant']) || !self::is_switch_on($node['config']['course_assistant'])) {
          continue;
        }

        $result[] = [
          'funnel_id' => (int) $funnel_id,
          'node_id'   => isset($node['id']) ? (string) $node['id'] : '',
          'label'     => get_the_title($funnel_id),
        ];
      }
    }

    return $result;
  }

  /**
   * Load one chatbot node's config (thin wrapper over the funnel builder).
   *
   * @param int    $funnel_id Funnel post ID.
   * @param string $node_id   Node ID inside the funnel canvas.
   * @return array|WP_Error Node config array, or WP_Error when the node
   *                        (or the builder) cannot be found.
   */
  public static function node_config($funnel_id, $node_id) {
    if (!class_exists('PN_CUSTOMERS_MANAGER_Funnel_Builder')) {
      return new WP_Error('pn_cm_ai_bridge_unavailable', __('The CRM funnel builder is not available.', 'pn-customers-manager'));
    }

    $config = PN_CUSTOMERS_MANAGER_Funnel_Builder::get_chatbot_node_config((int) $funnel_id, (string) $node_id);

    if ($config === null) {
      return new WP_Error('pn_cm_ai_bridge_node_not_found', __('The chatbot node was not found in that funnel.', 'pn-customers-manager'));
    }

    return is_array($config) ? $config : [];
  }
}
