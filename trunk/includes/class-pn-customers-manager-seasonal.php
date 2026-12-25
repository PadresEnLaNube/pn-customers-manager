<?php
/**
 * PN_CUSTOMERS_MANAGER Seasonal Decorations.
 *
 * Shared suite component (defined once in BasePN and copied into every
 * suite plugin with the plugin prefix, like the Selector component).
 * It paints comic-style seasonal decorations (Christmas, Halloween,
 * ...) over the plugin's own interface - snow-capped or garlanded
 * top edges, a hanging stocking or jack-o'-lantern and a corner cluster of
 * gifts or pumpkins in its popups - and prints a page-wide layer on
 * the front end (falling snow or autumn leaves, and a corner cluster under
 * the footer) only once per page across the whole suite. It
 * resolves which period applies
 * from the plugin settings in Settings > System:
 *
 * - Master switch: option `pn_customers_manager_seasonal_enabled` ('on' by default).
 * - Decoration scope: option `pn_customers_manager_seasonal_scope` ('suite' by
 *   default, or 'site' to decorate the whole platform).
 * - One mode per period: option `pn_customers_manager_seasonal_<period>` with
 *   'auto' (only inside its dates), 'on' (forced all year) or 'off'.
 *
 * Resolution rules: master off means no decoration. A forced period
 * wins over automatic ones. Between candidates of the same kind, the
 * period whose peak day is closest to today wins. Periods are defined
 * in a single registry (self::periods()) so every plugin of the suite
 * shows the same motifs with the same dates; new periods only need a
 * registry entry plus a CSS block in pn-customers-manager-seasonal.css.
 *
 * The stylesheet is enqueued only while a decoration is effective, and
 * the matching body class (pn-customers-manager-seasonal-<period>) is only added
 * then, so an inactive season costs no assets at all.
 *
 * @link       https://padresenlanube.com/
 * @since      1.2.300
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 * @author     Padres en la Nube <info@padresenlanube.com>
 */

if (!defined('ABSPATH')) {
    exit;
}

class PN_CUSTOMERS_MANAGER_Seasonal {
    private static $instance = null;

    /** @var string|null Resolved period id, '' when none, null while unresolved. */
    private $active = null;

    /** @var array|null Cached normalized settings. */
    private $settings_cache = null;

    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_footer', array($this, 'print_global_layer'));
        add_action('admin_footer', array($this, 'print_global_layer'));
        add_filter('pn_seasonal_global_scope', array($this, 'filter_global_scope'));
        add_filter('body_class', array($this, 'body_classes'));
        add_filter('admin_body_class', array($this, 'admin_body_classes'));
    }

    /**
     * The single registry of seasonal periods for the whole suite.
     * Dates are [month, day]; a window whose start falls after its end
     * wraps around the year change (Christmas: Dec 1 to Jan 6).
     *
     * @return array<string,array{label:string,start:array,end:array,peak:array}>
     */
    public static function periods() {
        $periods = array(
            'christmas' => array(
                'label' => __('Christmas', 'pn-customers-manager'),
                'start' => array(12, 1),
                'end'   => array(1, 6),
                'peak'  => array(12, 25),
            ),
            'halloween' => array(
                'label' => __('Halloween', 'pn-customers-manager'),
                'start' => array(10, 24),
                'end'   => array(11, 1),
                'peak'  => array(10, 31),
            ),
        );
        $periods = apply_filters('pn_customers_manager_seasonal_periods', $periods);
        return is_array($periods) ? $periods : array();
    }

    /**
     * Settings fields for the System section, in the suite Forms
     * format. The plugin Settings class merges this fragment into its
     * System section, so the controls live next to the other system
     * options and are saved by the standard settings flow.
     *
     * @return array<string,array>
     */
    public static function settings_fields() {
        $fields = array();

        $fields['pn_customers_manager_seasonal_enabled'] = array(
            'id' => 'pn_customers_manager_seasonal_enabled',
            'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
            'input' => 'input',
            'type' => 'checkbox',
            'label' => __('Seasonal decorations', 'pn-customers-manager'),
            'description' => __('Master switch for this plugin\'s seasonal decorations. When it is on, the decoration of the current period is applied automatically on its dates. Below you can also force one decoration all year or turn a period off.', 'pn-customers-manager'),
            'default' => 'on',
        );
        $fields['pn_customers_manager_seasonal_scope'] = array(
            'id' => 'pn_customers_manager_seasonal_scope',
            'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
            'input' => 'select',
            'label' => __('Decoration scope', 'pn-customers-manager'),
            'description' => __('Suite pages only applies the decorations where this suite shows its own interface. Whole platform applies them on every front-end and administration page of the site, theme buttons included. Turning it on in any one suite plugin turns it on for the whole platform.', 'pn-customers-manager'),
            'options' => array(
                'suite' => __('Suite pages only', 'pn-customers-manager'),
                'site'  => __('Whole platform', 'pn-customers-manager'),
            ),
            'value' => 'suite',
        );


        foreach (self::periods() as $period_id => $period) {
            $start = date_i18n('j F', mktime(0, 0, 0, (int) $period['start'][0], (int) $period['start'][1], 2000));
            $end = date_i18n('j F', mktime(0, 0, 0, (int) $period['end'][0], (int) $period['end'][1], 2000));
            $fields['pn_customers_manager_seasonal_' . $period_id] = array(
                'id' => 'pn_customers_manager_seasonal_' . $period_id,
                'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
                'input' => 'select',
                /* translators: %s: period name, e.g. Christmas. */
                'label' => sprintf(__('%s decoration', 'pn-customers-manager'), $period['label']),
                /* translators: %1$s: first day of the period, %2$s: last day of the period. */
                'description' => sprintf(__('Automatic shows it from %1$s to %2$s. Always on shows it all year. Off never shows it.', 'pn-customers-manager'), $start, $end),
                'options' => array(
                    'auto' => __('Automatic (in season)', 'pn-customers-manager'),
                    'on'   => __('Always on', 'pn-customers-manager'),
                    'off'  => __('Off', 'pn-customers-manager'),
                ),
                'value' => 'auto',
            );
        }

        return $fields;
    }

    /**
     * Normalized settings: ['enabled' => bool, 'scope' => 'suite'|'site', '<period>' => 'auto'|'on'|'off'].
     * A plugin with its own settings storage can provide the values
     * through the `pn_customers_manager_seasonal_settings` filter; otherwise the
     * standard per-field options written by the Forms flow are read.
     *
     * @return array<string,mixed>
     */
    public function settings() {
        if (null !== $this->settings_cache) {
            return $this->settings_cache;
        }

        $raw = apply_filters('pn_customers_manager_seasonal_settings', null);
        if (!is_array($raw)) {
            $raw = array('enabled' => get_option('pn_customers_manager_seasonal_enabled', 'on'), 'scope' => get_option('pn_customers_manager_seasonal_scope', 'suite'));
            foreach (self::periods() as $period_id => $period) {
                $raw[$period_id] = get_option('pn_customers_manager_seasonal_' . $period_id, 'auto');
            }
        }

        $settings = array(
            'enabled' => !in_array($raw['enabled'] ?? 'on', array('', '0', 'off', 'no', false, 0), true),
            'scope' => (isset($raw['scope']) && 'site' === (string) $raw['scope']) ? 'site' : 'suite',
        );
        foreach (self::periods() as $period_id => $period) {
            $mode = isset($raw[$period_id]) ? (string) $raw[$period_id] : 'auto';
            $settings[$period_id] = in_array($mode, array('auto', 'on', 'off'), true) ? $mode : 'auto';
        }

        $this->settings_cache = $settings;
        return $this->settings_cache;
    }

    /**
     * The period whose decoration applies right now, or null.
     */
    public function active_period() {
        if (null !== $this->active) {
            return '' === $this->active ? null : $this->active;
        }

        $period = $this->resolve_period();
        $this->active = null === $period ? '' : $period;
        return $period;
    }

    private function resolve_period() {
        $settings = $this->settings();
        if (empty($settings['enabled'])) {
            return null;
        }

        $winner = $this->resolve_period_for($settings);
        if (null === $winner) {
            return null;
        }
        $winner = apply_filters('pn_customers_manager_seasonal_active_period', $winner);
        return is_string($winner) && isset(self::periods()[$winner]) ? $winner : null;
    }

    /**
     * The winning period for a set of period modes
     * (['<period>' => 'auto'|'on'|'off']): a forced period wins
     * over automatic ones, and between candidates of the same
     * kind the one whose peak day is closest to today wins.
     * Used for this plugin's own settings and, by the
     * whole-platform scope scan, for the other suite plugins'
     * settings too.
     *
     * @param array<string,mixed> $modes
     * @return string|null
     */
    private function resolve_period_for($modes) {
        $now = (int) current_time('timestamp');
        $forced = array();
        $automatic = array();

        foreach (self::periods() as $period_id => $period) {
            $mode = isset($modes[$period_id]) ? (string) $modes[$period_id] : 'auto';
            if ('off' === $mode) {
                continue;
            }
            $distance = $this->peak_distance($now, $period['peak']);
            if ('on' === $mode) {
                $forced[$period_id] = $distance;
            } elseif ($this->in_window($now, $period['start'], $period['end'])) {
                $automatic[$period_id] = $distance;
            }
        }

        $pool = !empty($forced) ? $forced : $automatic;
        if (empty($pool)) {
            return null;
        }
        asort($pool);
        return key($pool);
    }

    /** Whether $now falls inside the [start, end] window (wraps the year end when start > end). */
    private function in_window($now, $start, $end) {
        $year = (int) date('Y', $now);
        $from = mktime(0, 0, 0, (int) $start[0], (int) $start[1], $year);
        $to = mktime(23, 59, 59, (int) $end[0], (int) $end[1], $year);
        if ($from <= $to) {
            return $now >= $from && $now <= $to;
        }
        return $now >= $from || $now <= $to;
    }

    /** Seconds from $now to the closest occurrence of the peak day (this year or a neighbour). */
    private function peak_distance($now, $peak) {
        $year = (int) date('Y', $now);
        $best = PHP_INT_MAX;
        foreach (array($year - 1, $year, $year + 1) as $candidate_year) {
            $peak_ts = mktime(12, 0, 0, (int) $peak[0], (int) $peak[1], $candidate_year);
            $distance = abs($now - $peak_ts);
            if ($distance < $best) {
                $best = $distance;
            }
        }
        return $best;
    }

    /**
     * The period the whole-platform decoration uses, claimed by
     * the first copy whose own scope is set to the whole platform
     * (and which has a decoration in effect), so every copy that
     * runs later - body classes, the layer printer, the other
     * plugins - agrees on a single period per page.
     *
     * @return string|null
     */
    private function global_period() {
        if (!empty($GLOBALS['pn_seasonal_global_period'])) {
            return $GLOBALS['pn_seasonal_global_period'];
        }
        $settings = $this->settings();
        if (!empty($settings['enabled']) && 'site' === (isset($settings['scope']) ? $settings['scope'] : 'suite')) {
            $period = $this->active_period();
            if (null !== $period) {
                $GLOBALS['pn_seasonal_global_period'] = $period;
                return $period;
            }
        }
        $period = $this->scan_global_period();
        if (null !== $period) {
            $GLOBALS['pn_seasonal_global_period'] = $period;
        }
        return $period;
    }

    /**
     * The whole-platform period according to the rest of the
     * suite, read straight from the stored settings: the option
     * names of the shared component are fixed across the suite
     * (PN Suite Pro's single settings option is read in its own
     * shape), so the answer never depends on which plugins
     * happen to be instantiated on this request - a copy that is
     * only created late, or not at all on a given page, still
     * gets its scope counted. The first store in the list with
     * the scope on the whole platform and a decoration in
     * effect sponsors the global period.
     *
     * @return string|null
     */
    private function scan_global_period() {
        $stores = array('userspn', 'mailpn', 'pn_customers_manager', 'pn_tasks_manager', 'pn_cookies_manager', 'pn_learning_manager', 'pn_analytics', 'pn_plugins_manager', 'basepn');
        foreach ($stores as $op) {
            $enabled = get_option($op . '_seasonal_enabled', 'on');
            if (in_array($enabled, array('', '0', 'off', 'no', false, 0), true)) {
                continue;
            }
            if ('site' !== (string) get_option($op . '_seasonal_scope', 'suite')) {
                continue;
            }
            $period = $this->resolve_period_for(array(
                'christmas' => get_option($op . '_seasonal_christmas', 'auto'),
                'halloween' => get_option($op . '_seasonal_halloween', 'auto'),
            ));
            if (null !== $period) {
                return $period;
            }
        }
        $all = get_option('pn_suite_pro_settings', array());
        $s = (is_array($all) && isset($all['seasonal']) && is_array($all['seasonal'])) ? $all['seasonal'] : array();
        if (!empty($s['enabled']) && 'site' === (isset($s['scope']) ? (string) $s['scope'] : 'suite')) {
            $period = $this->resolve_period_for(array(
                'christmas' => isset($s['christmas']) ? $s['christmas'] : 'auto',
                'halloween' => isset($s['halloween']) ? $s['halloween'] : 'auto',
            ));
            if (null !== $period) {
                return $period;
            }
        }
        return null;
    }

    /**
     * Whether the decorations currently apply to the whole
     * platform: any installed suite plugin can switch it on from
     * its own Decoration scope setting, and every copy votes
     * through the shared pn_seasonal_global_scope filter.
     */
    public function global_scope_active() {
        if (apply_filters('pn_seasonal_global_scope', false)) {
            return true;
        }
        return null !== $this->global_period();
    }

    /** This copy's vote for the shared whole-platform filter. */
    public function filter_global_scope($active) {
        if ($active) {
            return true;
        }
        return null !== $this->global_period();
    }

    public function body_classes($classes) {
        $period = $this->active_period();
        if (null !== $period) {
            $classes[] = 'pn-customers-manager-seasonal-' . $period;
        }
        if ($this->global_scope_active()) {
            $global_period = $this->global_period();
            if (null !== $global_period) {
                $classes[] = 'pn-seasonal-global-' . $global_period;
            }
        }
        return $classes;
    }

    public function admin_body_classes($classes) {
        $period = $this->active_period();
        if (null !== $period) {
            $classes .= ' pn-customers-manager-seasonal-' . $period;
        }
        if ($this->global_scope_active()) {
            $global_period = $this->global_period();
            if (null !== $global_period) {
                $classes .= ' pn-seasonal-global-' . $global_period;
            }
        }
        return $classes;
    }

    public function enqueue_scripts($hook_suffix = '') {
        if (null === $this->active_period()) {
            return;
        }

        // Whole-platform scope: when any suite plugin applies the
        // decorations to the whole platform (see
        // filter_global_scope()), the first copy to get here also
        // carries this stylesheet to pages and admin screens that
        // are not this plugin's own, so the global body class has
        // its rules everywhere; the shared flag keeps it to one
        // extra sheet per page, and the plugin's own flow below
        // still decides on its own screens and pages as usual.
        if ($this->global_scope_active() && empty($GLOBALS['pn_seasonal_global_sheet'])) {
            $GLOBALS['pn_seasonal_global_sheet'] = true;
            wp_enqueue_style(
                'pn-customers-manager-seasonal',
                (defined('PN_CUSTOMERS_MANAGER_URL') ? PN_CUSTOMERS_MANAGER_URL : plugin_dir_url(__FILE__)) . 'assets/css/pn-customers-manager-seasonal.css',
                array(),
                (defined('PN_CUSTOMERS_MANAGER_DIR') && file_exists(PN_CUSTOMERS_MANAGER_DIR . 'assets/css/pn-customers-manager-seasonal.css') ? filemtime(PN_CUSTOMERS_MANAGER_DIR . 'assets/css/pn-customers-manager-seasonal.css') : ('1.2.307'))
            );
            $this->enqueue_caps_script();
        }
        // Admin: only on this plugin's screens. Front end: follow the
        // plugin's conditional enqueue decision when it has one.
        if (is_admin()) {
            if (!class_exists('PN_CUSTOMERS_MANAGER_Common') || !PN_CUSTOMERS_MANAGER_Common::pn_customers_manager_is_own_admin_screen(is_string($hook_suffix) ? $hook_suffix : '')) {
                return;
            }
        } else {

        }
        wp_enqueue_style(
            'pn-customers-manager-seasonal',
            (defined('PN_CUSTOMERS_MANAGER_URL') ? PN_CUSTOMERS_MANAGER_URL : plugin_dir_url(__FILE__)) . 'assets/css/pn-customers-manager-seasonal.css',
            array(),
            (defined('PN_CUSTOMERS_MANAGER_DIR') && file_exists(PN_CUSTOMERS_MANAGER_DIR . 'assets/css/pn-customers-manager-seasonal.css') ? filemtime(PN_CUSTOMERS_MANAGER_DIR . 'assets/css/pn-customers-manager-seasonal.css') : ('1.2.307'))
        );
        $this->enqueue_caps_script();
    }

    /**
     * Enqueues the shared snow-cap placement script (the same
     * file in every suite plugin, like the layer markup): it
     * gives every decorated button, floating tab and section
     * header its own snow pile - a random side of the top edge,
     * a random mirror and a random offset - so the snow reads
     * as accumulated rather than stamped on. Only the first
     * copy to run enqueues it, and only while Christmas is in
     * effect (the piles are a Christmas motif; at Halloween
     * the script stays home).
     */
    private function enqueue_caps_script() {
        if ('christmas' !== $this->active_period() && 'christmas' !== $this->global_period()) {
            return;
        }
        if (!empty($GLOBALS['pn_seasonal_caps_script'])) {
            return;
        }
        $GLOBALS['pn_seasonal_caps_script'] = true;
        wp_enqueue_script(
            'pn-seasonal-caps',
            (defined('PN_CUSTOMERS_MANAGER_URL') ? PN_CUSTOMERS_MANAGER_URL : plugin_dir_url(__FILE__)) . 'assets/js/pn-customers-manager-seasonal.js',
            array(),
            (defined('PN_CUSTOMERS_MANAGER_DIR') && file_exists(PN_CUSTOMERS_MANAGER_DIR . 'assets/js/pn-customers-manager-seasonal.js') ? filemtime(PN_CUSTOMERS_MANAGER_DIR . 'assets/js/pn-customers-manager-seasonal.js') : ('1.2.315')),
            true
        );
    }

    /**
     * Prints the page-wide comic layer on the front end: the falling
     * snow (Christmas) or autumn leaves (Halloween) and the strip of
     * colourful gifts or pumpkins that overlays the end of the site footer.
     *
     * The layer is printed only once per page even when several
     * suite plugins are active: the first active plugin to reach the
     * footer prints it and sets a shared global flag, and the copies
     * of this component in the other plugins see it and stay quiet.
     * The markup uses prefix-free pn-seasonal-* classes whose styles
     * are identical in every plugin's seasonal stylesheet, so the
     * layer looks the same whichever plugin prints it.
     *
     * @since      1.2.302
     */
    public function print_global_layer() {
        // On the front end the layer prints as before. In the
        // administration it prints only while the whole-platform
        // scope is on, and then with the global period, so the
        // layer is the same everywhere on the site.
        $global_period = $this->global_scope_active() ? $this->global_period() : null;
        if (is_admin() && null === $global_period) {
            return;
        }
        $period = null !== $global_period ? $global_period : $this->active_period();
        if (null === $period) {
            return;
        }
        if (!empty($GLOBALS['pn_seasonal_layer_printed'])) {
            return;
        }
        $GLOBALS['pn_seasonal_layer_printed'] = true;

        // A contained set of flakes (or leaves), with deterministic
        // positions, sizes, speeds and delays so the output is stable
        // and cache-friendly. The fall itself is pure CSS.
        $flakes = '';
        for ($i = 0; $i < 26; $i++) {
            $left = ($i * 37 + 11) % 100;
            $size = 3 + ($i * 7) % 3;
            $duration = 9 + ($i * 13) % 10;
            $delay = -(($i * 29) % 19);
            $opacity = 60 + ($i * 17) % 40;
            $flakes .= '<span class="pn-seasonal-flake" style="--pn-seasonal-x:' . $left . '%;--pn-seasonal-s:' . $size . 'px;--pn-seasonal-d:' . $duration . 's;--pn-seasonal-delay:' . $delay . 's;--pn-seasonal-o:0.' . $opacity . '"></span>';
        }

        echo '<div class="pn-seasonal-layer pn-seasonal-layer-' . esc_attr($period) . '" aria-hidden="true">'
            . '<div class="pn-seasonal-fall pn-seasonal-fall-' . esc_attr($period) . '">' . $flakes . '</div>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $flakes markup is built only from integer values generated in the loop above; no user input.
            . '<div class="pn-seasonal-strip pn-seasonal-strip-' . esc_attr($period) . '"></div>'
            . '</div>';
    }

}
