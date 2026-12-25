/**
 * PN Customers Manager — Imports page (Go High Level & Zoho CRM).
 *
 * Drives the markup rendered by
 * PN_CUSTOMERS_MANAGER_Settings::pn_customers_manager_imports_page():
 * platform tabs, the connection test, and the 4-step import wizard
 * (1 Select, 2 Mapping, 3 Importing, 4 Complete) for each platform.
 *
 * Server protocol (plugin admin AJAX router, action
 * 'pn_customers_manager_ajax', nonce 'pn-customers-manager-nonce'):
 *   pn_cm_ghl_test / pn_cm_zoho_test
 *     -> { error_key, error_content?, message? }
 *   pn_cm_ghl_get_pipeline_stages / pn_cm_zoho_get_deal_stages
 *     -> { error_key, states: [{id, name}], pipelines: [...] }
 *   pn_cm_ghl_pull_all  (pull_cursor) -> { error_key, summary,
 *     cursor, has_more }
 *   pn_cm_zoho_pull_all (pull_page)   -> { error_key, summary,
 *     page, has_more }
 *   Pull summary keys: orgs_created, orgs_updated,
 *   contacts_created, contacts_updated, skipped, errors.
 *
 * Limits of the current server side (kept honest in the UI):
 * - There is no AJAX endpoint for the import summary counts or the
 *   import history (the PHP helpers exist but are not routed), so
 *   step 1 shows the connection-test result and the history card
 *   shows the "no history" text until an import finishes in this
 *   same page session, when its totals are rendered there.
 * - The pull endpoints import contacts (and their organizations)
 *   page by page; they do not accept the stage mapping, so the
 *   mapping built in step 2 is kept client-side only and the deals
 *   counters stay at 0. The mapping table is still built from the
 *   real external stages the server returns.
 *
 * @since 1.2.267 (file restored: it was enqueued by the Imports
 *        page but never shipped in the package.)
 */
(function ($) {
  'use strict';

  var PLATFORMS = ['ghl', 'zoho'];

  function cfg(platform) {
    return platform === 'ghl' ? window.pnCmImportGhl : window.pnCmImportZoho;
  }

  function i18n(platform, key, fallback) {
    var c = cfg(platform);
    return (c && c.i18n && c.i18n[key]) || fallback || key;
  }

  function el(platform, suffix) {
    return document.getElementById('pn-cm-import-' + platform + '-' + suffix);
  }

  function api(platform, type, extra) {
    var c = cfg(platform);
    var data = {
      action: 'pn_customers_manager_ajax',
      pn_customers_manager_ajax_type: type,
      pn_customers_manager_ajax_nonce: c ? c.nonce : ''
    };
    if (extra) {
      for (var k in extra) {
        if (Object.prototype.hasOwnProperty.call(extra, k)) {
          data[k] = extra[k];
        }
      }
    }
    return $.ajax({
      url: c ? c.ajaxUrl : '',
      method: 'POST',
      dataType: 'json',
      data: data
    });
  }

  function loadingHtml(platform, text) {
    return '<span class="pn-cm-import-loading"><span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span> ' +
      $('<div>').text(text).html() + '</span>';
  }

  /* ── Per-platform state ─────────────────────────────────────── */

  function newState() {
    return {
      step: 1,
      running: false,
      stopped: false,
      cursor: '',
      page: 1,
      totals: {
        orgs_created: 0, orgs_updated: 0,
        contacts_created: 0, contacts_updated: 0,
        skipped: 0, errors: 0
      },
      processed: 0
    };
  }

  var states = { ghl: newState(), zoho: newState() };

  /* ── Connection test ────────────────────────────────────────── */

  function testConnection(platform, done) {
    var status = el(platform, 'connection-status');
    if (!status) {
      if (done) done(false);
      return;
    }
    status.innerHTML = loadingHtml(platform, i18n(platform, 'testing', 'Testing connection...'));
    api(platform, 'pn_cm_' + platform + '_test')
      .done(function (resp) {
        if (resp && !resp.error_key) {
          status.innerHTML = '<span class="pn-cm-import-success"><span class="material-icons-outlined" style="font-size:18px">check_circle</span> ' +
            $('<div>').text(resp.message || i18n(platform, 'connectionSuccess', 'Connection successful.')).html() + '</span>';
          if (done) done(true);
        } else {
          status.innerHTML = '<span class="pn-cm-import-error"><span class="material-icons-outlined" style="font-size:18px">error</span> ' +
            $('<div>').text((resp && resp.error_content) || i18n(platform, 'connectionFailed', 'Connection failed.')).html() + '</span>';
          if (done) done(false);
        }
      })
      .fail(function () {
        status.innerHTML = '<span class="pn-cm-import-error"><span class="material-icons-outlined" style="font-size:18px">error</span> ' +
          $('<div>').text(i18n(platform, 'networkError', 'Network error. Please try again.')).html() + '</span>';
        if (done) done(false);
      });
  }

  /* ── History (no server endpoint: session summary only) ─────── */

  function renderHistory(platform, summary) {
    var box = el(platform, 'history-content');
    if (!box) {
      return;
    }
    if (!summary) {
      box.innerHTML = '<p style="color:#999;font-size:13px">' +
        $('<div>').text(i18n(platform, 'noHistory', 'No import history yet.')).html() + '</p>';
      return;
    }
    var rows = [
      [i18n(platform, 'importedOrgs', 'Organizations imported'), summary.orgs_created + summary.orgs_updated],
      [i18n(platform, 'importedContacts', 'Contacts imported'), summary.contacts_created + summary.contacts_updated],
      [i18n(platform, 'importedDeals', 'Deals imported'), 0],
      [i18n(platform, 'lastImport', 'Last import'), new Date().toLocaleString()]
    ];
    var html = '<ul class="pn-cm-import-history-list">';
    rows.forEach(function (row) {
      html += '<li><span>' + $('<div>').text(row[0]).html() + '</span><strong>' +
        $('<div>').text(String(row[1])).html() + '</strong></li>';
    });
    html += '</ul>';
    box.innerHTML = html;
  }

  /* ── Wizard navigation ──────────────────────────────────────── */

  function showStep(platform, step) {
    var st = states[platform];
    st.step = step;
    for (var i = 1; i <= 4; i++) {
      var content = el(platform, 'step-' + i);
      var indicator = el(platform, 'indicator-' + i);
      if (content) {
        content.classList.toggle('active', i === step);
      }
      if (indicator) {
        indicator.classList.toggle('active', i === step);
        indicator.classList.toggle('done', i < step);
      }
    }
    var prev = el(platform, 'btn-prev');
    var cancel = el(platform, 'btn-cancel');
    var action = el(platform, 'btn-action');
    var stop = el(platform, 'btn-stop');
    var retry = el(platform, 'btn-retry');
    if (prev) prev.classList.toggle('pn-cm-import-hidden', step !== 2);
    if (cancel) cancel.classList.toggle('pn-cm-import-hidden', !(step === 1 || step === 2));
    if (stop) stop.classList.toggle('pn-cm-import-hidden', step !== 3);
    if (retry) retry.classList.add('pn-cm-import-hidden');
    if (action) {
      action.classList.toggle('pn-cm-import-hidden', step === 3);
      action.disabled = step === 1 ? action.disabled : false;
      action.textContent = step === 2
        ? i18n(platform, 'startImport', 'Start Import')
        : (step === 4 ? i18n(platform, 'done', 'Done') : i18n(platform, 'next', 'Next'));
    }
    if (step === 1) {
      loadSummary(platform);
    }
    if (step === 2) {
      loadMapping(platform);
    }
    if (step === 3) {
      startImport(platform);
    }
    if (step === 4) {
      renderFinal(platform);
    }
  }

  function openWizard(platform) {
    states[platform] = newState();
    var wizard = el(platform, 'wizard');
    var newCard = el(platform, 'new-card');
    if (wizard) wizard.classList.remove('pn-cm-import-hidden');
    if (newCard) newCard.classList.add('pn-cm-import-hidden');
    var action = el(platform, 'btn-action');
    if (action) action.disabled = true;
    showStep(platform, 1);
  }

  function closeWizard(platform) {
    states[platform].stopped = true;
    states[platform].running = false;
    var wizard = el(platform, 'wizard');
    var newCard = el(platform, 'new-card');
    if (wizard) wizard.classList.add('pn-cm-import-hidden');
    if (newCard) newCard.classList.remove('pn-cm-import-hidden');
  }

  /* ── Step 1: summary from the connection test ───────────────── */

  function loadSummary(platform) {
    var box = el(platform, 'summary-content');
    if (!box) {
      return;
    }
    box.innerHTML = loadingHtml(platform, i18n(platform, 'loadingData', 'Loading data...'));
    api(platform, 'pn_cm_' + platform + '_test')
      .done(function (resp) {
        var action = el(platform, 'btn-action');
        if (resp && !resp.error_key) {
          var dealsLabel = platform === 'ghl'
            ? i18n(platform, 'opportunities', 'Opportunities')
            : i18n(platform, 'deals', 'Deals');
          box.innerHTML =
            '<ul class="pn-cm-import-summary-list">' +
            '<li><span>' + $('<div>').text(i18n(platform, 'contacts', 'Contacts')).html() + '</span><strong>' +
            $('<div>').text(resp.message || '').html() + '</strong></li>' +
            '<li><span>' + $('<div>').text(dealsLabel).html() + '</span><strong>—</strong></li>' +
            '</ul>';
          if (action) action.disabled = false;
        } else {
          box.innerHTML = '<span class="pn-cm-import-error">' +
            $('<div>').text((resp && resp.error_content) || i18n(platform, 'connectionFailed', 'Connection failed.')).html() + '</span>';
          if (action) action.disabled = true;
        }
      })
      .fail(function () {
        box.innerHTML = '<span class="pn-cm-import-error">' +
          $('<div>').text(i18n(platform, 'networkError', 'Network error. Please try again.')).html() + '</span>';
      });
  }

  /* ── Step 2: stage mapping from the real external stages ────── */

  function loadMapping(platform) {
    var box = el(platform, 'mapping-content');
    if (!box) {
      return;
    }
    box.innerHTML = loadingHtml(platform, i18n(platform, 'loadingMapping', 'Loading mapping options...'));
    var type = platform === 'ghl' ? 'pn_cm_ghl_get_pipeline_stages' : 'pn_cm_zoho_get_deal_stages';
    api(platform, type)
      .done(function (resp) {
        var pipelines = (resp && resp.pipelines) || [];
        var localStates = (resp && resp.states) || [];
        var external = [];
        pipelines.forEach(function (pipeline) {
          (pipeline.stages || []).forEach(function (stage) {
            external.push({
              id: stage.id,
              name: (pipeline.name ? pipeline.name + ' – ' : '') + stage.name
            });
          });
        });
        if (!external.length) {
          box.innerHTML = '<p>' + $('<div>').text(i18n(platform, 'noMappingNeeded', 'No mapping configuration needed. Click "Start Import" to proceed.')).html() + '</p>';
          return;
        }
        var options = '<option value="">' + $('<div>').text(i18n(platform, 'doNotTup', '— Do not map —')).html() + '</option>';
        localStates.forEach(function (state) {
          options += '<option value="' + $('<div>').text(String(state.id)).html() + '">' +
            $('<div>').text(state.name).html() + '</option>';
        });
        var html = '<table class="pn-cm-import-mapping-table"><thead><tr><th>' +
          $('<div>').text(i18n(platform, 'externalStage', 'External stage')).html() + '</th><th>' +
          $('<div>').text(i18n(platform, 'localState', 'Local state')).html() + '</th></tr></thead><tbody>';
        external.forEach(function (stage) {
          html += '<tr><td>' + $('<div>').text(stage.name).html() + '</td>' +
            '<td><select aria-label="' + $('<div>').text(String(stage.id)).html() + '" class="pn-cm-import-mapping-select" data-external-id="' +
            $('<div>').text(String(stage.id)).html() + '">' + options + '</select></td></tr>';
        });
        html += '</tbody></table>';
        box.innerHTML = html;
      })
      .fail(function () {
        box.innerHTML = '<p>' + $('<div>').text(i18n(platform, 'noMappingNeeded', 'No mapping configuration needed. Click "Start Import" to proceed.')).html() + '</p>';
      });
  }

  /* ── Step 3: paged pull loop ────────────────────────────────── */

  function setCounter(platform, suffix, value) {
    var node = el(platform, suffix);
    if (node) {
      node.textContent = String(value);
    }
  }

  function paintCounters(platform) {
    var t = states[platform].totals;
    setCounter(platform, 'contacts-orgs-created', t.orgs_created);
    setCounter(platform, 'contacts-orgs-updated', t.orgs_updated);
    setCounter(platform, 'contacts-created', t.contacts_created);
    setCounter(platform, 'contacts-updated', t.contacts_updated);
    setCounter(platform, 'contacts-skipped', t.skipped);
    setCounter(platform, 'contacts-errors', t.errors);
    setCounter(platform, 'deals-created', 0);
    setCounter(platform, 'deals-updated', 0);
    setCounter(platform, 'deals-skipped', 0);
    setCounter(platform, 'deals-errors', 0);
  }

  function setProgress(platform, pct) {
    var bar = el(platform, 'progress-bar');
    var text = el(platform, 'progress-text');
    if (bar) bar.style.width = pct + '%';
    if (text) text.textContent = pct + '%';
  }

  function startImport(platform) {
    var st = states[platform];
    if (st.running) {
      return;
    }
    st.running = true;
    st.stopped = false;
    var paused = el(platform, 'paused-controls');
    if (paused) paused.classList.add('pn-cm-import-hidden');
    var current = el(platform, 'current-type');
    if (current) {
      current.textContent = i18n(platform, 'importingContacts', 'Importing contacts...');
    }
    pullNext(platform);
  }

  function pullNext(platform) {
    var st = states[platform];
    if (st.stopped) {
      st.running = false;
      var paused = el(platform, 'paused-controls');
      if (paused) paused.classList.remove('pn-cm-import-hidden');
      var title = el(platform, 'step3-title');
      if (title) {
        title.childNodes[0].textContent = i18n(platform, 'importPaused', 'Import paused') + ' ';
      }
      return;
    }
    var extra = platform === 'ghl' ? { pull_cursor: st.cursor } : { pull_page: st.page };
    api(platform, 'pn_cm_' + platform + '_pull_all', extra)
      .done(function (resp) {
        if (!resp || resp.error_key) {
          importFailed(platform, (resp && resp.error_content) || i18n(platform, 'connectionFailed', 'Connection failed.'));
          return;
        }
        var s = resp.summary || {};
        ['orgs_created', 'orgs_updated', 'contacts_created', 'contacts_updated', 'skipped', 'errors'].forEach(function (key) {
          st.totals[key] += parseInt(s[key] || 0, 10) || 0;
        });
        st.processed++;
        if (platform === 'ghl') {
          st.cursor = resp.cursor || '';
        } else {
          st.page = (parseInt(resp.page, 10) || st.page) + 1;
        }
        paintCounters(platform);
        if (resp.has_more) {
          setProgress(platform, Math.min(90, 10 + st.processed * 10));
          pullNext(platform);
        } else {
          st.running = false;
          setProgress(platform, 100);
          showStep(platform, 4);
        }
      })
      .fail(function () {
        importFailed(platform, i18n(platform, 'networkError', 'Network error. Please try again.'));
      });
  }

  function importFailed(platform, message) {
    var st = states[platform];
    st.running = false;
    st.stopped = true;
    var current = el(platform, 'current-type');
    if (current) {
      current.innerHTML = '<span class="pn-cm-import-error">' + $('<div>').text(message).html() + '</span>';
    }
    var retry = el(platform, 'btn-retry');
    if (retry) retry.classList.remove('pn-cm-import-hidden');
  }

  /* ── Step 4: final summary ──────────────────────────────────── */

  function renderFinal(platform) {
    var box = el(platform, 'summary-final');
    if (!box) {
      return;
    }
    var t = states[platform].totals;
    var rows = [
      [i18n(platform, 'orgsCreated', 'Organizations created'), t.orgs_created],
      [i18n(platform, 'orgsUpdated', 'Organizations updated'), t.orgs_updated],
      [i18n(platform, 'contactsCreated', 'Contacts created'), t.contacts_created],
      [i18n(platform, 'contactsUpdated', 'Contacts updated'), t.contacts_updated],
      [i18n(platform, 'skipped', 'Skipped'), t.skipped],
      [i18n(platform, 'errorsLabel', 'Errors'), t.errors]
    ];
    var html = '<ul class="pn-cm-import-summary-list">';
    rows.forEach(function (row) {
      html += '<li><span>' + $('<div>').text(row[0]).html() + '</span><strong>' + row[1] + '</strong></li>';
    });
    html += '</ul>';
    box.innerHTML = html;
    renderHistory(platform, t);
  }

  /* ── Counter labels ─────────────────────────────────────────── */

  function paintCounterLabels(platform) {
    var labels = {
      'contacts-orgs-created': 'orgsCreated',
      'contacts-orgs-updated': 'orgsUpdated',
      'contacts-created': 'contactsCreated',
      'contacts-updated': 'contactsUpdated',
      'contacts-skipped': 'skipped',
      'contacts-errors': 'errorsLabel',
      'deals-created': 'created',
      'deals-updated': 'updated',
      'deals-skipped': 'skipped',
      'deals-errors': 'errorsLabel'
    };
    Object.keys(labels).forEach(function (suffix) {
      var node = el(platform, suffix);
      if (node && node.parentNode && !node.parentNode.getAttribute('data-pn-cm-label')) {
        node.parentNode.setAttribute('data-pn-cm-label', '1');
        node.parentNode.insertBefore(
          document.createTextNode(i18n(platform, labels[suffix], labels[suffix]) + ' '),
          node
        );
      }
    });
  }

  /* ── Wiring ─────────────────────────────────────────────────── */

  $(function () {
    $('.pn-cm-import-tab[data-tab]').on('click', function () {
      var tab = $(this).attr('data-tab');
      $('.pn-cm-import-tab').removeClass('active');
      $(this).addClass('active');
      $('.pn-cm-import-tab-content').removeClass('active');
      $('#pn-cm-import-tab-' + tab).addClass('active');
    });

    PLATFORMS.forEach(function (platform) {
      var c = cfg(platform);
      if (!c) {
        return;
      }
      paintCounterLabels(platform);

      var testBtn = el(platform, 'test-connection');
      if (testBtn) {
        testBtn.addEventListener('click', function () {
          testConnection(platform);
        });
      }

      var startBtn = el(platform, 'start-wizard');
      if (startBtn) {
        startBtn.addEventListener('click', function () {
          openWizard(platform);
        });
      }

      var prev = el(platform, 'btn-prev');
      if (prev) {
        prev.addEventListener('click', function () {
          showStep(platform, Math.max(1, states[platform].step - 1));
        });
      }

      var cancel = el(platform, 'btn-cancel');
      if (cancel) {
        cancel.addEventListener('click', function () {
          closeWizard(platform);
        });
      }

      var action = el(platform, 'btn-action');
      if (action) {
        action.addEventListener('click', function () {
          var step = states[platform].step;
          if (step === 1) {
            showStep(platform, 2);
          } else if (step === 2) {
            showStep(platform, 3);
          } else if (step === 4) {
            closeWizard(platform);
          }
        });
      }

      var stop = el(platform, 'btn-stop');
      if (stop) {
        stop.addEventListener('click', function () {
          states[platform].stopped = true;
        });
      }
      var stopInline = el(platform, 'btn-stop-inline');
      if (stopInline) {
        stopInline.addEventListener('click', function () {
          states[platform].stopped = true;
        });
      }

      var retry = el(platform, 'btn-retry');
      if (retry) {
        retry.addEventListener('click', function () {
          retry.classList.add('pn-cm-import-hidden');
          states[platform].stopped = false;
          startImport(platform);
        });
      }

      var resume = el(platform, 'btn-resume');
      if (resume) {
        resume.addEventListener('click', function () {
          var paused = el(platform, 'paused-controls');
          if (paused) paused.classList.add('pn-cm-import-hidden');
          states[platform].stopped = false;
          startImport(platform);
        });
      }

      var finish = el(platform, 'btn-finish');
      if (finish) {
        finish.addEventListener('click', function () {
          showStep(platform, 4);
        });
      }

      if (c.hasCredentials) {
        testConnection(platform);
        renderHistory(platform, null);
      }
    });
  });
})(jQuery);
