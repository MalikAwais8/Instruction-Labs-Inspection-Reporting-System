/**
 * Quick-inspection grid: keep the per-PC and multimedia badges in sync with the
 * checkboxes and support the bulk "all operational" shortcuts.
 */
(function () {
    'use strict';

    var summary = document.querySelector('[data-quick-pc-summary]');
    var total = summary ? parseInt(summary.getAttribute('data-quick-pc-total') || '0', 10) : 0;

    function refresh() {
        var cards = document.querySelectorAll('.quick-pc-card');
        var good = 0;

        Array.prototype.forEach.call(cards, function (card) {
            var toggle = card.querySelector('input[type="checkbox"][name^="pc_ok["]');
            if (!toggle) {
                return;
            }

            var no = toggle.id.replace('pc_ok_', '');
            var isOperational = !!document.querySelector('input[name="pc_ok[' + no + ']"]:checked');
            var isPowered = !!document.querySelector('input[name="pc_power[' + no + ']"]:checked');
            var healthy = isOperational && isPowered;

            if (healthy) {
                good++;
            }

            card.classList.toggle('border-danger', !healthy);

            var state = card.querySelector('[data-quick-pc-state]');
            if (state) {
                state.textContent = healthy ? 'Operational' : 'Faulty';
                state.className = 'badge ' + (healthy ? 'text-bg-success' : 'text-bg-danger');
            }
        });

        if (summary) {
            summary.textContent = good + ' operational' + (total > 0 ? ' of ' + total : '');
        }

        Array.prototype.forEach.call(
            document.querySelectorAll('input[type="checkbox"][name^="multimedia_ok["]'),
            function (input) {
                var no = input.id.replace('multimedia_ok_', '');
                var available = !!document.querySelector('input[name="multimedia_ok[' + no + ']"]:checked');
                var card = input.closest('.border');
                var state = card ? card.querySelector('[data-quick-mm-state]') : null;

                if (card) {
                    card.classList.toggle('border-danger', !available);
                }

                if (state) {
                    state.textContent = available ? 'Available' : 'Unavailable';
                    state.className = 'badge ' + (available ? 'text-bg-success' : 'text-bg-danger');
                }
            }
        );
    }

    Array.prototype.forEach.call(document.querySelectorAll('input[type="checkbox"]'), function (input) {
        input.addEventListener('change', refresh);
    });

    var allPc = document.querySelector('[data-quick-all-pc]');
    if (allPc) {
        allPc.addEventListener('click', function () {
            Array.prototype.forEach.call(
                document.querySelectorAll('input[type="checkbox"][name^="pc_ok["], input[type="checkbox"][name^="pc_power["]'),
                function (input) {
                    input.checked = true;
                }
            );
            refresh();
        });
    }

    var allMultimedia = document.querySelector('[data-quick-all-multimedia]');
    if (allMultimedia) {
        allMultimedia.addEventListener('click', function () {
            Array.prototype.forEach.call(
                document.querySelectorAll('input[type="checkbox"][name^="multimedia_ok["]'),
                function (input) {
                    input.checked = true;
                }
            );
            refresh();
        });
    }

    refresh();
})();
