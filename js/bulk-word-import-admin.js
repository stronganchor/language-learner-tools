(function ($) {
    'use strict';

    $(function () {
        var wordset = document.getElementById('ll-bulk-word-import-wordset');
        var category = document.getElementById('ll-bulk-word-import-category');
        var status = document.getElementById('ll-bulk-word-import-category-status');
        var retry = document.getElementById('ll-bulk-word-import-category-retry');
        var data = window.llBulkWordImportData;
        if (!wordset || !category || !status || !retry || !data) {
            return;
        }

        var form = category.form;
        var submit = form.querySelector('[type="submit"]');
        var defaultLabel = category.options[0].textContent;
        var confirmed = category.dataset.ready === '1' ? category.dataset.wordset : null;
        var preferred = category.value;
        var generation = 0;
        var pending;

        function loadCategories() {
            var scope = wordset.value;
            var version = ++generation;
            if (confirmed !== null) {
                preferred = category.value;
            }
            confirmed = null;
            if (pending) {
                pending.abort();
            }
            category.replaceChildren(new Option(defaultLabel, '0'));
            category.disabled = true;
            submit.disabled = true;
            status.textContent = data.loading;
            retry.hidden = true;
            function failed() {
                if (version === generation) {
                    status.textContent = data.error;
                    retry.hidden = false;
                }
            }

            pending = $.ajax({
                url: data.ajaxUrl,
                method: 'POST',
                dataType: 'json',
                timeout: 12000,
                data: { action: data.action, nonce: data.nonce, wordset_id: scope }
            }).done(function (response) {
                if (version !== generation || scope !== wordset.value) {
                    return;
                }
                var payload = response && response.success === true && response.data;
                if (!payload || String(payload.wordset_id) !== scope || !Array.isArray(payload.categories)
                    || !payload.categories.every(function (row) {
                        return row && Number.isSafeInteger(row.id) && row.id > 0 && typeof row.label === 'string';
                    })) {
                    failed();
                    return;
                }
                payload.categories.forEach(function (row) {
                    category.add(new Option(row.label, String(row.id)));
                });
                category.value = preferred;
                if (category.selectedIndex < 0) {
                    category.value = '0';
                }
                confirmed = scope;
                category.disabled = false;
                submit.disabled = false;
                status.textContent = '';
            }).fail(failed).always(function () {
                if (version === generation) {
                    pending = null;
                }
            });
        }

        wordset.addEventListener('change', loadCategories);
        retry.addEventListener('click', loadCategories);
        form.addEventListener('submit', function (event) {
            if (confirmed !== wordset.value) {
                event.preventDefault();
            }
        });
        if (confirmed !== wordset.value) {
            loadCategories();
        }
    });
})(jQuery);
