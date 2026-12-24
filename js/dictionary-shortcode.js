(function () {
    const config = window.llToolsDictionary || {};
    const ajaxUrl = typeof config.ajaxUrl === 'string' ? config.ajaxUrl : '';
    const nonce = typeof config.nonce === 'string' ? config.nonce : '';
    const minChars = Number.isFinite(Number(config.minChars)) ? Math.max(1, Number(config.minChars)) : 2;
    const debounceMs = Number.isFinite(Number(config.debounceMs)) ? Math.max(300, Number(config.debounceMs)) : 400;
    const loadingCards = Number.isFinite(Number(config.loadingCards)) ? Math.max(1, Math.min(4, Number(config.loadingCards))) : 3;
    const cacheSize = Number.isFinite(Number(config.cacheSize)) ? Math.max(0, Math.min(64, Number(config.cacheSize))) : 24;
    const loadingLabel = typeof config.loadingLabel === 'string' && config.loadingLabel
        ? config.loadingLabel
        : '';
    const detailLoadingLabel = typeof config.detailLoadingLabel === 'string' && config.detailLoadingLabel
        ? config.detailLoadingLabel
        : '';
    const toolbarLoadingLabel = typeof config.toolbarLoadingLabel === 'string' && config.toolbarLoadingLabel
        ? config.toolbarLoadingLabel
        : '';
    const entryTitleRequiredLabel = typeof config.entryTitleRequiredLabel === 'string' && config.entryTitleRequiredLabel
        ? config.entryTitleRequiredLabel
        : '';
    const entryDefinitionRequiredLabel = typeof config.entryDefinitionRequiredLabel === 'string' && config.entryDefinitionRequiredLabel
        ? config.entryDefinitionRequiredLabel
        : '';
    const entrySavingLabel = typeof config.entrySavingLabel === 'string' && config.entrySavingLabel
        ? config.entrySavingLabel
        : '';
    const entryErrorLabel = typeof config.entryErrorLabel === 'string' && config.entryErrorLabel
        ? config.entryErrorLabel
        : '';
    const readErrorLabel = typeof config.readError === 'string' && config.readError
        ? config.readError
        : 'Dictionary results could not be loaded.';
    const retryLabel = typeof config.retry === 'string' && config.retry
        ? config.retry
        : 'Retry';
    const configuredRequestTimeout = Number(config.request_timeout_ms || config.requestTimeoutMs);
    const requestTimeoutMs = Math.max(
        3000,
        Math.min(30000, Number.isFinite(configuredRequestTimeout) ? configuredRequestTimeout : 15000)
    );

    if (!ajaxUrl) {
        return;
    }

    const fetchJsonWithDeadline = (url, options = {}) => {
        const requestOptions = Object.assign({}, options);
        const upstreamSignal = requestOptions.signal || null;
        const controller = new AbortController();
        let timedOut = false;
        let timeoutId = 0;

        const abortFromUpstream = () => {
            controller.abort();
        };

        if (upstreamSignal) {
            if (upstreamSignal.aborted) {
                controller.abort();
            } else {
                upstreamSignal.addEventListener('abort', abortFromUpstream, { once: true });
            }
        }

        requestOptions.signal = controller.signal;
        timeoutId = window.setTimeout(() => {
            timedOut = true;
            controller.abort();
        }, requestTimeoutMs);

        return fetch(url, requestOptions)
            .then((response) => response.json()
                .then((payload) => ({ response, payload })))
            .catch((error) => {
                if (timedOut) {
                    const timeoutError = new Error('request_timeout');
                    timeoutError.name = 'TimeoutError';
                    throw timeoutError;
                }
                throw error;
            })
            .finally(() => {
                window.clearTimeout(timeoutId);
                if (upstreamSignal) {
                    upstreamSignal.removeEventListener('abort', abortFromUpstream);
                }
            });
    };

    const readAjaxMessage = (payload, fallback) => {
        if (payload && payload.data && typeof payload.data.message === 'string' && payload.data.message) {
            return payload.data.message;
        }
        if (payload && typeof payload.message === 'string' && payload.message) {
            return payload.message;
        }
        return fallback;
    };

    const userFacingError = (message) => {
        const error = new Error('request_failed');
        error.llToolsUserMessage = String(message || '');
        return error;
    };

    const escapeInlineHtml = (value) => String(value || '').replace(/[&<>"']/g, (char) => {
        switch (char) {
        case '&':
            return '&amp;';
        case '<':
            return '&lt;';
        case '>':
            return '&gt;';
        case '"':
            return '&quot;';
        case '\'':
            return '&#039;';
        default:
            return char;
        }
    });

    const normalizeInlineValue = (value) => String(value || '').replace(/\r\n?/g, '\n').trim();
    const formatInlineText = (value) => escapeInlineHtml(value).replace(/\n/g, '<br>');

    const postUpdateRequest = (params, keepalive) => {
        const payload = new URLSearchParams();
        Object.keys(params || {}).forEach((key) => {
            const value = params[key];
            if (value === null || typeof value === 'undefined') {
                return;
            }
            payload.set(key, String(value));
        });

        return fetch(ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: payload.toString(),
            keepalive: !!keepalive,
        }).then((response) => {
            if (!response.ok) {
                throw new Error('request_failed');
            }

            return response.json();
        });
    };

    const updateSummary = (root, summary) => {
        const summaryNode = root.querySelector('[data-ll-dictionary-summary]');
        if (!summaryNode) {
            return;
        }

        const text = typeof summary === 'string' ? summary.trim() : '';
        summaryNode.textContent = text;
        summaryNode.hidden = !text;
    };

    const syncReviewState = (reviewState, payload) => {
        if (!reviewState || !payload || typeof payload !== 'object') {
            return;
        }

        const needsReview = !!payload.needs_review;
        const reviewLabel = (payload.review_label || '').toString();
        const pill = reviewState.querySelector('[data-ll-dictionary-entry-review-pill]');
        const label = reviewState.querySelector('[data-ll-dictionary-entry-review-label]');
        const clearButton = reviewState.querySelector('[data-ll-dictionary-review-clear]');
        const markButton = reviewState.querySelector('[data-ll-dictionary-review-mark]');

        reviewState.classList.toggle('is-needs-review', needsReview);
        reviewState.classList.toggle('is-reviewed', !needsReview);

        if (pill) {
            pill.classList.toggle('is-active', needsReview);
        }
        if (label && reviewLabel) {
            label.textContent = reviewLabel;
        }
        if (clearButton) {
            clearButton.hidden = !needsReview;
        }
        if (markButton) {
            markButton.hidden = needsReview;
        }
    };

    const autoResizeTextarea = (input) => {
        if (!input || input.tagName !== 'TEXTAREA') {
            return;
        }

        input.style.height = 'auto';
        input.style.height = `${Math.max(input.scrollHeight, 72)}px`;
    };

    const initInlineEditors = (root) => {
        root.querySelectorAll('[data-ll-dictionary-inline-editor]').forEach((editor) => {
            if (editor.getAttribute('data-ll-dictionary-inline-editor-ready') === '1') {
                return;
            }
            editor.setAttribute('data-ll-dictionary-inline-editor-ready', '1');

            const trigger = editor.querySelector('[data-ll-dictionary-inline-trigger]');
            const field = editor.querySelector('[data-ll-dictionary-inline-field]');
            const input = editor.querySelector('[data-ll-dictionary-inline-input]');
            const text = editor.querySelector('[data-ll-dictionary-inline-text]');
            const status = editor.querySelector('[data-ll-dictionary-inline-status]');
            const updateType = (editor.getAttribute('data-update-type') || '').toString();
            let savePromise = null;

            if (!trigger || !field || !input || !text || !status || !updateType) {
                return;
            }

            input.dataset.committedValue = normalizeInlineValue(input.value);
            autoResizeTextarea(input);

            const setStatus = (message, type) => {
                const hasMessage = !!message;
                status.textContent = hasMessage ? String(message) : '';
                status.hidden = !hasMessage;
                status.classList.toggle('is-error', type === 'error');
                status.classList.toggle('is-saving', type === 'saving');
            };

            const setSaving = (saving) => {
                const isSaving = !!saving;
                editor.classList.toggle('is-saving', isSaving);
                input.disabled = isSaving;
                trigger.disabled = isSaving;
            };

            const closeEditor = (restoreValue) => {
                if (restoreValue) {
                    input.value = input.dataset.committedValue || '';
                    autoResizeTextarea(input);
                }
                editor.classList.remove('is-editing');
                field.hidden = true;
            };

            const openEditor = () => {
                editor.classList.add('is-editing');
                field.hidden = false;
                setStatus('', '');
                window.requestAnimationFrame(() => {
                    input.focus();
                    if (typeof input.select === 'function' && input.tagName !== 'TEXTAREA') {
                        input.select();
                    }
                    autoResizeTextarea(input);
                });
            };

            const syncEditor = (payload) => {
                const data = (payload && typeof payload === 'object') ? payload : {};
                const nextValue = updateType === 'title'
                    ? (data.title || '').toString()
                    : (typeof data.value === 'string' ? data.value : normalizeInlineValue(input.value));

                if (nextValue !== '') {
                    if (updateType === 'title') {
                        text.textContent = nextValue;
                    } else {
                        text.innerHTML = formatInlineText(nextValue);
                        // Keep the matching scan caption current after an inline gloss edit.
                        root.querySelectorAll('[data-ll-dictionary-scan-meaning]').forEach((meaning) => {
                            if (meaning.dataset.senseIndex === String(data.sense_index) && meaning.dataset.language === data.language) {
                                meaning.textContent = nextValue;
                            }
                        });
                    }
                    input.value = nextValue;
                    input.dataset.committedValue = normalizeInlineValue(nextValue);
                    autoResizeTextarea(input);
                }

                updateSummary(root, data.summary);
                syncReviewState(root.querySelector('[data-ll-dictionary-review-state]'), data);
            };

            const submitEditor = (reason) => {
                if (savePromise) {
                    return savePromise;
                }

                const action = (editor.getAttribute('data-action') || '').toString();
                const entryId = parseInt(editor.getAttribute('data-entry-id') || '0', 10) || 0;
                const editorNonce = (editor.getAttribute('data-nonce') || '').toString();
                const value = normalizeInlineValue(input.value);
                const committedValue = normalizeInlineValue(input.dataset.committedValue || '');
                const emptyMessage = updateType === 'title'
                    ? entryTitleRequiredLabel
                    : entryDefinitionRequiredLabel;

                if (!action || !entryId || !editorNonce) {
                    setStatus(entryErrorLabel, 'error');
                    return Promise.resolve();
                }
                if (!value) {
                    input.value = committedValue;
                    closeEditor(true);
                    setStatus(emptyMessage, 'error');
                    return Promise.resolve();
                }
                if (value === committedValue) {
                    closeEditor(false);
                    setStatus('', '');
                    return Promise.resolve();
                }

                const params = {
                    action: action,
                    entry_id: entryId,
                    nonce: editorNonce,
                    update_type: updateType,
                    wordset_id: root.dataset.wordsetId || '0',
                    gloss_lang: root.dataset.glossLang || '',
                    ll_dictionary_scope: root.dataset.currentScope || 'all',
                };
                if (updateType === 'title') {
                    params.title = value;
                } else {
                    params.value = value;
                    params.sense_index = editor.getAttribute('data-sense-index') || '0';
                    params.language = editor.getAttribute('data-language') || '';
                }

                setSaving(true);
                setStatus(entrySavingLabel, 'saving');

                savePromise = postUpdateRequest(params, reason !== 'manual')
                    .then((payloadResponse) => {
                    if (!payloadResponse || payloadResponse.success !== true || !payloadResponse.data) {
                        throw userFacingError(readAjaxMessage(payloadResponse, entryErrorLabel));
                    }

                    if (!editor.isConnected) {
                        return;
                    }

                    syncEditor(payloadResponse.data);
                    closeEditor(false);
                    setStatus('', '');
                })
                    .catch((error) => {
                    if (!editor.isConnected) {
                        return;
                    }

                    const message = error && error.llToolsUserMessage
                        ? error.llToolsUserMessage
                        : entryErrorLabel;
                    setStatus(message, 'error');
                })
                    .finally(() => {
                    if (editor.isConnected) {
                        setSaving(false);
                    }
                    savePromise = null;
                });

                return savePromise;
            };

            trigger.addEventListener('click', (event) => {
                event.preventDefault();
                if (editor.classList.contains('is-saving') || editor.classList.contains('is-editing')) {
                    return;
                }
                openEditor();
            });

            editor.addEventListener('keydown', (event) => {
                if (event.target !== input) {
                    return;
                }

                if (event.key === 'Escape') {
                    event.preventDefault();
                    closeEditor(true);
                    setStatus('', '');
                    trigger.focus();
                    return;
                }

                if (event.key === 'Enter' && input.tagName !== 'TEXTAREA') {
                    event.preventDefault();
                    input.blur();
                    return;
                }

                if (event.key === 'Enter' && input.tagName === 'TEXTAREA' && (event.metaKey || event.ctrlKey)) {
                    event.preventDefault();
                    input.blur();
                }
            });

            input.addEventListener('input', () => {
                autoResizeTextarea(input);
            });

            editor.addEventListener('focusout', (event) => {
                if (!editor.classList.contains('is-editing') || editor.classList.contains('is-saving')) {
                    return;
                }

                const nextTarget = event.relatedTarget instanceof Node ? event.relatedTarget : null;
                if (nextTarget && editor.contains(nextTarget)) {
                    return;
                }

                window.setTimeout(() => {
                    if (!editor.isConnected || !editor.classList.contains('is-editing')) {
                        return;
                    }
                    if (editor.contains(document.activeElement)) {
                        return;
                    }

                    submitEditor('blur');
                }, 0);
            });
        });
    };

    const initReviewStates = (root) => {
        root.querySelectorAll('[data-ll-dictionary-review-state]').forEach((reviewState) => {
            if (reviewState.getAttribute('data-ll-dictionary-review-ready') === '1') {
                return;
            }
            reviewState.setAttribute('data-ll-dictionary-review-ready', '1');

            const markButton = reviewState.querySelector('[data-ll-dictionary-review-mark]');
            const clearButton = reviewState.querySelector('[data-ll-dictionary-review-clear]');
            const status = reviewState.querySelector('[data-ll-dictionary-review-status]');

            if (!markButton || !clearButton || !status) {
                return;
            }

            const setStatus = (message, type) => {
                const hasMessage = !!message;
                status.textContent = hasMessage ? String(message) : '';
                status.hidden = !hasMessage;
                status.classList.toggle('is-error', type === 'error');
                status.classList.toggle('is-saving', type === 'saving');
            };

            const setSaving = (saving) => {
                const isSaving = !!saving;
                reviewState.classList.toggle('is-saving', isSaving);
                markButton.disabled = isSaving;
                clearButton.disabled = isSaving;
            };

            const submitReviewState = (needsReview) => {
                const action = (reviewState.getAttribute('data-action') || '').toString();
                const entryId = parseInt(reviewState.getAttribute('data-entry-id') || '0', 10) || 0;
                const editorNonce = (reviewState.getAttribute('data-nonce') || '').toString();
                if (!action || !entryId || !editorNonce) {
                    setStatus(entryErrorLabel, 'error');
                    return;
                }

                setSaving(true);
                setStatus(entrySavingLabel, 'saving');

                postUpdateRequest({
                    action: action,
                    entry_id: entryId,
                    nonce: editorNonce,
                    update_type: 'review',
                    needs_review: needsReview ? '1' : '0',
                    wordset_id: root.dataset.wordsetId || '0',
                    gloss_lang: root.dataset.glossLang || '',
                    ll_dictionary_scope: root.dataset.currentScope || 'all',
                }, true)
                    .then((payloadResponse) => {
                    if (!payloadResponse || payloadResponse.success !== true || !payloadResponse.data) {
                        throw userFacingError(readAjaxMessage(payloadResponse, entryErrorLabel));
                    }

                    if (!reviewState.isConnected) {
                        return;
                    }

                    syncReviewState(reviewState, payloadResponse.data);
                    updateSummary(root, payloadResponse.data.summary);
                    setStatus('', '');
                })
                    .catch((error) => {
                    if (!reviewState.isConnected) {
                        return;
                    }

                    const message = error && error.llToolsUserMessage
                        ? error.llToolsUserMessage
                        : entryErrorLabel;
                    setStatus(message, 'error');
                })
                    .finally(() => {
                    if (reviewState.isConnected) {
                        setSaving(false);
                    }
                });
            };

            markButton.addEventListener('click', (event) => {
                event.preventDefault();
                submitReviewState(true);
            });

            clearButton.addEventListener('click', (event) => {
                event.preventDefault();
                submitReviewState(false);
            });
        });
    };

    const initInlineControls = (root) => {
        initInlineEditors(root);
        initReviewStates(root);
    };

    document.querySelectorAll('[data-ll-dictionary-root]').forEach((root) => {
        initInlineControls(root);

        const form = root.querySelector('[data-ll-dictionary-form]');
        const results = root.querySelector('[data-ll-dictionary-results]');
        const toolbar = root.querySelector('.ll-dictionary__toolbar');
        const searchInput = form ? form.querySelector('input[name="ll_dictionary_q"]') : null;
        let scopeInputs = form ? Array.from(form.querySelectorAll('input[name="ll_dictionary_scope[]"]')) : [];
        const letterInput = form ? form.querySelector('input[name="ll_dictionary_letter"]') : null;
        let toolbarPanel = root.querySelector('[data-ll-dictionary-toolbar-panel]');
        const toolbarDeferred = root.getAttribute('data-ll-dictionary-toolbar-deferred') === '1';
        const hasExplicitScope = root.getAttribute('data-ll-dictionary-has-explicit-scope') === '1';

        if (!form || !results || !toolbar || !searchInput || !letterInput) {
            return;
        }

        let debounceTimer = 0;
        let activeController = null;
        let activeRequestId = 0;
        let toolbarBootstrapPromise = null;
        let toolbarReady = !toolbarDeferred;
        const toolbarBootstrapMaxRetries = 3;
        const liveSearchMaxWarmingRetries = 2;
        const responseCache = new Map();
        const storageKey = `llDictionaryScopePrefs:${root.dataset.wordsetId || '0'}`;
        let scopePreferencesRestored = false;
        let filtersPinnedOpen = false;
        let detailActive = false;
        let detailController = null;
        let detailRequestId = 0;
        let failedResultsRequest = null;
        let browseSnapshot = null;
        const detailHtmlCache = new Map();
        const resultScrollTopOffset = 72;
        const resultScrollViewportPadding = 24;

        const escapeHtml = (value) => String(value || '').replace(/[&<>"']/g, (char) => {
            switch (char) {
            case '&':
                return '&amp;';
            case '<':
                return '&lt;';
            case '>':
                return '&gt;';
            case '"':
                return '&quot;';
            case '\'':
                return '&#39;';
            default:
                return char;
            }
        });

        const getNamedFields = (name) => Array.from(form.elements || [])
            .filter((field) => field && (field.name === name || field.name === `${name}[]`));

        const refreshScopeInputs = () => {
            scopeInputs = Array.from(form.querySelectorAll('input[name="ll_dictionary_scope[]"]'));
        };

        const escapeRegExp = (value) => String(value || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

        const splitFieldValues = (value, fields) => {
            const knownValues = Array.from(fields || [])
                .map((field) => String(field && field.value ? field.value : '').trim())
                .filter((fieldValue, index, values) => fieldValue !== '' && values.indexOf(fieldValue) === index);
            const resolved = [];
            const addValue = (fieldValue) => {
                fieldValue = String(fieldValue || '').trim();
                if (fieldValue !== '' && resolved.indexOf(fieldValue) === -1) {
                    resolved.push(fieldValue);
                }
            };

            String(value || '')
                .split(/[\s,|]+/)
                .map((part) => part.trim())
                .filter((part) => part !== '')
                .forEach((part) => {
                    if (part.indexOf('_') === -1 || !knownValues.length) {
                        addValue(part);
                        return;
                    }

                    let remaining = part;
                    knownValues.forEach((knownValue) => {
                        const pattern = new RegExp(`(?:^|_)${escapeRegExp(knownValue)}(?=_|$)`);
                        if (!pattern.test(part)) {
                            return;
                        }

                        addValue(knownValue);
                        remaining = remaining.replace(pattern, '_').replace(/^_+|_+$/g, '');
                    });

                    if (remaining !== '') {
                        addValue(remaining);
                    }
                });

            return resolved;
        };

        const getFieldValue = (name) => {
            const fields = getNamedFields(name);
            if (!fields.length) {
                return '';
            }

            const values = [];
            fields.forEach((field) => {
                if (!field) {
                    return;
                }
                if ((field.type === 'checkbox' || field.type === 'radio') && !field.checked) {
                    return;
                }
                if (field.tagName === 'SELECT' && field.multiple) {
                    Array.from(field.selectedOptions || []).forEach((option) => {
                        values.push(String(option.value || '').trim());
                    });
                    return;
                }
                if ('value' in field) {
                    values.push(String(field.value || '').trim());
                }
            });

            return values.filter((value, index) => value !== '' && values.indexOf(value) === index).join(',');
        };

        const setFieldValue = (name, value) => {
            const fields = getNamedFields(name);
            if (!fields.length) {
                return;
            }

            let values = splitFieldValues(value, fields);
            const allCheckboxValues = fields
                .filter((field) => field && field.type === 'checkbox')
                .map((field) => String(field.value || '').trim())
                .filter((fieldValue, index, fieldValues) => fieldValue !== '' && fieldValues.indexOf(fieldValue) === index);
            if ((name === 'll_dictionary_pos' || name === 'll_dictionary_source') && !values.length && allCheckboxValues.length) {
                values = allCheckboxValues;
            }
            fields.forEach((field) => {
                if (!field) {
                    return;
                }
                if (field.type === 'checkbox' || field.type === 'radio') {
                    field.checked = values.indexOf(String(field.value || '').trim()) !== -1;
                    return;
                }
                if (field.tagName === 'SELECT' && field.multiple) {
                    Array.from(field.options || []).forEach((option) => {
                        option.selected = values.indexOf(String(option.value || '').trim()) !== -1;
                    });
                    return;
                }
                if ('value' in field) {
                    field.value = value;
                }
            });
        };

        const getMultiSelectFilterQueryValue = (name) => {
            const fields = getNamedFields(name);
            const checkboxFields = fields.filter((field) => field && field.type === 'checkbox');
            if (!checkboxFields.length) {
                return getFieldValue(name);
            }

            const allValues = checkboxFields
                .map((field) => String(field.value || '').trim())
                .filter((value, index, values) => value !== '' && values.indexOf(value) === index);
            const selectedValues = checkboxFields
                .filter((field) => !!field.checked)
                .map((field) => String(field.value || '').trim())
                .filter((value, index, values) => value !== '' && values.indexOf(value) === index);

            if (!allValues.length || !selectedValues.length || selectedValues.length >= allValues.length) {
                return '';
            }

            return selectedValues.join(',');
        };

        const getAllScopeValues = () => scopeInputs
            .map((input) => String(input.value || '').trim())
            .filter((value, index, values) => value !== '' && values.indexOf(value) === index);

        const getSelectedScopeValues = () => {
            const selected = scopeInputs
                .filter((input) => !!input.checked)
                .map((input) => String(input.value || '').trim())
                .filter((value, index, values) => value !== '' && values.indexOf(value) === index);

            return selected.length ? selected : getAllScopeValues();
        };

        const getScopeQueryValue = () => {
            const allScopes = getAllScopeValues();
            const selectedScopes = getSelectedScopeValues();
            if (!allScopes.length || selectedScopes.length >= allScopes.length) {
                return 'all';
            }

            return selectedScopes.join(',');
        };

        const setScopeValuesFromQueryValue = (rawValue) => {
            const allScopes = getAllScopeValues();
            const raw = String(rawValue || '').trim();
            let selectedScopes = [];

            if (!raw || raw === 'all') {
                selectedScopes = allScopes;
            } else {
                selectedScopes = raw
                    .split(/[\s,|]+/)
                    .map((value) => value.trim())
                    .filter((value, index, values) => value !== '' && values.indexOf(value) === index);
            }

            if (!selectedScopes.length) {
                selectedScopes = allScopes;
            }

            scopeInputs.forEach((input) => {
                input.checked = selectedScopes.indexOf(String(input.value || '').trim()) !== -1;
            });
        };

        const getScopeQueryValueFromUrl = (url) => {
            if (!url || !url.searchParams) {
                return 'all';
            }

            const scalarValue = String(url.searchParams.get('ll_dictionary_scope') || '').trim();
            if (scalarValue) {
                return scalarValue;
            }

            const indexedValues = [];
            url.searchParams.forEach((value, key) => {
                if (key === 'll_dictionary_scope[]' || key.indexOf('ll_dictionary_scope[') === 0) {
                    indexedValues.push(String(value || '').trim());
                }
            });

            return indexedValues.length ? indexedValues.join(',') : 'all';
        };

        const updateFilterMenuSummary = (menu) => {
            if (!menu) {
                return;
            }

            const summary = menu.querySelector('[data-ll-dictionary-filter-summary]');
            const checkboxes = Array.from(menu.querySelectorAll('input[type="checkbox"]'));
            if (!summary || !checkboxes.length) {
                return;
            }

            const selected = checkboxes.filter((checkbox) => !!checkbox.checked);
            const allLabel = summary.getAttribute('data-summary-all') || '';
            const selectedTemplate = summary.getAttribute('data-summary-selected') || '%d selected';
            if (!selected.length || selected.length >= checkboxes.length) {
                summary.textContent = allLabel;
                return;
            }

            if (selected.length === 1) {
                const option = selected[0].closest('.ll-dictionary__filter-option');
                const label = option ? option.querySelector('.ll-dictionary__filter-option-label') : null;
                summary.textContent = label ? String(label.textContent || '').trim() : selected[0].value;
                return;
            }

            summary.textContent = selectedTemplate.replace('%d', String(selected.length));
        };

        const updateAllFilterMenuSummaries = () => {
            form.querySelectorAll('[data-ll-dictionary-filter-menu]').forEach(updateFilterMenuSummary);
        };

        const closeFilterMenusExcept = (activeMenu) => {
            form.querySelectorAll('[data-ll-dictionary-filter-menu][open]').forEach((menu) => {
                if (activeMenu && menu === activeMenu) {
                    return;
                }

                menu.removeAttribute('open');
            });
        };

        const updateCurrentScopeState = () => {
            root.dataset.currentScope = getScopeQueryValue();
        };

        const revealScopeOptions = () => {
            filtersPinnedOpen = true;
            toolbar.classList.add('is-scope-visible');
        };

        const persistScopePreferences = () => {
            updateCurrentScopeState();
            if (!window.localStorage) {
                return;
            }

            try {
                if (root.dataset.currentScope && root.dataset.currentScope !== 'all') {
                    window.localStorage.setItem(storageKey, root.dataset.currentScope);
                } else {
                    window.localStorage.removeItem(storageKey);
                }
            } catch (error) {
                // Ignore storage failures and keep the in-memory scope state.
            }
        };

        const restoreStoredScopePreferences = () => {
            updateCurrentScopeState();
            if (hasExplicitScope || !window.localStorage) {
                return false;
            }

            let storedValue = '';
            try {
                storedValue = String(window.localStorage.getItem(storageKey) || '').trim();
            } catch (error) {
                storedValue = '';
            }

            if (!storedValue || storedValue === 'all') {
                return false;
            }

            const currentScope = root.dataset.currentScope || 'all';
            setScopeValuesFromQueryValue(storedValue);
            updateCurrentScopeState();

            return (root.dataset.currentScope || 'all') !== currentScope;
        };

        const hasActiveQuery = () => {
            return [
                String(searchInput.value || '').trim(),
                String(letterInput.value || '').trim(),
                getMultiSelectFilterQueryValue('ll_dictionary_pos'),
                getMultiSelectFilterQueryValue('ll_dictionary_source'),
                getFieldValue('ll_dictionary_dialect'),
            ].some((value) => value !== '');
        };

        const hasNonSearchQuery = () => {
            return [
                String(letterInput.value || '').trim(),
                getMultiSelectFilterQueryValue('ll_dictionary_pos'),
                getMultiSelectFilterQueryValue('ll_dictionary_source'),
                getFieldValue('ll_dictionary_dialect'),
            ].some((value) => value !== '');
        };

        const setActiveState = (active) => {
            const shouldStayExpanded = active || filtersPinnedOpen || toolbar.classList.contains('is-scope-visible');
            toolbar.classList.toggle('is-expanded', shouldStayExpanded);
            toolbar.classList.toggle('is-collapsed', !shouldStayExpanded);
        };

        const buildToolbarBootstrapPayload = () => {
            const payload = new FormData();
            payload.set('action', 'll_tools_dictionary_toolbar_bootstrap');
            payload.set('nonce', nonce);
            payload.set('wordset_id', root.dataset.wordsetId || '0');
            payload.set('base_url', root.dataset.baseUrl || window.location.href);
            payload.set('ll_dictionary_scope', getScopeQueryValue());
            payload.set('ll_dictionary_letter', String(letterInput.value || '').trim());
            payload.set('ll_dictionary_pos', getMultiSelectFilterQueryValue('ll_dictionary_pos'));
            payload.set('ll_dictionary_source', getMultiSelectFilterQueryValue('ll_dictionary_source'));
            payload.set('ll_dictionary_dialect', getFieldValue('ll_dictionary_dialect'));
            return payload;
        };

        const setToolbarBootstrapState = (loading) => {
            toolbar.classList.toggle('is-toolbar-loading', !!loading);
            if (toolbarPanel) {
                if (loading) {
                    toolbarPanel.setAttribute('aria-busy', 'true');
                } else {
                    toolbarPanel.removeAttribute('aria-busy');
                }
            }
        };

        const focusWithoutScroll = (element) => {
            if (!element || typeof element.focus !== 'function') {
                return;
            }
            if (!element.matches('button, [href], input, select, textarea, [tabindex]')) {
                element.setAttribute('tabindex', '-1');
            }
            try {
                element.focus({ preventScroll: true });
            } catch (error) {
                element.focus();
            }
        };

        const requestToolbarBootstrap = (attempt) => {
            return fetchJsonWithDeadline(ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: buildToolbarBootstrapPayload(),
            })
                .then(({ response, payload }) => {
                    const retryData = payload && !payload.success && payload.data
                        ? payload.data
                        : null;
                    const isRetryable = !!(
                        retryData
                        && (retryData.code === 'cache_warming' || retryData.retryable)
                    );
                    if (isRetryable) {
                        if (attempt >= toolbarBootstrapMaxRetries) {
                            throw new Error(String(retryData.code || 'request_retryable'));
                        }

                        const retryAfterSeconds = Number(retryData.retry_after);
                        const retryDelayMs = Math.max(
                            250,
                            Math.min(5000, Number.isFinite(retryAfterSeconds) ? retryAfterSeconds * 1000 : 1000)
                        );
                        return new Promise((resolve) => {
                            window.setTimeout(resolve, retryDelayMs);
                        }).then(() => requestToolbarBootstrap(attempt + 1));
                    }

                    if (!response.ok) {
                        throw new Error('request_failed');
                    }

                    return payload;
                });
        };

        const ensureToolbarBootstrap = () => {
            if (!toolbarDeferred || toolbarReady || !toolbarPanel) {
                return Promise.resolve(toolbarReady);
            }

            if (toolbarBootstrapPromise) {
                return toolbarBootstrapPromise;
            }

            setToolbarBootstrapState(true);
            toolbarBootstrapPromise = requestToolbarBootstrap(0)
                .then((payload) => {
                    if (!payload || !payload.success || !payload.data) {
                        throw new Error('invalid_payload');
                    }

                    toolbarPanel.outerHTML = typeof payload.data.html === 'string' ? payload.data.html : '';
                    toolbarPanel = root.querySelector('[data-ll-dictionary-toolbar-panel]');
                    refreshScopeInputs();
                    restoreStoredScopePreferences();
                    updateAllFilterMenuSummaries();
                    toolbarReady = true;
                    root.setAttribute('data-ll-dictionary-toolbar-deferred', '0');
                    toolbar.classList.remove('is-toolbar-loading');
                    return true;
                })
                .catch((error) => {
                    toolbar.classList.remove('is-toolbar-loading');
                    if (toolbarPanel) {
                        toolbarPanel.removeAttribute('aria-busy');
                        toolbarPanel.setAttribute('aria-label', readErrorLabel);
                        toolbarPanel.innerHTML = [
                            '<div class="ll-dictionary__read-error" role="alert">',
                            '<p>', escapeHtml(readErrorLabel), '</p>',
                            '<button type="button" class="ll-dictionary__retry" data-ll-dictionary-toolbar-retry>',
                            escapeHtml(retryLabel),
                            '</button>',
                            '</div>',
                        ].join('');
                    }
                    throw error;
                })
                .finally(() => {
                    setToolbarBootstrapState(false);
                    toolbarBootstrapPromise = null;
                });

            return toolbarBootstrapPromise;
        };

        const cancelActiveRequest = () => {
            window.clearTimeout(debounceTimer);
            if (activeController) {
                activeController.abort();
                activeController = null;
            }

            activeRequestId += 1;
            results.removeAttribute('aria-busy');
        };

        const updateHistoryUrl = (url, method) => {
            if (!url || !window.history || typeof window.history[method] !== 'function') {
                return;
            }

            try {
                window.history[method](null, '', String(url));
            } catch (error) {
                // Cross-origin or opaque test-page URLs should not break the enhanced dictionary UI.
            }
        };

        const setDetailMode = (active) => {
            detailActive = !!active;
            root.classList.toggle('is-detail-active', detailActive);
            toolbar.hidden = detailActive;
        };

        const cancelActiveDetailRequest = () => {
            if (detailController) {
                detailController.abort();
                detailController = null;
            }

            detailRequestId += 1;
            results.removeAttribute('aria-busy');
        };

        const resetDetailState = () => {
            cancelActiveDetailRequest();
            setDetailMode(false);
            browseSnapshot = null;
            detailHtmlCache.clear();
        };

        // History snapshots are already rendered for the current reader.
        // Re-parsing their HTML creates new nodes, losing WeakMap identity.
        const snapshotHtml = () => {
            if (!window.LLZazaki?.isBedirxan()) {
                return results.innerHTML;
            }
            window.LLZazaki.project(results);
            const copy = results.cloneNode(true);
            copy.querySelectorAll('[data-ll-zza]').forEach(node => node.removeAttribute('data-ll-zza'));
            return copy.innerHTML;
        };

        const ensureBrowseSnapshot = () => {
            if (browseSnapshot && detailActive) {
                return;
            }

            browseSnapshot = {
                html: snapshotHtml(),
                url: window.location.href,
                scrollY: Math.max(0, window.scrollY || window.pageYOffset || 0),
                toolbarClassName: toolbar.className,
            };
            detailHtmlCache.clear();
        };

        const cacheCurrentDetailHtml = () => {
            if (!detailActive) {
                return;
            }

            try {
                const url = new URL(window.location.href);
                if (url.searchParams.has('ll_dictionary_entry')) {
                    detailHtmlCache.set(String(window.location.href), snapshotHtml());
                }
            } catch (error) {
                // Ignore malformed or opaque test-page URLs.
            }
        };

        const restoreBrowseSnapshot = (updateUrl, urlOverride) => {
            if (!browseSnapshot) {
                return false;
            }

            cancelActiveDetailRequest();
            results.innerHTML = browseSnapshot.html;
            results.removeAttribute('aria-busy');
            initInlineControls(root);
            toolbar.className = browseSnapshot.toolbarClassName || toolbar.className;
            setDetailMode(false);

            if (updateUrl) {
                updateHistoryUrl(urlOverride || browseSnapshot.url, 'replaceState');
            }

            const targetScrollY = Number(browseSnapshot.scrollY || 0);
            if (Number.isFinite(targetScrollY) && typeof window.scrollTo === 'function') {
                window.requestAnimationFrame(() => {
                    window.scrollTo({
                        top: targetScrollY,
                        behavior: 'auto',
                    });
                });
            }

            return true;
        };

        const getScrollBehavior = () => {
            const prefersReducedMotion = typeof window.matchMedia === 'function'
                && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            return prefersReducedMotion ? 'auto' : 'smooth';
        };

        const scrollElementTopIntoView = (element, options = {}) => {
            if (!element || typeof element.getBoundingClientRect !== 'function' || typeof window.scrollTo !== 'function') {
                return;
            }

            const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0;
            const rect = element.getBoundingClientRect();
            if (!viewportHeight || !rect || typeof rect.top !== 'number') {
                return;
            }

            const force = Boolean(options.force);
            const topIsVisible = rect.top >= resultScrollTopOffset
                && rect.top <= Math.max(resultScrollTopOffset, viewportHeight - resultScrollViewportPadding);
            if (!force && topIsVisible) {
                return;
            }

            const currentScrollTop = Math.max(0, window.scrollY || window.pageYOffset || 0);
            const targetTop = Math.max(0, currentScrollTop + rect.top - resultScrollTopOffset);
            if (Math.abs(targetTop - currentScrollTop) < (force ? 2 : 8)) {
                return;
            }

            window.scrollTo({
                top: targetTop,
                behavior: getScrollBehavior(),
            });
        };

        const queueElementScroll = (getElement, options = {}) => {
            const callback = () => {
                scrollElementTopIntoView(getElement(), options);
            };

            if (typeof window.requestAnimationFrame === 'function') {
                window.requestAnimationFrame(callback);
                return;
            }

            window.setTimeout(callback, 0);
        };

        const scrollFirstResultIntoViewIfNeeded = () => {
            queueElementScroll(() => results.querySelector('.ll-dictionary__card, .ll-dictionary__entry, [data-ll-dictionary-entry]'));
        };

        const scrollLoadingResultIntoViewIfNeeded = () => {
            queueElementScroll(() => results.querySelector('.ll-dictionary__loading-card, .ll-dictionary__loading') || results);
        };

        const scrollDetailIntoView = (options = {}) => {
            queueElementScroll(() => results.querySelector('[data-ll-dictionary-detail], .ll-dictionary__detail') || results.firstElementChild, {
                force: Boolean(options.force),
            });
        };

        const renderResponsePayload = (payload) => {
            if (!payload || !payload.success || !payload.data) {
                throw new Error('invalid_payload');
            }

            resetDetailState();
            results.innerHTML = typeof payload.data.html === 'string' ? payload.data.html : '';
            initInlineControls(root);
            setActiveState(Boolean(payload.data.has_active_query));

            updateHistoryUrl(payload.data.url, 'replaceState');

            if (payload.data.has_active_query) {
                scrollFirstResultIntoViewIfNeeded();
            }
        };

        const buildLoadingMarkup = (label) => {
            label = typeof label === 'string' && label ? label : loadingLabel;
            const markup = [
                '<div class="ll-dictionary__loading" role="status" aria-live="polite" aria-label="',
                escapeHtml(label),
                '">',
                '<span class="screen-reader-text">',
                escapeHtml(label),
                '</span>',
                '<div class="ll-dictionary__loading-meta" aria-hidden="true"></div>',
            ];

            for (let index = 0; index < loadingCards; index += 1) {
                const titleClass = index % 3 === 1
                    ? ' ll-dictionary__loading-line--title-short'
                    : (index % 3 === 2 ? ' ll-dictionary__loading-line--title-medium' : '');
                const lineClass = index % 2 === 0
                    ? ' ll-dictionary__loading-line--body-short'
                    : '';
                const pillClass = index % 2 === 0
                    ? ' ll-dictionary__loading-pill--wide'
                    : '';

                markup.push(
                    '<article class="ll-dictionary__loading-card" aria-hidden="true">',
                    '<div class="ll-dictionary__loading-head">',
                    '<div class="ll-dictionary__loading-stack">',
                    '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--title', titleClass, '"></span>',
                    '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--body', lineClass, '"></span>',
                    '</div>',
                    '<div class="ll-dictionary__loading-pills">',
                    '<span class="ll-dictionary__loading-pill', pillClass, '"></span>',
                    '<span class="ll-dictionary__loading-pill"></span>',
                    '</div>',
                    '</div>',
                    '<div class="ll-dictionary__loading-stack">',
                    '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--body"></span>',
                    '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--body ll-dictionary__loading-line--body-short"></span>',
                    '</div>',
                    '</article>'
                );
            }

            markup.push('</div>');
            return markup.join('');
        };

        const buildReadErrorMarkup = () => [
            '<div class="ll-dictionary__read-error" role="alert">',
            '<p>', escapeHtml(readErrorLabel), '</p>',
            '<button type="button" class="ll-dictionary__retry" data-ll-dictionary-results-retry>',
            escapeHtml(retryLabel),
            '</button>',
            '</div>',
        ].join('');

        const getDetailPreviewFromLink = (link) => {
            const preview = {
                title: '',
                chips: [],
            };
            if (!link) {
                return preview;
            }

            const card = link.closest('.ll-dictionary__card, .ll-dictionary__entry, [data-ll-dictionary-entry], [data-ll-dictionary-detail]');
            const directTitle = link.closest('.ll-dictionary__title, .ll-dictionary__detail-title');
            const titleNode = directTitle || (card ? card.querySelector('.ll-dictionary__title, .ll-dictionary__detail-title, [data-ll-dictionary-entry-title]') : null);
            if (titleNode) {
                preview.title = String(titleNode.textContent || '').trim();
            }

            if (card) {
                preview.chips = Array.from(card.querySelectorAll('.ll-dictionary__detail-chip'))
                    .map((chip) => String(chip.textContent || '').trim())
                    .filter((chip) => chip !== '');
            }

            return preview;
        };

        const buildDetailLoadingMarkup = (label, preview = {}) => {
            label = typeof label === 'string' && label ? label : detailLoadingLabel;
            const title = typeof preview.title === 'string' ? preview.title.trim() : '';
            const chips = Array.isArray(preview.chips) ? preview.chips : [];
            const chipMarkup = chips
                .map((chip) => String(chip || '').trim())
                .filter((chip) => chip !== '')
                .map((chip) => '<span class="ll-dictionary__detail-chip">' + escapeHtml(chip) + '</span>')
                .join('');

            return [
                '<article class="ll-dictionary__detail ll-dictionary__detail--loading" data-ll-dictionary-detail data-ll-dictionary-loading-detail role="status" aria-live="polite" aria-label="',
                escapeHtml(label),
                '">',
                '<header class="ll-dictionary__detail-header">',
                '<div class="ll-dictionary__detail-heading-wrap">',
                title !== ''
                    ? '<h3 class="ll-dictionary__detail-title">' + escapeHtml(title) + '</h3>'
                    : '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--title" aria-hidden="true"></span>',
                '<div class="ll-dictionary__loading-stack" aria-hidden="true">',
                '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--body"></span>',
                '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--body ll-dictionary__loading-line--body-short"></span>',
                '</div>',
                '</div>',
                '<div class="ll-dictionary__detail-side"',
                chipMarkup === '' ? ' aria-hidden="true">' : '>',
                chipMarkup !== ''
                    ? '<span class="ll-dictionary__detail-chips">' + chipMarkup + '</span>'
                    : '<span class="ll-dictionary__loading-pill ll-dictionary__loading-pill--wide"></span><span class="ll-dictionary__loading-pill"></span>',
                '</div>',
                '</header>',
                '<section class="ll-dictionary__detail-section" aria-hidden="true">',
                '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--title ll-dictionary__loading-line--title-medium"></span>',
                '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--body"></span>',
                '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--body ll-dictionary__loading-line--body-short"></span>',
                '</section>',
                '<section class="ll-dictionary__detail-section" aria-hidden="true">',
                '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--title ll-dictionary__loading-line--title-short"></span>',
                '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--body"></span>',
                '<span class="ll-dictionary__loading-line ll-dictionary__loading-line--body"></span>',
                '</section>',
                '</article>',
            ].join('');
        };

        const showLoadingState = () => {
            resetDetailState();
            cancelActiveRequest();
            failedResultsRequest = null;
            results.innerHTML = buildLoadingMarkup();
            results.setAttribute('aria-busy', 'true');
            setActiveState(true);
        };

        const clearResults = () => {
            resetDetailState();
            cancelActiveRequest();
            results.innerHTML = '';
            setActiveState(false);

            const baseUrl = root.dataset.baseUrl || window.location.href;
            updateHistoryUrl(baseUrl, 'replaceState');
        };

        const canRunQuery = () => {
            const search = String(searchInput.value || '').trim();
            if (search !== '' && search.length < minChars && !hasNonSearchQuery()) {
                return false;
            }

            return !(search === '' && !hasActiveQuery());
        };

        scopePreferencesRestored = restoreStoredScopePreferences();

        const buildRequestCacheKey = (page) => JSON.stringify({
            wordsetId: root.dataset.wordsetId || '0',
            perPage: root.dataset.perPage || '20',
            senseLimit: root.dataset.senseLimit || '3',
            linkedWordLimit: root.dataset.linkedWordLimit || '4',
            glossLang: root.dataset.glossLang || '',
            query: String(searchInput.value || '').trim(),
            scope: getScopeQueryValue(),
            letter: String(letterInput.value || '').trim(),
            pos: getMultiSelectFilterQueryValue('ll_dictionary_pos'),
            source: getMultiSelectFilterQueryValue('ll_dictionary_source'),
            dialect: getFieldValue('ll_dictionary_dialect'),
            page: String(Math.max(1, page || 1)),
        });

        const storeCachedResponse = (key, payload) => {
            if (!cacheSize || !key) {
                return;
            }

            if (responseCache.has(key)) {
                responseCache.delete(key);
            }
            responseCache.set(key, payload);

            while (responseCache.size > cacheSize) {
                const oldestKey = responseCache.keys().next().value;
                if (!oldestKey) {
                    break;
                }
                responseCache.delete(oldestKey);
            }
        };

        const buildPayload = (page) => {
            const payload = new FormData();
            payload.set('action', 'll_tools_dictionary_live_search');
            payload.set('nonce', nonce);
            payload.set('wordset_id', root.dataset.wordsetId || '0');
            payload.set('per_page', root.dataset.perPage || '20');
            payload.set('sense_limit', root.dataset.senseLimit || '3');
            payload.set('linked_word_limit', root.dataset.linkedWordLimit || '4');
            payload.set('gloss_lang', root.dataset.glossLang || '');
            payload.set('base_url', root.dataset.baseUrl || window.location.href);
            payload.set('ll_dictionary_q', String(searchInput.value || '').trim());
            payload.set('ll_dictionary_scope', getScopeQueryValue());
            payload.set('ll_dictionary_letter', String(letterInput.value || '').trim());
            payload.set('ll_dictionary_page', String(Math.max(1, page || 1)));
            payload.set('ll_dictionary_pos', getMultiSelectFilterQueryValue('ll_dictionary_pos'));
            payload.set('ll_dictionary_source', getMultiSelectFilterQueryValue('ll_dictionary_source'));
            payload.set('ll_dictionary_dialect', getFieldValue('ll_dictionary_dialect'));

            return payload;
        };

        const requestLiveSearchPayload = (page, signal, attempt = 0) => {
            return fetchJsonWithDeadline(ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: buildPayload(page),
                signal,
            })
                .then(({ response, payload }) => {
                    const retryData = payload && !payload.success && payload.data
                        ? payload.data
                        : null;
                    const isRetryable = !!(
                        retryData
                        && (retryData.code === 'cache_warming' || retryData.retryable)
                    );
                    if (isRetryable && attempt < liveSearchMaxWarmingRetries) {
                        const retryAfterSeconds = Number(retryData.retry_after);
                        const retryDelayMs = Math.max(
                            250,
                            Math.min(5000, Number.isFinite(retryAfterSeconds) ? retryAfterSeconds * 1000 : 1000)
                        );
                        return new Promise((resolve, reject) => {
                            window.setTimeout(() => {
                                if (signal && signal.aborted) {
                                    const abortError = new Error('request_aborted');
                                    abortError.name = 'AbortError';
                                    reject(abortError);
                                    return;
                                }
                                resolve();
                            }, retryDelayMs);
                        }).then(() => requestLiveSearchPayload(page, signal, attempt + 1));
                    }

                    if (!response.ok || isRetryable) {
                        throw new Error(isRetryable ? String(retryData.code || 'request_retryable') : 'request_failed');
                    }

                    return payload;
                });
        };

        const buildDetailPayload = (link, entryId) => {
            let url = null;
            try {
                url = new URL(link.href, window.location.href);
            } catch (error) {
                url = null;
            }

            const requestPage = url && url.searchParams.has('ll_dictionary_page')
                ? Number(url.searchParams.get('ll_dictionary_page') || '1')
                : getCurrentPageFromLocation();
            const payload = buildPayload(requestPage);
            payload.set('action', 'll_tools_dictionary_entry_detail');
            payload.set('entry_id', String(entryId || ''));
            payload.set('ll_dictionary_entry', String(entryId || ''));

            if (url) {
                [
                    'll_dictionary_q',
                    'll_dictionary_scope',
                    'll_dictionary_letter',
                    'll_dictionary_page',
                    'll_dictionary_pos',
                    'll_dictionary_source',
                    'll_dictionary_dialect',
                ].forEach((key) => {
                    if (url.searchParams.has(key)) {
                        payload.set(key, url.searchParams.get(key) || '');
                    }
                });
            }

            return payload;
        };

        const getEntryIdFromDetailLink = (link) => {
            const dataEntryId = Number(link.dataset.entryId || '0');
            if (dataEntryId > 0) {
                return dataEntryId;
            }

            try {
                const url = new URL(link.href, window.location.href);
                return Number(url.searchParams.get('ll_dictionary_entry') || '0');
            } catch (error) {
                return 0;
            }
        };

        const isPlainLinkClick = (event, link) => {
            if (!link || !link.href || link.getAttribute('href') === '#') {
                return false;
            }
            if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return false;
            }
            const target = String(link.getAttribute('target') || '').trim().toLowerCase();
            return target === '' || target === '_self';
        };

        const requestEntryDetail = (link) => {
            const entryId = getEntryIdFromDetailLink(link);
            if (entryId <= 0) {
                return false;
            }

            ensureBrowseSnapshot();
            cacheCurrentDetailHtml();
            cancelActiveRequest();
            cancelActiveDetailRequest();

            const requestId = ++detailRequestId;
            detailController = new AbortController();
            results.innerHTML = buildDetailLoadingMarkup(detailLoadingLabel, getDetailPreviewFromLink(link));
            results.setAttribute('aria-busy', 'true');
            setDetailMode(true);
            scrollDetailIntoView({ force: true });

            fetchJsonWithDeadline(ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: buildDetailPayload(link, entryId),
                signal: detailController.signal,
            })
                .then(({ response, payload }) => {
                    if (!response.ok) {
                        throw new Error('request_failed');
                    }
                    if (requestId !== detailRequestId || !payload || !payload.success || !payload.data) {
                        throw new Error('invalid_payload');
                    }

                    const detailHtml = typeof payload.data.html === 'string' ? payload.data.html : '';
                    const detailUrl = payload.data.url ? String(payload.data.url) : link.href;
                    results.innerHTML = detailHtml;
                    results.removeAttribute('aria-busy');
                    initInlineControls(root);
                    setDetailMode(true);
                    detailHtmlCache.set(detailUrl, detailHtml);
                    updateHistoryUrl(detailUrl, 'pushState');
                    scrollDetailIntoView();
                })
                .catch((error) => {
                    if (error && error.name === 'AbortError') {
                        return;
                    }

                    window.location.href = link.href;
                })
                .finally(() => {
                    if (requestId === detailRequestId) {
                        detailController = null;
                        results.removeAttribute('aria-busy');
                    }
                });

            return true;
        };

        const requestResults = (page, fallbackToFullSubmit) => {
            const requestPage = Math.max(1, page || 1);
            const cacheKey = buildRequestCacheKey(requestPage);
            if (cacheSize > 0 && responseCache.has(cacheKey)) {
                failedResultsRequest = null;
                renderResponsePayload(responseCache.get(cacheKey));
                results.removeAttribute('aria-busy');
                return;
            }

            if (activeController) {
                activeController.abort();
            }

            const requestId = ++activeRequestId;
            activeController = new AbortController();
            results.setAttribute('aria-busy', 'true');

            requestLiveSearchPayload(requestPage, activeController.signal)
                .then((payload) => {
                    if (requestId !== activeRequestId) {
                        throw new Error('invalid_payload');
                    }

                    storeCachedResponse(cacheKey, payload);
                    failedResultsRequest = null;
                    renderResponsePayload(payload);
                })
                .catch((error) => {
                    if (error && error.name === 'AbortError') {
                        return;
                    }

                    if (requestId !== activeRequestId) {
                        return;
                    }

                    failedResultsRequest = {
                        page: requestPage,
                        cacheKey,
                    };
                    results.innerHTML = buildReadErrorMarkup();
                    results.removeAttribute('aria-busy');
                })
                .finally(() => {
                    if (requestId === activeRequestId) {
                        activeController = null;
                        results.removeAttribute('aria-busy');
                    }
                });
        };

        const triggerLiveSearch = (page) => {
            if (!canRunQuery()) {
                clearResults();
                return;
            }

            if (!results.hasAttribute('aria-busy')) {
                showLoadingState();
            }

            requestResults(page || 1, false);
        };

        const scheduleLiveSearch = () => {
            window.clearTimeout(debounceTimer);
            debounceTimer = window.setTimeout(() => {
                triggerLiveSearch(1);
            }, debounceMs);
        };

        const getCurrentPageFromLocation = () => {
            try {
                return Number(new URL(window.location.href).searchParams.get('ll_dictionary_page') || '1');
            } catch (error) {
                return 1;
            }
        };

        const primeToolbarBootstrap = () => {
            ensureToolbarBootstrap().catch(() => {});
        };

        const activateToolbar = () => {
            revealScopeOptions();
            setActiveState(true);
            primeToolbarBootstrap();
        };

        toolbar.addEventListener('focusin', (event) => {
            if (!event.target.closest('[data-ll-dictionary-toolbar-retry]')) {
                activateToolbar();
            }
        });
        toolbar.addEventListener('pointerdown', (event) => {
            if (!event.target.closest('[data-ll-dictionary-toolbar-retry]')) {
                activateToolbar();
            }
        }, { passive: true });
        searchInput.addEventListener('focus', () => {
            activateToolbar();
        }, { passive: true });
        searchInput.addEventListener('pointerdown', () => {
            activateToolbar();
        }, { passive: true });
        scopeInputs.forEach((scopeInput) => {
            scopeInput.addEventListener('focus', primeToolbarBootstrap, { passive: true });
            scopeInput.addEventListener('pointerdown', primeToolbarBootstrap, { passive: true });
        });

        searchInput.addEventListener('input', () => {
            revealScopeOptions();
            primeToolbarBootstrap();
            if (String(searchInput.value || '').trim() !== '') {
                letterInput.value = '';
            }

            if (!canRunQuery()) {
                clearResults();
                return;
            }

            showLoadingState();
            scrollLoadingResultIntoViewIfNeeded();
            scheduleLiveSearch();
        });

        form.addEventListener('change', (event) => {
            const target = event.target;
            const name = target && target.name ? String(target.name) : '';
            if (['ll_dictionary_scope[]', 'll_dictionary_pos', 'll_dictionary_pos[]', 'll_dictionary_source', 'll_dictionary_source[]', 'll_dictionary_dialect'].indexOf(name) === -1) {
                return;
            }

            updateFilterMenuSummary(target.closest('[data-ll-dictionary-filter-menu]'));
            revealScopeOptions();
            if (name === 'll_dictionary_scope[]') {
                persistScopePreferences();
            } else {
                updateCurrentScopeState();
            }

            if (!canRunQuery()) {
                clearResults();
                return;
            }

            showLoadingState();
            scrollLoadingResultIntoViewIfNeeded();
            triggerLiveSearch(1);
        });

        form.addEventListener('submit', (event) => {
            primeToolbarBootstrap();
            if (!hasActiveQuery()) {
                return;
            }

            event.preventDefault();
            revealScopeOptions();
            showLoadingState();
            scrollLoadingResultIntoViewIfNeeded();
            requestResults(1, true);
        });

        document.addEventListener('pointerdown', (event) => {
            const target = event.target;
            if (!target || !form.contains(target)) {
                closeFilterMenusExcept(null);
                return;
            }

            const activeMenu = target.closest('[data-ll-dictionary-filter-menu]');
            closeFilterMenusExcept(activeMenu);
        }, { passive: true });

        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') {
                return;
            }

            const openMenu = form.querySelector('[data-ll-dictionary-filter-menu][open]');
            if (!openMenu) {
                return;
            }

            closeFilterMenusExcept(null);
            const summary = openMenu.querySelector('summary');
            if (summary && typeof summary.focus === 'function') {
                summary.focus();
            }
        });

        root.addEventListener('click', (event) => {
            const toolbarRetry = event.target.closest('[data-ll-dictionary-toolbar-retry]');
            if (toolbarRetry && root.contains(toolbarRetry)) {
                event.preventDefault();
                Promise.resolve(toolbarBootstrapPromise)
                    .catch(() => {})
                    .then(() => ensureToolbarBootstrap())
                    .then(() => {
                        if (toolbarPanel) {
                            focusWithoutScroll(
                                toolbarPanel.querySelector('[data-ll-dictionary-filter-menu] summary') || toolbarPanel
                            );
                        }
                    })
                    .catch(() => {
                        if (toolbarPanel) {
                            focusWithoutScroll(toolbarPanel.querySelector('[data-ll-dictionary-toolbar-retry]'));
                        }
                    });
                return;
            }

            const resultsRetry = event.target.closest('[data-ll-dictionary-results-retry]');
            if (resultsRetry && root.contains(resultsRetry)) {
                event.preventDefault();
                const failedRequest = failedResultsRequest;
                if (!failedRequest || failedRequest.cacheKey !== buildRequestCacheKey(failedRequest.page)) {
                    triggerLiveSearch(1);
                    focusWithoutScroll(results);
                    return;
                }
                showLoadingState();
                focusWithoutScroll(results);
                requestResults(failedRequest.page, false);
                return;
            }

            const textToggle = event.target.closest('[data-ll-dictionary-toggle]');
            if (textToggle) {
                const textBlock = textToggle.closest('[data-ll-dictionary-text-block]');
                if (!textBlock) {
                    return;
                }

                event.preventDefault();
                const willExpand = textBlock.classList.contains('is-collapsed');
                textBlock.classList.toggle('is-collapsed', !willExpand);
                textToggle.setAttribute('aria-expanded', willExpand ? 'true' : 'false');
                textToggle.textContent = willExpand
                    ? (textToggle.getAttribute('data-collapse-label') || 'Show less')
                    : (textToggle.getAttribute('data-expand-label') || 'Show more');
                return;
            }

            const backLink = event.target.closest('[data-ll-dictionary-back]');
            if (backLink && root.contains(backLink) && isPlainLinkClick(event, backLink) && browseSnapshot) {
                event.preventDefault();
                restoreBrowseSnapshot(true, backLink.href);
                return;
            }

            const detailLink = event.target.closest('[data-ll-dictionary-detail-link]');
            if (detailLink && root.contains(detailLink) && isPlainLinkClick(event, detailLink)) {
                event.preventDefault();
                if (!requestEntryDetail(detailLink)) {
                    window.location.href = detailLink.href;
                }
                return;
            }

            const link = event.target.closest('.ll-dictionary__pagination a, .ll-dictionary__letters a');
            if (!link || !link.href || link.getAttribute('href') === '#') {
                return;
            }
            const isLetterBrowseLink = !!link.closest('.ll-dictionary__letters');

            let url;
            try {
                url = new URL(link.href, window.location.href);
            } catch (error) {
                return;
            }

            if (!url.searchParams.has('ll_dictionary_page') && !url.searchParams.has('ll_dictionary_letter')) {
                return;
            }

            event.preventDefault();

            searchInput.value = url.searchParams.get('ll_dictionary_q') || '';
            letterInput.value = url.searchParams.get('ll_dictionary_letter') || '';
            if (!isLetterBrowseLink) {
                setScopeValuesFromQueryValue(getScopeQueryValueFromUrl(url));
                persistScopePreferences();
                setFieldValue('ll_dictionary_pos', url.searchParams.get('ll_dictionary_pos') || '');
                setFieldValue('ll_dictionary_source', url.searchParams.get('ll_dictionary_source') || '');
                setFieldValue('ll_dictionary_dialect', url.searchParams.get('ll_dictionary_dialect') || '');
            }
            updateAllFilterMenuSummaries();

            showLoadingState();
            scrollLoadingResultIntoViewIfNeeded();
            requestResults(Number(url.searchParams.get('ll_dictionary_page') || '1'), false);
        });

        window.addEventListener('popstate', () => {
            if (!browseSnapshot && !detailActive) {
                return;
            }

            let currentUrl = null;
            try {
                currentUrl = new URL(window.location.href);
            } catch (error) {
                currentUrl = null;
            }

            if (currentUrl && currentUrl.searchParams.has('ll_dictionary_entry')) {
                const cachedDetailHtml = detailHtmlCache.get(String(window.location.href));
                if (cachedDetailHtml) {
                    cancelActiveDetailRequest();
                    results.innerHTML = cachedDetailHtml;
                    results.removeAttribute('aria-busy');
                    initInlineControls(root);
                    setDetailMode(true);
                    scrollDetailIntoView();
                }
                return;
            }

            if (detailActive) {
                restoreBrowseSnapshot(false);
            }
        });

        if (scopePreferencesRestored && hasActiveQuery()) {
            showLoadingState();
            requestResults(getCurrentPageFromLocation(), false);
        } else {
            updateCurrentScopeState();
        }

        updateAllFilterMenuSummaries();
        if (hasActiveQuery() || hasExplicitScope) {
            revealScopeOptions();
        }
    });
}());
