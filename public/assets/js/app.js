// University IT Lab Inspection & Reporting System - base scripts
document.addEventListener('DOMContentLoaded', function () {
    // Bootstrap tooltips.
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });

    // Smooth in-page navigation. Same-page hash links scroll to their target
    // instead of reloading the view, so the layout never jumps between renders.
    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        if (!(event.target instanceof Element)) {
            return;
        }
        var link = event.target.closest('a[href]');
        if (!link || link.hasAttribute('download') || link.target === '_blank') {
            return;
        }
        var raw = link.getAttribute('href') || '';
        if (raw.indexOf('#') === -1) {
            return;
        }
        var url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin || url.pathname !== window.location.pathname) {
            return;
        }
        var id = '';
        try {
            id = decodeURIComponent(url.hash.slice(1));
        } catch (e) {
            return;
        }
        var target = id ? document.getElementById(id) : null;
        if (!target) {
            return;
        }
        event.preventDefault();
        window.history.replaceState(null, '', url.pathname + url.search + url.hash);
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    // Password visibility toggles (.input-field [data-toggle-password="id"]).
    document.querySelectorAll('[data-toggle-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.getElementById(button.getAttribute('data-toggle-password'));
            if (!input) {
                return;
            }

            var showing = input.getAttribute('type') === 'text';
            input.setAttribute('type', showing ? 'password' : 'text');
            button.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
            button.setAttribute('aria-pressed', showing ? 'false' : 'true');
            button.setAttribute('title', showing ? 'Show password' : 'Hide password');
            button.innerHTML = showing
                ? '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3c-3.5 0-6.4 2.1-7.7 5a1 1 0 0 0 0 1C1.6 12.3 4.5 15 8 15s6.4-2.7 7.7-6a1 1 0 0 0 0-1C14.4 5.1 11.5 3 8 3zm0 10.5A4.5 4.5 0 1 1 8 4.5a4.5 4.5 0 0 1 0 9zm0-7A2.5 2.5 0 1 0 8 11a2.5 2.5 0 0 0 0-4.5z"/></svg>'
                : '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M2.05 3.05a.75.75 0 0 1 0 1.06C3.6 5.7 5.6 6.9 8 6.9c.7 0 1.36-.12 1.97-.33l-.9.9A3.5 3.5 0 0 0 8 10.5c0 .42.1.82.27 1.17l-1.44 1.44A6.46 6.46 0 0 1 1.34 4.11a.75.75 0 0 1 .71-.96zM8 3C4.5 3 1.6 5.7.33 9a1 1 0 0 0 0 1C1.6 13.3 4.5 16 8 16c1.42 0 2.72-.45 3.85-1.2l3.1 3.1a.75.75 0 1 1-1.06 1.06L2.05 3.05a.75.75 0 0 1 1.06 0l-.06-.06zM8 13.5c-2.2 0-4.07-1.35-5-3.25.66-1.2 1.7-2.2 3-2.88l-.98.98a2 2 0 0 0 2.9 2.9l.98-.98c.68 1.3 1.68 2.34 2.88 3-.9 1.9-2.8 3.25-5 3.25z"/></svg>';
        });
    });

    // Tablet/phone navigation: the full sidebar stays in the DOM but is only
    // revealed from the hamburger, backdrop close button or Escape key.
    var sidebar = document.getElementById('app-sidebar');
    var sidebarToggle = document.querySelector('[data-sidebar-toggle]');
    var mobileNavQuery = window.matchMedia ? window.matchMedia('(max-width: 1080px)') : null;

    function isMobileNav() {
        return mobileNavQuery !== null ? mobileNavQuery.matches : window.innerWidth <= 1080;
    }

    function setSidebarOpen(open, restoreFocus) {
        if (!sidebar || !sidebarToggle) {
            return;
        }

        var isOpen = Boolean(open);
        document.body.classList.toggle('sidebar-open', isOpen);
        sidebarToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        sidebarToggle.setAttribute('aria-label', isOpen ? 'Close navigation' : 'Open navigation');

        if (isOpen) {
            var closeButton = sidebar.querySelector('.sidebar-close');
            if (closeButton) {
                closeButton.focus();
            }
        } else if (restoreFocus !== false) {
            sidebarToggle.focus();
        }
    }

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function () {
            setSidebarOpen(!document.body.classList.contains('sidebar-open'));
        });
    }

    document.querySelectorAll('[data-sidebar-close]').forEach(function (element) {
        element.addEventListener('click', function () {
            setSidebarOpen(false);
        });
    });

    if (sidebar) {
        sidebar.querySelectorAll('a[href], button[type="submit"], .nav-item-button').forEach(function (item) {
            item.addEventListener('click', function () {
                if (isMobileNav() && document.body.classList.contains('sidebar-open')) {
                    setSidebarOpen(false);
                }
            });
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && document.body.classList.contains('sidebar-open')) {
            setSidebarOpen(false);
        }
    });

    function syncSidebarToViewport() {
        if (!isMobileNav() && document.body.classList.contains('sidebar-open')) {
            setSidebarOpen(false, false);
        }
    }

    if (mobileNavQuery && typeof mobileNavQuery.addEventListener === 'function') {
        mobileNavQuery.addEventListener('change', syncSidebarToViewport);
    } else if (mobileNavQuery && typeof mobileNavQuery.addListener === 'function') {
        mobileNavQuery.addListener(syncSidebarToViewport);
    } else {
        window.addEventListener('resize', syncSidebarToViewport);
    }

    // Animated toasts. They are created with textContent so action messages
    // can never introduce markup, and they never interrupt the page flow.
    function dismissToast(toast) {
        if (!toast || toast.classList.contains('is-leaving')) {
            return;
        }
        toast.classList.add('is-leaving');
        window.setTimeout(function () {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        }, 260);
    }

    function showToast(message, type) {
        var stack = document.getElementById('inslab-toast-stack');
        if (!stack) {
            return;
        }

        var kind = type === 'error' || type === 'info' ? type : 'success';
        var toast = document.createElement('div');
        toast.className = 'inslab-toast toast-' + kind;
        toast.setAttribute('role', kind === 'error' ? 'alert' : 'status');

        var mark = document.createElement('span');
        mark.className = 'toast-mark';
        mark.setAttribute('aria-hidden', 'true');
        mark.textContent = kind === 'error' ? '!' : (kind === 'info' ? 'i' : '\u2713');

        var text = document.createElement('span');
        text.className = 'toast-text';
        text.textContent = message;

        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'toast-close';
        close.setAttribute('aria-label', 'Dismiss notification');
        close.setAttribute('data-toast-dismiss', '');
        close.textContent = '\u00d7';

        toast.appendChild(mark);
        toast.appendChild(text);
        toast.appendChild(close);
        stack.appendChild(toast);

        window.setTimeout(function () { dismissToast(toast); }, 4200);
    }

    document.addEventListener('click', function (event) {
        if (!(event.target instanceof Element)) {
            return;
        }
        var dismiss = event.target.closest('[data-toast-dismiss]');
        if (dismiss) {
            dismissToast(dismiss.closest('.inslab-toast'));
        }
    });

    document.querySelectorAll('[data-static-toast]').forEach(function (toast) {
        window.setTimeout(function () { dismissToast(toast); }, 5000);
    });

    var confirmModal = document.getElementById('confirm-action-modal');
    var confirmMessage = document.getElementById('confirm-action-message');
    var confirmTitle = document.getElementById('confirm-action-title');
    var confirmAccept = document.getElementById('confirm-action-accept');
    var confirmCancel = document.getElementById('confirm-action-cancel');

    function confirmAction(message, options) {
        var settings = options || {};

        return new Promise(function (resolve) {
            if (!confirmModal || !confirmMessage || !confirmAccept || typeof bootstrap === 'undefined') {
                resolve(false);
                return;
            }

            if (confirmModal.classList.contains('show')) {
                resolve(false);
                return;
            }

            var modal = bootstrap.Modal.getOrCreateInstance(confirmModal);
            var settled = false;
            confirmMessage.textContent = message || 'Are you sure?';
            if (confirmTitle) {
                confirmTitle.textContent = settings.title || 'Confirm action';
            }
            confirmAccept.textContent = settings.confirmLabel || 'Confirm';

            function finish(result) {
                if (settled) {
                    return;
                }
                settled = true;
                confirmAccept.removeEventListener('click', onAccept);
                if (confirmCancel) {
                    confirmCancel.removeEventListener('click', onCancel);
                }
                confirmModal.removeEventListener('hidden.bs.modal', onHidden);
                modal.hide();
                resolve(result);
            }

            function onAccept() { finish(true); }
            function onCancel() { finish(false); }
            function onHidden() { finish(false); }

            confirmAccept.addEventListener('click', onAccept);
            if (confirmCancel) {
                confirmCancel.addEventListener('click', onCancel);
            }
            confirmModal.addEventListener('hidden.bs.modal', onHidden);
            modal.show();
            window.setTimeout(function () { confirmAccept.focus(); }, 180);
        });
    }

    function performConfirmedAction(element) {
        var form = element.form || element.closest('form');

        // A confirmation can be attached directly to a form. Calling
        // element.click() on a form does nothing, so submit it explicitly.
        if (element.tagName === 'FORM') {
            if (typeof element.requestSubmit === 'function') {
                element.requestSubmit();
            } else {
                element.submit();
            }
            return;
        }

        var isSubmitControl = element.tagName === 'BUTTON' || element.tagName === 'INPUT';

        if (form && isSubmitControl) {
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(element);
            } else {
                form.submit();
            }
            return;
        }

        if (element.tagName === 'A' && element.href) {
            window.location.assign(element.href);
            return;
        }

        element.click();
    }

    // Confirmation prompts now use the shared Bootstrap modal instead of a
    // browser alert. The action only runs after the user confirms explicitly.
    document.querySelectorAll('[data-confirm]').forEach(function (element) {
        element.addEventListener('click', function (event) {
            if (element.getAttribute('data-confirm-approved') === '1') {
                element.removeAttribute('data-confirm-approved');
                return;
            }

            event.preventDefault();
            confirmAction(element.getAttribute('data-confirm') || 'Are you sure?', {
                title: element.getAttribute('data-confirm-title') || 'Confirm action',
                confirmLabel: element.getAttribute('data-confirm-label') || 'Confirm'
            }).then(function (approved) {
                if (!approved) {
                    return;
                }
                showToast('Action confirmed. Applying\u2026', 'info');
                element.setAttribute('data-confirm-approved', '1');
                performConfirmedAction(element);
                window.setTimeout(function () { element.removeAttribute('data-confirm-approved'); }, 1500);
            });
        });
    });

    function initDashboardCharts() {
        var canvases = [].slice.call(document.querySelectorAll('canvas[data-chart]'));
        if (canvases.length === 0) {
            return;
        }
        if (typeof Chart === 'undefined') {
            document.querySelectorAll('.chart-fallback').forEach(function (fallback) {
                fallback.classList.remove('d-none');
            });
            return;
        }

        var gridColor = 'rgba(138, 169, 201, 0.14)';
        var tickColor = '#8aa9c9';

        canvases.forEach(function (canvas) {
            var config;
            try {
                config = JSON.parse(canvas.getAttribute('data-chart') || '{}');
            } catch (e) {
                return;
            }

            var type = config.type === 'doughnut' || config.type === 'line' ? config.type : 'bar';
            var colors = Array.isArray(config.colors) && config.colors.length ? config.colors : ['#5fa8ff'];
            var values = Array.isArray(config.values) ? config.values : [];
            var isRing = type === 'doughnut';
            var series = Array.isArray(config.series) && config.series.length ? config.series : null;

            var datasets;
            if (series) {
                datasets = series.map(function (item) {
                    var color = typeof item.color === 'string' && item.color !== '' ? item.color : '#5fa8ff';
                    return {
                        label: typeof item.label === 'string' ? item.label : '',
                        data: Array.isArray(item.values) ? item.values : [],
                        backgroundColor: color,
                        borderColor: color,
                        borderWidth: 1,
                        borderRadius: type === 'bar' ? 6 : 0,
                        tension: type === 'line' ? 0.35 : 0,
                        pointRadius: type === 'line' ? 3 : 0,
                        pointHoverRadius: type === 'line' ? 5 : 0,
                        fill: false
                    };
                });
            } else {
                datasets = [{
                    data: values,
                    backgroundColor: isRing || type === 'bar' ? colors : colors[0],
                    borderColor: isRing ? 'rgba(9, 17, 28, 0.9)' : colors[0],
                    borderWidth: isRing ? 2 : 1,
                    borderRadius: type === 'bar' ? 6 : 0,
                    tension: type === 'line' ? 0.35 : 0,
                    pointRadius: type === 'line' ? 3 : 0,
                    pointHoverRadius: type === 'line' ? 5 : 0,
                    fill: false
                }];
            }

            new Chart(canvas, {
                type: type,
                data: {
                    labels: Array.isArray(config.labels) ? config.labels : [],
                    datasets: datasets
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    barPercentage: 0.9,
                    categoryPercentage: 0.9,
                    animation: { duration: 650, easing: 'easeOutQuart' },
                    plugins: {
                        legend: {
                            display: isRing || series !== null,
                            position: 'bottom',
                            labels: { color: '#b8d1ec', boxWidth: 12, padding: 14 }
                        },
                        tooltip: {
                            mode: 'nearest',
                            intersect: true,
                            backgroundColor: 'rgba(9, 17, 28, 0.96)',
                            titleColor: '#e7f0ff',
                            bodyColor: '#b8d1ec',
                            borderColor: 'rgba(100, 180, 255, 0.3)',
                            borderWidth: 1,
                            padding: 10
                        }
                    },
                    scales: isRing ? {} : {
                        x: {
                            ticks: { color: tickColor, maxRotation: 45, minRotation: 0 },
                            grid: { color: gridColor, drawBorder: false }
                        },
                        y: {
                            beginAtZero: true,
                            ticks: { color: tickColor, precision: 0 },
                            grid: { color: gridColor, drawBorder: false }
                        }
                    }
                }
            });
        });
    }

    initDashboardCharts();

    // Report dates are shown as dd/mm/yyyy while the transparent native date
    // input supplies the calendar. Only the visible text field is submitted;
    // normalize_report_date() parses it on the server.
    var reportDateToIso = function (value) {
        var match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec((value || '').trim());
        if (!match) {
            return '';
        }
        var day = parseInt(match[1], 10);
        var month = parseInt(match[2], 10);
        var year = parseInt(match[3], 10);
        var parsed = new Date(Date.UTC(year, month - 1, day));
        if (parsed.getUTCFullYear() !== year || parsed.getUTCMonth() !== month - 1 || parsed.getUTCDate() !== day) {
            return '';
        }
        return match[3] + '-' + match[2] + '-' + match[1];
    };

    var reportDateToDisplay = function (iso) {
        var parts = (iso || '').split('-');
        return parts.length === 3 ? parts[2] + '/' + parts[1] + '/' + parts[0] : '';
    };

    document.querySelectorAll('[data-report-date]').forEach(function (wrapper) {
        var text = wrapper.querySelector('[data-report-date-text]');
        var picker = wrapper.querySelector('[data-report-date-picker]');
        if (!text || !picker) {
            return;
        }

        picker.addEventListener('change', function () {
            var display = reportDateToDisplay(picker.value);
            if (display !== '') {
                text.value = display;
                text.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        text.addEventListener('change', function () {
            picker.value = reportDateToIso(text.value);
        });

        text.addEventListener('blur', function () {
            var loose = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(text.value.trim());
            if (!loose) {
                return;
            }
            var padded = ('0' + loose[1]).slice(-2) + '/' + ('0' + loose[2]).slice(-2) + '/' + loose[3];
            var iso = reportDateToIso(padded);
            if (iso !== '') {
                text.value = padded;
                picker.value = iso;
            }
        });
    });

    // Assignment form: show only the relevant scope select (block vs lab).
    var scopeSelect = document.getElementById('assignment_type');

    function toggleScopeFields(type) {
        document.querySelectorAll('.scope-block').forEach(function (el) {
            el.style.display = type === 'block' ? '' : 'none';
        });
        document.querySelectorAll('.scope-lab').forEach(function (el) {
            el.style.display = type === 'lab' ? '' : 'none';
        });
    }

    if (scopeSelect) {
        scopeSelect.addEventListener('change', function () {
            toggleScopeFields(scopeSelect.value);
        });
        toggleScopeFields(scopeSelect.value);
    }

    // Checklist item form: "edit" buttons fill the form (CSP-safe, no inline script).
    var itemForm = document.getElementById('checklist-item-form');

    if (itemForm) {
        var itemSubmit = document.getElementById('checklist-item-submit');
        var itemCancel = document.getElementById('checklist-item-cancel');
        var itemIdInput = itemForm.querySelector('input[name="item_id"]');
        var storeUrl = itemForm.action;

        var itemField = function (id) {
            return document.getElementById(id);
        };

        var fillItemForm = function (data) {
            itemIdInput.value = data.id || '';
            itemField('item_code').value = data.code || '';
            itemField('item_prompt').value = data.prompt || '';
            itemField('item_help_text').value = data.help_text || '';
            itemField('item_group_id').value = data.group_id || '0';
            itemField('item_response_type').value = data.response_type || 'yes_no';
            itemField('item_is_active').checked = data.is_active === '1';
            itemField('item_is_mandatory').checked = data.is_mandatory === '1';
            itemField('item_requires_damage_on_no').checked = data.requires_damage_on_no === '1';
            itemField('item_allows_extra_damage').checked = data.allows_extra_damage === '1';
            itemForm.action = data.editUrl || storeUrl;
            var label = itemSubmit.querySelector('span');
            if (label) {
                label.textContent = 'Save item';
            }
            if (itemCancel) {
                itemCancel.hidden = false;
            }
        };

        document.querySelectorAll('[data-checklist-edit-item]').forEach(function (button) {
            button.addEventListener('click', function () {
                var data = {};

                try {
                    data = JSON.parse(button.getAttribute('data-item') || '{}');
                } catch (e) {
                    data = {};
                }

                fillItemForm(data);
                itemForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        });

        if (itemCancel) {
            itemCancel.addEventListener('click', function () {
                itemIdInput.value = '';
                itemForm.action = storeUrl;
                var label = itemSubmit.querySelector('span');
                if (label) {
                    label.textContent = 'Add item';
                }
                itemCancel.hidden = true;
                itemForm.reset();
            });
        }
    }

    // Preserve scroll position on form actions that cause a full page reload.
    try {
        var savedScroll = sessionStorage.getItem('inslab-preserve-scroll');
        if (savedScroll !== null) {
            sessionStorage.removeItem('inslab-preserve-scroll');
            var y = parseInt(savedScroll, 10);
            if (!isNaN(y)) {
                window.scrollTo(0, y);
            }
        }
    } catch (e) {
        // ignore storage issues
    }
    document.querySelectorAll('form[data-preserve-scroll]').forEach(function (form) {
        form.addEventListener('submit', function () {
            try {
                sessionStorage.setItem('inslab-preserve-scroll', String(window.scrollY || window.pageYOffset || 0));
            } catch (e) {
                // ignore
            }
        });
    });

    // Checklist items bulk grouping (draft templates).
    var itemsBulkForm = document.getElementById('checklist-items-bulk-form');
    if (itemsBulkForm) {
        var itemCheckboxes = function () {
            return [].slice.call(document.querySelectorAll('.checklist-item-select'));
        };
        var itemsCountLabel = document.getElementById('checklist-items-bulk-count');
        var itemsApply = document.getElementById('checklist-items-bulk-apply');
        var itemsSelectAll = document.getElementById('checklist-items-select-all');
        var syncItemsBulk = function () {
            var count = itemCheckboxes().filter(function (cb) { return cb.checked; }).length;
            if (itemsCountLabel) {
                itemsCountLabel.textContent = count + ' selected';
            }
            if (itemsApply) {
                itemsApply.disabled = count === 0;
            }
        };
        itemCheckboxes().forEach(function (cb) { cb.addEventListener('change', syncItemsBulk); });
        if (itemsSelectAll) {
            itemsSelectAll.addEventListener('change', function () {
                itemCheckboxes().forEach(function (cb) { cb.checked = itemsSelectAll.checked; });
                syncItemsBulk();
            });
        }
        itemsBulkForm.addEventListener('submit', function (event) {
            var count = itemCheckboxes().filter(function (cb) { return cb.checked; }).length;
            if (count === 0) {
                event.preventDefault();
                return;
            }
            if (itemsBulkForm.getAttribute('data-confirm-approved') === '1') {
                itemsBulkForm.removeAttribute('data-confirm-approved');
                return;
            }

            event.preventDefault();
            confirmAction('Move ' + count + ' selected item(s) to the chosen group?', {
                title: 'Confirm bulk move',
                confirmLabel: 'Move items'
            }).then(function (approved) {
                if (!approved) {
                    return;
                }
                showToast('Action confirmed. Applying\u2026', 'info');
                itemsBulkForm.setAttribute('data-confirm-approved', '1');
                if (typeof itemsBulkForm.requestSubmit === 'function') {
                    itemsBulkForm.requestSubmit(itemsApply);
                } else {
                    itemsBulkForm.submit();
                }
                window.setTimeout(function () { itemsBulkForm.removeAttribute('data-confirm-approved'); }, 1500);
            });
        });
        syncItemsBulk();
    }

    // Bulk action forms (blocks/labs/checklists): selection count, enable apply, select-all, confirm.
    document.querySelectorAll('[data-bulk-form]').forEach(function (form) {
        var itemSelector = form.getAttribute('data-bulk-item') || '';
        var labelSelector = form.getAttribute('data-bulk-label') || '';
        var actionSelect = form.querySelector('[data-bulk-action]');
        var applyButton = form.querySelector('[data-bulk-apply]');
        var countLabel = labelSelector ? document.querySelector(labelSelector) : null;

        var items = function () {
            return itemSelector ? [].slice.call(document.querySelectorAll(itemSelector)) : [];
        };

        var selectedCount = function () {
            return items().filter(function (cb) { return cb.checked; }).length;
        };

        var sync = function () {
            var count = selectedCount();
            if (countLabel) {
                countLabel.textContent = count + ' selected';
            }
            if (applyButton) {
                applyButton.disabled = !(count > 0 && actionSelect && actionSelect.value);
            }
        };

        items().forEach(function (cb) {
            cb.addEventListener('change', sync);
        });

        if (actionSelect) {
            actionSelect.addEventListener('change', sync);
        }

        form.addEventListener('submit', function (event) {
            var count = selectedCount();
            if (!actionSelect || !actionSelect.value || count === 0) {
                event.preventDefault();
                return;
            }
            if (form.getAttribute('data-confirm-approved') === '1') {
                form.removeAttribute('data-confirm-approved');
                return;
            }

            event.preventDefault();
            var actionText = actionSelect.options[actionSelect.selectedIndex]
                ? actionSelect.options[actionSelect.selectedIndex].text
                : 'this action';
            confirmAction('Apply "' + actionText + '" to ' + count + ' selected item(s)?', {
                title: 'Confirm bulk action',
                confirmLabel: 'Apply action'
            }).then(function (approved) {
                if (!approved) {
                    return;
                }
                showToast('Action confirmed. Applying\u2026', 'info');
                form.setAttribute('data-confirm-approved', '1');
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit(applyButton);
                } else {
                    form.submit();
                }
                window.setTimeout(function () { form.removeAttribute('data-confirm-approved'); }, 1500);
            });
        });

        sync();
    });

    document.querySelectorAll('[data-bulk-select-all]').forEach(function (toggle) {
        var selector = toggle.getAttribute('data-bulk-select-all') || '';
        if (!selector) {
            return;
        }
        toggle.addEventListener('change', function () {
            document.querySelectorAll(selector).forEach(function (cb) {
                cb.checked = toggle.checked;
            });
            document.querySelectorAll('[data-bulk-form]').forEach(function (form) {
                var itemSelector = form.getAttribute('data-bulk-item') || '';
                if (itemSelector === selector) {
                    var evt = document.createEvent('HTMLEvents');
                    evt.initEvent('change', true, false);
                    if (form.querySelector('[data-bulk-action]')) {
                        form.querySelector('[data-bulk-action]').dispatchEvent(evt);
                    }
                }
            });
            // trigger sync by dispatching change on first item context
            var first = document.querySelector(selector);
            if (first) {
                var changeEvt = document.createEvent('HTMLEvents');
                changeEvt.initEvent('change', true, false);
                first.dispatchEvent(changeEvt);
            }
        });
    });

    // Dropdowns inside scrollable/table containers must not be clipped.
    // Move the menu to <body> before Popper positions it, then restore it.
    document.querySelectorAll('[data-dropdown-container="body"]').forEach(function (button) {
        var menu = button.nextElementSibling;
        if (!menu || !menu.classList.contains('dropdown-menu')) {
            return;
        }

        var originalParent = menu.parentNode;
        var originalNextSibling = menu.nextSibling;

        button.addEventListener('show.bs.dropdown', function () {
            document.body.appendChild(menu);
        });

        button.addEventListener('hidden.bs.dropdown', function () {
            if (originalNextSibling && originalNextSibling.parentNode === originalParent) {
                originalParent.insertBefore(menu, originalNextSibling);
            } else {
                originalParent.appendChild(menu);
            }
        });
    });

    // Damage attachment picker: show selected names and flag oversized files.
    document.querySelectorAll('[data-damage-attachments]').forEach(function (input) {
        var list = document.querySelector('[data-damage-attachment-list]');
        if (!list) {
            return;
        }

        function renderSelectedFiles() {
            list.textContent = '';

            [].slice.call(input.files || []).forEach(function (file) {
                var item = document.createElement('li');
                item.textContent = file.name + ' (' + (file.size / 1048576).toFixed(1) + ' MB)';
                if (file.size > 20 * 1024 * 1024) {
                    item.className = 'text-danger';
                }
                list.appendChild(item);
            });
        }

        input.addEventListener('change', renderSelectedFiles);
    });

    // "Target all labs" replaces the single-lab picker with one bulk action.
    document.querySelectorAll('[data-target-all-labs]').forEach(function (checkbox) {
        var form = checkbox.closest('form');
        if (!form) {
            return;
        }
        var select = form.querySelector('[data-lab-select]');
        var button = form.querySelector('[data-lab-submit]');

        function syncTargetAllLabs() {
            if (select) {
                select.disabled = checkbox.checked;
                select.required = !checkbox.checked;
            }
            if (button) {
                button.textContent = checkbox.checked ? 'Add all labs' : 'Add lab';
            }
        }

        checkbox.addEventListener('change', syncTargetAllLabs);
        syncTargetAllLabs();
    });

    // Report share / generation history: select-all + bulk delete buttons.
    // Row checkbox forms are associated with the bulk form via the HTML form
    // attribute, so no form is nested inside another form.
    document.querySelectorAll('[data-report-bulk]').forEach(function (form) {
        var itemSelector = form.getAttribute('data-report-bulk-item') || '';
        var label = document.querySelector(form.getAttribute('data-report-bulk-label') || '');
        var submit = document.querySelector('button[data-report-bulk-submit="' + (form.getAttribute('data-report-bulk-submit') || '') + '"]');

        var selectedItems = function () {
            return itemSelector
                ? [].slice.call(document.querySelectorAll(itemSelector)).filter(function (cb) { return cb.checked; })
                : [];
        };
        var sync = function () {
            var count = selectedItems().length;
            if (label) {
                label.textContent = '(' + count + ')';
            }
            if (submit) {
                submit.disabled = count === 0;
            }
        };

        document.querySelectorAll(itemSelector).forEach(function (checkbox) {
            checkbox.addEventListener('change', sync);
        });
        form.addEventListener('submit', function (event) {
            if (selectedItems().length === 0) {
                event.preventDefault();
            }
        });
        sync();
    });

    document.querySelectorAll('[data-report-select-all]').forEach(function (toggle) {
        toggle.addEventListener('change', function () {
            var selector = toggle.getAttribute('data-report-select-all') || '';
            document.querySelectorAll(selector).forEach(function (checkbox) {
                checkbox.checked = toggle.checked;
                checkbox.dispatchEvent(new Event('change'));
            });
        });
    });

    // Share recipient type-ahead. The endpoint applies the role visibility
    // rules, so only permitted users are ever suggested.
    var recipientPicker = document.getElementById('recipient-picker');
    if (recipientPicker) {
        var searchInput = document.getElementById('recipient-search');
        var resultsBox = document.getElementById('recipient-results');
        var selectedBox = document.getElementById('recipient-selected');
        var requiredNote = document.getElementById('recipient-required');
        var shareForm = searchInput.closest('form');
        var searchUrl = recipientPicker.getAttribute('data-search-url');
        var chosen = {};
        var debounce = null;
        var latestRequest = 0;

        var renderSelected = function () {
            selectedBox.textContent = '';
            Object.keys(chosen).forEach(function (id) {
                var person = chosen[id];
                var chip = document.createElement('span');
                chip.className = 'badge bg-info text-dark d-inline-flex align-items-center gap-1';

                var name = document.createElement('span');
                name.textContent = person.name;

                var hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'recipients[]';
                hidden.value = id;

                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'btn-close';
                remove.style.fontSize = '.55rem';
                remove.setAttribute('aria-label', 'Remove ' + person.name);
                remove.addEventListener('click', function () {
                    delete chosen[id];
                    renderSelected();
                });

                chip.appendChild(name);
                chip.appendChild(hidden);
                chip.appendChild(remove);
                selectedBox.appendChild(chip);
            });
            if (requiredNote) {
                requiredNote.classList.toggle('d-none', Object.keys(chosen).length > 0);
            }
        };

        var showResults = function (people) {
            resultsBox.textContent = '';
            if (!people.length) {
                var none = document.createElement('div');
                none.className = 'list-group-item small text-muted';
                none.textContent = 'No matching users you can share with.';
                resultsBox.appendChild(none);
            } else {
                people.forEach(function (person) {
                    var id = String(person.id);
                    var button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'list-group-item list-group-item-action small d-flex justify-content-between align-items-center gap-2';

                    var who = document.createElement('span');
                    var name = document.createElement('span');
                    name.textContent = person.name;
                    var meta = document.createElement('small');
                    meta.className = 'text-muted d-block';
                    meta.textContent = person.email + (person.role ? ' · ' + person.role : '');
                    who.appendChild(name);
                    who.appendChild(meta);
                    button.appendChild(who);

                    if (chosen[id]) {
                        button.disabled = true;
                        var tick = document.createElement('span');
                        tick.className = 'text-success';
                        tick.textContent = '\u2713';
                        button.appendChild(tick);
                    }

                    button.addEventListener('click', function () {
                        chosen[id] = person;
                        renderSelected();
                        searchInput.value = '';
                        resultsBox.classList.add('d-none');
                        searchInput.focus();
                    });
                    resultsBox.appendChild(button);
                });
            }
            resultsBox.classList.remove('d-none');
        };

        var lookup = function () {
            var query = searchInput.value.trim();
            if (query === '') {
                resultsBox.classList.add('d-none');
                resultsBox.textContent = '';
                return;
            }
            var ticket = ++latestRequest;
            fetch(searchUrl + '?q=' + encodeURIComponent(query), {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'fetch' }
            }).then(function (response) {
                return response.ok ? response.json() : { results: [] };
            }).then(function (data) {
                if (ticket === latestRequest) {
                    showResults(Array.isArray(data.results) ? data.results : []);
                }
            }).catch(function () {
                if (ticket === latestRequest) {
                    showResults([]);
                }
            });
        };

        searchInput.addEventListener('input', function () {
            clearTimeout(debounce);
            debounce = setTimeout(lookup, 120);
        });
        searchInput.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                resultsBox.classList.add('d-none');
                searchInput.value = '';
            }
            if (event.key === 'Enter') {
                event.preventDefault();
                var first = resultsBox.querySelector('button:not(:disabled)');
                if (first) {
                    first.click();
                }
            }
        });
        document.addEventListener('click', function (event) {
            if (!recipientPicker.contains(event.target)) {
                resultsBox.classList.add('d-none');
            }
        });
        if (shareForm) {
            shareForm.addEventListener('submit', function (event) {
                if (Object.keys(chosen).length === 0) {
                    event.preventDefault();
                    if (requiredNote) {
                        requiredNote.classList.remove('d-none');
                    }
                    searchInput.focus();
                }
            });
        }
        renderSelected();
    }

    // One-time temporary passwords are rendered in a read-only field. Copying
    // is handled here so the page itself never needs an inline script.
    document.querySelectorAll('[data-copy-temporary-password]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = document.getElementById(button.getAttribute('data-copy-target') || '');
            if (!input) {
                return;
            }

            var copied = function () {
                showToast('Temporary password copied.', 'success');
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(input.value).then(copied).catch(function () {
                    input.select();
                    document.execCommand('copy');
                    copied();
                });
                return;
            }

            input.select();
            document.execCommand('copy');
            copied();
        });
    });
});
