/* Universal Media — optional aspect ratio and focal point controls. */
(function ($) {
    'use strict';
    function coordinate(value) {
        var n = Number(value);
        return Number.isFinite(n) ? Math.max(0, Math.min(100, n)) : 50;
    }
    function controls(scope) { return scope.querySelector('[data-sp-media-presentation-controls]'); }
    function sync(scope) {
        var panel = controls(scope);
        if (!panel) return;
        var radio = panel.querySelector('[data-sp-media-ratio]:checked') || panel.querySelector('[data-sp-media-ratio][type="hidden"]');
        var ratio = radio ? radio.value : 'default';
        var match = ratio.match(/^(\d+(?:\.\d+)?):(\d+(?:\.\d+)?)$/);
        var x = coordinate(panel.querySelector('[data-sp-media-position="x"]').value);
        var y = coordinate(panel.querySelector('[data-sp-media-position="y"]').value);
        var enabled = panel.dataset.positionEnabled === 'true';
        var activeSurface = null;
        scope.querySelectorAll('[data-sp-media-preview],[data-sp-poster-preview]').forEach(function (surface) {
            var image = surface.querySelector('img');
            var filled = surface.classList.contains('is-filled');
            surface.classList.toggle('sp-media-presentation-preview', filled);
            surface.classList.toggle('has-explicit-ratio', Boolean(match));
            surface.classList.toggle('has-position', Boolean(enabled && image));
            surface.style.setProperty('--sp-media-preview-ratio', match ? match[1] + ' / ' + match[2] : 'auto');
            surface.style.setProperty('--sp-media-preview-x', x + '%');
            surface.style.setProperty('--sp-media-preview-y', y + '%');
            if (enabled && image) {
                surface.tabIndex = 0;
                surface.setAttribute('role', 'group');
                surface.setAttribute('aria-label', 'Image position: ' + x + '% horizontal, ' + y + '% vertical. Use arrow keys to reposition.');
                if (!surface.querySelector('.sp-media-focal-grid')) {
                    ['sp-media-focal-grid', 'sp-media-focal-dot', 'sp-media-position-output'].forEach(function (name) {
                        var element = document.createElement(name === 'sp-media-position-output' ? 'output' : 'span');
                        element.className = name;
                        if (name !== 'sp-media-position-output') element.setAttribute('aria-hidden', 'true');
                        surface.appendChild(element);
                    });
                }
                var output = surface.querySelector('.sp-media-position-output');
                var text = x + '% / ' + y + '%';
                if (output.textContent !== text) output.textContent = text;
                if (surface.getClientRects().length && !activeSurface) activeSurface = surface;
            } else {
                surface.removeAttribute('tabindex'); surface.removeAttribute('role'); surface.removeAttribute('aria-label');
                surface.querySelectorAll('.sp-media-focal-grid,.sp-media-focal-dot,.sp-media-position-output').forEach(function (node) { node.remove(); });
            }
        });
        var toolbar = scope.querySelector('.sp-media-position-toolbar');
        if (toolbar && activeSurface && activeSurface.nextElementSibling !== toolbar) activeSurface.after(toolbar);
        if (toolbar && !activeSurface && toolbar.parentNode !== panel) panel.appendChild(toolbar);
    }
    function setPosition(scope, x, y) {
        var panel = controls(scope);
        if (!panel || panel.dataset.positionEnabled !== 'true') return;
        ['x', 'y'].forEach(function (axis, index) {
            var input = panel.querySelector('[data-sp-media-position="' + axis + '"]');
            var next = Math.round(coordinate(index ? y : x));
            if (Number(input.value) !== next) $(input).val(next).trigger('change');
        });
        sync(scope);
    }
    function fromPointer(surface, event) {
        var rect = surface.getBoundingClientRect();
        if (!rect.width || !rect.height) return;
        setPosition(surface.closest('[data-sp-media-presentation-scope]'), (event.clientX - rect.left) / rect.width * 100, (event.clientY - rect.top) / rect.height * 100);
    }
    document.addEventListener('pointerdown', function (event) {
        var surface = event.target.closest('.sp-media-presentation-preview.has-position');
        if (!surface || event.button !== 0 || !event.isPrimary) return;
        event.preventDefault(); surface.focus(); surface.setPointerCapture(event.pointerId); fromPointer(surface, event);
    });
    document.addEventListener('pointermove', function (event) {
        var surface = event.target.closest('.sp-media-presentation-preview.has-position');
        if (surface && surface.hasPointerCapture(event.pointerId)) fromPointer(surface, event);
    });
    ['pointerup', 'pointercancel'].forEach(function (name) {
        document.addEventListener(name, function (event) {
            var surface = event.target.closest('.sp-media-presentation-preview');
            if (surface && surface.hasPointerCapture(event.pointerId)) surface.releasePointerCapture(event.pointerId);
        });
    });
    document.addEventListener('keydown', function (event) {
        var surface = event.target.closest('.sp-media-presentation-preview.has-position');
        var direction = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]}[event.key];
        if (!surface || !direction) return;
        event.preventDefault();
        var scope = surface.closest('[data-sp-media-presentation-scope]'); var panel = controls(scope); var step = event.shiftKey ? 10 : 1;
        setPosition(scope, coordinate(panel.querySelector('[data-sp-media-position="x"]').value) + direction[0] * step, coordinate(panel.querySelector('[data-sp-media-position="y"]').value) + direction[1] * step);
    });
    $(document).on('change', '[data-sp-media-ratio],[data-sp-media-position]', function () {
        var scope = this.closest('[data-sp-media-presentation-scope]'); if (scope) sync(scope);
    }).on('change', '[data-sp-media-source],[data-sp-media-id],[data-sp-poster-id],[data-sp-universal-media] input[name$="[display]"]', function () {
        var scope = this.closest('[data-sp-media-presentation-scope]');
        if (scope) window.setTimeout(function () { sync(scope); }, 0);
    }).on('click', '[data-sp-universal-media-breakpoint-tab]', function () {
        var scope = this.closest('[data-sp-media-presentation-scope]');
        if (scope) window.setTimeout(function () { sync(scope); }, 0);
    }).on('click', '[data-sp-media-center]', function (event) {
        event.preventDefault(); setPosition(this.closest('[data-sp-media-presentation-scope]'), 50, 50);
    });
    // Refresh the ACF default dropdown when a field author edits the allowed ratios.
    $(document).on('input', '.acf-field-object[data-type="sp_universal_media"] [data-name="aspect_ratios"] textarea', function () {
        var field = this.closest('.acf-field-object'); var select = field.querySelector('[data-name="default_aspect_ratio"] select');
        if (!select) return;
        var selected = select.value; var choices = {default: 'Default'};
        this.value.split(/\r?\n/).forEach(function (line) {
            var m = line.trim().match(/^(\d+(?:\.\d+)?)\s*[:/]\s*(\d+(?:\.\d+)?)(?:\s*:\s*(.*))?$/);
            if (!m || Number(m[1]) <= 0 || Number(m[2]) <= 0 || Number(m[1]) > 1000000 || Number(m[2]) > 1000000) return;
            var ratio = Number(m[1]) + ':' + Number(m[2]); choices[ratio] = m[3] || ratio;
        });
        select.replaceChildren();
        Object.keys(choices).forEach(function (ratio) { select.add(new Option(choices[ratio], ratio, false, ratio === selected)); });
        $(select).trigger('change');
    });
    function init(root) {
        $(root).find('[data-sp-media-presentation-scope]').addBack('[data-sp-media-presentation-scope]').each(function () {
            var scope = this;
            if (scope.closest('.clones,.acf-clone') || !controls(scope)) return;
            sync(scope);
            if (!scope.spPresentationObserver) {
                scope.spPresentationObserver = new MutationObserver(function () { sync(scope); });
                scope.spPresentationObserver.observe(scope, {childList: true, subtree: true});
            }
        });
    }
    $(function () { init(document); });
    if (window.acf) window.acf.addAction('append', init);
})(jQuery);
