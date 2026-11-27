(function(blocks, element, i18n, blockEditor, components) {
  var registerBlockType = blocks.registerBlockType;
  var Fragment = element.Fragment;
  var __ = i18n.__;
  var InspectorControls = blockEditor.InspectorControls;
  var PanelBody = components.PanelBody;
  var TextControl = components.TextControl;
  var CheckboxControl = components.CheckboxControl;
  var Button = components.Button;

  var blockData = window.pnCmProductCalendarBlock || {};
  var products = blockData.products || [];
  var labels = blockData.i18n || {};

  registerBlockType('pn-customers-manager/product-calendar', {
    apiVersion: 3,
    title: labels.title || __('Calendario de producto', 'pn-customers-manager'),
    icon: 'calendar-alt',
    category: 'widgets',
    description: __('Bloque para mostrar un calendario centrado y extractos con CTA de los productos con Calendario de producto seleccionados.', 'pn-customers-manager'),
    attributes: {
      selectedProducts: {
        type: 'array',
        default: null
      },
      heading: {
        type: 'string',
        default: ''
      },
      buttonText: {
        type: 'string',
        default: labels.defaultBtnText || 'Comprar producto'
      }
    },

    edit: function(props) {
      var attributes = props.attributes;
      var setAttributes = props.setAttributes;

      var allIds = products.map(function(p) { return p.id; });
      var selected = attributes.selectedProducts;

      // Initialize with all products if selected is null (first insert)
      if (selected === null || typeof selected === 'undefined') {
        selected = allIds;
        setAttributes({ selectedProducts: allIds });
      }

      function toggleProduct(pid, checked) {
        var pidNum = parseInt(pid, 10);
        var updated = selected.slice();
        if (checked) {
          if (updated.indexOf(pidNum) === -1) {
            updated.push(pidNum);
          }
        } else {
          updated = updated.filter(function(id) { return id !== pidNum; });
        }
        setAttributes({ selectedProducts: updated });
      }

      function selectAll() {
        setAttributes({ selectedProducts: allIds.slice() });
      }

      function deselectAll() {
        setAttributes({ selectedProducts: [] });
      }

      var selectedProductsList = products.filter(function(p) {
        return selected.indexOf(p.id) !== -1;
      });

      return element.createElement(
        Fragment,
        null,
        element.createElement(
          InspectorControls,
          null,
          element.createElement(
            PanelBody,
            { title: __('Ajustes del Calendario de producto', 'pn-customers-manager'), initialOpen: true },
            element.createElement(TextControl, {
              label: labels.heading || __('Título del bloque', 'pn-customers-manager'),
              value: attributes.heading,
              onChange: function(val) { setAttributes({ heading: val }); }
            }),
            element.createElement(TextControl, {
              label: labels.buttonText || __('Texto del botón CTA', 'pn-customers-manager'),
              value: attributes.buttonText,
              onChange: function(val) { setAttributes({ buttonText: val }); }
            }),
            element.createElement('div', { style: { marginTop: '20px' } },
              element.createElement('label', {
                style: { display: 'block', fontWeight: '700', marginBottom: '8px', fontSize: '13px' }
              }, labels.selectProducts || __('Productos a mostrar en el bloque', 'pn-customers-manager')),

              products.length > 0 ? element.createElement('div', { style: { display: 'flex', gap: '8px', marginBottom: '12px' } },
                element.createElement(Button, {
                  isSecondary: true,
                  isSmall: true,
                  onClick: selectAll
                }, labels.selectAll || __('Seleccionar todos', 'pn-customers-manager')),
                element.createElement(Button, {
                  isSecondary: true,
                  isSmall: true,
                  onClick: deselectAll
                }, labels.deselectAll || __('Deseleccionar todos', 'pn-customers-manager'))
              ) : null,

              products.length === 0
                ? element.createElement('p', { style: { color: '#888', fontSize: '13px' } }, labels.noProductsFound || __('No hay productos con Calendario de producto activado.', 'pn-customers-manager'))
                : products.map(function(p) {
                    var isChecked = selected.indexOf(p.id) !== -1;
                    return element.createElement(CheckboxControl, {
                      key: p.id,
                      label: p.title + ' (ID: ' + p.id + ')',
                      checked: isChecked,
                      onChange: function(checked) { toggleProduct(p.id, checked); }
                    });
                  })
            )
          )
        ),
        window.pnCmBlockPreview({
          icon: 'calendar_month',
          title: __('Product Calendar', 'pn-customers-manager'),
          description: __('Displays an interactive calendar with product dates and CTA buttons.', 'pn-customers-manager'),
          badges: [selectedProductsList.length + ' products'],
        })
      );
    },
    save: function() { return null; } // Dynamic render callback in PHP
  });
})(window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.blockEditor || window.wp.editor, window.wp.components);
