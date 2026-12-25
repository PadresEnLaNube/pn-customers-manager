(function($) {
  'use strict';

  $(document).ready(function() {
    if ($('.pn-customers-manager-password-checker').length) {
      var pass_view_state = false;

      function pn_customers_manager_pass_check_strength(pass) {
        var strength = 0;
        var password = $('.pn-customers-manager-password-strength');
        var low_upper_case = password.closest('.pn-customers-manager-password-checker').find('.low-upper-case i');
        var number = password.closest('.pn-customers-manager-password-checker').find('.one-number i');
        var special_char = password.closest('.pn-customers-manager-password-checker').find('.one-special-char i');
        var eight_chars = password.closest('.pn-customers-manager-password-checker').find('.eight-character i');

        //If pass contains both lower and uppercase characters
        if (pass.match(/([a-z].*[A-Z])|([A-Z].*[a-z])/)) {
          strength += 1;
          low_upper_case.text('task_alt');
        } else {
          low_upper_case.text('radio_button_unchecked');
        }

        //If it has numbers and characters
        if (pass.match(/([0-9])/)) {
          strength += 1;
          number.text('task_alt');
        } else {
          number.text('radio_button_unchecked');
        }

        //If it has one special character
        if (pass.match(/([!,%,&,@,#,$,^,*,?,_,~,|,¬,+,ç,-,€])/)) {
          strength += 1;
          special_char.text('task_alt');
        } else {
          special_char.text('radio_button_unchecked');
        }

        //If pass is greater than 7
        if (pass.length > 7) {
          strength += 1;
          eight_chars.text('task_alt');
        } else {
          eight_chars.text('radio_button_unchecked');
        }

        // If value is less than 2
        if (strength < 2) {
          $('.pn-customers-manager-password-strength-bar').removeClass('pn-customers-manager-progress-bar-warning pn-customers-manager-progress-bar-success').addClass('pn-customers-manager-progress-bar-danger').css('width', '10%');
        } else if (strength == 3) {
          $('.pn-customers-manager-password-strength-bar').removeClass('pn-customers-manager-progress-bar-success pn-customers-manager-progress-bar-danger').addClass('pn-customers-manager-progress-bar-warning').css('width', '60%');
        } else if (strength == 4) {
          $('.pn-customers-manager-password-strength-bar').removeClass('pn-customers-manager-progress-bar-warning pn-customers-manager-progress-bar-danger').addClass('pn-customers-manager-progress-bar-success').css('width', '100%');
        }
      }

      $(document).on('click', '.pn-customers-manager-show-pass', function(e){
        e.preventDefault();
        var pn_customers_manager_btn = $(this);
        var password_input = pn_customers_manager_btn.siblings('.pn-customers-manager-password-strength');

        if (pass_view_state) {
          password_input.attr('type', 'password');
          pn_customers_manager_btn.find('i').text('visibility');
          pass_view_state = false;
        } else {
          password_input.attr('type', 'text');
          pn_customers_manager_btn.find('i').text('visibility_off');
          pass_view_state = true;
        }
      });

      $(document).on('keyup', ('.pn-customers-manager-password-strength'), function(e){
        pn_customers_manager_pass_check_strength($('.pn-customers-manager-password-strength').val());

        if (!$('#pn-customers-manager-popover-pass').is(':visible')) {
          $('#pn-customers-manager-popover-pass').fadeIn('slow');
        }

        if (!$('.pn-customers-manager-show-pass').is(':visible')) {
          $('.pn-customers-manager-show-pass').fadeIn('slow');
        }
      });
    }
    
    $(document).on('mouseover', '.pn-customers-manager-input-star', function(e){
      if (!$(this).closest('.pn-customers-manager-input-stars').hasClass('clicked')) {
        $(this).text('star');
        $(this).prevAll('.pn-customers-manager-input-star').text('star');
      }
    });

    $(document).on('mouseout', '.pn-customers-manager-input-stars', function(e){
      if (!$(this).hasClass('clicked')) {
        $(this).find('.pn-customers-manager-input-star').text('star_border');
      }
    });

    $(document).on('click', '.pn-customers-manager-input-star', function(e){
      e.preventDefault();
      e.stopPropagation();
      e.stopImmediatePropagation();

      $(this).closest('.pn-customers-manager-input-stars').addClass('clicked');
      $(this).closest('.pn-customers-manager-input-stars').find('.pn-customers-manager-input-star').text('star_border');
      $(this).text('star');
      $(this).prevAll('.pn-customers-manager-input-star').text('star');
      $(this).closest('.pn-customers-manager-input-stars').siblings('.pn-customers-manager-input-hidden-stars').val($(this).prevAll('.pn-customers-manager-input-star').length + 1);
    });

    $(document).on('change', '.pn-customers-manager-input-hidden-stars', function(e){
      $(this).siblings('.pn-customers-manager-input-stars').find('.pn-customers-manager-input-star').text('star_border');
      $(this).siblings('.pn-customers-manager-input-stars').find('.pn-customers-manager-input-star').slice(0, $(this).val()).text('star');
    });

    // Register event listener unconditionally (delegated events work for dynamic content)
    $(document).on('change', '.pn-customers-manager-field[data-pn-customers-manager-parent]', function(e) {
      cm_pn_form_update();
    });

    // Call form update on document ready if fields exist
    if ($('.pn-customers-manager-field[data-pn-customers-manager-parent]').length) {
      cm_pn_form_update();
    }

    if ($('.pn-customers-manager-html-multi-group').length) {
      $(document).on('click', '.pn-customers-manager-html-multi-remove-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();

        var pn_customers_manager_users_btn = $(this);

        if (pn_customers_manager_users_btn.closest('.pn-customers-manager-html-multi-wrapper').find('.pn-customers-manager-html-multi-group').length > 1) {
          $(this).closest('.pn-customers-manager-html-multi-group').remove();
        } else {
          $(this).closest('.pn-customers-manager-html-multi-group').find('input, select, textarea').val('');
        }
      });

      $(document).on('click', '.pn-customers-manager-html-multi-add-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();

        var wrapper = $(this).closest('.pn-customers-manager-html-multi-wrapper');
        wrapper.find('.pn-customers-manager-html-multi-group:first').clone().insertAfter(wrapper.find('.pn-customers-manager-html-multi-group:last'));
        var newGroup = wrapper.find('.pn-customers-manager-html-multi-group:last');
        newGroup.find('input, textarea').val('');
        newGroup.find('select').each(function() {
          $(this).find('option').removeAttr('selected');
          this.selectedInofx = 0;
        });
        newGroup.find('[id]').removeAttr('id');

        wrapper.find('.pn-customers-manager-input-range').each(function(index, element) {
          $(this).siblings('.pn-customers-manager-input-range-output').html($(this).val());
        });
      });

      $('.pn-customers-manager-html-multi-wrapper').sortable({handle: '.pn-customers-manager-multi-sorting'});

      $(document).on('sortstop', '.pn-customers-manager-html-multi-wrapper', function(event, ui){
        pn_customers_manager_get_main_message(pn_customers_manager_i18n.ordered_element);
      });
    }

    if ($('.pn-customers-manager-input-range').length) {
      $('.pn-customers-manager-input-range').each(function(index, element) {
        $(this).siblings('.pn-customers-manager-input-range-output').html($(this).val());
      });

      $(document).on('input', '.pn-customers-manager-input-range', function(e) {
        $(this).siblings('.pn-customers-manager-input-range-output').html($(this).val());
      });
    }

    // Upload fields (Forms media fields and raw file inputs): intuitive drop
    // zone, drag and drop, and per-file rows with minimalist icon actions.
    {
      var pn_customers_manager_upload_types = {
        image: {btn: 'pn-customers-manager-image-btn', library: 'image', select: 'select_image', select_multiple: 'select_images'},
        video: {btn: 'pn-customers-manager-video-btn', library: 'video', select: 'select_video', select_multiple: 'select_videos'},
        audio: {btn: 'pn-customers-manager-audio-btn', library: 'audio', select: 'select_audio', select_multiple: 'select_audios'},
        file: {btn: 'pn-customers-manager-file-btn', library: null, select: 'select_file', select_multiple: 'select_files'}
      };

      function pn_customers_manager_upload_escape_html(text) {
        return $('<div>').text(text == null ? '' : String(text)).html();
      }

      function pn_customers_manager_upload_escape_attr(text) {
        return pn_customers_manager_upload_escape_html(text).replace(/"/g, '&quot;');
      }

      function pn_customers_manager_upload_format_size(bytes) {
        if (bytes === null || bytes === undefined || bytes === '' || isNaN(bytes)) {
          return '';
        }
        var units = ['B', 'KB', 'MB', 'GB', 'TB'];
        var i = 0;
        bytes = parseFloat(bytes);
        while (bytes >= 1024 && i < units.length - 1) {
          bytes = bytes / 1024;
          i++;
        }
        return (i === 0 ? bytes : bytes.toFixed(1)) + ' ' + units[i];
      }

      function pn_customers_manager_upload_icon(mime, type) {
        if (mime) {
          if (mime.indexOf('video/') === 0) { return 'movie'; }
          if (mime.indexOf('audio/') === 0) { return 'audiotrack'; }
          if (mime.indexOf('image/') === 0) { return 'image'; }
          if (mime === 'application/pdf') { return 'picture_as_pdf'; }
        }
        if (type === 'video') { return 'movie'; }
        if (type === 'audio') { return 'audiotrack'; }
        if (type === 'image') { return 'image'; }
        return 'insert_drive_file';
      }

      function pn_customers_manager_upload_row(block, attachment) {
        var type = block.attr('data-pn-customers-manager-upload-type');
        var icon_html;
        if (type === 'image' && attachment.thumb) {
          icon_html = '<img class="pn-customers-manager-upload-item-thumb" src="' + pn_customers_manager_upload_escape_attr(attachment.thumb) + '" alt="">';
        } else {
          icon_html = '<i class="material-icons-outlined" aria-hidden="true">' + pn_customers_manager_upload_icon(attachment.mime, type) + '</i>';
        }
        var remove_label = (pn_customers_manager_i18n.upload_remove || 'Remove') + (attachment.name ? ': ' + attachment.name : '');
        return '<div class="pn-customers-manager-upload-item" data-pn-customers-manager-upload-id="' + pn_customers_manager_upload_escape_attr(attachment.id) + '">' +
          '<span class="pn-customers-manager-upload-item-icon">' + icon_html + '</span>' +
          '<span class="pn-customers-manager-upload-item-meta">' +
            '<span class="pn-customers-manager-upload-item-name">' + pn_customers_manager_upload_escape_html(attachment.name) + '</span>' +
            (attachment.size ? '<span class="pn-customers-manager-upload-item-size">' + pn_customers_manager_upload_escape_html(attachment.size) + '</span>' : '') +
          '</span>' +
          '<button type="button" class="pn-customers-manager-upload-remove pn-customers-manager-tooltip" data-pn-customers-manager-upload-remove title="' + pn_customers_manager_upload_escape_attr(remove_label) + '" aria-label="' + pn_customers_manager_upload_escape_attr(remove_label) + '"><i class="material-icons-outlined" aria-hidden="true">close</i></button>' +
        '</div>';
      }

      function pn_customers_manager_upload_tooltips(block) {
        if ($.fn.tooltipster) {
          block.find('.pn-customers-manager-tooltip').tooltipster({maxWidth: 300, delayTouch: [0, 4000], customClass: 'pn-customers-manager-tooltip'});
        }
      }

      function pn_customers_manager_upload_zone_label(block, has_files) {
        var zone = block.find('.pn-customers-manager-upload-zone');
        var label = has_files ? zone.attr('data-pn-customers-manager-upload-edit') : zone.attr('data-pn-customers-manager-upload-add');
        zone.find('.pn-customers-manager-upload-zone-label').text(label);
        zone.attr('aria-label', label);
      }

      function pn_customers_manager_upload_sync(block) {
        var ids = [];
        block.find('.pn-customers-manager-upload-item').each(function() {
          var id = $(this).attr('data-pn-customers-manager-upload-id');
          if (id) {
            ids.push(id);
          }
        });
        block.find('.pn-customers-manager-upload-value').val(ids.join(',')).trigger('change');
        pn_customers_manager_upload_zone_label(block, ids.length > 0);
      }

      function pn_customers_manager_upload_open_frame(block) {
        var type = block.attr('data-pn-customers-manager-upload-type');
        var config = pn_customers_manager_upload_types[type];
        if (!config || typeof wp === 'undefined' || !wp.media) {
          return;
        }
        var multiple = block.attr('data-pn-customers-manager-upload-multiple') === 'true';
        var frame_config = {
          title: multiple ? pn_customers_manager_i18n[config.select_multiple] : pn_customers_manager_i18n[config.select],
          multiple: multiple
        };
        if (config.library) {
          frame_config.library = {type: config.library};
        }
        var upload_frame = wp.media(frame_config);
        upload_frame.states.add([
          new wp.media.controller.Library({
            id: 'post-gallery',
            title: multiple ? pn_customers_manager_i18n[config.select_multiple] : pn_customers_manager_i18n[config.select],
            priority: 20,
            toolbar: 'main-gallery',
            filterable: 'uploaded',
            library: wp.media.query(frame_config.library),
            multiple: multiple ? 'reset' : 'false',
            editable: true,
            allowLocalEdits: true,
            displaySettings: true,
            displayUserSettings: true
          })
        ]);
        upload_frame.on('select', function() {
          var attachments = upload_frame.state().get('selection').toJSON();
          var list = block.find('.pn-customers-manager-upload-list');
          list.html('');
          $.each(attachments, function(index, attachment) {
            var thumb = '';
            if (attachment.sizes && attachment.sizes.thumbnail) {
              thumb = attachment.sizes.thumbnail.url;
            } else if (attachment.sizes && attachment.sizes.medium) {
              thumb = attachment.sizes.medium.url;
            }
            list.append(pn_customers_manager_upload_row(block, {
              id: attachment.id,
              name: attachment.title || attachment.filename || '',
              mime: attachment.mime || '',
              size: attachment.filesizeHumanReadable || pn_customers_manager_upload_format_size(attachment.filesize),
              thumb: thumb
            }));
          });
          pn_customers_manager_upload_sync(block);
          pn_customers_manager_upload_tooltips(block);
        });
        upload_frame.open();
      }

      function pn_customers_manager_upload_set_waiting(block, waiting) {
        var loader = block.find('.pn-customers-manager-waiting');
        if (waiting) {
          loader.removeClass('pn-customers-manager-display-none').addClass('pn-customers-manager-display-block');
          block.addClass('pn-customers-manager-upload-uploading');
        } else {
          loader.addClass('pn-customers-manager-display-none').removeClass('pn-customers-manager-display-block');
          block.removeClass('pn-customers-manager-upload-uploading');
        }
      }

      function pn_customers_manager_upload_send(block, files) {
        if (typeof wpApiSettings === 'undefined' || !wpApiSettings.nonce || !wpApiSettings.root) {
          // No REST credentials on this screen: fall back to the media frame,
          // which has its own drag and drop uploader.
          pn_customers_manager_upload_open_frame(block);
          return;
        }
        var multiple = block.attr('data-pn-customers-manager-upload-multiple') === 'true';
        var list = block.find('.pn-customers-manager-upload-list');
        var queue = Array.prototype.slice.call(files);
        if (!multiple) {
          queue = queue.slice(0, 1);
          list.html('');
        }
        pn_customers_manager_upload_set_waiting(block, true);
        var upload_next = function() {
          if (!queue.length) {
            pn_customers_manager_upload_set_waiting(block, false);
            pn_customers_manager_upload_sync(block);
            pn_customers_manager_upload_tooltips(block);
            return;
          }
          var file = queue.shift();
          var form_data = new FormData();
          form_data.append('file', file, file.name);
          $.ajax({
            url: wpApiSettings.root + 'wp/v2/media',
            method: 'POST',
            data: form_data,
            processData: false,
            contentType: false,
            beforeSend: function(xhr) {
              xhr.setRequestHeader('X-WP-Nonce', wpApiSettings.nonce);
            }
          }).done(function(response) {
            var thumb = '';
            if (response.media_details && response.media_details.sizes && response.media_details.sizes.thumbnail) {
              thumb = response.media_details.sizes.thumbnail.source_url;
            }
            list.append(pn_customers_manager_upload_row(block, {
              id: response.id,
              name: (response.title && response.title.rendered) || response.slug || file.name,
              mime: response.mime_type || file.type || '',
              size: pn_customers_manager_upload_format_size(response.media_details ? response.media_details.filesize : file.size),
              thumb: thumb
            }));
            upload_next();
          }).fail(function() {
            pn_customers_manager_upload_set_waiting(block, false);
            pn_customers_manager_upload_sync(block);
            if (typeof pn_customers_manager_get_main_message === 'function') {
              pn_customers_manager_get_main_message(pn_customers_manager_i18n.an_error_has_occurred);
            }
          });
        };
        upload_next();
      }

      function pn_customers_manager_upload_raw_render(block) {
        var input = block.find('.pn-customers-manager-upload-native').get(0);
        var list = block.find('.pn-customers-manager-upload-list');
        list.html('');
        if (input && input.files && input.files.length) {
          var file = input.files[0];
          list.append(pn_customers_manager_upload_row(block, {
            id: '',
            name: file.name,
            mime: file.type || '',
            size: pn_customers_manager_upload_format_size(file.size),
            thumb: ''
          }));
          pn_customers_manager_upload_tooltips(block);
        }
        pn_customers_manager_upload_zone_label(block, list.find('.pn-customers-manager-upload-item').length > 0);
      }

      $(document).on('click', '.pn-customers-manager-image-btn, .pn-customers-manager-video-btn, .pn-customers-manager-audio-btn, .pn-customers-manager-file-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
        var block = $(this).closest('.pn-customers-manager-upload');
        if (!block.length || block.hasClass('pn-customers-manager-upload-disabled')) {
          return;
        }
        pn_customers_manager_upload_open_frame(block);
      });

      $(document).on('click', '.pn-customers-manager-upload-raw-zone', function() {
        var block = $(this).closest('.pn-customers-manager-upload');
        if (block.hasClass('pn-customers-manager-upload-disabled')) {
          return;
        }
        block.find('.pn-customers-manager-upload-native').trigger('click');
      });

      $(document).on('change', '.pn-customers-manager-upload-native', function() {
        pn_customers_manager_upload_raw_render($(this).closest('.pn-customers-manager-upload'));
      });

      $(document).on('click', '[data-pn-customers-manager-upload-remove]', function(e) {
        e.preventDefault();
        e.stopPropagation();
        var block = $(this).closest('.pn-customers-manager-upload');
        var item = $(this).closest('.pn-customers-manager-upload-item');
        if (block.hasClass('pn-customers-manager-upload-raw')) {
          block.find('.pn-customers-manager-upload-native').val('');
          item.remove();
          pn_customers_manager_upload_zone_label(block, false);
        } else {
          item.remove();
          pn_customers_manager_upload_sync(block);
        }
      });

      $(document).on('keydown', '.pn-customers-manager-upload-zone', function(e) {
        if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
          e.preventDefault();
          $(this).trigger('click');
        }
      });

      $(document).on('dragenter dragover', '.pn-customers-manager-upload-zone', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).addClass('pn-customers-manager-upload-dragover');
      });

      $(document).on('dragleave', '.pn-customers-manager-upload-zone', function(e) {
        if (e.relatedTarget && $.contains(this, e.relatedTarget)) {
          return;
        }
        $(this).removeClass('pn-customers-manager-upload-dragover');
      });

      $(document).on('drop', '.pn-customers-manager-upload-zone', function(e) {
        e.preventDefault();
        e.stopPropagation();
        var zone = $(this);
        zone.removeClass('pn-customers-manager-upload-dragover');
        var block = zone.closest('.pn-customers-manager-upload');
        if (block.hasClass('pn-customers-manager-upload-disabled')) {
          return;
        }
        var transfer = e.originalEvent ? e.originalEvent.dataTransfer : null;
        if (!transfer || !transfer.files || !transfer.files.length) {
          return;
        }
        if (block.hasClass('pn-customers-manager-upload-raw')) {
          var input = block.find('.pn-customers-manager-upload-native').get(0);
          try {
            input.files = transfer.files;
          } catch (err) {}
          pn_customers_manager_upload_raw_render(block);
        } else {
          pn_customers_manager_upload_send(block, transfer.files);
        }
      });
    }

    // CPT SEARCH FUNCTIONALITY
    // Use a single delegated event handler for all search toggles
    $(document).on('click', '.pn-customers-manager-cpt-search-toggle', function(e) {
      e.preventDefault();
      e.stopPropagation();
      e.stopImmediatePropagation();

      var searchToggle = $(this);
      var searchInput = searchToggle.siblings('.pn-customers-manager-cpt-search-input');
      var searchWrapper = searchToggle.closest('.pn-customers-manager-cpt-search-wrapper');
      var list = searchToggle.closest('.pn-customers-manager-cpt-list');
      
      // Find the list wrapper - it could be pn_cm_organization-list-wrapper or pn_cm_funnel-list-wrapper
      var listWrapper = list.siblings('.pn-customers-manager-cpt-list-wrapper');
      if (!listWrapper.length) {
        // Try finding it within the list container
        listWrapper = list.find('.pn-customers-manager-cpt-list-wrapper');
      }
      var itemsList = listWrapper.find('ul');

      if (searchInput.length && searchInput.hasClass('pn-customers-manager-display-none')) {
        // Show search input
        searchInput.removeClass('pn-customers-manager-display-none').focus();
        searchToggle.text('close');
        if (searchWrapper.length) {
          searchWrapper.addClass('pn-customers-manager-search-active');
        }
      } else if (searchInput.length) {
        // Hide search input and clear filter
        searchInput.addClass('pn-customers-manager-display-none').val('');
        searchToggle.text('search');
        if (searchWrapper.length) {
          searchWrapper.removeClass('pn-customers-manager-search-active');
        }
        
        // Show all items
        if (itemsList.length) {
          itemsList.find('li').show();
        }
      }
    });

    // Filter items on keyup - use delegated event handler
    $(document).on('keyup', '.pn-customers-manager-cpt-search-input', function(e) {
      var searchInput = $(this);
      var searchTerm = searchInput.val().toLowerCase().trim();
      var list = searchInput.closest('.pn-customers-manager-cpt-list');
      var listWrapper = list.siblings('.pn-customers-manager-cpt-list-wrapper');
      if (!listWrapper.length) {
        listWrapper = list.find('.pn-customers-manager-cpt-list-wrapper');
      }
      var itemsList = listWrapper.find('ul');
      
      // Determine the CPT type from the list classes
      var cptKey = '';
      if (list.hasClass('pn-customers-manager-pn_cm_organization-list')) {
        cptKey = 'pn_cm_organization';
      } else if (list.hasClass('pn-customers-manager-pn_cm_funnel-list')) {
        cptKey = 'pn_cm_funnel';
      }
      
      var addNewSelector = '.pn-customers-manager-add-new-cpt[data-' + cptKey + '-id="0"]';
      var items = itemsList.find('li:not(' + addNewSelector + ')');

      if (searchTerm === '') {
        // Show all items when search is empty
        items.show();
        // Also show the "Add new" item
        itemsList.find(addNewSelector).show();
      } else {
        // Filter items based on title
        items.each(function() {
          var itemTitle = $(this).find('.pn-customers-manager-display-inline-table a span').first().text().toLowerCase();
          if (itemTitle.includes(searchTerm)) {
            $(this).show();
          } else {
            $(this).hide();
          }
        });
        // Hide the "Add new" item when filtering
        itemsList.find(addNewSelector).hide();
      }
    });

    // Close search on escape key
    $(document).on('keydown', '.pn-customers-manager-cpt-search-input', function(e) {
      if (e.keyCode === 27) { // Escape key
        var searchInput = $(this);
        var searchToggle = searchInput.siblings('.pn-customers-manager-cpt-search-toggle');
        var searchWrapper = searchInput.closest('.pn-customers-manager-cpt-search-wrapper');
        var list = searchInput.closest('.pn-customers-manager-cpt-list');
        var listWrapper = list.siblings('.pn-customers-manager-cpt-list-wrapper');
        if (!listWrapper.length) {
          listWrapper = list.find('.pn-customers-manager-cpt-list-wrapper');
        }
        var itemsList = listWrapper.find('ul');

        searchInput.addClass('pn-customers-manager-display-none').val('');
        searchToggle.text('search');
        searchWrapper.removeClass('pn-customers-manager-search-active');
        
        // Show all items
        itemsList.find('li').show();
      }
    });

    // Single unified click outside handler for all search wrappers
    $(document).on('click', function(e) {
      // Check if clicked inside any search wrapper
      if ($(e.target).closest('.pn-customers-manager-cpt-search-wrapper').length) {
        return; // Sun't close if clicked inside search wrapper
      }

      // Find active search input (not hidden)
      var activeSearchInput = $('.pn-customers-manager-cpt-search-input:not(.pn-customers-manager-display-none)');
      if (activeSearchInput.length) {
        var activeSearchToggle = activeSearchInput.siblings('.pn-customers-manager-cpt-search-toggle');
        var activeSearchWrapper = activeSearchInput.closest('.pn-customers-manager-cpt-search-wrapper');
        var activeList = activeSearchInput.closest('.pn-customers-manager-cpt-list');
        var activeListWrapper = activeList.siblings('.pn-customers-manager-cpt-list-wrapper');
        if (!activeListWrapper.length) {
          activeListWrapper = activeList.find('.pn-customers-manager-cpt-list-wrapper');
        }
        var activeItemsList = activeListWrapper.find('ul');

        activeSearchInput.addClass('pn-customers-manager-display-none').val('');
        activeSearchToggle.text('search');
        activeSearchWrapper.removeClass('pn-customers-manager-search-active');
        
        // Show all items
        activeItemsList.find('li').show();
      }
    });
  });

  $(document).on('click', '.pn-customers-manager-toggle', function(e) {
    e.preventDefault();
    e.stopPropagation();
    e.stopImmediatePropagation();

    var pn_customers_manager_toggle = $(this);
    var pn_customers_manager_toggle_content = pn_customers_manager_toggle.parent().children('.pn-customers-manager-toggle-content').first();

    if (pn_customers_manager_toggle.find('i').length) {
      if (pn_customers_manager_toggle_content.is(':visible')) {
        pn_customers_manager_toggle.find('i').last().text('add');
      } else {
        pn_customers_manager_toggle.find('i').last().text('clear');
      }
    }

    pn_customers_manager_toggle_content.fadeToggle();
  });

  // ── Auto-expand settings section from URL ?section= parameter ──
  // Format: ?section=parent_id.child_id (dot-separated for nested sections)
  // Example: ?page=pn_customers_manager_options&section=pn_customers_manager_accounting_parent_section_start.pn_customers_manager_budget_subsection_start
  (function () {
    var params = new URLSearchParams(window.location.search);
    var sectionParam = params.get('section');
    if (!sectionParam) return;

    var sectionIds = sectionParam.split('.');

    setTimeout(function () {
      var $lastSection = null;

      for (var i = 0; i < sectionIds.length; i++) {
        var $section = $('#' + sectionIds[i]);
        if (!$section.length) continue;

        // Use > (direct children) to avoid matching nested sections' elements.
        var $toggle = $section.children('.pn-customers-manager-toggle');
        var $content = $section.children('.pn-customers-manager-toggle-content');

        if ($content.length && $content.is(':hidden')) {
          $content.removeClass('pn-customers-manager-display-none-soft').show();
          $toggle.find('i').first().text('clear');
        }

        $lastSection = $section;
      }

      if ($lastSection && $lastSection.length) {
        $('html, body').animate({
          scrollTop: $lastSection.offset().top - 40
        }, 400);
      }
    }, 300);
  })();

  // User Role Management - Bulk assign/remove roles
  $(document).on('click', '.pn-customers-manager-assign-role-btn, .pn-customers-manager-remove-role-btn', function (e) {
    e.preventDefault();
    e.stopPropagation();

    var $button = $(this);
    var isAssign = $button.hasClass('pn-customers-manager-assign-role-btn');
    var inputId = $button.data('input-id');
    var $select = $('#pn_customers_manager_user_select_' + inputId);
    var $nonce = $button.closest('.pn-customers-manager-role-actions').find('.pn-customers-manager-role-nonce');

    var selectedUsers = $select.val();

    if (!selectedUsers || selectedUsers.length === 0) {
      showRoleMessage('Please select at least one user', 'error');
      return;
    }

    var role = $select.data('role');
    var roleLabel = $select.data('role-label');

    $button.prop('disabled', true);

    $.ajax({
      url: pn_customers_manager_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'pn_customers_manager_ajax',
        pn_customers_manager_ajax_type: 'pn_cm_assign_role',
        pn_customers_manager_ajax_nonce: $('#pn_customers_manager_nonce').val(),
        pn_customers_manager_role_nonce: $nonce.val(),
        user_ids: selectedUsers,
        role: role,
        action_type: isAssign ? 'assign' : 'remove'
      },
      success: function (response) {
        try {
          var data = typeof response === 'string' ? JSON.parse(response) : response;

          if (data.success) {
            showRoleMessage(data.message, 'success');

            $select.find('option:selected').each(function () {
              var $option = $(this);
              if (isAssign) {
                if (!$option.text().includes('✓')) {
                  $option.text($option.text() + ' ✓');
                  $option.attr('data-has-role', 'true');
                }
              } else {
                $option.text($option.text().replace(' ✓', ''));
                $option.removeAttr('data-has-role');
              }
            });

            $select.val(null).trigger('change');

            setTimeout(function () {
              location.reload();
            }, 1500);
          } else {
            showRoleMessage(data.message || data.error_content || 'An error occurred', 'error');
          }
        } catch (e) {
          console.error('Parse error:', e);
          showRoleMessage('Error parsing server response', 'error');
        }
      },
      error: function (xhr, status, error) {
        console.error('AJAX error:', status, error);
        showRoleMessage('Connection error. Please try again.', 'error');
      },
      complete: function () {
        $button.prop('disabled', false);
      }
    });
  });

  // Close multi-select when clicking outside
  $(document).on('click', function (e) {
    var $target = $(e.target);

    if (!$target.closest('.pn-customers-manager-user-role-select').length &&
      !$target.closest('.pn-customers-manager-assign-role-btn').length &&
      !$target.closest('.pn-customers-manager-remove-role-btn').length) {

      $('.pn-customers-manager-user-role-select').each(function () {
        if ($(this).is(':focus')) {
          $(this).blur();
        }
      });
    }
  });

  // Prevent closing when clicking on the select itself
  $(document).on('mousedown', '.pn-customers-manager-user-role-select', function (e) {
    e.stopPropagation();
  });

  // Helper function to show role management messages
  function showRoleMessage(message, type) {
    var $message = $('.pn-customers-manager-role-message');
    var className = type === 'error' ? 'pn-customers-manager-color-red' : 'pn-customers-manager-color-green';

    $message.removeClass('pn-customers-manager-display-none-soft');
    $message.html('<p class="' + className + '">' + message + '</p>');

    setTimeout(function () {
      $message.addClass('pn-customers-manager-display-none-soft');
    }, 5000);
  }
  // ── Page Manager: Search existing pages on typing ──
  var pnCmPageSearchTimer = null;
  $(document).on('input', '.pn-customers-manager-page-manager-title-input', function () {
    var $input = $(this);
    var $wrapper = $input.closest('.pn-customers-manager-page-manager-wrapper');
    var $suggestions = $wrapper.find('.pn-customers-manager-page-manager-suggestions');
    var query = $input.val().trim();

    clearTimeout(pnCmPageSearchTimer);

    if (query.length < 2) {
      $suggestions.hide().empty();
      return;
    }

    pnCmPageSearchTimer = setTimeout(function () {
      $.ajax({
        url: pn_customers_manager_ajax.ajax_url,
        type: 'POST',
        data: {
          action: 'pn_customers_manager_ajax',
          pn_customers_manager_ajax_type: 'pn_cm_search_pages',
          pn_customers_manager_ajax_nonce: $('#pn_customers_manager_nonce').val(),
          search_term: query
        },
        dataType: 'json',
        success: function (data) {
          if (data.results && data.results.length > 0) {
            var html = '';
            for (var i = 0; i < data.results.length; i++) {
              var r = data.results[i];
              html += '<div class="pn-customers-manager-page-manager-suggestion-item" data-page-id="' + r.id + '">' +
                '<i class="material-icons-outlined">description</i> ' +
                '<span>' + r.title + '</span>' +
                '<small>' + r.status + '</small>' +
              '</div>';
            }
            $suggestions.html(html).show();
          } else {
            $suggestions.hide().empty();
          }
        }
      });
    }, 300);
  });

  // ── Page Manager: Select existing page from suggestions ──
  $(document).on('click', '.pn-customers-manager-page-manager-suggestion-item', function (e) {
    e.preventDefault();
    e.stopPropagation();
    var $item = $(this);
    var $wrapper = $item.closest('.pn-customers-manager-page-manager-wrapper');
    var $message = $wrapper.find('.pn-customers-manager-page-manager-message');
    var $suggestions = $wrapper.find('.pn-customers-manager-page-manager-suggestions');
    var pageId = $item.data('page-id');
    var pageOption = $wrapper.data('page-option');

    $suggestions.hide();
    $message.removeClass('pn-customers-manager-display-none-soft').html('<p>Linking page…</p>');

    $.ajax({
      url: pn_customers_manager_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'pn_customers_manager_ajax',
        pn_customers_manager_ajax_type: 'pn_cm_link_existing_page',
        pn_customers_manager_ajax_nonce: $('#pn_customers_manager_nonce').val(),
        page_id: pageId,
        page_option: pageOption
      },
      dataType: 'json',
      success: function (data) {
        if (data.error_key === '') {
          $wrapper.find('.pn-customers-manager-page-manager-create').replaceWith(
            '<div class="pn-customers-manager-page-manager-info pn-customers-manager-display-flex pn-customers-manager-align-items-center">' +
              '<div class="pn-customers-manager-page-manager-status pn-customers-manager-display-flex pn-customers-manager-align-items-center pn-customers-manager-flex-1">' +
                '<i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-color-green pn-customers-manager-mr-10">check</i> ' +
                '<strong class="pn-customers-manager-mr-10">' + data.page_title + '</strong>' +
                '<span class="pn-customers-manager-page-manager-badge">Linked</span>' +
              '</div>' +
              '<div class="pn-customers-manager-page-manager-actions pn-customers-manager-display-flex pn-customers-manager-gap-10">' +
                '<a href="' + data.page_url + '" target="_blank" class="pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="View page"><i class="material-icons-outlined pn-customers-manager-vertical-align-middle">visibility</i></a>' +
                '<a href="' + data.edit_url + '" target="_blank" class="pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="Edit page"><i class="material-icons-outlined pn-customers-manager-vertical-align-middle">edit</i></a>' +
                '<a href="#" class="pn-customers-manager-page-manager-unlink-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="Unlink page"><i class="material-icons-outlined pn-customers-manager-vertical-align-middle">link_off</i></a>' +
              '</div>' +
            '</div>'
          );
          $message.html('<p class="pn-customers-manager-color-green">Page linked successfully.</p>');
          setTimeout(function () { $message.addClass('pn-customers-manager-display-none-soft'); }, 3000);
        } else {
          $message.html('<p class="pn-customers-manager-color-red">' + (data.error_content || 'Error linking page.') + '</p>');
        }
      },
      error: function () {
        $message.html('<p class="pn-customers-manager-color-red">Connection error.</p>');
      }
    });
  });

  // ── Page Manager: Hide suggestions on click outside ──
  $(document).on('click', function (e) {
    if (!$(e.target).closest('.pn-customers-manager-page-manager-create-form').length) {
      $('.pn-customers-manager-page-manager-suggestions').hide();
    }
  });

  // ── Page Manager: Create page ──
  $(document).on('click', '.pn-customers-manager-page-manager-create-btn', function (e) {
    e.preventDefault();
    var $btn = $(this);
    var $wrapper = $btn.closest('.pn-customers-manager-page-manager-wrapper');
    var $input = $wrapper.find('.pn-customers-manager-page-manager-title-input');
    var $message = $wrapper.find('.pn-customers-manager-page-manager-message');
    var pageTitle = $input.val().trim();
    var shortcode = $wrapper.data('shortcode');
    var pageOption = $wrapper.data('page-option');

    if (!pageTitle) {
      $message.removeClass('pn-customers-manager-display-none-soft').html('<p class="pn-customers-manager-color-red">Please enter a page title.</p>');
      return;
    }

    $btn.prop('disabled', true);
    $message.removeClass('pn-customers-manager-display-none-soft').html('<p>Creating page…</p>');

    $.ajax({
      url: pn_customers_manager_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'pn_customers_manager_ajax',
        pn_customers_manager_ajax_type: 'pn_cm_create_plugin_page',
        pn_customers_manager_ajax_nonce: $('#pn_customers_manager_nonce').val(),
        page_title: pageTitle,
        shortcode: shortcode,
        page_option: pageOption
      },
      dataType: 'json',
      success: function (data) {
        if (data.error_key === '') {
          $wrapper.find('.pn-customers-manager-page-manager-create').replaceWith(
            '<div class="pn-customers-manager-page-manager-info pn-customers-manager-display-flex pn-customers-manager-align-items-center">' +
              '<div class="pn-customers-manager-page-manager-status pn-customers-manager-display-flex pn-customers-manager-align-items-center pn-customers-manager-flex-1">' +
                '<i class="material-icons-outlined pn-customers-manager-vertical-align-middle pn-customers-manager-color-green pn-customers-manager-mr-10">check</i> ' +
                '<strong class="pn-customers-manager-mr-10">' + data.page_title + '</strong>' +
                '<span class="pn-customers-manager-page-manager-badge">Publish</span>' +
              '</div>' +
              '<div class="pn-customers-manager-page-manager-actions pn-customers-manager-display-flex pn-customers-manager-gap-10">' +
                '<a href="' + data.page_url + '" target="_blank" class="pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="View page"><i class="material-icons-outlined pn-customers-manager-vertical-align-middle">visibility</i></a>' +
                '<a href="' + data.edit_url + '" target="_blank" class="pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="Edit page"><i class="material-icons-outlined pn-customers-manager-vertical-align-middle">edit</i></a>' +
                '<a href="#" class="pn-customers-manager-page-manager-unlink-btn pn-customers-manager-tooltip" data-pn-customers-manager-tooltip="Unlink page"><i class="material-icons-outlined pn-customers-manager-vertical-align-middle">link_off</i></a>' +
              '</div>' +
            '</div>'
          );
          $message.html('<p class="pn-customers-manager-color-green">Page created successfully.</p>');
          setTimeout(function () { $message.addClass('pn-customers-manager-display-none-soft'); }, 3000);
        } else {
          $message.html('<p class="pn-customers-manager-color-red">' + (data.error_content || 'Error creating page.') + '</p>');
        }
      },
      error: function () {
        $message.html('<p class="pn-customers-manager-color-red">Connection error. Please try again.</p>');
      },
      complete: function () {
        $btn.prop('disabled', false);
      }
    });
  });

  // ── Page Manager: Unlink page ──
  $(document).on('click', '.pn-customers-manager-page-manager-unlink-btn', function (e) {
    e.preventDefault();
    var $btn = $(this);
    var $wrapper = $btn.closest('.pn-customers-manager-page-manager-wrapper');
    var $message = $wrapper.find('.pn-customers-manager-page-manager-message');
    var pageOption = $wrapper.data('page-option');

    $btn.prop('disabled', true);

    $.ajax({
      url: pn_customers_manager_ajax.ajax_url,
      type: 'POST',
      data: {
        action: 'pn_customers_manager_ajax',
        pn_customers_manager_ajax_type: 'pn_cm_unlink_plugin_page',
        pn_customers_manager_ajax_nonce: $('#pn_customers_manager_nonce').val(),
        page_option: pageOption
      },
      dataType: 'json',
      success: function (data) {
        if (data.error_key === '') {
          $wrapper.find('.pn-customers-manager-page-manager-info').replaceWith(
            '<div class="pn-customers-manager-page-manager-create">' +
              '<div class="pn-customers-manager-page-manager-create-form pn-customers-manager-display-flex pn-customers-manager-gap-10" style="position:relative;">' +
                '<input aria-label="Page title" type="text" class="pn-customers-manager-input pn-customers-manager-page-manager-title-input pn-customers-manager-flex-1" placeholder="Page title" value="" autocomplete="off">' +
                '<div class="pn-customers-manager-page-manager-suggestions" style="display:none;"></div>' +
                '<button type="button" class="pn-customers-manager-btn pn-customers-manager-btn-transparent pn-customers-manager-page-manager-create-btn">Create page</button>' +
              '</div>' +
            '</div>'
          );
          $message.removeClass('pn-customers-manager-display-none-soft').html('<p class="pn-customers-manager-color-green">Page unlinked.</p>');
          setTimeout(function () { $message.addClass('pn-customers-manager-display-none-soft'); }, 3000);
        } else {
          $message.removeClass('pn-customers-manager-display-none-soft').html('<p class="pn-customers-manager-color-red">' + (data.error_content || 'Error unlinking page.') + '</p>');
        }
      },
      error: function () {
        $message.removeClass('pn-customers-manager-display-none-soft').html('<p class="pn-customers-manager-color-red">Connection error.</p>');
      },
      complete: function () {
        $btn.prop('disabled', false);
      }
    });
  });

})(jQuery);
