(() => {
    'use strict';

    const config = window.llVoiceReview;
    if (!config?.wordsets?.length) return;
    const strings = config.strings;
    const icons = {
        close: 'M6 6l12 12M18 6 6 18',
        play: 'M7 4v16l13-8Z',
        stop: 'M6 6h12v12H6Z',
        replay: 'M3 5v6h6M3 11a9 9 0 1 1 2 7',
        check: 'M4 12l5 5L20 6',
        previous: 'M20 12H4l7-7m-7 7 7 7',
        next: 'M4 12h16l-7-7m7 7-7 7',
        mic: 'M9 5a3 3 0 0 1 6 0v7a3 3 0 0 1-6 0ZM5 11v1a7 7 0 0 0 14 0v-1m-7 8v3',
        trash: 'M3 6h18M9 6V3h6v3M5 6l1 14a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-14M10 10v8m4-8v8',
        note: 'M4 4h16v12l-5 5H4ZM8 9h8m-8 4h5m2 8v-5h5',
        pencil: 'M4 16 16 4a2.8 2.8 0 0 1 4 4L8 20l-5 1ZM14 6l4 4',
    };

    function node(tag, className, text) {
        const element = document.createElement(tag);
        element.className = 'vr-' + className;
        if (text) element.textContent = text;
        return element;
    }

    function icon(name) {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', ['play', 'stop'].includes(name) ? 'currentColor' : 'none');
        const path = document.createElementNS(svg.namespaceURI, 'path');
        path.setAttribute('d', icons[name]);
        svg.append(path);
        return svg;
    }

    function label(button, action, symbol, show = false) {
        button.title = strings[action];
        button.setAttribute('aria-label', strings[action]);
        button.replaceChildren();
        if (symbol) button.append(icon(symbol));
        if (show || !symbol) button.append(strings[action]);
    }

    function button(action, symbol, handler, show = false) {
        const result = node('button', action);
        result.type = 'button';
        label(result, action, symbol, show);
        result.onclick = handler;
        return result;
    }

    function select(name, choices) {
        const field = node('select', name);
        field.setAttribute('aria-label', strings[name]);
        for (const choice of choices) field.add(new Option(choice.name, choice.id));
        return field;
    }

    function launch(trigger) {
        const dialog = node('dialog', 'window');
        dialog.id = 'll-voice-review';
        dialog.setAttribute('aria-labelledby', 'll-voice-review-title');
        const heading = node('h2', 'heading', strings.heading);
        heading.id = 'll-voice-review-title';
        const count = node('span', 'count');
        count.title = strings.count;
        const close = button('close', 'close', requestClose);
        const header = node('div', 'header');
        header.append(heading, count, close);
        const progress = node('progress', 'progress');
        progress.setAttribute('aria-label', strings.count);
        progress.hidden = true;
        const tools = node('div', 'tools');
        const wordset = select('wordset', config.wordsets);
        if (config.wordsets.some(item => String(item.id) === trigger.dataset.llVoiceReview)) {
            wordset.value = trigger.dataset.llVoiceReview;
        }
        const mode = select('mode', ['pending', 'all'].map(id => ({ id, name: strings[id] })));
        const replay = button('replay', 'replay', () => playSequence(0), true);
        tools.append(wordset, mode, replay);
        wordset.hidden = config.wordsets.length < 2;
        const content = node('div', 'content');
        const message = node('div', 'message');
        message.setAttribute('role', 'status');
        const saveStatus = node('span', 'status');
        saveStatus.setAttribute('role', 'status');
        const failure = node('div', 'failure');
        failure.setAttribute('role', 'alert');
        const footer = node('div', 'footer');
        const previous = button('previous', 'previous', () => move(-1));
        const approve = button('approve', 'check', () => move(1, true), true);
        const next = button('next', 'next', () => move(1));
        footer.append(previous, approve, next);
        const panel = node('div', 'panel');
        panel.hidden = true;
        dialog.append(header, progress, tools, content, message, failure, panel, footer);
        document.body.append(dialog);

        let scope = wordset.value;
        let filter = mode.value;
        let word = null;
        let trail = [];
        // Only scanning forward moves this cursor. A retake can change a visited word's date.
        let after = '';
        let index = -1;
        let loading = false;
        let busy = false;
        let saving = null;
        let saveTimer;
        let request;
        let fields = [];
        let session;
        let selected;
        let playButtons = [];
        let playing;
        let startWhenVisible = false;
        const audio = new Audio();
        const lifetime = new AbortController();
        const events = { signal: lifetime.signal };

        function syncControls() {
            const editing = !!selected;
            close.disabled = busy;
            tools.inert = busy || editing || loading;
            content.inert = busy || editing || loading;
            footer.inert = busy || loading;
            panel.inert = busy;
            replay.disabled = !word;
            previous.disabled = index <= 0;
            approve.hidden = next.hidden = !word;
            footer.hidden = editing || loading || (!word && index <= 0);
            panel.hidden = !editing;
            dialog.setAttribute('aria-busy', String(loading || busy));
        }

        function stop() {
            startWhenVisible = false;
            audio.onended = audio.onerror = null;
            audio.pause();
            if (!playing) return;
            label(playing.button, playing.action, 'play');
            playing.button.closest('.vr-clip')?.classList.remove('is-playing');
            playing = null;
        }

        // Reuse the same element from the initial user gesture through the last take.
        function play(url, target, action, ended) {
            stop();
            const current = { button: target, action };
            playing = current;
            label(target, 'stop', 'stop');
            const row = target.closest('.vr-clip');
            row?.classList.add('is-playing');
            if (row && !content.contains(document.activeElement)) {
                const box = row.getBoundingClientRect();
                const bounds = content.getBoundingClientRect();
                if (box.bottom > bounds.bottom || box.top < bounds.top) row.scrollIntoView({ block: 'nearest' });
            }
            function finish(error) {
                if (current !== playing) return;
                stop();
                if (error?.name === 'NotAllowedError') {
                    message.textContent = strings.blocked;
                    return;
                }
                if (error) message.textContent = strings.playError;
                ended?.();
            }
            audio.onended = () => finish();
            audio.onerror = finish;
            if (!url) {
                queueMicrotask(() => finish(new Error()));
                return;
            }
            audio.src = url;
            audio.play().catch(finish);
        }

        function playSequence(position) {
            if (!dialog.open || !word || position >= word.recordings.length) return;
            if (document.hidden) {
                startWhenVisible = position === 0;
                return;
            }
            if (position === 0) message.replaceChildren();
            play(word.recordings[position].audio_url, playButtons[position], 'play', () => playSequence(position + 1));
        }

        async function send(op, data = {}, clip = null) {
            const body = new FormData();
            const params = {
                action: 'll_voice_review', nonce: config.nonce, ll_locale: config.locale,
                op, wordset_id: scope, mode: filter, ...data,
            };
            if (op !== 'get') {
                params.word_id = word.id;
                params.revision = word.revision;
            }
            Object.entries(params).forEach(([key, value]) => body.append(key, value));
            if (clip) {
                const ext = { 'audio/mp4': 'mp4', 'audio/mpeg': 'mp3', 'audio/wav': 'wav', 'audio/ogg': 'ogg' };
                body.append('audio', clip, 'recording.' + (ext[clip.type.split(';')[0]] || 'webm'));
            }
            const controller = new AbortController();
            request = controller;
            const timeout = setTimeout(() => controller.abort(), clip ? 90000 : 30000);
            try {
                const response = await fetch(config.ajaxUrl, {
                    method: 'POST', credentials: 'same-origin', body, signal: controller.signal,
                });
                const result = await response.json();
                if (!result?.success || !response.ok || !result.data) {
                    const error = new Error();
                    error.reason = result?.data?.message;
                    error.stale = response.status === 409 || (op === 'save' && response.status === 403);
                    throw error;
                }
                return result.data;
            } finally {
                clearTimeout(timeout);
                if (request === controller) request = null;
            }
        }

        function updateProgress(data) {
            progress.hidden = !data.total;
            progress.max = data.total || 1;
            progress.value = data.total - data.remaining;
            count.replaceChildren();
            if (data.total) count.append(icon('check'), progress.value + ' / ' + data.total);
        }

        function showError(error, retry) {
            if (!dialog.open) return;
            const reload = () => {
                if (!window.confirm(strings.discard)) return;
                clearTimeout(saveTimer);
                cancelTask();
                load(index);
            };
            failure.replaceChildren(node('span', 'reason', error.reason || strings.failed),
                button(error.stale && word ? 'reload' : 'retry', null, error.stale && word ? reload : retry));
        }

        function changed() {
            return fields.filter(field => field.element.value !== field.original);
        }

        // Serialize writes. A keystroke arriving during a save belongs to the next revision.
        async function save() {
            clearTimeout(saveTimer);
            if (saving) return saving;
            saving = (async () => {
                while (changed().length) {
                    const pending = changed().map(field => ({ field, value: field.element.value }));
                    const changes = {};
                    const clips = new Map();
                    for (const { field, value } of pending) {
                        if (!field.id) changes[field.name] = value;
                        else {
                            if (!clips.has(field.id)) clips.set(field.id, { id: field.id });
                            clips.get(field.id)[field.name] = value;
                        }
                    }
                    if (clips.size) changes.recordings = Array.from(clips.values());
                    saveStatus.textContent = strings.saving;
                    const result = await send('save', { changes: JSON.stringify(changes) });
                    if (!result.word || result.word.id !== word.id) throw new Error();
                    const editChanged = (word.can_edit_text === false) !== (result.word.can_edit_text === false);
                    word = result.word;
                    for (const { field, value } of pending) {
                        const source = field.id ? word.recordings.find(row => row.id === field.id) : word;
                        // Preserve the caret and trailing spaces while the recorder is still typing.
                        field.original = value;
                        field.canonical = source[field.name] || '';
                        if (field.element !== document.activeElement) normalizeField(field);
                    }
                    if (editChanged) renderText();
                    updateProgress(result);
                    label(approve, word.approved ? 'approved' : 'approve', 'check', true);
                    saveStatus.textContent = strings.saved;
                }
            })();
            try {
                await saving;
            } finally {
                saving = null;
            }
        }

        function autoSave() {
            if (busy || saving) return;
            failure.replaceChildren();
            save().catch(error => {
                saveStatus.replaceChildren();
                showError(error, autoSave);
            });
        }

        function normalizeField(field) {
            if (field.original === field.element.value && field.original !== field.canonical) {
                field.element.value = field.original = field.canonical;
                fit(field.element);
            }
        }

        function field(name, source, id) {
            const readOnly = name !== 'note' && word.can_edit_text === false;
            const element = node(readOnly ? 'span' : 'textarea', name);
            element.dir = 'auto';
            const lang = name === 'translation' ? word.translation_lang : name === 'note' ? '' : word.target_lang;
            if (lang) element.lang = lang;
            if (readOnly) {
                element.classList.add('vr-static');
                element.textContent = source[name] || '';
                element.hidden = !element.textContent;
                return element;
            }
            const caption = name === 'translation' && id ? 'recordingTranslation' : name;
            element.placeholder = strings[caption];
            element.setAttribute('aria-label', strings[caption]);
            element.maxLength = name === 'title' ? 250 : 2000;
            element.rows = 1;
            element.value = source[name] || '';
            const state = { element, name, id, original: element.value, canonical: element.value };
            fields.push(state);
            element.onblur = () => normalizeField(state);
            element.oninput = () => {
                fit(element);
                saveStatus.replaceChildren();
                failure.replaceChildren();
                clearTimeout(saveTimer);
                saveTimer = setTimeout(autoSave, 700);
            };
            return element;
        }

        function fit(element) {
            element.style.height = 'auto';
            element.style.height = element.scrollHeight + 'px';
        }

        // A permission change must leave playback and any in-progress note alone.
        function renderText() {
            fields = fields.filter(item => item.name === 'note');
            const titles = content.querySelector('.vr-titles');
            titles.replaceChildren(field('title', word), field('translation', word));
            content.querySelector('.vr-hero > svg')?.remove();
            if (word.can_edit_text !== false) titles.after(icon('pencil'));
            content.querySelectorAll('.vr-pair').forEach((pair, i) => {
                const recording = word.recordings[i];
                pair.replaceChildren(node('span', 'type', recording.type), field('text', recording, recording.id),
                    field('translation', recording, recording.id));
            });
            fields.forEach(item => fit(item.element));
        }

        function render(data) {
            word = data.word;
            fields = [];
            playButtons = [];
            content.replaceChildren();
            content.scrollTop = 0;
            message.replaceChildren();
            saveStatus.replaceChildren();
            updateProgress(data);
            syncControls();
            if (!word) {
                const empty = node('div', 'empty');
                const title = !data.total ? 'empty' : !data.remaining ? 'complete' : 'end';
                empty.setAttribute('role', 'status');
                if (title === 'complete') empty.append(icon('check'));
                empty.append(strings[title]);
                if (data.remaining) empty.append(button('restart', 'replay', () => reset(scope, 'pending'), true));
                if (data.total) empty.append(button('browse', null, () => reset(scope, 'all')));
                content.append(empty);
                return;
            }
            const hero = node('div', 'hero');
            if (word.image_url) {
                const image = node('img', 'image');
                image.alt = '';
                image.onerror = () => image.remove();
                image.src = word.image_url;
                hero.append(image);
            }
            hero.append(node('div', 'titles'));
            content.append(hero);
            for (const recording of word.recordings) {
                const row = node('div', 'clip');
                row.setAttribute('role', 'group');
                row.setAttribute('aria-label', recording.type);
                const listen = button('play', 'play', () => {
                    message.replaceChildren();
                    if (playing?.button === listen) stop();
                    else play(recording.audio_url, listen, 'play');
                });
                playButtons.push(listen);
                const buttons = node('div', 'actions');
                buttons.append(button('again', 'mic', event => task(recording, event.currentTarget, true)),
                    button('archive', 'trash', event => task(recording, event.currentTarget, false)));
                row.append(listen, node('div', 'pair'), buttons);
                content.append(row);
            }
            const note = node('div', 'note-box');
            note.append(icon('note'), field('note', word), saveStatus);
            content.append(note);
            label(approve, word.approved ? 'approved' : 'approve', 'check', true);
            renderText();
            playSequence(0);
        }

        // A visited word stays addressable even after approval removes it from "To review".
        async function load(target) {
            loading = true;
            if (playing) stop();
            word = null;
            fields = [];
            message.replaceChildren();
            failure.replaceChildren();
            const spinner = node('div', 'loading');
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-label', strings.loading);
            content.replaceChildren(spinner);
            syncControls();
            try {
                let result;
                do {
                    const visited = trail[target];
                    result = await send('get', visited ? { word_id: visited, mode: 'all' } : { after });
                    if (!dialog.open) return;
                    if (visited) {
                        if (result.word) break;
                        trail.splice(target, 1);
                        if (target < index && target > 0) target--;
                        continue;
                    }
                    if (!result.word && !result.has_more) break;
                    if (typeof result.cursor !== 'string' || result.cursor <= after) throw new Error();
                    after = result.cursor;
                    if (result.word && !trail.includes(result.word.id)) break;
                } while (dialog.open);
                index = target;
                if (result.word) trail[index] = result.word.id;
                loading = false;
                render(result);
            } catch (error) {
                loading = false;
                content.replaceChildren();
                syncControls();
                showError(error, () => load(target));
            }
        }

        async function commit(action) {
            if (loading || busy) return;
            busy = true;
            stop();
            failure.replaceChildren();
            syncControls();
            try {
                await save();
                await action();
            } catch (error) {
                saveStatus.replaceChildren();
                showError(error, () => commit(action));
            } finally {
                busy = false;
                syncControls();
            }
        }

        function reset(destination, view) {
            wordset.value = scope;
            mode.value = filter;
            commit(() => {
                wordset.value = scope = destination;
                mode.value = filter = view;
                trail = [];
                after = '';
                index = -1;
                load(0);
            });
        }

        function move(direction, confirm = false) {
            commit(async () => {
                if (confirm && !word.approved) await send('approve');
                load(index + direction);
            });
        }

        function applyTask(clip = null) {
            const id = selected.recording.id;
            commit(async () => {
                const data = await send(clip ? 'replace' : 'archive', { recording_id: id }, clip);
                cancelTask();
                if (data.word) render(data);
                else {
                    trail.splice(index, 1);
                    load(index);
                }
            });
        }

        function releaseMic(mic) {
            clearInterval(mic.timer);
            if (mic.recorder?.state === 'recording') mic.recorder.stop();
            mic.stream?.getTracks().forEach(track => track.stop());
            mic.stream = null;
        }

        function cancelTask() {
            stop();
            const origin = selected?.trigger;
            selected = null;
            if (session) {
                const old = session;
                session = null;
                releaseMic(old);
                if (old.url) URL.revokeObjectURL(old.url);
            }
            panel.replaceChildren();
            failure.replaceChildren();
            message.replaceChildren();
            syncControls();
            if (!busy) origin?.focus({ preventScroll: true });
        }

        function task(recording, trigger, record) {
            stop();
            message.replaceChildren();
            failure.replaceChildren();
            selected = { recording, trigger };
            syncControls();
            const currentText = fields.find(item => item.id === recording.id && item.name === 'text');
            const name = node('strong', 'subject', [recording.type, currentText?.element.value ?? recording.text].filter(Boolean).join(' · '));
            const hint = node('span', 'hint', record ? strings.waiting : strings.confirmArchive);
            hint.setAttribute('role', 'status');
            const actions = node('div', 'options');
            const cancel = button('cancel', null, cancelTask);
            actions.append(cancel);
            panel.replaceChildren(name, hint, actions);
            cancel.focus({ preventScroll: true });
            if (record) capture(hint, actions, cancel);
            else actions.append(button('archive', 'trash', () => applyTask(), true));
        }

        async function capture(hint, actions, cancel) {
            const mic = {};
            session = mic;
            function failed() {
                if (mic !== session) return;
                session = null;
                releaseMic(mic);
                actions.replaceChildren(cancel);
                hint.textContent = strings.micError;
                cancel.focus();
            }
            try {
                if (!window.MediaRecorder || !navigator.mediaDevices?.getUserMedia) return failed();
                const stream = await navigator.mediaDevices.getUserMedia({ audio: {
                    autoGainControl: { ideal: false }, noiseSuppression: { ideal: false }, echoCancellation: { ideal: false },
                } });
                mic.stream = stream;
                if (mic !== session || document.hidden) {
                    releaseMic(mic);
                    if (mic === session) cancelTask();
                    return;
                }
                const formats = ['audio/wav', 'audio/webm;codecs=pcm', 'audio/mpeg', 'audio/mp4', 'audio/webm', 'audio/ogg'];
                const mimeType = formats.find(type => MediaRecorder.isTypeSupported?.(type));
                const recorder = new MediaRecorder(stream, mimeType ? { mimeType } : {});
                mic.recorder = recorder;
                const chunks = [];
                recorder.ondataavailable = event => { if (event.data.size) chunks.push(event.data); };
                recorder.onerror = failed;
                recorder.onstop = () => {
                    if (mic !== session) return;
                    releaseMic(mic);
                    if (!chunks.length) return failed();
                    const clip = new Blob(chunks, { type: recorder.mimeType || chunks[0].type });
                    mic.url = URL.createObjectURL(clip);
                    hint.textContent = strings.confirmReplace;
                    const preview = button('preview', 'play', () => {
                        message.replaceChildren();
                        if (playing) stop();
                        else play(mic.url, preview, 'preview');
                    });
                    actions.replaceChildren(preview, cancel, button('replace', 'check', () => applyTask(clip), true));
                    preview.focus();
                    if (!document.hidden) preview.click();
                };
                recorder.start();
                const end = button('stop', 'stop', () => releaseMic(mic), true);
                actions.append(end);
                end.focus();
                const start = Date.now();
                hint.textContent = strings.recording;
                mic.timer = setInterval(() => {
                    const elapsed = Math.floor((Date.now() - start) / 1000);
                    hint.textContent = strings.recording + ' ' + Math.floor(elapsed / 60) + ':' + String(elapsed % 60).padStart(2, '0');
                    if (elapsed >= 120) releaseMic(mic);
                }, 1000);
            } catch (_) {
                failed();
            }
        }

        function requestClose() {
            if (busy) return;
            const failedEdit = !saving && changed().length && failure.childElementCount;
            if ((session || failedEdit) && !window.confirm(strings.discard)) return;
            cancelTask();
            if (loading || failedEdit) dialog.close();
            else if (!saving && !changed().length) dialog.close();
            else commit(async () => dialog.close());
        }

        function leave() {
            stop();
            if (session?.recorder?.state === 'recording') releaseMic(session);
            else if (session && !session.recorder) cancelTask();
        }

        wordset.onchange = () => reset(wordset.value, filter);
        mode.onchange = () => reset(scope, mode.value);
        dialog.oncancel = event => {
            event.preventDefault();
            if (selected && !busy) cancelTask();
            else requestClose();
        };
        dialog.onclose = () => {
            lifetime.abort();
            request?.abort();
            clearTimeout(saveTimer);
            cancelTask();
            audio.removeAttribute('src');
            audio.load();
            dialog.remove();
            trigger.focus({ preventScroll: true });
        };
        window.addEventListener('resize', () => fields.forEach(item => fit(item.element)), events);
        window.addEventListener('pagehide', leave, events);
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) leave();
            else if (startWhenVisible) playSequence(0);
        }, events);
        window.addEventListener('beforeunload', event => {
            if (saving || busy || changed().length || session) {
                event.preventDefault();
                event.returnValue = true;
            }
        }, events);
        dialog.showModal();
        audio.src = 'data:audio/wav;base64,UklGRnQAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YVAAAACAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgA==';
        audio.play().catch(() => {});
        load(0);
    }

    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-ll-voice-review]');
        if (!trigger) return;
        event.preventDefault();
        if (!document.getElementById('ll-voice-review')) launch(trigger);
    });
})();
