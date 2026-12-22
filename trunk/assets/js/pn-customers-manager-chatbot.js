/**
 * PN Customers Manager — Chatbot widget.
 *
 * Drives every .pn-cm-chatbot widget rendered by
 * PN_CUSTOMERS_MANAGER_Chatbot::render_chatbot().
 *
 * Protocol (server: PN_CUSTOMERS_MANAGER_Chatbot::handle_message(),
 * reached through the plugin's public AJAX router):
 *   POST pnCmChatbot.ajaxUrl
 *     action                                 = pn_customers_manager_ajax_nopriv
 *     pn_customers_manager_ajax_nopriv_type  = pn_cm_chatbot_send
 *     pn_customers_manager_ajax_nopriv_nonce = pnCmChatbot.nonce
 *     funnel_id, node_id                     = from the widget data-*
 *     message                                = the visitor's message
 *     history                                = JSON array of prior
 *       {role, content} messages (WITHOUT the current one; the
 *       server appends it). The server uses it for the message
 *       limits and, when memory is enabled, as AI context.
 *     session_id                             = stable per chat
 *       session; the server persists the conversation under it
 *       and the UsersPN profile collection keeps its state keyed
 *       by it, so it must not change mid-conversation.
 *     source_url, source_title               = current page.
 *   Response: { success: true, data: { message } } or
 *             { success: false, data: { message } }.
 *
 * The UsersPN profile collection is fully server-driven: when the
 * node enables it, the server answers the first messages with the
 * profile questions and stores each reply itself. The client only
 * has to send an accurate history and a stable session_id.
 *
 * @since 1.2.267 (file restored: it was enqueued since the widget
 *        exists but never shipped in the package.)
 */
(function () {
  'use strict';

  /* ── Safe Markdown subset ─────────────────────────────────────
   * Same renderer the admin Conversations view uses: the text is
   * HTML-escaped FIRST and only then are **bold**, *italic*,
   * _italic_, ~~strike~~, `code`, [label](https://...) links and
   * lists converted. Raw HTML from a message can never reach the
   * DOM. */
  function esc(str) {
    var d = document.createElement('div');
    d.appendChild(document.createTextNode(str == null ? '' : String(str)));
    return d.innerHTML;
  }

  function mdInline(text) {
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

  function mdText(raw) {
    var lines = esc(raw == null ? '' : String(raw)).split('\n');
    var html = '', listType = null;
    function closeList() { if (listType) { html += listType === 'ul' ? '</ul>' : '</ol>'; listType = null; } }
    for (var i = 0; i < lines.length; i++) {
      var mUl = lines[i].match(/^\s*[-*•]\s+(.*)$/);
      var mOl = lines[i].match(/^\s*\d{1,3}[.)]\s+(.*)$/);
      if (mUl || mOl) {
        var type = mUl ? 'ul' : 'ol';
        if (listType !== type) { closeList(); html += type === 'ul' ? '<ul>' : '<ol>'; listType = type; }
        html += '<li>' + mdInline(mUl ? mUl[1] : mOl[1]) + '</li>';
      } else {
        closeList();
        html += mdInline(lines[i]) + '<br>';
      }
    }
    closeList();
    return html.replace(/(<br>)+$/, '');
  }

  /* ── Helpers ────────────────────────────────────────────────── */

  function parseJsonList(raw, fallback) {
    try {
      var parsed = JSON.parse(raw || '');
      return Array.isArray(parsed) && parsed.length ? parsed : fallback;
    } catch (e) {
      return fallback;
    }
  }

  function newSessionId() {
    return 'cb' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
  }

  /* ── Widget ─────────────────────────────────────────────────── */

  function initWidget(root) {
    if (root.getAttribute('data-pn-cm-cb-init') === '1') {
      return;
    }
    root.setAttribute('data-pn-cm-cb-init', '1');

    var cfg = {
      funnelId: root.getAttribute('data-funnel-id') || '',
      nodeId: root.getAttribute('data-node-id') || '',
      mode: root.getAttribute('data-display-mode') || 'bubble',
      welcome: root.getAttribute('data-welcome-message') || '',
      errorMessage: root.getAttribute('data-error-message') || 'Sorry, something went wrong. Please try again.',
      thinkingStates: parseJsonList(root.getAttribute('data-thinking-states'), ['Thinking...']),
      enableMemory: root.getAttribute('data-enable-memory') === '1',
      enableLimits: root.getAttribute('data-enable-limits') === '1',
      maxMessages: parseInt(root.getAttribute('data-max-messages') || '0', 10) || 0,
      limitMessage: root.getAttribute('data-limit-message') || '',
      autoOpen: root.getAttribute('data-auto-open') === '1',
      autoOpenDelay: parseInt(root.getAttribute('data-auto-open-delay') || '3', 10) || 0
    };

    var bubbleBtn = root.querySelector('.pn-cm-chatbot-bubble');
    var closeBtn = root.querySelector('.pn-cm-chatbot-close');
    var container = root.querySelector('.pn-cm-chatbot-container');
    var messagesEl = root.querySelector('.pn-cm-chatbot-messages');
    var input = root.querySelector('.pn-cm-chatbot-input');
    var sendBtn = root.querySelector('.pn-cm-chatbot-send');
    if (!messagesEl || !input || !sendBtn) {
      return;
    }

    var storageKey = 'pnCmChatbot:' + root.id;
    var sessionId = '';
    var history = [];
    var sending = false;
    var limitReached = false;

    // Restore the session only when memory is enabled: with memory
    // off every page load starts a fresh conversation.
    if (cfg.enableMemory) {
      try {
        var saved = JSON.parse(window.sessionStorage.getItem(storageKey) || 'null');
        if (saved && saved.sessionId) {
          sessionId = saved.sessionId;
          if (Array.isArray(saved.history)) {
            history = saved.history;
          }
        }
      } catch (e) { /* storage unavailable */ }
    }
    if (!sessionId) {
      sessionId = newSessionId();
    }

    function persist() {
      if (!cfg.enableMemory) {
        return;
      }
      try {
        window.sessionStorage.setItem(storageKey, JSON.stringify({ sessionId: sessionId, history: history }));
      } catch (e) { /* storage unavailable */ }
    }

    function scrollToBottom() {
      messagesEl.scrollTop = messagesEl.scrollHeight;
    }

    function addMessage(role, content, isError) {
      var el = document.createElement('div');
      el.className = 'pn-cm-chatbot-msg pn-cm-chatbot-msg--' + (isError ? 'error' : role);
      if (role === 'user') {
        el.textContent = content;
      } else {
        el.innerHTML = mdText(content);
      }
      messagesEl.appendChild(el);
      scrollToBottom();
      return el;
    }

    function userMessageCount() {
      var n = 0;
      for (var i = 0; i < history.length; i++) {
        if (history[i].role === 'user') {
          n++;
        }
      }
      return n;
    }

    function applyLimitState() {
      if (cfg.enableLimits && cfg.maxMessages > 0 && userMessageCount() >= cfg.maxMessages) {
        if (!limitReached) {
          limitReached = true;
          if (cfg.limitMessage) {
            addMessage('assistant', cfg.limitMessage, true);
          }
        }
        input.disabled = true;
        sendBtn.disabled = true;
        return true;
      }
      return false;
    }

    /* Thinking indicator with rotating states. */
    var typingEl = null;
    var typingTimer = null;

    function showTyping() {
      hideTyping();
      typingEl = document.createElement('div');
      typingEl.className = 'pn-cm-chatbot-typing';
      var label = document.createElement('span');
      label.className = 'pn-cm-chatbot-typing-label';
      label.textContent = cfg.thinkingStates[0];
      var dots = document.createElement('span');
      dots.className = 'pn-cm-chatbot-typing-dots';
      dots.innerHTML = '<span></span><span></span><span></span>';
      typingEl.appendChild(label);
      typingEl.appendChild(dots);
      messagesEl.appendChild(typingEl);
      scrollToBottom();
      if (cfg.thinkingStates.length > 1) {
        var idx = 0;
        typingTimer = window.setInterval(function () {
          idx = (idx + 1) % cfg.thinkingStates.length;
          label.textContent = cfg.thinkingStates[idx];
        }, 2200);
      }
    }

    function hideTyping() {
      if (typingTimer) {
        window.clearInterval(typingTimer);
        typingTimer = null;
      }
      if (typingEl && typingEl.parentNode) {
        typingEl.parentNode.removeChild(typingEl);
      }
      typingEl = null;
    }

    function setSending(on) {
      sending = on;
      sendBtn.disabled = on || limitReached;
      input.disabled = on || limitReached;
      if (!on && !limitReached) {
        input.focus();
      }
    }

    function sendMessage() {
      var text = input.value.trim();
      if (!text || sending || limitReached) {
        return;
      }
      if (applyLimitState()) {
        return;
      }
      if (typeof window.pnCmChatbot === 'undefined' || !window.pnCmChatbot.ajaxUrl) {
        addMessage('assistant', cfg.errorMessage, true);
        return;
      }

      addMessage('user', text);
      input.value = '';
      setSending(true);
      showTyping();

      var body = new URLSearchParams();
      body.append('action', 'pn_customers_manager_ajax_nopriv');
      body.append('pn_customers_manager_ajax_nopriv_type', 'pn_cm_chatbot_send');
      body.append('pn_customers_manager_ajax_nopriv_nonce', window.pnCmChatbot.nonce || '');
      body.append('funnel_id', cfg.funnelId);
      body.append('node_id', cfg.nodeId);
      body.append('message', text);
      body.append('history', JSON.stringify(history));
      body.append('session_id', sessionId);
      body.append('source_url', window.location.href);
      body.append('source_title', document.title || '');

      fetch(window.pnCmChatbot.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
        body: body.toString()
      })
        .then(function (res) { return res.json(); })
        .then(function (resp) {
          hideTyping();
          if (resp && resp.success && resp.data && typeof resp.data.message === 'string') {
            history.push({ role: 'user', content: text });
            history.push({ role: 'assistant', content: resp.data.message });
            persist();
            addMessage('assistant', resp.data.message);
          } else {
            var msg = (resp && resp.data && resp.data.message) ? resp.data.message : cfg.errorMessage;
            addMessage('assistant', msg, true);
            // A server-side limit answer is final for this session.
            if (cfg.enableLimits && cfg.limitMessage && msg === cfg.limitMessage) {
              limitReached = true;
            }
          }
        })
        .catch(function () {
          hideTyping();
          var fallback = (window.pnCmChatbot.i18n && window.pnCmChatbot.i18n.connectionError) || cfg.errorMessage;
          addMessage('assistant', fallback, true);
        })
        .then(function () {
          setSending(false);
          applyLimitState();
        });
    }

    /* Open / close (bubble mode). */
    function openChat() {
      root.classList.add('pn-cm-chatbot--open');
      input.focus();
    }

    function closeChat() {
      deactivateKeyboardFit();
      root.classList.remove('pn-cm-chatbot--open');
    }

    if (bubbleBtn) {
      bubbleBtn.addEventListener('click', openChat);
    }
    if (closeBtn) {
      closeBtn.addEventListener('click', closeChat);
    }

    /* ── On-screen keyboard fit (mobile) ──────────────────────
     * On touch devices the software keyboard covers the lower
     * part of the screen while the layout viewport keeps its
     * full height, so the widget ends up half-hidden behind the
     * keyboard with its header scrolled out of view. While the
     * message field is focused we watch the visual viewport:
     * when its height drops by more than 120px versus the
     * no-keyboard baseline (a keyboard opening, not a scroll or
     * a browser-chrome change), the container height is capped
     * to the visible area minus a small top margin and the
     * widget is scrolled to the top of that area, so header,
     * messages and input bar all stay on screen; the flex
     * column lets the message list absorb the shrink. The cap
     * follows visualViewport resizes while the keyboard stays
     * open, and everything (class and inline height) is
     * restored when the keyboard closes. Desktop never engages:
     * no height drop, no cap. */
    var kbActive = false;
    var kbBaseline = visibleHeight();
    var kbSavedInlineHeight = null;
    var kbNaturalHeight = 0;
    var kbBlurTimer = null;
    var kbSettleTimer = null;

    function visibleHeight() {
      if (window.visualViewport) {
        return window.visualViewport.height;
      }
      return window.innerHeight;
    }

    function keyboardCapHeight() {
      // Leave a 16px margin above the widget; the fixed bubble
      // wrapper also needs its 20px bottom offset back.
      var margin = cfg.mode === 'bubble' ? 36 : 16;
      return Math.max(160, Math.floor(visibleHeight()) - margin);
    }

    function applyKeyboardCap() {
      if (!container) {
        return;
      }
      // Cap only: never grow the widget past its natural height.
      var target = Math.min(kbNaturalHeight, keyboardCapHeight());
      container.style.height = target + 'px';
      window.requestAnimationFrame(scrollToBottom);
    }

    function activateKeyboardFit() {
      if (!container) {
        return;
      }
      if (!kbActive) {
        kbActive = true;
        kbSavedInlineHeight = container.style.height;
        kbNaturalHeight = container.offsetHeight;
        root.classList.add('pn-cm-chatbot--keyboard');
      }
      applyKeyboardCap();
      root.scrollIntoView({ block: 'start' });
      // The keyboard animation settles after the first resize
      // events: re-apply once so the final position is exact.
      if (kbSettleTimer) {
        window.clearTimeout(kbSettleTimer);
      }
      kbSettleTimer = window.setTimeout(function () {
        kbSettleTimer = null;
        if (kbActive) {
          applyKeyboardCap();
          root.scrollIntoView({ block: 'start' });
        }
      }, 350);
    }

    function deactivateKeyboardFit() {
      if (!kbActive) {
        return;
      }
      kbActive = false;
      root.classList.remove('pn-cm-chatbot--keyboard');
      if (container) {
        container.style.height = kbSavedInlineHeight || '';
      }
      kbSavedInlineHeight = null;
      if (kbSettleTimer) {
        window.clearTimeout(kbSettleTimer);
        kbSettleTimer = null;
      }
    }

    function onViewportResize() {
      var h = visibleHeight();
      if (!kbActive) {
        if (h > kbBaseline) {
          kbBaseline = h;
        }
        if (document.activeElement === input && kbBaseline - h > 120) {
          activateKeyboardFit();
        }
        return;
      }
      if (kbBaseline - h < 40) {
        // Visible height is back: the keyboard has closed.
        deactivateKeyboardFit();
        return;
      }
      applyKeyboardCap();
    }

    if (window.visualViewport) {
      window.visualViewport.addEventListener('resize', onViewportResize);
    } else {
      window.addEventListener('resize', onViewportResize);
    }

    input.addEventListener('focus', function () {
      if (kbBlurTimer) {
        window.clearTimeout(kbBlurTimer);
        kbBlurTimer = null;
      }
      var h = visibleHeight();
      if (!kbActive && h > kbBaseline) {
        kbBaseline = h;
      }
      // Keyboard already open (e.g. the field is refocused after
      // sending): engage right away instead of waiting for a
      // resize that may never come.
      if (!kbActive && kbBaseline - h > 120) {
        activateKeyboardFit();
      }
    });

    input.addEventListener('blur', function () {
      if (kbBlurTimer) {
        window.clearTimeout(kbBlurTimer);
      }
      kbBlurTimer = window.setTimeout(function () {
        kbBlurTimer = null;
        if (document.activeElement !== input) {
          deactivateKeyboardFit();
        }
      }, 350);
    });

    sendBtn.addEventListener('click', sendMessage);
    input.addEventListener('keydown', function (ev) {
      // The message field is a one-row textarea: Enter sends the
      // message, Shift+Enter inserts a line break.
      if (ev.key === 'Enter' && !ev.shiftKey) {
        ev.preventDefault();
        sendMessage();
      }
    });

    /* Initial paint: restore the conversation or greet. */
    if (history.length) {
      for (var i = 0; i < history.length; i++) {
        if (history[i] && (history[i].role === 'user' || history[i].role === 'assistant')) {
          addMessage(history[i].role, history[i].content || '');
        }
      }
    } else if (cfg.welcome) {
      addMessage('assistant', cfg.welcome);
    }
    applyLimitState();

    /* Auto-open (bubble mode), once per browser session. */
    if (cfg.mode === 'bubble' && cfg.autoOpen) {
      var autoKey = storageKey + ':autoOpened';
      var already = false;
      try {
        already = window.sessionStorage.getItem(autoKey) === '1';
      } catch (e) { /* storage unavailable */ }
      if (!already) {
        window.setTimeout(function () {
          openChat();
          try {
            window.sessionStorage.setItem(autoKey, '1');
          } catch (e) { /* storage unavailable */ }
        }, Math.max(0, cfg.autoOpenDelay) * 1000);
      }
    }
  }

  function initAll() {
    var widgets = document.querySelectorAll('.pn-cm-chatbot');
    for (var i = 0; i < widgets.length; i++) {
      initWidget(widgets[i]);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})();
