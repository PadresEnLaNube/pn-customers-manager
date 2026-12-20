/**
 * Shared Gutenberg Block Preview Helper.
 *
 * Provides a reusable, CTA-style preview for all plugin blocks
 * in the WordPress block editor.
 *
 * @since 1.2.49
 */
(function () {
  var el = window.wp.element.createElement;

  /**
   * Inject Material Icons Outlined font into the editor iframe (idempotent).
   */
  function ensureMaterialIcons() {
    var id = 'pn-cm-material-icons-outlined';

    // Reuse the plugin's local Material Icons stylesheet, already
    // enqueued in the editor (no third-party font service at runtime).
    var local = document.querySelector('link[href*="material-icons-outlined"]');
    if (!local) {
      return;
    }
    var href = local.href;

    // Check main document
    if (!document.getElementById(id)) {
      var link = document.createElement('link');
      link.id = id;
      link.rel = 'stylesheet';
      link.href = href;
      document.head.appendChild(link);
    }

    // Check editor iframe(s)
    var iframes = document.querySelectorAll('iframe[name="editor-canvas"]');
    for (var i = 0; i < iframes.length; i++) {
      try {
        var iframeDoc = iframes[i].contentDocument || iframes[i].contentWindow.document;
        if (iframeDoc && !iframeDoc.getElementById(id)) {
          var iframeLink = iframeDoc.createElement('link');
          iframeLink.id = id;
          iframeLink.rel = 'stylesheet';
          iframeLink.href = href;
          iframeDoc.head.appendChild(iframeLink);
        }
      } catch (e) {
        // Cross-origin iframe, skip
      }
    }
  }

  /**
   * Build a standardized block preview.
   *
   * @param {Object} options
   * @param {string} options.icon        - Material Icons Outlined icon name.
   * @param {string} options.title       - Block title.
   * @param {string} options.description - Block description.
   * @param {Array}  [options.badges]    - Optional config summary badges.
   * @return {Object} React element tree.
   */
  window.pnCmBlockPreview = function (options) {
    ensureMaterialIcons();

    var children = [
      el(
        'div',
        { className: 'pn-cm-block-preview__icon', key: 'icon' },
        el('i', { className: 'material-icons-outlined' }, options.icon || 'widgets')
      ),
      el(
        'div',
        { className: 'pn-cm-block-preview__title', key: 'title' },
        options.title || ''
      ),
      el(
        'p',
        { className: 'pn-cm-block-preview__description', key: 'desc' },
        options.description || ''
      ),
    ];

    if (options.badges && options.badges.length) {
      var badgeEls = [];
      for (var i = 0; i < options.badges.length; i++) {
        badgeEls.push(
          el(
            'span',
            { className: 'pn-cm-block-preview__badge', key: 'badge-' + i },
            options.badges[i]
          )
        );
      }
      children.push(
        el('div', { className: 'pn-cm-block-preview__badges', key: 'badges' }, badgeEls)
      );
    }

    return el('div', { className: 'pn-cm-block-preview' }, children);
  };
})();
