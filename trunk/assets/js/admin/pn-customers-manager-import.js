/**
 * PN Customers Manager – Import Wizard (GHL & Zoho).
 *
 * Shared handler for the tabbed import wizards. Each platform tab is
 * initialized with its own ImportWizard instance.
 *
 * @since 1.2.60
 */
/* global jQuery, pnCmImportGhl, pnCmImportZoho */
(function ($) {
  'use strict';

  // ── Helpers ───────────────────────────────────────────────────────────

  function esc(str) {
    var d = document.createElement('div');
    d.appendChild(document.createTextNode(str));
    return d.innerHTML;
  }

  function isNonceError(errorKey) {
    return errorKey && errorKey.indexOf('nonce') !== -1;
  }

  function ajaxPost(config, actionType, params, onSuccess, onError) {
    var data = $.extend({
      action: 'pn_customers_manager_ajax',
      pn_customers_manager_ajax_type: actionType,
      pn_customers_manager_ajax_nonce: config.nonce
    }, params);

    $.post(config.ajaxUrl, data, function (raw) {
      var res;
      try { res = typeof raw === 'string' ? JSON.parse(raw) : raw; } catch (e) {
        if (onError) onError();
        return;
      }
      if (res.error_key && res.error_key !== '') {
        if (onError) onError(res.error_content || res.error_key, isNonceError(res.error_key));
        return;
      }
      if (onSuccess) onSuccess(res);
    }).fail(function () {
      if (onError) onError();
    });
  }

  // ── ImportWizard class ────────────────────────────────────────────────

  /**
   * @param {string} platform  'ghl' or 'zoho'
   * @param {object} config    Localized config (pnCmImportGhl / pnCmImportZoho)
   */
  function ImportWizard(platform, config) {
    this.p      = platform;
    this.c      = config;
    this.step   = 0;
    this.state  = this.resetState();
    this.el     = {};
    this.init();
  }

  ImportWizard.prototype.resetState = function () {
    return {
      importContacts: false,
      importDeals: false,
      contactsTotal: 0,
      dealsTotal: 0,
      orgsCreated: 0,
      orgsUpdated: 0,
      contactsCreated: 0,
      contactsUpdated: 0,
      contactsSkipped: 0,
      contactsErrors: 0,
      dealsCreated: 0,
      dealsUpdated: 0,
      dealsSkipped: 0,
      dealsErrors: 0,
      currentOffset: 0,
      currentCursor: '',
      currentType: '',
      isImporting: false,
      stageMapping: {}
    };
  };

  ImportWizard.prototype.$ = function (sel) {
    return $('#pn-cm-import-' + this.p + '-' + sel);
  };

  ImportWizard.prototype.init = function () {
    var self = this;
    var p    = this.p;

    // Cache elements.
    this.el.wizard        = this.$('wizard');
    this.el.newCard       = this.$('new-card');
    this.el.historyContent = this.$('history-content');
    this.el.connectionStatus = this.$('connection-status');
    this.el.progressBar   = this.$('progress-bar');
    this.el.progressText  = this.$('progress-text');
    this.el.currentType   = this.$('current-type');
    this.el.summaryFinal  = this.$('summary-final');
    this.el.summaryContent = this.$('summary-content');
    this.el.mappingContent = this.$('mapping-content');

    // Buttons.
    this.el.btnPrev       = this.$('btn-prev');
    this.el.btnCancel     = this.$('btn-cancel');
    this.el.btnAction     = this.$('btn-action');
    this.el.btnStop       = this.$('btn-stop');
    this.el.btnStopInline = this.$('btn-stop-inline');
    this.el.btnRetry      = this.$('btn-retry');
    this.el.btnResume     = this.$('btn-resume');
    this.el.btnFinish     = this.$('btn-finish');
    this.el.pausedControls = this.$('paused-controls');
    this.el.step3Title    = this.$('step3-title');

    // Bind events.
    this.$('test-connection').on('click', function (e) { self.testConnection(e); });
    this.$('start-wizard').on('click', function (e) { self.startWizard(e); });
    this.el.btnPrev.on('click', function () { self.showStep(self.step - 1); });
    this.el.btnCancel.on('click', function (e) { self.cancelWizard(e); });
    this.el.btnAction.on('click', function () { self.onActionClick(); });
    this.el.btnStop.on('click', function () { self.stopImport(); });
    this.el.btnStopInline.on('click', function () { self.stopImport(); });
    this.el.btnRetry.on('click', function (e) { self.retryImport(e); });
    this.el.btnResume.on('click', function () { self.resumeImport(); });
    this.el.btnFinish.on('click', function () { self.importComplete(); });

    // Auto-test connection and load history on page load.
    if (this.c.hasCredentials) {
      this.autoTestConnection();
      this.fetchHistory();
    }
  };

  // ── Connection ────────────────────────────────────────────────────────

  ImportWizard.prototype.autoTestConnection = function () {
    var self = this;
    this.el.connectionStatus.html(
      '<span class="pn-cm-import-loading"><span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span> ' +
      esc(this.c.i18n.testing) + '</span>'
    );

    ajaxPost(this.c, 'pn_cm_import_' + this.p + '_test', {}, function (res) {
      self.el.connectionStatus.html(
        '<span class="pn-cm-import-success"><span class="material-icons-outlined" style="font-size:18px">check_circle</span> ' +
        esc(res.message) + '</span>'
      );
    }, function (err) {
      self.el.connectionStatus.html(
        '<span class="pn-cm-import-error"><span class="material-icons-outlined" style="font-size:18px">error</span> ' +
        esc(err || self.c.i18n.connectionFailed) + '</span>'
      );
    });
  };

  ImportWizard.prototype.testConnection = function (e) {
    var btn = $(e.currentTarget);
    btn.prop('disabled', true);
    var self = this;

    this.el.connectionStatus.html(
      '<span class="pn-cm-import-loading"><span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span> ' +
      esc(this.c.i18n.testing) + '</span>'
    );

    ajaxPost(this.c, 'pn_cm_import_' + this.p + '_test', {}, function (res) {
      btn.prop('disabled', false);
      self.el.connectionStatus.html(
        '<span class="pn-cm-import-success"><span class="material-icons-outlined" style="font-size:18px">check_circle</span> ' +
        esc(res.message) + '</span>'
      );
    }, function (err) {
      btn.prop('disabled', false);
      self.el.connectionStatus.html(
        '<span class="pn-cm-import-error"><span class="material-icons-outlined" style="font-size:18px">error</span> ' +
        esc(err || self.c.i18n.connectionFailed) + '</span>'
      );
    });
  };

  // ── History ───────────────────────────────────────────────────────────

  ImportWizard.prototype.fetchHistory = function () {
    var self = this;
    this.el.historyContent.html(
      '<span class="pn-cm-import-loading"><span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span> ' +
      esc(this.c.i18n.loadingHistory) + '</span>'
    );

    ajaxPost(this.c, 'pn_cm_import_' + this.p + '_history', {}, function (res) {
      if (!res.orgs_count && !res.contacts_count && !res.deals_count) {
        self.el.historyContent.html('<p style="color:#999;font-size:13px">' + esc(self.c.i18n.noHistory) + '</p>');
        return;
      }
      var html = '<table class="pn-cm-import-history-table">';
      if (res.orgs_count) {
        html += '<tr><td>' + esc(self.c.i18n.importedOrgs) + '</td><td>' + esc(String(res.orgs_count)) + '</td></tr>';
      }
      if (res.contacts_count) {
        html += '<tr><td>' + esc(self.c.i18n.importedContacts) + '</td><td>' + esc(String(res.contacts_count)) + '</td></tr>';
      }
      if (res.deals_count) {
        html += '<tr><td>' + esc(self.c.i18n.importedDeals) + '</td><td>' + esc(String(res.deals_count)) + '</td></tr>';
      }
      if (res.last_import) {
        html += '<tr><td>' + esc(self.c.i18n.lastImport) + '</td><td>' + esc(res.last_import) + '</td></tr>';
      }
      html += '</table>';
      self.el.historyContent.html(html);
    }, function () {
      self.el.historyContent.html('<p style="color:#999;font-size:13px">' + esc(self.c.i18n.noHistory) + '</p>');
    });
  };

  // ── Wizard navigation ─────────────────────────────────────────────────

  ImportWizard.prototype.startWizard = function () {
    this.state = this.resetState();
    this.el.newCard.addClass('pn-cm-import-hidden');
    this.el.wizard.removeClass('pn-cm-import-hidden');
    this.showStep(1);
    this.fetchSummary();
  };

  ImportWizard.prototype.cancelWizard = function () {
    if (this.state.isImporting) return;
    this.el.wizard.addClass('pn-cm-import-hidden');
    this.el.newCard.removeClass('pn-cm-import-hidden');
    this.step = 0;
  };

  ImportWizard.prototype.showStep = function (step) {
    this.step = step;
    var p = this.p;

    // Update indicators.
    for (var i = 1; i <= 4; i++) {
      var ind = this.$('indicator-' + i);
      ind.removeClass('active completed');
      if (i < step) ind.addClass('completed');
      else if (i === step) ind.addClass('active');
    }

    // Show/hide step content.
    for (var j = 1; j <= 4; j++) {
      var content = this.$('step-' + j);
      if (j === step) content.addClass('active');
      else content.removeClass('active');
    }

    // Configure buttons.
    this.el.btnPrev.toggleClass('pn-cm-import-hidden', step <= 1 || step >= 3);
    this.el.btnCancel.toggleClass('pn-cm-import-hidden', step >= 3);
    this.el.btnAction.toggleClass('pn-cm-import-hidden', step >= 3);
    this.el.btnStop.toggleClass('pn-cm-import-hidden', step !== 3);
    this.el.btnStopInline.toggleClass('pn-cm-import-hidden', step !== 3);
    this.el.btnRetry.addClass('pn-cm-import-hidden');
    this.el.pausedControls.addClass('pn-cm-import-hidden');

    // Button labels per step.
    if (step === 1) {
      this.el.btnAction.html('<span class="material-icons-outlined" style="font-size:16px">arrow_forward</span> ' + esc(this.c.i18n.next));
      this.updateActionButtonState();
    } else if (step === 2) {
      this.el.btnAction.html('<span class="material-icons-outlined" style="font-size:16px">play_arrow</span> ' + esc(this.c.i18n.startImport));
      this.el.btnAction.prop('disabled', false);
    } else if (step === 4) {
      this.el.btnStop.addClass('pn-cm-import-hidden');
      this.el.btnAction.removeClass('pn-cm-import-hidden')
        .html('<span class="material-icons-outlined" style="font-size:16px">check</span> ' + esc(this.c.i18n.done))
        .prop('disabled', false)
        .removeClass('pn-cm-import-btn-primary').addClass('pn-cm-import-btn-success');
    }
  };

  ImportWizard.prototype.onActionClick = function () {
    if (this.step === 1) {
      this.showStep(2);
      this.fetchStages();
    } else if (this.step === 2) {
      this.collectMapping();
      this.startImport();
    } else if (this.step === 4) {
      this.doneImport();
    }
  };

  ImportWizard.prototype.updateActionButtonState = function () {
    var anyChecked = this.el.wizard.find('.pn-cm-import-check-input:checked').length > 0;
    this.el.btnAction.prop('disabled', !anyChecked);
  };

  // ── Step 1: Fetch summary ─────────────────────────────────────────────

  ImportWizard.prototype.fetchSummary = function () {
    var self = this;
    this.el.summaryContent.html(
      '<span class="pn-cm-import-loading"><span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span> ' +
      esc(this.c.i18n.loadingData) + '</span>'
    );

    ajaxPost(this.c, 'pn_cm_import_' + this.p + '_summary', {}, function (res) {
      self.state.contactsTotal = parseInt(res.contacts_total, 10) || 0;
      self.state.dealsTotal    = parseInt(res.deals_total, 10) || 0;

      var html = '<div class="pn-cm-import-checklist">';

      // Contacts checkbox.
      var contactsDisabled = self.state.contactsTotal === 0 ? ' disabled' : '';
      html += '<label class="pn-cm-import-check-item">';
      html += '<input type="checkbox" class="pn-cm-import-check-input" data-type="contacts" value="1"' + contactsDisabled + '>';
      html += '<span>' + esc(self.c.i18n.contacts) + '</span>';
      html += '<span class="pn-cm-import-check-count">' + esc(String(self.state.contactsTotal)) + '</span>';
      html += '</label>';

      // Deals checkbox.
      var dealsLabel = self.p === 'ghl' ? self.c.i18n.opportunities : self.c.i18n.deals;
      var dealsDisabled = self.state.dealsTotal === 0 ? ' disabled' : '';
      html += '<label class="pn-cm-import-check-item">';
      html += '<input type="checkbox" class="pn-cm-import-check-input" data-type="deals" value="1"' + dealsDisabled + '>';
      html += '<span>' + esc(dealsLabel) + '</span>';
      html += '<span class="pn-cm-import-check-count">' + esc(String(self.state.dealsTotal)) + '</span>';
      html += '</label>';

      html += '</div>';

      self.el.summaryContent.html(html);

      // Bind checkbox change.
      self.el.summaryContent.find('.pn-cm-import-check-input').on('change', function () {
        var type = $(this).data('type');
        if (type === 'contacts') self.state.importContacts = this.checked;
        else if (type === 'deals') self.state.importDeals = this.checked;
        self.updateActionButtonState();
      });
    }, function (err) {
      self.el.summaryContent.html(
        '<span class="pn-cm-import-error"><span class="material-icons-outlined" style="font-size:18px">error</span> ' +
        esc(err || self.c.i18n.networkError) + '</span>'
      );
    });
  };

  // ── Step 2: Fetch stages for mapping ──────────────────────────────────

  ImportWizard.prototype.fetchStages = function () {
    var self = this;
    this.el.mappingContent.html(
      '<span class="pn-cm-import-loading"><span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span> ' +
      esc(this.c.i18n.loadingMapping) + '</span>'
    );

    ajaxPost(this.c, 'pn_cm_import_' + this.p + '_stages', {}, function (res) {
      var html = '';
      var externalStages = res.external_stages || [];
      var localStates    = res.local_states || [];

      if (externalStages.length > 0 && localStates.length > 0) {
        html += '<div class="pn-cm-import-mapping-section">';
        html += '<h4>' + esc(self.c.i18n.stageMapping) + '</h4>';
        html += '<table class="pn-cm-import-mapping-table">';
        html += '<thead><tr>';
        html += '<th>' + esc(self.c.i18n.externalStage) + '</th>';
        html += '<th>' + esc(self.c.i18n.localState) + '</th>';
        html += '</tr></thead><tbody>';

        for (var i = 0; i < externalStages.length; i++) {
          var es = externalStages[i];
          html += '<tr>';
          html += '<td>' + esc(es.name) + '</td>';
          html += '<td><select class="pn-cm-import-stage-select" data-stage-id="' + esc(es.id) + '">';
          html += '<option value="">' + esc(self.c.i18n.doNotMap) + '</option>';
          for (var j = 0; j < localStates.length; j++) {
            var ls = localStates[j];
            html += '<option value="' + esc(ls.id) + '">' + esc(ls.name) + '</option>';
          }
          html += '</select></td>';
          html += '</tr>';
        }

        html += '</tbody></table></div>';
      }

      if (!html) {
        html = '<p style="color:#999;font-size:13px">' + esc(self.c.i18n.noMappingNeeded) + '</p>';
      }

      self.el.mappingContent.html(html);
    }, function () {
      self.el.mappingContent.html(
        '<p style="color:#999;font-size:13px">' + esc(self.c.i18n.noMappingNeeded) + '</p>'
      );
    });
  };

  ImportWizard.prototype.collectMapping = function () {
    var self = this;
    this.state.stageMapping = {};
    this.el.mappingContent.find('.pn-cm-import-stage-select').each(function () {
      var stageId = $(this).data('stage-id');
      var localId = $(this).val();
      if (localId) {
        self.state.stageMapping[stageId] = localId;
      }
    });
  };

  // ── Step 3: Import ────────────────────────────────────────────────────

  ImportWizard.prototype.startImport = function () {
    this.showStep(3);
    this.state.isImporting   = true;
    this.state.currentOffset = 0;
    this.state.currentCursor = '';

    // Reset counters.
    this.state.orgsCreated = 0;
    this.state.orgsUpdated = 0;
    this.state.contactsCreated = 0;
    this.state.contactsUpdated = 0;
    this.state.contactsSkipped = 0;
    this.state.contactsErrors = 0;
    this.state.dealsCreated = 0;
    this.state.dealsUpdated = 0;
    this.state.dealsSkipped = 0;
    this.state.dealsErrors = 0;

    this.updateProgressUI(0);

    // Start with contacts, then deals.
    if (this.state.importContacts) {
      this.state.currentType = 'contacts';
      this.importBatch();
    } else if (this.state.importDeals) {
      this.state.currentType = 'deals';
      this.importBatch();
    } else {
      this.importComplete();
    }
  };

  ImportWizard.prototype.importBatch = function () {
    if (!this.state.isImporting) return;

    var self = this;
    var params = {
      import_type: this.state.currentType,
      batch_size: this.state.currentType === 'contacts' ? 20 : 10,
      stage_mapping: JSON.stringify(this.state.stageMapping)
    };

    // Platform-specific pagination.
    if (this.p === 'ghl') {
      params.cursor = this.state.currentCursor;
    } else {
      params.offset = this.state.currentOffset;
    }

    this.el.currentType.text(
      this.state.currentType === 'contacts'
        ? this.c.i18n.importingContacts
        : this.c.i18n.importingDeals
    );

    ajaxPost(this.c, 'pn_cm_import_' + this.p + '_batch', params, function (res) {
      // Accumulate counters.
      if (self.state.currentType === 'contacts') {
        self.state.orgsCreated     += parseInt(res.orgs_created, 10) || 0;
        self.state.orgsUpdated     += parseInt(res.orgs_updated, 10) || 0;
        self.state.contactsCreated += parseInt(res.contacts_created, 10) || 0;
        self.state.contactsUpdated += parseInt(res.contacts_updated, 10) || 0;
        self.state.contactsSkipped += parseInt(res.skipped, 10) || 0;
        self.state.contactsErrors  += parseInt(res.errors, 10) || 0;
      } else {
        self.state.dealsCreated += parseInt(res.deals_created, 10) || 0;
        self.state.dealsUpdated += parseInt(res.deals_updated, 10) || 0;
        self.state.dealsSkipped += parseInt(res.deals_skipped, 10) || 0;
        self.state.dealsErrors  += parseInt(res.errors, 10) || 0;
      }

      // Update progress.
      var totalForType = self.state.currentType === 'contacts'
        ? self.state.contactsTotal
        : self.state.dealsTotal;

      var processed = self.state.currentType === 'contacts'
        ? (self.state.orgsCreated + self.state.orgsUpdated + self.state.contactsCreated + self.state.contactsUpdated + self.state.contactsSkipped + self.state.contactsErrors)
        : (self.state.dealsCreated + self.state.dealsUpdated + self.state.dealsSkipped + self.state.dealsErrors);

      var pct = totalForType > 0 ? Math.min(Math.round((processed / totalForType) * 100), 100) : 100;
      self.updateProgressUI(pct);

      // More data?
      if (res.has_more) {
        if (self.p === 'ghl') {
          self.state.currentCursor = res.cursor || '';
        } else {
          self.state.currentOffset = parseInt(res.next_offset, 10) || (self.state.currentOffset + parseInt(params.batch_size, 10));
        }
        self.importBatch();
      } else {
        // Switch to next type or complete.
        if (self.state.currentType === 'contacts' && self.state.importDeals) {
          self.state.currentType   = 'deals';
          self.state.currentOffset = 0;
          self.state.currentCursor = '';
          self.updateProgressUI(0);
          self.importBatch();
        } else {
          self.importComplete();
        }
      }
    }, function (err, isNonce) {
      self.showRetryButton(err || self.c.i18n.networkError, isNonce);
    });
  };

  ImportWizard.prototype.updateProgressUI = function (pct) {
    this.el.progressBar.css('width', pct + '%');
    this.el.progressText.text(pct + '%');

    // Update counter displays.
    var p = this.p;
    this.$('contacts-orgs-created').text(this.state.orgsCreated);
    this.$('contacts-orgs-updated').text(this.state.orgsUpdated);
    this.$('contacts-created').text(this.state.contactsCreated);
    this.$('contacts-updated').text(this.state.contactsUpdated);
    this.$('contacts-skipped').text(this.state.contactsSkipped);
    this.$('contacts-errors').text(this.state.contactsErrors);
    this.$('deals-created').text(this.state.dealsCreated);
    this.$('deals-updated').text(this.state.dealsUpdated);
    this.$('deals-skipped').text(this.state.dealsSkipped);
    this.$('deals-errors').text(this.state.dealsErrors);
  };

  ImportWizard.prototype.showRetryButton = function (message, isNonce) {
    this.state.isImporting = false;
    this.state.isNonceError = !!isNonce;

    var html = '<span class="pn-cm-import-error"><span class="material-icons-outlined" style="font-size:18px">error</span> ' +
      esc(message) + '</span>';

    if (isNonce) {
      html += '<br><button type="button" class="pn-cm-import-btn pn-cm-import-btn-primary pn-cm-import-btn-sm" style="margin-top:10px" onclick="location.reload()">' +
        '<span class="material-icons-outlined" style="font-size:16px">refresh</span> ' +
        esc(this.c.i18n.reloadPage) + '</button>';
    }

    this.el.currentType.html(html);
    this.el.btnStop.addClass('pn-cm-import-hidden');
    this.el.btnStopInline.addClass('pn-cm-import-hidden');
    this.el.pausedControls.addClass('pn-cm-import-hidden');
    this.el.btnRetry.removeClass('pn-cm-import-hidden');

    if (isNonce) {
      this.el.btnRetry.html(
        '<span class="material-icons-outlined" style="font-size:16px">refresh</span> ' +
        esc(this.c.i18n.reloadPage)
      );
    }
  };

  ImportWizard.prototype.stopImport = function () {
    this.state.isImporting = false;

    // Show paused state.
    this.el.btnStopInline.addClass('pn-cm-import-hidden');
    this.el.btnStop.addClass('pn-cm-import-hidden');
    this.el.pausedControls.removeClass('pn-cm-import-hidden');
    this.el.step3Title.html(
      esc(this.c.i18n.importPaused || 'Import paused')
    );
  };

  ImportWizard.prototype.resumeImport = function () {
    this.state.isImporting = true;
    this.el.pausedControls.addClass('pn-cm-import-hidden');
    this.el.btnStopInline.removeClass('pn-cm-import-hidden');
    this.el.btnStop.removeClass('pn-cm-import-hidden');
    this.el.step3Title.html(
      esc(this.c.i18n.importing || 'Importing...') +
      ' <span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span>'
    );
    this.importBatch();
  };

  ImportWizard.prototype.retryImport = function () {
    if (this.state.isNonceError) {
      location.reload();
      return;
    }
    this.resumeImport();
  };

  ImportWizard.prototype.importComplete = function () {
    this.state.isImporting = false;
    this.renderSummary();
    this.showStep(4);
    this.fetchHistory();
  };

  // ── Step 4: Summary ───────────────────────────────────────────────────

  ImportWizard.prototype.renderSummary = function () {
    var html = '<div class="pn-cm-import-summary-cards">';

    if (this.state.importContacts) {
      html += '<div class="pn-cm-import-summary-card">';
      html += '<h4>' + esc(this.c.i18n.contacts) + '</h4>';
      html += '<div class="pn-cm-import-summary-row"><span>' + esc(this.c.i18n.orgsCreated) + '</span><span>' + this.state.orgsCreated + '</span></div>';
      html += '<div class="pn-cm-import-summary-row"><span>' + esc(this.c.i18n.orgsUpdated) + '</span><span>' + this.state.orgsUpdated + '</span></div>';
      html += '<div class="pn-cm-import-summary-row"><span>' + esc(this.c.i18n.contactsCreated) + '</span><span>' + this.state.contactsCreated + '</span></div>';
      html += '<div class="pn-cm-import-summary-row"><span>' + esc(this.c.i18n.contactsUpdated) + '</span><span>' + this.state.contactsUpdated + '</span></div>';
      html += '<div class="pn-cm-import-summary-row"><span>' + esc(this.c.i18n.skipped) + '</span><span>' + this.state.contactsSkipped + '</span></div>';
      html += '<div class="pn-cm-import-summary-row"><span>' + esc(this.c.i18n.errorsLabel) + '</span><span>' + this.state.contactsErrors + '</span></div>';
      html += '</div>';
    }

    if (this.state.importDeals) {
      var dealsLabel = this.p === 'ghl' ? this.c.i18n.opportunities : this.c.i18n.deals;
      html += '<div class="pn-cm-import-summary-card">';
      html += '<h4>' + esc(dealsLabel) + '</h4>';
      html += '<div class="pn-cm-import-summary-row"><span>' + esc(this.c.i18n.created) + '</span><span>' + this.state.dealsCreated + '</span></div>';
      html += '<div class="pn-cm-import-summary-row"><span>' + esc(this.c.i18n.updated) + '</span><span>' + this.state.dealsUpdated + '</span></div>';
      html += '<div class="pn-cm-import-summary-row"><span>' + esc(this.c.i18n.skipped) + '</span><span>' + this.state.dealsSkipped + '</span></div>';
      html += '<div class="pn-cm-import-summary-row"><span>' + esc(this.c.i18n.errorsLabel) + '</span><span>' + this.state.dealsErrors + '</span></div>';
      html += '</div>';
    }

    html += '</div>';
    this.el.summaryFinal.html(html);
  };

  ImportWizard.prototype.doneImport = function () {
    this.el.wizard.addClass('pn-cm-import-hidden');
    this.el.newCard.removeClass('pn-cm-import-hidden');
    this.el.btnAction.removeClass('pn-cm-import-btn-success').addClass('pn-cm-import-btn-primary');
    this.step = 0;
  };

  // ── Tab switching ─────────────────────────────────────────────────────

  $(function () {
    // Tab clicks.
    $(document).on('click', '.pn-cm-import-tab:not(:disabled)', function () {
      var tab = $(this).data('tab');
      $('.pn-cm-import-tab').removeClass('active');
      $(this).addClass('active');
      $('.pn-cm-import-tab-content').removeClass('active');
      $('#pn-cm-import-tab-' + tab).addClass('active');
    });

    // Initialize wizards.
    if (typeof pnCmImportGhl !== 'undefined') {
      new ImportWizard('ghl', pnCmImportGhl);
    }
    if (typeof pnCmImportZoho !== 'undefined') {
      new ImportWizard('zoho', pnCmImportZoho);
    }
  });

})(jQuery);
