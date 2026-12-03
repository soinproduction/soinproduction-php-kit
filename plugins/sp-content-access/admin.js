(function($) {
    'use strict';
    let context = null, pickerId = 0;
    const config = window.SP_CONTENT_ACCESS || {modals: []};
    const escape = value => $('<span>').text(String(value)).html();
    const input = key => context?.querySelector(`input[name$="[${key}]"]`);
    const pickers = new WeakMap();
    const mediaControls = new WeakSet();
    const openPickers = new Set();

    // Keep the original select as the single stored value and change-event source.
    function enhancePicker(select) {
        if (!select || !('showPopover' in document.createElement('ul'))) return;
        if (pickers.has(select)) { pickers.get(select).refresh(); return; }
        if (select.nextElementSibling?.classList.contains('sp-access-picker')) select.nextElementSibling.remove();
        const wrapper = document.createElement('div');
        wrapper.className = 'sp-access-picker';
        const button = document.createElement('button');
        button.type = 'button'; button.className = 'sp-access-picker__trigger';
        button.setAttribute('aria-haspopup', 'listbox'); button.setAttribute('aria-expanded', 'false');
        const label = document.createElement('span');
        label.id = 'sp-access-value-' + (++pickerId);
        const caption = select.parentElement.querySelector('.sp-access-caption');
        if (caption) {
            caption.id = 'sp-access-caption-' + pickerId;
            button.setAttribute('aria-labelledby', caption.id + ' ' + label.id);
        } else button.setAttribute('aria-label', select.getAttribute('aria-label') || 'Form modal');
        const arrow = document.createElement('span'); arrow.className = 'sp-access-picker__arrow'; arrow.setAttribute('aria-hidden', 'true');
        button.append(label, arrow);
        const list = document.createElement('ul');
        list.className = 'sp-access-picker__menu'; list.role = 'listbox'; list.hidden = true; list.popover = 'manual';
        list.id = 'sp-access-options-' + pickerId;
        if (caption) list.setAttribute('aria-labelledby', caption.id);
        else list.setAttribute('aria-label', select.getAttribute('aria-label') || 'Form modal');
        button.setAttribute('aria-controls', list.id);
        let items = [];
        function close(restore = false) {
            if (list.matches(':popover-open')) list.hidePopover();
            list.hidden = true; button.setAttribute('aria-expanded', 'false'); openPickers.delete(api);
            if (restore) button.focus();
        }
        function refresh() {
            close(); list.replaceChildren();
            items = Array.from(select.options).filter(option => !option.hidden).map(option => {
                const item = document.createElement('li'); item.role = 'option'; item.tabIndex = -1;
                item.textContent = option.text; item.setAttribute('aria-selected', String(option.selected));
                item.setAttribute('aria-disabled', String(option.disabled));
                item.addEventListener('click', () => {
                    if (option.disabled || select.disabled) return;
                    select.value = option.value; $(select).trigger('change'); close(true);
                });
                item.addEventListener('keydown', event => {
                    if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); item.click(); }
                });
                list.append(item); return item;
            });
            label.textContent = select.selectedOptions[0]?.text || select.options[0]?.text || '';
            button.disabled = select.disabled;
        }
        function open(last = false) {
            if (select.disabled) return;
            openPickers.forEach(other => other.close());
            list.hidden = false;
            const bounds = button.getBoundingClientRect();
            const below = window.innerHeight - bounds.bottom - 14;
            const above = bounds.top - 14;
            const up = below < Math.min(160, items.length * 36 + 12) && above > below;
            list.style.width = bounds.width + 'px';
            list.style.left = bounds.left + 'px';
            list.style.maxHeight = Math.max(48, Math.min(240, up ? above : below)) + 'px';
            list.style.top = up ? 'auto' : (bounds.bottom + 6) + 'px';
            list.style.bottom = up ? (window.innerHeight - bounds.top + 6) + 'px' : 'auto';
            list.showPopover();
            button.setAttribute('aria-expanded', 'true'); openPickers.add(api);
            const enabled = items.filter(item => item.getAttribute('aria-disabled') !== 'true');
            (last ? enabled[enabled.length - 1] : enabled.find(item => item.getAttribute('aria-selected') === 'true') || enabled[0])?.focus();
        }
        button.addEventListener('click', () => list.hidden ? open() : close());
        button.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') { event.preventDefault(); event.stopPropagation(); open(event.key === 'ArrowUp'); }
        });
        wrapper.addEventListener('keydown', event => {
            if (list.hidden) return;
            const enabled = items.filter(item => item.getAttribute('aria-disabled') !== 'true');
            if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); close(true); }
            else if (event.key === 'Tab') close();
            else if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
                event.preventDefault(); event.stopPropagation();
                const index = enabled.indexOf(document.activeElement);
                const next = event.key === 'Home' ? 0 : event.key === 'End' ? enabled.length - 1 : (index + (event.key === 'ArrowDown' ? 1 : -1) + enabled.length) % enabled.length;
                enabled[next]?.focus();
            } else if (event.key.length === 1 && event.key !== ' ') {
                event.preventDefault(); event.stopPropagation();
                const index = enabled.indexOf(document.activeElement);
                [...enabled.slice(index + 1), ...enabled.slice(0, index + 1)].find(item => item.textContent.toLowerCase().startsWith(event.key.toLowerCase()))?.focus();
            }
        });
        wrapper.addEventListener('focusout', event => { if (!wrapper.contains(event.relatedTarget)) close(); });
        const api = {close, refresh, wrapper};
        pickers.set(select, api);
        select.after(wrapper); wrapper.append(button, list); select.hidden = true;
        // The custom button takes the native label's place in the keyboard order.
        $(select).on('change.spAccessPicker', refresh);
        refresh();
    }
    document.addEventListener('pointerdown', event => {
        openPickers.forEach(picker => { if (!picker.wrapper.contains(event.target)) picker.close(); });
    });
    window.addEventListener('resize', () => openPickers.forEach(picker => picker.close()));
    document.addEventListener('scroll', event => {
        openPickers.forEach(picker => { if (!picker.wrapper.querySelector('.sp-access-picker__menu').contains(event.target)) picker.close(); });
    }, true);
    function syncSegments(group, enabled) {
        if (!group) return;
        group.querySelectorAll('[data-sp-access-state]').forEach(button => button.setAttribute('aria-pressed', String((button.dataset.spAccessState === '1') === enabled)));
    }
    function initMedia(root) {
        root.querySelectorAll('.sp-content-access-controls').forEach(control => {
            if (mediaControls.has(control)) return;
            mediaControls.add(control);
            const source = control.querySelector('[data-sp-access-enabled]');
            const choice = control.querySelector('[data-sp-access-choice]');
            const segments = control.querySelector('.sp-access-segments');
            const help = control.querySelector('.sp-access-help');
            const caption = control.querySelector('.sp-access-mode > .sp-access-caption');
            caption.id = 'sp-access-mode-' + (++pickerId);
            segments.setAttribute('aria-labelledby', caption.id);
            const select = choice.querySelector('select');
            control.querySelector('.sp-access-fallback').hidden = true; segments.hidden = false;
            const syncMedia = () => {
                choice.hidden = !source.checked;
                syncSegments(segments, source.checked);
                help.textContent = source.checked ? help.dataset.gated : help.dataset.public;
            };
            segments.addEventListener('click', event => {
                const button = event.target.closest('[data-sp-access-state]');
                if (button) { source.checked = button.dataset.spAccessState === '1'; $(source).trigger('change'); }
            });
            $(source).on('change.spContentAccess', syncMedia);
            enhancePicker(select); syncMedia();
        });
    }
    const saveAcf = () => {
        if (!context) return;
        const download = input('_sp_download'), modal = input('_sp_modal');
        if (download) $(download).val($('#sp-link-download').prop('checked') ? '1' : '0').trigger('change');
        if (modal) $(modal).val($('#sp-link-modal').val() || '0').trigger('change');
    };
    function sync() {
        const enabled = $('#sp-link-download').prop('checked');
        $('#sp-link-modal-row').prop('hidden', !enabled);
        $('#wp-link-target').prop('disabled', enabled);
        if (enabled) $('#wp-link-target').prop('checked', false);
        const target = document.getElementById('wp-link-target');
        if (target) target.closest('.link-target').hidden = enabled;
        syncSegments(document.getElementById('sp-link-download-row'), enabled);
        enhancePicker(document.getElementById('sp-link-modal'));
    }
    document.addEventListener('click', event => {
        if (event.target.closest('#wp-link-wrap')) {
            if (event.target.closest('#wp-link-submit')) saveAcf();
            return;
        }
        context = event.target.closest('.acf-field[data-type="link"]');
        if (event.target.closest('.acf-link [data-name="remove"]') && context) {
            for (const key of ['_sp_download', '_sp_modal']) if (input(key)) input(key).value = '0';
        }
    }, true);
    $(document).on('wplink-open', () => {
        $('#wp-link-wrap').addClass('sp-content-access-dialog');
        if (!$('#sp-link-download-row').length) {
            const options = config.modals.map(m => `<option value="${Number(m.id)}">${escape(m.title)}</option>`).join('');
            $('#link-options').append(`<div id="sp-link-download-row" class="sp-link-access"><input type="checkbox" id="sp-link-download" hidden><div class="sp-access-fields"><div class="sp-access-mode"><span class="sp-access-caption" id="sp-link-action-caption">Action</span><div class="sp-access-segments" role="group" aria-labelledby="sp-link-action-caption"><button type="button" data-sp-access-state="0">Open link</button><button type="button" data-sp-access-state="1">Download</button></div></div><div id="sp-link-modal-row" class="sp-access-choice" hidden><span class="sp-access-caption">Form modal</span><select id="sp-link-modal"><option value="0">No form — direct download</option>${options}</select></div></div></div>`);
            $('#sp-link-download').on('change', sync);
            const row = document.getElementById('sp-link-download-row');
            row?.addEventListener('click', event => {
                const button = event.target.closest('[data-sp-access-state]');
                if (button) $('#sp-link-download').prop('checked', button.dataset.spAccessState === '1').trigger('change');
            });
        }
        let enabled = false, modal = '0';
        if (context) { enabled = input('_sp_download')?.value === '1'; modal = input('_sp_modal')?.value || '0'; }
        else {
            const editor = window.wpLink.isMCE?.() ? window.tinymce?.activeEditor : null;
            const node = editor?.dom.getParent(editor.selection.getNode(), 'a[href]');
            if (node) { enabled = node.getAttribute('data-sp-download') === '1'; modal = node.getAttribute('data-sp-modal') || '0'; }
        }
        $('#sp-link-download').prop('checked', enabled); $('#sp-link-modal').val(modal); sync();
    });
    $(document).on('wplink-close', () => {
        context = null; openPickers.forEach(picker => picker.close());
        $('#wp-link-target').prop('disabled', false);
    });
    if (window.wpLink) {
        const getAttrs = wpLink.getAttrs;
        wpLink.getAttrs = function() {
            const attrs = getAttrs.apply(this, arguments);
            attrs['data-sp-download'] = $('#sp-link-download').prop('checked') ? '1' : null;
            attrs['data-sp-modal'] = attrs['data-sp-download'] ? ($('#sp-link-modal').val() || '0') : null;
            return attrs;
        };
        const buildHtml = wpLink.buildHtml;
        wpLink.buildHtml = function(attrs) {
            const html = buildHtml.apply(this, arguments);
            return attrs['data-sp-download'] ? html.replace(/>$/, ` data-sp-download="1" data-sp-modal="${Number(attrs['data-sp-modal']) || 0}">`) : html;
        };
        const update = wpLink.update;
        wpLink.update = function() { saveAcf(); return update.apply(this, arguments); };
    }
    function ready() {
        initMedia(document);
        window.acf?.addAction('append', $el => initMedia($el[0]));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
    else ready();
})(jQuery);
