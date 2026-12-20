(function ($) {
  'use strict';

  /*
   * Local QR rendering.
   *
   * The server prints a .pn-cm-qr-code placeholder whose text is the
   * ticket code; this script replaces it with a canvas generated in the
   * browser by the vendored qrcode-generator library
   * (assets/js/qrcode.min.js). No third-party QR service is contacted.
   * A MutationObserver covers placeholders injected later via AJAX
   * (e.g. the QR ticket detail popup).
   */

  function renderQr(el) {
    if (!el || el.getAttribute('data-pn-cm-qr-rendered') === '1') {
      return;
    }
    var code = (el.textContent || '').trim();
    if (!code || typeof window.qrcode !== 'function') {
      return;
    }
    var size = parseInt(el.style.width, 10) || el.clientWidth || 150;

    var qr;
    try {
      qr = window.qrcode(0, 'M');
      qr.addData(code);
      qr.make();
    } catch (e) {
      return; // Keep the plain code text as fallback.
    }

    var count = qr.getModuleCount();
    var quiet = 2; // quiet-zone modules on each side
    var scale = Math.max(1, Math.floor(size / (count + quiet * 2)));
    var px = scale * (count + quiet * 2);

    var canvas = document.createElement('canvas');
    canvas.width = px;
    canvas.height = px;
    canvas.style.width = size + 'px';
    canvas.style.height = 'auto';
    canvas.style.maxWidth = '100%';
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', 'QR Code: ' + code);

    var ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, px, px);
    ctx.fillStyle = '#000000';
    for (var row = 0; row < count; row++) {
      for (var col = 0; col < count; col++) {
        if (qr.isDark(row, col)) {
          ctx.fillRect((col + quiet) * scale, (row + quiet) * scale, scale, scale);
        }
      }
    }

    el.setAttribute('data-pn-cm-qr-rendered', '1');
    el.textContent = '';
    el.appendChild(canvas);
  }

  function renderAll(root) {
    var scope = root && root.querySelectorAll ? root : document;
    var els = scope.querySelectorAll('.pn-cm-qr-code');
    for (var i = 0; i < els.length; i++) {
      renderQr(els[i]);
    }
    if (scope.classList && scope.classList.contains('pn-cm-qr-code')) {
      renderQr(scope);
    }
  }

  $(document).ready(function () {
    renderAll(document);

    if (window.MutationObserver) {
      var observer = new MutationObserver(function (mutations) {
        for (var i = 0; i < mutations.length; i++) {
          var added = mutations[i].addedNodes;
          for (var j = 0; j < added.length; j++) {
            if (added[j].nodeType === 1) {
              renderAll(added[j]);
            }
          }
        }
      });
      observer.observe(document.body, { childList: true, subtree: true });
    }
  });

  // Exposed for code that injects QR placeholders and wants an
  // immediate render instead of waiting for the observer.
  window.pnCmRenderQrCodes = renderAll;
})(jQuery);
