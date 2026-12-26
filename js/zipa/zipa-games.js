(function (window) {
    'use strict';

    const settings = document.currentScript?.id === 'll-zipa-self-check-js'
        ? window.llToolsZipaSelfCheck
        : (window.llToolsZipaGames || window.llToolsZipaSelfCheck);
    const games = window.LLWordsetGames;
    if (!settings || (!settings.selfCheck && !settings.busyPicturesOnly && typeof games?.init !== 'function')) return;

    const site = new URL(window.location.href);
    const base = new URL(settings.assetBase, site);
    if (base.origin !== site.origin) return;
    const version = encodeURIComponent(settings.version);
    const MODES = ['speaking-practice', 'speaking-stack'];
    const CATALOG_TIMEOUT_MS = 20000;
    const DOWNLOAD_TIMEOUT_MS = 180000;
    const ATTEMPT_TIMEOUT_MS = 20000;
    const {text} = settings;

    function asset(path) {
        return new URL(path + '?v=' + version, base);
    }

    async function readResponse(response) {
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.data?.message || text.inferenceFailed);
        return result.data;
    }

    function hostedRequest(action, fields, blob) {
        const body = new FormData();
        body.set('action', action);
        body.set('wordset_id', settings.wordsetId);
        body.set('nonce', settings.nonce);
        for (const [name, value] of Object.entries(fields)) body.set(name, value);
        if (blob) {
            const extension = blob.type.includes('mp4') ? 'm4a' : blob.type.includes('ogg') ? 'ogg'
                : blob.type.includes('wav') ? 'wav' : 'webm';
            body.set('audio', blob, 'speaking-attempt.' + extension);
        }
        return fetch(settings.ajaxUrl, {method: 'POST', body, credentials: 'same-origin'}).then(readResponse);
    }

    function createHostedBridge(entries) {
        const rosters = {};
        for (const [slug, entry] of Object.entries(entries)) {
            if (entry.score_roster_nonce) {
                rosters[slug] = {score_roster: entry.words.map(word => word.id).join(','), score_roster_nonce: entry.score_roster_nonce};
            }
        }
        async function transcribe(blob) {
            const result = await hostedRequest('ll_wordset_zipa_transcribe', {}, blob);
            if (!result.transcript) throw new Error(text.noSpeech);
            return result.transcript;
        }
        return {
            isSpeakingReady: () => true,
            transcribeSpeakingAttempt: transcribe,
            scoreSpeakingAttempt: (run, transcript) => hostedRequest('ll_wordset_zipa_score', {
                ...rosters['speaking-practice'],
                transcript, word_id: Number(run.prompt?.target?.id || 0),
            }),
            scoreSpeakingMatchAttempt: (_run, transcript, activeIds) => hostedRequest('ll_wordset_zipa_score', {
                ...rosters['speaking-stack'],
                transcript, word_ids: activeIds.join(','),
            }),
        };
    }

    function element(tag, content) {
        const node = document.createElement(tag);
        if (content) node.textContent = content;
        return node;
    }

    function announceStatus(container) {
        const message = element('span');
        message.className = 'screen-reader-text';
        message.dataset.llZipaDeviceStatus = '';
        message.setAttribute('role', 'status');
        container.prepend(message);

        return function update(state, label) {
            message.dataset.state = state;
            if (message.textContent !== label) message.textContent = label;
        };
    }

    function showDeckProblem(container) {
        const catalog = container.querySelector('[data-ll-wordset-games-catalog]');
        const problem = element('div');
        const message = element('p');
        message.className = 'll-wordset-game-card__status';
        const retry = element('button', text.retry);
        retry.className = 'll-wordset-games-notice__link';
        retry.type = 'button';
        problem.append(message);

        return function update(state, label, onRetry) {
            if (state !== 'deck-error' && state !== 'unsupported') {
                problem.remove();
                return;
            }
            message.textContent = label;
            retry.onclick = onRetry || null;
            if (onRetry) problem.append(retry);
            (catalog || container).append(problem);
        };
    }

    function catalogCardFeedback(container, cards) {
        if (!cards.length) return showDeckProblem(container);
        const actions = cards.map(card => {
            const status = card.querySelector('[data-ll-wordset-game-status]');
            const play = card.querySelector('[data-ll-wordset-game-launch]');
            const retry = element('button', text.retry);
            retry.className = 'll-wordset-game-card__launch';
            retry.dataset.llWordsetZipaRetry = '';
            retry.type = 'button';
            return {card, status, play, retry};
        });

        return (state, label, onRetry) => {
            const pending = state === 'loading-cards' || state === 'checking-model'
                || state === 'preparing-model' || state === 'loading-model';
            const unavailable = state === 'deck-error' || state === 'unsupported';
            for (const {card, status, play, retry} of actions) {
                const busy = pending && !card.hidden;
                card.toggleAttribute('data-ll-wordset-zipa-pending', busy);
                if (busy) card.setAttribute('aria-busy', 'true');
                else card.removeAttribute('aria-busy');
                if (pending || unavailable) play.disabled = true;
                if (state === 'ready' && !card.hidden) play.disabled = false;
                if (unavailable || state === 'loading-cards') status.textContent = unavailable ? label : '';
                if (unavailable && onRetry) {
                    retry.onclick = onRetry;
                    play.after(retry);
                    play.hidden = true;
                } else if (retry.isConnected) {
                    retry.remove();
                    play.hidden = false;
                }
            }
        };
    }

    function isSupported() {
        return window.isSecureContext && typeof window.Worker === 'function' && !!window.WebAssembly
            && typeof window.MediaRecorder === 'function'
            && !!(window.OfflineAudioContext || window.webkitOfflineAudioContext || window.AudioContext || window.webkitAudioContext)
            && typeof window.navigator.mediaDevices?.getUserMedia === 'function';
    }

    function createRecognizer(update, manifest) {
        let connection = null;
        let failure = null;
        let nextId = 0;
        let audioDecoder;

        function close(current, error) {
            if (connection !== current) return;
            connection = null;
            current.worker.terminate();
            window.clearTimeout(current.initTimer);
            current.rejectReady(error);
            for (const request of current.pending.values()) {
                window.clearTimeout(request.timer);
                request.reject(error);
            }
            current.pending.clear();
        }

        function retryLoad() {
            failure = null;
            prepare().catch(() => {});
        }

        function fail(current) {
            if (connection !== current) return;
            failure = new Error(text.loadFailed);
            close(current, failure);
            update('model-error', text.loadFailed, 0, null, retryLoad);
        }

        function prepare(savedOnly = false) {
            if (connection) return connection.ready;
            if (failure) return Promise.reject(failure);
            let worker;
            try {
                worker = new Worker(asset('runtime/zipa-worker.mjs'), {
                    type: 'module', name: 'll-zipa-device',
                });
            } catch {
                failure = new Error(text.loadFailed);
                update('model-error', text.loadFailed, 0, null, retryLoad);
                return Promise.reject(failure);
            }

            let resolveReady;
            let rejectReady;
            const ready = new Promise((resolve, reject) => { resolveReady = resolve; rejectReady = reject; });
            const current = {worker, ready, rejectReady, pending: new Map()};
            connection = current;
            current.initTimer = window.setTimeout(() => fail(current), DOWNLOAD_TIMEOUT_MS);
            worker.addEventListener('error', event => {
                event.preventDefault();
                fail(current);
            });
            worker.addEventListener('message', ({data}) => {
                if (connection !== current || !data) return;
                if (data.type === 'progress') {
                    if (!savedOnly) {
                        const label = data.phase === 'runtime' ? text.initialize : text.download;
                        update('loading-model', label, data.loaded, data.total);
                    }
                } else if (data.type === 'ready') {
                    current.isReady = true;
                    window.clearTimeout(current.initTimer);
                    update('ready', '');
                    resolveReady(current);
                } else if (data.type === 'error' && data.id === undefined) {
                    if (savedOnly && data.code === 'cache_miss') {
                        close(current, new Error(text.loadFailed));
                        update('waiting', '');
                    } else {
                        fail(current);
                    }
                } else {
                    const job = current.pending.get(data.id);
                    if (!job) return;
                    current.pending.delete(data.id);
                    window.clearTimeout(job.timer);
                    if (job.announce) update('ready', '');
                    const hasTranscriptResponse = data.type === 'result' && typeof data.predicted_ipa === 'string';
                    if (hasTranscriptResponse && data.predicted_ipa.trim()) {
                        job.resolve(data.predicted_ipa);
                    } else {
                        const code = hasTranscriptResponse ? 'empty_transcript' : data.code;
                        const error = new Error(code === 'empty_transcript' ? text.noSpeech : text.inferenceFailed);
                        error.code = code;
                        job.reject(error);
                    }
                }
            });
            if (savedOnly) update('preparing-model', text.initialize);
            else update('loading-model', text.download);
            try {
                worker.postMessage({type: 'init', savedOnly, manifest});
            } catch {
                fail(current);
            }
            return current.ready;
        }

        async function transcribePcm(current, {pcm, sampleRate}, announce, signal) {
            const active = current.pending.values().next().value;
            if (active) await active.settled;
            if (signal?.aborted) return '';
            if (connection !== current || current.pending.size) throw new Error(text.inferenceFailed);

            if (announce) update('processing', text.listening);
            const id = ++nextId;
            let resolve;
            let reject;
            const result = new Promise((success, failure) => {
                resolve = success;
                reject = failure;
            });
            const timer = window.setTimeout(() => fail(current), ATTEMPT_TIMEOUT_MS);
            const settled = result.then(() => {}, () => {});
            current.pending.set(id, {resolve, reject, timer, settled, announce});
            try {
                current.worker.postMessage({type: 'transcribe', id, pcm, sampleRate}, [pcm.buffer]);
            } catch {
                window.clearTimeout(timer);
                current.pending.delete(id);
                if (announce) update('ready', '');
                reject(new Error(text.inferenceFailed));
            }
            return result;
        }

        async function transcribe(blob, signal, announce = true) {
            audioDecoder ||= import(asset('runtime/zipa-audio.mjs').href).catch(() => {
                audioDecoder = null;
                throw new Error(text.decodeFailed);
            });
            const [current, decoder] = await Promise.all([prepare(), audioDecoder]);
            let recording;
            try {
                recording = await decoder.decodeRecording(blob);
            } catch {
                throw new Error(text.decodeFailed);
            }
            return transcribePcm(current, recording, announce, signal);
        }

        window.addEventListener('pagehide', () => {
            if (connection) close(connection, new Error(text.inferenceFailed));
        });
        return {
            prepare,
            transcribe,
            retry(savedOnly) {
                failure = null;
                return prepare(savedOnly);
            },
            async transcribeWindow(recording, signal) {
                return transcribePcm(await prepare(), recording, false, signal);
            },
            isReady: () => !!connection?.isReady,
        };
    }

    function createCardScorer(cards, matcher, spellTranscript) {
        const {createSpanMatcher, normalizeIpa, practiceSimilarity, resolveInactiveCompetitor, scoreIpa} = matcher;
        const byId = new Map(cards.map(card => [card.id, card]));
        const variants = Object.fromEntries(cards.map(card => [card.id, [card.recording_ipa, ...card.ipaVariants]]));
        const spellings = Object.fromEntries(cards.map(card => [card.id, card.title]));

        function resultPayload(result, heard, activeIds, expectedId) {
            const matched = result.matched && activeIds.includes(result.word_id);
            const card = byId.get(expectedId || (matched ? result.word_id : 0));
            const duplicateRepair = result.reason === 'duplicate_consonant_match' || result.reason === 'duplicate_vowel_match';
            return {
                matched,
                word_id: card?.id || null,
                score: matched ? result.score : 0,
                bucket: matched ? result.bucket : 'wrong',
                target_text: card?.recording_ipa || '',
                normalized_target_text: matched ? result.normalized_target_text : '',
                normalized_transcript_text: result.normalized_transcript_text,
                display_target_text: card?.title || '',
                display_transcript_text: matched && duplicateRepair ? card.title : heard,
                display_texts: card?.speaking_display_texts || {},
                best_correct_audio_url: card?.speaking_best_correct_audio_url || '',
                comparison_mode: 'recording_ipa',
                target_field: 'recording_ipa',
                target_label: 'IPA',
                provider: 'embedded_model',
            };
        }

        let locateStack;
        let locatePractice;
        function score(transcript, activeIds, expectedId) {
            const stack = !expectedId;
            const heard = spellTranscript(transcript);
            const result = scoreIpa(transcript, variants, stack, heard, spellings);
            if (result.reason === 'no_match') {
                const locate = stack
                    ? (locateStack ||= createSpanMatcher(variants, spellings, spellTranscript, true))
                    : (locatePractice ||= createSpanMatcher(variants, spellings, spellTranscript, false));
                const spans = locate(transcript);
                const matches = new Map();
                for (const span of spans) {
                    if (!span.result) continue;
                    const resolved = resolveInactiveCompetitor(span.result, activeIds, variants, true);
                    const heardSpan = stack && span.result.bucket === 'close' ? (span.heard ?? '') : span.display;
                    const item = resultPayload(resolved, heardSpan, activeIds, expectedId);
                    if (item.matched && (matches.get(item.word_id)?.score ?? 0) < item.score) matches.set(item.word_id, item);
                }
                if (matches.size) {
                    const ordered = [...matches.values()];
                    return {
                        ...ordered[0],
                        ...(stack ? {matches: ordered} : {}),
                        display_transcript_text: spans.map(span => (stack && span.heard) || span.display).filter(Boolean).join(' '),
                        normalized_transcript_text: result.normalized_transcript_text,
                    };
                }
                if (expectedId && variants[expectedId] && !spans.some(span => span.result)) {
                    const similarity = practiceSimilarity(result.normalized_transcript_text, heard, variants[expectedId], spellings[expectedId]);
                    if (similarity.close) {
                        return resultPayload({...result, matched: true, word_id: expectedId, bucket: 'close',
                            score: similarity.score, reason: 'similarity_match',
                            normalized_target_text: normalizeIpa(variants[expectedId][0])}, heard, activeIds, expectedId);
                    }
                    return {...resultPayload(result, heard, activeIds, expectedId), score: similarity.score};
                }
            }
            return resultPayload(resolveInactiveCompetitor(result, activeIds, variants), heard, activeIds, expectedId);
        }

        return score;
    }

    function createBrowserBridge(entries, matcher, createDisplay, profile, recognizer) {
        const practiceCards = entries['speaking-practice']?.words || [];
        const stackCards = entries['speaking-stack']?.words || [];
        const practice = createCardScorer(practiceCards, matcher, createDisplay(practiceCards, matcher, profile));
        const stack = createCardScorer(stackCards, matcher, createDisplay(stackCards, matcher, profile));
        let windowCapture;
        return {
            isSpeakingReady: () => recognizer.isReady(),
            transcribeSpeakingAttempt: blob => recognizer.transcribe(blob),
            async startSpeakingWindowCapture(stream, audioContext, options) {
                windowCapture ||= import(asset('runtime/zipa-window-capture.mjs').href).catch(() => null);
                const runtime = await windowCapture;
                return runtime?.startSpeakingWindowCapture(stream, audioContext,
                    asset('runtime/zipa-window-input.js').href, recognizer.transcribeWindow, options) ?? null;
            },
            scoreSpeakingAttempt: (run, transcript) => {
                const expectedId = Number(run.prompt?.target?.id || 0);
                return practice(transcript, [expectedId], expectedId);
            },
            scoreSpeakingMatchAttempt: (_run, transcript, activeIds) => stack(transcript, activeIds.map(Number), 0),
        };
    }

    function installDownloadActions(container, recognizer, bytes, levelLaunchButton) {
        const size = text.downloadSize.replace('%s', String(Math.round(bytes / 1000000)));
        const downloadLabel = text.downloadLabel.replace('%s', size);
        let retry;
        let activeDownload;
        const launchSelector = MODES.map(slug => `[data-game-slug="${slug}"]:not([hidden]) [data-ll-wordset-game-launch]`).join(',');
        const buttons = levelLaunchButton ? [levelLaunchButton] : [...container.querySelectorAll(launchSelector)];
        const actions = buttons.map(play => {
            const area = element('div');
            Object.assign(area.style, {
                display: 'inline-flex', flexDirection: 'column', justifyContent: 'center',
                minInlineSize: '120px', minBlockSize: 'var(--ll-game-button-min-height)', gap: '0.4rem',
            });
            const download = element('button');
            download.type = 'button';
            download.className = 'll-wordset-game-card__launch';
            download.dataset.llZipaDeviceDownload = '';
            download.setAttribute('aria-label', downloadLabel);
            const icon = element('span', '↓');
            icon.setAttribute('aria-hidden', 'true');
            Object.assign(icon.style, {
                display: 'inline-block',
                lineHeight: '0.9',
                borderBottom: '1px solid currentColor',
                marginInlineEnd: '0.4em',
            });
            const caption = element('span', size);
            download.append(icon, caption);
            download.addEventListener('click', () => {
                activeDownload = download;
                if (retry) retry();
                else recognizer.prepare().catch(() => {});
            });
            const progress = element('progress');
            Object.assign(progress.style, {
                inlineSize: '100%', blockSize: '0.4rem',
                accentColor: 'var(--ll-game-ink)',
            });
            area.append(download);
            return {
                play, area, download, icon, caption, progress,
                originalDisplay: play.style.getPropertyValue('display'),
                originalPriority: play.style.getPropertyPriority('display'),
            };
        });

        return (state, label, loaded, total, onRetry) => {
            const loading = state === 'loading-model';
            const preparing = state === 'preparing-model';
            // Keep the same catalog button during saved-model startup.
            const keepPlay = state === 'checking-model' || (preparing && !levelLaunchButton);
            retry = onRetry;
            if ((loading || retry) && !activeDownload) activeDownload = actions[0]?.download;
            for (const {play, area, download, icon, caption, progress, originalDisplay, originalPriority} of actions) {
                if (recognizer.isReady()) {
                    const hadFocus = document.activeElement === download;
                    area.remove();
                    progress.remove();
                    play.style.setProperty('display', originalDisplay, originalPriority);
                    play.disabled = false;
                    if (hadFocus) play.focus({preventScroll: true});
                    continue;
                }
                if (keepPlay) {
                    area.remove();
                    progress.remove();
                    play.style.setProperty('display', originalDisplay, originalPriority);
                    play.disabled = true;
                    continue;
                }
                play.style.setProperty('display', 'none', 'important');
                if (!area.isConnected) play.before(area);
                if (preparing) {
                    download.remove();
                } else {
                    if (!download.isConnected) area.prepend(download);
                    const canRetry = !!retry && download === activeDownload;
                    icon.hidden = canRetry;
                    const buttonCaption = canRetry ? text.retry : size;
                    if (caption.textContent !== buttonCaption) caption.textContent = buttonCaption;
                    download.setAttribute('aria-label', canRetry ? `${label} ${text.retry}` : downloadLabel);
                    download.disabled = loading || (!!retry && !canRetry);
                }
                const isDownloadingThisCard = loading && download === activeDownload;
                if (isDownloadingThisCard) {
                    download.setAttribute('aria-busy', 'true');
                } else {
                    download.removeAttribute('aria-busy');
                }
                if (levelLaunchButton && (preparing || isDownloadingThisCard)) {
                    progress.setAttribute('aria-label', label);
                    if (Number.isFinite(total) && total > 0) {
                        progress.max = total;
                        progress.value = loaded;
                    } else {
                        progress.removeAttribute('value');
                    }
                    if (!progress.isConnected) area.append(progress);
                } else {
                    progress.remove();
                }
            }
        };
    }

    if (settings.selfCheck) {
        if (!isSupported()) return;
        let recognizer;
        let initialization;
        function warmup() {
            if (recognizer) return recognizer.prepare(true).catch(() => {});
            if (initialization) return initialization;
            initialization = (async () => {
                const modelAssets = await import(asset('runtime/zipa-model-assets.mjs').href);
                let manifest;
                if (settings.browserModelManifestUrl) {
                    const response = await fetch(new URL(settings.browserModelManifestUrl, site), {
                        credentials: 'omit', redirect: 'error', signal: AbortSignal.timeout(CATALOG_TIMEOUT_MS),
                    });
                    if (!response.ok) return;
                    manifest = await response.json();
                }
                if (!await modelAssets.hasSavedModel(manifest)) return;
                recognizer = createRecognizer(() => {}, manifest);
                await recognizer.prepare(true);
            })().catch(() => {});
            return initialization;
        }
        window.addEventListener('pageshow', event => {
            if (event.persisted && !recognizer) initialization = null;
        });

        window.LLToolsSelfCheckSpeech = {
            warmup,
            async score(blob, word, _category, {signal} = {}) {
                const id = Number(word?.id);
                if (signal?.aborted || !Number.isSafeInteger(id) || id <= 0) return null;
                try {
                    if (!recognizer?.isReady()) await warmup();
                    if (signal?.aborted || !recognizer?.isReady()) return null;

                    const url = new URL(settings.ajaxUrl, site);
                    url.searchParams.set('action', 'll_wordset_zipa_self_check_reference');
                    url.searchParams.set('wordset_id', settings.wordsetId);
                    url.searchParams.set('word_id', id);
                    const [reference, {createZipaMatcher}, {createOrthographicDisplay}] = await Promise.all([
                        fetch(url, {credentials: 'same-origin', cache: 'no-store', signal}).then(readResponse),
                        import(asset('zipa-phonemic-matcher.mjs').href),
                        import(asset('zipa-orthographic-display.mjs').href),
                    ]);
                    if (signal?.aborted || reference.card?.id !== id) return null;

                    const transcript = await recognizer.transcribe(blob, signal).catch(error => {
                        if (error?.code === 'empty_transcript') return '';
                        throw error;
                    });
                    if (signal?.aborted) return null;
                    if (!transcript?.trim()) {
                        return {grade: 'wrong', similarity: 0, heard: '', expected: reference.card.title};
                    }

                    const matcher = createZipaMatcher(reference.matcher);
                    const cards = [reference.card];
                    const compare = createCardScorer(cards, matcher, createOrthographicDisplay(cards, matcher, reference.matcher));
                    const result = compare(transcript, [id], id);
                    return {
                        grade: result.bucket,
                        similarity: result.score,
                        heard: result.display_transcript_text,
                        expected: result.display_target_text
                    };
                } catch {
                    return null;
                }
            },
        };
        return;
    }

    function downloadSize(manifest, assets) {
        const total = Object.values(assets).reduce((size, item) => size + item.size, 0);
        const estimate = manifest?.downloadBytes;
        return Number.isSafeInteger(estimate) && estimate >= 1000000 && estimate <= total ? estimate : total;
    }

    // Word Stack and Busy Pictures can share one on-device worker in the catalog.
    // Model identity comes from the verified files, including the fixed WASM runtime.
    let catalogModel;
    function getCatalogModel(manifest, assets) {
        const id = Object.values(assets).map(item => item.sha256).join(':');
        if (catalogModel?.id !== id) {
            const model = {id, updateGame: null, updatePicture: null};
            model.recognizer = createRecognizer((...params) => {
                model.updateGame?.(...params);
                model.updatePicture?.(...params);
            }, manifest);
            catalogModel = model;
        }
        return catalogModel;
    }

    function busyPictureSpeechReferences(targets) {
        const words = new Map();
        const targetsByWord = new Map();
        const canonicalIds = new Set();

        function add(word, targetId) {
            if (!Number.isSafeInteger(word?.id) || word.id < 1
                || typeof word.recording_ipa !== 'string' || !word.recording_ipa.trim()) return;
            if (!words.has(word.id)) {
                words.set(word.id, {
                    id: word.id, title: word.title || word.label,
                    recording_ipa: word.recording_ipa, ipaVariants: word.ipaVariants || [],
                });
                targetsByWord.set(word.id, new Set());
            }
            targetsByWord.get(word.id).add(targetId);
        }

        for (const target of (Array.isArray(targets) ? targets : []).slice(0, 24)) {
            if (!Number.isSafeInteger(target?.id) || target.id < 1) continue;
            canonicalIds.add(target.id);
            add(target, target.id);
            for (const alias of (Array.isArray(target.voiceAliases) ? target.voiceAliases : []).slice(0, 4)) {
                add(alias, target.id);
            }
        }
        return {words, targetsByWord, canonicalIds};
    }

    function createBusyPicturesSpeech() {
        const rosterDependencies = new WeakMap();

        function getDependencies() {
            const speech = window.llToolsBusyPictures?.speech;
            if (!speech || typeof speech !== 'object' || !isSupported()) return Promise.resolve(null);
            if (rosterDependencies.has(speech)) return rosterDependencies.get(speech);
            const dependencies = (async () => {
                const manifestUrl = speech.modelManifestUrl ? new URL(speech.modelManifestUrl, site) : null;
                if (manifestUrl && manifestUrl.origin !== site.origin) return null;
                const controller = new AbortController();
                const timer = window.setTimeout(() => controller.abort(), CATALOG_TIMEOUT_MS);
                try {
                    const [modelAssets, {createZipaMatcher}, {createOrthographicDisplay}, manifest] = await Promise.all([
                        import(asset('runtime/zipa-model-assets.mjs').href),
                        import(asset('zipa-phonemic-matcher.mjs').href),
                        import(asset('zipa-orthographic-display.mjs').href),
                        manifestUrl ? fetch(manifestUrl, {
                            credentials: 'omit', redirect: 'error', signal: controller.signal,
                        }).then(response => {
                            if (!response.ok) throw new Error(text.loadFailed);
                            return response.json();
                        }) : null,
                    ]);
                    const assets = modelAssets.getModelManifest(manifest);
                    const profile = speech.matcher || {};
                    return {
                        manifest, modelAssets, matcher: createZipaMatcher(profile), profile, createOrthographicDisplay,
                        bytes: downloadSize(manifest, assets),
                        model: getCatalogModel(manifest, assets),
                    };
                } finally {
                    window.clearTimeout(timer);
                }
            })().catch(() => {
                rosterDependencies.delete(speech);
                return null;
            });
            rosterDependencies.set(speech, dependencies);
            return dependencies;
        }

        return {
            async availability() {
                const config = await getDependencies();
                if (!config) return {state: 'unavailable'};
                const saved = config.model.recognizer.isReady() || await config.modelAssets.hasSavedModel(config.manifest);
                return saved ? {state: 'ready'} : {state: 'download', downloadBytes: config.bytes};
            },
            async prepare(onProgress, {download = false} = {}) {
                const config = await getDependencies();
                if (!config) throw new Error(text.unsupported);
                const model = config.model;
                const showProgress = (state, _label, loaded, total) => {
                    if (state === 'loading-model' || state === 'preparing-model') {
                        onProgress?.(total > 0 ? Math.min(1, Math.max(0, loaded / total)) : null);
                    }
                };
                model.updatePicture = showProgress;
                try {
                    // Saved-only startup must never consent to a download on the learner's behalf.
                    await model.recognizer.retry(!download);
                } finally {
                    if (model.updatePicture === showProgress) model.updatePicture = null;
                }
            },
            async match(recording, targets, {signal, expectedId = 0, preferredId = 0} = {}) {
                const config = await getDependencies();
                if (!config?.model.recognizer.isReady() || signal?.aborted) return null;
                const {words, targetsByWord, canonicalIds} = busyPictureSpeechReferences(targets);
                if (!words.size || (expectedId && !words.has(expectedId))) return null;
                let transcript;
                try {
                    transcript = recording instanceof Blob
                        ? await config.model.recognizer.transcribe(recording, signal, false)
                        : await config.model.recognizer.transcribeWindow(recording, signal);
                } catch (error) {
                    if (signal?.aborted || error.code === 'empty_transcript') return null;
                    throw error;
                }
                if (!transcript || signal?.aborted) return null;
                const cards = Array.from(words.values());
                const compare = createCardScorer(cards, config.matcher, config.createOrthographicDisplay(cards, config.matcher, config.profile));
                const result = compare(transcript, expectedId ? [expectedId] : Array.from(words.keys()), expectedId);
                if (!result.matched) return null;

                const wordId = result.word_id;
                const matchingTargets = targetsByWord.get(wordId);
                let id = wordId;
                if (matchingTargets.has(preferredId)) {
                    id = preferredId;
                } else if (!canonicalIds.has(wordId)) {
                    if (matchingTargets.size !== 1) return null;
                    id = matchingTargets.values().next().value;
                }
                const grade = result.bucket;
                return id === wordId ? {id, grade} : {id, grade, aliasId: wordId};
            },
        };
    }

    if (!settings.hosted) window.LLToolsBusyPicturesSpeech = createBusyPicturesSpeech();
    if (settings.busyPicturesOnly) return;

    const initGames = games.init;
    games.init = function initBrowserSpeaking(root, cfg) {
        if (cfg?.view !== 'games' || Number(cfg.wordsetId) !== settings.wordsetId
            || typeof games.useBrowserSpeakingCatalog !== 'function') {
            return initGames.apply(this, arguments);
        }
        const container = root?.querySelector('[data-ll-wordset-games-root]');
        if (!container) return initGames.apply(this, arguments);
        if (container.hasAttribute('data-ll-zipa-device-root')) return games.__ctx;
        const ctx = initGames.call(this, root, {
            ...cfg,
            games: {...cfg.games, browserSpeakingOnly: true},
        });
        if (!ctx) return ctx;
        container.setAttribute('data-ll-zipa-device-root', '');
        const announce = announceStatus(container);
        const cards = [...container.querySelectorAll('[data-ll-wordset-zipa-catalog-card]')];
        const updateCardFeedback = catalogCardFeedback(container, cards);
        const scope = ctx.levelGame;
        const isCurrent = () => root.isConnected && games.__ctx === ctx && (!scope || ctx.levelGame === scope);
        function showAvailableCards(entries) {
            for (const card of cards) card.hidden = !entries[card.dataset.gameSlug];
        }
        let updateActions;
        let currentState;
        let levelReady;
        function update(state, label, loaded, total, onRetry) {
            currentState = state;
            announce(state, label);
            updateCardFeedback(state, label, onRetry);
            if (updateActions) updateActions(state, label, loaded, total, onRetry);
            if (state === 'ready' && levelReady && isCurrent()) levelReady();
        }
        const hosted = settings.hosted && !scope;
        if (!hosted && !isSupported()) {
            update('unsupported', text.unsupported);
            return ctx;
        }

        function requestCatalog(signal) {
            const url = new URL(settings.ajaxUrl, site);
            url.searchParams.set('action', 'll_wordset_zipa_catalog');
            url.searchParams.set('wordset_id', settings.wordsetId);
            if (hosted) {
                url.searchParams.set('hosted', '1');
                url.searchParams.set('nonce', settings.nonce);
            }
            return fetch(url, {credentials: 'same-origin', cache: 'no-store', signal}).then(readResponse);
        }

        function installCatalogRefresh(makeBridge) {
            if (scope || !ctx.isLoggedIn) return;
            ctx.refreshBrowserSpeakingCatalog = async function (launch) {
                const controller = new AbortController();
                launch.request = controller;
                const timer = window.setTimeout(() => controller.abort(), CATALOG_TIMEOUT_MS);
                try {
                    const config = await requestCatalog(controller.signal);
                    if (!isCurrent() || ctx.pendingLaunch !== launch) throw new Error(text.missingCards);
                    if (!config.games || typeof config.games !== 'object'
                        || !games.useBrowserSpeakingCatalog(ctx, config.games, makeBridge(config), config.stackCapture, true)) {
                        throw new Error(text.missingCards);
                    }
                    showAvailableCards(ctx.browserSpeakingEntries);
                } finally {
                    window.clearTimeout(timer);
                }
            };
        }

        const loadCards = async (levelEntry) => {
            update('loading-cards', text.loadingCards);
            const controller = new AbortController();
            let timer;
            const deadline = new Promise((_, reject) => {
                timer = window.setTimeout(() => {
                    controller.abort();
                    reject(new Error(text.missingCards));
                }, CATALOG_TIMEOUT_MS);
            });
            try {
                let config;
                if (scope) {
                    if (levelEntry?.slug !== scope.slug || !levelEntry.zipa) throw new Error(text.missingCards);
                    config = {...levelEntry.zipa, games:{[scope.slug]:levelEntry}};
                } else {
                    config = await Promise.race([requestCatalog(controller.signal), deadline]);
                }
                if (!isCurrent()) return;
                const entries = config.games;
                if (!entries || typeof entries !== 'object') throw new Error(text.missingCards);
                if (!Object.keys(entries).length) {
                    showAvailableCards(entries);
                    update('waiting', '');
                    return;
                }
                if (hosted) {
                    if (!games.useBrowserSpeakingCatalog(ctx, entries, createHostedBridge(entries), config.stackCapture)) throw new Error(text.missingCards);
                    installCatalogRefresh(fresh => createHostedBridge(fresh.games));
                    showAvailableCards(ctx.browserSpeakingEntries);
                    update('ready', '');
                    return;
                }
                const manifestRequest = config.browserModelManifestUrl
                    ? fetch(new URL(config.browserModelManifestUrl, site), {
                        credentials: 'omit', redirect: 'error', signal: controller.signal,
                    }).then(response => {
                        if (!response.ok) throw new Error(text.loadFailed);
                        return response.json();
                    }) : null;
                const dependencies = Promise.all([
                    import(asset('zipa-phonemic-matcher.mjs').href),
                    import(asset('zipa-orthographic-display.mjs').href),
                    import(asset('runtime/zipa-model-assets.mjs').href),
                    manifestRequest,
                ]);
                const [{createZipaMatcher}, {createOrthographicDisplay}, modelAssets, manifest] = await Promise.race([dependencies, deadline]);
                if (!isCurrent()) return;
                const assets = modelAssets.getModelManifest(manifest);
                const downloadBytes = downloadSize(manifest, assets);
                let recognizer;
                if (scope) {
                    recognizer = createRecognizer(update, manifest);
                } else {
                    const model = getCatalogModel(manifest, assets);
                    model.updateGame = update;
                    recognizer = model.recognizer;
                }
                const makeBridge = deck => createBrowserBridge(deck.games, createZipaMatcher(deck.matcher), createOrthographicDisplay, deck.matcher, recognizer);
                if (!games.useBrowserSpeakingCatalog(ctx, entries, makeBridge(config), config.stackCapture)) throw new Error(text.missingCards);
                installCatalogRefresh(makeBridge);
                showAvailableCards(ctx.browserSpeakingEntries);
                updateActions = installDownloadActions(container, recognizer, downloadBytes, scope && ctx.$overlayPrimary.get(0));
                const ready = scope ? new Promise(resolve => { levelReady = resolve; }) : null;
                async function restoreSavedModel(limit) {
                    if (recognizer.isReady()) {
                        update('ready', '');
                        return;
                    }
                    update('checking-model', '');
                    const check = modelAssets.hasSavedModel(manifest);
                    const saved = await (limit ? Promise.race([check, limit]).catch(() => false) : check);
                    if (!isCurrent() || currentState !== 'checking-model') return;
                    if (saved) recognizer.prepare(true).catch(() => {});
                    else update('waiting', '');
                }
                window.addEventListener('pageshow', event => {
                    if (event.persisted && !recognizer.isReady() && currentState !== 'model-error') restoreSavedModel();
                });
                await restoreSavedModel(deadline);
                if (ready) {
                    // The deck is ready. Choosing whether to download the model has no request deadline.
                    window.clearTimeout(timer);
                    await ready;
                }
            } catch (error) {
                if (scope) throw error;
                if (isCurrent()) update('deck-error', text.missingCards, 0, null, loadCards);
            } finally {
                window.clearTimeout(timer);
                controller.abort();
            }
        };
        if (scope) ctx.prepareLevelSpeaking = loadCards;
        else loadCards();
        return ctx;
    };
})(window);
