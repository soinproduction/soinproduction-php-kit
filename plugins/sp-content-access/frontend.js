(() => {
    const pending = new WeakMap();
    const formFrom = target => target.matches('form') ? target : target.querySelector('form');
    const hidden = (form, name, value) => {
        let input = form.querySelector(`[name="${name}"]`);
        if (!input) { input = document.createElement('input'); input.type = 'hidden'; input.name = name; form.append(input); }
        input.value = value;
    };
    function show(modal, trigger) {
        const event = new CustomEvent('sp:content-access:open', {cancelable: true, detail: {modal, trigger}});
        if (!document.dispatchEvent(event)) return;
        if (window.modalManager?.open) window.modalManager.open(modal.dataset.popup || modal.id, {trigger});
        else if (modal.showModal) modal.showModal();
    }
    function close(modal) {
        if (window.modalManager?.close) window.modalManager.close(modal.dataset.popup || modal.id);
        else if (modal.close) modal.close();
    }
    document.addEventListener('click', event => {
        const media = event.target.closest('[data-sp-access-token]');
        const link = event.target.closest('a[href]');
        let token, modalId;
        if (media) { token = media.dataset.spAccessToken; modalId = media.dataset.spAccessModal; }
        else if (link) {
            const url = new URL(link.href, location.href);
            if (url.origin !== location.origin || url.searchParams.get('action') !== 'sp_content_download') return;
            token = url.searchParams.get('token'); modalId = url.searchParams.get('modal');
            if (!modalId) return;
        } else return;
        event.preventDefault(); event.stopImmediatePropagation();
        const modal = document.getElementById(modalId);
        const form = modal?.querySelector('form');
        if (!form) {
            const status = media?.closest('[data-sp-access-player]')?.querySelector('[data-sp-access-status]');
            if (status) status.textContent = 'The access form is unavailable. Please try again later.';
            return;
        }
        // A shared modal serves the material selected by this trigger, never a form-level URL.
        form.hidden = false;
        if (form.classList.contains('sent')) {
            form.classList.remove('sent'); form.classList.add('init'); form.dataset.status = 'init';
            const output = form.querySelector('.wpcf7-response-output'); if (output) output.textContent = '';
        }
        modal.querySelector('[data-sp-access-result]')?.remove();
        hidden(form, 'sp_access_token', token);
        pending.set(form, {token, modal, trigger: media || link, player: media?.closest('[data-sp-access-player]')});
        show(modal, media || link);
    }, true);
    document.addEventListener('wpcf7mailsent', event => {
        const form = formFrom(event.target);
        const context = form && pending.get(form);
        const response = event.detail?.apiResponse?.sp_content_access;
        if (!context || !response || response.request !== context.token) return;
        pending.delete(form);
        if (response.kind === 'download' && response.download) {
            const link = document.createElement('a');
            link.href = response.download; link.download = ''; document.body.append(link); link.click(); link.remove();
            const result = document.createElement('div');
            result.dataset.spAccessResult = '';
            result.className = 'sp-content-access-result'; result.tabIndex = -1; result.setAttribute('role', 'status');
            const message = document.createElement('p'); message.textContent = 'Thank you. Your download will start automatically.';
            const retry = document.createElement('a'); retry.href = response.download; retry.download = ''; retry.className = 'main-button main-button--red'; retry.textContent = 'Download again';
            result.append(message, retry); form.hidden = true; form.closest('.wpcf7').append(result); result.focus({preventScroll: true});
        } else if (response.kind === 'media' && typeof response.html === 'string' && context.player) {
            context.player.innerHTML = response.html;
            context.player.classList.remove('sp-content-access-media');
            close(context.modal);
            context.player.tabIndex = -1;
            context.player.focus({preventScroll: true});
            document.dispatchEvent(new CustomEvent('sp:media:ready', {detail: {root: context.player}}));
        }
    });
})();
