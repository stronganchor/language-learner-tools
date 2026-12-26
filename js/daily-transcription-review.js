/* global jQuery */
(function (root, $) {
    'use strict';

    function create({container, ajaxUrl, wordsetId, nonce, primeAudio, labels, icon, onClose, onLateSave}) {
        const alphabet = root.LLZazaki;
        const dialog = document.createElement('dialog');
        dialog.className = 'll-daily-transcription';
        if (!dialog.showModal) return null;

        function add(parent, tag, className, label) {
            const node = document.createElement(tag);
            node.className = className;
            if (label) node.textContent = label;
            parent.append(node);
            return node;
        }

        function button(parent, label, type, glyph) {
            const node = add(parent, 'button', 'll-level-button ll-daily-transcription-button', label);
            node.type = type;
            if (glyph) node.prepend(icon(glyph));
            return node;
        }

        const titleId = 'll-daily-transcription-title-' + wordsetId;
        const header = add(dialog, 'header', 'll-daily-transcription-header');
        const title = add(header, 'h2', 'll-daily-transcription-title', labels.orthography);
        title.id = titleId;
        title.prepend(icon('edit'));
        dialog.setAttribute('aria-labelledby', titleId);
        const close = button(header, '', 'button', 'close');
        close.setAttribute('aria-label', labels.close);
        close.autofocus = true;

        const tools = add(dialog, 'div', 'll-daily-transcription-tools');
        const progress = add(tools, 'p', 'll-daily-transcription-progress');
        const undo = button(tools, labels.orthographyUndo, 'button', 'back');
        undo.hidden = true;
        const status = add(dialog, 'p', 'll-daily-transcription-status');
        status.setAttribute('role', 'status');
        const form = add(dialog, 'form', 'll-daily-transcription-form');
        form.hidden = true;
        const recording = add(form, 'div', 'll-daily-transcription-recording');
        const replay = button(recording, labels.orthographyReplay, 'button', 'play');
        const field = add(form, 'label', 'll-daily-transcription-label', labels.orthographyText);
        const input = add(field, 'textarea', 'll-daily-transcription-text');
        input.rows = 3;
        input.dir = 'auto';
        input.autocapitalize = 'off';
        input.autocomplete = 'off';
        input.spellcheck = false;
        const actions = add(form, 'div', 'll-daily-transcription-actions');
        const skip = button(actions, labels.orthographySkip, 'button', 'forward');
        const approve = button(actions, labels.orthographyApprove, 'submit', 'check');
        approve.classList.add('ll-daily-transcription-approve');
        const retry = button(dialog, labels.retry, 'button', 'repeat');
        retry.hidden = true;
        const audio = new Audio();
        const locale = document.documentElement.lang || undefined;
        let session = null;
        let pendingWrite = null;
        let picture = null;

        function displayedText(item) {
            const text = item.text || '';
            return alphabet ? alphabet.display(text) : text;
        }

        function guardAlphabetSwitch(event) {
            if (pendingWrite || session?.drafts.size || (session?.item && input.value !== displayedText(session.item))) {
                event.preventDefault();
            }
        }

        function showPicture(item) {
            picture?.remove();
            picture = null;
            if (!item?.image_url) return;

            picture = document.createElement('img');
            picture.className = 'll-daily-transcription-picture';
            picture.alt = item.image_alt || '';
            picture.decoding = 'async';
            picture.addEventListener('error', event => event.currentTarget.remove(), {once: true});
            picture.src = item.image_url;
            recording.prepend(picture);
        }

        function count(done, target) {
            const x = Number(done).toLocaleString(locale);
            const y = Number(target).toLocaleString(locale);
            progress.textContent = x + ' / ' + y;
            progress.setAttribute('aria-label', labels.goalProgress.replace('%1$d', x).replace('%2$d', y));
        }

        function stopPlayback() {
            audio.pause();
            audio.removeAttribute('src');
            audio.load();
        }

        function play() {
            const item = session?.item;
            if (!item) return;
            session.playedItem = item;
            if (audio.getAttribute('src') !== item.audio_url) audio.src = item.audio_url;
            audio.currentTime = 0;
            audio.play().catch(error => {
                if (session?.item === item && !session.request && !session.retryOperation && error.name !== 'AbortError') {
                    status.textContent = labels.orthographyPlayError;
                }
            });
        }

        function setPending(message) {
            const busy = !!message;
            form.setAttribute('aria-busy', String(busy));
            for (const control of [input, replay, retry]) control.disabled = busy;
            approve.disabled = skip.disabled = busy || !!session?.conflicted || session?.retryOperation === 'undo';
            undo.disabled = busy || !!session?.conflicted || session?.retryOperation === 'approve';
            if (busy) status.textContent = message;
        }

        function showError(current, detail, fallback, operation, transient = false) {
            if (detail?.code === 'edit_conflict') {
                current.changed = current.conflicted = true;
                approve.disabled = skip.disabled = true;
            }
            // A write response can be lost after the server commits. Preserve the draft and retry the same action.
            current.retryOperation = operation === 'load' || current.conflicted ? 'load'
                : transient && operation !== 'skip' ? operation : '';
            if ((operation === 'approve' || operation === 'undo') && transient) current.changed = true;
            status.textContent = ['approve', 'undo'].includes(current.retryOperation) ? fallback : detail?.message || fallback;
            retry.hidden = !current.retryOperation;
            setPending('');
        }

        function request(current, operation) {
            if (current.request) return;
            const load = operation === 'load';
            const isUndo = operation === 'undo';
            const changesProgress = isUndo || operation === 'approve';
            const draftKey = current.item && current.item.id + ':' + current.item.revision;
            if (draftKey && operation !== 'approve') {
                if (input.value !== displayedText(current.item)) current.drafts.set(draftKey, input.value);
                else current.drafts.delete(draftKey);
            }
            current.operation = operation;
            setPending(load ? labels.orthographyLoading : labels.saving);
            const fields = {action: 'll_tools_daily_transcription_review', operation, nonce, wordset_id: wordsetId};
            if (!load || !current.conflicted) fields.day = current.day;
            if (!load) {
                audio.pause();
                fields.recording_id = isUndo ? current.undo.recording_id : current.item.id;
                fields.revision = isUndo ? current.undo.revision : current.item.revision;
            }
            if (operation === 'approve') {
                const source = current.item.text || '';
                fields.text = alphabet ? alphabet.toSource(input.value, source, '') : input.value;
            }
            const fallbackError = load ? labels.orthographyLoadError : isUndo ? labels.orthographyUndoError : labels.orthographySaveError;
            current.request = $.ajax({url: ajaxUrl, method: 'POST', dataType: 'json', timeout: 20000, data: fields});
            if (!load) pendingWrite = current.request;
            current.request.always(() => {
                current.request = null;
                if (!load) pendingWrite = null;
                if (session === current) setPending('');
            }).done(response => {
                if (!response?.success) {
                    if (session === current) showError(current, response?.data, fallbackError, operation);
                    else if (changesProgress) onLateSave();
                    return;
                }
                if (session !== current) {
                    if (changesProgress) onLateSave();
                    return;
                }
                const data = response.data;
                if (operation === 'approve') current.drafts.delete(draftKey);
                current.changed ||= changesProgress || Number(data.target) !== current.target || Number(data.done) !== current.done;
                current.target = Number(data.target);
                current.done = Number(data.done);
                current.day = data.day || current.day;
                current.conflicted = false;
                current.undo = data.undo || null;
                undo.hidden = !current.undo;
                current.retryOperation = data.load_pending ? 'load' : '';
                retry.hidden = !current.retryOperation;
                setPending('');
                count(data.done, data.target);
                const complete = current.target > 0 && current.done >= current.target;
                if (complete && !current.undo) {
                    dismiss();
                    return;
                }
                current.item = data.item;
                form.hidden = !current.item;
                showPicture(current.item);
                status.textContent = current.item ? (isUndo ? labels.orthographyUndone : '')
                    : data.load_pending ? labels.orthographyLoadError : complete ? labels.goalComplete : labels.orthographyEmpty;
                if (!current.item) {
                    if (complete && !data.load_pending) close.focus();
                    return;
                }
                const item = current.item;
                const draft = current.drafts.get(item.id + ':' + item.revision);
                if (alphabet) alphabet.bindInput(input, item.text || '');
                else input.value = item.text || '';
                if (draft !== undefined) input.value = draft;
                if (isUndo) input.focus();
                current.playbackReady.then(() => {
                    if (session === current && current.item === item && current.playedItem !== item) play();
                });
            }).fail(xhr => {
                const transient = xhr.status === 0 || xhr.status === 408 || xhr.status === 429 || xhr.status >= 500;
                if (session === current) showError(current, xhr.responseJSON?.data, fallbackError, operation, transient);
                else if (changesProgress) onLateSave();
            });
        }

        function endSession() {
            if (!session) return;
            document.removeEventListener('lltools:zza-before-switch', guardAlphabetSwitch);
            const old = session;
            session = null;
            if (old.operation === 'load') old.request?.abort();
            stopPlayback();
            showPicture(null);
            onClose(old.changed);
        }

        function dismiss() {
            dialog.close();
            endSession();
        }

        function open(goal, day) {
            if (dialog.open) return;
            if (!dialog.isConnected) container.append(dialog);
            const current = {day, target: Number(goal.target), done: Number(goal.done), item: null, request: null, undo: null, drafts: new Map(), changed: false};
            session = current;
            document.addEventListener('lltools:zza-before-switch', guardAlphabetSwitch);
            form.hidden = true;
            undo.hidden = true;
            retry.hidden = true;
            count(goal.done, goal.target);
            dialog.showModal();
            // Unlock the same audio element during the click, before waiting for the queue.
            audio.src = primeAudio;
            current.playbackReady = new Promise(resolve => {
                const timeout = root.setTimeout(resolve, 250);
                audio.play().catch(() => {}).finally(() => {
                    root.clearTimeout(timeout);
                    resolve();
                });
            });
            if (pendingWrite) {
                setPending(labels.orthographyLoading);
                pendingWrite.always(() => { if (session === current) request(current, 'load'); });
            } else request(current, 'load');
        }

        close.addEventListener('click', dismiss);
        dialog.addEventListener('cancel', event => {
            event.preventDefault();
            dismiss();
        });
        dialog.addEventListener('close', () => { if (!dialog.open) endSession(); });
        retry.addEventListener('click', () => {
            if (session?.retryOperation === 'approve') form.requestSubmit();
            else if (session?.retryOperation === 'load') request(session, 'load');
            else if (session?.retryOperation === 'undo' && session.undo) request(session, 'undo');
        });
        undo.addEventListener('click', () => { if (session?.undo) request(session, 'undo'); });
        replay.addEventListener('click', () => { if (!session?.retryOperation) status.textContent = ''; play(); });
        skip.addEventListener('click', () => { if (session?.item) request(session, 'skip'); });
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!session?.item || session.request || session.conflicted || session.retryOperation === 'undo') return;
            if (!input.value.trim()) {
                status.textContent = labels.orthographyRequired;
                input.focus();
                return;
            }
            request(session, 'approve');
        });
        input.addEventListener('keydown', event => {
            if (!event.isComposing && event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                event.preventDefault();
                form.requestSubmit();
            }
        });

        return {open, isOpen: () => dialog.open};
    }

    root.LLToolsDailyTranscriptionReview = {create};
})(window, jQuery);
