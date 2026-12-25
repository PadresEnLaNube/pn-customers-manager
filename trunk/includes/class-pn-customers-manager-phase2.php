<?php
/**
 * Phase 2 (competitor parity): shared automation engine, pipeline kanban
 * with weighted forecast, activity lead scoring and assisted duplicate
 * merge.
 *
 * Additive and self-contained, like the AI layer, Stripe payments and the
 * client portal: it reads the existing client model (WordPress users with
 * the pn_cm_client_stage user meta) and adds its own options, user meta,
 * two tables, admin screens and cron jobs. Nothing is sent and no client
 * is modified until an administrator creates and enables an automation,
 * moves a pipeline card, recalculates scores or confirms a merge.
 *
 * Shared automation contract for the PN suite (CRM + MailPN + Tasks +
 * Learning). Any PN plugin can fire a trigger with:
 *
 *   do_action( 'pn_automation_trigger', 'campaign_opened', $client_user_id, [
 *       'campaign_id' => 123,          // optional, matched against the
 *                                      // automation "trigger value"
 *       'event_key'   => 'rec_456',    // optional iofmpotency key; the
 *                                      // same event never enqueues twice
 *   ] );
 *
 * and can veto or inspect every trigger through the filter form:
 *
 *   add_filter( 'pn_automation_trigger', function ( $proceed, $trigger, $client_id, $context ) {
 *       return $proceed; // return false to stop the automation engine
 *   }, 10, 4 );
 *
 * Built-in trigger sources wired here:
 * - client_created:    pn_cm_client_stage meta added to a user.
 * - tag_added:         pn_customers_manager_client_tags / pn_cm_user_tags
 *                      user meta gains a tag (value = tag name).
 * - campaign_opened / campaign_clicked: MailPN mailpn_rec post meta
 *                      (mailpn_rec_opened / mailpn_rec_clicks) when MailPN
 *                      is active, plus the mailpn_campaign_opened /
 *                      mailpn_campaign_clicked actions if MailPN fires
 *                      them in the future.
 * - booking_created:   pn_tasks_manager_appointment_created from PN Tasks
 *                      Manager (client resolved from the linked-client
 *                      meta or the appointment email).
 * - enrolment_created: pn_learning_manager_participant_courses user meta
 *                      added by PN Learning Manager (value = course ID),
 *                      plus a pn_learning_manager_enrolled action if the
 *                      Learning plugin fires it in the future.
 *
 * Actions: send_email (through MailPN's MAILPN_Mailing::mailpn_sender()
 * when MailPN is active, otherwise a documented wp_mail() fallback),
 * create_task (pn_tasks_task post when PN Tasks Manager is active,
 * otherwise a private pn_cm_task post owned by this plugin), add_tag and
 * wait (days). Steps run in order from a cron queue; every run and every
 * step has a unique key so a retried cron or a double-fired trigger never
 * sends the same step twice. Queue/log rows store IDs and status codes
 * only, never names, emails or message bodies.
 *
 * @link       padresenlanube.com/
 * @since      1.2.222
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 */
class PN_CUSTOMERS_MANAGER_Phase2 {

  const OPTION_AUTOMATIONS   = 'pn_cm_automations';
  const OPTION_PROBABILITIES = 'pn_cm_pipeline_probabilities';
  const OPTION_DB_VERSION    = 'pn_cm_phase2_db_version';
  const DB_VERSION           = '1';

  const META_SCORE           = 'pn_cm_lead_score';
  const META_SCORE_UPDATED   = 'pn_cm_lead_score_updated';
  const META_SCORE_BREAKDOWN = 'pn_cm_lead_score_breakdown';
  const META_DEAL_VALUE      = 'pn_cm_client_deal_value';
  const META_EXPECTED_CLOSE  = 'pn_cm_client_expected_close';
  const META_MERGED_INTO     = 'pn_cm_merged_into';
  const META_MERGED_AT       = 'pn_cm_merged_at';

  const CRON_QUEUE = 'pn_cm_automation_queue_cron';
  const CRON_SCORE = 'pn_cm_lead_score_cron';

  const FALLBACK_TASK_CPT = 'pn_cm_task';

  /** @var array Previous meta values captured before update, for diffs. */
  private static $previous_meta = [];

  /** @var int Re-entrancy guard for chained tag triggers. */
  private static $trigger_ofpth = 0;

  /**
   * Register all hooks. Called once from the main plugin file.
   */
  public static function register() {
    add_action( 'init', [ __CLASS__, 'maybe_install' ], 5 );
    add_action( 'init', [ __CLASS__, 'register_fallback_task_cpt' ] );
    add_action( 'init', [ __CLASS__, 'maybe_schedule_crons' ], 20 );

    // Shared suite trigger contract (see file header).
    add_action( 'pn_automation_trigger', [ __CLASS__, 'handle_external_trigger' ], 10, 3 );

    // Built-in trigger sources.
    add_action( 'added_user_meta', [ __CLASS__, 'on_added_user_meta' ], 10, 4 );
    add_action( 'updated_user_meta', [ __CLASS__, 'on_updated_user_meta' ], 10, 4 );
    add_filter( 'update_user_metadata', [ __CLASS__, 'capture_previous_user_meta' ], 10, 5 );
    add_action( 'added_post_meta', [ __CLASS__, 'on_post_meta_changed' ], 10, 4 );
    add_action( 'updated_post_meta', [ __CLASS__, 'on_post_meta_changed' ], 10, 4 );
    add_filter( 'update_post_metadata', [ __CLASS__, 'capture_previous_post_meta' ], 10, 5 );
    add_action( 'pn_tasks_manager_appointment_created', [ __CLASS__, 'on_booking_created' ], 10, 2 );
    add_action( 'mailpn_campaign_opened', [ __CLASS__, 'on_mailpn_campaign_event' ], 10, 2 );
    add_action( 'mailpn_campaign_clicked', [ __CLASS__, 'on_mailpn_campaign_event' ], 10, 2 );
    add_action( 'pn_learning_manager_enrolled', [ __CLASS__, 'on_learning_enrolled' ], 10, 2 );

    // Cron workers.
    add_action( self::CRON_QUEUE, [ __CLASS__, 'process_queue' ] );
    add_action( self::CRON_SCORE, [ __CLASS__, 'recalculate_all_scores' ] );

    // Admin screens + form handlers (capability + nonce checked per action).
    add_action( 'admin_menu', [ __CLASS__, 'register_admin_pages' ], 21 );
    add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_admin_assets' ] );
    add_action( 'admin_notices', [ __CLASS__, 'render_admin_notice' ] );
    add_action( 'admin_post_pn_cm_automation_save', [ __CLASS__, 'handle_automation_save' ] );
    add_action( 'admin_post_pn_cm_automation_delete', [ __CLASS__, 'handle_automation_delete' ] );
    add_action( 'admin_post_pn_cm_automation_toggle', [ __CLASS__, 'handle_automation_toggle' ] );
    add_action( 'admin_post_pn_cm_automation_run_queue', [ __CLASS__, 'handle_run_queue' ] );
    add_action( 'admin_post_pn_cm_pipeline_save_probabilities', [ __CLASS__, 'handle_save_probabilities' ] );
    add_action( 'admin_post_pn_cm_pipeline_save_card', [ __CLASS__, 'handle_save_card' ] );
    add_action( 'admin_post_pn_cm_pipeline_move', [ __CLASS__, 'handle_move_card' ] );
    add_action( 'admin_post_pn_cm_lead_score_recalculate', [ __CLASS__, 'handle_recalculate_scores' ] );
    add_action( 'admin_post_pn_cm_duplicate_merge', [ __CLASS__, 'handle_duplicate_merge' ] );
    add_action( 'wp_ajax_pn_cm_pipeline_move_stage', [ __CLASS__, 'ajax_move_stage' ] );
  }

  /**
   * Whether the current user may use the phase 2 screens/actions.
   *
   * @return bool
   */
  public static function can_manage() {
    return current_user_can( 'manage_options' ) || current_user_can( 'pn_cm_manage_crm' );
  }

  // ── Storage ─────────────────────────────────────────────────────────

  /**
   * Queue table name.
   *
   * @return string
   */
  public static function queue_table() {
    global $wpdb;
    return $wpdb->prefix . 'pn_cm_automation_queue';
  }

  /**
   * Log table name.
   *
   * @return string
   */
  public static function log_table() {
    global $wpdb;
    return $wpdb->prefix . 'pn_cm_automation_log';
  }

  /**
   * Create the queue/log tables once (self-healing on plugin update,
   * when the activation hook does not run again).
   */
  public static function maybe_install() {
    if ( get_option( self::OPTION_DB_VERSION ) === self::DB_VERSION ) {
      return;
    }
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $queue   = self::queue_table();
    $log     = self::log_table();
    dbDelta( "CREATE TABLE {$queue} (
      id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
      run_key varchar(64) NOT NULL,
      automation_id varchar(64) NOT NULL,
      client_id bigint(20) unsigned NOT NULL,
      trigger_name varchar(64) NOT NULL,
      step_index int(11) NOT NULL DEFAULT 0,
      status varchar(20) NOT NULL DEFAULT 'pending',
      run_at datetime NOT NULL,
      attempts int(11) NOT NULL DEFAULT 0,
      context text NULL,
      created_at datetime NOT NULL,
      updated_at datetime NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY run_key (run_key),
      KEY status_run_at (status,run_at)
    ) {$charset};" );
    dbDelta( "CREATE TABLE {$log} (
      id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
      run_key varchar(64) NOT NULL,
      automation_id varchar(64) NOT NULL,
      client_id bigint(20) unsigned NOT NULL,
      step_index int(11) NOT NULL DEFAULT 0,
      action varchar(64) NOT NULL,
      status varchar(20) NOT NULL,
      detail varchar(191) NOT NULL DEFAULT '',
      created_at datetime NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY run_step (run_key,step_index),
      KEY created_at (created_at)
    ) {$charset};" );
    update_option( self::OPTION_DB_VERSION, self::DB_VERSION, false );
  }

  /**
   * Private fallback task post type, used only when PN Tasks Manager is
   * not active so automation tasks are never silently dropped.
   */
  public static function register_fallback_task_cpt() {
    register_post_type( self::FALLBACK_TASK_CPT, [
      'labels'       => [
        'name'          => __( 'CRM Tasks', 'pn-customers-manager' ),
        'singular_name' => __( 'CRM Task', 'pn-customers-manager' ),
      ],
      'public'       => false,
      'show_ui'      => true,
      'show_in_menu' => false,
      'supports'     => [ 'title', 'editor' ],
      // Singular meta-cap primitives must differ from the plural
      // pn_cm_manage_crm primitive, otherwise generic
      // current_user_can('pn_cm_manage_crm') checks resolve as meta-cap
      // checks without a post (map_meta_cap notice).
      'capabilities' => [
        'edit_post'          => 'edit_pn_cm_task',
        'edit_posts'         => 'pn_cm_manage_crm',
        'create_posts'       => 'pn_cm_manage_crm',
        'edit_others_posts'  => 'pn_cm_manage_crm',
        'publish_posts'      => 'pn_cm_manage_crm',
        'read_post'          => 'read_pn_cm_task',
        'read_private_posts' => 'pn_cm_manage_crm',
        'delete_post'        => 'delete_pn_cm_task',
        'delete_posts'       => 'pn_cm_manage_crm',
      ],
      'map_meta_cap' => true,
    ] );
  }

  /**
   * Schedule the queue (every five minutes, schedule registered by the
   * main plugin file) and daily lead-score crons when missing.
   */
  public static function maybe_schedule_crons() {
    if ( ! wp_next_scheduled( self::CRON_QUEUE ) ) {
      wp_schedule_event( time() + MINUTE_IN_SECONDS, 'every_five_minutes', self::CRON_QUEUE );
    }
    if ( ! wp_next_scheduled( self::CRON_SCORE ) ) {
      wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_SCORE );
    }
  }

  /**
   * Clear phase 2 crons (called from the deactivation hook).
   */
  public static function clear_crons() {
    wp_clear_scheduled_hook( self::CRON_QUEUE );
    wp_clear_scheduled_hook( self::CRON_SCORE );
  }

  // ── Automation definitions ──────────────────────────────────────────

  /**
   * Trigger catalogue: slug => label.
   *
   * @return array
   */
  public static function triggers() {
    return [
      'client_created'    => __( 'Client created', 'pn-customers-manager' ),
      'tag_added'         => __( 'Tag added', 'pn-customers-manager' ),
      'campaign_opened'   => __( 'Campaign opened (MailPN)', 'pn-customers-manager' ),
      'campaign_clicked'  => __( 'Campaign link clicked (MailPN)', 'pn-customers-manager' ),
      'booking_created'   => __( 'Booking created (PN Tasks)', 'pn-customers-manager' ),
      'enrolment_created' => __( 'Course enrolment created (PN Learning)', 'pn-customers-manager' ),
    ];
  }

  /**
   * Action catalogue: slug => label.
   *
   * @return array
   */
  public static function actions() {
    return [
      'send_email'  => __( 'Send email', 'pn-customers-manager' ),
      'create_task' => __( 'Create task', 'pn-customers-manager' ),
      'add_tag'     => __( 'Add tag', 'pn-customers-manager' ),
      'wait'        => __( 'Wait (days)', 'pn-customers-manager' ),
    ];
  }

  /**
   * All stored automations, keyed by ID.
   *
   * @return array
   */
  public static function get_automations() {
    $automations = get_option( self::OPTION_AUTOMATIONS, [] );
    return is_array( $automations ) ? $automations : [];
  }

  /**
   * Persist automations (not autoloaded: only read on trigger/admin).
   *
   * @param array $automations Automations keyed by ID.
   */
  private static function save_automations( $automations ) {
    update_option( self::OPTION_AUTOMATIONS, $automations, false );
  }

  // ── Trigger intake ──────────────────────────────────────────────────

  /**
   * External do_action( 'pn_automation_trigger', $trigger, $client_id, $context ).
   * Also receives the filter form apply_filters( 'pn_automation_trigger',
   * true, $trigger, $client_id, $context ): a boolean first argument is the
   * veto flag, returned unchanged so other filters can stop the engine.
   *
   * @param mixed $trigger   Trigger slug, or boolean veto flag (filter form).
   * @param mixed $client_id Client user ID, or trigger slug (filter form).
   * @param mixed $context   Context array, or client user ID (filter form).
   * @return mixed Veto flag unchanged in filter form; null otherwise.
   */
  public static function handle_external_trigger( $trigger, $client_id = 0, $context = [] ) {
    if ( is_bool( $trigger ) ) {
      return $trigger;
    }
    self::fire_trigger( (string) $trigger, absint( $client_id ), is_array( $context ) ? $context : [] );
    return null;
  }

  /**
   * Fire a trigger: veto filter, match enabled automations, enqueue runs.
   *
   * @param string $trigger   Trigger slug.
   * @param int    $client_id Client user ID.
   * @param array  $context   IDs only: tag, campaign_id, course_id,
   *                          appointment_id, event_key.
   * @return int Number of runs enqueued.
   */
  public static function fire_trigger( $trigger, $client_id, $context = [] ) {
    if ( ! isset( self::triggers()[ $trigger ] ) || $client_id <= 0 || self::$trigger_ofpth > 3 ) {
      return 0;
    }
    $proceed = apply_filters( 'pn_automation_trigger', true, $trigger, $client_id, $context );
    if ( false === $proceed ) {
      return 0;
    }
    $enqueued = 0;
    self::$trigger_ofpth++;
    foreach ( self::get_automations() as $automation ) {
      if ( empty( $automation['enabled'] ) || ( $automation['trigger'] ?? '' ) !== $trigger ) {
        continue;
      }
      if ( ! self::trigger_value_matches( $automation, $context ) ) {
        continue;
      }
      if ( self::enqueue_run( $automation, $client_id, $context ) ) {
        $enqueued++;
      }
    }
    self::$trigger_ofpth--;
    return $enqueued;
  }

  /**
   * Optional per-automation trigger value (tag name, campaign/course ID,
   * stage) matched against the event context.
   *
   * @param array $automation Automation definition.
   * @param array $context    Event context.
   * @return bool
   */
  private static function trigger_value_matches( $automation, $context ) {
    $value = isset( $automation['trigger_value'] ) ? trim( (string) $automation['trigger_value'] ) : '';
    if ( '' === $value ) {
      return true;
    }
    foreach ( [ 'tag', 'campaign_id', 'course_id', 'stage' ] as $key ) {
      if ( isset( $context[ $key ] ) && (string) $context[ $key ] === $value ) {
        return true;
      }
    }
    return false;
  }

  /**
   * Enqueue one run. The unique run_key makes double-fired triggers and
   * retried requests harmless: the same event enqueues at most once.
   *
   * @param array $automation Automation definition.
   * @param int   $client_id  Client user ID.
   * @param array $context    Event context (IDs only).
   * @return bool True when a new run was inserted.
   */
  private static function enqueue_run( $automation, $client_id, $context ) {
    global $wpdb;
    self::maybe_install();
    $event_key = isset( $context['event_key'] ) && '' !== (string) $context['event_key']
      ? (string) $context['event_key']
      : self::default_event_key( $automation['trigger'], $client_id, $context );
    $run_key = hash( 'sha256', $automation['id'] . '|' . $client_id . '|' . $event_key );
    $now     = current_time( 'mysql' );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom queue table; INSERT IGNORE is the iofmpotency guard. All values use placeholders; only the internal table name is concatenated (%i needs WP 6.2+, this plugin supports WP 5.9+).
    $inserted = $wpdb->query( $wpdb->prepare(
      // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- All values use placeholders; only the internal table name is concatenated (%i needs WP 6.2+, this plugin supports WP 5.9+).
      'INSERT IGNORE INTO ' . self::queue_table() . ' (run_key, automation_id, client_id, trigger_name, step_index, status, run_at, attempts, context, created_at, updated_at) VALUES (%s, %s, %d, %s, 0, %s, %s, 0, %s, %s, %s)',
      $run_key,
      $automation['id'],
      $client_id,
      $automation['trigger'],
      'pending',
      $now,
      wp_json_encode( self::sanitize_context( $context ) ),
      $now,
      $now
    ) );
    return 1 === (int) $inserted;
  }

  /**
   * Default iofmpotency key per trigger when the source provides none.
   * Client creation and enrolment fire once per client/course; a tag
   * re-added on a later day may legitimately fire again, so it is keyed
   * by day; campaign/booking events carry their record ID.
   *
   * @param string $trigger   Trigger slug.
   * @param int    $client_id Client user ID.
   * @param array  $context   Event context.
   * @return string
   */
  private static function default_event_key( $trigger, $client_id, $context ) {
    switch ( $trigger ) {
      case 'client_created':
        return 'client_' . $client_id;
      case 'tag_added':
        return 'tag_' . sanitize_title( (string) ( $context['tag'] ?? '' ) ) . '_' . gmdate( 'Ymd' );
      case 'campaign_opened':
      case 'campaign_clicked':
        return 'rec_' . absint( $context['record_id'] ?? 0 ) . '_' . sanitize_key( (string) ( $context['event_suffix'] ?? '' ) );
      case 'booking_created':
        return 'appointment_' . absint( $context['appointment_id'] ?? 0 );
      case 'enrolment_created':
        return 'course_' . absint( $context['course_id'] ?? 0 );
      default:
        return $trigger . '_' . $client_id . '_' . gmdate( 'YmdHis' );
    }
  }

  /**
   * Keep only ID-like context values; never store PII in the queue.
   *
   * @param array $context Raw context.
   * @return array
   */
  private static function sanitize_context( $context ) {
    $clean = [];
    foreach ( [ 'campaign_id', 'course_id', 'appointment_id', 'record_id' ] as $key ) {
      if ( isset( $context[ $key ] ) ) {
        $clean[ $key ] = absint( $context[ $key ] );
      }
    }
    foreach ( [ 'tag', 'stage' ] as $key ) {
      if ( isset( $context[ $key ] ) ) {
        $clean[ $key ] = sanitize_text_field( (string) $context[ $key ] );
      }
    }
    return $clean;
  }

  // ── Built-in trigger sources ────────────────────────────────────────

  /**
   * Capture the previous user-meta value before an update so tag diffs
   * and first-open detection can compare old vs new. Read-only filter:
   * returning null lets WordPress perform the update normally.
   *
   * @param mixed  $check      Short-circuit value (null to continue).
   * @param int    $object_id  User ID.
   * @param string $meta_key   Meta key.
   * @param mixed  $meta_value New value.
   * @param mixed  $prev_value Previous value constraint, if any.
   * @return mixed Always the incoming $check.
   */
  public static function capture_previous_user_meta( $check, $object_id, $meta_key, $meta_value, $prev_value ) {
    if ( in_array( $meta_key, [ 'pn_customers_manager_client_tags', 'pn_cm_user_tags' ], true ) ) {
      self::$previous_meta[ 'user_' . $object_id . '_' . $meta_key ] = get_user_meta( $object_id, $meta_key, true );
    }
    return $check;
  }

  /**
   * Post-meta counterpart of capture_previous_user_meta() for MailPN
   * open/click records.
   *
   * @param mixed  $check      Short-circuit value (null to continue).
   * @param int    $object_id  Post ID.
   * @param string $meta_key   Meta key.
   * @param mixed  $meta_value New value.
   * @param mixed  $prev_value Previous value constraint, if any.
   * @return mixed Always the incoming $check.
   */
  public static function capture_previous_post_meta( $check, $object_id, $meta_key, $meta_value, $prev_value ) {
    if ( in_array( $meta_key, [ 'mailpn_rec_opened', 'mailpn_rec_clicks' ], true ) ) {
      self::$previous_meta[ 'post_' . $object_id . '_' . $meta_key ] = get_post_meta( $object_id, $meta_key, true );
    }
    return $check;
  }

  /**
   * Normalize a stored tags value (array or comma-separated string).
   *
   * @param mixed $value Stored value.
   * @return array Tag names.
   */
  public static function normalize_tags( $value ) {
    if ( is_string( $value ) ) {
      $value = explode( ',', $value );
    }
    if ( ! is_array( $value ) ) {
      return [];
    }
    $tags = [];
    foreach ( $value as $tag ) {
      $tag = trim( sanitize_text_field( (string) $tag ) );
      if ( '' !== $tag ) {
        $tags[] = $tag;
      }
    }
    return array_values( array_unique( $tags ) );
  }

  /**
   * added_user_meta: client creation (stage meta first appears), tag
   * added (whole set is new) and Learning enrolment (one meta row per
   * course).
   *
   * @param int    $meta_id    Meta row ID.
   * @param int    $user_id    User ID.
   * @param string $meta_key   Meta key.
   * @param mixed  $meta_value Meta value.
   */
  public static function on_added_user_meta( $meta_id, $user_id, $meta_key, $meta_value ) {
    if ( 'pn_cm_client_stage' === $meta_key && '' !== (string) $meta_value ) {
      self::fire_trigger( 'client_created', $user_id, [ 'stage' => (string) $meta_value ] );
    } elseif ( in_array( $meta_key, [ 'pn_customers_manager_client_tags', 'pn_cm_user_tags' ], true ) ) {
      foreach ( self::normalize_tags( $meta_value ) as $tag ) {
        self::fire_trigger( 'tag_added', $user_id, [ 'tag' => $tag ] );
      }
    } elseif ( 'pn_learning_manager_participant_courses' === $meta_key && absint( $meta_value ) > 0 ) {
      self::fire_trigger( 'enrolment_created', $user_id, [ 'course_id' => absint( $meta_value ) ] );
    }
  }

  /**
   * updated_user_meta: fire tag_added only for tags that were not in the
   * previous set.
   *
   * @param int    $meta_id    Meta row ID.
   * @param int    $user_id    User ID.
   * @param string $meta_key   Meta key.
   * @param mixed  $meta_value New meta value.
   */
  public static function on_updated_user_meta( $meta_id, $user_id, $meta_key, $meta_value ) {
    if ( ! in_array( $meta_key, [ 'pn_customers_manager_client_tags', 'pn_cm_user_tags' ], true ) ) {
      return;
    }
    $previous = self::normalize_tags( self::$previous_meta[ 'user_' . $user_id . '_' . $meta_key ] ?? [] );
    unset( self::$previous_meta[ 'user_' . $user_id . '_' . $meta_key ] );
    foreach ( array_diff( self::normalize_tags( $meta_value ), $previous ) as $tag ) {
      self::fire_trigger( 'tag_added', $user_id, [ 'tag' => $tag ] );
    }
  }

  /**
   * MailPN open/click records: mailpn_rec posts gain mailpn_rec_opened
   * (first open only) and mailpn_rec_clicks (one trigger per new click
   * count). The client is resolved from the record's recipient meta.
   *
   * @param int    $meta_id    Meta row ID.
   * @param int    $post_id    mailpn_rec post ID.
   * @param string $meta_key   Meta key.
   * @param mixed  $meta_value New meta value.
   */
  public static function on_post_meta_changed( $meta_id, $post_id, $meta_key, $meta_value ) {
    if ( ! in_array( $meta_key, [ 'mailpn_rec_opened', 'mailpn_rec_clicks' ], true ) ) {
      return;
    }
    $post = get_post( $post_id );
    if ( ! $post || 'mailpn_rec' !== $post->post_type ) {
      return;
    }
    $previous = self::$previous_meta[ 'post_' . $post_id . '_' . $meta_key ] ?? null;
    unset( self::$previous_meta[ 'post_' . $post_id . '_' . $meta_key ] );
    $client_id = self::client_id_from_mailpn_record( $post_id );
    if ( $client_id <= 0 ) {
      return;
    }
    $campaign_id = absint( get_post_meta( $post_id, 'mailpn_rec_mail_id', true ) );
    if ( 'mailpn_rec_opened' === $meta_key ) {
      if ( ! empty( $meta_value ) && empty( $previous ) ) {
        self::fire_trigger( 'campaign_opened', $client_id, [
          'campaign_id' => $campaign_id,
          'record_id'   => $post_id,
        ] );
      }
    } else {
      $clicks  = is_array( $meta_value ) ? count( $meta_value ) : 0;
      $before  = is_array( $previous ) ? count( $previous ) : 0;
      if ( $clicks > $before ) {
        self::fire_trigger( 'campaign_clicked', $client_id, [
          'campaign_id'  => $campaign_id,
          'record_id'    => $post_id,
          'event_suffix' => 'click_' . $clicks,
        ] );
      }
    }
  }

  /**
   * Resolve the client user ID behind a MailPN recipient record.
   *
   * @param int $record_id mailpn_rec post ID.
   * @return int User ID, or 0 when the recipient is not a CRM client.
   */
  private static function client_id_from_mailpn_record( $record_id ) {
    $to = get_post_meta( $record_id, 'mailpn_rec_to', true );
    if ( is_numeric( $to ) && absint( $to ) > 0 && get_userdata( absint( $to ) ) ) {
      return absint( $to );
    }
    $email = get_post_meta( $record_id, 'mailpn_rec_to_email', true );
    if ( ! is_email( $email ) && is_email( $to ) ) {
      $email = $to;
    }
    if ( is_email( $email ) ) {
      $user = get_user_by( 'email', $email );
      return $user ? (int) $user->ID : 0;
    }
    return 0;
  }

  /**
   * PN Tasks Manager booking: pn_tasks_manager_appointment_created.
   *
   * @param int   $appointment_id Appointment post ID.
   * @param mixed $validated      Validated booking data (unused).
   */
  public static function on_booking_created( $appointment_id, $validated = null ) {
    $client_id = 0;
    $linked    = (string) get_post_meta( $appointment_id, 'pn_cm_linked_client', true );
    if ( 0 === strpos( $linked, 'user_' ) ) {
      $client_id = absint( substr( $linked, 5 ) );
    }
    if ( $client_id <= 0 ) {
      $email = get_post_meta( $appointment_id, 'pn_tasks_manager_appointment_user_email', true );
      if ( is_email( $email ) ) {
        $user      = get_user_by( 'email', $email );
        $client_id = $user ? (int) $user->ID : 0;
      }
    }
    if ( $client_id > 0 ) {
      self::fire_trigger( 'booking_created', $client_id, [ 'appointment_id' => absint( $appointment_id ) ] );
    }
  }

  /**
   * Future MailPN actions mailpn_campaign_opened / mailpn_campaign_clicked
   * ($client_id_or_email, $context). The current hook name decides which
   * trigger fires.
   *
   * @param mixed $client  Client user ID or email.
   * @param mixed $context Context array.
   */
  public static function on_mailpn_campaign_event( $client, $context = [] ) {
    $trigger   = 'mailpn_campaign_clicked' === current_action() ? 'campaign_clicked' : 'campaign_opened';
    $client_id = is_numeric( $client ) ? absint( $client ) : 0;
    if ( $client_id <= 0 && is_email( $client ) ) {
      $user      = get_user_by( 'email', $client );
      $client_id = $user ? (int) $user->ID : 0;
    }
    if ( $client_id > 0 ) {
      self::fire_trigger( $trigger, $client_id, is_array( $context ) ? $context : [] );
    }
  }

  /**
   * Future PN Learning action pn_learning_manager_enrolled
   * ($user_id, $course_id).
   *
   * @param mixed $user_id   Student user ID.
   * @param mixed $course_id Course post ID.
   */
  public static function on_learning_enrolled( $user_id, $course_id = 0 ) {
    if ( absint( $user_id ) > 0 ) {
      self::fire_trigger( 'enrolment_created', absint( $user_id ), [ 'course_id' => absint( $course_id ) ] );
    }
  }

  // ── Queue processing ────────────────────────────────────────────────

  /**
   * Cron worker: claim due runs one at a time and execute their current
   * step. Claiming is a conditional UPDATE, so overlapping cron runs
   * cannot execute the same run twice.
   *
   * @param int $limit Max runs to process in this pass.
   * @return int Runs processed.
   */
  public static function process_queue( $limit = 50 ) {
    global $wpdb;
    self::maybe_install();
    $table = self::queue_table();
    $now   = current_time( 'mysql' );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom queue table.
    $ids = $wpdb->get_col( $wpdb->prepare(
      "SELECT id FROM {$table} WHERE status = 'pending' AND run_at <= %s ORDER BY run_at ASC LIMIT %d",
      $now,
      absint( $limit )
    ) );
    $processed = 0;
    foreach ( (array) $ids as $id ) {
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic claim of one queue row.
      $claimed = $wpdb->query( $wpdb->prepare(
        "UPDATE {$table} SET status = 'running', attempts = attempts + 1, updated_at = %s WHERE id = %d AND status = 'pending'",
        current_time( 'mysql' ),
        absint( $id )
      ) );
      if ( 1 !== (int) $claimed ) {
        continue;
      }
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom queue table.
      $run = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) );
      if ( $run ) {
        self::execute_run_step( $run );
        $processed++;
      }
    }
    return $processed;
  }

  /**
   * Execute the current step of a claimed run, then advance, reschedule
   * (wait / retry) or finish it.
   *
   * @param object $run Queue row.
   */
  private static function execute_run_step( $run ) {
    global $wpdb;
    $automations = self::get_automations();
    $automation  = $automations[ $run->automation_id ] ?? null;
    $steps       = $automation['steps'] ?? [];
    $index       = (int) $run->step_index;

    if ( ! $automation || empty( $automation['enabled'] ) || ! isset( $steps[ $index ] ) ) {
      if ( ! $automation || empty( $automation['enabled'] ) ) {
        self::write_log( $run, $index, 'automation', 'skipped', $automation ? 'automation_disabled' : 'automation_deleted' );
      }
      self::finish_run( $run, $automation ? 'done' : 'failed' );
      return;
    }

    $step   = $steps[ $index ];
    $action = (string) ( $step['type'] ?? '' );

    // Idempotency: a step already logged as done is never repeated.
    $previous_status = self::log_status( $run->run_key, $index );
    if ( 'done' === $previous_status ) {
      self::advance_run( $run, $index + 1, count( $steps ), 0 );
      return;
    }
    self::write_log( $run, $index, $action, 'running', '' );

    $result = self::execute_action( $action, $step, $automation, (int) $run->client_id );
    // $result: [ 'status' => done|failed|skipped, 'detail' => code, 'wait_days' => int ]
    self::write_log( $run, $index, $action, $result['status'], $result['detail'] );

    if ( 'failed' === $result['status'] && (int) $run->attempts < 3 ) {
      // Retry the same step later; the failed log row allows re-execution
      // while a done row would have blocked it above.
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom queue table.
      $wpdb->update( self::queue_table(), [
        'status'     => 'pending',
        'run_at'     => date( 'Y-m-d H:i:s', current_time( 'timestamp' ) + HOUR_IN_SECONDS ), // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- Site-time queue timestamp, compared with current_time('mysql').
        'updated_at' => current_time( 'mysql' ),
      ], [ 'id' => (int) $run->id ] );
      return;
    }
    if ( 'failed' === $result['status'] ) {
      self::finish_run( $run, 'failed' );
      return;
    }
    self::advance_run( $run, $index + 1, count( $steps ), (int) ( $result['wait_days'] ?? 0 ) );
  }

  /**
   * Move a run to its next step, honouring a wait delay, or finish it.
   *
   * @param object $run        Queue row.
   * @param int    $next_index Next step index.
   * @param int    $total      Total steps.
   * @param int    $wait_days  Delay before the next step runs.
   */
  private static function advance_run( $run, $next_index, $total, $wait_days ) {
    global $wpdb;
    if ( $next_index >= $total ) {
      self::finish_run( $run, 'done' );
      return;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom queue table.
    $wpdb->update( self::queue_table(), [
      'step_index' => $next_index,
      'status'     => 'pending',
      'attempts'   => 0,
      'run_at'     => date( 'Y-m-d H:i:s', current_time( 'timestamp' ) + max( 0, $wait_days ) * DAY_IN_SECONDS ), // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- Site-time queue timestamp, compared with current_time('mysql').
      'updated_at' => current_time( 'mysql' ),
    ], [ 'id' => (int) $run->id ] );
  }

  /**
   * Mark a run finished.
   *
   * @param object $run    Queue row.
   * @param string $status done|failed.
   */
  private static function finish_run( $run, $status ) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom queue table.
    $wpdb->update( self::queue_table(), [
      'status'     => $status,
      'updated_at' => current_time( 'mysql' ),
    ], [ 'id' => (int) $run->id ] );
  }

  /**
   * Logged status of one run step, or '' when never attempted.
   *
   * @param string $run_key    Run key.
   * @param int    $step_index Step index.
   * @return string
   */
  private static function log_status( $run_key, $step_index ) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom log table. All values use placeholders; only the internal table name is concatenated (%i needs WP 6.2+, this plugin supports WP 5.9+).
    $status = $wpdb->get_var( $wpdb->prepare(
      // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- All values use placeholders; only the internal table name is concatenated (%i needs WP 6.2+, this plugin supports WP 5.9+).
      'SELECT status FROM ' . self::log_table() . ' WHERE run_key = %s AND step_index = %d',
      $run_key,
      $step_index
    ) );
    return $status ? (string) $status : '';
  }

  /**
   * Insert or update the unique log row of a run step. Detail is a short
   * status code only; never store PII or message content here.
   *
   * @param object $run        Queue row.
   * @param int    $step_index Step index.
   * @param string $action     Action slug.
   * @param string $status     running|done|failed|skipped.
   * @param string $detail     Status code.
   */
  private static function write_log( $run, $step_index, $action, $status, $detail ) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom log table; upsert on the unique run/step key. All values use placeholders; only the internal table name is concatenated (%i needs WP 6.2+, this plugin supports WP 5.9+).
    $wpdb->query( $wpdb->prepare(
      // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- All values use placeholders; only the internal table name is concatenated (%i needs WP 6.2+, this plugin supports WP 5.9+).
      'INSERT INTO ' . self::log_table() . ' (run_key, automation_id, client_id, step_index, action, status, detail, created_at) VALUES (%s, %s, %d, %d, %s, %s, %s, %s) ON DUPLICATE KEY UPDATE status = VALUES(status), detail = VALUES(detail), created_at = VALUES(created_at)',
      $run->run_key,
      $run->automation_id,
      (int) $run->client_id,
      $step_index,
      $action,
      $status,
      substr( sanitize_key( $detail ), 0, 191 ),
      current_time( 'mysql' )
    ) );
  }

  // ── Actions ─────────────────────────────────────────────────────────

  /**
   * Execute one automation step for one client.
   *
   * @param string $action     Action slug.
   * @param array  $step       Step definition.
   * @param array  $automation Automation definition.
   * @param int    $client_id  Client user ID.
   * @return array status/detail/wait_days.
   */
  private static function execute_action( $action, $step, $automation, $client_id ) {
    $user = get_userdata( $client_id );
    if ( ! $user ) {
      return [ 'status' => 'skipped', 'detail' => 'client_not_found', 'wait_days' => 0 ];
    }
    switch ( $action ) {
      case 'wait':
        return [ 'status' => 'done', 'detail' => 'wait_scheduled', 'wait_days' => max( 0, min( 365, absint( $step['days'] ?? 0 ) ) ) ];
      case 'add_tag':
        $tag  = trim( (string) ( $step['tag'] ?? '' ) );
        if ( '' === $tag ) {
          return [ 'status' => 'skipped', 'detail' => 'empty_tag', 'wait_days' => 0 ];
        }
        $tags = self::normalize_tags( get_user_meta( $client_id, 'pn_customers_manager_client_tags', true ) );
        if ( ! in_array( $tag, $tags, true ) ) {
          $tags[] = $tag;
          update_user_meta( $client_id, 'pn_customers_manager_client_tags', $tags );
        }
        return [ 'status' => 'done', 'detail' => 'tag_added', 'wait_days' => 0 ];
      case 'send_email':
        return self::action_send_email( $step, $automation, $user );
      case 'create_task':
        return self::action_create_task( $step, $user );
      default:
        return [ 'status' => 'skipped', 'detail' => 'unknown_action', 'wait_days' => 0 ];
    }
  }

  /**
   * Replace the supported placeholders. No email/phone placeholder is
   * offered, so templates cannot leak contact data into other fields.
   *
   * @param string  $text Template text.
   * @param WP_User $user Client.
   * @return string
   */
  private static function replace_placeholders( $text, $user ) {
    $first = get_user_meta( $user->ID, 'first_name', true );
    return strtr( (string) $text, [
      '{first_name}' => $first ? $first : $user->display_name,
      '{name}'       => $user->display_name,
      '{site_name}'  => get_bloginfo( 'name' ),
    ] );
  }

  /**
   * Send email action. MailPN first (its sender applies SMTP settings,
   * suppression list and tracking); wp_mail() fallback when MailPN is
   * inactive, as documented on the Automations screen and in the readme.
   * Clients who explicitly turned notifications off are skipped either
   * way.
   *
   * @param array   $step       Step definition.
   * @param array   $automation Automation definition.
   * @param WP_User $user       Client.
   * @return array status/detail/wait_days.
   */
  private static function action_send_email( $step, $automation, $user ) {
    if ( 'off' === get_user_meta( $user->ID, 'userspn_notifications', true ) ) {
      return [ 'status' => 'skipped', 'detail' => 'notifications_off', 'wait_days' => 0 ];
    }
    $subject = self::replace_placeholders( (string) ( $step['subject'] ?? '' ), $user );
    $body    = self::replace_placeholders( (string) ( $step['body'] ?? '' ), $user );
    if ( '' === trim( $subject ) || '' === trim( $body ) || ! is_email( $user->user_email ) ) {
      return [ 'status' => 'skipped', 'detail' => 'empty_email', 'wait_days' => 0 ];
    }
    $html = wpautop( wp_kses_post( $body ) );

    if ( class_exists( 'MAILPN_Mailing' ) ) {
      $sent = ( new MAILPN_Mailing() )->mailpn_sender( [
        'mailpn_user_to' => $user->ID,
        'mailpn_subject' => $subject,
        'mailpn_type'    => 'pn_cm_automation_' . sanitize_key( (string) $automation['id'] ),
      ], $html );
      return $sent
        ? [ 'status' => 'done', 'detail' => 'sent_via_mailpn', 'wait_days' => 0 ]
        : [ 'status' => 'failed', 'detail' => 'mailpn_send_failed', 'wait_days' => 0 ];
    }

    $html_content_type = function () {
      return 'text/html';
    };
    add_filter( 'wp_mail_content_type', $html_content_type );
    $sent = wp_mail( $user->user_email, $subject, $html );
    remove_filter( 'wp_mail_content_type', $html_content_type );
    return $sent
      ? [ 'status' => 'done', 'detail' => 'sent_via_wp_mail', 'wait_days' => 0 ]
      : [ 'status' => 'failed', 'detail' => 'wp_mail_failed', 'wait_days' => 0 ];
  }

  /**
   * Create task action. PN Tasks Manager post when active (same shape
   * the clients dashboard creates), otherwise the private fallback CPT.
   *
   * @param array   $step Step definition.
   * @param WP_User $user Client.
   * @return array status/detail/wait_days.
   */
  private static function action_create_task( $step, $user ) {
    $title = self::replace_placeholders( (string) ( $step['title'] ?? '' ), $user );
    if ( '' === trim( $title ) ) {
      return [ 'status' => 'skipped', 'detail' => 'empty_task_title', 'wait_days' => 0 ];
    }
    $due_days = max( 0, min( 365, absint( $step['due_days'] ?? 0 ) ) );
    $due_date = date( 'Y-m-d', current_time( 'timestamp' ) + $due_days * DAY_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- Site-time due date.

    if ( post_type_exists( 'pn_tasks_task' ) ) {
      $post_id = wp_insert_post( [
        'post_title'  => $title,
        'post_type'   => 'pn_tasks_task',
        'post_status' => 'publish',
      ] );
      if ( is_wp_error( $post_id ) || ! $post_id ) {
        return [ 'status' => 'failed', 'detail' => 'task_create_failed', 'wait_days' => 0 ];
      }
      update_post_meta( $post_id, 'pn_cm_linked_client', 'user_' . $user->ID );
      update_post_meta( $post_id, 'pn_tasks_manager_task_date', $due_date );
      return [ 'status' => 'done', 'detail' => 'task_created_pn_tasks', 'wait_days' => 0 ];
    }

    $post_id = wp_insert_post( [
      'post_title'  => $title,
      'post_type'   => self::FALLBACK_TASK_CPT,
      'post_status' => 'publish',
    ] );
    if ( is_wp_error( $post_id ) || ! $post_id ) {
      return [ 'status' => 'failed', 'detail' => 'task_create_failed', 'wait_days' => 0 ];
    }
    update_post_meta( $post_id, 'pn_cm_linked_client', 'user_' . $user->ID );
    update_post_meta( $post_id, 'pn_cm_task_due_date', $due_date );
    return [ 'status' => 'done', 'detail' => 'task_created_fallback', 'wait_days' => 0 ];
  }

  // ── Lead scoring ────────────────────────────────────────────────────

  /**
   * All CRM client user IDs (users carrying the stage meta).
   *
   * @return int[]
   */
  public static function client_ids() {
    $ids = get_users( [
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The stage meta defines CRM clients.
      'meta_key'     => 'pn_cm_client_stage',
      'meta_compare' => 'EXISTS',
      'fields'       => 'ID',
      'number'       => -1,
    ] );
    return array_map( 'absint', (array) $ids );
  }

  /**
   * Activity score for one client, 0-100:
   * - MailPN opens: 2 points each, max 20 (mailpn_rec_opened records).
   * - MailPN clicks: 5 points each, max 30 (mailpn_rec_clicks entries).
   * - Bookings: 10 points each, max 30 (PN Tasks appointments linked by
   *   client meta or email).
   * - Recency of the latest of those activities (or registration):
   *   <=7 days 20, <=30 days 15, <=90 days 8, <=180 days 3, else 0.
   * Missing MailPN/Tasks data simply contributes 0.
   *
   * @param int $user_id Client user ID.
   * @return array score + breakdown counts (no PII).
   */
  public static function calculate_score( $user_id ) {
    global $wpdb;
    $user = get_userdata( $user_id );
    if ( ! $user ) {
      return [ 'score' => 0, 'opens' => 0, 'clicks' => 0, 'bookings' => 0, 'recency' => 0 ];
    }
    $opens = 0;
    $clicks = 0;
    $bookings = 0;
    $last_activity = strtotime( $user->user_registered );

    if ( post_type_exists( 'mailpn_rec' ) ) {
      // Recipient records addressed to this user ID or email.
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate over MailPN recipient meta.
      $record_ids = $wpdb->get_col( $wpdb->prepare(
        "SELECT DISTINCT p.ID FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
         WHERE p.post_type = 'mailpn_rec'
           AND ((pm.meta_key = 'mailpn_rec_to' AND pm.meta_value = %s)
             OR (pm.meta_key = 'mailpn_rec_to_email' AND pm.meta_value = %s))",
        (string) $user_id,
        $user->user_email
      ) );
      foreach ( (array) $record_ids as $record_id ) {
        if ( ! empty( get_post_meta( $record_id, 'mailpn_rec_opened', true ) ) ) {
          $opens++;
          $opened_at = strtotime( (string) get_post_meta( $record_id, 'mailpn_rec_opened_at', true ) );
          if ( $opened_at && $opened_at > $last_activity ) {
            $last_activity = $opened_at;
          }
        }
        $record_clicks = get_post_meta( $record_id, 'mailpn_rec_clicks', true );
        if ( is_array( $record_clicks ) ) {
          $clicks += count( $record_clicks );
          foreach ( $record_clicks as $click ) {
            $clicked_at = isset( $click['clicked_at'] ) ? strtotime( (string) $click['clicked_at'] ) : false;
            if ( $clicked_at && $clicked_at > $last_activity ) {
              $last_activity = $clicked_at;
            }
          }
        }
      }
    }

    if ( post_type_exists( 'pn_tasks_appointment' ) ) {
      $appointments = get_posts( [
        'post_type'      => 'pn_tasks_appointment',
        'posts_per_page' => -1,
        'post_status'    => 'any',
        'fields'         => 'ids',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Linked-client/email lookup mirrors the clients dashboard.
        'meta_query'     => [
          'relation' => 'OR',
          [ 'key' => 'pn_cm_linked_client', 'value' => 'user_' . $user_id ],
          [ 'key' => 'pn_tasks_manager_appointment_user_email', 'value' => $user->user_email ],
        ],
      ] );
      $bookings = count( (array) $appointments );
      foreach ( (array) $appointments as $appointment_id ) {
        $date = strtotime( (string) get_post_meta( $appointment_id, 'pn_tasks_manager_appointment_date', true ) );
        if ( $date && $date > $last_activity && $date <= time() ) {
          $last_activity = $date;
        }
      }
    }

    $age_days = $last_activity ? max( 0, (int) floor( ( time() - $last_activity ) / DAY_IN_SECONDS ) ) : 9999;
    if ( $age_days <= 7 ) {
      $recency = 20;
    } elseif ( $age_days <= 30 ) {
      $recency = 15;
    } elseif ( $age_days <= 90 ) {
      $recency = 8;
    } elseif ( $age_days <= 180 ) {
      $recency = 3;
    } else {
      $recency = 0;
    }

    $score = min( 20, $opens * 2 ) + min( 30, $clicks * 5 ) + min( 30, $bookings * 10 ) + $recency;
    return [
      'score'    => max( 0, min( 100, $score ) ),
      'opens'    => $opens,
      'clicks'   => $clicks,
      'bookings' => $bookings,
      'recency'  => $recency,
    ];
  }

  /**
   * Recalculate and store one client's score.
   *
   * @param int $user_id Client user ID.
   * @return int Stored score.
   */
  public static function recalculate_score( $user_id ) {
    $result = self::calculate_score( $user_id );
    update_user_meta( $user_id, self::META_SCORE, $result['score'] );
    update_user_meta( $user_id, self::META_SCORE_BREAKDOWN, $result );
    update_user_meta( $user_id, self::META_SCORE_UPDATED, current_time( 'mysql' ) );
    return $result['score'];
  }

  /**
   * Daily cron + manual recalculation for every client.
   *
   * @return int Clients recalculated.
   */
  public static function recalculate_all_scores() {
    $count = 0;
    foreach ( self::client_ids() as $user_id ) {
      self::recalculate_score( $user_id );
      $count++;
    }
    return $count;
  }

  /**
   * Stored score for display (0 when never calculated).
   *
   * @param int $user_id Client user ID.
   * @return int
   */
  public static function get_score( $user_id ) {
    return absint( get_user_meta( $user_id, self::META_SCORE, true ) );
  }

  // ── Pipeline ────────────────────────────────────────────────────────

  /**
   * Stage probabilities (0-100). Defaults: Won 100, Lost 0, other stages
   * spread evenly by position; administrators can override per stage on
   * the Pipeline screen.
   *
   * @return array Stage name => probability.
   */
  public static function stage_probabilities() {
    $stages = class_exists( 'PN_CUSTOMERS_MANAGER_Clients' )
      ? PN_CUSTOMERS_MANAGER_Clients::get_stages()
      : [ 'New', 'Contacted', 'Qualified', 'Proposal', 'Negotiation', 'Won', 'Lost' ];
    $stored = get_option( self::OPTION_PROBABILITIES, [] );
    $stored = is_array( $stored ) ? $stored : [];
    $open   = array_values( array_filter( $stages, function ( $stage ) {
      return ! in_array( strtolower( $stage ), [ 'won', 'lost' ], true );
    } ) );
    $result = [];
    foreach ( $stages as $stage ) {
      if ( isset( $stored[ $stage ] ) ) {
        $result[ $stage ] = max( 0, min( 100, absint( $stored[ $stage ] ) ) );
      } elseif ( 'won' === strtolower( $stage ) ) {
        $result[ $stage ] = 100;
      } elseif ( 'lost' === strtolower( $stage ) ) {
        $result[ $stage ] = 0;
      } else {
        $position         = array_search( $stage, $open, true );
        $result[ $stage ] = count( $open ) > 1
          ? (int) round( 10 + ( 80 * $position / ( count( $open ) - 1 ) ) )
          : 50;
      }
    }
    return $result;
  }

  /**
   * Pipeline cards grouped by stage, with deal value, weighted value and
   * expected close date. Value comes from the pn_cm_client_deal_value
   * user meta edited on the Pipeline screen.
   *
   * @return array stage => [ 'clients' => [...], 'value' => float, 'weighted' => float ]
   */
  public static function pipeline_data() {
    $stages        = class_exists( 'PN_CUSTOMERS_MANAGER_Clients' )
      ? PN_CUSTOMERS_MANAGER_Clients::get_stages()
      : array_keys( self::stage_probabilities() );
    $probabilities = self::stage_probabilities();
    $data          = [];
    foreach ( $stages as $stage ) {
      $data[ $stage ] = [ 'clients' => [], 'value' => 0.0, 'weighted' => 0.0 ];
    }
    foreach ( self::client_ids() as $user_id ) {
      $user  = get_userdata( $user_id );
      $stage = (string) get_user_meta( $user_id, 'pn_cm_client_stage', true );
      if ( ! $user || ! isset( $data[ $stage ] ) ) {
        continue;
      }
      $value    = (float) get_user_meta( $user_id, self::META_DEAL_VALUE, true );
      $weighted = $value * ( $probabilities[ $stage ] ?? 0 ) / 100;
      $data[ $stage ]['clients'][] = [
        'id'             => $user_id,
        'name'           => $user->display_name,
        'score'          => self::get_score( $user_id ),
        'value'          => $value,
        'weighted'       => $weighted,
        'expected_close' => (string) get_user_meta( $user_id, self::META_EXPECTED_CLOSE, true ),
      ];
      $data[ $stage ]['value']    += $value;
      $data[ $stage ]['weighted'] += $weighted;
    }
    return $data;
  }

  /**
   * Weighted forecast: total plus the next six months by expected close
   * date, with an undated bucket. Won deals count at 100%, Lost at 0%
   * through their stage probability.
   *
   * @param array $pipeline pipeline_data() output.
   * @return array total + months (Y-m => weighted) + undated.
   */
  public static function forecast( $pipeline ) {
    $months = [];
    for ( $i = 0; $i < 6; $i++ ) {
      $months[ gmdate( 'Y-m', strtotime( '+' . $i . ' months', strtotime( gmdate( 'Y-m-01' ) ) ) ) ] = 0.0;
    }
    $total   = 0.0;
    $undated = 0.0;
    foreach ( $pipeline as $column ) {
      foreach ( $column['clients'] as $client ) {
        $total += $client['weighted'];
        $month  = substr( (string) $client['expected_close'], 0, 7 );
        if ( isset( $months[ $month ] ) ) {
          $months[ $month ] += $client['weighted'];
        } elseif ( '' === $month || $month < gmdate( 'Y-m' ) ) {
          $undated += $client['weighted'];
        }
      }
    }
    return [ 'total' => $total, 'months' => $months, 'undated' => $undated ];
  }

  /**
   * Format money with the existing budget currency settings.
   *
   * @param float $amount Amount.
   * @return string
   */
  public static function money( $amount ) {
    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Post_Type_Budget' )
      && method_exists( 'PN_CUSTOMERS_MANAGER_Post_Type_Budget', 'format_currency' ) ) {
      return PN_CUSTOMERS_MANAGER_Post_Type_Budget::format_currency( $amount );
    }
    return number_format_i18n( $amount, 2 );
  }

  /**
   * Move one client to a configured stage. Shared by the drag-and-drop
   * AJAX endpoint and the no-JS move form.
   *
   * @param int    $client_id Client user ID.
   * @param string $stage     Target stage name.
   * @return bool
   */
  public static function move_client_stage( $client_id, $stage ) {
    $stages = class_exists( 'PN_CUSTOMERS_MANAGER_Clients' )
      ? PN_CUSTOMERS_MANAGER_Clients::get_stages()
      : array_keys( self::stage_probabilities() );
    if ( ! in_array( $stage, $stages, true ) || '' === (string) get_user_meta( $client_id, 'pn_cm_client_stage', true ) ) {
      return false;
    }
    update_user_meta( $client_id, 'pn_cm_client_stage', $stage );
    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
      PN_CUSTOMERS_MANAGER_Clients::invalidate_stage_counts_cache();
    }
    return true;
  }

  // ── Assisted duplicate merge ────────────────────────────────────────

  /**
   * Merge duplicate clients into the chosen primary: fill empty meta,
   * union tags, append notes, reassign budgets/invoices, tasks,
   * appointments and media attachments, then move each duplicate to the
   * CRM trash (stage meta removed so it leaves every CRM list, merged
   * markers stored; the WordPress user itself is kept, since WordPress
   * has no user trash and deleting accounts is irreversible — an
   * administrator can delete the emptied user afterwards if wanted).
   * Administrator duplicates are never trashed automatically.
   *
   * @param int   $primary_id   Keeper user ID.
   * @param int[] $duplicate_ids Duplicate user IDs (same duplicate group).
   * @return array merged count + skipped count.
   */
  public static function merge_duplicates( $primary_id, $duplicate_ids ) {
    global $wpdb;
    $merged  = 0;
    $skipped = 0;
    $copy_meta = [
      'phone', 'billing_phone', 'first_name', 'last_name', 'billing_company',
      'billing_address_1', 'billing_city', 'billing_state', 'billing_postcode',
      'billing_country', 'pn_cm_client_cif', 'pn_cm_client_source',
      'pn_customers_manager_client_company', 'pn_customers_manager_client_job_title',
      'pn_customers_manager_client_industry', 'pn_customers_manager_client_website',
      'pn_customers_manager_client_city', 'pn_customers_manager_client_address',
      'pn_customers_manager_client_country', self::META_DEAL_VALUE, self::META_EXPECTED_CLOSE,
    ];
    foreach ( $duplicate_ids as $duplicate_id ) {
      $duplicate_id = absint( $duplicate_id );
      $duplicate    = get_userdata( $duplicate_id );
      if ( ! $duplicate || $duplicate_id === $primary_id ) {
        $skipped++;
        continue;
      }
      foreach ( $copy_meta as $meta_key ) {
        if ( '' === (string) get_user_meta( $primary_id, $meta_key, true ) ) {
          $value = get_user_meta( $duplicate_id, $meta_key, true );
          if ( '' !== (string) $value ) {
            update_user_meta( $primary_id, $meta_key, $value );
          }
        }
      }
      // Union tags.
      $tags = array_values( array_unique( array_merge(
        self::normalize_tags( get_user_meta( $primary_id, 'pn_customers_manager_client_tags', true ) ),
        self::normalize_tags( get_user_meta( $duplicate_id, 'pn_customers_manager_client_tags', true ) ),
        self::normalize_tags( get_user_meta( $duplicate_id, 'pn_cm_user_tags', true ) )
      ) ) );
      if ( $tags ) {
        update_user_meta( $primary_id, 'pn_customers_manager_client_tags', $tags );
      }
      // Append notes instead of overwriting.
      foreach ( [ 'pn_customers_manager_client_notes', 'pn_cm_user_notes' ] as $notes_key ) {
        $duplicate_notes = trim( (string) get_user_meta( $duplicate_id, $notes_key, true ) );
        if ( '' !== $duplicate_notes ) {
          $primary_notes = trim( (string) get_user_meta( $primary_id, $notes_key, true ) );
          $merged_notes  = $primary_notes
            ? $primary_notes . "\n\n" . $duplicate_notes
            : $duplicate_notes;
          update_user_meta( $primary_id, $notes_key, $merged_notes );
        }
      }
      // Documents: budgets/invoices store a user client as user_<id> in
      // their organization meta (a bare numeric value means an
      // organization in this plugin, so it is never touched here).
      foreach ( [ 'pn_cm_budget_organization_id', 'pn_cm_invoice_organization_id' ] as $doc_meta ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reassign documents of the merged duplicate.
        $wpdb->query( $wpdb->prepare(
          "UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_key = %s AND meta_value = %s",
          'user_' . $primary_id,
          $doc_meta,
          'user_' . $duplicate_id
        ) );
      }
      // Tasks/appointments linked through the shared client key.
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reassign linked tasks/appointments.
      $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_key = 'pn_cm_linked_client' AND meta_value = %s",
        'user_' . $primary_id,
        'user_' . $duplicate_id
      ) );
      // Media attachments and CRM documents authored by the duplicate.
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reassign authored documents/attachments only.
      $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->posts} SET post_author = %d WHERE post_author = %d AND post_type IN ('attachment', 'pn_cm_budget', 'pn_cm_invoice')",
        $primary_id,
        $duplicate_id
      ) );
      clean_user_cache( $primary_id );

      if ( in_array( 'administrator', (array) $duplicate->roles, true ) ) {
        $skipped++;
        continue;
      }
      // CRM trash: out of every CRM list, markers kept for audit/undo.
      delete_user_meta( $duplicate_id, 'pn_cm_client_stage' );
      update_user_meta( $duplicate_id, self::META_MERGED_INTO, $primary_id );
      update_user_meta( $duplicate_id, self::META_MERGED_AT, current_time( 'mysql' ) );
      $merged++;
    }
    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
      PN_CUSTOMERS_MANAGER_Clients::invalidate_stage_counts_cache();
    }
    return [ 'merged' => $merged, 'skipped' => $skipped ];
  }

  // ── Admin screens ───────────────────────────────────────────────────

  /**
   * Register Automations, Pipeline and Duplicates submenus.
   */
  public static function register_admin_pages() {
    add_submenu_page(
      'pn_customers_manager_options',
      esc_html__( 'Automations', 'pn-customers-manager' ),
      esc_html__( 'Automations', 'pn-customers-manager' ),
      'pn_cm_manage_crm',
      'pn_customers_manager_automations',
      [ __CLASS__, 'render_automations_page' ]
    );
    add_submenu_page(
      'pn_customers_manager_options',
      esc_html__( 'Pipeline', 'pn-customers-manager' ),
      esc_html__( 'Pipeline', 'pn-customers-manager' ),
      'pn_cm_manage_crm',
      'pn_customers_manager_pipeline',
      [ __CLASS__, 'render_pipeline_page' ]
    );
    add_submenu_page(
      'pn_customers_manager_options',
      esc_html__( 'Duplicates', 'pn-customers-manager' ),
      esc_html__( 'Duplicates', 'pn-customers-manager' ),
      'pn_cm_manage_crm',
      'pn_customers_manager_duplicates',
      [ __CLASS__, 'render_duplicates_page' ]
    );
  }

  /**
   * Enqueue phase 2 assets only on its own screens.
   *
   * @param string $hook Current admin page hook.
   */
  public static function enqueue_admin_assets( $hook ) {
    $pages = [
      'pn-customers-manager_page_pn_customers_manager_automations',
      'pn-customers-manager_page_pn_customers_manager_pipeline',
      'pn-customers-manager_page_pn_customers_manager_duplicates',
    ];
    if ( ! in_array( $hook, $pages, true ) ) {
      return;
    }
    $version = defined( 'PN_CUSTOMERS_MANAGER_VERSION' ) ? PN_CUSTOMERS_MANAGER_VERSION : '1.0.0';
    wp_enqueue_style(
      'pn-customers-manager-phase2',
      PN_CUSTOMERS_MANAGER_URL . 'assets/css/admin/pn-customers-manager-phase2.css',
      [],
      $version
    );
    wp_enqueue_script(
      'pn-customers-manager-phase2',
      PN_CUSTOMERS_MANAGER_URL . 'assets/js/admin/pn-customers-manager-phase2.js',
      [],
      $version,
      true
    );
    wp_localize_script( 'pn-customers-manager-phase2', 'pnCmPhase2', [
      'ajaxUrl' => admin_url( 'admin-ajax.php' ),
      'nonce'   => wp_create_nonce( 'pn_cm_pipeline_move_stage' ),
    ] );
  }

  /**
   * One-shot admin notice after a phase 2 form handler redirects back.
   * The message is a fixed code, never user input.
   */
  public static function render_admin_notice() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice code set by our own redirect.
    $code = isset( $_GET['pn_cm_phase2_notice'] ) ? sanitize_key( wp_unslash( $_GET['pn_cm_phase2_notice'] ) ) : '';
    $messages = [
      'automation_saved'   => __( 'Automation saved.', 'pn-customers-manager' ),
      'automation_deleted' => __( 'Automation deleted.', 'pn-customers-manager' ),
      'queue_processed'    => __( 'Automation queue processed.', 'pn-customers-manager' ),
      'probabilities_saved' => __( 'Stage probabilities saved.', 'pn-customers-manager' ),
      'card_saved'         => __( 'Pipeline card saved.', 'pn-customers-manager' ),
      'card_moved'         => __( 'Client moved to the selected stage.', 'pn-customers-manager' ),
      'scores_recalculated' => __( 'Lead scores recalculated.', 'pn-customers-manager' ),
      'duplicates_merged'  => __( 'Duplicates merged into the selected primary client.', 'pn-customers-manager' ),
      'error'              => __( 'The action could not be completed. Check the form and try again.', 'pn-customers-manager' ),
    ];
    if ( isset( $messages[ $code ] ) ) {
      printf(
        '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
        'error' === $code ? 'error' : 'success',
        esc_html( $messages[ $code ] )
      );
    }
  }

  /**
   * Redirect back to a phase 2 screen with a notice code.
   *
   * @param string $page Screen slug.
   * @param string $code Notice code.
   */
  private static function redirect_with_notice( $page, $code ) {
    wp_safe_redirect( add_query_arg( [
      'page'                => $page,
      'pn_cm_phase2_notice' => $code,
    ], admin_url( 'admin.php' ) ) );
    exit;
  }

  /**
   * Guard shared by every form handler: capability + nonce or die.
   *
   * @param string $nonce_action Nonce action name.
   */
  private static function guard_form( $nonce_action ) {
    if ( ! self::can_manage() ) {
      wp_die( esc_html__( 'You do not have permission to do this.', 'pn-customers-manager' ) );
    }
    check_admin_referer( $nonce_action );
  }

  /**
   * Automations screen: list, builder form and execution log.
   */
  public static function render_automations_page() {
    if ( ! self::can_manage() ) {
      wp_die( esc_html__( 'You do not have permission to view this page.', 'pn-customers-manager' ) );
    }
    global $wpdb;
    $automations = self::get_automations();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only edit selection.
    $edit_id = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
    $editing = $automations[ $edit_id ] ?? null;
    $steps   = $editing['steps'] ?? [];
    // Always offer blank rows so steps can be added without JavaScript.
    while ( count( $steps ) < 6 ) {
      $steps[] = [ 'type' => '' ];
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom log table, latest rows. Static query text with no input; only the internal table name is concatenated (%i needs WP 6.2+, this plugin supports WP 5.9+).
    $log_rows = $wpdb->get_results( 'SELECT * FROM ' . self::log_table() . ' ORDER BY id DESC LIMIT 50' );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom queue table count. Static query text with no input; only the internal table name is concatenated (%i needs WP 6.2+, this plugin supports WP 5.9+).
    $pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . self::queue_table() . " WHERE status = 'pending'" );
    ?>
    <div class="wrap pn-cm-phase2">
      <h1><?php esc_html_e( 'Automations', 'pn-customers-manager' ); ?></h1>
      <p><?php esc_html_e( 'Shared PN automation engine: a trigger starts an ordered list of steps for one client. Steps run from a cron queue (every five minutes) and each run/step is idempotent, so the same event never sends twice.', 'pn-customers-manager' ); ?></p>
      <p>
        <?php
        if ( class_exists( 'MAILPN_Mailing' ) ) {
          esc_html_e( 'MailPN is active: send-email steps go through MailPN (SMTP, suppression list and tracking).', 'pn-customers-manager' );
        } else {
          esc_html_e( 'MailPN is not active: send-email steps fall back to wp_mail(). The fallback does not apply MailPN suppression or tracking; activate MailPN for production sending.', 'pn-customers-manager' );
        }
        echo ' ';
        if ( post_type_exists( 'pn_tasks_task' ) ) {
          esc_html_e( 'PN Tasks Manager is active: create-task steps create PN Tasks tasks.', 'pn-customers-manager' );
        } else {
          esc_html_e( 'PN Tasks Manager is not active: create-task steps create private CRM tasks instead.', 'pn-customers-manager' );
        }
        ?>
      </p>

      <h2><?php esc_html_e( 'Your automations', 'pn-customers-manager' ); ?></h2>
      <?php if ( empty( $automations ) ) : ?>
        <p><?php esc_html_e( 'No automations yet. Create the first one below.', 'pn-customers-manager' ); ?></p>
      <?php else : ?>
        <table class="widefat striped">
          <thead><tr>
            <th><?php esc_html_e( 'Name', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Trigger', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Steps', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Status', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Actions', 'pn-customers-manager' ); ?></th>
          </tr></thead>
          <tbody>
          <?php foreach ( $automations as $automation ) : ?>
            <tr>
              <td><strong><?php echo esc_html( $automation['name'] ); ?></strong></td>
              <td><?php echo esc_html( self::triggers()[ $automation['trigger'] ] ?? $automation['trigger'] ); ?>
                <?php if ( ! empty( $automation['trigger_value'] ) ) : ?>
                  (<?php echo esc_html( $automation['trigger_value'] ); ?>)
                <?php endif; ?>
              </td>
              <td><?php echo esc_html( count( $automation['steps'] ?? [] ) ); ?></td>
              <td><?php echo ! empty( $automation['enabled'] ) ? esc_html__( 'Enabled', 'pn-customers-manager' ) : esc_html__( 'Disabled', 'pn-customers-manager' ); ?></td>
              <td>
                <a class="button" href="<?php echo esc_url( add_query_arg( [ 'page' => 'pn_customers_manager_automations', 'edit' => $automation['id'] ], admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'pn-customers-manager' ); ?></a>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pn-cm-phase2-inline-form">
                  <input type="hidden" name="action" value="pn_cm_automation_toggle" />
                  <input type="hidden" name="automation_id" value="<?php echo esc_attr( $automation['id'] ); ?>" />
                  <?php wp_nonce_field( 'pn_cm_automation_toggle' ); ?>
                  <button type="submit" class="button"><?php echo ! empty( $automation['enabled'] ) ? esc_html__( 'Disable', 'pn-customers-manager' ) : esc_html__( 'Enable', 'pn-customers-manager' ); ?></button>
                </form>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pn-cm-phase2-inline-form" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this automation? Queued runs for it will be discarded.', 'pn-customers-manager' ) ); ?>');">
                  <input type="hidden" name="action" value="pn_cm_automation_delete" />
                  <input type="hidden" name="automation_id" value="<?php echo esc_attr( $automation['id'] ); ?>" />
                  <?php wp_nonce_field( 'pn_cm_automation_delete' ); ?>
                  <button type="submit" class="button"><?php esc_html_e( 'Delete', 'pn-customers-manager' ); ?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>

      <h2><?php echo $editing ? esc_html__( 'Edit automation', 'pn-customers-manager' ) : esc_html__( 'New automation', 'pn-customers-manager' ); ?></h2>
      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="pn_cm_automation_save" />
        <input type="hidden" name="automation_id" value="<?php echo esc_attr( $editing['id'] ?? '' ); ?>" />
        <?php wp_nonce_field( 'pn_cm_automation_save' ); ?>
        <table class="form-table">
          <tr>
            <th><label for="pn-cm-automation-name"><?php esc_html_e( 'Name', 'pn-customers-manager' ); ?></label></th>
            <td><input id="pn-cm-automation-name" type="text" name="name" class="regular-text" required value="<?php echo esc_attr( $editing['name'] ?? '' ); ?>" /></td>
          </tr>
          <tr>
            <th><label for="pn-cm-automation-trigger"><?php esc_html_e( 'Trigger', 'pn-customers-manager' ); ?></label></th>
            <td>
              <select id="pn-cm-automation-trigger" name="trigger">
                <?php foreach ( self::triggers() as $slug => $label ) : ?>
                  <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $editing['trigger'] ?? '', $slug ); ?>><?php echo esc_html( $label ); ?></option>
                <?php endforeach; ?>
              </select>
              <p class="description"><?php esc_html_e( 'Campaign triggers need MailPN open/click tracking; booking needs PN Tasks Manager; enrolment needs PN Learning Manager.', 'pn-customers-manager' ); ?></p>
            </td>
          </tr>
          <tr>
            <th><label for="pn-cm-automation-trigger-value"><?php esc_html_e( 'Trigger value (optional)', 'pn-customers-manager' ); ?></label></th>
            <td>
              <input id="pn-cm-automation-trigger-value" type="text" name="trigger_value" class="regular-text" value="<?php echo esc_attr( $editing['trigger_value'] ?? '' ); ?>" />
              <p class="description"><?php esc_html_e( 'Tag name for "Tag added", campaign ID for campaign triggers, course ID for enrolment, stage name for "Client created". Leave empty to match every event.', 'pn-customers-manager' ); ?></p>
            </td>
          </tr>
          <tr>
            <th><?php esc_html_e( 'Enabled', 'pn-customers-manager' ); ?></th>
            <td><label><input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $editing['enabled'] ) || ! $editing ); ?> /> <?php esc_html_e( 'Run this automation when its trigger fires', 'pn-customers-manager' ); ?></label></td>
          </tr>
        </table>

        <h3><?php esc_html_e( 'Steps (run in order; empty rows are ignored)', 'pn-customers-manager' ); ?></h3>
        <p class="description"><?php esc_html_e( 'Placeholders in email/task text: {first_name}, {name}, {site_name}. Use the up/down buttons to reorder steps.', 'pn-customers-manager' ); ?></p>
        <div id="pn-cm-automation-steps">
        <?php foreach ( $steps as $i => $step ) : ?>
          <fieldset class="pn-cm-phase2-step">
            <legend>
              <?php
              /* translators: %d: step number */
              echo esc_html( sprintf( __( 'Step %d', 'pn-customers-manager' ), $i + 1 ) );
              ?>
              <button type="button" class="button button-small pn-cm-step-up"><?php esc_html_e( 'Move up', 'pn-customers-manager' ); ?></button>
              <button type="button" class="button button-small pn-cm-step-down"><?php esc_html_e( 'Move down', 'pn-customers-manager' ); ?></button>
            </legend>
            <label><?php esc_html_e( 'Action', 'pn-customers-manager' ); ?>
              <select name="steps[<?php echo esc_attr( $i ); ?>][type]" class="pn-cm-step-type">
                <option value=""><?php esc_html_e( '— No step —', 'pn-customers-manager' ); ?></option>
                <?php foreach ( self::actions() as $slug => $label ) : ?>
                  <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $step['type'] ?? '', $slug ); ?>><?php echo esc_html( $label ); ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label><?php esc_html_e( 'Email subject', 'pn-customers-manager' ); ?>
              <input type="text" name="steps[<?php echo esc_attr( $i ); ?>][subject]" class="regular-text" value="<?php echo esc_attr( $step['subject'] ?? '' ); ?>" />
            </label>
            <label><?php esc_html_e( 'Email body', 'pn-customers-manager' ); ?>
              <textarea name="steps[<?php echo esc_attr( $i ); ?>][body]" rows="3" class="large-text"><?php echo esc_textarea( $step['body'] ?? '' ); ?></textarea>
            </label>
            <label><?php esc_html_e( 'Task title', 'pn-customers-manager' ); ?>
              <input type="text" name="steps[<?php echo esc_attr( $i ); ?>][title]" class="regular-text" value="<?php echo esc_attr( $step['title'] ?? '' ); ?>" />
            </label>
            <label><?php esc_html_e( 'Task due in (days)', 'pn-customers-manager' ); ?>
              <input type="number" min="0" max="365" name="steps[<?php echo esc_attr( $i ); ?>][due_days]" value="<?php echo esc_attr( $step['due_days'] ?? 0 ); ?>" />
            </label>
            <label><?php esc_html_e( 'Tag', 'pn-customers-manager' ); ?>
              <input type="text" name="steps[<?php echo esc_attr( $i ); ?>][tag]" value="<?php echo esc_attr( $step['tag'] ?? '' ); ?>" />
            </label>
            <label><?php esc_html_e( 'Wait (days)', 'pn-customers-manager' ); ?>
              <input type="number" min="0" max="365" name="steps[<?php echo esc_attr( $i ); ?>][days]" value="<?php echo esc_attr( $step['days'] ?? 0 ); ?>" />
            </label>
          </fieldset>
        <?php endforeach; ?>
        </div>
        <p><button type="button" class="button" id="pn-cm-add-step"><?php esc_html_e( 'Add step', 'pn-customers-manager' ); ?></button></p>
        <?php submit_button( $editing ? __( 'Save automation', 'pn-customers-manager' ) : __( 'Create automation', 'pn-customers-manager' ) ); ?>
      </form>

      <h2><?php esc_html_e( 'Execution log', 'pn-customers-manager' ); ?></h2>
      <p>
        <?php
        /* translators: %d: number of pending queue runs */
        echo esc_html( sprintf( __( 'Pending queue runs: %d', 'pn-customers-manager' ), $pending ) );
        ?>
      </p>
      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="pn_cm_automation_run_queue" />
        <?php wp_nonce_field( 'pn_cm_automation_run_queue' ); ?>
        <?php submit_button( __( 'Run queue now', 'pn-customers-manager' ), 'secondary', 'submit', false ); ?>
      </form>
      <?php if ( empty( $log_rows ) ) : ?>
        <p><?php esc_html_e( 'No automation steps have run yet.', 'pn-customers-manager' ); ?></p>
      <?php else : ?>
        <table class="widefat striped">
          <thead><tr>
            <th><?php esc_html_e( 'Date', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Automation', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Client ID', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Step', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Action', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Status', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Detail', 'pn-customers-manager' ); ?></th>
          </tr></thead>
          <tbody>
          <?php foreach ( $log_rows as $row ) : ?>
            <tr>
              <td><?php echo esc_html( $row->created_at ); ?></td>
              <td><?php echo esc_html( $automations[ $row->automation_id ]['name'] ?? $row->automation_id ); ?></td>
              <td><?php echo esc_html( $row->client_id ); ?></td>
              <td><?php echo esc_html( (int) $row->step_index + 1 ); ?></td>
              <td><?php echo esc_html( self::actions()[ $row->action ] ?? $row->action ); ?></td>
              <td><?php echo esc_html( $row->status ); ?></td>
              <td><?php echo esc_html( $row->detail ); ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
    <?php
  }

  /**
   * Save (create/update) an automation from the builder form.
   */
  public static function handle_automation_save() {
    self::guard_form( 'pn_cm_automation_save' );
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in guard_form().
    $name          = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
    $trigger       = isset( $_POST['trigger'] ) ? sanitize_key( wp_unslash( $_POST['trigger'] ) ) : '';
    $trigger_value = isset( $_POST['trigger_value'] ) ? sanitize_text_field( wp_unslash( $_POST['trigger_value'] ) ) : '';
    $enabled       = ! empty( $_POST['enabled'] );
    $id            = isset( $_POST['automation_id'] ) ? sanitize_key( wp_unslash( $_POST['automation_id'] ) ) : '';
    $raw_steps     = isset( $_POST['steps'] ) && is_array( $_POST['steps'] ) ? wp_unslash( $_POST['steps'] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field sanitized below.
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    if ( '' === $name || ! isset( self::triggers()[ $trigger ] ) ) {
      self::redirect_with_notice( 'pn_customers_manager_automations', 'error' );
    }
    $steps = [];
    foreach ( $raw_steps as $raw_step ) {
      if ( ! is_array( $raw_step ) ) {
        continue;
      }
      $type = sanitize_key( (string) ( $raw_step['type'] ?? '' ) );
      if ( ! isset( self::actions()[ $type ] ) ) {
        continue;
      }
      $steps[] = [
        'type'     => $type,
        'subject'  => sanitize_text_field( (string) ( $raw_step['subject'] ?? '' ) ),
        'body'     => wp_kses_post( (string) ( $raw_step['body'] ?? '' ) ),
        'title'    => sanitize_text_field( (string) ( $raw_step['title'] ?? '' ) ),
        'due_days' => max( 0, min( 365, absint( $raw_step['due_days'] ?? 0 ) ) ),
        'tag'      => sanitize_text_field( (string) ( $raw_step['tag'] ?? '' ) ),
        'days'     => max( 0, min( 365, absint( $raw_step['days'] ?? 0 ) ) ),
      ];
    }
    $automations = self::get_automations();
    if ( '' === $id || ! isset( $automations[ $id ] ) ) {
      $id = 'auto_' . substr( md5( uniqid( '', true ) ), 0, 10 );
    }
    $automations[ $id ] = [
      'id'            => $id,
      'name'          => $name,
      'trigger'       => $trigger,
      'trigger_value' => $trigger_value,
      'enabled'       => $enabled,
      'steps'         => $steps,
    ];
    self::save_automations( $automations );
    self::redirect_with_notice( 'pn_customers_manager_automations', 'automation_saved' );
  }

  /**
   * Delete an automation. Queued runs for it finish as discarded.
   */
  public static function handle_automation_delete() {
    self::guard_form( 'pn_cm_automation_delete' );
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard_form().
    $id          = isset( $_POST['automation_id'] ) ? sanitize_key( wp_unslash( $_POST['automation_id'] ) ) : '';
    $automations = self::get_automations();
    unset( $automations[ $id ] );
    self::save_automations( $automations );
    self::redirect_with_notice( 'pn_customers_manager_automations', 'automation_deleted' );
  }

  /**
   * Enable/disable an automation.
   */
  public static function handle_automation_toggle() {
    self::guard_form( 'pn_cm_automation_toggle' );
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard_form().
    $id          = isset( $_POST['automation_id'] ) ? sanitize_key( wp_unslash( $_POST['automation_id'] ) ) : '';
    $automations = self::get_automations();
    if ( isset( $automations[ $id ] ) ) {
      $automations[ $id ]['enabled'] = empty( $automations[ $id ]['enabled'] );
      self::save_automations( $automations );
    }
    self::redirect_with_notice( 'pn_customers_manager_automations', 'automation_saved' );
  }

  /**
   * Run the queue immediately instead of waiting for cron.
   */
  public static function handle_run_queue() {
    self::guard_form( 'pn_cm_automation_run_queue' );
    self::process_queue( 100 );
    self::redirect_with_notice( 'pn_customers_manager_automations', 'queue_processed' );
  }

  /**
   * Pipeline screen: kanban by stage, weighted forecast, stage
   * probabilities and lead-score summary.
   */
  public static function render_pipeline_page() {
    if ( ! self::can_manage() ) {
      wp_die( esc_html__( 'You do not have permission to view this page.', 'pn-customers-manager' ) );
    }
    $pipeline      = self::pipeline_data();
    $probabilities = self::stage_probabilities();
    $forecast      = self::forecast( $pipeline );
    $stages        = array_keys( $pipeline );
    ?>
    <div class="wrap pn-cm-phase2">
      <h1><?php esc_html_e( 'Pipeline', 'pn-customers-manager' ); ?></h1>
      <p><?php esc_html_e( 'Drag a card to another stage, or use its move form. Set a deal value and expected close date on each card; the forecast weights every deal by its stage probability.', 'pn-customers-manager' ); ?></p>

      <div class="pn-cm-phase2-forecast">
        <div class="pn-cm-phase2-forecast-total">
          <strong><?php esc_html_e( 'Weighted forecast (total)', 'pn-customers-manager' ); ?></strong>
          <span><?php echo esc_html( self::money( $forecast['total'] ) ); ?></span>
        </div>
        <?php foreach ( $forecast['months'] as $month => $amount ) : ?>
          <div>
            <strong><?php echo esc_html( date_i18n( 'M Y', strtotime( $month . '-01' ) ) ); ?></strong>
            <span><?php echo esc_html( self::money( $amount ) ); ?></span>
          </div>
        <?php endforeach; ?>
        <div>
          <strong><?php esc_html_e( 'No close date / overdue', 'pn-customers-manager' ); ?></strong>
          <span><?php echo esc_html( self::money( $forecast['undated'] ) ); ?></span>
        </div>
      </div>

      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pn-cm-phase2-probabilities">
        <input type="hidden" name="action" value="pn_cm_pipeline_save_probabilities" />
        <?php wp_nonce_field( 'pn_cm_pipeline_save_probabilities' ); ?>
        <strong><?php esc_html_e( 'Stage probability (%)', 'pn-customers-manager' ); ?></strong>
        <?php foreach ( $stages as $stage_index => $stage ) : ?>
          <label><?php echo esc_html( $stage ); ?>
            <input type="hidden" name="probability_stages[<?php echo esc_attr( $stage_index ); ?>]" value="<?php echo esc_attr( $stage ); ?>" />
            <input type="number" min="0" max="100" name="probabilities[<?php echo esc_attr( $stage_index ); ?>]" value="<?php echo esc_attr( $probabilities[ $stage ] ); ?>" />
          </label>
        <?php endforeach; ?>
        <?php submit_button( __( 'Save probabilities', 'pn-customers-manager' ), 'secondary', 'submit', false ); ?>
      </form>

      <div class="pn-cm-phase2-kanban">
      <?php foreach ( $pipeline as $stage => $column ) : ?>
        <section class="pn-cm-phase2-column" data-stage="<?php echo esc_attr( $stage ); ?>">
          <header>
            <h2><?php echo esc_html( $stage ); ?> (<?php echo esc_html( count( $column['clients'] ) ); ?>)</h2>
            <p>
              <?php
              /* translators: 1: total deal value, 2: weighted value, 3: stage probability */
              echo esc_html( sprintf( __( 'Value %1$s · Weighted %2$s (%3$d%%)', 'pn-customers-manager' ), self::money( $column['value'] ), self::money( $column['weighted'] ), $probabilities[ $stage ] ) );
              ?>
            </p>
          </header>
          <div class="pn-cm-phase2-cards">
          <?php foreach ( $column['clients'] as $client ) : ?>
            <article class="pn-cm-phase2-card" draggable="true" data-client-id="<?php echo esc_attr( $client['id'] ); ?>">
              <strong><?php echo esc_html( $client['name'] ); ?></strong>
              <span class="pn-cm-phase2-score" title="<?php esc_attr_e( 'Lead score', 'pn-customers-manager' ); ?>"><?php echo esc_html( $client['score'] ); ?></span>
              <div>
                <?php
                /* translators: 1: deal value, 2: weighted value */
                echo esc_html( sprintf( __( '%1$s · weighted %2$s', 'pn-customers-manager' ), self::money( $client['value'] ), self::money( $client['weighted'] ) ) );
                ?>
              </div>
              <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="pn_cm_pipeline_save_card" />
                <input type="hidden" name="client_id" value="<?php echo esc_attr( $client['id'] ); ?>" />
                <?php wp_nonce_field( 'pn_cm_pipeline_save_card' ); ?>
                <label><?php esc_html_e( 'Deal value', 'pn-customers-manager' ); ?>
                  <input type="number" step="0.01" min="0" name="deal_value" value="<?php echo esc_attr( $client['value'] ); ?>" />
                </label>
                <label><?php esc_html_e( 'Expected close', 'pn-customers-manager' ); ?>
                  <input type="date" name="expected_close" value="<?php echo esc_attr( $client['expected_close'] ); ?>" />
                </label>
                <button type="submit" class="button button-small"><?php esc_html_e( 'Save', 'pn-customers-manager' ); ?></button>
              </form>
              <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="pn_cm_pipeline_move" />
                <input type="hidden" name="client_id" value="<?php echo esc_attr( $client['id'] ); ?>" />
                <?php wp_nonce_field( 'pn_cm_pipeline_move' ); ?>
                <label><?php esc_html_e( 'Move to', 'pn-customers-manager' ); ?>
                  <select name="stage">
                    <?php foreach ( $stages as $target ) : ?>
                      <option value="<?php echo esc_attr( $target ); ?>" <?php selected( $stage, $target ); ?>><?php echo esc_html( $target ); ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <button type="submit" class="button button-small"><?php esc_html_e( 'Move', 'pn-customers-manager' ); ?></button>
              </form>
            </article>
          <?php endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>
      </div>

      <h2><?php esc_html_e( 'Lead scoring', 'pn-customers-manager' ); ?></h2>
      <p><?php esc_html_e( 'Score 0-100 from activity: MailPN opens (2 points each, max 20), MailPN clicks (5 each, max 30), bookings (10 each, max 30) and recency of the latest activity (up to 20). Recalculated daily by cron and on demand here; the score also shows in the clients list and client detail.', 'pn-customers-manager' ); ?></p>
      <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="pn_cm_lead_score_recalculate" />
        <?php wp_nonce_field( 'pn_cm_lead_score_recalculate' ); ?>
        <?php submit_button( __( 'Recalculate all scores now', 'pn-customers-manager' ), 'secondary', 'submit', false ); ?>
      </form>
      <?php
      $top = [];
      foreach ( $pipeline as $stage => $column ) {
        foreach ( $column['clients'] as $client ) {
          $client['stage'] = $stage;
          $top[] = $client;
        }
      }
      usort( $top, function ( $a, $b ) {
        return $b['score'] - $a['score'];
      } );
      $top = array_slice( $top, 0, 20 );
      ?>
      <?php if ( $top ) : ?>
        <table class="widefat striped">
          <thead><tr>
            <th><?php esc_html_e( 'Client', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Stage', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Lead score', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Opens / Clicks / Bookings', 'pn-customers-manager' ); ?></th>
          </tr></thead>
          <tbody>
          <?php foreach ( $top as $client ) :
            $breakdown = get_user_meta( $client['id'], self::META_SCORE_BREAKDOWN, true );
            $breakdown = is_array( $breakdown ) ? $breakdown : [];
            ?>
            <tr>
              <td><?php echo esc_html( $client['name'] ); ?></td>
              <td><?php echo esc_html( $client['stage'] ); ?></td>
              <td><strong><?php echo esc_html( $client['score'] ); ?></strong></td>
              <td><?php echo esc_html( absint( $breakdown['opens'] ?? 0 ) . ' / ' . absint( $breakdown['clicks'] ?? 0 ) . ' / ' . absint( $breakdown['bookings'] ?? 0 ) ); ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
    <?php
  }

  /**
   * Save stage probabilities.
   */
  public static function handle_save_probabilities() {
    self::guard_form( 'pn_cm_pipeline_save_probabilities' );
    // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in guard_form(); values clamped below.
    $raw        = isset( $_POST['probabilities'] ) && is_array( $_POST['probabilities'] ) ? wp_unslash( $_POST['probabilities'] ) : [];
    $raw_stages = isset( $_POST['probability_stages'] ) && is_array( $_POST['probability_stages'] ) ? wp_unslash( $_POST['probability_stages'] ) : [];
    $stages     = class_exists( 'PN_CUSTOMERS_MANAGER_Clients' )
      ? PN_CUSTOMERS_MANAGER_Clients::get_stages()
      : array_keys( self::stage_probabilities() );
    $clean = [];
    foreach ( $raw_stages as $stage_index => $stage ) {
      $stage = sanitize_text_field( (string) $stage );
      if ( in_array( $stage, $stages, true ) && isset( $raw[ $stage_index ] ) ) {
        $clean[ $stage ] = max( 0, min( 100, absint( $raw[ $stage_index ] ) ) );
      }
    }
    update_option( self::OPTION_PROBABILITIES, $clean, false );
    self::redirect_with_notice( 'pn_customers_manager_pipeline', 'probabilities_saved' );
  }

  /**
   * Save a card's deal value and expected close date.
   */
  public static function handle_save_card() {
    self::guard_form( 'pn_cm_pipeline_save_card' );
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in guard_form().
    $client_id = isset( $_POST['client_id'] ) ? absint( $_POST['client_id'] ) : 0;
    $value     = isset( $_POST['deal_value'] ) ? (float) wp_unslash( $_POST['deal_value'] ) : 0;
    $close     = isset( $_POST['expected_close'] ) ? sanitize_text_field( wp_unslash( $_POST['expected_close'] ) ) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    if ( $client_id <= 0 || '' === (string) get_user_meta( $client_id, 'pn_cm_client_stage', true ) ) {
      self::redirect_with_notice( 'pn_customers_manager_pipeline', 'error' );
    }
    if ( '' !== $close && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $close ) ) {
      $close = '';
    }
    update_user_meta( $client_id, self::META_DEAL_VALUE, max( 0, $value ) );
    update_user_meta( $client_id, self::META_EXPECTED_CLOSE, $close );
    self::redirect_with_notice( 'pn_customers_manager_pipeline', 'card_saved' );
  }

  /**
   * No-JS stage move from a pipeline card.
   */
  public static function handle_move_card() {
    self::guard_form( 'pn_cm_pipeline_move' );
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in guard_form().
    $client_id = isset( $_POST['client_id'] ) ? absint( $_POST['client_id'] ) : 0;
    $stage     = isset( $_POST['stage'] ) ? sanitize_text_field( wp_unslash( $_POST['stage'] ) ) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    $moved = self::move_client_stage( $client_id, $stage );
    self::redirect_with_notice( 'pn_customers_manager_pipeline', $moved ? 'card_moved' : 'error' );
  }

  /**
   * Drag-and-drop stage move (AJAX, nonce + capability).
   */
  public static function ajax_move_stage() {
    if ( ! self::can_manage() ) {
      wp_send_json_error( [ 'message' => __( 'You do not have permission to do this.', 'pn-customers-manager' ) ], 403 );
    }
    check_ajax_referer( 'pn_cm_pipeline_move_stage' );
    $client_id = isset( $_POST['client_id'] ) ? absint( $_POST['client_id'] ) : 0;
    $stage     = isset( $_POST['stage'] ) ? sanitize_text_field( wp_unslash( $_POST['stage'] ) ) : '';
    if ( ! self::move_client_stage( $client_id, $stage ) ) {
      wp_send_json_error( [ 'message' => __( 'Invalid client or stage.', 'pn-customers-manager' ) ], 400 );
    }
    wp_send_json_success( [ 'client_id' => $client_id, 'stage' => $stage ] );
  }

  /**
   * Manual lead-score recalculation.
   */
  public static function handle_recalculate_scores() {
    self::guard_form( 'pn_cm_lead_score_recalculate' );
    self::recalculate_all_scores();
    self::redirect_with_notice( 'pn_customers_manager_pipeline', 'scores_recalculated' );
  }

  /**
   * Duplicates screen: groups detected by normalized email/phone, with
   * an assisted merge (choose the primary, confirm, merge).
   */
  public static function render_duplicates_page() {
    if ( ! self::can_manage() ) {
      wp_die( esc_html__( 'You do not have permission to view this page.', 'pn-customers-manager' ) );
    }
    $groups = class_exists( 'PN_CUSTOMERS_MANAGER_Clients' )
      ? PN_CUSTOMERS_MANAGER_Clients::get_duplicate_groups()
      : [];
    ?>
    <div class="wrap pn-cm-phase2">
      <h1><?php esc_html_e( 'Duplicate clients', 'pn-customers-manager' ); ?></h1>
      <p><?php esc_html_e( 'Groups share a normalized email address or phone number (country prefixes are ignored). Choose which record stays as the primary: empty fields are filled from the duplicates, tags are combined, notes are appended, and budgets, invoices, tasks, appointments and attachments are reassigned to the primary. Duplicates then move to the CRM trash — they leave every CRM list and keep a merged-into marker, but the WordPress user is not deleted, so the merge stays reversible.', 'pn-customers-manager' ); ?></p>
      <?php if ( empty( $groups ) ) : ?>
        <p><?php esc_html_e( 'No duplicates found.', 'pn-customers-manager' ); ?></p>
      <?php else : ?>
        <?php foreach ( $groups as $group ) :
          $suggested = PN_CUSTOMERS_MANAGER_Clients::choose_primary( $group );
          $member_ids = implode( ',', array_map( function ( $client ) {
            return absint( $client['id'] );
          }, $group ) );
          ?>
          <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pn-cm-phase2-dup-group">
            <input type="hidden" name="action" value="pn_cm_duplicate_merge" />
            <input type="hidden" name="member_ids" value="<?php echo esc_attr( $member_ids ); ?>" />
            <?php wp_nonce_field( 'pn_cm_duplicate_merge' ); ?>
            <table class="widefat striped">
              <thead><tr>
                <th><?php esc_html_e( 'Primary', 'pn-customers-manager' ); ?></th>
                <th><?php esc_html_e( 'Name', 'pn-customers-manager' ); ?></th>
                <th><?php esc_html_e( 'Email', 'pn-customers-manager' ); ?></th>
                <th><?php esc_html_e( 'Phone', 'pn-customers-manager' ); ?></th>
                <th><?php esc_html_e( 'Stage', 'pn-customers-manager' ); ?></th>
                <th><?php esc_html_e( 'Lead score', 'pn-customers-manager' ); ?></th>
                <th><?php esc_html_e( 'Registered', 'pn-customers-manager' ); ?></th>
              </tr></thead>
              <tbody>
              <?php foreach ( $group as $i => $client ) : ?>
                <tr>
                  <td>
                    <label>
                      <input type="radio" name="primary_id" value="<?php echo esc_attr( $client['id'] ); ?>" <?php checked( $i, $suggested ); ?> />
                      <?php esc_html_e( 'Keep', 'pn-customers-manager' ); ?>
                      <?php if ( $i === $suggested ) : ?>
                        (<?php esc_html_e( 'suggested', 'pn-customers-manager' ); ?>)
                      <?php endif; ?>
                    </label>
                  </td>
                  <td><?php echo esc_html( $client['name'] ); ?> <small>#<?php echo esc_html( $client['id'] ); ?></small></td>
                  <td><?php echo esc_html( $client['email'] ); ?></td>
                  <td><?php echo esc_html( $client['phone'] ); ?></td>
                  <td><?php echo esc_html( $client['stage'] ); ?></td>
                  <td><?php echo esc_html( self::get_score( absint( $client['id'] ) ) ); ?></td>
                  <td><?php echo esc_html( $client['date'] ? wp_date( get_option( 'date_format' ), strtotime( $client['date'] ) ) : '' ); ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
            <p>
              <label>
                <input type="checkbox" name="confirm" value="1" required />
                <?php esc_html_e( 'I confirm merging the other records into the selected primary and moving them to the CRM trash.', 'pn-customers-manager' ); ?>
              </label>
            </p>
            <?php submit_button( __( 'Merge this group', 'pn-customers-manager' ), 'primary', 'submit', false ); ?>
          </form>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
    <?php
  }

  /**
   * Assisted merge handler. The submitted member set is re-validated
   * against freshly detected duplicate groups, so arbitrary users can
   * never be merged through this form.
   */
  public static function handle_duplicate_merge() {
    self::guard_form( 'pn_cm_duplicate_merge' );
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in guard_form().
    $primary_id = isset( $_POST['primary_id'] ) ? absint( $_POST['primary_id'] ) : 0;
    $member_ids = isset( $_POST['member_ids'] )
      ? array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['member_ids'] ) ) ) ) )
      : [];
    $confirmed  = ! empty( $_POST['confirm'] );
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    if ( ! $confirmed || $primary_id <= 0 || ! in_array( $primary_id, $member_ids, true ) || count( $member_ids ) < 2 ) {
      self::redirect_with_notice( 'pn_customers_manager_duplicates', 'error' );
    }
    $valid = false;
    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
      sort( $member_ids );
      foreach ( PN_CUSTOMERS_MANAGER_Clients::get_duplicate_groups() as $group ) {
        $group_ids = array_map( function ( $client ) {
          return absint( $client['id'] );
        }, $group );
        sort( $group_ids );
        if ( $group_ids === $member_ids ) {
          $valid = true;
          break;
        }
      }
    }
    if ( ! $valid ) {
      self::redirect_with_notice( 'pn_customers_manager_duplicates', 'error' );
    }
    $duplicate_ids = array_values( array_diff( $member_ids, [ $primary_id ] ) );
    self::merge_duplicates( $primary_id, $duplicate_ids );
    self::recalculate_score( $primary_id );
    self::redirect_with_notice( 'pn_customers_manager_duplicates', 'duplicates_merged' );
  }
}
