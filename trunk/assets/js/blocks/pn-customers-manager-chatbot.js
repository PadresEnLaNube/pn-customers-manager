(function(blocks, element, i18n, blockEditor, components) {
  var registerBlockType = blocks.registerBlockType;
  var Fragment = element.Fragment;
  var __ = i18n.__;
  var InspectorControls = blockEditor.InspectorControls;
  var PanelBody = components.PanelBody;
  var SelectControl = components.SelectControl;

  var funnelsData = (window.pnCmChatbotBlock && window.pnCmChatbotBlock.funnels) || [];

  function getFunnelOptions() {
    var opts = [{ label: __('-- Select funnel --', 'pn-customers-manager'), value: '' }];
    for (var i = 0; i < funnelsData.length; i++) {
      opts.push({
        label: funnelsData[i].funnelTitle,
        value: String(funnelsData[i].funnelId),
      });
    }
    return opts;
  }

  function getChatbotOptions(funnelId) {
    var opts = [{ label: __('-- Select chatbot --', 'pn-customers-manager'), value: '' }];
    if (!funnelId) return opts;
    for (var i = 0; i < funnelsData.length; i++) {
      if (String(funnelsData[i].funnelId) === String(funnelId)) {
        var nodes = funnelsData[i].chatbotNodes || [];
        for (var j = 0; j < nodes.length; j++) {
          opts.push({
            label: nodes[j].label,
            value: nodes[j].nodeId,
          });
        }
        break;
      }
    }
    return opts;
  }

  registerBlockType('pn-customers-manager/chatbot', {
    apiVersion: 3,
    title: __('Chatbot', 'pn-customers-manager'),
    icon: 'format-chat',
    category: 'widgets',
    attributes: {
      funnelId: {
        type: 'number',
        default: 0,
      },
      nodeId: {
        type: 'string',
        default: '',
      },
    },
    edit: function(props) {
      var attributes = props.attributes;
      var setAttributes = props.setAttributes;

      var selectedFunnelLabel = '';
      var selectedChatbotLabel = '';
      if (attributes.funnelId) {
        for (var i = 0; i < funnelsData.length; i++) {
          if (funnelsData[i].funnelId === attributes.funnelId) {
            selectedFunnelLabel = funnelsData[i].funnelTitle;
            var nodes = funnelsData[i].chatbotNodes || [];
            for (var j = 0; j < nodes.length; j++) {
              if (nodes[j].nodeId === attributes.nodeId) {
                selectedChatbotLabel = nodes[j].label;
                break;
              }
            }
            break;
          }
        }
      }

      return element.createElement(
        Fragment,
        null,
        element.createElement(
          InspectorControls,
          null,
          element.createElement(
            PanelBody,
            { title: __('Chatbot settings', 'pn-customers-manager'), initialOpen: true },
            element.createElement(SelectControl, {
              label: __('Funnel', 'pn-customers-manager'),
              value: attributes.funnelId ? String(attributes.funnelId) : '',
              options: getFunnelOptions(),
              onChange: function(value) {
                setAttributes({ funnelId: value ? parseInt(value, 10) : 0, nodeId: '' });
              },
            }),
            element.createElement(SelectControl, {
              label: __('Chatbot', 'pn-customers-manager'),
              value: attributes.nodeId || '',
              options: getChatbotOptions(attributes.funnelId),
              onChange: function(value) {
                setAttributes({ nodeId: value });
              },
            })
          )
        ),
        window.pnCmBlockPreview({
          icon: 'forum',
          title: __('Chatbot', 'pn-customers-manager'),
          description: attributes.funnelId && attributes.nodeId
            ? selectedFunnelLabel + ' - ' + selectedChatbotLabel
            : __('Select a funnel and chatbot in the block settings.', 'pn-customers-manager'),
          badges: [],
        })
      );
    },
    save: function() { return null; },
  });
})(window.wp.blocks, window.wp.element, window.wp.i18n, window.wp.blockEditor || window.wp.editor, window.wp.components);
