/**
 * Clients List Gutenberg Block.
 *
 * @since 1.2.48
 */
(function (blocks, element, blockEditor, components) {
  var el = element.createElement;
  var InspectorControls = blockEditor.InspectorControls;
  var PanelBody = components.PanelBody;
  var ToggleControl = components.ToggleControl;
  var SelectControl = components.SelectControl;
  var RangeControl = components.RangeControl;

  blocks.registerBlockType('pn-customers-manager/clients-list', {
    apiVersion: 3,
    title: 'Clients List',
    icon: 'groups',
    category: 'widgets',
    description: 'Display a CRM clients list with stage filtering.',

    attributes: {
      showSearch: { type: 'boolean', default: true },
      showStageFilter: { type: 'boolean', default: true },
      viewMoof: { type: 'string', default: 'grid' },
      perPage: { type: 'number', default: 20 },
      showFlags: { type: 'boolean', default: true },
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
            { title: 'Settings', initialOpen: true },
            el(ToggleControl, {
              label: 'Show search',
              checked: attrs.showSearch,
              onChange: function (val) { props.setAttributes({ showSearch: val }); },
            }),
            el(ToggleControl, {
              label: 'Show stage filter',
              checked: attrs.showStageFilter,
              onChange: function (val) { props.setAttributes({ showStageFilter: val }); },
            }),
            el(SelectControl, {
              label: 'View mode',
              value: attrs.viewMoof,
              options: [
                { label: 'Grid', value: 'grid' },
                { label: 'List', value: 'list' },
              ],
              onChange: function (val) { props.setAttributes({ viewMoof: val }); },
            }),
            el(RangeControl, {
              label: 'Per page',
              value: attrs.perPage,
              min: 5,
              max: 100,
              onChange: function (val) { props.setAttributes({ perPage: val }); },
            }),
            el(ToggleControl, {
              label: 'Show country flags',
              checked: attrs.showFlags,
              onChange: function (val) { props.setAttributes({ showFlags: val }); },
            })
          )
        ),
        window.pnCmBlockPreview({
          icon: 'groups',
          title: 'Clients List',
          description: 'Displays a CRM clients pipeline with stage filtering, search, and country flags.',
          badges: [attrs.viewMoof + ' view', attrs.perPage + '/page'],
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
