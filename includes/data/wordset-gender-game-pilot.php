<?php
defined('ABSPATH') || exit;
// Bingöl Merkez pilot. Reviewed question clips use the same speaker and noun + ho/ha + ça da frame.
// Mask timestamps in the source clips were checked against the isolation recordings and reviewed IPA.
// Each question ID precedes its noun resume, agreement cut start, and agreement cut end in source seconds.
// 3853 (.715, .695, 1.061), 3873 (.554, .540, .805), 3890 (.698, .655, .997).
// 3861 (.519, .500, .856), 3865 (.535, .520, .806), 3868 (.665, .635, .977).
// Both masks insert 110 ms of silence after the tone before resuming the recorded speech.
return [
    'wordset_id' => 7970,
    'category_id' => 8189,
    // Starts at the checked 0.520s agreement cutoff in 3865-agreement.
    'question_cloze_tail' => 'media/game-gender/question-cloze-tail.mp3',
    // Natural agreement syllables from these source questions, with matched level and padding.
    // Perde (3873): 0.554–0.764s. Masa (3865): 0.532–0.744s.
    'agreement_choices' => [
        'question' => [
            'masculine' => ['word_id' => 3870, 'text' => 'ho', 'clip' => 'media/game-gender/agreement-ho.mp3'],
            'feminine' => ['word_id' => 3862, 'text' => 'ha', 'clip' => 'media/game-gender/agreement-ha.mp3'],
        ],
    ],
    'items' => [
        [
            'word_id' => 3849,
            'gender' => 'masculine',
            'frame' => 'question',
            'isolation_audio_id' => 4167,
            'sentence_audio_id' => 3853,
            'source_audio_path' => '/wp-content/uploads/2025/11/Anahtar_question_3853_1763647558.mp3',
            'sentence_text' => 'Mefte ho ça da',
            'alternate_text' => 'Mefte ha ça da',
            'noun_masked_text' => '{blank} ho ça da',
            'noun_clip' => 'media/game-gender/3853-noun.mp3',
            'agreement_clip' => 'media/game-gender/3853-agreement.mp3',
        ],
        [
            'word_id' => 3870,
            'gender' => 'masculine',
            'frame' => 'question',
            'isolation_audio_id' => 3871,
            'sentence_audio_id' => 3873,
            'source_audio_path' => '/wp-content/uploads/2025/11/Perdeler_question_3873_1763647537.mp3',
            'sentence_text' => 'Perde ho ça da',
            'alternate_text' => 'Perde ha ça da',
            'noun_masked_text' => '{blank} ho ça da',
            'noun_clip' => 'media/game-gender/3873-noun.mp3',
            'agreement_clip' => 'media/game-gender/3873-agreement.mp3',
        ],
        [
            'word_id' => 3887,
            'gender' => 'masculine',
            'frame' => 'question',
            'isolation_audio_id' => 3888,
            'sentence_audio_id' => 3890,
            'source_audio_path' => '/wp-content/uploads/2025/11/Telefon_question_3890_1763647520.mp3',
            'sentence_text' => 'Telefun ho ça da',
            'alternate_text' => 'Telefun ha ça da',
            'noun_masked_text' => '{blank} ho ça da',
            'noun_clip' => 'media/game-gender/3890-noun.mp3',
            'agreement_clip' => 'media/game-gender/3890-agreement.mp3',
        ],
        [
            'word_id' => 3858,
            'gender' => 'feminine',
            'frame' => 'question',
            'isolation_audio_id' => 3859,
            'sentence_audio_id' => 3861,
            'source_audio_path' => '/wp-content/uploads/2025/11/Lamba_question_3861_1763647549.mp3',
            'sentence_text' => 'Çıla ha ça da',
            'alternate_text' => 'Çıla ho ça da',
            'noun_masked_text' => '{blank} ha ça da',
            'noun_clip' => 'media/game-gender/3861-noun.mp3',
            'agreement_clip' => 'media/game-gender/3861-agreement.mp3',
        ],
        [
            'word_id' => 3862,
            'gender' => 'feminine',
            'frame' => 'question',
            'isolation_audio_id' => 3863,
            'sentence_audio_id' => 3865,
            'source_audio_path' => '/wp-content/uploads/2025/11/Masa_question_3865_1763647545.mp3',
            'sentence_text' => 'Masa ha ça da',
            'alternate_text' => 'Masa ho ça da',
            'noun_masked_text' => '{blank} ha ça da',
            'noun_clip' => 'media/game-gender/3865-noun.mp3',
            'agreement_clip' => 'media/game-gender/3865-agreement.mp3',
        ],
        [
            'word_id' => 3866,
            'gender' => 'feminine',
            'frame' => 'question',
            'isolation_audio_id' => 3867,
            'sentence_audio_id' => 3868,
            'source_audio_path' => '/wp-content/uploads/2025/11/Pencere_question_3868_1763647543.mp3',
            'sentence_text' => 'Pencıra ha ça da',
            'alternate_text' => 'Pencıra ho ça da',
            'noun_masked_text' => '{blank} ha ça da',
            'noun_clip' => 'media/game-gender/3868-noun.mp3',
            'agreement_clip' => 'media/game-gender/3868-agreement.mp3',
        ],
    ],
];
