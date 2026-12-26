(function () {
    'use strict';

    if (document.readyState === 'loading') {
        var pendingButton;
        var loadingStatus;
        function clearPendingButton() {
            if (pendingButton) pendingButton.removeAttribute('aria-busy');
            if (loadingStatus) loadingStatus.remove();
            pendingButton = loadingStatus = null;
        }
        function captureEarlyClick(event) {
            var button = event.target.closest && event.target.closest('button[data-ll-wordset-category-mode], button[data-ll-wordset-start-mode], button[data-ll-wordset-selection-mode]');
            var hub = button && button.closest('[data-ll-early-quiz-label]');
            if (!hub || button.disabled) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            clearPendingButton();
            pendingButton = button;
            button.setAttribute('aria-busy', 'true');
            loadingStatus = document.createElement('span');
            loadingStatus.className = 'll-wordset-early-quiz-status';
            loadingStatus.setAttribute('role', 'status');
            loadingStatus.textContent = hub.dataset.llEarlyQuizLabel;
            button.after(loadingStatus);
        }
        function cancelEarlyClick(event) {
            if (event.key === 'Escape') clearPendingButton();
        }
        document.addEventListener('click', captureEarlyClick, true);
        document.addEventListener('keydown', cancelEarlyClick, true);
        document.addEventListener('DOMContentLoaded', function () {
            document.removeEventListener('click', captureEarlyClick, true);
            document.removeEventListener('keydown', cancelEarlyClick, true);
            var button = pendingButton;
            clearPendingButton();
            if (button && button.isConnected) {
                button.focus({ preventScroll: true });
                button.click();
            }
        }, { once: true });
    }

    // Activate the original WordPress tags, including their localized data, in dependency order.
    var assetsLoading = null;
    window.llToolsLoadFlashcardAssets = function (template) {
        if (assetsLoading) return assetsLoading;
        var tags = Array.from(template.content.querySelectorAll('link, style, script'));
        var hints = [];
        tags.forEach(function (tag) {
            var isScript = tag.tagName === 'SCRIPT' && tag.src;
            var isStyle = tag.tagName === 'LINK' && tag.rel === 'stylesheet';
            if (!isScript && !isStyle) return;
            var hint = document.createElement('link');
            hint.rel = 'preload';
            hint.as = isScript ? 'script' : 'style';
            hint.href = isScript ? tag.src : tag.href;
            if (tag.media) hint.media = tag.media;
            if (tag.crossOrigin !== null) hint.crossOrigin = tag.crossOrigin;
            if (tag.integrity) hint.integrity = tag.integrity;
            if (tag.nonce) hint.nonce = tag.nonce;
            document.head.appendChild(hint);
            hints.push(hint);
        });
        function activate(tag) {
            var node = document.createElement(tag.localName);
            Array.from(tag.attributes).forEach(function (attr) { node.setAttribute(attr.name, attr.value); });
            if (tag.nonce) node.nonce = tag.nonce;
            node.textContent = tag.textContent;
            return new Promise(function (resolve, reject) {
                function done() { tag.remove(); resolve(); }
                var external = node.tagName === 'LINK' || (node.tagName === 'SCRIPT' && node.src);
                if (external) {
                    node.onload = done;
                    node.onerror = function () {
                        node.remove();
                        reject(new Error('Quiz asset failed'));
                        // WebKit can reuse a failed preload without another request.
                        // Change only the failed local tag for the next activation.
                        var key = node.tagName === 'SCRIPT' ? 'src' : 'href';
                        var url;
                        try { url = new URL(node[key], document.baseURI); } catch (_) { return; }
                        if (url.origin === location.origin) {
                            url.searchParams.set('ll_retry', String((Number(url.searchParams.get('ll_retry')) || 0) + 1));
                            tag.setAttribute(key, url.href);
                        }
                    };
                }
                document.head.appendChild(node);
                if (!external) done();
            });
        }
        assetsLoading = tags.reduce(function (ready, tag) {
            return ready.then(function () { return activate(tag); });
        }, Promise.resolve()).then(function () {
            if (typeof window.initFlashcardWidget !== 'function') throw new Error('Quiz unavailable');
            template.remove();
        }).finally(function () {
            hints.forEach(function (hint) { hint.remove(); });
            assetsLoading = null;
        });
        return assetsLoading;
    };
})();
