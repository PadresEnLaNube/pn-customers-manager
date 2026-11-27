/**
 * Invoice List Gutenberg Block.
 *
 * @since 1.2.48
 */
(function (blocks, element, blockEditor, components) {
  var el = element.createElement;
  var InspectorControls = blockEditor.InspectorControls;
  var PanelBody = components.PanelBody;
  var ToggleControl = components.ToggleControl;
  var TextControl = components.TextControl;

  blocks.registerBlockType('pn-customers-manager/invoice-list', {
    apiVersion: 3,
    title: 'Invoice List',
    icon: 'media-spreadsheet',
    category: 'widgets',
    description: 'Display an invoice list with optional password-protected guest access.',

    attributes: {
      allowGuestAccess: { type: 'boolean', default: false },
      guestPassword:    { type: 'string',  default: '' },
    },

    edit: function (props) {
      var attrs = props.attributes;

      return el(
        element.Fragment,
        null,
        el(
          InspectorControls,
          null,
          el(
            PanelBody,
            { title: 'Guest Access', initialOpen: true },
            el(ToggleControl, {
              label: 'Allow access with password',
              help: attrs.allowGuestAccess
                ? 'Non-logged-in visitors can enter a password to view invoices in read-only mode.'
                : 'Only logged-in users can see the invoice list.',
              checked: attrs.allowGuestAccess,
              onChange: function (val) { props.setAttributes({ allowGuestAccess: val }); },
            }),
            attrs.allowGuestAccess
              ? el(TextControl, {
                  label: 'Password',
                  value: attrs.guestPassword,
                  onChange: function (val) { props.setAttributes({ guestPassword: val }); },
                })
              : null
          )
        ),
        window.pnCmBlockPreview({
          icon: 'receipt_long',
          title: 'Invoice List',
          description: 'Displays an invoice list with filtering, search, and status management.',
          badges: [].concat(attrs.allowGuestAccess ? ['guest access'] : []),
        })
      );
    },

    save: function () {
      return null; // Server-side rendered.
    },
  });
})(
  window.wp.blocks,
  window.wp.element,
  window.wp.blockEditor,
  window.wp.components
);
