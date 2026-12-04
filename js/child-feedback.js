(function (root) {
    'use strict';

    const ageRange = root.llToolsChildFeedbackAge;
    const isChild = ['0-4', '5-9', '10+'].includes(ageRange);

    const doc = root.document;
    const reducedMotion = root.matchMedia('(prefers-reduced-motion: reduce)');
    const AudioContext = root.AudioContext || root.webkitAudioContext;
    // Each note specifies frequency in Hz, delay, length, and peak gain.
    const cues = new Map(Object.entries({
        avatar: [[523, 0, .13, .076], [784, .075, .18, .065]],
        coin: [[880, 0, .08, .058], [1319, .065, .14, .052]],
        quizComplete: [[523, 0, .17, .088], [659, .095, .18, .084], [784, .19, .25, .081]],
        victory: [[659, 0, .18, .09], [784, .09, .22, .087], [1175, .18, .32, .074]],
        lessonStar: [[659, 0, .25, .11], [784, .105, .25, .11], [1047, .21, .35, .10]],
        lessonMastered: [[523, 0, .24, .088], [659, .085, .24, .09], [784, .17, .30, .089], [1047, .27, .32, .088]],
        dailyGoal: [[659, 0, .13, .075], [988, .08, .18, .07]],
    }));
    let audioContext;
    let playing;
    let busyUntil = 0;

    function unlock(event) {
        if (!event.isTrusted || doc.hidden || !AudioContext) return;
        try {
            audioContext ??= new AudioContext();
            if (audioContext.state === 'suspended' || audioContext.state === 'interrupted') {
                audioContext.resume().catch(() => {});
            }
        } catch (_) { /* Visual feedback is available without Web Audio. */ }
    }
    doc.addEventListener('click', unlock, true);
    doc.addEventListener('keydown', unlock, true);

    function stopCue() {
        if (!playing || audioContext.currentTime >= busyUntil) return;
        playing.gain.setTargetAtTime(0, audioContext.currentTime, .012);
    }

    doc.addEventListener('play', event => {
        if (event.target instanceof root.HTMLMediaElement && !event.target.muted && event.target.volume > 0) stopCue();
    }, true);
    doc.addEventListener('visibilitychange', () => {
        if (doc.hidden) stopCue();
    });

    function play(cue) {
        const notes = cues.get(cue);
        if (!notes || doc.hidden || audioContext?.state !== 'running' || audioContext.currentTime < busyUntil
            || Array.from(doc.querySelectorAll('audio, video')).some(
                media => !media.paused && !media.ended && !media.muted && media.volume > 0
            )) return 0;

        const start = audioContext.currentTime;
        const duration = Math.max(...notes.map(([, delay, length]) => delay + length));
        try {
            const output = audioContext.createGain();
            output.connect(audioContext.destination);
            busyUntil = start + duration;
            playing = output;
            for (const [pitch, delay, length, peak] of notes) {
                const at = start + delay;
                const note = audioContext.createOscillator();
                const envelope = audioContext.createGain();
                note.type = 'sine';
                note.frequency.setValueAtTime(pitch, at);
                envelope.gain.setValueAtTime(.001, at);
                envelope.gain.exponentialRampToValueAtTime(peak, at + .016);
                envelope.gain.exponentialRampToValueAtTime(.001, at + length);
                note.connect(envelope);
                envelope.connect(output);
                if (delay + length === duration) {
                    note.onended = () => {
                        output.disconnect();
                        if (playing === output) playing = null;
                    };
                }
                note.start(at);
                note.stop(at + length);
            }
            return Math.ceil(duration * 1000);
        } catch (_) {
            stopCue();
            return 0;
        }
    }

    function playDailyGoal(allComplete) {
        if (audioContext?.state !== 'running' || doc.hidden) return;
        const cue = allComplete ? 'lessonMastered' : 'dailyGoal';
        const remaining = busyUntil - audioContext.currentTime;
        if (remaining > 0) {
            // Let the quiz completion chime finish before playing the goal cue.
            root.setTimeout(() => play(cue), Math.ceil(remaining * 1000) + 20);
        } else {
            play(cue);
        }
    }

    if (isChild) root.LLToolsChildFeedback = {ageRange, play, stop: stopCue, motionAllowed: () => !reducedMotion.matches};
    root.LLToolsDailyGoalFeedback = {play: playDailyGoal};
})(window);
