/**
 * Split-lab assignment form: add, remove and renumber executive PC ranges.
 *
 * The form fields are named rows[N][field]. Every add or remove renumbers the
 * remaining rows so PHP always receives one array element per executive.
 */
(function () {
    'use strict';

    var container = document.getElementById('split-rows');
    var template = document.getElementById('split-row-template');
    var addButton = document.getElementById('split-add-row');

    if (!container || !template || !addButton) {
        return;
    }

    var pcCount = parseInt(container.getAttribute('data-pc-count') || '0', 10);

    function rows() {
        return Array.prototype.slice.call(container.querySelectorAll('.split-row'));
    }

    function reindex() {
        var list = rows();

        list.forEach(function (row, index) {
            Array.prototype.forEach.call(row.querySelectorAll('select[name], input[name]'), function (field) {
                field.name = field.name.replace(/^rows\[[^\]]*\]/, 'rows[' + index + ']');
            });

            var remove = row.querySelector('.split-row-remove');
            if (remove) {
                remove.disabled = list.length <= 2;
                remove.title = list.length <= 2 ? 'A split needs at least two executives' : '';
            }
        });
    }

    addButton.addEventListener('click', function () {
        var list = rows();
        var previousEnd = 0;

        if (list.length > 0) {
            var endField = list[list.length - 1].querySelector('input[name$="[pc_end]"]');
            if (endField && /^\d+$/.test(endField.value)) {
                previousEnd = parseInt(endField.value, 10);
            }
        }

        container.appendChild(template.content.cloneNode(true));

        var updated = rows();
        var newRow = updated[updated.length - 1];
        var startField = newRow ? newRow.querySelector('input[name$="[pc_start]"]') : null;
        var roomLeft = pcCount <= 0 || previousEnd < pcCount;

        if (startField && startField.value === '' && previousEnd > 0 && roomLeft) {
            startField.value = String(previousEnd + 1);
        }

        reindex();
        if (startField) {
            startField.focus();
        }
    });

    container.addEventListener('click', function (event) {
        var target = event.target;
        var button = target && target.closest ? target.closest('.split-row-remove') : null;

        if (!button) {
            return;
        }

        if (rows().length <= 2) {
            return;
        }

        var row = button.closest('.split-row');
        if (row) {
            row.remove();
        }

        reindex();
    });

    reindex();
})();
