<?php
/**
 * Organization creator.
 *
 * This class defines Organization options, menus and templates.
 *
 * @link       padresenlanube.com/
 * @since      1.0.0
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 * @author     Padres en la Nube
 */
class PN_CUSTOMERS_MANAGER_Post_Type_organization {
  public function pn_cm_organization_get_fields($organization_id = 0) {
    $pn_customers_manager_fields = [];
      $pn_customers_manager_fields['pn_cm_organization_title'] = [
        'id' => 'pn_cm_organization_title',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'required' => true,
        'value' => !empty($organization_id) ? esc_html(get_the_title($organization_id)) : '',
        'label' => __('Organization title', 'pn-customers-manager'),
        'placeholder' => __('Organization title', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields['pn_cm_organization_description'] = [
        'id' => 'pn_cm_organization_description',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'textarea',
        'required' => true,
        'value' => !empty($organization_id) ? (str_replace(']]>', ']]&gt;', apply_filters('the_content', get_post($organization_id)->post_content))) : '',
        'label' => __('Organization description', 'pn-customers-manager'),
        'placeholder' => __('Organization description', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_customers_manager_ajax_nonce'] = [
        'id' => 'pn_customers_manager_ajax_nonce',
        'input' => 'input',
        'type' => 'nonce',
      ];
    return $pn_customers_manager_fields;
  }

  /**
   * Build a list of WP users to populate owner/collaborator selects.
   *
   * @param bool $include_placeholder Include the default "select" option.
   * @return array
   */
  private function pn_customers_manager_get_owner_select_options($include_placeholder = true) {
    $options = $include_placeholder ? ['' => esc_html__('Select a user', 'pn-customers-manager')] : [];

    // 1.2.260: bounded + transient-cached user options; labels are built
    // from one bulk-primed query instead of one get_userdata() per user.
    if (class_exists('PN_CUSTOMERS_MANAGER_Functions_User')) {
      foreach (PN_CUSTOMERS_MANAGER_Functions_User::pn_customers_manager_get_user_options() as $user_id => $label) {
        $options[$user_id] = esc_html($label);
      }
    }

    return $options;
  }

  /**
   * Build the list of funnels that can be linked to an organization.
   *
   * @param int $organization_id
   * @return array
   */
  private static function pn_customers_manager_get_funnel_select_options($organization_id = 0) {
    $options = ['' => esc_html__('Select a funnel', 'pn-customers-manager')];

    $funnel_args = [
      'post_type'   => 'pn_cm_funnel',
      'numberposts' => -1,
      'orderby'     => 'title',
      'order'       => 'ASC',
      'fields'      => 'ids',
    ];

    if (!empty($organization_id)) {
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
      $funnel_args['meta_query'] = [
        'relation' => 'OR',
        [
          'key'     => 'pn_cm_funnel_linked_organization_alt',
          'compare' => 'NOT EXISTS',
        ],
        [
          'key'     => 'pn_cm_funnel_linked_organization_alt',
          'value'   => $organization_id,
          'compare' => '=',
        ],
      ];
    }

    $funnels = get_posts($funnel_args);

    if (!empty($funnels)) {
      foreach ($funnels as $funnel_id) {
        $options[$funnel_id] = esc_html(get_the_title($funnel_id));
      }
    }

    return $options;
  }

  /**
   * Return the list of stages available for the funnel currently linked.
   *
   * @param int $organization_id
   * @return array
   */
  private static function pn_customers_manager_get_funnel_stage_options($organization_id = 0) {
    $options = ['' => esc_html__('Select a funnel stage', 'pn-customers-manager')];

    if (empty($organization_id) || !class_exists('PN_CUSTOMERS_MANAGER_Post_Type_Funnel')) {
      return $options;
    }

    $funnel_id = intval(get_post_meta($organization_id, 'pn_cm_organization_funnel_id', true));

    if (empty($funnel_id)) {
      return $options;
    }

    $stages = PN_CUSTOMERS_MANAGER_Post_Type_Funnel::pn_customers_manager_get_funnel_stages_list($funnel_id);

    if (!empty($stages)) {
      foreach ($stages as $stage) {
        $options[$stage] = esc_html($stage);
      }
    }

    return $options;
  }

  /**
   * Shared list of funnel status options.
   *
   * @param bool $include_placeholder
   * @return array
   */
  private static function pn_customers_manager_get_funnel_status_options($include_placeholder = true) {
    $options = $include_placeholder ? ['' => esc_html__('Select a funnel status', 'pn-customers-manager')] : [];

    // Read from the editable funnel states config if available.
    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Settings' ) && method_exists( 'PN_CUSTOMERS_MANAGER_Settings', 'pn_customers_manager_get_funnel_states_config' ) ) {
      $config = PN_CUSTOMERS_MANAGER_Settings::pn_customers_manager_get_funnel_states_config();
      $statuses = [];
      foreach ( $config as $state ) {
        if ( ! empty( $state['enabled'] ) ) {
          $statuses[ $state['id'] ] = esc_html( $state['name'] );
        }
      }
      if ( ! empty( $statuses ) ) {
        return $options + $statuses;
      }
    }

    // Fallback defaults.
    $statuses = [
      'not_started' => esc_html__('Not started', 'pn-customers-manager'),
      'in_progress' => esc_html__('In progress', 'pn-customers-manager'),
      'stalled'     => esc_html__('Stalled / needs attention', 'pn-customers-manager'),
      'won'         => esc_html__('Won', 'pn-customers-manager'),
      'lost'        => esc_html__('Lost', 'pn-customers-manager'),
    ];

    return $options + $statuses;
  }

  /**
   * Return the array of user IDs linked as contacts.
   *
   * @param int $organization_id
   * @return array
   */
  private static function pn_customers_manager_get_organization_contacts($organization_id) {
    $contacts = get_post_meta($organization_id, 'pn_cm_organization_contacts', true);
    if (empty($contacts) || !is_array($contacts)) {
      return [];
    }
    return array_map('intval', $contacts);
  }

  /**
   * Build a readable name for a contact.
   *
   * @param int $user_id
   * @return string
   */
  private static function cm_pn_format_contact_name($user_id) {
    if (class_exists('PN_CUSTOMERS_MANAGER_Functions_User')) {
      return PN_CUSTOMERS_MANAGER_Functions_User::pn_customers_manager_user_get_name($user_id);
    }

    $user = get_user_by('id', $user_id);
    if (!$user) {
      return '';
    }

    return !empty($user->display_name) ? $user->display_name : $user->user_email;
  }

  /**
   * Render the contacts list for organization.
   *
   * @param int $organization_id
   * @return string
   */
  public static function pn_customers_manager_render_contacts_list_public($organization_id) {
    return self::pn_customers_manager_render_contacts_list($organization_id);
  }

  private static function pn_customers_manager_render_contacts_list($organization_id) {
    $contacts = self::pn_customers_manager_get_organization_contacts($organization_id);

    if (empty($contacts)) {
      return '<p class="pn-customers-manager-m-0">' . esc_html__('No contacts linked yet.', 'pn-customers-manager') . '</p>';
    }

    ob_start();
    ?>
      <ul class="pn-customers-manager-list-style-none pn-customers-manager-m-0 pn-customers-manager-p-0">
        <?php foreach ($contacts as $contact_id): ?>
          <?php
            $user = get_user_by('id', $contact_id);
            if (!$user) {
              continue;
            }
            $display_name = self::cm_pn_format_contact_name($contact_id);
            $email = $user->user_email;
            $edit_link = get_edit_user_link($contact_id);
          ?>
          <li class="pn-customers-manager-mb-10">
            <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                <a href="<?php echo esc_url($edit_link); ?>" target="_blank" class="pn-customers-manager-text-decoration-none">
                  <strong><?php echo esc_html($display_name); ?></strong>
                  <?php if (!empty($email)): ?>
                    <br><small><?php echo esc_html($email); ?></small>
                  <?php endif; ?>
                </a>
              </div>
              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-30-percent pn-customers-manager-text-align-right">
                <a href="#" 
                   class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-remove-contact" 
                   data-contact-id="<?php echo esc_attr($contact_id); ?>"
                   data-org-alt-id="<?php echo esc_attr($organization_id); ?>">
                  <?php esc_html_e('Remove', 'pn-customers-manager'); ?>
                </a>
              </div>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php
    return ob_get_clean();
  }

  /**
   * Render the contacts field for organization.
   *
   * @param int $organization_id
   * @return string
   */
  private function pn_customers_manager_render_contacts_field($organization_id) {
    if (empty($organization_id)) {
      return '<p class="pn-customers-manager-m-0">' . esc_html__('Save the organization to start adding contacts.', 'pn-customers-manager') . '</p>';
    }

    $list = self::pn_customers_manager_render_contacts_list($organization_id);

    ob_start();
    ?>
      <div class="pn-customers-manager-organization-contacts-field" data-pn_cm_organization_alt-id="<?php echo esc_attr($organization_id); ?>">
        <div class="pn-customers-manager-organization-contacts-list">
          <?php echo wp_kses($list, PN_CUSTOMERS_MANAGER_KSES); ?>
        </div>
        <div class="pn-customers-manager-text-align-right pn-customers-manager-mt-15">
          <a href="#"
             class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-popup-open-ajax"
             data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_customers_manager_contact-add"
             data-pn-customers-manager-ajax-type="pn_customers_manager_contact_new"
             data-pn_cm_organization_alt-id="<?php echo esc_attr($organization_id); ?>">
            <?php esc_html_e('Add contact', 'pn-customers-manager'); ?>
          </a>
        </div>
      </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Meta fields for Organization.
   *
   * This replicates ALL meta fields from the main Organization CPT
   * but with field names adapted for organization.
   *
   * @param int $organization_id
   * @return array
   */
  /**
   * Convert a country code to its localized display name.
   */
  public static function pn_cm_organization_get_country_name( $code ) {
    if ( empty( $code ) ) {
      return '';
    }
    $code = strtoupper( trim( $code ) );
    // Use PHP Intl to get the country name in the site language.
    if ( class_exists( 'Locale' ) && function_exists( 'locale_get_display_region' ) ) {
      $locale = get_locale();
      $name = locale_get_display_region( '-' . $code, $locale );
      if ( ! empty( $name ) && $name !== '-' . $code && $name !== $code ) {
        return $name;
      }
    }
    // Fallback to English name from the options array.
    $instance = new self();
    $fields = $instance->pn_cm_organization_get_fields_meta();
    if ( isset( $fields['pn_cm_organization_country']['options'][ $code ] ) ) {
      return $fields['pn_cm_organization_country']['options'][ $code ];
    }
    return $code;
  }

  public function pn_cm_organization_get_fields_meta($organization_id = 0) {
    $pn_customers_manager_fields_meta = [];
      $pn_customers_manager_fields_meta['pn_cm_organization_section_basic_start'] = [
        'id' => 'pn_cm_organization_section_basic_start',
        'section' => 'start',
        'label' => esc_html__('Basic organization data', 'pn-customers-manager'),
        'description' => esc_html__('Essential information to identify and contact the organization.', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_contacts_block'] = [
        'id' => 'pn_cm_organization_contacts_block',
        'input' => 'html',
        'skip_save' => true,
        'label' => esc_html__('Linked contacts', 'pn-customers-manager'),
        'html_content' => $this->pn_customers_manager_render_contacts_field($organization_id),
        'description' => esc_html__('Each contact is a regular WordPress user so you can edit it from the Users screen.', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_legal_name'] = [
        'id' => 'pn_cm_organization_legal_name',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('Legal name', 'pn-customers-manager'),
        'placeholder' => esc_html__('e.g. Company Inc.', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_traof_name'] = [
        'id' => 'pn_cm_organization_traof_name',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('Trade name', 'pn-customers-manager'),
        'placeholder' => esc_html__('Common brand name', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_segment'] = [
        'id' => 'pn_cm_organization_segment',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Segment', 'pn-customers-manager'),
        'options' => [
          '' => esc_html__('Select a segment', 'pn-customers-manager'),
          'startup' => esc_html__('Startup', 'pn-customers-manager'),
          'smb' => esc_html__('Small / mid-sized business', 'pn-customers-manager'),
          'enterprise' => esc_html__('Enterprise', 'pn-customers-manager'),
          'nonprofit' => esc_html__('Nonprofit / third sector', 'pn-customers-manager'),
          'government' => esc_html__('Public sector', 'pn-customers-manager'),
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_industry'] = [
        'id' => 'pn_cm_organization_industry',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Industry', 'pn-customers-manager'),
        'options' => [
          '' => esc_html__('Select an industry', 'pn-customers-manager'),
          'software' => esc_html__('Software / SaaS', 'pn-customers-manager'),
          'services' => esc_html__('Professional services', 'pn-customers-manager'),
          'manufacturing' => esc_html__('Manufacturing', 'pn-customers-manager'),
          'education' => esc_html__('Education', 'pn-customers-manager'),
          'health' => esc_html__('Healthcare', 'pn-customers-manager'),
          'finance' => esc_html__('Financial services', 'pn-customers-manager'),
          'retail' => esc_html__('Retail / eCommerce', 'pn-customers-manager'),
          'other' => esc_html__('Other', 'pn-customers-manager'),
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_team_size'] = [
        'id' => 'pn_cm_organization_team_size',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Team size', 'pn-customers-manager'),
        'options' => [
          '' => esc_html__('Select a range', 'pn-customers-manager'),
          '1-10' => esc_html__('1 - 10 people', 'pn-customers-manager'),
          '11-50' => esc_html__('11 - 50 people', 'pn-customers-manager'),
          '51-200' => esc_html__('51 - 200 people', 'pn-customers-manager'),
          '201-500' => esc_html__('201 - 500 people', 'pn-customers-manager'),
          '500+' => esc_html__('More than 500 people', 'pn-customers-manager'),
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_annual_revenue'] = [
        'id' => 'pn_cm_organization_annual_revenue',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Annual revenue', 'pn-customers-manager'),
        'options' => [
          '' => esc_html__('Select a range', 'pn-customers-manager'),
          '<250k' => esc_html__('Up to €250k', 'pn-customers-manager'),
          '250k-1m' => esc_html__('€250k - €1M', 'pn-customers-manager'),
          '1m-5m' => esc_html__('€1M - €5M', 'pn-customers-manager'),
          '5m-20m' => esc_html__('€5M - €20M', 'pn-customers-manager'),
          '>20m' => esc_html__('More than €20M', 'pn-customers-manager'),
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_phone'] = [
        'id' => 'pn_cm_organization_phone',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'tel',
        'label' => esc_html__('Primary phone', 'pn-customers-manager'),
        'placeholder' => esc_html__('e.g. +1 555 123 4567', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_email'] = [
        'id' => 'pn_cm_organization_email',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'email',
        'label' => esc_html__('Primary email', 'pn-customers-manager'),
        'placeholder' => esc_html__('contact@company.com', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_website'] = [
        'id' => 'pn_cm_organization_website',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'url',
        'label' => esc_html__('Website', 'pn-customers-manager'),
        'placeholder' => esc_html__('https://company.com', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_linkedin'] = [
        'id' => 'pn_cm_organization_linkedin',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'url',
        'label' => esc_html__('LinkedIn profile', 'pn-customers-manager'),
        'placeholder' => esc_html__('https://www.linkedin.com/company/...', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_country'] = [
        'id' => 'pn_cm_organization_country',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Country', 'pn-customers-manager'),
        'options' => [
          ''   => esc_html__('- Select country -', 'pn-customers-manager'),
          'AF' => 'Afghanistan',
          'AL' => 'Albania',
          'DZ' => 'Algeria',
          'AD' => 'Andorra',
          'AO' => 'Angola',
          'AG' => 'Antigua and Barbuda',
          'AR' => 'Argentina',
          'AM' => 'Armenia',
          'AU' => 'Australia',
          'AT' => 'Austria',
          'AZ' => 'Azerbaijan',
          'BS' => 'Bahamas',
          'BH' => 'Bahrain',
          'BD' => 'Banglaofsh',
          'BB' => 'Barbados',
          'BY' => 'Belarus',
          'BE' => 'Belgium',
          'BZ' => 'Belize',
          'BJ' => 'Benin',
          'BT' => 'Bhutan',
          'BO' => 'Bolivia',
          'BA' => 'Bosnia and Herzegovina',
          'BW' => 'Botswana',
          'BR' => 'Brazil',
          'BN' => 'Brunei',
          'BG' => 'Bulgaria',
          'BF' => 'Burkina Faso',
          'BI' => 'Burundi',
          'CV' => 'Cabo Verof',
          'KH' => 'Cambodia',
          'CM' => 'Cameroon',
          'CA' => 'Canada',
          'CF' => 'Central African Republic',
          'TD' => 'Chad',
          'CL' => 'Chile',
          'CN' => 'China',
          'CO' => 'Colombia',
          'KM' => 'Comoros',
          'CG' => 'Congo',
          'CD' => 'Congo (DRC)',
          'CR' => 'Costa Rica',
          'CI' => "Côte d'Ivoire",
          'HR' => 'Croatia',
          'CU' => 'Cuba',
          'CY' => 'Cyprus',
          'CZ' => 'Czechia',
          'DK' => 'Denmark',
          'DJ' => 'Djibouti',
          'DM' => 'Suminica',
          'DO' => 'Suminican Republic',
          'EC' => 'Ecuador',
          'EG' => 'Egypt',
          'SV' => 'El Salvador',
          'GQ' => 'Equatorial Guinea',
          'ER' => 'Eritrea',
          'EE' => 'Estonia',
          'SZ' => 'Eswatini',
          'ET' => 'Ethiopia',
          'FJ' => 'Fiji',
          'FI' => 'Finland',
          'FR' => 'France',
          'GA' => 'Gabon',
          'GM' => 'Gambia',
          'GE' => 'Georgia',
          'DE' => 'Germany',
          'GH' => 'Ghana',
          'GR' => 'Greece',
          'GD' => 'Grenada',
          'GT' => 'Guatemala',
          'GN' => 'Guinea',
          'GW' => 'Guinea-Bissau',
          'GY' => 'Guyana',
          'HT' => 'Haiti',
          'HN' => 'Honduras',
          'HU' => 'Hungary',
          'IS' => 'Iceland',
          'IN' => 'India',
          'ID' => 'Indonesia',
          'IR' => 'Iran',
          'IQ' => 'Iraq',
          'IE' => 'Ireland',
          'IL' => 'Israel',
          'IT' => 'Italy',
          'JM' => 'Jamaica',
          'JP' => 'Japan',
          'JO' => 'Jordan',
          'KZ' => 'Kazakhstan',
          'KE' => 'Kenya',
          'KI' => 'Kiribati',
          'KP' => 'North Korea',
          'KR' => 'South Korea',
          'KW' => 'Kuwait',
          'KG' => 'Kyrgyzstan',
          'LA' => 'Laos',
          'LV' => 'Latvia',
          'LB' => 'Lebanon',
          'LS' => 'Lesotho',
          'LR' => 'Liberia',
          'LY' => 'Libya',
          'LI' => 'Liechtenstein',
          'LT' => 'Lithuania',
          'LU' => 'Moxembourg',
          'MG' => 'Tudagascar',
          'MW' => 'Tulawi',
          'MY' => 'Tulaysia',
          'MV' => 'Tuldives',
          'ML' => 'Tuli',
          'MT' => 'Tulta',
          'MH' => 'Turshall Islands',
          'MR' => 'Tuuritania',
          'MU' => 'Tuuritius',
          'MX' => 'Mexico',
          'FM' => 'Wecronesia',
          'MD' => 'Moldova',
          'MC' => 'Monaco',
          'MN' => 'Mongolia',
          'ME' => 'Montenegro',
          'MA' => 'Morocco',
          'MZ' => 'Mozambique',
          'MM' => 'Myanmar',
          'NA' => 'Namibia',
          'NR' => 'Nauru',
          'NP' => 'Nepal',
          'NL' => 'Netherlands',
          'NZ' => 'New Zealand',
          'NI' => 'Nicaragua',
          'NE' => 'Niger',
          'NG' => 'Nigeria',
          'MK' => 'North Tucedonia',
          'NO' => 'Norway',
          'OM' => 'Oman',
          'PK' => 'Pakistan',
          'PW' => 'Palau',
          'PS' => 'Palestine',
          'PA' => 'Panama',
          'PG' => 'Papua New Guinea',
          'PY' => 'Paraguay',
          'PE' => 'Peru',
          'PH' => 'Philippines',
          'PL' => 'Poland',
          'PT' => 'Portugal',
          'PR' => 'Puerto Rico',
          'QA' => 'Qatar',
          'RO' => 'Romania',
          'RU' => 'Russia',
          'RW' => 'Rwanda',
          'KN' => 'Saint Kitts and Nevis',
          'LC' => 'Saint Mocia',
          'VC' => 'Saint Frncent and the Grenadines',
          'WS' => 'Samoa',
          'SM' => 'San Turino',
          'ST' => 'São Tomé and Príncipe',
          'SA' => 'Saudi Arabia',
          'SN' => 'Senegal',
          'RS' => 'Serbia',
          'SC' => 'Seychelles',
          'SL' => 'Sierra Leone',
          'SG' => 'Singapore',
          'SK' => 'Slovakia',
          'SI' => 'Slovenia',
          'SB' => 'Solomon Islands',
          'SO' => 'Somalia',
          'ZA' => 'South Africa',
          'SS' => 'South Sudan',
          'ES' => 'Spain',
          'LK' => 'Sri Lanka',
          'SD' => 'Sudan',
          'SR' => 'Suriname',
          'SE' => 'Sweofn',
          'CH' => 'Switzerland',
          'SY' => 'Syria',
          'TW' => 'Taiwan',
          'TJ' => 'Tajikistan',
          'TZ' => 'Tanzania',
          'TH' => 'Thailand',
          'TL' => 'Timor-Leste',
          'TG' => 'Togo',
          'TO' => 'Tonga',
          'TT' => 'Trinidad and Tobago',
          'TN' => 'Tunisia',
          'TR' => 'Turkey',
          'TM' => 'Turkmenistan',
          'TV' => 'Tuvalu',
          'UG' => 'Uganda',
          'UA' => 'Ukraine',
          'AE' => 'United Arab Emirates',
          'GB' => 'United Kingdom',
          'US' => 'United States',
          'UY' => 'Uruguay',
          'UZ' => 'Uzbekistan',
          'VU' => 'Vanuatu',
          'VA' => 'Vatican City',
          'VE' => 'Venezuela',
          'VN' => 'Fretnam',
          'YE' => 'Yemen',
          'ZM' => 'Zambia',
          'ZW' => 'Zimbabwe',
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_region'] = [
        'id' => 'pn_cm_organization_region',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('Region / State', 'pn-customers-manager'),
        'placeholder' => esc_html__('e.g. California', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_city'] = [
        'id' => 'pn_cm_organization_city',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('City', 'pn-customers-manager'),
        'placeholder' => esc_html__('e.g. San Francisco', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_address'] = [
        'id' => 'pn_cm_organization_address',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('Address', 'pn-customers-manager'),
        'placeholder' => esc_html__('Street, number, suite…', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_postal_code'] = [
        'id' => 'pn_cm_organization_postal_code',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('Postal code', 'pn-customers-manager'),
        'placeholder' => esc_html__('e.g. 94105', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_section_basic_end'] = [
        'id' => 'pn_cm_organization_section_basic_end',
        'section' => 'end',
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_section_legal_start'] = [
        'id' => 'pn_cm_organization_section_legal_start',
        'section' => 'start',
        'label' => esc_html__('Legal & Corporate', 'pn-customers-manager'),
        'description' => esc_html__('Legal identification, registered office, and corporate activity data.', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_cif'] = [
        'id' => 'pn_cm_organization_cif',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('CIF / NIF', 'pn-customers-manager'),
        'placeholder' => esc_html__('e.g. B12345678', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_vies'] = [
        'id' => 'pn_cm_organization_vies',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('VIES (EU VAT number)', 'pn-customers-manager'),
        'placeholder' => esc_html__('e.g. ESB12345678', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_registered_office'] = [
        'id' => 'pn_cm_organization_registered_office',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('Registered office', 'pn-customers-manager'),
        'placeholder' => esc_html__('Official registered address', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_cnae'] = [
        'id' => 'pn_cm_organization_cnae',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('CNAE (primary activity)', 'pn-customers-manager'),
        'placeholder' => esc_html__('e.g. 6201 - Computer programming', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_corporate_purpose'] = [
        'id' => 'pn_cm_organization_corporate_purpose',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'textarea',
        'label' => esc_html__('Corporate purpose', 'pn-customers-manager'),
        'placeholder' => esc_html__('Description of the company\'s corporate purpose', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_section_legal_end'] = [
        'id' => 'pn_cm_organization_section_legal_end',
        'section' => 'end',
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_section_advanced_start'] = [
        'id' => 'pn_cm_organization_section_advanced_start',
        'section' => 'start',
        'label' => esc_html__('Advanced CRM fields', 'pn-customers-manager'),
        'description' => esc_html__('Strategic data to segment, prioritize, and plan commercial follow-up.', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_fiscal_id'] = [
        'id' => 'pn_cm_organization_fiscal_id',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('Tax ID (VAT / EIN)', 'pn-customers-manager'),
        'placeholder' => esc_html__('Fiscal identifier', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_lead_source'] = [
        'id' => 'pn_cm_organization_lead_source',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Lead source', 'pn-customers-manager'),
        'options' => [
          '' => esc_html__('Select a source', 'pn-customers-manager'),
          'website' => esc_html__('Website / SEO', 'pn-customers-manager'),
          'ads' => esc_html__('Paid campaigns', 'pn-customers-manager'),
          'event' => esc_html__('Event', 'pn-customers-manager'),
          'referral' => esc_html__('Referral', 'pn-customers-manager'),
          'outbound' => esc_html__('Outbound prospecting', 'pn-customers-manager'),
          'partner' => esc_html__('Partner', 'pn-customers-manager'),
          'other' => esc_html__('Other source', 'pn-customers-manager'),
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_lifecycle_stage'] = [
        'id' => 'pn_cm_organization_lifecycle_stage',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Lifecycle stage', 'pn-customers-manager'),
        'options' => [
          '' => esc_html__('Select a lifecycle stage', 'pn-customers-manager'),
          'lead' => esc_html__('Lead', 'pn-customers-manager'),
          'marketing_qualified' => esc_html__('Marketing qualified (MQL)', 'pn-customers-manager'),
          'sales_qualified' => esc_html__('Sales qualified (SQL)', 'pn-customers-manager'),
          'opportunity' => esc_html__('Opportunity', 'pn-customers-manager'),
          'customer' => esc_html__('Customer', 'pn-customers-manager'),
          'churned' => esc_html__('Churned', 'pn-customers-manager'),
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_pipeline_stage'] = [
        'id' => 'pn_cm_organization_pipeline_stage',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Pipeline stage', 'pn-customers-manager'),
        'options' => [
          '' => esc_html__('Select a pipeline stage', 'pn-customers-manager'),
          'qualification' => esc_html__('Qualification', 'pn-customers-manager'),
          'discovery' => esc_html__('Discovery', 'pn-customers-manager'),
          'proposal' => esc_html__('Proposal', 'pn-customers-manager'),
          'negotiation' => esc_html__('Negotiation', 'pn-customers-manager'),
          'closed_won' => esc_html__('Closed won', 'pn-customers-manager'),
          'closed_lost' => esc_html__('Closed lost', 'pn-customers-manager'),
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_priority'] = [
        'id' => 'pn_cm_organization_priority',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Commercial priority', 'pn-customers-manager'),
        'options' => [
          '' => esc_html__('Select a priority', 'pn-customers-manager'),
          'high' => esc_html__('High', 'pn-customers-manager'),
          'medium' => esc_html__('Medium', 'pn-customers-manager'),
          'low' => esc_html__('Low', 'pn-customers-manager'),
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_health'] = [
        'id' => 'pn_cm_organization_health',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Account health', 'pn-customers-manager'),
        'options' => [
          '' => esc_html__('Select a health status', 'pn-customers-manager'),
          'healthy' => esc_html__('Healthy / growing', 'pn-customers-manager'),
          'risk' => esc_html__('At risk', 'pn-customers-manager'),
          'churn' => esc_html__('Possible churn', 'pn-customers-manager'),
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_lead_score'] = [
        'id' => 'pn_cm_organization_lead_score',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'range',
        'min' => 0,
        'max' => 100,
        'step' => 5,
        'label' => esc_html__('Lead score', 'pn-customers-manager'),
        'description' => esc_html__('0 = cold lead, 100 = hot lead.', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_owner'] = [
        'id' => 'pn_cm_organization_owner',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Primary owner', 'pn-customers-manager'),
        'options' => $this->pn_customers_manager_get_owner_select_options(),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_collaborators'] = [
        'id' => 'pn_cm_organization_collaborators',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'multiple' => true,
        'label' => esc_html__('Assigned collaborators', 'pn-customers-manager'),
        'description' => esc_html__('Select other team members involved with the account.', 'pn-customers-manager'),
        'options' => $this->pn_customers_manager_get_owner_select_options(true),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_last_contact_date'] = [
        'id' => 'pn_cm_organization_last_contact_date',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'date',
        'label' => esc_html__('Last contact', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_last_contact_channel'] = [
        'id' => 'pn_cm_organization_last_contact_channel',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Last contact channel', 'pn-customers-manager'),
        'options' => [
          '' => esc_html__('Select a channel', 'pn-customers-manager'),
          'email' => esc_html__('Email', 'pn-customers-manager'),
          'call' => esc_html__('Call', 'pn-customers-manager'),
          'meeting' => esc_html__('Meeting', 'pn-customers-manager'),
          'chat' => esc_html__('Chat / messaging', 'pn-customers-manager'),
          'event' => esc_html__('Event', 'pn-customers-manager'),
          'other' => esc_html__('Other', 'pn-customers-manager'),
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_next_action'] = [
        'id' => 'pn_cm_organization_next_action',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'textarea',
        'label' => esc_html__('Next agreed step', 'pn-customers-manager'),
        'placeholder' => esc_html__('Describe the next milestone or commitment.', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_billing_email'] = [
        'id' => 'pn_cm_organization_billing_email',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'email',
        'label' => esc_html__('Billing email', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_billing_phone'] = [
        'id' => 'pn_cm_organization_billing_phone',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'tel',
        'label' => esc_html__('Billing phone', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_billing_address'] = [
        'id' => 'pn_cm_organization_billing_address',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('Billing address', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_tags'] = [
        'id' => 'pn_cm_organization_tags',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('Tags', 'pn-customers-manager'),
        'placeholder' => esc_html__('E.g.: VIP Clients, Renewal, Partner', 'pn-customers-manager'),
        'description' => esc_html__('Separate tags with commas.', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_notes'] = [
        'id' => 'pn_cm_organization_notes',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'textarea',
        'label' => esc_html__('Internal notes', 'pn-customers-manager'),
        'placeholder' => esc_html__('Additional context for the commercial team.', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_section_advanced_end'] = [
        'id' => 'pn_cm_organization_section_advanced_end',
        'section' => 'end',
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_section_funnel_start'] = [
        'id' => 'pn_cm_organization_section_funnel_start',
        'section' => 'start',
        'label' => esc_html__('Commercial funnel', 'pn-customers-manager'),
        'description' => esc_html__('Link this organization to a funnel and track its stage.', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_funnel_id'] = [
        'id' => 'pn_cm_organization_funnel_id',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Assigned funnel', 'pn-customers-manager'),
        'options' => self::pn_customers_manager_get_funnel_select_options($organization_id),
        'placeholder' => esc_html__('Select a funnel', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_funnel_stage'] = [
        'id' => 'pn_cm_organization_funnel_stage',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Current stage', 'pn-customers-manager'),
        'options' => self::pn_customers_manager_get_funnel_stage_options($organization_id),
        'placeholder' => esc_html__('Select a funnel stage', 'pn-customers-manager'),
        'description' => esc_html__('The available stages come from the funnel definition (one per line).', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_funnel_status'] = [
        'id' => 'pn_cm_organization_funnel_status',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Funnel status', 'pn-customers-manager'),
        'options' => self::pn_customers_manager_get_funnel_status_options(),
        'placeholder' => esc_html__('Select a funnel status', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_section_funnel_end'] = [
        'id' => 'pn_cm_organization_section_funnel_end',
        'section' => 'end',
      ];
      $pn_customers_manager_fields_meta['pn_cm_organization_form'] = [
        'id' => 'pn_cm_organization_form',
        'input' => 'input',
        'type' => 'hidden',
      ];
      $pn_customers_manager_fields_meta['pn_customers_manager_ajax_nonce'] = [
        'id' => 'pn_customers_manager_ajax_nonce',
        'input' => 'input',
        'type' => 'nonce',
      ];
    return $pn_customers_manager_fields_meta;
  }

  /**
   * Register Organization.
   *
   * @since    1.0.0
   */
  public function pn_cm_organization_register_post_type() {
    $labels = [
      'name'                => _x('Organization', 'Post Type general name', 'pn-customers-manager'),
      'singular_name'       => _x('Organization', 'Post Type singular name', 'pn-customers-manager'),
      'menu_name'           => esc_html(__('Organizations', 'pn-customers-manager')),
      'parent_item_colon'   => esc_html(__('Parent Organization', 'pn-customers-manager')),
      'all_items'           => esc_html(__('All Organizations', 'pn-customers-manager')),
      'view_item'           => esc_html(__('View Organization', 'pn-customers-manager')),
      'add_new_item'        => esc_html(__('Add new Organization', 'pn-customers-manager')),
      'add_new'             => esc_html(__('Add new Organization', 'pn-customers-manager')),
      'edit_item'           => esc_html(__('Edit Organization', 'pn-customers-manager')),
      'update_item'         => esc_html(__('Update Organization', 'pn-customers-manager')),
      'search_items'        => esc_html(__('Search Organizations', 'pn-customers-manager')),
      'not_found'           => esc_html(__('Not Organization found', 'pn-customers-manager')),
      'not_found_in_trash'  => esc_html(__('Not Organization found in Trash', 'pn-customers-manager')),
    ];

    $args = [
      'labels'              => $labels,
      'rewrite'             => ['slug' => (!empty(get_option('pn_customers_manager_pn_cm_organization_slug')) ? get_option('pn_customers_manager_pn_cm_organization_slug') : 'pn-customers-manager'), 'with_front' => false],
      'label'               => esc_html(__('Organizations', 'pn-customers-manager')),
      'description'         => esc_html(__('Organization description', 'pn-customers-manager')),
      'supports'            => ['title', 'editor', 'excerpt', 'author', 'thumbnail', 'revisions', 'page-attributes', ], // No 'comments': CRM records do not use WP comments, so no Comments column/metabox.
      'hierarchical'        => true,
      'public'              => true,
      'show_ui'             => true,
      'show_in_menu'        => false, // Menu added manually in settings
      'show_in_nav_menus'   => true,
      'show_in_admin_bar'   => true,
      'menu_position'       => 5,
      'menu_icon'           => esc_url(PN_CUSTOMERS_MANAGER_URL . 'assets/media/pn-customers-manager-funnel-menu-icon.svg'),
      'can_export'          => true,
      'has_archive'         => false,
      'exclude_from_search' => true,
      'publicly_queryable'  => false,
      'capability_type'     => 'page',
      'capabilities'        => PN_CUSTOMERS_MANAGER_ROLE_PN_CM_ORGANIZATION_CAPABILITIES,
      'taxonomies'          => ['pn_cm_organization_category'],
      'show_in_rest'        => true, /* REST API */
    ];

    register_post_type('pn_cm_organization', $args);
    add_theme_support('post-thumbnails', ['page', 'pn_cm_organization']);
  }

  /**
   * Add Organization dashboard metabox.
   *
   * @since    1.0.0
   */
  public function pn_cm_organization_add_meta_box() {
    add_meta_box('pn_customers_manager_meta_box', esc_html(__('Organization details', 'pn-customers-manager')), [$this, 'pn_cm_organization_meta_box_function'], 'pn_cm_organization', 'normal', 'high', ['__block_editor_compatible_meta_box' => true,]);
  }

  /**
   * Defines Organization dashboard contents.
   *
   * @since    1.0.0
   */
  public function pn_cm_organization_meta_box_function($post) {
    $fields = self::pn_cm_organization_get_fields_meta($post->ID);
    $fields = PN_CUSTOMERS_MANAGER_Settings::pn_customers_manager_filter_cpt_fields($fields, 'pn_cm_organization');
    foreach ($fields as $pn_customers_manager_field) {
      if (!is_null(PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder($pn_customers_manager_field, 'post', $post->ID))) {
        echo wp_kses(PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder($pn_customers_manager_field, 'post', $post->ID), PN_CUSTOMERS_MANAGER_KSES);
      }
    }
  }

  /**
   * Defines single template for Organization.
   *
   * @since    1.0.0
   */
  public function pn_cm_organization_single_template($single) {
    if (get_post_type() == 'pn_cm_organization') {
      if (file_exists(PN_CUSTOMERS_MANAGER_DIR . 'templates/public/single-pn_cm_organization.php')) {
        return PN_CUSTOMERS_MANAGER_DIR . 'templates/public/single-pn_cm_organization.php';
      }
    }

    return $single;
  }

  /**
   * Defines archive template for Organization.
   *
   * @since    1.0.0
   */
  public function pn_cm_organization_archive_template($archive) {
    if (get_post_type() == 'pn_cm_organization') {
      if (file_exists(PN_CUSTOMERS_MANAGER_DIR . 'templates/public/archive-pn_cm_organization.php')) {
        return PN_CUSTOMERS_MANAGER_DIR . 'templates/public/archive-pn_cm_organization.php';
      }
    }

    return $archive;
  }

  public function pn_cm_organization_save_post($post_id, $cpt, $update) {
    if($cpt->post_type == 'pn_cm_organization' && array_key_exists('pn_cm_organization_form', $_POST)){
      // Always require nonce verification
      if (!array_key_exists('pn_customers_manager_ajax_nonce', $_POST)) {
        echo wp_json_encode([
          'error_key' => 'pn_customers_manager_nonce_error_required',
          'error_content' => esc_html(__('Security check failed: Nonce is required.', 'pn-customers-manager')),
        ]);

        exit;
      }

      if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pn_customers_manager_ajax_nonce'])), 'pn-customers-manager-nonce')) {
        echo wp_json_encode([
          'error_key' => 'pn_customers_manager_nonce_error_invalid',
          'error_content' => esc_html(__('Security check failed: Invalid nonce.', 'pn-customers-manager')),
        ]);

        exit;
      }

      if (!array_key_exists('pn_customers_manager_duplicate', $_POST)) {
        foreach (array_merge(self::pn_cm_organization_get_fields(), self::pn_cm_organization_get_fields_meta($post_id)) as $pn_customers_manager_field) {
          $pn_customers_manager_input = array_key_exists('input', $pn_customers_manager_field) ? $pn_customers_manager_field['input'] : '';

          if (array_key_exists($pn_customers_manager_field['id'], $_POST) || $pn_customers_manager_input == 'html_multi') {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via pn_customers_manager_sanitizer.
            $pn_customers_manager_value = array_key_exists($pn_customers_manager_field['id'], $_POST) ?
              PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_sanitizer(
                wp_unslash($_POST[$pn_customers_manager_field['id']]),
                $pn_customers_manager_field['input'],
                !empty($pn_customers_manager_field['type']) ? $pn_customers_manager_field['type'] : '',
                $pn_customers_manager_field // Pass the entire field config
              ) : '';

            if (!empty($pn_customers_manager_input)) {
              switch ($pn_customers_manager_input) {
                case 'input':
                  if (array_key_exists('type', $pn_customers_manager_field) && $pn_customers_manager_field['type'] == 'checkbox') {
                    if (isset($_POST[$pn_customers_manager_field['id']])) {
                      update_post_meta($post_id, $pn_customers_manager_field['id'], $pn_customers_manager_value);
                    } else {
                      update_post_meta($post_id, $pn_customers_manager_field['id'], '');
                    }
                  } else {
                    update_post_meta($post_id, $pn_customers_manager_field['id'], $pn_customers_manager_value);
                  }

                  break;
                case 'select':
                  if (array_key_exists('multiple', $pn_customers_manager_field) && $pn_customers_manager_field['multiple']) {
                    $multi_array = [];
                    $empty = true;

                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via pn_customers_manager_sanitizer in the loop.
                    foreach (wp_unslash($_POST[$pn_customers_manager_field['id']]) as $multi_value) {
                      $multi_array[] = PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_sanitizer(
                        $multi_value,
                        $pn_customers_manager_field['input'],
                        !empty($pn_customers_manager_field['type']) ? $pn_customers_manager_field['type'] : '',
                        $pn_customers_manager_field // Pass the entire field config
                      );
                    }

                    update_post_meta($post_id, $pn_customers_manager_field['id'], $multi_array);
                  } else {
                    update_post_meta($post_id, $pn_customers_manager_field['id'], $pn_customers_manager_value);
                  }

                  break;
                case 'html_multi':
                  foreach ($pn_customers_manager_field['html_multi_fields'] as $pn_customers_manager_multi_field) {
                    if (array_key_exists($pn_customers_manager_multi_field['id'], $_POST)) {
                      $multi_array = [];
                      $empty = true;

                      // Sanitize the POST data before using it
                      // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Values are sanitized via sanitize_text_field and wp_unslash in the callback.
                      $sanitized_post_data = isset($_POST[$pn_customers_manager_multi_field['id']]) ?
                        array_map(function($value) {
                            return sanitize_text_field(wp_unslash($value));
                        }, (array)$_POST[$pn_customers_manager_multi_field['id']]) : [];
                      
                      foreach ($sanitized_post_data as $multi_value) {
                        if (!empty($multi_value)) {
                          $empty = false;
                        }

                        $multi_array[] = PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_sanitizer(
                          $multi_value, 
                          $pn_customers_manager_multi_field['input'], 
                          !empty($pn_customers_manager_multi_field['type']) ? $pn_customers_manager_multi_field['type'] : '',
                          $pn_customers_manager_multi_field // Pass the entire field config
                        );
                      }

                      if (!$empty) {
                        update_post_meta($post_id, $pn_customers_manager_multi_field['id'], $multi_array);
                      } else {
                        update_post_meta($post_id, $pn_customers_manager_multi_field['id'], '');
                      }
                    }
                  }

                  break;
                case 'tags':
                  // Handle tags field - save as array
                  $tags_array_field_name = $pn_customers_manager_field['id'] . '_tags_array';
                  if (array_key_exists($tags_array_field_name, $_POST)) {
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via pn_customers_manager_sanitizer.
                    $tags_json = PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_sanitizer(
                      wp_unslash($_POST[$tags_array_field_name]),
                      'input',
                      'text',
                      $pn_customers_manager_field
                    );
                    
                    // Decode JSON and save as array
                    $tags_array = json_decode($tags_json, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($tags_array)) {
                      update_post_meta($post_id, $pn_customers_manager_field['id'], $tags_array);
                    } else {
                      // Fallback: treat as comma-separated string
                      // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via pn_customers_manager_sanitizer.
                      $tags_string = PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_sanitizer(
                        wp_unslash($_POST[$pn_customers_manager_field['id']]),
                        'input',
                        'text',
                        $pn_customers_manager_field
                      );
                      $tags_array = array_map('trim', explode(',', $tags_string));
                      $tags_array = array_filter($tags_array); // Remove empty values
                      update_post_meta($post_id, $pn_customers_manager_field['id'], $tags_array);
                    }
                  } else {
                    // Fallback: save the text input value as comma-separated array
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via pn_customers_manager_sanitizer.
                    $tags_string = PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_sanitizer(
                      wp_unslash($_POST[$pn_customers_manager_field['id']]),
                      'input',
                      'text',
                      $pn_customers_manager_field
                    );
                    $tags_array = array_map('trim', explode(',', $tags_string));
                    $tags_array = array_filter($tags_array); // Remove empty values
                    update_post_meta($post_id, $pn_customers_manager_field['id'], $tags_array);
                  }
                  break;
                default:
                  update_post_meta($post_id, $pn_customers_manager_field['id'], $pn_customers_manager_value);
                  break;
              }
            }
          } else {
            update_post_meta($post_id, $pn_customers_manager_field['id'], '');
          }
        }
      }
    }
  }

  public function pn_cm_organization_form_save($element_id, $key_value, $cm_pn_form_type, $cm_pn_form_subtype) {
    $post_type = !empty(get_post_type($element_id)) ? get_post_type($element_id) : 'pn_cm_organization';

    if ($post_type == 'pn_cm_organization') {
      switch ($cm_pn_form_type) {
        case 'post':
          switch ($cm_pn_form_subtype) {
            case 'post_new':
              if (!empty($key_value)) {
                foreach ($key_value as $key => $value) {
                  if (strpos((string)$key, 'pn_customers_manager_') !== false) {
                    delete_post_meta($element_id, $key);
                  }
                }
              }

              $post_functions = new PN_CUSTOMERS_MANAGER_Functions_Post();
              $pn_cm_organization_title = isset($key_value['pn_cm_organization_title']) ? $key_value['pn_cm_organization_title'] : '';
              $pn_cm_organization_description = isset($key_value['pn_cm_organization_description']) ? $key_value['pn_cm_organization_description'] : '';
              $organization_id = $post_functions->pn_customers_manager_insert_post(esc_html($pn_cm_organization_title), $pn_cm_organization_description, '', sanitize_title(esc_html($pn_cm_organization_title)), 'pn_cm_organization', 'publish', get_current_user_id());

              if (!empty($key_value)) {
                foreach ($key_value as $key => $value) {
                  update_post_meta($organization_id, $key, $value);
                }
              }

              break;
            case 'post_edit':
              if (!empty($key_value)) {
                foreach ($key_value as $key => $value) {
                  if (strpos((string)$key, 'pn_customers_manager_') !== false) {
                    delete_post_meta($element_id, $key);
                  }
                }
              }

              $organization_id = $element_id;
              $pn_cm_organization_title = isset($key_value['pn_cm_organization_title']) ? $key_value['pn_cm_organization_title'] : '';
              $pn_cm_organization_description = isset($key_value['pn_cm_organization_description']) ? $key_value['pn_cm_organization_description'] : '';
              wp_update_post(['ID' => $organization_id, 'post_title' => $pn_cm_organization_title, 'post_content' => $pn_cm_organization_description,]);

              if (!empty($key_value)) {
                foreach ($key_value as $key => $value) {
                  update_post_meta($organization_id, $key, $value);
                }
              }

              break;
          }
      }
    }
  }

  public function pn_cm_organization_register_scripts() {
    if (!wp_script_is('pn-customers-manager-aux', 'registered')) {
      wp_register_script('pn-customers-manager-aux', PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-aux.js', [], PN_CUSTOMERS_MANAGER_VERSION, true);
    }

    if (!wp_script_is('pn-customers-manager-forms', 'registered')) {
      wp_register_script('pn-customers-manager-forms', PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-forms.js', [], PN_CUSTOMERS_MANAGER_VERSION, true);
    }
    
    if (!wp_script_is('pn-customers-manager-selector', 'registered')) {
      wp_register_script('pn-customers-manager-selector', PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-selector.js', [], PN_CUSTOMERS_MANAGER_VERSION, true);
    }
  }

  public function pn_cm_organization_print_scripts() {
    wp_print_scripts(['pn-customers-manager-aux', 'pn-customers-manager-forms', 'pn-customers-manager-selector']);
  }

  public function pn_cm_organization_list_wrapper() {
    // Only CRM managers and administrators can access organizations.
    if ( ! is_user_logged_in() ) {
      return do_shortcode( '[pn-customers-manager-call-to-action'
        . ' pn_customers_manager_call_to_action_icon="admin_panel_settings"'
        . ' pn_customers_manager_call_to_action_title="' . esc_attr__( 'Access restricted', 'pn-customers-manager' ) . '"'
        . ' pn_customers_manager_call_to_action_content="' . esc_attr__( 'You do not have permission to access this section.', 'pn-customers-manager' ) . '"'
        . ' pn_customers_manager_call_to_action_button_link="#"'
        . ' pn_customers_manager_call_to_action_button_text="' . esc_attr__( 'Log in', 'pn-customers-manager' ) . '"'
        . ' pn_customers_manager_call_to_action_button_class="userspn-profile-popup-btn"'
        . ' pn_customers_manager_call_to_action_button_data_key="data-userspn-action"'
        . ' pn_customers_manager_call_to_action_button_data_value="login"'
        . ']' );
    }

    if ( ! current_user_can( 'edit_pn_cm_organizations' ) ) {
      return do_shortcode( '[pn-customers-manager-call-to-action'
        . ' pn_customers_manager_call_to_action_icon="admin_panel_settings"'
        . ' pn_customers_manager_call_to_action_title="' . esc_attr__( 'Access restricted', 'pn-customers-manager' ) . '"'
        . ' pn_customers_manager_call_to_action_content="' . esc_attr__( 'You do not have permission to access this section.', 'pn-customers-manager' ) . '"'
        . ']' );
    }

    $stages_config = class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ? PN_CUSTOMERS_MANAGER_Clients::get_stages_config() : [];
    $stages        = array_map( function( $s ) { return $s['name']; }, $stages_config );
    $stage_counts  = self::get_org_stage_counts();
    $nonce         = wp_create_nonce( 'pn-customers-manager-nonce' );
    $ajax_url      = admin_url( 'admin-ajax.php' );

    wp_enqueue_style( 'pn-customers-manager', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager.css', [], ( defined( 'PN_CUSTOMERS_MANAGER_DIR' ) && file_exists( PN_CUSTOMERS_MANAGER_DIR . 'assets/css/pn-customers-manager.css' ) ? filemtime( PN_CUSTOMERS_MANAGER_DIR . 'assets/css/pn-customers-manager.css' ) : ( PN_CUSTOMERS_MANAGER_VERSION ) ) );
    wp_enqueue_style( 'pn-customers-manager-popups', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-popups.css', [], PN_CUSTOMERS_MANAGER_VERSION );
    wp_enqueue_style( 'pn-customers-manager-tooltips', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-tooltips.css', [], PN_CUSTOMERS_MANAGER_VERSION );
    wp_enqueue_style( 'pn-customers-manager-clients', PN_CUSTOMERS_MANAGER_URL . 'assets/css/admin/pn-customers-manager-clients.css', [], PN_CUSTOMERS_MANAGER_VERSION );
    wp_enqueue_script( 'pn-customers-manager-popups', PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-popups.js', [ 'jquery' ], PN_CUSTOMERS_MANAGER_VERSION, true );
    wp_enqueue_script( 'pn-customers-manager-tooltips', PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-tooltips.js', [ 'jquery' ], PN_CUSTOMERS_MANAGER_VERSION, true );
    wp_enqueue_script( 'pn-customers-manager-clients', PN_CUSTOMERS_MANAGER_URL . 'assets/js/admin/pn-customers-manager-clients.js', [ 'jquery' ], PN_CUSTOMERS_MANAGER_VERSION, true );
    wp_localize_script( 'pn-customers-manager-clients', 'pnCmClients', [
      'ajaxUrl' => $ajax_url,
      'nonce'   => $nonce,
      'i18n'    => [
        'loading'   => __( 'Loading...', 'pn-customers-manager' ),
        'error'     => __( 'Error', 'pn-customers-manager' ),
        'completed' => __( 'Completed', 'pn-customers-manager' ),
        'active'    => __( 'Active', 'pn-customers-manager' ),
      ],
    ] );
    wp_enqueue_script( 'pn-customers-manager-organizations', PN_CUSTOMERS_MANAGER_URL . 'assets/js/admin/pn-customers-manager-organizations.js', [ 'jquery', 'pn-customers-manager-popups', 'pn-customers-manager-tooltips', 'pn-customers-manager-clients' ], PN_CUSTOMERS_MANAGER_VERSION, true );
    wp_localize_script( 'pn-customers-manager-organizations', 'pnCmOrgs', [
      'ajaxUrl' => $ajax_url,
      'nonce'   => $nonce,
      'stages'  => $stages,
      'i18n'    => [
        'loading'       => __( 'Loading...', 'pn-customers-manager' ),
        'error'         => __( 'Error', 'pn-customers-manager' ),
        'title'         => __( 'Title', 'pn-customers-manager' ),
        'email'         => __( 'Email', 'pn-customers-manager' ),
        'phone'         => __( 'Phone', 'pn-customers-manager' ),
        'stage'         => __( 'Stage', 'pn-customers-manager' ),
        'save'          => __( 'Save', 'pn-customers-manager' ),
        'cancel'        => __( 'Cancel', 'pn-customers-manager' ),
        'saving'        => __( 'Saving...', 'pn-customers-manager' ),
        'addOrg'        => __( 'Add Organization', 'pn-customers-manager' ),
        'errorTitle'    => __( 'Organization title is required.', 'pn-customers-manager' ),
        'errorGeneric'  => __( 'An error occurred. Please try again.', 'pn-customers-manager' ),
        'confirmDelete' => __( 'Are you sure you want to delete this organization?', 'pn-customers-manager' ),
        'orderAsc'      => __( 'Ascending', 'pn-customers-manager' ),
        'orderDesc'     => __( 'Descending', 'pn-customers-manager' ),
        'transformToClient'       => __( 'Transform to client', 'pn-customers-manager' ),
        'confirmTransformToClient' => __( 'Transform this organization into a client? The organization will be deleted.', 'pn-customers-manager' ),
        'transformed'             => __( 'Transformed successfully.', 'pn-customers-manager' ),
      ],
    ] );

    ob_start();
    ?>
    <div class="wrap pn-cm-clients-wrap pn-cm-orgs-wrap">
      <div class="pn-cm-clients-topbar">
        <div class="pn-cm-clients-topbar-left">
          <button type="button" id="pn-cm-orgs-sort-toggle" class="pn-cm-clients-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e( 'Sort', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Sort', 'pn-customers-manager' ); ?>">
            <span class="material-icons-outlined">sort</span>
          </button>
          <button type="button" id="pn-cm-orgs-filter-toggle" class="pn-cm-clients-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e( 'Filter', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Filter', 'pn-customers-manager' ); ?>">
            <span class="material-icons-outlined">filter_list</span>
          </button>
          <button type="button" id="pn-cm-orgs-add" class="pn-cm-clients-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e( 'Add organization', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Add organization', 'pn-customers-manager' ); ?>">
            <span class="material-icons-outlined">domain_add</span>
          </button>
          <?php if ( current_user_can( 'edit_pn_cm_organizations' ) && class_exists( 'PN_CUSTOMERS_MANAGER_Csv_Import' ) ) : ?>
            <button type="button" id="pn-cm-orgs-csv-import" class="pn-cm-clients-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e( 'Import CSV', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Import CSV', 'pn-customers-manager' ); ?>">
              <span class="material-icons-outlined">upload_file</span>
            </button>
          <?php endif; ?>
          <button type="button" id="pn-cm-orgs-csv-export" class="pn-cm-clients-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e( 'Export CSV', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Export CSV', 'pn-customers-manager' ); ?>">
            <span class="material-icons-outlined">download</span>
          </button>
        </div>
        <div class="pn-cm-clients-topbar-right">
          <select aria-label="Results per page" id="pn-cm-orgs-per-page" class="pn-cm-clients-per-page-select">
            <option value="10">10</option>
            <option value="20" selected>20</option>
            <option value="50">50</option>
            <option value="100">100</option>
          </select>
          <span class="pn-cm-clients-toolbar-label"><?php esc_html_e( 'per page', 'pn-customers-manager' ); ?></span>

          <div class="pn-cm-clients-view-toggle">
            <button type="button" class="pn-cm-orgs-view-btn pn-cm-clients-view-btn active pn-customers-manager-tooltip" data-view="grid" title="<?php esc_attr_e( 'Grid view', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Grid view', 'pn-customers-manager' ); ?>">
              <span class="material-icons-outlined">grid_view</span>
            </button>
            <button type="button" class="pn-cm-orgs-view-btn pn-cm-clients-view-btn pn-customers-manager-tooltip" data-view="list" title="<?php esc_attr_e( 'List view', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'List view', 'pn-customers-manager' ); ?>">
              <span class="material-icons-outlined">view_list</span>
            </button>
          </div>
        </div>
      </div>

      <div id="pn-cm-orgs-drawer-overlay" class="pn-cm-clients-drawer-overlay"></div>
      <div id="pn-cm-orgs-sort-drawer" class="pn-cm-clients-drawer">
        <div class="pn-cm-clients-drawer-header">
          <span class="pn-cm-clients-drawer-title"><?php esc_html_e( 'Sort', 'pn-customers-manager' ); ?></span>
          <button type="button" class="pn-cm-clients-drawer-close pn-customers-manager-tooltip" title="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined">close</i></button>
        </div>
        <div class="pn-cm-clients-drawer-body">
          <div class="pn-cm-clients-drawer-section">
            <select aria-label="Sort order" id="pn-cm-orgs-orderby" class="pn-cm-clients-panel-select">
              <option value="date" selected><?php esc_html_e( 'Date', 'pn-customers-manager' ); ?></option>
              <option value="title"><?php esc_html_e( 'Name', 'pn-customers-manager' ); ?></option>
              <option value="email"><?php esc_html_e( 'Email', 'pn-customers-manager' ); ?></option>
              <option value="city"><?php esc_html_e( 'City', 'pn-customers-manager' ); ?></option>
            </select>
            <button type="button" id="pn-cm-orgs-order-toggle" class="pn-cm-clients-order-toggle pn-customers-manager-tooltip" data-order="DESC" title="<?php esc_attr_e( 'Descending', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Descending', 'pn-customers-manager' ); ?>">
              
              <span class="pn-cm-clients-order-label"><?php esc_html_e( 'Descending', 'pn-customers-manager' ); ?></span>
            </button>
          </div>
        </div>
      </div>
      <div id="pn-cm-orgs-filter-drawer" class="pn-cm-clients-drawer">
        <div class="pn-cm-clients-drawer-header">
          <span class="pn-cm-clients-drawer-title"><?php esc_html_e( 'Filter', 'pn-customers-manager' ); ?></span>
          <span class="pn-cm-clients-drawer-header-actions">
            <button type="button" id="pn-cm-orgs-clear-filters" class="pn-cm-clients-drawer-header-btn pn-customers-manager-tooltip" title="<?php esc_attr_e( 'Clear all', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Clear all', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined">clear_all</i></button>
            <button type="button" class="pn-cm-clients-drawer-close pn-customers-manager-tooltip" title="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined">close</i></button>
          </span>
        </div>
        <div class="pn-cm-clients-drawer-body">
          <div class="pn-cm-clients-drawer-section">
            <input aria-label="Search by name, email, phone" type="text" id="pn-cm-orgs-search" class="pn-cm-clients-panel-input" placeholder="<?php esc_attr_e( 'Search by name, email, phone...', 'pn-customers-manager' ); ?>" />
          </div>
        </div>
      </div>

      <?php if ( ! empty( $stages_config ) ) : ?>
      <div class="pn-customers-manager-tabs pn-cm-clients-stages-bar">
        <button type="button" class="pn-customers-manager-tab-links pn-cm-orgs-stage-tab active" data-stage="">
          <?php esc_html_e( 'All', 'pn-customers-manager' ); ?>
          <span class="pn-cm-clients-stage-count"><?php echo esc_html( array_sum( $stage_counts ) ); ?></span>
        </button>
        <?php foreach ( $stages_config as $sc ) :
          $sc_name  = $sc['name'];
          $sc_color = $sc['color'];
          $sc_desc  = isset( $sc['description'] ) ? $sc['description'] : '';
          $sc_count = isset( $stage_counts[ $sc_name ] ) ? $stage_counts[ $sc_name ] : 0;
        ?>
          <button type="button" class="pn-customers-manager-tab-links pn-cm-orgs-stage-tab<?php echo ! empty( $sc_desc ) ? ' pn-customers-manager-tooltip' : ''; ?>" data-stage="<?php echo esc_attr( $sc_name ); ?>" style="--stage-color:<?php echo esc_attr( $sc_color ); ?>;"<?php if ( ! empty( $sc_desc ) ) : ?> data-pn-customers-manager-tooltip="<?php echo esc_attr( $sc_desc ); ?>"<?php endif; ?>>
            <span class="pn-cm-clients-stage-indicator" style="background:<?php echo esc_attr( $sc_color ); ?>;"></span>
            <?php echo esc_html( $sc_name ); ?>
            <span class="pn-cm-clients-stage-count"><?php echo esc_html( $sc_count ); ?></span>
          </button>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div id="pn-cm-orgs-content" class="pn-cm-clients-content pn-cm-clients-grid">
        <!-- Loaded via AJAX -->
      </div>

      <div id="pn-cm-orgs-pagination" class="pn-cm-clients-pagination"></div>
    </div>

    <div class="pn-customers-manager-popup-overlay pn-customers-manager-display-none-soft" style="display:none;"></div>

    <div id="pn-cm-orgs-add-popup" class="pn-customers-manager-popup pn-customers-manager-popup-size-medium pn-customers-manager-display-none-soft" style="display:none;" role="dialog" aria-modal="true">
      <div class="pn-customers-manager-popup-content">
        <div id="pn-cm-orgs-add-body"></div>
      </div>
    </div>

    <div id="pn-cm-orgs-view-popup" class="pn-customers-manager-popup pn-customers-manager-popup-size-medium pn-customers-manager-display-none-soft" style="display:none;" role="dialog" aria-modal="true">
      <div class="pn-customers-manager-popup-content">
        <div id="pn-cm-orgs-view-body"></div>
      </div>
    </div>

    <div id="pn-cm-orgs-edit-popup" class="pn-customers-manager-popup pn-customers-manager-popup-size-medium pn-customers-manager-display-none-soft" style="display:none;" role="dialog" aria-modal="true">
      <div class="pn-customers-manager-popup-content">
        <div id="pn-cm-orgs-edit-body"></div>
      </div>
    </div>
    <?php
    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Csv_Import' ) ) {
      PN_CUSTOMERS_MANAGER_Csv_Import::pn_customers_manager_csv_render_frontend();
    }

    $pn_customers_manager_return_string = ob_get_contents();
    ob_end_clean();
    return $pn_customers_manager_return_string;
  }

  /**
   * Register Gutenberg block for organization list.
   *
   * @since    1.0.0
   */
  public function register_organization_list_block() {
    if (!function_exists('register_block_type')) {
      return;
    }

    wp_register_script(
      'pn-customers-manager-organization-list-block',
      PN_CUSTOMERS_MANAGER_URL . 'assets/js/blocks/pn-customers-manager-organization-list.js',
      ['wp-blocks', 'wp-element', 'wp-i18n', 'wp-components', 'wp-block-editor', 'pn-customers-manager-block-preview'],
      PN_CUSTOMERS_MANAGER_VERSION,
      true
    );

    if (function_exists('wp_set_script_translations')) {
      wp_set_script_translations('pn-customers-manager-organization-list-block', 'pn-customers-manager', PN_CUSTOMERS_MANAGER_DIR . 'languages');
    }

    register_block_type('pn-customers-manager/organization-list', [
      'editor_script'   => 'pn-customers-manager-organization-list-block',
      'render_callback' => [$this, 'render_organization_list_block'],
      'attributes'      => [
        'showSearch'   => [
          'type'    => 'boolean',
          'default' => true,
        ],
        'showAddButton' => [
          'type'    => 'boolean',
          'default' => true,
        ],
        'postsPerPage' => [
          'type'    => 'number',
          'default' => 10,
        ],
      ],
    ]);
  }

  /**
   * Render callback for the organization list Gutenberg block.
   *
   * @param array $attributes Block attributes.
   * @return string
   */
  public function render_organization_list_block( $attributes = [] ) {
    return do_shortcode( '[pn-customers-manager-organization-list]' );
  }

  public function pn_cm_organization_list() {
    // Check if user is logged in
    if (!is_user_logged_in()) {
      // Check if userspn plugin is active
      $userspn_active = false;
      
      // First, try to check if plugin.php is available and use is_plugin_active
      if (!function_exists('is_plugin_active') && file_exists(ABSPATH . 'wp-admin/includes/plugin.php')) {
        require_once(ABSPATH . 'wp-admin/includes/plugin.php');
      }
      
      if (function_exists('is_plugin_active')) {
        $userspn_active = is_plugin_active('userspn/userspn.php') || is_plugin_active('users-pn/users-pn.php');
      }
      
      // Fallback: check if userspn class or function exists
      if (!$userspn_active) {
        $userspn_active = class_exists('USERSPN') || class_exists('USERS_PN') || function_exists('userspn_profile_popup');
      }

      // Prepare call to action parameters
      $cta_atts = [
        'pn_customers_manager_call_to_action_class' => 'pn-customers-manager-p-50 pn-customers-manager-pt-30 pn-customers-manager-max-width-700 pn-customers-manager-margin-auto',
        'pn_customers_manager_call_to_action_icon' => 'admin_panel_settings',
        'pn_customers_manager_call_to_action_title' => __('You need an account', 'pn-customers-manager'),
        'pn_customers_manager_call_to_action_content' => __('You must be registered on the platform to access this tool.', 'pn-customers-manager'),
        'pn_customers_manager_call_to_action_button_text' => __('Create an account', 'pn-customers-manager'),
      ];

      if ($userspn_active) {
        // If userspn is active, use popup button
        $cta_atts['pn_customers_manager_call_to_action_button_link'] = '#';
        $cta_atts['pn_customers_manager_call_to_action_button_class'] = 'userspn-profile-popup-btn';
        $cta_atts['pn_customers_manager_call_to_action_button_data_key'] = 'data-userspn-action';
        $cta_atts['pn_customers_manager_call_to_action_button_data_value'] = 'register';
      } else {
        // If userspn is not active, use WordPress registration URL
        if (function_exists('wp_registration_url')) {
          $registration_url = wp_registration_url();
        } else {
          $registration_url = wp_login_url();
          $registration_url = add_query_arg('action', 'register', $registration_url);
        }
        $cta_atts['pn_customers_manager_call_to_action_button_link'] = $registration_url;
        $cta_atts['pn_customers_manager_call_to_action_button_class'] = '';
      }

      // Build shortcode attributes string
      $shortcode_atts = '';
      foreach ($cta_atts as $key => $value) {
        $shortcode_atts .= ' ' . esc_attr($key) . '="' . esc_attr($value) . '"';
      }

      // Return call to action
      return do_shortcode('[pn-customers-manager-call-to-action' . $shortcode_atts . ']');
    }

    // 1.2.260: paginated (was numberposts=-1 on the front) and the
    // postmeta cache is primed in bulk instead of one query per row.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
    $org_page = !empty($_GET['pn_cm_org_page']) ? max(1, absint($_GET['pn_cm_org_page'])) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $organization_atts = [
      'post_type' => 'pn_cm_organization',
      'post_status' => 'any',
      'posts_per_page' => 50,
      'paged' => $org_page,
      'orderby' => 'menu_order',
      'order' => 'ASC',
      'update_post_meta_cache' => true,
      'update_post_term_cache' => false,
    ];

    if (class_exists('Polylang')) {
      $organization_atts['lang'] = pll_current_language('slug');
    }

    $org_query = new WP_Query($organization_atts);
    $org_max_pages = (int) $org_query->max_num_pages;
    $organization = array_map(function ($p) { return (int) $p->ID; }, (array) $org_query->posts);

    // Filter assets based on user permissions
    $organization = PN_CUSTOMERS_MANAGER_Functions_User::pn_customers_manager_filter_user_posts($organization, 'pn_cm_organization');

    ob_start();
    ?>
      <ul class="pn-customers-manager-organizations pn-customers-manager-list-style-none pn-customers-manager-p-0 pn-customers-manager-margin-auto">
        <?php if (!empty($organization)): ?>
          <?php foreach ($organization as $organization_id):
            $org_email   = get_post_meta($organization_id, 'pn_cm_organization_email', true);
            $org_phone   = get_post_meta($organization_id, 'pn_cm_organization_phone', true);
            $org_address = get_post_meta($organization_id, 'pn_cm_organization_address', true);
            $org_city    = get_post_meta($organization_id, 'pn_cm_organization_city', true);
            $org_region  = get_post_meta($organization_id, 'pn_cm_organization_region', true);
            $org_postal  = get_post_meta($organization_id, 'pn_cm_organization_postal_code', true);
            $org_country = self::pn_cm_organization_get_country_name( get_post_meta($organization_id, 'pn_cm_organization_country', true) );
            $org_full_address = implode(', ', array_filter([$org_address, $org_postal, $org_city, $org_region, $org_country]));
          ?>
            <li class="pn-customers-manager-organization pn-customers-manager-pn_cm_organization-list-item pn-customers-manager-mb-10" data-pn_cm_organization-id="<?php echo esc_attr($organization_id); ?>">
              <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-80-percent">
                  <a href="#" class="pn-customers-manager-popup-open-ajax pn-customers-manager-text-decoration-none" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_organization-view" data-pn-customers-manager-ajax-type="pn_cm_organization_view" data-pn_cm_organization-id="<?php echo esc_attr($organization_id); ?>">
                    <span><?php echo esc_html(get_the_title($organization_id)); ?></span>
                  </a>
                </div>

                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right pn-customers-manager-position-relative">
                  <?php if (!empty($org_email)): ?>
                    <i class="material-icons-outlined pn-customers-manager-list-action-icon pn-customers-manager-btn-copy pn-customers-manager-tooltip" data-pn-customers-manager-copy-text="<?php echo esc_attr($org_email); ?>" title="<?php echo esc_attr($org_email); ?>" data-tooltip="<?php echo esc_attr($org_email); ?>">email</i>
                  <?php endif; ?>
                  <?php if (!empty($org_phone)): ?>
                    <i class="material-icons-outlined pn-customers-manager-list-action-icon pn-customers-manager-btn-copy pn-customers-manager-tooltip" data-pn-customers-manager-copy-text="<?php echo esc_attr($org_phone); ?>" title="<?php echo esc_attr($org_phone); ?>" data-tooltip="<?php echo esc_attr($org_phone); ?>">phone</i>
                  <?php endif; ?>
                  <?php if (!empty($org_full_address)): ?>
                    <i class="material-icons-outlined pn-customers-manager-list-action-icon pn-customers-manager-btn-copy pn-customers-manager-tooltip" data-pn-customers-manager-copy-text="<?php echo esc_attr($org_full_address); ?>" title="<?php echo esc_attr($org_full_address); ?>" data-tooltip="<?php echo esc_attr($org_full_address); ?>">location_on</i>
                  <?php endif; ?>
                  <i class="material-icons-outlined pn-customers-manager-menu-more-btn pn-customers-manager-cursor-pointer pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30">more_vert</i>

                  <div class="pn-customers-manager-menu-more pn-customers-manager-z-index-99 pn-customers-manager-display-none-soft">
                    <ul class="pn-customers-manager-list-style-none">
                      <li>
                        <a href="#" class="pn-customers-manager-popup-open-ajax pn-customers-manager-text-decoration-none" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_organization-view" data-pn-customers-manager-ajax-type="pn_cm_organization_view" data-pn_cm_organization-id="<?php echo esc_attr($organization_id); ?>">
                          <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                            <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                              <p><?php esc_html_e('View Organization', 'pn-customers-manager'); ?></p>
                            </div>
                            <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
                              <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-ml-30">visibility</i>
                            </div>
                          </div>
                        </a>
                      </li>
                      <li>
                        <a href="#" class="pn-customers-manager-popup-open-ajax pn-customers-manager-text-decoration-none" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_organization-edit" data-pn-customers-manager-ajax-type="pn_cm_organization_edit" data-pn_cm_organization-id="<?php echo esc_attr($organization_id); ?>"> 
                          <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                            <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                              <p><?php esc_html_e('Edit Organization', 'pn-customers-manager'); ?></p>
                            </div>
                            <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
                              <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-ml-30">edit</i>
                            </div>
                          </div>
                        </a>
                      </li>
                      <li>
                        <a href="#" class="pn-customers-manager-pn_cm_organization-duplicate-post">
                          <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                            <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                              <p><?php esc_html_e('Duplicate Organization', 'pn-customers-manager'); ?></p>
                            </div>
                            <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
                              <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-ml-30">content_copy</i>
                            </div>
                          </div>
                        </a>
                      </li>
                      <li>
                        <a href="#" class="pn-customers-manager-popup-open" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_organization-remove">
                          <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                            <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                              <p><?php esc_html_e('Remove Organization', 'pn-customers-manager'); ?></p>
                            </div>
                            <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
                              <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-ml-30">delete</i>
                            </div>
                          </div>
                        </a>
                      </li>
                    </ul>
                  </div>
                </div>
              </div>
            </li>
          <?php endforeach ?>
        <?php endif ?>

        <li class="pn-customers-manager-add-new-cpt pn-customers-manager-mt-50 pn-customers-manager-organization" data-pn_cm_organization-id="0">
          <?php if (is_user_logged_in()): ?>
            <a href="#" class="pn-customers-manager-popup-open-ajax pn-customers-manager-text-decoration-none" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_organization-add" data-pn-customers-manager-ajax-type="pn_cm_organization_new">
              <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-tablet-display-block pn-customers-manager-tablet-width-100-percent pn-customers-manager-text-align-center">
                  <i class="material-icons-outlined pn-customers-manager-cursor-pointer pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-width-25">add</i>
                </div>
                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-80-percent pn-customers-manager-tablet-display-block pn-customers-manager-tablet-width-100-percent">
                  <?php esc_html_e('Add new Organization', 'pn-customers-manager'); ?>
                </div>
              </div>
            </a>
          <?php endif ?>
        </li>
      </ul>
      <?php if (!empty($org_max_pages) && $org_max_pages > 1): ?>
        <div class="pn-customers-manager-text-align-center pn-customers-manager-mt-20">
          <?php if ($org_page > 1): ?>
            <a class="pn-customers-manager-btn pn-customers-manager-btn-mini" href="<?php echo esc_url(add_query_arg('pn_cm_org_page', $org_page - 1)); ?>"><?php esc_html_e('Previous', 'pn-customers-manager'); ?></a>
          <?php endif; ?>
          <span class="pn-customers-manager-m-10"><?php echo esc_html(sprintf(/* translators: 1: current page, 2: total pages */ __('Page %1$d of %2$d', 'pn-customers-manager'), $org_page, $org_max_pages)); ?></span>
          <?php if ($org_page < $org_max_pages): ?>
            <a class="pn-customers-manager-btn pn-customers-manager-btn-mini" href="<?php echo esc_url(add_query_arg('pn_cm_org_page', $org_page + 1)); ?>"><?php esc_html_e('Next', 'pn-customers-manager'); ?></a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    <?php
    $pn_customers_manager_return_string = ob_get_contents();
    ob_end_clean(); 
    return $pn_customers_manager_return_string;
  }

  public function pn_cm_organization_view($organization_id) {  
    ob_start();
    self::pn_cm_organization_register_scripts();
    self::pn_cm_organization_print_scripts();
    ?>
      <div class="pn_cm_organization-view pn-customers-manager-p-30" data-pn_cm_organization-id="<?php echo esc_attr($organization_id); ?>">
        <h4 class="pn-customers-manager-text-align-center"><?php echo esc_html(get_the_title($organization_id)); ?></h4>
        
        <div class="pn-customers-manager-word-wrap-break-word">
          <p><?php echo wp_kses(str_replace(']]>', ']]&gt;', apply_filters('the_content', get_post($organization_id)->post_content)), PN_CUSTOMERS_MANAGER_KSES); ?></p>
        </div>

        <div class="pn_cm_organization-view-list">
          <?php foreach (array_merge(self::pn_cm_organization_get_fields(), self::pn_cm_organization_get_fields_meta($organization_id)) as $pn_customers_manager_field): ?>
            <?php echo wp_kses(PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_display_wrapper($pn_customers_manager_field, 'post', $organization_id), PN_CUSTOMERS_MANAGER_KSES); ?>
          <?php endforeach ?>

          <div class="pn-customers-manager-text-align-right pn-customers-manager-organization" data-pn_cm_organization-id="<?php echo esc_attr($organization_id); ?>">
            <a href="#" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-popup-open-ajax" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_organization-edit" data-pn-customers-manager-ajax-type="pn_cm_organization_edit"><?php esc_html_e('Edit Organization', 'pn-customers-manager'); ?></a>
          </div>
        </div>
      </div>
    <?php
    $pn_customers_manager_return_string = ob_get_contents(); 
    ob_end_clean(); 
    return $pn_customers_manager_return_string;
  }

  public function pn_cm_organization_new() {
    if (!is_user_logged_in()) {
      wp_die(esc_html__('You must be logged in to create a new asset.', 'pn-customers-manager'), esc_html__('Access Denied', 'pn-customers-manager'), ['response' => 403]);
    }

    ob_start();
    self::pn_cm_organization_register_scripts();
    self::pn_cm_organization_print_scripts();
    ?>
      <div class="pn_cm_organization-new pn-customers-manager-p-30">
        <h4 class="pn-customers-manager-mb-30"><?php esc_html_e('Add new Organization', 'pn-customers-manager'); ?></h4>

        <form action="" method="post" id="pn-customers-manager-organization-form-new" class="pn-customers-manager-form">      
          <?php foreach (array_merge(self::pn_cm_organization_get_fields(), self::pn_cm_organization_get_fields_meta(0)) as $pn_customers_manager_field): ?>
            <?php echo wp_kses(PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder($pn_customers_manager_field, 'post'), PN_CUSTOMERS_MANAGER_KSES); ?>
          <?php endforeach ?>

          <div class="pn-customers-manager-text-align-right">
            <input class="pn-customers-manager-btn" data-pn-customers-manager-type="post" data-pn-customers-manager-subtype="post_new" data-pn-customers-manager-post-type="pn_cm_organization" type="submit" value="<?php esc_attr_e('Create Organization', 'pn-customers-manager'); ?>"/>
          </div>
        </form> 
      </div>
    <?php
    $pn_customers_manager_return_string = ob_get_contents(); 
    ob_end_clean(); 
    return $pn_customers_manager_return_string;
  }

  public function pn_cm_organization_edit($organization_id) {
    ob_start();
    self::pn_cm_organization_register_scripts();
    self::pn_cm_organization_print_scripts();
    ?>
      <div class="pn_cm_organization-edit pn-customers-manager-p-30">
        <p class="pn-customers-manager-text-align-center pn-customers-manager-mb-0"><?php esc_html_e('Editing', 'pn-customers-manager'); ?></p>
        <h4 class="pn-customers-manager-text-align-center pn-customers-manager-mb-30"><?php echo esc_html(get_the_title($organization_id)); ?></h4>

        <form action="" method="post" id="pn-customers-manager-organization-form-edit" class="pn-customers-manager-form">      
          <?php foreach (array_merge(self::pn_cm_organization_get_fields(), self::pn_cm_organization_get_fields_meta($organization_id)) as $pn_customers_manager_field): ?>
            <?php echo wp_kses(PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder($pn_customers_manager_field, 'post', $organization_id), PN_CUSTOMERS_MANAGER_KSES); ?>
          <?php endforeach ?>

          <div class="pn-customers-manager-text-align-right">
            <input class="pn-customers-manager-btn" type="submit" data-pn-customers-manager-type="post" data-pn-customers-manager-subtype="post_edit" data-pn-customers-manager-post-type="pn_cm_organization" data-pn-customers-manager-post-id="<?php echo esc_attr($organization_id); ?>" value="<?php esc_attr_e('Save Organization', 'pn-customers-manager'); ?>"/>
          </div>
        </form> 
      </div>
    <?php
    $pn_customers_manager_return_string = ob_get_contents(); 
    ob_end_clean(); 
    return $pn_customers_manager_return_string;
  }

  public function pn_cm_organization_history_add($organization_id) {  
    $pn_customers_manager_meta = get_post_meta($organization_id);
    $pn_customers_manager_meta_array = [];

    if (!empty($pn_customers_manager_meta)) {
      foreach ($pn_customers_manager_meta as $pn_customers_manager_meta_key => $pn_customers_manager_meta_value) {
        if (strpos((string)$pn_customers_manager_meta_key, 'pn_customers_manager_') !== false && !empty($pn_customers_manager_meta_value[0])) {
          $pn_customers_manager_meta_array[$pn_customers_manager_meta_key] = $pn_customers_manager_meta_value[0];
        }
      }
    }
    
    if(empty(get_post_meta($organization_id, 'pn_cm_organization_history', true))) {
      update_post_meta($organization_id, 'pn_cm_organization_history', [strtotime('now') => $pn_customers_manager_meta_array]);
    } else {
      $pn_customers_manager_post_meta_new = get_post_meta($organization_id, 'pn_cm_organization_history', true);
      $pn_customers_manager_post_meta_new[strtotime('now')] = $pn_customers_manager_meta_array;
      update_post_meta($organization_id, 'pn_cm_organization_history', $pn_customers_manager_post_meta_new);
    }
  }

  public function pn_cm_organization_get_next($organization_id) {
    $pn_cm_organization_periodicity = get_post_meta($organization_id, 'pn_cm_organization_periodicity', true);
    $pn_cm_organization_date = get_post_meta($organization_id, 'pn_cm_organization_date', true);
    $pn_cm_organization_time = get_post_meta($organization_id, 'pn_cm_organization_time', true);

    $pn_cm_organization_timestamp = strtotime($pn_cm_organization_date . ' ' . $pn_cm_organization_time);

    if (!empty($pn_cm_organization_periodicity) && !empty($pn_cm_organization_timestamp)) {
      $now = strtotime('now');

      while ($pn_cm_organization_timestamp < $now) {
        $pn_cm_organization_timestamp = strtotime('+' . str_replace('_', ' ', $pn_cm_organization_periodicity), $pn_cm_organization_timestamp);
      }

      return $pn_cm_organization_timestamp;
    }
  }

  public function pn_cm_organization_owners($organization_id) {
    $pn_customers_manager_owners = get_post_meta($organization_id, 'pn_customers_manager_owners', true);
    $pn_customers_manager_owners_array = [get_post($organization_id)->post_author];

    if (!empty($pn_customers_manager_owners)) {
      foreach ($pn_customers_manager_owners as $owner_id) {
        $pn_customers_manager_owners_array[] = $owner_id;
      }
    }

    return array_unique($pn_customers_manager_owners_array);
  }

  /* ══════════════════════════════════════════════════════════════════
   * Organizations Dashboard (clients-style grid/list with AJAX).
   * ══════════════════════════════════════════════════════════════════ */

  /**
   * Get organization stage counts.
   *
   * @return array Associative array of stage name => count.
   */
  public static function get_org_stage_counts() {
    global $wpdb;
    $stages_config = class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ? PN_CUSTOMERS_MANAGER_Clients::get_stages_config() : [];
    $stages = array_map( function( $s ) { return $s['name']; }, $stages_config );
    $counts = array_fill_keys( $stages, 0 );

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results(
      "SELECT pm.meta_value AS stage, COUNT(*) AS cnt
       FROM {$wpdb->postmeta} pm
       INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
       WHERE p.post_type = 'pn_cm_organization'
         AND p.post_status IN ('publish', 'private', 'draft')
         AND pm.meta_key = 'pn_cm_organization_client_stage'
         AND pm.meta_value != ''
       GROUP BY pm.meta_value"
    );
    foreach ( $rows as $row ) {
      if ( isset( $counts[ $row->stage ] ) ) {
        $counts[ $row->stage ] = (int) $row->cnt;
      }
    }
    return $counts;
  }

  /**
   * Get organizations list with filtering, sorting, and pagination.
   *
   * @param array $args Query arguments.
   * @return array
   */
  public static function get_organizations( $args = [] ) {
    $defaults = [
      'stage'    => '',
      'search'   => '',
      'per_page' => 20,
      'page'     => 1,
      'orderby'  => 'date',
      'order'    => 'DESC',
    ];
    $args = wp_parse_args( $args, $defaults );

    $query_args = [
      'post_type'      => 'pn_cm_organization',
      'post_status'    => [ 'publish', 'private', 'draft' ],
      'posts_per_page' => $args['per_page'],
      'paged'          => $args['page'],
    ];

    // Ordering.
    switch ( $args['orderby'] ) {
      case 'title':
        $query_args['orderby'] = 'title';
        $query_args['order']   = $args['order'];
        break;
      case 'email':
        $query_args['meta_key'] = 'pn_cm_organization_email'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $query_args['orderby']  = 'meta_value';
        $query_args['order']    = $args['order'];
        break;
      case 'city':
        $query_args['meta_key'] = 'pn_cm_organization_city'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $query_args['orderby']  = 'meta_value';
        $query_args['order']    = $args['order'];
        break;
      default: // date
        $query_args['orderby'] = 'date';
        $query_args['order']   = $args['order'];
        break;
    }

    // Stage filter.
    if ( ! empty( $args['stage'] ) ) {
      $query_args['meta_query'][] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        'key'   => 'pn_cm_organization_client_stage',
        'value' => $args['stage'],
      ];
    }

    // Search.
    if ( ! empty( $args['search'] ) ) {
      $query_args['s'] = $args['search'];
    }

    if ( class_exists( 'Polylang' ) && function_exists( 'pll_current_language' ) ) {
      $query_args['lang'] = pll_current_language( 'slug' );
    }

    $query = new WP_Query( $query_args );
    $orgs  = [];

    if ( $query->have_posts() ) {
      while ( $query->have_posts() ) {
        $query->the_post();
        $org_id    = get_the_ID();
        $org_email = get_post_meta( $org_id, 'pn_cm_organization_email', true );
        $org_phone = get_post_meta( $org_id, 'pn_cm_organization_phone', true );
        $org_city  = get_post_meta( $org_id, 'pn_cm_organization_city', true );
        $org_country_code = get_post_meta( $org_id, 'pn_cm_organization_country', true );
        $org_country = self::pn_cm_organization_get_country_name( $org_country_code );
        $org_stage = get_post_meta( $org_id, 'pn_cm_organization_client_stage', true );
        $org_web   = get_post_meta( $org_id, 'pn_cm_organization_website', true );

        $orgs[] = [
          'id'           => $org_id,
          'title'        => get_the_title(),
          'email'        => $org_email,
          'phone'        => $org_phone,
          'city'         => $org_city,
          'country'      => $org_country,
          'country_code' => strtolower( trim( $org_country_code ) ),
          'stage'        => $org_stage,
          'website'      => $org_web,
          'date'         => get_the_date( 'Y-m-d H:i:s' ),
        ];
      }
      wp_reset_postdata();
    }

    // If search also matches meta fields, do a secondary search.
    if ( ! empty( $args['search'] ) ) {
      $search_term = $args['search'];
      $existing_ids = wp_list_pluck( $orgs, 'id' );

      $meta_query_args = [
        'post_type'      => 'pn_cm_organization',
        'post_status'    => [ 'publish', 'private', 'draft' ],
        'posts_per_page' => $args['per_page'],
        // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
        'post__not_in'   => $existing_ids,
        'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
          'relation' => 'OR',
          [
            'key'     => 'pn_cm_organization_email',
            'value'   => $search_term,
            'compare' => 'LIKE',
          ],
          [
            'key'     => 'pn_cm_organization_phone',
            'value'   => $search_term,
            'compare' => 'LIKE',
          ],
          [
            'key'     => 'pn_cm_organization_city',
            'value'   => $search_term,
            'compare' => 'LIKE',
          ],
        ],
      ];

      if ( ! empty( $args['stage'] ) ) {
        $meta_query_args['meta_query'][] = [
          'key'   => 'pn_cm_organization_client_stage',
          'value' => $args['stage'],
        ];
      }

      $meta_query = new WP_Query( $meta_query_args );
      if ( $meta_query->have_posts() ) {
        while ( $meta_query->have_posts() ) {
          $meta_query->the_post();
          $org_id    = get_the_ID();
          $org_email = get_post_meta( $org_id, 'pn_cm_organization_email', true );
          $org_phone = get_post_meta( $org_id, 'pn_cm_organization_phone', true );
          $org_city  = get_post_meta( $org_id, 'pn_cm_organization_city', true );
          $org_country_code = get_post_meta( $org_id, 'pn_cm_organization_country', true );
          $org_country = self::pn_cm_organization_get_country_name( $org_country_code );
          $org_stage = get_post_meta( $org_id, 'pn_cm_organization_client_stage', true );
          $org_web   = get_post_meta( $org_id, 'pn_cm_organization_website', true );

          $orgs[] = [
            'id'           => $org_id,
            'title'        => get_the_title(),
            'email'        => $org_email,
            'phone'        => $org_phone,
            'city'         => $org_city,
            'country'      => $org_country,
            'country_code' => strtolower( trim( $org_country_code ) ),
            'stage'        => $org_stage,
            'website'      => $org_web,
            'date'         => get_the_date( 'Y-m-d H:i:s' ),
          ];
        }
        wp_reset_postdata();
      }
    }

    $total = $query->found_posts;
    if ( ! empty( $args['search'] ) && isset( $meta_query ) ) {
      $total = $total + $meta_query->found_posts;
    }
    $total_pages = max( 1, ceil( $total / $args['per_page'] ) );

    return [
      'organizations' => $orgs,
      'total'         => $total,
      'total_pages'   => $total_pages,
      'page'          => $args['page'],
      'per_page'      => $args['per_page'],
    ];
  }

  /**
   * AJAX: Get organizations list.
   */
  public static function ajax_get_organizations() {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified in the main AJAX dispatcher (pn_customers_manager_ajax_server).
    $stage    = isset( $_POST['stage'] ) ? sanitize_text_field( wp_unslash( $_POST['stage'] ) ) : '';
    $search   = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
    $page     = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
    $per_page = isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 20;
    $orderby  = isset( $_POST['orderby'] ) ? sanitize_text_field( wp_unslash( $_POST['orderby'] ) ) : 'date';
    $order    = isset( $_POST['order'] ) ? sanitize_text_field( wp_unslash( $_POST['order'] ) ) : 'DESC';
    $view     = isset( $_POST['view'] ) ? sanitize_text_field( wp_unslash( $_POST['view'] ) ) : 'grid';
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    if ( $per_page < 1 ) {
      $per_page = 20;
    }

    $result = self::get_organizations( [
      'stage'    => $stage,
      'search'   => $search,
      'page'     => $page,
      'per_page' => $per_page,
      'orderby'  => $orderby,
      'order'    => $order,
    ] );

    $stages_config = class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ? PN_CUSTOMERS_MANAGER_Clients::get_stages_config() : [];

    ob_start();
    if ( empty( $result['organizations'] ) ) {
      echo '<div class="pn-cm-clients-empty"><span class="material-icons-outlined">domain_disabled</span><p>' . esc_html__( 'No organizations found.', 'pn-customers-manager' ) . '</p>'
        . '<button type="button" class="pn-customers-manager-btn pn-cm-orgs-add-trigger">' . esc_html__( 'Add organization', 'pn-customers-manager' ) . '</button></div>';
    } elseif ( $view === 'list' ) {
      self::render_org_list_view( $result['organizations'], $stages_config );
    } else {
      self::render_org_grid_view( $result['organizations'], $stages_config );
    }
    $html = ob_get_clean();

    $pagination_html = self::render_org_pagination_html(
      $result['total'],
      $result['total_pages'],
      $result['page'],
      $result['per_page']
    );

    echo wp_json_encode( [
      'error_key'       => '',
      'html'            => $html,
      'pagination_html' => $pagination_html,
      'total'           => $result['total'],
      'pages'           => $result['total_pages'],
      'page'            => $result['page'],
      'per_page'        => $result['per_page'],
    ] );
    exit;
  }

  /**
   * Render organization grid view HTML.
   *
   * @param array $orgs           Organizations data.
   * @param array $stages_config  Stages configuration.
   */
  private static function render_org_grid_view( $orgs, $stages_config ) {
    foreach ( $orgs as $org ) {
      $initial  = strtoupper( mb_substr( $org['title'], 0, 1 ) );
      $date_str = ! empty( $org['date'] ) ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $org['date'] ) ) : '';
      $flag_html = '';
      if ( ! empty( $org['country_code'] ) ) {
        $flag_file = PN_CUSTOMERS_MANAGER_DIR . 'assets/media/flags/' . $org['country_code'] . '.svg';
        if ( file_exists( $flag_file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
          $flag_html = '<span class="pn-cm-clients-flag"><img src="' . esc_url( PN_CUSTOMERS_MANAGER_URL . 'assets/media/flags/' . $org['country_code'] . '.svg' ) . '" alt="' . esc_attr( $org['country'] ) . '" class="pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="' . esc_attr( $org['country'] ) . '" /></span>';
        }
      }

      ?>
      <div class="pn-cm-clients-card" data-org-id="<?php echo esc_attr( $org['id'] ); ?>">
        <?php if ( $flag_html ) : ?>
          <div class="pn-cm-clients-card-flag"><?php echo wp_kses_post( $flag_html ); ?></div>
        <?php endif; ?>
        <div class="pn-cm-clients-card-header">
          <div class="pn-cm-clients-avatar" style="background:#6c757d;">
            <span class="pn-cm-clients-initial"><?php echo esc_html( $initial ); ?></span>
          </div>
          <div class="pn-cm-clients-card-info">
            <div class="pn-cm-clients-card-name"><?php echo esc_html( $org['title'] ); ?></div>
            <?php if ( ! empty( $org['city'] ) ) : ?>
              <div class="pn-cm-clients-card-company"><?php echo esc_html( $org['city'] ); ?><?php echo ! empty( $org['country'] ) ? ', ' . esc_html( $org['country'] ) : ''; ?></div>
            <?php elseif ( ! empty( $org['country'] ) ) : ?>
              <div class="pn-cm-clients-card-company"><?php echo esc_html( $org['country'] ); ?></div>
            <?php endif; ?>
          </div>
        </div>
        <div class="pn-cm-clients-card-body">
          <?php if ( ! empty( $org['email'] ) ) : ?>
            <div class="pn-cm-clients-card-field">
              <span class="material-icons-outlined pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e( 'Email', 'pn-customers-manager' ); ?>">email</span>
              <span class="pn-cm-clients-card-field-text"><?php echo esc_html( $org['email'] ); ?></span>
            </div>
          <?php endif; ?>
          <?php if ( ! empty( $org['phone'] ) ) : ?>
            <div class="pn-cm-clients-card-field">
              <span class="material-icons-outlined pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e( 'Phone', 'pn-customers-manager' ); ?>">phone</span>
              <span class="pn-cm-clients-card-field-text"><?php echo esc_html( $org['phone'] ); ?></span>
            </div>
          <?php endif; ?>
          <?php if ( ! empty( $org['website'] ) ) : ?>
            <div class="pn-cm-clients-card-field">
              <span class="material-icons-outlined pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e( 'Website', 'pn-customers-manager' ); ?>">language</span>
              <span class="pn-cm-clients-card-field-text"><?php echo esc_html( $org['website'] ); ?></span>
            </div>
          <?php endif; ?>
          <?php if ( $date_str ) : ?>
            <div class="pn-cm-clients-card-date-inline">
              <span class="material-icons-outlined">calendar_today</span>
              <?php echo esc_html( $date_str ); ?>
            </div>
          <?php endif; ?>
        </div>
        <div class="pn-cm-clients-card-footer">
          <?php
          if ( ! empty( $stages_config ) && class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
            echo wp_kses_post( PN_CUSTOMERS_MANAGER_Clients::render_stage_pipeline( $org['stage'], $stages_config, 'organization', $org['id'] ) );
          }
          ?>
          <button type="button" class="pn-cm-clients-edit-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e( 'Edit', 'pn-customers-manager' ); ?>" data-org-id="<?php echo esc_attr( $org['id'] ); ?>">
            <span class="material-icons-outlined">edit</span>
          </button>
        </div>
      </div>
      <?php
    }
  }

  /**
   * Render organization list view HTML.
   *
   * @param array $orgs           Organizations data.
   * @param array $stages_config  Stages configuration.
   */
  private static function render_org_list_view( $orgs, $stages_config ) {
    ?>
    <table class="pn-cm-clients-table">
      <thead>
        <tr>
          <th><?php esc_html_e( 'Name', 'pn-customers-manager' ); ?></th>
          <th><?php esc_html_e( 'Email', 'pn-customers-manager' ); ?></th>
          <th><?php esc_html_e( 'Phone', 'pn-customers-manager' ); ?></th>
          <th><?php esc_html_e( 'City', 'pn-customers-manager' ); ?></th>
          <th><?php esc_html_e( 'Stage', 'pn-customers-manager' ); ?></th>
          <th><?php esc_html_e( 'Date', 'pn-customers-manager' ); ?></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ( $orgs as $org ) : ?>
          <tr data-org-id="<?php echo esc_attr( $org['id'] ); ?>">
            <td class="pn-cm-clients-cell-name"><?php echo esc_html( $org['title'] ); ?></td>
            <td><?php echo esc_html( $org['email'] ); ?></td>
            <td><?php echo esc_html( $org['phone'] ); ?></td>
            <td><?php echo esc_html( $org['city'] ); ?></td>
            <td>
              <?php
              if ( ! empty( $stages_config ) && class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
                echo wp_kses_post( PN_CUSTOMERS_MANAGER_Clients::render_stage_pipeline( $org['stage'], $stages_config, 'organization', $org['id'] ) );
              }
              ?>
            </td>
            <td><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $org['date'] ) ) ); ?></td>
            <td><button type="button" class="pn-cm-clients-edit-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="<?php esc_attr_e( 'Edit', 'pn-customers-manager' ); ?>" data-org-id="<?php echo esc_attr( $org['id'] ); ?>"><span class="material-icons-outlined">edit</span></button></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php
  }

  /**
   * Render pagination HTML for organizations.
   *
   * @param int $total    Total items.
   * @param int $pages    Total pages.
   * @param int $page     Current page.
   * @param int $per_page Per page.
   * @return string HTML.
   */
  public static function render_org_pagination_html( $total, $pages, $page, $per_page ) {
    if ( $pages <= 1 ) {
      return '';
    }
    $from = ( ( $page - 1 ) * $per_page ) + 1;
    $to   = min( $page * $per_page, $total );

    $start_page = max( 1, $page - 2 );
    $end_page   = min( $pages, $page + 2 );

    ob_start();
    ?>
    <div class="pn-cm-clients-pagination-inner">
      <span class="pn-cm-clients-pagination-info"><?php echo esc_html__( 'Showing', 'pn-customers-manager' ) . ' ' . esc_html( $from ) . '-' . esc_html( $to ) . ' ' . esc_html__( 'of', 'pn-customers-manager' ) . ' ' . esc_html( $total ); ?></span>
      <div class="pn-cm-clients-pagination-buttons">
        <button type="button" class="pn-cm-orgs-page-btn pn-cm-clients-page-btn" data-page="<?php echo esc_attr( $page - 1 ); ?>"<?php echo $page <= 1 ? ' disabled' : ''; ?> title="<?php esc_attr_e( 'Previous', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Previous', 'pn-customers-manager' ); ?>">
          <span class="material-icons-outlined">chevron_left</span>
        </button>

        <?php if ( $start_page > 1 ) : ?>
          <button type="button" class="pn-cm-orgs-page-btn pn-cm-clients-page-btn" data-page="1">1</button>
          <?php if ( $start_page > 2 ) : ?>
            <span class="pn-cm-clients-pagination-dots">&hellip;</span>
          <?php endif; ?>
        <?php endif; ?>

        <?php for ( $i = $start_page; $i <= $end_page; $i++ ) : ?>
          <button type="button" class="pn-cm-orgs-page-btn pn-cm-clients-page-btn<?php echo $i === $page ? ' active' : ''; ?>" data-page="<?php echo esc_attr( $i ); ?>"><?php echo esc_html( $i ); ?></button>
        <?php endfor; ?>

        <?php if ( $end_page < $pages ) : ?>
          <?php if ( $end_page < $pages - 1 ) : ?>
            <span class="pn-cm-clients-pagination-dots">&hellip;</span>
          <?php endif; ?>
          <button type="button" class="pn-cm-orgs-page-btn pn-cm-clients-page-btn" data-page="<?php echo esc_attr( $pages ); ?>"><?php echo esc_html( $pages ); ?></button>
        <?php endif; ?>

        <button type="button" class="pn-cm-orgs-page-btn pn-cm-clients-page-btn" data-page="<?php echo esc_attr( $page + 1 ); ?>"<?php echo $page >= $pages ? ' disabled' : ''; ?> title="<?php esc_attr_e( 'Next', 'pn-customers-manager' ); ?>">
          <span class="material-icons-outlined">chevron_right</span>
        </button>
      </div>
    </div>
    <?php
    return ob_get_clean();
  }

  /**
   * AJAX: Add a new organization.
   */
  public static function ajax_add_organization() {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified in the main AJAX dispatcher (pn_customers_manager_ajax_server).
    $title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
    $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
    $phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
    $stage = isset( $_POST['stage'] ) ? sanitize_text_field( wp_unslash( $_POST['stage'] ) ) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    if ( empty( $title ) ) {
      echo wp_json_encode( [ 'error_key' => 'missing_title', 'error_content' => __( 'Organization title is required.', 'pn-customers-manager' ) ] );
      exit;
    }

    if ( empty( $stage ) && class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
      $stage = PN_CUSTOMERS_MANAGER_Clients::get_default_stage();
    }

    $org_id = wp_insert_post( [
      'post_type'   => 'pn_cm_organization',
      'post_title'  => $title,
      'post_status' => 'publish',
    ] );

    if ( is_wp_error( $org_id ) ) {
      echo wp_json_encode( [ 'error_key' => 'create_failed', 'error_content' => $org_id->get_error_message() ] );
      exit;
    }

    if ( ! empty( $stage ) ) {
      update_post_meta( $org_id, 'pn_cm_organization_client_stage', $stage );
    }
    update_post_meta( $org_id, 'pn_cm_client_source', 'manual' );
    if ( ! empty( $email ) ) {
      update_post_meta( $org_id, 'pn_cm_organization_email', $email );
    }
    if ( ! empty( $phone ) ) {
      update_post_meta( $org_id, 'pn_cm_organization_phone', $phone );
    }

    echo wp_json_encode( [
      'error_key' => '',
      'message'   => __( 'Organization added successfully.', 'pn-customers-manager' ),
      'id'        => $org_id,
    ] );
    exit;
  }

  /**
   * AJAX: Get organization view popup HTML.
   */
  public static function ajax_org_view() {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the main AJAX dispatcher (pn_customers_manager_ajax_server).
    $org_id = isset( $_POST['org_id'] ) ? absint( $_POST['org_id'] ) : 0;
    if ( empty( $org_id ) ) {
      echo wp_json_encode( [ 'error_key' => 'missing_id', 'error_content' => __( 'Missing organization ID.', 'pn-customers-manager' ) ] );
      exit;
    }

    $org = get_post( $org_id );
    if ( ! $org || $org->post_type !== 'pn_cm_organization' ) {
      echo wp_json_encode( [ 'error_key' => 'not_found', 'error_content' => __( 'Organization not found.', 'pn-customers-manager' ) ] );
      exit;
    }

    $title   = get_the_title( $org_id );
    $email   = get_post_meta( $org_id, 'pn_cm_organization_email', true );
    $phone   = get_post_meta( $org_id, 'pn_cm_organization_phone', true );
    $web     = get_post_meta( $org_id, 'pn_cm_organization_website', true );
    $address = get_post_meta( $org_id, 'pn_cm_organization_address', true );
    $city    = get_post_meta( $org_id, 'pn_cm_organization_city', true );
    $region  = get_post_meta( $org_id, 'pn_cm_organization_region', true );
    $postal  = get_post_meta( $org_id, 'pn_cm_organization_postal_code', true );
    $country = self::pn_cm_organization_get_country_name( get_post_meta( $org_id, 'pn_cm_organization_country', true ) );
    $nif     = get_post_meta( $org_id, 'pn_cm_organization_nif', true );
    $stage   = get_post_meta( $org_id, 'pn_cm_organization_client_stage', true );
    $content = $org->post_content;
    $initial = strtoupper( mb_substr( $title, 0, 1 ) );

    $stages_config = class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ? PN_CUSTOMERS_MANAGER_Clients::get_stages_config() : [];

    $full_address = implode( ', ', array_filter( [ $address, $postal, $city, $region, $country ] ) );

    $contact_ids = self::pn_customers_manager_get_organization_contacts( $org_id );
    $contacts_count = count( $contact_ids );

    // ── Collect conversations, tasks, and appointments ──────────────
    $conversations = [];
    $tasks         = [];
    $appointments  = [];

    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
      // Organization's own conversations.
      if ( ! empty( $phone ) || ! empty( $email ) ) {
        $conversations = PN_CUSTOMERS_MANAGER_Clients::get_client_conversations( $phone, $email );
      }

      // Organization's own tasks and appointments.
      $tasks        = PN_CUSTOMERS_MANAGER_Clients::get_client_tasks( 'organization', $org_id );
      $appointments = PN_CUSTOMERS_MANAGER_Clients::get_client_appointments( 'organization', $org_id, $email );

      // Merge data from each linked contact.
      $seen_conv_keys = [];
      foreach ( $conversations as $c ) {
        $seen_conv_keys[ $c['id'] . '_' . $c['platform'] ] = true;
      }
      $seen_task_ids = wp_list_pluck( $tasks, 'id' );
      $seen_task_ids = array_flip( $seen_task_ids );
      $seen_appt_ids = wp_list_pluck( $appointments, 'id' );
      $seen_appt_ids = array_flip( $seen_appt_ids );

      foreach ( $contact_ids as $cid ) {
        $cu = get_user_by( 'id', $cid );
        if ( ! $cu ) {
          continue;
        }
        $c_email = $cu->user_email;
        $c_phone = get_user_meta( $cid, 'phone', true ) ?: get_user_meta( $cid, 'billing_phone', true );

        // Conversations.
        if ( ! empty( $c_phone ) || ! empty( $c_email ) ) {
          $c_convs = PN_CUSTOMERS_MANAGER_Clients::get_client_conversations( $c_phone, $c_email );
          foreach ( $c_convs as $cc ) {
            $key = $cc['id'] . '_' . $cc['platform'];
            if ( ! isset( $seen_conv_keys[ $key ] ) ) {
              $seen_conv_keys[ $key ] = true;
              $conversations[]        = $cc;
            }
          }
        }

        // Tasks.
        $c_tasks = PN_CUSTOMERS_MANAGER_Clients::get_client_tasks( 'user', $cid );
        foreach ( $c_tasks as $ct ) {
          if ( ! isset( $seen_task_ids[ $ct['id'] ] ) ) {
            $seen_task_ids[ $ct['id'] ] = true;
            $tasks[]                    = $ct;
          }
        }

        // Appointments.
        $c_appts = PN_CUSTOMERS_MANAGER_Clients::get_client_appointments( 'user', $cid, $c_email );
        foreach ( $c_appts as $ca ) {
          if ( ! isset( $seen_appt_ids[ $ca['id'] ] ) ) {
            $seen_appt_ids[ $ca['id'] ] = true;
            $appointments[]             = $ca;
          }
        }
      }

      // Generic conversations (phone, email, in-person, etc.).
      $generic_convs = PN_CUSTOMERS_MANAGER_Clients::get_generic_conversations( 'organization', $org_id );
      foreach ( $generic_convs as $gc ) {
        $key = $gc['id'] . '_generic';
        if ( ! isset( $seen_conv_keys[ $key ] ) ) {
          $seen_conv_keys[ $key ] = true;
          $conversations[]        = $gc;
        }
      }

      // Conversations from external connectors (cached).
      if ( class_exists( 'PN_CUSTOMERS_MANAGER_Conversation_Connectors' ) ) {
        $connector_convs = PN_CUSTOMERS_MANAGER_Conversation_Connectors::get_cached_conversations( 'organization', $org_id );
        foreach ( $connector_convs as $cc ) {
          $key = $cc['id'] . '_' . $cc['platform'];
          if ( ! isset( $seen_conv_keys[ $key ] ) ) {
            $seen_conv_keys[ $key ] = true;
            $conversations[]        = $cc;
          }
        }
      }

      // Sort conversations by updated_at DESC.
      usort( $conversations, function( $a, $b ) {
        return strcmp( $b['updated_at'], $a['updated_at'] );
      } );
    }

    $has_tasks_plugin = class_exists( 'PN_TASKS_MANAGER_Appointment_Manager' );
    $tasks_plugin_status = 'active';
    if ( ! $has_tasks_plugin ) {
      if ( ! function_exists( 'get_plugins' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
      }
      $installed = get_plugins();
      $tasks_plugin_status = isset( $installed['pn-tasks-manager/pn-tasks-manager.php'] ) ? 'installed' : 'not_installed';
    }

    $conversations_count = count( $conversations );
    $tasks_count         = count( $tasks );
    $appointments_count  = count( $appointments );

    ob_start();
    ?>
    <div data-client-type="organization" data-client-id="<?php echo esc_attr( $org_id ); ?>">
    <div class="pn-cm-clients-popup-header">
      <div class="pn-cm-clients-popup-avatar-wrap pn-cm-clients-popup-avatar-wrap--org">
        <span class="pn-cm-clients-popup-avatar-initial"><?php echo esc_html( $initial ); ?></span>
      </div>
      <h2 class="pn-cm-clients-popup-name"><?php echo esc_html( $title ); ?></h2>
      <?php if ( ! empty( $city ) || ! empty( $country ) ) : ?>
        <p class="pn-cm-clients-popup-company"><?php echo esc_html( implode( ', ', array_filter( [ $city, $country ] ) ) ); ?></p>
      <?php endif; ?>
      <?php if ( ! empty( $stages_config ) && class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) : ?>
        <div class="pn-cm-org-popup-stage-wrap">
          <?php echo wp_kses_post( PN_CUSTOMERS_MANAGER_Clients::render_stage_pipeline( $stage, $stages_config, 'organization', $org_id, 'large' ) ); ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="pn-customers-manager-tabs-wrapper pn-cm-org-popup-tabs">
      <div class="pn-customers-manager-tabs">
        <button type="button" class="pn-customers-manager-tab-links active" data-pn-customers-manager-id="pn-cm-org-tab-info"><?php esc_html_e( 'Info', 'pn-customers-manager' ); ?></button>
        <button type="button" class="pn-customers-manager-tab-links" data-pn-customers-manager-id="pn-cm-org-tab-contacts"><?php esc_html_e( 'Clients', 'pn-customers-manager' ); ?><?php if ( $contacts_count ) : ?> <span class="pn-cm-clients-popup-tab-count"><?php echo esc_html( $contacts_count ); ?></span><?php endif; ?></button>
        <button type="button" class="pn-customers-manager-tab-links" data-pn-customers-manager-id="pn-cm-org-tab-conversations"><?php esc_html_e( 'Conversations', 'pn-customers-manager' ); ?><?php if ( $conversations_count ) : ?> <span class="pn-cm-clients-popup-tab-count"><?php echo esc_html( $conversations_count ); ?></span><?php endif; ?></button>
        <button type="button" class="pn-customers-manager-tab-links" data-pn-customers-manager-id="pn-cm-org-tab-tasks"><?php esc_html_e( 'Tasks', 'pn-customers-manager' ); ?><?php if ( $tasks_count ) : ?> <span class="pn-cm-clients-popup-tab-count"><?php echo esc_html( $tasks_count ); ?></span><?php endif; ?></button>
        <button type="button" class="pn-customers-manager-tab-links" data-pn-customers-manager-id="pn-cm-org-tab-appointments"><?php esc_html_e( 'Appointments', 'pn-customers-manager' ); ?><?php if ( $appointments_count ) : ?> <span class="pn-cm-clients-popup-tab-count"><?php echo esc_html( $appointments_count ); ?></span><?php endif; ?></button>
      </div>

      <!-- Tab: Info -->
      <div id="pn-cm-org-tab-info" class="pn-customers-manager-tab-content">
        <?php if ( ! empty( $email ) ) : ?>
          <div class="pn-cm-org-popup-field">
            <span class="material-icons-outlined">email</span>
            <a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo esc_html( $email ); ?></a>
          </div>
        <?php endif; ?>
        <?php if ( ! empty( $phone ) ) : ?>
          <div class="pn-cm-org-popup-field">
            <span class="material-icons-outlined">phone</span>
            <a href="tel:<?php echo esc_attr( $phone ); ?>"><?php echo esc_html( $phone ); ?></a>
          </div>
        <?php endif; ?>
        <?php if ( ! empty( $web ) ) : ?>
          <div class="pn-cm-org-popup-field">
            <span class="material-icons-outlined">language</span>
            <a href="<?php echo esc_url( $web ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $web ); ?></a>
          </div>
        <?php endif; ?>
        <?php if ( ! empty( $full_address ) ) : ?>
          <div class="pn-cm-org-popup-field">
            <span class="material-icons-outlined">location_on</span>
            <span><?php echo esc_html( $full_address ); ?></span>
          </div>
        <?php endif; ?>
        <?php if ( ! empty( $nif ) ) : ?>
          <div class="pn-cm-org-popup-field">
            <span class="material-icons-outlined">badge</span>
            <span><?php echo esc_html( $nif ); ?></span>
          </div>
        <?php endif; ?>
        <?php if ( ! empty( $content ) ) : ?>
          <div class="pn-cm-org-popup-divider">
            <?php echo wp_kses_post( apply_filters( 'the_content', $content ) ); ?>
          </div>
        <?php endif; ?>
        <div class="pn-cm-org-popup-actions">
          <button type="button" class="pn-customers-manager-btn-icon pn-cm-clients-edit-btn pn-customers-manager-tooltip" data-org-id="<?php echo esc_attr( $org_id ); ?>" title="<?php esc_attr_e( 'Edit', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Edit', 'pn-customers-manager' ); ?>">
            <span class="material-icons-outlined">edit</span>
          </button>
          <button type="button" class="pn-customers-manager-btn-icon pn-cm-org-to-client-btn pn-customers-manager-tooltip" data-org-id="<?php echo esc_attr( $org_id ); ?>" title="<?php esc_attr_e( 'Transform to client', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Transform to client', 'pn-customers-manager' ); ?>">
            <span class="material-icons-outlined">person_add</span>
          </button>
          <button type="button" class="pn-customers-manager-btn-icon pn-customers-manager-btn-danger pn-cm-orgs-delete-btn pn-customers-manager-tooltip" data-org-id="<?php echo esc_attr( $org_id ); ?>" title="<?php esc_attr_e( 'Delete', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Delete', 'pn-customers-manager' ); ?>">
            <span class="material-icons-outlined">delete</span>
          </button>
        </div>
      </div>

      <!-- Tab: Clients -->
      <div id="pn-cm-org-tab-contacts" class="pn-customers-manager-tab-content pn-customers-manager-display-none">
        <?php if ( empty( $contact_ids ) ) : ?>
          <div class="pn-cm-org-popup-empty">
            <span class="material-icons-outlined">people_outline</span>
            <p><?php esc_html_e( 'No clients linked to this organization.', 'pn-customers-manager' ); ?></p>
          </div>
        <?php else : ?>
          <div class="pn-cm-org-contacts-list">
            <?php foreach ( $contact_ids as $contact_id ) :
              $contact_user = get_user_by( 'id', $contact_id );
              if ( ! $contact_user ) {
                continue;
              }
              $contact_name  = self::cm_pn_format_contact_name( $contact_id );
              $contact_email = $contact_user->user_email;
              $contact_phone = get_user_meta( $contact_id, 'phone', true ) ?: get_user_meta( $contact_id, 'billing_phone', true );
            ?>
              <div class="pn-cm-org-contact-item">
                <?php echo get_avatar( $contact_id, 40 ); ?>
                <div class="pn-cm-org-contact-info">
                  <div class="pn-cm-org-contact-name"><?php echo esc_html( $contact_name ); ?></div>
                  <?php if ( ! empty( $contact_email ) ) : ?>
                    <div class="pn-cm-org-contact-detail"><?php echo esc_html( $contact_email ); ?></div>
                  <?php endif; ?>
                  <?php if ( ! empty( $contact_phone ) ) : ?>
                    <div class="pn-cm-org-contact-detail"><?php echo esc_html( $contact_phone ); ?></div>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <button type="button" class="pn-cm-clients-add-contact-btn pn-customers-manager-btn pn-customers-manager-btn-transparent"> <?php esc_html_e( 'Link client', 'pn-customers-manager' ); ?></button>
        <div class="pn-cm-clients-add-contact-form pn-cm-clients-add-form">
          <div class="pn-cm-clients-add-form-grid">
            <div class="pn-cm-clients-add-form-field pn-cm-clients-add-form-field-full">
              <label><?php esc_html_e( 'Search clients', 'pn-customers-manager' ); ?></label>
              <input aria-label="Search clients" type="text" name="contact_search" placeholder="<?php esc_attr_e( 'Name or email…', 'pn-customers-manager' ); ?>" autocomplete="off" />
            </div>
          </div>
          <div class="pn-cm-clients-contact-search-results"></div>
        </div>
      </div>

      <!-- Tab: Conversations -->
      <div id="pn-cm-org-tab-conversations" class="pn-customers-manager-tab-content pn-customers-manager-display-none">
        <?php
        $visible_connectors = class_exists( 'PN_CUSTOMERS_MANAGER_Conversation_Connectors' ) ? PN_CUSTOMERS_MANAGER_Conversation_Connectors::get_visible_connectors() : [];
        if ( ! empty( $visible_connectors ) ) : ?>
          <div class="pn-cm-clients-conv-channels">
            <?php foreach ( $visible_connectors as $connector_class ) :
              $is_connected = $connector_class::is_configured();
            ?>
              <span class="pn-cm-conv-channel-badge platform-<?php echo esc_attr( $connector_class::platform_slug() ); ?><?php echo $is_connected ? '' : ' pn-cm-conv-channel-badge--pending'; ?>"
                    title="<?php echo esc_attr( $connector_class::platform_label() ); ?><?php echo $is_connected ? '' : ' (' . esc_attr__( 'not connected', 'pn-customers-manager' ) . ')'; ?>">
                <span class="material-icons-outlined"><?php echo esc_html( $connector_class::platform_icon() ); ?></span>
              </span>
            <?php endforeach; ?>
            <button type="button" class="pn-cm-conv-refresh-btn pn-customers-manager-btn-icon pn-customers-manager-tooltip"
                    title="<?php esc_attr_e( 'Refresh conversations', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Refresh conversations', 'pn-customers-manager' ); ?>">
              <span class="material-icons-outlined">refresh</span>
            </button>
          </div>
        <?php endif; ?>
        <?php if ( empty( $conversations ) ) : ?>
          <div class="pn-cm-clients-tab-empty"><span class="material-icons-outlined">chat_bubble_outline</span><p><?php esc_html_e( 'No conversations found.', 'pn-customers-manager' ); ?></p></div>
        <?php else : ?>
          <?php foreach ( $conversations as $conv ) : ?>
            <?php echo wp_kses_post( PN_CUSTOMERS_MANAGER_Clients::render_conversation_item_html( $conv ) ); ?>
          <?php endforeach; ?>
        <?php endif; ?>
        <button type="button" class="pn-cm-clients-add-conv-btn pn-customers-manager-btn pn-customers-manager-btn-transparent"> <?php esc_html_e( 'Start conversation', 'pn-customers-manager' ); ?></button>
        <div class="pn-cm-clients-add-conv-form pn-cm-clients-add-form">
          <div class="pn-cm-clients-add-form-grid">
            <div class="pn-cm-clients-add-form-field">
              <label><?php esc_html_e( 'Platform', 'pn-customers-manager' ); ?></label>
              <select aria-label="Platform" name="conv_platform">
                <option value="phone"><?php esc_html_e( 'Phone', 'pn-customers-manager' ); ?></option>
                <option value="email"><?php esc_html_e( 'Email', 'pn-customers-manager' ); ?></option>
                <option value="whatsapp">WhatsApp</option>
                <option value="instagram">Instagram</option>
                <option value="in_person"><?php esc_html_e( 'In person', 'pn-customers-manager' ); ?></option>
                <option value="video_call"><?php esc_html_e( 'Video call', 'pn-customers-manager' ); ?></option>
                <option value="fax"><?php esc_html_e( 'Fax', 'pn-customers-manager' ); ?></option>
                <option value="other"><?php esc_html_e( 'Other', 'pn-customers-manager' ); ?></option>
              </select>
            </div>
            <div class="pn-cm-clients-add-form-field">
              <label><?php esc_html_e( 'Contact', 'pn-customers-manager' ); ?></label>
              <input aria-label="Contact" type="text" name="conv_identifier" placeholder="<?php esc_attr_e( 'Phone, email, ID…', 'pn-customers-manager' ); ?>" />
            </div>
            <div class="pn-cm-clients-add-form-field pn-cm-clients-add-form-field-full">
              <label><?php esc_html_e( 'Subject', 'pn-customers-manager' ); ?></label>
              <input aria-label="Subject" type="text" name="conv_subject" />
            </div>
            <div class="pn-cm-clients-add-form-field pn-cm-clients-add-form-field-full">
              <label><?php esc_html_e( 'Notes', 'pn-customers-manager' ); ?></label>
              <textarea aria-label="Notes" name="conv_notes" rows="2"></textarea>
            </div>
          </div>
          <div class="pn-cm-clients-add-form-actions"><button type="button" class="pn-cm-clients-save-conv pn-customers-manager-btn pn-customers-manager-btn-transparent"><?php esc_html_e( 'Save', 'pn-customers-manager' ); ?></button></div>
        </div>
      </div>

      <!-- Tab: Tasks -->
      <div id="pn-cm-org-tab-tasks" class="pn-customers-manager-tab-content pn-customers-manager-display-none">
        <?php if ( ! $has_tasks_plugin ) : ?>
          <div class="pn-cm-clients-tab-empty">
            <span class="material-icons-outlined">info</span>
            <p><?php esc_html_e( 'PN Tasks Manager plugin is required for this feature.', 'pn-customers-manager' ); ?></p>
            <?php echo wp_kses_post( PN_CUSTOMERS_MANAGER_Clients::render_plugin_action_button( $tasks_plugin_status ) ); ?>
          </div>
        <?php else : ?>
          <div class="pn-cm-clients-tasks-list">
            <?php if ( empty( $tasks ) ) : ?>
              <div class="pn-cm-clients-tab-empty"><span class="material-icons-outlined">task_alt</span><p><?php esc_html_e( 'No tasks found.', 'pn-customers-manager' ); ?></p></div>
            <?php else : ?>
              <?php foreach ( $tasks as $task ) : ?>
                <?php echo wp_kses_post( PN_CUSTOMERS_MANAGER_Clients::render_task_item_html( $task ) ); ?>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
          <button type="button" class="pn-cm-clients-add-task-btn pn-customers-manager-btn pn-customers-manager-btn-transparent"> <?php esc_html_e( 'Add task', 'pn-customers-manager' ); ?></button>
          <div class="pn-cm-clients-add-task-form pn-cm-clients-add-form">
            <div class="pn-cm-clients-add-form-grid">
              <div class="pn-cm-clients-add-form-field pn-cm-clients-add-form-field-full"><label><?php esc_html_e( 'Title', 'pn-customers-manager' ); ?></label><input aria-label="Title" type="text" name="task_title" /></div>
              <div class="pn-cm-clients-add-form-field"><label><?php esc_html_e( 'Date', 'pn-customers-manager' ); ?></label><input aria-label="Date" type="date" name="task_date" /></div>
              <div class="pn-cm-clients-add-form-field"><label><?php esc_html_e( 'Time', 'pn-customers-manager' ); ?></label><input aria-label="Time" type="time" name="task_time" /></div>
              <div class="pn-cm-clients-add-form-field pn-cm-clients-add-form-field-full"><label><?php esc_html_e( 'Description', 'pn-customers-manager' ); ?></label><textarea aria-label="Description" name="task_description" rows="2"></textarea></div>
            </div>
            <div class="pn-cm-clients-add-form-actions"><button type="button" class="pn-cm-clients-save-task pn-customers-manager-btn pn-customers-manager-btn-transparent"><?php esc_html_e( 'Save', 'pn-customers-manager' ); ?></button></div>
          </div>
        <?php endif; ?>
      </div>

      <!-- Tab: Appointments -->
      <div id="pn-cm-org-tab-appointments" class="pn-customers-manager-tab-content pn-customers-manager-display-none">
        <?php if ( ! $has_tasks_plugin ) : ?>
          <div class="pn-cm-clients-tab-empty">
            <span class="material-icons-outlined">info</span>
            <p><?php esc_html_e( 'PN Tasks Manager plugin is required for this feature.', 'pn-customers-manager' ); ?></p>
            <?php echo wp_kses_post( PN_CUSTOMERS_MANAGER_Clients::render_plugin_action_button( $tasks_plugin_status ) ); ?>
          </div>
        <?php else : ?>
          <div class="pn-cm-clients-appts-list">
            <?php if ( empty( $appointments ) ) : ?>
              <div class="pn-cm-clients-tab-empty"><span class="material-icons-outlined">event</span><p><?php esc_html_e( 'No appointments found.', 'pn-customers-manager' ); ?></p></div>
            <?php else : ?>
              <?php foreach ( $appointments as $appt ) : ?>
                <?php echo wp_kses_post( PN_CUSTOMERS_MANAGER_Clients::render_appointment_item_html( $appt ) ); ?>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
          <button type="button" class="pn-cm-clients-add-appt-btn pn-customers-manager-btn pn-customers-manager-btn-transparent"> <?php esc_html_e( 'Add appointment', 'pn-customers-manager' ); ?></button>
          <div class="pn-cm-clients-add-appt-form pn-cm-clients-add-form">
            <div class="pn-cm-clients-add-form-grid">
              <div class="pn-cm-clients-add-form-field"><label><?php esc_html_e( 'Date', 'pn-customers-manager' ); ?></label><input aria-label="Date" type="date" name="appointment_date" /></div>
              <div class="pn-cm-clients-add-form-field"><label><?php esc_html_e( 'Start time', 'pn-customers-manager' ); ?></label><input aria-label="Start time" type="time" name="appointment_start_time" /></div>
              <div class="pn-cm-clients-add-form-field"><label><?php esc_html_e( 'End time', 'pn-customers-manager' ); ?></label><input aria-label="End time" type="time" name="appointment_end_time" /></div>
            </div>
            <div class="pn-cm-clients-add-form-actions"><button type="button" class="pn-cm-clients-save-appt pn-customers-manager-btn pn-customers-manager-btn-transparent"><?php esc_html_e( 'Save', 'pn-customers-manager' ); ?></button></div>
          </div>
        <?php endif; ?>
      </div>
    </div>
    </div>
    <?php
    $html = ob_get_clean();
    echo wp_json_encode( [ 'error_key' => '', 'html' => $html ] );
    exit;
  }

  /**
   * AJAX: Search contacts to link to an organization.
   */
  public static function ajax_org_search_contacts() {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified in the main AJAX dispatcher (pn_customers_manager_ajax_server).
    $org_id = isset( $_POST['org_id'] ) ? absint( $_POST['org_id'] ) : 0;
    $search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    if ( empty( $org_id ) || empty( $search ) ) {
      echo wp_json_encode( [ 'error_key' => 'missing_data', 'error_content' => esc_html__( 'Missing required data.', 'pn-customers-manager' ) ] );
      exit;
    }

    $existing = self::pn_customers_manager_get_organization_contacts( $org_id );
    if ( ! is_array( $existing ) ) {
      $existing = [];
    }

    $users = get_users( [
      'search'  => '*' . $search . '*',
      'exclude' => $existing,
      'number'  => 10,
      'fields'  => [ 'ID', 'user_email', 'display_name' ],
    ] );

    $results = [];
    foreach ( $users as $u ) {
      $results[] = [
        'id'    => (int) $u->ID,
        'name'  => self::cm_pn_format_contact_name( $u->ID ),
        'email' => $u->user_email,
      ];
    }

    echo wp_json_encode( [ 'error_key' => '', 'results' => $results ] );
    exit;
  }

  /**
   * AJAX: Link an existing user to an organization.
   */
  public static function ajax_org_link_contact() {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified in the main AJAX dispatcher (pn_customers_manager_ajax_server).
    $org_id  = isset( $_POST['org_id'] ) ? absint( $_POST['org_id'] ) : 0;
    $user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    if ( empty( $org_id ) || empty( $user_id ) ) {
      echo wp_json_encode( [ 'error_key' => 'missing_data', 'error_content' => esc_html__( 'Missing required data.', 'pn-customers-manager' ) ] );
      exit;
    }

    $contacts = self::pn_customers_manager_get_organization_contacts( $org_id );
    if ( ! is_array( $contacts ) ) {
      $contacts = [];
    }

    if ( in_array( $user_id, $contacts, true ) ) {
      echo wp_json_encode( [ 'error_key' => 'already_linked', 'error_content' => esc_html__( 'This client is already linked.', 'pn-customers-manager' ) ] );
      exit;
    }

    $contacts[] = $user_id;
    update_post_meta( $org_id, 'pn_cm_organization_contacts', $contacts );

    // Also set the user's organization meta.
    update_user_meta( $user_id, 'pn_cm_organization', $org_id );

    $contact_user  = get_user_by( 'id', $user_id );
    $contact_name  = self::cm_pn_format_contact_name( $user_id );
    $contact_email = $contact_user ? $contact_user->user_email : '';
    $contact_phone = get_user_meta( $user_id, 'phone', true ) ?: get_user_meta( $user_id, 'billing_phone', true );

    ob_start();
    ?>
    <div class="pn-cm-org-contact-item">
      <?php echo get_avatar( $user_id, 40 ); ?>
      <div class="pn-cm-org-contact-info">
        <div class="pn-cm-org-contact-name"><?php echo esc_html( $contact_name ); ?></div>
        <?php if ( ! empty( $contact_email ) ) : ?>
          <div class="pn-cm-org-contact-detail"><?php echo esc_html( $contact_email ); ?></div>
        <?php endif; ?>
        <?php if ( ! empty( $contact_phone ) ) : ?>
          <div class="pn-cm-org-contact-detail"><?php echo esc_html( $contact_phone ); ?></div>
        <?php endif; ?>
      </div>
    </div>
    <?php
    $html = ob_get_clean();

    echo wp_json_encode( [ 'error_key' => '', 'contact_html' => $html ] );
    exit;
  }

  /**
   * AJAX: Create a new conversation for an organization.
   */
  public static function ajax_org_add_conversation() {
    global $wpdb;

    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified in the main AJAX dispatcher (pn_customers_manager_ajax_server).
    $org_id     = isset( $_POST['org_id'] ) ? absint( $_POST['org_id'] ) : 0;
    $platform   = isset( $_POST['platform'] ) ? sanitize_text_field( wp_unslash( $_POST['platform'] ) ) : '';
    $identifier = isset( $_POST['identifier'] ) ? sanitize_text_field( wp_unslash( $_POST['identifier'] ) ) : '';
    $subject    = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
    $notes      = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    if ( empty( $org_id ) || empty( $platform ) ) {
      echo wp_json_encode( [ 'error_key' => 'missing_data', 'error_content' => esc_html__( 'Missing required data.', 'pn-customers-manager' ) ] );
      exit;
    }

    $now   = current_time( 'mysql' );
    $table = $wpdb->prefix . 'pn_cm_conversations';

    // Resolve contact name from the organization title.
    $contact_name = get_the_title( $org_id );

    $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
      $table,
      [
        'org_id'       => $org_id,
        'platform'     => $platform,
        'identifier'   => $identifier,
        'contact_name' => $contact_name,
        'subject'      => $subject,
        'notes'        => $notes,
        'status'       => 'active',
        'created_at'   => $now,
        'updated_at'   => $now,
      ],
      [ '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
    );

    $conv_id = $wpdb->insert_id;

    $conv = [
      'id'            => $conv_id,
      'platform'      => $platform,
      'phone'         => $identifier,
      'contact_name'  => $contact_name,
      'subject'       => $subject,
      'message_count' => 0,
      'status'        => 'active',
      'updated_at'    => $now,
      'source'        => 'generic',
    ];

    $html = PN_CUSTOMERS_MANAGER_Clients::render_conversation_item_html( $conv );

    echo wp_json_encode( [ 'error_key' => '', 'conversation_html' => $html ] );
    exit;
  }

  /**
   * AJAX: Get organization edit form HTML.
   */
  public static function ajax_org_edit_form() {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the main AJAX dispatcher (pn_customers_manager_ajax_server).
    $org_id = isset( $_POST['org_id'] ) ? absint( $_POST['org_id'] ) : 0;
    if ( empty( $org_id ) ) {
      echo wp_json_encode( [ 'error_key' => 'missing_id', 'error_content' => __( 'Missing organization ID.', 'pn-customers-manager' ) ] );
      exit;
    }

    $org = get_post( $org_id );
    if ( ! $org || $org->post_type !== 'pn_cm_organization' ) {
      echo wp_json_encode( [ 'error_key' => 'not_found', 'error_content' => __( 'Organization not found.', 'pn-customers-manager' ) ] );
      exit;
    }

    $title   = get_the_title( $org_id );
    $email   = get_post_meta( $org_id, 'pn_cm_organization_email', true );
    $phone   = get_post_meta( $org_id, 'pn_cm_organization_phone', true );
    $web     = get_post_meta( $org_id, 'pn_cm_organization_website', true );
    $address = get_post_meta( $org_id, 'pn_cm_organization_address', true );
    $city    = get_post_meta( $org_id, 'pn_cm_organization_city', true );
    $region  = get_post_meta( $org_id, 'pn_cm_organization_region', true );
    $postal  = get_post_meta( $org_id, 'pn_cm_organization_postal_code', true );
    $country_code = get_post_meta( $org_id, 'pn_cm_organization_country', true );
    $nif     = get_post_meta( $org_id, 'pn_cm_organization_nif', true );
    $stage   = get_post_meta( $org_id, 'pn_cm_organization_client_stage', true );

    $stages_config = class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ? PN_CUSTOMERS_MANAGER_Clients::get_stages_config() : [];

    ob_start();
    ?>
    <div class="pn-cm-orgs-edit-form-wrap" data-org-id="<?php echo esc_attr( $org_id ); ?>" style="padding:24px;">
      <h3 style="margin:0 0 20px;"><?php esc_html_e( 'Edit Organization', 'pn-customers-manager' ); ?></h3>

      <label class="pn-cm-org-form-label"><?php esc_html_e( 'Title', 'pn-customers-manager' ); ?> *</label>
      <input aria-label="Title" type="text" name="org_title" value="<?php echo esc_attr( $title ); ?>" class="pn-cm-org-form-input" />

      <label class="pn-cm-org-form-label"><?php esc_html_e( 'Email', 'pn-customers-manager' ); ?></label>
      <input aria-label="Email" type="email" name="org_email" value="<?php echo esc_attr( $email ); ?>" class="pn-cm-org-form-input" />

      <label class="pn-cm-org-form-label"><?php esc_html_e( 'Phone', 'pn-customers-manager' ); ?></label>
      <input aria-label="Phone" type="tel" name="org_phone" value="<?php echo esc_attr( $phone ); ?>" class="pn-cm-org-form-input" />

      <label class="pn-cm-org-form-label"><?php esc_html_e( 'Website', 'pn-customers-manager' ); ?></label>
      <input aria-label="Website" type="url" name="org_website" value="<?php echo esc_attr( $web ); ?>" class="pn-cm-org-form-input" />

      <label class="pn-cm-org-form-label"><?php esc_html_e( 'NIF/CIF', 'pn-customers-manager' ); ?></label>
      <input aria-label="NIF/CIF" type="text" name="org_nif" value="<?php echo esc_attr( $nif ); ?>" class="pn-cm-org-form-input" />

      <label class="pn-cm-org-form-label"><?php esc_html_e( 'Address', 'pn-customers-manager' ); ?></label>
      <input aria-label="Address" type="text" name="org_address" value="<?php echo esc_attr( $address ); ?>" class="pn-cm-org-form-input" />

      <div class="pn-cm-flex-gap-12">
        <div style="flex:1;">
          <label class="pn-cm-org-form-label"><?php esc_html_e( 'City', 'pn-customers-manager' ); ?></label>
          <input aria-label="City" type="text" name="org_city" value="<?php echo esc_attr( $city ); ?>" class="pn-cm-org-form-input" />
        </div>
        <div style="flex:1;">
          <label class="pn-cm-org-form-label"><?php esc_html_e( 'Postal code', 'pn-customers-manager' ); ?></label>
          <input aria-label="Postal code" type="text" name="org_postal_code" value="<?php echo esc_attr( $postal ); ?>" class="pn-cm-org-form-input" />
        </div>
      </div>

      <label class="pn-cm-org-form-label"><?php esc_html_e( 'Region', 'pn-customers-manager' ); ?></label>
      <input aria-label="Region" type="text" name="org_region" value="<?php echo esc_attr( $region ); ?>" class="pn-cm-org-form-input" />

      <?php if ( ! empty( $stages_config ) ) : ?>
      <label class="pn-cm-org-form-label"><?php esc_html_e( 'Stage', 'pn-customers-manager' ); ?></label>
      <select aria-label="Stage" name="org_stage" class="pn-cm-org-form-input">
        <?php foreach ( $stages_config as $sc ) : ?>
          <option value="<?php echo esc_attr( $sc['name'] ); ?>"<?php selected( $stage, $sc['name'] ); ?>><?php echo esc_html( $sc['name'] ); ?></option>
        <?php endforeach; ?>
      </select>
      <?php endif; ?>

      <div class="pn-cm-clients-add-actions pn-cm-mt-16">
        <button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-transparent pn-cm-orgs-edit-save"><?php esc_html_e( 'Save', 'pn-customers-manager' ); ?></button>
        <button type="button" class="pn-cm-orgs-edit-cancel" style="background:none;border:1px solid #c3c4c7;padding:8px 16px;border-radius:6px;cursor:pointer;"><?php esc_html_e( 'Cancel', 'pn-customers-manager' ); ?></button>
      </div>
    </div>
    <?php
    $html = ob_get_clean();
    echo wp_json_encode( [ 'error_key' => '', 'html' => $html ] );
    exit;
  }

  /**
   * AJAX: Save organization edits.
   */
  public static function ajax_save_organization() {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the main AJAX dispatcher (pn_customers_manager_ajax_server).
    $org_id = isset( $_POST['org_id'] ) ? absint( $_POST['org_id'] ) : 0;
    if ( empty( $org_id ) ) {
      echo wp_json_encode( [ 'error_key' => 'missing_id', 'error_content' => __( 'Missing organization ID.', 'pn-customers-manager' ) ] );
      exit;
    }

    $org = get_post( $org_id );
    if ( ! $org || $org->post_type !== 'pn_cm_organization' ) {
      echo wp_json_encode( [ 'error_key' => 'not_found', 'error_content' => __( 'Organization not found.', 'pn-customers-manager' ) ] );
      exit;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the main AJAX dispatcher.
    $title = isset( $_POST['org_title'] ) ? sanitize_text_field( wp_unslash( $_POST['org_title'] ) ) : '';
    if ( ! empty( $title ) ) {
      wp_update_post( [ 'ID' => $org_id, 'post_title' => $title ] );
    }

    $meta_fields = [
      'org_email'       => 'pn_cm_organization_email',
      'org_phone'       => 'pn_cm_organization_phone',
      'org_website'     => 'pn_cm_organization_website',
      'org_nif'         => 'pn_cm_organization_nif',
      'org_address'     => 'pn_cm_organization_address',
      'org_city'        => 'pn_cm_organization_city',
      'org_region'      => 'pn_cm_organization_region',
      'org_postal_code' => 'pn_cm_organization_postal_code',
      'org_stage'       => 'pn_cm_organization_client_stage',
    ];

    foreach ( $meta_fields as $post_key => $meta_key ) {
      // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the main AJAX dispatcher.
      if ( isset( $_POST[ $post_key ] ) ) {
        $value = sanitize_text_field( wp_unslash( $_POST[ $post_key ] ) );
        update_post_meta( $org_id, $meta_key, $value );
      }
    }

    echo wp_json_encode( [ 'error_key' => '', 'message' => __( 'Organization updated.', 'pn-customers-manager' ) ] );
    exit;
  }

  /**
   * AJAX: Delete organization.
   */
  public static function ajax_delete_organization() {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the main AJAX dispatcher (pn_customers_manager_ajax_server).
    $org_id = isset( $_POST['org_id'] ) ? absint( $_POST['org_id'] ) : 0;
    if ( empty( $org_id ) ) {
      echo wp_json_encode( [ 'error_key' => 'missing_id', 'error_content' => __( 'Missing organization ID.', 'pn-customers-manager' ) ] );
      exit;
    }

    $result = wp_trash_post( $org_id );
    if ( ! $result ) {
      echo wp_json_encode( [ 'error_key' => 'delete_failed', 'error_content' => __( 'Could not delete organization.', 'pn-customers-manager' ) ] );
      exit;
    }

    echo wp_json_encode( [ 'error_key' => '', 'message' => __( 'Organization deleted.', 'pn-customers-manager' ) ] );
    exit;
  }

  /**
   * AJAX: Transform an organization into a WP user (client).
   */
  public static function ajax_org_to_client() {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in the main AJAX dispatcher (pn_customers_manager_ajax_server).
    $org_id = isset( $_POST['org_id'] ) ? absint( $_POST['org_id'] ) : 0;
    if ( empty( $org_id ) ) {
      echo wp_json_encode( [ 'error_key' => 'missing_id', 'error_content' => __( 'Missing organization ID.', 'pn-customers-manager' ) ] );
      exit;
    }

    $org = get_post( $org_id );
    if ( ! $org || $org->post_type !== 'pn_cm_organization' ) {
      echo wp_json_encode( [ 'error_key' => 'not_found', 'error_content' => __( 'Organization not found.', 'pn-customers-manager' ) ] );
      exit;
    }

    $title       = get_the_title( $org_id );
    $email       = get_post_meta( $org_id, 'pn_cm_organization_email', true );
    $phone       = get_post_meta( $org_id, 'pn_cm_organization_phone', true );
    $website     = get_post_meta( $org_id, 'pn_cm_organization_website', true );
    $address     = get_post_meta( $org_id, 'pn_cm_organization_address', true );
    $city        = get_post_meta( $org_id, 'pn_cm_organization_city', true );
    $region      = get_post_meta( $org_id, 'pn_cm_organization_region', true );
    $postal_code = get_post_meta( $org_id, 'pn_cm_organization_postal_code', true );
    $country     = get_post_meta( $org_id, 'pn_cm_organization_country', true );
    $nif         = get_post_meta( $org_id, 'pn_cm_organization_nif', true );
    $stage       = get_post_meta( $org_id, 'pn_cm_organization_client_stage', true );
    $contact_ids = self::pn_customers_manager_get_organization_contacts( $org_id );
    $description = $org->post_content;

    // Find or create the WP user.
    $user_id = 0;
    if ( ! empty( $email ) ) {
      $existing = get_user_by( 'email', $email );
      if ( $existing ) {
        $user_id = $existing->ID;
      }
    }

    if ( ! $user_id ) {
      if ( ! empty( $email ) ) {
        $user_login = sanitize_user( current( explode( '@', $email ) ), true );
      } else {
        $user_login = sanitize_user( sanitize_title( $title ), true );
      }

      // Ensure unique login.
      if ( username_exists( $user_login ) ) {
        $suffix = 2;
        while ( username_exists( $user_login . $suffix ) ) {
          $suffix++;
        }
        $user_login = $user_login . $suffix;
      }

      $user_data = [
        'user_login'   => $user_login,
        'user_email'   => ! empty( $email ) ? $email : '',
        'display_name' => $title,
        'user_pass'    => wp_generate_password( 24 ),
        'user_url'     => ! empty( $website ) ? $website : '',
        'description'  => $description,
        'role'         => 'subscriber',
      ];

      $user_id = wp_insert_user( $user_data );

      if ( is_wp_error( $user_id ) ) {
        echo wp_json_encode( [ 'error_key' => 'user_create_failed', 'error_content' => $user_id->get_error_message() ] );
        exit;
      }
    }

    // Copy metadata to user meta.
    if ( ! empty( $phone ) ) {
      update_user_meta( $user_id, 'phone', $phone );
      update_user_meta( $user_id, 'billing_phone', $phone );
    }
    update_user_meta( $user_id, 'billing_company', $title );
    if ( ! empty( $address ) ) {
      update_user_meta( $user_id, 'billing_address_1', $address );
    }
    if ( ! empty( $city ) ) {
      update_user_meta( $user_id, 'billing_city', $city );
    }
    if ( ! empty( $region ) ) {
      update_user_meta( $user_id, 'billing_state', $region );
    }
    if ( ! empty( $postal_code ) ) {
      update_user_meta( $user_id, 'billing_postcode', $postal_code );
    }
    if ( ! empty( $country ) ) {
      update_user_meta( $user_id, 'billing_country', $country );
    }
    if ( ! empty( $nif ) ) {
      update_user_meta( $user_id, 'pn_cm_client_cif', $nif );
    }
    if ( ! empty( $stage ) ) {
      update_user_meta( $user_id, 'pn_cm_client_stage', $stage );
    }
    update_user_meta( $user_id, 'pn_cm_client_source', 'manual' );

    // Store former contact references.
    if ( ! empty( $contact_ids ) ) {
      update_user_meta( $user_id, 'pn_cm_org_former_contacts', $contact_ids );
    }

    // Delete the organization post.
    wp_delete_post( $org_id, true );

    echo wp_json_encode( [ 'error_key' => '', 'message' => __( 'Transformed successfully.', 'pn-customers-manager' ), 'user_id' => $user_id ] );
    exit;
  }

  /**
   * AJAX: Export all organizations to CSV.
   */
  public static function ajax_export_csv() {
    $args = [
      'post_type'      => 'pn_cm_organization',
      'post_status'    => [ 'publish', 'private', 'draft' ],
      'posts_per_page' => -1,
      'orderby'        => 'title',
      'order'          => 'ASC',
    ];

    $orgs = get_posts( $args );

    $filename = 'organizations-export-' . gmdate( 'Y-m-d' ) . '.csv';

    // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
    @header( 'Content-Type: text/csv; charset=utf-8' );
    // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
    @header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

    $output = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
    // UTF-8 BOM for Excel compatibility.
    fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

    $headers = [
      __( 'ID', 'pn-customers-manager' ),
      __( 'Title', 'pn-customers-manager' ),
      __( 'Legal name', 'pn-customers-manager' ),
      __( 'Trade name', 'pn-customers-manager' ),
      __( 'Email', 'pn-customers-manager' ),
      __( 'Phone', 'pn-customers-manager' ),
      __( 'Website', 'pn-customers-manager' ),
      __( 'NIF / Tax ID', 'pn-customers-manager' ),
      __( 'Address', 'pn-customers-manager' ),
      __( 'City', 'pn-customers-manager' ),
      __( 'Postal code', 'pn-customers-manager' ),
      __( 'Region', 'pn-customers-manager' ),
      __( 'Country', 'pn-customers-manager' ),
      __( 'Segment', 'pn-customers-manager' ),
      __( 'Industry', 'pn-customers-manager' ),
      __( 'Team size', 'pn-customers-manager' ),
      __( 'Stage', 'pn-customers-manager' ),
      __( 'Date', 'pn-customers-manager' ),
    ];
    fputcsv( $output, $headers ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

    foreach ( $orgs as $org ) {
      $row = [
        $org->ID,
        $org->post_title,
        get_post_meta( $org->ID, 'pn_cm_organization_legal_name', true ),
        get_post_meta( $org->ID, 'pn_cm_organization_traof_name', true ),
        get_post_meta( $org->ID, 'pn_cm_organization_email', true ),
        get_post_meta( $org->ID, 'pn_cm_organization_phone', true ),
        get_post_meta( $org->ID, 'pn_cm_organization_website', true ),
        get_post_meta( $org->ID, 'pn_cm_organization_nif', true ),
        get_post_meta( $org->ID, 'pn_cm_organization_address', true ),
        get_post_meta( $org->ID, 'pn_cm_organization_city', true ),
        get_post_meta( $org->ID, 'pn_cm_organization_postal_code', true ),
        get_post_meta( $org->ID, 'pn_cm_organization_region', true ),
        self::pn_cm_organization_get_country_name( get_post_meta( $org->ID, 'pn_cm_organization_country', true ) ),
        get_post_meta( $org->ID, 'pn_cm_organization_segment', true ),
        get_post_meta( $org->ID, 'pn_cm_organization_industry', true ),
        get_post_meta( $org->ID, 'pn_cm_organization_team_size', true ),
        get_post_meta( $org->ID, 'pn_cm_organization_client_stage', true ),
        get_the_date( 'Y-m-d', $org->ID ),
      ];
      fputcsv( $output, $row ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
    }

    fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
    exit;
  }
}

