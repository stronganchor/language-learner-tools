(function (root) {
    'use strict';

    if (root.LLToolsOptionConflicts) {
        return;
    }

    function normalizeWordId(value) {
        const parsed = parseInt(value, 10);
        return parsed > 0 ? parsed : 0;
    }

    function extractMaskedImageAttachmentId(rawUrl) {
        const url = String(rawUrl || '').trim();
        if (!url) {
            return 0;
        }

        const directMatch = url.match(/[?&]lltools-img=(\d+)/i);
        if (directMatch && directMatch[1]) {
            return normalizeWordId(directMatch[1]);
        }

        if (typeof URL === 'function') {
            try {
                const baseHref = (root.location && root.location.href) ? root.location.href : 'http://localhost/';
                const parsed = new URL(url, baseHref);
                return normalizeWordId(parsed.searchParams.get('lltools-img'));
            } catch (_) {
                return 0;
            }
        }

        return 0;
    }

    function getWordImageIdentity(word) {
        if (!word || typeof word !== 'object') {
            return '';
        }

        const explicitAttachmentId = normalizeWordId(word.answer_image_attachment_id || word.option_image_attachment_id);
        if (explicitAttachmentId > 0) {
            return 'attachment:' + String(explicitAttachmentId);
        }

        const raw = String(word.answer_image || word.option_image || word.image || '').trim();
        if (!raw) {
            return '';
        }

        const attachmentId = extractMaskedImageAttachmentId(raw);
        if (attachmentId > 0) {
            return 'attachment:' + String(attachmentId);
        }

        return 'url:' + raw.split('#')[0];
    }

    function normalizeImageHash(value) {
        const hash = String(value || '').trim().toLowerCase();
        return /^[a-f0-9]{16}$/.test(hash) ? hash : '';
    }

    function imageHashHamming(leftHash, rightHash) {
        const left = normalizeImageHash(leftHash);
        const right = normalizeImageHash(rightHash);
        if (!left || !right || left.length !== right.length) {
            return Number.MAX_SAFE_INTEGER;
        }

        const popcount = [0, 1, 1, 2, 1, 2, 2, 3, 1, 2, 2, 3, 2, 3, 3, 4];
        let distance = 0;
        for (let index = 0; index < left.length; index += 1) {
            distance += popcount[parseInt(left.charAt(index), 16) ^ parseInt(right.charAt(index), 16)] || 0;
        }
        return distance;
    }

    function getOptionImageSourceWordId(word) {
        return normalizeWordId(word && (word.option_image_source_word_id || word.answer_word_id || word.id));
    }

    function allowsSimilarImagePair(word, otherWord) {
        const otherSourceId = getOptionImageSourceWordId(otherWord);
        if (!otherSourceId || !word || !Array.isArray(word.option_similar_image_allowed_ids)) {
            return false;
        }
        return word.option_similar_image_allowed_ids.some(function (id) {
            return normalizeWordId(id) === otherSourceId;
        });
    }

    function wordsHaveSimilarOptionImages(leftWord, rightWord) {
        const leftHash = normalizeImageHash(leftWord && leftWord.option_image_hash);
        const rightHash = normalizeImageHash(rightWord && rightWord.option_image_hash);
        if (!leftHash || !rightHash) {
            return false;
        }

        const leftThreshold = Math.max(0, parseInt(leftWord && leftWord.option_image_hash_threshold, 10) || 0);
        const rightThreshold = Math.max(0, parseInt(rightWord && rightWord.option_image_hash_threshold, 10) || 0);
        const threshold = Math.max(leftThreshold, rightThreshold);
        if (imageHashHamming(leftHash, rightHash) > threshold) {
            return false;
        }
        if (allowsSimilarImagePair(leftWord, rightWord) || allowsSimilarImagePair(rightWord, leftWord)) {
            return false;
        }
        return true;
    }

    function normalizeTextForComparison(text) {
        const base = (text === null || text === undefined) ? '' : String(text).trim();
        if (!base) {
            return '';
        }

        const prepared = base.replace(/[I\u0130]/g, function (ch) {
            return ch === 'I' ? '\u0131' : 'i';
        });

        let lowered = prepared;
        try {
            lowered = prepared.toLocaleLowerCase('tr');
        } catch (_) {
            lowered = prepared.toLowerCase();
        }

        return lowered.replace(/\u0307/g, '');
    }

    function normalizeRecordingTypeKey(value) {
        return String(value || '')
            .trim()
            .toLowerCase()
            .replace(/[\s_]+/g, '-')
            .replace(/[^a-z0-9-]/g, '');
    }

    // Labels may be translations or Turkish elicitation prompts, even on a Zazaki site.
    // Use an already available isolation or an unambiguous, translated target.
    function isTargetTitle(word, wordsetId) {
        const zza = root.LLZazaki;
        const title = String(word && word.title || '').trim();
        if (!zza || !title) return false;
        const translation = String(word.translation || '').trim();
        const ids = wordsetId ? [wordsetId] : word.wordset_ids?.length
            ? word.wordset_ids : (word.wordset_id ? [word.wordset_id] : root.llToolsFlashcardsData?.wordsetIds);
        const key = normalizeTextForComparison(title.normalize('NFC'));
        if (translation && key !== normalizeTextForComparison(translation.normalize('NFC'))
            && Array.isArray(ids) && ids.length && ids.every(id => zza.isTargetWordset(Number(id)))) {
            return true;
        }
        const isolation = word.recording_texts_by_type?.isolation;
        const matches = value => value && key === normalizeTextForComparison(String(value).normalize('NFC'));
        return !!matches(isolation) || !!matches(word.self_check_reference?.text)
            || !!(word.speaking_target_field && matches(word.recording_text))
            || (Array.isArray(word.audio_files) && word.audio_files.some(file =>
                file?.recording_type === 'isolation' && matches(file.recording_text)));
    }

    function displayWordText(word, value, wordsetId) {
        if (!root.LLZazaki || !value || value !== String(word?.title || '').trim()) return value;
        return isTargetTitle(word, wordsetId) ? root.LLZazaki.display(value) : value;
    }

    function getNormalizedWordTitle(word) {
        if (!word || typeof word !== 'object') {
            return '';
        }

        return normalizeTextForComparison(word.title);
    }

    function displayedTitleKey(word, sourceKey) {
        return isTargetTitle(word)
            ? root.LLZazaki.lower(root.LLZazaki.display(String(word.title).trim()))
            : sourceKey;
    }

    function getNormalizedWordTranslation(word) {
        if (!word || typeof word !== 'object') {
            return '';
        }

        return normalizeTextForComparison(word.translation);
    }

    function getNormalizedRecordingTextForType(word, recordingType) {
        const typeKey = normalizeRecordingTypeKey(recordingType);
        if (!word || typeof word !== 'object' || !typeKey) {
            return '';
        }

        const textMap = (word.recording_texts_by_type && typeof word.recording_texts_by_type === 'object')
            ? word.recording_texts_by_type
            : null;
        if (textMap) {
            const mapKeys = Object.keys(textMap);
            for (let i = 0; i < mapKeys.length; i += 1) {
                if (normalizeRecordingTypeKey(mapKeys[i]) !== typeKey) {
                    continue;
                }
                return normalizeTextForComparison(textMap[mapKeys[i]]);
            }
        }

        const audioFiles = Array.isArray(word.audio_files) ? word.audio_files : [];
        for (let i = 0; i < audioFiles.length; i += 1) {
            const entry = audioFiles[i] || {};
            if (normalizeRecordingTypeKey(entry.recording_type) !== typeKey) {
                continue;
            }
            const normalized = normalizeTextForComparison(entry.recording_text || '');
            if (normalized) {
                return normalized;
            }
        }

        return '';
    }

    function getPromptRecordingTypeBlockedIds(word, recordingType) {
        const typeKey = normalizeRecordingTypeKey(recordingType);
        const map = (word && typeof word === 'object' && word.option_blocked_ids_by_recording_type && typeof word.option_blocked_ids_by_recording_type === 'object')
            ? word.option_blocked_ids_by_recording_type
            : null;
        if (!typeKey || !map) {
            return [];
        }

        const keys = Object.keys(map);
        for (let i = 0; i < keys.length; i += 1) {
            if (normalizeRecordingTypeKey(keys[i]) !== typeKey) {
                continue;
            }
            return Array.isArray(map[keys[i]]) ? map[keys[i]] : [];
        }

        return [];
    }

    function wordHasBlockedId(word, otherId) {
        if (!word || !otherId || !Array.isArray(word.option_blocked_ids)) {
            return false;
        }

        return word.option_blocked_ids.some(function (id) {
            return normalizeWordId(id) === otherId;
        });
    }

    function wordHasPromptRecordingTypeBlockedId(word, otherId, recordingType) {
        if (!word || !otherId) {
            return false;
        }

        return getPromptRecordingTypeBlockedIds(word, recordingType).some(function (id) {
            return normalizeWordId(id) === otherId;
        });
    }

    function findPromptAudioEntry(word, url, recordingType) {
        const source = String(url || '').trim();
        const type = normalizeRecordingTypeKey(recordingType);
        if (!source || !word || !Array.isArray(word.audio_files)) {
            return null;
        }
        const audio = root.FlashcardAudio;
        const normalizeUrl = audio && audio.normalizeUrlToPageOrigin;
        const normalizedSource = normalizeUrl ? normalizeUrl(source) : source;
        return word.audio_files.find(function (entry) {
            if (!entry || (type && normalizeRecordingTypeKey(entry.recording_type) !== type)) return false;
            const entryUrl = String(entry.url || '').trim();
            return entryUrl === source || (normalizeUrl && normalizeUrl(entryUrl) === normalizedSource);
        }) || null;
    }

    function matchesBlockedOptionImage(blocked, word) {
        const imageKeys = word && word.option_image_keys;
        return Array.isArray(blocked) && Array.isArray(imageKeys) && imageKeys.some(function (identity) {
            return blocked.includes(identity);
        });
    }

    function promptAudioBlocksOption(promptAudio, word, imageOptions) {
        if (!promptAudio || !word) {
            return false;
        }
        return wordHasBlockedId(promptAudio, normalizeWordId(word.id))
            || wordHasBlockedId(promptAudio, normalizeWordId(word.answer_word_id))
            || (imageOptions && matchesBlockedOptionImage(promptAudio.option_blocked_image_keys, word));
    }

    function wordBlocksOptionImage(word, otherWord, recordingType) {
        const blocks = word && word.option_blocked_image_keys;
        return !!blocks && (matchesBlockedOptionImage(blocks[''], otherWord)
            || (recordingType !== '' && matchesBlockedOptionImage(blocks[recordingType], otherWord)));
    }

    function wordsHaveBlockedOptionImages(leftWord, rightWord, recordingType) {
        const type = normalizeRecordingTypeKey(recordingType);
        return wordBlocksOptionImage(leftWord, rightWord, type)
            || wordBlocksOptionImage(rightWord, leftWord, type);
    }

    function wordsConflictForOptions(leftWord, rightWord, context) {
        const leftId = normalizeWordId(leftWord && leftWord.id);
        const rightId = normalizeWordId(rightWord && rightWord.id);
        if (!leftId || !rightId || leftId === rightId) {
            return false;
        }

        if (wordHasBlockedId(leftWord, rightId) || wordHasBlockedId(rightWord, leftId)) {
            return true;
        }

        const leftTitle = getNormalizedWordTitle(leftWord);
        const rightTitle = getNormalizedWordTitle(rightWord);
        if (leftTitle && leftTitle === rightTitle) {
            return true;
        }
        // A missing translation can leave just one copy of a title in its original
        // alphabet. Keep the source check above, then exclude new visual collisions.
        if (leftTitle && rightTitle && root.LLZazaki?.isBedirxan()
            && displayedTitleKey(leftWord, leftTitle) === displayedTitleKey(rightWord, rightTitle)) {
            return true;
        }

        const leftTranslation = getNormalizedWordTranslation(leftWord);
        const rightTranslation = getNormalizedWordTranslation(rightWord);
        if (leftTranslation && leftTranslation === rightTranslation) {
            return true;
        }

        const promptRecordingType = normalizeRecordingTypeKey(context && context.promptRecordingType);
        if (context && context.imageOptions && wordsHaveBlockedOptionImages(leftWord, rightWord, promptRecordingType)) {
            return true;
        }
        if (promptRecordingType) {
            if (
                wordHasPromptRecordingTypeBlockedId(leftWord, rightId, promptRecordingType)
                || wordHasPromptRecordingTypeBlockedId(rightWord, leftId, promptRecordingType)
            ) {
                return true;
            }

            const leftPromptText = getNormalizedRecordingTextForType(leftWord, promptRecordingType);
            const rightPromptText = getNormalizedRecordingTextForType(rightWord, promptRecordingType);
            if (leftPromptText && leftPromptText === rightPromptText) {
                return true;
            }
        }

        const leftImage = getWordImageIdentity(leftWord);
        const rightImage = getWordImageIdentity(rightWord);
        if (leftImage && leftImage === rightImage) {
            return true;
        }

        return wordsHaveSimilarOptionImages(leftWord, rightWord);
    }

    root.LLToolsOptionConflicts = {
        isTargetTitle,
        displayWordText,
        normalizeWordId: normalizeWordId,
        extractMaskedImageAttachmentId: extractMaskedImageAttachmentId,
        getWordImageIdentity: getWordImageIdentity,
        normalizeImageHash: normalizeImageHash,
        imageHashHamming: imageHashHamming,
        getOptionImageSourceWordId: getOptionImageSourceWordId,
        wordsHaveSimilarOptionImages: wordsHaveSimilarOptionImages,
        normalizeTextForComparison: normalizeTextForComparison,
        normalizeRecordingTypeKey: normalizeRecordingTypeKey,
        getNormalizedRecordingTextForType: getNormalizedRecordingTextForType,
        wordHasBlockedId: wordHasBlockedId,
        wordHasPromptRecordingTypeBlockedId: wordHasPromptRecordingTypeBlockedId,
        findPromptAudioEntry: findPromptAudioEntry,
        promptAudioBlocksOption: promptAudioBlocksOption,
        wordsHaveBlockedOptionImages: wordsHaveBlockedOptionImages,
        wordsConflictForOptions: wordsConflictForOptions
    };
})(window);
