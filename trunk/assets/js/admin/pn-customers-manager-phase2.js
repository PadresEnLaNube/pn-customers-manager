/**
 * PN Customers Manager phase 2 admin helpers.
 *
 * Progressive enhancement only: the automation builder (add/reorder
 * steps) and the pipeline kanban (HTML5 drag and drop) both work
 * without JavaScript through plain forms; this file only makes them
 * faster. Drag and drop posts to the pn_cm_pipeline_move_stage AJAX
 * action with the localized nonce and reloads on success so totals and
 * forecast stay server-calculated.
 */
(function () {
  'use strict';

  function renumberSteps(container) {
    var steps = container.querySelectorAll('.pn-cm-phase2-step');
    steps.forEach(function (step, index) {
      var legend = step.querySelector('legend');
      if (legend && legend.firstChild) {
        legend.firstChild.textContent = 'Step ' + (index + 1) + ' ';
      }
      step.querySelectorAll('[name]').forEach(function (field) {
        field.name = field.name.replace(/steps\[\d+\]/, 'steps[' + index + ']');
      });
    });
  }

  function initAutomationBuilder() {
    var container = document.getElementById('pn-cm-automation-steps');
    if (!container) {
      return;
    }
    container.addEventListener('click', function (event) {
      var up = event.target.closest('.pn-cm-step-up');
      var down = event.target.closest('.pn-cm-step-down');
      if (!up && !down) {
        return;
      }
      var step = event.target.closest('.pn-cm-phase2-step');
      if (!step) {
        return;
      }
      if (up && step.previousElementSibling) {
        container.insertBefore(step, step.previousElementSibling);
      }
      if (down && step.nextElementSibling) {
        container.insertBefore(step.nextElementSibling, step);
      }
      renumberSteps(container);
    });

    var addButton = document.getElementById('pn-cm-add-step');
    if (addButton) {
      addButton.addEventListener('click', function () {
        var steps = container.querySelectorAll('.pn-cm-phase2-step');
        if (!steps.length) {
          return;
        }
        var clone = steps[steps.length - 1].cloneNode(true);
        clone.querySelectorAll('input, textarea, select').forEach(function (field) {
          if (field.tagName === 'SELECT') {
            field.selectedIndex = 0;
          } else if (field.type === 'number') {
            field.value = '0';
          } else {
            field.value = '';
          }
        });
        container.appendChild(clone);
        renumberSteps(container);
      });
    }
  }

  function initPipelineDragAndDrop() {
    var columns = document.querySelectorAll('.pn-cm-phase2-column');
    var cards = document.querySelectorAll('.pn-cm-phase2-card');
    if (!columns.length || !cards.length || typeof pnCmPhase2 === 'undefined') {
      return;
    }
    var draggedClientId = null;

    cards.forEach(function (card) {
      card.addEventListener('dragstart', function (event) {
        draggedClientId = card.getAttribute('data-client-id');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', draggedClientId);
      });
      card.addEventListener('dragend', function () {
        draggedClientId = null;
        columns.forEach(function (column) {
          column.classList.remove('pn-cm-phase2-drop-target');
        });
      });
    });

    columns.forEach(function (column) {
      column.addEventListener('dragover', function (event) {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        column.classList.add('pn-cm-phase2-drop-target');
      });
      column.addEventListener('dragleave', function () {
        column.classList.remove('pn-cm-phase2-drop-target');
      });
      column.addEventListener('drop', function (event) {
        event.preventDefault();
        column.classList.remove('pn-cm-phase2-drop-target');
        var clientId = draggedClientId || event.dataTransfer.getData('text/plain');
        var stage = column.getAttribute('data-stage');
        if (!clientId || !stage) {
          return;
        }
        var body = new URLSearchParams();
        body.append('action', 'pn_cm_pipeline_move_stage');
        body.append('_ajax_nonce', pnCmPhase2.nonce);
        body.append('client_id', clientId);
        body.append('stage', stage);
        fetch(pnCmPhase2.ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body.toString()
        })
          .then(function (response) {
            return response.json();
          })
          .then(function (result) {
            if (result && result.success) {
              window.location.reload();
            }
          })
          .catch(function () {
            /* The move form on each card remains as the fallback. */
          });
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initAutomationBuilder();
    initPipelineDragAndDrop();
  });
})();
