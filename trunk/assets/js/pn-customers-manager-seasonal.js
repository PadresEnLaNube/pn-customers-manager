/**
 * PN Seasonal Decorations - snow-cap placement.
 *
 * Shared suite script (defined once in BasePN and copied into
 * every suite plugin unchanged, like the page-wide layer
 * markup): the Christmas snow strips on the suite's buttons,
 * floating tabs, section headers and popups (and the buttons
 * popups host) are pure CSS, but CSS
 * alone would lay the same silhouette on every element, which
 * reads as a sticker. This script deals each decorated
 * element its own snow at load: about a third of them stay
 * bare (pn-seasonal-cap-none), and the rest get one of the
 * six silhouettes the stylesheet draws (pn-seasonal-cap-v2
 * to pn-seasonal-cap-v6; the first silhouette is the
 * default) plus a random mirror (pn-seasonal-cap-flip), so
 * two neighbouring buttons never wear the same snow.
 * Elements added later (popups, lazily loaded settings
 * sections) are dealt as they appear. Without the script
 * every element wears the first silhouette. Purely
 * decorative: it only adds classes to elements the seasonal
 * stylesheet already decorates.
 */
(function () {
	'use strict';

	var body = document.body;
	if (!body || body.className.indexOf('seasonal-christmas') === -1) {
		return;
	}

	var PREFIXES = [
		'basepn',
		'mailpn',
		'userspn',
		'pn-customers-manager',
		'pn-tasks-manager',
		'pn-cookies-manager',
		'pn-learning-manager',
		'pn-analytics',
		'pn-plugins-manager',
		'pn-suite-pro'
	];

	var selectors = [];
	PREFIXES.forEach(function (prefix) {
		selectors.push('.' + prefix + '-btn');
		selectors.push('.' + prefix + '-panel-section-header', '.' + prefix + '-section-header');
		selectors.push('.' + prefix + '-popup');
		selectors.push(
			'.' + prefix + '-popup button:not([class*="-popup-close"]):not([class*="-panel-close"])',
			'.' + prefix + '-popup .button:not(input):not([class*="-popup-close"]):not([class*="-panel-close"])',
			'.' + prefix + '-popup .btn:not(input):not([class*="-popup-close"]):not([class*="-panel-close"])'
		);
	});

	var tabSelectors = [
		'.pn-learning-manager-lesson-popup-list-icon-wrapper',
		'.pn-learning-manager-achievements-tab',
		'.pn-learning-manager-discussion-tab',
		'.pn-learning-manager-sidebar-toggle'
	];
	selectors = selectors.concat(tabSelectors);

	// The cookie settings panel is a popup in all but name:
	// it shares the popup top-edge rule in its plugin's sheet,
	// so it and the buttons it hosts are dealt here too (the
	// selectors simply match nothing where the panel is not
	// printed).
	var panelSelectors = [
		'.pn-cookies-manager-settings-panel',
		'.pn-cookies-manager-settings-panel button:not([class*="-panel-close"])',
		'.pn-cookies-manager-settings-panel .pn-cookies-manager-banner-btn'
	];
	selectors = selectors.concat(panelSelectors);

	// Whole-platform scope: the theme's own buttons wear the
	// strip too (see the pn-seasonal-global block of the
	// seasonal stylesheet).
	if (body.className.indexOf('pn-seasonal-global-christmas') !== -1) {
		selectors.push('button', '.button', '.btn', '.wp-block-button__link', '.elementor-button', '.ast-button');
	}

	var SELECTOR = selectors.join(',');

	var CAP_SILHOUETTES = 6;
	// Roughly one element in three stays bare.
	var CAP_BARE_CHANCE = 0.3;

	function decorate(el) {
		if (el.hasAttribute('data-pn-seasonal-cap')) {
			return;
		}
		el.setAttribute('data-pn-seasonal-cap', '1');
		if (Math.random() < CAP_BARE_CHANCE) {
			el.classList.add('pn-seasonal-cap-none');
			return;
		}
		var silhouette = 1 + Math.floor(Math.random() * CAP_SILHOUETTES);
		if (silhouette > 1) {
			el.classList.add('pn-seasonal-cap-v' + silhouette);
		}
		if (Math.random() < 0.5) {
			el.classList.add('pn-seasonal-cap-flip');
		}
	}

	function decorateAll(root) {
		if (!root || root.nodeType !== 1) {
			return;
		}
		if (root.matches && root.matches(SELECTOR)) {
			decorate(root);
		}
		if (root.querySelectorAll) {
			var found = root.querySelectorAll(SELECTOR);
			for (var i = 0; i < found.length; i++) {
				decorate(found[i]);
			}
		}
	}

	decorateAll(body);

	if (typeof MutationObserver !== 'undefined') {
		var pending = [];
		var scheduled = false;
		var observer = new MutationObserver(function (mutations) {
			for (var i = 0; i < mutations.length; i++) {
				var added = mutations[i].addedNodes;
				for (var j = 0; j < added.length; j++) {
					if (added[j].nodeType === 1) {
						pending.push(added[j]);
					}
				}
			}
			if (pending.length && !scheduled) {
				scheduled = true;
				window.setTimeout(function () {
					var batch = pending;
					pending = [];
					scheduled = false;
					for (var k = 0; k < batch.length; k++) {
						decorateAll(batch[k]);
					}
				}, 60);
			}
		});
		observer.observe(body, { childList: true, subtree: true });
	}
})();
