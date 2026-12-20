<?php
/**
 * Invoice creator.
 *
 * This class defines Invoice options, menus and templates.
 *
 * @link       padresenlanube.com/
 * @since      1.0.0
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 * @author     Padres en la Nube
 */
class PN_CUSTOMERS_MANAGER_Post_Type_Invoice {
  public function pn_cm_invoice_get_fields($invoice_id = 0) {
    $pn_customers_manager_fields = [];
      $pn_customers_manager_fields['pn_cm_invoice_title'] = [
        'id' => 'pn_cm_invoice_title',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'required' => true,
        'value' => !empty($invoice_id) ? esc_html(get_the_title($invoice_id)) : '',
        'label' => __('Invoice title', 'pn-customers-manager'),
        'placeholder' => __('Invoice title', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields['pn_customers_manager_ajax_nonce'] = [
        'id' => 'pn_customers_manager_ajax_nonce',
        'input' => 'input',
        'type' => 'nonce',
      ];
    return $pn_customers_manager_fields;
  }

  // Client selector data is shared with Budget class.
  // See PN_CUSTOMERS_MANAGER_Post_Type_Budget::get_client_selector_data().

  /**
   * Meta fields for Invoice.
   */
  public function pn_cm_invoice_get_fields_meta($invoice_id = 0) {
    $default_due_days = intval(get_option('pn_customers_manager_invoice_default_due_days', 30));
    $default_tax_rate = get_option('pn_customers_manager_invoice_default_tax_rate', get_option('pn_customers_manager_budget_default_tax_rate', ''));
    $default_client_notes = get_option('pn_customers_manager_invoice_default_client_notes', '');
    $default_irpf_rate = get_option('pn_customers_manager_invoice_irpf_enabled', '0') === '1'
        ? get_option('pn_customers_manager_invoice_default_irpf_rate', '15')
        : '0';

    $default_expense_tax_rate = get_option('pn_customers_manager_expense_default_tax_rate', '');
    $default_expense_irpf_rate = get_option('pn_customers_manager_expense_irpf_enabled', '0') === '1'
        ? get_option('pn_customers_manager_expense_default_irpf_rate', '15')
        : '0';

    $pn_customers_manager_fields_meta = [];
      // Quick-link block at top of metabox.
      $pn_customers_manager_fields_meta['pn_cm_invoice_quick_link_block'] = [
        'id' => 'pn_cm_invoice_quick_link_block',
        'input' => 'html',
        'skip_save' => true,
        'html_content' => $this->render_quick_link_block($invoice_id),
        'parent' => 'pn_cm_invoice_type',
        'parent_option' => 'income',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_type'] = [
        'id' => 'pn_cm_invoice_type',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => __('Type', 'pn-customers-manager'),
        'value' => 'income',
        'parent' => 'this',
        'options' => [
          'income' => __('Income', 'pn-customers-manager'),
          'expense' => __('Expense', 'pn-customers-manager'),
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_ai_upload_block'] = [
        'id' => 'pn_cm_invoice_ai_upload_block',
        'input' => 'html',
        'skip_save' => true,
        'html_content' => $this->render_ai_upload_zone( $invoice_id ),
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_section_details_start'] = [
        'id' => 'pn_cm_invoice_section_details_start',
        'section' => 'start',
        'label' => esc_html__('Invoice details', 'pn-customers-manager'),
      ];
      // Client selector: organizations + individual clients with optgroup grouping.
      // The stored value uses composite format: 'org_<id>' or 'user_<id>'.
      // For backward compat, plain numeric IDs are migrated to 'org_<id>' format on first load.
      $pn_cm_inv_existing_raw = ! empty( $invoice_id ) ? get_post_meta( $invoice_id, 'pn_cm_invoice_organization_id', true ) : '';
      if ( ! empty( $pn_cm_inv_existing_raw ) && is_numeric( $pn_cm_inv_existing_raw ) ) {
        $pn_cm_inv_existing_raw = 'org_' . $pn_cm_inv_existing_raw;
        update_post_meta( $invoice_id, 'pn_cm_invoice_organization_id', $pn_cm_inv_existing_raw );
      }
      $pn_cm_inv_existing_parsed = PN_CUSTOMERS_MANAGER_Post_Type_Budget::parse_client_selector_value( $pn_cm_inv_existing_raw );
      $pn_cm_inv_selector_data   = PN_CUSTOMERS_MANAGER_Post_Type_Budget::get_client_selector_data( $pn_cm_inv_existing_parsed['id'], $pn_cm_inv_existing_parsed['type'] );
      $pn_customers_manager_fields_meta['pn_cm_invoice_organization_id'] = [
        'id'          => 'pn_cm_invoice_organization_id',
        'class'       => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'       => 'select',
        'label'       => esc_html__( 'Client', 'pn-customers-manager' ),
        'options'     => $pn_cm_inv_selector_data['options'],
        'optgroups'   => $pn_cm_inv_selector_data['optgroups'],
        'description' => '<a href="' . esc_url( admin_url( 'post-new.php?post_type=pn_cm_organization' ) ) . '" target="_blank">' . esc_html__( 'Add new organization', 'pn-customers-manager' ) . '</a>',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_number'] = [
        'id' => 'pn_cm_invoice_number',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => esc_html__('Invoice number', 'pn-customers-manager'),
        'placeholder' => esc_html__('Auto-generated', 'pn-customers-manager'),
        'readonly' => !empty($invoice_id),
        'skip_save' => true,
        'parent' => 'pn_cm_invoice_type',
        'parent_option' => 'income',
      ];
      // Expense-only: supplier invoice number.
      $pn_customers_manager_fields_meta['pn_cm_invoice_supplier_number'] = [
        'id' => 'pn_cm_invoice_supplier_number',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => __('Supplier invoice number', 'pn-customers-manager'),
        'placeholder' => __('e.g. INV-2024-001', 'pn-customers-manager'),
        'parent' => 'pn_cm_invoice_type',
        'parent_option' => 'expense',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_category'] = [
        'id' => 'pn_cm_invoice_category',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => __('Category', 'pn-customers-manager'),
        'placeholder' => __('e.g. Software, Hosting, Office', 'pn-customers-manager'),
        'parent' => 'pn_cm_invoice_type',
        'parent_option' => 'expense',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_payment_method'] = [
        'id' => 'pn_cm_invoice_payment_method',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'text',
        'label' => __('Payment method', 'pn-customers-manager'),
        'placeholder' => __('e.g. Bank transfer, Card, PayPal', 'pn-customers-manager'),
        'parent' => 'pn_cm_invoice_type',
        'parent_option' => 'expense',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_date'] = [
        'id' => 'pn_cm_invoice_date',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'date',
        'label' => esc_html__('Date', 'pn-customers-manager'),
        'value' => gmdate('Y-m-d'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_due_date'] = [
        'id' => 'pn_cm_invoice_due_date',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'date',
        'label' => esc_html__('Due date', 'pn-customers-manager'),
        'value' => gmdate('Y-m-d', strtotime('+' . $default_due_days . ' days')),
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_status'] = [
        'id' => 'pn_cm_invoice_status',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Status', 'pn-customers-manager'),
        'value' => 'draft',
        'options' => [
          'draft' => esc_html__('Draft', 'pn-customers-manager'),
          'sent' => esc_html__('Sent', 'pn-customers-manager'),
          'paid' => esc_html__('Paid', 'pn-customers-manager'),
          'cancelled' => esc_html__('Cancelled', 'pn-customers-manager'),
        ],
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_tax_rate'] = [
        'id' => 'pn_cm_invoice_tax_rate',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'number',
        'label' => esc_html__('Tax rate (%)', 'pn-customers-manager'),
        'placeholder' => esc_html__('e.g. 21', 'pn-customers-manager'),
        'value' => $default_tax_rate,
        'min' => 0,
        'max' => 100,
        'step' => '0.01',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_discount_rate'] = [
        'id' => 'pn_cm_invoice_discount_rate',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'number',
        'label' => esc_html__('Discount rate (%)', 'pn-customers-manager'),
        'placeholder' => esc_html__('e.g. 10', 'pn-customers-manager'),
        'value' => '0',
        'min' => 0,
        'max' => 100,
        'step' => '0.01',
        'parent' => 'pn_cm_invoice_type',
        'parent_option' => 'income',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_irpf_rate'] = [
        'id' => 'pn_cm_invoice_irpf_rate',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'number',
        'label' => esc_html__('IRPF withholding rate (%)', 'pn-customers-manager'),
        'placeholder' => esc_html__('e.g. 15', 'pn-customers-manager'),
        'value' => $default_irpf_rate,
        'min' => 0,
        'max' => 100,
        'step' => '0.01',
      ];
      // Expense-only: editable subtotal.
      $pn_customers_manager_fields_meta['pn_cm_invoice_expense_subtotal'] = [
        'id' => 'pn_cm_invoice_expense_subtotal',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'number',
        'label' => __('Subtotal', 'pn-customers-manager'),
        'placeholder' => '0.00',
        'min' => 0,
        'step' => '0.01',
        'parent' => 'pn_cm_invoice_type',
        'parent_option' => 'expense',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_section_details_end'] = [
        'id' => 'pn_cm_invoice_section_details_end',
        'section' => 'end',
      ];

      $pn_customers_manager_fields_meta['pn_cm_invoice_section_notes_start'] = [
        'id' => 'pn_cm_invoice_section_notes_start',
        'section' => 'start',
        'label' => esc_html__('Notes', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_notes'] = [
        'id' => 'pn_cm_invoice_notes',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'textarea',
        'label' => esc_html__('Internal notes', 'pn-customers-manager'),
        'placeholder' => esc_html__('Notes visible only to administrators.', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_client_notes'] = [
        'id' => 'pn_cm_invoice_client_notes',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'editor',
        'label' => esc_html__('Client notes', 'pn-customers-manager'),
        'placeholder' => esc_html__('Notes visible to the client on the public invoice.', 'pn-customers-manager'),
        'value' => $default_client_notes,
      ];
      $default_invoice_terms = get_option('pn_customers_manager_invoice_terms', '');
      if ( empty( $default_invoice_terms ) ) {
        $default_invoice_terms = get_option('pn_customers_manager_budget_terms', '');
      }
      $pn_customers_manager_fields_meta['pn_cm_invoice_conditions'] = [
        'id' => 'pn_cm_invoice_conditions',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'editor',
        'label' => esc_html__('Terms and conditions', 'pn-customers-manager'),
        'placeholder' => esc_html__('Terms and conditions for this invoice.', 'pn-customers-manager'),
        'value' => $default_invoice_terms,
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_section_notes_end'] = [
        'id' => 'pn_cm_invoice_section_notes_end',
        'section' => 'end',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_section_footer_image_start'] = [
        'id' => 'pn_cm_invoice_section_footer_image_start',
        'section' => 'start',
        'label' => esc_html__('Footer image', 'pn-customers-manager'),
        'parent' => 'pn_cm_invoice_type',
        'parent_option' => 'income',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_footer_image'] = [
        'id' => 'pn_cm_invoice_footer_image',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'image',
        'label' => esc_html__('Footer image', 'pn-customers-manager'),
        'description' => esc_html__('Image displayed at the bottom of the public invoice, after the totals section.', 'pn-customers-manager'),
        'parent' => 'pn_cm_invoice_type',
        'parent_option' => 'income',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_section_footer_image_end'] = [
        'id' => 'pn_cm_invoice_section_footer_image_end',
        'section' => 'end',
        'parent' => 'pn_cm_invoice_type',
        'parent_option' => 'income',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_section_recurring_start'] = [
        'id' => 'pn_cm_invoice_section_recurring_start',
        'section' => 'start',
        'label' => esc_html__('Recurring invoice', 'pn-customers-manager'),
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_recurring'] = [
        'id' => 'pn_cm_invoice_recurring',
        'class' => 'pn-customers-manager-checkbox',
        'input' => 'input',
        'type' => 'checkbox',
        'label' => esc_html__('Enable recurring billing', 'pn-customers-manager'),
        'description' => esc_html__('When enabled, a new invoice will be automatically generated with the same items and amounts according to the selected frequency. An email notification will be sent to the administrator.', 'pn-customers-manager'),
        'parent' => 'this',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_recurring_period'] = [
        'id' => 'pn_cm_invoice_recurring_period',
        'class' => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input' => 'select',
        'label' => esc_html__('Frequency', 'pn-customers-manager'),
        'value' => 'yearly',
        'options' => [
          'monthly'   => esc_html__('Monthly', 'pn-customers-manager'),
          'quarterly' => esc_html__('Quarterly', 'pn-customers-manager'),
          'biannual'  => esc_html__('Biannual', 'pn-customers-manager'),
          'yearly'    => esc_html__('Yearly', 'pn-customers-manager'),
        ],
        'parent' => 'pn_cm_invoice_recurring',
        'parent_option' => 'on',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_recurring_next_date'] = [
        'id' => 'pn_cm_invoice_recurring_next_date',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type' => 'date',
        'label' => esc_html__('Next billing date', 'pn-customers-manager'),
        'description' => esc_html__('Date when the next recurring invoice will be generated. Leave empty to calculate automatically from the invoice date.', 'pn-customers-manager'),
        'parent' => 'pn_cm_invoice_recurring',
        'parent_option' => 'on',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_last_recurring_date'] = [
        'id' => 'pn_cm_invoice_last_recurring_date',
        'input' => 'input',
        'type' => 'hidden',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_section_recurring_end'] = [
        'id' => 'pn_cm_invoice_section_recurring_end',
        'section' => 'end',
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_items_block'] = [
        'id' => 'pn_cm_invoice_items_block',
        'label' => '',
        'input' => 'html',
        'skip_save' => true,
        'html_content' => $this->render_admin_items_editor($invoice_id),
      ];
      $pn_customers_manager_fields_meta['pn_cm_invoice_totals_block'] = [
        'id' => 'pn_cm_invoice_totals_block',
        'label' => '',
        'input' => 'html',
        'skip_save' => true,
        'html_content' => $this->render_totals_display($invoice_id),
      ];
      // Deliverable files section.
      if ( ! empty( $invoice_id ) ) {
        $pn_customers_manager_fields_meta['pn_cm_invoice_files_block'] = [
          'id'           => 'pn_cm_invoice_files_block',
          'label'        => '',
          'input'        => 'html',
          'skip_save'    => true,
          'html_content' => $this->render_files_block( $invoice_id ),
        ];
      }
      $pn_customers_manager_fields_meta['pn_cm_invoice_form'] = [
        'id' => 'pn_cm_invoice_form',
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
   * Register Invoice CPT.
   */
  public function pn_cm_invoice_register_post_type() {
    $labels = [
      'name'                => _x('Invoice', 'Post Type general name', 'pn-customers-manager'),
      'singular_name'       => _x('Invoice', 'Post Type singular name', 'pn-customers-manager'),
      'menu_name'           => esc_html(__('Invoices', 'pn-customers-manager')),
      'parent_item_colon'   => esc_html(__('Parent Invoice', 'pn-customers-manager')),
      'all_items'           => esc_html(__('All Invoices', 'pn-customers-manager')),
      'view_item'           => esc_html(__('View Invoice', 'pn-customers-manager')),
      'add_new_item'        => esc_html(__('Add new Invoice', 'pn-customers-manager')),
      'add_new'             => esc_html(__('Add new Invoice', 'pn-customers-manager')),
      'edit_item'           => esc_html(__('Edit Invoice', 'pn-customers-manager')),
      'update_item'         => esc_html(__('Update Invoice', 'pn-customers-manager')),
      'search_items'        => esc_html(__('Search Invoices', 'pn-customers-manager')),
      'not_found'           => esc_html(__('No Invoice found', 'pn-customers-manager')),
      'not_found_in_trash'  => esc_html(__('No Invoice found in Trash', 'pn-customers-manager')),
    ];

    $args = [
      'labels'              => $labels,
      'label'               => esc_html(__('Invoices', 'pn-customers-manager')),
      'description'         => esc_html(__('Invoice description', 'pn-customers-manager')),
      'supports'            => ['title'],
      'hierarchical'        => false,
      'public'              => true,
      'show_ui'             => true,
      'show_in_menu'        => false,
      'show_in_nav_menus'   => false,
      'show_in_admin_bar'   => false,
      'menu_position'       => 5,
      'can_export'          => true,
      'has_archive'         => false,
      'exclude_from_search' => true,
      'publicly_queryable'  => false,
      'capability_type'     => 'page',
      'capabilities'        => defined('PN_CUSTOMERS_MANAGER_ROLE_PN_CM_INVOICE_CAPABILITIES') ? PN_CUSTOMERS_MANAGER_ROLE_PN_CM_INVOICE_CAPABILITIES : [],
      'show_in_rest'        => true,
    ];

    register_post_type('pn_cm_invoice', $args);
  }

  /**
   * Add Invoice dashboard metabox.
   */
  public function pn_cm_invoice_add_meta_box() {
    add_meta_box('pn_customers_manager_invoice_meta_box', esc_html(__('Invoice details', 'pn-customers-manager')), [$this, 'pn_cm_invoice_meta_box_function'], 'pn_cm_invoice', 'normal', 'high', ['__block_editor_compatible_meta_box' => true]);
  }

  /**
   * Defines Invoice dashboard contents.
   */
  public function pn_cm_invoice_meta_box_function($post) {
    // Enqueue invoice CSS + JS on admin edit screen (mirrors the budget
    // metabox, so Add item / Add phase know the real invoice ID instead
    // of the 0 localized by the global admin enqueue).
    wp_enqueue_style('pn-customers-manager-invoice', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-invoice.css', [], PN_CUSTOMERS_MANAGER_VERSION);
    wp_enqueue_script('pn-cm-chartjs', PN_CUSTOMERS_MANAGER_URL . 'assets/js/vendor/chart.min.js', [], PN_CUSTOMERS_MANAGER_VERSION, true);
    wp_enqueue_script('pn-customers-manager-invoice-admin', PN_CUSTOMERS_MANAGER_URL . 'assets/js/admin/pn-customers-manager-invoice-admin.js', ['jquery', 'wph-trumbowyg', 'pn-cm-chartjs'], PN_CUSTOMERS_MANAGER_VERSION, true);
    wp_localize_script('pn-customers-manager-invoice-admin', 'pnCmInvoiceAdmin', [
      'ajaxUrl' => admin_url('admin-ajax.php'),
      'nonce' => wp_create_nonce('pn-customers-manager-nonce'),
      'invoiceId' => $post->ID,
      'currencySymbol' => get_option('pn_customers_manager_budget_currency_symbol', PN_CUSTOMERS_MANAGER_Post_Type_Budget::default_currency_symbol()),
      'currencyPosition' => get_option('pn_customers_manager_budget_currency_position', PN_CUSTOMERS_MANAGER_Post_Type_Budget::default_currency_position()),
      'defaultHourlyRate' => get_option('pn_customers_manager_budget_default_hourly_rate', '0'),
      'i18n' => [
        'save' => esc_html__('Save', 'pn-customers-manager'),
        'error' => esc_html__('An error occurred.', 'pn-customers-manager'),
        'confirmDelete' => esc_html__('Are you sure you want to delete this item?', 'pn-customers-manager'),
        'confirmSend' => esc_html__('Are you sure you want to send this invoice?', 'pn-customers-manager'),
        'invoiceSent' => esc_html__('Invoice sent successfully.', 'pn-customers-manager'),
        'invoiceRemoved' => esc_html__('Invoice removed successfully.', 'pn-customers-manager'),
        'invoiceDuplicated' => esc_html__('Invoice duplicated successfully.', 'pn-customers-manager'),
        'noDescription' => esc_html__('Please enter a description.', 'pn-customers-manager'),
        'newPhase' => esc_html__('New phase', 'pn-customers-manager'),
        'saveInvoiceFirst' => esc_html__('Save the invoice first, then add items.', 'pn-customers-manager'),
        'aiAnalyzed' => esc_html__('AI analysis completed. Fields have been filled.', 'pn-customers-manager'),
        'aiUploading' => esc_html__('Analyzing with AI…', 'pn-customers-manager'),
        'aiUploadInvalidType' => esc_html__('Please upload a PDF, JPG, or PNG file.', 'pn-customers-manager'),
        'aiUploadTooLarge' => esc_html__('File is too large. Maximum size is 10 MB.', 'pn-customers-manager'),
        'aiUploadNoKey' => esc_html__('No AI API key configured.', 'pn-customers-manager'),
        'importItemsTitle' => esc_html__('Import items from CSV', 'pn-customers-manager'),
        'importDropText' => esc_html__('Drag & drop a CSV file here or click to select', 'pn-customers-manager'),
        'importInvalidFile' => esc_html__('Please select a valid CSV file.', 'pn-customers-manager'),
        'importSuccess' => esc_html__('items imported successfully.', 'pn-customers-manager'),
        'noItemsSelected' => esc_html__('No items selected.', 'pn-customers-manager'),
        'confirmBulkDelete' => esc_html__('Are you sure you want to delete the selected items?', 'pn-customers-manager'),
        'download' => esc_html__('Download', 'pn-customers-manager'),
        'deleteFile' => esc_html__('Delete', 'pn-customers-manager'),
        'analyzeAI' => esc_html__('Analyze with AI', 'pn-customers-manager'),
      ],
    ]);

    $fields = self::pn_cm_invoice_get_fields_meta($post->ID);
    $fields = PN_CUSTOMERS_MANAGER_Settings::pn_customers_manager_filter_cpt_fields($fields, 'pn_cm_invoice');
    foreach ($fields as $pn_customers_manager_field) {
      if (!is_null(PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder($pn_customers_manager_field, 'post', $post->ID))) {
        echo wp_kses(PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder($pn_customers_manager_field, 'post', $post->ID), PN_CUSTOMERS_MANAGER_KSES);
      }
    }
  }

  /**
   * Save Invoice post meta.
   */
  public function pn_cm_invoice_save_post($post_id, $cpt, $update) {
    if ($cpt->post_type == 'pn_cm_invoice' && array_key_exists('pn_cm_invoice_form', $_POST)) {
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
        $existing_number = get_post_meta($post_id, 'pn_cm_invoice_number', true);
        if (empty($existing_number)) {
          $invoice_type_val = !empty($_POST['pn_cm_invoice_type']) ? sanitize_text_field(wp_unslash($_POST['pn_cm_invoice_type'])) : '';
          if ($invoice_type_val === 'expense') {
            // Expenses use the supplier's own invoice number - never auto-generate.
            $supplier_num = !empty($_POST['pn_cm_invoice_supplier_number']) ? sanitize_text_field(wp_unslash($_POST['pn_cm_invoice_supplier_number'])) : '';
            if (!empty($supplier_num)) {
              update_post_meta($post_id, 'pn_cm_invoice_number', $supplier_num);
            }
          } else {
            $manual_number = !empty($_POST['pn_cm_invoice_number']) ? sanitize_text_field(wp_unslash($_POST['pn_cm_invoice_number'])) : '';
            if (!empty($manual_number)) {
              // Manual number provided - check if it already exists on another invoice.
              if (self::pn_cm_invoice_number_exists($manual_number, $post_id)) {
                echo wp_json_encode([
                  'error_key' => 'pn_cm_invoice_number_duplicate',
                  /* translators: %s: the duplicate invoice number */
                  'error_content' => sprintf(esc_html__('Invoice number %s already exists. Please use a different number.', 'pn-customers-manager'), $manual_number),
                ]);
                exit;
              }
              update_post_meta($post_id, 'pn_cm_invoice_number', $manual_number);
            } else {
              // No manual number - auto-generate.
              $invoice_number = self::pn_cm_invoice_generate_number();
              update_post_meta($post_id, 'pn_cm_invoice_number', $invoice_number);
            }
          }
        }

        $existing_token = get_post_meta($post_id, 'pn_cm_invoice_token', true);
        if (empty($existing_token)) {
          $token = self::pn_cm_invoice_generate_token();
          update_post_meta($post_id, 'pn_cm_invoice_token', $token);
        }

        foreach (array_merge(self::pn_cm_invoice_get_fields(), self::pn_cm_invoice_get_fields_meta($post_id)) as $pn_customers_manager_field) {
          if (!empty($pn_customers_manager_field['skip_save'])) {
            continue;
          }

          $pn_customers_manager_input = array_key_exists('input', $pn_customers_manager_field) ? $pn_customers_manager_field['input'] : '';

          if (array_key_exists($pn_customers_manager_field['id'], $_POST) || $pn_customers_manager_input == 'html_multi') {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via pn_customers_manager_sanitizer.
            $pn_customers_manager_value = array_key_exists($pn_customers_manager_field['id'], $_POST) ?
              PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_sanitizer(
                wp_unslash($_POST[$pn_customers_manager_field['id']]),
                $pn_customers_manager_field['input'],
                !empty($pn_customers_manager_field['type']) ? $pn_customers_manager_field['type'] : '',
                $pn_customers_manager_field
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
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via pn_customers_manager_sanitizer in the loop.
                    foreach (wp_unslash($_POST[$pn_customers_manager_field['id']]) as $multi_value) {
                      $multi_array[] = PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_sanitizer(
                        $multi_value,
                        $pn_customers_manager_field['input'],
                        !empty($pn_customers_manager_field['type']) ? $pn_customers_manager_field['type'] : '',
                        $pn_customers_manager_field
                      );
                    }
                    update_post_meta($post_id, $pn_customers_manager_field['id'], $multi_array);
                  } else {
                    update_post_meta($post_id, $pn_customers_manager_field['id'], $pn_customers_manager_value);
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

        $this->pn_cm_invoice_save_items($post_id);
        self::pn_cm_invoice_recalculate_totals($post_id);

        // Attach pending temp file from AI upload zone.
        if ( ! empty( $_POST['pn_cm_invoice_pending_temp_file'] ) ) {
          $temp_name = sanitize_file_name( wp_unslash( $_POST['pn_cm_invoice_pending_temp_file'] ) );
          $dir       = self::get_invoice_files_dir();
          $temp_path = $dir . '/' . basename( $temp_name );
          // Only temp files created by the AI upload (tmp-<hash>.<ext>)
          // with a validated type may be attached.
          $temp_check = file_exists( $temp_path )
            ? wp_check_filetype_and_ext( $temp_path, $temp_name, self::get_allowed_invoice_file_mimes() )
            : [ 'ext' => '', 'type' => '' ];
          if ( file_exists( $temp_path ) && preg_match( '/^tmp-([A-Za-z0-9]+)\.[a-z0-9]+$/', $temp_name, $temp_match ) && ! empty( $temp_check['ext'] ) && ! empty( $temp_check['type'] ) ) {
            $original_name = get_transient( 'pn_cm_invoice_temp_' . $temp_match[1] );
            $original_name = $original_name ? sanitize_file_name( $original_name ) : $temp_name;
            delete_transient( 'pn_cm_invoice_temp_' . $temp_match[1] );
            $unique_hash   = wp_generate_password( 16, false );
            $stored_name   = $post_id . '-' . $unique_hash . '.' . $temp_check['ext'];
            $new_path      = $dir . '/' . $stored_name;
            // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Renaming temp file to permanent within the same directory.
            if ( rename( $temp_path, $new_path ) ) {
              $file_id = self::get_next_file_id( $post_id );
              $entry   = [
                'id'          => $file_id,
                'filename'    => $original_name,
                'stored_name' => $stored_name,
                'size'        => filesize( $new_path ),
                'uploaded_at' => current_time( 'mysql' ),
              ];
              $files   = self::get_invoice_files( $post_id );
              $files[] = $entry;
              self::save_invoice_files( $post_id, $files );
            }
          }
        }
      }
    }
  }

  /**
   * Save invoice items from POST data to post meta.
   */
  private function pn_cm_invoice_save_items($invoice_id) {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in pn_cm_invoice_save_post before calling this method.
    if (!isset($_POST['pn_cm_invoice_item_description']) || !is_array($_POST['pn_cm_invoice_item_description'])) {
      return;
    }

    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified in pn_cm_invoice_save_post before calling this method.
    $descriptions = array_map('sanitize_text_field', wp_unslash($_POST['pn_cm_invoice_item_description']));
    $types        = isset($_POST['pn_cm_invoice_item_type']) ? array_map('sanitize_text_field', wp_unslash($_POST['pn_cm_invoice_item_type'])) : [];
    $quantities   = isset($_POST['pn_cm_invoice_item_quantity']) ? array_map('floatval', wp_unslash($_POST['pn_cm_invoice_item_quantity'])) : [];
    $unit_prices  = isset($_POST['pn_cm_invoice_item_unit_price']) ? array_map('floatval', wp_unslash($_POST['pn_cm_invoice_item_unit_price'])) : [];
    $item_ids     = isset($_POST['pn_cm_invoice_item_id']) ? array_map('intval', wp_unslash($_POST['pn_cm_invoice_item_id'])) : [];
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    $has_any_description = false;
    $new_items = [];

    foreach ($descriptions as $index => $description) {
      if (empty($description)) {
        continue;
      }

      $has_any_description = true;
      $item_id = isset($item_ids[$index]) ? $item_ids[$index] : 0;
      $qty     = isset($quantities[$index]) ? $quantities[$index] : 1;
      $price   = isset($unit_prices[$index]) ? $unit_prices[$index] : 0;
      $type    = isset($types[$index]) ? $types[$index] : 'fixed';

      if (empty($item_id)) {
        $item_id = self::get_next_item_id($invoice_id);
      }

      $new_items[] = [
        'id'          => $item_id,
        'item_type'   => $type,
        'description' => $description,
        'quantity'    => $qty,
        'unit_price'  => $price,
        'total'       => round($qty * $price, 2),
        'sort_order'  => $index,
      ];
    }

    if (!$has_any_description) {
      return;
    }

    self::save_invoice_items($invoice_id, $new_items);
  }

  /**
   * Defines single template for Invoice.
   */
  public function pn_cm_invoice_single_template($single) {
    if (get_post_type() == 'pn_cm_invoice') {
      if (file_exists(PN_CUSTOMERS_MANAGER_DIR . 'templates/public/single-pn_cm_invoice.php')) {
        return PN_CUSTOMERS_MANAGER_DIR . 'templates/public/single-pn_cm_invoice.php';
      }
    }
    return $single;
  }

  /**
   * Get the public URL slug for invoices.
   */
  public static function pn_cm_invoice_get_public_slug() {
    $slug = get_option('pn_customers_manager_invoice_public_slug', 'invoice');
    return !empty($slug) ? sanitize_title($slug) : 'invoice';
  }

  /**
   * Build the public URL for an invoice given its token.
   */
  public static function pn_cm_invoice_get_public_url($token) {
    return home_url(self::pn_cm_invoice_get_public_slug() . '/' . $token);
  }

  /**
   * Check if an invoice number already exists in the database.
   *
   * @param string $number   The invoice number to check.
   * @param int    $exclude_post_id Post ID to exclude from the check (the current invoice).
   * @return bool True if the number already exists on another invoice.
   */
  public static function pn_cm_invoice_number_exists($number, $exclude_post_id = 0) {
    global $wpdb;

    $query = $wpdb->prepare(
      "SELECT pm.post_id FROM {$wpdb->postmeta} pm
       INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
       WHERE pm.meta_key = 'pn_cm_invoice_number'
       AND pm.meta_value = %s
       AND p.post_type = 'pn_cm_invoice'
       AND p.post_status != 'trash'
       AND pm.post_id != %d
       LIMIT 1",
      $number,
      $exclude_post_id
    ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
    return ! empty($wpdb->get_var($query));
  }

  /**
   * Generate a unique random token for the public invoice URL.
   */
  public static function pn_cm_invoice_generate_token() {
    return wp_generate_password(32, false);
  }

  /**
   * Build an invoice number string from the given settings without side effects.
   */
  private static function pn_cm_invoice_build_number($format, $prefix, $padding, $separator, $next, $year, $month) {
    $number_str = str_pad($next, $padding, '0', STR_PAD_LEFT);

    $prefix_part = ($prefix !== '') ? $prefix . $separator : '';

    switch ($format) {
      case 'prefix-year-number':
        return $prefix_part . $year . $separator . $number_str;
      case 'year-number':
        return $year . $separator . $number_str;
      case 'prefix-year/number':
        return $prefix_part . $year . '/' . $number_str;
      case 'year/number':
        return $year . '/' . $number_str;
      case 'prefix-yearmonth-number':
        return $prefix_part . $year . $month . $separator . $number_str;
      case 'prefix-number':
      default:
        return $prefix_part . $number_str;
    }
  }

  /**
   * Preview the next invoice number without incrementing the counter.
   */
  public static function pn_cm_invoice_preview_number() {
    $format        = get_option('pn_customers_manager_invoice_number_format', 'prefix-number');
    $prefix        = get_option('pn_customers_manager_invoice_number_prefix', 'INV');
    $padding       = intval(get_option('pn_customers_manager_invoice_number_padding', 5));
    $separator     = get_option('pn_customers_manager_invoice_number_separator', '-');
    $next          = intval(get_option('pn_customers_manager_invoice_next_number', 1));
    $stored_year   = get_option('pn_customers_manager_invoice_number_year', '');
    $current_year  = gmdate('Y');
    $current_month = gmdate('m');

    $has_year = strpos($format, 'year') !== false;
    if ($has_year && $stored_year !== $current_year) {
      $next = 1;
    }

    return self::pn_cm_invoice_build_number($format, $prefix, $padding, $separator, $next, $current_year, $current_month);
  }

  /**
   * Auto-generate invoice number from settings.
   */
  public static function pn_cm_invoice_generate_number() {
    $format        = get_option('pn_customers_manager_invoice_number_format', 'prefix-number');
    $prefix        = get_option('pn_customers_manager_invoice_number_prefix', 'INV');
    $padding       = intval(get_option('pn_customers_manager_invoice_number_padding', 5));
    $separator     = get_option('pn_customers_manager_invoice_number_separator', '-');
    $next          = intval(get_option('pn_customers_manager_invoice_next_number', 1));
    $stored_year   = get_option('pn_customers_manager_invoice_number_year', '');
    $current_year  = gmdate('Y');
    $current_month = gmdate('m');

    // Year-based reset: if format includes year and year changed, reset counter.
    $has_year = strpos($format, 'year') !== false;
    if ($has_year && $stored_year !== $current_year) {
      $next = 1;
      update_option('pn_customers_manager_invoice_number_year', $current_year);
    }

    $invoice_number = self::pn_cm_invoice_build_number($format, $prefix, $padding, $separator, $next, $current_year, $current_month);

    update_option('pn_customers_manager_invoice_next_number', $next + 1);

    return $invoice_number;
  }

  /**
   * Recalculate totals from items in post meta.
   * All items count (no is_selected filter like Budget).
   */
  public static function pn_cm_invoice_recalculate_totals($invoice_id) {
    $invoice_type = get_post_meta($invoice_id, 'pn_cm_invoice_type', true);

    if ($invoice_type === 'expense') {
      // If expense has items, compute subtotal from them; otherwise use the flat field.
      $expense_items = self::get_invoice_items($invoice_id);
      $items_subtotal = 0;
      $has_items = false;
      if (!empty($expense_items)) {
        foreach ($expense_items as &$ei) {
          if (isset($ei['item_type']) && $ei['item_type'] === 'phase') continue;
          $calc = round(floatval($ei['quantity']) * floatval($ei['unit_price']), 2);
          if (floatval($ei['total']) !== $calc) {
            $ei['total'] = $calc;
          }
          $items_subtotal += $calc;
          $has_items = true;
        }
        unset($ei);
        if ($has_items) {
          update_post_meta($invoice_id, 'pn_cm_invoice_items', $expense_items);
        }
      }

      $subtotal  = $has_items ? $items_subtotal : floatval(get_post_meta($invoice_id, 'pn_cm_invoice_expense_subtotal', true));
      $tax_rate  = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_tax_rate', true));
      $irpf_rate = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_irpf_rate', true));

      $discount_amount = 0;
      $tax_amount      = $subtotal * $tax_rate / 100;
      $irpf_amount     = $subtotal * $irpf_rate / 100;
      $total           = $subtotal + $tax_amount - $irpf_amount;

      update_post_meta($invoice_id, 'pn_cm_invoice_subtotal', round($subtotal, 2));
      update_post_meta($invoice_id, 'pn_cm_invoice_discount_amount', 0);
      update_post_meta($invoice_id, 'pn_cm_invoice_tax_amount', round($tax_amount, 2));
      update_post_meta($invoice_id, 'pn_cm_invoice_irpf_amount', round($irpf_amount, 2));
      update_post_meta($invoice_id, 'pn_cm_invoice_total', round($total, 2));
      // Also sync the expense_subtotal field with computed value.
      if ($has_items) {
        update_post_meta($invoice_id, 'pn_cm_invoice_expense_subtotal', round($subtotal, 2));
      }
      return;
    }

    $items = self::get_invoice_items($invoice_id);

    $changed = false;
    foreach ($items as &$item) {
      if (isset($item['item_type']) && $item['item_type'] === 'phase') {
        continue;
      }
      $calc = round(floatval($item['quantity']) * floatval($item['unit_price']), 2);
      if (floatval($item['total']) !== $calc) {
        $item['total'] = $calc;
        $changed = true;
      }
    }
    unset($item);
    if ($changed) {
      update_post_meta($invoice_id, 'pn_cm_invoice_items', $items);
    }

    $subtotal = 0;
    foreach ($items as $item) {
      if (isset($item['item_type']) && $item['item_type'] === 'phase') {
        continue;
      }
      $subtotal += floatval($item['quantity']) * floatval($item['unit_price']);
    }

    $tax_rate      = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_tax_rate', true));
    $discount_rate = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_discount_rate', true));
    $irpf_rate     = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_irpf_rate', true));

    $discount_amount     = $subtotal * $discount_rate / 100;
    $base_after_discount = $subtotal - $discount_amount;
    $tax_amount          = $base_after_discount * $tax_rate / 100;
    $irpf_amount         = $base_after_discount * $irpf_rate / 100;
    $total               = $base_after_discount + $tax_amount - $irpf_amount;

    update_post_meta($invoice_id, 'pn_cm_invoice_subtotal', round($subtotal, 2));
    update_post_meta($invoice_id, 'pn_cm_invoice_discount_amount', round($discount_amount, 2));
    update_post_meta($invoice_id, 'pn_cm_invoice_tax_amount', round($tax_amount, 2));
    update_post_meta($invoice_id, 'pn_cm_invoice_irpf_amount', round($irpf_amount, 2));
    update_post_meta($invoice_id, 'pn_cm_invoice_total', round($total, 2));
  }

  /**
   * Render admin items editor (no Optional column).
   */
  private function render_admin_items_editor($invoice_id) {
    $items = ! empty( $invoice_id ) ? self::get_invoice_items( $invoice_id ) : [];

    ob_start();
    ?>
      <div class="pn-customers-manager-invoice-items-editor" data-pn_cm_invoice-id="<?php echo esc_attr($invoice_id); ?>">
        <table class="pn-customers-manager-invoice-items-table pn-customers-manager-width-100-percent">
          <thead>
            <tr>
              <th class="pn-customers-manager-invoice-col-drag"></th>
              <th class="pn-customers-manager-invoice-col-description"><?php esc_html_e('Description', 'pn-customers-manager'); ?></th>
              <th class="pn-customers-manager-invoice-col-type"><?php esc_html_e('Type', 'pn-customers-manager'); ?></th>
              <th class="pn-customers-manager-invoice-col-quantity"><?php esc_html_e('Qty', 'pn-customers-manager'); ?></th>
              <th class="pn-customers-manager-invoice-col-price"><?php esc_html_e('Unit price', 'pn-customers-manager'); ?></th>
              <th class="pn-customers-manager-invoice-col-total"><?php esc_html_e('Total', 'pn-customers-manager'); ?></th>
              <th class="pn-customers-manager-invoice-col-actions"></th>
            </tr>
          </thead>
          <tbody class="pn-customers-manager-invoice-items-body">
            <?php if (!empty($items)): ?>
              <?php foreach ($items as $item): ?>
                <?php if ($item['item_type'] === 'phase'): ?>
                  <tr class="pn-customers-manager-invoice-item-row pn-customers-manager-invoice-item-phase" data-item-id="<?php echo esc_attr($item['id']); ?>">
                    <td class="pn-customers-manager-invoice-col-drag">
                      <i class="material-icons-outlined pn-customers-manager-cursor-grab pn-customers-manager-vertical-align-middle">drag_indicator</i>
                      <input type="hidden" name="pn_cm_invoice_item_id[]" value="<?php echo esc_attr($item['id']); ?>" />
                      <input type="hidden" name="pn_cm_invoice_item_type[]" value="phase" />
                      <input type="hidden" name="pn_cm_invoice_item_quantity[]" value="0" />
                      <input type="hidden" name="pn_cm_invoice_item_unit_price[]" value="0" />
                    </td>
                    <td colspan="5" class="pn-customers-manager-invoice-col-description">
                      <input type="text" name="pn_cm_invoice_item_description[]" class="pn-customers-manager-input pn-customers-manager-width-100-percent pn-customers-manager-invoice-phase-input" value="<?php echo esc_attr($item['description']); ?>" />
                    </td>
                    <td class="pn-customers-manager-invoice-col-actions">
                      <a href="#" class="pn-cm-invoice-row-edit pn-customers-manager-text-decoration-none" title="<?php esc_attr_e('Edit', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Edit', 'pn-customers-manager'); ?>">
                        <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-cursor-pointer">edit</i>
                      </a>
                      <a href="#" class="pn-cm-invoice-row-delete pn-customers-manager-text-decoration-none" title="<?php esc_attr_e('Delete', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Delete', 'pn-customers-manager'); ?>">
                        <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-cursor-pointer">delete</i>
                      </a>
                    </td>
                  </tr>
                <?php else: ?>
                  <tr class="pn-customers-manager-invoice-item-row" data-item-id="<?php echo esc_attr($item['id']); ?>">
                    <td class="pn-customers-manager-invoice-col-drag">
                      <i class="material-icons-outlined pn-customers-manager-cursor-grab pn-customers-manager-vertical-align-middle">drag_indicator</i>
                      <input type="hidden" name="pn_cm_invoice_item_id[]" value="<?php echo esc_attr($item['id']); ?>" />
                    </td>
                    <td class="pn-customers-manager-invoice-col-description">
                      <input type="text" name="pn_cm_invoice_item_description[]" class="pn-customers-manager-input pn-customers-manager-width-100-percent" value="<?php echo esc_attr($item['description']); ?>" />
                    </td>
                    <td class="pn-customers-manager-invoice-col-type">
                      <select name="pn_cm_invoice_item_type[]" class="pn-customers-manager-select">
                        <option value="hours" <?php selected($item['item_type'], 'hours'); ?>><?php esc_html_e('Hours', 'pn-customers-manager'); ?></option>
                        <option value="fixed" <?php selected($item['item_type'], 'fixed'); ?>><?php esc_html_e('Fixed', 'pn-customers-manager'); ?></option>
                      </select>
                    </td>
                    <td class="pn-customers-manager-invoice-col-quantity">
                      <input type="number" name="pn_cm_invoice_item_quantity[]" class="pn-customers-manager-input pn-customers-manager-invoice-item-quantity" value="<?php echo esc_attr($item['quantity']); ?>" step="0.01" />
                    </td>
                    <td class="pn-customers-manager-invoice-col-price">
                      <input type="number" name="pn_cm_invoice_item_unit_price[]" class="pn-customers-manager-input pn-customers-manager-invoice-item-unit-price" value="<?php echo esc_attr($item['unit_price']); ?>" step="0.01" />
                    </td>
                    <td class="pn-customers-manager-invoice-col-total">
                      <span class="pn-customers-manager-invoice-item-line-total"><?php echo esc_html(self::format_currency(floatval($item['quantity']) * floatval($item['unit_price']))); ?></span>
                    </td>
                    <td class="pn-customers-manager-invoice-col-actions">
                      <a href="#" class="pn-cm-invoice-row-edit pn-customers-manager-text-decoration-none" title="<?php esc_attr_e('Edit', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Edit', 'pn-customers-manager'); ?>">
                        <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-cursor-pointer">edit</i>
                      </a>
                      <a href="#" class="pn-cm-invoice-row-delete pn-customers-manager-text-decoration-none" title="<?php esc_attr_e('Delete', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Delete', 'pn-customers-manager'); ?>">
                        <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-cursor-pointer">delete</i>
                      </a>
                    </td>
                  </tr>
                <?php endif; ?>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>

        <div class="pn-customers-manager-text-align-right pn-customers-manager-mt-15">
          <a href="#" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-invoice-add-phase">
            <i class="material-icons-outlined">segment</i>
            <?php esc_html_e('Add phase', 'pn-customers-manager'); ?>
          </a>
          <a href="#" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-invoice-add-item">
            <i class="material-icons-outlined">add</i>
            <?php esc_html_e('Add item', 'pn-customers-manager'); ?>
          </a>
        </div>
      </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Render totals display.
   */
  private function render_totals_display($invoice_id) {
    $subtotal = ! empty( $invoice_id ) ? floatval(get_post_meta($invoice_id, 'pn_cm_invoice_subtotal', true)) : 0;
    $discount_amount = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_discount_amount', true));
    $discount_rate = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_discount_rate', true));
    $tax_amount = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_tax_amount', true));
    $tax_rate = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_tax_rate', true));
    $irpf_amount = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_irpf_amount', true));
    $irpf_rate = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_irpf_rate', true));
    $total = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_total', true));

    ob_start();
    ?>
      <div class="pn-customers-manager-invoice-totals">
        <table class="pn-customers-manager-width-100-percent">
          <tr>
            <td class="pn-customers-manager-text-align-right"><strong><?php esc_html_e('Subtotal', 'pn-customers-manager'); ?></strong></td>
            <td class="pn-customers-manager-text-align-right pn-customers-manager-invoice-totals-value" id="pn-cm-invoice-admin-subtotal"><?php echo esc_html(self::format_currency($subtotal)); ?></td>
          </tr>
          <?php if ($discount_rate > 0): ?>
            <tr>
              <td class="pn-customers-manager-text-align-right"><strong><?php /* translators: %s is the discount percentage value. */ echo esc_html(sprintf(__('Discount (%s%%)', 'pn-customers-manager'), number_format($discount_rate, 2))); ?></strong></td>
              <td class="pn-customers-manager-text-align-right pn-customers-manager-invoice-totals-value" id="pn-cm-invoice-admin-discount">-<?php echo esc_html(self::format_currency($discount_amount)); ?></td>
            </tr>
          <?php endif; ?>
          <?php if ($tax_rate > 0): ?>
            <tr>
              <td class="pn-customers-manager-text-align-right"><strong><?php /* translators: %s is the tax percentage value. */ echo esc_html(sprintf(__('Tax (%s%%)', 'pn-customers-manager'), number_format($tax_rate, 2))); ?></strong></td>
              <td class="pn-customers-manager-text-align-right pn-customers-manager-invoice-totals-value" id="pn-cm-invoice-admin-tax"><?php echo esc_html(self::format_currency($tax_amount)); ?></td>
            </tr>
          <?php endif; ?>
          <?php if ($irpf_rate > 0): ?>
            <tr>
              <td class="pn-customers-manager-text-align-right"><strong><?php /* translators: %s is the IRPF (income tax withholding) percentage value. */ echo esc_html(sprintf(__('IRPF (%s%%)', 'pn-customers-manager'), number_format($irpf_rate, 2))); ?></strong></td>
              <td class="pn-customers-manager-text-align-right pn-customers-manager-invoice-totals-value" id="pn-cm-invoice-admin-irpf">-<?php echo esc_html(self::format_currency($irpf_amount)); ?></td>
            </tr>
          <?php endif; ?>
          <tr class="pn-customers-manager-invoice-total-row">
            <td class="pn-customers-manager-text-align-right"><strong><?php esc_html_e('Total', 'pn-customers-manager'); ?></strong></td>
            <td class="pn-customers-manager-text-align-right pn-customers-manager-invoice-totals-value" id="pn-cm-invoice-admin-total"><strong><?php echo esc_html(self::format_currency($total)); ?></strong></td>
          </tr>
        </table>
      </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Render public link section.
   */
  private function render_public_link($invoice_id) {
    if (empty($invoice_id)) {
      return '<p class="pn-customers-manager-m-0">' . esc_html__('Save the invoice first to generate a public link.', 'pn-customers-manager') . '</p>';
    }

    $token = get_post_meta($invoice_id, 'pn_cm_invoice_token', true);

    if (empty($token)) {
      return '<p class="pn-customers-manager-m-0">' . esc_html__('No token generated yet. Save the invoice to generate one.', 'pn-customers-manager') . '</p>';
    }

    $public_url = self::pn_cm_invoice_get_public_url($token);

    ob_start();
    ?>
      <div class="pn-customers-manager-invoice-public-link">
        <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
          <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-80-percent">
            <input type="text" class="pn-customers-manager-input pn-customers-manager-width-100-percent pn-customers-manager-invoice-public-url" value="<?php echo esc_attr($public_url); ?>" readonly />
          </div>
          <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
            <a href="#" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-btn-copy" data-pn-customers-manager-copy-text="<?php echo esc_attr($public_url); ?>">
              <i class="material-icons-outlined pn-customers-manager-vertical-align-middle">content_copy</i>
              <?php esc_html_e('Copy', 'pn-customers-manager'); ?>
            </a>
          </div>
        </div>
      </div>
    <?php
    return ob_get_clean();
  }

  // â”€â”€ Post meta helpers â”€â”€

  /**
   * Get invoice items from post meta.
   */
  public static function get_invoice_items($invoice_id) {
    $items = get_post_meta($invoice_id, 'pn_cm_invoice_items', true);
    if (empty($items) || !is_array($items)) {
      return [];
    }
    usort($items, function ($a, $b) {
      return intval($a['sort_order']) - intval($b['sort_order']);
    });
    return $items;
  }

  /**
   * Render a self-contained HTML document for an invoice, suitable for PDF generation via DOMPDF.
   * Uses the actual public template to ensure visual parity with the browser-printed PDF.
   *
   * @param int $invoice_id The invoice post ID.
   * @return string Full HTML document string.
   */
  public static function render_invoice_pdf_html( $invoice_id ) {
    // Set the query var that the template reads.
    set_query_var( 'pn_cm_invoice_id', $invoice_id );

    // Capture the template output.
    ob_start();
    include PN_CUSTOMERS_MANAGER_DIR . 'templates/public/single-pn_cm_invoice.php';
    $html = ob_get_clean();

    // Load the invoice CSS and inline it into the document.
    $css_path = PN_CUSTOMERS_MANAGER_DIR . 'assets/css/pn-customers-manager-invoice.css';
    $css      = '';
    if ( file_exists( $css_path ) ) {
      // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local plugin CSS file for PDF generation.
      $css = file_get_contents( $css_path );
    }

    // Extract @media print rules and apply them as normal rules (DOMPDF doesn't handle @media print well).
    if ( preg_match_all( '/@media\s+print\s*\{((?:[^{}]*|\{[^{}]*\})*)\}/s', $css, $matches ) ) {
      foreach ( $matches[1] as $print_rules ) {
        $css .= "\n" . $print_rules;
      }
    }

    // ── DOMPDF-specific CSS overrides ──────────────────────────────────────
    // DOMPDF has very limited flexbox support, so we override all flex
    // layouts with float/table-based alternatives.
    $css .= '
      /* --- Hide interactive/non-printable elements --- */
      .pn-cm-invoice-print-btn-wrapper,
      .pn-cm-invoice-admin-buttons,
      .pn-cm-invoice-sticky-totals,
      .pn-cm-invoice-payments,
      .pn-cm-invoice-files-section,
      .pn-cm-admin-nav,
      .pn-cm-invoice-status-select,
      .pn-cm-invoice-col-drag,
      .pn-cm-invoice-col-actions,
      .pn-cm-invoice-field-edit,
      .pn-cm-invoice-status-wrapper select,
      .pn-cm-invoice-client-notes .pn-cm-invoice-field-empty { display: none !important; }

      /* --- Base reset --- */
      body {
        margin: 0 !important; padding: 0 !important;
        background: #fff !important;
        font-family: DejaVu Sans, sans-serif !important;
        font-size: 12px !important;
        line-height: 1.5 !important;
        color: #333 !important;
      }
      /* Hide all body children except wrapper */
      body > *:not(.pn-cm-invoice-wrapper) { display: none !important; }

      .pn-cm-invoice-wrapper {
        max-width: 100% !important; padding: 30px !important;
        box-shadow: none !important; margin: 0 !important;
        border-radius: 0 !important; background: #fff !important;
      }

      /* --- Material Icons: hide icon text, DOMPDF can not load the font --- */
      i.material-icons-outlined,
      .material-icons-outlined { display: none !important; }

      /* --- Header: two-column via table --- */
      .pn-cm-invoice-header {
        display: table !important; width: 100% !important;
        border-collapse: collapse !important;
        margin-bottom: 25px !important; padding-bottom: 18px !important;
        border-bottom: 2px solid #333 !important;
      }
      .pn-cm-invoice-header-company {
        display: table-cell !important; width: 60% !important;
        vertical-align: top !important;
      }
      .pn-cm-invoice-header-meta {
        display: table-cell !important; width: 40% !important;
        text-align: right !important; vertical-align: top !important;
      }
      .pn-cm-invoice-logo {
        max-width: 60px !important; max-height: 60px !important;
        margin-bottom: 8px !important; display: block !important;
      }
      .pn-cm-invoice-company-info { display: block !important; }
      .pn-cm-invoice-company-info h2 {
        margin: 0 0 4px !important; font-size: 16px !important;
      }
      .pn-cm-invoice-company-info p {
        margin: 0 0 2px !important; font-size: 11px !important; color: #666 !important;
      }
      .pn-cm-invoice-header-meta h1 {
        margin: 0 0 8px !important; font-size: 20px !important; color: #333 !important;
      }
      .pn-cm-invoice-status {
        display: inline-block !important; padding: 3px 10px !important;
        border-radius: 4px !important; font-size: 11px !important; font-weight: 600 !important;
      }
      /* QR code in header */
      .pn-cm-invoice-qr-code {
        display: block !important; margin-top: 8px !important;
      }
      .pn-cm-invoice-qr-code img {
        width: 54px !important; height: 54px !important;
      }

      /* --- Info row: Bill To + Details side by side --- */
      .pn-cm-invoice-info-row {
        display: table !important; width: 100% !important;
        border-collapse: separate !important; border-spacing: 10px 0 !important;
        margin: 20px -10px !important;
      }
      .pn-cm-invoice-info-block {
        display: table-cell !important; width: 50% !important;
        vertical-align: top !important;
        background: #f9f9f9 !important; padding: 12px 15px !important;
        border: 1px solid #ddd !important; border-radius: 4px !important;
      }
      .pn-cm-invoice-info-block h3 {
        margin: 0 0 8px !important; font-size: 10px !important;
        text-transform: uppercase !important; letter-spacing: 0.5px !important;
        color: #999 !important;
      }
      .pn-cm-invoice-info-block p {
        margin: 0 0 3px !important; font-size: 12px !important;
      }

      /* --- Client notes --- */
      .pn-cm-invoice-client-notes {
        background: #f8f9fa !important; border-left: 3px solid #0a6cba !important;
        padding: 12px 16px !important; margin-bottom: 20px !important;
      }

      /* --- Items section: full width --- */
      .pn-cm-invoice-items-section { width: 100% !important; }
      .pn-cm-invoice-items-list { width: 100% !important; }

      .pn-cm-invoice-item-row {
        display: block !important; width: 100% !important;
        padding: 10px 15px !important;
        border: 1px solid #ddd !important; border-radius: 4px !important;
        margin-bottom: 8px !important; background: #fff !important;
        page-break-inside: avoid !important;
      }
      .pn-cm-invoice-item-content {
        display: block !important; width: 100% !important;
      }
      .pn-cm-invoice-item-title {
        display: block !important; margin-bottom: 4px !important;
      }
      .pn-cm-invoice-col-desc {
        font-weight: 600 !important; font-size: 12px !important; color: #222 !important;
      }

      /* Item meta: table layout for qty / price / total */
      .pn-cm-invoice-item-meta {
        display: table !important; width: 100% !important;
        font-size: 11px !important; color: #555 !important;
      }
      .pn-cm-invoice-item-meta > span {
        display: table-cell !important;
      }
      .pn-cm-invoice-col-type { display: none !important; }
      .pn-cm-invoice-col-qty {
        width: 50px !important; text-align: left !important;
      }
      .pn-cm-invoice-col-price {
        text-align: left !important;
      }
      .pn-cm-invoice-col-total {
        text-align: right !important; font-weight: 700 !important; color: #333 !important;
      }

      /* Phase groups */
      .pn-cm-invoice-phase-group { page-break-inside: avoid !important; }
      .pn-cm-invoice-item-phase {
        background: #f5f5f5 !important; border-radius: 4px !important;
        padding: 8px 14px !important; font-weight: 700 !important;
      }
      .pn-cm-invoice-phase-toggle { display: none !important; }
      .pn-cm-invoice-phase-items {
        padding-left: 0 !important;
      }

      /* --- Totals: right-aligned block --- */
      .pn-cm-invoice-totals {
        width: 50% !important; margin-left: 50% !important;
        page-break-inside: avoid !important;
        margin-top: 20px !important; margin-bottom: 20px !important;
      }
      .pn-cm-invoice-totals-row {
        display: table !important; width: 100% !important;
        padding: 5px 0 !important; font-size: 12px !important;
        border-bottom: 1px solid #eee !important; color: #333 !important;
      }
      .pn-cm-invoice-totals-row > span {
        display: table-cell !important;
      }
      .pn-cm-invoice-totals-row > span:last-child {
        text-align: right !important;
      }
      .pn-cm-invoice-totals-total {
        border-top: 2px solid #333 !important; border-bottom: none !important;
        margin-top: 6px !important; padding-top: 8px !important;
        font-weight: 700 !important; font-size: 14px !important;
      }

      /* --- Footer image --- */
      .pn-cm-invoice-footer-image { margin: 20px 0 !important; text-align: center !important; }
      .pn-cm-invoice-footer-image img { max-width: 100% !important; }

      /* --- Status messages (Paid / Cancelled) --- */
      .pn-cm-invoice-status-message {
        padding: 10px 15px !important; border-radius: 6px !important;
        margin: 15px 0 !important; font-size: 12px !important;
        page-break-inside: avoid !important;
      }
      .pn-cm-invoice-status-paid-msg {
        background: #d4edda !important; color: #155724 !important;
        border: 1px solid #c3e6cb !important;
      }
      .pn-cm-invoice-status-cancelled-msg {
        background: #f8d7da !important; color: #721c24 !important;
        border: 1px solid #f5c6cb !important;
      }
      /* Show check/cancel icon as inline text symbol instead of Material Icon */
      .pn-cm-invoice-status-message .pn-cm-pdf-icon {
        display: inline !important; font-style: normal !important;
        margin-right: 6px !important;
      }

      /* --- Payment details --- */
      .pn-cm-invoice-payment-details {
        background: #f9f9f9 !important; border: 1px solid #ddd !important;
        border-radius: 6px !important; padding: 15px 20px !important;
        margin: 15px 0 !important; page-break-inside: avoid !important;
      }
      .pn-cm-invoice-payment-details h3 {
        margin: 0 0 8px !important; font-size: 14px !important;
      }

      /* --- Terms --- */
      .pn-cm-invoice-terms {
        border: 1px solid #ddd !important; border-radius: 6px !important;
        padding: 15px 20px !important; margin: 15px 0 !important;
        page-break-inside: avoid !important;
      }
      .pn-cm-invoice-terms h3 {
        margin: 0 0 8px !important; font-size: 14px !important;
      }

      /* --- Footer text --- */
      .pn-cm-invoice-footer-text {
        font-size: 9px !important; color: #999 !important;
        text-align: center !important; border-top: 1px solid #eee !important;
        padding-top: 15px !important; margin-top: 20px !important;
      }

      /* Reset any @media queries that DOMPDF ignores */
      @page { margin: 15mm 12mm; size: A4; }
    ';

    // ── HTML post-processing ───────────────────────────────────────────────

    // Remove all <script> tags (DOMPDF doesn't execute JS).
    $html = preg_replace( '/<script\b[^>]*>.*?<\/script>/is', '', $html );

    // Remove all <link rel="stylesheet"> tags (we inline our own CSS).
    $html = preg_replace( '/<link\b[^>]*rel=["\']stylesheet["\'][^>]*>/i', '', $html );

    // Remove any existing <style> blocks from wp_head/wp_footer.
    $html = preg_replace( '/<style\b[^>]*>.*?<\/style>/is', '', $html );

    // Remove all <i class="material-icons-outlined"> tags entirely (they render as text in DOMPDF).
    $html = preg_replace( '/<i\s+class="material-icons-outlined[^"]*"[^>]*>[^<]*<\/i>/i', '', $html );

    // Replace status message icons with UTF-8 symbols.
    $html = preg_replace(
      '/<div class="pn-cm-invoice-status-message pn-cm-invoice-status-paid-msg">\s*/i',
      '<div class="pn-cm-invoice-status-message pn-cm-invoice-status-paid-msg"><span class="pn-cm-pdf-icon">&#10004;</span> ',
      $html
    );
    $html = preg_replace(
      '/<div class="pn-cm-invoice-status-message pn-cm-invoice-status-cancelled-msg">\s*/i',
      '<div class="pn-cm-invoice-status-message pn-cm-invoice-status-cancelled-msg"><span class="pn-cm-pdf-icon">&#10006;</span> ',
      $html
    );

    // No QR image in the PDF: generating one would require either a
    // third-party image service (not allowed: no runtime offloading, and
    // it would leak the public invoice URL) or a server-side QR library,
    // which is not bundled. Print the public URL instead; the web view
    // still shows a locally generated QR code.
    $invoice_token = get_post_meta( $invoice_id, 'pn_cm_invoice_token', true );
    if ( ! empty( $invoice_token ) && get_option( 'pn_cm_invoice_qr_code' ) ) {
      $invoice_url = self::pn_cm_invoice_get_public_url( $invoice_token );
      $qr_url_tag  = '<span style="font-size:7pt;word-break:break-all;">' . esc_html( $invoice_url ) . '</span>';
      // Replace the empty QR div with the public invoice URL.
      $html = preg_replace(
        '/<div\s+class="pn-cm-invoice-qr-code"\s+id="pn-cm-invoice-qr"><\/div>/i',
        '<div class="pn-cm-invoice-qr-code" id="pn-cm-invoice-qr">' . $qr_url_tag . '</div>',
        $html
      );
    }

    // Inject our CSS into the <head>.
    $style_tag = '<style>' . $css . '</style>';
    $html      = preg_replace( '/<\/head>/i', $style_tag . '</head>', $html );

    return $html;
  }

  /**
   * Build the PDF filename for an invoice, matching the browser print title format.
   *
   * @param int $invoice_id The invoice post ID.
   * @return string Sanitized filename (without extension).
   */
  public static function get_invoice_pdf_filename( $invoice_id ) {
    $invoice_number = get_post_meta( $invoice_id, 'pn_cm_invoice_number', true );
    $invoice_date   = get_post_meta( $invoice_id, 'pn_cm_invoice_date', true );
    $invoice_type   = get_post_meta( $invoice_id, 'pn_cm_invoice_type', true );
    $pn_cm_pdf_raw     = get_post_meta( $invoice_id, 'pn_cm_invoice_organization_id', true );
    $pn_cm_pdf_parsed  = PN_CUSTOMERS_MANAGER_Post_Type_Budget::parse_client_selector_value( $pn_cm_pdf_raw );
    $pn_cm_pdf_billing = PN_CUSTOMERS_MANAGER_Post_Type_Budget::get_billing_data( $pn_cm_pdf_parsed['type'], $pn_cm_pdf_parsed['id'] );
    $org_name          = $pn_cm_pdf_billing['name'];

    if ( 'expense' === $invoice_type ) {
      $supplier_number = get_post_meta( $invoice_id, 'pn_cm_invoice_supplier_number', true );
      $number          = ! empty( $supplier_number ) ? $supplier_number : $invoice_number;
    } else {
      $number = $invoice_number;
    }

    // Match the <title> format from the public template: "{date} {org} Invoice {number}"
    $parts = array();
    if ( ! empty( $invoice_date ) ) {
      $parts[] = $invoice_date;
    }
    if ( ! empty( $org_name ) ) {
      $parts[] = $org_name;
    }
    /* translators: %s: invoice reference number */
    $parts[] = sprintf( __( 'Invoice %s', 'pn-customers-manager' ), $number );

    return sanitize_file_name( implode( ' ', $parts ) );
  }

  /**
   * Save invoice items to post meta.
   */
  public static function save_invoice_items($invoice_id, $items) {
    foreach ($items as &$item) {
      if (isset($item['item_type']) && $item['item_type'] === 'phase') {
        $item['total'] = 0;
      } else {
        $item['total'] = round(floatval($item['quantity']) * floatval($item['unit_price']), 2);
      }
    }
    unset($item);
    update_post_meta($invoice_id, 'pn_cm_invoice_items', $items);
  }

  /**
   * Get a single invoice item by its ID.
   */
  public static function get_invoice_item($invoice_id, $item_id) {
    $items = self::get_invoice_items($invoice_id);
    foreach ($items as $item) {
      if (intval($item['id']) === intval($item_id)) {
        return $item;
      }
    }
    return null;
  }

  /**
   * Get and increment next item ID counter.
   */
  public static function get_next_item_id($invoice_id) {
    $next = intval(get_post_meta($invoice_id, 'pn_cm_invoice_next_item_id', true));
    if ($next < 1) {
      $next = 1;
    }
    update_post_meta($invoice_id, 'pn_cm_invoice_next_item_id', $next + 1);
    return $next;
  }

  /**
   * Add a new item to an invoice.
   */
  public static function add_invoice_item($invoice_id, $data) {
    $items    = self::get_invoice_items($invoice_id);
    $new_id   = self::get_next_item_id($invoice_id);
    $max_sort = 0;
    foreach ($items as $item) {
      if (intval($item['sort_order']) > $max_sort) {
        $max_sort = intval($item['sort_order']);
      }
    }

    $new_item = [
      'id'          => $new_id,
      'item_type'   => isset($data['item_type']) ? $data['item_type'] : 'fixed',
      'description' => isset($data['description']) ? $data['description'] : '',
      'quantity'    => isset($data['quantity']) ? floatval($data['quantity']) : 1,
      'unit_price'  => isset($data['unit_price']) ? floatval($data['unit_price']) : 0,
      'total'       => 0,
      'sort_order'  => isset($data['sort_order']) ? intval($data['sort_order']) : $max_sort + 1,
    ];
    $new_item['total'] = round($new_item['quantity'] * $new_item['unit_price'], 2);

    $items[] = $new_item;
    self::save_invoice_items($invoice_id, $items);

    return $new_id;
  }

  /**
   * Update an existing invoice item.
   */
  public static function update_invoice_item($invoice_id, $item_id, $data) {
    $items = self::get_invoice_items($invoice_id);
    $found = false;
    foreach ($items as &$item) {
      if (intval($item['id']) === intval($item_id)) {
        foreach ($data as $key => $value) {
          $item[$key] = $value;
        }
        $found = true;
        break;
      }
    }
    unset($item);
    if ($found) {
      self::save_invoice_items($invoice_id, $items);
    }
    return $found;
  }

  /**
   * Delete an invoice item.
   */
  public static function delete_invoice_item($invoice_id, $item_id) {
    $items    = self::get_invoice_items($invoice_id);
    $filtered = array_values(array_filter($items, function ($item) use ($item_id) {
      return intval($item['id']) !== intval($item_id);
    }));
    if (count($filtered) < count($items)) {
      self::save_invoice_items($invoice_id, $filtered);
      return true;
    }
    return false;
  }

  /**
   * Format amount with currency symbol from settings (shared with budget).
   */
  public static function format_currency($amount) {
    return PN_CUSTOMERS_MANAGER_Post_Type_Budget::format_currency($amount);
  }

  // â”€â”€ Invoice files (deliverables) â”€â”€

  /**
   * Get the protected upload directory for invoice files.
   * Creates the directory with .htaccess protection on first call.
   */
  public static function get_invoice_files_dir() {
    $upload_dir = wp_upload_dir();
    $dir = $upload_dir['basedir'] . '/pn-cm-invoice-files';
    if ( ! file_exists( $dir ) ) {
      wp_mkdir_p( $dir );
    }
    // Ensure protections also on pre-existing directories.
    if ( ! file_exists( $dir . '/.htaccess' ) ) {
      file_put_contents( $dir . '/.htaccess', "deny from all\n" );
    }
    if ( ! file_exists( $dir . '/index.php' ) ) {
      file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" );
    }
    if ( ! file_exists( $dir . '/index.html' ) ) {
      file_put_contents( $dir . '/index.html', '' );
    }
    return $dir;
  }

  /**
   * Allowlist of file types accepted as invoice attachments.
   * Deliberately excludes svg, html, php, zip and anything executable.
   *
   * @return array<string,string> Extension => MIME type.
   */
  public static function get_allowed_invoice_file_mimes() {
    return [
      'pdf'  => 'application/pdf',
      'jpg'  => 'image/jpeg',
      'jpeg' => 'image/jpeg',
      'png'  => 'image/png',
      'webp' => 'image/webp',
      'doc'  => 'application/msword',
      'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
      'xls'  => 'application/vnd.ms-excel',
      'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      'csv'  => 'text/csv',
      'txt'  => 'text/plain',
    ];
  }

  /**
   * Get invoice files from post meta.
   */
  public static function get_invoice_files( $invoice_id ) {
    $files = get_post_meta( $invoice_id, 'pn_cm_invoice_files', true );
    if ( empty( $files ) || ! is_array( $files ) ) {
      return [];
    }
    return $files;
  }

  /**
   * Save invoice files to post meta.
   */
  public static function save_invoice_files( $invoice_id, $files ) {
    update_post_meta( $invoice_id, 'pn_cm_invoice_files', $files );
  }

  /**
   * Get and increment next file ID counter.
   */
  public static function get_next_file_id( $invoice_id ) {
    $next = intval( get_post_meta( $invoice_id, 'pn_cm_invoice_next_file_id', true ) );
    if ( $next < 1 ) {
      $next = 1;
    }
    update_post_meta( $invoice_id, 'pn_cm_invoice_next_file_id', $next + 1 );
    return $next;
  }

  /**
   * Add a file to an invoice from $_FILES upload data.
   *
   * @param int   $invoice_id
   * @param array $file_data  Entry from $_FILES.
   * @return array|WP_Error   File entry on success.
   */
  public static function add_invoice_file( $invoice_id, $file_data ) {
    if ( empty( $file_data['name'] ) || empty( $file_data['tmp_name'] ) || ! isset( $file_data['error'] ) || $file_data['error'] !== UPLOAD_ERR_OK ) {
      return new \WP_Error( 'upload_error', __( 'File upload failed.', 'pn-customers-manager' ) );
    }

    $max_bytes = (int) apply_filters( 'pn_cm_invoice_file_max_bytes', 10 * MB_IN_BYTES );
    if ( empty( $file_data['size'] ) || (int) $file_data['size'] > $max_bytes ) {
      return new \WP_Error( 'file_too_large', __( 'File is too large.', 'pn-customers-manager' ) );
    }

    // Validate extension AND real MIME type against the allowlist, so a
    // renamed executable (e.g. shell.php, or a PDF named .php) is rejected.
    $check = wp_check_filetype_and_ext( $file_data['tmp_name'], $file_data['name'], self::get_allowed_invoice_file_mimes() );
    if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
      return new \WP_Error( 'file_type_not_allowed', __( 'File type not allowed.', 'pn-customers-manager' ) );
    }

    $dir = self::get_invoice_files_dir();
    $original_name = sanitize_file_name( $file_data['name'] );
    // Stored name carries only the validated extension, never the original
    // one, so double extensions cannot smuggle an executable suffix.
    $stored_name   = $invoice_id . '-' . wp_generate_password( 16, false ) . '.' . $check['ext'];
    $dest_path     = $dir . '/' . $stored_name;

    // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- move_uploaded_file is the standard PHP function for handling uploads.
    if ( ! move_uploaded_file( $file_data['tmp_name'], $dest_path ) ) {
      return new \WP_Error( 'move_error', __( 'Could not save the file.', 'pn-customers-manager' ) );
    }

    $file_id = self::get_next_file_id( $invoice_id );
    $entry = [
      'id'          => $file_id,
      'filename'    => $original_name,
      'stored_name' => $stored_name,
      'size'        => filesize( $dest_path ),
      'uploaded_at' => current_time( 'mysql' ),
    ];

    $files = self::get_invoice_files( $invoice_id );
    $files[] = $entry;
    self::save_invoice_files( $invoice_id, $files );

    return $entry;
  }

  /**
   * Delete a file from an invoice.
   */
  public static function delete_invoice_file( $invoice_id, $file_id ) {
    $files    = self::get_invoice_files( $invoice_id );
    $filtered = [];
    $removed  = null;

    foreach ( $files as $file ) {
      if ( intval( $file['id'] ) === intval( $file_id ) ) {
        $removed = $file;
      } else {
        $filtered[] = $file;
      }
    }

    if ( $removed ) {
      $dir  = self::get_invoice_files_dir();
      $path = $dir . '/' . basename( $removed['stored_name'] );
      if ( file_exists( $path ) ) {
        wp_delete_file( $path );
      }
      self::save_invoice_files( $invoice_id, $filtered );
      return true;
    }

    return false;
  }

  /**
   * Render the files block for the admin metabox.
   */
  private function render_files_block( $invoice_id ) {
    if ( empty( $invoice_id ) ) {
      return '<p class="pn-customers-manager-m-0">' . esc_html__( 'Save the invoice first to attach files.', 'pn-customers-manager' ) . '</p>';
    }

    $files = self::get_invoice_files( $invoice_id );

    ob_start();
    ?>
    <div class="pn-cm-invoice-files-admin" data-invoice-id="<?php echo esc_attr( $invoice_id ); ?>">
      <table class="pn-cm-invoice-files-admin-table pn-customers-manager-width-100-percent">
        <thead>
          <tr>
            <th><?php esc_html_e( 'File', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Size', 'pn-customers-manager' ); ?></th>
            <th><?php esc_html_e( 'Date', 'pn-customers-manager' ); ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody class="pn-cm-invoice-files-admin-body">
          <?php if ( ! empty( $files ) ) : ?>
            <?php
              $current_type = get_post_meta( $invoice_id, 'pn_cm_invoice_type', true );
              foreach ( $files as $file ) : ?>
              <tr data-file-id="<?php echo esc_attr( $file['id'] ); ?>">
                <td><i class="material-icons-outlined pn-cm-icon-16 pn-cm-mr-4">description</i><?php echo esc_html( $file['filename'] ); ?></td>
                <td><?php echo esc_html( size_format( $file['size'] ) ); ?></td>
                <td><?php echo esc_html( $file['uploaded_at'] ); ?></td>
                <td class="pn-customers-manager-text-align-right">
                  <span class="pn-cm-invoice-file-actions">
                    <?php if ( $current_type === 'expense' ) : ?>
                    <a href="#" class="pn-cm-invoice-ai-analyze pn-cm-invoice-file-action pn-customers-manager-tooltip" data-file-id="<?php echo esc_attr( $file['id'] ); ?>" title="<?php esc_attr_e( 'Analyze with AI', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Analyze with AI', 'pn-customers-manager' ); ?>">
                      <i class="material-icons-outlined" style="color:#6c5ce7;">auto_awesome</i>
                    </a>
                    <?php endif; ?>
                    <a href="#" class="pn-cm-invoice-file-delete pn-cm-invoice-file-action pn-cm-invoice-file-action--danger pn-customers-manager-tooltip" data-file-id="<?php echo esc_attr( $file['id'] ); ?>" title="<?php esc_attr_e( 'Delete', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Delete', 'pn-customers-manager' ); ?>">
                      <i class="material-icons-outlined">delete</i>
                    </a>
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else : ?>
            <tr class="pn-cm-invoice-files-empty-row"><td colspan="4" style="text-align:center;color:#999;padding:15px;"><?php esc_html_e( 'No files attached.', 'pn-customers-manager' ); ?></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
      <div class="pn-customers-manager-mt-15 pn-customers-manager-text-align-right">
        <input type="file" class="pn-cm-invoice-file-input" multiple style="display:none;" />
        <a href="#" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-cm-invoice-file-upload-btn">
          <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-16">attach_file</i>
          <?php esc_html_e( 'Upload files', 'pn-customers-manager' ); ?>
        </a>
      </div>
    </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Handle form save for invoice (new / edit).
   */
  public function pn_cm_invoice_form_save($element_id, $key_value, $cm_pn_form_type, $cm_pn_form_subtype) {
    $post_type = !empty(get_post_type($element_id)) ? get_post_type($element_id) : 'pn_cm_invoice';

    if ($post_type == 'pn_cm_invoice') {
      switch ($cm_pn_form_type) {
        case 'post':
          switch ($cm_pn_form_subtype) {
            case 'post_new':
              if (!empty($key_value)) {
                foreach ($key_value as $key => $value) {
                  if (strpos((string)$key, 'pn_customers_manager_') !== false) {
                    ${$key} = $value;
                    delete_post_meta($element_id, $key);
                  }
                }
              }

              $post_functions = new PN_CUSTOMERS_MANAGER_Functions_Post();
              $invoice_id = $post_functions->pn_customers_manager_insert_post(esc_html($pn_cm_invoice_title), '', '', sanitize_title(esc_html($pn_cm_invoice_title)), 'pn_cm_invoice', 'publish', get_current_user_id());

              $invoice_type_val = isset($key_value['pn_cm_invoice_type']) ? $key_value['pn_cm_invoice_type'] : '';
              if ($invoice_type_val === 'expense') {
                // Expenses use the supplier's own invoice number - never auto-generate.
                $supplier_num = isset($key_value['pn_cm_invoice_supplier_number']) ? $key_value['pn_cm_invoice_supplier_number'] : '';
                if (!empty($supplier_num)) {
                  update_post_meta($invoice_id, 'pn_cm_invoice_number', $supplier_num);
                }
              } else {
                // Income: use manual number if provided, otherwise auto-generate.
                $manual_number = isset($key_value['pn_cm_invoice_number']) ? $key_value['pn_cm_invoice_number'] : '';
                if (!empty($manual_number)) {
                  if (self::pn_cm_invoice_number_exists($manual_number, $invoice_id)) {
                    wp_delete_post($invoice_id, true);
                    echo wp_json_encode([
                      'error_key' => 'pn_cm_invoice_number_duplicate',
                      /* translators: %s: the duplicate invoice number */
                      'error_content' => sprintf(esc_html__('Invoice number %s already exists. Please use a different number.', 'pn-customers-manager'), $manual_number),
                    ]);
                    exit;
                  }
                  update_post_meta($invoice_id, 'pn_cm_invoice_number', $manual_number);
                } else {
                  $invoice_number = self::pn_cm_invoice_generate_number();
                  update_post_meta($invoice_id, 'pn_cm_invoice_number', $invoice_number);
                }
              }

              $token = self::pn_cm_invoice_generate_token();
              update_post_meta($invoice_id, 'pn_cm_invoice_token', $token);

              if (!empty($key_value)) {
                foreach ($key_value as $key => $value) {
                  // Skip invoice number and token - already handled above.
                  if (in_array($key, ['pn_cm_invoice_number', 'pn_cm_invoice_token', 'pn_cm_invoice_supplier_number'], true)) {
                    continue;
                  }
                  update_post_meta($invoice_id, $key, $value);
                }
              }

              break;
            case 'post_edit':
              if (!empty($key_value)) {
                foreach ($key_value as $key => $value) {
                  if (strpos((string)$key, 'pn_customers_manager_') !== false) {
                    ${$key} = $value;
                    delete_post_meta($element_id, $key);
                  }
                }
              }

              $invoice_id = $element_id;
              wp_update_post(['ID' => $invoice_id, 'post_title' => $pn_cm_invoice_title]);

              if (!empty($key_value)) {
                foreach ($key_value as $key => $value) {
                  update_post_meta($invoice_id, $key, $value);
                }
              }

              self::pn_cm_invoice_recalculate_totals($invoice_id);

              break;
          }
      }
    }
  }

  /**
   * Register scripts needed for invoices.
   */
  public static function pn_cm_invoice_register_scripts() {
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

  /**
   * Print scripts needed for invoices.
   */
  public static function pn_cm_invoice_print_scripts() {
    wp_print_scripts(['pn-customers-manager-aux', 'pn-customers-manager-forms', 'pn-customers-manager-selector']);
  }

  /**
   * Get status badge HTML.
   */
  private static function get_status_badge($status) {
    $labels = [
      'draft' => esc_html__('Draft', 'pn-customers-manager'),
      'sent' => esc_html__('Sent', 'pn-customers-manager'),
      'paid' => esc_html__('Paid', 'pn-customers-manager'),
      'cancelled' => esc_html__('Cancelled', 'pn-customers-manager'),
    ];

    $label = isset($labels[$status]) ? $labels[$status] : esc_html($status);

    return '<span class="pn-customers-manager-invoice-status-badge pn-cm-invoice-list-status pn-cm-invoice-list-status-' . esc_attr($status) . '">' . $label . '</span>';
  }

  /**
   * Collect organisation names and invoice years for filter dropdowns.
   *
   * @return array{org_names: string[], invoice_years: string[]}
   */
  private static function get_invoice_filter_data() {
    $org_names_map  = [];
    $invoice_years  = [];

    $inv_ids = get_posts( [
      'fields'      => 'ids',
      'numberposts' => -1,
      'post_type'   => 'pn_cm_invoice',
      'post_status' => 'any',
    ] );

    foreach ( $inv_ids as $inv_id ) {
      $oraw    = get_post_meta( $inv_id, 'pn_cm_invoice_organization_id', true );
      $oparsed = PN_CUSTOMERS_MANAGER_Post_Type_Budget::parse_client_selector_value( $oraw );
      if ( ! empty( $oparsed['id'] ) ) {
        $obilling = PN_CUSTOMERS_MANAGER_Post_Type_Budget::get_billing_data( $oparsed['type'], $oparsed['id'] );
        $oname    = $obilling['name'];
        if ( ! empty( $oname ) ) {
          $org_names_map[ $oname ] = true;
        }
      }

      $inv_date = get_post_meta( $inv_id, 'pn_cm_invoice_date', true );
      if ( ! empty( $inv_date ) ) {
        $year = gmdate( 'Y', strtotime( $inv_date ) );
        if ( $year && $year > 2000 ) {
          $invoice_years[ $year ] = true;
        }
      }
    }

    $org_names = array_keys( $org_names_map );
    sort( $org_names );

    $years = array_keys( $invoice_years );
    rsort( $years );

    return [
      'org_names'     => $org_names,
      'invoice_years' => $years,
    ];
  }

  /**
   * Output the two sidebar drawers (sort + filter) with a shared overlay.
   *
   * @param array $filter_data Result of self::get_invoice_filter_data().
   */
  private static function render_invoice_drawer_html( $filter_data ) {
    $org_names     = $filter_data['org_names'];
    $invoice_years = $filter_data['invoice_years'];
    ?>
    <!-- Shared overlay -->
    <div id="pn-cm-invoice-drawer-overlay" class="pn-cm-invoice-drawer-overlay"></div>

    <!-- SORT drawer -->
    <div id="pn-cm-invoice-sort-drawer" class="pn-cm-invoice-drawer">
      <div class="pn-cm-invoice-drawer-header">
        <span class="pn-cm-invoice-drawer-title"><?php esc_html_e( 'Sort', 'pn-customers-manager' ); ?></span>
        <button type="button" class="pn-cm-invoice-drawer-close pn-customers-manager-tooltip" title="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined">close</i></button>
      </div>
      <div class="pn-cm-invoice-drawer-body">
        <div class="pn-cm-invoice-drawer-section">
          <label class="pn-cm-invoice-panel-label"><?php esc_html_e( 'Sort by', 'pn-customers-manager' ); ?></label>
          <select id="pn-cm-invoice-sort-field" class="pn-cm-invoice-panel-select pn-customers-manager-select">
            <option value="date" selected><?php esc_html_e( 'Date', 'pn-customers-manager' ); ?></option>
            <option value="total"><?php esc_html_e( 'Total', 'pn-customers-manager' ); ?></option>
            <option value="number"><?php esc_html_e( 'Number', 'pn-customers-manager' ); ?></option>
            <option value="org"><?php esc_html_e( 'Client', 'pn-customers-manager' ); ?></option>
            <option value="title"><?php esc_html_e( 'Title', 'pn-customers-manager' ); ?></option>
            <option value="status"><?php esc_html_e( 'Status', 'pn-customers-manager' ); ?></option>
          </select>
          <label class="pn-cm-invoice-panel-label"><?php esc_html_e( 'Order', 'pn-customers-manager' ); ?></label>
          <button type="button" id="pn-cm-invoice-sort-dir" class="pn-cm-invoice-sort-dir-btn" data-dir="desc">
            <i class="material-icons-outlined">arrow_downward</i>
            <span><?php esc_html_e( 'Descending', 'pn-customers-manager' ); ?></span>
          </button>
        </div>
      </div>
    </div>

    <!-- FILTER drawer -->
    <div id="pn-cm-invoice-filter-drawer" class="pn-cm-invoice-drawer">
      <div class="pn-cm-invoice-drawer-header">
        <span class="pn-cm-invoice-drawer-title"><?php esc_html_e( 'Filter', 'pn-customers-manager' ); ?></span>
        <span class="pn-cm-invoice-drawer-header-actions">
          <button type="button" id="pn-cm-invoice-clear-filters" class="pn-cm-invoice-drawer-header-btn pn-customers-manager-tooltip" title="<?php esc_attr_e( 'Clear all', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Clear all', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined">clear_all</i></button>
          <button type="button" class="pn-cm-invoice-drawer-close pn-customers-manager-tooltip" title="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>" aria-label="<?php esc_attr_e( 'Close', 'pn-customers-manager' ); ?>"><i class="material-icons-outlined">close</i></button>
        </span>
      </div>
      <div class="pn-cm-invoice-drawer-body">
        <div class="pn-cm-invoice-drawer-section">
          <div class="pn-cm-invoice-drawer-section-header">
            <span class="pn-cm-invoice-drawer-section-title"><?php esc_html_e( 'Combine filters', 'pn-customers-manager' ); ?></span>
            <span class="pn-cm-invoice-logic-toggle">
              <button type="button" class="pn-cm-invoice-logic-btn pn-cm-invoice-logic-active" data-logic="and"><?php esc_html_e( 'AND', 'pn-customers-manager' ); ?></button>
              <button type="button" class="pn-cm-invoice-logic-btn" data-logic="or"><?php esc_html_e( 'OR', 'pn-customers-manager' ); ?></button>
            </span>
          </div>

          <label class="pn-cm-invoice-panel-label"><?php esc_html_e( 'Type', 'pn-customers-manager' ); ?></label>
          <select id="pn-cm-invoice-filter-type" class="pn-cm-invoice-panel-select pn-customers-manager-select">
            <option value="all"><?php esc_html_e( 'All', 'pn-customers-manager' ); ?></option>
            <option value="income"><?php esc_html_e( 'Income', 'pn-customers-manager' ); ?></option>
            <option value="expense"><?php esc_html_e( 'Expenses', 'pn-customers-manager' ); ?></option>
          </select>

          <label class="pn-cm-invoice-panel-label"><?php esc_html_e( 'Status', 'pn-customers-manager' ); ?></label>
          <select id="pn-cm-invoice-filter-status" class="pn-cm-invoice-panel-select pn-customers-manager-select">
            <option value="all"><?php esc_html_e( 'All', 'pn-customers-manager' ); ?></option>
            <option value="draft"><?php esc_html_e( 'Draft', 'pn-customers-manager' ); ?></option>
            <option value="sent"><?php esc_html_e( 'Sent', 'pn-customers-manager' ); ?></option>
            <option value="paid"><?php esc_html_e( 'Paid', 'pn-customers-manager' ); ?></option>
          </select>

          <label class="pn-cm-invoice-panel-label"><?php esc_html_e( 'Client', 'pn-customers-manager' ); ?></label>
          <select id="pn-cm-invoice-filter-org" class="pn-cm-invoice-panel-select pn-customers-manager-select">
            <option value="all"><?php esc_html_e( 'All', 'pn-customers-manager' ); ?></option>
            <?php foreach ( $org_names as $oname ) : ?>
              <option value="<?php echo esc_attr( $oname ); ?>"><?php echo esc_html( $oname ); ?></option>
            <?php endforeach; ?>
          </select>

          <label class="pn-cm-invoice-panel-label"><?php esc_html_e( 'Quarter', 'pn-customers-manager' ); ?></label>
          <select id="pn-cm-invoice-filter-quarter" class="pn-cm-invoice-panel-select pn-customers-manager-select">
            <option value="all"><?php esc_html_e( 'All', 'pn-customers-manager' ); ?></option>
            <?php
            foreach ( $invoice_years as $year ) :
              for ( $q = 1; $q <= 4; $q++ ) :
            ?>
              <option value="<?php echo esc_attr( $year . '-Q' . $q ); ?>">
                <?php echo esc_html( $year . ' Q' . $q ); ?>
              </option>
            <?php
              endfor;
            endforeach;
            ?>
          </select>
        </div>
      </div>
    </div>
    <?php
  }

  /**
   * Render the invoice list wrapper (shortcode callback).
   */
  public function pn_cm_invoice_list_wrapper() {
    if (!is_user_logged_in()) {
      return do_shortcode('[pn-customers-manager-call-to-action'
        . ' pn_customers_manager_call_to_action_icon="admin_panel_settings"'
        . ' pn_customers_manager_call_to_action_title="' . esc_attr__('Access restricted', 'pn-customers-manager') . '"'
        . ' pn_customers_manager_call_to_action_content="' . esc_attr__('You do not have permission to access this section.', 'pn-customers-manager') . '"'
        . ' pn_customers_manager_call_to_action_button_link="#"'
        . ' pn_customers_manager_call_to_action_button_text="' . esc_attr__('Log in', 'pn-customers-manager') . '"'
        . ' pn_customers_manager_call_to_action_button_class="userspn-profile-popup-btn"'
        . ' pn_customers_manager_call_to_action_button_data_key="data-userspn-action"'
        . ' pn_customers_manager_call_to_action_button_data_value="login"'
        . ']');
    }

    if (!current_user_can('manage_options')) {
      return do_shortcode('[pn-customers-manager-call-to-action'
        . ' pn_customers_manager_call_to_action_icon="admin_panel_settings"'
        . ' pn_customers_manager_call_to_action_title="' . esc_attr__('Access restricted', 'pn-customers-manager') . '"'
        . ' pn_customers_manager_call_to_action_content="' . esc_attr__('You do not have permission to access this section.', 'pn-customers-manager') . '"'
        . ']');
    }

    if (!is_admin()) {
      wp_enqueue_style('pn-customers-manager-invoice', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-invoice.css', [], PN_CUSTOMERS_MANAGER_VERSION);
      wp_enqueue_style('pn-customers-manager-budget', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-budget.css', [], PN_CUSTOMERS_MANAGER_VERSION);
      wp_enqueue_script('pn-cm-chartjs', PN_CUSTOMERS_MANAGER_URL . 'assets/js/vendor/chart.min.js', [], PN_CUSTOMERS_MANAGER_VERSION, true);
      wp_enqueue_script('pn-customers-manager-invoice-admin', PN_CUSTOMERS_MANAGER_URL . 'assets/js/admin/pn-customers-manager-invoice-admin.js', ['jquery', 'pn-cm-chartjs'], PN_CUSTOMERS_MANAGER_VERSION, true);
      wp_localize_script('pn-customers-manager-invoice-admin', 'pnCmInvoiceAdmin', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('pn-customers-manager-nonce'),
        'invoiceId' => 0,
        'currencySymbol' => get_option('pn_customers_manager_budget_currency_symbol', PN_CUSTOMERS_MANAGER_Post_Type_Budget::default_currency_symbol()),
        'currencyPosition' => get_option('pn_customers_manager_budget_currency_position', PN_CUSTOMERS_MANAGER_Post_Type_Budget::default_currency_position()),
        'defaultHourlyRate' => get_option('pn_customers_manager_budget_default_hourly_rate', '0'),
        'i18n' => [
          'error' => esc_html__('An error occurred.', 'pn-customers-manager'),
          'confirmDelete' => esc_html__('Are you sure you want to delete this item?', 'pn-customers-manager'),
          'confirmSend' => esc_html__('Are you sure you want to send this invoice?', 'pn-customers-manager'),
          'invoiceSent' => esc_html__('Invoice sent successfully.', 'pn-customers-manager'),
          'invoiceRemoved' => esc_html__('Invoice removed successfully.', 'pn-customers-manager'),
          'invoiceDuplicated' => esc_html__('Invoice duplicated successfully.', 'pn-customers-manager'),
          'noDescription' => esc_html__('Please enter a description.', 'pn-customers-manager'),
          'newPhase' => esc_html__('New phase', 'pn-customers-manager'),
          'saveInvoiceFirst' => esc_html__('Save the invoice first, then add items.', 'pn-customers-manager'),
          'aiAnalyzed' => esc_html__('AI analysis completed. Fields have been filled.', 'pn-customers-manager'),
          'aiUploading' => esc_html__('Analyzing with AI…', 'pn-customers-manager'),
          'aiUploadInvalidType' => esc_html__('Please upload a PDF, JPG, or PNG file.', 'pn-customers-manager'),
          'aiUploadTooLarge' => esc_html__('File is too large. Maximum size is 10 MB.', 'pn-customers-manager'),
          'aiUploadNoKey' => esc_html__('No AI API key configured.', 'pn-customers-manager'),
          'sortAsc' => esc_html__('Ascending', 'pn-customers-manager'),
          'sortDesc' => esc_html__('Descending', 'pn-customers-manager'),
          'download' => esc_html__('Download', 'pn-customers-manager'),
          'deleteFile' => esc_html__('Delete', 'pn-customers-manager'),
          'analyzeAI' => esc_html__('Analyze with AI', 'pn-customers-manager'),
          'importInvoicesTitle' => esc_html__('Import invoices from CSV', 'pn-customers-manager'),
          'importInvoicesHelp' => esc_html__('CSV columns: Type, Number, Title, Organization, Date, Due date, Status, Subtotal, Discount (%), Tax (%), IRPF (%), Total', 'pn-customers-manager'),
          'importDropText' => esc_html__('Drag & drop a CSV file here or click to select', 'pn-customers-manager'),
          'importInvalidFile' => esc_html__('Please select a valid CSV file.', 'pn-customers-manager'),
          'invoicesImported' => esc_html__('invoices imported successfully.', 'pn-customers-manager'),
          'bulkPdfDownloading' => esc_html__('Generating PDFs…', 'pn-customers-manager'),
          'bulkPdfNoInvoices' => esc_html__('No visible invoices to download.', 'pn-customers-manager'),
        ],
      ]);
    }

    ob_start();
    echo wp_kses_post( PN_CUSTOMERS_MANAGER_Post_Type_Budget::render_admin_nav( 'invoices' ) );
    ?>
      <div class="pn-customers-manager-cpt-list pn-customers-manager-pn_cm_invoice-list pn-customers-manager-max-width-1000 pn-customers-manager-margin-auto pn-customers-manager-mb-100 pn-customers-manager-pb-100">
        <div class="pn-customers-manager-cpt-search-container pn-customers-manager-mb-20">
          <div class="pn-customers-manager-cpt-search-wrapper pn-cm-invoice-toolbar">
            <!-- Sort / Filter / Search (left group) -->
            <button type="button" id="pn-cm-invoice-sort-toggle" class="pn-cm-invoice-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Sort', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Sort', 'pn-customers-manager'); ?>">
              <i class="material-icons-outlined">unfold_more</i>
            </button>
            <button type="button" id="pn-cm-invoice-filter-toggle" class="pn-cm-invoice-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Filter', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Filter', 'pn-customers-manager'); ?>">
              <i class="material-icons-outlined">filter_list</i>
            </button>
            <button type="button" id="pn-cm-invoice-search-toggle" class="pn-cm-invoice-icon-btn pn-customers-manager-tooltip pn-customers-manager-cpt-search-icon" title="<?php esc_attr_e('Search', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Search', 'pn-customers-manager'); ?>">
              <i class="material-icons-outlined">search</i>
            </button>
            <input type="text" id="pn-cm-invoice-search" class="pn-customers-manager-cpt-search pn-cm-invoice-search-input" placeholder="<?php esc_attr_e('Search invoices…', 'pn-customers-manager'); ?>" style="display:none;" />

            <!-- Bulk PDF / CSV / Add (right group) -->
            <a href="#" id="pn-cm-invoice-bulk-pdf-btn" class="pn-cm-invoice-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Download all PDFs', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Download all PDFs', 'pn-customers-manager'); ?>">
              <i class="material-icons-outlined">picture_as_pdf</i>
            </a>
            <a href="#" id="pn-cm-invoice-csv-export-btn" class="pn-cm-invoice-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Export CSV', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Export CSV', 'pn-customers-manager'); ?>">
              <i class="material-icons-outlined">cloud_download</i>
            </a>
            <a href="#" id="pn-cm-invoice-csv-import-btn" class="pn-cm-invoice-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Import CSV', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Import CSV', 'pn-customers-manager'); ?>">
              <i class="material-icons-outlined">cloud_upload</i>
            </a>
            <a href="#" class="pn-cm-invoice-icon-btn pn-customers-manager-popup-open-ajax pn-customers-manager-tooltip" title="<?php esc_attr_e('Add new Invoice', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Add new Invoice', 'pn-customers-manager'); ?>" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_invoice-add" data-pn-customers-manager-ajax-type="pn_cm_invoice_new">
              <i class="material-icons-outlined">add</i>
            </a>
          </div>
        </div>

        <?php
        $filter_data = self::get_invoice_filter_data();
        self::render_invoice_drawer_html( $filter_data );
        ?>

        <div class="pn-customers-manager-cpt-list-wrapper pn-customers-manager-pn_cm_invoice-list-wrapper">
          <?php echo wp_kses(self::pn_cm_invoice_list(), PN_CUSTOMERS_MANAGER_KSES); ?>
        </div>
        <?php echo wp_kses( PN_CUSTOMERS_MANAGER_Post_Type_Budget::render_global_financial_summary( 'invoice', array( 'sent', 'paid' ) ), PN_CUSTOMERS_MANAGER_KSES ); ?>
      </div>
    <?php
    $pn_customers_manager_return_string = ob_get_contents();
    ob_end_clean();
    return $pn_customers_manager_return_string;
  }

  /**
   * Render the invoice list.
   */
  public function pn_cm_invoice_list() {
    if (!is_user_logged_in()) {
      $cta_atts = [
        'pn_customers_manager_call_to_action_class' => 'pn-customers-manager-p-50 pn-customers-manager-pt-30 pn-customers-manager-max-width-700 pn-customers-manager-margin-auto',
        'pn_customers_manager_call_to_action_icon' => 'admin_panel_settings',
        'pn_customers_manager_call_to_action_title' => __('You need an account', 'pn-customers-manager'),
        'pn_customers_manager_call_to_action_content' => __('You must be registered on the platform to access this tool.', 'pn-customers-manager'),
        'pn_customers_manager_call_to_action_button_text' => __('Create an account', 'pn-customers-manager'),
        'pn_customers_manager_call_to_action_button_link' => '#',
        'pn_customers_manager_call_to_action_button_class' => 'userspn-profile-popup-btn',
        'pn_customers_manager_call_to_action_button_data_key' => 'data-userspn-action',
        'pn_customers_manager_call_to_action_button_data_value' => 'register',
      ];

      $shortcode_atts = '';
      foreach ($cta_atts as $key => $value) {
        $shortcode_atts .= ' ' . esc_attr($key) . '="' . esc_attr($value) . '"';
      }

      return do_shortcode('[pn-customers-manager-call-to-action' . $shortcode_atts . ']');
    }

    $invoice_atts = [
      'fields' => 'ids',
      'numberposts' => -1,
      'post_type' => 'pn_cm_invoice',
      'post_status' => 'any',
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
      'meta_key' => 'pn_cm_invoice_date',
      'orderby' => 'meta_value',
      'order' => 'DESC',
    ];

    if (class_exists('Polylang')) {
      $invoice_atts['lang'] = pll_current_language('slug');
    }

    $invoices = get_posts($invoice_atts);

    ob_start();
    ?>
      <?php if (!empty($invoices)): ?>
        <table class="pn-cm-invoice-list-table">
          <thead>
            <tr>
              <th class="pn-cm-invoice-list-col-type"><?php esc_html_e('Type', 'pn-customers-manager'); ?></th>
              <th class="pn-cm-invoice-list-col-number pn-cm-invoice-sortable-col" data-sort-field="number">
                <?php esc_html_e('Number', 'pn-customers-manager'); ?>
                <i class="material-icons-outlined pn-cm-invoice-sort-indicator">unfold_more</i>
              </th>
              <th class="pn-cm-invoice-list-col-title pn-cm-invoice-sortable-col" data-sort-field="title">
                <?php esc_html_e('Title', 'pn-customers-manager'); ?>
                <i class="material-icons-outlined pn-cm-invoice-sort-indicator">unfold_more</i>
              </th>
              <th class="pn-cm-invoice-list-col-org pn-cm-invoice-sortable-col" data-sort-field="org">
                <?php esc_html_e('Client', 'pn-customers-manager'); ?>
                <i class="material-icons-outlined pn-cm-invoice-sort-indicator">unfold_more</i>
              </th>
              <th class="pn-cm-invoice-list-col-date pn-cm-invoice-sortable-col pn-cm-invoice-col-sorted" data-sort-field="date">
                <?php esc_html_e('Date', 'pn-customers-manager'); ?>
                <i class="material-icons-outlined pn-cm-invoice-sort-indicator">arrow_downward</i>
              </th>
              <th class="pn-cm-invoice-list-col-status pn-cm-invoice-sortable-col" data-sort-field="status">
                <?php esc_html_e('Status', 'pn-customers-manager'); ?>
                <i class="material-icons-outlined pn-cm-invoice-sort-indicator">unfold_more</i>
              </th>
              <th class="pn-cm-invoice-list-col-total pn-cm-invoice-sortable-col" data-sort-field="total">
                <?php esc_html_e('Total', 'pn-customers-manager'); ?>
                <i class="material-icons-outlined pn-cm-invoice-sort-indicator">unfold_more</i>
              </th>
              <th class="pn-cm-invoice-list-col-actions"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($invoices as $invoice_id):
              $invoice_number = get_post_meta($invoice_id, 'pn_cm_invoice_number', true);
              $invoice_title = get_the_title($invoice_id);
              $invoice_status = get_post_meta($invoice_id, 'pn_cm_invoice_status', true);
              $invoice_date = get_post_meta($invoice_id, 'pn_cm_invoice_date', true);
              $invoice_due_date = get_post_meta($invoice_id, 'pn_cm_invoice_due_date', true);
              $invoice_total = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_total', true));
              $pn_cm_il_raw = get_post_meta($invoice_id, 'pn_cm_invoice_organization_id', true);
              $pn_cm_il_parsed = PN_CUSTOMERS_MANAGER_Post_Type_Budget::parse_client_selector_value( $pn_cm_il_raw );
              $pn_cm_il_billing = PN_CUSTOMERS_MANAGER_Post_Type_Budget::get_billing_data( $pn_cm_il_parsed['type'], $pn_cm_il_parsed['id'] );
              $org_name = $pn_cm_il_billing['name'];
              $paid_at = get_post_meta($invoice_id, 'pn_cm_invoice_paid_at', true);
              $source_budget_id = get_post_meta($invoice_id, 'pn_cm_invoice_source_budget_id', true);
              $invoice_type = get_post_meta($invoice_id, 'pn_cm_invoice_type', true);
              if (empty($invoice_type)) $invoice_type = 'income';
              $invoice_is_recurring = get_post_meta($invoice_id, 'pn_cm_invoice_recurring', true) === 'on';
            ?>
              <tr class="pn-customers-manager-pn_cm_invoice-list-item" data-pn_cm_invoice-id="<?php echo esc_attr($invoice_id); ?>" data-invoice-type="<?php echo esc_attr($invoice_type); ?>" data-invoice-status="<?php echo esc_attr($invoice_status); ?>" data-invoice-org="<?php echo esc_attr($org_name); ?>" data-invoice-date="<?php echo esc_attr($invoice_date); ?>">
                <td class="pn-cm-invoice-list-col-type" data-label="<?php esc_attr_e('Type', 'pn-customers-manager'); ?>">
                  <?php if ($invoice_type === 'expense'): ?>
                    <span class="pn-cm-invoice-type-badge pn-cm-invoice-type-expense pn-customers-manager-tooltip" title="<?php echo esc_attr($invoice_is_recurring ? __('Recurring expense', 'pn-customers-manager') : __('Expense', 'pn-customers-manager')); ?>"><i class="material-icons-outlined" style="font-size:14px;vertical-align:middle;">south_west</i><?php if ($invoice_is_recurring): ?><i class="material-icons-outlined" style="font-size:14px;vertical-align:middle;">autorenew</i><?php endif; ?></span>
                  <?php else: ?>
                    <span class="pn-cm-invoice-type-badge pn-cm-invoice-type-income pn-customers-manager-tooltip" title="<?php echo esc_attr($invoice_is_recurring ? __('Recurring income', 'pn-customers-manager') : __('Income', 'pn-customers-manager')); ?>"><i class="material-icons-outlined" style="font-size:14px;vertical-align:middle;">north_east</i><?php if ($invoice_is_recurring): ?><i class="material-icons-outlined" style="font-size:14px;vertical-align:middle;">autorenew</i><?php endif; ?></span>
                  <?php endif; ?>
                </td>
                <td class="pn-cm-invoice-list-col-number" data-label="<?php esc_attr_e('Number', 'pn-customers-manager'); ?>">
                  <a href="#" class="pn-customers-manager-popup-open-ajax pn-customers-manager-text-decoration-none" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_invoice-view" data-pn-customers-manager-ajax-type="pn_cm_invoice_view" data-pn_cm_invoice-id="<?php echo esc_attr($invoice_id); ?>">
                    <strong><?php
                      if ($invoice_type === 'expense') {
                        $supplier_num = get_post_meta($invoice_id, 'pn_cm_invoice_supplier_number', true);
                        echo esc_html(!empty($supplier_num) ? $supplier_num : '-');
                      } else {
                        echo esc_html($invoice_number);
                      }
                    ?></strong>
                  </a>
                </td>
                <td class="pn-cm-invoice-list-col-title" data-label="<?php esc_attr_e('Title', 'pn-customers-manager'); ?>">
                  <a href="#" class="pn-customers-manager-popup-open-ajax pn-customers-manager-text-decoration-none" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_invoice-view" data-pn-customers-manager-ajax-type="pn_cm_invoice_view" data-pn_cm_invoice-id="<?php echo esc_attr($invoice_id); ?>">
                    <?php echo esc_html($invoice_title); ?>
                  </a>
                </td>
                <td class="pn-cm-invoice-list-col-org" data-label="<?php esc_attr_e('Client', 'pn-customers-manager'); ?>">
                  <?php echo esc_html($org_name); ?>
                </td>
                <td class="pn-cm-invoice-list-col-date" data-label="<?php esc_attr_e('Date', 'pn-customers-manager'); ?>">
                  <?php if (!empty($invoice_date)): ?>
                    <?php echo esc_html($invoice_date); ?>
                  <?php endif; ?>
                  <?php if (!empty($invoice_due_date) && in_array($invoice_status, ['draft', 'sent'], true)): ?>
                    <br><small><?php echo esc_html(sprintf(
                      /* translators: %s: date */
                      __('Due %s', 'pn-customers-manager'),
                      $invoice_due_date
                    )); ?></small>
                  <?php endif; ?>
                  <?php if ($invoice_status === 'paid' && !empty($paid_at)): ?>
                    <br><small><?php echo esc_html(sprintf(
                      /* translators: %s: date */
                      __('Paid %s', 'pn-customers-manager'),
                      date_i18n(get_option('date_format'), strtotime($paid_at))
                    )); ?></small>
                  <?php endif; ?>
                </td>
                <td class="pn-cm-invoice-list-col-status" data-label="<?php esc_attr_e('Status', 'pn-customers-manager'); ?>">
                  <?php echo wp_kses(self::get_status_badge($invoice_status), PN_CUSTOMERS_MANAGER_KSES); ?>
                  <?php if (!empty($source_budget_id) && get_post_status($source_budget_id) !== false):
                    $src_bud_number = get_post_meta($source_budget_id, 'pn_cm_budget_number', true);
                  ?>
                    <br><small><i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-14">description</i> <?php echo esc_html($src_bud_number); ?></small>
                  <?php endif; ?>
                </td>
                <td class="pn-cm-invoice-list-col-total" data-label="<?php esc_attr_e('Total', 'pn-customers-manager'); ?>">
                  <strong><?php echo esc_html(self::format_currency($invoice_total)); ?></strong>
                </td>
                <td class="pn-cm-invoice-list-col-actions">
                  <div class="pn-customers-manager-position-relative">
                    <i class="material-icons-outlined pn-customers-manager-menu-more-btn pn-customers-manager-cursor-pointer pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30">more_vert</i>

                    <div class="pn-customers-manager-menu-more pn-customers-manager-z-index-99 pn-customers-manager-display-none-soft">
                      <ul class="pn-customers-manager-list-style-none">
                        <?php
                        $invoice_token = get_post_meta($invoice_id, 'pn_cm_invoice_token', true);
                        if (!empty($invoice_token)):
                          $invoice_public_url = self::pn_cm_invoice_get_public_url($invoice_token);
                        ?>
                        <li>
                          <a href="<?php echo esc_url($invoice_public_url); ?>" target="_blank" class="pn-customers-manager-text-decoration-none">
                            <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                                <p><?php esc_html_e('View Page', 'pn-customers-manager'); ?></p>
                              </div>
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
                                <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-ml-30">open_in_new</i>
                              </div>
                            </div>
                          </a>
                        </li>
                        <?php endif; ?>
                        <?php if (!empty($source_budget_id) && get_post_status($source_budget_id) !== false): ?>
                        <li>
                          <a href="#" class="pn-customers-manager-popup-open-ajax pn-customers-manager-text-decoration-none" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_budget-view" data-pn-customers-manager-ajax-type="pn_cm_budget_view" data-pn_cm_budget-id="<?php echo esc_attr($source_budget_id); ?>">
                            <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                                <p><?php esc_html_e('View Source Budget', 'pn-customers-manager'); ?></p>
                              </div>
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
                                <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-ml-30">description</i>
                              </div>
                            </div>
                          </a>
                        </li>
                        <?php endif; ?>
                        <li>
                          <a href="#" class="pn-customers-manager-popup-open-ajax pn-customers-manager-text-decoration-none" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_invoice-view" data-pn-customers-manager-ajax-type="pn_cm_invoice_view" data-pn_cm_invoice-id="<?php echo esc_attr($invoice_id); ?>">
                            <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                                <p><?php esc_html_e('View Invoice', 'pn-customers-manager'); ?></p>
                              </div>
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
                                <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-ml-30">visibility</i>
                              </div>
                            </div>
                          </a>
                        </li>
                        <li>
                          <a href="#" class="pn-customers-manager-popup-open-ajax pn-customers-manager-text-decoration-none" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_invoice-edit" data-pn-customers-manager-ajax-type="pn_cm_invoice_edit" data-pn_cm_invoice-id="<?php echo esc_attr($invoice_id); ?>">
                            <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                                <p><?php esc_html_e('Edit Invoice', 'pn-customers-manager'); ?></p>
                              </div>
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
                                <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-ml-30">edit</i>
                              </div>
                            </div>
                          </a>
                        </li>
                        <li>
                          <a href="#" class="pn-customers-manager-pn_cm_invoice-duplicate-post">
                            <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                                <p><?php esc_html_e('Duplicate Invoice', 'pn-customers-manager'); ?></p>
                              </div>
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
                                <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-ml-30">content_copy</i>
                              </div>
                            </div>
                          </a>
                        </li>
                        <?php if ($invoice_type !== 'expense'): ?>
                        <li>
                          <a href="#" class="pn-customers-manager-pn_cm_invoice-send-post pn-customers-manager-text-decoration-none" data-pn_cm_invoice-id="<?php echo esc_attr($invoice_id); ?>">
                            <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                                <p><?php esc_html_e('Send Invoice', 'pn-customers-manager'); ?></p>
                              </div>
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
                                <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-ml-30">send</i>
                              </div>
                            </div>
                          </a>
                        </li>
                        <?php endif; ?>
                        <li>
                          <a href="#" class="pn-customers-manager-popup-open" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_invoice-remove">
                            <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                              <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                                <p><?php esc_html_e('Remove Invoice', 'pn-customers-manager'); ?></p>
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
                </td>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      <?php else: ?>
        <div class="pn-customers-manager-text-align-center pn-customers-manager-mt-30">
          <p><?php esc_html_e('No invoices found.', 'pn-customers-manager'); ?></p>
          <p><a href="#" class="pn-customers-manager-btn pn-customers-manager-popup-open-ajax" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_invoice-add" data-pn-customers-manager-ajax-type="pn_cm_invoice_new"><?php esc_html_e('Add new Invoice', 'pn-customers-manager'); ?></a></p>
        </div>
      <?php endif ?>
    <?php
    $pn_customers_manager_return_string = ob_get_contents();
    ob_end_clean();
    return $pn_customers_manager_return_string;
  }

  // â”€â”€ Gutenberg Block â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

  /**
   * Register the Invoice List Gutenberg block.
   */
  public static function register_invoice_list_block() {
    if ( ! function_exists( 'register_block_type' ) ) {
      return;
    }

    wp_register_script(
      'pn-cm-invoice-list-block',
      PN_CUSTOMERS_MANAGER_URL . 'assets/js/blocks/pn-customers-manager-invoice-list.js',
      [ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'pn-customers-manager-block-preview' ],
      PN_CUSTOMERS_MANAGER_VERSION,
      true
    );

    register_block_type( 'pn-customers-manager/invoice-list', [
      'editor_script'   => 'pn-cm-invoice-list-block',
      'render_callback' => [ __CLASS__, 'render_invoice_list_block' ],
      'attributes'      => [
        'allowGuestAccess' => [ 'type' => 'boolean', 'default' => false ],
        'guestPassword'    => [ 'type' => 'string',  'default' => '' ],
      ],
    ] );
  }

  /**
   * Server-side render callback for the Invoice List block.
   */
  public static function render_invoice_list_block( $attributes ) {
    $allow_guest = ! empty( $attributes['allowGuestAccess'] );
    $password    = isset( $attributes['guestPassword'] ) ? $attributes['guestPassword'] : '';

    // Store hashed password when block is rendered (on save / page load).
    if ( $allow_guest && ! empty( $password ) ) {
      $post_id  = get_the_ID();
      $pw_hash  = hash( 'sha256', $password );
      $stored   = get_option( 'pn_cm_invoice_guest_pw_' . $post_id, '' );
      if ( $stored !== $pw_hash ) {
        update_option( 'pn_cm_invoice_guest_pw_' . $post_id, $pw_hash, false );
      }
    }

    // Logged-in users: full invoice list.
    if ( is_user_logged_in() ) {
      $instance = new self();
      return $instance->pn_cm_invoice_list_wrapper( [] );
    }

    // Guest access enabled: show same CTA as non-logged-in + password link.
    if ( $allow_guest && ! empty( $password ) ) {
      $nonce   = wp_create_nonce( 'pn-customers-manager-nonce' );
      $post_id = get_the_ID();

      wp_enqueue_style( 'pn-customers-manager-invoice', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-invoice.css', [], PN_CUSTOMERS_MANAGER_VERSION );

      // Render the standard CTA (same as non-logged-in users see).
      $cta_html = do_shortcode('[pn-customers-manager-call-to-action'
        . ' pn_customers_manager_call_to_action_icon="admin_panel_settings"'
        . ' pn_customers_manager_call_to_action_title="' . esc_attr__('Access restricted', 'pn-customers-manager') . '"'
        . ' pn_customers_manager_call_to_action_content="' . esc_attr__('You do not have permission to access this section.', 'pn-customers-manager') . '"'
        . ' pn_customers_manager_call_to_action_button_link="#"'
        . ' pn_customers_manager_call_to_action_button_text="' . esc_attr__('Log in', 'pn-customers-manager') . '"'
        . ' pn_customers_manager_call_to_action_button_class="userspn-profile-popup-btn"'
        . ' pn_customers_manager_call_to_action_button_data_key="data-userspn-action"'
        . ' pn_customers_manager_call_to_action_button_data_value="login"'
        . ']');

      ob_start();
      ?>
      <div class="pn-cm-invoice-guest-wrapper" data-post-id="<?php echo esc_attr( $post_id ); ?>">
        <?php echo wp_kses_post( $cta_html ); ?>
        <div class="pn-cm-invoice-guest-pw-link-wrapper">
          <a href="#" class="pn-cm-invoice-guest-pw-toggle"><?php esc_html_e( 'Access with password', 'pn-customers-manager' ); ?></a>
        </div>
        <div class="pn-cm-invoice-guest-pw-form" style="display:none;">
          <div class="pn-cm-invoice-guest-pw-input-wrapper">
            <input type="password" class="pn-cm-invoice-guest-pw-input" placeholder="<?php esc_attr_e( 'Password', 'pn-customers-manager' ); ?>" />
            <button type="button" class="pn-cm-invoice-guest-pw-eye" aria-label="<?php esc_attr_e( 'Show password', 'pn-customers-manager' ); ?>">
              <svg class="pn-cm-eye-open" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg class="pn-cm-eye-closed" style="display:none;" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
            </button>
          </div>
          <button type="button" class="pn-cm-invoice-guest-pw-submit"><?php esc_html_e( 'Access', 'pn-customers-manager' ); ?></button>
          <p class="pn-cm-invoice-guest-error" style="display:none;"></p>
        </div>
      </div>

      <script>
      (function() {
        var wrapper = document.querySelector('.pn-cm-invoice-guest-wrapper');
        if (!wrapper) return;

        var toggleLink = wrapper.querySelector('.pn-cm-invoice-guest-pw-toggle');
        var pwForm     = wrapper.querySelector('.pn-cm-invoice-guest-pw-form');
        var pwInput    = wrapper.querySelector('.pn-cm-invoice-guest-pw-input');
        var submitBtn  = wrapper.querySelector('.pn-cm-invoice-guest-pw-submit');
        var errorEl    = wrapper.querySelector('.pn-cm-invoice-guest-error');
        var postId     = wrapper.getAttribute('data-post-id');

        var eyeBtn = wrapper.querySelector('.pn-cm-invoice-guest-pw-eye');

        toggleLink.addEventListener('click', function(e) {
          e.preventDefault();
          pwForm.style.display = pwForm.style.display === 'none' ? 'block' : 'none';
          if (pwForm.style.display !== 'none') pwInput.focus();
        });

        eyeBtn.addEventListener('click', function() {
          var isPassword = pwInput.type === 'password';
          pwInput.type = isPassword ? 'text' : 'password';
          eyeBtn.querySelector('.pn-cm-eye-open').style.display = isPassword ? 'none' : '';
          eyeBtn.querySelector('.pn-cm-eye-closed').style.display = isPassword ? '' : 'none';
          pwInput.focus();
        });

        function submitPassword() {
          var pw = pwInput.value.trim();
          if (!pw) return;
          errorEl.style.display = 'none';
          submitBtn.disabled = true;
          submitBtn.textContent = '…';

          var formData = new FormData();
          formData.append('action', 'pn_customers_manager_ajax_nopriv');
          formData.append('pn_customers_manager_ajax_nopriv_type', 'pn_cm_invoice_guest_verify');
          formData.append('pn_customers_manager_ajax_nopriv_nonce', '<?php echo esc_js( $nonce ); ?>');
          formData.append('post_id', postId);
          formData.append('password', pw);

          fetch('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', {
            method: 'POST',
            body: formData
          })
          .then(function(r) { return r.json(); })
          .then(function(data) {
            submitBtn.disabled = false;
            submitBtn.textContent = '<?php echo esc_js( __( 'Submit', 'pn-customers-manager' ) ); ?>';
            if (data.error_key === '' && data.html) {
              // Insert the readonly list HTML.
              var temp = document.createElement('div');
              temp.innerHTML = data.html;
              var readonlyEl = temp.firstElementChild;
              // Store guest credentials for bulk PDF download.
              readonlyEl.setAttribute('data-guest-pw', pw);
              readonlyEl.setAttribute('data-guest-post-id', postId);
              readonlyEl.setAttribute('data-guest-nonce', '<?php echo esc_js( $nonce ); ?>');
              wrapper.parentNode.replaceChild(readonlyEl, wrapper);

              // Initialize sort/filter/search on the newly inserted list.
              initReadonlyInvoiceList();
            } else {
              errorEl.textContent = data.error_content || '<?php echo esc_js( __( 'Incorrect password.', 'pn-customers-manager' ) ); ?>';
              errorEl.style.display = 'block';
              pwForm.classList.add('pn-cm-invoice-guest-shake');
              setTimeout(function() { pwForm.classList.remove('pn-cm-invoice-guest-shake'); }, 600);
            }
          })
          .catch(function() {
            submitBtn.disabled = false;
            submitBtn.textContent = '<?php echo esc_js( __( 'Submit', 'pn-customers-manager' ) ); ?>';
            errorEl.textContent = '<?php echo esc_js( __( 'An error occurred.', 'pn-customers-manager' ) ); ?>';
            errorEl.style.display = 'block';
          });
        }

        submitBtn.addEventListener('click', submitPassword);
        pwInput.addEventListener('keydown', function(e) {
          if (e.key === 'Enter') submitPassword();
        });

        function initReadonlyInvoiceList() {
          var doc = document;

          // Row action menus (more_vert toggle).
          doc.querySelectorAll('.pn-customers-manager-menu-more-btn').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
              e.stopPropagation();
              var menu = btn.nextElementSibling;
              if (!menu) return;
              var isOpen = menu.style.display === 'block';
              // Close all menus first.
              doc.querySelectorAll('.pn-customers-manager-menu-more').forEach(function(m) { m.style.display = 'none'; });
              if (!isOpen) menu.style.display = 'block';
            });
          });
          doc.addEventListener('click', function() {
            doc.querySelectorAll('.pn-customers-manager-menu-more').forEach(function(m) { m.style.display = 'none'; });
          });

          // Search toggle.
          var sToggle = doc.getElementById('pn-cm-invoice-search-toggle');
          var sInput  = doc.getElementById('pn-cm-invoice-search');
          if (sToggle && sInput) {
            sToggle.addEventListener('click', function(e) {
              e.preventDefault();
              var vis = sInput.style.display !== 'none';
              sInput.style.display = vis ? 'none' : 'inline-block';
              if (!vis) sInput.focus();
            });
          }

          // Drawer open / close (separate sort & filter drawers).
          var sortDrawer   = doc.getElementById('pn-cm-invoice-sort-drawer');
          var filterDrawer = doc.getElementById('pn-cm-invoice-filter-drawer');
          var overlay      = doc.getElementById('pn-cm-invoice-drawer-overlay');
          var sortDrawerInited   = false;
          var filterDrawerInited = false;

          function openDrawer(drawerId) {
            closeDrawer();
            var d = doc.getElementById(drawerId);
            if (!d || !overlay) return;
            d.classList.add('pn-cm-invoice-drawer-open');
            overlay.classList.add('pn-cm-invoice-drawer-open');
            doc.body.classList.add('pn-cm-invoice-drawer-active');
            if (jQuery.fn.pn_customers_manager_Selector) {
              var isSort = drawerId === 'pn-cm-invoice-sort-drawer';
              if (isSort && !sortDrawerInited) {
                jQuery('#' + drawerId + ' .pn-customers-manager-select').each(function() {
                  if (!jQuery(this).data('-selector')) jQuery(this).pn_customers_manager_Selector();
                });
                sortDrawerInited = true;
              } else if (!isSort && !filterDrawerInited) {
                jQuery('#' + drawerId + ' .pn-customers-manager-select').each(function() {
                  if (!jQuery(this).data('-selector')) jQuery(this).pn_customers_manager_Selector();
                });
                filterDrawerInited = true;
              }
            }
          }
          function closeDrawer() {
            doc.querySelectorAll('.pn-cm-invoice-drawer').forEach(function(d) { d.classList.remove('pn-cm-invoice-drawer-open'); });
            if (overlay) overlay.classList.remove('pn-cm-invoice-drawer-open');
            doc.body.classList.remove('pn-cm-invoice-drawer-active');
          }

          var sortToggle   = doc.getElementById('pn-cm-invoice-sort-toggle');
          var filterToggle = doc.getElementById('pn-cm-invoice-filter-toggle');
          if (sortToggle) sortToggle.addEventListener('click', function(e) { e.preventDefault(); openDrawer('pn-cm-invoice-sort-drawer'); });
          if (filterToggle) filterToggle.addEventListener('click', function(e) { e.preventDefault(); openDrawer('pn-cm-invoice-filter-drawer'); });

          doc.querySelectorAll('.pn-cm-invoice-drawer-close').forEach(function(btn) {
            btn.addEventListener('click', closeDrawer);
          });
          if (overlay) overlay.addEventListener('click', closeDrawer);
          doc.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeDrawer(); });

          // AND/OR toggle.
          doc.querySelectorAll('.pn-cm-invoice-logic-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
              doc.querySelectorAll('.pn-cm-invoice-logic-btn').forEach(function(b) { b.classList.remove('pn-cm-invoice-logic-active'); });
              btn.classList.add('pn-cm-invoice-logic-active');
              applyFilters();
            });
          });

          // Clear all.
          var clearBtn = doc.getElementById('pn-cm-invoice-clear-filters');
          if (clearBtn) {
            clearBtn.addEventListener('click', function() {
              ['pn-cm-invoice-filter-type', 'pn-cm-invoice-filter-status', 'pn-cm-invoice-filter-org', 'pn-cm-invoice-filter-quarter'].forEach(function(id) {
                var el = doc.getElementById(id);
                if (el) {
                  el.value = 'all';
                  var $el = jQuery(el);
                  if ($el.closest('.pn-customers-manager-selector').length) {
                    $el.closest('.pn-customers-manager-selector').find('.pn-customers-manager-selector-label').text(el.options[0].text);
                  }
                }
              });
              if (sortField) {
                sortField.value = 'date';
                var $sf = jQuery(sortField);
                if ($sf.closest('.pn-customers-manager-selector').length) {
                  $sf.closest('.pn-customers-manager-selector').find('.pn-customers-manager-selector-label').text(sortField.options[0].text);
                }
              }
              if (sortDir) {
                sortDir.setAttribute('data-dir', 'desc');
                sortDir.querySelector('span').textContent = '<?php echo esc_js( __( 'Descending', 'pn-customers-manager' ) ); ?>';
                sortDir.querySelector('i').textContent = 'arrow_downward';
              }
              // Reset logic to AND.
              doc.querySelectorAll('.pn-cm-invoice-logic-btn').forEach(function(b) { b.classList.remove('pn-cm-invoice-logic-active'); });
              var andBtn = doc.querySelector('.pn-cm-invoice-logic-btn[data-logic="and"]');
              if (andBtn) andBtn.classList.add('pn-cm-invoice-logic-active');
              if (sInput) sInput.value = '';
              applyFilters();
              applySort();
              updateColumnIndicators();
              closeDrawer();
            });
          }

          // Filter + Search with AND/OR logic.
          function applyFilters() {
            var fType    = (doc.getElementById('pn-cm-invoice-filter-type') || {}).value || 'all';
            var fStatus  = (doc.getElementById('pn-cm-invoice-filter-status') || {}).value || 'all';
            var fOrg     = (doc.getElementById('pn-cm-invoice-filter-org') || {}).value || 'all';
            var fQuarter = (doc.getElementById('pn-cm-invoice-filter-quarter') || {}).value || 'all';
            var sTxt     = (sInput ? sInput.value : '').toLowerCase().trim();

            var activeLogicBtn = doc.querySelector('.pn-cm-invoice-logic-btn.pn-cm-invoice-logic-active');
            var logic = activeLogicBtn ? activeLogicBtn.getAttribute('data-logic') : 'and';

            var qYear = 0, qStart = 0, qEnd = 0;
            if (fQuarter !== 'all') {
              var qParts = fQuarter.split('-Q');
              qYear  = parseInt(qParts[0], 10);
              var qNum = parseInt(qParts[1], 10);
              qStart = (qNum - 1) * 3 + 1;
              qEnd   = qStart + 2;
            }

            doc.querySelectorAll('.pn-customers-manager-pn_cm_invoice-list-item').forEach(function(row) {
              var tests = [];
              if (fType !== 'all') tests.push(row.getAttribute('data-invoice-type') === fType);
              if (fStatus !== 'all') tests.push(row.getAttribute('data-invoice-status') === fStatus);
              if (fOrg !== 'all') tests.push(row.getAttribute('data-invoice-org') === fOrg);
              if (fQuarter !== 'all') {
                var rowDate = row.getAttribute('data-invoice-date') || '';
                if (rowDate) {
                  var d = new Date(rowDate);
                  var rowYear  = d.getFullYear();
                  var rowMonth = d.getMonth() + 1;
                  tests.push(rowYear === qYear && rowMonth >= qStart && rowMonth <= qEnd);
                } else {
                  tests.push(false);
                }
              }

              var filterPass = true;
              if (tests.length > 0) {
                filterPass = logic === 'or' ? tests.some(function(t) { return t; }) : tests.every(function(t) { return t; });
              }

              // Search always narrows (AND with filter result).
              if (filterPass && sTxt) {
                filterPass = row.textContent.toLowerCase().indexOf(sTxt) !== -1;
              }

              row.style.display = filterPass ? '' : 'none';
            });
          }

          ['pn-cm-invoice-filter-type', 'pn-cm-invoice-filter-status', 'pn-cm-invoice-filter-org', 'pn-cm-invoice-filter-quarter'].forEach(function(id) {
            var el = doc.getElementById(id);
            if (el) jQuery(el).on('change', function() { applyFilters(); closeDrawer(); });
          });

          if (sInput) {
            var tm;
            sInput.addEventListener('input', function() {
              clearTimeout(tm);
              tm = setTimeout(applyFilters, 300);
            });
          }

          // Sort.
          var sortField = doc.getElementById('pn-cm-invoice-sort-field');
          var sortDir   = doc.getElementById('pn-cm-invoice-sort-dir');

          function applySort() {
            var field = sortField ? sortField.value : 'date';
            var dir   = sortDir ? sortDir.getAttribute('data-dir') : 'desc';
            var tbody = doc.querySelector('.pn-cm-invoice-list-table tbody');
            if (!tbody) return;
            var rows = Array.from(tbody.querySelectorAll('.pn-customers-manager-pn_cm_invoice-list-item'));
            rows.sort(function(a, b) {
              var vA, vB;
              switch (field) {
                case 'date':
                  vA = Date.parse(a.querySelector('.pn-cm-invoice-list-col-date').textContent.trim()) || 0;
                  vB = Date.parse(b.querySelector('.pn-cm-invoice-list-col-date').textContent.trim()) || 0;
                  return vA - vB;
                case 'total':
                  vA = parseFloat(a.querySelector('.pn-cm-invoice-list-col-total').textContent.replace(/[^\d.,-]/g, '').replace(',', '.')) || 0;
                  vB = parseFloat(b.querySelector('.pn-cm-invoice-list-col-total').textContent.replace(/[^\d.,-]/g, '').replace(',', '.')) || 0;
                  return vA - vB;
                case 'number':
                  vA = a.querySelector('.pn-cm-invoice-list-col-number').textContent.trim().toLowerCase();
                  vB = b.querySelector('.pn-cm-invoice-list-col-number').textContent.trim().toLowerCase();
                  return vA.localeCompare(vB, undefined, { numeric: true });
                case 'org':
                  vA = (a.getAttribute('data-invoice-org') || '').toLowerCase();
                  vB = (b.getAttribute('data-invoice-org') || '').toLowerCase();
                  return vA.localeCompare(vB);
                case 'title':
                  vA = a.querySelector('.pn-cm-invoice-list-col-title').textContent.trim().toLowerCase();
                  vB = b.querySelector('.pn-cm-invoice-list-col-title').textContent.trim().toLowerCase();
                  return vA.localeCompare(vB);
                case 'status':
                  var statusOrder = { draft: 0, sent: 1, paid: 2 };
                  vA = statusOrder[a.getAttribute('data-invoice-status')] !== undefined ? statusOrder[a.getAttribute('data-invoice-status')] : 99;
                  vB = statusOrder[b.getAttribute('data-invoice-status')] !== undefined ? statusOrder[b.getAttribute('data-invoice-status')] : 99;
                  return vA - vB;
                default: return 0;
              }
            });
            if (dir === 'desc') rows.reverse();
            rows.forEach(function(row) { tbody.appendChild(row); });
          }

          if (sortField) jQuery(sortField).on('change', function() { applySort(); closeDrawer(); });

          if (sortDir) {
            sortDir.addEventListener('click', function() {
              var d = sortDir.getAttribute('data-dir') === 'desc' ? 'asc' : 'desc';
              sortDir.setAttribute('data-dir', d);
              sortDir.querySelector('span').textContent = d === 'desc' ? '<?php echo esc_js( __( 'Descending', 'pn-customers-manager' ) ); ?>' : '<?php echo esc_js( __( 'Ascending', 'pn-customers-manager' ) ); ?>';
              sortDir.querySelector('i').textContent = d === 'desc' ? 'arrow_downward' : 'arrow_upward';
              applySort();
              updateColumnIndicators();
              closeDrawer();
            });
          }

          // Update column header sort indicators.
          function updateColumnIndicators() {
            var field = sortField ? sortField.value : 'date';
            var dir = sortDir ? sortDir.getAttribute('data-dir') : 'desc';
            doc.querySelectorAll('.pn-cm-invoice-sortable-col').forEach(function(th) {
              var icon = th.querySelector('.pn-cm-invoice-sort-indicator');
              if (!icon) return;
              if (th.getAttribute('data-sort-field') === field) {
                th.classList.add('pn-cm-invoice-col-sorted');
                icon.textContent = dir === 'desc' ? 'arrow_downward' : 'arrow_upward';
              } else {
                th.classList.remove('pn-cm-invoice-col-sorted');
                icon.textContent = 'unfold_more';
              }
            });
          }

          // Column header click handler.
          doc.querySelectorAll('.pn-cm-invoice-sortable-col').forEach(function(th) {
            th.addEventListener('click', function(e) {
              e.preventDefault();
              e.stopPropagation();
              var field = th.getAttribute('data-sort-field');
              if (!field) return;
              var currentField = sortField ? sortField.value : 'date';
              var currentDir = sortDir ? sortDir.getAttribute('data-dir') : 'desc';
              var newDir = (field === currentField) ? (currentDir === 'desc' ? 'asc' : 'desc') : 'desc';

              if (sortField) {
                sortField.value = field;
                if (jQuery && jQuery.fn && jQuery(sortField).closest('.pn-customers-manager-selector').length) {
                  jQuery(sortField).closest('.pn-customers-manager-selector').find('.pn-customers-manager-selector-label').text(
                    sortField.options[sortField.selectedIndex].text
                  );
                }
              }
              if (sortDir) {
                sortDir.setAttribute('data-dir', newDir);
                sortDir.querySelector('span').textContent = newDir === 'desc' ? '<?php echo esc_js( __( 'Descending', 'pn-customers-manager' ) ); ?>' : '<?php echo esc_js( __( 'Ascending', 'pn-customers-manager' ) ); ?>';
                sortDir.querySelector('i').textContent = newDir === 'desc' ? 'arrow_downward' : 'arrow_upward';
              }
              applySort();
              updateColumnIndicators();
            });
          });

          // Bulk PDF download button (guest mode).
          var pdfBtn = doc.getElementById('pn-cm-invoice-bulk-pdf-btn');
          if (pdfBtn) {
            pdfBtn.addEventListener('click', function(e) {
              e.preventDefault();
              var container = doc.querySelector('[data-pn-cm-invoice-readonly="1"]');
              if (!container) return;
              var guestPw    = container.getAttribute('data-guest-pw') || '';
              var guestPost  = container.getAttribute('data-guest-post-id') || '';
              var guestNonce = container.getAttribute('data-guest-nonce') || '';

              var ids = [];
              doc.querySelectorAll('.pn-customers-manager-pn_cm_invoice-list-item').forEach(function(row) {
                if (row.style.display !== 'none') {
                  var id = row.getAttribute('data-pn_cm_invoice-id');
                  if (id) ids.push(id);
                }
              });

              if (!ids.length) {
                alert('<?php echo esc_js( __( 'No visible invoices to download.', 'pn-customers-manager' ) ); ?>');
                return;
              }

              var origHtml = pdfBtn.innerHTML;
              pdfBtn.innerHTML = '<span class="pn-customers-manager-waiting"><span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span></span>';
              pdfBtn.style.pointerEvents = 'none';

              var form = doc.createElement('form');
              form.method = 'POST';
              form.action = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';
              form.style.display = 'none';

              function addHidden(name, value) {
                var inp = doc.createElement('input');
                inp.type = 'hidden'; inp.name = name; inp.value = value;
                form.appendChild(inp);
              }

              addHidden('action', 'pn_customers_manager_ajax_nopriv');
              addHidden('pn_customers_manager_ajax_nopriv_type', 'pn_cm_invoice_guest_bulk_pdf');
              addHidden('pn_customers_manager_ajax_nopriv_nonce', guestNonce);
              addHidden('password', guestPw);
              addHidden('post_id', guestPost);
              ids.forEach(function(id) { addHidden('invoice_ids[]', id); });

              doc.body.appendChild(form);
              form.submit();
              form.remove();

              setTimeout(function() {
                pdfBtn.innerHTML = origHtml;
                pdfBtn.style.pointerEvents = '';
              }, 5000);
            });
          }
        }
      })();
      </script>
      <?php
      return ob_get_clean();
    }

    // Not logged in, no guest access: show default CTA.
    return self::pn_cm_invoice_list();
  }

  /**
   * Render the invoice list in view-only (readonly) mode for guests.
   */
  public static function render_invoice_list_readonly() {
    wp_enqueue_style( 'pn-customers-manager-invoice', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-invoice.css', [], PN_CUSTOMERS_MANAGER_VERSION );
    wp_enqueue_style( 'material-icons-outlined', PN_CUSTOMERS_MANAGER_URL . 'assets/css/material-icons-outlined.min.css', [], PN_CUSTOMERS_MANAGER_VERSION );
    wp_enqueue_style( 'pn-customers-manager-selector', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-selector.css', [], PN_CUSTOMERS_MANAGER_VERSION );
    wp_enqueue_script( 'pn-customers-manager-selector', PN_CUSTOMERS_MANAGER_URL . 'assets/js/pn-customers-manager-selector.js', [ 'jquery' ], PN_CUSTOMERS_MANAGER_VERSION, true );

    $invoices = get_posts([
      'fields'      => 'ids',
      'numberposts' => -1,
      'post_type'   => 'pn_cm_invoice',
      'post_status' => 'any',
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
      'meta_key'    => 'pn_cm_invoice_date',
      'orderby'     => 'meta_value',
      'order'       => 'DESC',
    ]);

    ob_start();
    ?>
    <div class="pn-customers-manager-cpt-list pn-customers-manager-pn_cm_invoice-list pn-customers-manager-max-width-1000 pn-customers-manager-margin-auto" data-pn-cm-invoice-readonly="1">
      <div class="pn-customers-manager-cpt-search-container pn-customers-manager-mb-20">
        <div class="pn-customers-manager-cpt-search-wrapper pn-cm-invoice-toolbar">
          <button type="button" id="pn-cm-invoice-sort-toggle" class="pn-cm-invoice-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Sort', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Sort', 'pn-customers-manager'); ?>">
            <i class="material-icons-outlined">unfold_more</i>
          </button>
          <button type="button" id="pn-cm-invoice-filter-toggle" class="pn-cm-invoice-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Filter', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Filter', 'pn-customers-manager'); ?>">
            <i class="material-icons-outlined">filter_list</i>
          </button>
          <button type="button" id="pn-cm-invoice-search-toggle" class="pn-cm-invoice-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Search', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Search', 'pn-customers-manager'); ?>">
            <i class="material-icons-outlined">search</i>
          </button>
          <input type="text" id="pn-cm-invoice-search" class="pn-cm-invoice-search-input" placeholder="<?php esc_attr_e('Search invoices…', 'pn-customers-manager'); ?>" style="display:none;" />

          <a href="#" id="pn-cm-invoice-bulk-pdf-btn" class="pn-cm-invoice-icon-btn pn-customers-manager-tooltip" title="<?php esc_attr_e('Download all PDFs', 'pn-customers-manager'); ?>" aria-label="<?php esc_attr_e('Download all PDFs', 'pn-customers-manager'); ?>">
            <i class="material-icons-outlined">picture_as_pdf</i>
          </a>
        </div>
      </div>

      <?php
      $filter_data = self::get_invoice_filter_data();
      self::render_invoice_drawer_html( $filter_data );
      ?>

      <div class="pn-customers-manager-cpt-list-wrapper pn-customers-manager-pn_cm_invoice-list-wrapper">
        <?php if (!empty($invoices)): ?>
          <table class="pn-cm-invoice-list-table">
            <thead>
              <tr>
                <th class="pn-cm-invoice-list-col-type"><?php esc_html_e('Type', 'pn-customers-manager'); ?></th>
                <th class="pn-cm-invoice-list-col-number pn-cm-invoice-sortable-col" data-sort-field="number"><?php esc_html_e('Number', 'pn-customers-manager'); ?> <i class="material-icons-outlined pn-cm-invoice-sort-indicator">unfold_more</i></th>
                <th class="pn-cm-invoice-list-col-title pn-cm-invoice-sortable-col" data-sort-field="title"><?php esc_html_e('Title', 'pn-customers-manager'); ?> <i class="material-icons-outlined pn-cm-invoice-sort-indicator">unfold_more</i></th>
                <th class="pn-cm-invoice-list-col-org pn-cm-invoice-sortable-col" data-sort-field="org"><?php esc_html_e('Client', 'pn-customers-manager'); ?> <i class="material-icons-outlined pn-cm-invoice-sort-indicator">unfold_more</i></th>
                <th class="pn-cm-invoice-list-col-date pn-cm-invoice-sortable-col pn-cm-invoice-col-sorted" data-sort-field="date"><?php esc_html_e('Date', 'pn-customers-manager'); ?> <i class="material-icons-outlined pn-cm-invoice-sort-indicator">arrow_downward</i></th>
                <th class="pn-cm-invoice-list-col-status pn-cm-invoice-sortable-col" data-sort-field="status"><?php esc_html_e('Status', 'pn-customers-manager'); ?> <i class="material-icons-outlined pn-cm-invoice-sort-indicator">unfold_more</i></th>
                <th class="pn-cm-invoice-list-col-total pn-cm-invoice-sortable-col" data-sort-field="total"><?php esc_html_e('Total', 'pn-customers-manager'); ?> <i class="material-icons-outlined pn-cm-invoice-sort-indicator">unfold_more</i></th>
                <th class="pn-cm-invoice-list-col-actions"></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($invoices as $invoice_id):
                $invoice_number = get_post_meta($invoice_id, 'pn_cm_invoice_number', true);
                $invoice_title  = get_the_title($invoice_id);
                $invoice_status = get_post_meta($invoice_id, 'pn_cm_invoice_status', true);
                $invoice_date   = get_post_meta($invoice_id, 'pn_cm_invoice_date', true);
                $invoice_total  = floatval(get_post_meta($invoice_id, 'pn_cm_invoice_total', true));
                $pn_cm_gl_raw     = get_post_meta($invoice_id, 'pn_cm_invoice_organization_id', true);
                $pn_cm_gl_parsed  = PN_CUSTOMERS_MANAGER_Post_Type_Budget::parse_client_selector_value( $pn_cm_gl_raw );
                $pn_cm_gl_billing = PN_CUSTOMERS_MANAGER_Post_Type_Budget::get_billing_data( $pn_cm_gl_parsed['type'], $pn_cm_gl_parsed['id'] );
                $org_name         = $pn_cm_gl_billing['name'];
                $invoice_type   = get_post_meta($invoice_id, 'pn_cm_invoice_type', true);
                if (empty($invoice_type)) $invoice_type = 'income';
                $invoice_token  = get_post_meta($invoice_id, 'pn_cm_invoice_token', true);
                $invoice_url    = ! empty( $invoice_token ) ? self::pn_cm_invoice_get_public_url( $invoice_token ) : '';
              ?>
                <tr class="pn-customers-manager-pn_cm_invoice-list-item" data-pn_cm_invoice-id="<?php echo esc_attr($invoice_id); ?>" data-invoice-type="<?php echo esc_attr($invoice_type); ?>" data-invoice-status="<?php echo esc_attr($invoice_status); ?>" data-invoice-org="<?php echo esc_attr($org_name); ?>" data-invoice-date="<?php echo esc_attr($invoice_date); ?>">
                  <td class="pn-cm-invoice-list-col-type">
                    <?php if ($invoice_type === 'expense'): ?>
                      <span class="pn-cm-invoice-type-badge pn-cm-invoice-type-expense"><i class="material-icons-outlined" style="font-size:14px;vertical-align:middle;">south_west</i></span>
                    <?php else: ?>
                      <span class="pn-cm-invoice-type-badge pn-cm-invoice-type-income"><i class="material-icons-outlined" style="font-size:14px;vertical-align:middle;">north_east</i></span>
                    <?php endif; ?>
                  </td>
                  <td class="pn-cm-invoice-list-col-number"><?php echo esc_html($invoice_number); ?></td>
                  <td class="pn-cm-invoice-list-col-title"><?php echo esc_html($invoice_title); ?></td>
                  <td class="pn-cm-invoice-list-col-org"><?php echo esc_html($org_name); ?></td>
                  <td class="pn-cm-invoice-list-col-date"><?php echo esc_html($invoice_date); ?></td>
                  <td class="pn-cm-invoice-list-col-status"><?php echo wp_kses(self::get_status_badge($invoice_status), PN_CUSTOMERS_MANAGER_KSES); ?></td>
                  <td class="pn-cm-invoice-list-col-total"><strong><?php echo esc_html(self::format_currency($invoice_total)); ?></strong></td>
                  <td class="pn-cm-invoice-list-col-actions">
                    <?php if ( ! empty( $invoice_url ) ) : ?>
                    <div class="pn-customers-manager-position-relative">
                      <i class="material-icons-outlined pn-customers-manager-menu-more-btn pn-customers-manager-cursor-pointer pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30">more_vert</i>
                      <div class="pn-customers-manager-menu-more pn-customers-manager-z-index-99 pn-customers-manager-display-none-soft">
                        <ul class="pn-customers-manager-list-style-none">
                          <li>
                            <a href="<?php echo esc_url( $invoice_url ); ?>" target="_blank" class="pn-customers-manager-text-decoration-none">
                              <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                                  <p><?php esc_html_e( 'View Invoice', 'pn-customers-manager' ); ?></p>
                                </div>
                                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
                                  <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-ml-30">open_in_new</i>
                                </div>
                              </div>
                            </a>
                          </li>
                          <li>
                            <a href="<?php echo esc_url( $invoice_url ); ?>" target="_blank" class="pn-customers-manager-text-decoration-none">
                              <div class="pn-customers-manager-display-table pn-customers-manager-width-100-percent">
                                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-70-percent">
                                  <p><?php esc_html_e( 'Download', 'pn-customers-manager' ); ?></p>
                                </div>
                                <div class="pn-customers-manager-display-inline-table pn-customers-manager-width-20-percent pn-customers-manager-text-align-right">
                                  <i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-30 pn-customers-manager-ml-30">download</i>
                                </div>
                              </div>
                            </a>
                          </li>
                        </ul>
                      </div>
                    </div>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php else: ?>
          <p class="pn-customers-manager-text-align-center pn-customers-manager-mt-30"><?php esc_html_e('No invoices found.', 'pn-customers-manager'); ?></p>
        <?php endif; ?>
      </div>
    </div>
    <?php
    return ob_get_clean();
  }

  /**
   * View popup content for an invoice.
   */
  public function pn_cm_invoice_view($invoice_id) {
    ob_start();
    self::pn_cm_invoice_register_scripts();
    self::pn_cm_invoice_print_scripts();

    $invoice_number = get_post_meta($invoice_id, 'pn_cm_invoice_number', true);
    $invoice_status = get_post_meta($invoice_id, 'pn_cm_invoice_status', true);
    ?>
      <div class="pn_cm_invoice-view pn-customers-manager-p-30" data-pn_cm_invoice-id="<?php echo esc_attr($invoice_id); ?>">
        <h4 class="pn-customers-manager-text-align-center">
          <?php echo esc_html($invoice_number); ?> &mdash; <?php echo esc_html(get_the_title($invoice_id)); ?>
        </h4>
        <p class="pn-customers-manager-text-align-center">
          <?php echo wp_kses(self::get_status_badge($invoice_status), PN_CUSTOMERS_MANAGER_KSES); ?>
        </p>

        <div class="pn_cm_invoice-view-list">
          <?php foreach (array_merge(self::pn_cm_invoice_get_fields(), self::pn_cm_invoice_get_fields_meta($invoice_id)) as $pn_customers_manager_field): ?>
            <?php echo wp_kses(PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_display_wrapper($pn_customers_manager_field, 'post', $invoice_id), PN_CUSTOMERS_MANAGER_KSES); ?>
          <?php endforeach ?>

          <div class="pn-customers-manager-text-align-right pn-customers-manager-invoice pn-customers-manager-mt-20" data-pn_cm_invoice-id="<?php echo esc_attr($invoice_id); ?>">
            <a href="#" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-customers-manager-popup-open-ajax" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_invoice-edit" data-pn-customers-manager-ajax-type="pn_cm_invoice_edit"><?php esc_html_e('Edit Invoice', 'pn-customers-manager'); ?></a>
          </div>

          <?php
          // Linked source budget section
          $source_budget_id = get_post_meta($invoice_id, 'pn_cm_invoice_source_budget_id', true);
          if (!empty($source_budget_id) && get_post_status($source_budget_id) !== false):
            $bud_number = get_post_meta($source_budget_id, 'pn_cm_budget_number', true);
            $bud_status = get_post_meta($source_budget_id, 'pn_cm_budget_status', true);
          ?>
            <div class="pn-customers-manager-linked-documents pn-customers-manager-mt-20 pn-customers-manager-pt-20" style="border-top: 1px solid #eee;">
              <p class="pn-customers-manager-mb-10"><i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-font-size-18">description</i> <strong><?php esc_html_e('Source Budget', 'pn-customers-manager'); ?></strong></p>
              <div class="pn-customers-manager-mb-5">
                <a href="#" class="pn-customers-manager-popup-open-ajax pn-customers-manager-text-decoration-none" data-pn-customers-manager-popup-id="pn-customers-manager-popup-pn_cm_budget-view" data-pn-customers-manager-ajax-type="pn_cm_budget_view" data-pn_cm_budget-id="<?php echo esc_attr($source_budget_id); ?>">
                  <?php echo esc_html($bud_number); ?> &mdash; <?php echo esc_html(get_the_title($source_budget_id)); ?>
                  <?php echo wp_kses(PN_CUSTOMERS_MANAGER_Post_Type_Budget::get_status_badge($bud_status), PN_CUSTOMERS_MANAGER_KSES); ?>
                </a>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php
    $pn_customers_manager_return_string = ob_get_contents();
    ob_end_clean();
    return $pn_customers_manager_return_string;
  }

  /**
   * New invoice form.
   */
  public function pn_cm_invoice_new() {
    if (!is_user_logged_in()) {
      wp_die(esc_html__('You must be logged in to create a new invoice.', 'pn-customers-manager'), esc_html__('Access Denied', 'pn-customers-manager'), ['response' => 403]);
    }

    ob_start();
    self::pn_cm_invoice_register_scripts();
    self::pn_cm_invoice_print_scripts();
    ?>
      <div class="pn_cm_invoice-new pn-customers-manager-p-30">
        <h4 class="pn-customers-manager-mb-30"><?php esc_html_e('Add new Invoice', 'pn-customers-manager'); ?></h4>

        <form action="" method="post" id="pn-customers-manager-invoice-form-new" class="pn-customers-manager-form">
          <?php foreach (array_merge(self::pn_cm_invoice_get_fields(), self::pn_cm_invoice_get_fields_meta(0)) as $pn_customers_manager_field): ?>
            <?php echo wp_kses(PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder($pn_customers_manager_field, 'post'), PN_CUSTOMERS_MANAGER_KSES); ?>
          <?php endforeach ?>

          <div class="pn-customers-manager-text-align-right">
            <input class="pn-customers-manager-btn" data-pn-customers-manager-type="post" data-pn-customers-manager-subtype="post_new" data-pn-customers-manager-post-type="pn_cm_invoice" type="submit" value="<?php esc_attr_e('Create Invoice', 'pn-customers-manager'); ?>"/>
          </div>
        </form>
      </div>
    <?php
    $pn_customers_manager_return_string = ob_get_contents();
    ob_end_clean();
    return $pn_customers_manager_return_string;
  }

  /**
   * Edit invoice form.
   */
  public function pn_cm_invoice_edit($invoice_id) {
    ob_start();
    self::pn_cm_invoice_register_scripts();
    self::pn_cm_invoice_print_scripts();

    $invoice_number = get_post_meta($invoice_id, 'pn_cm_invoice_number', true);
    ?>
      <div class="pn_cm_invoice-edit pn-customers-manager-p-30">
        <p class="pn-customers-manager-text-align-center pn-customers-manager-mb-0"><?php esc_html_e('Editing', 'pn-customers-manager'); ?></p>
        <h4 class="pn-customers-manager-text-align-center pn-customers-manager-mb-30"><?php echo esc_html($invoice_number); ?> &mdash; <?php echo esc_html(get_the_title($invoice_id)); ?></h4>

        <form action="" method="post" id="pn-customers-manager-invoice-form-edit" class="pn-customers-manager-form">
          <?php
            $pn_cm_invoice_edit_exclude = ['pn_cm_invoice_items_block', 'pn_cm_invoice_totals_block', 'pn_cm_invoice_files_block'];
            foreach (array_merge(self::pn_cm_invoice_get_fields(), self::pn_cm_invoice_get_fields_meta($invoice_id)) as $pn_customers_manager_field):
              if (in_array($pn_customers_manager_field['id'] ?? '', $pn_cm_invoice_edit_exclude, true)) continue;
          ?>
            <?php echo wp_kses(PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder($pn_customers_manager_field, 'post', $invoice_id), PN_CUSTOMERS_MANAGER_KSES); ?>
          <?php endforeach ?>

          <div class="pn-customers-manager-text-align-right">
            <input class="pn-customers-manager-btn" type="submit" data-pn-customers-manager-type="post" data-pn-customers-manager-subtype="post_edit" data-pn-customers-manager-post-type="pn_cm_invoice" data-pn-customers-manager-post-id="<?php echo esc_attr($invoice_id); ?>" value="<?php esc_attr_e('Save Invoice', 'pn-customers-manager'); ?>"/>
          </div>
        </form>
      </div>
    <?php
    $pn_customers_manager_return_string = ob_get_contents();
    ob_end_clean();
    return $pn_customers_manager_return_string;
  }

  /**
   * Add rewrite rule for public invoice view.
   */
  public function pn_cm_invoice_init_rewrite() {
    $slug = self::pn_cm_invoice_get_public_slug();
    $rule = '^' . $slug . '/([a-zA-Z0-9]+)/?$';
    $query = 'index.php?pn_cm_invoice_token=$matches[1]';
    add_rewrite_rule($rule, $query, 'top');

    $stored_rules = get_option('rewrite_rules', []);
    if (!is_array($stored_rules) || !isset($stored_rules[$rule]) || $stored_rules[$rule] !== $query) {
      flush_rewrite_rules(false);
    }
  }

  /**
   * Register the query var for invoice token.
   */
  public function pn_cm_invoice_query_vars($vars) {
    $vars[] = 'pn_cm_invoice_token';
    return $vars;
  }

  /**
   * Handle template redirect for public invoice view.
   */
  public function pn_cm_invoice_template_redirect() {
    $token = get_query_var('pn_cm_invoice_token');

    if (empty($token)) {
      return;
    }

    $token = sanitize_text_field($token);

    $post_statuses = ['publish'];
    if (current_user_can('manage_options')) {
      $post_statuses = ['publish', 'draft', 'private', 'pending'];
    }

    $invoices = get_posts([
      'post_type' => 'pn_cm_invoice',
      'numberposts' => 1,
      'post_status' => $post_statuses,
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
      'meta_key' => 'pn_cm_invoice_token',
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
      'meta_value' => $token,
      'fields' => 'ids',
    ]);

    if (empty($invoices)) {
      global $wp_query;
      $wp_query->set_404();
      status_header(404);
      return;
    }

    $invoice_id = $invoices[0];
    $template = PN_CUSTOMERS_MANAGER_DIR . 'templates/public/single-pn_cm_invoice.php';

    if (file_exists($template)) {
      set_query_var('pn_cm_invoice_id', $invoice_id);
      include $template;
      exit;
    }
  }

  /**
   * Render the edit form for a single invoice item.
   */
  public static function pn_cm_invoice_render_item_edit_form($item_id, $invoice_id) {
    $item = self::get_invoice_item($invoice_id, $item_id);

    if (!$item) {
      return '<p>' . esc_html__('Item not found.', 'pn-customers-manager') . '</p>';
    }

    $is_phase = ($item['item_type'] === 'phase');

    $fields = [];

    $fields['pn_cm_item_description'] = [
      'id'       => 'pn_cm_item_description',
      'class'    => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input'    => 'input',
      'type'     => 'text',
      'required' => true,
      'value'    => $item['description'],
      'label'    => __('Description', 'pn-customers-manager'),
    ];

    if (!$is_phase) {
      $fields['pn_cm_item_type'] = [
        'id'      => 'pn_cm_item_type',
        'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
        'input'   => 'select',
        'label'   => __('Type', 'pn-customers-manager'),
        'value'   => $item['item_type'],
        'options' => [
          'hours' => esc_html__('Hours', 'pn-customers-manager'),
          'fixed' => esc_html__('Fixed', 'pn-customers-manager'),
        ],
      ];
      $fields['pn_cm_item_quantity'] = [
        'id'    => 'pn_cm_item_quantity',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type'  => 'number',
        'value' => $item['quantity'],
        'label' => __('Quantity', 'pn-customers-manager'),
        'step'  => '0.01',
        'min'   => '0',
      ];
      $fields['pn_cm_item_unit_price'] = [
        'id'    => 'pn_cm_item_unit_price',
        'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
        'input' => 'input',
        'type'  => 'number',
        'value' => $item['unit_price'],
        'label' => __('Unit price', 'pn-customers-manager'),
        'step'  => '0.01',
        'min'   => '0',
      ];
    }

    $fields['pn_customers_manager_ajax_nonce'] = [
      'id' => 'pn_customers_manager_ajax_nonce',
      'input' => 'input',
      'type' => 'nonce',
    ];

    ob_start();
    ?>
    <div class="pn-cm-invoice-edit-item-popup pn-customers-manager-p-30"
         data-item-id="<?php echo esc_attr($item_id); ?>"
         data-invoice-id="<?php echo esc_attr($invoice_id); ?>"
         data-item-type="<?php echo esc_attr($item['item_type']); ?>">
      <h4 class="pn-customers-manager-mb-30">
        <?php echo $is_phase ? esc_html__('Edit phase', 'pn-customers-manager') : esc_html__('Edit item', 'pn-customers-manager'); ?>
      </h4>
      <?php foreach ($fields as $field): ?>
        <?php echo wp_kses(PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder($field, 'post', 0), PN_CUSTOMERS_MANAGER_KSES); ?>
      <?php endforeach; ?>
      <div class="pn-customers-manager-text-align-right pn-customers-manager-mt-15">
        <a href="#" class="pn-customers-manager-btn pn-cm-invoice-popup-save"><?php esc_html_e('Save', 'pn-customers-manager'); ?></a>
      </div>
    </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Render the add form for a new invoice item.
   */
  public static function pn_cm_invoice_render_item_add_form($invoice_id) {
    $fields = [];

    $fields['pn_cm_item_type'] = [
      'id'      => 'pn_cm_item_type',
      'class'   => 'pn-customers-manager-select pn-customers-manager-width-100-percent',
      'input'   => 'select',
      'label'   => __('Type', 'pn-customers-manager'),
      'value'   => 'fixed',
      'options' => [
        'hours' => esc_html__('Hours', 'pn-customers-manager'),
        'fixed' => esc_html__('Fixed', 'pn-customers-manager'),
        'phase' => esc_html__('Phase', 'pn-customers-manager'),
      ],
    ];
    $fields['pn_cm_item_description'] = [
      'id'       => 'pn_cm_item_description',
      'class'    => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input'    => 'input',
      'type'     => 'text',
      'required' => true,
      'label'    => __('Description', 'pn-customers-manager'),
    ];
    $fields['pn_cm_item_quantity'] = [
      'id'    => 'pn_cm_item_quantity',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type'  => 'number',
      'value' => '1',
      'label' => __('Quantity', 'pn-customers-manager'),
      'step'  => '0.01',
      'min'   => '0',
    ];
    $fields['pn_cm_item_unit_price'] = [
      'id'    => 'pn_cm_item_unit_price',
      'class' => 'pn-customers-manager-input pn-customers-manager-width-100-percent',
      'input' => 'input',
      'type'  => 'number',
      'value' => '0',
      'label' => __('Unit price', 'pn-customers-manager'),
      'step'  => '0.01',
      'min'   => '0',
    ];
    $fields['pn_customers_manager_ajax_nonce'] = [
      'id' => 'pn_customers_manager_ajax_nonce',
      'input' => 'input',
      'type' => 'nonce',
    ];

    ob_start();
    ?>
    <div class="pn-cm-invoice-edit-item-popup pn-customers-manager-p-30"
         data-invoice-id="<?php echo esc_attr($invoice_id); ?>">
      <h4 class="pn-customers-manager-mb-30"><?php esc_html_e('Add item', 'pn-customers-manager'); ?></h4>
      <?php foreach ($fields as $field): ?>
        <?php echo wp_kses(PN_CUSTOMERS_MANAGER_Forms::pn_customers_manager_input_wrapper_builder($field, 'post', 0), PN_CUSTOMERS_MANAGER_KSES); ?>
      <?php endforeach; ?>
      <div class="pn-customers-manager-text-align-right pn-customers-manager-mt-15">
        <a href="#" class="pn-customers-manager-btn pn-cm-invoice-popup-add-save"><?php esc_html_e('Add item', 'pn-customers-manager'); ?></a>
      </div>
    </div>
    <?php
    return ob_get_clean();
  }

  /**
   * Process recurring invoices cron job.
   * This function is called daily to check if any recurring invoices need to be renewed.
   */
  public static function process_recurring_invoices() {
    // Get all published invoices with recurring enabled
    $args = [
      'post_type' => 'pn_cm_invoice',
      'post_status' => 'publish',
      'numberposts' => -1,
      'fields' => 'ids',
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
      'meta_query' => [
        [
          'key' => 'pn_cm_invoice_recurring',
          'value' => 'on',
          'compare' => '='
        ]
      ]
    ];

    $invoice_ids = get_posts($args);

    if (empty($invoice_ids)) {
      return;
    }

    $renewed_invoices = [];
    $today = current_time('Y-m-d');

    foreach ($invoice_ids as $invoice_id) {
      // Check if a specific next date is set
      $next_date_override = get_post_meta($invoice_id, 'pn_cm_invoice_recurring_next_date', true);

      if (!empty($next_date_override)) {
        $next_renewal_date = $next_date_override;
      } else {
        $last_recurring_date = get_post_meta($invoice_id, 'pn_cm_invoice_last_recurring_date', true);

        // If no last recurring date, use the invoice creation date
        if (empty($last_recurring_date)) {
          $invoice_date = get_post_meta($invoice_id, 'pn_cm_invoice_date', true);
          $last_recurring_date = !empty($invoice_date) ? $invoice_date : get_the_date('Y-m-d', $invoice_id);
        }

        // Calculate next renewal date based on period
        $period = get_post_meta($invoice_id, 'pn_cm_invoice_recurring_period', true);
        if (empty($period)) {
          $period = 'yearly';
        }
        $period_map = [
          'monthly'   => '+1 month',
          'quarterly' => '+3 months',
          'biannual'  => '+6 months',
          'yearly'    => '+1 year',
        ];
        $interval = isset($period_map[$period]) ? $period_map[$period] : '+1 year';
        $next_renewal_date = gmdate('Y-m-d', strtotime($last_recurring_date . ' ' . $interval));
      }

      if ($today >= $next_renewal_date) {
        // Create new invoice
        $new_invoice_id = self::duplicate_invoice_for_recurring($invoice_id);

        if ($new_invoice_id) {
          // Update last recurring date and clear next date override in original invoice
          update_post_meta($invoice_id, 'pn_cm_invoice_last_recurring_date', $today);
          delete_post_meta($invoice_id, 'pn_cm_invoice_recurring_next_date');

          $renewed_invoices[] = [
            'original_id' => $invoice_id,
            'new_id' => $new_invoice_id,
            'original_number' => get_post_meta($invoice_id, 'pn_cm_invoice_number', true),
            'new_number' => get_post_meta($new_invoice_id, 'pn_cm_invoice_number', true),
            'organization_id' => get_post_meta($new_invoice_id, 'pn_cm_invoice_organization_id', true),
          ];
        }
      }
    }

    // Send notification email if any invoices were renewed
    if (!empty($renewed_invoices)) {
      self::send_recurring_invoice_notification($renewed_invoices);
    }
  }

  /**
   * Duplicate an invoice for recurring billing.
   *
   * @param int $invoice_id Original invoice ID
   * @return int|false New invoice ID or false on failure
   */
  private static function duplicate_invoice_for_recurring($invoice_id) {
    $original_post = get_post($invoice_id);
    if (!$original_post) {
      return false;
    }

    // Create new invoice post
    $new_post_data = [
      'post_title' => $original_post->post_title,
      'post_type' => 'pn_cm_invoice',
      'post_status' => 'publish',
    ];

    $new_invoice_id = wp_insert_post($new_post_data);
    if (is_wp_error($new_invoice_id)) {
      return false;
    }

    // Copy all meta fields except specific ones
    $exclude_meta = ['pn_cm_invoice_number', 'pn_cm_invoice_token', 'pn_cm_invoice_date',
                     'pn_cm_invoice_due_date', 'pn_cm_invoice_paid_at', 'pn_cm_invoice_last_recurring_date',
                     'pn_cm_invoice_recurring_next_date'];

    $meta_keys = get_post_meta($invoice_id);
    foreach ($meta_keys as $key => $values) {
      if (in_array($key, $exclude_meta)) {
        continue;
      }

      foreach ($values as $value) {
        add_post_meta($new_invoice_id, $key, maybe_unserialize($value));
      }
    }

    // Generate new invoice number and token
    $new_number = self::pn_cm_invoice_generate_number();
    $new_token = self::pn_cm_invoice_generate_token();

    update_post_meta($new_invoice_id, 'pn_cm_invoice_number', $new_number);
    update_post_meta($new_invoice_id, 'pn_cm_invoice_token', $new_token);

    // Set new dates
    $today = current_time('Y-m-d');
    $default_due_days = (int) get_option('pn_customers_manager_invoice_default_due_days', 30);
    $due_date = gmdate('Y-m-d', strtotime($today . ' +' . $default_due_days . ' days'));

    update_post_meta($new_invoice_id, 'pn_cm_invoice_date', $today);
    update_post_meta($new_invoice_id, 'pn_cm_invoice_due_date', $due_date);

    // Set status to draft for review
    update_post_meta($new_invoice_id, 'pn_cm_invoice_status', 'draft');

    // Initialize last_recurring_date for the new invoice
    update_post_meta($new_invoice_id, 'pn_cm_invoice_last_recurring_date', $today);

    return $new_invoice_id;
  }

  /**
   * Send email notification to administrator about renewed invoices.
   *
   * @param array $renewed_invoices Array of renewed invoice data
   */
  private static function send_recurring_invoice_notification($renewed_invoices) {
    $admin_email = get_option('admin_email');
    $site_name = get_bloginfo('name');

    // translators: %s is the site name.
    $subject = sprintf(__('[%s] Recurring Invoices Automatically Generated', 'pn-customers-manager'), $site_name);

    // translators: %1$s is a line break, %2$s is the sentence about which invoices were generated.
    $message = sprintf(__('Hello,%1$s%2$s', 'pn-customers-manager'), "\n\n",
                       // translators: %s is the current date.
                       sprintf(__('The following recurring invoices have been automatically generated on %s:', 'pn-customers-manager'),
                               current_time(get_option('date_format')))) . "\n\n";

    foreach ($renewed_invoices as $invoice) {
      $pn_cm_rn_parsed  = PN_CUSTOMERS_MANAGER_Post_Type_Budget::parse_client_selector_value( $invoice['organization_id'] );
      $pn_cm_rn_billing = PN_CUSTOMERS_MANAGER_Post_Type_Budget::get_billing_data( $pn_cm_rn_parsed['type'], $pn_cm_rn_parsed['id'] );
      $org_name = ! empty( $pn_cm_rn_billing['name'] ) ? $pn_cm_rn_billing['name'] : __( 'No client', 'pn-customers-manager' );
      $invoice_url = admin_url('post.php?post=' . $invoice['new_id'] . '&action=edit');

      $message .= sprintf("- %s â†’ %s (%s)\n   %s: %s\n   %s\n\n",
        $invoice['original_number'],
        $invoice['new_number'],
        $org_name,
        __('Status', 'pn-customers-manager'),
        __('Draft (pending review)', 'pn-customers-manager'),
        $invoice_url
      );
    }

    // translators: %d is the number of invoices generated.
    $message .= "\n" . sprintf(__('Total invoices generated: %d', 'pn-customers-manager'), count($renewed_invoices)) . "\n\n";
    $message .= sprintf(__('You can review and modify these invoices in the WordPress admin panel before sending them to clients.', 'pn-customers-manager')) . "\n\n";
    $message .= __('This is an automated message from the PN Customers Manager plugin.', 'pn-customers-manager');

    // Try to use MAILPN if available, otherwise use wp_mail
    if (class_exists('MAILPN') && method_exists('MAILPN', 'send')) {
      MAILPN::send($admin_email, $subject, $message);
    } else {
      wp_mail($admin_email, $subject, $message);
    }
  }

  // â"€â"€ Overdue invoice payment reminders â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€

  /**
   * Process overdue invoice payment reminders (called by daily cron).
   *
   * Checks all "sent" income invoices that have exceeded the configured
   * reminder threshold. Sends one admin summary email and optionally
   * individual client reminder emails with PDF attachment.
   */
  public static function process_overdue_reminders() {
    $enabled = get_option( 'pn_customers_manager_invoice_payment_reminder', '1' );
    if ( '1' !== $enabled ) {
      return;
    }

    $reminder_days = absint( get_option( 'pn_customers_manager_invoice_payment_reminder_days', 30 ) );
    if ( $reminder_days < 1 ) {
      $reminder_days = 30;
    }

    $cutoff_date = gmdate( 'Y-m-d', strtotime( '-' . $reminder_days . ' days', current_time( 'timestamp' ) ) );

    // Query all sent income invoices that haven't had a reminder sent yet.
    // We fetch all and filter by date in PHP because the date comparison
    // needs to check due_date first with fallback to invoice_date.
    $args = [
      'post_type'   => 'pn_cm_invoice',
      'post_status' => 'publish',
      'numberposts' => -1,
      'fields'      => 'ids',
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
      'meta_query'  => [
        'relation' => 'AND',
        [
          'key'     => 'pn_cm_invoice_status',
          'value'   => 'sent',
          'compare' => '=',
        ],
        [
          'key'     => 'pn_cm_invoice_type',
          'value'   => 'income',
          'compare' => '=',
        ],
        [
          'key'     => 'pn_cm_invoice_reminder_sent',
          'compare' => 'NOT EXISTS',
        ],
      ],
    ];

    $invoice_ids = get_posts( $args );

    if ( empty( $invoice_ids ) ) {
      return;
    }

    $overdue_invoices   = [];
    $send_client_email  = '1' === get_option( 'pn_customers_manager_invoice_payment_reminder_client', '0' );

    foreach ( $invoice_ids as $invoice_id ) {
      $due_date     = get_post_meta( $invoice_id, 'pn_cm_invoice_due_date', true );
      $invoice_date = get_post_meta( $invoice_id, 'pn_cm_invoice_date', true );

      // Use due date if available, otherwise fall back to invoice date.
      $reference_date = ! empty( $due_date ) ? $due_date : $invoice_date;
      if ( empty( $reference_date ) ) {
        $reference_date = get_the_date( 'Y-m-d', $invoice_id );
      }

      // Skip if the reference date is after the cutoff (not yet overdue).
      if ( $reference_date > $cutoff_date ) {
        continue;
      }

      $invoice_number  = get_post_meta( $invoice_id, 'pn_cm_invoice_number', true );
      $organization_id = get_post_meta( $invoice_id, 'pn_cm_invoice_organization_id', true );
      $total           = get_post_meta( $invoice_id, 'pn_cm_invoice_total', true );

      $parsed  = PN_CUSTOMERS_MANAGER_Post_Type_Budget::parse_client_selector_value( $organization_id );
      $billing = PN_CUSTOMERS_MANAGER_Post_Type_Budget::get_billing_data( $parsed['type'], $parsed['id'] );

      $client_name = ! empty( $billing['name'] ) ? $billing['name'] : __( 'No client', 'pn-customers-manager' );

      $days_overdue = intval( ( current_time( 'timestamp' ) - strtotime( $reference_date ) ) / DAY_IN_SECONDS );

      $overdue_invoices[] = [
        'invoice_id'      => $invoice_id,
        'invoice_number'  => $invoice_number,
        'client_name'     => $client_name,
        'client_email'    => ! empty( $billing['email'] ) ? $billing['email'] : '',
        'total'           => $total,
        'days_overdue'    => $days_overdue,
        'reference_date'  => $reference_date,
        'organization_id' => $organization_id,
      ];

      // Send individual client reminder if enabled.
      if ( $send_client_email && ! empty( $billing['email'] ) ) {
        self::send_overdue_client_reminder( $invoice_id, $invoice_number, $billing, $total );
      }

      // Mark reminder as sent to prevent duplicate sends.
      update_post_meta( $invoice_id, 'pn_cm_invoice_reminder_sent', current_time( 'Y-m-d' ) );

      // Log the reminder action.
      if ( class_exists( 'PN_CUSTOMERS_MANAGER_Activity_Log' ) ) {
        PN_CUSTOMERS_MANAGER_Activity_Log::log(
          'status_change',
          'invoice',
          $invoice_id,
          $invoice_number,
          sprintf(
            /* translators: %1$s: invoice number, %2$s: client name, %3$d: days overdue */
            __( 'Overdue payment reminder sent for invoice %1$s (%2$s) — %3$d days overdue.', 'pn-customers-manager' ),
            $invoice_number,
            $client_name,
            $days_overdue
          )
        );
      }
    }

    // Send one admin summary email for all overdue invoices.
    if ( ! empty( $overdue_invoices ) ) {
      self::send_overdue_admin_notification( $overdue_invoices );
    }
  }

  /**
   * Send a summary email to the admin listing all overdue invoices.
   *
   * @param array $overdue_invoices Array of overdue invoice data.
   */
  private static function send_overdue_admin_notification( $overdue_invoices ) {
    $admin_email = get_option( 'admin_email' );
    $site_name   = get_bloginfo( 'name' );

    /* translators: %s is the site name. */
    $subject = sprintf( __( '[%s] Overdue invoice reminders', 'pn-customers-manager' ), $site_name );

    /* translators: %1$s is a line break, %2$s is the current date. */
    $message = sprintf(
      __( 'Hello,%1$sThe following invoices are overdue as of %2$s:', 'pn-customers-manager' ),
      "\n\n",
      current_time( get_option( 'date_format' ) )
    ) . "\n\n";

    foreach ( $overdue_invoices as $invoice ) {
      $edit_url = admin_url( 'post.php?post=' . $invoice['invoice_id'] . '&action=edit' );
      $message .= sprintf(
        "- %s — %s\n   %s: %s\n   %s: %s\n   %s: %d\n   %s\n\n",
        $invoice['invoice_number'],
        $invoice['client_name'],
        __( 'Total', 'pn-customers-manager' ),
        $invoice['total'],
        __( 'Client email', 'pn-customers-manager' ),
        ! empty( $invoice['client_email'] ) ? $invoice['client_email'] : __( 'N/A', 'pn-customers-manager' ),
        __( 'Days overdue', 'pn-customers-manager' ),
        $invoice['days_overdue'],
        $edit_url
      );
    }

    /* translators: %d is the number of overdue invoices. */
    $message .= "\n" . sprintf( __( 'Total overdue invoices: %d', 'pn-customers-manager' ), count( $overdue_invoices ) ) . "\n\n";
    $message .= __( 'This is an automated message from the PN Customers Manager plugin.', 'pn-customers-manager' );

    // Try to use MAILPN if available, otherwise use wp_mail.
    if ( class_exists( 'MAILPN' ) && method_exists( 'MAILPN', 'send' ) ) {
      MAILPN::send( $admin_email, $subject, $message );
    } else {
      wp_mail( $admin_email, $subject, $message );
    }
  }

  /**
   * Send a payment reminder email to the client with the invoice PDF attached.
   *
   * @param int    $invoice_id     The invoice post ID.
   * @param string $invoice_number The invoice number.
   * @param array  $billing        Billing data from get_billing_data().
   * @param string $total          The invoice total amount.
   */
  private static function send_overdue_client_reminder( $invoice_id, $invoice_number, $billing, $total ) {
    $client_email = ! empty( $billing['email'] ) ? $billing['email'] : '';
    if ( empty( $client_email ) ) {
      return;
    }

    $client_name = ! empty( $billing['name'] ) ? $billing['name'] : '';
    $site_name   = get_bloginfo( 'name' );

    // Build subject line.
    $subject_template = get_option(
      'pn_customers_manager_invoice_payment_reminder_client_subject',
      __( 'Payment reminder — Invoice {number}', 'pn-customers-manager' )
    );
    $subject = str_replace( '{number}', $invoice_number, $subject_template );

    // Gather invoice data.
    $invoice_date    = get_post_meta( $invoice_id, 'pn_cm_invoice_date', true );
    $due_date        = get_post_meta( $invoice_id, 'pn_cm_invoice_due_date', true );
    $token           = get_post_meta( $invoice_id, 'pn_cm_invoice_token', true );
    $public_url      = ! empty( $token ) ? self::pn_cm_invoice_get_public_url( $token ) : '';
    $payment_details = get_option( 'pn_customers_manager_accounting_payment_details', '' );

    // Build HTML email body.
    $body  = '<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; color: #333;">';
    $body .= '<h2 style="color: #333;">' . esc_html( $subject ) . '</h2>';

    if ( ! empty( $client_name ) ) {
      /* translators: %s is the client name. */
      $body .= '<p>' . sprintf( esc_html__( 'Dear %s,', 'pn-customers-manager' ), esc_html( $client_name ) ) . '</p>';
    }

    $body .= '<p>' . esc_html__( 'This is a friendly reminder that the following invoice remains unpaid:', 'pn-customers-manager' ) . '</p>';

    $body .= '<table style="width: 100%; border-collapse: collapse; margin: 20px 0;">';
    $body .= '<tr><td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">' . esc_html__( 'Invoice number', 'pn-customers-manager' ) . '</td>';
    $body .= '<td style="padding: 8px; border: 1px solid #ddd;">' . esc_html( $invoice_number ) . '</td></tr>';

    if ( ! empty( $invoice_date ) ) {
      $body .= '<tr><td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">' . esc_html__( 'Invoice date', 'pn-customers-manager' ) . '</td>';
      $body .= '<td style="padding: 8px; border: 1px solid #ddd;">' . esc_html( $invoice_date ) . '</td></tr>';
    }

    if ( ! empty( $due_date ) ) {
      $body .= '<tr><td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">' . esc_html__( 'Due date', 'pn-customers-manager' ) . '</td>';
      $body .= '<td style="padding: 8px; border: 1px solid #ddd;">' . esc_html( $due_date ) . '</td></tr>';
    }

    $body .= '<tr><td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">' . esc_html__( 'Total due', 'pn-customers-manager' ) . '</td>';
    $body .= '<td style="padding: 8px; border: 1px solid #ddd; font-size: 1.1em; font-weight: bold;">' . esc_html( $total ) . '</td></tr>';
    $body .= '</table>';

    if ( ! empty( $payment_details ) ) {
      $body .= '<h3 style="margin-top: 25px;">' . esc_html__( 'Payment details', 'pn-customers-manager' ) . '</h3>';
      $body .= '<div style="background: #f8f9fa; padding: 15px; border-radius: 4px; white-space: pre-line;">' . wp_kses_post( $payment_details ) . '</div>';
    }

    if ( ! empty( $public_url ) ) {
      $body .= '<p style="margin-top: 25px;">';
      $body .= '<a href="' . esc_url( $public_url ) . '" style="display: inline-block; padding: 10px 20px; background: #0073aa; color: #fff; text-decoration: none; border-radius: 4px;">' . esc_html__( 'View invoice', 'pn-customers-manager' ) . '</a>';
      $body .= '</p>';
    }

    $body .= '<p style="margin-top: 30px; font-size: 0.9em; color: #666;">';
    /* translators: %s is the company/site name. */
    $body .= sprintf( esc_html__( 'If you have already made this payment, please disregard this reminder. — %s', 'pn-customers-manager' ), esc_html( $site_name ) );
    $body .= '</p>';
    $body .= '</div>';

    $headers     = [ 'Content-Type: text/html; charset=UTF-8' ];
    $attachments = [];

    // Generate PDF attachment if DOMPDF is available.
    if ( class_exists( '\\Dompdf\\Dompdf' ) ) {
      $html    = self::render_invoice_pdf_html( $invoice_id );
      $dompdf  = new \Dompdf\Dompdf();
      $dompdf->set_option( 'isRemoteEnabled', true );
      $dompdf->set_option( 'defaultFont', 'DejaVu Sans' );
      $dompdf->setPaper( 'A4', 'portrait' );
      $dompdf->loadHtml( $html );
      $dompdf->render();

      $pdf_filename = self::get_invoice_pdf_filename( $invoice_id ) . '.pdf';
      $tmp_dir      = get_temp_dir();
      $tmp_path     = $tmp_dir . $pdf_filename;

      // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing temp PDF for email attachment.
      file_put_contents( $tmp_path, $dompdf->output() );
      $attachments[] = $tmp_path;
    }

    wp_mail( $client_email, $subject, $body, $headers, $attachments );

    // Clean up temp PDF file.
    if ( ! empty( $attachments ) ) {
      foreach ( $attachments as $file ) {
        if ( file_exists( $file ) ) {
          wp_delete_file( $file );
        }
      }
    }
  }

  // â"€â"€ Quick-link block â"€â"€

  /**
   * Render quick-link block for admin metabox.
   */
  /**
   * Render the AI upload drop-zone for income and expense invoices.
   */
  private function render_ai_upload_zone( $invoice_id ) {
    $invoice_type = $invoice_id ? get_post_meta( $invoice_id, 'pn_cm_invoice_type', true ) : '';
    if ( empty( $invoice_type ) ) {
      $invoice_type = 'income';
    }
    ob_start();
    ?>
    <div class="pn-cm-invoice-ai-upload-zone" data-invoice-id="<?php echo esc_attr( intval( $invoice_id ) ); ?>" data-invoice-type="<?php echo esc_attr( $invoice_type ); ?>">
      <div class="pn-cm-invoice-ai-upload-dropzone">
        <i class="material-icons-outlined pn-cm-ai-upload-icon">auto_awesome</i>
        <div class="pn-cm-ai-upload-text"><?php esc_html_e( 'Drop a PDF or image to auto-fill with AI', 'pn-customers-manager' ); ?></div>
        <div class="pn-cm-ai-upload-subtext"><?php esc_html_e( 'PDF, JPG or PNG - max 10 MB', 'pn-customers-manager' ); ?></div>
        <div class="pn-cm-ai-upload-loader">
          <div class="pn-customers-manager-loader-circle"><div></div><div></div><div></div><div></div></div>
          <span class="pn-cm-ai-upload-loader-text"><?php esc_html_e( 'Analyzing with AI…', 'pn-customers-manager' ); ?></span>
        </div>
        <div class="pn-cm-ai-upload-success-bar">
          <i class="material-icons-outlined">check_circle</i>
          <span class="pn-cm-ai-upload-success-filename"></span>
          <a href="#" class="pn-cm-ai-upload-retry"><?php esc_html_e( 'Upload another', 'pn-customers-manager' ); ?></a>
        </div>
        <input type="file" class="pn-cm-ai-upload-file-input" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" style="display:none;" />
      </div>
      <input type="hidden" name="pn_cm_invoice_pending_temp_file" class="pn-cm-ai-upload-temp-file" value="" />
    </div>
    <?php
    return ob_get_clean();
  }

  private function render_quick_link_block( $invoice_id ) {
    if ( empty( $invoice_id ) ) {
      return '';
    }
    $token = get_post_meta( $invoice_id, 'pn_cm_invoice_token', true );
    if ( empty( $token ) ) {
      return '';
    }
    $public_url = self::pn_cm_invoice_get_public_url( $token );

    ob_start();
    ?>
      <div class="pn-cm-invoice-admin-quick-link">
        <a href="<?php echo esc_url( $public_url ); ?>" target="_blank" class="pn-cm-invoice-admin-quick-link-btn">
          <i class="material-icons-outlined">open_in_new</i>
          <?php esc_html_e( 'View public invoice', 'pn-customers-manager' ); ?>
        </a>
        <a href="#" class="pn-cm-invoice-admin-quick-link-copy pn-customers-manager-btn-copy" data-pn-customers-manager-copy-text="<?php echo esc_attr( $public_url ); ?>">
          <i class="material-icons-outlined">content_copy</i>
          <?php esc_html_e( 'Copy URL', 'pn-customers-manager' ); ?>
        </a>
      </div>
    <?php
    return ob_get_clean();
  }

  // â”€â”€ Admin list columns â”€â”€

  /**
   * Custom columns for invoice list table.
   */
  public function pn_cm_invoice_admin_columns( $columns ) {
    $new = [];
    $new['cb'] = $columns['cb'];
    $new['pn_cm_invoice_type_col'] = esc_html__( 'Type', 'pn-customers-manager' );
    $new['pn_cm_invoice_number'] = esc_html__( 'Number', 'pn-customers-manager' );
    $new['title'] = $columns['title'];
    $new['pn_cm_invoice_organization'] = esc_html__( 'Client', 'pn-customers-manager' );
    $new['pn_cm_invoice_status'] = esc_html__( 'Status', 'pn-customers-manager' );
    $new['pn_cm_invoice_total'] = esc_html__( 'Total', 'pn-customers-manager' );
    $new['pn_cm_invoice_date_col'] = esc_html__( 'Date', 'pn-customers-manager' );
    return $new;
  }

  /**
   * Render custom column content.
   */
  public function pn_cm_invoice_admin_column_content( $column, $post_id ) {
    switch ( $column ) {
      case 'pn_cm_invoice_type_col':
        $type = get_post_meta( $post_id, 'pn_cm_invoice_type', true );
        if ( $type === 'expense' ) {
          echo '<span class="pn-cm-invoice-type-badge pn-cm-invoice-type-expense"><i class="material-icons-outlined" style="font-size:14px;vertical-align:middle;">south_west</i> ' . esc_html__( 'Expense', 'pn-customers-manager' ) . '</span>';
        } else {
          echo '<span class="pn-cm-invoice-type-badge pn-cm-invoice-type-income"><i class="material-icons-outlined" style="font-size:14px;vertical-align:middle;">north_east</i> ' . esc_html__( 'Income', 'pn-customers-manager' ) . '</span>';
        }
        break;

      case 'pn_cm_invoice_number':
        $number = get_post_meta( $post_id, 'pn_cm_invoice_number', true );
        echo esc_html( $number );
        break;

      case 'pn_cm_invoice_organization':
        $inv_col_raw    = get_post_meta( $post_id, 'pn_cm_invoice_organization_id', true );
        $inv_col_parsed = PN_CUSTOMERS_MANAGER_Post_Type_Budget::parse_client_selector_value( $inv_col_raw );
        if ( ! empty( $inv_col_parsed['id'] ) ) {
          $inv_billing = PN_CUSTOMERS_MANAGER_Post_Type_Budget::get_billing_data( $inv_col_parsed['type'], $inv_col_parsed['id'] );
          echo esc_html( $inv_billing['name'] );
        } else {
          echo '-';
        }
        break;

      case 'pn_cm_invoice_status':
        $status = get_post_meta( $post_id, 'pn_cm_invoice_status', true );
        echo wp_kses_post( self::get_status_badge( $status ? $status : 'draft' ) );
        break;

      case 'pn_cm_invoice_total':
        $total = floatval( get_post_meta( $post_id, 'pn_cm_invoice_total', true ) );
        echo esc_html( self::format_currency( $total ) );
        break;

      case 'pn_cm_invoice_date_col':
        $date = get_post_meta( $post_id, 'pn_cm_invoice_date', true );
        if ( ! empty( $date ) ) {
          echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $date ) ) );
        } else {
          echo '-';
        }
        break;
    }
  }

  /**
   * Sortable columns.
   */
  public function pn_cm_invoice_admin_sortable_columns( $columns ) {
    $columns['pn_cm_invoice_number']   = 'pn_cm_invoice_number';
    $columns['pn_cm_invoice_status']   = 'pn_cm_invoice_status';
    $columns['pn_cm_invoice_total']    = 'pn_cm_invoice_total';
    $columns['pn_cm_invoice_date_col'] = 'pn_cm_invoice_date';
    return $columns;
  }

  /**
   * Handle sorting by custom meta keys.
   */
  public function pn_cm_invoice_admin_sort_columns( $query ) {
    if ( ! is_admin() || ! $query->is_main_query() ) {
      return;
    }
    if ( $query->get( 'post_type' ) !== 'pn_cm_invoice' ) {
      return;
    }
    $orderby = $query->get( 'orderby' );
    switch ( $orderby ) {
      case 'pn_cm_invoice_number':
        $query->set( 'meta_key', 'pn_cm_invoice_number' );
        $query->set( 'orderby', 'meta_value' );
        break;
      case 'pn_cm_invoice_status':
        $query->set( 'meta_key', 'pn_cm_invoice_status' );
        $query->set( 'orderby', 'meta_value' );
        break;
      case 'pn_cm_invoice_total':
        $query->set( 'meta_key', 'pn_cm_invoice_total' );
        $query->set( 'orderby', 'meta_value_num' );
        break;
      case 'pn_cm_invoice_date':
        $query->set( 'meta_key', 'pn_cm_invoice_date' );
        $query->set( 'orderby', 'meta_value' );
        break;
    }
  }

  /**
   * Enqueue styles on admin invoice list page.
   */
  public function pn_cm_invoice_admin_list_styles( $hook ) {
    if ( $hook !== 'edit.php' ) {
      return;
    }
    $screen = get_current_screen();
    if ( ! $screen || $screen->post_type !== 'pn_cm_invoice' ) {
      return;
    }
    wp_enqueue_style( 'pn-customers-manager-invoice', PN_CUSTOMERS_MANAGER_URL . 'assets/css/pn-customers-manager-invoice.css', [], PN_CUSTOMERS_MANAGER_VERSION );
    wp_enqueue_style( 'pn-customers-manager-material-icons', PN_CUSTOMERS_MANAGER_URL . 'assets/css/material-icons-outlined.min.css', [], PN_CUSTOMERS_MANAGER_VERSION );
  }

  /**
   * Write a debug log entry for the AI invoice vision process.
   *
   * Logs are stored in the invoice files directory as ai-vision-debug.log.
   * Only writes if the pn_customers_manager_ai_vision_debug option is enabled.
   *
   * @param string $message  Log message.
   * @param mixed  $data     Optional data to dump (array, object, string, etc.).
   * @param string $level    Log level: INFO, ERROR, WARNING, DEBUG.
   */
  public static function ai_vision_log( $message, $data = null, $level = 'INFO' ) {
    if ( ! get_option( 'pn_customers_manager_ai_vision_debug', false ) ) {
      return;
    }

    $dir = self::get_invoice_files_dir();
    $log_file = $dir . '/ai-vision-debug.log';

    $timestamp = gmdate( 'Y-m-d H:i:s' );
    $entry = "[{$timestamp}] [{$level}] {$message}";

    if ( $data !== null ) {
      if ( is_array( $data ) || is_object( $data ) ) {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- Debug logging.
        $entry .= "\n" . print_r( $data, true );
      } else {
        $entry .= "\n" . $data;
      }
    }

    $entry .= "\n" . str_repeat( '-', 80 ) . "\n";

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Debug log file write.
    file_put_contents( $log_file, $entry, FILE_APPEND | LOCK_EX );
  }

  /**
   * Call AI vision API to analyze an invoice/receipt file.
   *
   * @param string $file_path     Absolute path to the file on disk.
   * @param string $invoice_type  Invoice type: 'income' or 'expense'. Default 'expense'.
   * @return array|WP_Error Extracted fields array or WP_Error on failure.
   */
  public static function call_ai_vision( $file_path, $invoice_type = 'expense' ) {
    self::ai_vision_log( '========== AI VISION CALL START ==========', null, 'INFO' );
    self::ai_vision_log( 'File path', $file_path );
    self::ai_vision_log( 'Invoice type', $invoice_type );

    if ( ! class_exists( 'PN_CUSTOMERS_MANAGER_WhatsApp_AI' ) || ! method_exists( 'PN_CUSTOMERS_MANAGER_WhatsApp_AI', 'get_ai_providers' ) ) {
      self::ai_vision_log( 'AI module not available', null, 'ERROR' );
      return new \WP_Error( 'no_ai', __( 'AI module is not available.', 'pn-customers-manager' ) );
    }

    // Resolve the base (global) model.
    $base_model = get_option( 'pn_customers_manager_whatsapp_ai_model', 'gpt-4o-mini' );

    // Resolve vision model and its API key (if vision is enabled).
    $vision_enabled  = get_option( 'pn_customers_manager_invoice_vision_enabled', '' ) === 'on';
    $vision_provider = get_option( 'pn_customers_manager_invoice_vision_provider', 'openai' );
    $vision_model    = null;
    $vision_api_key  = '';

    if ( $vision_enabled ) {
      $vision_provider_map = [
        'openai' => [
          'model'      => 'gpt-4o-mini',
          'key_option' => 'pn_customers_manager_invoice_vision_openai_key',
        ],
        'qwen' => [
          'model'      => 'qwen-max',
          'key_option' => 'pn_customers_manager_invoice_vision_qwen_key',
        ],
      ];

      $vp = $vision_provider_map[ $vision_provider ] ?? $vision_provider_map['openai'];
      $vision_model   = $vp['model'];
      $vision_api_key = get_option( $vp['key_option'], '' );

      self::ai_vision_log( 'Vision enabled', [
        'vision_provider' => $vision_provider,
        'vision_model'    => $vision_model,
        'vision_key_set'  => ! empty( $vision_api_key ) ? 'Yes' : 'No',
      ] );
    }

    // Determine which model to use for the first attempt.
    // Vision-capable models can be used directly; text-only models will be tried first
    // and if they fail (all-zero items), the vision model retries.
    $vision_capable = [ 'gpt-4o', 'gpt-4o-mini', 'gpt-4-turbo', 'qwen-max', 'qwen-plus' ];
    $base_is_vision = in_array( $base_model, $vision_capable, true );

    // If the base model already supports vision, use it directly (no need for fallback).
    // If vision is not enabled and base is not vision-capable, use it anyway (best effort).
    $model = $base_model;

    // If vision is enabled and the base model is NOT vision-capable, still try the base
    // model first (it may extract text from PDFs). We will check the result and retry
    // with the vision model if items have no prices.
    // If vision is enabled and the base IS vision-capable, just use it directly.

    $provider = PN_CUSTOMERS_MANAGER_WhatsApp_AI::resolve_provider_for_model( $model );
    $api_key  = get_option( $provider['key_option'], '' );

    self::ai_vision_log( 'AI Configuration', [
      'base_model'     => $base_model,
      'base_is_vision' => $base_is_vision ? 'Yes' : 'No',
      'vision_enabled' => $vision_enabled ? 'Yes' : 'No',
      'model'          => $model,
      'provider_url'   => $provider['url'] ?? 'N/A',
      'provider_key'   => $provider['key_option'] ?? 'N/A',
      'api_key_set'    => ! empty( $api_key ) ? 'Yes (length: ' . strlen( $api_key ) . ')' : 'No',
    ] );

    if ( empty( $api_key ) ) {
      // If the base model has no key but vision is enabled, skip to the vision model directly.
      if ( $vision_enabled && ! empty( $vision_api_key ) ) {
        self::ai_vision_log( 'No base API key, skipping to vision model directly' );
        $model    = $vision_model;
        $provider = PN_CUSTOMERS_MANAGER_WhatsApp_AI::resolve_provider_for_model( $model );
        $api_key  = $vision_api_key;
      } else {
        self::ai_vision_log( 'No API key configured', null, 'ERROR' );
        return new \WP_Error( 'no_key', __( 'No AI API key configured. Please configure an API key in Settings > AI Providers.', 'pn-customers-manager' ) );
      }
    }

    // --- Read and prepare the file ---

    $mime = mime_content_type( $file_path );
    self::ai_vision_log( 'File details', [
      'mime_type' => $mime,
      'file_size' => file_exists( $file_path ) ? size_format( filesize( $file_path ) ) : 'FILE NOT FOUND',
      'exists'    => file_exists( $file_path ) ? 'Yes' : 'No',
    ] );

    $is_pdf = ( $mime === 'application/pdf' );

    // Convert PDF to PNG image for vision API calls.
    if ( $is_pdf ) {
      self::ai_vision_log( 'PDF detected, converting to PNG via Imagick' );
      if ( ! class_exists( 'Imagick' ) ) {
        self::ai_vision_log( 'Imagick not available', null, 'ERROR' );
        return new \WP_Error( 'no_imagick', __( 'PDF analysis requires the Imagick PHP extension. Please upload a JPG or PNG image instead.', 'pn-customers-manager' ) );
      }
      try {
        $imagick = new \Imagick();
        $imagick->setResolution( 200, 200 );
        $imagick->readImage( $file_path . '[0]' ); // First page only.
        $imagick->setImageFormat( 'png' );
        $file_contents = $imagick->getImageBlob();
        self::ai_vision_log( 'PDF converted to PNG', [
          'png_size' => size_format( strlen( $file_contents ) ),
        ] );
        $imagick->clear();
        $imagick->destroy();
        $mime = 'image/png';
      } catch ( \Exception $e ) {
        self::ai_vision_log( 'PDF conversion failed', $e->getMessage(), 'ERROR' );
        // translators: %s is the error message from the PDF conversion library.
        return new \WP_Error( 'pdf_convert', sprintf( __( 'Could not convert PDF to image: %s. Please upload a JPG or PNG image instead.', 'pn-customers-manager' ), $e->getMessage() ) );
      }
    } else {
      // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local file for AI processing.
      $file_contents = file_get_contents( $file_path );
      if ( $file_contents === false ) {
        self::ai_vision_log( 'Could not read file', null, 'ERROR' );
        return new \WP_Error( 'file_read', __( 'Could not read file.', 'pn-customers-manager' ) );
      }
      self::ai_vision_log( 'File read successfully', [
        'content_size' => size_format( strlen( $file_contents ) ),
      ] );
    }

    $base64   = base64_encode( $file_contents );
    $data_url = 'data:' . $mime . ';base64,' . $base64;

    self::ai_vision_log( 'Base64 encoded', [
      'base64_length' => strlen( $base64 ),
      'mime_for_api'  => $mime,
    ] );

    // --- Build the prompt ---

    $prompt = self::build_vision_prompt( $invoice_type );

    // --- First attempt with the resolved model ---

    $parsed = self::send_vision_request( $model, $provider['url'], $api_key, $prompt, $data_url );

    if ( is_wp_error( $parsed ) ) {
      // If the base model failed and vision is available, try the vision model.
      if ( $vision_enabled && ! $base_is_vision && $model !== $vision_model && ! empty( $vision_api_key ) ) {
        self::ai_vision_log( 'Base model failed, retrying with vision model: ' . $vision_model );
        $vision_prov = PN_CUSTOMERS_MANAGER_WhatsApp_AI::resolve_provider_for_model( $vision_model );
        $parsed      = self::send_vision_request( $vision_model, $vision_prov['url'], $vision_api_key, $prompt, $data_url );
      }

      if ( is_wp_error( $parsed ) ) {
        return $parsed;
      }
    }

    // --- Check if items have all-zero prices (sign of a text-only model ignoring the image) ---

    if ( $vision_enabled && ! $base_is_vision && $model !== $vision_model && ! empty( $vision_api_key ) ) {
      $needs_vision_retry = self::items_have_no_prices( $parsed );

      if ( $needs_vision_retry ) {
        self::ai_vision_log( 'All item unit_prices are 0 — text-only model likely ignored the image. Retrying with vision model: ' . $vision_model );
        $vision_prov  = PN_CUSTOMERS_MANAGER_WhatsApp_AI::resolve_provider_for_model( $vision_model );
        $vision_result = self::send_vision_request( $vision_model, $vision_prov['url'], $vision_api_key, $prompt, $data_url );

        if ( ! is_wp_error( $vision_result ) && ! self::items_have_no_prices( $vision_result ) ) {
          self::ai_vision_log( 'Vision model returned items with prices, using vision result' );
          $parsed = $vision_result;
        } else {
          self::ai_vision_log( 'Vision model also returned no prices, keeping base result' );
        }
      }
    }

    self::ai_vision_log( 'Parsed AI result', $parsed );
    self::ai_vision_log( '========== AI VISION CALL END (success) ==========' );

    return $parsed;
  }

  /**
   * Build the extraction prompt for the given invoice type.
   *
   * @param string $invoice_type 'income' or 'expense'.
   * @return string
   */
  private static function build_vision_prompt( $invoice_type ) {
    if ( $invoice_type === 'income' ) {
      return 'Analyze this document image and extract client/billing data for an income invoice. Return ONLY a valid JSON object with these keys:
- "invoice_number": the invoice number exactly as printed on the document (string)
- "organization": client/customer company name being billed (string)
- "organization_address": client street address (string)
- "organization_city": client city (string)
- "organization_postal_code": client postal/ZIP code (string)
- "organization_country": client country ISO 2-letter code, e.g. "ES", "IE", "US" (string)
- "organization_fiscal_id": client tax ID / VAT number / CIF / NIF (string)
- "date": invoice/document date in YYYY-MM-DD format (string)
- "due_date": payment due date in YYYY-MM-DD format, or empty if not found (string)
- "description": brief summary of all invoiced items/services/concepts, comma-separated (string)
- "items": array of line items, each with "concept" (string), "quantity" (number), "unit_price" (number). Extract every item/service line from the document.
- "subtotal": base amount before tax, as a number (number)
- "tax_rate": tax/VAT percentage, as a number (number). If no VAT/tax is applied, use 0.
- "irpf_rate": IRPF withholding percentage if present, as a number (number), 0 if not found
- "discount_rate": discount percentage if present, as a number (number), 0 if not found

If a field cannot be determined, use an empty string for strings or 0 for numbers. For items, use an empty array [] if no individual items can be identified.';
    }

    return 'Analyze this invoice/receipt image and extract the following data. Return ONLY a valid JSON object with these keys:
- "organization": vendor/supplier company name (string)
- "organization_address": vendor street address (string)
- "organization_city": vendor city (string)
- "organization_postal_code": vendor postal/ZIP code (string)
- "organization_country": vendor country ISO 2-letter code, e.g. "ES", "IE", "US" (string)
- "organization_fiscal_id": vendor tax ID / VAT number / CIF / NIF (string)
- "supplier_number": invoice number from the supplier (string)
- "date": invoice date in YYYY-MM-DD format (string)
- "due_date": payment due date in YYYY-MM-DD format, or empty if not found (string)
- "description": brief summary of all invoiced items/services/concepts, comma-separated (string)
- "items": array of line items, each with "concept" (string), "quantity" (number), "unit_price" (number). Extract every item/service line from the invoice.
- "subtotal": base amount before tax, as a number (number)
- "tax_rate": tax/VAT percentage, as a number (number). If no VAT/tax is applied, use 0.
- "irpf_rate": IRPF withholding percentage if present, as a number (number), 0 if not found
- "category": expense category like "Software", "Hosting", "Office", "Services", "Materials", "Travel", etc. (string)
- "payment_method": payment method if visible, e.g. "Bank transfer", "Card", "PayPal", or empty if not found (string)

If a field cannot be determined, use an empty string for strings or 0 for numbers. For items, use an empty array [] if no individual items can be identified.';
  }

  /**
   * Send a single vision API request and return the parsed result or WP_Error.
   *
   * @param string $model    Model name.
   * @param string $url      Provider API URL.
   * @param string $api_key  API key.
   * @param string $prompt   Extraction prompt.
   * @param string $data_url Base64 data URL of the image.
   * @return array|\WP_Error Parsed JSON result or error.
   */
  private static function send_vision_request( $model, $url, $api_key, $prompt, $data_url ) {
    $messages = [
      [
        'role'    => 'system',
        'content' => 'You are an invoice data extraction assistant. Extract data from the uploaded invoice/receipt and return ONLY a JSON object. No markdown, no code fences, just raw JSON.',
      ],
      [
        'role'    => 'user',
        'content' => [
          [ 'type' => 'text', 'text' => $prompt ],
          [ 'type' => 'image_url', 'image_url' => [ 'url' => $data_url ] ],
        ],
      ],
    ];

    $body = [
      'model'       => $model,
      'messages'    => $messages,
      'temperature' => 0.1,
    ];

    self::ai_vision_log( 'Sending API request', [
      'url'         => $url,
      'model'       => $model,
      'temperature' => 0.1,
      'timeout'     => 60,
      'body_size'   => size_format( strlen( wp_json_encode( $body ) ) ),
    ] );

    $time_start = microtime( true );

    $response = wp_remote_post( $url, [
      'timeout' => 60,
      'headers' => [
        'Content-Type'  => 'application/json',
        'Authorization' => 'Bearer ' . $api_key,
      ],
      'body' => wp_json_encode( $body ),
    ] );

    $time_elapsed = round( microtime( true ) - $time_start, 2 );

    if ( is_wp_error( $response ) ) {
      self::ai_vision_log( 'API request failed (WP_Error)', [
        'error_code'    => $response->get_error_code(),
        'error_message' => $response->get_error_message(),
        'elapsed_sec'   => $time_elapsed,
      ], 'ERROR' );
      return $response;
    }

    $status_code = wp_remote_retrieve_response_code( $response );
    $body_raw    = wp_remote_retrieve_body( $response );

    self::ai_vision_log( 'API response received', [
      'status_code' => $status_code,
      'elapsed_sec' => $time_elapsed,
      'body_length' => strlen( $body_raw ),
    ] );

    if ( $status_code !== 200 ) {
      self::ai_vision_log( 'API returned non-200 status', [
        'status_code' => $status_code,
        'body'        => substr( $body_raw, 0, 2000 ),
      ], 'ERROR' );
      // translators: %1$d is the HTTP status code, %2$s is the response body from the AI API.
      return new \WP_Error( 'api_error', sprintf( __( 'AI API returned status %1$d: %2$s', 'pn-customers-manager' ), $status_code, substr( $body_raw, 0, 500 ) ) );
    }

    $data = json_decode( $body_raw, true );

    if ( ! empty( $data['usage'] ) ) {
      self::ai_vision_log( 'API token usage', $data['usage'] );
    }

    if ( empty( $data['choices'][0]['message']['content'] ) ) {
      self::ai_vision_log( 'AI returned empty content', [
        'full_response' => substr( $body_raw, 0, 2000 ),
      ], 'ERROR' );
      return new \WP_Error( 'no_content', __( 'AI returned an empty response.', 'pn-customers-manager' ) );
    }

    $content = $data['choices'][0]['message']['content'];
    self::ai_vision_log( 'AI raw content (before cleanup)', $content, 'DEBUG' );

    // Strip markdown code fences if present.
    $content = preg_replace( '/^```(?:json)?\s*/i', '', $content );
    $content = preg_replace( '/\s*```$/', '', $content );
    $content = trim( $content );

    self::ai_vision_log( 'AI content (after cleanup)', $content, 'DEBUG' );

    $parsed = json_decode( $content, true );
    if ( ! is_array( $parsed ) ) {
      self::ai_vision_log( 'JSON parse failed', [
        'json_last_error'     => json_last_error(),
        'json_last_error_msg' => json_last_error_msg(),
        'raw_content'         => $content,
      ], 'ERROR' );
      return new \WP_Error( 'parse_error', __( 'Could not parse AI response as JSON.', 'pn-customers-manager' ) );
    }

    return $parsed;
  }

  /**
   * Check whether a parsed AI result has items but all unit_price values are zero.
   *
   * This indicates the model could not read the image (text-only model).
   *
   * @param array $parsed Parsed AI result.
   * @return bool True if items exist but all prices are zero.
   */
  private static function items_have_no_prices( $parsed ) {
    if ( empty( $parsed['items'] ) || ! is_array( $parsed['items'] ) ) {
      return false; // No items at all — nothing to compare.
    }

    foreach ( $parsed['items'] as $item ) {
      if ( ! empty( $item['unit_price'] ) && (float) $item['unit_price'] > 0 ) {
        return false; // At least one item has a price.
      }
    }

    return true; // All items have zero or missing prices.
  }
}