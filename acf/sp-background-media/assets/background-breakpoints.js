/* Responsive Background field settings. No page media values are edited here. */
(function () {
    'use strict';
    function rows(root) { return Array.from(root.querySelectorAll('[data-sp-breakpoint-row]')); }
    function sync(root) {
        var widths = new Set();
        var valid = true;
        var value = rows(root).map(function (row) {
            var label = row.querySelector('[data-sp-breakpoint-label]');
            var width = row.querySelector('[data-sp-breakpoint-width]');
            var number = Number(width.value);
            var message = widths.has(number) ? 'Each breakpoint needs a different width.' : '';
            if (!label.value.trim() || !width.value || number < 1 || number > 9999 || message) { valid = false; }
            widths.add(number);
            row.querySelector('[data-sp-breakpoint-remove]').setAttribute('aria-label', 'Remove ' + (label.value || 'unnamed') + ' breakpoint');
            return { key: row.getAttribute('data-key'), label: label.value.trim(), below: number };
        });
        var error = root.querySelector('[data-sp-breakpoint-error]');
        error.hidden = valid;
        error.textContent = valid ? '' : 'Enter a tab name and a unique width between 1 and 9999 px for each breakpoint.';
        // Do not replace a valid saved configuration with a half-filled draft.
        if (valid) {
            value.sort(function (a, b) { return b.below - a.below; });
            var input = root.querySelector('[data-sp-breakpoints-value]');
            input.value = JSON.stringify(value);
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
        return valid;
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
        if (button.hasAttribute('data-sp-breakpoint-add')) {
            add(root, { key: 'bp_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 7), label: '', below: '' }, true);
        } else if (button.hasAttribute('data-sp-breakpoint-remove')) {
            var row = button.closest('[data-sp-breakpoint-row]');
            var next = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            var target = next && next.querySelector('input');
            (target || root.querySelector('[data-sp-breakpoint-add]')).focus();
        } else {
            var defaults = JSON.parse(root.getAttribute('data-defaults') || '[]');
            // Restoring widths does not silently remove custom tabs.
            defaults.forEach(function (item) {
                var existing = rows(root).find(function (row) { return row.getAttribute('data-key') === item.key; });
                if (existing) {
                    existing.querySelector('[data-sp-breakpoint-label]').value = item.label;
                    existing.querySelector('[data-sp-breakpoint-width]').value = item.below;
                } else { add(root, item, false); }
            });
        }
        sync(root);
    });
    document.addEventListener('input', function (event) {
        if (!event.target.matches('[data-sp-breakpoint-label], [data-sp-breakpoint-width]')) { return; }
        sync(event.target.closest('[data-sp-breakpoint-settings]'));
    });
    function validateSubmit(event) {
        var invalid = Array.from(event.target.querySelectorAll('[data-sp-breakpoint-settings]')).find(function (root) {
            var input = root.querySelector('[data-sp-breakpoints-value]');
            return !input.disabled && !input.name.includes('acfcloneindex') && !root.closest('.acf-clone') && !sync(root);
        });
        if (invalid) {
            event.preventDefault();
            event.stopImmediatePropagation();
            invalid.querySelector('[data-sp-breakpoint-label]').focus();
        }
    }
    document.addEventListener('submit', validateSubmit, true);
    if (window.jQuery) { window.jQuery(document).on('submit.spBackgroundBreakpoints', 'form', validateSubmit); }
}());
