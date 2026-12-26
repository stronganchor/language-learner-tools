(function (root) {
    'use strict';

    const pendingByWord = new Map();

    async function post(changes, { ajaxUrl, nonce }) {
        if (!ajaxUrl || !nonce) throw new Error('Missing star save credentials');
        const added = [], removed = [];
        changes.forEach((starred, id) => (starred ? added : removed).push(id));
        const body = new URLSearchParams({
            action: 'll_user_study_set_star', nonce,
            add_ids: JSON.stringify(added), remove_ids: JSON.stringify(removed)
        });
        for (let attempt = 1; ; attempt++) {
            const controller = new AbortController();
            const timeout = root.setTimeout(() => controller.abort(), 30000);
            let response, result;
            try {
                response = await root.fetch(ajaxUrl, {
                    method: 'POST', credentials: 'same-origin', body, signal: controller.signal,
                    keepalive: body.toString().length < 60000
                });
                result = await response.json();
            } finally {
                root.clearTimeout(timeout);
            }
            const data = result && result.data;
            if (response.ok && result.success && Array.isArray(data?.starred_word_ids)) {
                const saved = new Set(data.starred_word_ids.map(Number));
                if (added.every(id => saved.has(id)) && removed.every(id => !saved.has(id))) {
                    document.dispatchEvent(new Event('lltools:stars-saved'));
                    return Array.from(saved);
                }
            }
            const delay = Math.max(1, Number(data?.retry_after) || 1);
            if (response.status !== 503 || data?.code !== 'user_data_mutation_lock_unavailable'
                || !data.retryable || delay > 5 || attempt >= 4) throw new Error('Star save was not confirmed');
            await new Promise(resolve => root.setTimeout(resolve, delay * 1000));
        }
    }

    function save(entries, context) {
        const changes = new Map(), waiting = new Set();
        for (const { wordId, starred } of entries) {
            if (!Number.isSafeInteger(wordId) || wordId < 1 || typeof starred !== 'boolean') {
                return Promise.reject(new Error('Invalid star change'));
            }
            changes.set(wordId, starred);
            if (pendingByWord.has(wordId)) waiting.add(pendingByWord.get(wordId));
        }
        if (!changes.size) return Promise.reject(new Error('Missing star change'));
        // Dispatch independent taps immediately so each request survives navigation.
        // A new intent for the same word must follow the earlier request, even if that request fails.
        const send = () => post(changes, context);
        const request = waiting.size ? Promise.allSettled(Array.from(waiting)).then(send) : send();
        const complete = request.finally(() => changes.forEach((_, id) => {
            if (pendingByWord.get(id) === complete) pendingByWord.delete(id);
        }));
        changes.forEach((_, id) => pendingByWord.set(id, complete));
        return complete;
    }

    // Grid and Progress controls keep their confirmed state until the server acknowledges the tap.
    async function fromButton(button, changes, context, errorText, onSaved) {
        if (button.getAttribute('aria-busy') === 'true') return;
        button.setAttribute('aria-busy', 'true');
        const oldError = button.nextElementSibling;
        if (oldError?.classList.contains('ll-star-save-error')) oldError.remove();
        try {
            await save(changes, context);
        } catch (_) {
            const status = document.createElement('span');
            status.className = 'll-star-save-error';
            status.setAttribute('role', 'alert');
            button.after(status);
            status.textContent = errorText;
            return;
        } finally {
            button.removeAttribute('aria-busy');
        }
        onSaved();
    }

    root.LLToolsStarSave = { save, fromButton };
})(window);
