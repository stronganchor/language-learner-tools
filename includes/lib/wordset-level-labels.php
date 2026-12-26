<?php
if (!defined('ABSPATH')) {
    exit;
}

function ll_tools_wordset_level_labels(): array {
    return [
        /* translators: %d: curriculum level number */
        'level' => __('Level %d', 'll-tools-text-domain'),
        'allLessons' => __('All lessons', 'll-tools-text-domain'),
        'allLevels' => __('Back to levels', 'll-tools-text-domain'),
        /* translators: %d: curriculum level number */
        'continueLevel' => __('Continue Level %d', 'll-tools-text-domain'),
        'browse' => __('Browse lessons', 'll-tools-text-domain'),
        'levelLessons' => __('Lessons in this level', 'll-tools-text-domain'),
        'seeAll' => __('See all lessons', 'll-tools-text-domain'),
        'back' => __('Back', 'll-tools-text-domain'),
        'more' => __('Show more lessons', 'll-tools-text-domain'),
        'learn' => __('Learn', 'll-tools-text-domain'),
        'practice' => __('Practice', 'll-tools-text-domain'),
        'reviewAll' => _x('Review', 'daily vocabulary action', 'll-tools-text-domain'),
        'roundSize' => __('Words this round', 'll-tools-text-domain'),
        'leastRecent' => __('Least recently studied', 'll-tools-text-domain'),
        'complete' => __('Level mastered', 'll-tools-text-domain'),
        'completeHelp' => __("You've learned all the words in this level.", 'll-tools-text-domain'),
        /* translators: %d: number of words due for review */
        'due' => __('Due for review (%d)', 'll-tools-text-domain'),
        'stats' => __('Level details', 'll-tools-text-domain'),
        /* translators: 1: number of learned words, 2: total words in the level. */
        'progressCount' => __('%1$d / %2$d learned', 'll-tools-text-domain'),
        'dueLabel' => __('Due for review', 'll-tools-text-domain'),
        'dueHelp' => __('These words are due because your review interval has passed.', 'll-tools-text-domain'),
        'mastered' => __('Learned', 'll-tools-text-domain'),
        'working' => __('In progress', 'll-tools-text-domain'),
        'unseen' => __('New', 'll-tools-text-domain'),
        'hard' => __('Hard', 'll-tools-text-domain'),
        'starred' => __('Starred', 'll-tools-text-domain'),
        'hardHelp' => __('Your quiz answers show that these words need more practice.', 'll-tools-text-domain'),
        'starredHelp' => __('These are the words you starred in this level.', 'll-tools-text-domain'),
        'words' => __('Words', 'll-tools-text-domain'),
        'lessons' => __('Lessons', 'll-tools-text-domain'),
        'lastStudy' => __('Last studied', 'll-tools-text-domain'),
        'never' => __('No activity yet', 'll-tools-text-domain'),
        'interval' => __('How often do you want to review words in this level?', 'll-tools-text-domain'),
        'days' => __('days', 'll-tools-text-domain'),
        'intervalHelp' => __('The interval starts again each time you study a word.', 'll-tools-text-domain'),
        'saving' => __('Saving…', 'll-tools-text-domain'),
        'saved' => __('Saved', 'll-tools-text-domain'),
        'loading' => __('Loading progress…', 'll-tools-text-domain'),
        'error' => __('Could not load progress.', 'll-tools-text-domain'),
        'launchError' => __('Could not start this activity.', 'll-tools-text-domain'),
        'saveError' => __('Could not save this interval.', 'll-tools-text-domain'),
        'retry' => __('Retry', 'll-tools-text-domain'),
        'dailyRemaining' => __("Today's goal", 'll-tools-text-domain'),
        'dailyGoals' => __("Today's goals", 'll-tools-text-domain'),
        'dailyGoalsComplete' => __('All daily goals complete!', 'll-tools-text-domain'),
        'goalComplete' => __('Completed', 'll-tools-text-domain'),
        /* translators: 1: number of words studied today, 2: daily goal in words. */
        'goalProgress' => __('%1$d of %2$d', 'll-tools-text-domain'),
        'practiceLearned' => __('Practice learned words', 'll-tools-text-domain'),
        'orthography' => __('Review transcriptions', 'll-tools-text-domain'),
        'orthographyText' => __('Transcription', 'll-tools-text-domain'),
        'orthographyReplay' => __('Replay recording', 'll-tools-text-domain'),
        'orthographyApprove' => __('Approve', 'll-tools-text-domain'),
        'orthographySkip' => __('Skip', 'll-tools-text-domain'),
        'orthographyUndo' => __('Undo last approval', 'll-tools-text-domain'),
        'orthographyUndone' => __('Approval undone.', 'll-tools-text-domain'),
        'orthographyUndoError' => __('Could not undo the approval.', 'll-tools-text-domain'),
        'orthographyLoading' => __('Loading transcription…', 'll-tools-text-domain'),
        'orthographyEmpty' => __('No transcriptions to review.', 'll-tools-text-domain'),
        'orthographyLoadError' => __('Could not load the next transcription.', 'll-tools-text-domain'),
        'orthographySaveError' => __('Could not save the transcription.', 'll-tools-text-domain'),
        'orthographyPlayError' => __('Could not play the recording.', 'll-tools-text-domain'),
        'orthographyRequired' => __('Enter a transcription to approve it.', 'll-tools-text-domain'),
        'close' => __('Close', 'll-tools-text-domain'),
        'focusLearned' => _x('Learned words', 'recommended level activity focus', 'll-tools-text-domain'),
        'focusWorking' => __('Words in progress', 'll-tools-text-domain'),
        'focusNew' => __('New words', 'll-tools-text-domain'),
        'focusHard' => __('Hard words', 'll-tools-text-domain'),
        'focusStarred' => __('Starred words', 'll-tools-text-domain'),
        'focusMixed' => __('New and in progress', 'll-tools-text-domain'),
        /* translators: %d: number of words in the activity. */
        'wordCount' => __('%d words', 'll-tools-text-domain'),
    ];
}

/** Name the focus of a multi-lesson practice round, leaving out supporting words. */
function ll_tools_wordset_level_practice_label(array $counts): string {
    $new = (int) ($counts['unseen'] ?? 0);
    $working = (int) ($counts['working'] ?? 0) + (int) ($counts['hard'] ?? 0);
    $learned = (int) ($counts['mastered'] ?? 0);
    if ($new && $working) {
        return __('New and in progress', 'll-tools-text-domain');
    }
    if ($new) {
        /* translators: %d: number of new words in this practice round. */
        return sprintf(_n('%d new word', '%d new words', $new, 'll-tools-text-domain'), $new);
    }
    if ($working) {
        /* translators: %d: number of words still in progress in this practice round. */
        return sprintf(_n('%d word in progress', '%d words in progress', $working, 'll-tools-text-domain'), $working);
    }
    if ($learned) {
        /* translators: %d: number of already learned words in this practice round. */
        return sprintf(_n('%d learned word', '%d learned words', $learned, 'll-tools-text-domain'), $learned);
    }
    return '';
}

/** Localize the full activity size, including any supporting words. */
function ll_tools_wordset_level_activity_word_count(int $count): string {
    if ($count <= 0) {
        return '';
    }
    /* translators: %d: number of words in the activity. */
    return sprintf(_n('%d word', '%d words', $count, 'll-tools-text-domain'), $count);
}
