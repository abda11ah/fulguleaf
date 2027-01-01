/* Admin list tables: select-all synchronization and dialog-confirmed deletes.
 * Uses the oat-table authoring attributes (data-table-select-all,
 * data-table-select-row) while sorting is handled server-side via links. */
(function () {
  'use strict';

  function openConfirmDialog(dialog, fallbackMessage, onConfirm) {
    if (dialog && typeof dialog.showModal === 'function') {
      dialog.returnValue = '';
      dialog.addEventListener('close', function handleClose() {
        dialog.removeEventListener('close', handleClose);
        if (dialog.returnValue === 'confirm') {
          onConfirm();
        }
      });
      dialog.showModal();
      return;
    }
    if (window.confirm(fallbackMessage)) {
      onConfirm();
    }
  }

  var table = document.querySelector('[data-admin-table]');
  var form = document.getElementById('bulk-delete-form');
  if (table && form) {
    var selectAll = table.querySelector('[data-table-select-all]');
    var rowBoxes = Array.prototype.slice.call(table.querySelectorAll('[data-table-select-row]'));
    var button = form.querySelector('[data-bulk-delete-button]');
    var output = form.querySelector('[data-table-selected]');
    var selectedLabel = form.getAttribute('data-selected-label') || '';
    var bulkDialog = document.getElementById('bulk-delete-dialog');

    var selectedBoxes = function () {
      return rowBoxes.filter(function (box) {
        return box.checked;
      });
    };

    var update = function () {
      var selected = selectedBoxes();
      rowBoxes.forEach(function (box) {
        var row = box.closest('tr');
        if (row) {
          row.toggleAttribute('data-selected', box.checked);
        }
      });
      if (selectAll) {
        selectAll.checked = rowBoxes.length > 0 && selected.length === rowBoxes.length;
        selectAll.indeterminate = selected.length > 0 && selected.length < rowBoxes.length;
      }
      if (button) {
        button.disabled = selected.length === 0;
        button.hidden = selected.length === 0;
      }
      if (output) {
        output.textContent = selected.length > 0 ? selected.length + ' ' + selectedLabel : '';
      }
    };

    if (selectAll) {
      selectAll.addEventListener('change', function () {
        rowBoxes.forEach(function (box) {
          box.checked = selectAll.checked;
        });
        update();
      });
    }
    rowBoxes.forEach(function (box) {
      box.addEventListener('change', update);
    });
    if (button) {
      button.addEventListener('click', function (event) {
        event.preventDefault();
        if (selectedBoxes().length === 0) {
          return;
        }
        var fallback = bulkDialog && bulkDialog.querySelector('p') ? bulkDialog.querySelector('p').textContent : '';
        openConfirmDialog(bulkDialog, fallback, function () {
          form.submit();
        });
      });
    }
    form.addEventListener('submit', function (event) {
      if (selectedBoxes().length === 0) {
        event.preventDefault();
      }
    });

    update();
  }

  var singleDialog = document.getElementById('single-delete-dialog');
  if (singleDialog) {
    var pendingDeleteForm = null;
    var defaultHeading = singleDialog.querySelector('h3');
    var defaultHeadingText = defaultHeading ? defaultHeading.textContent : '';
    var defaultMessage = singleDialog.querySelector('p');
    var defaultMessageText = defaultMessage ? defaultMessage.textContent : '';
    document.querySelectorAll('[data-delete-trigger]').forEach(function (trigger) {
      trigger.addEventListener('click', function () {
        pendingDeleteForm = document.getElementById(trigger.getAttribute('data-delete-trigger') || '');
        if (!pendingDeleteForm) {
          return;
        }
        var heading = singleDialog.querySelector('h3');
        if (heading) {
          heading.textContent = trigger.getAttribute('data-delete-title') || defaultHeadingText;
        }
        var message = singleDialog.querySelector('p');
        if (message) {
          var customMessage = trigger.getAttribute('data-delete-message');
          if (customMessage !== null) {
            message.textContent = customMessage;
            message.hidden = customMessage === '';
          } else {
            message.textContent = defaultMessageText;
            message.hidden = false;
          }
        }
        var fallback = singleDialog.querySelector('p') ? singleDialog.querySelector('p').textContent : '';
        openConfirmDialog(singleDialog, fallback, function () {
          if (pendingDeleteForm) {
            var target = pendingDeleteForm;
            pendingDeleteForm = null;
            target.submit();
          }
        });
      });
    });
  }
})();
