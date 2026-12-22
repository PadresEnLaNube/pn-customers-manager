(function(blocks, element, i18n, blockEditor, components) {
  const { registerBlockType } = blocks;
  const { Fragment } = element;
  const { __ } = i18n;
  const { InspectorControls } = blockEditor;
  const { PanelBody, TextControl, ToggleControl, CheckboxControl } = components;

  // Campos públicos ofl CPT Organization obtenidos desde PHP
  // Se obtienen dinámicamente desde pnCustomersManagerOrganizationFields (localizado desde PHP)
  const ORGANIZATION_FIELDS = (typeof pnCustomersManagerOrganizationFields !== 'undefined' && Array.isArray(pnCustomersManagerOrganizationFields))
    ? pnCustomersManagerOrganizationFields
    : [];

  registerBlockType('pn-customers-manager/client-form', {
    apiVersion: 3,
    title: __('Organization Form pn-customers-manager', 'pn-customers-manager'),
    icon: 'forms',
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
      formId: {
        type: 'string',
        default: '',
      },
      organizationFields: {
        type: 'array',
        default: [],
      },
    },
    edit: (props) => {
      const { attributes, setAttributes } = props;

      const toggleOrganizationField = (fieldId, isChecked) => {
        const current = Array.isArray(attributes.organizationFields)
          ? attributes.organizationFields
          : [];

        if (isChecked) {
          if (!current.includes(fieldId)) {
            setAttributes({ organizationFields: [...current, fieldId] });
          }
        } else {
          setAttributes({
            organizationFields: current.filter((id) => id !== fieldId),
          });
        }
      };

      return (
        element.createElement(
          Fragment,
          null,
          element.createElement(
            InspectorControls,
            null,
            element.createElement(
              PanelBody,
              { title: __('Form settings', 'pn-customers-manager'), initialOpen: true },
              element.createElement(ToggleControl, {
                label: __('Show title', 'pn-customers-manager'),
                checked: attributes.showTitle,
                onChange: (value) => setAttributes({ showTitle: value }),
              }),
              element.createElement(TextControl, {
                label: __('Title', 'pn-customers-manager'),
                value: attributes.title,
                onChange: (value) => setAttributes({ title: value }),
                placeholder: __('Organization registration', 'pn-customers-manager'),
              }),
              element.createElement(TextControl, {
                label: __('Description', 'pn-customers-manager'),
                value: attributes.description,
                onChange: (value) => setAttributes({ description: value }),
                placeholder: __('Describe the purpose of the form…', 'pn-customers-manager'),
              }),
              element.createElement(TextControl, {
                label: __('Custom ID (optional)', 'pn-customers-manager'),
                value: attributes.formId,
                onChange: (value) => setAttributes({ formId: value }),
                help: __('Use it if you need a fixed ID for integrations.', 'pn-customers-manager'),
              })
            ),
            element.createElement(
              PanelBody,
              { title: __('Organization fields', 'pn-customers-manager'), initialOpen: false },
              element.createElement(
                'p',
                null,
                __('Title and description are required. Select which other Organization CPT fields will be shown in the form.', 'pn-customers-manager')
              ),
              ORGANIZATION_FIELDS.map((field) =>
                element.createElement(CheckboxControl, {
                  key: field.id,
                  label: field.label,
                  checked: Array.isArray(attributes.organizationFields)
                    ? attributes.organizationFields.includes(field.id)
                    : false,
                  onChange: (isChecked) => toggleOrganizationField(field.id, isChecked),
                })
              )
            )
          ),
          window.pnCmBlockPreview({
            icon: 'person_add',
            title: __('Client Form', 'pn-customers-manager'),
            description: __('Displays an organization registration form with configurable fields.', 'pn-customers-manager'),
            badges: [],
          })
        )
      );
    },
    save: () => null,
  });
})(window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.blockEditor || window.wp.editor, window.wp.components);

