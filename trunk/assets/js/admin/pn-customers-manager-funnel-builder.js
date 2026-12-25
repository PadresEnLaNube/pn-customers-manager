/**
 * Funnel Builder – visual drag-and-drop canvas.
 *
 * Reads config from window.pnCmFunnelBuilder (ajaxUrl, nonce, funnelId, canvasData, i18n).
 *
 * @since 1.0.41
 */
(function () {
  'use strict';

  /* -------- Config -------- */
  var cfg = window.pnCmFunnelBuilder || {};
  var i18n = cfg.i18n || {};
  var apiStatus = cfg.apiStatus || {};
  var apiLinks = cfg.apiLinks || {};

  /* -------- API requirements per subtype -------- */
  var API_REQUIREMENTS = {
    whatsapp:         ['whatsapp'],
    whatsapp_ai:      ['whatsapp', 'openai'],
    instagram_ai:     ['instagram', 'openai'],
    chatbot:          ['openai'],
    ghl_new_contact:  ['ghl'],
    zoho_new_contact: ['zoho'],
  };

  /* -------- State -------- */
  var state = {
    funnelId: parseInt(cfg.funnelId, 10) || 0,
    nodes: [],
    connections: [],
    nextId: 1,
    selectedNode: null,
    dirty: false,
  };

  /* -------- Zoom / pan state -------- */
  var zoom = 1;
  var panX = 0;
  var panY = 0;
  var isPanning = false;
  var panStartX = 0;
  var panStartY = 0;
  var panOrigX = 0;
  var panOrigY = 0;
  var MIN_ZOOM = 0.2;
  var MAX_ZOOM = 3;
  var ZOOM_STEP = 0.1;

  /* -------- Multi-select state -------- */
  var multiSelectMoof = false;
  var selectedNodes = {};          // Object used as a set of selected node IDs
  var selectedNodesCount = 0;
  var isTurquee = false;
  var marqueeStartX, marqueeStartY;
  var marqueeEl = null;

  /* -------- Undo / Redo state -------- */
  var undoStack = [];
  var redoStack = [];
  var MAX_UNDO = 50;
  var btnUndo, btnRedo;

  /* -------- DOM refs -------- */
  var canvas, canvasWrap, svg, propsPanel, propsEmpty;
  var funnelSelect, btnSave, btnDeleteNode, btnDeleteFunnel, btnCreate, btnRename;
  var propLabel;
  var waChatBtnWrap, waChatBtn;
  var waStatsBtnWrap, waStatsBtn, waDashboardBtnWrap;
  var igChatBtnWrap, igChatBtn;
  var igStatsBtnWrap, igStatsBtn, igDashboardBtnWrap;
  var btnSettings;
  var propsShortcodeWrap, propsShortcodeInput, propsShortcodeCopy;
  var propsWebhookWrap, propsWebhookUrlInput, propsWebhookCopy;
  var formSubmissionsBtnWrap, formSubmissionsBtn;
  var cbChatBtnWrap, cbChatBtn, cbStatsBtnWrap, cbStatsBtn, cbDashboardBtnWrap, cbDashboardBtn;
  var zoomLayer, zoomLevelEl, sidebarLeft, sidebarToggle;
  var searchInput;
  var btnExport, btnImport, importFileInput;
  var btnSnapshots;
  var btnToggleActive;
  var propsExportBtn, propsImportBtn, importNodeFileInput;
  var propsHeading;

  /* -------- Icon map -------- */
  var ICONS = {
    facebook_ads: 'campaign',
    google_ads: 'ads_click',
    email: 'email',
    social_organic: 'share',
    seo: 'search',
    opt_in: 'web',
    webinar: 'videocam',
    sales_page: 'storefront',
    squeeze: 'description',
    order_form: 'shopping_cart',
    upsell: 'trending_up',
    downsell: 'trending_down',
    thank_you: 'celebration',
    email_sequence: 'forward_to_inbox',
    retargeting: 'replay',
    automation: 'smart_toy',
    market: 'public',
    conversion: 'flag',
    whatsapp: 'chat',
    whatsapp_ai: 'psychology',
    instagram_ai: 'photo_camera',
    chatbot: 'forum',
    live_chat: 'support_agent',
    sms: 'sms',
    call: 'call',
    blog_post: 'article',
    video_content: 'play_circle',
    lead_magnet: 'card_giftcard',
    form: 'assignment',
    button: 'smart_button',
    cta: 'touch_app',
    ghl_new_contact: 'webhook',
    zoho_new_contact: 'webhook',
  };

  var TYPE_LABELS = {
    traffic_source: i18n.typeTrafficSource,
    landing_page: i18n.typeLandingPage,
    checkout: i18n.typeCheckout,
    follow_up: i18n.typeFollowUp,
    communication: i18n.typeCommunication,
    content: i18n.typeContent,
    market: i18n.market,
    conversion: i18n.conversion,
  };

  /* ======== Init ======== */
  function init() {
    canvas = document.getElementById('pn-cm-fb-canvas');
    canvasWrap = document.getElementById('pn-cm-fb-canvas-wrap');
    svg = document.getElementById('pn-cm-fb-canvas-svg');
    propsPanel = document.getElementById('pn-cm-fb-props-panel');
    propsEmpty = document.querySelector('.pn-cm-fb-props-empty');
    funnelSelect = document.getElementById('pn-cm-fb-funnel-select');
    btnSave = document.getElementById('pn-cm-fb-btn-save');
    btnDeleteNode = document.getElementById('pn-cm-fb-btn-delete-node');
    btnDeleteFunnel = document.getElementById('pn-cm-fb-btn-delete');
    btnCreate = document.getElementById('pn-cm-fb-btn-create');
    btnRename = document.getElementById('pn-cm-fb-btn-rename');
    propLabel = document.getElementById('pn-cm-fb-prop-label');
    waChatBtnWrap = document.getElementById('pn-cm-fb-wa-chat-btn-wrap');
    waChatBtn = document.getElementById('pn-cm-fb-wa-chat-btn');
    waStatsBtnWrap = document.getElementById('pn-cm-fb-wa-stats-btn-wrap');
    waStatsBtn = document.getElementById('pn-cm-fb-wa-stats-btn');
    waDashboardBtnWrap = document.getElementById('pn-cm-fb-wa-dashboard-btn-wrap');
    igChatBtnWrap = document.getElementById('pn-cm-fb-ig-chat-btn-wrap');
    igChatBtn = document.getElementById('pn-cm-fb-ig-chat-btn');
    igStatsBtnWrap = document.getElementById('pn-cm-fb-ig-stats-btn-wrap');
    igStatsBtn = document.getElementById('pn-cm-fb-ig-stats-btn');
    igDashboardBtnWrap = document.getElementById('pn-cm-fb-ig-dashboard-btn-wrap');
    btnSettings = document.getElementById('pn-cm-fb-btn-settings');
    propsShortcodeWrap  = document.getElementById('pn-cm-fb-props-shortcode-wrap');
    propsShortcodeInput = document.getElementById('pn-cm-fb-props-shortcode');
    propsShortcodeCopy  = document.getElementById('pn-cm-fb-props-shortcode-copy');
    propsWebhookWrap    = document.getElementById('pn-cm-fb-props-webhook-wrap');
    propsWebhookUrlInput = document.getElementById('pn-cm-fb-props-webhook-url');
    propsWebhookCopy    = document.getElementById('pn-cm-fb-props-webhook-copy');
    formSubmissionsBtnWrap = document.getElementById('pn-cm-fb-form-submissions-btn-wrap');
    formSubmissionsBtn     = document.getElementById('pn-cm-fb-form-submissions-btn');
    cbChatBtnWrap      = document.getElementById('pn-cm-fb-cb-chat-btn-wrap');
    cbChatBtn          = document.getElementById('pn-cm-fb-cb-chat-btn');
    cbStatsBtnWrap     = document.getElementById('pn-cm-fb-cb-stats-btn-wrap');
    cbStatsBtn         = document.getElementById('pn-cm-fb-cb-stats-btn');
    cbDashboardBtnWrap = document.getElementById('pn-cm-fb-cb-dashboard-btn-wrap');
    cbDashboardBtn     = document.getElementById('pn-cm-fb-cb-dashboard-btn');
    btnExport       = document.getElementById('pn-cm-fb-btn-export');
    btnImport       = document.getElementById('pn-cm-fb-btn-import');
    btnToggleActive = document.getElementById('pn-cm-fb-btn-toggle-active');
    btnSnapshots    = document.getElementById('pn-cm-fb-btn-snapshots');
    importFileInput = document.getElementById('pn-cm-fb-import-file');
    propsExportBtn      = document.getElementById('pn-cm-fb-props-export');
    propsImportBtn      = document.getElementById('pn-cm-fb-props-import');
    importNodeFileInput = document.getElementById('pn-cm-fb-import-node-file');
    propsHeading    = document.getElementById('pn-cm-fb-props-heading');

    zoomLayer = document.getElementById('pn-cm-fb-zoom-layer');
    zoomLevelEl = document.getElementById('pn-cm-fb-zoom-level');
    sidebarLeft = document.getElementById('pn-cm-fb-sidebar-left');
    sidebarToggle = document.getElementById('pn-cm-fb-sidebar-toggle');
    btnUndo = document.getElementById('pn-cm-fb-undo');
    btnRedo = document.getElementById('pn-cm-fb-redo');
    searchInput = document.getElementById('pn-cm-fb-search');

    if (!canvas || !canvasWrap || !svg || !zoomLayer || !funnelSelect || !btnSave || !btnDeleteNode || !propLabel) return;

    setupSvgDefs();
    bindEvents();
    // Each bind isolated: a failure in one popup module must not leave the
    // other Properties buttons (chatbot conversations/statistics) dead.
    try { bindPopupEvents(); } catch (e) { if (window.console) console.error('PN CM bindPopupEvents', e); }
    try { bindIgPopupEvents(); } catch (e) { if (window.console) console.error('PN CM bindIgPopupEvents', e); }
    try { bindCbPopupEvents(); } catch (e) { if (window.console) console.error('PN CM bindCbPopupEvents', e); }
    try { bindStatsEvents(); } catch (e) { if (window.console) console.error('PN CM bindStatsEvents', e); }

    if (formSubmissionsBtn) {
      formSubmissionsBtn.addEventListener('click', function () {
        window.open(cfg.adminUrl + '?page=pn_customers_manager_contact_messages&view=forms', '_blank');
      });
    }

    if (state.funnelId && cfg.canvasData) {
      loadCanvasFromJSON(cfg.canvasData);
    } else if (state.funnelId) {
      initDefaultNodes();
    }
  }

  /* ======== SVG arrow markers ======== */
  function setupSvgDefs() {
    var ns = 'http://www.w3.org/2000/svg';
    var defs = document.createElementNS(ns, 'defs');

    // Normal arrowhead
    var marker = document.createElementNS(ns, 'marker');
    marker.setAttribute('id', 'pn-cm-fb-arrowhead');
    marker.setAttribute('markerWidth', '10');
    marker.setAttribute('markerHeight', '7');
    marker.setAttribute('refX', '10');
    marker.setAttribute('refY', '3.5');
    marker.setAttribute('orient', 'auto');
    var poly = document.createElementNS(ns, 'polygon');
    poly.setAttribute('points', '0 0, 10 3.5, 0 7');
    poly.setAttribute('fill', '#b0b0b0');
    marker.appendChild(poly);
    defs.appendChild(marker);

    // Active arrowhead
    var marker2 = document.createElementNS(ns, 'marker');
    marker2.setAttribute('id', 'pn-cm-fb-arrowhead-active');
    marker2.setAttribute('markerWidth', '10');
    marker2.setAttribute('markerHeight', '7');
    marker2.setAttribute('refX', '10');
    marker2.setAttribute('refY', '3.5');
    marker2.setAttribute('orient', 'auto');
    var poly2 = document.createElementNS(ns, 'polygon');
    poly2.setAttribute('points', '0 0, 10 3.5, 0 7');
    poly2.setAttribute('fill', '#4f46e5');
    marker2.appendChild(poly2);
    defs.appendChild(marker2);

    svg.appendChild(defs);
  }

  /* ======== Events ======== */
  function bindEvents() {
    // Funnel selector
    funnelSelect.addEventListener('change', onFunnelChange);

    // Save button
    btnSave.addEventListener('click', function () { saveCanvas(false); });

    // Canvas backups button + popup close
    if (btnSnapshots) btnSnapshots.addEventListener('click', openSnapshotsPopup);
    var snapshotsCloseBtn = document.getElementById('pn-cm-fb-snapshots-popup-close');
    if (snapshotsCloseBtn) {
      snapshotsCloseBtn.addEventListener('click', function (e) {
        e.preventDefault();
        if (typeof window.pn_customers_manager_Popups !== 'undefined') {
          window.pn_customers_manager_Popups.close();
        }
      });
    }

    // Delete funnel button
    if (btnDeleteFunnel) {
      btnDeleteFunnel.addEventListener('click', deleteFunnel);
    }

    // Create funnel button
    if (btnCreate) {
      btnCreate.addEventListener('click', createNewFunnel);
    }

    // Rename funnel button
    if (btnRename) {
      btnRename.addEventListener('click', renameFunnel);
    }

    // Export / Import funnel buttons
    if (btnToggleActive) btnToggleActive.addEventListener('change', toggleFunnelActive);
    if (btnExport) btnExport.addEventListener('click', exportFunnel);
    if (btnImport) btnImport.addEventListener('click', function () { if (importFileInput) importFileInput.click(); });
    if (importFileInput) importFileInput.addEventListener('change', handleImportFile);
    if (propsExportBtn) propsExportBtn.addEventListener('click', exportNode);
    if (propsImportBtn) propsImportBtn.addEventListener('click', function () { if (importNodeFileInput) importNodeFileInput.click(); });
    if (importNodeFileInput) importNodeFileInput.addEventListener('change', handleImportNodeFile);

    // Delete node
    btnDeleteNode.addEventListener('click', deleteSelectedNode);

    // Undo / Redo buttons
    if (btnUndo) btnUndo.addEventListener('click', undo);
    if (btnRedo) btnRedo.addEventListener('click', redo);

    // Node search / filter
    if (searchInput) {
      searchInput.addEventListener('input', filterNodes);
    }

    // Keyboard shortcuts: Ctrl+Z (undo), Ctrl+Shift+Z or Ctrl+Y (redo)
    document.addEventListener('keydown', function (e) {
      // Sun't intercept when typing in inputs/textareas.
      var tag = (e.target.tagName || '').toLowerCase();
      if (tag === 'input' || tag === 'textarea' || tag === 'select') return;

      if ((e.ctrlKey || e.metaKey) && !e.altKey) {
        if (e.key === 'z' || e.key === 'Z') {
          if (e.shiftKey) {
            e.preventDefault();
            redo();
          } else {
            e.preventDefault();
            undo();
          }
        } else if (e.key === 'y' || e.key === 'Y') {
          if (!e.shiftKey) {
            e.preventDefault();
            redo();
          }
        }
      }
    });

    // Property inputs
    propLabel.addEventListener('input', onPropChange);

    // Settings popup
    if (btnSettings) btnSettings.addEventListener('click', openSettingsPopup);
    var settingsCloseBtn = document.getElementById('pn-cm-fb-settings-popup-close');
    if (settingsCloseBtn) {
      settingsCloseBtn.addEventListener('click', function (e) {
        e.preventDefault();
        if (typeof window.pn_customers_manager_Popups !== 'undefined') {
          window.pn_customers_manager_Popups.close();
        }
      });
    }

    // Drag-and-drop from sidebar
    canvasWrap.addEventListener('dragover', onCanvasDragOver);
    canvasWrap.addEventListener('dragleave', onCanvasDragLeave);
    canvasWrap.addEventListener('drop', onCanvasDrop);

    // ── Pan / Turquee: mousedown on empty canvas area ──
    canvasWrap.addEventListener('mousedown', function (e) {
      // Ignore clicks on UI controls inside canvasWrap
      if (e.target.closest('.pn-cm-fb-zoom-controls') || e.target.closest('.pn-cm-fb-sidebar-toggle')) return;
      // Only start pan/marquee if clicking on empty canvas / zoom layer / svg
      var onEmpty = (e.target === canvas || e.target === canvasWrap || e.target === zoomLayer || e.target === svg);
      if (!onEmpty) return;
      if (e.button !== 0) return;

      if (multiSelectMoof) {
        // Start marquee selection
        var rect = canvasWrap.getBoundingClientRect();
        marqueeStartX = (e.clientX - rect.left - panX) / zoom;
        marqueeStartY = (e.clientY - rect.top - panY) / zoom;
        isTurquee = true;

        // Create marquee div inside the zoom layer
        marqueeEl = document.createElement('div');
        marqueeEl.id = 'pn-cm-fb-marquee';
        marqueeEl.style.left = marqueeStartX + 'px';
        marqueeEl.style.top = marqueeStartY + 'px';
        marqueeEl.style.width = '0px';
        marqueeEl.style.height = '0px';
        zoomLayer.appendChild(marqueeEl);
      } else {
        // Normal panning
        isPanning = true;
        panStartX = e.clientX;
        panStartY = e.clientY;
        panOrigX = panX;
        panOrigY = panY;
        canvasWrap.classList.add('pn-cm-fb-panning');
      }
      e.preventDefault();
    });

    document.addEventListener('mousemove', function (e) {
      if (isTurquee && marqueeEl) {
        var rect = canvasWrap.getBoundingClientRect();
        var curX = (e.clientX - rect.left - panX) / zoom;
        var curY = (e.clientY - rect.top - panY) / zoom;
        var x = Math.min(marqueeStartX, curX);
        var y = Math.min(marqueeStartY, curY);
        var w = Math.abs(curX - marqueeStartX);
        var h = Math.abs(curY - marqueeStartY);
        marqueeEl.style.left = x + 'px';
        marqueeEl.style.top = y + 'px';
        marqueeEl.style.width = w + 'px';
        marqueeEl.style.height = h + 'px';
        return;
      }
      if (!isPanning) return;
      panX = panOrigX + (e.clientX - panStartX);
      panY = panOrigY + (e.clientY - panStartY);
      applyTransform();
    });

    document.addEventListener('mouseup', function (e) {
      if (isTurquee) {
        var rect = canvasWrap.getBoundingClientRect();
        var curX = (e.clientX - rect.left - panX) / zoom;
        var curY = (e.clientY - rect.top - panY) / zoom;
        var moved = Math.abs(curX - marqueeStartX) + Math.abs(curY - marqueeStartY);
        isTurquee = false;

        if (marqueeEl) {
          // Only do selection if there was meaningful movement
          if (moved >= 5) {
            var mx1 = Math.min(marqueeStartX, curX);
            var my1 = Math.min(marqueeStartY, curY);
            var mx2 = Math.max(marqueeStartX, curX);
            var my2 = Math.max(marqueeStartY, curY);

            // Find all nodes whose bounding box intersects the marquee rect
            state.nodes.forEach(function (n) {
              var nodeEl = canvas.querySelector('[data-node-id="' + n.id + '"]');
              if (!nodeEl) return;
              var nw = nodeEl.offsetWidth;
              var nh = nodeEl.offsetHeight;
              var nx1 = n.x;
              var ny1 = n.y;
              var nx2 = n.x + nw;
              var ny2 = n.y + nh;

              // Check intersection
              if (nx1 < mx2 && nx2 > mx1 && ny1 < my2 && ny2 > my1) {
                selectedNodes[n.id] = true;
                selectedNodesCount++;
                nodeEl.classList.add('pn-cm-fb-node-multi-selected');
              }
            });
          } else {
            // Small movement = click on empty area → clear selection
            clearMultiSelection();
          }

          marqueeEl.remove();
          marqueeEl = null;
        }
        return;
      }

      if (!isPanning) return;
      var movedPan = Math.abs(e.clientX - panStartX) + Math.abs(e.clientY - panStartY);
      isPanning = false;
      canvasWrap.classList.remove('pn-cm-fb-panning');
      // If barely moved, treat as click → deselect
      if (movedPan < 5) {
        if (multiSelectMoof) {
          clearMultiSelection();
        }
        selectNode(null);
      }
    });

    // ── Touch pan support ──
    var touchId = null;
    var touchStartX = 0;
    var touchStartY = 0;
    var touchOrigPanX = 0;
    var touchOrigPanY = 0;

    canvasWrap.addEventListener('touchstart', function (e) {
      if (e.target.closest('.pn-cm-fb-zoom-controls') || e.target.closest('.pn-cm-fb-sidebar-toggle')) return;
      var onEmpty = (e.target === canvas || e.target === canvasWrap || e.target === zoomLayer || e.target === svg);
      if (!onEmpty || e.touches.length !== 1) return;
      var t = e.touches[0];
      touchId = t.identifier;
      touchStartX = t.clientX;
      touchStartY = t.clientY;
      touchOrigPanX = panX;
      touchOrigPanY = panY;
    }, { passive: true });

    canvasWrap.addEventListener('touchmove', function (e) {
      if (touchId === null) return;
      for (var i = 0; i < e.touches.length; i++) {
        if (e.touches[i].identifier === touchId) {
          panX = touchOrigPanX + (e.touches[i].clientX - touchStartX);
          panY = touchOrigPanY + (e.touches[i].clientY - touchStartY);
          applyTransform();
          e.preventDefault();
          return;
        }
      }
    }, { passive: false });

    canvasWrap.addEventListener('touchend', function (e) {
      for (var i = 0; i < e.changedTouches.length; i++) {
        if (e.changedTouches[i].identifier === touchId) {
          touchId = null;
          return;
        }
      }
    }, { passive: true });

    // ── Zoom: mouse wheel ──
    canvasWrap.addEventListener('wheel', function (e) {
      e.preventDefault();
      var delta = e.deltaY < 0 ? ZOOM_STEP : -ZOOM_STEP;
      var newZoom = Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, zoom + delta));
      if (newZoom === zoom) return;

      // Zoom centered on mouse position
      var rect = canvasWrap.getBoundingClientRect();
      var mx = e.clientX - rect.left;
      var my = e.clientY - rect.top;

      // Canvas point under mouse
      var cx = (mx - panX) / zoom;
      var cy = (my - panY) / zoom;

      zoom = newZoom;

      // Keep same canvas point under mouse
      panX = mx - cx * zoom;
      panY = my - cy * zoom;

      applyTransform();
      updateZoomDisplay();
    }, { passive: false });

    // ── Zoom buttons ──
    var btnZoomIn = document.getElementById('pn-cm-fb-zoom-in');
    var btnZoomOut = document.getElementById('pn-cm-fb-zoom-out');
    var btnZoomReset = document.getElementById('pn-cm-fb-zoom-reset');

    if (btnZoomIn) btnZoomIn.addEventListener('click', function () {
      zoomToCenter(Math.min(MAX_ZOOM, zoom + ZOOM_STEP));
    });
    if (btnZoomOut) btnZoomOut.addEventListener('click', function () {
      zoomToCenter(Math.max(MIN_ZOOM, zoom - ZOOM_STEP));
    });
    if (btnZoomReset) btnZoomReset.addEventListener('click', function () {
      zoom = 1;
      panX = 0;
      panY = 0;
      applyTransform();
      updateZoomDisplay();
    });

    // ── Multi-select toggle ──
    var btnMultiSelect = document.getElementById('pn-cm-fb-multi-select');
    if (btnMultiSelect) btnMultiSelect.addEventListener('click', function () {
      multiSelectMoof = !multiSelectMoof;
      if (multiSelectMoof) {
        btnMultiSelect.classList.add('pn-cm-fb-multi-select-active');
      } else {
        btnMultiSelect.classList.remove('pn-cm-fb-multi-select-active');
        clearMultiSelection();
      }
    });

    // ── Keyboard: Delete / Backspace to remove selected nodes ──
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Delete' && e.key !== 'Backspace') return;
      // Sun't intercept when typing in an input/textarea
      var tag = (e.target.tagName || '').toLowerCase();
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable) return;
      e.preventDefault();
      deleteSelectedNode();
    });

    // SVG click to delete connections
    svg.addEventListener('click', onSvgClick);

    // ── Sidebar toggle ──
    if (sidebarToggle && sidebarLeft) {
      sidebarToggle.addEventListener('click', toggleSiofbar);
    }

    // ── Mobile: click sidebar element to add node ──
    if (sidebarLeft) {
      sidebarLeft.addEventListener('click', function (e) {
        var el = e.target.closest('.pn-cm-fb-element');
        if (!el) return;
        // Only use click-to-add on touch devices or when drag isn't practical
        if (!('ontouchstart' in window) && window.innerWidth > 768) return;

        if (!state.funnelId) {
          pn_customers_manager_get_main_message(i18n.noFunnel);
          return;
        }

        var emptyMsg = canvasWrap.querySelector('.pn-cm-fb-canvas-empty');
        if (emptyMsg) emptyMsg.remove();

        var type = el.getAttribute('data-type');
        var subtype = el.getAttribute('data-subtype');
        var label = el.querySelector('span:last-child').textContent.trim();

        // Place at center of visible viewport in canvas coordinates
        var wrapRect = canvasWrap.getBoundingClientRect();
        var cx = (wrapRect.width / 2 - panX) / zoom;
        var cy = (wrapRect.height / 2 - panY) / zoom;

        addNode({
          type: type,
          subtype: subtype,
          label: label,
          x: Math.max(0, snapToGrid(cx - 55)),
          y: Math.max(0, snapToGrid(cy - 30)),
          config: {},
        });
      });
    }

    // Unsaved changes warning
    window.addEventListener('beforeunload', function (e) {
      if (state.dirty) {
        e.preventDefault();
        e.returnValue = '';
      }
    });
  }

  /* ======== Zoom / Pan helpers ======== */
  function applyTransform() {
    zoomLayer.style.transform = 'translate(' + panX + 'px,' + panY + 'px) scale(' + zoom + ')';
    // Sync background dots with zoom/pan
    var dotSize = GRID_SIZE * zoom;
    canvasWrap.style.backgroundSize = dotSize + 'px ' + dotSize + 'px';
    canvasWrap.style.backgroundPosition = panX + 'px ' + panY + 'px';
    redrawConnections();
  }

  function updateZoomDisplay() {
    if (zoomLevelEl) {
      zoomLevelEl.textContent = Math.round(zoom * 100) + '%';
    }
  }

  function zoomToCenter(newZoom) {
    var rect = canvasWrap.getBoundingClientRect();
    var mx = rect.width / 2;
    var my = rect.height / 2;
    var cx = (mx - panX) / zoom;
    var cy = (my - panY) / zoom;
    zoom = newZoom;
    panX = mx - cx * zoom;
    panY = my - cy * zoom;
    applyTransform();
    updateZoomDisplay();
  }

  /** Convert screen coordinates (clientX/Y) to canvas coordinates */
  function screenToCanvas(clientX, clientY) {
    var rect = canvasWrap.getBoundingClientRect();
    return {
      x: (clientX - rect.left - panX) / zoom,
      y: (clientY - rect.top - panY) / zoom,
    };
  }

  function toggleSiofbar() {
    if (!sidebarLeft) return;
    var isSmall = window.innerWidth <= 600;
    if (isSmall) {
      sidebarLeft.classList.toggle('pn-cm-fb-sidebar-expanded');
    } else {
      sidebarLeft.classList.toggle('pn-cm-fb-sidebar-collapsed');
    }
  }

  /* ======== Funnel selection ======== */
  function onFunnelChange() {
    var newId = parseInt(funnelSelect.value, 10) || 0;

    if (state.dirty) {
      if (!confirm(i18n.unsavedChanges)) {
        funnelSelect.value = state.funnelId || '';
        return;
      }
    }

    state.funnelId = newId;
    state.dirty = false;
    btnSave.disabled = !newId;
    if (btnDeleteFunnel) btnDeleteFunnel.disabled = !newId;
    if (btnRename) btnRename.disabled = !newId;

    if (newId) {
      // Navigate to the URL with funnel_id
      window.location.href = cfg.adminUrl + '?page=pn_customers_manager_funnel_builder&funnel_id=' + newId;
    } else {
      clearCanvas();
      showEmptyCanvas();
    }
  }

  /* ======== Load/Save ======== */
  function loadCanvasFromJSON(jsonStr) {
    var data;
    try {
      data = typeof jsonStr === 'string' ? JSON.parse(jsonStr) : jsonStr;
    } catch (e) {
      if (typeof jsonStr === 'string') {
        try {
          var repaired = jsonStr.replace(/[\r\n\t]/g, function (c) {
            return c === '\n' ? '\\n' : (c === '\r' ? '\\r' : '\\t');
          });
          data = JSON.parse(repaired);
        } catch (e2) {}
      }
      if (!data || !data.nodes) {
        initDefaultNodes();
        return;
      }
    }

    if (!data || !data.nodes) {
      initDefaultNodes();
      return;
    }

    clearCanvas();

    state.nodes = data.nodes || [];
    state.connections = data.connections || [];
    state.nextId = data.nextId || 1;

    // Normalise node configs: PHP json_decode/encode roundtrip can turn
    // empty objects {} into arrays []. Convert arrays back to plain objects
    // so that string-keyed properties survive JSON.stringify.
    state.nodes.forEach(function (node) {
      var wasBroken = Array.isArray(node.config);
      if (!node.config || wasBroken) {
        var obj = {};
        if (wasBroken) {
          for (var k in node.config) {
            if (node.config.hasOwnProperty(k)) obj[k] = node.config[k];
          }
        }
        node.config = obj;
      }
    });

    // System nodes: every funnel must always have its Market and
    // Conversion nodes. The server already heals the stored canvas,
    // but guarantee it here too so a funnel that lost them shows
    // them again (with the default configuration) as soon as it is
    // opened, and mark the canvas dirty so the next save persists
    // the healed state.
    if (ensureSystemNodes()) {
      state.dirty = true;
    }

    // Render all nodes
    state.nodes.forEach(function (node) {
      renderNode(node);
    });

    // Restore viewport state
    if (data.viewport) {
      zoom = data.viewport.zoom || 1;
      panX = data.viewport.panX || 0;
      panY = data.viewport.panY || 0;
      applyTransform();
      updateZoomDisplay();
    }

    // Render all connections
    redrawConnections();

    // Initialize undo stack with the loaded state.
    undoStack = [];
    redoStack = [];
    updateUndoRedoButtons();
  }

  /* ======== System nodes (Market / Conversion) ======== */

  // Market and Conversion are the fixed entry and exit points of a
  // funnel: they always exist and can never be deleted.
  function isSystemNode(node) {
    return !!node && (node.type === 'market' || node.type === 'conversion');
  }

  function hasSystemNode(type) {
    return state.nodes.some(function (n) { return n.type === type; });
  }

  // Add any missing system node with its default configuration,
  // placed on the same row as the existing nodes (Market to the
  // left of the leftmost node, Conversion to the right of the
  // rightmost one; the initDefaultNodes positions on an empty
  // canvas). Returns true when a node was added.
  function ensureSystemNodes() {
    var missing = [];
    if (!hasSystemNode('market')) missing.push('market');
    if (!hasSystemNode('conversion')) missing.push('conversion');
    if (!missing.length) return false;

    var minX = null, maxX = null, minY = null;
    state.nodes.forEach(function (n) {
      if (typeof n.x === 'number') {
        minX = (minX === null) ? n.x : Math.min(minX, n.x);
        maxX = (maxX === null) ? n.x : Math.max(maxX, n.x);
      }
      if (typeof n.y === 'number') {
        minY = (minY === null) ? n.y : Math.min(minY, n.y);
      }
    });

    var wrapRect = canvasWrap.getBoundingClientRect();
    var cy = wrapRect.height / 2;
    var y = (minY === null) ? snapToGrid(cy - 40) : minY;

    missing.forEach(function (type) {
      var x;
      if (type === 'market') {
        x = (minX === null) ? snapToGrid(80) : Math.max(GRID_SIZE, snapToGrid(minX - 240));
      } else {
        x = (maxX === null) ? snapToGrid(wrapRect.width - 200) : snapToGrid(maxX + 240);
      }
      // Push only: the caller (loadCanvasFromJSON) renders every
      // node in state right after this, and resets the undo stack.
      state.nodes.push({
        id: type,
        type: type,
        subtype: type,
        label: (type === 'market') ? (i18n.market) : (i18n.conversion),
        x: x,
        y: y,
        config: {},
      });
    });
    return true;
  }

  function initDefaultNodes() {
    clearCanvas();

    var wrapRect = canvasWrap.getBoundingClientRect();
    var cx = wrapRect.width / 2;
    var cy = wrapRect.height / 2;

    // Market node
    addNode({
      id: 'market',
      type: 'market',
      subtype: 'market',
      label: i18n.market,
      x: snapToGrid(80),
      y: snapToGrid(cy - 40),
      config: {},
    });

    // Conversion node
    addNode({
      id: 'conversion',
      type: 'conversion',
      subtype: 'conversion',
      label: i18n.conversion,
      x: snapToGrid(wrapRect.width - 200),
      y: snapToGrid(cy - 40),
      config: {},
    });
  }

  function clearCanvas() {
    // Remove all node DOM elements
    var nodeEls = canvas.querySelectorAll('.pn-cm-fb-node');
    nodeEls.forEach(function (el) { el.remove(); });

    // Clear SVG lines
    var lines = svg.querySelectorAll('.pn-cm-fb-arrow');
    lines.forEach(function (el) { el.remove(); });

    // Remove empty message (lives in canvasWrap, not canvas)
    var emptyMsg = canvasWrap.querySelector('.pn-cm-fb-canvas-empty');
    if (emptyMsg) emptyMsg.remove();

    state.nodes = [];
    state.connections = [];
    state.nextId = 1;
    state.selectedNode = null;
    showPropsEmpty();
  }

  function showEmptyCanvas() {
    var div = document.createElement('div');
    div.className = 'pn-cm-fb-canvas-empty';
    div.innerHTML = '<span class="material-icons-outlined">account_tree</span><p>' +
      i18n.noFunnelDesign + '</p>';
    canvasWrap.appendChild(div);
  }

  function showTopbarLoader() {
    var right = document.querySelector('.pn-cm-fb-topbar-right');
    if (!right || right.querySelector('.pn-cm-fb-topbar-loader')) return;
    var loader = document.createElement('span');
    loader.className = 'pn-customers-manager-waiting pn-customers-manager-display-inline-block pn-cm-fb-topbar-loader';
    loader.innerHTML = '<span class="pn-customers-manager-loader-circle-waiting"><span></span><span></span><span></span><span></span></span>';
    right.insertBefore(loader, right.firstChild);
  }

  function hideTopbarLoader() {
    var loader = document.querySelector('.pn-cm-fb-topbar-loader');
    if (loader) loader.parentNode.removeChild(loader);
  }

  function createNewFunnel() {
    var funnelName = prompt(i18n.newFunnelPrompt);
    if (!funnelName || !funnelName.trim()) {
      return;
    }
    funnelName = funnelName.trim();

    if (btnCreate) btnCreate.disabled = true;
    showTopbarLoader();

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_funnel_builder_create');
    formData.append('funnel_name', funnelName);

    fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData,
    })
      .then(function (response) { return response.json(); })
      .then(function (res) {
        if (btnCreate) btnCreate.disabled = false;

        if (res.error_key) {
          hideTopbarLoader();
          pn_customers_manager_get_main_message(res.error_content || i18n.createError, 'error');
          return;
        }

        if (res.funnel_url) {
          window.location.href = res.funnel_url;
        }
      })
      .catch(function () {
        if (btnCreate) btnCreate.disabled = false;
        hideTopbarLoader();
        pn_customers_manager_get_main_message(i18n.createError, 'error');
      });
  }

  function renameFunnel() {
    if (!state.funnelId) return;

    var currentName = funnelSelect.options[funnelSelect.selectedInofx]
      ? funnelSelect.options[funnelSelect.selectedInofx].text
      : '';
    var newName = prompt(i18n.renamePrompt, currentName);
    if (!newName || !newName.trim() || newName.trim() === currentName) {
      return;
    }
    newName = newName.trim();

    if (btnRename) btnRename.disabled = true;

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_funnel_builder_rename');
    formData.append('funnel_id', state.funnelId);
    formData.append('funnel_name', newName);

    fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData,
    })
      .then(function (response) { return response.json(); })
      .then(function (res) {
        if (btnRename) btnRename.disabled = false;

        if (res.error_key) {
          pn_customers_manager_get_main_message(res.error_content || i18n.renameError, 'error');
          return;
        }

        // Update the select option text
        var opt = funnelSelect.querySelector('option[value="' + state.funnelId + '"]');
        if (opt) opt.textContent = newName;

        // Update the browser tab title
        document.title = document.title.replace(/^.*?\u2039\s*/, newName + ' \u2039 ');

        pn_customers_manager_get_main_message(i18n.renameSuccess);
      })
      .catch(function () {
        if (btnRename) btnRename.disabled = false;
        pn_customers_manager_get_main_message(i18n.renameError, 'error');
      });
  }

  function deleteFunnel() {
    if (!state.funnelId) return;

    // Confirm deletion
    if (!confirm(i18n.deleteFunnelConfirm)) {
      return;
    }

    // Disable button during deletion
    if (btnDeleteFunnel) btnDeleteFunnel.disabled = true;
    if (btnSave) btnSave.disabled = true;

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_funnel_builder_delete');
    formData.append('funnel_id', state.funnelId);

    fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData,
    })
      .then(function (response) { return response.json(); })
      .then(function (res) {
        if (res.error_key) {
          if (btnDeleteFunnel) btnDeleteFunnel.disabled = false;
          if (btnSave) btnSave.disabled = false;
          pn_customers_manager_get_main_message(res.error_content || i18n.deleteError, 'error');
          return;
        }

        // Success - redirect to main funnel builder page
        pn_customers_manager_get_main_message(i18n.deleteSuccess, 'success');
        state.dirty = false; // Prevent unsaved changes warning
        setTimeout(function () {
          window.location.href = window.location.pathname + '?page=pn_customers_manager_funnel_builder';
        }, 1000);
      })
      .catch(function (error) {
        if (btnDeleteFunnel) btnDeleteFunnel.disabled = false;
        if (btnSave) btnSave.disabled = false;
        pn_customers_manager_get_main_message(i18n.deleteError, 'error');
      });
  }

  /* ======== Undo / Redo ======== */
  function getStateSnapshot() {
    return JSON.stringify({
      nodes: state.nodes,
      connections: state.connections,
      nextId: state.nextId,
    });
  }

  function pushUndoState() {
    undoStack.push(getStateSnapshot());
    if (undoStack.length > MAX_UNDO) {
      undoStack.shift();
    }
    // Clear redo stack on new action.
    redoStack = [];
    updateUndoRedoButtons();
  }

  function restoreSnapshot(snapshot) {
    var data = JSON.parse(snapshot);

    clearCanvas();

    state.nodes = data.nodes || [];
    state.connections = data.connections || [];
    state.nextId = data.nextId || 1;

    state.nodes.forEach(function (node) {
      renderNode(node);
    });

    redrawConnections();
    selectNode(null);
    clearMultiSelection();
    state.dirty = true;
    updateUndoRedoButtons();
  }

  function undo() {
    if (undoStack.length === 0) return;
    // Save current state to redo before restoring.
    redoStack.push(getStateSnapshot());
    var snapshot = undoStack.pop();
    restoreSnapshot(snapshot);
  }

  function redo() {
    if (redoStack.length === 0) return;
    // Save current state to undo before restoring.
    undoStack.push(getStateSnapshot());
    var snapshot = redoStack.pop();
    restoreSnapshot(snapshot);
  }

  function updateUndoRedoButtons() {
    if (btnUndo) btnUndo.disabled = undoStack.length === 0;
    if (btnRedo) btnRedo.disabled = redoStack.length === 0;
  }

  function saveCanvas(confirmEmpty) {
    if (!state.funnelId) {
      return;
    }

    var data = {
      nodes: state.nodes,
      connections: state.connections,
      nextId: state.nextId,
      viewport: { zoom: zoom, panX: panX, panY: panY },
    };

    var jsonStr = JSON.stringify(data);

    btnSave.disabled = true;
    showTopbarLoader();

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_funnel_builder_save');
    formData.append('pn_cm_funnel_id', state.funnelId);
    formData.append('canvas_data', jsonStr);
    if (confirmEmpty) {
      formData.append('confirm_empty', '1');
    }

    fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData,
    })
      .then(function (r) {
        return r.text();
      })
      .then(function (rawText) {
        var res;
        try {
          res = JSON.parse(rawText);
        } catch (e) {
          btnSave.disabled = false;
          hideTopbarLoader();
          pn_customers_manager_get_main_message(i18n.saveError);
          return;
        }
        btnSave.disabled = false;
        hideTopbarLoader();
        if (res.error_key === 'empty_canvas_guard') {
          // The server refused to wipe a configured funnel with an
          // empty canvas: only resend after explicit confirmation.
          if (confirm(i18n.emptyCanvasConfirm || res.error_content)) {
            saveCanvas(true);
          }
        } else if (res.error_key) {
          pn_customers_manager_get_main_message(res.error_content || i18n.saveError);
        } else {
          state.dirty = false;
          pn_customers_manager_get_main_message(i18n.saved);
        }
      })
      .catch(function (err) {
        btnSave.disabled = false;
        hideTopbarLoader();
        pn_customers_manager_get_main_message(i18n.saveError);
      });
  }


  /* ======== Canvas backups (automatic snapshots) ======== */
  var SNAPSHOTS_POPUP_ID = 'pn-cm-fb-snapshots-popup';

  function snapshotsRequest(type, extra, onDone, onError) {
    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', type);
    formData.append('pn_cm_funnel_id', state.funnelId);
    if (extra) {
      for (var key in extra) {
        if (extra.hasOwnProperty(key)) formData.append(key, extra[key]);
      }
    }
    fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
      .then(function (r) { return r.text(); })
      .then(function (rawText) {
        var res;
        try { res = JSON.parse(rawText); } catch (e) { onError(); return; }
        if (res.error_key) { onError(res); return; }
        onDone(res);
      })
      .catch(function () { onError(); });
  }

  function openSnapshotsPopup() {
    if (!state.funnelId) {
      pn_customers_manager_get_main_message(i18n.noFunnel);
      return;
    }
    if (typeof window.pn_customers_manager_Popups === 'undefined') return;
    window.pn_customers_manager_Popups.open(SNAPSHOTS_POPUP_ID);

    var body = document.getElementById('pn-cm-fb-snapshots-body');
    if (!body) return;
    body.innerHTML = '<div class="pn-customers-manager-loader-circle-wrapper"><div class="pn-customers-manager-text-align-center"><div class="pn-customers-manager-loader-circle"><div></div><div></div><div></div><div></div></div></div></div>';

    snapshotsRequest('pn_cm_funnel_snapshots_list', null, function (res) {
      var snapshots = res.snapshots || [];
      if (!snapshots.length) {
        body.innerHTML = '<p>' + escapeHtml(i18n.snapshotsNone) + '</p>';
        return;
      }
      var html = '';
      snapshots.forEach(function (snapshot) {
        html += '<div class="pn-cm-flex-between pn-customers-manager-mb-10">'
          + '<span>' + escapeHtml(snapshot.date || '')
          + ' &middot; ' + escapeHtml(String(snapshot.node_count || 0)) + ' ' + escapeHtml(i18n.snapshotNodes)
          + (snapshot.user_name ? ' &middot; ' + escapeHtml(i18n.snapshotBy) + ' ' + escapeHtml(snapshot.user_name) : '')
          + '</span>'
          + '<button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-mini pn-cm-fb-snapshot-restore" data-snapshot-id="' + escapeHtml(snapshot.id) + '">'
          + escapeHtml(i18n.snapshotRestore) + '</button>'
          + '</div>';
      });
      body.innerHTML = html;
      var restoreBtns = body.querySelectorAll('.pn-cm-fb-snapshot-restore');
      restoreBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
          restoreSnapshot(btn.getAttribute('data-snapshot-id'), btn);
        });
      });
    }, function () {
      body.innerHTML = '<p>' + escapeHtml(i18n.snapshotsError) + '</p>';
    });
  }

  function restoreSnapshot(snapshotId, btn) {
    if (!snapshotId) return;
    if (!confirm(i18n.snapshotConfirm)) return;
    if (btn) btn.disabled = true;
    snapshotsRequest('pn_cm_funnel_snapshot_restore', { snapshot_id: snapshotId }, function () {
      pn_customers_manager_get_main_message(i18n.snapshotRestored);
      // Reload so the canvas, properties panel and undo stack all
      // reflect the restored configuration exactly as stored.
      window.location.reload();
    }, function (res) {
      if (btn) btn.disabled = false;
      pn_customers_manager_get_main_message((res && res.error_content) || i18n.snapshotRestoreErr, 'error');
    });
  }

  /* ======== Node CRUD ======== */
  function addNode(nodeData) {
    pushUndoState();
    if (!nodeData.id) {
      nodeData.id = 'node_' + state.nextId++;
    }
    if (!nodeData.config) {
      nodeData.config = {};
    }

    state.nodes.push(nodeData);
    renderNode(nodeData);
    state.dirty = true;
  }

  function renderNode(node) {
    var el = document.createElement('div');
    el.className = 'pn-cm-fb-node';
    el.setAttribute('data-node-id', node.id);

    if (node.type === 'market') el.classList.add('pn-cm-fb-node-market');
    if (node.type === 'conversion') el.classList.add('pn-cm-fb-node-conversion');

    var icon = ICONS[node.subtype] || ICONS[node.type] || 'circle';
    var typeLabel = TYPE_LABELS[node.type] || node.type;

    var missing = getWessingApis(node.subtype);
    var warningHtml = '';
    if (missing.length) {
      warningHtml = '<span class="material-icons-outlined pn-cm-fb-node-warning" title="' +
        escapeHtml(i18n.apiNotConfigured) + '">warning</span>';
    }

    el.innerHTML =
      warningHtml +
      '<span class="material-icons-outlined pn-cm-fb-node-icon">' + icon + '</span>' +
      '<span class="pn-cm-fb-node-label">' + escapeHtml(node.label) + '</span>' +
      '<span class="pn-cm-fb-node-type">' + escapeHtml(typeLabel) + '</span>' +
      '<div class="pn-cm-fb-port pn-cm-fb-port-in" data-port="in"></div>' +
      '<div class="pn-cm-fb-port pn-cm-fb-port-out" data-port="out"></div>';

    el.style.left = node.x + 'px';
    el.style.top = node.y + 'px';

    // Drag to move
    setupNodeDrag(el, node);

    // Click to select
    el.addEventListener('mousedown', function (e) {
      if (e.target.classList.contains('pn-cm-fb-port')) return;
      if (multiSelectMoof) {
        // Toggle node in/out of multi-selection
        if (selectedNodes[node.id]) {
          delete selectedNodes[node.id];
          selectedNodesCount--;
          el.classList.remove('pn-cm-fb-node-multi-selected');
        } else {
          selectedNodes[node.id] = true;
          selectedNodesCount++;
          el.classList.add('pn-cm-fb-node-multi-selected');
        }
        return;
      }
      selectNode(node.id);
    });

    // Port drag for connections
    setupPortDrag(el, node);

    // Tooltip on hover (show notes)
    el.addEventListener('mouseenter', function () {
      var notes = node.config && node.config.notes ? node.config.notes : '';
      if (!notes) return;
      var existingTip = document.getElementById('pn-cm-fb-node-tooltip');
      if (existingTip) existingTip.remove();
      var tip = document.createElement('div');
      tip.id = 'pn-cm-fb-node-tooltip';
      tip.className = 'pn-cm-fb-node-tooltip';
      tip.textContent = notes.length > 200 ? notes.substring(0, 200) + '...' : notes;
      // Position above the node center
      var nodeW = el.offsetWidth || 120;
      tip.style.left = (node.x + nodeW / 2) + 'px';
      tip.style.top = (node.y - 8) + 'px';
      zoomLayer.appendChild(tip);
    });
    el.addEventListener('mouseleave', function () {
      var tip = document.getElementById('pn-cm-fb-node-tooltip');
      if (tip) tip.remove();
    });

    canvas.appendChild(el);
  }

  function clearMultiSelection() {
    selectedNodes = {};
    selectedNodesCount = 0;
    var els = canvas.querySelectorAll('.pn-cm-fb-node-multi-selected');
    for (var i = 0; i < els.length; i++) {
      els[i].classList.remove('pn-cm-fb-node-multi-selected');
    }
  }

  function deleteSelectedNode() {
    // Multi-delete: if in multi-select mode with selected nodes
    if (multiSelectMoof && selectedNodesCount > 0) {
      var idsToDelete = {};
      for (var sid in selectedNodes) {
        if (selectedNodes.hasOwnProperty(sid)) idsToDelete[sid] = true;
      }

      // System nodes (Market / Conversion) can never be deleted.
      var skippedSystem = false;
      for (var sysId in idsToDelete) {
        if (idsToDelete.hasOwnProperty(sysId) && isSystemNode(findNode(sysId))) {
          delete idsToDelete[sysId];
          skippedSystem = true;
        }
      }
      var deleteCount = Object.keys(idsToDelete).length;
      if (!deleteCount) {
        alert(i18n.systemNodeProtected);
        return;
      }
      if (skippedSystem) {
        alert(i18n.systemNodeProtected);
      }

      var msg = (i18n.confirmDeleteMulti).replace('%d', deleteCount);
      if (!confirm(msg)) return;

      pushUndoState();

      // Remove connections involving any deleted node
      state.connections = state.connections.filter(function (c) {
        return !idsToDelete[c.from] && !idsToDelete[c.to];
      });

      // Remove from state
      state.nodes = state.nodes.filter(function (n) { return !idsToDelete[n.id]; });

      // Remove DOM elements
      for (var oflId in idsToDelete) {
        if (!idsToDelete.hasOwnProperty(oflId)) continue;
        var oflEl = canvas.querySelector('[data-node-id="' + oflId + '"]');
        if (oflEl) oflEl.remove();
      }

      clearMultiSelection();
      selectNode(null);
      redrawConnections();
      state.dirty = true;
      return;
    }

    // Single delete
    if (!state.selectedNode) return;

    var nodeId = state.selectedNode;

    // System nodes (Market / Conversion) can never be deleted.
    if (isSystemNode(findNode(nodeId))) {
      alert(i18n.systemNodeProtected);
      return;
    }

    if (!confirm(i18n.confirmDelete)) return;

    pushUndoState();

    // Remove connections involving this node
    state.connections = state.connections.filter(function (c) {
      return c.from !== nodeId && c.to !== nodeId;
    });

    // Remove from state
    state.nodes = state.nodes.filter(function (n) { return n.id !== nodeId; });

    // Remove DOM
    var el = canvas.querySelector('[data-node-id="' + nodeId + '"]');
    if (el) el.remove();

    selectNode(null);
    redrawConnections();
    state.dirty = true;
  }

  /* ======== Grid snapping ======== */
  var GRID_SIZE = 24; // matches CSS background-size

  function snapToGrid(val) {
    return Math.round(val / GRID_SIZE) * GRID_SIZE;
  }

  /* ======== Node dragging ======== */
  function setupNodeDrag(el, node) {
    var startX, startY, origX, origY, dragging = false;

    el.addEventListener('mousedown', function (e) {
      if (e.target.classList.contains('pn-cm-fb-port')) return;
      if (e.button !== 0) return;

      pushUndoState();
      dragging = true;
      startX = e.clientX;
      startY = e.clientY;
      origX = node.x;
      origY = node.y;

      // If this node is in multi-selection, record original positions of all selected nodes
      var multiDrag = multiSelectMoof && selectedNodes[node.id];
      var origPositions = {};
      if (multiDrag) {
        state.nodes.forEach(function (n) {
          if (selectedNodes[n.id]) {
            origPositions[n.id] = { x: n.x, y: n.y };
          }
        });
      }

      e.preventDefault();

      function onMove(ev) {
        if (!dragging) return;
        var dx = (ev.clientX - startX) / zoom;
        var dy = (ev.clientY - startY) / zoom;

        if (multiDrag) {
          // Move all selected nodes by the same delta
          state.nodes.forEach(function (n) {
            if (!origPositions[n.id]) return;
            n.x = Math.max(0, snapToGrid(origPositions[n.id].x + dx));
            n.y = Math.max(0, snapToGrid(origPositions[n.id].y + dy));
            var nodeEl = canvas.querySelector('[data-node-id="' + n.id + '"]');
            if (nodeEl) {
              nodeEl.style.left = n.x + 'px';
              nodeEl.style.top = n.y + 'px';
            }
          });
        } else {
          node.x = Math.max(0, snapToGrid(origX + dx));
          node.y = Math.max(0, snapToGrid(origY + dy));
          el.style.left = node.x + 'px';
          el.style.top = node.y + 'px';
        }
        redrawConnections();
        state.dirty = true;
      }

      function onUp() {
        dragging = false;
        document.removeEventListener('mousemove', onMove);
        document.removeEventListener('mouseup', onUp);
      }

      document.addEventListener('mousemove', onMove);
      document.addEventListener('mouseup', onUp);
    });
  }

  /* ======== Port dragging (connections) ======== */
  var tempLine = null;
  var connectingFrom = null;

  function setupPortDrag(el, node) {
    var ports = el.querySelectorAll('.pn-cm-fb-port');
    ports.forEach(function (port) {
      port.addEventListener('mousedown', function (e) {
        e.stopPropagation();
        e.preventDefault();

        var portType = port.getAttribute('data-port');
        if (portType !== 'out') return; // Only connect from output

        connectingFrom = node.id;

        var ns = 'http://www.w3.org/2000/svg';
        tempLine = document.createElementNS(ns, 'path');
        tempLine.setAttribute('class', 'pn-cm-fb-arrow-temp');
        svg.appendChild(tempLine);

        var startPos = getPortCenter(el, 'out');

        function onMove(ev) {
          var pos = screenToCanvas(ev.clientX, ev.clientY);
          var d = buildCurvePath(startPos.x, startPos.y, pos.x, pos.y);
          tempLine.setAttribute('d', d);
        }

        function onUp(ev) {
          document.removeEventListener('mousemove', onMove);
          document.removeEventListener('mouseup', onUp);

          if (tempLine) {
            tempLine.remove();
            tempLine = null;
          }

          // Find target node
          var targetEl = document.elementFromPoint(ev.clientX, ev.clientY);
          if (targetEl) {
            var nodeEl = targetEl.closest('.pn-cm-fb-node');
            if (nodeEl) {
              var targetId = nodeEl.getAttribute('data-node-id');
              if (targetId && targetId !== connectingFrom) {
                // Check if connection already exists
                var exists = state.connections.some(function (c) {
                  return c.from === connectingFrom && c.to === targetId;
                });
                if (!exists) {
                  pushUndoState();
                  state.connections.push({ from: connectingFrom, to: targetId });
                  redrawConnections();
                  state.dirty = true;
                }
              }
            }
          }

          connectingFrom = null;
        }

        document.addEventListener('mousemove', onMove);
        document.addEventListener('mouseup', onUp);
      });
    });
  }

  /* ======== Connection rendering ======== */
  function redrawConnections() {
    // Remove existing arrows
    var existing = svg.querySelectorAll('.pn-cm-fb-arrow');
    existing.forEach(function (el) { el.remove(); });

    state.connections.forEach(function (conn) {
      var fromEl = canvas.querySelector('[data-node-id="' + conn.from + '"]');
      var toEl = canvas.querySelector('[data-node-id="' + conn.to + '"]');
      if (!fromEl || !toEl) return;

      var start = getPortCenter(fromEl, 'out');
      var end = getPortCenter(toEl, 'in');

      var ns = 'http://www.w3.org/2000/svg';
      var path = document.createElementNS(ns, 'path');
      path.setAttribute('class', 'pn-cm-fb-arrow');
      path.setAttribute('d', buildCurvePath(start.x, start.y, end.x, end.y));
      path.setAttribute('data-from', conn.from);
      path.setAttribute('data-to', conn.to);
      svg.appendChild(path);
    });
  }

  function getPortCenter(nodeEl, portType) {
    var port = nodeEl.querySelector('.pn-cm-fb-port-' + portType);
    if (!port) return { x: 0, y: 0 };

    var layerRect = zoomLayer.getBoundingClientRect();
    var portRect = port.getBoundingClientRect();

    return {
      x: (portRect.left + portRect.width / 2 - layerRect.left) / zoom,
      y: (portRect.top + portRect.height / 2 - layerRect.top) / zoom,
    };
  }

  function buildCurvePath(x1, y1, x2, y2) {
    var dx = Math.abs(x2 - x1) * 0.5;
    var cp1x = x1 + dx;
    var cp2x = x2 - dx;
    return 'M' + x1 + ',' + y1 + ' C' + cp1x + ',' + y1 + ' ' + cp2x + ',' + y2 + ' ' + x2 + ',' + y2;
  }

  /* ======== Node search / filter ======== */
  function filterNodes() {
    var query = (searchInput.value || '').toLowerCase().trim();
    var filteredIds = {};

    state.nodes.forEach(function (node) {
      var nodeEl = canvas.querySelector('[data-node-id="' + node.id + '"]');
      if (!nodeEl) return;

      if (!query) {
        nodeEl.classList.remove('pn-cm-fb-node-filtered');
        return;
      }

      var label = (node.label || '').toLowerCase();
      var subtype = (node.subtype || '').toLowerCase();
      var typeLabel = (TYPE_LABELS[node.type] || node.type || '').toLowerCase();
      var matches = label.indexOf(query) !== -1
                 || subtype.indexOf(query) !== -1
                 || typeLabel.indexOf(query) !== -1;

      if (matches) {
        nodeEl.classList.remove('pn-cm-fb-node-filtered');
      } else {
        nodeEl.classList.add('pn-cm-fb-node-filtered');
        filteredIds[node.id] = true;
      }
    });

    // Dim connections to/from filtered nodes
    var arrows = svg.querySelectorAll('.pn-cm-fb-arrow');
    arrows.forEach(function (arrow) {
      var from = arrow.getAttribute('data-from');
      var to = arrow.getAttribute('data-to');
      if (!query) {
        arrow.classList.remove('pn-cm-fb-connection-filtered');
      } else if (filteredIds[from] || filteredIds[to]) {
        arrow.classList.add('pn-cm-fb-connection-filtered');
      } else {
        arrow.classList.remove('pn-cm-fb-connection-filtered');
      }
    });
  }

  /* ======== SVG click (delete connection) ======== */
  function onSvgClick(e) {
    var path = e.target.closest('.pn-cm-fb-arrow');
    if (!path) return;

    var from = path.getAttribute('data-from');
    var to = path.getAttribute('data-to');

    pushUndoState();
    state.connections = state.connections.filter(function (c) {
      return !(c.from === from && c.to === to);
    });

    path.remove();
    state.dirty = true;
  }

  /* ======== Drop from sidebar ======== */
  function onCanvasDragOver(e) {
    e.preventDefault();
    canvasWrap.classList.add('pn-cm-fb-drag-over');
  }

  function onCanvasDragLeave() {
    canvasWrap.classList.remove('pn-cm-fb-drag-over');
  }

  function onCanvasDrop(e) {
    e.preventDefault();
    canvasWrap.classList.remove('pn-cm-fb-drag-over');

    if (!state.funnelId) {
      pn_customers_manager_get_main_message(i18n.noFunnel);
      return;
    }

    // Remove empty canvas message if present
    var emptyMsg = canvasWrap.querySelector('.pn-cm-fb-canvas-empty');
    if (emptyMsg) emptyMsg.remove();

    var type = e.dataTransfer.getData('text/pn-cm-fb-type');
    var subtype = e.dataTransfer.getData('text/pn-cm-fb-subtype');
    var label = e.dataTransfer.getData('text/pn-cm-fb-label');

    if (!type) return;

    var pos = screenToCanvas(e.clientX, e.clientY);
    var x = pos.x - 55; // center offset
    var y = pos.y - 30;

    addNode({
      type: type,
      subtype: subtype,
      label: label,
      x: Math.max(0, snapToGrid(x)),
      y: Math.max(0, snapToGrid(y)),
      config: {},
    });
  }

  /* ======== Sidebar drag start ======== */
  document.addEventListener('dragstart', function (e) {
    var el = e.target.closest('.pn-cm-fb-element');
    if (!el) return;

    e.dataTransfer.setData('text/pn-cm-fb-type', el.getAttribute('data-type'));
    e.dataTransfer.setData('text/pn-cm-fb-subtype', el.getAttribute('data-subtype'));
    e.dataTransfer.setData('text/pn-cm-fb-label', el.querySelector('span:last-child').textContent.trim());
    e.dataTransfer.effectAllowed = 'copy';
  });

  /* ======== Node selection & properties ======== */
  function selectNode(nodeId) {
    // Reset label undo tracking on node switch.
    propChangeUndoPushed = false;

    // Deselect previous
    var prev = canvas.querySelector('.pn-cm-fb-node-selected');
    if (prev) prev.classList.remove('pn-cm-fb-node-selected');

    state.selectedNode = nodeId;

    if (!nodeId) {
      if (btnDeleteNode) {
        btnDeleteNode.disabled = false;
        btnDeleteNode.title = '';
      }
      showPropsEmpty();
      return;
    }

    var nodeEl = canvas.querySelector('[data-node-id="' + nodeId + '"]');
    if (nodeEl) nodeEl.classList.add('pn-cm-fb-node-selected');

    var node = findNode(nodeId);
    if (!node) {
      showPropsEmpty();
      return;
    }

    // Show props panel
    propsEmpty.style.display = 'none';
    propsPanel.style.display = 'block';

    // System nodes (Market / Conversion) cannot be deleted: the
    // Delete button stays disabled while one of them is selected.
    if (btnDeleteNode) {
      var isSystem = isSystemNode(node);
      btnDeleteNode.disabled = isSystem;
      btnDeleteNode.title = isSystem
        ? (i18n.systemNodeProtected)
        : '';
    }

    // Dynamic heading: "Properties - Node Label"
    if (propsHeading) {
      propsHeading.textContent = (i18n.properties) + ' - ' + (node.label || node.subtype || '');
    }

    propLabel.value = node.label || '';

    // Show/hide WhatsApp chat button, stats button, dashboard button
    var isWaNode = node.subtype === 'whatsapp' || node.subtype === 'whatsapp_ai';
    if (waChatBtnWrap) {
      waChatBtnWrap.style.display = isWaNode ? '' : 'none';
    }
    if (waStatsBtnWrap) {
      waStatsBtnWrap.style.display = isWaNode ? '' : 'none';
    }
    if (waDashboardBtnWrap) {
      waDashboardBtnWrap.style.display = isWaNode ? '' : 'none';
    }

    // Show/hide Instagram chat button, stats button, dashboard button
    var isIgNode = node.subtype === 'instagram_ai';
    if (igChatBtnWrap) {
      igChatBtnWrap.style.display = isIgNode ? '' : 'none';
    }
    if (igStatsBtnWrap) {
      igStatsBtnWrap.style.display = isIgNode ? '' : 'none';
    }
    if (igDashboardBtnWrap) {
      igDashboardBtnWrap.style.display = isIgNode ? '' : 'none';
    }

    // Show/hide shortcode quick-copy
    var isShortcodeNode = node.subtype === 'button' || node.subtype === 'form' || node.subtype === 'chatbot' || node.subtype === 'whatsapp';
    if (propsShortcodeWrap) {
      propsShortcodeWrap.style.display = isShortcodeNode ? 'block' : 'none';
      if (isShortcodeNode) updatePropsShortcode(node);
    }

    // Show/hide webhook URL quick-copy
    var webhookUrls = cfg.webhookUrls || {};
    var isWebhookNode = node.subtype === 'ghl_new_contact' || node.subtype === 'zoho_new_contact';
    if (propsWebhookWrap) {
      propsWebhookWrap.style.display = isWebhookNode ? 'block' : 'none';
      if (isWebhookNode) {
        var webhookKey = node.subtype === 'ghl_new_contact' ? 'ghl' : 'zoho';
        var webhookUrl = webhookUrls[webhookKey] || '';
        if (propsWebhookUrlInput) propsWebhookUrlInput.value = webhookUrl;
        if (propsWebhookCopy) propsWebhookCopy.setAttribute('data-pn-customers-manager-copy-text', webhookUrl);
      }
    }

    // Show/hide form submissions button
    if (formSubmissionsBtnWrap) {
      formSubmissionsBtnWrap.style.display = node.subtype === 'form' ? '' : 'none';
    }

    // Show/hide Chatbot buttons (conversations, stats, dashboard)
    var isChatbotNode = node.subtype === 'chatbot';
    if (cbChatBtnWrap) cbChatBtnWrap.style.display = isChatbotNode ? '' : 'none';
    if (cbStatsBtnWrap) cbStatsBtnWrap.style.display = isChatbotNode ? '' : 'none';
    if (cbDashboardBtnWrap) cbDashboardBtnWrap.style.display = isChatbotNode ? '' : 'none';
    if (isChatbotNode && cbDashboardBtn) {
      var dashUrls = cfg.dashboardUrls || {};
      cbDashboardBtn.href = (dashUrls.chatbot || '') + '&funnel_id=' + cfg.funnelId + '&node_id=' + node.id;
    }

    // Show/hide API warning banner in properties panel
    var existingBanner = document.getElementById('pn-cm-fb-api-banner');
    if (existingBanner) existingBanner.remove();

    var missing = getWessingApis(node.subtype);
    if (missing.length) {
      var bannerDiv = document.createElement('div');
      bannerDiv.id = 'pn-cm-fb-api-banner';
      bannerDiv.className = 'pn-cm-fb-api-banner';

      var bannerHtml = '<span class="material-icons-outlined pn-cm-fb-api-banner-icon">warning</span>' +
        '<span class="pn-cm-fb-api-banner-text">' + escapeHtml(i18n.apiNotConfigured) + '</span>';

      for (var m = 0; m < missing.length; m++) {
        bannerHtml += '<a href="' + escapeHtml(missing[m].link) + '" class="pn-cm-fb-api-banner-btn" target="_blank">' +
          ' ' +
          escapeHtml((i18n.configureApi) + ' ' + missing[m].label) +
          '</a>';
      }

      bannerDiv.innerHTML = bannerHtml;
      propsPanel.insertBefore(bannerDiv, propsPanel.firstChild);
    }
  }

  function showPropsEmpty() {
    propsPanel.style.display = 'none';
    propsEmpty.style.display = 'flex';
  }

  var propChangeUndoPushed = false;
  function onPropChange() {
    if (!state.selectedNode) return;
    var node = findNode(state.selectedNode);
    if (!node) return;

    // Push undo only once per editing session (reset on blur or node switch).
    if (!propChangeUndoPushed) {
      pushUndoState();
      propChangeUndoPushed = true;
    }

    node.label = propLabel.value;

    // Update label in DOM
    var nodeEl = canvas.querySelector('[data-node-id="' + node.id + '"]');
    if (nodeEl) {
      var labelEl = nodeEl.querySelector('.pn-cm-fb-node-label');
      if (labelEl) labelEl.textContent = node.label;
    }

    // Update heading
    if (propsHeading) {
      propsHeading.textContent = (i18n.properties) + ' - ' + (node.label || node.subtype || '');
    }

    state.dirty = true;
  }

  /* ======== Helpers ======== */
  function findNode(id) {
    for (var i = 0; i < state.nodes.length; i++) {
      if (state.nodes[i].id === id) return state.nodes[i];
    }
    return null;
  }

  function escapeHtml(str) {
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(str || ''));
    return div.innerHTML;
  }


  /**
   * Safe Markdown subset for chatbot message content (call with the
   * RAW text): the text is HTML escaped FIRST (quotes neutralised
   * too), and only then are **bold**, *italic*, _italic_, ~~strike~~,
   * `code`, [label](https://...) links and lists converted. Raw HTML
   * from a message can never reach the DOM.
   * pn-cm-chatbot-subs-count-fix-20261221
   */
  function mdInlineChat(text) {
    var codes = [];
    text = text.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    text = text.replace(/`([^`\n]+)`/g, function (m, c) { codes.push(c); return '\u0001' + (codes.length - 1) + '\u0002'; });
    text = text.replace(/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
    text = text.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>');
    text = text.replace(/~~([^~\n]+)~~/g, '<del>$1</del>');
    text = text.replace(/(^|[^*\w])\*([^*\n]+)\*/g, '$1<em>$2</em>');
    text = text.replace(/(^|[^_\w])_([^_\n]+)_/g, '$1<em>$2</em>');
    text = text.replace(/\u0001(\d+)\u0002/g, function (m, i) { return '<code>' + codes[parseInt(i, 10)] + '</code>'; });
    return text;
  }

  function formatChatbotText(raw) {
    var lines = escapeHtml(raw == null ? '' : String(raw)).split('\n');
    var html = '', listType = null;
    function closeList() { if (listType) { html += listType === 'ul' ? '</ul>' : '</ol>'; listType = null; } }
    for (var i = 0; i < lines.length; i++) {
      var mUl = lines[i].match(/^\s*[-*\u2022]\s+(.*)$/);
      var mOl = lines[i].match(/^\s*\d{1,3}[.)]\s+(.*)$/);
      if (mUl || mOl) {
        var type = mUl ? 'ul' : 'ol';
        if (listType !== type) { closeList(); html += type === 'ul' ? '<ul style="margin:4px 0;padding-left:18px;">' : '<ol style="margin:4px 0;padding-left:18px;">'; listType = type; }
        html += '<li>' + mdInlineChat(mUl ? mUl[1] : mOl[1]) + '</li>';
      } else {
        closeList();
        html += mdInlineChat(lines[i]) + '<br>';
      }
    }
    closeList();
    return html.replace(/(<br>)+$/, '');
  }

  /**
   * Convert WhatsApp-style formatting to HTML (call AFTER escapeHtml).
   * *bold* → <strong>, _italic_ → <em>, URLs → clickable links.
   */
  function formatWhatsAppText(text) {
    // URLs → clickable links
    text = text.replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener" style="color:#039be5">$1</a>');
    // *bold* → <strong> (non-greedy, single line)
    text = text.replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>');
    // _italic_ → <em> (non-greedy, single line)
    text = text.replace(/\b_([^_\n]+)_\b/g, '<em>$1</em>');
    return text;
  }

  /**
   * Returns an array of missing API keys for a given node subtype.
   * Each entry: { key: 'whatsapp'|'openai', label: string, link: string }
   */
  function getWessingApis(subtype) {
    var required = API_REQUIREMENTS[subtype];
    if (!required) return [];

    var labels = { whatsapp: 'WhatsApp', openai: 'OpenAI', instagram: 'Instagram', ghl: 'GHL', zoho: 'Zoho' };
    var missing = [];

    for (var i = 0; i < required.length; i++) {
      var key = required[i];
      if (!apiStatus[key]) {
        missing.push({ key: key, label: labels[key] || key, link: apiLinks[key] || '' });
      }
    }

    return missing;
  }

  /* ======== Standard loader HTML ======== */
  var LOADER_HTML = '<div class="pn-customers-manager-loader-circle-wrapper"><div class="pn-customers-manager-text-align-center"><div class="pn-customers-manager-loader-circle"><div></div><div></div><div></div><div></div></div></div></div>';

  /* ======== WhatsApp Chat Popup (reuses dashboard HTML from server) ======== */
  var WA_POPUP_ID = 'pn-cm-fb-wa-popup';
  var popup, popupBody, popupTitle, popupBack, popupClose;
  var waDashboardLoaofd = false;

  // Filter state (mirrors the standalone WhatsApp AI page).
  var waCurrentStatus  = '';
  var waCurrentOrderby = 'updated_at';
  var waCurrentOrder   = 'DESC';
  var waCurrentPage    = 1;
  var waCurrentPerPage = 20;
  var waSearchTimer    = null;

  function bindPopupEvents() {
    popup      = document.getElementById(WA_POPUP_ID);
    popupBody  = document.getElementById('pn-cm-fb-wa-popup-body');
    popupTitle = document.getElementById('pn-cm-fb-wa-popup-title');
    popupBack  = document.getElementById('pn-cm-fb-wa-popup-back');
    popupClose = document.getElementById('pn-cm-fb-wa-popup-close');

    if (!popup) return;

    if (waChatBtn) waChatBtn.addEventListener('click', waOpenPopup);
    popupClose.addEventListener('click', function () { window.pn_customers_manager_Popups.close(); });
    popupBack.addEventListener('click', function () { waShowListView(); });
  }

  function waOpenPopup() {
    waCurrentStatus  = '';
    waCurrentOrderby = 'updated_at';
    waCurrentOrder   = 'DESC';
    waCurrentPage    = 1;
    waCurrentPerPage = 20;

    window.pn_customers_manager_Popups.open(WA_POPUP_ID);
    popupBack.style.display = 'none';
    popupTitle.textContent = i18n.conversations;

    if (waDashboardLoaofd) {
      // Dashboard shell already loaded - just refresh conversations.
      waShowListView();
      waLoadConversations();
      return;
    }

    popupBody.innerHTML = LOADER_HTML;

    // Load the dashboard shell (toolbar + tabs + containers) from server.
    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_wa_dashboard_html');

    fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.error_key) {
          popupBody.innerHTML = '<div class="pn-cm-wa-empty"><p>' + escapeHtml(res.error_content || i18n.loadError) + '</p></div>';
          return;
        }
        popupBody.innerHTML = res.html || '';
        waDashboardLoaofd = true;
        waBindDashboardEvents();
        waLoadConversations();
      })
      .catch(function () {
        popupBody.innerHTML = '<div class="pn-cm-wa-empty"><p>' + escapeHtml(i18n.loadError) + '</p></div>';
      });
  }

  /** Show the list view (toolbar + content), hide conversation detail overlay. */
  function waShowListView() {
    popupBack.style.display = 'none';
    popupTitle.textContent = i18n.conversations;

    var topbar = popupBody.querySelector('.pn-cm-wa-topbar');
    var tabs   = popupBody.querySelector('.pn-cm-wa-status-tabs');
    var pag    = popupBody.querySelector('#pn-cm-wa-pagination');
    if (topbar) topbar.style.display = '';
    if (tabs) tabs.style.display = '';
    if (pag) pag.style.display = '';

    // Close the inner conversation detail overlay/popup if open.
    var convOverlay = popupBody.querySelector('#pn-cm-wa-conv-overlay');
    var convPopup   = popupBody.querySelector('#pn-cm-wa-conv-popup');
    if (convOverlay) convOverlay.style.display = 'none';
    if (convPopup) convPopup.style.display = 'none';
  }

  /** Bind events on the dashboard shell (sort, filter, tabs, pagination, list clicks). */
  function waBindDashboardEvents() {
    // Sort toggle.
    var sortToggle = popupBody.querySelector('#pn-cm-wa-sort-toggle');
    var sortPanel  = popupBody.querySelector('#pn-cm-wa-sort-panel');
    if (sortToggle && sortPanel) {
      sortToggle.addEventListener('click', function () {
        sortPanel.style.display = sortPanel.style.display === 'none' ? 'block' : 'none';
        var filterPanel = popupBody.querySelector('#pn-cm-wa-filter-panel');
        if (filterPanel) filterPanel.style.display = 'none';
      });
    }

    // Filter toggle.
    var filterToggle = popupBody.querySelector('#pn-cm-wa-filter-toggle');
    var filterPanel  = popupBody.querySelector('#pn-cm-wa-filter-panel');
    if (filterToggle && filterPanel) {
      filterToggle.addEventListener('click', function () {
        filterPanel.style.display = filterPanel.style.display === 'none' ? 'block' : 'none';
        if (sortPanel) sortPanel.style.display = 'none';
      });
    }

    // Orderby select.
    var orderbySelect = popupBody.querySelector('#pn-cm-wa-orderby');
    if (orderbySelect) {
      orderbySelect.addEventListener('change', function () {
        waCurrentOrderby = this.value;
        waCurrentPage = 1;
        waLoadConversations();
      });
    }

    // Order toggle.
    var orderToggle = popupBody.querySelector('#pn-cm-wa-order-toggle');
    if (orderToggle) {
      orderToggle.addEventListener('click', function () {
        waCurrentOrder = waCurrentOrder === 'DESC' ? 'ASC' : 'DESC';
        var icon = orderToggle.querySelector('.material-icons-outlined');
        if (icon) icon.textContent = waCurrentOrder === 'ASC' ? 'arrow_upward' : 'arrow_downward';
        var label = orderToggle.querySelector('.pn-cm-wa-order-label');
        if (label) label.textContent = waCurrentOrder === 'ASC' ? (i18n.ascending) : (i18n.descending);
        waCurrentPage = 1;
        waLoadConversations();
      });
    }

    // Search with ofbounce.
    var searchInput = popupBody.querySelector('#pn-cm-wa-search');
    if (searchInput) {
      searchInput.addEventListener('input', function () {
        clearTimeout(waSearchTimer);
        waSearchTimer = setTimeout(function () {
          waCurrentPage = 1;
          waLoadConversations();
        }, 400);
      });
    }

    // Status filter (in filter panel).
    var statusFilter = popupBody.querySelector('#pn-cm-wa-status-filter');
    if (statusFilter) {
      statusFilter.addEventListener('change', function () {
        waCurrentStatus = this.value;
        // Sync status tabs.
        var allTabs = popupBody.querySelectorAll('.pn-cm-wa-status-tab');
        allTabs.forEach(function (t) { t.classList.toggle('active', (t.getAttribute('data-status') || '') === waCurrentStatus); });
        waCurrentPage = 1;
        waLoadConversations();
      });
    }

    // Per-page select.
    var ppSelect = popupBody.querySelector('#pn-cm-wa-per-page');
    if (ppSelect) {
      ppSelect.addEventListener('change', function () {
        waCurrentPerPage = parseInt(this.value, 10) || 20;
        waCurrentPage = 1;
        waLoadConversations();
      });
    }

    // Status tabs (delegated).
    var tabsContainer = popupBody.querySelector('.pn-cm-wa-status-tabs');
    if (tabsContainer) {
      tabsContainer.addEventListener('click', function (e) {
        var tab = e.target.closest('.pn-cm-wa-status-tab');
        if (!tab) return;
        waCurrentStatus = tab.getAttribute('data-status') || '';
        tabsContainer.querySelectorAll('.pn-cm-wa-status-tab').forEach(function (t) { t.classList.remove('active'); });
        tab.classList.add('active');
        // Sync the status filter dropdown.
        if (statusFilter) statusFilter.value = waCurrentStatus;
        waCurrentPage = 1;
        waLoadConversations();
      });
    }

    // Pagination (delegated on the container - handles dynamic content).
    var pagContainer = popupBody.querySelector('#pn-cm-wa-pagination');
    if (pagContainer) {
      pagContainer.addEventListener('click', function (e) {
        var btn = e.target.closest('.pn-cm-wa-page-btn');
        if (!btn) return;
        var p = parseInt(btn.getAttribute('data-page'), 10);
        if (p && p !== waCurrentPage) {
          waCurrentPage = p;
          waLoadConversations();
        }
      });
    }

    // Content area click delegation (view conversation + action buttons).
    var contentEl = popupBody.querySelector('#pn-cm-wa-content');
    if (contentEl) {
      contentEl.addEventListener('click', function (e) {
        // Handle action buttons inside the conversation detail popup first.
        var actionBtn = e.target.closest('.pn-cm-wa-action-btn');
        if (actionBtn) {
          e.preventDefault();
          var action = actionBtn.getAttribute('data-action');
          var cid    = actionBtn.getAttribute('data-conv-id');
          if (!action || !cid) return;
          if (action === 'delete' && !confirm(i18n.confirmDeleteConv)) return;
          if (action === 'reset' && !confirm(i18n.confirmReset)) return;
          doConvAction(action, parseInt(cid, 10), 'wa', function () { waLoadConversations(); });
          return;
        }

        // Handle view/contact links - open conversation detail inside the popup.
        var link = e.target.closest('a.pn-cm-wa-contact-cell, td > a.button-small');
        if (!link) return;
        var href = link.getAttribute('href') || '';
        var match = href.match(/[?&]view=(\d+)/);
        if (!match) return;
        e.preventDefault();
        waOpenConversationDetail(parseInt(match[1], 10));
      });

      // Handle delete links with onclick confirm.
      contentEl.addEventListener('click', function (e) {
        var deleteLink = e.target.closest('a.pn-cm-wa-btn-delete');
        if (!deleteLink) return;
        e.preventDefault();
        var href = deleteLink.getAttribute('href') || '';
        var convTutch = href.match(/conv_id=(\d+)/);
        if (!convTutch) return;
        if (!confirm(i18n.confirmDeleteConv)) return;
        doConvAction('delete', parseInt(convTutch[1], 10), 'wa', function () { waLoadConversations(); });
      });

      // Handle close/reopen links.
      contentEl.addEventListener('click', function (e) {
        var actionLink = e.target.closest('a.button-small:not(.pn-cm-wa-btn-delete)');
        if (!actionLink) return;
        var href = actionLink.getAttribute('href') || '';
        var convTutch = href.match(/conv_id=(\d+)/);
        var actionTutch = href.match(/action=(close|reopen)/);
        if (!convTutch || !actionTutch) return;
        // Only intercept close/reopen action links (not view links).
        if (href.indexOf('action=') === -1) return;
        e.preventDefault();
        doConvAction(actionTutch[1], parseInt(convTutch[1], 10), 'wa', function () { waLoadConversations(); });
      });
    }

    // Conversation detail popup - action buttons and close (delegated).
    var convPopupContent = popupBody.querySelector('#pn-cm-wa-conv-popup-content');
    if (convPopupContent) {
      convPopupContent.addEventListener('click', function (e) {
        // Close button.
        if (e.target.closest('.pn-cm-wa-popup-close')) {
          waCloseConversationDetail();
          return;
        }
        // Action buttons.
        var actionBtn = e.target.closest('.pn-cm-wa-action-btn');
        if (actionBtn) {
          var action = actionBtn.getAttribute('data-action');
          var cid    = actionBtn.getAttribute('data-conv-id');
          if (!action || !cid) return;
          if (action === 'delete' && !confirm(i18n.confirmDeleteConv)) return;
          if (action === 'reset' && !confirm(i18n.confirmReset)) return;
          doConvAction(action, parseInt(cid, 10), 'wa', function () {
            waCloseConversationDetail();
            waLoadConversations();
          });
        }
      });
    }

    // Close conversation detail on overlay click.
    var convOverlay = popupBody.querySelector('#pn-cm-wa-conv-overlay');
    if (convOverlay) {
      convOverlay.addEventListener('click', waCloseConversationDetail);
    }
  }

  /** Load conversations from server (same endpoint as the standalone page). */
  function waLoadConversations() {
    var contentEl = popupBody.querySelector('#pn-cm-wa-content');
    var pagEl     = popupBody.querySelector('#pn-cm-wa-pagination');
    if (!contentEl) return;

    contentEl.innerHTML = '<div class="pn-customers-manager-waiting pn-customers-manager-display-block"><div class="pn-customers-manager-loader-circle-waiting"><div></div><div></div><div></div><div></div></div></div>';

    var searchInput = popupBody.querySelector('#pn-cm-wa-search');
    var search = searchInput ? searchInput.value : '';

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_wa_load_conversations');
    formData.append('status', waCurrentStatus);
    formData.append('search', search);
    formData.append('orderby', waCurrentOrderby);
    formData.append('order', waCurrentOrder);
    formData.append('page', waCurrentPage);
    formData.append('per_page', waCurrentPerPage);

    fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.error_key) {
          contentEl.innerHTML = '<div class="pn-cm-wa-empty"><p>' + escapeHtml(i18n.loadError) + '</p></div>';
          if (pagEl) pagEl.innerHTML = '';
          return;
        }
        contentEl.innerHTML = res.html || '';
        if (pagEl) pagEl.innerHTML = res.pagination_html || '';
      })
      .catch(function () {
        contentEl.innerHTML = '<div class="pn-cm-wa-empty"><p>' + escapeHtml(i18n.loadError) + '</p></div>';
        if (pagEl) pagEl.innerHTML = '';
      });
  }

  /** Open conversation detail in the inner popup overlay. */
  function waOpenConversationDetail(convId) {
    var convOverlay = popupBody.querySelector('#pn-cm-wa-conv-overlay');
    var convPopup   = popupBody.querySelector('#pn-cm-wa-conv-popup');
    var convContent = popupBody.querySelector('#pn-cm-wa-conv-popup-content');
    if (!convOverlay || !convPopup || !convContent) return;

    convOverlay.style.display = 'block';
    convPopup.style.display   = 'block';
    // Move focus into the nested conversation dialog (focus trap of the
    // parent plugin popup keeps Tab inside the outer dialog).
    convPopup.setAttribute('tabindex', '-1');
    convPopup.focus();
    convContent.innerHTML     = LOADER_HTML;

    popupBack.style.display = 'inline-flex';

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_wa_conversation_detail_html');
    formData.append('conv_id', convId);

    fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.error_key) {
          convContent.innerHTML = '<div class="pn-cm-wa-empty"><p>' + escapeHtml(i18n.loadError) + '</p></div>';
          return;
        }
        convContent.innerHTML = res.html || '';
        // Scroll chat to bottom.
        var chat = convContent.querySelector('.pn-cm-wa-chat');
        if (chat) chat.scrollTop = chat.scrollHeight;
      })
      .catch(function () {
        convContent.innerHTML = '<div class="pn-cm-wa-empty"><p>' + escapeHtml(i18n.loadError) + '</p></div>';
      });
  }

  /** Close the inner conversation detail overlay. */
  function waCloseConversationDetail() {
    var convOverlay = popupBody.querySelector('#pn-cm-wa-conv-overlay');
    var convPopup   = popupBody.querySelector('#pn-cm-wa-conv-popup');
    if (convOverlay) convOverlay.style.display = 'none';
    if (convPopup) convPopup.style.display = 'none';
    popupBack.style.display = 'none';
  }

  /* ======== Shared conversation action helper ======== */
  function doConvAction(action, convId, platform, callback) {
    var ajaxType = platform === 'ig' ? 'pn_cm_ig_conversation_action' : 'pn_cm_wa_conversation_action';

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', ajaxType);
    formData.append('conv_id', convId);
    formData.append('conv_action', action);

    fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.error_key) {
          alert(res.error_content || i18n.loadError);
          return;
        }
        if (typeof callback === 'function') callback();
      })
      .catch(function () {
        alert(i18n.loadError);
      });
  }

  /* ======== Instagram Chat Popup ======== */
  var IG_POPUP_ID = 'pn-cm-fb-ig-popup';
  var igPopup, igPopupBody, igPopupTitle, igPopupBack, igPopupClose;
  var igPopupView = 'list';

  function bindIgPopupEvents() {
    igPopup      = document.getElementById(IG_POPUP_ID);
    igPopupBody  = document.getElementById('pn-cm-fb-ig-popup-body');
    igPopupTitle = document.getElementById('pn-cm-fb-ig-popup-title');
    igPopupBack  = document.getElementById('pn-cm-fb-ig-popup-back');
    igPopupClose = document.getElementById('pn-cm-fb-ig-popup-close');

    if (!igPopup) return;

    if (igChatBtn) {
      igChatBtn.addEventListener('click', openIgPopup);
    }
    igPopupClose.addEventListener('click', closeIgPopup);
    igPopupBack.addEventListener('click', function () {
      loadIgConversationsList();
    });
  }

  function openIgPopup() {
    window.pn_customers_manager_Popups.open(IG_POPUP_ID);
    loadIgConversationsList();
  }

  function closeIgPopup() {
    window.pn_customers_manager_Popups.close();
  }

  function loadIgConversationsList() {
    igPopupView = 'list';
    igPopupBack.style.display = 'none';
    igPopupTitle.textContent = i18n.igConversations;
    igPopupBody.innerHTML = LOADER_HTML;

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_ig_conversations_list');

    fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData,
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.conversations || res.conversations.length === 0) {
          igPopupBody.innerHTML =
            '<div class="pn-cm-fb-ig-popup-empty">' +
              '<span class="material-icons-outlined">photo_camera</span>' +
              '<p>' + escapeHtml(i18n.igNoConversations) + '</p>' +
            '</div>';
          return;
        }

        var html = '<div class="pn-cm-fb-ig-conv-list">';
        for (var c = 0; c < res.conversations.length; c++) {
          var conv = res.conversations[c];
          var name = conv.name || conv.ig_user;
          var statusClass = conv.status === 'active' ? 'pn-cm-fb-ig-status-active' : 'pn-cm-fb-ig-status-closed';
          var statusLabel = conv.status === 'active' ? (i18n.active) : (i18n.closed);

          html += '<div class="pn-cm-fb-ig-conv-item" data-conv-id="' + conv.id + '" data-status="' + escapeHtml(conv.status) + '">' +
            '<div class="pn-cm-fb-ig-conv-avatar"><span class="material-icons-outlined">person</span></div>' +
            '<div class="pn-cm-fb-ig-conv-info">' +
              '<div class="pn-cm-fb-ig-conv-name">' + escapeHtml(name) + '</div>' +
              '<div class="pn-cm-fb-ig-conv-last">' + escapeHtml(conv.last_msg) + '</div>' +
            '</div>' +
            '<div class="pn-cm-fb-ig-conv-meta-col">' +
              '<span class="pn-cm-fb-ig-conv-badge ' + statusClass + '">' + escapeHtml(statusLabel) + '</span>' +
              '<span class="pn-cm-fb-ig-conv-count">' + conv.msg_count + ' ' + escapeHtml(i18n.messages) + '</span>' +
            '</div>' +
            '<div class="pn-cm-fb-wa-conv-item-actions">' +
              (conv.status === 'active' ? '<button type="button" class="pn-cm-fb-conv-action-btn" data-action="close" data-conv-id="' + conv.id + '" data-platform="ig" title="' + escapeHtml(i18n.close) + '"><span class="material-icons-outlined">close</span></button>' : '') +
              '<button type="button" class="pn-cm-fb-conv-action-btn" data-action="reset" data-conv-id="' + conv.id + '" data-platform="ig" title="' + escapeHtml(i18n.reset) + '"><span class="material-icons-outlined">restart_alt</span></button>' +
              '<button type="button" class="pn-cm-fb-conv-action-btn pn-cm-fb-conv-action-delete" data-action="delete" data-conv-id="' + conv.id + '" data-platform="ig" title="' + escapeHtml(i18n.deleteLabel) + '"><span class="material-icons-outlined">delete</span></button>' +
            '</div>' +
          '</div>';
        }
        html += '</div>';
        igPopupBody.innerHTML = html;

        var items = igPopupBody.querySelectorAll('.pn-cm-fb-ig-conv-item');
        items.forEach(function (item) {
          item.addEventListener('click', function (e) {
            if (e.target.closest('.pn-cm-fb-conv-action-btn')) return;
            var convId = parseInt(item.getAttribute('data-conv-id'), 10);
            loadIgConversationChat(convId);
          });
        });

        // Bind action buttons on list items
        igPopupBody.querySelectorAll('.pn-cm-fb-conv-action-btn').forEach(function (btn) {
          btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var action = btn.getAttribute('data-action');
            var convId = parseInt(btn.getAttribute('data-conv-id'), 10);
            if (!action || !convId) return;
            if (action === 'delete' && !confirm(i18n.confirmDeleteConv)) return;
            if (action === 'reset' && !confirm(i18n.confirmReset)) return;
            doConvAction(action, convId, 'ig', function () { loadIgConversationsList(); });
          });
        });
      })
      .catch(function () {
        igPopupBody.innerHTML = '<div class="pn-cm-fb-ig-popup-empty"><p>' +
          escapeHtml(i18n.loadError) + '</p></div>';
      });
  }

  function loadIgConversationChat(convId) {
    igPopupView = 'chat';
    igPopupBack.style.display = 'inline-flex';
    igPopupBody.innerHTML = LOADER_HTML;

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_ig_conversation_messages');
    formData.append('conv_id', convId);

    fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData,
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.error_key) {
          igPopupBody.innerHTML = '<div class="pn-cm-fb-ig-popup-empty"><p>' + escapeHtml(res.error_content) + '</p></div>';
          return;
        }

        igPopupTitle.textContent = res.name || res.ig_user;

        if (!res.messages || res.messages.length === 0) {
          igPopupBody.innerHTML = '<div class="pn-cm-fb-ig-popup-empty"><p>' +
            escapeHtml(i18n.igNoMessages) + '</p></div>';
          return;
        }

        var convStatus = res.status || 'active';

        var html = '<div class="pn-cm-fb-ig-chat-wrap">';
        for (var m = 0; m < res.messages.length; m++) {
          var msg = res.messages[m];
          var bubbleClass = msg.role === 'user' ? 'pn-cm-fb-ig-msg-user' : 'pn-cm-fb-ig-msg-bot';
          var time = msg.timestamp ? msg.timestamp.substring(11, 16) : '';

          html += '<div class="pn-cm-fb-ig-msg ' + bubbleClass + '">' +
            '<div class="pn-cm-fb-ig-msg-bubble">' +
              '<div class="pn-cm-fb-ig-msg-text">' + formatInstagramText(escapeHtml(msg.content).replace(/\n/g, '<br>')) + '</div>' +
              '<span class="pn-cm-fb-ig-msg-time">' + escapeHtml(time) + '</span>' +
            '</div>' +
          '</div>';
        }
        html += '</div>';

        // Action buttons bar
        html += '<div class="pn-cm-fb-wa-chat-actions">';
        if (convStatus === 'active') {
          html += '<button type="button" class="pn-cm-fb-conv-action-btn" data-action="close" data-conv-id="' + convId + '" data-platform="ig">' +
            ' ' + escapeHtml(i18n.close) + '</button>';
        }
        html += '<button type="button" class="pn-cm-fb-conv-action-btn" data-action="reset" data-conv-id="' + convId + '" data-platform="ig">' +
          ' ' + escapeHtml(i18n.reset) + '</button>';
        html += '<button type="button" class="pn-cm-fb-conv-action-btn pn-cm-fb-conv-action-delete" data-action="delete" data-conv-id="' + convId + '" data-platform="ig">' +
          ' ' + escapeHtml(i18n.deleteLabel) + '</button>';
        html += '</div>';

        igPopupBody.innerHTML = html;

        // Bind action buttons in chat view
        igPopupBody.querySelectorAll('.pn-cm-fb-wa-chat-actions .pn-cm-fb-conv-action-btn').forEach(function (btn) {
          btn.addEventListener('click', function () {
            var action = btn.getAttribute('data-action');
            var cid = parseInt(btn.getAttribute('data-conv-id'), 10);
            if (!action || !cid) return;
            if (action === 'delete' && !confirm(i18n.confirmDeleteConv)) return;
            if (action === 'reset' && !confirm(i18n.confirmReset)) return;
            doConvAction(action, cid, 'ig', function () { loadIgConversationsList(); });
          });
        });

        var chatWrap = igPopupBody.querySelector('.pn-cm-fb-ig-chat-wrap');
        if (chatWrap) {
          chatWrap.scrollTop = chatWrap.scrollHeight;
        }
      })
      .catch(function () {
        igPopupBody.innerHTML = '<div class="pn-cm-fb-ig-popup-empty"><p>' +
          escapeHtml(i18n.loadError) + '</p></div>';
      });
  }

  /**
   * Convert Instagram text to HTML: only linkify URLs (plain text, no bold/italic).
   */
  function formatInstagramText(text) {
    text = text.replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener" style="color:#c13584">$1</a>');
    return text;
  }

  /* ======== Statistics Popup (WhatsApp / Instagram) ======== */
  var statsCharts = {};
  var statsCurrentRange = '30d';
  var statsCurrentPlatform = 'wa'; // 'wa' or 'ig'
  var statsLastFrom = '';
  var statsLastTo = '';

  /* ======== Chatbot Conversations Popup ======== */

  var CB_POPUP_ID = 'pn-cm-fb-cb-popup';
  var cbPopup, cbPopupBody, cbPopupTitle, cbPopupBack, cbPopupClose;
  var cbCurrentPage = 1;
  var cbPerPage = 20;

  function bindCbPopupEvents() {
    cbPopup      = document.getElementById(CB_POPUP_ID);
    cbPopupBody  = document.getElementById('pn-cm-fb-cb-popup-body');
    cbPopupTitle = document.getElementById('pn-cm-fb-cb-popup-title');
    cbPopupBack  = document.getElementById('pn-cm-fb-cb-popup-back');
    cbPopupClose = document.getElementById('pn-cm-fb-cb-popup-close');

    if (!cbPopup) return;

    if (cbChatBtn) cbChatBtn.addEventListener('click', cbOpenPopup);
    cbPopupClose.addEventListener('click', function () { window.pn_customers_manager_Popups.close(); });
    if (cbPopupBack) cbPopupBack.addEventListener('click', function () { cbShowListView(); });
  }

  function cbOpenPopup() {
    cbCurrentPage = 1;
    window.pn_customers_manager_Popups.open(CB_POPUP_ID);
    if (cbPopupBack) cbPopupBack.style.display = 'none';
    cbPopupTitle.textContent = i18n.cbConversations;

    // Update dashboard link with current funnel/node context.
    var dashLink = document.getElementById('pn-cm-fb-cb-popup-dashboard-link');
    if (dashLink) {
      var dashUrls = cfg.dashboardUrls || {};
      dashLink.href = (dashUrls.chatbot || '') + '&funnel_id=' + cfg.funnelId + '&node_id=' + (state.selectedNode || '');
    }

    cbLoadConversations();
  }

  function cbShowListView() {
    if (cbPopupBack) cbPopupBack.style.display = 'none';
    cbPopupTitle.textContent = i18n.cbConversations;

    var detailView = cbPopupBody.querySelector('.pn-cm-fb-cb-detail');
    if (detailView) detailView.remove();

    var listView = cbPopupBody.querySelector('.pn-cm-fb-cb-list');
    if (listView) listView.style.display = '';
  }

  function cbLoadConversations() {
    cbPopupBody.innerHTML = LOADER_HTML;

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_chatbot_conversations');
    formData.append('funnel_id', cfg.funnelId);
    formData.append('node_id', state.selectedNode || '');
    formData.append('page', cbCurrentPage);
    formData.append('per_page', cbPerPage);

    fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.error_key) {
          cbPopupBody.innerHTML = '<div class="pn-cm-wa-empty"><p>' + escapeHtml(res.error_content || i18n.loadError) + '</p></div>';
          return;
        }
        var rows = res.conversations || [];
        if (!rows.length) {
          cbPopupBody.innerHTML = '<div class="pn-cm-wa-empty"><p>' + escapeHtml(i18n.cbNoCon) + '</p></div>';
          return;
        }

        var html = '<div class="pn-cm-fb-cb-list">';
        html += '<table class="wp-list-table widefat fixed striped" style="margin-bottom:12px;"><thead><tr>' +
          '<th style="width:50px;">ID</th>' +
          '<th>' + escapeHtml(i18n.cbSession) + '</th>' +
          '<th>' + escapeHtml(i18n.cbSource) + '</th>' +
          '<th>' + escapeHtml(i18n.cbUser) + '</th>' +
          '<th style="width:60px;">' + escapeHtml(i18n.messagesLabel) + '</th>' +
          '<th style="width:80px;">' + escapeHtml(i18n.cbLastActivity) + '</th>' +
          '<th style="width:100px;"></th>' +
          '</tr></thead><tbody>';

        for (var ri = 0; ri < rows.length; ri++) {
          var r = rows[ri];
          var shortSid = r.session_id ? r.session_id.substring(0, 8) + '...' : '';
          html += '<tr>' +
            '<td>' + r.id + '</td>' +
            '<td title="' + escapeHtml(r.session_id) + '">' + escapeHtml(shortSid) + '</td>' +
            '<td>' + escapeHtml(r.source_title || r.source_url || '-') + '</td>' +
            '<td>' + escapeHtml(r.user_name || (r.user_id ? '#' + r.user_id : (i18n.cbGuest))) + '</td>' +
            '<td>' + r.message_count + '</td>' +
            '<td>' + escapeHtml(r.updated_at) + '</td>' +
            '<td>' +
              '<button type="button" class="button button-small pn-cm-fb-cb-view-btn" data-id="' + r.id + '" title="' + escapeHtml(i18n.cbView) + '"><span class="material-icons-outlined" style="font-size:16px;vertical-align:middle;">visibility</span></button> ' +
              '<button type="button" class="button button-small pn-cm-fb-cb-delete-btn" data-id="' + r.id + '" title="' + escapeHtml(i18n.deleteLabel) + '" style="color:#d63638;"><span class="material-icons-outlined" style="font-size:16px;vertical-align:middle;">delete</span></button>' +
            '</td></tr>';
        }
        html += '</tbody></table>';

        // Pagination.
        var totalPages = res.total_pages || 1;
        if (totalPages > 1) {
          html += '<div style="display:flex;justify-content:center;gap:8px;align-items:center;">';
          html += '<button type="button" class="button pn-cm-fb-cb-prev"' + (cbCurrentPage <= 1 ? ' disabled' : '') + '>&laquo; ' + escapeHtml(i18n.previous) + '</button>';
          html += '<span>' + cbCurrentPage + ' / ' + totalPages + '</span>';
          html += '<button type="button" class="button pn-cm-fb-cb-next"' + (cbCurrentPage >= totalPages ? ' disabled' : '') + '>' + escapeHtml(i18n.next) + ' &raquo;</button>';
          html += '</div>';
        }

        html += '</div>';
        cbPopupBody.innerHTML = html;

        // Bind events.
        cbPopupBody.querySelectorAll('.pn-cm-fb-cb-view-btn').forEach(function (btn) {
          btn.addEventListener('click', function () { cbLoadDetail(this.getAttribute('data-id')); });
        });
        cbPopupBody.querySelectorAll('.pn-cm-fb-cb-delete-btn').forEach(function (btn) {
          btn.addEventListener('click', function () { cbDeleteConversation(this.getAttribute('data-id')); });
        });
        var prevBtn = cbPopupBody.querySelector('.pn-cm-fb-cb-prev');
        if (prevBtn) prevBtn.addEventListener('click', function () { if (cbCurrentPage > 1) { cbCurrentPage--; cbLoadConversations(); } });
        var nextBtn = cbPopupBody.querySelector('.pn-cm-fb-cb-next');
        if (nextBtn) nextBtn.addEventListener('click', function () { cbCurrentPage++; cbLoadConversations(); });
      })
      .catch(function () {
        cbPopupBody.innerHTML = '<div class="pn-cm-wa-empty"><p>' + escapeHtml(i18n.loadError) + '</p></div>';
      });
  }

  function cbLoadDetail(convId) {
    var listView = cbPopupBody.querySelector('.pn-cm-fb-cb-list');
    if (listView) listView.style.display = 'none';

    if (cbPopupBack) cbPopupBack.style.display = '';
    cbPopupTitle.textContent = i18n.cbConversations;

    var detailDiv = document.createElement('div');
    detailDiv.className = 'pn-cm-fb-cb-detail';
    detailDiv.innerHTML = LOADER_HTML;
    cbPopupBody.appendChild(detailDiv);

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_chatbot_conversation_detail');
    formData.append('conversation_id', convId);

    fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.error_key) {
          detailDiv.innerHTML = '<p style="color:#d63638;">' + escapeHtml(res.error_content || i18n.loadError) + '</p>';
          return;
        }
        var conv = res.conversation;
        cbPopupTitle.textContent = '#' + conv.id + ' - ' + (conv.source_title || conv.session_id.substring(0, 8));

        var html = '<div style="margin-bottom:12px;font-size:13px;color:#666;">' +
          '<strong>' + escapeHtml(i18n.cbSession) + ':</strong> ' + escapeHtml(conv.session_id) + '<br>' +
          '<strong>' + escapeHtml(i18n.cbFunnel) + ':</strong> ' + escapeHtml(conv.funnel_title || '') + '<br>' +
          '<strong>' + escapeHtml(i18n.cbUser) + ':</strong> ' + escapeHtml(conv.user_name || i18n.cbGuest) + '<br>' +
          '<strong>' + escapeHtml(i18n.cbSource) + ':</strong> ' + escapeHtml(conv.source_title || conv.source_url || '-') + '<br>' +
          '<strong>' + escapeHtml(i18n.cbCreated) + ':</strong> ' + escapeHtml(conv.created_at) + ' &mdash; <strong>' + escapeHtml(i18n.cbUpdated) + ':</strong> ' + escapeHtml(conv.updated_at) +
          '</div>';

        html += '<div style="display:flex;flex-direction:column;gap:6px;max-height:400px;overflow-y:auto;padding:4px;">';
        var msgs = conv.messages || [];
        for (var mi = 0; mi < msgs.length; mi++) {
          var m = msgs[mi];
          var isUser = m.role === 'user';
          html += '<div style="display:flex;justify-content:' + (isUser ? 'flex-end' : 'flex-start') + ';">' +
            '<div style="max-width:80%;padding:8px 12px;border-radius:10px;font-size:13px;line-height:1.5;' +
            (isUser ? 'background:#4f46e5;color:#fff;border-bottom-right-radius:2px;' : 'background:#f0f0f0;color:#333;border-bottom-left-radius:2px;') + '">' +
            formatChatbotText(m.content) +
            (m.timestamp ? '<div style="font-size:10px;opacity:.6;margin-top:2px;">' + escapeHtml(m.timestamp) + '</div>' : '') +
            '</div></div>';
        }
        html += '</div>';

        detailDiv.innerHTML = html;
      })
      .catch(function () {
        detailDiv.innerHTML = '<p style="color:#d63638;">' + escapeHtml(i18n.loadError) + '</p>';
      });
  }

  function cbDeleteConversation(convId) {
    if (!confirm(i18n.cbConfirmDelete)) return;

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_chatbot_delete_conversation');
    formData.append('conversation_id', convId);

    fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
      .then(function () { cbLoadConversations(); })
      .catch(function () { alert(i18n.loadError); });
  }

  function bindStatsEvents() {
    var popup    = document.getElementById('pn-cm-fb-stats-popup');
    var closeBtn = document.getElementById('pn-cm-fb-stats-close');
    var body     = document.getElementById('pn-cm-fb-stats-body');
    var rangeGroup  = document.getElementById('pn-cm-fb-stats-range-group');
    var customDates = document.getElementById('pn-cm-fb-stats-custom-dates');
    var applyCustom = document.getElementById('pn-cm-fb-stats-apply-custom');

    if (!popup) return;

    // Subscription access edit delegation (buttons rendered by
    // renderStatsSubscriptions into the stats body). pn-cm-cb-props-buttons-fix-20261221
    if (body && !body._pnCmSubsBound) {
      body._pnCmSubsBound = true;
      body.addEventListener('click', function (ev) {
        var btn = ev.target && ev.target.closest ? ev.target.closest('.pn-cm-subs-act') : null;
        if (btn) subsAdjust(btn);
      });
    }

    // WhatsApp stats button
    if (waStatsBtn) {
      waStatsBtn.addEventListener('click', function () {
        statsCurrentPlatform = 'wa';
        openStatsPopup();
      });
    }

    // Instagram stats button
    if (igStatsBtn) {
      igStatsBtn.addEventListener('click', function () {
        statsCurrentPlatform = 'ig';
        openStatsPopup();
      });
    }

    // Chatbot stats button
    if (cbStatsBtn) {
      cbStatsBtn.addEventListener('click', function () {
        statsCurrentPlatform = 'cb';
        openStatsPopup();
      });
    }

    function getDateRange(range) {
      var to   = new Date();
      var from = new Date();
      switch (range) {
        case 'today': break;
        case '7d':  from.setDate(from.getDate() - 6); break;
        case '30d': from.setDate(from.getDate() - 29); break;
        case '90d': from.setDate(from.getDate() - 89); break;
        default:    from.setDate(from.getDate() - 29);
      }
      return { from: fmtDate(from), to: fmtDate(to) };
    }

    function fmtDate(d) {
      return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }

    function destroyAllCharts() {
      Object.keys(statsCharts).forEach(function (key) {
        if (statsCharts[key]) { statsCharts[key].destroy(); statsCharts[key] = null; }
      });
    }

    function openStatsPopup() {
      // Update title/icon per platform
      var titleEl = document.getElementById('pn-cm-fb-stats-title');
      if (titleEl) {
        var platformName = statsCurrentPlatform === 'ig' ? 'Instagram' : (statsCurrentPlatform === 'cb' ? 'Chatbot' : 'WhatsApp');
        titleEl.textContent = platformName + ' - ' + (i18n.statistics);
      }

      // Reset range to 30d
      statsCurrentRange = '30d';
      if (rangeGroup) {
        rangeGroup.querySelectorAll('.pn-cm-wa-stats-range-btn').forEach(function (b) {
          b.classList.toggle('active', b.getAttribute('data-range') === '30d');
        });
      }
      if (customDates) customDates.classList.remove('visible');

      if (typeof window.pn_customers_manager_Popups !== 'undefined') {
        window.pn_customers_manager_Popups.open('pn-cm-fb-stats-popup');
      }

      var range = getDateRange('30d');
      loadStats(range.from, range.to);
    }

    function closeStatsPopup() {
      if (typeof window.pn_customers_manager_Popups !== 'undefined') {
        window.pn_customers_manager_Popups.close();
      }
      destroyAllCharts();
    }

    function loadStats(dateFrom, dateTo) {
      statsLastFrom = dateFrom;
      statsLastTo = dateTo;
      body.classList.add('loading');

      var ajaxType = statsCurrentPlatform === 'ig' ? 'pn_cm_ig_statistics' : (statsCurrentPlatform === 'cb' ? 'pn_cm_chatbot_statistics' : 'pn_cm_wa_statistics');

      var formData = new FormData();
      formData.append('action', 'pn_customers_manager_ajax');
      formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
      formData.append('pn_customers_manager_ajax_type', ajaxType);
      formData.append('date_from', dateFrom);
      formData.append('date_to', dateTo);
      if (statsCurrentPlatform === 'cb') {
        formData.append('funnel_id', cfg.funnelId);
        formData.append('node_id', state.selectedNode || '');
      }

      fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          body.classList.remove('loading');
          if (!res || res.error_key) {
            document.getElementById('pn-cm-fb-stats-kpi').innerHTML =
              '<p style="color:#d63638;">' + escapeHtml(i18n.statsError) + '</p>';
            // Subscriptions block sits at the very end of the popup; render it even on error.
            try { renderStatsSubscriptions(res ? res.subscriptions : null); } catch (e) {}
            return;
          }
          try { renderStatsKPI(res.kpi); } catch (e) {}
          destroyAllCharts();
          try { renderStatsCharts(res.charts); } catch (e) {}

          var truncEl = document.getElementById('pn-cm-fb-stats-truncated');
          if (truncEl) {
            truncEl.style.display = res.truncated ? 'block' : 'none';
            if (res.truncated) truncEl.textContent = i18n.statsTruncated || '';
          }
          // Buyers list last: the subscriptions block is at the end of the popup. pn-cm-chatbot-conversations-fix-20261221
          try { renderStatsSubscriptions(res ? res.subscriptions : null); } catch (e) {}
        })
        .catch(function () {
          body.classList.remove('loading');
          document.getElementById('pn-cm-fb-stats-kpi').innerHTML =
            '<p style="color:#d63638;">' + escapeHtml(i18n.statsError) + '</p>';
          // Clear empty state for subscriptions instead of a blank block.
          try { renderStatsSubscriptions(null); } catch (e) {}
        });
    }

    function renderStatsKPI(kpi) {
      var container = document.getElementById('pn-cm-fb-stats-kpi');
      var cards = [
        { icon: 'forum',          value: kpi.total,             label: i18n.totalConv },
        { icon: 'radio_button_checked', value: kpi.active,      label: i18n.activeConv },
        { icon: 'call_received',  value: kpi.received,          label: i18n.received },
        { icon: 'send',           value: kpi.sent,              label: i18n.sent },
        { icon: 'people',         value: kpi.unique_contacts,   label: i18n.uniqueContacts },
        { icon: 'chat',           value: kpi.avg_msgs_per_conv, label: i18n.avgMsgsConv },
        { icon: 'schedule',       value: kpi.avg_response_time, label: i18n.avgRespTime },
      ];
      var html = '';
      cards.forEach(function (card) {
        var accent = statsCurrentPlatform === 'ig' ? '#833ab4' : (statsCurrentPlatform === 'cb' ? '#4f46e5' : '#25D366');
        html += '<div class="pn-cm-wa-stats-kpi-card">' +
          '<span class="material-icons-outlined pn-cm-wa-stats-kpi-icon" style="color:' + accent + '">' + card.icon + '</span>' +
          '<div class="pn-cm-wa-stats-kpi-value">' + card.value + '</div>' +
          '<div class="pn-cm-wa-stats-kpi-label">' + escapeHtml(card.label) + '</div>' +
          '</div>';
      });
      container.innerHTML = html;
    }

    function renderStatsSubscriptions(subs) {
      var el = document.getElementById('pn-cm-fb-stats-subscriptions');
      if (!el) return;
      if (statsCurrentPlatform !== 'cb' || !subs || !subs.products || !subs.products.length) {
        el.innerHTML = statsCurrentPlatform === 'cb'
          ? '<h3>' + escapeHtml(i18n.subsTitle) + '</h3><p>' + escapeHtml(i18n.subsNone || '') + '</p>'
          : '';
        return;
      }
      var html = '<h3>' + escapeHtml(i18n.subsTitle) + ' (' + subs.totals.active + ')</h3>';
      // Mobile: horizontal scroll, never stacked/crushed columns. pn-cm-chatbot-conversations-fix-20261221
      html += '<div class="pn-cm-subs-scroll" style="overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%;">';
      html += '<table class="wp-list-table widefat fixed striped" style="min-width:640px;"><thead><tr><th>' + escapeHtml(i18n.subsProduct) + '</th><th>' + escapeHtml(i18n.subsActive) + '</th><th>' + escapeHtml(i18n.subsUnlimited) + '</th><th>' + escapeHtml(i18n.subsExp7) + '</th><th>' + escapeHtml(i18n.subsExp30) + '</th><th>' + escapeHtml(i18n.subsAvg) + '</th><th>' + escapeHtml(i18n.subsNext) + '</th></tr></thead><tbody>';
      subs.products.forEach(function (pr) {
        html += '<tr><td>' + escapeHtml(pr.product_title) + '<br><small>' + escapeHtml(pr.funnel_title + ' — ' + pr.node_label) + '</small></td><td>' + pr.active + '</td><td>' + pr.unlimited + '</td><td>' + pr.expiring_7 + '</td><td>' + pr.expiring_30 + '</td><td>' + (pr.avg_remaining_days || '-') + '</td><td>' + escapeHtml(pr.next_expiry || '-') + '</td></tr>';
        (pr.subscribers || []).forEach(function (su) {
          html += '<tr><td style="padding-left:24px;">' + escapeHtml(su.name) + (su.email ? ' <small>(' + escapeHtml(su.email) + ')</small>' : '') + '</td><td colspan="6">' + (su.unlimited ? escapeHtml(i18n.subsUnlimited) : su.remaining_days + ' ' + escapeHtml(i18n.subsDays) + ' — ' + escapeHtml(su.expiry)) + subsEditHtml(pr, su) + '</td></tr>';
        });
      });
      el.innerHTML = html + '</tbody></table></div>';
    }

    function subsEditHtml(pr, su) {
      var attrs = ' data-uid="' + su.user_id + '" data-funnel="' + pr.funnel_id + '" data-node="' + escapeHtml(pr.node_id) + '"';
      return '<div class="pn-cm-subs-edit" style="margin-top:6px;display:flex;gap:6px;align-items:center;flex-wrap:wrap;">' +
        '<input aria-label="' + escapeHtml(i18n.subsDaysPh) + '" type="number" min="0" step="1" class="pn-cm-subs-days" placeholder="' + escapeHtml(i18n.subsDaysPh) + '" style="width:76px;" />' +
        '<button type="button" class="button button-small pn-cm-subs-act pn-customers-manager-tooltip" data-act="add"' + attrs + ' data-pn-customers-manager-tooltip="' + escapeHtml(i18n.subsAdd) + '" title="' + escapeHtml(i18n.subsAdd) + '" aria-label="' + escapeHtml(i18n.subsAdd) + '"><span class="material-icons-outlined" style="font-size:18px;line-height:1;vertical-align:middle;">add_circle</span></button>' +
        '<button type="button" class="button button-small pn-cm-subs-act pn-customers-manager-tooltip" data-act="remove"' + attrs + ' data-pn-customers-manager-tooltip="' + escapeHtml(i18n.subsRemove) + '" title="' + escapeHtml(i18n.subsRemove) + '" aria-label="' + escapeHtml(i18n.subsRemove) + '"><span class="material-icons-outlined" style="font-size:18px;line-height:1;vertical-align:middle;">remove_circle</span></button>' +
        '<button type="button" class="button button-small pn-cm-subs-act pn-customers-manager-tooltip" data-act="set"' + attrs + ' data-pn-customers-manager-tooltip="' + escapeHtml(i18n.subsSet) + '" title="' + escapeHtml(i18n.subsSet) + '" aria-label="' + escapeHtml(i18n.subsSet) + '"><span class="material-icons-outlined" style="font-size:18px;line-height:1;vertical-align:middle;">edit_calendar</span></button>' +
        '<button type="button" class="button button-small pn-cm-subs-act pn-customers-manager-tooltip" data-act="unlimited"' + attrs + ' data-pn-customers-manager-tooltip="' + escapeHtml(i18n.subsUnlimited) + '" title="' + escapeHtml(i18n.subsUnlimited) + '" aria-label="' + escapeHtml(i18n.subsUnlimited) + '"><span class="material-icons-outlined" style="font-size:18px;line-height:1;vertical-align:middle;">all_inclusive</span></button>' +
        '<button type="button" class="button button-small pn-cm-subs-act pn-customers-manager-tooltip" data-act="revoke"' + attrs + ' style="color:#d63638;" data-pn-customers-manager-tooltip="' + escapeHtml(i18n.subsRevoke) + '" title="' + escapeHtml(i18n.subsRevoke) + '" aria-label="' + escapeHtml(i18n.subsRevoke) + '"><span class="material-icons-outlined" style="font-size:18px;line-height:1;vertical-align:middle;">block</span></button>' +
        '<button type="button" class="button button-small pn-cm-subs-act pn-customers-manager-tooltip" data-act="clear"' + attrs + ' data-pn-customers-manager-tooltip="' + escapeHtml(i18n.subsClear) + '" title="' + escapeHtml(i18n.subsClear) + '" aria-label="' + escapeHtml(i18n.subsClear) + '"><span class="material-icons-outlined" style="font-size:18px;line-height:1;vertical-align:middle;">delete</span></button>' +
        '</div>';
    }

    function subsAdjust(btn) {
      var wrap = btn.closest('.pn-cm-subs-edit');
      var input = wrap ? wrap.querySelector('.pn-cm-subs-days') : null;
      var act = btn.getAttribute('data-act');
      if ((act === 'revoke' || act === 'clear') && !confirm(i18n.subsConfirm)) return;
      var formData = new FormData();
      formData.append('action', 'pn_customers_manager_ajax');
      formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
      formData.append('pn_customers_manager_ajax_type', 'pn_cm_chatbot_access_adjust');
      formData.append('user_id', btn.getAttribute('data-uid'));
      formData.append('funnel_id', btn.getAttribute('data-funnel'));
      formData.append('node_id', btn.getAttribute('data-node'));
      formData.append('adjust_action', act);
      formData.append('days', input ? (input.value || '0') : '0');
      btn.disabled = true;
      fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: formData })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          btn.disabled = false;
          if (res && res.error_key) { alert(res.error_content || i18n.loadError); return; }
          if (statsLastFrom && statsLastTo) loadStats(statsLastFrom, statsLastTo);
        })
        .catch(function () { btn.disabled = false; alert(i18n.loadError); });
    }

    function renderStatsCharts(data) {
      var accent = statsCurrentPlatform === 'ig' ? '#833ab4' : (statsCurrentPlatform === 'cb' ? '#4f46e5' : '#25D366');
      var accentBg = statsCurrentPlatform === 'ig' ? 'rgba(131, 58, 180, 0.1)' : (statsCurrentPlatform === 'cb' ? 'rgba(79, 70, 229, 0.1)' : 'rgba(37, 211, 102, 0.1)');
      var accentBar = statsCurrentPlatform === 'ig' ? 'rgba(131, 58, 180, 0.6)' : (statsCurrentPlatform === 'cb' ? 'rgba(79, 70, 229, 0.6)' : 'rgba(37, 211, 102, 0.6)');

      var ctxDay = document.getElementById('pn-cm-fb-chart-messages-day');
      if (ctxDay) {
        statsCharts.messagesDay = new Chart(ctxDay.getContext('2d'), {
          type: 'line',
          data: {
            labels: data.messages_day.labels,
            datasets: [{ label: i18n.messagesLabel, data: data.messages_day.values, borderColor: accent, backgroundColor: accentBg, fill: true, tension: 0.3, pointRadius: data.messages_day.labels.length > 60 ? 0 : 3 }]
          },
          options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { ticks: { maxTicksLimit: 15 } } } }
        });
      }

      var ctxHour = document.getElementById('pn-cm-fb-chart-messages-hour');
      if (ctxHour) {
        statsCharts.messagesHour = new Chart(ctxHour.getContext('2d'), {
          type: 'bar',
          data: {
            labels: data.messages_hour.labels,
            datasets: [{ label: i18n.messagesLabel, data: data.messages_hour.values, backgroundColor: accentBar, borderColor: accent, borderWidth: 1 }]
          },
          options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
      }

      var ctxStatus = document.getElementById('pn-cm-fb-chart-status');
      if (ctxStatus) {
        statsCharts.byStatus = new Chart(ctxStatus.getContext('2d'), {
          type: 'doughnut',
          data: {
            labels: [i18n.active, i18n.closed],
            datasets: [{ data: data.by_status.values, backgroundColor: [accent, '#b0b5b9'] }]
          },
          options: { responsive: true, maintainAspectRatio: false }
        });
      }

      var ctxContacts = document.getElementById('pn-cm-fb-chart-top-contacts');
      if (ctxContacts) {
        statsCharts.topContacts = new Chart(ctxContacts.getContext('2d'), {
          type: 'bar',
          data: {
            labels: data.top_contacts.labels,
            datasets: [{ label: i18n.messagesLabel, data: data.top_contacts.values, backgroundColor: accentBar, borderColor: accent, borderWidth: 1 }]
          },
          options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
      }

      var ctxFunnel = document.getElementById('pn-cm-fb-chart-funnels');
      if (ctxFunnel && data.by_funnel.labels.length > 0) {
        var palette = [accent, '#128C7E', '#075E54', '#34B7F1', '#ECE5DD', '#DCF8C6', '#FFA726', '#EF5350', '#AB47BC', '#42A5F5'];
        statsCharts.byFunnel = new Chart(ctxFunnel.getContext('2d'), {
          type: 'doughnut',
          data: {
            labels: data.by_funnel.labels.map(function (l) { return l || (i18n.noFunnelLabel); }),
            datasets: [{ data: data.by_funnel.values, backgroundColor: data.by_funnel.labels.map(function (_, idx) { return palette[idx % palette.length]; }) }]
          },
          options: { responsive: true, maintainAspectRatio: false }
        });
      }
    }

    // Close handlers
    if (closeBtn) closeBtn.addEventListener('click', closeStatsPopup);

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && popup.classList.contains('pn-customers-manager-popup-active')) {
        closeStatsPopup();
      }
    });

    // Range buttons
    if (rangeGroup) {
      rangeGroup.addEventListener('click', function (e) {
        var rangeBtn = e.target.closest('.pn-cm-wa-stats-range-btn');
        if (!rangeBtn) return;
        rangeGroup.querySelectorAll('.pn-cm-wa-stats-range-btn').forEach(function (b) { b.classList.remove('active'); });
        rangeBtn.classList.add('active');
        var range = rangeBtn.getAttribute('data-range');
        if (range === 'custom') {
          if (customDates) customDates.classList.add('visible');
          return;
        }
        if (customDates) customDates.classList.remove('visible');
        statsCurrentRange = range;
        var dates = getDateRange(range);
        loadStats(dates.from, dates.to);
      });
    }

    if (applyCustom) {
      applyCustom.addEventListener('click', function () {
        var fromInput = document.getElementById('pn-cm-fb-stats-date-from');
        var toInput   = document.getElementById('pn-cm-fb-stats-date-to');
        if (fromInput && toInput && fromInput.value && toInput.value) {
          loadStats(fromInput.value, toInput.value);
        }
      });
    }
  }

  /* ======== Settings Popup (uses pn_customers_manager_Popups) ======== */
  var settingsFieldsCache = {};
  var SETTINGS_POPUP_ID = 'pn-cm-fb-settings-popup';

  function getSettingsPopupContent() {
    return document.querySelector('#' + SETTINGS_POPUP_ID + ' .pn-customers-manager-popup-content');
  }

  function openSettingsPopup() {
    if (!state.selectedNode) return;
    var node = findNode(state.selectedNode);
    if (!node) return;

    if (typeof window.pn_customers_manager_Popups === 'undefined') return;

    window.pn_customers_manager_Popups.open(SETTINGS_POPUP_ID);

    // Update popup title with node name
    var titleEl = document.getElementById('pn-cm-fb-settings-popup-title');
    if (titleEl && node) {
      titleEl.textContent = (i18n.settings) + ' - ' + (node.label || node.subtype || '');
    }

    var popupContent = getSettingsPopupContent();
    if (!popupContent) return;

    var cacheKey = node.subtype || '_default';

    // If already cached, reuse HTML
    if (settingsFieldsCache[cacheKey]) {
      popupContent.innerHTML = settingsFieldsCache[cacheKey];
      bindPopupSaveButton(popupContent);
      populateSettingsFields(node, popupContent);
      initWysiwygEditors(node, popupContent);
      bindSettingsFieldEvents(node, popupContent);
      initImageUploads(popupContent, node);
      restoreImagePreviews(popupContent);
      if (typeof window.cm_pn_form_update === 'function') window.cm_pn_form_update();
      return;
    }

    // Show loading spinner
    popupContent.innerHTML = '<div class="pn-customers-manager-loader-circle-wrapper"><div class="pn-customers-manager-text-align-center"><div class="pn-customers-manager-loader-circle"><div></div><div></div><div></div><div></div></div></div></div>';

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_funnel_node_settings');
    formData.append('node_subtype', node.subtype || '');

    fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData,
    })
      .then(function (r) { return r.text(); })
      .then(function (html) {
        settingsFieldsCache[cacheKey] = html;
        var pc = getSettingsPopupContent();
        if (!pc) return;
        pc.innerHTML = html;
        bindPopupSaveButton(pc);
        populateSettingsFields(node, pc);
        initWysiwygEditors(node, pc);
        bindSettingsFieldEvents(node, pc);
        initImageUploads(pc, node);
        restoreImagePreviews(pc);
        if (typeof window.cm_pn_form_update === 'function') window.cm_pn_form_update();
      })
      .catch(function () {
        var pc = getSettingsPopupContent();
        if (pc) {
          pc.innerHTML = '<div class="pn-customers-manager-p-30 pn-customers-manager-text-align-center"><p>' +
            escapeHtml(i18n.settingsError) + '</p></div>';
        }
      });
  }

  function initWysiwygEditors(node, container) {
    if (typeof jQuery === 'undefined' || !jQuery.fn.trumbowyg) return;
    var $editors = jQuery(container).find('.pn-customers-manager-wysiwyg');
    if (!$editors.length) return;

    // Destroy any previous Trumbowyg instances (e.g. from cached HTML)
    $editors.each(function () {
      var $el = jQuery(this);
      if ($el.data('trumbowyg')) {
        $el.trumbowyg('destroy');
      }
    });

    // Set SVG path
    if (typeof pn_customers_manager_trumbowyg !== 'undefined') {
      jQuery.trumbowyg.svgPath = pn_customers_manager_trumbowyg.path;
    }

    $editors.each(function () {
      var $el = jQuery(this);
      var key = normaliseFieldKey($el.attr('name'));

      $el.trumbowyg({
        btns: [
          ['formatting'],
          ['strong', 'em', 'underline'],
          ['unorderedList', 'orderedList'],
          ['link'],
          ['removeformat'],
        ],
        autogrow: true,
        removeformatPasted: true,
      });

      // Sync Trumbowyg changes back to node config
      $el.on('tbwchange', function () {
        if (!node.config) node.config = {};
        node.config[key] = $el.trumbowyg('html');
        state.dirty = true;
      });
    });
  }

  function syncAllPopupFields(node, container) {
    if (!node.config) node.config = {};
    // Safety: if config is array (from PHP roundtrip), convert to object
    if (Array.isArray(node.config)) {
      var obj = {};
      for (var k in node.config) {
        if (node.config.hasOwnProperty(k)) obj[k] = node.config[k];
      }
      node.config = obj;
    }

    var wrappers = container.querySelectorAll('.pn-customers-manager-html-multi-wrapper');
    for (var w = 0; w < wrappers.length; w++) {
      var key = getHtmlMultiKey(wrappers[w]);
      if (key) {
        node.config[key] = readHtmlMultiValues(wrappers[w]);
      }
    }

    var fields = container.querySelectorAll('input[name], select[name], textarea[name]');
    for (var i = 0; i < fields.length; i++) {
      var el = fields[i];
      if (el.closest && el.closest('.pn-customers-manager-html-multi-wrapper')) continue;
      var rawName = el.getAttribute('name');
      if (!rawName) continue;
      var cfgKey = normaliseFieldKey(rawName);

      if (el.type === 'checkbox') {
        node.config[cfgKey] = el.checked ? 'on' : '';
      } else if (el.tagName === 'SELECT' && el.multiple) {
        var out = [];
        for (var oi = 0; oi < el.options.length; oi++) {
          if (el.options[oi].selected) out.push(el.options[oi].value);
        }
        node.config[cfgKey] = out;
      } else {
        node.config[cfgKey] = el.value;
      }
    }

    if (typeof jQuery !== 'undefined' && jQuery.fn.trumbowyg) {
      jQuery(container).find('.pn-customers-manager-wysiwyg').each(function () {
        var $el = jQuery(this);
        var key = normaliseFieldKey($el.attr('name'));
        if (key && $el.data('trumbowyg')) {
          node.config[key] = $el.trumbowyg('html');
        }
      });
    }

    state.dirty = true;
  }

  function bindPopupSaveButton(popupContent) {
    var saveBtn = popupContent.querySelector('#pn-cm-fb-settings-popup-save');
    if (!saveBtn) {
      return;
    }
    saveBtn.addEventListener('click', function (e) {
      e.preventDefault();
      var sel = state.selectedNode ? findNode(state.selectedNode) : null;
      if (sel) {
        syncAllPopupFields(sel, popupContent);
        updatePropsShortcode(sel);
      }
      if (typeof window.pn_customers_manager_Popups !== 'undefined') {
        window.pn_customers_manager_Popups.close();
      }
      // Persist to server so the user doesn't lose changes
      if (state.dirty) saveCanvas();
    });
  }

  /**
   * Normalise a field name attribute to a config key.
   * Multi-select / multi-input fields have a trailing "[]" in their name.
   */
  function normaliseFieldKey(name) {
    if (!name) return '';
    return name.replace(/\[\]$/, '');
  }

  /**
   * Rebuild an html_multi wrapper so it shows exactly `count` rows.
   * Uses the existing forms.js add/remove click handlers when available,
   * falling back to manual DOM clone/removal otherwise.
   */
  function setHtmlMultiRowCount(wrapper, count) {
    var groups = wrapper.querySelectorAll('.pn-customers-manager-html-multi-group');
    var current = groups.length;
    if (count < 1) count = 1;

    // Remove extra rows
    while (current > count) {
      var last = wrapper.querySelectorAll('.pn-customers-manager-html-multi-group');
      if (last.length <= 1) break;
      last[last.length - 1].parentNode.removeChild(last[last.length - 1]);
      current--;
    }

    // Add missing rows by cloning the first one
    while (current < count) {
      var all = wrapper.querySelectorAll('.pn-customers-manager-html-multi-group');
      if (!all.length) break;
      var clone = all[0].cloneNode(true);
      // Clear values and drop any stale id attributes on cloned inputs
      var clonedInputs = clone.querySelectorAll('input, select, textarea');
      for (var ci = 0; ci < clonedInputs.length; ci++) {
        var cin = clonedInputs[ci];
        if (cin.type === 'checkbox' || cin.type === 'radio') {
          cin.checked = false;
        } else if (cin.tagName === 'SELECT') {
          for (var oi = 0; oi < cin.options.length; oi++) {
            cin.options[oi].selected = false;
          }
        } else {
          cin.value = '';
        }
        cin.removeAttribute('id');
      }
      all[all.length - 1].parentNode.insertBefore(clone, all[all.length - 1].nextSibling);
      current++;
    }
  }

  /**
   * Read the values of an html_multi wrapper as an array (by row).
   * For single-field wrappers returns a flat array of values.
   * For multi-field wrappers returns the first field's values (other fields
   * are synced separately by syncHtmlMultiAll).
   */
  function readHtmlMultiValues(wrapper) {
    var values = [];
    var groups = wrapper.querySelectorAll('.pn-customers-manager-html-multi-group');
    for (var g = 0; g < groups.length; g++) {
      var input = groups[g].querySelector('input[name], select[name], textarea[name]');
      if (!input) { values.push(''); continue; }
      values.push(input.value || '');
    }
    return values;
  }

  /**
   * Get the config key (field id) stored by an html_multi wrapper.
   */
  function getHtmlMultiKey(wrapper) {
    var probe = wrapper.querySelector('input[name], select[name], textarea[name]');
    if (!probe) return '';
    return normaliseFieldKey(probe.getAttribute('name'));
  }

  /**
   * Get all distinct field keys inside an html_multi wrapper.
   */
  function getHtmlMultiAllKeys(wrapper) {
    var firstGroup = wrapper.querySelector('.pn-customers-manager-html-multi-group');
    if (!firstGroup) return [];
    var inputs = firstGroup.querySelectorAll('input[name], select[name], textarea[name]');
    var keys = [];
    for (var i = 0; i < inputs.length; i++) {
      var k = normaliseFieldKey(inputs[i].getAttribute('name'));
      if (k && keys.indexOf(k) === -1) keys.push(k);
    }
    return keys;
  }

  /**
   * Sync all field arrays from an html_multi wrapper into node.config.
   * Each distinct field name stores its own parallel array.
   */
  function syncHtmlMultiAll(wrapper, config) {
    var groups = wrapper.querySelectorAll('.pn-customers-manager-html-multi-group');
    var keys = getHtmlMultiAllKeys(wrapper);


    if (!keys.length) return;

    // Initialise arrays for each key.
    var arrays = {};
    for (var k = 0; k < keys.length; k++) arrays[keys[k]] = [];

    for (var g = 0; g < groups.length; g++) {
      var inputs = groups[g].querySelectorAll('input[name], select[name], textarea[name]');

      var seen = {};
      for (var i = 0; i < inputs.length; i++) {
        var key = normaliseFieldKey(inputs[i].getAttribute('name'));
        if (!key || seen[key]) continue;
        seen[key] = true;
        if (!arrays[key]) arrays[key] = [];

        var value;
        // Handle checkboxes specially - read 'checked' state instead of value
        if (inputs[i].type === 'checkbox') {
          value = inputs[i].checked ? 'on' : '';
          arrays[key].push(value);
        } else {
          value = inputs[i].value || '';
          arrays[key].push(value);
        }
      }
      // Fill missing keys with empty string to keep parallel arrays aligned.
      for (var kk = 0; kk < keys.length; kk++) {
        if (!seen[keys[kk]]) arrays[keys[kk]].push('');
      }
    }


    for (var ak in arrays) {
      if (arrays.hasOwnProperty(ak)) {
        config[ak] = arrays[ak];
      }
    }
  }

  function populateSettingsFields(node, container) {

    // Populate html_multi wrappers first (row count must match saved array)
    var wrappers = container.querySelectorAll('.pn-customers-manager-html-multi-wrapper');
    for (var w = 0; w < wrappers.length; w++) {
      var wrapper = wrappers[w];
      var key = getHtmlMultiKey(wrapper);
      if (!key) continue;
      var stored = (node.config && node.config[key] !== undefined) ? node.config[key] : [];
      if (!Array.isArray(stored)) {
        stored = (stored === '' || stored === null || stored === undefined) ? [] : [stored];
      }
      setHtmlMultiRowCount(wrapper, stored.length || 1);

      // Populate ALL fields per group (not just the first).
      var allKeys = getHtmlMultiAllKeys(wrapper);
      var groups = wrapper.querySelectorAll('.pn-customers-manager-html-multi-group');

      for (var gi = 0; gi < groups.length; gi++) {
        var inputs = groups[gi].querySelectorAll('input[name], select[name], textarea[name]');

        for (var fi = 0; fi < inputs.length; fi++) {
          var fKey = normaliseFieldKey(inputs[fi].getAttribute('name'));
          var fArr = (node.config && node.config[fKey] !== undefined) ? node.config[fKey] : [];
          if (!Array.isArray(fArr)) {
            fArr = (fArr === '' || fArr === null || fArr === undefined) ? [] : [fArr];
          }
          var val = (fArr[gi] !== undefined && fArr[gi] !== null) ? fArr[gi] : '';

          // Handle checkboxes specially - set 'checked' state instead of value
          if (inputs[fi].type === 'checkbox') {
            inputs[fi].checked = (val === 'on' || val === true || val === 'true');
          } else {
            inputs[fi].value = val;
          }
        }
      }
    }

    var fields = container.querySelectorAll('input[name], select[name], textarea[name]');
    for (var i = 0; i < fields.length; i++) {
      var el = fields[i];
      // Skip fields inside html_multi wrappers - already handled above
      if (el.closest && el.closest('.pn-customers-manager-html-multi-wrapper')) continue;

      var rawName = el.getAttribute('name');
      if (!rawName) continue;
      var cfgKey = normaliseFieldKey(rawName);
      var val = (node.config && node.config[cfgKey] !== undefined) ? node.config[cfgKey] : '';

      if (el.type === 'checkbox') {
        el.checked = (val === 'on' || val === true || val === 'true');
      } else if (el.tagName === 'SELECT' && el.multiple) {
        var selectedValues = Array.isArray(val) ? val.map(String) : (val === '' || val === null || val === undefined ? [] : [String(val)]);
        for (var oi = 0; oi < el.options.length; oi++) {
          el.options[oi].selected = selectedValues.indexOf(String(el.options[oi].value)) !== -1;
        }
      } else {
        el.value = val;
      }
    }

    // Initialise (or refresh) the custom pn_customers_manager_Selector on any
    // <select class="pn-customers-manager-select"> inside the popup. The
    // global bootstrap in pn-customers-manager-aux.js only runs on document
    // ready, so dynamically injected selects would otherwise render as raw
    // native <select> elements.
    if (window.jQuery && jQuery.fn && jQuery.fn.pn_customers_manager_Selector) {
      jQuery(container).find('select.pn-customers-manager-select').each(function () {
        var $sel = jQuery(this);
        var existing = $sel.data('-selector');
        if (existing && typeof existing.updateDisplay === 'function') {
          // Already initialised - just refresh visual state from current <option selected>
          existing.updateDisplay();
          return;
        }
        var opts = { searchable: true };
        var ph = $sel.attr('placeholder') || $sel.attr('data-placeholder');
        if (ph) opts.placeholder = ph;
        $sel.pn_customers_manager_Selector(opts);
      });
    }

    if (typeof window.cm_pn_form_update === 'function') {
      window.cm_pn_form_update();
    }

    // Populate schedule grid from node config
    populateScheduleGrid(node, container);
  }

  /**
   * Populate the schedule days grid from node.config.[prefix]_schedule_days.
   * Supports both wa_ and ig_ prefixes via the data-prefix attribute on the grid.
   */
  function populateScheduleGrid(node, container) {
    var grids = container.querySelectorAll('.pn-cm-schedule-grid');
    for (var gi = 0; gi < grids.length; gi++) {
      var grid = grids[gi];
      var prefix = grid.getAttribute('data-prefix') || 'wa';
      var configKey = prefix + '_schedule_days';

      var data = (node.config && node.config[configKey]) ? node.config[configKey] : null;
      if (typeof data === 'string' && data) {
        try { data = JSON.parse(data); } catch (e) { data = null; }
      }

      // Default: Mon-Fri 09:00-20:00 enabled, Sat-Sun disabled
      var defaults = {
        mon: { enabled: true, from: '09:00', to: '20:00' },
        tue: { enabled: true, from: '09:00', to: '20:00' },
        wed: { enabled: true, from: '09:00', to: '20:00' },
        thu: { enabled: true, from: '09:00', to: '20:00' },
        fri: { enabled: true, from: '09:00', to: '20:00' },
        sat: { enabled: false, from: '09:00', to: '20:00' },
        sun: { enabled: false, from: '09:00', to: '20:00' }
      };

      if (!data || typeof data !== 'object') {
        data = defaults;
      }

      var dayKeys = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
      for (var d = 0; d < dayKeys.length; d++) {
        var key = dayKeys[d];
        var dayData = data[key] || defaults[key] || { enabled: false, from: '09:00', to: '20:00' };

        var toggle = grid.querySelector('.pn-cm-schedule-day-toggle[data-day="' + key + '"]');
        var fromInput = grid.querySelector('.pn-cm-schedule-from[data-day="' + key + '"]');
        var toInput = grid.querySelector('.pn-cm-schedule-to[data-day="' + key + '"]');

        if (toggle) toggle.checked = !!dayData.enabled;
        if (fromInput) fromInput.value = dayData.from || '09:00';
        if (toInput) toInput.value = dayData.to || '20:00';
      }

      // Sync to hidden input
      syncScheduleGridSingle(node, grid, prefix);
    }
  }

  /**
   * Read schedule grid state and sync to hidden input + node.config.
   * Works on a single grid element with a known prefix.
   */
  function syncScheduleGridSingle(node, grid, prefix) {
    if (!grid) return;

    var dayKeys = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
    var result = {};

    for (var d = 0; d < dayKeys.length; d++) {
      var key = dayKeys[d];
      var toggle = grid.querySelector('.pn-cm-schedule-day-toggle[data-day="' + key + '"]');
      var fromInput = grid.querySelector('.pn-cm-schedule-from[data-day="' + key + '"]');
      var toInput = grid.querySelector('.pn-cm-schedule-to[data-day="' + key + '"]');

      result[key] = {
        enabled: toggle ? toggle.checked : false,
        from: fromInput ? fromInput.value : '09:00',
        to: toInput ? toInput.value : '20:00'
      };
    }

    var configKey = prefix + '_schedule_days';
    var jsonStr = JSON.stringify(result);
    var hiddenInput = grid.querySelector('#' + configKey);
    if (hiddenInput) hiddenInput.value = jsonStr;

    if (!node.config) node.config = {};
    node.config[configKey] = jsonStr;
  }

  /**
   * Backwards-compatible wrapper: sync all schedule grids in the container.
   */
  function syncScheduleGrid(node, container) {
    var grids = container.querySelectorAll('.pn-cm-schedule-grid');
    for (var gi = 0; gi < grids.length; gi++) {
      var prefix = grids[gi].getAttribute('data-prefix') || 'wa';
      syncScheduleGridSingle(node, grids[gi], prefix);
    }
  }

  function bindSettingsFieldEvents(node, container) {
    // Helper: sync an html_multi wrapper's values back into node.config.
    // Handles multi-field wrappers by storing each field as a parallel array.
    function syncHtmlMulti(wrapper) {
      if (!node.config) node.config = {};
      syncHtmlMultiAll(wrapper, node.config);
      state.dirty = true;
    }

    // Bind inputs inside html_multi wrappers (delegated so dynamically cloned rows also fire)
    var wrappers = container.querySelectorAll('.pn-customers-manager-html-multi-wrapper');

    for (var w = 0; w < wrappers.length; w++) {
      (function (wrapper) {
        wrapper.addEventListener('input', function (e) {
          if (e.target && e.target.matches && e.target.matches('input[name], textarea[name]')) {
            syncHtmlMulti(wrapper);
          }
        });
        wrapper.addEventListener('change', function (e) {
          if (e.target && e.target.matches && e.target.matches('input[name], select[name], textarea[name]')) {
            syncHtmlMulti(wrapper);
          }
        });

        // jQuery-delegated change (fires for the custom Selector plugin).
        // The pn_customers_manager_Selector plugin triggers jQuery events, not native ones.
        if (window.jQuery) {
          jQuery(wrapper).on('change', 'select[name]', function () {
            syncHtmlMulti(wrapper);
          });
        }

        // Local click handlers for add/remove row buttons (do not rely on the
        // global forms.js delegated handlers, which only bind if an html_multi
        // group existed at page load - the funnel builder injects them later).
        wrapper.addEventListener('click', function (e) {
          var removeBtn = e.target.closest ? e.target.closest('.pn-customers-manager-html-multi-remove-btn') : null;
          if (removeBtn && wrapper.contains(removeBtn)) {
            e.preventDefault();
            e.stopPropagation();
            var group = removeBtn.closest('.pn-customers-manager-html-multi-group');
            if (!group) return;
            var groupsNow = wrapper.querySelectorAll('.pn-customers-manager-html-multi-group');
            if (groupsNow.length > 1) {
              group.parentNode.removeChild(group);
            } else {
              // Keep at least one row, just clear its values
              var inputs = group.querySelectorAll('input, select, textarea');
              for (var ii = 0; ii < inputs.length; ii++) {
                if (inputs[ii].type === 'checkbox' || inputs[ii].type === 'radio') {
                  inputs[ii].checked = false;
                } else {
                  inputs[ii].value = '';
                }
              }
            }
            syncHtmlMulti(wrapper);
            return;
          }

          var addBtn = e.target.closest ? e.target.closest('.pn-customers-manager-html-multi-add-btn') : null;
          if (addBtn && wrapper.contains(addBtn)) {
            e.preventDefault();
            e.stopPropagation();
            var groupsAll = wrapper.querySelectorAll('.pn-customers-manager-html-multi-group');
            if (!groupsAll.length) return;
            var newGroup = groupsAll[0].cloneNode(true);
            var newInputs = newGroup.querySelectorAll('input, select, textarea');
            for (var ni = 0; ni < newInputs.length; ni++) {
              if (newInputs[ni].type === 'checkbox' || newInputs[ni].type === 'radio') {
                newInputs[ni].checked = false;
              } else if (newInputs[ni].tagName === 'SELECT') {
                for (var noi = 0; noi < newInputs[ni].options.length; noi++) {
                  newInputs[ni].options[noi].selected = false;
                }
              } else {
                newInputs[ni].value = '';
              }
              newInputs[ni].removeAttribute('id');
            }
            var lastGroup = groupsAll[groupsAll.length - 1];
            lastGroup.parentNode.insertBefore(newGroup, lastGroup.nextSibling);
            syncHtmlMulti(wrapper);
            return;
          }
        });
      })(wrappers[w]);
    }

    var fields = container.querySelectorAll('input[name], select[name], textarea[name]');
    for (var i = 0; i < fields.length; i++) {
      (function (el) {
        // Skip fields inside html_multi wrappers - handled above
        if (el.closest && el.closest('.pn-customers-manager-html-multi-wrapper')) return;

        var rawName = el.getAttribute('name');
        if (!rawName) return;
        var cfgKey = normaliseFieldKey(rawName);

        function onFieldChange() {
          if (!node.config) node.config = {};
          if (Array.isArray(node.config)) {
            var _obj = {};
            for (var _k in node.config) { if (node.config.hasOwnProperty(_k)) _obj[_k] = node.config[_k]; }
            node.config = _obj;
          }
          if (el.type === 'checkbox') {
            node.config[cfgKey] = el.checked ? 'on' : '';
          } else if (el.tagName === 'SELECT' && el.multiple) {
            var out = [];
            for (var oi = 0; oi < el.options.length; oi++) {
              if (el.options[oi].selected) out.push(el.options[oi].value);
            }
            node.config[cfgKey] = out;
          } else {
            node.config[cfgKey] = el.value;
          }
          state.dirty = true;
          if (typeof window.cm_pn_form_update === 'function') {
            window.cm_pn_form_update();
          }
          // Update button shortcode preview on any btn_ field change
          if (node.subtype === 'button' && cfgKey.indexOf('btn_') === 0) {
            updateButtonShortcode(node, container);
          }
          // Update form shortcode preview on any form_ field change
          if (node.subtype === 'form' && cfgKey.indexOf('form_') === 0) {
            updateFormShortcode(node, container);
          }
        }

        if (el.type === 'checkbox') {
          el.addEventListener('change', onFieldChange);
        } else if (el.tagName === 'SELECT') {
          // The custom pn_customers_manager_Selector fires jQuery .trigger('change')
          // which only dispatches through jQuery's event system, so native
          // addEventListener('change') won't catch it. Use jQuery when available;
          // fall back to native for environments without jQuery.
          if (window.jQuery) {
            jQuery(el).on('change', onFieldChange);
          } else {
            el.addEventListener('change', onFieldChange);
          }
        } else {
          el.addEventListener('input', onFieldChange);
        }
      })(fields[i]);
    }

    // Initial shortcode build for button nodes
    if (node.subtype === 'button') {
      updateButtonShortcode(node, container);
    }

    // Chatbot shortcode preview
    if (node.subtype === 'chatbot') {
      updateChatbotShortcode(node, container);
    }

    // Form field editor for form nodes
    if (node.subtype === 'form') {
      initFormFieldEditor(node, container);
      updateFormShortcode(node, container);

      // Toggle fullscreen background color field visibility
      var modeSelect = container.querySelector('[name="form_display_mode"]');
      var bgField = container.querySelector('[name="form_fullscreen_bg"]');
      var bgWrapper = bgField ? bgField.closest('.pn-customers-manager-input-wrapper') : null;
      function toggleBgField() {
        if (bgWrapper) bgWrapper.style.display = (modeSelect && modeSelect.value === 'fullscreen') ? '' : 'none';
      }
      if (modeSelect) {
        // Use jQuery when available so the custom selector plugin's
        // jQuery-triggered change events are captured.
        if (window.jQuery) {
          jQuery(modeSelect).on('change', toggleBgField);
        } else {
          modeSelect.addEventListener('change', toggleBgField);
        }
      }
      toggleBgField();
    }

    // Toggle delay fields visibility inside wa_meta_templates html_multi rows
    // based on the trigger select value (only after_delay and on_inactivity need delay).
    (function initTemplateDelayToggle() {
      var templateWrapper = container.querySelector('.pn-customers-manager-html-multi-wrapper');
      if (!templateWrapper) return;
      var probe = templateWrapper.querySelector('select[name="wa_meta_template_trigger"]');
      if (!probe) return;

      // Show or hide an element AND its custom Selector wrapper (if any) and preceding label.
      function setFieldVisible(el, visible) {
        var display = visible ? '' : 'none';
        el.style.display = display;
        // The preceding sibling is the <label> rendered by html_multi.
        var prev = el.previousElementSibling;
        if (prev && prev.tagName === 'LABEL') prev.style.display = display;
        // The custom Selector plugin inserts a .pn-customers-manager-selector div
        // immediately after the native <select>. Hide it too.
        var next = el.nextElementSibling;
        if (next && next.classList && next.classList.contains('pn-customers-manager-selector')) {
          next.style.display = display;
        }
      }

      function toggleDelayFieldsInGroup(group) {
        var triggerSel = group.querySelector('select[name="wa_meta_template_trigger"]');
        if (!triggerSel) return;
        var show = (triggerSel.value === 'after_delay' || triggerSel.value === 'on_inactivity');
        var targets = group.querySelectorAll(
          '[name="wa_meta_template_delay"], [name="wa_meta_template_delay_unit"]'
        );
        for (var d = 0; d < targets.length; d++) setFieldVisible(targets[d], show);
      }

      function toggleAllGroups() {
        var groups = templateWrapper.querySelectorAll('.pn-customers-manager-html-multi-group');
        for (var g = 0; g < groups.length; g++) toggleDelayFieldsInGroup(groups[g]);
      }

      // Delegated native change (fires for plain selects).
      templateWrapper.addEventListener('change', function (e) {
        if (e.target && e.target.name === 'wa_meta_template_trigger') {
          toggleDelayFieldsInGroup(e.target.closest('.pn-customers-manager-html-multi-group'));
        }
      });
      // jQuery-delegated change (fires for the custom Selector plugin).
      if (window.jQuery) {
        jQuery(templateWrapper).on('change', 'select[name="wa_meta_template_trigger"]', function () {
          toggleDelayFieldsInGroup(jQuery(this).closest('.pn-customers-manager-html-multi-group')[0]);
        });
      }

      // Re-apply toggle whenever rows are added (observe DOM mutations).
      var observer = new MutationObserver(function () { toggleAllGroups(); });
      observer.observe(templateWrapper, { childList: true, subtree: true });

      // Initial toggle.
      toggleAllGroups();
    })();

    // Initialize select_multi_ordered inputs
    initSelectMultiOrdered(container);

    // Initialize template variables builder
    initTemplateVarsBuilder(container);

    // Bind schedule grid events for whatsapp_ai nodes
    bindScheduleGridEvents(node, container);
  }

  /**
   * Initialize template variables builder for dynamic variable management.
   */
  function initTemplateVarsBuilder(container) {
    var builders = container.querySelectorAll('.pn-customers-manager-template-vars-builder');
    for (var b = 0; b < builders.length; b++) {
      (function(builder) {
        var hidden = builder.querySelector('.pn-cm-vars-hidden');
        if (!hidden) return;

        function syncToHidofn() {
          var rows = builder.querySelectorAll('.pn-cm-var-row');
          var data = [];
          for (var i = 0; i < rows.length; i++) {
            var key = rows[i].querySelector('.pn-cm-var-key').value.trim();
            var field = rows[i].querySelector('.pn-cm-var-field').value;
            if (key && field) {
              data.push({key: key, field: field});
            }
          }
          hidden.value = JSON.stringify(data);
        }

        function addRow() {
          var rowsContainer = builder.querySelector('.pn-cm-vars-rows');
          var newRow = document.createElement('div');
          newRow.className = 'pn-cm-var-row';
          newRow.innerHTML = rowsContainer.querySelector('.pn-cm-var-row').innerHTML;
          // Clear values
          newRow.querySelector('.pn-cm-var-key').value = '';
          newRow.querySelector('.pn-cm-var-field').value = '';
          rowsContainer.appendChild(newRow);
          bindRowEvents(newRow);
          syncToHidofn();
        }

        function removeRow(row) {
          var rowsContainer = builder.querySelector('.pn-cm-vars-rows');
          if (rowsContainer.querySelectorAll('.pn-cm-var-row').length > 1) {
            row.parentNode.removeChild(row);
            syncToHidofn();
          }
        }

        function moveRow(row, direction) {
          var sibling = direction === 'up' ? row.previousElementSibling : row.nextElementSibling;
          if (sibling && sibling.classList.contains('pn-cm-var-row')) {
            if (direction === 'up') {
              row.parentNode.insertBefore(row, sibling);
            } else {
              row.parentNode.insertBefore(sibling, row);
            }
            syncToHidofn();
          }
        }

        function bindRowEvents(row) {
          row.querySelector('.pn-cm-var-key').addEventListener('input', syncToHidofn);
          row.querySelector('.pn-cm-var-field').addEventListener('change', syncToHidofn);
          row.querySelector('.pn-cm-var-remove').addEventListener('click', function() {
            removeRow(row);
          });
          row.querySelector('.pn-cm-var-move-up').addEventListener('click', function() {
            moveRow(row, 'up');
          });
          row.querySelector('.pn-cm-var-move-down').addEventListener('click', function() {
            moveRow(row, 'down');
          });
        }

        // Bind existing rows
        var existingRows = builder.querySelectorAll('.pn-cm-var-row');
        for (var i = 0; i < existingRows.length; i++) {
          bindRowEvents(existingRows[i]);
        }

        // Bind add button
        builder.querySelector('.pn-cm-var-add').addEventListener('click', addRow);
      })(builders[b]);
    }
  }

  /**
   * Initialize select_multi_ordered inputs to sync selected values to hidden field as JSON.
   */
  function initSelectMultiOrdered(container) {
    var selects = container.querySelectorAll('.pn-customers-manager-select-multi-ordered-display');
    for (var s = 0; s < selects.length; s++) {
      (function(select) {
        function syncToHidofn() {
          var target = select.getAttribute('data-target');
          if (!target) return;
          var hidden = container.querySelector('#' + target);
          if (!hidden) return;

          var selectedValues = [];
          for (var i = 0; i < select.options.length; i++) {
            if (select.options[i].selected) {
              selectedValues.push(select.options[i].value);
            }
          }
          hidden.value = JSON.stringify(selectedValues);
        }

        select.addEventListener('change', syncToHidofn);
        // Sync initial state
        syncToHidofn();
      })(selects[s]);
    }
  }

  /**
   * Bind change events on the schedule days grid(s) to sync back to node.config.
   */
  function bindScheduleGridEvents(node, container) {
    var grids = container.querySelectorAll('.pn-cm-schedule-grid');
    for (var gi = 0; gi < grids.length; gi++) {
      (function (grid) {
        var prefix = grid.getAttribute('data-prefix') || 'wa';

        grid.addEventListener('change', function () {
          syncScheduleGridSingle(node, grid, prefix);
          state.dirty = true;
        });
        grid.addEventListener('input', function (e) {
          if (e.target && (e.target.classList.contains('pn-cm-schedule-from') || e.target.classList.contains('pn-cm-schedule-to'))) {
            syncScheduleGridSingle(node, grid, prefix);
            state.dirty = true;
          }
        });
      })(grids[gi]);
    }

    // Mutual exclusion: off-hours message vs allow-client-initiated
    var prefixes = ['wa', 'ig'];
    for (var pi = 0; pi < prefixes.length; pi++) {
      (function (px) {
        var offhoursCheckbox = container.querySelector('[name="' + px + '_schedule_offhours_message_enabled"]');
        var clientCheckbox   = container.querySelector('[name="' + px + '_schedule_allow_client_initiated"]');
        if (!offhoursCheckbox || !clientCheckbox) return;

        offhoursCheckbox.addEventListener('change', function () {
          if (offhoursCheckbox.checked && clientCheckbox.checked) {
            clientCheckbox.checked = false;
            clientCheckbox.dispatchEvent(new Event('change', { bubbles: true }));
          }
        });
        clientCheckbox.addEventListener('change', function () {
          if (clientCheckbox.checked && offhoursCheckbox.checked) {
            offhoursCheckbox.checked = false;
            offhoursCheckbox.dispatchEvent(new Event('change', { bubbles: true }));
          }
        });
      })(prefixes[pi]);
    }
  }

  /* ======== Button shortcode preview ======== */
  var BTN_SHORTCODE_DEFAULTS = {
    btn_text: '',
    btn_url: '#',
    btn_target_blank: false,
    btn_nofollow: false,
    btn_style: 'solid',
    btn_color: '',
    btn_text_color: '',
    btn_size: 'medium',
    btn_align: 'center',
    btn_icon: '',
    btn_icon_position: 'left',
    btn_use_image: false,
    btn_image: '',
    btn_track_clicks: false,
    btn_source: '',
  };

  // Map config key → shortcode attribute name
  var BTN_ATTR_MAP = {
    btn_text: 'text',
    btn_url: 'url',
    btn_target_blank: 'target_blank',
    btn_nofollow: 'nofollow',
    btn_style: 'style',
    btn_color: 'color',
    btn_text_color: 'text_color',
    btn_size: 'size',
    btn_align: 'align',
    btn_icon: 'icon',
    btn_icon_position: 'icon_position',
    btn_use_image: 'use_image',
    btn_image: 'image',
    btn_track_clicks: 'track_clicks',
    btn_source: 'source',
  };

  function updateButtonShortcode(node, container) {
    var input = container.querySelector('#pn-cm-fb-btn-shortcode');
    if (!input) return;

    var conf = node.config || {};
    var parts = [];

    for (var key in BTN_ATTR_MAP) {
      if (!BTN_ATTR_MAP.hasOwnProperty(key)) continue;
      var val = conf[key] !== undefined ? conf[key] : BTN_SHORTCODE_DEFAULTS[key];
      var off = BTN_SHORTCODE_DEFAULTS[key];

      // Normalise booleans / checkbox values
      if (typeof off === 'boolean') {
        var boolVal = !!val && val !== '0' && val !== 'off' && val !== '';
        if (boolVal === off) continue; // skip default
        val = boolVal ? '1' : '0';
      } else {
        if (String(val) === String(off) || val === '' || val === undefined) continue;
      }

      parts.push(BTN_ATTR_MAP[key] + '="' + String(val).replace(/"/g, '&quot;') + '"');
    }

    if (conf.btn_track_clicks && conf.btn_track_clicks !== '0' && conf.btn_track_clicks !== 'off') { parts.push('funnel_id="' + state.funnelId + '"'); parts.push('node_id="' + node.id + '"'); }
    var shortcode = '[pn-customers-manager-button' + (parts.length ? ' ' + parts.join(' ') : '') + ']';
      shortcode = '[pn-customers-manager-button' + (parts.length ? ' ' + parts.join(' ') : '') + ']';
    input.value = shortcode;

    // Sync copy-text attribute so the global .pn-customers-manager-btn-copy handler works
    var copyBtn = container.querySelector('#pn-cm-fb-btn-shortcode-copy');
    if (copyBtn) {
      copyBtn.setAttribute('data-pn-customers-manager-copy-text', shortcode);
    }
  }

  /**
   * Update the shortcode quick-copy in the props panel sidebar.
   */
  function updatePropsShortcode(node) {
    if (!propsShortcodeInput || !propsShortcodeCopy) return;

    var shortcode = '';
    if (node.subtype === 'button') {
      var conf = node.config || {};
      var parts = [];
      for (var key in BTN_ATTR_MAP) {
        if (!BTN_ATTR_MAP.hasOwnProperty(key)) continue;
        var val = conf[key] !== undefined ? conf[key] : BTN_SHORTCODE_DEFAULTS[key];
        var off = BTN_SHORTCODE_DEFAULTS[key];
        if (typeof off === 'boolean') {
          var boolVal = !!val && val !== '0' && val !== 'off' && val !== '';
          if (boolVal === off) continue;
          val = boolVal ? '1' : '0';
        } else {
          if (String(val) === String(off) || val === '' || val === undefined) continue;
        }
        parts.push(BTN_ATTR_MAP[key] + '="' + String(val).replace(/"/g, '&quot;') + '"');
      }
      if (conf.btn_track_clicks && conf.btn_track_clicks !== '0' && conf.btn_track_clicks !== 'off') { parts.push('funnel_id="' + state.funnelId + '"'); parts.push('node_id="' + node.id + '"'); }
      shortcode = '[pn-customers-manager-button' + (parts.length ? ' ' + parts.join(' ') : '') + ']';
    } else if (node.subtype === 'whatsapp') {
      var wconf = node.config || {};
      shortcode = '[pn-customers-manager-whatsapp-button funnel_id="' + state.funnelId + '" node_id="' + node.id + '" source="' + String(wconf.wa_source || 'landing').replace(/"/g, '') + '"]';
    } else if (node.subtype === 'form') {
      shortcode = '[pn-customers-manager-funnel-form funnel_id="' + state.funnelId + '" node_id="' + node.id + '"]';
    } else if (node.subtype === 'chatbot') {
      shortcode = '[pn-customers-manager-chatbot funnel_id="' + state.funnelId + '" node_id="' + node.id + '"]';
    }

    propsShortcodeInput.value = shortcode;
    propsShortcodeCopy.setAttribute('data-pn-customers-manager-copy-text', shortcode);
  }

  /**
   * Initialise wp.media image upload buttons inside a dynamically loaded container.
   * The global forms JS skips this when no .pn-customers-manager-image-btn exists at page load.
   */
  function initImageUploads(container, node) {
    if (typeof wp === 'undefined' || !wp.media) return;

    var btns = container.querySelectorAll('.pn-customers-manager-image-btn');
    if (!btns.length) return;

    btns.forEach(function (btn) {
      if (btn._pnCmMediaBound) return; // prevent double-bind
      btn._pnCmMediaBound = true;

      btn.addEventListener('click', function (e) {
        e.preventDefault();

        var block = btn.closest('.pn-customers-manager-images-block');
        if (!block) return;

        var imagesDiv   = block.querySelector('.pn-customers-manager-images');
        var hiddenInput = block.querySelector('.pn-customers-manager-image-input');
        var isMultiple  = block.getAttribute('data-pn-customers-manager-multiple') === 'true';

        var frame = wp.media({
          title: isMultiple ? i18n.mediaSelectImages : i18n.mediaSelectImage,
          library: { type: 'image' },
          multiple: isMultiple,
        });

        frame.on('select', function () {
          var selection = frame.state().get('selection').toJSON();
          var ids = [];
          if (imagesDiv) imagesDiv.innerHTML = '';

          for (var s = 0; s < selection.length; s++) {
            ids.push(selection[s].id);
            if (imagesDiv) {
              var img = document.createElement('img');
              img.src = selection[s].sizes && selection[s].sizes.thumbnail
                ? selection[s].sizes.thumbnail.url
                : selection[s].url;
              imagesDiv.appendChild(img);
            }
          }

          if (hiddenInput) {
            var key = hiddenInput.getAttribute('name');
            var val = ids.join(',');
            hiddenInput.value = val;

            // Write directly to node config
            if (node && key) {
              if (!node.config) node.config = {};
              node.config[key] = val;
              state.dirty = true;

              // Update shortcode preview for button nodes
              if (node.subtype === 'button') {
                updateButtonShortcode(node, container);
              }
            }
          }
        });

        frame.open();
      });
    });
  }

  /**
   * Restore image thumbnails for image fields that already have a saved value.
   * Called after populateSettingsFields so hidden inputs have their IDs set.
   */
  function restoreImagePreviews(container) {
    if (typeof wp === 'undefined' || !wp.media) return;

    var imageInputs = container.querySelectorAll('.pn-customers-manager-image-input');
    for (var j = 0; j < imageInputs.length; j++) {
      (function (input) {
        if (!input.value) return;
        var block = input.closest('.pn-customers-manager-images-block');
        if (!block) return;
        var imagesDiv = block.querySelector('.pn-customers-manager-images');
        if (!imagesDiv || imagesDiv.children.length) return;

        var ids = input.value.split(',');
        for (var k = 0; k < ids.length; k++) {
          var attId = parseInt(ids[k], 10);
          if (!attId) continue;
          var attachment = wp.media.attachment(attId);
          attachment.fetch().then(function () {
            var url = (attachment.get('sizes') && attachment.get('sizes').thumbnail)
              ? attachment.get('sizes').thumbnail.url
              : attachment.get('url');
            if (url && imagesDiv) {
              var img = document.createElement('img');
              img.src = url;
              imagesDiv.appendChild(img);
            }
          });
        }
      })(imageInputs[j]);
    }
  }

  /* ======== Form field editor ======== */

  var FORM_FIELD_TYPES = [
    { value: 'text',     label: i18n.formTypeText },
    { value: 'email',    label: i18n.formTypeEmail },
    { value: 'number',   label: i18n.formTypeNumber },
    { value: 'tel',      label: i18n.formTypeTel },
    { value: 'url',      label: i18n.formTypeUrl },
    { value: 'date',     label: i18n.formTypeDate },
    { value: 'textarea', label: i18n.formTypeTextarea },
    { value: 'select',   label: i18n.formTypeSelect },
    { value: 'checkbox', label: i18n.formTypeCheckbox },
    { value: 'radio',    label: i18n.formTypeRadio },
    { value: 'file',     label: i18n.formTypeFile },
    { value: 'info',     label: i18n.formTypeInfo },
  ];

  function initFormFieldEditor(node, container) {
    if (!node.config) node.config = {};
    if (!Array.isArray(node.config.form_fields)) {
      node.config.form_fields = [];
    }

    var editorEl = container.querySelector('#pn-cm-fb-form-fields-editor');
    if (!editorEl) return;

    var listEl = editorEl.querySelector('.pn-cm-fb-form-fields-list');
    var addBtn = editorEl.querySelector('.pn-cm-fb-form-add-field-btn');

    function renderFields() {
      listEl.innerHTML = '';
      for (var fi = 0; fi < node.config.form_fields.length; fi++) {
        listEl.appendChild(createFieldRow(node.config.form_fields[fi], fi));
      }
    }

    function syncAndRender() {
      state.dirty = true;
      updateFormShortcode(node, container);
    }

    function createFieldRow(field, index) {
      var row = document.createElement('div');
      row.className = 'pn-cm-fb-form-field-row';
      row.setAttribute('draggable', 'true');
      row.setAttribute('data-field-index', index);

      // Drag handle
      var handle = document.createElement('span');
      handle.className = 'pn-cm-fb-form-field-handle material-icons-outlined';
      handle.textContent = 'drag_indicator';
      row.appendChild(handle);

      var content = document.createElement('div');
      content.className = 'pn-cm-fb-form-field-content';

      // Top row: label + type + required
      var topRow = document.createElement('div');
      topRow.className = 'pn-cm-fb-form-field-top';

      // Label input
      var labelInput = document.createElement('input');
      labelInput.type = 'text';
      labelInput.className = 'pn-customers-manager-input pn-cm-fb-form-field-label';
      labelInput.value = field.label || '';
      labelInput.placeholder = i18n.formFieldLabel;
      labelInput.addEventListener('input', function() {
        field.label = labelInput.value;
        syncAndRender();
      });
      topRow.appendChild(labelInput);

      // Type select
      var typeSelect = document.createElement('select');
      typeSelect.className = 'pn-customers-manager-select pn-cm-fb-form-field-type';
      for (var ti = 0; ti < FORM_FIELD_TYPES.length; ti++) {
        var opt = document.createElement('option');
        opt.value = FORM_FIELD_TYPES[ti].value;
        opt.textContent = FORM_FIELD_TYPES[ti].label;
        if (field.type === FORM_FIELD_TYPES[ti].value) opt.selected = true;
        typeSelect.appendChild(opt);
      }
      typeSelect.addEventListener('change', function() {
        field.type = typeSelect.value;
        toggleOptionsFrsibility();
        syncAndRender();
      });
      topRow.appendChild(typeSelect);

      // Required checkbox
      var reqLabel = document.createElement('label');
      reqLabel.className = 'pn-cm-fb-form-field-req-label';
      var reqCheck = document.createElement('input');
      reqCheck.type = 'checkbox';
      reqCheck.checked = !!field.required;
      reqCheck.addEventListener('change', function() {
        field.required = reqCheck.checked;
        syncAndRender();
      });
      reqLabel.appendChild(reqCheck);
      reqLabel.appendChild(document.createTextNode(' ' + (i18n.formFieldRequired)));
      topRow.appendChild(reqLabel);

      content.appendChild(topRow);

      // Bottom row: placeholder + options
      var bottomRow = document.createElement('div');
      bottomRow.className = 'pn-cm-fb-form-field-bottom';

      var phInput = document.createElement('input');
      phInput.type = 'text';
      phInput.className = 'pn-customers-manager-input pn-cm-fb-form-field-placeholder';
      phInput.value = field.placeholder || '';
      phInput.placeholder = i18n.formFieldPlaceholder;
      phInput.addEventListener('input', function() {
        field.placeholder = phInput.value;
        syncAndRender();
      });
      bottomRow.appendChild(phInput);

      content.appendChild(bottomRow);

      // Options manager (visible only for select/radio)
      var optionsWrap = document.createElement('div');
      optionsWrap.className = 'pn-cm-fb-form-field-options-wrap';

      var optionsLabel = document.createElement('small');
      optionsLabel.textContent = i18n.formFieldOptions;
      optionsWrap.appendChild(optionsLabel);

      var optionsList = document.createElement('div');
      optionsList.className = 'pn-cm-fb-form-field-options-list';
      optionsWrap.appendChild(optionsList);

      // Parse existing options into array of {value, label}.
      // Supports both legacy "value|label\n..." string format
      // and new [{value,label},...] array format.
      function parseFieldOptions(raw) {
        if (!raw) return [];
        // New array format
        if (Array.isArray(raw)) {
          var result = [];
          for (var ai = 0; ai < raw.length; ai++) {
            if (raw[ai] && typeof raw[ai] === 'object') {
              result.push({ value: raw[ai].value || '', label: raw[ai].label || '' });
            }
          }
          return result;
        }
        // Legacy string format
        if (typeof raw !== 'string') return [];
        var lines = raw.split(/\r?\n/);
        var result2 = [];
        for (var li = 0; li < lines.length; li++) {
          var line = lines[li].trim();
          if (line === '') continue;
          if (line.indexOf('|') !== -1) {
            var parts = line.split('|');
            result2.push({ value: parts[0].trim(), label: parts.slice(1).join('|').trim() });
          } else {
            result2.push({ value: line, label: line });
          }
        }
        return result2;
      }

      var fieldOptions = parseFieldOptions(field.options);

      function syncFieldOptions() {
        // Store as array of {value, label} objects - avoids newline parsing issues
        var out = [];
        for (var si = 0; si < fieldOptions.length; si++) {
          out.push({ value: fieldOptions[si].value, label: fieldOptions[si].label });
        }
        field.options = out;
        syncAndRender();
      }

      function renderOptionRows() {
        optionsList.innerHTML = '';
        for (var oi = 0; oi < fieldOptions.length; oi++) {
          optionsList.appendChild(createOptionRow(oi));
        }
      }

      function createOptionRow(optIdx) {
        var optRow = document.createElement('div');
        optRow.className = 'pn-cm-fb-opt-row';
        optRow.setAttribute('draggable', 'true');
        optRow.setAttribute('data-opt-index', optIdx);

        var optHandle = document.createElement('span');
        optHandle.className = 'pn-cm-fb-opt-handle material-icons-outlined';
        optHandle.textContent = 'drag_indicator';
        optRow.appendChild(optHandle);

        var optValInput = document.createElement('input');
        optValInput.type = 'text';
        optValInput.className = 'pn-customers-manager-input pn-cm-fb-opt-value';
        optValInput.value = fieldOptions[optIdx].value;
        optValInput.placeholder = i18n.formOptValue;
        optValInput.addEventListener('input', function() {
          fieldOptions[optIdx].value = optValInput.value;
          syncFieldOptions();
        });
        optRow.appendChild(optValInput);

        var optLblInput = document.createElement('input');
        optLblInput.type = 'text';
        optLblInput.className = 'pn-customers-manager-input pn-cm-fb-opt-label';
        optLblInput.value = fieldOptions[optIdx].label;
        optLblInput.placeholder = i18n.formOptLabel;
        optLblInput.addEventListener('input', function() {
          fieldOptions[optIdx].label = optLblInput.value;
          syncFieldOptions();
        });
        optRow.appendChild(optLblInput);

        var optRemove = document.createElement('button');
        optRemove.type = 'button';
        optRemove.className = 'pn-cm-fb-opt-remove';
        optRemove.title = i18n.formFieldRemove;
        optRemove.innerHTML = '<span class="material-icons-outlined">close</span>';
        optRemove.addEventListener('click', function() {
          fieldOptions.splice(optIdx, 1);
          renderOptionRows();
          syncFieldOptions();
        });
        optRow.appendChild(optRemove);

        // Drag reorder
        optRow.addEventListener('dragstart', function(e) {
          e.stopPropagation(); // prevent parent field row drag
          e.dataTransfer.effectAllowed = 'move';
          e.dataTransfer.setData('text/pn-cm-fb-opt-idx', String(optIdx));
          optRow.classList.add('dragging');
        });
        optRow.addEventListener('dragend', function() {
          optRow.classList.remove('dragging');
        });
        optRow.addEventListener('dragover', function(e) {
          e.preventDefault();
          e.stopPropagation();
          e.dataTransfer.dropEffect = 'move';
        });
        optRow.addEventListener('drop', function(e) {
          e.preventDefault();
          e.stopPropagation();
          var fromIdx = parseInt(e.dataTransfer.getData('text/pn-cm-fb-opt-idx'), 10);
          var toIdx = optIdx;
          if (isNaN(fromIdx) || fromIdx === toIdx) return;
          var moved = fieldOptions.splice(fromIdx, 1)[0];
          fieldOptions.splice(toIdx, 0, moved);
          renderOptionRows();
          syncFieldOptions();
        });

        return optRow;
      }

      var optAddBtn = document.createElement('button');
      optAddBtn.type = 'button';
      optAddBtn.className = 'pn-cm-fb-opt-add pn-cm-fb-btn pn-cm-fb-btn-transparent';
      optAddBtn.innerHTML = '<span class="material-icons-outlined" style="font-size:16px;vertical-align:middle">add</span> ' + (i18n.formAddOption);
      optAddBtn.addEventListener('click', function() {
        fieldOptions.push({ value: '', label: '' });
        renderOptionRows();
        syncFieldOptions();
        // Focus the new value input
        var lastRow = optionsList.lastElementChild;
        if (lastRow) {
          var inp = lastRow.querySelector('.pn-cm-fb-opt-value');
          if (inp) inp.focus();
        }
      });
      optionsWrap.appendChild(optAddBtn);

      renderOptionRows();

      content.appendChild(optionsWrap);

      // Content textarea (visible only for info type)
      var contentWrap = document.createElement('div');
      contentWrap.className = 'pn-cm-fb-form-field-content-wrap';

      var contentLbl = document.createElement('small');
      contentLbl.textContent = i18n.formFieldContent;
      contentWrap.appendChild(contentLbl);

      var contentTextarea = document.createElement('textarea');
      contentTextarea.className = 'pn-customers-manager-input pn-cm-fb-form-field-content-text';
      contentTextarea.rows = 3;
      contentTextarea.value = field.content || '';
      contentTextarea.addEventListener('input', function() {
        field.content = contentTextarea.value;
        syncAndRender();
      });
      contentWrap.appendChild(contentTextarea);

      content.appendChild(contentWrap);

      row.appendChild(content);

      // Remove button
      var removeBtn = document.createElement('button');
      removeBtn.type = 'button';
      removeBtn.className = 'pn-cm-fb-form-field-remove';
      removeBtn.title = i18n.formFieldRemove;
      removeBtn.innerHTML = '<span class="material-icons-outlined">delete</span>';
      removeBtn.addEventListener('click', function() {
        node.config.form_fields.splice(index, 1);
        renderFields();
        syncAndRender();
      });
      row.appendChild(removeBtn);

      function toggleOptionsFrsibility() {
        var isSelectRadio = field.type === 'select' || field.type === 'radio';
        var isInfo = field.type === 'info';
        var isFile = field.type === 'file';

        optionsWrap.style.display = isSelectRadio ? '' : 'none';
        contentWrap.style.display = isInfo ? '' : 'none';
        reqLabel.style.display = isInfo ? 'none' : '';
        bottomRow.style.display = isInfo ? 'none' : '';

        // Relabel placeholder for file fields
        if (isFile) {
          phInput.placeholder = i18n.formFieldAcceptTypes;
        } else {
          phInput.placeholder = i18n.formFieldPlaceholder;
        }
      }
      toggleOptionsFrsibility();

      // Drag events for reorder
      row.addEventListener('dragstart', function(e) {
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/pn-cm-fb-field-idx', String(index));
        row.classList.add('dragging');
      });
      row.addEventListener('dragend', function() {
        row.classList.remove('dragging');
      });
      row.addEventListener('dragover', function(e) {
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
      });
      row.addEventListener('drop', function(e) {
        e.preventDefault();
        var fromIdx = parseInt(e.dataTransfer.getData('text/pn-cm-fb-field-idx'), 10);
        var toIdx = index;
        if (isNaN(fromIdx) || fromIdx === toIdx) return;
        var moved = node.config.form_fields.splice(fromIdx, 1)[0];
        node.config.form_fields.splice(toIdx, 0, moved);
        renderFields();
        syncAndRender();
      });

      return row;
    }

    // Add field button
    if (addBtn) {
      addBtn.addEventListener('click', function() {
        node.config.form_fields.push({
          id: 'field_' + Date.now(),
          label: '',
          type: 'text',
          placeholder: '',
          required: false,
          options: '',
          content: '',
        });
        renderFields();
        syncAndRender();
      });
    }

    renderFields();
  }

  function updateFormShortcode(node, container) {
    var input = container.querySelector('#pn-cm-fb-form-shortcode');
    if (!input) return;

    var shortcode = '[pn-customers-manager-funnel-form funnel_id="' + state.funnelId + '" node_id="' + node.id + '"]';
    input.value = shortcode;

    var copyBtn = container.querySelector('#pn-cm-fb-form-shortcode-copy');
    if (copyBtn) {
      copyBtn.setAttribute('data-pn-customers-manager-copy-text', shortcode);
    }
  }

  function updateChatbotShortcode(node, container) {
    var shortcode = '[pn-customers-manager-chatbot funnel_id="' + state.funnelId + '" node_id="' + node.id + '"]';

    // Inline shortcode preview
    var inlineInput = container.querySelector('#pn-cm-fb-cb-shortcode');
    if (inlineInput) {
      inlineInput.value = shortcode;
    }
    var inlineCopy = container.querySelector('#pn-cm-fb-cb-shortcode-copy');
    if (inlineCopy) {
      inlineCopy.setAttribute('data-pn-customers-manager-copy-text', shortcode);
    }

    // Full page shortcode preview
    var fpInput = container.querySelector('#pn-cm-fb-cb-shortcode-fp');
    if (fpInput) {
      fpInput.value = shortcode;
    }
    var fpCopy = container.querySelector('#pn-cm-fb-cb-shortcode-fp-copy');
    if (fpCopy) {
      fpCopy.setAttribute('data-pn-customers-manager-copy-text', shortcode);
    }
  }

  /* ======== Toggle Active ======== */
  function toggleFunnelActive() {
    if (!state.funnelId) return;

    btnToggleActive.disabled = true;
    showTopbarLoader();

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_funnel_toggle_active');
    formData.append('pn_cm_funnel_id', state.funnelId);
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);

    fetch(cfg.ajaxUrl, { method: 'POST', body: formData })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        btnToggleActive.disabled = false;
        hideTopbarLoader();
        if (res.error_key) {
          btnToggleActive.checked = !btnToggleActive.checked;
          pn_customers_manager_get_main_message(res.error_content || i18n.loadError, 'error');
        }
      })
      .catch(function () {
        btnToggleActive.disabled = false;
        hideTopbarLoader();
        btnToggleActive.checked = !btnToggleActive.checked;
        pn_customers_manager_get_main_message(i18n.toggleStatusError, 'error');
      });
  }

  /* ======== Export / Import ======== */
  function exportFunnel() {
    if (!state.funnelId) {
      pn_customers_manager_get_main_message(i18n.noFunnelExport, 'error');
      return;
    }

    var formData = new FormData();
    formData.append('action', 'pn_customers_manager_ajax');
    formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
    formData.append('pn_customers_manager_ajax_type', 'pn_cm_funnel_builder_export');
    formData.append('pn_cm_funnel_id', state.funnelId);

    fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData,
    })
      .then(function (response) { return response.json(); })
      .then(function (res) {
        if (res.error_key) {
          pn_customers_manager_get_main_message(res.error_content || i18n.exportError, 'error');
          return;
        }

        var blob = new Blob([JSON.stringify(res, null, 2)], { type: 'application/json' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        var title = (res.title || 'funnel').replace(/[^a-zA-Z0-9_-]/g, '_').toLowerCase();
        var date = new Date().toISOString().slice(0, 10);
        a.href = url;
        a.download = 'pn-cm-funnel-' + title + '-' + date + '.json';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
      })
      .catch(function () {
        pn_customers_manager_get_main_message(i18n.exportError, 'error');
      });
  }

  function handleImportFile() {
    var file = importFileInput && importFileInput.files[0];
    if (!file) return;

    var reader = new FileReader();
    reader.onload = function (e) {
      // Reset file input so the same file can be re-selected
      if (importFileInput) importFileInput.value = '';

      var data;
      try {
        data = JSON.parse(e.target.result);
      } catch (err) {
        pn_customers_manager_get_main_message(i18n.invalidFile, 'error');
        return;
      }

      if (!data || data.pn_cm_export_type !== 'funnel') {
        pn_customers_manager_get_main_message(i18n.invalidFile, 'error');
        return;
      }

      if (!confirm(i18n.confirmImport)) {
        return;
      }

      var formData = new FormData();
      formData.append('action', 'pn_customers_manager_ajax');
      formData.append('pn_customers_manager_ajax_nonce', cfg.nonce);
      formData.append('pn_customers_manager_ajax_type', 'pn_cm_funnel_builder_import');
      formData.append('import_data', JSON.stringify(data));

      fetch(cfg.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: formData,
      })
        .then(function (response) { return response.json(); })
        .then(function (res) {
          if (res.error_key) {
            pn_customers_manager_get_main_message(res.error_content || i18n.importError, 'error');
            return;
          }

          pn_customers_manager_get_main_message(i18n.importSuccess);
          if (res.funnel_url) {
            window.location.href = res.funnel_url;
          }
        })
        .catch(function () {
          pn_customers_manager_get_main_message(i18n.importError, 'error');
        });
    };
    reader.readAsText(file);
  }

  /* ======== Export / Import Node ======== */
  function exportNode() {
    if (!state.selectedNode) {
      pn_customers_manager_get_main_message(i18n.noNodeSelected, 'error');
      return;
    }

    var node = findNode(state.selectedNode);
    if (!node) return;

    var nodeExport = {
      pn_cm_export_type: 'node',
      version: '1.0',
      node: JSON.parse(JSON.stringify(node)),
    };

    // Remove position so it doesn't overlap when imported
    delete nodeExport.node.id;

    var blob = new Blob([JSON.stringify(nodeExport, null, 2)], { type: 'application/json' });
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');
    var funnelName = (funnelSelect && funnelSelect.options[funnelSelect.selectedInofx])
      ? funnelSelect.options[funnelSelect.selectedInofx].text : '';
    funnelName = funnelName.replace(/[^a-zA-Z0-9_-]/g, '_').toLowerCase();
    var nodeName = (node.label || node.subtype || node.type || 'node').replace(/[^a-zA-Z0-9_-]/g, '_').toLowerCase();
    var date = new Date().toISOString().slice(0, 10);
    a.href = url;
    a.download = 'pn-cm-node-' + (funnelName ? funnelName + '-' : '') + nodeName + '-' + date + '.json';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  }

  function handleImportNodeFile() {
    var file = importNodeFileInput && importNodeFileInput.files[0];
    if (!file) return;

    var reader = new FileReader();
    reader.onload = function (e) {
      if (importNodeFileInput) importNodeFileInput.value = '';

      var data;
      try {
        data = JSON.parse(e.target.result);
      } catch (err) {
        pn_customers_manager_get_main_message(i18n.invalidFile, 'error');
        return;
      }

      if (!data || data.pn_cm_export_type !== 'node' || !data.node) {
        pn_customers_manager_get_main_message(i18n.invalidNodeFile, 'error');
        return;
      }

      var nodeData = data.node;
      // Assign a new unique ID
      nodeData.id = 'node_' + state.nextId++;
      // Offset position slightly so it doesn't overlap an existing node
      nodeData.x = (nodeData.x || 100) + 40;
      nodeData.y = (nodeData.y || 100) + 40;

      addNode(nodeData);
      saveCanvas();
      pn_customers_manager_get_main_message(i18n.nodeImported);
    };
    reader.readAsText(file);
  }

  /* ======== Boot ======== */
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
