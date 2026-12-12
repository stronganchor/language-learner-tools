(function () {
    'use strict';

    var config = window.llWordsetOfflineExportData || {};
    var root = document.querySelector('[data-ll-wordset-offline-export]');
    if (!root || !window.fetch || !window.FormData || !config.ajaxUrl) {
        return;
    }

    var form = root.querySelector('[data-ll-wordset-offline-export-form]');
    var submitButton = root.querySelector('[data-ll-wordset-offline-export-submit]');
    var jobPanel = root.querySelector('[data-ll-wordset-offline-export-job]');
    var jobPhase = root.querySelector('[data-ll-wordset-offline-export-phase]');
    var jobStatus = root.querySelector('[data-ll-wordset-offline-export-status]');
    var jobProgress = root.querySelector('[data-ll-wordset-offline-export-progress]');
    var jobError = root.querySelector('[data-ll-wordset-offline-export-error]');
    var resumeButton = root.querySelector('[data-ll-wordset-offline-export-resume]');
    var downloadLink = root.querySelector('[data-ll-wordset-offline-export-download]');
    var strings = config.strings || {};
    var stepRequestTimeoutMs = Math.max(100, Math.min(120000, Number(config.stepRequestTimeoutMs) || 20000));
    var activeToken = '';
    var running = false;
    var activeJobTerminal = true;
    var requestGeneration = 0;
    var pendingStart = null;
    var formUnavailable = !!(submitButton && submitButton.disabled);

    if (!form || !submitButton || !jobPanel || !jobPhase || !jobStatus || !jobProgress || !jobError || !resumeButton || !downloadLink) {
        return;
    }

    function setSubmitState() {
        submitButton.disabled = formUnavailable || running || !activeJobTerminal;
        submitButton.setAttribute('aria-busy', running ? 'true' : 'false');
    }

    submitButton.addEventListener('ll-export-availability', function (event) {
        formUnavailable = !event.detail;
        setSubmitState();
    });

    function rememberJobToken(token) {
        token = String(token || '').trim();
        if (!token) {
            return;
        }
        activeToken = token;
        if (!window.history || !window.history.replaceState) {
            return;
        }

        try {
            var url = new URL(window.location.href);
            url.searchParams.set('ll_offline_job', token);
            window.history.replaceState({}, '', url.toString());
        } catch (error) {
            // The persisted server job remains resumable even when this URL cannot be rewritten.
        }
    }

    function renderJob(job) {
        var status = String((job && job.status) || 'failed');
        var progress = Math.max(0, Math.min(100, Number((job && job.progress) || 0)));
        var downloadUrl = String((job && job.downloadUrl) || '');

        if (job && job.token) {
            rememberJobToken(job.token);
        }

        jobPanel.hidden = false;
        jobPanel.classList.toggle('is-failed', status === 'failed');
        jobPanel.classList.toggle('is-complete', status === 'completed');
        jobPhase.textContent = String((job && job.phaseLabel) || '');
        jobStatus.textContent = String((job && job.statusText) || '');
        jobProgress.value = progress;
        jobProgress.textContent = progress + '%';
        jobError.hidden = status !== 'failed';
        jobError.textContent = status === 'failed'
            ? String((job && job.error) || strings.requestFailed || '')
            : '';
        downloadLink.hidden = status !== 'completed' || !downloadUrl;
        if (!downloadLink.hidden) {
            downloadLink.href = downloadUrl;
        }
        resumeButton.hidden = true;
        running = status === 'queued' || status === 'processing';
        activeJobTerminal = status === 'completed' || status === 'failed';
        setSubmitState();
    }

    function renderRequestError(error) {
        running = false;
        if (error && error.jobTerminal) activeToken = '';
        if (error && error.startRejected) pendingStart = null;
        activeJobTerminal = activeToken === '' && !pendingStart;
        jobPanel.hidden = false;
        jobPanel.classList.add('is-failed');
        jobPanel.classList.remove('is-complete');
        jobPhase.textContent = String(strings.paused || '');
        jobStatus.textContent = '';
        jobError.hidden = false;
        jobError.textContent = error && error.llToolsUserMessage
            ? String(error.llToolsUserMessage)
            : String(strings.requestFailed || '');
        resumeButton.hidden = activeJobTerminal;
        downloadLink.hidden = true;
        setSubmitState();
    }

    function userFacingError(message) {
        var error = new Error('request_failed');
        error.llToolsUserMessage = String(message || strings.requestFailed || '');
        return error;
    }

    function parseResponse(response) {
        return response.json().then(function (payload) {
            if (!response.ok || !payload || !payload.success || !payload.data) {
                var message = payload && payload.data && payload.data.message
                    ? String(payload.data.message)
                    : String(strings.requestFailed || '');
                var error = userFacingError(message);
                error.jobTerminal = !!(payload && payload.data && payload.data.terminal);
                error.startRejected = response.status === 400 && payload && payload.success === false;
                throw error;
            }
            if (!payload.data.token || ['queued', 'processing', 'completed', 'failed'].indexOf(payload.data.status) === -1) {
                throw userFacingError(strings.requestFailed);
            }
            return payload.data;
        });
    }

    function requestStep(token) {
        token = String(token || activeToken || '').trim();
        if (!running || !token) {
            return;
        }

        var payload = new FormData();
        payload.set('action', String(config.stepAction || ''));
        payload.set('nonce', String(config.nonce || ''));
        payload.set('token', token);

        requestJob(payload);
    }

    function requestJob(payload) {
        var generation = ++requestGeneration;
        var settled = false;
        var controller = typeof window.AbortController === 'function'
            ? new window.AbortController()
            : null;
        var requestOptions = {
            method: 'POST',
            body: payload,
            credentials: 'same-origin'
        };
        if (controller) {
            requestOptions.signal = controller.signal;
        }

        function settleRequest(callback) {
            if (settled || generation !== requestGeneration) {
                return false;
            }
            settled = true;
            window.clearTimeout(timeoutId);
            callback();
            return true;
        }

        var timeoutId = window.setTimeout(function () {
            settleRequest(function () {
                if (controller) {
                    controller.abort();
                }
                renderRequestError(userFacingError(String(strings.requestTimedOut || strings.requestFailed || '')));
            });
        }, stepRequestTimeoutMs);

        fetch(config.ajaxUrl, requestOptions).then(parseResponse).then(function (job) {
            settleRequest(function () {
                pendingStart = null;
                renderJob(job);
                if (running) {
                    window.setTimeout(function () {
                        requestStep(job.token);
                    }, 150);
                }
            });
        }).catch(function (error) {
            settleRequest(function () {
                renderRequestError(error);
            });
        });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (running || formUnavailable || !activeJobTerminal) {
            return;
        }

        running = true;
        activeToken = '';
        activeJobTerminal = false;
        setSubmitState();

        pendingStart = new FormData(form);
        pendingStart.set('action', String(config.startAction || ''));
        pendingStart.set('nonce', String(config.nonce || ''));
        var requestId = window.crypto && window.crypto.getRandomValues
            ? window.crypto.getRandomValues(new Uint32Array(4)).join('-')
            : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
        pendingStart.set('ll_offline_request_id', requestId);
        requestJob(pendingStart);
    });

    resumeButton.addEventListener('click', function () {
        if (running || (!activeToken && !pendingStart)) {
            return;
        }
        running = true;
        resumeButton.hidden = true;
        jobError.hidden = true;
        jobPanel.classList.remove('is-failed');
        setSubmitState();
        if (pendingStart) {
            requestJob(pendingStart);
        } else {
            requestStep(activeToken);
        }
    });

    if (config.currentJob && config.currentJob.token) {
        renderJob(config.currentJob);
        if (running) {
            requestStep(String(config.currentJob.token));
        }
    } else {
        setSubmitState();
    }
})();
