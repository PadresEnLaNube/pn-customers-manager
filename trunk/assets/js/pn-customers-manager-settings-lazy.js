/**
 * pn-customers-manager – Lazy settings sections.
 *
 * Settings pages render only the header of each collapsible Forms section
 * plus the official Data loader. The first time a section is opened, its
 * fields are fetched by AJAX and injected; saving does NOT load unopened sections first: they hold no edits, and the server only writes the option keys the request carries, so their stored values survive a save untouched (loading them all in series before every save was what made saving take so long).
 *
 * @package PN_CUSTOMERS_MANAGER
 */
(function () {
  'use strict';

  var cfg = window.pn_customers_managerSettingsLazy || null;
  if (!cfg || !cfg.ajaxUrl) {
    return;
  }

  var P = cfg.prefix || 'pn_customers_manager';
  // Markup classes use the dashed slug form of the prefix
  // (pn-customers-manager-*), while data attributes and AJAX keys use
  // the underscore prefix (pn_customers_manager). The two must not be
  // mixed: class selectors built from the underscore prefix never
  // match the rendered markup, which silently disabled click-to-load
  // and the submit protection in every plugin whose prefix contains
  // underscores. C is the class prefix, P the attribute/AJAX prefix.
  var C = P.replace(/_/g, '-');
  var LAZY_ATTR = 'data-' + P + '-section-lazy';
  var AUTO_ATTR = 'data-' + P + '-section-autoload';
  var LOADED_ATTR = 'data-' + P + '-section-loaded';
  var REQUEST_TIMEOUT = 30000;

  function wrappersIn(root) {
    var scope = root && root.querySelectorAll ? root : document;
    return Array.prototype.slice.call(scope.querySelectorAll('[' + LAZY_ATTR + ']'));
  }

  function findPlaceholder(wrapper) {
    return wrapper.querySelector('[data-' + P + '-section-lazy-placeholder]');
  }

  function runInits(scope) {
    // Re-run the initialisations the settings page applies at load
    // inside the new content: parent conditions (form_update),
    // html-multi sortables and WYSIWYG editors.
    var upd = null;
    if (cfg.formUpdate && typeof window[cfg.formUpdate] === 'function') {
      upd = window[cfg.formUpdate];
    } else if (typeof window[P + '_form_update'] === 'function') {
      upd = window[P + '_form_update'];
    }
    if (upd) {
      try {
        upd(scope);
      } catch (e) {}
    }
    var $ = window.jQuery;
    if (!$) {
      return;
    }
    try {
      $(scope).find('.' + C + '-html-multi-wrapper').each(function () {
        var $w = $(this);
        var $container = $w.find('.' + C + '-multi-sorting');
        if ($container.length && $.fn.sortable && !$container.hasClass('ui-sortable')) {
          $container.sortable({
            handle: '.material-icons-outlined',
            items: '> div',
            placeholder: 'ui-state-highlight',
            tolerance: 'pointer'
          });
        }
      });
    } catch (e) {}
    try {
      $(scope).find('textarea.' + C + '-editor, textarea[data-' + P + '-editor]').each(function () {
        var $t = $(this);
        if ($t.data(P + '-editor-init')) {
          return;
        }
        if (window.tinymce && this.id && window.tinymce.get(this.id)) {
          return;
        }
        if (typeof window.wp !== 'undefined' && window.wp.editor && typeof window.wp.editor.initialize === 'function' && this.id) {
          try {
            window.wp.editor.initialize(this.id, { tinymce: { wpautop: true }, quicktags: true });
            $t.data(P + '-editor-init', 1);
          } catch (e) {}
        }
      });
    } catch (e) {}
  }

  function postSection(sectionId) {
    var $ = window.jQuery;
    var data;
    if (cfg.mode === 'direct') {
      data = { action: P + '_settings_section_load', nonce: cfg.nonce, section_id: sectionId };
    } else {
      // Dispatcher contract (do not change): every plugin dispatcher
      // routes on action "{prefix}_ajax" and reads "{prefix}_ajax_type"
      // and "{prefix}_ajax_nonce". Any other shape never reaches the
      // section handler: admin-ajax answers 0 and the load fails.
      data = { action: P + '_ajax' };
      data[P + '_ajax_type'] = P + '_settings_section_load';
      data[P + '_ajax_nonce'] = cfg.nonce;
      data[P + '_section_id'] = sectionId;
    }
    return $.ajax({
      url: cfg.ajaxUrl,
      method: 'POST',
      dataType: 'json',
      timeout: REQUEST_TIMEOUT,
      data: data
    }).then(function (resp) {
      var payload = resp;
      if (cfg.mode === 'direct') {
        if (!resp || resp.success !== true || !resp.data) {
          throw new Error('section-load-failed');
        }
        payload = resp.data;
      }
      if (!payload || payload.error_key) {
        throw new Error(payload && payload.error_key ? payload.error_key : 'section-load-failed');
      }
      // An empty slice means the section id did not resolve to any
      // fields; treating it as a successful load would leave the
      // section showing only its description. Fail instead, so the
      // error state shows and the load can be retried.
      if (typeof payload.html !== 'string' || payload.html.replace(/\s+/g, '') === '') {
        throw new Error('section-load-empty');
      }
      return payload.html;
    });
  }

  function showMainMessage() {
    var msg = cfg.errorMessage || '';
    if (!msg) {
      return;
    }
    if (typeof window[P + '_get_main_message'] === 'function') {
      window[P + '_get_main_message']('error', msg);
    }
  }

  function showError(wrapper) {
    // Replace the endless spinner with a persistent, readable error
    // inside the section; opening the section again retries the load.
    var ph = findPlaceholder(wrapper);
    if (ph) {
      ph.innerHTML = '';
      var note = document.createElement('div');
      note.className = C + '-text-align-center ' + C + '-p-20';
      note.textContent = cfg.errorMessage || 'Error';
      ph.appendChild(note);
    }
    showMainMessage();
  }

  function openSection(wrapper) {
    // Same end state as the plugin's own toggle handler: content
    // visible and the toggle icon switched from 'add' to 'clear'.
    var content = null;
    for (var i = 0; i < wrapper.children.length; i++) {
      if (wrapper.children[i].classList && wrapper.children[i].classList.contains(C + '-toggle-content')) {
        content = wrapper.children[i];
        break;
      }
    }
    if (content) {
      content.classList.remove(C + '-display-none-soft');
      content.style.display = '';
      if (window.jQuery) {
        window.jQuery(content).show();
      }
    }
    var icon = wrapper.querySelector('.' + C + '-toggle .material-icons-outlined, .' + C + '-toggle i');
    if (icon) {
      icon.textContent = 'clear';
    }
  }

  // Section loads are serialized through a single queue: every load
  // re-runs the plugin's full options render on the server, so firing
  // several in parallel (autoload plus rapid clicks) saturated the
  // request and sections appeared to hang. One request in flight, in
  // request order; clicks, autoload and the save preload share it.
  var loadQueue = Promise.resolve();

  function doLoadSection(wrapper) {
    if (wrapper.getAttribute(LOADED_ATTR) === '1') {
      return Promise.resolve();
    }
    if (wrapper._pnLazyPromise) {
      return wrapper._pnLazyPromise;
    }
    var sectionId = wrapper.getAttribute(LAZY_ATTR);
    if (!sectionId) {
      return Promise.resolve();
    }
    var placeholder = findPlaceholder(wrapper);
    if (placeholder && wrapper._pnLazyLoaderHtml == null) {
      wrapper._pnLazyLoaderHtml = placeholder.innerHTML;
    }
    if (placeholder && wrapper._pnLazyErrorShown) {
      placeholder.innerHTML = wrapper._pnLazyLoaderHtml;
      wrapper._pnLazyErrorShown = false;
    }
    wrapper._pnLazyPromise = postSection(sectionId).then(function (html) {
      var ph = findPlaceholder(wrapper);
      if (ph) {
        var tpl = document.createElement('template');
        tpl.innerHTML = html;
        ph.replaceWith(tpl.content);
      }
      wrapper.setAttribute(LOADED_ATTR, '1');
      wrapper._pnLazyPromise = null;
      runInits(wrapper);
    }).catch(function (err) {
      wrapper._pnLazyPromise = null;
      wrapper._pnLazyErrorShown = true;
      showError(wrapper);
      throw err;
    });
    return wrapper._pnLazyPromise;
  }

  function loadSection(wrapper) {
    if (!wrapper || wrapper.getAttribute(LOADED_ATTR) === '1') {
      return Promise.resolve();
    }
    if (wrapper._pnLazyPromise) {
      return wrapper._pnLazyPromise;
    }
    if (wrapper._pnLazyQueued) {
      return wrapper._pnLazyQueued;
    }
    var queued = loadQueue.then(function () {
      return doLoadSection(wrapper);
    });
    loadQueue = queued.catch(function () {});
    wrapper._pnLazyQueued = queued;
    var clear = function () {
      if (wrapper._pnLazyQueued === queued) {
        wrapper._pnLazyQueued = null;
      }
    };
    queued.then(clear, clear);
    return queued;
  }

  function loadAllIn(root) {
    var pending = wrappersIn(root).filter(function (w) {
      return w.getAttribute(LOADED_ATTR) !== '1';
    });
    return Promise.all(pending.map(function (w) {
      return loadSection(w);
    }));
  }

  // Capture phase: the plugin toggle handlers call
  // stopImmediatePropagation on their own delegated listeners, and
  // this listener must still see the click to start the load.
  document.addEventListener('click', function (e) {
    var toggle = e.target && e.target.closest ? e.target.closest('.' + C + '-toggle') : null;
    if (!toggle) {
      return;
    }
    var wrapper = toggle.closest('[' + LAZY_ATTR + ']');
    if (wrapper) {
      loadSection(wrapper).catch(function () {});
    }
  }, true);

  // Save: the save runs immediately with the sections present in
  // the DOM. Sections that were never opened hold no edits, and the
  // server only writes the option keys the request actually
  // carries, so their stored values survive a save untouched -
  // loading them all in series before every save (with editors,
  // selectors and sortables initialised, only to read untouched
  // values) was what made saving take so long. The submit is only
  // held while a section load the admin already triggered is still
  // in flight, so no half-injected section is part of the request.
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || !form.classList || !form.classList.contains(C + '-form')) {
      return;
    }
    if (form._pnLazyReady) {
      return;
    }
    var inflight = wrappersIn(form).some(function (w) {
      return !!w._pnLazyPromise || !!w._pnLazyQueued;
    });
    if (!inflight) {
      return;
    }
    e.preventDefault();
    e.stopPropagation();
    e.stopImmediatePropagation();
    loadQueue.then(function () {
      form._pnLazyReady = true;
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
    });
  }, true);

  // The footer Save button needs no click interception any more:
  // it simply dispatches the submit guarded above, which no longer
  // waits for unopened sections to load.

  // Official Data loader next to the footer Save button: visible
  // from the moment the settings save starts until the save
  // request settles - on success and on error alike - and the
  // button is disabled meanwhile and always recovers.
  var saveLoaderTimer = null;
  function saveButtonEl() {
    return document.getElementById(cfg.slug + '-settings-save') || document.getElementById(cfg.slug + '-save-settings');
  }
  function showSaveLoader() {
    var footer = document.getElementById(cfg.slug + '-settings-footer');
    if (footer) {
      var waiting = footer.querySelector('.' + C + '-waiting');
      if (waiting) {
        waiting.classList.remove(C + '-display-none');
      }
    }
    var btn = saveButtonEl();
    if (btn) {
      btn.disabled = true;
    }
    if (saveLoaderTimer) {
      clearTimeout(saveLoaderTimer);
    }
    saveLoaderTimer = setTimeout(hideSaveLoader, 60000);
  }
  function hideSaveLoader() {
    var footer = document.getElementById(cfg.slug + '-settings-footer');
    if (footer) {
      var waiting = footer.querySelector('.' + C + '-waiting');
      if (waiting) {
        waiting.classList.add(C + '-display-none');
      }
    }
    var btn = saveButtonEl();
    if (btn) {
      btn.disabled = false;
    }
    if (saveLoaderTimer) {
      clearTimeout(saveLoaderTimer);
      saveLoaderTimer = null;
    }
  }
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form && (form.id === P + '_form' || form.id === cfg.slug + '-form-setting')) {
      showSaveLoader();
    }
  }, true);
  if (window.jQuery) {
    window.jQuery(document).ajaxComplete(function (event, xhr, opts) {
      if (!opts || typeof opts.data === 'undefined') {
        return;
      }
      var isSave = false;
      if (typeof opts.data === 'string') {
        isSave = opts.data.indexOf('form_save') !== -1;
      } else if (opts.data && typeof opts.data === 'object') {
        for (var key in opts.data) {
          if (/_ajax_(nopriv_)?type$/.test(key) && String(opts.data[key]).indexOf('form_save') !== -1) {
            isSave = true;
            break;
          }
        }
      }
      if (isSave) {
        hideSaveLoader();
      }
    });
  }

  function autoload() {
    var wrappers = wrappersIn(document);
    for (var i = 0; i < wrappers.length; i++) {
      if (wrappers[i].getAttribute(AUTO_ATTR) === '1') {
        (function (w) {
          // The first section must not only load but be OPEN on
          // arrival, exactly as it was before deferred loading; open
          // it on failure too, so the error state is visible.
          loadSection(w).then(function () {
            openSection(w);
          }, function () {
            openSection(w);
          });
        })(wrappers[i]);
      }
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', autoload);
  } else {
    autoload();
  }
})();
