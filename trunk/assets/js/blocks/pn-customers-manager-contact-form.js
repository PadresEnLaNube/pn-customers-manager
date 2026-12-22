(function(blocks, element, i18n, blockEditor, components) {
  const { registerBlockType } = blocks;
  const { Fragment } = element;
  const { __ } = i18n;
  const { InspectorControls } = blockEditor;
  const { PanelBody, TextControl, ToggleControl, TextareaControl } = components;

  registerBlockType('pn-customers-manager/contact-form', {
    apiVersion: 3,
    title: __('Contact Form pn-customers-manager', 'pn-customers-manager'),
    icon: 'email',
    category: 'widgets',
    attributes: {
      showTitle: {
        type: 'boolean',
        default: true,
      },
      title: {
        type: 'string',
        default: '',
      },
      description: {
        type: 'string',
        default: '',
      },
      recipientEmail: {
        type: 'string',
        default: '',
      },
      redirectUrl: {
        type: 'string',
        default: '',
      },
      fixedSubject: {
        type: 'string',
        default: '',
      },
      activecampaignTag: {
        type: 'string',
        default: '',
      },
    },
    edit: function(props) {
      var attributes = props.attributes;
      var setAttributes = props.setAttributes;

      return (
        element.createElement(
          Fragment,
          null,
          element.createElement(
            InspectorControls,
            null,
            element.createElement(
              PanelBody,
              { title: __('Contact form settings', 'pn-customers-manager'), initialOpen: true },
              element.createElement(ToggleControl, {
                label: __('Show title', 'pn-customers-manager'),
                checked: attributes.showTitle,
                onChange: function(value) { setAttributes({ showTitle: value }); },
              }),
              element.createElement(TextControl, {
                label: __('Title', 'pn-customers-manager'),
                value: attributes.title,
                onChange: function(value) { setAttributes({ title: value }); },
                placeholder: __('Contact', 'pn-customers-manager'),
              }),
              element.createElement(TextareaControl, {
                label: __('Description', 'pn-customers-manager'),
                value: attributes.description,
                onChange: function(value) { setAttributes({ description: value }); },
                placeholder: __('Send us a message and we will get back to you as soon as possible.', 'pn-customers-manager'),
              }),
              element.createElement(TextControl, {
                label: __('Recipient email', 'pn-customers-manager'),
                value: attributes.recipientEmail,
                onChange: function(value) { setAttributes({ recipientEmail: value }); },
                help: __('Leave empty to use the site administrator email.', 'pn-customers-manager'),
                placeholder: 'admin@example.com',
              }),
              element.createElement(TextControl, {
                label: __('Redirect URL', 'pn-customers-manager'),
                value: attributes.redirectUrl,
                onChange: function(value) { setAttributes({ redirectUrl: value }); },
                help: __('Page shown after a successful submission, e.g. a thank-you page. Leave empty to show the success message on this page.', 'pn-customers-manager'),
                placeholder: 'https://',
              }),
              element.createElement(TextControl, {
                label: __('Fixed subject', 'pn-customers-manager'),
                value: attributes.fixedSubject,
                onChange: function(value) { setAttributes({ fixedSubject: value }); },
                help: __('Subject used for the notification email instead of the one typed by the visitor. Leave empty to use the visitor subject.', 'pn-customers-manager'),
              }),
              element.createElement(TextControl, {
                label: __('ActiveCampaign tag', 'pn-customers-manager'),
                value: attributes.activecampaignTag,
                onChange: function(value) { setAttributes({ activecampaignTag: value }); },
                help: __('Optional. Tag applied to the contact in ActiveCampaign after the submission, when the official ActiveCampaign plugin is connected.', 'pn-customers-manager'),
              })
            )
          ),
          window.pnCmBlockPreview({
            icon: 'mail',
            title: __('Contact Form', 'pn-customers-manager'),
            description: __('Displays a contact form with name, email, and message fields.', 'pn-customers-manager'),
            badges: [],
          })
        )
      );
    },
    save: function() { return null; },
  });
})(window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.blockEditor || window.wp.editor, window.wp.components);
