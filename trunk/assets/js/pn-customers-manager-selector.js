(function($) {
    'use strict';

    class pn_customers_manager_Selector {
        constructor(element, options = {}) {
            this.element = element;
            this.options = {
                multiple: $(element).prop('multiple'),
                searchable: true,
                placeholder: 'Select an option...',
                searchThreshold: 5,
                ...options
            };
            
            this.selectedValues = [];
            this.isOpen = false;
            // Get placeholder from attribute or empty option
            this.placeholder = $(this.element).attr('placeholder') || $(this.element).find('option[value=""]').text() || '';
            this.init();
        }

        init() {
            // Create the selector structure
            this.createStructure();
            this.bindEvents();
            // Only on initialization, sync visual with original select
            this.updateDisplay();
        }

        createStructure() {
            const wrapper = $('<div class="pn-customers-manager-selector"></div>');
            const control = $('<div class="pn-customers-manager-selector__control"></div>');
            const valueContainer = $('<div class="pn-customers-manager-selector__value-container"></div>');
            const input = $('<input type="text" class="pn-customers-manager-selector__input" />');
            // Accessible name: reuse the original select's aria-label or its associated <label>.
            var selectorLabel = $(this.element).attr('aria-label') || '';
            if (!selectorLabel && this.element.id) {
                selectorLabel = $('label[for="' + this.element.id + '"]').first().text().trim();
            }
            input.attr('aria-label', selectorLabel || 'Select an option');
            const indicator = $('<span class="pn-customers-manager-selector__indicator"><i class="material-icons-outlined pn-customers-manager-selector__indicator-icon">keyboard_arrow_down</i></span>');
            
            valueContainer.append(input);
            control.append(valueContainer, indicator);
            wrapper.append(control);
            
            this.menu = $('<div class="pn-customers-manager-selector__menu" style="display: none;"></div>');
            
            if (this.options.searchable) {
                const searchContainer = $('<div class="pn-customers-manager-selector__search"></div>');
                const searchInput = $('<input aria-label="Search" type="text" placeholder="Search..." />');
                searchContainer.append(searchInput);
                this.menu.append(searchContainer);
                this.searchInput = searchInput;
            }
            
            this.optionsContainer = $('<div class="pn-customers-manager-selector__options"></div>');
            this.menu.append(this.optionsContainer);
            
            wrapper.append(this.menu);
            $(this.element)
                .css({
                    position: 'absolute',
                    opacity: 0.01,
                    height: '1px',
                    width: '1px',
                    padding: 0,
                    margin: '-1px',
                    overflow: 'hidden',
                    clip: 'rect(0,0,0,0)',
                    whiteSpace: 'nowrap',
                    border: 0
                })
                .after(wrapper);
            
            this.wrapper = wrapper;
            this.control = control;
            this.valueContainer = valueContainer;
            this.input = input;
        }

        bindEvents() {
            // Toggle menu
            this.control.on('click', (e) => {
                e.stopPropagation();
                this.toggleMenu();
            });

            // Close menu when clicking outside
            $(document).on('click', (e) => {
                if (!this.wrapper.has(e.target).length) {
                    this.closeMenu();
                }
            });

            // Handle option selection
            this.menu.on('click', '.pn-customers-manager-selector__option', (e) => {
                const option = $(e.currentTarget);
                const value = option.data('value');
                const label = option.text();

                const wasSelected = this.selectedValues.includes(value);

                if (this.options.multiple) {
                    this.toggleValue(value, label);
                } else {
                    this.setValue(value, label);
                    this.closeMenu();
                }

                // Update class according to new state
                if (this.options.multiple) {
                    if (wasSelected) {
                        option.removeClass('-selector__option--is-selected');
                    } else {
                        option.addClass('-selector__option--is-selected');
                    }
                }
            });

            // Handle search
            if (this.options.searchable) {
                this.searchInput.on('input', (e) => {
                    this.filterOptions(e.target.value);
                });
            }

            // Handle keyboard navigation
            this.input.on('keydown', (e) => {
                switch(e.key) {
                    case 'Enter':
                        e.preventDefault();
                        this.toggleMenu();
                        break;
                    case 'Escape':
                        this.closeMenu();
                        break;
                }
            });
        }

        toggleMenu() {
            if (this.isOpen) {
                this.closeMenu();
            } else {
                this.openMenu();
            }
        }

        openMenu() {
            this.isOpen = true;
            this.control.addClass('-selector__control--is-open');
            this.menu.show();
            this.updateOptions();
            // Change icon to arrow up
            this.wrapper.find('.pn-customers-manager-selector__indicator-icon').text('keyboard_arrow_up');

            // Auto-focus on search input if it's visible
            if (this.options.searchable && this.searchInput && this.searchInput.parent().is(':visible')) {
                // Use setTimeout to ensure the menu is fully rendered before focusing
                setTimeout(() => {
                    this.searchInput.focus();
                }, 10);
            }
        }

        closeMenu() {
            this.isOpen = false;
            this.control.removeClass('-selector__control--is-open');
            this.menu.hide();
            // Change icon to arrow down
            this.wrapper.find('.pn-customers-manager-selector__indicator-icon').text('keyboard_arrow_down');
        }

        updateOptions() {
            var self = this;
            var $el = $(this.element);
            this.optionsContainer.empty();
            var totalOptions = 0;

            // Check if the select has optgroup children.
            var $optgroups = $el.children('optgroup');
            if ($optgroups.length > 0) {
                // Render optgroup headers + their options.
                $optgroups.each(function() {
                    var $og = $(this);
                    var groupLabel = $og.attr('label') || '';
                    if (groupLabel) {
                        var groupHeader = $('<div class="pn-customers-manager-selector__optgroup-label"></div>').text(groupLabel);
                        self.optionsContainer.append(groupHeader);
                    }
                    $og.children('option').each(function() {
                        var $option = $(this);
                        var value = $option.val();
                        var label = $option.text();
                        if (value === '') return;
                        totalOptions++;
                        var isSelected = self.selectedValues.includes(value);
                        var optionElement = $('<div class="pn-customers-manager-selector__option"></div>')
                            .text(label)
                            .data('value', value)
                            .attr('data-group', groupLabel);
                        if (isSelected) {
                            optionElement.addClass('-selector__option--is-selected');
                        }
                        self.optionsContainer.append(optionElement);
                    });
                });
                // Also render any top-level options (outside optgroups, e.g. the placeholder).
                $el.children('option').each(function() {
                    var $option = $(this);
                    var value = $option.val();
                    if (value === '') return;
                    totalOptions++;
                    var label = $option.text();
                    var isSelected = self.selectedValues.includes(value);
                    var optionElement = $('<div class="pn-customers-manager-selector__option"></div>')
                        .text(label)
                        .data('value', value);
                    if (isSelected) {
                        optionElement.addClass('-selector__option--is-selected');
                    }
                    self.optionsContainer.prepend(optionElement);
                });
            } else {
                // Flat options (original behavior).
                $el.find('option').each(function() {
                    var $option = $(this);
                    var value = $option.val();
                    var label = $option.text();
                    if (value === '') return;
                    totalOptions++;
                    var isSelected = self.selectedValues.includes(value);
                    var optionElement = $('<div class="pn-customers-manager-selector__option"></div>')
                        .text(label)
                        .data('value', value);
                    if (isSelected) {
                        optionElement.addClass('-selector__option--is-selected');
                    }
                    self.optionsContainer.append(optionElement);
                });
            }

            // Show search if options exceed threshold.
            if (this.options.searchable && totalOptions > this.options.searchThreshold) {
                this.searchInput.parent().show();
            } else {
                this.searchInput.parent().hide();
            }
        }

        filterOptions(searchTerm) {
            const options = this.optionsContainer.find('.pn-customers-manager-selector__option');
            const groupLabels = this.optionsContainer.find('.pn-customers-manager-selector__optgroup-label');
            const term = searchTerm.toLowerCase();

            // Function to normalize text by removing accents
            const normalizeText = (text) => {
                return text.normalize('NFD')
                          .replace(/[\u0300-\u036f]/g, '') // Remove diacritics (accents)
                          .toLowerCase();
            };

            const normalizedTerm = normalizeText(term);

            options.each((_, option) => {
                const $option = $(option);
                const text = $option.text();
                const normalizedText = normalizeText(text);
                $option.toggle(normalizedText.includes(normalizedTerm));
            });

            // Hide optgroup labels that have no visible options.
            groupLabels.each((_, label) => {
                const $label = $(label);
                const groupName = $label.text();
                var hasVisible = false;
                $label.nextUntil('.pn-customers-manager-selector__optgroup-label').filter('.pn-customers-manager-selector__option').each(function() {
                    if ($(this).is(':visible')) {
                        hasVisible = true;
                        return false; // break
                    }
                });
                $label.toggle(hasVisible);
            });
        }

        toggleValue(value, label) {
            if (value === '') return;
            if (this.selectedValues.includes(value)) {
                this.removeAllSelectedValue(value);
                return;
            }
            this.selectedValues.push(value);
            this.addSelectedValue(value, label);
            this.updateOriginalSelect();
        }

        setValue(value, label) {
            this.selectedValues = [value];
            this.valueContainer.empty();
            this.addSelectedValue(value, label);
            this.updateOriginalSelect();
        }

        addSelectedValue(value, label) {
            // Remove placeholder if exists
            this.valueContainer.find('.pn-customers-manager-selector__placeholder').remove();
            if (this.options.multiple) {
                const valueElement = $('<div class="pn-customers-manager-selector__multi-value"></div>');
                const labelElement = $('<span class="pn-customers-manager-selector__multi-value__label"></span>').text(label);
                const removeButton = $('<span class="pn-customers-manager-selector__multi-value__remove"><i class="material-icons-outlined pn-customers-manager-icon-close">close</i></span>');

                valueElement.attr('data-value', value);

                removeButton.on('click', (e) => {
                    e.stopPropagation();
                    this.removeAllSelectedValue(value);
                    // Also remove selected class from the option in the dropdown menu
                    this.optionsContainer.find('.pn-customers-manager-selector__option').each(function() {
                        if ($(this).data('value') == value) {
                            $(this).removeClass('-selector__option--is-selected');
                        }
                    });
                });

                valueElement.append(labelElement, removeButton);
                this.valueContainer.append(valueElement);
            } else {
                // Single select: text + x to remove
                const valueElement = $('<span class="pn-customers-manager-selector__single-value"></span>');
                const labelElement = $('<span class="pn-customers-manager-selector__single-value__label"></span>').text(label);
                const removeButton = $('<span class="pn-customers-manager-selector__single-value__remove"><i class="material-icons-outlined pn-customers-manager-icon-close">close</i></span>');
                removeButton.on('click', (e) => {
                    e.stopPropagation();
                    // Clear selection
                    this.selectedValues = [];
                    this.valueContainer.empty();
                    this.valueContainer.find('.pn-customers-manager-selector__placeholder').remove();
                    this.updateOriginalSelect();
                    if (this.placeholder) {
                        this.input.hide();
                        this.valueContainer.append('<span class="pn-customers-manager-selector__placeholder">' + this.placeholder + '</span>');
                    }
                });
                valueElement.append(labelElement, removeButton);
                this.valueContainer.append(valueElement);
            }
        }

        removeAllSelectedValue(value) {
            // Remove all occurrences from the array
            this.selectedValues = this.selectedValues.filter(v => v !== value);
            // Remove all visual elements
            this.valueContainer.find(`[data-value="${value}"]`).remove();
            this.updateOriginalSelect();
            // If there are no selected values, show the placeholder and hide the input
            if (this.selectedValues.length === 0 && this.placeholder) {
                this.input.hide();
                this.valueContainer.find('.pn-customers-manager-selector__placeholder').remove();
                this.valueContainer.append('<span class="pn-customers-manager-selector__placeholder">' + this.placeholder + '</span>');
            } else {
                this.input.show();
            }
        }

        updateOriginalSelect() {
            const $select = $(this.element);
            
            if (this.options.multiple) {
                $select.find('option').prop('selected', false);
                this.selectedValues.forEach(value => {
                    $select.find(`option[value="${value}"]`).prop('selected', true);
                });
            } else {
                $select.val(this.selectedValues[0]);
            }

            $select.trigger('change');
        }

        updateDisplay() {
            const $select = $(this.element);
            const selectedOptions = $select.find('option:selected');
            this.selectedValues = [];
            this.valueContainer.empty();
            this.valueContainer.find('.pn-customers-manager-selector__placeholder').remove();

            // For single select: if only the empty value is selected, show only the placeholder
            if (
                !this.options.multiple &&
                selectedOptions.length === 1 &&
                selectedOptions[0].value === '' &&
                (selectedOptions.length === 0 && this.placeholder) ||
                (selectedOptions.length === 1 && selectedOptions[0].value === '' && this.placeholder)
            ) {
                this.input.hide();
                this.valueContainer.append('<span class="pn-customers-manager-selector__placeholder">' + this.placeholder + '</span>');
                return;
            } else {
                this.input.show();
            }

            selectedOptions.each((_, option) => {
                const $option = $(option);
                const value = $option.val();
                const label = $option.text();
                if (value === '') return; // Skip empty value (placeholder)
                this.selectedValues.push(value);
                this.addSelectedValue(value, label);
            });
        }
    }

    // jQuery plugin initialization
    $.fn.pn_customers_manager_Selector = function(options) {
        return this.each(function() {
            if (!$(this).data('-selector')) {
                $(this).data('-selector', new pn_customers_manager_Selector(this, options));
            }
        });
    };

})(jQuery); 