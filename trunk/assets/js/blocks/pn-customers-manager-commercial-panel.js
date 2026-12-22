(function(blocks, element, i18n) {
  var registerBlockType = blocks.registerBlockType;
  var __ = i18n.__;

  registerBlockType('pn-customers-manager/commercial-panel', {
    apiVersion: 3,
    title: __('Commercial Panel pn-customers-manager', 'pn-customers-manager'),
    icon: 'businessperson',
    category: 'widgets',
    attributes: {},
    edit: function() {
      return window.pnCmBlockPreview({
        icon: 'storefront',
        title: __('Commercial Panel', 'pn-customers-manager'),
        description: __('Displays the commercial agent panel with assigned organizations and budgets.', 'pn-customers-manager'),
        badges: [],
      });
    },
    save: function() { return null; },
  });
})(window.wp.blocks, window.wp.element, window.wp.i18n);
