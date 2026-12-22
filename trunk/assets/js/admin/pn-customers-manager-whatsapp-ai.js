/**
 * WhatsApp IA Admin – Conversations page behaviour.
 *
 * AJAX-powered conversation list with search, sort, filter.
 * Auto-scrolls chat to the bottom on load.
 * Log viewer popup with copy-to-clipboard.
 *
 * @since 1.0.42
 */
(function () {
  'use strict';

  var cfg  = window.pnCmWaAdmin || {};
  var i18n = cfg.i18n || {};

  // State for AJAX-driven list.
  var currentStatus  = '';
  var currentOrderby = 'updated_at';
  var currentOrder   = 'DESC';
  var currentPage    = 1;
  var currentPerPage = 20;
  var searchTimer    = null;

  function init() {
    initLogViewer();
    initConversationList();
    initConvPopup();
    initStatistics();
  }

  /* ================================================================
   * CONVERSATION LIST (AJAX)
   * ================================================================ */

  function initConversationList() {
    var content = document.getElementById('pn-cm-wa-content');
    if (!content) return;

    var ppSelect = document.getElementById('pn-cm-wa-per-page');
    if (ppSelect) {
      currentPerPage = parseInt(ppSelect.value, 10) || 20;
    }

    bindListEvents();
    loadConversations();
  }

  function bindListEvents() {
    var sortToggle   = document.getElementById('pn-cm-wa-sort-toggle');
    var filterToggle = document.getElementById('pn-cm-wa-filter-toggle');

    // ── Drawer open / close helpers ──
    function openWaDrawer(drawerId) {
      closeWaDrawer();
      var d = document.getElementById(drawerId);
      var overlay = document.getElementById('pn-cm-wa-drawer-overlay');
      if (!d || !overlay) return;
      d.classList.add('pn-cm-wa-drawer-open');
      overlay.classList.add('pn-cm-wa-drawer-open');
      document.body.classList.add('pn-cm-wa-drawer-active');
    }

    function closeWaDrawer() {
      document.querySelectorAll('.pn-cm-wa-drawer').forEach(function (d) { d.classList.remove('pn-cm-wa-drawer-open'); });
      var overlay = document.getElementById('pn-cm-wa-drawer-overlay');
      if (overlay) overlay.classList.remove('pn-cm-wa-drawer-open');
      document.body.classList.remove('pn-cm-wa-drawer-active');
    }

    if (sortToggle) {
      sortToggle.addEventListener('click', function (e) {
        e.preventDefault();
        openWaDrawer('pn-cm-wa-sort-drawer');
      });
    }

    if (filterToggle) {
      filterToggle.addEventListener('click', function (e) {
        e.preventDefault();
        openWaDrawer('pn-cm-wa-filter-drawer');
      });
    }

    // Close drawer buttons.
    document.querySelectorAll('.pn-cm-wa-drawer-close').forEach(function (btn) {
      btn.addEventListener('click', closeWaDrawer);
    });

    // Close on overlay click.
    var waOverlay = document.getElementById('pn-cm-wa-drawer-overlay');
    if (waOverlay) waOverlay.addEventListener('click', closeWaDrawer);

    // Close on Escape key.
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeWaDrawer();
    });

    // Orderby select.
    var orderbySelect = document.getElementById('pn-cm-wa-orderby');
    if (orderbySelect) {
      orderbySelect.addEventListener('change', function () {
        currentOrderby = this.value;
        currentPage = 1;
        closeWaDrawer();
        loadConversations();
      });
    }

    // Order toggle (ASC/DESC).
    var orderToggle = document.getElementById('pn-cm-wa-order-toggle');
    if (orderToggle) {
      orderToggle.addEventListener('click', function () {
        var newOrder = currentOrder === 'DESC' ? 'ASC' : 'DESC';
        currentOrder = newOrder;
        this.setAttribute('data-order', newOrder);
        var icon = this.querySelector('.material-icons-outlined');
        if (icon) icon.textContent = newOrder === 'ASC' ? 'arrow_upward' : 'arrow_downward';
        var label = this.querySelector('.pn-cm-wa-order-label');
        if (label) label.textContent = newOrder === 'ASC' ? (i18n.orderAsc || 'Ascending') : (i18n.orderDesc || 'Descending');
        this.title = newOrder === 'ASC' ? (i18n.orderAsc || 'Ascending') : (i18n.orderDesc || 'Descending');
        currentPage = 1;
        closeWaDrawer();
        loadConversations();
      });
    }

    // Search input with ofbounce.
    var searchInput = document.getElementById('pn-cm-wa-search');
    if (searchInput) {
      searchInput.addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
          currentPage = 1;
          loadConversations();
        }, 400);
      });
    }

    // Status filter (dropdown in filter drawer).
    var statusFilter = document.getElementById('pn-cm-wa-status-filter');
    if (statusFilter) {
      statusFilter.addEventListener('change', function () {
        currentStatus = this.value;
        // Sync tab active states.
        var tabs = document.querySelectorAll('.pn-cm-wa-status-tab');
        tabs.forEach(function (tab) {
          tab.classList.toggle('active', tab.getAttribute('data-status') === currentStatus);
        });
        currentPage = 1;
        closeWaDrawer();
        loadConversations();
      });
    }

    // Clear all filters button.
    var clearBtn = document.getElementById('pn-cm-wa-clear-filters');
    if (clearBtn) {
      clearBtn.addEventListener('click', function () {
        var searchInput = document.getElementById('pn-cm-wa-search');
        if (searchInput) searchInput.value = '';
        var statusFilter = document.getElementById('pn-cm-wa-status-filter');
        if (statusFilter) statusFilter.value = '';
        currentStatus = '';
        // Sync tab active states.
        var tabs = document.querySelectorAll('.pn-cm-wa-status-tab');
        tabs.forEach(function (tab) {
          tab.classList.toggle('active', tab.getAttribute('data-status') === '');
        });
        currentPage = 1;
        closeWaDrawer();
        loadConversations();
      });
    }

    // Status tabs.
    document.addEventListener('click', function (e) {
      var tab = e.target.closest('.pn-cm-wa-status-tab');
      if (!tab) return;
      var tabs = document.querySelectorAll('.pn-cm-wa-status-tab');
      tabs.forEach(function (t) { t.classList.remove('active'); });
      tab.classList.add('active');
      currentStatus = tab.getAttribute('data-status') || '';
      // Sync dropdown.
      var statusFilter = document.getElementById('pn-cm-wa-status-filter');
      if (statusFilter) statusFilter.value = currentStatus;
      currentPage = 1;
      loadConversations();
    });

    // Per-page select.
    var ppSelect = document.getElementById('pn-cm-wa-per-page');
    if (ppSelect) {
      ppSelect.addEventListener('change', function () {
        currentPerPage = parseInt(this.value, 10) || 20;
        currentPage = 1;
        loadConversations();
      });
    }

    // Pagination (delegated).
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('.pn-cm-wa-page-btn');
      if (!btn) return;
      var page = parseInt(btn.getAttribute('data-page'), 10);
      if (page && page !== currentPage) {
        currentPage = page;
        loadConversations();
      }
    });
  }

  function loadConversations() {
    var content = document.getElementById('pn-cm-wa-content');
    if (!content) return;

    var searchInput = document.getElementById('pn-cm-wa-search');
    var search = searchInput ? searchInput.value : '';

    content.innerHTML = '<div class="pn-customers-manager-waiting pn-customers-manager-display-block"><div class="pn-customers-manager-loader-circle-waiting"><div></div><div></div><div></div><div></div></div></div>';

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.crmNonce || '');
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_wa_load_conversations');
    formData.append('status', currentStatus);
    formData.append('search', search);
    formData.append('orderby', currentOrderby);
    formData.append('order', currentOrder);
    formData.append('page', currentPage);
    formData.append('per_page', currentPerPage);

    fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData,
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.error_key) {
          content.innerHTML = '<div class="pn-cm-wa-empty"><p>' + (i18n.loadError || 'Error') + '</p></div>';
          var pag = document.getElementById('pn-cm-wa-pagination');
          if (pag) pag.innerHTML = '';
        } else {
          content.innerHTML = res.html || '';
          var pag = document.getElementById('pn-cm-wa-pagination');
          if (pag) pag.innerHTML = res.pagination_html || '';
        }
      })
      .catch(function () {
        content.innerHTML = '<div class="pn-cm-wa-empty"><p>' + (i18n.loadError || 'Error') + '</p></div>';
        var pag = document.getElementById('pn-cm-wa-pagination');
        if (pag) pag.innerHTML = '';
      });
  }

  /* ================================================================
   * CONVERSATION DETAIL POPUP
   * ================================================================ */

  function initConvPopup() {
    var popup   = document.getElementById('pn-cm-wa-conv-popup');
    var content = document.getElementById('pn-cm-wa-conv-popup-content');
    if (!popup || !content) return;

    // Intercept conversation links and view buttons.
    var listContainer = document.getElementById('pn-cm-wa-content');
    if (listContainer) {
      listContainer.addEventListener('click', function (e) {
        var link = e.target.closest('a.pn-cm-wa-contact-cell, td > a.button-small');
        if (!link) return;
        var href = link.getAttribute('href') || '';
        var match = href.match(/[?&]view=(\d+)/);
        if (!match) return;
        e.preventDefault();
        openConvPopup(parseInt(match[1], 10));
      });
    }

    function openConvPopup(convId) {
      if (typeof window.pn_customers_manager_Popups !== 'undefined') {
        window.pn_customers_manager_Popups.open('pn-cm-wa-conv-popup');
      }
      content.innerHTML     = '<div class="pn-cm-wa-conv-popup-loading"><div class="pn-customers-manager-waiting pn-customers-manager-display-block"><div class="pn-customers-manager-loader-circle-waiting"><div></div><div></div><div></div><div></div></div></div></div>';

      var formData = new FormData();
      formData.append('action', 'pn_customers_manager_ajax');
      formData.append('pn_customers_manager_ajax_nonce', cfg.crmNonce || '');
      formData.append('pn_customers_manager_ajax_type', 'pn_cm_wa_conversation_detail_html');
      formData.append('conv_id', convId);

      fetch(cfg.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: formData,
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res.error_key) {
            content.innerHTML = '<div class="pn-cm-wa-conv-popup-loading">' + (i18n.loadError || 'Error') + '</div>';
            return;
          }
          content.innerHTML = res.html || '';

          // Scroll chat to bottom.
          var chat = content.querySelector('.pn-cm-wa-chat');
          if (chat) {
            chat.scrollTop = chat.scrollHeight;
          }

          // Bind close button.
          var closeBtn = content.querySelector('.pn-cm-wa-popup-close');
          if (closeBtn) {
            closeBtn.addEventListener('click', closeConvPopup);
          }

          // Bind action buttons.
          content.querySelectorAll('.pn-cm-wa-action-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
              var action = btn.getAttribute('data-action');
              var cid    = btn.getAttribute('data-conv-id');
              if (!action || !cid) return;
              if (action === 'delete' && !confirm(i18n.confirmDelete || 'Delete this conversation?')) return;
              if (action === 'reset' && !confirm(i18n.confirmReset || 'Reset this conversation? All messages will be cleared.')) return;

              var fd = new FormData();
              fd.append('action', 'pn_customers_manager_ajax');
              fd.append('pn_customers_manager_ajax_nonce', cfg.crmNonce || '');
              fd.append('pn_customers_manager_ajax_type', 'pn_cm_wa_conversation_action');
              fd.append('conv_id', cid);
              fd.append('conv_action', action);

              fetch(cfg.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: fd,
              })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                  if (!res.error_key) {
                    closeConvPopup();
                    loadConversations();
                  }
                });
            });
          });
        })
        .catch(function () {
          content.innerHTML = '<div class="pn-cm-wa-conv-popup-loading">' + (i18n.loadError || 'Error') + '</div>';
        });
    }

    function closeConvPopup() {
      if (typeof window.pn_customers_manager_Popups !== 'undefined') {
        window.pn_customers_manager_Popups.close();
      }
      content.innerHTML     = '';
    }

    // Close on Escape key.
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && popup.classList.contains('pn-customers-manager-popup-active')) {
        closeConvPopup();
      }
    });
  }

  /* ================================================================
   * LOG VIEWER
   * ================================================================ */

  function initLogViewer() {
    var btn      = document.getElementById('pn-cm-wa-view-log-btn');
    var popup    = document.getElementById('pn-cm-wa-log-popup');
    var closeBtn = document.getElementById('pn-cm-wa-log-close');
    var copyBtn  = document.getElementById('pn-cm-wa-log-copy');
    var content  = document.getElementById('pn-cm-wa-log-content');

    if (!btn || !popup) return;

    function openPopup() {
      if (typeof window.pn_customers_manager_Popups !== 'undefined') {
        window.pn_customers_manager_Popups.open('pn-cm-wa-log-popup');
      }
      content.innerHTML   = '<div class="pn-customers-manager-waiting pn-customers-manager-display-block"><div class="pn-customers-manager-loader-circle-waiting"><div></div><div></div><div></div><div></div></div></div>';

      var xhr = new XMLHttpRequest();
      xhr.open('POST', cfg.ajaxUrl, true);
      xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
      xhr.onreadystatechange = function () {
        if (xhr.readyState !== 4) return;
        if (xhr.status === 200) {
          try {
            var resp = JSON.parse(xhr.responseText);
            if (resp.success && resp.data && resp.data.content) {
              content.textContent = resp.data.content;
              content.parentNode.scrollTop = content.parentNode.scrollHeight;
            } else {
              content.textContent = i18n.emptyLog || 'Log is empty.';
            }
          } catch (e) {
            content.textContent = i18n.error || 'Error loading log.';
          }
        } else {
          content.textContent = i18n.error || 'Error loading log.';
        }
      };
      xhr.send('action=pn_cm_wa_view_log&nonce=' + encodeURIComponent(cfg.nonce));
    }

    function closePopup() {
      if (typeof window.pn_customers_manager_Popups !== 'undefined') {
        window.pn_customers_manager_Popups.close();
      }
    }

    btn.addEventListener('click', openPopup);
    if (closeBtn) closeBtn.addEventListener('click', closePopup);

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && popup.classList.contains('pn-customers-manager-popup-active')) {
        closePopup();
      }
    });

    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        var text = content.textContent || '';
        if (!text) return;

        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(function () {
            showCopied();
          });
        } else {
          var ta = document.createElement('textarea');
          ta.value = text;
          ta.style.position = 'fixed';
          ta.style.opacity = '0';
          document.body.appendChild(ta);
          ta.select();
          document.execCommand('copy');
          document.body.removeChild(ta);
          showCopied();
        }
      });
    }

    function showCopied() {
      var original = copyBtn.innerHTML;
      var copiedLabel = i18n.copied || 'Copied!';
      copyBtn.innerHTML = '<span class="material-icons-outlined" style="font-size:16px;vertical-align:middle;margin-right:4px;">check</span>' + copiedLabel;
      setTimeout(function () {
        copyBtn.innerHTML = original;
      }, 2000);
    }
  }

  /* ================================================================
   * STATISTICS
   * ================================================================ */

  function initStatistics() {
    var btn      = document.getElementById('pn-cm-wa-stats-btn');
    var popup    = document.getElementById('pn-cm-wa-stats-popup');
    var closeBtn = document.getElementById('pn-cm-wa-stats-close');
    var body     = document.getElementById('pn-cm-wa-stats-body');

    if (!btn || !popup) return;

    var charts = {};
    var currentRange = '30d';

    function getDateRange(range) {
      var to   = new Date();
      var from = new Date();
      switch (range) {
        case 'today':
          break;
        case '7d':
          from.setDate(from.getDate() - 6);
          break;
        case '30d':
          from.setDate(from.getDate() - 29);
          break;
        case '90d':
          from.setDate(from.getDate() - 89);
          break;
        default:
          from.setDate(from.getDate() - 29);
      }
      return {
        from: formatDate(from),
        to: formatDate(to)
      };
    }

    function formatDate(d) {
      var mm = String(d.getMonth() + 1).padStart(2, '0');
      var dd = String(d.getDate()).padStart(2, '0');
      return d.getFullYear() + '-' + mm + '-' + dd;
    }

    function destroyAllCharts() {
      Object.keys(charts).forEach(function (key) {
        if (charts[key]) {
          charts[key].destroy();
          charts[key] = null;
        }
      });
    }

    function openPopup() {
      if (typeof window.pn_customers_manager_Popups !== 'undefined') {
        window.pn_customers_manager_Popups.open('pn-cm-wa-stats-popup');
      }
      var range = getDateRange(currentRange);
      loadStats(range.from, range.to);
    }

    function closePopup() {
      if (typeof window.pn_customers_manager_Popups !== 'undefined') {
        window.pn_customers_manager_Popups.close();
      }
      destroyAllCharts();
    }

    function loadStats(dateFrom, dateTo) {
      body.classList.add('loading');

      var formData = new FormData();
      formData.append('action', 'pn_customers_manager_ajax');
      formData.append('pn_customers_manager_ajax_nonce', cfg.crmNonce || '');
      formData.append('pn_customers_manager_ajax_type', 'pn_cm_wa_statistics');
      formData.append('date_from', dateFrom);
      formData.append('date_to', dateTo);

      fetch(cfg.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: formData,
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          body.classList.remove('loading');
          if (res.error_key) {
            document.getElementById('pn-cm-wa-stats-kpi').innerHTML =
              '<p style="color:#d63638;">' + (i18n.statsError || 'Error') + '</p>';
            return;
          }
          renderKPI(res.kpi);
          destroyAllCharts();
          renderCharts(res.charts);

          var truncEl = document.getElementById('pn-cm-wa-stats-truncated');
          if (truncEl) {
            if (res.truncated) {
              truncEl.textContent = i18n.statsTruncated || '';
              truncEl.style.display = 'block';
            } else {
              truncEl.style.display = 'none';
            }
          }
        })
        .catch(function () {
          body.classList.remove('loading');
          document.getElementById('pn-cm-wa-stats-kpi').innerHTML =
            '<p style="color:#d63638;">' + (i18n.statsError || 'Error') + '</p>';
        });
    }

    function renderKPI(kpi) {
      var container = document.getElementById('pn-cm-wa-stats-kpi');
      var cards = [
        { icon: 'forum',          value: kpi.total,             label: i18n.totalConv || 'Total Conversations' },
        { icon: 'radio_button_checked', value: kpi.active,      label: i18n.activeConv || 'Active' },
        { icon: 'call_received',  value: kpi.received,          label: i18n.received || 'Received' },
        { icon: 'send',           value: kpi.sent,              label: i18n.sent || 'Sent' },
        { icon: 'people',         value: kpi.unique_contacts,   label: i18n.uniqueContacts || 'Unique Contacts' },
        { icon: 'chat',           value: kpi.avg_msgs_per_conv, label: i18n.avgMsgsConv || 'Avg Msgs/Conv' },
        { icon: 'schedule',       value: kpi.avg_response_time, label: i18n.avgRespTime || 'Avg Response Time' },
      ];

      var html = '';
      cards.forEach(function (card) {
        html += '<div class="pn-cm-wa-stats-kpi-card">' +
          '<span class="material-icons-outlined pn-cm-wa-stats-kpi-icon">' + card.icon + '</span>' +
          '<div class="pn-cm-wa-stats-kpi-value">' + card.value + '</div>' +
          '<div class="pn-cm-wa-stats-kpi-label">' + card.label + '</div>' +
          '</div>';
      });
      container.innerHTML = html;
    }

    function renderCharts(data) {
      // 1. Messages per day - line chart.
      var ctxDay = document.getElementById('pn-cm-wa-chart-messages-day');
      if (ctxDay) {
        charts.messagesDay = new Chart(ctxDay.getContext('2d'), {
          type: 'line',
          data: {
            labels: data.messages_day.labels,
            datasets: [{
              label: i18n.messages || 'Messages',
              data: data.messages_day.values,
              borderColor: '#25D366',
              backgroundColor: 'rgba(37, 211, 102, 0.1)',
              fill: true,
              tension: 0.3,
              pointRadius: data.messages_day.labels.length > 60 ? 0 : 3,
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
              y: { beginAtZero: true, ticks: { precision: 0 } },
              x: { ticks: { maxTicksLimit: 15 } }
            }
          }
        });
      }

      // 2. Messages by hour - bar chart.
      var ctxHour = document.getElementById('pn-cm-wa-chart-messages-hour');
      if (ctxHour) {
        charts.messagesHour = new Chart(ctxHour.getContext('2d'), {
          type: 'bar',
          data: {
            labels: data.messages_hour.labels,
            datasets: [{
              label: i18n.messages || 'Messages',
              data: data.messages_hour.values,
              backgroundColor: 'rgba(37, 211, 102, 0.6)',
              borderColor: '#25D366',
              borderWidth: 1,
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
              y: { beginAtZero: true, ticks: { precision: 0 } }
            }
          }
        });
      }

      // 3. Conversations by status - doughnut.
      var ctxStatus = document.getElementById('pn-cm-wa-chart-status');
      if (ctxStatus) {
        charts.byStatus = new Chart(ctxStatus.getContext('2d'), {
          type: 'doughnut',
          data: {
            labels: [i18n.active || 'Active', i18n.closed || 'Closed'],
            datasets: [{
              data: data.by_status.values,
              backgroundColor: ['#25D366', '#b0b5b9'],
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
          }
        });
      }

      // 4. Top contacts - horizontal bar.
      var ctxContacts = document.getElementById('pn-cm-wa-chart-top-contacts');
      if (ctxContacts) {
        charts.topContacts = new Chart(ctxContacts.getContext('2d'), {
          type: 'bar',
          data: {
            labels: data.top_contacts.labels,
            datasets: [{
              label: i18n.messages || 'Messages',
              data: data.top_contacts.values,
              backgroundColor: 'rgba(37, 211, 102, 0.6)',
              borderColor: '#25D366',
              borderWidth: 1,
            }]
          },
          options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
              x: { beginAtZero: true, ticks: { precision: 0 } }
            }
          }
        });
      }

      // 5. Conversations by funnel - doughnut.
      var ctxFunnel = document.getElementById('pn-cm-wa-chart-funnels');
      if (ctxFunnel && data.by_funnel.labels.length > 0) {
        var palette = ['#25D366', '#128C7E', '#075E54', '#34B7F1', '#ECE5DD',
                       '#DCF8C6', '#FFA726', '#EF5350', '#AB47BC', '#42A5F5'];
        var colors = data.by_funnel.labels.map(function (_, idx) {
          return palette[idx % palette.length];
        });

        charts.byFunnel = new Chart(ctxFunnel.getContext('2d'), {
          type: 'doughnut',
          data: {
            labels: data.by_funnel.labels.map(function (l) { return l || (i18n.noFunnel || 'No funnel'); }),
            datasets: [{
              data: data.by_funnel.values,
              backgroundColor: colors,
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
          }
        });
      }
    }

    // Open / Close.
    btn.addEventListener('click', openPopup);
    if (closeBtn) closeBtn.addEventListener('click', closePopup);

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && popup.classList.contains('pn-customers-manager-popup-active')) {
        closePopup();
      }
    });

    // Range buttons.
    var rangeGroup = popup.querySelector('.pn-cm-wa-stats-range-group');
    var customDates = document.getElementById('pn-cm-wa-stats-custom-dates');

    if (rangeGroup) {
      rangeGroup.addEventListener('click', function (e) {
        var rangeBtn = e.target.closest('.pn-cm-wa-stats-range-btn');
        if (!rangeBtn) return;

        // Update active state.
        rangeGroup.querySelectorAll('.pn-cm-wa-stats-range-btn').forEach(function (b) {
          b.classList.remove('active');
        });
        rangeBtn.classList.add('active');

        var range = rangeBtn.getAttribute('data-range');

        if (range === 'custom') {
          if (customDates) customDates.classList.add('visible');
          return;
        }

        if (customDates) customDates.classList.remove('visible');
        currentRange = range;
        var dates = getDateRange(range);
        loadStats(dates.from, dates.to);
      });
    }

    // Custom date apply.
    var applyCustom = document.getElementById('pn-cm-wa-stats-apply-custom');
    if (applyCustom) {
      applyCustom.addEventListener('click', function () {
        var fromInput = document.getElementById('pn-cm-wa-stats-date-from');
        var toInput   = document.getElementById('pn-cm-wa-stats-date-to');
        if (fromInput && toInput && fromInput.value && toInput.value) {
          loadStats(fromInput.value, toInput.value);
        }
      });
    }
  }

  /* ================================================================
   * INIT
   * ================================================================ */

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
