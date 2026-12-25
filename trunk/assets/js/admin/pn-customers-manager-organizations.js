/**
 * CRM Organizations Dashboard JS.
 *
 * Handles UI interactions and AJAX calls for the organization list page.
 * Mirrors the clients dashboard structure with grid/list views, filtering,
 * sorting, and pagination.
 *
 * @since 1.2.210
 */
(function ($) {
  'use strict';

  var cfg  = window.pnCmOrgs || {};
  var i18n = cfg.i18n || {};
  var currentView = 'grid';
  var currentStage = '';
  var currentSearch = '';
  var currentOrderby = 'date';
  var currentOrder = 'DESC';
  var currentPage = 1;
  var currentPerPage = 20;
  var searchTimer = null;

  function init() {
    var $pp = $('#pn-cm-orgs-per-page');
    if ($pp.length) {
      currentPerPage = parseInt($pp.val(), 10) || 20;
    }
    loadOrganizations();
    bindEvents();
  }

  function bindEvents() {
    // View toggle.
    $(document).on('click', '.pn-cm-orgs-view-btn', function () {
      $('.pn-cm-orgs-view-btn').removeClass('active');
      $(this).addClass('active');
      currentView = $(this).data('view');
      var $content = $('#pn-cm-orgs-content');
      $content.removeClass('pn-cm-clients-grid pn-cm-clients-list');
      $content.addClass(currentView === 'list' ? 'pn-cm-clients-list' : 'pn-cm-clients-grid');
      loadOrganizations();
    });

    // Drawer open/close helpers.
    function openDrawer(drawerId) {
      closeDrawer();
      var $drawer = $('#' + drawerId);
      if (!$drawer.length) return;
      $drawer.addClass('pn-cm-clients-drawer-open');
      $('#pn-cm-orgs-drawer-overlay').addClass('pn-cm-clients-drawer-open');
      $('body').addClass('pn-cm-clients-drawer-active');
    }
    function closeDrawer() {
      $('.pn-cm-clients-drawer').removeClass('pn-cm-clients-drawer-open');
      $('#pn-cm-orgs-drawer-overlay').removeClass('pn-cm-clients-drawer-open');
      $('body').removeClass('pn-cm-clients-drawer-active');
    }

    // Sort drawer toggle.
    $(document).on('click', '#pn-cm-orgs-sort-toggle', function (e) {
      e.preventDefault();
      e.stopPropagation();
      openDrawer('pn-cm-orgs-sort-drawer');
    });

    // Filter drawer toggle.
    $(document).on('click', '#pn-cm-orgs-filter-toggle', function (e) {
      e.preventDefault();
      e.stopPropagation();
      openDrawer('pn-cm-orgs-filter-drawer');
    });

    // Close drawer on overlay click, close button, or Escape key.
    $(document).on('click', '.pn-cm-clients-drawer-close, #pn-cm-orgs-drawer-overlay', closeDrawer);
    $(document).on('keydown', function (e) { if (e.key === 'Escape') closeDrawer(); });

    // Clear all filters button.
    $(document).on('click', '#pn-cm-orgs-clear-filters', function () {
      $('#pn-cm-orgs-search').val('');
      currentSearch = '';
      currentPage = 1;
      closeDrawer();
      loadOrganizations();
    });

    // Stage tabs.
    $(document).on('click', '.pn-cm-orgs-stage-tab', function (e) {
      e.preventDefault();
      e.stopPropagation();
      $('.pn-cm-orgs-stage-tab').removeClass('active');
      $(this).addClass('active');
      currentStage = $(this).data('stage');
      currentPage = 1;
      loadOrganizations();
    });

    // Search with ofbounce.
    $(document).on('input', '#pn-cm-orgs-search', function () {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(function () {
        currentSearch = $('#pn-cm-orgs-search').val() || '';
        currentPage = 1;
        loadOrganizations();
      }, 400);
    });

    // Order by.
    $(document).on('change', '#pn-cm-orgs-orderby', function () {
      currentOrderby = $(this).val();
      currentPage = 1;
      closeDrawer();
      loadOrganizations();
    });

    // Order direction toggle.
    $(document).on('click', '#pn-cm-orgs-order-toggle', function () {
      var $btn = $(this);
      var $label = $btn.find('.pn-cm-clients-order-label');
      if (currentOrder === 'ASC') {
        currentOrder = 'DESC';
        $btn.data('order', 'DESC');
        $btn.attr('title', i18n.orderDesc || 'Descending');
        $btn.find('.material-icons-outlined').text('arrow_downward');
        if ($label.length) {
          $label.text(i18n.orderDesc || 'Descending');
        }
      } else {
        currentOrder = 'ASC';
        $btn.data('order', 'ASC');
        $btn.attr('title', i18n.orderAsc || 'Ascending');
        $btn.find('.material-icons-outlined').text('arrow_upward');
        if ($label.length) {
          $label.text(i18n.orderAsc || 'Ascending');
        }
      }
      currentPage = 1;
      loadOrganizations();
    });

    // Per page.
    $(document).on('change', '#pn-cm-orgs-per-page', function () {
      currentPerPage = parseInt($(this).val(), 10) || 20;
      currentPage = 1;
      loadOrganizations();
    });

    // Pagination buttons.
    $(document).on('click', '.pn-cm-orgs-page-btn', function () {
      var page = $(this).data('page');
      if (page && page !== currentPage) {
        currentPage = page;
        loadOrganizations();
      }
    });

    // Stage pipeline dot click.
    $(document).on('click', '.pn-cm-orgs-wrap .pn-cm-clients-stage-dot', function (e) {
      e.stopPropagation();
      var $dot = $(this);
      var $pipeline = $dot.closest('.pn-cm-clients-stage-pipeline');
      var newStage = $dot.data('stage');
      var clientId = $pipeline.data('client-id');

      var formData = new FormData();
      formData.append('action', 'pn_customers_manager_ajax');
      formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
      formData.append('pn_customers_manager_ajax_type', 'pn_cm_client_update_stage');
      formData.append('client_type', 'organization');
      formData.append('client_id', clientId);
      formData.append('new_stage', newStage);

      // Optimistically update pipeline visuals.
      updatePipelineVisuals($pipeline, newStage);

      fetch(cfg.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: formData,
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res.error_key) {
            alert((i18n.error || 'Error') + ': ' + res.error_content);
          }
        });
    });

    // Add organization button.
    $(document).on('click', '#pn-cm-orgs-add, .pn-cm-orgs-add-trigger', function () {
      openAddOrgPopup();
    });

    // Save new organization.
    $(document).on('click', '#pn-cm-org-add-save', function () {
      var $btn = $(this);
      var title = $('#pn-cm-org-add-title').val().trim();
      var email = $('#pn-cm-org-add-email').val().trim();
      var phone = $('#pn-cm-org-add-phone').val().trim();
      var stage = $('#pn-cm-org-add-stage').val();

      if (!title) {
        alert(i18n.errorTitle || 'Organization title is required.');
        $('#pn-cm-org-add-title').focus();
        return;
      }

      $btn.prop('disabled', true).text(i18n.saving || 'Saving...');

      var formData = new FormData();
      formData.append('action', 'pn_customers_manager_ajax');
      formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
      formData.append('pn_customers_manager_ajax_type', 'pn_cm_org_add');
      formData.append('title', title);
      formData.append('email', email);
      formData.append('phone', phone);
      formData.append('stage', stage);

      fetch(cfg.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: formData,
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          $btn.prop('disabled', false).text(i18n.save || 'Save');
          if (res.error_key) {
            alert((i18n.error || 'Error') + ': ' + res.error_content);
          } else {
            closeAddOrgPopup();
            loadOrganizations();
          }
        })
        .catch(function () {
          $btn.prop('disabled', false).text(i18n.save || 'Save');
          alert(i18n.errorGeneric || 'An error occurred. Please try again.');
        });
    });

    // Cancel add org popup.
    $(document).on('click', '#pn-cm-org-add-cancel', function () {
      closeAddOrgPopup();
    });

    // Click on card or row to open view popup.
    $(document).on('click', '.pn-cm-orgs-wrap .pn-cm-clients-card, .pn-cm-orgs-wrap .pn-cm-clients-table tbody tr', function (e) {
      if ($(e.target).closest('select, a, button, .pn-cm-clients-edit-btn, .pn-cm-clients-stage-dot, .pn-cm-clients-stage-pipeline').length) {
        return;
      }
      var orgId = $(this).data('org-id');
      if (orgId) {
        openOrgViewPopup(orgId);
      }
    });

    // Edit button click.
    $(document).on('click', '.pn-cm-orgs-wrap .pn-cm-clients-edit-btn, #pn-cm-orgs-view-popup .pn-cm-clients-edit-btn', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var orgId = $(this).data('org-id');
      if (orgId) {
        openOrgEditPopup(orgId);
      }
    });

    // Save org edit.
    $(document).on('click', '.pn-cm-orgs-edit-save', function () {
      var $wrap = $(this).closest('.pn-cm-orgs-edit-form-wrap');
      var orgId = $wrap.data('org-id');
      var $btn = $(this);
      $btn.prop('disabled', true).html('<span class="pn-customers-manager-loader-circle-waiting" style="display:inline-block;vertical-align:middle;width:16px;height:16px;margin-right:4px"><span></span><span></span><span></span><span></span></span>');

      var formData = new FormData();
      formData.append('action', 'pn_customers_manager_ajax');
      formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
      formData.append('pn_customers_manager_ajax_type', 'pn_cm_org_save');
      formData.append('org_id', orgId);

      $wrap.find('input, select, textarea').each(function () {
        var name = $(this).attr('name');
        if (name) {
          formData.append(name, $(this).val());
        }
      });

      fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          $btn.prop('disabled', false).text(i18n.save || 'Save');
          if (res.error_key) {
            alert((i18n.error || 'Error') + ': ' + (res.error_content || ''));
          } else {
            pn_customers_manager_Popups.close('pn-cm-orgs-edit-popup');
            loadOrganizations();
          }
        })
        .catch(function () {
          $btn.prop('disabled', false).text(i18n.save || 'Save');
        });
    });

    // Cancel edit.
    $(document).on('click', '.pn-cm-orgs-edit-cancel', function () {
      pn_customers_manager_Popups.close('pn-cm-orgs-edit-popup');
    });

    // Delete org.
    $(document).on('click', '.pn-cm-orgs-delete-btn', function () {
      var orgId = $(this).data('org-id');
      if (!confirm(i18n.confirmDelete || 'Are you sure you want to delete this organization?')) return;

      var formData = new FormData();
      formData.append('action', 'pn_customers_manager_ajax');
      formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
      formData.append('pn_customers_manager_ajax_type', 'pn_cm_org_delete');
      formData.append('org_id', orgId);

      fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res.error_key) {
            alert((i18n.error || 'Error') + ': ' + (res.error_content || ''));
          } else {
            pn_customers_manager_Popups.close('pn-cm-orgs-view-popup');
            pn_customers_manager_Popups.close('pn-cm-orgs-edit-popup');
            loadOrganizations();
          }
        });
    });

    // Transform organization to client.
    $(document).on('click', '.pn-cm-org-to-client-btn', function () {
      var orgId = $(this).data('org-id');
      if (!confirm(i18n.confirmTransformToClient || 'Transform this organization into a client? The organization will be deleted.')) return;

      var $btn = $(this);
      $btn.prop('disabled', true);

      var formData = new FormData();
      formData.append('action', 'pn_customers_manager_ajax');
      formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
      formData.append('pn_customers_manager_ajax_type', 'pn_cm_org_to_client');
      formData.append('org_id', orgId);

      fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          $btn.prop('disabled', false);
          if (res.error_key) {
            alert((i18n.error || 'Error') + ': ' + (res.error_content || ''));
          } else {
            pn_customers_manager_Popups.close('pn-cm-orgs-view-popup');
            loadOrganizations();
          }
        })
        .catch(function () {
          $btn.prop('disabled', false);
          alert(i18n.errorGeneric || 'An error occurred. Please try again.');
        });
    });

    // Tabs inside org view popup.
    $(document).on('click', '#pn-cm-orgs-view-popup .pn-customers-manager-tab-links', function () {
      var $btn = $(this);
      var targetId = $btn.data('pn-customers-manager-id');
      var $wrapper = $btn.closest('.pn-customers-manager-tabs-wrapper');

      $wrapper.find('.pn-customers-manager-tab-links').removeClass('active');
      $btn.addClass('active');

      $wrapper.find('.pn-customers-manager-tab-content').addClass('pn-customers-manager-display-none');
      $wrapper.find('#' + targetId).removeClass('pn-customers-manager-display-none');
    });

    // CSV Import trigger.
    $(document).on('click', '#pn-cm-orgs-csv-import', function (e) {
      e.preventDefault();
      var $trigger = $('#pn-cm-csv-import-trigger');
      if ($trigger.length) {
        $trigger.trigger('click');
      }
    });

    // CSV Export.
    $(document).on('click', '#pn-cm-orgs-csv-export', function (e) {
      e.preventDefault();
      var $form = $('<form>', {
        method: 'POST',
        action: cfg.ajaxUrl,
        css: { display: 'none' }
      });
      $form.append($('<input>', { type: 'hidden', name: 'action', value: 'pn_customers_manager_ajax' }));
      $form.append($('<input>', { type: 'hidden', name: 'pn_customers_manager_ajax_nonce', value: cfg.nonce }));
      $form.append($('<input>', { type: 'hidden', name: 'pn_customers_manager_ajax_type', value: 'pn_cm_org_export_csv' }));
      $('body').append($form);
      $form.submit().remove();
    });
  }

  function loadOrganizations() {
    var $content = $('#pn-cm-orgs-content');

    $content.html('<div class="pn-customers-manager-waiting pn-customers-manager-display-block"><div class="pn-customers-manager-loader-circle-waiting"><div></div><div></div><div></div><div></div></div></div>');

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_org_get_list');
    formData.append('stage', currentStage);
    formData.append('search', currentSearch);
    formData.append('view', currentView);
    formData.append('page', currentPage);
    formData.append('per_page', currentPerPage);
    formData.append('orderby', currentOrderby);
    formData.append('order', currentOrder);

    fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData,
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.error_key) {
          $content.html('<div class="pn-cm-clients-empty"><p>' + (i18n.error || 'Error') + '</p></div>');
          $('#pn-cm-orgs-pagination').html('');
        } else {
          $content.html(res.html);
          $('#pn-cm-orgs-pagination').html(res.pagination_html || '');
          // Reinitialize tooltips for dynamically loaded content.
          if (window.PN_CUSTOMERS_MANAGER_Tooltips) {
            PN_CUSTOMERS_MANAGER_Tooltips.init('.pn-cm-orgs-wrap .pn-customers-manager-tooltip');
          }
        }
      })
      .catch(function () {
        $content.html('<div class="pn-cm-clients-empty"><p>' + (i18n.error || 'Error') + '</p></div>');
        $('#pn-cm-orgs-pagination').html('');
      });
  }

  function updatePipelineVisuals($pipeline, newStage) {
    var $dots = $pipeline.find('.pn-cm-clients-stage-dot');
    var $connectors = $pipeline.find('.pn-cm-clients-stage-connector');
    var found = false;

    $dots.each(function (i) {
      var $dot = $(this);
      var stage = $dot.data('stage');

      $dot.removeClass('active current');
      $dot.find('.pn-cm-clients-stage-current-ring').remove();

      if (!found) {
        $dot.addClass('active');
      }
      if (stage === newStage) {
        $dot.addClass('current');
        $dot.append('<span class="pn-cm-clients-stage-current-ring"></span>');
        found = true;
      }

      if (i > 0) {
        var $conn = $connectors.eq(i - 1);
        $conn.toggleClass('active', !found || stage === newStage);
      }
    });
  }

  function openAddOrgPopup() {
    var stageOptions = '';
    if (cfg.stages && cfg.stages.length) {
      for (var i = 0; i < cfg.stages.length; i++) {
        stageOptions += '<option value="' + cfg.stages[i] + '"' + (i === 0 ? ' selected' : '') + '>' + cfg.stages[i] + '</option>';
      }
    }

    var html = '<div class="pn-cm-clients-add-dialog active" style="border:none;padding:24px;">'
      + '<h3 style="margin:0 0 20px;">' + (i18n.addOrg || 'Add Organization') + '</h3>'
      + '<label>' + (i18n.title || 'Title') + ' *</label>'
      + '<input aria-label="' + (i18n.title || 'Title') + ' *" type="text" id="pn-cm-org-add-title" />'
      + '<label>' + (i18n.email || 'Email') + '</label>'
      + '<input aria-label="' + (i18n.email || 'Email') + '" type="email" id="pn-cm-org-add-email" />'
      + '<label>' + (i18n.phone || 'Phone') + '</label>'
      + '<input aria-label="' + (i18n.phone || 'Phone') + '" type="tel" id="pn-cm-org-add-phone" />'
      + '<label>' + (i18n.stage || 'Stage') + '</label>'
      + '<select aria-label="' + (i18n.stage || 'Stage') + '" id="pn-cm-org-add-stage">' + stageOptions + '</select>'
      + '<div class="pn-cm-clients-add-actions">'
      + '<button type="button" class="pn-cm-clients-btn-primary" id="pn-cm-org-add-save">' + (i18n.save || 'Save') + '</button>'
      + '<button type="button" id="pn-cm-org-add-cancel" style="background:none;border:1px solid #c3c4c7;padding:8px 16px;border-radius:6px;cursor:pointer;">' + (i18n.cancel || 'Cancel') + '</button>'
      + '</div>'
      + '</div>';

    var $body = $('#pn-cm-orgs-add-body');
    $body.html(html);
    pn_customers_manager_Popups.open('pn-cm-orgs-add-popup');
    setTimeout(function () { $('#pn-cm-org-add-title').focus(); }, 100);
  }

  function closeAddOrgPopup() {
    pn_customers_manager_Popups.close('pn-cm-orgs-add-popup');
  }

  function openOrgViewPopup(orgId) {
    var $body = $('#pn-cm-orgs-view-body');
    $body.html('<div class="pn-customers-manager-waiting pn-customers-manager-display-block"><div class="pn-customers-manager-loader-circle-waiting"><div></div><div></div><div></div><div></div></div></div>');
    pn_customers_manager_Popups.open('pn-cm-orgs-view-popup');

    var fd = new FormData();
    fd.append('action', 'pn_customers_manager_ajax');
    fd.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    fd.append('pn_customers_manager_ajax_type', 'pn_cm_org_view');
    fd.append('org_id', orgId);

    fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.error_key) {
          $body.html('<div class="pn-cm-clients-empty"><p>' + (i18n.error || 'Error') + '</p></div>');
        } else {
          $body.html(res.html);
          if (window.PN_CUSTOMERS_MANAGER_Tooltips) {
            PN_CUSTOMERS_MANAGER_Tooltips.init('#pn-cm-orgs-view-popup .pn-customers-manager-tooltip');
          }
        }
      });
  }

  function openOrgEditPopup(orgId) {
    var $body = $('#pn-cm-orgs-edit-body');
    $body.html('<div class="pn-customers-manager-waiting pn-customers-manager-display-block"><div class="pn-customers-manager-loader-circle-waiting"><div></div><div></div><div></div><div></div></div></div>');
    pn_customers_manager_Popups.open('pn-cm-orgs-edit-popup');

    var fd = new FormData();
    fd.append('action', 'pn_customers_manager_ajax');
    fd.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    fd.append('pn_customers_manager_ajax_type', 'pn_cm_org_edit_form');
    fd.append('org_id', orgId);

    fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.error_key) {
          $body.html('<div class="pn-cm-clients-empty"><p>' + (i18n.error || 'Error') + '</p></div>');
        } else {
          $body.html(res.html);
        }
      });
  }

  $(document).ready(function () {
    if ($('.pn-cm-orgs-wrap').length) {
      init();
    }
  });

})(jQuery);
