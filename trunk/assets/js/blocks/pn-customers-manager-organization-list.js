(function(blocks, element, i18n, blockEditor, components) {
  const { registerBlockType } = blocks;
  const { Fragment } = element;
  const { __ } = i18n;
  const { InspectorControls } = blockEditor;
  const { PanelBody, TextControl, ToggleControl, RangeControl } = components;

  registerBlockType('pn-customers-manager/organization-list', {
    apiVersion: 3,
    title: __('Organization List', 'pn-customers-manager'),
    icon: 'list-view',
    category: 'widgets',
    description: __('Displays a list of organizations from the CRM.', 'pn-customers-manager'),
    attributes: {
      showSearch: {
        type: 'boolean',
        default: true,
      },
      showAddButton: {
        type: 'boolean',
        default: true,
      },
      postsPerPage: {
        type: 'number',
        default: 10,
      },
    },
    edit: (props) => {
      const { attributes, setAttributes } = props;

      return (
        element.createElement(
          Fragment,
          null,
          element.createElement(
            InspectorControls,
            null,
            element.createElement(
              PanelBody,
              { title: __('List Settings', 'pn-customers-manager'), initialOpen: true },
              element.createElement(ToggleControl, {
                label: __('Show search', 'pn-customers-manager'),
                checked: attributes.showSearch,
                onChange: (value) => setAttributes({ showSearch: value }),
                help: __('Shows the search field to filter organizations.', 'pn-customers-manager'),
              }),
              element.createElement(ToggleControl, {
                label: __('Show add button', 'pn-customers-manager'),
                checked: attributes.showAddButton,
                onChange: (value) => setAttributes({ showAddButton: value }),
                help: __('Shows the button to add new organizations.', 'pn-customers-manager'),
              }),
              element.createElement(RangeControl, {
                label: __('Organizations per page', 'pn-customers-manager'),
                value: attributes.postsPerPage,
                onChange: (value) => setAttributes({ postsPerPage: value }),
                min: 1,
                max: 50,
                help: __('Number of organizations to display per page.', 'pn-customers-manager'),
              })
            )
          ),
          window.pnCmBlockPreview({
            icon: 'business',
            title: __('Organization List', 'pn-customers-manager'),
            description: __('Displays a list of organizations from the CRM with search and pagination.', 'pn-customers-manager'),
            badges: [attributes.postsPerPage + '/page'],
          })
        )
      );
    },
    save: () => null, // The block is dynamically rendered on the server
  });
})(window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.blockEditor || window.wp.editor, window.wp.components);

