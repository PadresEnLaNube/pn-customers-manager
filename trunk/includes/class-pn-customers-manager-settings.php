<?php
/**
 * Settings manager.
 *
 * This class defines plugin settings, both in dashboard or in front-end.
 *
 * @link       padresenlanube.com/
 * @since      1.0.0
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 * @author     Padres en la Nube
 */
class PN_CUSTOMERS_MANAGER_Settings
{
  /**
   * Options that hold credentials and must be encrypted at rest
   * (CRM-3): every password-type field of these settings, the two
   * webhook verify tokens (stored as plain text fields, but they
   * are secrets all the same) and the credentials other code paths
   * store directly (the main OpenAI key, the Telegram webhook
   * secret and the Gmail/Outlook/Zoho OAuth access and refresh
   * tokens written by the connectors).
   *
   * @return string[]
   */
  public static function secret_option_names() {
    return [
      // AI providers
      'pn_customers_manager_openai_api_key',
      'pn_customers_manager_whatsapp_openai_key',
      'pn_customers_manager_deepseek_api_key',
      'pn_customers_manager_qwen_api_key',
      'pn_customers_manager_moonshot_api_key',
      'pn_customers_manager_groq_api_key',
      // Transcription and invoice vision
      'pn_customers_manager_transcription_openai_key',
      'pn_customers_manager_deepgram_api_key',
      'pn_customers_manager_invoice_vision_openai_key',
      'pn_customers_manager_invoice_vision_qwen_key',
      // Messaging and social channels
      'pn_customers_manager_whatsapp_access_token',
      'pn_customers_manager_whatsapp_app_secret',
      'pn_customers_manager_whatsapp_verify_token',
      'pn_customers_manager_instagram_access_token',
      'pn_customers_manager_instagram_app_secret',
      'pn_customers_manager_instagram_verify_token',
      'pn_customers_manager_social_ig_token',
      'pn_customers_manager_social_fb_token',
      'pn_customers_manager_social_tw_bearer',
      'pn_customers_manager_telegram_bot_token',
      'pn_customers_manager_telegram_webhook_secret',
      'pn_customers_manager_slack_bot_token',
      // Go High Level
      'pn_customers_manager_ghl_api_key',
      'pn_customers_manager_ghl_webhook_secret',
      // Zoho
      'pn_customers_manager_zoho_client_secret',
      'pn_customers_manager_zoho_webhook_secret',
      'pn_customers_manager_zoho_access_token',
      'pn_customers_manager_zoho_refresh_token',
      // Gmail and Outlook OAuth
      'pn_customers_manager_gmail_client_secret',
      'pn_customers_manager_gmail_access_token',
      'pn_customers_manager_gmail_refresh_token',
      'pn_customers_manager_outlook_client_secret',
      'pn_customers_manager_outlook_access_token',
      'pn_customers_manager_outlook_refresh_token',
    ];
  }

  /**
   * Encrypt the secret options at rest with the suite "enc:v1:"
   * scheme, reusing the Payments helpers (same key derivation as
   * Payments and AI, so there is exactly one scheme in the plugin):
   * pre_update_option_ + pre_add_option_ encrypt on the way in —
   * both filters, or the first save of an option would stay plain —
   * and option_ decrypts on the way out, so every existing consumer
   * reading with get_option() keeps receiving the plain value.
   * Values already stored in plain text keep working untouched
   * (decrypt passes them through) and are encrypted on their next
   * save; the settings screen already renders password fields
   * masked-empty and treats a blank submission as "keep current",
   * so no save flow changes are needed.
   */
  public static function register_secret_filters() {
    if (!class_exists('PN_CUSTOMERS_MANAGER_Payments')) {
      return;
    }
    foreach (self::secret_option_names() as $option) {
      add_filter('pre_update_option_' . $option, ['PN_CUSTOMERS_MANAGER_Payments', 'filter_encrypt_secret'], 10, 3);
      add_filter('pre_add_option_' . $option, ['PN_CUSTOMERS_MANAGER_Payments', 'filter_encrypt_secret_new'], 10, 2);
      add_filter('option_' . $option, ['PN_CUSTOMERS_MANAGER_Payments', 'filter_decrypt_secret']);
    }
  }

  /**
   * Enqueue the lazy settings-sections script (settings page only).
   */
  public function pn_customers_manager_enqueue_settings_lazy() {
    wp_enqueue_script('pn-customers-manager-settings-lazy', PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-settings-lazy.js', ['jquery'], PN_CUSTOMERS_MANAGER_VERSION, true);
    wp_localize_script('pn-customers-manager-settings-lazy', 'pn_customers_managerSettingsLazy', [
      'ajaxUrl' => admin_url('admin-ajax.php'),
      'nonce' => wp_create_nonce('pn-customers-manager-nonce'),
      'mode' => 'dispatcher',
      'prefix' => 'pn_customers_manager',
      'slug' => 'pn-customers-manager',
      'formUpdate' => 'cm_pn_form_update',
      'errorMessage' => __('An error has occurred.', 'pn-customers-manager'),
    ]);
  }

  private static $managed_pages = [
    'pn_customers_manager_commercial_crm_page' => [
      'shortcode' => 'pn-customers-manager-organization-list',
      'block' => 'pn-customers-manager/organization-list',
      'label' => 'Organizations',
    ],
    'pn_customers_manager_page_budget_list' => [
      'shortcode' => 'pn-customers-manager-budget-list',
      'block' => null,
      'label' => 'Budgets',
    ],
    'pn_customers_manager_page_invoice_list' => [
      'shortcode' => 'pn-customers-manager-invoice-list',
      'block' => null,
      'label' => 'Invoices',
    ],
    'pn_customers_manager_marketing_offer_page' => [
      'shortcode' => 'pn-customers-manager-genuine-offer',
      'block' => 'pn-customers-manager/genuine-offer',
      'label' => 'Business Offer',
    ],
    'pn_customers_manager_marketing_sales_presentation_page' => [
      'shortcode' => 'pn-customers-manager-sales-presentation',
      'block' => 'pn-customers-manager/sales-presentation',
      'label' => 'Sales Presentation',
    ],
    'pn_customers_manager_social_media_page' => [
      'shortcode' => 'pn-customers-manager-social-media',
      'block' => 'pn-customers-manager/social-media',
      'label' => 'Social Media',
    ],
    'pn_customers_manager_page_clients' => [
      'shortcode' => 'pn-customers-manager-clients',
      'block' => 'pn-customers-manager/clients-list',
      'label' => 'Clients',
    ],
  ];

  public static function pn_customers_manager_get_managed_pages()
  {
    $pages = self::$managed_pages;
    // Labels are shown in page-manager alerts; translate them here because
    // the static property cannot call __().
    $labels = [
      'Organizations' => __('Organizations', 'pn-customers-manager'),
      'Budgets' => __('Budgets', 'pn-customers-manager'),
      'Invoices' => __('Invoices', 'pn-customers-manager'),
      'Business Offer' => __('Business Offer', 'pn-customers-manager'),
      'Sales Presentation' => __('Sales Presentation', 'pn-customers-manager'),
      'Social Media' => __('Social Media', 'pn-customers-manager'),
      'Clients' => __('Clients', 'pn-customers-manager'),
    ];
    foreach ($pages as $key => $cfg) {
      if (isset($cfg['label'], $labels[$cfg['label']])) {
        $pages[$key]['label'] = $labels[$cfg['label']];
      }
    }
    return $pages;
  }

  public function pn_customers_manager_get_options()
  {
    $pn_customers_manager_options = [];

    // ── PAGES SECTION ──────────────────────────────────────────────────
    // Auto-detect pages by shortcode/block content before rendering fields
    PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_auto_detect_pages(self::pn_customers_manager_get_managed_pages());

    $pn_customers_manager_options['pn_customers_manager_pages_section_start'] = [
      'id' => 'pn_customers_manager_pages_section_start',
      'section' => 'start',
      'label' => __('Pages', 'pn-customers-manager'),
      'description' => __('Page assignments for the CRM.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_commercial_crm_page'] = [
      'id' => 'pn_customers_manager_commercial_crm_page',
      'input' => 'page_manager',
      'label' => __('Organizations', 'pn-customers-manager'),
      'description' => __('Page that approved commercial agents will access to manage organizations.', 'pn-customers-manager'),
      'shortcode' => 'pn-customers-manager-organization-list',
      'page_option' => 'pn_customers_manager_commercial_crm_page',
    ];

    $pn_customers_manager_options['pn_customers_manager_page_budget_list'] = [
      'id' => 'pn_customers_manager_page_budget_list',
      'input' => 'page_manager',
      'label' => __('Budgets', 'pn-customers-manager'),
      'shortcode' => 'pn-customers-manager-budget-list',
      'page_option' => 'pn_customers_manager_page_budget_list',
    ];

    $pn_customers_manager_options['pn_customers_manager_page_invoice_list'] = [
      'id' => 'pn_customers_manager_page_invoice_list',
      'input' => 'page_manager',
      'label' => __('Invoices', 'pn-customers-manager'),
      'shortcode' => 'pn-customers-manager-invoice-list',
      'page_option' => 'pn_customers_manager_page_invoice_list',
    ];

    $pn_customers_manager_options['pn_customers_manager_marketing_offer_page'] = [
      'id' => 'pn_customers_manager_marketing_offer_page',
      'input' => 'page_manager',
      'label' => __('Business Offer Page', 'pn-customers-manager'),
      'description' => __('Page displaying your business offer based on the configured data.', 'pn-customers-manager'),
      'shortcode' => 'pn-customers-manager-genuine-offer',
      'page_option' => 'pn_customers_manager_marketing_offer_page',
    ];

    $pn_customers_manager_options['pn_customers_manager_marketing_sales_presentation_page'] = [
      'id' => 'pn_customers_manager_marketing_sales_presentation_page',
      'input' => 'page_manager',
      'label' => __('Sales Presentation Page', 'pn-customers-manager'),
      'description' => __('Page displaying your sales presentation based on the configured data.', 'pn-customers-manager'),
      'shortcode' => 'pn-customers-manager-sales-presentation',
      'page_option' => 'pn_customers_manager_marketing_sales_presentation_page',
    ];

    $pn_customers_manager_options['pn_customers_manager_social_media_page'] = [
      'id' => 'pn_customers_manager_social_media_page',
      'input' => 'page_manager',
      'label' => __('Social Media Page', 'pn-customers-manager'),
      'description' => __('Page displaying social media links in Linktree style.', 'pn-customers-manager'),
      'shortcode' => 'pn-customers-manager-social-media',
      'page_option' => 'pn_customers_manager_social_media_page',
    ];

    $pn_customers_manager_options['pn_customers_manager_page_clients'] = [
      'id' => 'pn_customers_manager_page_clients',
      'input' => 'page_manager',
      'label' => __('Clients', 'pn-customers-manager'),
      'description' => __('Page where CRM managers can view and manage the client pipeline.', 'pn-customers-manager'),
      'shortcode' => 'pn-customers-manager-clients',
      'page_option' => 'pn_customers_manager_page_clients',
    ];

    $pn_customers_manager_options['pn_customers_manager_pages_section_end'] = [
      'id' => 'pn_customers_manager_pages_section_end',
      'section' => 'end',
    ];

    // ── Company Information (parent section) ──
    $pn_customers_manager_options['pn_customers_manager_company_info_parent_section_start'] = [
      'id' => 'pn_customers_manager_company_info_parent_section_start',
      'section' => 'start',
      'label' => __('Company Information', 'pn-customers-manager'),
      'description' => __('Business information, target audience, and marketing configuration.', 'pn-customers-manager'),
    ];

    // Company information content (from Marketing class)
    $marketing_options = PN_CUSTOMERS_MANAGER_Marketing::get_settings_section();
    $pn_customers_manager_options = array_merge($pn_customers_manager_options, $marketing_options);

    // Subsection: Corporate Identity & Design (inside Company Information)
    $pn_customers_manager_options['pn_customers_manager_brand_subsection_start'] = [
      'id' => 'pn_customers_manager_brand_subsection_start',
      'section' => 'start',
      'label' => __('Corporate Identity & Design', 'pn-customers-manager'),
      'description' => __('Configure your brand identity, colors, logos, and button styles. These settings are used in the style guide.', 'pn-customers-manager'),
    ];

    // Logos subsection
    $pn_customers_manager_options['pn_customers_manager_brand_logos_subsection_start'] = [
      'id' => 'pn_customers_manager_brand_logos_subsection_start',
      'section' => 'start',
      'label' => __('Brand Logos', 'pn-customers-manager'),
      'description' => __('Upload your company logos to use in the style guide and throughout the plugin.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_brand_logo_primary'] = [
      'id' => 'pn_customers_manager_brand_logo_primary',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'image',
      'label' => __('Primary Logo', 'pn-customers-manager'),
      'description' => __('Main logo displayed in the style guide. Recommended for use on light backgrounds.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_brand_logo_dark'] = [
      'id' => 'pn_customers_manager_brand_logo_dark',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'image',
      'label' => __('Logo for Dark Backgrounds', 'pn-customers-manager'),
      'description' => __('Logo variation optimized for dark backgrounds (usually white or light colored).', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_brand_logo_monochrome'] = [
      'id' => 'pn_customers_manager_brand_logo_monochrome',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'image',
      'label' => __('Monochrome Logo', 'pn-customers-manager'),
      'description' => __('Single-color logo version for documents and print materials.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_brand_logo_secondary'] = [
      'id' => 'pn_customers_manager_brand_logo_secondary',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'image',
      'label' => __('Secondary Logo', 'pn-customers-manager'),
      'description' => __('Alternative logo variation or simplified version.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_brand_logos_subsection_end'] = [
      'id' => 'pn_customers_manager_brand_logos_subsection_end',
      'section' => 'end',
    ];

    // Color customization subsection
    $pn_customers_manager_options['pn_customers_manager_colors_subsection_start'] = [
      'id' => 'pn_customers_manager_colors_subsection_start',
      'section' => 'start',
      'label' => __('Colors', 'pn-customers-manager'),
      'description' => __('Customize the colors used throughout the plugin and displayed in the style guide.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_color_main'] = [
      'id' => 'pn_customers_manager_color_main',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'color',
      'label' => __('Main Color', 'pn-customers-manager'),
      'description' => __('Primary color used for text, backgrounds, and borders (default: #0000aa)', 'pn-customers-manager'),
      'value' => '#0000aa',
    ];

    $pn_customers_manager_options['pn_customers_manager_bg_color_main'] = [
      'id' => 'pn_customers_manager_bg_color_main',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'color',
      'label' => __('Main Background Color', 'pn-customers-manager'),
      'description' => __('Primary background color (default: #0000aa)', 'pn-customers-manager'),
      'value' => '#0000aa',
    ];

    $pn_customers_manager_options['pn_customers_manager_border_color_main'] = [
      'id' => 'pn_customers_manager_border_color_main',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'color',
      'label' => __('Main Border Color', 'pn-customers-manager'),
      'description' => __('Primary border color (default: #0000aa)', 'pn-customers-manager'),
      'value' => '#0000aa',
    ];

    $pn_customers_manager_options['pn_customers_manager_color_main_alt'] = [
      'id' => 'pn_customers_manager_color_main_alt',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'color',
      'label' => __('Alternative Main Color', 'pn-customers-manager'),
      'description' => __('Alternative color for text, backgrounds, and borders (default: #232323)', 'pn-customers-manager'),
      'value' => '#232323',
    ];

    $pn_customers_manager_options['pn_customers_manager_bg_color_main_alt'] = [
      'id' => 'pn_customers_manager_bg_color_main_alt',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'color',
      'label' => __('Alternative Background Color', 'pn-customers-manager'),
      'description' => __('Alternative background color (default: #232323)', 'pn-customers-manager'),
      'value' => '#232323',
    ];

    $pn_customers_manager_options['pn_customers_manager_border_color_main_alt'] = [
      'id' => 'pn_customers_manager_border_color_main_alt',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'color',
      'label' => __('Alternative Border Color', 'pn-customers-manager'),
      'description' => __('Alternative border color (default: #232323)', 'pn-customers-manager'),
      'value' => '#232323',
    ];

    $pn_customers_manager_options['pn_customers_manager_color_main_blue'] = [
      'id' => 'pn_customers_manager_color_main_blue',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'color',
      'label' => __('Blue Color', 'pn-customers-manager'),
      'description' => __('Blue accent color (default: #6e6eff)', 'pn-customers-manager'),
      'value' => '#6e6eff',
    ];

    $pn_customers_manager_options['pn_customers_manager_color_main_grey'] = [
      'id' => 'pn_customers_manager_color_main_grey',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'color',
      'label' => __('Grey Color', 'pn-customers-manager'),
      'description' => __('Grey color for backgrounds (default: #f5f5f5)', 'pn-customers-manager'),
      'value' => '#f5f5f5',
    ];

    $pn_customers_manager_options['pn_customers_manager_color_secondary'] = [
      'id' => 'pn_customers_manager_color_secondary',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'color',
      'label' => __('Secondary Color', 'pn-customers-manager'),
      'description' => __('Secondary brand color (default: #00aa00)', 'pn-customers-manager'),
      'value' => '#00aa00',
    ];

    $pn_customers_manager_options['pn_customers_manager_color_secondary_alt'] = [
      'id' => 'pn_customers_manager_color_secondary_alt',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'color',
      'label' => __('Secondary Dark Color', 'pn-customers-manager'),
      'description' => __('Darker variation of secondary color (default: #008800)', 'pn-customers-manager'),
      'value' => '#008800',
    ];

    $pn_customers_manager_options['pn_customers_manager_color_tertiary'] = [
      'id' => 'pn_customers_manager_color_tertiary',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'color',
      'label' => __('Tertiary Color', 'pn-customers-manager'),
      'description' => __('Tertiary brand color (default: #aa0000)', 'pn-customers-manager'),
      'value' => '#aa0000',
    ];

    $pn_customers_manager_options['pn_customers_manager_color_tertiary_alt'] = [
      'id' => 'pn_customers_manager_color_tertiary_alt',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'color',
      'label' => __('Tertiary Dark Color', 'pn-customers-manager'),
      'description' => __('Darker variation of tertiary color (default: #880000)', 'pn-customers-manager'),
      'value' => '#880000',
    ];

    $pn_customers_manager_options['pn_customers_manager_colors_subsection_end'] = [
      'id' => 'pn_customers_manager_colors_subsection_end',
      'section' => 'end',
    ];

    // Button styles subsection
    $pn_customers_manager_options['pn_customers_manager_buttons_subsection_start'] = [
      'id' => 'pn_customers_manager_buttons_subsection_start',
      'section' => 'start',
      'label' => __('Button Styles', 'pn-customers-manager'),
      'description' => __('Configure CSS classes for different button styles. These are shown in the style guide.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_btn_primary_class'] = [
      'id' => 'pn_customers_manager_btn_primary_class',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Primary Button Classes', 'pn-customers-manager'),
      'description' => __('CSS classes for primary buttons (default: pn-customers-manager-btn)', 'pn-customers-manager'),
      'value' => 'pn-customers-manager-btn',
    ];

    $pn_customers_manager_options['pn_customers_manager_btn_secondary_class'] = [
      'id' => 'pn_customers_manager_btn_secondary_class',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Secondary Button Classes', 'pn-customers-manager'),
      'description' => __('CSS classes for secondary buttons (default: pn-customers-manager-btn)', 'pn-customers-manager'),
      'value' => 'pn-customers-manager-btn',
    ];

    $pn_customers_manager_options['pn_customers_manager_btn_transparent_class'] = [
      'id' => 'pn_customers_manager_btn_transparent_class',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Transparent/Outline Button Classes', 'pn-customers-manager'),
      'description' => __('CSS classes for transparent or outline buttons (default: pn-customers-manager-btn pn-customers-manager-btn-transparent)', 'pn-customers-manager'),
      'value' => 'pn-customers-manager-btn pn-customers-manager-btn-transparent',
    ];

    $pn_customers_manager_options['pn_customers_manager_btn_mini_class'] = [
      'id' => 'pn_customers_manager_btn_mini_class',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Mini Button Classes', 'pn-customers-manager'),
      'description' => __('CSS classes for mini/small buttons (default: pn-customers-manager-btn-mini)', 'pn-customers-manager'),
      'value' => 'pn-customers-manager-btn-mini',
    ];

    $pn_customers_manager_options['pn_customers_manager_buttons_subsection_end'] = [
      'id' => 'pn_customers_manager_buttons_subsection_end',
      'section' => 'end',
    ];

    // End of Corporate Identity & Design subsection
    $pn_customers_manager_options['pn_customers_manager_brand_subsection_end'] = [
      'id' => 'pn_customers_manager_brand_subsection_end',
      'section' => 'end',
    ];

    $pn_customers_manager_options['pn_customers_manager_company_info_parent_section_end'] = [
      'id' => 'pn_customers_manager_company_info_parent_section_end',
      'section' => 'end',
    ];

    // ── Marketing section (parent) ──
    $pn_customers_manager_options['pn_customers_manager_marketing_parent_section_start'] = [
      'id' => 'pn_customers_manager_marketing_parent_section_start',
      'section' => 'start',
      'label' => __('Marketing', 'pn-customers-manager'),
      'description' => __('Configure social media, email campaigns, referrals, projections, and call to action.', 'pn-customers-manager'),
    ];

    // Marketing subsection 2: Reofs Sociales (from Social_Media class)
    $social_media_options = PN_CUSTOMERS_MANAGER_Social_Media::get_settings_section();
    $pn_customers_manager_options = array_merge($pn_customers_manager_options, $social_media_options);

    // Marketing subsection 3: Email Campaigns (from Email_Campaigns class)
    $email_campaigns_options = PN_CUSTOMERS_MANAGER_Email_Campaigns::get_settings_section();
    $pn_customers_manager_options = array_merge($pn_customers_manager_options, $email_campaigns_options);

    // Marketing subsection 4: Referrals
    $pn_customers_manager_options['pn_customers_manager_referral_section_start'] = [
      'id' => 'pn_customers_manager_referral_section_start',
      'section' => 'start',
      'label' => __('Referrals', 'pn-customers-manager'),
      'description' => __('Referral system and QR code configuration.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_referral_enabled'] = [
      'id' => 'pn_customers_manager_referral_enabled',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'checkbox',
      'value' => 'on',
      'label' => __('Enable referral system', 'pn-customers-manager'),
      'description' => __('Enables the referral system with QR code so users can invite others. Administrators will always see the referral panel even if this option is disabled.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_referral_show_ranking'] = [
      'id' => 'pn_customers_manager_referral_show_ranking',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Show top referrers ranking', 'pn-customers-manager'),
      'description' => __('Shows the list of top referrers in the referral panel.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_referral_share_text'] = [
      'id' => 'pn_customers_manager_referral_share_text',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'textarea',
      'label' => __('Text to share referral link', 'pn-customers-manager'),
      'description' => __('Default text that accompanies the referral link when sharing on social media. The link is automatically added at the end. Users can customize their own text from their panel.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_referral_qr_branding'] = [
      'id' => 'pn_customers_manager_referral_qr_branding',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'image',
      'label' => __('QR code logo', 'pn-customers-manager'),
      'description' => __('Select an image to display in the center of the QR code. Recommended: square, minimum 80x80px.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_referral_reminder_max_sends'] = [
      'id' => 'pn_customers_manager_referral_reminder_max_sends',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '3',
      'label' => __('Maximum number of reminders per referral', 'pn-customers-manager'),
      'description' => __('Maximum number of reminder emails to be sent to each pending referral. Set to 0 to disable reminders.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_referral_reminder_frequency'] = [
      'id' => 'pn_customers_manager_referral_reminder_frequency',
      'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
      'input' => 'select',
      'options' => [
        '1' => __('Every 1 day', 'pn-customers-manager'),
        '2' => __('Every 2 days', 'pn-customers-manager'),
        '3' => __('Every 3 days', 'pn-customers-manager'),
        '5' => __('Every 5 days', 'pn-customers-manager'),
        '7' => __('Every 7 days', 'pn-customers-manager'),
        '14' => __('Every 14 days', 'pn-customers-manager'),
        '30' => __('Every 30 days', 'pn-customers-manager'),
      ],
      'value' => '7',
      'label' => __('Reminder frequency', 'pn-customers-manager'),
      'description' => __('Interval of days between each reminder sent to pending referrals.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_referral_bizcard_phrases'] = [
      'id' => 'pn_customers_manager_referral_bizcard_phrases',
      'input' => 'html_multi',
      'label' => __('Business card phrases', 'pn-customers-manager'),
      'description' => __('Predefined phrases that users can select for the back of their business card.', 'pn-customers-manager'),
      'html_multi_fields' => [
        [
          'id' => 'pn_customers_manager_referral_bizcard_phrase_text',
          'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input' => 'input',
          'type' => 'text',
          'label' => __('Phrase', 'pn-customers-manager'),
          'placeholder' => __('Write an inspiring phrase...', 'pn-customers-manager'),
        ],
      ],
    ];

    $pn_customers_manager_options['pn_customers_manager_referral_section_end'] = [
      'id' => 'pn_customers_manager_referral_section_end',
      'section' => 'end',
    ];

    // Marketing subsection: Call to Action
    $pn_customers_manager_options['pn_customers_manager_cta_section_start'] = [
      'id' => 'pn_customers_manager_cta_section_start',
      'section' => 'start',
      'label' => __('Call to Action', 'pn-customers-manager'),
      'description' => __('Inject custom HTML content (CTA) into selected post types at a configurable position.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_cta_enabled'] = [
      'id' => 'pn_customers_manager_cta_enabled',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'checkbox',
      'value' => 'on',
      'parent' => 'this',
      'label' => __('Enable Call to Action', 'pn-customers-manager'),
      'description' => __('Enables the injection of custom HTML content into the selected post types.', 'pn-customers-manager'),
    ];

    // Build CPT options dynamically
    $cta_cpt_options = [];
    $public_post_types = get_post_types(['public' => true], 'objects');
    foreach ($public_post_types as $pt) {
      $cta_cpt_options[$pt->name] = $pt->labels->singular_name;
    }

    $pn_customers_manager_options['pn_customers_manager_cta_cpts'] = [
      'id' => 'pn_customers_manager_cta_cpts',
      'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
      'input' => 'select',
      'multiple' => true,
      'options' => $cta_cpt_options,
      'parent' => 'pn_customers_manager_cta_enabled',
      'parent_option' => 'on',
      'label' => __('Post types', 'pn-customers-manager'),
      'description' => __('Select the post types where the CTA will be displayed.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_cta_position'] = [
      'id' => 'pn_customers_manager_cta_position',
      'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
      'input' => 'select',
      'options' => [
        'before' => __('At the beginning of the content', 'pn-customers-manager'),
        'after' => __('At the end of the content', 'pn-customers-manager'),
        'inside' => __('Inside the content (after X% of paragraphs)', 'pn-customers-manager'),
      ],
      'value' => 'after',
      'parent' => 'pn_customers_manager_cta_enabled',
      'parent_option' => 'on',
      'label' => __('Position', 'pn-customers-manager'),
      'description' => __('Where to inject the CTA content relative to the post content.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_cta_position_percentage'] = [
      'id' => 'pn_customers_manager_cta_position_percentage',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '50',
      'min' => '0',
      'max' => '100',
      'parent' => 'pn_customers_manager_cta_position',
      'parent_option' => 'inside',
      'label' => __('Percentage of paragraphs', 'pn-customers-manager'),
      'description' => __('Insert the CTA after this percentage of paragraphs (0-100). For example, 50 inserts it halfway through the content.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_cta_content'] = [
      'id' => 'pn_customers_manager_cta_content',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'editor',
      'parent' => 'pn_customers_manager_cta_enabled',
      'parent_option' => 'on',
      'label' => __('CTA Content', 'pn-customers-manager'),
      'description' => function_exists('pll_languages_list')
        ? __('Default CTA content (fallback when no translation is set for the current language). You can use any HTML including links, images, forms, etc.', 'pn-customers-manager')
        : __('HTML content to inject. You can use any HTML including links, images, forms, etc.', 'pn-customers-manager'),
    ];

    if (function_exists('pll_languages_list')) {
      $pll_languages = pll_languages_list(['fields' => 'slug']);
      foreach ($pll_languages as $lang) {
        $pn_customers_manager_options['pn_customers_manager_cta_content_' . $lang] = [
          'id' => 'pn_customers_manager_cta_content_' . $lang,
          'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input' => 'editor',
          'parent' => 'pn_customers_manager_cta_enabled',
          'parent_option' => 'on',
          // translators: %s is the language code in uppercase (e.g. "EN", "ES", "FR")
          'label' => sprintf(__('CTA Content (%s)', 'pn-customers-manager'), strtoupper($lang)),
          // translators: %s is the language code in uppercase (e.g. "EN", "ES", "FR")
          'description' => sprintf(__('CTA content for %s. Leave empty to use the default CTA content.', 'pn-customers-manager'), strtoupper($lang)),
        ];
      }
    }

    $pn_customers_manager_options['pn_customers_manager_cta_section_end'] = [
      'id' => 'pn_customers_manager_cta_section_end',
      'section' => 'end',
    ];

    // Marketing subsection: Mockup Flow
    $pn_customers_manager_options['pn_customers_manager_mockup_flow_section_start'] = [
      'id' => 'pn_customers_manager_mockup_flow_section_start',
      'section' => 'start',
      'label' => __('Mockup Flow', 'pn-customers-manager'),
      'description' => __('A Figma-style flow viewer for mockup screens. Clients can review and comment on project screens before development.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_mockup_flow_enabled'] = [
      'id' => 'pn_customers_manager_mockup_flow_enabled',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'checkbox',
      'value' => 'on',
      'parent' => 'this',
      'label' => __('Enable Mockup Flow Viewer', 'pn-customers-manager'),
      'description' => __('Enables the Mockup Flow post type, shortcode, and Gutenberg block.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_page_mockup_flow'] = [
      'id' => 'pn_customers_manager_page_mockup_flow',
      'input' => 'page_manager',
      'label' => __('Mockup Flow Page', 'pn-customers-manager'),
      'description' => __('Page with the [pn-customers-manager-mockup-flow] shortcode. The canvas viewer loads here via ?mockup_flow_id=ID.', 'pn-customers-manager'),
      'shortcode' => 'pn-customers-manager-mockup-flow',
      'page_option' => 'pn_customers_manager_page_mockup_flow',
      'parent' => 'pn_customers_manager_mockup_flow_enabled',
    ];

    $pn_customers_manager_options['pn_customers_manager_mockup_flow_section_end'] = [
      'id' => 'pn_customers_manager_mockup_flow_section_end',
      'section' => 'end',
    ];

    // Marketing subsection: Projections
    $pn_customers_manager_options['pn_customers_manager_projections_section_start'] = [
      'id' => 'pn_customers_manager_projections_section_start',
      'section' => 'start',
      'label' => __('Projections', 'pn-customers-manager'),
      'description' => __('Configure how often the system collects automatic snapshots of your business metrics. These snapshots build the historical evolution chart that you can compare against manual projections.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_projections_enabled'] = [
      'id' => 'pn_customers_manager_projections_enabled',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'checkbox',
      'parent' => 'this',
      'label' => __('Enable projections system', 'pn-customers-manager'),
      'description' => __('Enables the projections system with automatic snapshots and menu item. Administrators will always see the projections panel even if this option is disabled.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_projection_frequency'] = [
      'id' => 'pn_customers_manager_projection_frequency',
      'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
      'input' => 'select',
      'parent' => 'pn_customers_manager_projections_enabled',
      'parent_option' => 'on',
      'options' => [
        'hourly' => __('Hourly', 'pn-customers-manager'),
        'twicedaily' => __('Twice daily', 'pn-customers-manager'),
        'daily' => __('Daily', 'pn-customers-manager'),
        'weekly' => __('Weekly', 'pn-customers-manager'),
      ],
      'value' => 'daily',
      'label' => __('Snapshot frequency', 'pn-customers-manager'),
      'description' => __('How often the cron collects a new snapshot of all metrics. Changing this value reschedules the cron automatically.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_projections_section_end'] = [
      'id' => 'pn_customers_manager_projections_section_end',
      'section' => 'end',
    ];

    // Marketing subsection 5: WooCommerce Integration (conditional - only visible if WooCommerce is active)
    if (class_exists('WooCommerce')) {
      $pn_customers_manager_options['pn_customers_manager_woocommerce_section_start'] = [
        'id' => 'pn_customers_manager_woocommerce_section_start',
        'section' => 'start',
        'label' => __('WooCommerce Integration', 'pn-customers-manager'),
        'description' => __('Configure WooCommerce features including Calendar Booking Products calendar system for managing campament reservations with capacity control and member pricing.', 'pn-customers-manager'),
      ];

      // Checkout Custom Fields
      $pn_customers_manager_options['pn_customers_manager_woocommerce_checkout_fields_enabled'] = [
        'id' => 'pn_customers_manager_woocommerce_checkout_fields_enabled',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'checkbox',
        'label' => __('Enable Checkout Custom Fields', 'pn-customers-manager'),
        'description' => __('Allows adding custom fields to checkout page per product. Fields can be configured in the product edit page under "Checkout Fields" tab.', 'pn-customers-manager'),
      ];

      $pn_customers_manager_options['pn_customers_manager_woocommerce_csv_export_enabled'] = [
        'id' => 'pn_customers_manager_woocommerce_csv_export_enabled',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'checkbox',
        'label' => __('Enable CSV Export for Product Orders', 'pn-customers-manager'),
        'description' => __('Allows administrators to export orders with custom field data to CSV from product pages and product edit screen. Includes column selection and data preview.', 'pn-customers-manager'),
      ];

      $pn_customers_manager_options['pn_customers_manager_woocommerce_enabled'] = [
        'id' => 'pn_customers_manager_woocommerce_enabled',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'checkbox',
        'label' => __('Enable WooCommerce Calendar Booking Products', 'pn-customers-manager'),
        'description' => __('Enables the Calendar Booking Products system with interactive calendar, capacity management, and member pricing for WooCommerce products.', 'pn-customers-manager'),
      ];

      // QR Tickets
      $pn_customers_manager_options['pn_customers_manager_woocommerce_qr_enabled'] = [
        'id' => 'pn_customers_manager_woocommerce_qr_enabled',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'checkbox',
        'label' => __('Enable QR Tickets', 'pn-customers-manager'),
        'description' => __('Allows products to generate unique QR codes as tickets for physical delivery validation. Administrators can scan QR codes to mark orders as processed.', 'pn-customers-manager'),
      ];

      // Accounting Summary
      $pn_customers_manager_options['pn_customers_manager_woocommerce_accounting_enabled'] = [
        'id' => 'pn_customers_manager_woocommerce_accounting_enabled',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'checkbox',
        'parent' => 'this',
        'label' => __('Enable Monthly Accounting Summary', 'pn-customers-manager'),
        'description' => __('Sends an automated monthly accounting summary email with revenue, orders, and product statistics on the 1st of each month.', 'pn-customers-manager'),
      ];

      // Get all users for multi-select. Only the columns the selector prints
      // are requested: with the default 'all' fields, WP_User_Query primes
      // the complete user meta cache for every user on the site, which
      // exhausts the memory limit on sites with hundreds of users and made
      // this settings page die with "Allowed memory size exhausted".
      $all_users = get_users(['fields' => ['ID', 'display_name', 'user_email'], 'orderby' => 'display_name', 'order' => 'ASC']);
      $selected_recipients = get_option('pn_customers_manager_woocommerce_accounting_recipients', []);
      if (!is_array($selected_recipients))
        $selected_recipients = [];

      $pn_customers_manager_options['pn_customers_manager_woocommerce_accounting_recipients'] = [
        'id' => 'pn_customers_manager_woocommerce_accounting_recipients',
        'input' => 'html',
        'label' => __('Email Recipients', 'pn-customers-manager'),
        'description' => __('Select users who will receive the monthly accounting summary email. Hold Ctrl/Cmd to select multiple.', 'pn-customers-manager'),
        'parent' => 'pn_customers_manager_woocommerce_accounting_enabled',
        'parent_option' => 'on',
        'html_content' => '<select aria-label="Woocommerce Accounting Recipients" name="pn_customers_manager_woocommerce_accounting_recipients[]" multiple style="width:100%;min-height:150px;" class="pn-customers-manager-select">' .
          implode('', array_map(function ($user) use ($selected_recipients) {
            $selected = in_array($user->ID, $selected_recipients) ? 'selected' : '';
            $display = $user->display_name . ' (' . $user->user_email . ')';
            return '<option value="' . esc_attr($user->ID) . '" ' . $selected . '>' . esc_html($display) . '</option>';
          }, $all_users)) .
          '</select>',
      ];

      $pn_customers_manager_options['pn_customers_manager_woocommerce_accounting_test'] = [
        'id' => 'pn_customers_manager_woocommerce_accounting_test',
        'input' => 'html',
        'label' => __('Test Summary Email', 'pn-customers-manager'),
        'description' => __('Send a test accounting summary to yourself for the last month. Make sure to save settings first.', 'pn-customers-manager'),
        'parent' => 'pn_customers_manager_woocommerce_accounting_enabled',
        'parent_option' => 'on',
        'html_content' => '<button type="button" id="pn-cm-accounting-test-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-btn-transparent">
            ' . __('Send Test Email', 'pn-customers-manager') . '
          </button>
          <div id="pn-cm-accounting-test-result" class="pn-customers-manager-mt-10"></div>',
      ];

      // Back in Stock Notifications
      $pn_customers_manager_options['pn_customers_manager_woo_bis_enabled'] = [
        'id' => 'pn_customers_manager_woo_bis_enabled',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'checkbox',
        'parent' => 'this',
        'label' => __('Enable Back in Stock Notifications', 'pn-customers-manager'),
        'description' => __('Shows an email subscription form on out-of-stock products. Visitors can subscribe and receive an email when the product is restocked.', 'pn-customers-manager'),
      ];

      $pn_customers_manager_options['pn_customers_manager_woo_bis_heading'] = [
        'id' => 'pn_customers_manager_woo_bis_heading',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => __('Form Heading', 'pn-customers-manager'),
        'placeholder' => 'Notify me when available!',
        'parent' => 'pn_customers_manager_woo_bis_enabled',
        'parent_option' => 'on',
      ];

      $pn_customers_manager_options['pn_customers_manager_woo_bis_description'] = [
        'id' => 'pn_customers_manager_woo_bis_description',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'textarea',
        'label' => __('Form Description', 'pn-customers-manager'),
        'placeholder' => 'Leave your email and we will notify you when this product is back in stock.',
        'parent' => 'pn_customers_manager_woo_bis_enabled',
        'parent_option' => 'on',
      ];

      $pn_customers_manager_options['pn_customers_manager_woo_bis_button_text'] = [
        'id' => 'pn_customers_manager_woo_bis_button_text',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => __('Button Text', 'pn-customers-manager'),
        'placeholder' => 'Notify me',
        'parent' => 'pn_customers_manager_woo_bis_enabled',
        'parent_option' => 'on',
      ];

      $pn_customers_manager_options['pn_customers_manager_woo_bis_success_message'] = [
        'id' => 'pn_customers_manager_woo_bis_success_message',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => __('Success Message', 'pn-customers-manager'),
        'placeholder' => 'Done! We will notify you when it is available.',
        'parent' => 'pn_customers_manager_woo_bis_enabled',
        'parent_option' => 'on',
      ];

      // Row Zero (Solidarity Purchases)
      $pn_customers_manager_options['pn_customers_manager_woo_fila_cero_enabled'] = [
        'id' => 'pn_customers_manager_woo_fila_cero_enabled',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'checkbox',
        'parent' => 'this',
        'label' => __('Enable Row Zero (Solidarity Purchases)', 'pn-customers-manager'),
        'description' => __('Allows a solidarity purchase system on products. Buyers can leave their name visible on the product page. Stock is not reduced.', 'pn-customers-manager'),
      ];

      // Chatbot Product Access
      $pn_customers_manager_options['pn_customers_manager_woocommerce_chatbot_products_enabled'] = [
        'id' => 'pn_customers_manager_woocommerce_chatbot_products_enabled',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'checkbox',
        'parent' => 'this',
        'label' => __('Enable Chatbot Product Access', 'pn-customers-manager'),
        'description' => __('Buying a product can grant access to a funnel chatbot for a number of days. Configure it in the product Chatbot tab (funnel, chatbot and days) or by choosing required products in the chatbot node; both sides stay in sync and turning this on is automatic when you configure either side. Repurchases add days to any time still remaining, and customers can see their remaining time in My Account and in the chatbot.', 'pn-customers-manager'),
      ];

      // WooCommerce CTA Block
      $pn_customers_manager_options['pn_customers_manager_woocommerce_cta_block_enabled'] = [
        'id' => 'pn_customers_manager_woocommerce_cta_block_enabled',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'checkbox',
        'label' => __('Enable WooCommerce CTA Block', 'pn-customers-manager'),
        'description' => __('Adds a Gutenberg block for creating Call to Action sections linked to WooCommerce products, categories, tags, or the shop page.', 'pn-customers-manager'),
      ];

      $pn_customers_manager_options['pn_customers_manager_woocommerce_section_end'] = [
        'id' => 'pn_customers_manager_woocommerce_section_end',
        'section' => 'end',
      ];
    }

    // Note: Marketing parent section intentionally left open to include all following sections
    // Closing it here causes rendering issues due to conditional WooCommerce block above

    // ── Accounting parent section ──
    $pn_customers_manager_options['pn_customers_manager_accounting_parent_section_start'] = [
      'id' => 'pn_customers_manager_accounting_parent_section_start',
      'section' => 'start',
      'label' => __('Accounting', 'pn-customers-manager'),
      'description' => __('Configure budgets, invoices, and accounting settings.', 'pn-customers-manager'),
    ];

    // ── Shared accounting defaults (used by both budgets and invoices) ──
    $pn_customers_manager_options['pn_customers_manager_accounting_payment_details'] = [
      'id' => 'pn_customers_manager_accounting_payment_details',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'textarea',
      'label' => __('Payment details', 'pn-customers-manager'),
      'description' => __('Default payment information (bank account, IBAN, payment instructions, etc.) shown on budgets and invoices. Can be overridden per document.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_accounting_terms'] = [
      'id' => 'pn_customers_manager_accounting_terms',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'editor',
      'label' => __('Terms and conditions', 'pn-customers-manager'),
      'description' => __('Default terms and conditions shown at the bottom of budgets and invoices. Can be overridden per document.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_accounting_client_notes'] = [
      'id' => 'pn_customers_manager_accounting_client_notes',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'editor',
      'label' => __('Default client notes', 'pn-customers-manager'),
      'description' => __('Default notes visible to the client, pre-filled on new budgets and invoices. Can be overridden per document.', 'pn-customers-manager'),
    ];

    // Budgets subsection
    $pn_customers_manager_options['pn_customers_manager_budget_subsection_start'] = [
      'id' => 'pn_customers_manager_budget_subsection_start',
      'section' => 'start',
      'label' => __('Budgets', 'pn-customers-manager'),
      'description' => __('Configure default values and company information for budget generation.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_dashboard_link'] = [
      'id' => 'pn_customers_manager_budget_dashboard_link',
      'input' => 'html',
      'html_content' => '<a href="' . esc_url(admin_url('edit.php?post_type=pn_cm_budget')) . '" target="_blank" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-btn-transparent"> ' . esc_html__('Open Budgets in Dashboard', 'pn-customers-manager') . '</a>',
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_public_slug'] = [
      'id' => 'pn_customers_manager_budget_public_slug',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'value' => 'budget',
      'label' => __('Public URL slug', 'pn-customers-manager'),
      'description' => __('Slug used in the public budget URL (e.g. yoursite.com/<strong>budget</strong>/token). Save and flush permalinks after changing.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_number_prefix'] = [
      'id' => 'pn_customers_manager_budget_number_prefix',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'value' => 'BUD',
      'label' => __('Budget number prefix', 'pn-customers-manager'),
      'description' => __('Prefix for auto-generated budget numbers (e.g. BUD-00001).', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_next_number'] = [
      'id' => 'pn_customers_manager_budget_next_number',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '1',
      'label' => __('Next budget number', 'pn-customers-manager'),
      'description' => __('The next auto-incremented number to be assigned. This value increases automatically.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_default_hourly_rate'] = [
      'id' => 'pn_customers_manager_budget_default_hourly_rate',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '0',
      'label' => __('Default hourly rate', 'pn-customers-manager'),
      'description' => __('Default unit price when adding hourly items.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_default_tax_rate'] = [
      'id' => 'pn_customers_manager_budget_default_tax_rate',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '0',
      'label' => __('Default tax rate (%)', 'pn-customers-manager'),
      'description' => __('Default tax percentage applied to new budgets.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_currency_symbol'] = [
      'id' => 'pn_customers_manager_budget_currency_symbol',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'value' => PN_CUSTOMERS_MANAGER_Post_Type_Budget::default_currency_symbol(),
      'label' => __('Currency symbol', 'pn-customers-manager'),
      'description' => __('Currency symbol to display in budgets (e.g. €, $, £).', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_currency_position'] = [
      'id' => 'pn_customers_manager_budget_currency_position',
      'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
      'input' => 'select',
      'options' => [
        'before' => __('Before amount (€100)', 'pn-customers-manager'),
        'after' => __('After amount (100 €)', 'pn-customers-manager'),
      ],
      'value' => PN_CUSTOMERS_MANAGER_Post_Type_Budget::default_currency_position(),
      'label' => __('Currency position', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_default_validity_days'] = [
      'id' => 'pn_customers_manager_budget_default_validity_days',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '30',
      'label' => __('Default validity (days)', 'pn-customers-manager'),
      'description' => __('Number of days a budget remains valid from the issue date.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_company_name'] = [
      'id' => 'pn_customers_manager_budget_company_name',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Company name', 'pn-customers-manager'),
      'description' => __('Your company name as it will appear in the budget header.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_company_address'] = [
      'id' => 'pn_customers_manager_budget_company_address',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'textarea',
      'label' => __('Company address', 'pn-customers-manager'),
      'description' => __('Full company address shown in the budget header.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_company_fiscal_id'] = [
      'id' => 'pn_customers_manager_budget_company_fiscal_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Company fiscal ID', 'pn-customers-manager'),
      'description' => __('Tax identification number (CIF / NIF / VAT / EIN).', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_company_logo'] = [
      'id' => 'pn_customers_manager_budget_company_logo',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'image',
      'label' => __('Company logo', 'pn-customers-manager'),
      'description' => __('Logo displayed in the budget header. Select from the media library.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_cm_budget_qr_code'] = [
      'id' => 'pn_cm_budget_qr_code',
      'class' => 'pn-customers-manager-checkbox',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Show QR code on public budget page', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_budget_subsection_end'] = [
      'id' => 'pn_customers_manager_budget_subsection_end',
      'section' => 'end',
    ];

    // Invoice settings subsection
    $pn_customers_manager_options['pn_customers_manager_invoice_subsection_start'] = [
      'id' => 'pn_customers_manager_invoice_subsection_start',
      'section' => 'start',
      'label' => __('Invoices', 'pn-customers-manager'),
      'description' => __('Invoice-specific defaults. Company info, currency, and tax rate are shared with budgets above.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_dashboard_link'] = [
      'id' => 'pn_customers_manager_invoice_dashboard_link',
      'input' => 'html',
      'html_content' => '<a href="' . esc_url(admin_url('edit.php?post_type=pn_cm_invoice')) . '" target="_blank" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-btn-transparent"> ' . esc_html__('Open Invoices in Dashboard', 'pn-customers-manager') . '</a>',
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_public_slug'] = [
      'id' => 'pn_customers_manager_invoice_public_slug',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'value' => 'invoice',
      'label' => __('Public URL slug', 'pn-customers-manager'),
      'description' => __('Slug used in the public invoice URL (e.g. yoursite.com/<strong>invoice</strong>/token). Save and flush permalinks after changing.', 'pn-customers-manager'),
    ];

    $invoice_locked = get_option('pn_customers_manager_invoice_number_locked', '0') === '1';

    $pn_customers_manager_options['pn_customers_manager_invoice_number_format'] = [
      'id' => 'pn_customers_manager_invoice_number_format',
      'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
      'input' => 'select',
      'value' => 'prefix-number',
      'label' => __('Invoice numbering format', 'pn-customers-manager'),
      'description' => __('Choose the numbering pattern for new invoices. Spanish law (RD 1619/2012) requires correlative numbering without gaps within each series. <strong>Once invoices have been issued, changing this format will affect only new invoices - existing numbers are never modified.</strong> If you use a year-based format, the counter resets automatically on January 1st.', 'pn-customers-manager'),
      'options' => [
        'prefix-number'           => 'PREFIX-00001 (e.g. INV-00001)',
        'prefix-year-number'      => 'PREFIX-YYYY-00001 (e.g. INV-2026-00001)',
        'year-number'             => 'YYYY-00001 (e.g. 2026-00001)',
        'prefix-year/number'      => 'PREFIX-YYYY/00001 (e.g. INV-2026/00001)',
        'year/number'             => 'YYYY/00001 (e.g. 2026/00001)',
        'prefix-yearmonth-number' => 'PREFIX-YYYYMM-00001 (e.g. INV-202610-00001)',
      ],
      'disabled' => $invoice_locked,
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_number_prefix'] = [
      'id' => 'pn_customers_manager_invoice_number_prefix',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'value' => 'INV',
      'label' => __('Invoice number prefix', 'pn-customers-manager'),
      'description' => __('Prefix for auto-generated invoice numbers. Only used by formats that include PREFIX.', 'pn-customers-manager'),
      'disabled' => $invoice_locked,
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_number_separator'] = [
      'id' => 'pn_customers_manager_invoice_number_separator',
      'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
      'input' => 'select',
      'value' => '-',
      'label' => __('Separator', 'pn-customers-manager'),
      'description' => __('Character between segments of the invoice number.', 'pn-customers-manager'),
      'options' => [
        '-' => '- (hyphen)',
        '/' => '/ (slash)',
        '.' => '. (dot)',
      ],
      'disabled' => $invoice_locked,
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_number_padding'] = [
      'id' => 'pn_customers_manager_invoice_number_padding',
      'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
      'input' => 'select',
      'value' => '5',
      'label' => __('Number padding (digits)', 'pn-customers-manager'),
      'description' => __('Minimum number of digits for the sequential number. E.g. padding 5 → 00001, padding 3 → 001.', 'pn-customers-manager'),
      'options' => [
        '2' => '2 (01)',
        '3' => '3 (001)',
        '4' => '4 (0001)',
        '5' => '5 (00001)',
        '6' => '6 (000001)',
      ],
      'disabled' => $invoice_locked,
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_number_preview'] = [
      'id' => 'pn_customers_manager_invoice_number_preview',
      'input' => 'html',
      'html_content' => '<span class="description">' . __('Next invoice number preview:', 'pn-customers-manager') . ' <strong>' . esc_html(PN_CUSTOMERS_MANAGER_Post_Type_Invoice::pn_cm_invoice_preview_number()) . '</strong></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_next_number'] = [
      'id' => 'pn_customers_manager_invoice_next_number',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '1',
      'label' => __('Next invoice number', 'pn-customers-manager'),
      'description' => __('The next auto-incremented number to be assigned. This value increases automatically.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_reset_counter_block'] = [
      'id' => 'pn_customers_manager_invoice_reset_counter_block',
      'input' => 'html',
      'html_content' => '<div class="pn-cm-invoice-reset-counter-wrapper pn-cm-flex-center-gap-10 pn-cm-flex-wrap">'
        . '<button type="button" id="pn-cm-invoice-reset-counter-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini"' . ($invoice_locked ? ' disabled style="opacity:.5;cursor:not-allowed;"' : '') . '>'
        . ' '
        . esc_html__('Reset counter to 1', 'pn-customers-manager')
        . '</button>'
        . '<span id="pn-cm-invoice-reset-counter-msg" style="font-size:13px;"></span>'
        . '</div>',
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_number_locked'] = [
      'id' => 'pn_customers_manager_invoice_number_locked',
      'input' => 'input',
      'type' => 'checkbox',
      'value' => '0',
      'label' => __('Lock numbering format', 'pn-customers-manager'),
      'description' => __('When locked, the numbering format, prefix, separator, and padding cannot be changed. Lock this once you start issuing invoices to ensure correlative integrity as required by Spanish tax law. The sequential counter and year reset still work normally.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_default_due_days'] = [
      'id' => 'pn_customers_manager_invoice_default_due_days',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '30',
      'label' => __('Default due days', 'pn-customers-manager'),
      'description' => __('Number of days until the invoice due date, starting from the issue date.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_default_tax_rate'] = [
      'id' => 'pn_customers_manager_invoice_default_tax_rate',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '21',
      'label' => __('Default tax rate (%)', 'pn-customers-manager'),
      'description' => __('Default tax percentage applied to new invoices. Leave empty to use the budget default.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_irpf_enabled'] = [
      'id' => 'pn_customers_manager_invoice_irpf_enabled',
      'class' => 'pn-customers-manager-input',
      'input' => 'input',
      'type' => 'checkbox',
      'value' => '0',
      'label' => __('Enable IRPF (withholding tax)', 'pn-customers-manager'),
      'description' => __('Enable IRPF withholding tax on invoices. Common in Spain for freelancers and professionals.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_default_irpf_rate'] = [
      'id' => 'pn_customers_manager_invoice_default_irpf_rate',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '15',
      'label' => __('Default IRPF rate (%)', 'pn-customers-manager'),
      'description' => __('Default IRPF withholding percentage for new invoices. Common rates: 15% (standard) or 7% (new freelancers, first 3 fiscal years).', 'pn-customers-manager'),
      'min' => 0,
      'max' => 100,
      'step' => '0.01',
      'parent' => 'pn_customers_manager_invoice_irpf_enabled',
      'parent_option' => '1',
    ];

    $pn_customers_manager_options['pn_cm_invoice_qr_code'] = [
      'id' => 'pn_cm_invoice_qr_code',
      'class' => 'pn-customers-manager-checkbox',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Show QR code on public invoice page', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_payment_reminder'] = [
      'id' => 'pn_customers_manager_invoice_payment_reminder',
      'class' => 'pn-customers-manager-checkbox',
      'input' => 'input',
      'type' => 'checkbox',
      'value' => '1',
      'label' => __('Enable overdue invoice reminders', 'pn-customers-manager'),
      'description' => __('Automatically notify the billing administrator when an invoice remains unpaid past the configured threshold.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_payment_reminder_days'] = [
      'id' => 'pn_customers_manager_invoice_payment_reminder_days',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '30',
      'label' => __('Days before reminder', 'pn-customers-manager'),
      'description' => __('Number of days after the invoice issue date (or due date) without payment before triggering a reminder.', 'pn-customers-manager'),
      'min' => 1,
      'max' => 365,
      'parent' => 'pn_customers_manager_invoice_payment_reminder',
      'parent_option' => '1',
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_payment_reminder_client'] = [
      'id' => 'pn_customers_manager_invoice_payment_reminder_client',
      'class' => 'pn-customers-manager-checkbox',
      'input' => 'input',
      'type' => 'checkbox',
      'value' => '0',
      'label' => __('Send payment reminder to client', 'pn-customers-manager'),
      'description' => __('Also send an email to the client with the invoice PDF attached, a link to the public invoice, and payment details.', 'pn-customers-manager'),
      'parent' => 'pn_customers_manager_invoice_payment_reminder',
      'parent_option' => '1',
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_payment_reminder_client_subject'] = [
      'id' => 'pn_customers_manager_invoice_payment_reminder_client_subject',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      /* translators: Default email subject for client payment reminders. {number} is replaced with the invoice number. */
      'value' => __('Payment reminder — Invoice {number}', 'pn-customers-manager'),
      'label' => __('Client reminder email subject', 'pn-customers-manager'),
      'parent' => 'pn_customers_manager_invoice_payment_reminder_client',
      'parent_option' => '1',
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_subsection_end'] = [
      'id' => 'pn_customers_manager_invoice_subsection_end',
      'section' => 'end',
    ];

    // Expense settings subsection
    $pn_customers_manager_options['pn_customers_manager_expense_subsection_start'] = [
      'id' => 'pn_customers_manager_expense_subsection_start',
      'section' => 'start',
      'label' => __('Expenses', 'pn-customers-manager'),
      'description' => __('Settings for supplier invoices and expenses.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_expense_default_tax_rate'] = [
      'id' => 'pn_customers_manager_expense_default_tax_rate',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'label' => __('Default tax rate for expenses (%)', 'pn-customers-manager'),
      'placeholder' => __('e.g. 21', 'pn-customers-manager'),
      'min' => 0,
      'max' => 100,
      'step' => '0.01',
    ];

    $pn_customers_manager_options['pn_customers_manager_expense_irpf_enabled'] = [
      'id' => 'pn_customers_manager_expense_irpf_enabled',
      'class' => 'pn-customers-manager-checkbox',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Enable IRPF for expenses', 'pn-customers-manager'),
      'description' => __('When enabled, an IRPF withholding rate field will be available on expenses.', 'pn-customers-manager'),
      'value' => '1',
    ];

    $pn_customers_manager_options['pn_customers_manager_expense_default_irpf_rate'] = [
      'id' => 'pn_customers_manager_expense_default_irpf_rate',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'label' => __('Default IRPF rate for expenses (%)', 'pn-customers-manager'),
      'placeholder' => __('e.g. 15', 'pn-customers-manager'),
      'min' => 0,
      'max' => 100,
      'step' => '0.01',
      'parent' => 'pn_customers_manager_expense_irpf_enabled',
      'parent_option' => '1',
    ];

    $pn_customers_manager_options['pn_customers_manager_expense_subsection_end'] = [
      'id' => 'pn_customers_manager_expense_subsection_end',
      'section' => 'end',
    ];

    // End of Accounting parent section
    $pn_customers_manager_options['pn_customers_manager_accounting_parent_section_end'] = [
      'id' => 'pn_customers_manager_accounting_parent_section_end',
      'section' => 'end',
    ];

    // ── API CONFIGURATION PARENT SECTION ──────────────────────────────
    $pn_customers_manager_options['pn_customers_manager_api_parent_section_start'] = [
      'id' => 'pn_customers_manager_api_parent_section_start',
      'section' => 'start',
      'label' => __('API Configuration', 'pn-customers-manager'),
      'description' => __('Configure the keys and credentials of external APIs used by the plugin. Each service has its own subsection with detailed instructions.', 'pn-customers-manager'),
    ];

    // ── AI Providers (nested subsection) ──
    $pn_customers_manager_options['pn_customers_manager_openai_section_start'] = [
      'id' => 'pn_customers_manager_openai_section_start',
      'section' => 'start',
      'label' => __('AI Providers', 'pn-customers-manager'),
      'description' => __('Configure AI providers for AI-powered message processing. Select a default model and configure the corresponding API key. Supported providers: OpenAI, DeepSeek, Qwen (Alibaba), and Moonshot (Kimi).', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_ai_model'] = [
      'id' => 'pn_customers_manager_whatsapp_ai_model',
      'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
      'input' => 'select',
      'options' => PN_CUSTOMERS_MANAGER_WhatsApp_AI::get_all_model_options(false),
      'value' => 'gpt-4o-mini',
      'label' => __('Default AI model', 'pn-customers-manager'),
      'description' => __('Default AI model to use. The corresponding API key field will appear below. <code>gpt-4o-mini</code> is the most economical and recommended for most use cases.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_openai_key'] = [
      'id' => 'pn_customers_manager_whatsapp_openai_key',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('OpenAI API Key', 'pn-customers-manager'),
      'description' => __('<strong>How to get it:</strong><br>1. Go to <a href="https://platform.openai.com/api-keys" target="_blank">platform.openai.com/api-keys</a>.<br>2. Click &laquo;Create new secret key&raquo;.<br>3. Copy the generated key (starts with <code>sk-</code>) and paste it here.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_deepseek_api_key'] = [
      'id' => 'pn_customers_manager_deepseek_api_key',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('DeepSeek API Key', 'pn-customers-manager'),
      'description' => __('<strong>How to get it:</strong><br>1. Go to <a href="https://platform.deepseek.com/api_keys" target="_blank">platform.deepseek.com/api_keys</a>.<br>2. Create a new API key and paste it here.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_qwen_api_key'] = [
      'id' => 'pn_customers_manager_qwen_api_key',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Qwen (Alibaba) API Key', 'pn-customers-manager'),
      'description' => __('<strong>How to get it:</strong><br>1. Go to <a href="https://dashscope.console.aliyun.com/apiKey" target="_blank">DashScope Console</a>.<br>2. Create a new API key and paste it here.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_moonshot_api_key'] = [
      'id' => 'pn_customers_manager_moonshot_api_key',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Moonshot (Kimi) API Key', 'pn-customers-manager'),
      'description' => __('<strong>How to get it:</strong><br>1. Go to <a href="https://platform.moonshot.cn/console/api-keys" target="_blank">Moonshot Platform</a>.<br>2. Create a new API key and paste it here.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_assistant_personality'] = [
      'id' => 'pn_customers_manager_whatsapp_assistant_personality',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'textarea',
      'label' => __('Assistant personality', 'pn-customers-manager'),
      'description' => __('Define how the assistant behaves: its tone, emotional style, language register, and personality traits. For example: friendly and warm, formal and professional, playful and casual, etc. This personality is applied globally and can be overridden per node in the Funnel Builder.', 'pn-customers-manager'),
      'placeholder' => __('e.g. You are a friendly and warm assistant. You use a casual tone, show empathy, and always try to make the customer feel welcome. You use emojis sparingly and keep responses concise.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_system_prompt'] = [
      'id' => 'pn_customers_manager_whatsapp_system_prompt',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'textarea',
      'label' => __('Default system prompt', 'pn-customers-manager'),
      'description' => __('Base instructions the AI will receive before each conversation. Define specific rules, workflows, and operational guidelines here. This prompt can be overridden per node in the Funnel Builder.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_order_redirect_message'] = [
      'id' => 'pn_customers_manager_order_redirect_message',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'textarea',
      'label' => __('Custom order redirect message', 'pn-customers-manager'),
      'description' => __('Message the AI will use when it cannot process an order through chat (e.g. B2B orders, bulk purchases, special shipping requests). Leave empty for a default message redirecting to phone or website contact methods.', 'pn-customers-manager'),
      'placeholder' => __('e.g. For bulk orders or special requests, please call us at +34 600 000 000 or email pedidos@example.com', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_temperature'] = [
      'id' => 'pn_customers_manager_whatsapp_temperature',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '0.7',
      'label' => __('Default temperature', 'pn-customers-manager'),
      'description' => __('Controls the creativity of AI responses. <strong>0</strong> = deterministic and precise. <strong>1</strong> = balanced (recommended). <strong>2</strong> = very creative and varied. Default: <code>0.7</code>.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_memory_limit'] = [
      'id' => 'pn_customers_manager_whatsapp_memory_limit',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'number',
      'value' => '0',
      'label' => __('Conversation memory limit', 'pn-customers-manager'),
      'description' => __('Maximum number of recent messages to send to the AI model as context. <strong>0</strong> = unlimited (sends all conversation history). <strong>20-50</strong> = recommended for balancing context and cost. Higher values = more context but higher API costs. Default: <code>0</code> (unlimited).', 'pn-customers-manager'),
      'placeholder' => '0',
    ];

    $pn_customers_manager_options['pn_customers_manager_openai_test'] = [
      'id' => 'pn_customers_manager_openai_test',
      'input' => 'html',
      'label' => __('Test AI connection', 'pn-customers-manager'),
      'description' => __('Sends a test message to the selected AI provider to verify that the API Key and model work correctly. It will use the model and temperature configured above.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Openai Test Btn" type="button" id="pn-cm-openai-test-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Test AI', 'pn-customers-manager') . '" /><span id="pn-cm-openai-test-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_audio_transcription_enabled'] = [
      'id' => 'pn_customers_manager_audio_transcription_enabled',
      'class' => 'pn-customers-manager-input',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Enable audio transcription', 'pn-customers-manager'),
      'description' => __('Automatically transcribe voice notes received via WhatsApp or Instagram and process them as text messages.', 'pn-customers-manager'),
      'parent' => 'this',
    ];

    $pn_customers_manager_options['pn_customers_manager_transcription_provider'] = [
      'id' => 'pn_customers_manager_transcription_provider',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'select',
      'label' => __('Transcription provider', 'pn-customers-manager'),
      'description' => __('Select the speech-to-text provider for audio transcription.', 'pn-customers-manager'),
      'options' => [
        'openai'   => 'OpenAI Whisper',
        'groq'     => 'Groq',
        'deepgram' => 'Deepgram',
      ],
      'parent' => 'pn_customers_manager_audio_transcription_enabled',
      'parent_option' => 'on',
    ];

    $pn_customers_manager_options['pn_customers_manager_transcription_openai_key'] = [
      'id' => 'pn_customers_manager_transcription_openai_key',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('OpenAI API Key', 'pn-customers-manager'),
      'value' => get_option('pn_customers_manager_whatsapp_openai_key', ''),
      'description' => __('<strong>How to get it:</strong><br>1. Go to <a href="https://platform.openai.com/api-keys" target="_blank">platform.openai.com/api-keys</a>.<br>2. Click &laquo;Create new secret key&raquo;.<br>3. Copy the generated key (starts with <code>sk-</code>) and paste it here.', 'pn-customers-manager'),
      'parent' => 'pn_customers_manager_transcription_provider',
      'parent_option' => 'openai',
    ];

    $pn_customers_manager_options['pn_customers_manager_groq_api_key'] = [
      'id' => 'pn_customers_manager_groq_api_key',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Groq API Key', 'pn-customers-manager'),
      'description' => __('Get your API key at <a href="https://console.groq.com/keys" target="_blank">console.groq.com/keys</a>.', 'pn-customers-manager'),
      'parent' => 'pn_customers_manager_transcription_provider',
      'parent_option' => 'groq',
    ];

    $pn_customers_manager_options['pn_customers_manager_deepgram_api_key'] = [
      'id' => 'pn_customers_manager_deepgram_api_key',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Deepgram API Key', 'pn-customers-manager'),
      'description' => __('Get your API key at <a href="https://console.deepgram.com" target="_blank">console.deepgram.com</a>.', 'pn-customers-manager'),
      'parent' => 'pn_customers_manager_transcription_provider',
      'parent_option' => 'deepgram',
    ];

    $pn_customers_manager_options['pn_customers_manager_transcription_language'] = [
      'id' => 'pn_customers_manager_transcription_language',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Transcription language', 'pn-customers-manager'),
      'description' => __('ISO 639-1 language code (e.g. <code>es</code>, <code>en</code>, <code>fr</code>). Optional - improves transcription accuracy.', 'pn-customers-manager'),
      'placeholder' => 'es',
      'parent' => 'pn_customers_manager_audio_transcription_enabled',
      'parent_option' => 'on',
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_vision_enabled'] = [
      'id' => 'pn_customers_manager_invoice_vision_enabled',
      'class' => 'pn-customers-manager-input',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __( 'Enable AI invoice image recognition', 'pn-customers-manager' ),
      'description' => __( 'Use a vision-capable AI model to extract data from uploaded invoice images and PDFs. When disabled, invoice uploads are analyzed with the default AI model (text-only models cannot read images). When enabled, PDFs are first tried with the default model; if the result has no item prices, the vision model retries automatically.', 'pn-customers-manager' ),
      'parent' => 'this',
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_vision_provider'] = [
      'id' => 'pn_customers_manager_invoice_vision_provider',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'select',
      'label' => __( 'Vision provider', 'pn-customers-manager' ),
      'description' => __( 'Select the AI provider for image-based invoice analysis. Only providers with vision-capable models are listed.', 'pn-customers-manager' ),
      'options' => [
        'openai' => 'OpenAI (GPT-4o Mini)',
        'qwen'   => 'Qwen (Qwen Max)',
      ],
      'parent' => 'pn_customers_manager_invoice_vision_enabled',
      'parent_option' => 'on',
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_vision_openai_key'] = [
      'id' => 'pn_customers_manager_invoice_vision_openai_key',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __( 'OpenAI API Key', 'pn-customers-manager' ),
      'value' => get_option( 'pn_customers_manager_whatsapp_openai_key', '' ),
      'description' => __( 'Synced automatically with the OpenAI key configured above.', 'pn-customers-manager' ),
      'parent' => 'pn_customers_manager_invoice_vision_provider',
      'parent_option' => 'openai',
    ];

    $pn_customers_manager_options['pn_customers_manager_invoice_vision_qwen_key'] = [
      'id' => 'pn_customers_manager_invoice_vision_qwen_key',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __( 'Qwen API Key', 'pn-customers-manager' ),
      'value' => get_option( 'pn_customers_manager_qwen_api_key', '' ),
      'description' => __( 'Synced automatically with the Qwen key configured above.', 'pn-customers-manager' ),
      'parent' => 'pn_customers_manager_invoice_vision_provider',
      'parent_option' => 'qwen',
    ];

    $pn_customers_manager_options['pn_customers_manager_openai_section_end'] = [
      'id' => 'pn_customers_manager_openai_section_end',
      'section' => 'end',
    ];

    // ── WhatsApp IA (nested subsection) ──
    $pn_customers_manager_options['pn_customers_manager_whatsapp_section_start'] = [
      'id' => 'pn_customers_manager_whatsapp_section_start',
      'section' => 'start',
      'label' => __('WhatsApp AI', 'pn-customers-manager'),
      'description' => __('WhatsApp Business Platform (Meta) integration to automatically receive and respond to messages with AI.<br><br><strong>Prerequisites:</strong><br>1. Create a <a href="https://business.facebook.com/" target="_blank">Meta Business</a> account.<br>2. Create an app at <a href="https://developers.facebook.com/apps/" target="_blank">Meta for Developers</a> with WhatsApp product.<br>3. Configure a phone number in the WhatsApp section of your app.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_access_token'] = [
      'id' => 'pn_customers_manager_whatsapp_access_token',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('WhatsApp Access Token', 'pn-customers-manager'),
      'description' => __('<strong>How to get it (temporary token):</strong><br>1. Go to <a href="https://developers.facebook.com/apps/" target="_blank">Meta for Developers</a> &gt; your app &gt; WhatsApp &gt; API Setup.<br>2. In the &laquo;Temporary access token&raquo; section, click <strong>Generate</strong> and copy the token. <em>Expires in ~24 hours.</em><br><br><strong>Permanent token (recommended for production):</strong><br>1. Go to <a href="https://business.facebook.com/settings/" target="_blank">Meta Business Suite</a> &gt; Settings &gt; Business settings.<br>2. Under <strong>Users &gt; System Users</strong>, create a System User of type <em>Admin</em>.<br>3. Assign the WhatsApp App asset to it.<br>4. Generate a token with the <code>whatsapp_business_messaging</code> permission.<br>5. This token does not expire and does not need renewal.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_phone_number_id'] = [
      'id' => 'pn_customers_manager_whatsapp_phone_number_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Phone Number ID', 'pn-customers-manager'),
      'description' => __('<strong>How to get it:</strong><br>1. Go to <a href="https://developers.facebook.com/apps/" target="_blank">Meta for Developers</a> &gt; your app &gt; WhatsApp &gt; API Setup.<br>2. In the &laquo;From&raquo; section your phone number appears with its <strong>Phone number ID</strong> below.<br>3. Copy the numeric ID (e.g.: <code>123456789012345</code>) and paste it here.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_verify_token'] = [
      'id' => 'pn_customers_manager_whatsapp_verify_token',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Verify Token', 'pn-customers-manager'),
      'description' => __('<strong>How to configure it:</strong><br>1. Create any secret string (e.g.: <code>my_secure_token_2024</code>) and type it here.<br>2. Save the settings.<br>3. When configuring the webhook on Meta (below), you will be asked for a &laquo;Verify Token&raquo;: use exactly the same string.<br>Meta will send a GET request with this token to verify that the webhook is yours.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_app_secret'] = [
      'id' => 'pn_customers_manager_whatsapp_app_secret',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('App Secret', 'pn-customers-manager'),
      'description' => __('<strong>Security:</strong> the App Secret of your Meta app (Meta for Developers &gt; your app &gt; Settings &gt; Basic). It is used to verify the <code>X-Hub-Signature-256</code> signature of incoming WhatsApp webhooks, so forged requests are rejected. <strong>Without an App Secret, incoming webhooks cannot be verified</strong> and are still accepted for now; signature verification will become mandatory in a future version, so please configure it. Leave blank to keep the current value.', 'pn-customers-manager'),
    ];

    $webhook_url = rest_url('pn-cm/v1/whatsapp/webhook');
    $pn_customers_manager_options['pn_customers_manager_whatsapp_webhook_url'] = [
      'id' => 'pn_customers_manager_whatsapp_webhook_url',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'value' => $webhook_url,
      'label' => __('Webhook URL', 'pn-customers-manager'),
      'description' => __('<strong>How to configure the webhook on Meta:</strong><br>1. Copy the URL shown above.<br>2. Go to <a href="https://developers.facebook.com/apps/" target="_blank">Meta for Developers</a> &gt; your app &gt; WhatsApp &gt; Configuration.<br>3. In the &laquo;Webhook&raquo; section, click &laquo;Edit&raquo;.<br>4. Paste the URL in the &laquo;Callback URL&raquo; field.<br>5. In &laquo;Verify Token&raquo; type the same token you configured above.<br>6. Click &laquo;Verify and Save&raquo;.<br>7. In &laquo;Webhook fields&raquo;, subscribe to the <code>messages</code> field.', 'pn-customers-manager'),
      'disabled' => true,
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_test_phone'] = [
      'id' => 'pn_customers_manager_whatsapp_test_phone',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Test phone', 'pn-customers-manager'),
      'description' => __('Phone number to send the test message to. Include the country code without the + sign (e.g.: <code>34612345678</code> for Spain).', 'pn-customers-manager'),
      'placeholder' => '34612345678',
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_test'] = [
      'id' => 'pn_customers_manager_whatsapp_test',
      'input' => 'html',
      'label' => __('Test WhatsApp send', 'pn-customers-manager'),
      'description' => __('Sends a test message to the number above to verify that the Access Token and Phone Number ID are correct. <strong>Save settings before testing.</strong>', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Whatsapp Test Btn" type="button" id="pn-cm-whatsapp-test-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Send test message', 'pn-customers-manager') . '" /><span id="pn-cm-whatsapp-test-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_test_receive'] = [
      'id' => 'pn_customers_manager_whatsapp_test_receive',
      'input' => 'html',
      'label' => __('Test message reception', 'pn-customers-manager'),
      'description' => __('Verifies that the webhook is correctly configured and your server can receive WhatsApp messages.<br><strong>Instructions:</strong><br>1. In <em>Meta Developers &gt; Your App &gt; WhatsApp &gt; Configuration</em>, configure the <strong>Webhook URL</strong> with the address shown above and the <strong>Verify Token</strong>.<br>2. In the <strong>Webhook fields</strong> table, enable the <strong>&laquo;messages&raquo;</strong> field. Without this, Meta will not send incoming messages to your server.<br>3. Click &laquo;Listen for messages&raquo;.<br>4. Send a WhatsApp message to your business number.<br>5. If everything is set up correctly, the message will appear here within seconds.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Whatsapp Receive Btn" type="button" id="pn-cm-whatsapp-receive-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Listen for messages', 'pn-customers-manager') . '" /><input aria-label="Whatsapp Receive Stop Btn" type="button" id="pn-cm-whatsapp-receive-stop-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Stop', 'pn-customers-manager') . '" style="display:none;margin-left:6px;" /><span id="pn-cm-whatsapp-receive-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_debug_log'] = [
      'id' => 'pn_customers_manager_whatsapp_debug_log',
      'class' => 'pn-customers-manager-input',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Enable debug log', 'pn-customers-manager'),
      'description' => __('When enabled, all WhatsApp AI activity is logged to <code>wp-content/uploads/pn-customers-manager-logs/whatsapp-ai.log</code>. Useful for debugging webhook and AI issues. <strong>Disable in production</strong> to avoid unnecessary disk usage.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_image_debug_log'] = [
      'id' => 'pn_customers_manager_image_debug_log',
      'class' => 'pn-customers-manager-input',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Enable image debug log', 'pn-customers-manager'),
      'description' => __('Logs detailed image pipeline diagnostics to <code>wp-content/uploads/pn-customers-manager-logs/whatsapp-ai.log</code> (tagged <code>[IMG-DEBUG]</code>). Traces the entire flow: raw AI response, &lt;think&gt; tag stripping, hallucinated URL removal, auto-injection, image extraction, and WhatsApp media upload. Works independently of WP_DEBUG. <strong>Disable after diagnosing.</strong>', 'pn-customers-manager'),
    ];

    // ── Human Support Escalation ──
    $pn_customers_manager_options['pn_customers_manager_wa_escalation_enabled'] = [
      'id' => 'pn_customers_manager_wa_escalation_enabled',
      'class' => 'pn-customers-manager-input',
      'input' => 'input',
      'type' => 'checkbox',
      'value' => 'on',
      'parent' => 'this',
      'label' => __('Enable human support escalation', 'pn-customers-manager'),
      'description' => __('When enabled, the AI bot will automatically send an email to the support team when the conversation matches any of the defined escalation situations.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_wa_escalation_situations_wrapper'] = [
      'id' => 'pn_customers_manager_wa_escalation_situations_wrapper',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'html_multi',
      'label' => __('Escalation situations', 'pn-customers-manager'),
      'description' => __('Define situations where the AI should escalate to human support. The title is a short label and the description helps the AI understand when to trigger.', 'pn-customers-manager'),
      'html_multi_fields' => [
        [
          'id' => 'pn_customers_manager_wa_escalation_titles',
          'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input' => 'input',
          'type' => 'text',
          'placeholder' => __('Situation title (e.g. Complaint)', 'pn-customers-manager'),
        ],
        [
          'id' => 'pn_customers_manager_wa_escalation_descriptions',
          'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input' => 'textarea',
          'placeholder' => __('Description for the AI (e.g. The customer expresses dissatisfaction or makes a complaint about a product or service)', 'pn-customers-manager'),
        ],
        [
          'id' => 'pn_customers_manager_wa_escalation_instructions',
          'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input' => 'textarea',
          'placeholder' => __('Instructions for the bot (e.g. Apologize, reassure the customer, and tell them a team member will follow up shortly)', 'pn-customers-manager'),
        ],
        [
          'id' => 'pn_customers_manager_wa_escalation_pause',
          'class' => 'pn-customers-manager-input',
          'input' => 'input',
          'type' => 'checkbox',
          'label' => __('Pause AI after escalation', 'pn-customers-manager'),
        ],
      ],
      'parent' => 'pn_customers_manager_wa_escalation_enabled',
      'parent_option' => 'on',
    ];

    $wa_escalation_user_options = [];
    $wa_escalation_all_users = get_users([
      'fields'  => ['ID', 'display_name', 'user_email'],
      'orderby' => 'display_name',
      'order'   => 'ASC',
    ]);
    foreach ($wa_escalation_all_users as $wa_escalation_user) {
      if (empty($wa_escalation_user->user_email)) {
        continue;
      }
      $wa_escalation_user_options[$wa_escalation_user->ID] = $wa_escalation_user->display_name . ' (' . $wa_escalation_user->user_email . ')';
    }

    $pn_customers_manager_options['pn_customers_manager_wa_escalation_users'] = [
      'id' => 'pn_customers_manager_wa_escalation_users',
      'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
      'input' => 'select',
      'multiple' => true,
      'label' => __('Escalation notification recipients (platform users)', 'pn-customers-manager'),
      'description' => __('Select platform users who will receive escalation notifications by email. Leave empty to use only external emails or the site admin email.', 'pn-customers-manager'),
      'options' => $wa_escalation_user_options,
      'parent' => 'pn_customers_manager_wa_escalation_enabled',
      'parent_option' => 'on',
    ];

    $pn_customers_manager_options['pn_customers_manager_wa_escalation_emails_wrapper'] = [
      'id' => 'pn_customers_manager_wa_escalation_emails_wrapper',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'html_multi',
      'label' => __('Escalation notification recipients (external emails)', 'pn-customers-manager'),
      'description' => __('Add email addresses for people who are not registered users on this site.', 'pn-customers-manager'),
      'html_multi_fields' => [
        [
          'id' => 'pn_customers_manager_wa_escalation_emails',
          'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
          'input' => 'input',
          'type' => 'email',
          'placeholder' => 'email@example.com',
        ],
      ],
      'parent' => 'pn_customers_manager_wa_escalation_enabled',
      'parent_option' => 'on',
    ];

    // ── Follow-up Tracking ──
    $pn_customers_manager_options['pn_customers_manager_enable_followup_tracking'] = [
      'id' => 'pn_customers_manager_enable_followup_tracking',
      'class' => 'pn-customers-manager-input',
      'input' => 'input',
      'type' => 'checkbox',
      'value' => 'on',
      'parent' => 'this',
      'label' => __('Enable follow-up tracking', 'pn-customers-manager'),
      'description' => __('When enabled, the AI will autonomously detect customer commitments and pending actions in conversations (e.g. "I will send you the document tomorrow") and automatically create follow-up reminder tasks in the CRM. No manual listener configuration is needed - the AI decides what to track and when.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_whatsapp_section_end'] = [
      'id' => 'pn_customers_manager_whatsapp_section_end',
      'section' => 'end',
    ];

    // ── Instagram AI (nested subsection) ──
    $pn_customers_manager_options['pn_customers_manager_instagram_section_start'] = [
      'id' => 'pn_customers_manager_instagram_section_start',
      'section' => 'start',
      'label' => __('Instagram AI', 'pn-customers-manager'),
      'description' => __('Instagram Messenger API (Meta) integration to automatically receive and respond to DMs with AI.<br><br><strong>Prerequisites:</strong><br>1. Create a <a href="https://business.facebook.com/" target="_blank">Meta Business</a> account.<br>2. Create an app at <a href="https://developers.facebook.com/apps/" target="_blank">Meta for Developers</a> with Instagram product.<br>3. Configure the Instagram account in your Meta app.<br>4. The OpenAI API Key is shared with the WhatsApp AI section above - configure it there.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_instagram_access_token'] = [
      'id' => 'pn_customers_manager_instagram_access_token',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Instagram Access Token', 'pn-customers-manager'),
      'description' => __('<strong>How to get it:</strong><br>1. Go to <a href="https://developers.facebook.com/apps/" target="_blank">Meta for Developers</a> &gt; your app &gt; Instagram &gt; API Setup.<br>2. Generate an access token with <code>instagram_manage_messages</code> permission.<br><br><strong>Permanent token (recommended):</strong><br>Use a System User token from <a href="https://business.facebook.com/settings/" target="_blank">Meta Business Suite</a> with <code>instagram_manage_messages</code> permission.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_instagram_page_id'] = [
      'id' => 'pn_customers_manager_instagram_page_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Instagram Page ID', 'pn-customers-manager'),
      'description' => __('<strong>How to get it:</strong><br>1. Go to <a href="https://developers.facebook.com/apps/" target="_blank">Meta for Developers</a> &gt; your app &gt; Instagram &gt; API Setup.<br>2. Copy the Instagram-scoped Page ID (numeric ID) and paste it here.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_instagram_verify_token'] = [
      'id' => 'pn_customers_manager_instagram_verify_token',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Verify Token', 'pn-customers-manager'),
      'description' => __('<strong>How to configure it:</strong><br>1. Create any secret string (e.g.: <code>my_ig_token_2024</code>) and type it here.<br>2. Save the settings.<br>3. When configuring the webhook on Meta, use exactly the same string as the &laquo;Verify Token&raquo;.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_instagram_app_secret'] = [
      'id' => 'pn_customers_manager_instagram_app_secret',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('App Secret', 'pn-customers-manager'),
      'description' => __('<strong>Security:</strong> the App Secret of your Meta app (Meta for Developers &gt; your app &gt; Settings &gt; Basic; it may be the same as the WhatsApp one if both share an app). It is used to verify the <code>X-Hub-Signature-256</code> signature of incoming Instagram webhooks, so forged requests are rejected. <strong>Without an App Secret, incoming webhooks cannot be verified</strong> and are still accepted for now; signature verification will become mandatory in a future version, so please configure it. Leave blank to keep the current value.', 'pn-customers-manager'),
    ];

    $ig_webhook_url = rest_url('pn-cm/v1/instagram/webhook');
    $pn_customers_manager_options['pn_customers_manager_instagram_webhook_url'] = [
      'id' => 'pn_customers_manager_instagram_webhook_url',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'value' => $ig_webhook_url,
      'label' => __('Webhook URL', 'pn-customers-manager'),
      'description' => __('<strong>How to configure the webhook on Meta:</strong><br>1. Copy the URL shown above.<br>2. Go to <a href="https://developers.facebook.com/apps/" target="_blank">Meta for Developers</a> &gt; your app &gt; Instagram &gt; Webhooks.<br>3. Paste the URL in the &laquo;Callback URL&raquo; field.<br>4. In &laquo;Verify Token&raquo; type the same token you configured above.<br>5. Click &laquo;Verify and Save&raquo;.<br>6. Subscribe to the <code>messages</code> webhook field.', 'pn-customers-manager'),
      'disabled' => true,
    ];

    $pn_customers_manager_options['pn_customers_manager_instagram_test_ig_id'] = [
      'id' => 'pn_customers_manager_instagram_test_ig_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Test Instagram User ID', 'pn-customers-manager'),
      'description' => __('Instagram-scoped User ID (IGSID) to send the test message to. You can find it in the webhook payload when someone sends you a DM.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_instagram_test'] = [
      'id' => 'pn_customers_manager_instagram_test',
      'input' => 'html',
      'label' => __('Test Instagram send', 'pn-customers-manager'),
      'description' => __('Sends a test message to the IGSID above to verify that the Access Token and Page ID are correct. <strong>Save settings before testing.</strong>', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Instagram Test Btn" type="button" id="pn-cm-instagram-test-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Send test message', 'pn-customers-manager') . '" /><span id="pn-cm-instagram-test-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_instagram_test_receive'] = [
      'id' => 'pn_customers_manager_instagram_test_receive',
      'input' => 'html',
      'label' => __('Test message reception', 'pn-customers-manager'),
      'description' => __('Verifies that the webhook is correctly configured and your server can receive Instagram DMs.<br><strong>Instructions:</strong><br>1. Configure the <strong>Webhook URL</strong> and <strong>Verify Token</strong> in your Meta app.<br>2. Subscribe to the <strong>&laquo;messages&raquo;</strong> webhook field.<br>3. Click &laquo;Listen for messages&raquo;.<br>4. Send a DM to your Instagram account.<br>5. If everything is set up correctly, the message will appear here within seconds.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Instagram Receive Btn" type="button" id="pn-cm-instagram-receive-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Listen for messages', 'pn-customers-manager') . '" /><input aria-label="Instagram Receive Stop Btn" type="button" id="pn-cm-instagram-receive-stop-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Stop', 'pn-customers-manager') . '" style="display:none;margin-left:6px;" /><span id="pn-cm-instagram-receive-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_instagram_debug_log'] = [
      'id' => 'pn_customers_manager_instagram_debug_log',
      'class' => 'pn-customers-manager-input',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Enable debug log', 'pn-customers-manager'),
      'description' => __('When enabled, all Instagram AI activity is logged to <code>wp-content/uploads/pn-customers-manager-logs/instagram-ai.log</code>. Useful for debugging webhook and AI issues. <strong>Disable in production</strong> to avoid unnecessary disk usage.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_instagram_section_end'] = [
      'id' => 'pn_customers_manager_instagram_section_end',
      'section' => 'end',
    ];

    // ── Social Media APIs (nested subsection) ──
    $pn_customers_manager_options['pn_customers_manager_social_media_section_start'] = [
      'id' => 'pn_customers_manager_social_media_section_start',
      'section' => 'start',
      'label' => __('Social Media APIs', 'pn-customers-manager'),
      'description' => __('Configure social media API credentials to collect analytics data for the Projections dashboard (followers, engagement, impressions).<br><br>These APIs are used exclusively for reading public metrics from your own accounts.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_social_ig_token'] = [
      'id' => 'pn_customers_manager_social_ig_token',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Instagram Graph API Token', 'pn-customers-manager'),
      'description' => __('Long-lived token with <code>instagram_basic</code> and <code>instagram_manage_insights</code> permissions. Generate it from <a href="https://developers.facebook.com/apps/" target="_blank">Meta for Developers</a>.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_social_ig_account_id'] = [
      'id' => 'pn_customers_manager_social_ig_account_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Instagram Business Account ID', 'pn-customers-manager'),
      'description' => __('The numeric Instagram Business or Creator account ID. Found in the Graph API Explorer or your Meta app dashboard.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_social_fb_token'] = [
      'id' => 'pn_customers_manager_social_fb_token',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Facebook Page Access Token', 'pn-customers-manager'),
      'description' => __('A Page Access Token with <code>pages_read_engagement</code> and <code>read_insights</code> permissions.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_social_fb_page_id'] = [
      'id' => 'pn_customers_manager_social_fb_page_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Facebook Page ID', 'pn-customers-manager'),
      'description' => __('The numeric ID of your Facebook Page. Found in Page Settings > About.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_social_tw_bearer'] = [
      'id' => 'pn_customers_manager_social_tw_bearer',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Twitter/X Bearer Token', 'pn-customers-manager'),
      'description' => __('Bearer Token from your Twitter/X Developer App. Generate it at <a href="https://developer.twitter.com/en/portal/dashboard" target="_blank">developer.twitter.com</a>.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_social_tw_account_id'] = [
      'id' => 'pn_customers_manager_social_tw_account_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Twitter/X Account ID', 'pn-customers-manager'),
      'description' => __('The numeric user ID of your Twitter/X account. You can find it using the <a href="https://tweeterid.com/" target="_blank">TweeterID</a> tool.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_social_media_test'] = [
      'id' => 'pn_customers_manager_social_media_test',
      'input' => 'html',
      'label' => __('Test social media connections', 'pn-customers-manager'),
      'description' => __('Tests the connection to all configured social media APIs. <strong>Save settings before testing.</strong>', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Social Media Test Btn" type="button" id="pn-cm-social-media-test-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Test connections', 'pn-customers-manager') . '" /><span id="pn-cm-social-media-test-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_social_media_section_end'] = [
      'id' => 'pn_customers_manager_social_media_section_end',
      'section' => 'end',
    ];

    // ── Akismet (nested subsection) ──
    $akismet_active = class_exists('Akismet');
    $akismet_has_key = $akismet_active && method_exists('Akismet', 'get_api_key') && Akismet::get_api_key();
    $akismet_status_html = '';
    if (!$akismet_active) {
      $akismet_status_html = '<span style="color:#b32d2e;">' . esc_html__('Akismet plugin is not installed or not active.', 'pn-customers-manager') . '</span>';
    } elseif (!$akismet_has_key) {
      $akismet_status_html = '<span style="color:#b32d2e;">' . esc_html__('Akismet plugin is active, but no API key is configured.', 'pn-customers-manager') . '</span>';
    } else {
      $akismet_status_html = '<span style="color:#2e7d32;">' . esc_html__('Akismet plugin is active and configured.', 'pn-customers-manager') . '</span>';
    }

    $pn_customers_manager_options['pn_customers_manager_akismet_section_start'] = [
      'id' => 'pn_customers_manager_akismet_section_start',
      'section' => 'start',
      'label' => __('Akismet', 'pn-customers-manager'),
      'description' => __('Integration with the Akismet plugin to automatically detect bots and spam in the contact form.<br><br><strong>Prerequisites:</strong><br>1. Install and activate the <a href="https://wordpress.org/plugins/akismet/" target="_blank">Akismet Anti-Spam</a> plugin.<br>2. Sign up at <a href="https://akismet.com/" target="_blank">akismet.com</a> and configure the API key in Akismet settings.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_akismet_status'] = [
      'id' => 'pn_customers_manager_akismet_status',
      'input' => 'html',
      'label' => __('Akismet status', 'pn-customers-manager'),
      'description' => __('Current status of the Akismet integration on this site.', 'pn-customers-manager'),
      'html_content' => $akismet_status_html,
    ];

    $pn_customers_manager_options['pn_customers_manager_akismet_enabled'] = [
      'id' => 'pn_customers_manager_akismet_enabled',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'checkbox',
      'value' => 'on',
      'label' => __('Enable Akismet for contact form', 'pn-customers-manager'),
      'description' => __('When enabled, every contact form submission will be checked against the Akismet API. Suspected bots will still be stored but automatically flagged as spam and excluded from notification emails.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_akismet_discard'] = [
      'id' => 'pn_customers_manager_akismet_discard',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Discard obvious spam silently', 'pn-customers-manager'),
      'description' => __('If Akismet returns <code>discard</code> (highest spam confidence), reject the submission without saving it to the database. If this option is disabled, the message is still stored but marked as spam.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_akismet_section_end'] = [
      'id' => 'pn_customers_manager_akismet_section_end',
      'section' => 'end',
    ];

    // ── Go High Level (nested subsection) ──
    $pn_customers_manager_options['pn_customers_manager_ghl_section_start'] = [
      'id' => 'pn_customers_manager_ghl_section_start',
      'section' => 'start',
      'label' => __('Go High Level', 'pn-customers-manager'),
      'description' => __('Connect with Go High Level CRM to sync organizations and contacts bidirectionally.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_ghl_api_key'] = [
      'id' => 'pn_customers_manager_ghl_api_key',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('API Key', 'pn-customers-manager'),
      'description' => __('Enter your Go High Level Private Integration API Key. You can find it in GHL under Settings &gt; Business Profile &gt; Integrations, or create a Private Integration App in the Marketplace.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_ghl_location_id'] = [
      'id' => 'pn_customers_manager_ghl_location_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Location ID', 'pn-customers-manager'),
      'description' => __('Enter your GHL Location ID (also called Sub-Account ID). Required for all contact operations. Found in GHL under Settings &gt; Business Profile &gt; Overview, or in the URL when viewing a sub-account.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_ghl_test'] = [
      'id' => 'pn_customers_manager_ghl_test',
      'input' => 'html',
      'label' => __('Test GHL connection', 'pn-customers-manager'),
      'description' => __('Sends a test request to Go High Level to verify that the API Key and Location ID work correctly.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Ghl Test Btn" type="button" id="pn-cm-ghl-test-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Test connection', 'pn-customers-manager') . '" /><span id="pn-cm-ghl-test-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_ghl_sync_direction'] = [
      'id' => 'pn_customers_manager_ghl_sync_direction',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'select',
      'label' => __('Sync direction', 'pn-customers-manager'),
      'description' => __('Choose the sync direction between WordPress and Go High Level.', 'pn-customers-manager'),
      'options' => [
        'both' => __('Both directions', 'pn-customers-manager'),
        'push' => __('Push only (WP → GHL)', 'pn-customers-manager'),
        'pull' => __('Pull only (GHL → WP)', 'pn-customers-manager'),
      ],
      'default' => 'both',
    ];

    $pn_customers_manager_options['pn_customers_manager_ghl_push_all'] = [
      'id' => 'pn_customers_manager_ghl_push_all',
      'input' => 'html',
      'label' => __('Push all to GHL', 'pn-customers-manager'),
      'description' => __('Push all organizations and their contacts from WordPress to Go High Level. Existing GHL contacts will be updated, new ones will be created.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Ghl Push Btn" type="button" id="pn-cm-ghl-push-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Push all contacts', 'pn-customers-manager') . '" /><span id="pn-cm-ghl-push-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_ghl_pull_all'] = [
      'id' => 'pn_customers_manager_ghl_pull_all',
      'input' => 'html',
      'label' => __('Pull all from GHL', 'pn-customers-manager'),
      'description' => __('Pull all contacts from Go High Level into WordPress. Contacts with a company name will be created as organizations, others as WordPress users.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Ghl Pull Btn" type="button" id="pn-cm-ghl-pull-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Pull all contacts', 'pn-customers-manager') . '" /><span id="pn-cm-ghl-pull-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_ghl_funnel_sync'] = [
      'id' => 'pn_customers_manager_ghl_funnel_sync',
      'class' => 'pn-customers-manager-checkbox',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Sync funnel status', 'pn-customers-manager'),
      'description' => __('Sync funnel status with GHL opportunities. When an opportunity stage changes in GHL, the local funnel status updates. When funnel status changes locally, the GHL opportunity stage updates.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_ghl_wa_sync'] = [
      'id' => 'pn_customers_manager_ghl_wa_sync',
      'class' => 'pn-customers-manager-checkbox',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Sync WhatsApp conversations to GHL', 'pn-customers-manager'),
      'description' => __('Sync WhatsApp messages to the GHL Conversations tab (inbound + outbound) instead of creating notes. Requires a Conversation Provider ID. Works regardless of sync direction setting.', 'pn-customers-manager'),
      'parent' => 'this',
    ];

    $pn_customers_manager_options['pn_customers_manager_ghl_conversation_provider_id'] = [
      'id' => 'pn_customers_manager_ghl_conversation_provider_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Conversation Provider ID', 'pn-customers-manager'),
      'description' => __('Required for conversation sync. Go to marketplace.gohighlevel.com, open your App, create a Conversation Provider, and copy the generated ID.', 'pn-customers-manager'),
      'parent' => 'pn_customers_manager_ghl_wa_sync',
      'parent_option' => 'on',
    ];

    $pn_customers_manager_options['pn_customers_manager_ghl_webhook_secret'] = [
      'id' => 'pn_customers_manager_ghl_webhook_secret',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Webhook Secret', 'pn-customers-manager'),
      'description' => __('Required secret token to validate incoming GHL webhook requests. The webhook must include this token as an X-Webhook-Secret header or ?token= parameter. If empty, incoming webhooks are rejected.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_ghl_section_end'] = [
      'id' => 'pn_customers_manager_ghl_section_end',
      'section' => 'end',
    ];

    // ── Zoho CRM (nested subsection) ──
    $pn_customers_manager_options['pn_customers_manager_zoho_section_start'] = [
      'id' => 'pn_customers_manager_zoho_section_start',
      'section' => 'start',
      'label' => __('Zoho CRM', 'pn-customers-manager'),
      'description' => __('Connect with Zoho CRM to sync organizations and contacts bidirectionally using OAuth 2.0.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_zoho_client_id'] = [
      'id' => 'pn_customers_manager_zoho_client_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Client ID', 'pn-customers-manager'),
      'description' => __('Enter your Zoho API Client ID. Create a Server-based Application in the Zoho API Console at api-console.zoho.com.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_zoho_client_secret'] = [
      'id' => 'pn_customers_manager_zoho_client_secret',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Client Secret', 'pn-customers-manager'),
      'description' => __('Enter your Zoho API Client Secret.', 'pn-customers-manager'),
    ];

    // Connect / Disconnect button.
    $zoho_connected = class_exists( 'PN_CUSTOMERS_MANAGER_Zoho' ) && PN_CUSTOMERS_MANAGER_Zoho::is_connected();
    if ( $zoho_connected ) {
      $zoho_btn_html = '<span style="color:#00a32a;font-weight:500">' . esc_html__('Connected', 'pn-customers-manager') . ' &#10003;</span>'
        . ' <input aria-label="Zoho Disconnect Btn" type="button" id="pn-cm-zoho-disconnect-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Disconnect', 'pn-customers-manager') . '" style="margin-left:10px" />';
    } else {
      $zoho_oauth_url = class_exists( 'PN_CUSTOMERS_MANAGER_Zoho' ) ? PN_CUSTOMERS_MANAGER_Zoho::get_oauth_url() : '#';
      $zoho_btn_html = '<a href="' . esc_url( $zoho_oauth_url ) . '" class="pn-customers-manager-btn pn-customers-manager-btn-mini">' . esc_html__('Connect Zoho', 'pn-customers-manager') . '</a>';
    }

    $pn_customers_manager_options['pn_customers_manager_zoho_connect'] = [
      'id' => 'pn_customers_manager_zoho_connect',
      'input' => 'html',
      'label' => __('Connection', 'pn-customers-manager'),
      'description' => __('Authorize the plugin to access your Zoho CRM account.', 'pn-customers-manager'),
      'html_content' => $zoho_btn_html,
    ];

    $pn_customers_manager_options['pn_customers_manager_zoho_sync_direction'] = [
      'id' => 'pn_customers_manager_zoho_sync_direction',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'select',
      'label' => __('Sync direction', 'pn-customers-manager'),
      'description' => __('Choose the sync direction between WordPress and Zoho CRM.', 'pn-customers-manager'),
      'options' => [
        'both' => __('Both directions', 'pn-customers-manager'),
        'push' => __('Push only (WP → Zoho)', 'pn-customers-manager'),
        'pull' => __('Pull only (Zoho → WP)', 'pn-customers-manager'),
      ],
      'default' => 'both',
    ];

    $pn_customers_manager_options['pn_customers_manager_zoho_test'] = [
      'id' => 'pn_customers_manager_zoho_test',
      'input' => 'html',
      'label' => __('Test Zoho connection', 'pn-customers-manager'),
      'description' => __('Sends a test request to Zoho CRM to verify the connection.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Zoho Test Btn" type="button" id="pn-cm-zoho-test-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Test connection', 'pn-customers-manager') . '" /><span id="pn-cm-zoho-test-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_zoho_push_all'] = [
      'id' => 'pn_customers_manager_zoho_push_all',
      'input' => 'html',
      'label' => __('Push all to Zoho', 'pn-customers-manager'),
      'description' => __('Push all organizations and their contacts from WordPress to Zoho CRM.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Zoho Push Btn" type="button" id="pn-cm-zoho-push-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Push all contacts', 'pn-customers-manager') . '" /><span id="pn-cm-zoho-push-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_zoho_pull_all'] = [
      'id' => 'pn_customers_manager_zoho_pull_all',
      'input' => 'html',
      'label' => __('Pull all from Zoho', 'pn-customers-manager'),
      'description' => __('Pull all contacts from Zoho CRM into WordPress.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Zoho Pull Btn" type="button" id="pn-cm-zoho-pull-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Pull all contacts', 'pn-customers-manager') . '" /><span id="pn-cm-zoho-pull-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_zoho_funnel_sync'] = [
      'id' => 'pn_customers_manager_zoho_funnel_sync',
      'class' => 'pn-customers-manager-checkbox',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Sync funnel status', 'pn-customers-manager'),
      'description' => __('Sync funnel status with Zoho deals. When a deal stage changes in Zoho, the local funnel status updates. When funnel status changes locally, the Zoho deal stage updates.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_zoho_webhook_secret'] = [
      'id' => 'pn_customers_manager_zoho_webhook_secret',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Webhook Secret', 'pn-customers-manager'),
      'description' => __('Required secret token to validate incoming Zoho webhook requests. The webhook must include this token as an X-Webhook-Secret header or ?token= parameter. If empty, incoming webhooks are rejected.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_zoho_section_end'] = [
      'id' => 'pn_customers_manager_zoho_section_end',
      'section' => 'end',
    ];

    // ── Gmail (nested subsection) ──
    $pn_customers_manager_options['pn_customers_manager_gmail_section_start'] = [
      'id' => 'pn_customers_manager_gmail_section_start',
      'section' => 'start',
      'label' => __('Gmail', 'pn-customers-manager'),
      'description' => __('Connect with Gmail to load email conversations with your clients into the CRM.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_gmail_client_id'] = [
      'id' => 'pn_customers_manager_gmail_client_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Client ID', 'pn-customers-manager'),
      'description' => __('Enter your Google OAuth Client ID. Create a Web Application in the Google Cloud Console under APIs & Services > Credentials.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_gmail_client_secret'] = [
      'id' => 'pn_customers_manager_gmail_client_secret',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Client Secret', 'pn-customers-manager'),
      'description' => __('Enter your Google OAuth Client Secret.', 'pn-customers-manager'),
    ];

    // Connect / Disconnect button for Gmail.
    $gmail_connected = class_exists( 'PN_CUSTOMERS_MANAGER_Connector_Gmail' ) && PN_CUSTOMERS_MANAGER_Connector_Gmail::is_configured();
    if ( $gmail_connected ) {
      $gmail_btn_html = '<span style="color:#00a32a;font-weight:500">' . esc_html__('Connected', 'pn-customers-manager') . ' &#10003;</span>'
        . ' <input aria-label="Gmail Disconnect Btn" type="button" id="pn-cm-gmail-disconnect-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Disconnect', 'pn-customers-manager') . '" style="margin-left:10px" />';
    } else {
      $gmail_oauth_url = class_exists( 'PN_CUSTOMERS_MANAGER_Connector_Gmail' ) ? PN_CUSTOMERS_MANAGER_Connector_Gmail::get_oauth_url() : '#';
      $gmail_btn_html = '<a href="' . esc_url( $gmail_oauth_url ) . '" class="pn-customers-manager-btn pn-customers-manager-btn-mini">' . esc_html__('Connect Gmail', 'pn-customers-manager') . '</a>';
    }

    $pn_customers_manager_options['pn_customers_manager_gmail_connect'] = [
      'id' => 'pn_customers_manager_gmail_connect',
      'input' => 'html',
      'label' => __('Connection', 'pn-customers-manager'),
      'description' => __('Authorize the plugin to access your Gmail account (read-only).', 'pn-customers-manager'),
      'html_content' => $gmail_btn_html,
    ];

    $pn_customers_manager_options['pn_customers_manager_gmail_test'] = [
      'id' => 'pn_customers_manager_gmail_test',
      'input' => 'html',
      'label' => __('Test Gmail connection', 'pn-customers-manager'),
      'description' => __('Sends a test request to Gmail to verify the connection.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Gmail Test Btn" type="button" id="pn-cm-gmail-test-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Test connection', 'pn-customers-manager') . '" /><span id="pn-cm-gmail-test-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_gmail_section_end'] = [
      'id' => 'pn_customers_manager_gmail_section_end',
      'section' => 'end',
    ];

    // ── Outlook (nested subsection) ──
    $pn_customers_manager_options['pn_customers_manager_outlook_section_start'] = [
      'id' => 'pn_customers_manager_outlook_section_start',
      'section' => 'start',
      'label' => __('Outlook', 'pn-customers-manager'),
      'description' => __('Connect with Outlook/Microsoft 365 to load email conversations with your clients into the CRM.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_outlook_client_id'] = [
      'id' => 'pn_customers_manager_outlook_client_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Application (client) ID', 'pn-customers-manager'),
      'description' => __('Enter your Azure AD Application (client) ID. Register an app in the Azure Portal under App registrations.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_outlook_client_secret'] = [
      'id' => 'pn_customers_manager_outlook_client_secret',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Client Secret', 'pn-customers-manager'),
      'description' => __('Enter your Azure AD Client Secret.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_outlook_tenant_id'] = [
      'id' => 'pn_customers_manager_outlook_tenant_id',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'text',
      'label' => __('Tenant ID', 'pn-customers-manager'),
      'description' => __('Azure AD Tenant ID. Use "common" for multi-tenant, or your specific tenant ID for single-tenant apps. Default: common.', 'pn-customers-manager'),
      'default' => 'common',
    ];

    // Connect / Disconnect button for Outlook.
    $outlook_connected = class_exists( 'PN_CUSTOMERS_MANAGER_Connector_Outlook' ) && PN_CUSTOMERS_MANAGER_Connector_Outlook::is_configured();
    if ( $outlook_connected ) {
      $outlook_btn_html = '<span style="color:#00a32a;font-weight:500">' . esc_html__('Connected', 'pn-customers-manager') . ' &#10003;</span>'
        . ' <input aria-label="Outlook Disconnect Btn" type="button" id="pn-cm-outlook-disconnect-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Disconnect', 'pn-customers-manager') . '" style="margin-left:10px" />';
    } else {
      $outlook_oauth_url = class_exists( 'PN_CUSTOMERS_MANAGER_Connector_Outlook' ) ? PN_CUSTOMERS_MANAGER_Connector_Outlook::get_oauth_url() : '#';
      $outlook_btn_html = '<a href="' . esc_url( $outlook_oauth_url ) . '" class="pn-customers-manager-btn pn-customers-manager-btn-mini">' . esc_html__('Connect Outlook', 'pn-customers-manager') . '</a>';
    }

    $pn_customers_manager_options['pn_customers_manager_outlook_connect'] = [
      'id' => 'pn_customers_manager_outlook_connect',
      'input' => 'html',
      'label' => __('Connection', 'pn-customers-manager'),
      'description' => __('Authorize the plugin to access your Outlook mailbox (read-only).', 'pn-customers-manager'),
      'html_content' => $outlook_btn_html,
    ];

    $pn_customers_manager_options['pn_customers_manager_outlook_test'] = [
      'id' => 'pn_customers_manager_outlook_test',
      'input' => 'html',
      'label' => __('Test Outlook connection', 'pn-customers-manager'),
      'description' => __('Sends a test request to Microsoft Graph to verify the connection.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Outlook Test Btn" type="button" id="pn-cm-outlook-test-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Test connection', 'pn-customers-manager') . '" /><span id="pn-cm-outlook-test-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_outlook_section_end'] = [
      'id' => 'pn_customers_manager_outlook_section_end',
      'section' => 'end',
    ];

    // ── Telegram (nested subsection) ──
    $pn_customers_manager_options['pn_customers_manager_telegram_section_start'] = [
      'id' => 'pn_customers_manager_telegram_section_start',
      'section' => 'start',
      'label' => __('Telegram', 'pn-customers-manager'),
      'description' => __('Connect a Telegram Bot to receive and display Telegram conversations in the CRM. Messages are stored when users message your bot.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_telegram_bot_token'] = [
      'id' => 'pn_customers_manager_telegram_bot_token',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Bot Token', 'pn-customers-manager'),
      'description' => __('Enter your Telegram Bot Token. Create a bot using @BotFather on Telegram to get the token.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_telegram_test'] = [
      'id' => 'pn_customers_manager_telegram_test',
      'input' => 'html',
      'label' => __('Test Telegram connection', 'pn-customers-manager'),
      'description' => __('Sends a test request to the Telegram Bot API to verify the token.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Telegram Test Btn" type="button" id="pn-cm-telegram-test-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Test connection', 'pn-customers-manager') . '" /><span id="pn-cm-telegram-test-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_telegram_webhook_url'] = [
      'id' => 'pn_customers_manager_telegram_webhook_url',
      'input' => 'html',
      'label' => __('Webhook URL', 'pn-customers-manager'),
      'description' => __('Use the button below to register this URL as the Telegram Bot webhook. Registration sends a random secret token to Telegram, and incoming updates without that secret are rejected. Webhooks registered manually without a secret keep working for now, but verification will become mandatory in a future version. <strong>Save settings before registering.</strong>', 'pn-customers-manager'),
      'html_content' => '<code>' . esc_html( rest_url( 'pn-cm/v1/telegram-webhook' ) ) . '</code>'
        . '<div style="margin-top:8px"><input aria-label="Telegram Register Webhook Btn" type="button" id="pn-cm-telegram-register-webhook-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Register webhook (with secret token)', 'pn-customers-manager') . '" /><span id="pn-cm-telegram-register-webhook-result" class="pn-customers-manager-ml-10"></span></div>',
    ];

    $pn_customers_manager_options['pn_customers_manager_telegram_section_end'] = [
      'id' => 'pn_customers_manager_telegram_section_end',
      'section' => 'end',
    ];

    // ── Slack (nested subsection) ──
    $pn_customers_manager_options['pn_customers_manager_slack_section_start'] = [
      'id' => 'pn_customers_manager_slack_section_start',
      'section' => 'start',
      'label' => __('Slack', 'pn-customers-manager'),
      'description' => __('Connect a Slack Bot to fetch direct message conversations with clients from your Slack workspace.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_slack_bot_token'] = [
      'id' => 'pn_customers_manager_slack_bot_token',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'password',
      'label' => __('Bot User OAuth Token', 'pn-customers-manager'),
      'description' => __('Enter your Slack Bot User OAuth Token (xoxb-...). Create a Slack App, add the users:read.email, im:history, and im:read scopes, and install it to your workspace.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_slack_test'] = [
      'id' => 'pn_customers_manager_slack_test',
      'input' => 'html',
      'label' => __('Test Slack connection', 'pn-customers-manager'),
      'description' => __('Sends a test request to the Slack API to verify the bot token.', 'pn-customers-manager'),
      'html_content' => '<input aria-label="Slack Test Btn" type="button" id="pn-cm-slack-test-btn" class="pn-customers-manager-btn pn-customers-manager-btn-mini" value="' . esc_attr__('Test connection', 'pn-customers-manager') . '" /><span id="pn-cm-slack-test-result" class="pn-customers-manager-ml-10"></span>',
    ];

    $pn_customers_manager_options['pn_customers_manager_slack_section_end'] = [
      'id' => 'pn_customers_manager_slack_section_end',
      'section' => 'end',
    ];

    $pn_customers_manager_options['pn_customers_manager_api_parent_section_end'] = [
      'id' => 'pn_customers_manager_api_parent_section_end',
      'section' => 'end',
    ];

    // ── CPT FIELDS PARENT SECTION ──────────────────────────────────
    $pn_customers_manager_options['pn_customers_manager_cpt_fields_parent_section_start'] = [
      'id' => 'pn_customers_manager_cpt_fields_parent_section_start',
      'section' => 'start',
      'label' => __('CPT Fields', 'pn-customers-manager'),
      'description' => __('Choose which fields are visible on each custom post type edit screen.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_cpt_fields_config'] = [
      'id' => 'pn_customers_manager_cpt_fields_config',
      'label' => '',
      'input' => 'html',
      'html_content' => self::pn_customers_manager_render_cpt_fields_editor(),
    ];

    // Whitelist-only entry: the actual hidden input is rendered inside the CPT
    // fields editor above; this key must exist in the options array so it passes
    // the allowed-options check on save, but must NOT render a second input.
    $pn_customers_manager_options['pn_customers_manager_funnel_states_config'] = [
      'id' => 'pn_customers_manager_funnel_states_config',
      'input' => 'html',
      'html_content' => '',
      'skip_save' => true,
    ];

    $pn_customers_manager_options['pn_customers_manager_cpt_fields_parent_section_end'] = [
      'id' => 'pn_customers_manager_cpt_fields_parent_section_end',
      'section' => 'end',
    ];

    // ── SYSTEM PARENT SECTION ────────────────────────────────────────
    $pn_customers_manager_options['pn_customers_manager_system_parent_section_start'] = [
      'id' => 'pn_customers_manager_system_parent_section_start',
      'section' => 'start',
      'label' => __('System', 'pn-customers-manager'),
      'description' => __('General plugin settings, slugs, and user roles.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_show_tutorial'] = [
      'id' => 'pn_customers_manager_show_tutorial',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Show tutorial on settings page load', 'pn-customers-manager'),
      'description' => __('Show the interactive onboarding tutorial when loading the plugin settings page. You can replay it any time with the Replay tutorial button in the settings footer.', 'pn-customers-manager'),
      'default' => 'on',
    ];

    $pn_customers_manager_options['pn_customers_manager_show_banner'] = [
      'id' => 'pn_customers_manager_show_banner',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Show settings banner image', 'pn-customers-manager'),
      'description' => __('Show the banner image at the top of the settings page.', 'pn-customers-manager'),
      'default' => 'on',
    ];

    // ── CPT Slugs subsection ──
    $pn_customers_manager_options['pn_customers_manager_slugs_subsection_start'] = [
      'id' => 'pn_customers_manager_slugs_subsection_start',
      'section' => 'start',
      'label' => __('CPT Slugs', 'pn-customers-manager'),
      'description' => __('Configure the URL slugs for the custom post types registered by this plugin.', 'pn-customers-manager'),
    ];

    foreach (PN_CUSTOMERS_MANAGER_CPTS as $pn_customers_manager_cpt_key => $pn_customers_manager_cpt_value) {
      $pn_customers_manager_options['pn_customers_manager_' . $pn_customers_manager_cpt_key . '_slug'] = [
        'id' => 'pn_customers_manager_' . $pn_customers_manager_cpt_key . '_slug',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => sprintf(
          /* translators: %s: Post type name */
          __('%s slug', 'pn-customers-manager'),
          $pn_customers_manager_cpt_value
        ),
        'placeholder' => sprintf(
          /* translators: %s: Post type name */
          __('%s slug', 'pn-customers-manager'),
          $pn_customers_manager_cpt_value
        ),
        'description' => sprintf(
          /* translators: %1$s: Post type name */
          __('This option sets the slug of the %1$s archive page, and the %1$s pages. By default they will be:', 'pn-customers-manager'),
          $pn_customers_manager_cpt_value
        ) . '<br><a href="' . esc_url(home_url('/' . $pn_customers_manager_cpt_key . '-slug')) . '" target="_blank">' . esc_url(home_url('/' . $pn_customers_manager_cpt_key . '-slug')) . '</a><br>' . esc_url(home_url('/' . $pn_customers_manager_cpt_key . '-slug/' . $pn_customers_manager_cpt_key)),
      ];
    }

    $pn_customers_manager_options['pn_customers_manager_slugs_subsection_end'] = [
      'id' => 'pn_customers_manager_slugs_subsection_end',
      'section' => 'end',
    ];

    // ── General Settings ──
    // ── Client Stages (visual config editor) ──
    $pn_customers_manager_options['pn_customers_manager_client_stages_config'] = [
      'id' => 'pn_customers_manager_client_stages_config',
      'label' => '',
      'input' => 'html',
      'html_content' => self::pn_customers_manager_render_client_stages_editor(),
    ];

    // Default client stage dropdown - populated dynamically from funnel states / client stages.
    $pn_cm_stage_choices = [];
    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
      foreach ( PN_CUSTOMERS_MANAGER_Clients::get_stages_config() as $sc ) {
        $pn_cm_stage_choices[ $sc['name'] ] = $sc['name'];
      }
    }
    if ( empty( $pn_cm_stage_choices ) ) {
      $pn_cm_stage_choices = [ 'New' => 'New' ];
    }

    $pn_customers_manager_options['pn_customers_manager_default_client_stage'] = [
      'id'          => 'pn_customers_manager_default_client_stage',
      'class'       => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input'       => 'select',
      'options'     => $pn_cm_stage_choices,
      'label'       => __( 'Default stage for new contacts', 'pn-customers-manager' ),
      'description' => __( 'The stage automatically assigned to new contacts when they are created (manual, GHL sync, Zoho sync, WhatsApp, etc.).', 'pn-customers-manager' ),
    ];

    $pn_customers_manager_options['pn_customers_manager_allow_crm_indexing'] = [
      'id' => 'pn_customers_manager_allow_crm_indexing',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Allow search engine indexing on CRM pages', 'pn-customers-manager'),
      'description' => __('By default, CRM management pages include a noindex tag to prevent search engines from indexing them. Enable this option to remove those tags and allow indexing.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_activity_log_retention'] = [
      'id' => 'pn_customers_manager_activity_log_retention',
      'class' => 'pn-customers-manager-input',
      'input' => 'input',
      'type' => 'number',
      'label' => __('Activity log retention (days)', 'pn-customers-manager'),
      'description' => __('Number of days to keep activity log entries. Older entries are automatically deleted daily. Set to 0 to disable pruning. Default: 90.', 'pn-customers-manager'),
      'default' => '90',
      'min' => '0',
      'step' => '1',
    ];

    $pn_customers_manager_options['pn_customers_manager_ai_vision_debug'] = [
      'id' => 'pn_customers_manager_ai_vision_debug',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Enable AI Invoice Vision debug log', 'pn-customers-manager'),
      'description' => __('When enabled, the AI invoice recognition process writes a detailed log file at <code>wp-content/uploads/pn-cm-invoice-files/ai-vision-debug.log</code>. Includes: AI provider/model, file details, API request/response, token usage, parsed data, organization resolution, and items saved. Disable when not debugging.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_options_remove'] = [
      'id' => 'pn_customers_manager_options_remove',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type' => 'checkbox',
      'label' => __('Remove plugin options on deactivation', 'pn-customers-manager'),
      'description' => __('If you activate this option the plugin will remove all options on deactivation. Please, be careful. This process cannot be undone.', 'pn-customers-manager'),
    ];

    // User Roles subsection (inside System)
    $pn_customers_manager_options['pn_customers_manager_roles_subsection_start'] = [
      'id' => 'pn_customers_manager_roles_subsection_start',
      'section' => 'start',
      'label' => __('User Roles', 'pn-customers-manager'),
      'description' => __('Manage plugin user roles. You can assign or remove roles from registered users.', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_role_selector_manager'] = [
      'id' => 'pn_customers_manager_role_selector_manager',
      'input' => 'user_role_selector',
      'label' => __('PN Customers Manager', 'pn-customers-manager'),
      'role' => 'pn_customers_manager_role_manager',
      'role_label' => __('PN Customers Manager', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_role_selector_client'] = [
      'id' => 'pn_customers_manager_role_selector_client',
      'input' => 'user_role_selector',
      'label' => __('Client - PN', 'pn-customers-manager'),
      'role' => 'pn_customers_manager_role_client',
      'role_label' => __('Client - PN', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_role_selector_commercial'] = [
      'id' => 'pn_customers_manager_role_selector_commercial',
      'input' => 'user_role_selector',
      'label' => __('Commercial Agent - PN', 'pn-customers-manager'),
      'role' => 'pn_customers_manager_role_commercial',
      'role_label' => __('Commercial Agent - PN', 'pn-customers-manager'),
    ];

    $pn_customers_manager_options['pn_customers_manager_roles_subsection_end'] = [
      'id' => 'pn_customers_manager_roles_subsection_end',
      'section' => 'end',
    ];

    // End of System parent section
    // Seasonal decorations (shared component): master switch and per-period modes.
    $pn_customers_manager_options = array_merge($pn_customers_manager_options, PN_CUSTOMERS_MANAGER_Seasonal::settings_fields());

    $pn_customers_manager_options['pn_customers_manager_system_parent_section_end'] = [
      'id' => 'pn_customers_manager_system_parent_section_end',
      'section' => 'end',
    ];

    $pn_customers_manager_options['pn_customers_manager_nonce'] = [
      'id' => 'pn_customers_manager_nonce',
      'input' => 'input',
      'type' => 'nonce',
    ];

    // Display order: Company Information first, then Pages. The options
    // array is keyed by option name and every field is saved, exported and
    // imported by key, so reordering only changes what is shown first.
    $pn_cm_pages_keys = [
      'pn_customers_manager_pages_section_start',
      'pn_customers_manager_commercial_crm_page',
      'pn_customers_manager_page_budget_list',
      'pn_customers_manager_page_invoice_list',
      'pn_customers_manager_marketing_offer_page',
      'pn_customers_manager_marketing_sales_presentation_page',
      'pn_customers_manager_social_media_page',
      'pn_customers_manager_page_clients',
      'pn_customers_manager_pages_section_end',
    ];
    $pn_cm_pages_options = [];
    foreach ($pn_cm_pages_keys as $pn_cm_pages_key) {
      if (isset($pn_customers_manager_options[$pn_cm_pages_key])) {
        $pn_cm_pages_options[$pn_cm_pages_key] = $pn_customers_manager_options[$pn_cm_pages_key];
        unset($pn_customers_manager_options[$pn_cm_pages_key]);
      }
    }
    if (!empty($pn_cm_pages_options) && isset($pn_customers_manager_options['pn_customers_manager_company_info_parent_section_end'])) {
      $pn_cm_reordered = [];
      foreach ($pn_customers_manager_options as $pn_cm_key => $pn_cm_value) {
        $pn_cm_reordered[$pn_cm_key] = $pn_cm_value;
        if ($pn_cm_key === 'pn_customers_manager_company_info_parent_section_end') {
          $pn_cm_reordered = array_merge($pn_cm_reordered, $pn_cm_pages_options);
        }
      }
      $pn_customers_manager_options = $pn_cm_reordered;
    } elseif (!empty($pn_cm_pages_options)) {
      $pn_customers_manager_options = array_merge($pn_cm_pages_options, $pn_customers_manager_options);
    }

    return $pn_customers_manager_options;
  }

  /**
   * Returns the registry of toggleable fields per CPT.
   *
   * @return array
   */
  public static function pn_customers_manager_get_cpt_fields_registry() {
    return [
      'pn_cm_organization' => [
        'label' => __('Organizations', 'pn-customers-manager'),
        'groups' => [
          __('Basic organization data', 'pn-customers-manager') => [
            'pn_cm_organization_contacts_block' => __('Linked contacts', 'pn-customers-manager'),
            'pn_cm_organization_legal_name' => __('Legal name', 'pn-customers-manager'),
            'pn_cm_organization_traof_name' => __('Trade name', 'pn-customers-manager'),
            'pn_cm_organization_segment' => __('Segment', 'pn-customers-manager'),
            'pn_cm_organization_industry' => __('Industry', 'pn-customers-manager'),
            'pn_cm_organization_team_size' => __('Team size', 'pn-customers-manager'),
            'pn_cm_organization_annual_revenue' => __('Annual revenue', 'pn-customers-manager'),
            'pn_cm_organization_phone' => __('Primary phone', 'pn-customers-manager'),
            'pn_cm_organization_email' => __('Primary email', 'pn-customers-manager'),
            'pn_cm_organization_website' => __('Website', 'pn-customers-manager'),
            'pn_cm_organization_linkedin' => __('LinkedIn profile', 'pn-customers-manager'),
            'pn_cm_organization_country' => __('Country', 'pn-customers-manager'),
            'pn_cm_organization_region' => __('Region / State', 'pn-customers-manager'),
            'pn_cm_organization_city' => __('City', 'pn-customers-manager'),
            'pn_cm_organization_address' => __('Address', 'pn-customers-manager'),
            'pn_cm_organization_postal_code' => __('Postal code', 'pn-customers-manager'),
          ],
          __('Legal & Corporate', 'pn-customers-manager') => [
            'pn_cm_organization_cif' => __('CIF / NIF', 'pn-customers-manager'),
            'pn_cm_organization_vies' => __('VIES (EU VAT number)', 'pn-customers-manager'),
            'pn_cm_organization_registered_office' => __('Registered office', 'pn-customers-manager'),
            'pn_cm_organization_cnae' => __('CNAE (primary activity)', 'pn-customers-manager'),
            'pn_cm_organization_corporate_purpose' => __('Corporate purpose', 'pn-customers-manager'),
          ],
          __('Advanced CRM fields', 'pn-customers-manager') => [
            'pn_cm_organization_fiscal_id' => __('Tax ID (VAT / EIN)', 'pn-customers-manager'),
            'pn_cm_organization_lead_source' => __('Lead source', 'pn-customers-manager'),
            'pn_cm_organization_lifecycle_stage' => __('Lifecycle stage', 'pn-customers-manager'),
            'pn_cm_organization_pipeline_stage' => __('Pipeline stage', 'pn-customers-manager'),
            'pn_cm_organization_priority' => __('Commercial priority', 'pn-customers-manager'),
            'pn_cm_organization_health' => __('Account health', 'pn-customers-manager'),
            'pn_cm_organization_lead_score' => __('Lead score', 'pn-customers-manager'),
            'pn_cm_organization_owner' => __('Primary owner', 'pn-customers-manager'),
            'pn_cm_organization_collaborators' => __('Assigned collaborators', 'pn-customers-manager'),
            'pn_cm_organization_last_contact_date' => __('Last contact', 'pn-customers-manager'),
            'pn_cm_organization_last_contact_channel' => __('Last contact channel', 'pn-customers-manager'),
            'pn_cm_organization_next_action' => __('Next agreed step', 'pn-customers-manager'),
            'pn_cm_organization_billing_email' => __('Billing email', 'pn-customers-manager'),
            'pn_cm_organization_billing_phone' => __('Billing phone', 'pn-customers-manager'),
            'pn_cm_organization_billing_address' => __('Billing address', 'pn-customers-manager'),
            'pn_cm_organization_tags' => __('Tags', 'pn-customers-manager'),
            'pn_cm_organization_notes' => __('Internal notes', 'pn-customers-manager'),
          ],
          __('Commercial funnel', 'pn-customers-manager') => [
            'pn_cm_organization_funnel_id' => __('Assigned funnel', 'pn-customers-manager'),
            'pn_cm_organization_funnel_stage' => __('Current stage', 'pn-customers-manager'),
            'pn_cm_organization_funnel_status' => __('Funnel status', 'pn-customers-manager'),
          ],
        ],
      ],
      'pn_cm_budget' => [
        'label' => __('Budgets', 'pn-customers-manager'),
        'groups' => [
          __('Budget details', 'pn-customers-manager') => [
            'pn_cm_budget_organization_id' => __('Organization', 'pn-customers-manager'),
            'pn_cm_budget_date' => __('Date', 'pn-customers-manager'),
            'pn_cm_budget_valid_until' => __('Valid until', 'pn-customers-manager'),
            'pn_cm_budget_status' => __('Status', 'pn-customers-manager'),
            'pn_cm_budget_tax_rate' => __('Tax rate', 'pn-customers-manager'),
            'pn_cm_budget_discount_rate' => __('Discount rate', 'pn-customers-manager'),
          ],
          __('Notes', 'pn-customers-manager') => [
            'pn_cm_budget_notes' => __('Internal notes', 'pn-customers-manager'),
            'pn_cm_budget_client_notes' => __('Client notes', 'pn-customers-manager'),
            'pn_cm_budget_conditions' => __('Terms and conditions', 'pn-customers-manager'),
            'pn_cm_budget_others' => __('Additional information', 'pn-customers-manager'),
          ],
          __('Footer image', 'pn-customers-manager') => [
            'pn_cm_budget_footer_image' => __('Footer image', 'pn-customers-manager'),
          ],
        ],
      ],
      'pn_cm_invoice' => [
        'label' => __('Invoices', 'pn-customers-manager'),
        'groups' => [
          __('Invoice details', 'pn-customers-manager') => [
            'pn_cm_invoice_type' => __('Type', 'pn-customers-manager'),
            'pn_cm_invoice_organization_id' => __('Organization', 'pn-customers-manager'),
            'pn_cm_invoice_supplier_number' => __('Supplier invoice number', 'pn-customers-manager'),
            'pn_cm_invoice_category' => __('Category', 'pn-customers-manager'),
            'pn_cm_invoice_payment_method' => __('Payment method', 'pn-customers-manager'),
            'pn_cm_invoice_date' => __('Date', 'pn-customers-manager'),
            'pn_cm_invoice_due_date' => __('Due date', 'pn-customers-manager'),
            'pn_cm_invoice_status' => __('Status', 'pn-customers-manager'),
            'pn_cm_invoice_tax_rate' => __('Tax rate', 'pn-customers-manager'),
            'pn_cm_invoice_discount_rate' => __('Discount rate', 'pn-customers-manager'),
            'pn_cm_invoice_irpf_rate' => __('IRPF withholding rate', 'pn-customers-manager'),
            'pn_cm_invoice_expense_subtotal' => __('Subtotal (expense)', 'pn-customers-manager'),
          ],
          __('Notes', 'pn-customers-manager') => [
            'pn_cm_invoice_notes' => __('Internal notes', 'pn-customers-manager'),
            'pn_cm_invoice_client_notes' => __('Client notes', 'pn-customers-manager'),
            'pn_cm_invoice_conditions' => __('Terms and conditions', 'pn-customers-manager'),
          ],
          __('Recurring invoice', 'pn-customers-manager') => [
            'pn_cm_invoice_recurring' => __('Enable annual recurring billing', 'pn-customers-manager'),
          ],
          __('Footer image', 'pn-customers-manager') => [
            'pn_cm_invoice_footer_image' => __('Footer image', 'pn-customers-manager'),
          ],
        ],
      ],
      'pn_cm_funnel' => [
        'label' => __('Funnels', 'pn-customers-manager'),
        'groups' => [
          __('Funnel details', 'pn-customers-manager') => [
            'pn_cm_funnel_date' => __('Funnel date', 'pn-customers-manager'),
            'pn_cm_funnel_time' => __('Funnel time', 'pn-customers-manager'),
            'pn_cm_funnel_multimedia' => __('Multimedia content', 'pn-customers-manager'),
          ],
        ],
      ],
      'customers' => [
        'label' => __('Customers', 'pn-customers-manager'),
        'groups' => [
          __('Personal information', 'pn-customers-manager') => [
            'first_name' => __('First name', 'pn-customers-manager'),
            'last_name' => __('Last name', 'pn-customers-manager'),
            'user_email' => __('Email', 'pn-customers-manager'),
            'pn_cm_user_phone' => __('Phone', 'pn-customers-manager'),
            'pn_cm_user_mobile' => __('Mobile phone', 'pn-customers-manager'),
            'pn_cm_user_whatsapp' => __('WhatsApp', 'pn-customers-manager'),
            'pn_cm_user_company' => __('Company', 'pn-customers-manager'),
            'pn_cm_user_position' => __('Position / Job title', 'pn-customers-manager'),
          ],
          __('Address', 'pn-customers-manager') => [
            'pn_cm_user_country' => __('Country', 'pn-customers-manager'),
            'pn_cm_user_region' => __('Region / State', 'pn-customers-manager'),
            'pn_cm_user_city' => __('City', 'pn-customers-manager'),
            'pn_cm_user_address' => __('Address', 'pn-customers-manager'),
            'pn_cm_user_postal_code' => __('Postal code', 'pn-customers-manager'),
          ],
          __('Social & Web', 'pn-customers-manager') => [
            'pn_cm_user_website' => __('Website', 'pn-customers-manager'),
            'pn_cm_user_linkedin' => __('LinkedIn profile', 'pn-customers-manager'),
            'pn_cm_user_facebook' => __('Facebook', 'pn-customers-manager'),
            'pn_cm_user_twitter' => __('Twitter / X', 'pn-customers-manager'),
            'pn_cm_user_instagram' => __('Instagram', 'pn-customers-manager'),
          ],
          __('CRM fields', 'pn-customers-manager') => [
            'pn_cm_user_stage' => __('Client stage', 'pn-customers-manager'),
            'pn_cm_user_source' => __('Lead source', 'pn-customers-manager'),
            'pn_cm_user_priority' => __('Priority', 'pn-customers-manager'),
            'pn_cm_user_tags' => __('Tags', 'pn-customers-manager'),
            'pn_cm_user_notes' => __('Internal notes', 'pn-customers-manager'),
            'pn_cm_user_last_contact' => __('Last contact date', 'pn-customers-manager'),
          ],
        ],
      ],
      'funnel_states' => [
        'label'  => __('Funnel States', 'pn-customers-manager'),
        'custom_renderer' => 'pn_customers_manager_render_funnel_states_editor',
      ],
    ];
  }

  /**
   * Renders the CPT fields editor tabbed UI for the settings page.
   *
   * @return string
   */
  public static function pn_customers_manager_render_cpt_fields_editor() {
    $registry = self::pn_customers_manager_get_cpt_fields_registry();
    $config = json_decode(get_option('pn_customers_manager_cpt_fields_config', '{}'), true);
    if (!is_array($config)) {
      $config = [];
    }

    ob_start();
    ?>
    <div class="pn-cm-cpt-fields-editor pn-customers-manager-tabs-wrapper">
      <div class="pn-customers-manager-tabs">
        <?php $first = true; ?>
        <?php foreach ($registry as $cpt_key => $cpt_data) : ?>
          <button type="button" class="pn-customers-manager-tab-links<?php echo $first ? ' active' : ''; ?>" data-pn-customers-manager-id="pn-cm-cpt-panel-<?php echo esc_attr($cpt_key); ?>"><?php echo esc_html($cpt_data['label']); ?></button>
          <?php $first = false; ?>
        <?php endforeach; ?>
      </div>

      <?php $first = true; ?>
      <?php foreach ($registry as $cpt_key => $cpt_data) : ?>
        <div class="pn-customers-manager-tab-content pn-cm-cpt-fields-panel<?php echo $first ? '' : ' pn-customers-manager-display-none'; ?>" id="pn-cm-cpt-panel-<?php echo esc_attr($cpt_key); ?>">

          <?php // Custom renderer for special tabs (e.g. funnel states). ?>
          <?php if ( ! empty( $cpt_data['custom_renderer'] ) && method_exists( __CLASS__, $cpt_data['custom_renderer'] ) ) : ?>
            <?php echo call_user_func( [ __CLASS__, $cpt_data['custom_renderer'] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered by trusted internal method ?>
          <?php else : ?>
            <div class="pn-cm-cpt-fields-grid">
              <?php foreach ($cpt_data['groups'] as $group_label => $fields) : ?>
                <div class="pn-cm-cpt-fields-group-header"><?php echo esc_html($group_label); ?></div>
                <?php foreach ($fields as $field_id => $field_label) : ?>
                  <?php $checked = !isset($config[$cpt_key][$field_id]) || $config[$cpt_key][$field_id] !== '0'; ?>
                  <label class="pn-cm-cpt-field-item">
                    <label class="pn-customers-manager-switch pn-cm-cpt-field-switch">
                      <input aria-label="Enable field" type="checkbox" class="pn-customers-manager-checkbox pn-customers-manager-checkbox-switch pn-cm-cpt-field-checkbox" data-cpt="<?php echo esc_attr($cpt_key); ?>" data-field="<?php echo esc_attr($field_id); ?>"<?php echo $checked ? ' checked' : ''; ?>>
                      <span class="pn-customers-manager-slider pn-customers-manager-round"></span>
                    </label>
                    <span><?php echo esc_html($field_label); ?></span>
                  </label>
                <?php endforeach; ?>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

        </div>
        <?php $first = false; ?>
      <?php endforeach; ?>

      <?php // Hidden input to store JSON config ?>
      <input type="hidden" name="pn_customers_manager_cpt_fields_config" id="pn-cm-cpt-fields-config-data" value="<?php echo esc_attr(wp_json_encode($config)); ?>">
    </div>
    <?php
    // JS for tab switching and config serialization is output via wp_add_inline_script
    // in the settings page rendering (see pn_customers_manager_enqueue_cpt_fields_js).

    return ob_get_clean();
  }

  /**
   * Render the client stages visual editor for settings.
   *
   * @return string HTML for the stages editor.
   */
  private static function pn_customers_manager_render_client_stages_editor() {
    $config = [];
    if ( class_exists( 'PN_CUSTOMERS_MANAGER_Clients' ) ) {
      $config = PN_CUSTOMERS_MANAGER_Clients::get_stages_config();
    }
    if ( empty( $config ) ) {
      $config = [
        [ 'name' => 'New',         'color' => '#6c757d', 'description' => '' ],
        [ 'name' => 'Contacted',   'color' => '#0d6efd', 'description' => '' ],
        [ 'name' => 'Qualified',   'color' => '#6f42c1', 'description' => '' ],
        [ 'name' => 'Proposal',    'color' => '#fd7e14', 'description' => '' ],
        [ 'name' => 'Negotiation', 'color' => '#e83e8c', 'description' => '' ],
        [ 'name' => 'Won',         'color' => '#198754', 'description' => '' ],
        [ 'name' => 'Lost',        'color' => '#dc3545', 'description' => '' ],
      ];
    }

    ob_start();
    ?>
    <div id="pn-cm-stages-editor" class="pn-cm-stages-editor">
      <h4 style="margin:0 0 12px;"><?php echo esc_html__( 'Client stages', 'pn-customers-manager' ); ?></h4>
      <p style="margin:0 0 12px;color:#787c82;font-size:13px;"><?php echo esc_html__( 'Define the pipeline stages for the Clients dashboard. Each stage has a name, color, and optional description shown as tooltip.', 'pn-customers-manager' ); ?></p>
      <div id="pn-cm-stages-rows">
        <?php foreach ( $config as $i => $stage ) : ?>
          <?php echo self::pn_customers_manager_render_stage_row( $i, $stage ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered by trusted internal method ?>
        <?php endforeach; ?>
      </div>
      <button type="button" id="pn-cm-stages-add" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-btn-transparent pn-cm-mt-8"> <?php echo esc_html__( 'Add stage', 'pn-customers-manager' ); ?></button>
      <input type="hidden" name="pn_customers_manager_client_stages_config" id="pn-cm-stages-config-data" value="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
    </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Render a single stage row for the stages editor.
   *
   * @param int   $index Row index.
   * @param array $stage Stage data with name, color, description.
   * @return string HTML.
   */
  private static function pn_customers_manager_render_stage_row( $index, $stage ) {
    ob_start();
    ?>
    <div class="pn-cm-stages-row pn-cm-flex-center-gap-8 pn-cm-mb-6">
      <input aria-label="Stage color" type="color" class="pn-cm-stages-color pn-cm-color-picker-sm" value="<?php echo esc_attr( $stage['color'] ); ?>" title="<?php echo esc_attr__( 'Color', 'pn-customers-manager' ); ?>">
      <input aria-label="Stage name" type="text" class="pn-cm-stages-name" value="<?php echo esc_attr( $stage['name'] ); ?>" placeholder="<?php echo esc_attr__( 'Stage name', 'pn-customers-manager' ); ?>" style="flex:1;min-width:100px;max-width:200px;padding:6px 10px;border:1px solid #c3c4c7;border-radius:4px;font-size:13px;">
      <input aria-label="Description (tooltip)" type="text" class="pn-cm-stages-desc" value="<?php echo esc_attr( isset( $stage['description'] ) ? $stage['description'] : '' ); ?>" placeholder="<?php echo esc_attr__( 'Description (tooltip)', 'pn-customers-manager' ); ?>" style="flex:2;min-width:150px;padding:6px 10px;border:1px solid #c3c4c7;border-radius:4px;font-size:13px;">
      <button type="button" class="pn-cm-stages-remove pn-cm-btn-icon-delete" title="<?php echo esc_attr__( 'Remove', 'pn-customers-manager' ); ?>" aria-label="<?php echo esc_attr__( 'Remove', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined pn-customers-manager-font-size-18">delete</i></button>
    </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Get funnel states configuration from the database or return defaults.
   *
   * @return array Array of states, each with id, name, color, description, enabled.
   */
  public static function pn_customers_manager_get_funnel_states_config() {
    $config = json_decode( get_option( 'pn_customers_manager_funnel_states_config', '' ), true );
    if ( ! empty( $config ) && is_array( $config ) ) {
      return $config;
    }
    return [
      [ 'id' => 'not_started', 'name' => __( 'Not started', 'pn-customers-manager' ),            'color' => '#6c757d', 'description' => '', 'enabled' => true ],
      [ 'id' => 'in_progress', 'name' => __( 'In progress', 'pn-customers-manager' ),            'color' => '#0d6efd', 'description' => '', 'enabled' => true ],
      [ 'id' => 'stalled',     'name' => __( 'Stalled / needs attention', 'pn-customers-manager' ), 'color' => '#fd7e14', 'description' => '', 'enabled' => true ],
      [ 'id' => 'won',         'name' => __( 'Won', 'pn-customers-manager' ),                    'color' => '#198754', 'description' => '', 'enabled' => true ],
      [ 'id' => 'lost',        'name' => __( 'Lost', 'pn-customers-manager' ),                   'color' => '#dc3545', 'description' => '', 'enabled' => true ],
    ];
  }

  /**
   * Resolve an external stage identifier to a local funnel state ID.
   *
   * Tutches first by exact state ID, then by case-insensitive name.
   * Returns empty string if no match is found.
   *
   * @param string $stage_id   External stage ID (e.g. GHL pipelineStageId).
   * @param string $stage_name External stage name for fallback matching.
   * @return string Local funnel state ID or empty string.
   */
  public static function resolve_funnel_state_id( $stage_id = '', $stage_name = '' ) {
    $states = self::pn_customers_manager_get_funnel_states_config();

    // 1. Match by exact state ID.
    foreach ( $states as $state ) {
      if ( ! empty( $state['enabled'] ) && $state['id'] === $stage_id ) {
        return $state['id'];
      }
    }

    // 2. Match by name (case-insensitive).
    if ( ! empty( $stage_name ) ) {
      $stage_name_lower = strtolower( trim( $stage_name ) );
      foreach ( $states as $state ) {
        if ( ! empty( $state['enabled'] ) && strtolower( trim( $state['name'] ) ) === $stage_name_lower ) {
          return $state['id'];
        }
      }
    }

    return '';
  }

  /**
   * Render the funnel states visual editor for the CPT Fields settings tab.
   *
   * @return string HTML.
   */
  private static function pn_customers_manager_render_funnel_states_editor() {
    $config = self::pn_customers_manager_get_funnel_states_config();

    // Check which integrations are configured.
    $ghl_key  = get_option( 'pn_customers_manager_ghl_api_key', '' );
    $ghl_loc  = get_option( 'pn_customers_manager_ghl_location_id', '' );
    $ghl_ok   = ! empty( $ghl_key ) && ! empty( $ghl_loc );
    $zoho_tok = get_option( 'pn_customers_manager_zoho_access_token', '' );
    $zoho_ok  = ! empty( $zoho_tok );

    ob_start();
    ?>
    <div id="pn-cm-fstates-editor" class="pn-cm-stages-editor">
      <h4 style="margin:0 0 12px;"><?php echo esc_html__( 'Funnel States', 'pn-customers-manager' ); ?></h4>
      <p style="margin:0 0 12px;color:#787c82;font-size:13px;"><?php echo esc_html__( 'Define the funnel statuses available for organizations. Toggle each state on/off, set a color and an optional description.', 'pn-customers-manager' ); ?></p>

      <?php // Sync buttons row. ?>
      <?php if ( $ghl_ok || $zoho_ok ) : ?>
        <div class="pn-cm-flex-gap-8 pn-cm-mb-12 pn-cm-flex-wrap">
          <?php if ( $ghl_ok ) : ?>
            <button type="button" id="pn-cm-fstates-sync-ghl" class="pn-customers-manager-btn pn-customers-manager-btn-mini" style="display:inline-flex;align-items:center;gap:4px;">
               <?php echo esc_html__( 'Sync from GHL', 'pn-customers-manager' ); ?>
            </button>
          <?php endif; ?>
          <?php if ( $zoho_ok ) : ?>
            <button type="button" id="pn-cm-fstates-sync-zoho" class="pn-customers-manager-btn pn-customers-manager-btn-mini" style="display:inline-flex;align-items:center;gap:4px;">
               <?php echo esc_html__( 'Sync from Zoho', 'pn-customers-manager' ); ?>
            </button>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div id="pn-cm-fstates-rows">
        <?php foreach ( $config as $state ) : ?>
          <?php echo self::pn_customers_manager_render_fstate_row( $state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered by trusted internal method ?>
        <?php endforeach; ?>
      </div>
      <button type="button" id="pn-cm-fstates-add" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-btn-transparent pn-cm-mt-8"> <?php echo esc_html__( 'Add state', 'pn-customers-manager' ); ?></button>
      <input type="hidden" name="pn_customers_manager_funnel_states_config" id="pn-cm-fstates-config-data" value="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
    </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Render a single funnel state row.
   *
   * @param array $state State data with id, name, color, description, enabled.
   * @return string HTML.
   */
  private static function pn_customers_manager_render_fstate_row( $state ) {
    $enabled = ! empty( $state['enabled'] );
    $id      = isset( $state['id'] ) ? $state['id'] : sanitize_title( $state['name'] );

    ob_start();
    ?>
    <div class="pn-cm-fstates-row pn-cm-mb-8">
      <?php // Toggle + name row ?>
      <div class="pn-cm-flex-center-gap-8 pn-cm-mb-4">
        <label class="pn-customers-manager-switch" style="flex-shrink:0;">
          <input aria-label="Funnel state enabled" type="checkbox" class="pn-customers-manager-checkbox pn-customers-manager-checkbox-switch pn-cm-fstates-enabled"<?php echo $enabled ? ' checked' : ''; ?>>
          <span class="pn-customers-manager-slider pn-customers-manager-round"></span>
        </label>
        <input aria-label="State name" type="text" class="pn-cm-fstates-name" value="<?php echo esc_attr( $state['name'] ); ?>" placeholder="<?php echo esc_attr__( 'State name', 'pn-customers-manager' ); ?>" style="flex:1;min-width:120px;max-width:220px;padding:6px 10px;border:1px solid #c3c4c7;border-radius:4px;font-size:13px;">
        <input type="hidden" class="pn-cm-fstates-id" value="<?php echo esc_attr( $id ); ?>">
        <button type="button" class="pn-cm-fstates-remove pn-cm-btn-icon-delete" title="<?php echo esc_attr__( 'Remove', 'pn-customers-manager' ); ?>" aria-label="<?php echo esc_attr__( 'Remove', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined pn-customers-manager-font-size-18">delete</i></button>
      </div>
      <?php // Editable fields (shown when enabled) ?>
      <div class="pn-cm-fstates-fields pn-cm-flex-center-gap-8" style="<?php echo $enabled ? '' : 'display:none;'; ?>padding-left:52px;">
        <input aria-label="Funnel state color" type="color" class="pn-cm-fstates-color pn-cm-color-picker-sm" value="<?php echo esc_attr( $state['color'] ); ?>" title="<?php echo esc_attr__( 'Color', 'pn-customers-manager' ); ?>">
        <input aria-label="Description" type="text" class="pn-cm-fstates-desc" value="<?php echo esc_attr( isset( $state['description'] ) ? $state['description'] : '' ); ?>" placeholder="<?php echo esc_attr__( 'Description', 'pn-customers-manager' ); ?>" style="flex:1;min-width:150px;padding:6px 10px;border:1px solid #c3c4c7;border-radius:4px;font-size:13px;">
      </div>
    </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Filters CPT metabox fields based on the CPT fields config.
   *
   * @param array  $fields    The fields array from get_fields_meta().
   * @param string $post_type The CPT slug (e.g. 'pn_cm_organization').
   * @return array Filtered fields.
   */
  public static function pn_customers_manager_filter_cpt_fields($fields, $post_type) {
    $config = json_decode(get_option('pn_customers_manager_cpt_fields_config', '{}'), true);
    if (empty($config[$post_type])) {
      return $fields;
    }

    $cpt_config = $config[$post_type];
    $filtered = [];

    foreach ($fields as $key => $field) {
      // Always keep: section markers, hidden fields, nonce fields, form markers, skip_save html blocks
      if (isset($field['section'])) {
        $filtered[$key] = $field;
        continue;
      }
      if (isset($field['type']) && in_array($field['type'], ['hidden', 'nonce'], true)) {
        $filtered[$key] = $field;
        continue;
      }
      if (!empty($field['skip_save']) && $field['input'] === 'html' && !isset($cpt_config[$key])) {
        $filtered[$key] = $field;
        continue;
      }

      // If field is in the config and disabled, skip it
      if (isset($cpt_config[$key]) && $cpt_config[$key] === '0') {
        continue;
      }

      $filtered[$key] = $field;
    }

    return $filtered;
  }

  /**
   * Administrator menu.
   *
   * @since    1.0.0
   */
  public function pn_customers_manager_admin_menu()
  {
    // Determine the capability to use for the main menu
    // Use the first available capability, or manage_options as fallback
    $menu_cap = 'manage_options';
    if (current_user_can('edit_pn_cm_funnels')) {
      $menu_cap = 'edit_pn_cm_funnels';
    } elseif (current_user_can('edit_pn_cm_organizations')) {
      $menu_cap = 'edit_pn_cm_organizations';
    } elseif (current_user_can('pn_cm_manage_crm')) {
      $menu_cap = 'pn_cm_manage_crm';
    }

    // Check if user has any of the required capabilities
    $has_cap = current_user_can('edit_pn_cm_funnels') || current_user_can('edit_pn_cm_organizations') || current_user_can('manage_options') || current_user_can('pn_cm_manage_crm');

    if (!$has_cap) {
      return;
    }

    // PN suite menu block (keep consecutive in every PN plugin):
    // 80.1 PN Customers Manager, 80.2 MailPN, 80.3 UsersPN,
    // 80.4 PN Tasks Manager, 80.5 PN Cookies Manager, 80.6 PN Learning Manager.
    add_menu_page(
      esc_html__('Customers Manager', 'pn-customers-manager'),
      esc_html__('Customers Manager', 'pn-customers-manager'),
      $menu_cap,
      'pn_customers_manager_options',
      [$this, 'pn_customers_manager_options'],
      PN_CUSTOMERS_MANAGER_URL . 'assets/media/pn-customers-manager-menu-icon.svg',
      80.1
    );

    add_submenu_page(
      'pn_customers_manager_options',
      esc_html__('Settings', 'pn-customers-manager'),
      esc_html__('Settings', 'pn-customers-manager'),
      $menu_cap,
      'pn_customers_manager_options',
      [$this, 'pn_customers_manager_options'],
    );

    // Add Clients submenu
    if (current_user_can('pn_cm_manage_crm') || current_user_can('manage_options')) {
      add_submenu_page(
        'pn_customers_manager_options',
        esc_html__('Clients', 'pn-customers-manager'),
        esc_html__('Clients', 'pn-customers-manager'),
        'pn_cm_manage_crm',
        'pn_customers_manager_clients',
        ['PN_CUSTOMERS_MANAGER_Clients', 'render_page']
      );
    }

    // Add Organizations submenu (only if user has the capability)
    if (current_user_can('edit_pn_cm_organizations')) {
      add_submenu_page(
        'pn_customers_manager_options',
        esc_html__('Organizations', 'pn-customers-manager'),
        esc_html__('Organizations', 'pn-customers-manager'),
        'edit_pn_cm_organizations',
        'edit.php?post_type=pn_cm_organization'
      );
    }

    // Add Funnels menu (Funnel Builder visual canvas)
    if (current_user_can('edit_pn_cm_funnels')) {
      add_submenu_page(
        'pn_customers_manager_options',
        esc_html__('Funnels', 'pn-customers-manager'),
        esc_html__('Funnels', 'pn-customers-manager'),
        'edit_pn_cm_funnels',
        'pn_customers_manager_funnel_builder',
        ['PN_CUSTOMERS_MANAGER_Funnel_Builder', 'render_page']
      );

      // Show the funnel name in the browser tab title.
      add_filter('admin_title', function ($admin_title) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $screen = get_current_screen();
        if (!$screen || false === strpos($screen->id, 'pn_customers_manager_funnel_builder')) {
          return $admin_title;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $funnel_id = isset($_GET['funnel_id']) ? absint($_GET['funnel_id']) : 0;
        if (!$funnel_id) {
          return $admin_title;
        }
        $funnel = get_post($funnel_id);
        if (!$funnel || 'pn_cm_funnel' !== $funnel->post_type) {
          return $admin_title;
        }
        return esc_html($funnel->post_title) . ' &lsaquo; ' . $admin_title;
      });
    }

    // Add Commercial Agents submenu
    if (current_user_can('pn_cm_manage_crm')) {
      $pending_commercial = PN_CUSTOMERS_MANAGER_Commercial::get_pending_count();
      $commercial_badge = $pending_commercial > 0
        ? ' <span class="awaiting-mod pn-customers-manager-menu-badge">' . esc_html($pending_commercial) . '</span>'
        : '';

      add_submenu_page(
        'pn_customers_manager_options',
        esc_html__('Commercial Agents', 'pn-customers-manager'),
        esc_html__('Commercial Agents', 'pn-customers-manager') . $commercial_badge,
        'pn_cm_manage_crm',
        'pn_customers_manager_commercial_agents',
        ['PN_CUSTOMERS_MANAGER_Commercial', 'render_admin_commercial_agents']
      );
    }

    // Add Contact Messages submenu
    if (current_user_can('pn_cm_manage_crm')) {
      $unread = PN_CUSTOMERS_MANAGER_Contact_Messages::get_unread_count();
      $badge = $unread > 0
        ? ' <span class="awaiting-mod pn-customers-manager-menu-badge">' . esc_html($unread) . '</span>'
        : '';

      add_submenu_page(
        'pn_customers_manager_options',
        esc_html__('Messages', 'pn-customers-manager'),
        esc_html__('Messages', 'pn-customers-manager') . $badge,
        'pn_cm_manage_crm',
        'pn_customers_manager_contact_messages',
        ['PN_CUSTOMERS_MANAGER_Contact_Messages', 'render_page']
      );
    }

    // Add Accounting parent menu (only if user can access budgets or invoices)
    if (current_user_can('edit_pn_cm_budgets') || current_user_can('edit_pn_cm_invoices')) {
      $accounting_cap = current_user_can('edit_pn_cm_budgets') ? 'edit_pn_cm_budgets' : 'edit_pn_cm_invoices';
      $accounting_redirect = current_user_can('edit_pn_cm_budgets') ? 'pn_cm_budget' : 'pn_cm_invoice';
      add_submenu_page(
        'pn_customers_manager_options',
        esc_html__('Accounting', 'pn-customers-manager'),
        esc_html__('Accounting', 'pn-customers-manager'),
        $accounting_cap,
        'pn_customers_manager_accounting',
        function () use ($accounting_redirect) {
          echo '<script>window.location.href = "' . esc_url(admin_url('edit.php?post_type=' . $accounting_redirect)) . '";</script>';
        }
      );
    }

    // Add Budgets submenu under Accounting (only if user has the capability)
    if (current_user_can('edit_pn_cm_budgets')) {
      add_submenu_page(
        'pn_customers_manager_options',
        esc_html__('Budgets', 'pn-customers-manager'),
        '&nbsp;&nbsp;&nbsp;&nbsp;' . esc_html__('Budgets', 'pn-customers-manager'),
        'edit_pn_cm_budgets',
        'edit.php?post_type=pn_cm_budget'
      );
    }

    // Add Invoices submenu under Accounting (only if user has the capability)
    if (current_user_can('edit_pn_cm_invoices')) {
      add_submenu_page(
        'pn_customers_manager_options',
        esc_html__('Invoices', 'pn-customers-manager'),
        '&nbsp;&nbsp;&nbsp;&nbsp;' . esc_html__('Invoices', 'pn-customers-manager'),
        'edit_pn_cm_invoices',
        'edit.php?post_type=pn_cm_invoice'
      );
    }

    // WhatsApp AI - hidden page (accessible via direct URL or shortcode, not shown in menu)
    if (current_user_can('pn_cm_manage_crm')) {
      add_submenu_page(
        '',
        esc_html__('WhatsApp AI', 'pn-customers-manager'),
        '',
        'pn_cm_manage_crm',
        'pn_customers_manager_whatsapp_ai',
        ['PN_CUSTOMERS_MANAGER_WhatsApp_AI', 'render_admin_page']
      );
    }

    // Instagram AI - hidden page (accessible via direct URL or shortcode, not shown in menu)
    if (current_user_can('pn_cm_manage_crm')) {
      add_submenu_page(
        '',
        esc_html__('Instagram AI', 'pn-customers-manager'),
        '',
        'pn_cm_manage_crm',
        'pn_customers_manager_instagram_ai',
        ['PN_CUSTOMERS_MANAGER_Instagram_AI', 'render_admin_page']
      );
    }

    // Chatbot Conversations - hidden page (accessible via direct URL, not shown in menu)
    if (current_user_can('pn_cm_manage_crm') || current_user_can('manage_options')) {
      add_submenu_page(
        '',
        esc_html__('Chatbot Conversations', 'pn-customers-manager'),
        '',
        'manage_options',
        'pn_customers_manager_chatbot',
        ['PN_CUSTOMERS_MANAGER_Chatbot', 'render_dashboard']
      );
    }

    // Add Projections submenu (conditional based on settings)
    $projections_enabled = get_option('pn_customers_manager_projections_enabled', 'off');
    if (current_user_can('pn_cm_manage_crm') && ($projections_enabled === 'on' || current_user_can('manage_options'))) {
      add_submenu_page(
        'pn_customers_manager_options',
        esc_html__('Projections', 'pn-customers-manager'),
        esc_html__('Projections', 'pn-customers-manager'),
        'pn_cm_manage_crm',
        'pn_customers_manager_projections',
        ['PN_CUSTOMERS_MANAGER_Projections', 'render_page']
      );
    }

    // Add Mail Statistics submenu
    if (current_user_can('pn_cm_manage_crm')) {
      add_submenu_page(
        'pn_customers_manager_options',
        esc_html__('Statistics', 'pn-customers-manager'),
        esc_html__('Statistics', 'pn-customers-manager'),
        'pn_cm_manage_crm',
        'pn_customers_manager_mail_stats',
        ['PN_CUSTOMERS_MANAGER_Mail_Stats', 'render_page']
      );
    }

    // Add Imports submenu
    if (current_user_can('manage_options') || current_user_can('pn_cm_manage_crm')) {
      add_submenu_page(
        'pn_customers_manager_options',
        esc_html__('Imports', 'pn-customers-manager'),
        esc_html__('Imports', 'pn-customers-manager'),
        'pn_cm_manage_crm',
        'pn_customers_manager_imports',
        [$this, 'pn_customers_manager_imports_page']
      );
    }
  }

  /**
   * Render the "Suite Pro" section at the bottom of the settings screen.
   *
   * Upsell only, on this plugin's own settings screen: no locked or
   * time/quota-limited features, no Pro code, no tracking, and this
   * plugin never downloads, installs or updates Pro (WordPress.org
   * guidelines 5, 8 and 11). When the separate PN Suite Pro add-on is
   * active it defines PN_SUITE_PRO_VERSION / PN_SUITE_PRO_ACTIVE or the
   * PN_Suite_Pro class, and this section just reports "Pro active".
   *
   * @since 1.2.223
   */
  private function pn_customers_manager_render_suite_pro_section()
  {
    if (!current_user_can('manage_options')) {
      return;
    }
    $pn_customers_manager_suite_pro_active = (defined('PN_SUITE_PRO_VERSION') && PN_SUITE_PRO_VERSION)
      || (defined('PN_SUITE_PRO_ACTIVE') && PN_SUITE_PRO_ACTIVE)
      || class_exists('PN_Suite_Pro', false);
    ?>
    <section class="pn-customers-manager-suite-pro" style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px 24px;margin:0 0 30px;">
      <h2 style="margin:0 0 8px;"><?php esc_html_e('Suite Pro', 'pn-customers-manager'); ?></h2>
      <?php if ($pn_customers_manager_suite_pro_active): ?>
        <p><strong><?php esc_html_e('Pro active', 'pn-customers-manager'); ?></strong></p>
        <p><?php esc_html_e('PN Suite Pro is active on this site, so there is nothing to upgrade here.', 'pn-customers-manager'); ?></p>
      <?php else: ?>
        <p><?php esc_html_e('PN Suite Pro is a separate add-on for the whole PN suite, sold and installed outside WordPress.org. For PN Customers Manager it adds:', 'pn-customers-manager'); ?></p>
        <ul style="list-style:disc;padding-left:20px;">
          <li><?php esc_html_e('Conditional automations: field/operator/value conditions and trigger-wide gates, evaluated before anything is enqueued, with an evaluation log', 'pn-customers-manager'); ?></li>
          <li><?php esc_html_e('Agency reports: CRM pipeline by stage with deal value and weighted forecast, branded and printable (Print to PDF)', 'pn-customers-manager'); ?></li>
          <li><?php esc_html_e('One licence for the whole suite (1, 5 or unlimited sites), with signed updates from padresenlanube.com', 'pn-customers-manager'); ?></li>
          <li><?php esc_html_e('Priority support', 'pn-customers-manager'); ?></li>
        </ul>
        <p><a class="button button-secondary" href="<?php echo esc_url('https://padresenlanube.com/'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('See PN Suite Pro at padresenlanube.com', 'pn-customers-manager'); ?></a></p>
        <p><em><?php esc_html_e('Pricing placeholder: plans and pricing will be published at padresenlanube.com.', 'pn-customers-manager'); ?></em></p>
      <?php endif; ?>
      <p><?php esc_html_e('PN Customers Manager free stays complete: every current feature keeps working without Pro, with nothing locked, time-limited or quota-limited.', 'pn-customers-manager'); ?></p>
    </section>
    <?php
  }

  public function pn_customers_manager_options()
  {
    ?>
                          <div class="pn-customers-manager-options pn-customers-manager-max-width-1000 pn-customers-manager-margin-auto pn-customers-manager-mt-50 pn-customers-manager-mb-50">
                            <?php if (get_option('pn_customers_manager_show_banner', 'on') === 'on'): ?>
                            <div class="pn-customers-manager-banner-wrapper">
                              <img src="<?php echo esc_url(PN_CUSTOMERS_MANAGER_URL . 'assets/media/banner-1544x500.png'); ?>" alt="<?php esc_html_e('Plugin main Banner', 'pn-customers-manager'); ?>" title="<?php esc_html_e('Plugin main Banner', 'pn-customers-manager'); ?>" class="pn-customers-manager-width-100-percent pn-customers-manager-border-radius-20 pn-customers-manager-mb-30">
                              <button type="button" id="pn-customers-manager-banner-hide-btn" class="pn-customers-manager-banner-hide-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Hide image', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Hide image', 'pn-customers-manager'); ?>">
                                <i class="material-icons-outlined">close</i>
                              </button>
                            </div>
                            <?php endif; ?>
                            <h1 class="pn-customers-manager-mb-30"><?php esc_html_e('Customers Manager Settings', 'pn-customers-manager'); ?></h1>

                            <?php
                            // ── Configuration summary blocks (AI Toolkits style) ──

                            // Block 1: AI Providers
                            $ai_model = get_option('pn_customers_manager_whatsapp_ai_model', '');
                            $ai_model_label = $ai_model ?: __('Not configured', 'pn-customers-manager');
                            $has_openai_key = ! empty(get_option('pn_customers_manager_whatsapp_openai_key'));
                            $has_deepseek_key = ! empty(get_option('pn_customers_manager_deepseek_api_key'));
                            $has_qwen_key = ! empty(get_option('pn_customers_manager_qwen_api_key'));
                            $has_moonshot_key = ! empty(get_option('pn_customers_manager_moonshot_api_key'));
                            $ai_keys_count = (int) $has_openai_key + (int) $has_deepseek_key + (int) $has_qwen_key + (int) $has_moonshot_key;
                            $ai_status = $ai_keys_count > 0 ? 'active' : 'inactive';

                            // Block 2: WhatsApp
                            $wa_token = get_option('pn_customers_manager_whatsapp_access_token');
                            $wa_phone_id = get_option('pn_customers_manager_whatsapp_phone_number_id');
                            $wa_ai_enabled = get_option('pn_customers_manager_whatsapp_ai_auto_reply', '') === 'on';
                            $wa_status = ! empty($wa_token) && ! empty($wa_phone_id) ? 'active' : 'inactive';

                            // Block 3: Budgets & Invoices
                            $budget_currency = get_option('pn_customers_manager_budget_currency', 'EUR');
                            $budget_tax = get_option('pn_customers_manager_budget_tax_rate', '');
                            $invoice_prefix = get_option('pn_customers_manager_invoice_prefix', '');
                            $invoice_format = get_option('pn_customers_manager_invoice_number_format', '');
                            $accounting_status = ( ! empty($budget_currency) ) ? 'active' : 'inactive';

                            // Block 4: Integrations (GHL / Zoho)
                            $ghl_key = get_option('pn_customers_manager_ghl_api_key');
                            $zoho_client_id = get_option('pn_customers_manager_zoho_client_id');
                            $ghl_active = ! empty($ghl_key);
                            $zoho_active = ! empty($zoho_client_id);
                            $integrations_status = ($ghl_active || $zoho_active) ? 'active' : 'inactive';
                            ?>
                            <p class="pn-cm-config-legend">
                              <span class="pn-cm-config-legend-dot pn-cm-config-legend-dot-active" aria-hidden="true"></span>
                              <?php esc_html_e('Green: configured and ready', 'pn-customers-manager'); ?>
                              <span class="pn-cm-config-legend-dot pn-cm-config-legend-dot-inactive" aria-hidden="true"></span>
                              <?php esc_html_e('Red: not configured yet', 'pn-customers-manager'); ?>
                            </p>
                            <div class="pn-cm-config-blocks pn-customers-manager-mb-30">

                              <div class="pn-cm-config-block pn-cm-config-block-<?php echo esc_attr($ai_status); ?>">
                                <div class="pn-cm-config-block-header pn-customers-manager-toggle">
                                  <h3 class="pn-cm-config-block-title"><i class="material-icons-outlined">psychology</i> <?php esc_html_e('AI Providers', 'pn-customers-manager'); ?></h3>
                                  <i class="material-icons-outlined pn-cm-config-block-arrow">add</i>
                                </div>
                                <div class="pn-cm-config-block-body pn-customers-manager-toggle-content pn-customers-manager-display-none-soft">
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label"><?php esc_html_e('Default Model:', 'pn-customers-manager'); ?></span>
                                    <span class="pn-cm-config-block-value"><?php echo esc_html($ai_model_label); ?></span>
                                  </div>
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label"><?php esc_html_e('API Keys:', 'pn-customers-manager'); ?></span>
                                    <span class="pn-cm-config-block-value"><?php echo esc_html($ai_keys_count . ' ' . __('configured', 'pn-customers-manager')); ?></span>
                                  </div>
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label">OpenAI:</span>
                                    <span class="pn-cm-config-block-value"><?php echo $has_openai_key ? esc_html__('Configured', 'pn-customers-manager') : '<span class="pn-cm-config-block-value-muted">' . esc_html__('Not set', 'pn-customers-manager') . '</span>'; ?></span>
                                  </div>
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label">DeepSeek:</span>
                                    <span class="pn-cm-config-block-value"><?php echo $has_deepseek_key ? esc_html__('Configured', 'pn-customers-manager') : '<span class="pn-cm-config-block-value-muted">' . esc_html__('Not set', 'pn-customers-manager') . '</span>'; ?></span>
                                  </div>
                                </div>
                              </div>

                              <div class="pn-cm-config-block pn-cm-config-block-<?php echo esc_attr($wa_status); ?>">
                                <div class="pn-cm-config-block-header pn-customers-manager-toggle">
                                  <h3 class="pn-cm-config-block-title"><i class="material-icons-outlined">chat</i> WhatsApp</h3>
                                  <i class="material-icons-outlined pn-cm-config-block-arrow">add</i>
                                </div>
                                <div class="pn-cm-config-block-body pn-customers-manager-toggle-content pn-customers-manager-display-none-soft">
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label"><?php esc_html_e('Access Token:', 'pn-customers-manager'); ?></span>
                                    <span class="pn-cm-config-block-value"><?php echo ! empty($wa_token) ? esc_html__('Configured', 'pn-customers-manager') : '<span class="pn-cm-config-block-value-muted">' . esc_html__('Not set', 'pn-customers-manager') . '</span>'; ?></span>
                                  </div>
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label"><?php esc_html_e('Phone Number ID:', 'pn-customers-manager'); ?></span>
                                    <span class="pn-cm-config-block-value"><?php echo ! empty($wa_phone_id) ? esc_html($wa_phone_id) : '<span class="pn-cm-config-block-value-muted">' . esc_html__('Not set', 'pn-customers-manager') . '</span>'; ?></span>
                                  </div>
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label"><?php esc_html_e('AI Auto-reply:', 'pn-customers-manager'); ?></span>
                                    <span class="pn-cm-config-block-value"><?php echo $wa_ai_enabled ? esc_html__('Enabled', 'pn-customers-manager') : esc_html__('Disabled', 'pn-customers-manager'); ?></span>
                                  </div>
                                </div>
                              </div>

                              <div class="pn-cm-config-block pn-cm-config-block-<?php echo esc_attr($accounting_status); ?>">
                                <div class="pn-cm-config-block-header pn-customers-manager-toggle">
                                  <h3 class="pn-cm-config-block-title"><i class="material-icons-outlined">receipt_long</i> <?php esc_html_e('Budgets & Invoices', 'pn-customers-manager'); ?></h3>
                                  <i class="material-icons-outlined pn-cm-config-block-arrow">add</i>
                                </div>
                                <div class="pn-cm-config-block-body pn-customers-manager-toggle-content pn-customers-manager-display-none-soft">
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label"><?php esc_html_e('Currency:', 'pn-customers-manager'); ?></span>
                                    <span class="pn-cm-config-block-value"><?php echo esc_html($budget_currency); ?></span>
                                  </div>
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label"><?php esc_html_e('Tax Rate:', 'pn-customers-manager'); ?></span>
                                    <span class="pn-cm-config-block-value"><?php echo ! empty($budget_tax) ? esc_html($budget_tax . '%') : '<span class="pn-cm-config-block-value-muted">' . esc_html__('Not set', 'pn-customers-manager') . '</span>'; ?></span>
                                  </div>
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label"><?php esc_html_e('Invoice Prefix:', 'pn-customers-manager'); ?></span>
                                    <span class="pn-cm-config-block-value"><?php echo ! empty($invoice_prefix) ? esc_html($invoice_prefix) : '<span class="pn-cm-config-block-value-muted">' . esc_html__('Not set', 'pn-customers-manager') . '</span>'; ?></span>
                                  </div>
                                  <?php if ( ! empty($invoice_format) ): ?>
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label"><?php esc_html_e('Number Format:', 'pn-customers-manager'); ?></span>
                                    <span class="pn-cm-config-block-value"><?php echo esc_html($invoice_format); ?></span>
                                  </div>
                                  <?php endif; ?>
                                </div>
                              </div>

                              <div class="pn-cm-config-block pn-cm-config-block-<?php echo esc_attr($integrations_status); ?>">
                                <div class="pn-cm-config-block-header pn-customers-manager-toggle">
                                  <h3 class="pn-cm-config-block-title"><i class="material-icons-outlined">sync</i> <?php esc_html_e('Integrations', 'pn-customers-manager'); ?></h3>
                                  <i class="material-icons-outlined pn-cm-config-block-arrow">add</i>
                                </div>
                                <div class="pn-cm-config-block-body pn-customers-manager-toggle-content pn-customers-manager-display-none-soft">
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label">GoHighLevel:</span>
                                    <span class="pn-cm-config-block-value"><?php echo $ghl_active ? esc_html__('Configured', 'pn-customers-manager') : '<span class="pn-cm-config-block-value-muted">' . esc_html__('Not configured', 'pn-customers-manager') . '</span>'; ?></span>
                                  </div>
                                  <div class="pn-cm-config-block-item">
                                    <span class="pn-cm-config-block-label">Zoho CRM:</span>
                                    <span class="pn-cm-config-block-value"><?php echo $zoho_active ? esc_html__('Configured', 'pn-customers-manager') : '<span class="pn-cm-config-block-value-muted">' . esc_html__('Not configured', 'pn-customers-manager') . '</span>'; ?></span>
                                  </div>
                                </div>
                              </div>

                            </div>

                            <?php // Page alerts are now shown only in the Pages section ?>
                            <div class="pn-customers-manager-options-fields pn-customers-manager-mb-30 pn-customers-manager-settings-pb-80">
                              <form action="" method="post" id="pn-customers-manager-form-setting" class="pn-customers-manager-form pn-customers-manager-p-30">
                              <?php
                              $options = self::pn_customers_manager_get_options();

                              PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_set_deferred_sections(true);
                              $this->pn_customers_manager_enqueue_settings_lazy();
                              foreach ($options as $pn_customers_manager_option) {
                                PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder($pn_customers_manager_option, 'option', 0, 0, 'half');
                              }
                              ?>
                              <?php PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_set_deferred_sections(false); ?>
                              <input aria-label="Submit" type="submit" name="pn_customers_manager_submit" id="pn_customers_manager_submit" class="pn-customers-manager-settings-hidden-submit" data-pn-customers-manager-type="option" value="<?php esc_attr_e('Save options', 'pn-customers-manager'); ?>">
                              </form>
                            </div>
                            <?php $this->pn_customers_manager_render_suite_pro_section(); ?>
                          </div>

                          <?php
                          // --- Recommended plugins ---
                          $pn_family = [
                            'pn-customers-manager' => [
                              'name' => 'PN Customers Manager – CRM',
                              'file' => 'pn-customers-manager/pn-customers-manager.php',
                              'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 800 720"><path d="m 360,-240 v -80 H 680 V -604 Q 680,-721 598.5,-802.5 517,-884 400,-884 283,-884 201.5,-802.5 120,-721 120,-604 v 244 H 80 Q 47,-360 23.5,-383.5 0,-407 0,-440 v -80 Q 0,-541 10.5,-559.5 21,-578 40,-589 l 3,-53 q 8,-68 39.5,-126 31.5,-58 79,-101 47.5,-43 109,-67 61.5,-24 129.5,-24 68,0 129,24 61,24 109,66.5 48,42.5 79,100.5 31,58 40,126 l 3,52 q 19,9 29.5,27 10.5,18 10.5,38 v 92 q 0,20 -10.5,38 -10.5,18 -29.5,27 v 49 q 0,33 -23.5,56.5 Q 713,-240 680,-240 Z m -80,-280 q -17,0 -28.5,-11.5 Q 240,-543 240,-560 q 0,-17 11.5,-28.5 11.5,-11.5 28.5,-11.5 17,0 28.5,11.5 11.5,11.5 11.5,28.5 0,17 -11.5,28.5 Q 297,-520 280,-520 Z m 240,0 q -17,0 -28.5,-11.5 Q 480,-543 480,-560 q 0,-17 11.5,-28.5 11.5,-11.5 28.5,-11.5 17,0 28.5,11.5 11.5,11.5 11.5,28.5 0,17 -11.5,28.5 Q 537,-520 520,-520 Z m -359,-62 q -7,-106 64,-182 71,-76 177,-76 89,0 156.5,56.5 Q 626,-727 640,-639 549,-640 472.5,-688 396,-736 355,-818 339,-738 287.5,-675.5 236,-613 161,-582 Z" fill="#0000aa"/></svg>',
                              'settings_page' => 'pn_customers_manager_options',
                              'desc' => __('CRM with WhatsApp and Instagram chat, sales pipeline, quotes and invoices.', 'pn-customers-manager'),
                            ],
                            'mailpn' => [
                              'name' => 'MailPN',
                              'file' => 'mailpn/mailpn.php',
                              'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 840 720"><path d="m558-240-170-170 56-56 114 114 226-226 56 56zM400-680 720-880H80zm0 80-320-200v400h206l80 80H80Q47-320 23.5-343.5 0-367 0-400V-880Q0-913 23.5-936.5 47-960 80-960h640q33 0 56.5 23.5 23.5 23.5 56.5v174l-80 80v-174zm0 0zm0-80zm0 80z" fill="#ffcc00"/></svg>',
                              'settings_page' => 'mailpn_options',
                              'desc' => __('Email marketing and newsletter campaigns.', 'pn-customers-manager'),
                            ],
                            'userspn' => [
                              'name' => 'UsersPN',
                              'file' => 'userspn/userspn.php',
                              'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M234-276q51-39 114-61.5T480-360q69 0 132 22.5T726-276q35-41 54.5-93T800-480q0-133-93.5-226.5T480-800q-133 0-226.5 93.5T160-480q0 59 19.5 111t54.5 93Zm246-164q-59 0-99.5-40.5T340-580q0-59 40.5-99.5T480-720q59 0 99.5 40.5T620-580q0 59-40.5 99.5T480-440Zm0 360q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q53 0 100-15.5t86-44.5q-39-29-86-44.5T480-280q-53 0-100 15.5T294-220q39 29 86 44.5T480-160Zm0-360q26 0 43-17t17-43q0-26-17-43t-43-17q-26 0-43 17t-17 43q0 26 17 43t43 17Zm0-60Zm0 360Z" fill="#00aa44"/></svg>',
                              'settings_page' => 'userspn_options',
                              'desc' => __('User management and registration forms.', 'pn-customers-manager'),
                            ],
                            'pn-tasks-manager' => [
                              'name' => 'PN Tasks Manager',
                              'file' => 'pn-tasks-manager/pn-tasks-manager.php',
                              'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="m438-240 226-226-58-58-169 169-84-84-57 57 142 142ZM240-80q-33 0-56.5-23.5T160-160v-640q0-33 23.5-56.5T240-880h320l240 240v480q0 33-23.5 56.5T720-80H240Zm280-520v-200H240v640h480v-440H520ZM240-800v200-200 640-640Z" fill="#552200"/></svg>',
                              'settings_page' => 'pn_tasks_manager_options',
                              'desc' => __('Task and project management.', 'pn-customers-manager'),
                            ],
                            'pn-cookies-manager' => [
                              'name' => 'PN Cookies Manager',
                              'file' => 'pn-cookies-manager/pn-cookies-manager.php',
                              'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M480-80Q397-80 324-111.5 251-143 197-197 143-251 111.5-324 80-397 80-480q0-75 29-147 29-72 81-128.5 52-56.5 125-91 73-34.5 160-34.5 21 0 43 2 22 2 45 7-9 45 6 85 15 40 45 66.5 30 26.5 71.5 36.5 41.5 10 85.5-5-26 59 7.5 113 33.5 54 99.5 56 1 11 1.5 20.5.5 9.5.5 20.5 0 82-31.5 154.5-31.5 72.5-85.5 127-54 54.5-127 86Q563-80 480-80Zm-60-480q25 0 42.5-17.5Q480-595 480-620q0-25-17.5-42.5T420-680q-25 0-42.5 17.5T360-620q0 25 17.5 42.5T420-560Zm-80 200q25 0 42.5-17.5Q400-395 400-420q0-25-17.5-42.5T340-480q-25 0-42.5 17.5T280-420q0 25 17.5 42.5T340-360Zm260 40q17 0 28.5-11.5Q640-343 640-360q0-17-11.5-28.5T600-400q-17 0-28.5 11.5T560-360q0 17 11.5 28.5T600-320ZM480-160q122 0 216.5-84 94.5-84 103.5-214-50-22-78.5-60-28.5-38-38.5-85-77-11-132-66-55-55-68-132-80-2-140.5 29-60.5 31-101 79.5-40.5 48.5-61 105.5-20.5 57-20.5 107 0 133 93.5 226.5T480-160Zm0-324Z" fill="#803300"/></svg>',
                              'settings_page' => 'pn_cookies_manager_options',
                              'desc' => __('Cookie consent and GDPR compliance.', 'pn-customers-manager'),
                            ],
                            'pn-learning-manager' => [
                              'name' => 'PN Learning Manager',
                              'file' => 'pn-learning-manager/pn-learning-manager.php',
                              'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M5 13.18v4L12 21l7-3.82v-4L12 17l-7-3.82zM12 3 1 9l11 6 9-4.91V17h2V9L12 3z" fill="#16ecff"/></svg>',
                              'settings_page' => 'pn-learning-manager-options',
                              'desc' => __('Online courses, lessons, quizzes and verifiable certificates.', 'pn-customers-manager'),
                            ],
                          ];
                          $pn_recommended = ['mailpn', 'userspn'];
                          if (!function_exists('get_plugins')) {
                            require_once ABSPATH . 'wp-admin/includes/plugin.php';
                          }
                          $pn_installed = get_plugins();
                          $pn_rp_badge = 0;
                          foreach ($pn_recommended as $pn_s) {
                            if (isset($pn_family[$pn_s]) && !isset($pn_installed[$pn_family[$pn_s]['file']])) {
                              $pn_rp_badge++;
                            }
                          }
                          ?>

                          <!-- Sticky settings footer bar -->
                          <div id="pn-customers-manager-settings-footer" class="pn-customers-manager-settings-footer">
                            <div class="pn-customers-manager-settings-footer-inner">
                              <div class="pn-customers-manager-settings-footer-left">
                                <span class="pn-customers-manager-settings-footer-plugin-name">PN Customers Manager – CRM</span>
                                <span class="pn-customers-manager-settings-footer-version">v<?php
                                // Read the version from the plugin header (the same source
                                // WordPress shows on the Plugins screen) so the footer can
                                // never drift from the installed release.
                                if (!function_exists('get_plugin_data')) {
                                  require_once ABSPATH . 'wp-admin/includes/plugin.php';
                                }
                                $pn_cm_plugin_data = get_plugin_data(PN_CUSTOMERS_MANAGER_DIR . 'pn-customers-manager.php', false, false);
                                echo esc_html(!empty($pn_cm_plugin_data['Version']) ? $pn_cm_plugin_data['Version'] : PN_CUSTOMERS_MANAGER_VERSION);
                                ?></span>
                              </div>
                              <div class="pn-customers-manager-settings-footer-right">
                                <a href="<?php echo esc_url(admin_url('admin.php?page=pn_customers_manager_options&pn_cm_replay_tutorial=1')); ?>" class="pn-customers-manager-settings-footer-icon-btn pn-customers-manager-settings-footer-labelled-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Replay tutorial', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Replay tutorial', 'pn-customers-manager'); ?>">
                                  <span class="material-icons-outlined">replay</span>
                                </a>
                                <button type="button" id="pn-customers-manager-settings-recommended" class="pn-customers-manager-settings-footer-icon-btn pn-customers-manager-settings-footer-labelled-btn pn-cm-rp-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Recommended plugins', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Recommended plugins', 'pn-customers-manager'); ?>">
                                  <span class="material-icons-outlined">extension</span>
                                  
                                  <?php if ($pn_rp_badge > 0): ?>
                                              <span class="pn-cm-rp-badge"><?php echo (int) $pn_rp_badge; ?></span>
                                  <?php endif; ?>
                                </button>
                                <input aria-label="Settings Import File" type="file" id="pn-customers-manager-settings-import-file" class="pn-customers-manager-settings-hidden-input" accept=".json">
                                <button type="button" id="pn-customers-manager-settings-import" class="pn-customers-manager-settings-footer-icon-btn pn-customers-manager-settings-footer-labelled-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Import settings', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Import settings', 'pn-customers-manager'); ?>">
                                  <span class="material-icons-outlined">file_upload</span>
                                </button>
                                <button type="button" id="pn-customers-manager-settings-export" class="pn-customers-manager-settings-footer-icon-btn pn-customers-manager-settings-footer-labelled-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Export settings', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Export settings', 'pn-customers-manager'); ?>">
                                  <span class="material-icons-outlined">file_download</span>
                                </button>
                                <?php PN_CUSTOMERS_MANAGER_Data::pn_customers_manager_loader(); ?>
                                <button type="button" id="pn-customers-manager-settings-save" class="pn-customers-manager-btn pn-customers-manager-btn-mini">
                                  <?php esc_html_e('Save', 'pn-customers-manager'); ?>
                                </button>
                              </div>
                            </div>
                          </div>

                          <!-- Recommended plugins popup -->
                          <div class="pn-customers-manager-popup-overlay pn-customers-manager-display-none-soft" style="z-index:1000000;"></div>
                          <div id="pn-customers-manager-recommended-plugins" class="pn-customers-manager-popup pn-customers-manager-popup-size-medium pn-customers-manager-display-none-soft" style="z-index:1000001;" role="dialog" aria-modal="true" aria-labelledby="pn-customers-manager-recommended-plugins-title">
                            <div class="pn-customers-manager-popup-content" style="padding:30px;">
                              <h3 id="pn-customers-manager-recommended-plugins-title" style="margin:0 0 8px;"><?php esc_html_e('Recommended Plugins', 'pn-customers-manager'); ?></h3>
                              <p style="color:#787c82;margin:0 0 20px;"><?php esc_html_e('The PN suite has six plugins that work together. Install or activate the ones you need.', 'pn-customers-manager'); ?></p>
                              <div class="pn-cm-rp-list">
                                <?php foreach ($pn_family as $pn_slug => $pn_pl):
                                  $pn_is_installed = isset($pn_installed[$pn_pl['file']]);
                                  $pn_is_active = $pn_is_installed && is_plugin_active($pn_pl['file']);
                                  $pn_is_rec = in_array($pn_slug, $pn_recommended, true);
                                  ?>
                                          <div class="pn-cm-rp-card" data-slug="<?php echo esc_attr($pn_slug); ?>">
                                            <div class="pn-cm-rp-icon"><?php echo wp_kses($pn_pl['icon'], array('svg' => array('xmlns' => true, 'viewbox' => true, 'class' => true, 'width' => true, 'height' => true, 'fill' => true), 'path' => array('d' => true, 'fill' => true), 'circle' => array('cx' => true, 'cy' => true, 'r' => true, 'fill' => true), 'rect' => array('x' => true, 'y' => true, 'width' => true, 'height' => true, 'fill' => true, 'rx' => true))); ?></div>
                                            <div class="pn-cm-rp-info">
                                              <div class="pn-cm-rp-name">
                                                <?php echo esc_html($pn_pl['name']); ?>
                                                <?php if ($pn_is_rec): ?>
                                                            <span class="pn-cm-rp-recommended"><?php esc_html_e('Recommended', 'pn-customers-manager'); ?></span>
                                                <?php endif; ?>
                                              </div>
                                              <div class="pn-cm-rp-desc"><?php echo esc_html($pn_pl['desc']); ?></div>
                                            </div>
                                            <div class="pn-cm-rp-action">
                                              <?php if ($pn_is_active): ?>
                                                          <span class="pn-cm-rp-active-badge"><?php esc_html_e('Active', 'pn-customers-manager'); ?></span>
                                              <?php elseif ($pn_is_installed): ?>
                                                          <button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-btn-transparent pn-cm-rp-activate" data-slug="<?php echo esc_attr($pn_slug); ?>"><?php esc_html_e('Activate', 'pn-customers-manager'); ?></button>
                                              <?php else: ?>
                                                          <button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-btn-transparent pn-cm-rp-install" data-slug="<?php echo esc_attr($pn_slug); ?>"><?php esc_html_e('Install', 'pn-customers-manager'); ?></button>
                                              <?php endif; ?>
                                            </div>
                                          </div>
                                <?php endforeach; ?>
                              </div>
                            </div>
                          </div>

                          <?php
                          wp_enqueue_style('pn-customers-manager-popups', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-popups.css', [], PN_CUSTOMERS_MANAGER_VERSION);
                          wp_enqueue_script('pn-customers-manager-popups', PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-popups.js', ['jquery'], PN_CUSTOMERS_MANAGER_VERSION, true);

                          wp_enqueue_style('pn-customers-manager-tooltips', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-tooltips.css', [], PN_CUSTOMERS_MANAGER_VERSION);
                          wp_enqueue_script('pn-customers-manager-tooltips', PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-tooltips.js', ['jquery'], PN_CUSTOMERS_MANAGER_VERSION, true);

                          wp_enqueue_script(
                            'pn-customers-manager-api-tests',
                            PN_CUSTOMERS_MANAGER_URL . 'assets/js/admin/pn-customers-manager-api-tests.js',
                            [],
                            PN_CUSTOMERS_MANAGER_VERSION,
                            true
                          );

                          wp_localize_script('pn-customers-manager-api-tests', 'pnCmApiTests', [
                            'ajaxUrl' => admin_url('admin-ajax.php'),
                            'nonce' => wp_create_nonce('pn-customers-manager-nonce'),
                            'i18n' => [
                              'testing' => __('Testing...', 'pn-customers-manager'),
                              'success' => __('Connection successful.', 'pn-customers-manager'),
                              'error' => __('Error:', 'pn-customers-manager'),
                              'noPhone' => __('Enter a test phone number.', 'pn-customers-manager'),
                              'waSent' => __('Message sent successfully.', 'pn-customers-manager'),
                              'waError' => __('Error sending message.', 'pn-customers-manager'),
                              'listening' => __('Listening', 'pn-customers-manager'),
                              'listenStopped' => __('Listening stopped.', 'pn-customers-manager'),
                              'listenTimeout' => __('Timeout. No messages received.', 'pn-customers-manager'),
                              'messageReceived' => __('Message received from', 'pn-customers-manager'),
                              'noIgId' => __('Enter a test Instagram User ID.', 'pn-customers-manager'),
                              'igSent' => __('Instagram message sent successfully.', 'pn-customers-manager'),
                              'igError' => __('Error sending Instagram message.', 'pn-customers-manager'),
                              'igListening' => __('Listening for Instagram DMs', 'pn-customers-manager'),
                              'igMessageReceived' => __('Instagram DM received from', 'pn-customers-manager'),
                            ],
                          ]);

                          wp_enqueue_script(
                            'pn-customers-manager-settings-footer',
                            PN_CUSTOMERS_MANAGER_URL . 'assets/js/admin/pn-customers-manager-settings-footer.js',
                            [],
                            PN_CUSTOMERS_MANAGER_VERSION,
                            true
                          );

                          // CPT Fields: config serialization on form submit
                          wp_add_inline_script('pn-customers-manager-settings-footer',
                            'document.addEventListener("DOMContentLoaded",function(){' .
                            'var form=document.getElementById("pn-customers-manager-form-setting");' .
                            'if(form){form.addEventListener("submit",function(){' .
                            'var cfg={};' .
                            'document.querySelectorAll(".pn-cm-cpt-field-checkbox").forEach(function(cb){' .
                            'var cpt=cb.dataset.cpt,fld=cb.dataset.field;' .
                            'if(!cfg[cpt])cfg[cpt]={};' .
                            'cfg[cpt][fld]=cb.checked?"1":"0";' .
                            '});' .
                            'document.getElementById("pn-cm-cpt-fields-config-data").value=JSON.stringify(cfg);' .
                            '});}' .
                            '});'
                          );

                          // Client stages editor: add/remove rows + serialize on submit
                          wp_add_inline_script('pn-customers-manager-settings-footer',
                            '(function(){' .
                            'var container=document.getElementById("pn-cm-stages-rows");' .
                            'var addBtn=document.getElementById("pn-cm-stages-add");' .
                            'var hiddenInput=document.getElementById("pn-cm-stages-config-data");' .
                            'if(!container||!addBtn||!hiddenInput)return;' .
                            'function makeRow(color,name,desc){' .
                              'var d=document.createElement("div");d.className="pn-cm-stages-row pn-cm-flex-center-gap-8 pn-cm-mb-6";' .
                              'd.innerHTML=\'<input aria-label="Stage color" type="color" class="pn-cm-stages-color pn-cm-color-picker-sm" value="\'+color+\'">\'' .
                              '+\'<input aria-label="Stage name" type="text" class="pn-cm-stages-name" value="\'+name.replace(/"/g,"&quot;")+\'" placeholder="Stage name" style="flex:1;min-width:100px;max-width:200px;padding:6px 10px;border:1px solid #c3c4c7;border-radius:4px;font-size:13px;">\'' .
                              '+\'<input aria-label="Stage description" type="text" class="pn-cm-stages-desc" value="\'+desc.replace(/"/g,"&quot;")+\'" placeholder="Description" style="flex:2;min-width:150px;padding:6px 10px;border:1px solid #c3c4c7;border-radius:4px;font-size:13px;">\'' .
                              '+\'<button type="button" class="pn-cm-stages-remove pn-cm-btn-icon-delete" aria-label="Delete stage"><i class="material-icons-outlined pn-customers-manager-font-size-18">delete</i></button>\';' .
                              'return d;' .
                            '}' .
                            'addBtn.addEventListener("click",function(){' .
                              'var colors=["#6c757d","#0d6efd","#6f42c1","#fd7e14","#e83e8c","#198754","#dc3545"];' .
                              'var idx=container.children.length;' .
                              'container.appendChild(makeRow(colors[idx%colors.length],"",""));' .
                            '});' .
                            'container.addEventListener("click",function(e){' .
                              'var btn=e.target.closest(".pn-cm-stages-remove");' .
                              'if(btn)btn.closest(".pn-cm-stages-row").remove();' .
                            '});' .
                            'var form=document.getElementById("pn-customers-manager-form-setting");' .
                            'if(form){form.addEventListener("submit",function(){' .
                              'var rows=container.querySelectorAll(".pn-cm-stages-row");' .
                              'var cfg=[];' .
                              'rows.forEach(function(r){' .
                                'var n=r.querySelector(".pn-cm-stages-name").value.trim();' .
                                'if(!n)return;' .
                                'cfg.push({name:n,color:r.querySelector(".pn-cm-stages-color").value,description:r.querySelector(".pn-cm-stages-desc").value.trim()});' .
                              '});' .
                              'hiddenInput.value=JSON.stringify(cfg);' .
                            '});}' .
                            '})();'
                          );

                          // Funnel states editor: toggle fields, add/remove rows, serialize on submit
                          wp_add_inline_script('pn-customers-manager-settings-footer',
                            '(function(){' .
                            'var container=document.getElementById("pn-cm-fstates-rows");' .
                            'var addBtn=document.getElementById("pn-cm-fstates-add");' .
                            'var hiddenInput=document.getElementById("pn-cm-fstates-config-data");' .
                            'if(!container||!addBtn||!hiddenInput)return;' .
                            // Toggle fields visibility when checkbox changes
                            'container.addEventListener("change",function(e){' .
                              'var cb=e.target.closest(".pn-cm-fstates-enabled");' .
                              'if(!cb)return;' .
                              'var row=cb.closest(".pn-cm-fstates-row");' .
                              'var fields=row.querySelector(".pn-cm-fstates-fields");' .
                              'if(cb.checked){fields.style.display="flex";}' .
                              'else{fields.style.display="none";}' .
                            '});' .
                            // Add new row
                            'addBtn.addEventListener("click",function(){' .
                              'var colors=["#6c757d","#0d6efd","#6f42c1","#fd7e14","#e83e8c","#198754","#dc3545"];' .
                              'var idx=container.children.length;' .
                              'var d=document.createElement("div");d.className="pn-cm-fstates-row pn-cm-mb-8";' .
                              'd.innerHTML=' .
                                '\'<div class="pn-cm-flex-center-gap-8 pn-cm-mb-4">\'' .
                                '+\'<label class="pn-customers-manager-switch" style="flex-shrink:0;"><input aria-label="Funnel state enabled" type="checkbox" class="pn-customers-manager-checkbox pn-customers-manager-checkbox-switch pn-cm-fstates-enabled" checked><span class="pn-customers-manager-slider pn-customers-manager-round"></span></label>\'' .
                                '+\'<input aria-label="State name" type="text" class="pn-cm-fstates-name" value="" placeholder="' . esc_attr__( 'State name', 'pn-customers-manager' ) . '" style="flex:1;min-width:120px;max-width:220px;padding:6px 10px;border:1px solid #c3c4c7;border-radius:4px;font-size:13px;">\'' .
                                '+\'<input type="hidden" class="pn-cm-fstates-id" value="">\'' .
                                '+\'<button type="button" class="pn-cm-fstates-remove pn-cm-btn-icon-delete" title="' . esc_attr__( 'Remove', 'pn-customers-manager' ) . '"><i class="material-icons-outlined pn-customers-manager-font-size-18">delete</i></button>\'' .
                                '+\'</div>\'' .
                                '+\'<div class="pn-cm-fstates-fields pn-cm-flex-center-gap-8" style="padding-left:52px;">\'' .
                                '+\'<input aria-label="Funnel state color" type="color" class="pn-cm-fstates-color pn-cm-color-picker-sm" value="\'+colors[idx%colors.length]+\'">\'' .
                                '+\'<input aria-label="Description" type="text" class="pn-cm-fstates-desc" value="" placeholder="' . esc_attr__( 'Description', 'pn-customers-manager' ) . '" style="flex:1;min-width:150px;padding:6px 10px;border:1px solid #c3c4c7;border-radius:4px;font-size:13px;">\'' .
                                '+\'</div>\';' .
                              'container.appendChild(d);' .
                            '});' .
                            // Remove row
                            'container.addEventListener("click",function(e){' .
                              'var btn=e.target.closest(".pn-cm-fstates-remove");' .
                              'if(btn)btn.closest(".pn-cm-fstates-row").remove();' .
                            '});' .
                            // Serialize on form submit
                            'var form=document.getElementById("pn-customers-manager-form-setting");' .
                            'if(form){form.addEventListener("submit",function(){' .
                              'var rows=container.querySelectorAll(".pn-cm-fstates-row");' .
                              'var cfg=[];' .
                              'rows.forEach(function(r){' .
                                'var n=r.querySelector(".pn-cm-fstates-name").value.trim();' .
                                'if(!n)return;' .
                                'var id=r.querySelector(".pn-cm-fstates-id").value.trim();' .
                                'if(!id)id=n.toLowerCase().replace(/[^a-z0-9]+/g,"_").replace(/^_|_$/g,"");' .
                                'cfg.push({' .
                                  'id:id,' .
                                  'name:n,' .
                                  'color:r.querySelector(".pn-cm-fstates-color").value,' .
                                  'description:r.querySelector(".pn-cm-fstates-desc").value.trim(),' .
                                  'enabled:r.querySelector(".pn-cm-fstates-enabled").checked' .
                                '});' .
                              '});' .
                              'hiddenInput.value=JSON.stringify(cfg);' .
                            '});}' .
                            '})();'
                          );

                          // Funnel states sync buttons (GHL / Zoho)
                          wp_add_inline_script('pn-customers-manager-settings-footer',
                            '(function($){' .
                            'var container=document.getElementById("pn-cm-fstates-rows");' .
                            'if(!container)return;' .

                            // Helper to build a row DOM element from state data.
                            'function buildRow(s){' .
                              'var d=document.createElement("div");d.className="pn-cm-fstates-row pn-cm-mb-8";' .
                              'var esc=function(v){return $("<span>").text(v).html();};' .
                              'd.innerHTML=' .
                                '\'<div class="pn-cm-flex-center-gap-8 pn-cm-mb-4">\'' .
                                '+\'<label class="pn-customers-manager-switch" style="flex-shrink:0;"><input aria-label="Funnel state enabled" type="checkbox" class="pn-customers-manager-checkbox pn-customers-manager-checkbox-switch pn-cm-fstates-enabled" checked><span class="pn-customers-manager-slider pn-customers-manager-round"></span></label>\'' .
                                '+\'<input aria-label="Funnel state name" type="text" class="pn-cm-fstates-name" value="\'+esc(s.name)+\'" style="flex:1;min-width:120px;max-width:220px;padding:6px 10px;border:1px solid #c3c4c7;border-radius:4px;font-size:13px;">\'' .
                                '+\'<input type="hidden" class="pn-cm-fstates-id" value="\'+esc(s.id)+\'">\'' .
                                '+\'<button type="button" class="pn-cm-fstates-remove pn-cm-btn-icon-delete" aria-label="Delete funnel state"><i class="material-icons-outlined pn-customers-manager-font-size-18">delete</i></button>\'' .
                                '+\'</div>\'' .
                                '+\'<div class="pn-cm-fstates-fields pn-cm-flex-center-gap-8" style="padding-left:52px;">\'' .
                                '+\'<input aria-label="Funnel state color" type="color" class="pn-cm-fstates-color pn-cm-color-picker-sm" value="\'+esc(s.color)+\'">\'' .
                                '+\'<input aria-label="Funnel state description" type="text" class="pn-cm-fstates-desc" value="\'+esc(s.description||"")+\'" style="flex:1;min-width:150px;padding:6px 10px;border:1px solid #c3c4c7;border-radius:4px;font-size:13px;">\'' .
                                '+\'</div>\';' .
                              'return d;' .
                            '}' .

                            // Generic sync handler.
                            'function syncStates(ajaxType,btn){' .
                              'var origHtml=btn.innerHTML;' .
                              'btn.disabled=true;btn.innerHTML=\'<i class="material-icons-outlined pn-customers-manager-font-size-16">hourglass_empty</i> ' . esc_attr__( 'Syncing...', 'pn-customers-manager' ) . '\';' .
                              'var fd=new FormData();' .
                              'fd.append("action","pn_customers_manager_ajax");' .
                              'fd.append("pn_customers_manager_ajax_nonce","' . esc_attr( wp_create_nonce( 'pn-customers-manager-nonce' ) ) . '");' .
                              'fd.append("pn_customers_manager_ajax_type",ajaxType);' .
                              'fetch(ajaxurl,{method:"POST",credentials:"same-origin",body:fd})' .
                              '.then(function(r){return r.json();})' .
                              '.then(function(res){' .
                                'btn.disabled=false;btn.innerHTML=origHtml;' .
                                'if(res.error_key){alert(res.error_content||"Error");return;}' .
                                'if(!res.states||!res.states.length){alert("' . esc_attr__( 'No stages found.', 'pn-customers-manager' ) . '");return;}' .
                                'var existing={};' .
                                'container.querySelectorAll(".pn-cm-fstates-id").forEach(function(el){' .
                                  'if(el.value)existing[el.value]=true;' .
                                '});' .
                                'var added=0;' .
                                'res.states.forEach(function(s){' .
                                  'if(!existing[s.id]){container.appendChild(buildRow(s));added++;}' .
                                '});' .
                                'if(added===0){alert("' . esc_attr__( 'All stages already exist.', 'pn-customers-manager' ) . '");}' .
                              '})' .
                              '.catch(function(err){btn.disabled=false;btn.innerHTML=origHtml;alert(err.message||"Error");});' .
                            '}' .

                            // Bind GHL button.
                            'var ghlBtn=document.getElementById("pn-cm-fstates-sync-ghl");' .
                            'if(ghlBtn){ghlBtn.addEventListener("click",function(){syncStates("pn_cm_ghl_get_pipeline_stages",ghlBtn);});}' .

                            // Bind Zoho button.
                            'var zohoBtn=document.getElementById("pn-cm-fstates-sync-zoho");' .
                            'if(zohoBtn){zohoBtn.addEventListener("click",function(){syncStates("pn_cm_zoho_get_deal_stages",zohoBtn);});}' .

                            '})(jQuery);'
                          );

                          // AI provider: show only the API key field matching the selected model
                          $pn_cm_model_key_map = wp_json_encode(PN_CUSTOMERS_MANAGER_WhatsApp_AI::get_model_to_key_option_map());
                          $pn_cm_api_key_ids   = wp_json_encode([
                            'pn_customers_manager_whatsapp_openai_key',
                            'pn_customers_manager_deepseek_api_key',
                            'pn_customers_manager_qwen_api_key',
                            'pn_customers_manager_moonshot_api_key',
                          ]);
                          wp_add_inline_script('pn-customers-manager-settings-footer',
                            '(function($){' .
                            'var map=' . $pn_cm_model_key_map . ';' .
                            'var keys=' . $pn_cm_api_key_ids . ';' .
                            'function toggleKey(){' .
                              'var m=$("#pn_customers_manager_whatsapp_ai_model").val();' .
                              'var active=map[m]||"pn_customers_manager_whatsapp_openai_key";' .
                              '$.each(keys,function(i,k){' .
                                'var $w=$("#"+k).closest(".pn-customers-manager-input-wrapper");' .
                                'if(k===active){$w.removeClass("pn-customers-manager-display-none").show();}' .
                                'else{$w.addClass("pn-customers-manager-display-none").hide();}' .
                              '});' .
                            '}' .
                            '$(document).ready(function(){toggleKey();});' .
                            '$(document).on("change","#pn_customers_manager_whatsapp_ai_model",toggleKey);' .
                            // Sync the duplicate OpenAI key field for transcription with the main one.
                            'var $main=$("#pn_customers_manager_whatsapp_openai_key");' .
                            'var $mirror=$("#pn_customers_manager_transcription_openai_key");' .
                            '$main.on("input change",function(){$mirror.val(this.value);});' .
                            '$mirror.on("input change",function(){$main.val(this.value);});' .
                            // Sync the OpenAI key field for invoice vision with the main one.
                            'var $visOai=$("#pn_customers_manager_invoice_vision_openai_key");' .
                            '$main.on("input change",function(){$visOai.val(this.value);});' .
                            '$visOai.on("input change",function(){$main.val(this.value);});' .
                            // Sync the Qwen key field for invoice vision with the main one.
                            'var $qTuin=$("#pn_customers_manager_qwen_api_key");' .
                            'var $visQwen=$("#pn_customers_manager_invoice_vision_qwen_key");' .
                            'if($qTuin.length){$qTuin.on("input change",function(){$visQwen.val(this.value);});' .
                            '$visQwen.on("input change",function(){$qTuin.val(this.value);});}' .
                            '})(jQuery);'
                          );

                          // Invoice counter reset button + format-change hint.
                          $pn_cm_reset_i18n = [
                            'confirm'       => __('Reset the invoice counter to 1? This does not affect existing invoices.', 'pn-customers-manager'),
                            'resetting'     => __('Resetting...', 'pn-customers-manager'),
                            'done'          => __('Counter reset to 1.', 'pn-customers-manager'),
                            'error'         => __('Error.', 'pn-customers-manager'),
                            'formatChanged' => __('Numbering format changed - consider resetting the counter if you are starting a new series.', 'pn-customers-manager'),
                          ];
                          wp_add_inline_script('pn-customers-manager-settings-footer',
                            '(function($){' .
                            'var ri18n=' . wp_json_encode($pn_cm_reset_i18n) . ';' .
                            '$("#pn-cm-invoice-reset-counter-btn").on("click",function(){' .
                              'var $b=$(this),$m=$("#pn-cm-invoice-reset-counter-msg");' .
                              'if($b.prop("disabled"))return;' .
                              'if(!confirm(ri18n.confirm))return;' .
                              '$b.prop("disabled",true);' .
                              '$m.text(ri18n.resetting).css("color","#666");' .
                              '$.post(pn_customers_manager_ajax.ajax_url,{' .
                                'action:"pn_customers_manager_ajax",' .
                                'pn_customers_manager_ajax_type:"pn_cm_invoice_reset_counter",' .
                                'pn_customers_manager_ajax_nonce:pn_customers_manager_ajax.pn_customers_manager_ajax_nonce' .
                              '},function(r){' .
                                'if(r&&r.error_key===""){' .
                                  '$m.text(ri18n.done).css("color","#2e7d32");' .
                                  '$("#pn_customers_manager_invoice_next_number").val("1");' .
                                '}else{' .
                                  '$m.text(r.error_content||ri18n.error).css("color","#c62828");' .
                                '}' .
                                '$b.prop("disabled",false);' .
                              '},"json").fail(function(){' .
                                '$m.text(ri18n.error).css("color","#c62828");' .
                                '$b.prop("disabled",false);' .
                              '});' .
                            '});' .
                            '$("#pn_customers_manager_invoice_number_format").on("change",function(){' .
                              '$("#pn-cm-invoice-reset-counter-msg").text(ri18n.formatChanged).css("color","#e65100");' .
                            '});' .
                            '})(jQuery);'
                          );

                          $pn_rp_settings = [];
                          foreach ($pn_family as $pn_slug => $pn_pl) {
                            $pn_rp_settings[$pn_slug] = admin_url('admin.php?page=' . $pn_pl['settings_page']);
                          }

                          wp_localize_script('pn-customers-manager-settings-footer', 'pnCustomersManagerSettingsFooter', [
                            'ajaxUrl' => admin_url('admin-ajax.php'),
                            'nonce' => wp_create_nonce('pn-customers-manager-nonce'),
                            'settingsPages' => $pn_rp_settings,
                            'i18n' => [
                              'confirmHideBanner' => __('Are you sure you want to hide the banner image? You can re-enable it in System settings.', 'pn-customers-manager'),
                              'confirmImport' => __('This will overwrite your current settings. Continue?', 'pn-customers-manager'),
                              'importSuccess' => __('Settings imported successfully. Reloading...', 'pn-customers-manager'),
                              'importError' => __('Error importing settings.', 'pn-customers-manager'),
                              'invalidFile' => __('Invalid JSON file.', 'pn-customers-manager'),
                              'exportError' => __('Error exporting settings.', 'pn-customers-manager'),
                              'installing' => __('Installing...', 'pn-customers-manager'),
                              'activating' => __('Activating...', 'pn-customers-manager'),
                              'installError' => __('Error installing plugin.', 'pn-customers-manager'),
                              'activateError' => __('Error activating plugin.', 'pn-customers-manager'),
                              'active' => __('Active', 'pn-customers-manager'),
                              'activate' => __('Activate', 'pn-customers-manager'),
                            ],
                          ]);
                          ?>
                        <?php
    // Render tutorial if not completed
    PN_CUSTOMERS_MANAGER_Tutorial::render();
  }

  public function pn_customers_manager_activated_plugin($plugin)
  {
    if ($plugin == 'pn-customers-manager/pn-customers-manager.php') {
      if (get_option('pn_customers_manager_pages_funnel') && get_option('pn_customers_manager_url_main')) {
        if (!get_transient('pn_customers_manager_just_activated') && !defined('DOING_AJAX')) {
          set_transient('pn_customers_manager_just_activated', true, 30);
        }
      }
    }
  }

  public function pn_customers_manager_check_activation()
  {
    // Only run in admin and not during AJAX requests
    if (!is_admin() || defined('DOING_AJAX')) {
      return;
    }

    // Database schema upgrades are now handled via an admin notice with a
    // manual "Update database" button (see pn_customers_manager_db_update_notice).

    // Keep projections cron aligned with the configured frequency.
    if (function_exists('pn_customers_manager_reschedule_projections_cron')) {
      pn_customers_manager_reschedule_projections_cron();
    }

    // Check if we're already in the redirection process
    if (get_option('pn_customers_manager_redirecting')) {
      delete_option('pn_customers_manager_redirecting');
      return;
    }

    if (get_transient('pn_customers_manager_just_activated')) {
      $target_url = admin_url('admin.php?page=pn_customers_manager_options');

      if ($target_url) {
        // Mark that we're in the redirection process
        update_option('pn_customers_manager_redirecting', true);

        // Remove the transient
        delete_transient('pn_customers_manager_just_activated');

        // Redirect and exit
        wp_safe_redirect(esc_url($target_url));
        exit;
      }
    }
  }

  /**
   * Adds the Settings link to the plugin list
   */
  public function pn_customers_manager_plugin_action_links($links)
  {
    $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=pn_customers_manager_options')) . '">' . esc_html__('Settings', 'pn-customers-manager') . '</a>';
    array_unshift($links, $settings_link);

    return $links;
  }

  // ── Imports page ────────────────────────────────────────────────────

  /**
   * Render the Imports admin page (GHL & Zoho tabs).
   */
  public function pn_customers_manager_imports_page() {
    // GHL credentials check.
    $ghl_api_key     = get_option( 'pn_customers_manager_ghl_api_key', '' );
    $ghl_location_id = get_option( 'pn_customers_manager_ghl_location_id', '' );
    $ghl_has_creds   = ! empty( $ghl_api_key ) && ! empty( $ghl_location_id );

    // Zoho credentials check.
    $zoho_connected = class_exists( 'PN_CUSTOMERS_MANAGER_Zoho' ) && PN_CUSTOMERS_MANAGER_Zoho::is_connected();

    $main_color = sanitize_hex_color( get_option( 'pn_customers_manager_color_main', '#0000aa' ) );

    // Enqueue CSS.
    wp_enqueue_style(
      'pn-cm-import',
      PN_CUSTOMERS_MANAGER_URL . 'assets/css/admin/pn-customers-manager-import.css',
      [],
      PN_CUSTOMERS_MANAGER_VERSION,
      'all'
    );

    // Enqueue JS.
    wp_enqueue_script(
      'pn-cm-import',
      PN_CUSTOMERS_MANAGER_URL . 'assets/js/admin/pn-customers-manager-import.js',
      [ 'jquery' ],
      PN_CUSTOMERS_MANAGER_VERSION,
      true
    );

    // Common i18n strings.
    $common_i18n = [
      'testing'           => __( 'Testing connection...', 'pn-customers-manager' ),
      'connectionSuccess' => __( 'Connection successful.', 'pn-customers-manager' ),
      'connectionFailed'  => __( 'Connection failed.', 'pn-customers-manager' ),
      'networkError'      => __( 'Network error. Please try again.', 'pn-customers-manager' ),
      'loadingData'       => __( 'Loading data...', 'pn-customers-manager' ),
      'loadingMapping'    => __( 'Loading mapping options...', 'pn-customers-manager' ),
      'loadingHistory'    => __( 'Loading history...', 'pn-customers-manager' ),
      'noHistory'         => __( 'No import history yet.', 'pn-customers-manager' ),
      'contacts'          => __( 'Contacts', 'pn-customers-manager' ),
      'opportunities'     => __( 'Opportunities', 'pn-customers-manager' ),
      'deals'             => __( 'Deals', 'pn-customers-manager' ),
      'stageTupping'      => __( 'Stage mapping', 'pn-customers-manager' ),
      'externalStage'     => __( 'External stage', 'pn-customers-manager' ),
      'localState'        => __( 'Local state', 'pn-customers-manager' ),
      'doNotTup'          => __( '— Do not map —', 'pn-customers-manager' ),
      'noMappingNeeded'   => __( 'No mapping configuration needed. Click "Start Import" to proceed.', 'pn-customers-manager' ),
      'importingContacts' => __( 'Importing contacts...', 'pn-customers-manager' ),
      'importingDeals'    => __( 'Importing deals...', 'pn-customers-manager' ),
      'importedOrgs'      => __( 'Organizations imported', 'pn-customers-manager' ),
      'importedContacts'  => __( 'Contacts imported', 'pn-customers-manager' ),
      'importedDeals'     => __( 'Deals imported', 'pn-customers-manager' ),
      'lastImport'        => __( 'Last import', 'pn-customers-manager' ),
      'orgsCreated'       => __( 'Organizations created', 'pn-customers-manager' ),
      'orgsUpdated'       => __( 'Organizations updated', 'pn-customers-manager' ),
      'contactsCreated'   => __( 'Contacts created', 'pn-customers-manager' ),
      'contactsUpdated'   => __( 'Contacts updated', 'pn-customers-manager' ),
      'errorsLabel'       => __( 'Errors', 'pn-customers-manager' ),
      'created'           => __( 'Created', 'pn-customers-manager' ),
      'updated'           => __( 'Updated', 'pn-customers-manager' ),
      'skipped'           => __( 'Skipped', 'pn-customers-manager' ),
      'next'              => __( 'Next', 'pn-customers-manager' ),
      'startImport'       => __( 'Start Import', 'pn-customers-manager' ),
      'done'              => __( 'Done', 'pn-customers-manager' ),
      'reloadPage'        => __( 'Reload page', 'pn-customers-manager' ),
      'importing'         => __( 'Importing...', 'pn-customers-manager' ),
      'importPaused'      => __( 'Import paused', 'pn-customers-manager' ),
    ];

    // Localize GHL.
    wp_localize_script( 'pn-cm-import', 'pnCmImportGhl', [
      'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
      'nonce'          => wp_create_nonce( 'pn-customers-manager-nonce' ),
      'hasCredentials' => $ghl_has_creds,
      'i18n'           => $common_i18n,
    ] );

    // Localize Zoho (injected as inline script since wp_localize_script only works once per handle).
    wp_add_inline_script( 'pn-cm-import', 'var pnCmImportZoho = ' . wp_json_encode( [
      'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
      'nonce'          => wp_create_nonce( 'pn-customers-manager-nonce' ),
      'hasCredentials' => $zoho_connected,
      'i18n'           => $common_i18n,
    ] ) . ';', 'before' );

    ?>
    <style>.pn-cm-import-tab, .pn-cm-import-btn-primary, .pn-cm-import-connection-header .material-icons-outlined { --pn-cm-main-color: <?php echo esc_attr( $main_color ); ?>; }</style>

    <div class="pn-customers-manager-max-width-1000 pn-customers-manager-margin-auto pn-customers-manager-mt-50 pn-customers-manager-mb-50">
      <h1><?php esc_html_e( 'Imports', 'pn-customers-manager' ); ?></h1>

      <div class="pn-cm-import-tabs">
        <button class="pn-cm-import-tab active" data-tab="ghl">
          
          Go High Level
        </button>
        <button class="pn-cm-import-tab" data-tab="zoho">
          
          Zoho CRM
        </button>
        <button class="pn-cm-import-tab" disabled>
          <?php esc_html_e( 'More coming soon', 'pn-customers-manager' ); ?>
        </button>
      </div>

      <?php
      // Render both platform tabs.
      foreach ( [ 'ghl', 'zoho' ] as $platform ) :
        $has_creds    = $platform === 'ghl' ? $ghl_has_creds : $zoho_connected;
        $is_active    = $platform === 'ghl' ? ' active' : '';
        $platform_name = $platform === 'ghl' ? 'Go High Level' : 'Zoho CRM';
        $settings_url = admin_url( 'admin.php?page=pn_customers_manager_options' );
        $deals_label  = $platform === 'ghl'
          ? esc_html__( 'Opportunities', 'pn-customers-manager' )
          : esc_html__( 'Deals', 'pn-customers-manager' );
      ?>
      <div class="pn-cm-import-tab-content<?php echo esc_attr( $is_active ); ?>" id="pn-cm-import-tab-<?php echo esc_attr( $platform ); ?>">
        <div class="pn-cm-import-cards">

          <!-- Connection card -->
          <div class="pn-cm-import-connection-card">
            <div class="pn-cm-import-connection-header">
              <span class="material-icons-outlined">cloud_sync</span>
              <h2><?php
                /* translators: %s is the platform name (Go High Level or Zoho CRM) */
                printf( esc_html__( '%s Connection', 'pn-customers-manager' ), esc_html( $platform_name ) );
              ?></h2>
            </div>
            <div class="pn-cm-import-connection-body">
              <?php if ( $has_creds ) : ?>
                <div class="pn-cm-import-connection-status" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-connection-status">
                  <span class="pn-cm-import-loading"><span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span> <?php esc_html_e( 'Testing connection...', 'pn-customers-manager' ); ?></span>
                </div>
              <?php else : ?>
                <div class="pn-cm-import-connection-status" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-connection-status">
                  <span class="pn-cm-import-error">
                    <span class="material-icons-outlined" style="font-size:18px">warning</span>
                    <?php esc_html_e( 'API credentials not configured.', 'pn-customers-manager' ); ?>
                  </span>
                </div>
                <p class="pn-cm-import-api-info">
                  <?php
                    /* translators: %s is a link to the Settings page */
                    printf(
                      /* translators: %s: link to the integration settings page. */
                      esc_html__( 'Go to %s to configure the integration.', 'pn-customers-manager' ),
                      '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'pn-customers-manager' ) . '</a>'
                    );
                  ?>
                </p>
              <?php endif; ?>
              <button id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-test-connection" class="pn-cm-import-btn pn-cm-import-btn-primary pn-cm-import-btn-sm" <?php echo $has_creds ? '' : 'disabled'; ?>>
                
                <?php esc_html_e( 'Test Connection', 'pn-customers-manager' ); ?>
              </button>
            </div>
          </div>

          <!-- History card -->
          <div class="pn-cm-import-history-card">
            <h3><?php esc_html_e( 'Import History', 'pn-customers-manager' ); ?></h3>
            <div id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-history-content">
              <?php if ( $has_creds ) : ?>
                <span class="pn-cm-import-loading"><span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span> <?php esc_html_e( 'Loading...', 'pn-customers-manager' ); ?></span>
              <?php else : ?>
                <p style="color:#999;font-size:13px"><?php esc_html_e( 'No import history yet.', 'pn-customers-manager' ); ?></p>
              <?php endif; ?>
            </div>
          </div>

          <!-- New Import card -->
          <div class="pn-cm-import-new-card" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-new-card">
            <h3><?php esc_html_e( 'New Import', 'pn-customers-manager' ); ?></h3>
            <p style="color:#666;font-size:13px;margin:0 0 16px">
              <?php
                /* translators: %s is the platform name */
                printf(
                  /* translators: %s: platform name. */
                  esc_html__( 'Import contacts and deals from %s into your CRM. Existing records will be updated, new ones will be created.', 'pn-customers-manager' ),
                  esc_html( $platform_name )
                );
              ?>
            </p>
            <button id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-start-wizard" class="pn-cm-import-btn pn-cm-import-btn-primary" <?php echo $has_creds ? '' : 'disabled'; ?>>
              
              <?php esc_html_e( 'Start New Import', 'pn-customers-manager' ); ?>
            </button>
          </div>

          <!-- Wizard -->
          <div id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-wizard" class="pn-cm-import-wizard pn-cm-import-hidden">

            <!-- Step indicators -->
            <div class="pn-cm-import-steps">
              <span class="pn-cm-import-step-indicator active" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-indicator-1">1</span>
              <span class="pn-cm-import-step-line"></span>
              <span class="pn-cm-import-step-indicator" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-indicator-2">2</span>
              <span class="pn-cm-import-step-line"></span>
              <span class="pn-cm-import-step-indicator" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-indicator-3">3</span>
              <span class="pn-cm-import-step-line"></span>
              <span class="pn-cm-import-step-indicator" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-indicator-4">4</span>
            </div>

            <!-- Step 1: Select -->
            <div id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-step-1" class="pn-cm-import-step-content active">
              <h3><?php esc_html_e( 'Select What to Import', 'pn-customers-manager' ); ?></h3>
              <div id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-summary-content">
                <span class="pn-cm-import-loading"><span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span> <?php esc_html_e( 'Loading data...', 'pn-customers-manager' ); ?></span>
              </div>
            </div>

            <!-- Step 2: Mapping -->
            <div id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-step-2" class="pn-cm-import-step-content">
              <h3><?php esc_html_e( 'Configure Mapping', 'pn-customers-manager' ); ?></h3>
              <div id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-mapping-content">
                <span class="pn-cm-import-loading"><span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span> <?php esc_html_e( 'Loading mapping options...', 'pn-customers-manager' ); ?></span>
              </div>
            </div>

            <!-- Step 3: Importing -->
            <div id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-step-3" class="pn-cm-import-step-content">
              <div class="pn-cm-import-step3-header">
                <h3 class="pn-cm-import-step3-title" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-step3-title">
                  <?php esc_html_e( 'Importing...', 'pn-customers-manager' ); ?>
                  <span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span>
                </h3>
                <button type="button" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-btn-stop-inline" class="pn-cm-import-btn pn-cm-import-btn-stop-inline">
                  
                  <?php esc_html_e( 'Stop', 'pn-customers-manager' ); ?>
                </button>
              </div>
              <div class="pn-cm-import-progress-wrapper">
                <div class="pn-cm-import-progress-track">
                  <div class="pn-cm-import-progress-bar" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-progress-bar"></div>
                  <span class="pn-cm-import-progress-text" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-progress-text">0%</span>
                </div>
              </div>
              <div class="pn-cm-import-current-type" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-current-type"></div>
              <!-- Paused controls (hidden by default) -->
              <div id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-paused-controls" class="pn-cm-import-paused-controls pn-cm-import-hidden">
                <span class="material-icons-outlined" style="font-size:18px;color:#ff9800">pause_circle</span>
                <button type="button" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-btn-resume" class="pn-cm-import-btn pn-cm-import-btn-primary pn-cm-import-btn-sm">
                  
                  <?php esc_html_e( 'Resume', 'pn-customers-manager' ); ?>
                </button>
                <button type="button" id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-btn-finish" class="pn-cm-import-btn pn-cm-import-btn-secondary pn-cm-import-btn-sm">
                  
                  <?php esc_html_e( 'Finish', 'pn-customers-manager' ); ?>
                </button>
              </div>
              <div class="pn-cm-import-counters">
                <div class="pn-cm-import-counter-group">
                  <h4><?php esc_html_e( 'Contacts', 'pn-customers-manager' ); ?></h4>
                  <div class="pn-cm-import-counter-row">
                    <span id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-contacts-orgs-created">0</span>
                  </div>
                  <div class="pn-cm-import-counter-row">
                    <span id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-contacts-orgs-updated">0</span>
                  </div>
                  <div class="pn-cm-import-counter-row">
                    <span id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-contacts-created">0</span>
                  </div>
                  <div class="pn-cm-import-counter-row">
                    <span id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-contacts-updated">0</span>
                  </div>
                  <div class="pn-cm-import-counter-row">
                    <span id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-contacts-skipped">0</span>
                  </div>
                  <div class="pn-cm-import-counter-row">
                    <span id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-contacts-errors">0</span>
                  </div>
                </div>
                <div class="pn-cm-import-counter-group">
                  <h4><?php echo esc_html( $deals_label ); ?></h4>
                  <div class="pn-cm-import-counter-row">
                    <span id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-deals-created">0</span>
                  </div>
                  <div class="pn-cm-import-counter-row">
                    <span id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-deals-updated">0</span>
                  </div>
                  <div class="pn-cm-import-counter-row">
                    <span id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-deals-skipped">0</span>
                  </div>
                  <div class="pn-cm-import-counter-row">
                    <span id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-deals-errors">0</span>
                  </div>
                </div>
              </div>
            </div>

            <!-- Step 4: Complete -->
            <div id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-step-4" class="pn-cm-import-step-content">
              <h3><?php esc_html_e( 'Import Complete', 'pn-customers-manager' ); ?></h3>
              <div id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-summary-final"></div>
            </div>

            <!-- Button controls -->
            <div class="pn-cm-import-buttons">
              <div class="pn-cm-import-buttons-left">
                <button id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-btn-prev" class="pn-cm-import-btn pn-cm-import-btn-secondary pn-cm-import-btn-sm pn-cm-import-hidden">
                  
                  <?php esc_html_e( 'Back', 'pn-customers-manager' ); ?>
                </button>
                <button id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-btn-cancel" class="pn-cm-import-btn pn-cm-import-btn-secondary pn-cm-import-btn-sm pn-cm-import-hidden">
                  
                  <?php esc_html_e( 'Cancel', 'pn-customers-manager' ); ?>
                </button>
              </div>
              <div class="pn-cm-import-buttons-right">
                <button id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-btn-action" class="pn-cm-import-btn pn-cm-import-btn-primary pn-cm-import-hidden" disabled>
                  
                  <?php esc_html_e( 'Next', 'pn-customers-manager' ); ?>
                </button>
                <button id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-btn-stop" class="pn-cm-import-btn pn-cm-import-btn-secondary pn-cm-import-hidden">
                  
                  <?php esc_html_e( 'Stop Import', 'pn-customers-manager' ); ?>
                </button>
                <button id="pn-cm-import-<?php echo esc_attr( $platform ); ?>-btn-retry" class="pn-cm-import-btn pn-cm-import-btn-warning pn-cm-import-hidden">
                  
                  <?php esc_html_e( 'Retry', 'pn-customers-manager' ); ?>
                </button>
              </div>
            </div>

          </div><!-- /wizard -->
        </div><!-- /cards -->
      </div><!-- /tab-content -->
      <?php endforeach; ?>

    </div>
    <?php
  }

}