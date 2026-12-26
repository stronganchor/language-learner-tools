(function () {
  'use strict';

  var config = window.llToolsSiteSyncAdmin || {};
  var strings = config.strings || {};

  function t(key) {
    return strings[key] || '';
  }

  function userFacingError(message) {
    var error = new Error('request_failed');
    error.llToolsUserMessage = String(message || '');
    return error;
  }


  function setLoading(container) {
    container.setAttribute('aria-busy', 'true');
    container.classList.remove('ll-site-sync-local-overview--error');
    var retry = container.querySelector('.ll-site-sync-retry-overview');
    if (retry) {
      retry.hidden = true;
    }
    var state = container.querySelector('[data-ll-site-sync-overview-state]');
    if (!state) {
      state = document.createElement('div');
      state.className = 'll-site-sync-loading';
      state.setAttribute('role', 'status');
      state.setAttribute('aria-live', 'polite');
      state.setAttribute('data-ll-site-sync-overview-state', '1');
      container.appendChild(state);
    }
    state.className = 'll-site-sync-loading';
    state.innerHTML = '<span class="spinner is-active" aria-hidden="true"></span><span></span>';
    var label = state.querySelector('span:last-child');
    if (label) {
      label.textContent = t('loadingOverview');
    }
  }

  function setError(container, message) {
    container.setAttribute('aria-busy', 'false');
    container.classList.add('ll-site-sync-local-overview--error');
    var state = container.querySelector('[data-ll-site-sync-overview-state]');
    if (!state) {
      state = document.createElement('div');
      state.setAttribute('data-ll-site-sync-overview-state', '1');
      container.appendChild(state);
    }
    state.className = 'll-site-sync-error-state';
    state.textContent = message || t('overviewFailed');

    var retry = container.querySelector('.ll-site-sync-retry-overview');
    if (!retry) {
      retry = document.createElement('button');
      retry.type = 'button';
      retry.className = 'button ll-site-sync-retry-overview';
      retry.textContent = t('retry');
      container.appendChild(retry);
    }
    retry.hidden = false;
  }

  function loadOverview(container) {
    if (!container || !config.ajaxUrl || !config.localOverviewNonce) {
      return;
    }

    setLoading(container);

    var body = new URLSearchParams();
    body.set('action', 'll_tools_site_sync_local_overview');
    body.set('nonce', config.localOverviewNonce);
    body.set('page', new URLSearchParams(window.location.search).get('ll_site_sync_local_page') || '1');

    window.fetch(config.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
      },
      body: body.toString()
    })
      .then(function (response) {
        return response.json();
      })
      .then(function (payload) {
        if (!payload || !payload.success || !payload.data || !payload.data.html) {
          var message = payload && payload.data && payload.data.message ? payload.data.message : '';
          throw userFacingError(message || t('overviewFailed'));
        }
        container.outerHTML = payload.data.html;
      })
      .catch(function (error) {
        setError(container, error && error.llToolsUserMessage ? error.llToolsUserMessage : '');
      });
  }

  function initOverview() {
    var container = document.querySelector('[data-ll-site-sync-local-overview]');
    if (!container) {
      return;
    }

    container.addEventListener('click', function (event) {
      if (event.target && event.target.closest('.ll-site-sync-retry-overview')) {
        loadOverview(container);
      }
    });

    loadOverview(container);
  }

  function formToBody(form) {
    var formData = new window.FormData(form);
    var body = new URLSearchParams();
    formData.forEach(function (value, key) {
      body.append(key, value);
    });
    body.set('action', 'll_tools_site_sync_apply_push_batch');
    body.set('nonce', config.applyPushNonce || '');
    body.set('ll_site_sync_action', 'apply_push');
    return body;
  }

  function setApplyStatus(form, message, active) {
    var progress = form.querySelector('[data-ll-site-sync-apply-progress]');
    var status = form.querySelector('[data-ll-site-sync-apply-status]');
    var spinner = form.querySelector('.ll-site-sync-apply-progress .spinner');
    if (progress) {
      progress.hidden = false;
    }
    if (status) {
      status.textContent = message;
    }
    if (spinner) {
      spinner.classList.toggle('is-active', !!active);
    }
  }

  function setApplyMeter(form, processed, remaining, done) {
    var meter = form.querySelector('[data-ll-site-sync-apply-meter]');
    if (!meter) {
      return;
    }

    if (done) {
      meter.max = 100;
      meter.value = 100;
      return;
    }

    var total = Math.max(1, processed + remaining);
    meter.max = total;
    meter.value = Math.min(processed, total);
  }

  function initApplyPush() {
    var form = document.querySelector('[data-ll-site-sync-apply-form]');
    if (!form || !config.ajaxUrl || !config.applyPushNonce) {
      return;
    }

    var button = form.querySelector('[data-ll-site-sync-apply-button]');
    var processed = 0;
    var running = false;

    function runBatch(body, previousRemaining) {
      window.fetch(config.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: body.toString()
      })
        .then(function (response) {
          return response.json().then(function (payload) {
            if (response.ok === false && payload && payload.success === true) {
              throw userFacingError(t('applyFailed'));
            }
            return payload;
          });
        })
        .then(function (payload) {
          if (!payload || payload.success !== true) {
            var message = payload && payload.data && payload.data.message ? payload.data.message : '';
            throw userFacingError(message || t('applyFailed'));
          }

          var data = payload.data || {};
          var progress = data.progress;
          if (!progress || typeof progress.done !== 'boolean' ||
              !['sent_remote_updates', 'sent_conflict_review_updates', 'next_remote_updates', 'next_conflict_review_updates'].every(function (key) {
                return Number.isSafeInteger(progress[key]) && progress[key] >= 0;
              })) {
            throw userFacingError(t('applyFailed'));
          }
          var mode = body.get('ll_site_sync_conflict_mode') || (body.get('ll_site_sync_flag_conflicts') ? 'flag' : 'skip');
          var sent = progress.sent_remote_updates + progress.sent_conflict_review_updates;
          var remaining = progress.next_remote_updates + (mode === 'flag' ? progress.next_conflict_review_updates : 0);
          var done = progress.done;
          var hasTotals = 'total_remote_updates' in progress || 'total_conflict_review_updates' in progress;
          if (hasTotals && (!Number.isSafeInteger(progress.total_remote_updates) || progress.total_remote_updates < progress.sent_remote_updates ||
              !Number.isSafeInteger(progress.total_conflict_review_updates) || progress.total_conflict_review_updates < progress.sent_conflict_review_updates)) {
            throw userFacingError(t('applyFailed'));
          }
          var initial = hasTotals ? progress.total_remote_updates + (mode === 'flag' ? progress.total_conflict_review_updates : 0) : null;
          if (done !== (remaining === 0) || (!done && (sent === 0 || (initial !== null && remaining >= initial) ||
              (previousRemaining !== null && remaining >= previousRemaining)))) {
            throw userFacingError(t('applyFailed'));
          }
          processed += sent;

          setApplyStatus(form, data.message || (done ? t('applyDone') : t('applyRunning')), !done);
          setApplyMeter(form, processed, remaining, done);

          if (!done) {
            window.setTimeout(function () { runBatch(body, remaining); }, 800);
            return;
          }

          running = false;
          if (button) {
            button.disabled = true;
          }
        })
        .catch(function (error) {
          running = false;
          if (button) {
            button.disabled = false;
          }
          setApplyStatus(form, error && error.llToolsUserMessage ? error.llToolsUserMessage : t('applyFailed'), false);
        });
    }

    form.addEventListener('submit', function (event) {
      var submitter = event.submitter || document.activeElement;
      if (submitter && submitter.name === 'll_site_sync_action' && submitter.value !== 'apply_push') {
        return;
      }

      event.preventDefault();
      if (running) {
        return;
      }

      var passwordField = form.querySelector('input[name="ll_site_sync_remote_password"]');
      if (!passwordField || !passwordField.value) {
        setApplyStatus(form, t('applyPasswordRequired'), false);
        if (passwordField) {
          passwordField.focus();
        }
        return;
      }

      running = true;
      processed = 0;
      if (button) {
        button.disabled = true;
      }
      setApplyStatus(form, t('applyStarting'), true);
      setApplyMeter(form, 0, 1, false);
      runBatch(formToBody(form), null);
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initOverview();
    initApplyPush();
  });
}());
