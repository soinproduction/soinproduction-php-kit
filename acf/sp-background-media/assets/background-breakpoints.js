/* Responsive Background field settings. Only user edits notify the ACF builder. */
(function () {
    'use strict';
    var editedRoots = new Set();
    var validatedSubmits = new WeakSet();
    var boundForms = new WeakSet();
    var rowSelector = '[data-sp-breakpoint-row]';
    var controlSelector = '[data-sp-breakpoint-label], [data-sp-breakpoint-width]';

    function edited(root) {
        editedRoots.add(root);
        var form = root.closest('form');
        if (window.jQuery && form && !boundForms.has(form)) {
            // A direct form handler runs before ACF's delegated submit handler
            // can close fields and remove unchanged settings from the DOM.
            window.jQuery(form).on('submit.spBackgroundBreakpoints', validateSubmit);
            boundForms.add(form);
        }
    }
    function rows(root) { return Array.from(root.querySelectorAll(rowSelector)); }
    function setAttribute(element, name, value) {
        if (element.getAttribute(name) !== value) { element.setAttribute(name, value); }
    }
    function sync(root, notify, showErrors) {
        var widths = new Set();
        var firstInvalid = null;
        var value = rows(root).map(function (row) {
            var label = row.querySelector('[data-sp-breakpoint-label]');
            var width = row.querySelector('[data-sp-breakpoint-width]');
            var number = Number(width.value);
            var badLabel = !label.value.trim();
            var badWidth = !width.value || !Number.isFinite(number) || number < 1 || number > 9999 || widths.has(number);
            if (!firstInvalid && (badLabel || badWidth)) { firstInvalid = badLabel ? label : width; }
            widths.add(number);
            if (showErrors) {
                setAttribute(label, 'aria-invalid', badLabel ? 'true' : 'false');
                setAttribute(width, 'aria-invalid', badWidth ? 'true' : 'false');
            }
            setAttribute(row.querySelector('[data-sp-breakpoint-remove]'), 'aria-label', 'Remove ' + (label.value || 'unnamed') + ' breakpoint');
            return { key: row.getAttribute('data-key'), label: label.value.trim(), below: number };
        });
        var error = root.querySelector('[data-sp-breakpoint-error]');
        var showError = Boolean(firstInvalid && showErrors);
        if (error.hidden === showError) { error.hidden = !showError; }
        var message = showError ? 'Enter a tab name and a unique width between 1 and 9999 px for each breakpoint.' : '';
        if (error.textContent !== message) { error.textContent = message; }
        if (!firstInvalid) {
            value.sort(function (a, b) { return b.below - a.below; });
            var input = root.querySelector('[data-sp-breakpoints-value]');
            var serialized = JSON.stringify(value);
            if (input && input.value !== serialized) {
                input.value = serialized;
                if (notify) { input.dispatchEvent(new Event('change', { bubbles: true })); }
            }
        }
        return firstInvalid;
    }
    function add(root, item, focus) {
        var row = document.createElement('tr');
        row.setAttribute('data-sp-breakpoint-row', '');
        row.setAttribute('data-key', item.key);
        row.innerHTML = '<td><input type="text" aria-label="Tab name" data-sp-breakpoint-label></td>' +
            '<td><input type="number" min="1" max="9999" step="0.01" aria-label="Below, px" data-sp-breakpoint-width></td>' +
            '<td><button type="button" class="button-link-delete" data-sp-breakpoint-remove>Remove</button></td>';
        row.querySelector('[data-sp-breakpoint-label]').value = item.label;
        row.querySelector('[data-sp-breakpoint-width]').value = item.below;
        root.querySelector('[data-sp-breakpoint-rows]').appendChild(row);
        if (focus) { row.querySelector('input').focus(); }
        return row;
    }
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-sp-breakpoint-add], [data-sp-breakpoint-remove], [data-sp-breakpoint-reset]');
        if (!button) { return; }
        var root = button.closest('[data-sp-breakpoint-settings]');
        edited(root);
        if (button.hasAttribute('data-sp-breakpoint-add')) {
            add(root, { key: 'bp_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 7), label: '', below: '' }, true);
        } else if (button.hasAttribute('data-sp-breakpoint-remove')) {
            var row = button.closest(rowSelector);
            var next = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            var target = next && next.querySelector('input');
            (target || root.querySelector('[data-sp-breakpoint-add]')).focus();
        } else {
            var defaults = JSON.parse(root.getAttribute('data-defaults') || '[]');
            var currentRows = rows(root);
            defaults.forEach(function (item) {
                var existing = currentRows.find(function (row) { return row.getAttribute('data-key') === item.key; });
                if (existing) {
                    existing.querySelector('[data-sp-breakpoint-label]').value = item.label;
                    existing.querySelector('[data-sp-breakpoint-width]').value = item.below;
                } else { add(root, item, false); }
            });
        }
        sync(root, true, false);
    });
    document.addEventListener('input', function (event) {
        if (!event.target.matches(controlSelector)) { return; }
        var root = event.target.closest('[data-sp-breakpoint-settings]');
        edited(root);
        // Native change on blur already tells ACF that this field was edited.
        // Keep serialized settings current without another builder event per keystroke.
        sync(root, false, !root.querySelector('[data-sp-breakpoint-error]').hidden);
    });
    function validateSubmit(event) {
        var original = event.originalEvent || event;
        if (validatedSubmits.has(original)) { return; }
        validatedSubmits.add(original);
        var invalid = null;
        editedRoots.forEach(function (root) {
            if (!root.isConnected) { editedRoots.delete(root); return; }
            if (invalid || !event.target.contains(root)) { return; }
            var input = root.querySelector('[data-sp-breakpoints-value]');
            if (!input || input.disabled || input.name.includes('acfcloneindex') || root.closest('.acf-clone')) { return; }
            invalid = sync(root, false, true);
        });
        if (invalid) {
            event.preventDefault();
            event.stopImmediatePropagation();
            invalid.focus();
        }
    }
    document.addEventListener('submit', validateSubmit, true);
    // jQuery-triggered submits are handled directly on edited forms; native
    // submissions are handled in capture phase and deduplicated by originalEvent.
}());
