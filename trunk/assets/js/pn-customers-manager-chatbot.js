/**
 * Chatbot front-end widget.
 *
 * Vanilla JS, self-executing. Initialises all .pn-cm-chatbot elements on the page.
 * Conversation is kept in sessionStorage so it survives soft-navigations but
 * resets when the browser tab is closed.
 */
(function () {
  'use strict';

  var cfg = window.pnCmChatbot || {};
  var ajaxUrl = cfg.ajaxUrl || '';
  var nonce = cfg.nonce || '';
  var i18n = cfg.i18n || {};

  /* ── Helpers ── */

  function uuid() {
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      var r = (Math.random() * 16) | 0;
      return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
    });
  }

  /** Basic Markdown → HTML (bold, italic, inline code, code blocks, links, lists, line breaks). */
  function md(text) {
    if (!text) return '';
    var html = text;

    // Code blocks (``` ... ```)
    html = html.replace(/```(\w*)\n?([\s\S]*?)```/g, function (_, lang, code) {
      return '<pre><code>' + escHtml(code.trim()) + '</code></pre>';
    });

    // Inline code
    html = html.replace(/`([^`]+)`/g, '<code>$1</code>');

    // Bold **text**
    html = html.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');

    // Italic *text*
    html = html.replace(/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/g, '<em>$1</em>');

    // Links [text](url)
    html = html.replace(/\[([^\]]+)\]\(([^)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');

    // Unordered list items (- item) — convert sequences to <ul>
    html = html.replace(/((?:^|\n)- .+(?:\n- .+)*)/g, function (block) {
      var items = block.trim().split('\n').map(function (line) {
        return '<li>' + line.replace(/^- /, '') + '</li>';
      }).join('');
      return '<ul>' + items + '</ul>';
    });

    // Ordered list items (1. item)
    html = html.replace(/((?:^|\n)\d+\. .+(?:\n\d+\. .+)*)/g, function (block) {
      var items = block.trim().split('\n').map(function (line) {
        return '<li>' + line.replace(/^\d+\.\s*/, '') + '</li>';
      }).join('');
      return '<ol>' + items + '</ol>';
    });

    // Paragraphs (double line breaks)
    html = html.replace(/\n{2,}/g, '</p><p>');
    // Single line breaks
    html = html.replace(/\n/g, '<br>');

    // Wrap in paragraph if needed
    if (html.indexOf('<p>') === -1 && html.indexOf('<pre>') === -1 && html.indexOf('<ul>') === -1 && html.indexOf('<ol>') === -1) {
      html = '<p>' + html + '</p>';
    } else if (html.indexOf('<p>') === -1) {
      // Don't wrap block elements
    } else {
      html = '<p>' + html + '</p>';
    }

    return html;
  }

  function escHtml(str) {
    var div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.innerHTML;
  }

  /* ── Chatbot Instance ── */

  function initChatbot(el) {
    var d = el.dataset;
    var funnelId = d.funnelId;
    var nodeId = d.nodeId;
    var displayMode = d.displayMode || 'bubble';
    var primaryColor = d.primaryColor || '#4f46e5';
    var welcomeMessage = d.welcomeMessage || '';
    var errorMessage = d.errorMessage || '';
    var placeholder = d.placeholder || '';
    var thinkingStates = [];
    try { thinkingStates = JSON.parse(d.thinkingStates || '[]'); } catch (e) { thinkingStates = ['Thinking...']; }
    var enableMemory = d.enableMemory === '1';
    var memoryWindow = parseInt(d.memoryWindow, 10) || 20;
    var enableLimits = d.enableLimits === '1';
    var maxMessages = parseInt(d.maxMessages, 10) || 50;
    var limitMessage = d.limitMessage || '';
    var autoOpen = d.autoOpen === '1';
    var autoOpenDelay = parseInt(d.autoOpenDelay, 10) || 3;

    // Session storage keys
    var storageKey = 'pn_cm_cb_' + funnelId + '_' + nodeId;
    var sessionId = sessionStorage.getItem(storageKey + '_sid');
    if (!sessionId) {
      sessionId = uuid();
      sessionStorage.setItem(storageKey + '_sid', sessionId);
    }

    // Load history from session storage
    var history = [];
    try {
      var stored = sessionStorage.getItem(storageKey + '_history');
      if (stored) history = JSON.parse(stored);
    } catch (e) { history = []; }

    // DOM references
    var messagesArea = el.querySelector('.pn-cm-chatbot-messages');
    var inputField = el.querySelector('.pn-cm-chatbot-input');
    var sendBtn = el.querySelector('.pn-cm-chatbot-send');
    var inputBar = el.querySelector('.pn-cm-chatbot-input-bar');
    var bubble = el.querySelector('.pn-cm-chatbot-bubble');
    var closeBtn = el.querySelector('.pn-cm-chatbot-close');

    var isSending = false;
    var userMsgCount = 0;

    // Set CSS custom property for primary color on the container
    el.style.setProperty('--pn-cm-cb-primary', primaryColor);

    // Count existing user messages in history
    history.forEach(function (msg) {
      if (msg.role === 'user') userMsgCount++;
    });

    // ── Render stored messages ──
    if (history.length > 0) {
      history.forEach(function (msg) {
        appendMessage(msg.role, msg.content, true);
      });
    }

    // ── Welcome message ──
    if (welcomeMessage && history.length === 0) {
      appendMessage('assistant', welcomeMessage, true);
    }

    // ── Bubble toggle ──
    if (displayMode === 'bubble') {
      if (bubble) {
        bubble.addEventListener('click', function () {
          el.classList.add('pn-cm-chatbot--open');
          inputField.focus();
        });
      }
      if (closeBtn) {
        closeBtn.addEventListener('click', function () {
          el.classList.remove('pn-cm-chatbot--open');
        });
      }

      // Auto-open
      if (autoOpen) {
        var autoOpened = sessionStorage.getItem(storageKey + '_auto');
        if (!autoOpened) {
          setTimeout(function () {
            el.classList.add('pn-cm-chatbot--open');
            sessionStorage.setItem(storageKey + '_auto', '1');
          }, autoOpenDelay * 1000);
        }
      }
    }

    // ── Send message ──
    function sendMessage() {
      if (isSending) return;
      var text = inputField.value.trim();
      if (!text) return;

      // Check limits
      if (enableLimits && userMsgCount >= maxMessages) {
        appendMessage('system', limitMessage, false);
        return;
      }

      isSending = true;
      inputField.value = '';
      sendBtn.disabled = true;

      // Append user message
      appendMessage('user', text, false);
      history.push({ role: 'user', content: text });
      userMsgCount++;
      saveHistory();

      // Show typing indicator
      var typingEl = showTyping();

      // Prepare history for API (trimmed)
      var apiHistory = enableMemory ? history.slice() : [];
      if (enableMemory && memoryWindow > 0 && apiHistory.length > memoryWindow) {
        apiHistory = apiHistory.slice(-memoryWindow);
      }
      // Remove the last user message from history (it's sent separately)
      var historyForApi = apiHistory.slice(0, -1);

      // AJAX request
      var formData = new FormData();
      formData.append('action', 'pn_customers_manager_ajax_nopriv');
      formData.append('pn_customers_manager_ajax_nopriv_nonce', nonce);
      formData.append('pn_customers_manager_ajax_nopriv_type', 'pn_cm_chatbot_send');
      formData.append('funnel_id', funnelId);
      formData.append('node_id', nodeId);
      formData.append('message', text);
      formData.append('history', JSON.stringify(historyForApi));
      formData.append('session_id', sessionId);
      formData.append('source_url', window.location.href);
      formData.append('source_title', document.title);

      var xhr = new XMLHttpRequest();
      xhr.open('POST', ajaxUrl, true);
      xhr.onload = function () {
        removeTyping(typingEl);
        isSending = false;
        sendBtn.disabled = false;

        try {
          var resp = JSON.parse(xhr.responseText);
          if (resp.success && resp.data && resp.data.message) {
            appendMessage('assistant', resp.data.message, false);
            history.push({ role: 'assistant', content: resp.data.message });
            saveHistory();
          } else {
            var errMsg = (resp.data && resp.data.message) ? resp.data.message : errorMessage;
            appendMessage('system', errMsg, false);
          }
        } catch (e) {
          appendMessage('system', i18n.connectionError || errorMessage, false);
        }

        inputField.focus();
      };
      xhr.onerror = function () {
        removeTyping(typingEl);
        isSending = false;
        sendBtn.disabled = false;
        appendMessage('system', i18n.connectionError || errorMessage, false);
        inputField.focus();
      };
      xhr.send(formData);
    }

    sendBtn.addEventListener('click', sendMessage);
    inputField.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        sendMessage();
      }
    });

    // ── DOM helpers ──

    function appendMessage(role, content, isRestore) {
      var div = document.createElement('div');
      div.className = 'pn-cm-chatbot-msg pn-cm-chatbot-msg--' + role;

      if (role === 'assistant') {
        div.innerHTML = md(content);
      } else if (role === 'system') {
        div.textContent = content;
      } else {
        div.textContent = content;
      }

      messagesArea.appendChild(div);

      if (!isRestore) {
        scrollToBottom();
      } else {
        // After all restores, scroll to bottom once
        setTimeout(scrollToBottom, 0);
      }
    }

    function showTyping() {
      var div = document.createElement('div');
      div.className = 'pn-cm-chatbot-typing';
      div.innerHTML = '<div class="pn-cm-chatbot-typing-dots"><span></span><span></span><span></span></div><span class="pn-cm-chatbot-typing-text">' + escHtml(thinkingStates[0] || '') + '</span>';
      messagesArea.appendChild(div);
      scrollToBottom();

      // Rotate thinking states
      var stateIndex = 0;
      var textEl = div.querySelector('.pn-cm-chatbot-typing-text');
      if (thinkingStates.length > 1) {
        div._interval = setInterval(function () {
          stateIndex = (stateIndex + 1) % thinkingStates.length;
          textEl.textContent = thinkingStates[stateIndex];
        }, 2000);
      }

      return div;
    }

    function removeTyping(typingEl) {
      if (typingEl) {
        if (typingEl._interval) clearInterval(typingEl._interval);
        typingEl.remove();
      }
    }

    function scrollToBottom() {
      messagesArea.scrollTop = messagesArea.scrollHeight;
    }

    function saveHistory() {
      try {
        // Keep only the last memoryWindow messages for storage
        var toStore = enableMemory && memoryWindow > 0 ? history.slice(-memoryWindow * 2) : history;
        sessionStorage.setItem(storageKey + '_history', JSON.stringify(toStore));
      } catch (e) {
        // sessionStorage full — clear and continue
        sessionStorage.removeItem(storageKey + '_history');
      }
    }

    // Check limits on init
    if (enableLimits && userMsgCount >= maxMessages) {
      inputBar.classList.add('pn-cm-chatbot-input-bar--disabled');
      appendMessage('system', limitMessage, true);
    }
  }

  /* ── Init all chatbots on page ── */
  document.addEventListener('DOMContentLoaded', function () {
    var widgets = document.querySelectorAll('.pn-cm-chatbot');
    for (var i = 0; i < widgets.length; i++) {
      initChatbot(widgets[i]);
    }
  });
})();
