<?php
defined('ABSPATH') || exit;

/**
 * Match a recognizer's IPA to a deck using an explicit wordset profile.
 */
final class LL_Tools_Zipa_Matcher {
    private const GRAPHEME_PATTERN = '\P{M}\p{M}*|\p{M}+';

    private array $profile;
    private string $confusables_pattern;
    private array $rounded_vowels_longest_first;
    private array $sound_costs = [];
    private array $initial_pharyngeal_vowels = [];
    private array $sound_groups = [];
    private ?string $compound_sound_unit_pattern;
    private ?string $practice_sound_unit_pattern;
    private array $vowel_features;
    private array $consonant_features;
    private array $sound_vowels;
    private array $sound_pharyngeals;

    public function __construct(array $profile) {
        $this->profile = $profile + [
            'inputSymbols' => [],
            'ignorableIpaMarks' => [],
            'ipaReplacements' => [],
            'lowercaseMap' => [],
            'uppercaseMap' => [],
            'closeForms' => [],
            'confusableGraphemes' => [],
            'internalJoinedConfusables' => [],
            'repairableConsonants' => '',
            'repairableVowels' => '',
            'openVowelAlternatives' => [],
            'roundedVowels' => [],
            'roundedVowelOnsets' => '',
            'displayRules' => [],
        ];
        $this->confusables_pattern = self::alternation_pattern(array_keys($this->profile['confusableGraphemes']), '|.');
        $this->rounded_vowels_longest_first = self::longest_first($this->profile['roundedVowels']);
        $similarity = $profile['soundSimilarity'] ?? [];
        $this->sound_vowels = array_fill_keys(preg_split('//u', $similarity['vowelLetters'] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [], true);
        $this->sound_pharyngeals = $similarity['pharyngeals'] ?? [];
        $this->vowel_features = $similarity['vowelFeatures'] ?? [];
        $this->consonant_features = $similarity['consonantFeatures'] ?? [];
        foreach ($similarity['vowelPairs'] ?? [] as [$left, $right]) {
            $this->sound_costs[$left][$right] = $this->sound_costs[$right][$left] = 10;
            $this->group_sounds($left, $right);
        }
        $compound_consonants = [];
        foreach ($similarity['consonantPairs'] ?? [] as [$left, $right]) {
            $this->sound_costs[$left][$right] ??= 25;
            $this->sound_costs[$right][$left] ??= 25;
            $this->group_sounds($left, $right);
            $compound_consonants[$left] = $compound_consonants[$right] = true;
        }
        $this->compound_sound_unit_pattern = self::sound_unit_pattern(array_keys($compound_consonants));
        $this->practice_sound_unit_pattern = $this->consonant_features === [] ? $this->compound_sound_unit_pattern
            : self::sound_unit_pattern(array_keys($compound_consonants + $this->consonant_features));
        foreach ($similarity['initialPharyngealVowels'] ?? [] as [$left, $right]) {
            $this->initial_pharyngeal_vowels[$left][$right] = $this->initial_pharyngeal_vowels[$right][$left] = true;
            $this->group_sounds($left, $right);
        }
    }

    /** A shared group only indexes candidates. Actual substitutions must match a configured pair. */
    private function group_sounds(string $left, string $right): void {
        $group = $this->sound_groups[$left] ?? $left;
        $merged = $this->sound_groups[$right] ?? $right;
        if ($group !== $merged) {
            foreach ($this->sound_groups as $letter => $existing) {
                if ($existing === $merged) {
                    $this->sound_groups[$letter] = $group;
                }
            }
        }
        $this->sound_groups[$left] = $this->sound_groups[$right] = $group;
    }

    /** Match configured multi-letter units before their component letters. */
    private static function longest_first(array $units): array {
        usort($units, static fn(string $left, string $right): int => strlen($right) <=> strlen($left));
        return $units;
    }

    private static function alternation_pattern(array $units, string $suffix = '', string $unit_suffix = ''): string {
        if ($units === []) {
            return $suffix === '' ? '' : '/./u';
        }
        $quoted = array_map(static fn(string $unit): string => preg_quote($unit, '/') . $unit_suffix, self::longest_first($units));
        return '/' . implode('|', $quoted) . $suffix . '/u';
    }

    private function rounded_vowel_at(string $text): ?string {
        foreach ($this->rounded_vowels_longest_first as $unit) {
            if (str_starts_with($text, $unit)) {
                return $unit;
            }
        }
        return null;
    }

    public function normalize(string $ipa): string {
        if (strlen($ipa) > 256 || preg_match('//u', $ipa) !== 1) {
            return '';
        }

        $ipa = trim($ipa);
        if ((str_starts_with($ipa, '[') && str_ends_with($ipa, ']'))
            || (str_starts_with($ipa, '/') && str_ends_with($ipa, '/'))) {
            $ipa = trim(substr($ipa, 1, -1));
        }

        $ipa = strtr($ipa, $this->profile['inputSymbols']);
        $ipa = trim((string) preg_replace('/\s+/u', ' ', $ipa));
        // U+0295 is an IPA letter classified as uncased by newer Unicode versions.
        if (preg_match('/\A[\p{Ll}\p{Lm}\p{M}ʕːˑ. ]+\z/u', $ipa) !== 1
            || preg_match('/[\p{Ll}ʕ]/u', $ipa) !== 1) {
            return '';
        }

        $ipa = str_replace($this->profile['ignorableIpaMarks'], '', $ipa);
        if (isset($this->profile['tiedPairs'])) {
            $ipa = (string) preg_replace_callback(
                '/([\p{Ll}\p{Lm}ʕ])((?:(?!͡)\p{M})*)͡+(?=([\p{Ll}\p{Lm}ʕ]))/u',
                fn(array $match): string => $match[1] . $match[2]
                    . (in_array($match[1] . $match[3], $this->profile['tiedPairs'], true) ? '͡' : ''),
                $ipa
            );
        }
        foreach ($this->profile['ipaReplacements'] as $rule) {
            $ipa = self::apply_ipa_replacement($ipa, $rule);
            if (strlen($ipa) > 256) {
                return '';
            }
        }
        return strlen($ipa) <= 256 ? $ipa : '';
    }

    /** Apply one literal replacement, inspecting the original neighbors at each occurrence. */
    private static function apply_ipa_replacement(string $text, array $rule): string {
        $source = $rule['from'];
        if ($source === '') {
            return $text;
        }
        $left = $rule['precededBy'] ?? [];
        $right = $rule['followedBy'] ?? [];
        if ($left === [] && $right === []) {
            return str_replace($source, $rule['to'], $text);
        }

        $ignored = $rule['ignorePreceding'] ?? '';
        $result = '';
        $length = strlen($source);
        $offset = 0;
        while (($start = strpos($text, $source, $offset)) !== false) {
            $end = $start + $length;
            $result .= substr($text, $offset, $start - $offset);
            $prefix = substr($text, 0, $start);
            if ($ignored !== '' && $left !== []) {
                $prefix = (string) preg_replace('/[' . preg_quote($ignored, '/') . ']+\z/u', '', $prefix);
            }
            $eligible = self::literal_context_matches($prefix, $left, true)
                && self::literal_context_matches(substr($text, $end), $right, false);
            $result .= $eligible ? $rule['to'] : $source;
            $offset = $end;
        }
        return $result . substr($text, $offset);
    }

    private static function literal_context_matches(string $text, array $contexts, bool $at_end): bool {
        if ($contexts === []) {
            return true;
        }
        foreach ($contexts as $context) {
            if ($context === '' ? $text === '' : ($at_end ? str_ends_with($text, $context) : str_starts_with($text, $context))) {
                return true;
            }
        }
        return false;
    }

    /** Build a deck-aware display renderer once for an entire scoring attempt. */
    public function create_display(array $cards): Closure {
        $titles = [];
        foreach ($cards as $card) {
            $title = $card['title'] ?? '';
            foreach ([$card['recording_ipa'] ?? $card['ipa'] ?? '', ...($card['ipaVariants'] ?? [])] as $raw) {
                $ipa = $this->normalize($raw);
                if ($ipa === '') {
                    continue;
                }
                if (!array_key_exists($ipa, $titles)) {
                    $titles[$ipa] = $title;
                } elseif ($titles[$ipa] !== $title) {
                    $titles[$ipa] = null;
                }
            }
        }

        $rules = $this->profile['displayRules'];
        return function (string $transcript) use ($titles, $rules): string {
            $ipa = $this->normalize($transcript);
            if ($ipa === '') {
                return '';
            }
            if (!empty($titles[$ipa])) {
                return $titles[$ipa];
            }

            $words = [];
            foreach (explode(' ', $ipa) as $word) {
                $spelling = self::spell_word($word, $rules);
                if ($spelling === '') {
                    return '';
                }
                $words[] = $spelling;
            }
            return (string) preg_replace_callback('/\p{L}/u', function (array $match): string {
                $letter = $match[0];
                return $this->profile['uppercaseMap'][$letter]
                    ?? (function_exists('mb_strtoupper') ? mb_strtoupper($letter, 'UTF-8') : strtoupper($letter));
            }, implode(' ', $words), 1);
        };
    }

    public function display(string $transcript, array $cards): string {
        return $this->create_display($cards)($transcript);
    }

    private static function spell_word(string $word, array $rules): string {
        $ipa = str_replace($rules['ignoredMarks'] ?? [], '', $word);
        $phones = $rules['phones'] ?? [];
        $final_phones = $rules['finalPhones'] ?? [];
        $spelling = '';
        for ($offset = 0, $length = strlen($ipa); $offset < $length;) {
            foreach ($rules['clusters'] ?? [] as [$unit, $output]) {
                if ($unit !== '' && str_starts_with(substr($ipa, $offset), $unit)) {
                    $spelling .= $output;
                    $offset += strlen($unit);
                    continue 2;
                }
            }
            if (preg_match('/./us', $ipa, $matches, 0, $offset) !== 1) {
                return '';
            }
            $phone = $matches[0];
            $offset += strlen($phone);
            $output = ($offset === $length ? ($final_phones[$phone] ?? null) : null) ?? ($phones[$phone] ?? null);
            if ($output === null) {
                return '';
            }
            $spelling .= $output;
        }
        return $spelling;
    }

    private function normalize_spelling(string $spelling): string {
        $spelling = strtr(trim($spelling), $this->profile['lowercaseMap'] + ['‘' => "'", '’' => "'", 'ʼ' => "'"]);
        $spelling = function_exists('mb_strtolower') ? mb_strtolower($spelling, 'UTF-8') : strtolower($spelling);
        return preg_match("/\A[\p{L}\p{M}'-]+\z/u", $spelling) === 1 ? $spelling : '';
    }

    private function spelling_neighbors(string $spelling, bool $unbounded = false): array {
        preg_match_all($this->confusables_pattern, $spelling, $matches);
        $neighbors = [];
        foreach ($matches[0] as $index => $grapheme) {
            if ($unbounded && in_array($grapheme, $this->profile['internalJoinedConfusables'], true)
                && ($index === 0 || $index === count($matches[0]) - 1)) {
                continue;
            }
            if (isset($this->profile['confusableGraphemes'][$grapheme])) {
                $variant = $matches[0];
                $variant[$index] = $this->profile['confusableGraphemes'][$grapheme];
                $neighbors[implode('', $variant)] = true;
            }
        }
        return $neighbors;
    }

    private function duplicate_spelling_edits(string $spelling): Generator {
        preg_match_all('/(.)\1+/u', $spelling, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[1] as [$letter, $offset]) {
            $reason = match (true) {
                str_contains($this->profile['repairableVowels'], $letter) => 'duplicate_vowel_match',
                str_contains($this->profile['repairableConsonants'], $letter) => 'duplicate_consonant_match',
                default => '',
            };
            if ($reason !== '') {
                yield [$letter, $offset, $reason];
            }
        }
    }

    private function duplicate_spelling_repairs(string $spelling): array {
        $repairs = [];
        foreach ($this->duplicate_spelling_edits($spelling) as [$letter, $offset, $reason]) {
            $repairs[substr_replace($spelling, '', $offset, strlen($letter))] = $reason;
        }
        return $repairs;
    }

    private function vowel_spelling_repairs(string $spelling): array {
        preg_match_all('/./u', $spelling, $matches);
        $letters = $matches[0];
        $repairs = [];
        foreach ($letters as $index => $letter) {
            $unit = $this->rounded_vowel_at(implode('', array_slice($letters, $index))) ?? $letter;
            $rounds_after_consonant = $index > 0 && str_contains($this->profile['roundedVowelOnsets'], $letters[$index - 1])
                && in_array($unit, $this->profile['roundedVowels'], true);
            $alternatives = $rounds_after_consonant ? $this->profile['roundedVowels'] : ($this->profile['openVowelAlternatives'][$letter] ?? []);
            foreach ($alternatives as $replacement) {
                if ($replacement === $unit) {
                    continue;
                }
                $variant = $letters;
                array_splice($variant, $index, mb_strlen($unit, 'UTF-8'), [$replacement]);
                $repairs[implode('', $variant)] = true;
            }
        }
        return $repairs;
    }

    private static function sound_unit_pattern(array $units): ?string {
        $compounds = array_filter($units, static fn(string $unit): bool => preg_match('/\A../u', $unit) === 1);
        return $compounds === [] ? null : self::alternation_pattern($compounds, '|' . self::GRAPHEME_PATTERN, '(?!\p{M})');
    }

    private function spelling_units(string $spelling): array {
        return self::split_sound_units($spelling, $this->compound_sound_unit_pattern);
    }

    private static function split_sound_units(string $spelling, ?string $pattern = null): array {
        preg_match_all($pattern ?? '/' . self::GRAPHEME_PATTERN . '/u', $spelling, $units);
        return $units[0];
    }

    private function sound_key(string $spelling): string {
        if ($spelling === '' || $this->sound_groups === []) {
            return '';
        }
        return implode("\0", array_map(fn(string $unit): string => $this->sound_groups[$unit] ?? $unit,
            $this->spelling_units($spelling)));
    }

    private function first_vowel_index(array $units): ?int {
        foreach ($units as $index => $unit) {
            if (isset($this->sound_vowels[$unit])) {
                return $index;
            }
        }
        return null;
    }

    private function beside_pharyngeal(array $units, int $index): bool {
        $prefix = implode('', array_slice($units, 0, $index));
        $suffix = implode('', array_slice($units, $index + 1));
        foreach ($this->sound_pharyngeals as $marker) {
            if (str_ends_with($prefix, $marker) || str_starts_with($suffix, $marker)) {
                return true;
            }
        }
        return false;
    }

    private function pharyngeal_vowel_positions(array $expected, array $heard, bool $enabled): array {
        if (!$enabled || $this->initial_pharyngeal_vowels === []) {
            return [null, null];
        }
        $left = $this->first_vowel_index($expected);
        $right = $this->first_vowel_index($heard);
        if ($left === null || $right === null || (!$this->beside_pharyngeal($expected, $left)
            && !$this->beside_pharyngeal($heard, $right))) {
            return [null, null];
        }
        return [$left, $right];
    }

    private function feature_cost(string $left, string $right): int {
        $left_vowel = $this->vowel_features[$left] ?? null;
        $right_vowel = $this->vowel_features[$right] ?? null;
        if ($left_vowel !== null && $right_vowel !== null) {
            $steps = abs($left_vowel[0] - $right_vowel[0]) + abs($left_vowel[1] - $right_vowel[1])
                + (int) ($left_vowel[2] !== $right_vowel[2]);
            return min(95, 10 * max(1, $steps));
        }
        $left_consonant = $this->consonant_features[$left] ?? null;
        $right_consonant = $this->consonant_features[$right] ?? null;
        if ($left_consonant === null || $right_consonant === null) {
            return 100;
        }
        $steps = max(1, abs($left_consonant[0] - $right_consonant[0])
            + (int) ($left_consonant[1] !== $right_consonant[1]) + (int) ($left_consonant[2] !== $right_consonant[2]));
        return min(95, 25 * $steps, 36 + 7 * $steps);
    }

    private function substitution_cost(string $left, string $right, bool $initial_pharyngeal, bool $graded = false): int {
        if ($left === $right || ($initial_pharyngeal && isset($this->initial_pharyngeal_vowels[$left][$right]))) {
            return 0;
        }
        return $this->sound_costs[$left][$right] ?? ($graded ? $this->feature_cost($left, $right) : 100);
    }

    private function sound_match_cost(array $expected, array $heard, bool $unbounded): ?int {
        $size = count($heard);
        if ($size < 3 || $size > 256 || count($expected) !== $size || $expected === $heard
            || ($unbounded && ($size < 4 || $expected[0] !== $heard[0] || end($expected) !== end($heard)))) {
            return null;
        }
        [$left, $right] = $this->pharyngeal_vowel_positions($expected, $heard, !$unbounded);
        $cost = 0;
        foreach ($expected as $index => $unit) {
            $cost += $this->substitution_cost($unit, $heard[$index], $index === $left && $index === $right);
            if ($cost > 50) {
                return null;
            }
        }
        return $cost;
    }

    private static function similarity_percent(int $size, int $cost): float {
        return $size ? round((100 * $size - $cost) / $size, 2) : 0.0;
    }

    /**
     * @param array<int, list<string>> $references Reviewed IPA variants keyed by card ID.
     * Resolve exact forms across the lesson before considering specific model confusions.
     */
    public function score(
        string $transcript,
        array $references,
        bool $allow_close = false,
        string $heard_spelling = '',
        array $spellings = [],
        bool $unbounded = false,
        ?array $compact_close_forms = null
    ): array {
        return $this->score_candidates($transcript, $references, $allow_close, $heard_spelling, $spellings,
            ['unbounded' => $unbounded, 'closeForms' => $compact_close_forms], $rank);
    }

    private function score_candidates(
        string $transcript,
        array $references,
        bool $allow_close,
        string $heard_spelling,
        array $spellings,
        array $options,
        ?int &$rank
    ): array {
        $unbounded = $options['unbounded'];
        $compact_close_forms = $options['closeForms'];
        $normalized = $this->normalize($transcript);
        $single_heard = $normalized === '' ? '' : $this->normalize_spelling($heard_spelling);
        $heard = $normalized !== '' && $compact_close_forms !== null
            ? $this->normalize_spelling(self::without_spaces($heard_spelling))
            : $single_heard;
        $neighbors = $allow_close ? $this->spelling_neighbors($heard, $unbounded) : [];
        $repairs = $this->duplicate_spelling_repairs($heard);
        $vowel_repairs = $this->vowel_spelling_repairs($heard);
        $phonemic_targets = [];
        $spelling_targets = [];
        $repaired_targets = [];
        $repair_reasons = [];
        $similar_targets = [];
        $best_sound_cost = 51;
        $heard_units = $this->sound_groups !== [] && ($options['allowSound'] ?? true) ? $this->spelling_units($single_heard) : [];
        $close_targets = [];
        $candidate_count = 0;

        foreach ($references as $raw_id => $variants) {
            $word_id = (int) $raw_id;
            if (preg_match('/\A[1-9][0-9]*\z/D', (string) $raw_id) !== 1
                || (float) $raw_id > 9007199254740991 || !is_array($variants)) {
                continue;
            }
            $forms = [];
            foreach ($variants as $variant) {
                if (is_string($variant)) {
                    $form = $this->normalize($variant);
                    if ($form !== '') {
                        $forms[$form] = true;
                    }
                }
            }
            if ($forms === []) {
                continue;
            }
            ++$candidate_count;
            if (isset($forms[$normalized])) {
                $phonemic_targets[$word_id] = $normalized;
            }
            $target = array_key_first($forms);
            $title = $spellings[$word_id] ?? '';
            $spelling = $heard === '' ? '' : $this->normalize_spelling(
                $compact_close_forms === null ? $title : self::without_spaces($title));
            if ($spelling !== '' && $spelling === $heard) {
                $spelling_targets[$word_id] = $target;
            }
            if (isset($repairs[$spelling]) || isset($vowel_repairs[$spelling])) {
                $repaired_targets[$word_id] = $target;
                $repair_reasons[$word_id] = $repairs[$spelling] ?? 'vowel_variant_match';
            }
            if ($heard_units !== [] && $spelling !== ''
                && ($compact_close_forms === null || $this->normalize_spelling($title) !== '')) {
                $cost = $this->sound_match_cost($this->spelling_units($spelling), $heard_units, $unbounded);
                if ($cost !== null && $cost <= $best_sound_cost) {
                    if ($cost < $best_sound_cost) {
                        $best_sound_cost = $cost;
                        $similar_targets = [];
                    }
                    $similar_targets[$word_id] = $target;
                }
            }
            if (isset($neighbors[$spelling])) {
                $close_targets[$word_id] = $target;
            }
            $close_form = $allow_close ? (($compact_close_forms ?? $this->profile['closeForms'])[$word_id] ?? null) : null;
            if ($close_form !== null && isset($forms[$close_form['target']]) && in_array($normalized, $close_form['heard'], true)) {
                $close_targets[$word_id] = $close_form['target'];
            }
        }

        // An exact inactive card or a tie at a higher tier blocks all lower tiers.
        [$rank, $tier, $targets, $score] = match (true) {
            $phonemic_targets !== [] => [0, 'phonemic_match', $phonemic_targets, 100.0],
            $spelling_targets !== [] => [1, 'orthographic_match', $spelling_targets, 100.0],
            $repaired_targets !== [] => [2, 'spelling_repair', $repaired_targets, 100.0],
            $similar_targets !== [] && $best_sound_cost === 0 => [3, 'contextual_vowel_match', $similar_targets, 100.0],
            $similar_targets !== [] => [4, 'sound_similarity_match', $similar_targets,
                self::similarity_percent(count($heard_units), $best_sound_cost)],
            default => [5, 'close_match', $close_targets, 85.0],
        };
        $matching_ids = array_keys($targets);
        $close = $rank >= 4;
        $matched = count($matching_ids) === 1;
        $reason = match (true) {
            $normalized === '' => 'invalid_transcript',
            $candidate_count === 0 => 'no_references',
            $matched => $tier === 'spelling_repair' ? $repair_reasons[$matching_ids[0]] : $tier,
            $matching_ids !== [] => 'ambiguous',
            default => 'no_match',
        };
        return [
            'matched' => $matched,
            'word_id' => $matched ? $matching_ids[0] : null,
            'bucket' => $matched ? ($close ? 'close' : 'right') : 'wrong',
            'score' => $matched ? $score : 0.0,
            'reason' => $reason,
            'normalized_transcript_text' => $normalized,
            'normalized_target_text' => $matched ? $targets[$matching_ids[0]] : '',
            'candidate_count' => $candidate_count,
            'matching_word_ids' => $matching_ids,
        ];
    }

    private function span_source(string $transcript): string {
        $transcript = trim($transcript);
        if ((str_starts_with($transcript, '[') && str_ends_with($transcript, ']'))
            || (str_starts_with($transcript, '/') && str_ends_with($transcript, '/'))) {
            $transcript = substr($transcript, 1, -1);
        }
        return $transcript;
    }

    private static function without_spaces(string $value): string {
        return (string) preg_replace('/\s+/u', '', $value);
    }

    /** Keep modifiers and tied phones with their base. Recognizer spaces provide boundary hints. */
    private function span_tape(string $transcript): array {
        preg_match_all('/./us', $this->span_source($transcript), $symbols);
        $text = '';
        $offsets = [];
        $boundaries = [0 => true];
        $tied = false;
        foreach ($symbols[0] as $symbol) {
            $offset = strlen($text);
            $mapped = $this->profile['inputSymbols'][$symbol] ?? $symbol;
            if (preg_match('/\A\s+\z/u', $mapped) === 1) {
                $boundaries[$offset] = true;
                continue;
            }
            if ($mapped === '') {
                continue;
            }
            if (preg_match('/\A[\p{Ll}ʕ]/u', $mapped) === 1) {
                if (!$tied) {
                    $offsets[] = $offset;
                }
                $tied = false;
            } elseif ($mapped === '͡' || $mapped === '͜') {
                $tied = true;
            }
            $text .= $symbol;
        }
        $end = strlen($text);
        $offsets[] = $end;
        $boundaries[$end] = true;
        return [$text, $offsets, $boundaries];
    }

    public function normalize_span(string $transcript): string {
        if (strlen($transcript) > 256 || preg_match('//u', $transcript) !== 1) {
            return '';
        }
        [$compact] = $this->span_tape($transcript);
        return $this->normalize($compact);
    }

    private function practice_spelling_units(string $spelling): array {
        return self::split_sound_units($this->normalize_spelling(self::without_spaces($spelling)));
    }

    private function practice_phone_units(string $ipa): array {
        [$text, $offsets] = $this->span_tape($ipa);
        $units = [];
        for ($index = 0, $length = count($offsets) - 1; $index < $length; ++$index) {
            $units[] = substr($text, $offsets[$index], $offsets[$index + 1] - $offsets[$index]);
        }
        return $units;
    }

    private function compare_practice_units(array $expected, array $heard, bool $weighted = false, bool $context = false): array {
        $edits = ll_tools_wordset_games_array_levenshtein($expected, $heard);
        // Keep ordinary edit-count acceptance when no configured sound comparison matched.
        $close = count($expected) >= 3 && $edits === 1;
        $cost = $edits * 100;
        if ($weighted && ($this->sound_groups !== [] || $this->vowel_features !== [] || $this->consonant_features !== [])) {
            if ($this->practice_sound_unit_pattern !== null) {
                $expected = self::split_sound_units(implode('', $expected), $this->practice_sound_unit_pattern);
                $heard = self::split_sound_units(implode('', $heard), $this->practice_sound_unit_pattern);
            }
            [$left, $right] = $this->pharyngeal_vowel_positions($expected, $heard, $context);
            $previous = range(0, count($heard) * 100, 100);
            foreach ($expected as $row => $expected_unit) {
                $current = [($row + 1) * 100];
                foreach ($heard as $column => $heard_unit) {
                    $substitution = $this->substitution_cost($expected_unit, $heard_unit, $row === $left && $column === $right, true);
                    $current[] = min($previous[$column + 1] + 100, $current[$column] + 100, $previous[$column] + $substitution);
                }
                $previous = $current;
            }
            $cost = $previous[count($heard)];
        }
        return [
            'score' => self::similarity_percent(max(count($expected), count($heard)), $cost),
            'close' => $close,
        ];
    }

    public function practice_similarity(string $normalized_transcript, string $heard_spelling, array $references, string $target_spelling): array {
        $expected = $this->practice_spelling_units($target_spelling);
        $heard = $this->practice_spelling_units($heard_spelling);
        if ($normalized_transcript !== '' && $expected && $heard && count($expected) <= 256 && count($heard) <= 256) {
            return $this->compare_practice_units($expected, $heard, true,
                $this->normalize_spelling($target_spelling) !== '' && $this->normalize_spelling($heard_spelling) !== '');
        }

        $heard_phones = $this->practice_phone_units($normalized_transcript);
        $best = ['score' => 0.0, 'close' => false];
        if (!$heard_phones) {
            return $best;
        }
        foreach ($references as $reference) {
            $expected_phones = $this->practice_phone_units($this->normalize($reference));
            if (!$expected_phones) {
                continue;
            }
            $comparison = $this->compare_practice_units($expected_phones, $heard_phones);
            if ($comparison['score'] > $best['score'] || ($comparison['score'] === $best['score'] && $comparison['close'])) {
                $best = $comparison;
            }
        }
        return $best;
    }

    private function span_index(array $references, array $spellings, bool $allow_close): array {
        $ipa = [];
        $spelling = [];
        $sound = [];
        $close = [];
        $compact_refs = [];
        $close_forms = [];
        $longest = 0;
        foreach ($references as $id => $variants) {
            if (preg_match('/\A[1-9][0-9]*\z/D', (string) $id) !== 1
                || (float) $id > 9007199254740991 || !is_array($variants)) {
                continue;
            }
            $forms = [];
            foreach ($variants as $variant) {
                if (!is_string($variant) || strlen($variant) > 256 || preg_match('//u', $variant) !== 1) {
                    continue;
                }
                [$compact] = $this->span_tape($variant);
                $normalized = $this->normalize($compact);
                if ($normalized === '') {
                    continue;
                }
                $ipa[$normalized][$id] = true;
                $compact_refs[$id][] = $compact;
                $forms[$normalized] = true;
                $longest = max($longest, preg_match_all('/[\p{Ll}ʕ]/u', $compact),
                    preg_match_all('/[\p{Ll}ʕ]/u', $normalized));
            }
            if ($forms === []) {
                continue;
            }
            $title = $spellings[$id] ?? '';
            $key = $this->normalize_spelling(self::without_spaces($title));
            if ($key !== '') {
                $spelling[$key][$id] = true;
                $longest = max($longest, preg_match_all('/\p{L}/u', $key));
            }
            $sound_key = $this->sound_key($this->normalize_spelling($title));
            if ($sound_key !== '') {
                $sound[$sound_key][$id] = true;
            }
            $configured = $allow_close ? ($this->profile['closeForms'][$id] ?? null) : null;
            if ($configured === null) {
                continue;
            }
            $target = $this->normalize_span($configured['target']);
            if (!isset($forms[$target])) {
                continue;
            }
            $heard_forms = [];
            foreach ($configured['heard'] as $raw) {
                $heard = $this->normalize_span($raw);
                if ($heard !== '') {
                    $close[$heard][$id] = true;
                    $heard_forms[] = $heard;
                    $longest = max($longest, preg_match_all('/[\p{Ll}ʕ]/u', $heard));
                }
            }
            $close_forms[$id] = ['target' => $target, 'heard' => $heard_forms];
        }
        return [$ipa, $spelling, $sound, $close, $compact_refs, $close_forms, $longest];
    }

    /** Re-run the ordinary scoring tiers on the small set each span could match. */
    public function match_spans(
        string $transcript, array $references, array $spellings, Closure $display, bool $allow_close
    ): array {
        if ($transcript === '' || strlen($transcript) > 256 || preg_match('//u', $transcript) !== 1) {
            return [];
        }
        [$text, $offsets, $boundaries] = $this->span_tape($transcript);
        [$ipa, $spelling, $sound, $close, $compact_refs, $close_forms, $longest] =
            $this->span_index($references, $spellings, $allow_close);
        $candidates = [];
        $count = count($offsets);
        for ($start = 0; $start + 1 < $count; ++$start) {
            $start_offset = $offsets[$start];
            $last = min($count - 1, $start + $longest + 6);
            for ($end = $start + 1; $end <= $last; ++$end) {
                $end_offset = $offsets[$end];
                $has_start = isset($boundaries[$start_offset]);
                $has_end = isset($boundaries[$end_offset]);
                $hint_count = (int) $has_start + (int) $has_end;
                // Clipping one neighboring phone can change the rendered spelling of a whole word.
                $allow_sound = ($has_start || !isset($boundaries[$offsets[$start - 1] ?? -1]))
                    && ($has_end || !isset($boundaries[$offsets[$end + 1] ?? -1]));
                $span = substr($text, $start_offset, $end_offset - $start_offset);
                if ($hint_count < 2 && $end === $start + 1 && preg_match_all('/[\p{Ll}ʕ]/u', $span) < 2) {
                    continue;
                }
                $form = $this->normalize($span);
                if ($form === '') {
                    continue;
                }

                $heard = $display($span);
                $key = $this->normalize_spelling(self::without_spaces($heard));
                $exact_ids = $ipa[$form] ?? [];
                $spelling_ids = $spelling[$key] ?? [];
                $repairs = $this->duplicate_spelling_repairs($key) + $this->vowel_spelling_repairs($key);
                $repair_ids = [];
                foreach (array_keys($repairs) as $alternative) {
                    $repair_ids += $spelling[$alternative] ?? [];
                }
                $close_ids = $close[$form] ?? [];
                if ($allow_close) {
                    foreach (array_keys($this->spelling_neighbors($key, $hint_count < 2)) as $alternative) {
                        $close_ids += $spelling[$alternative] ?? [];
                    }
                }
                $sound_ids = $allow_sound && $sound ? ($sound[$this->sound_key($this->normalize_spelling($heard))] ?? []) : [];
                $owners = $exact_ids ?: ($spelling_ids ?: ($repair_ids ?: ($sound_ids + $close_ids)));
                if (!$owners) {
                    continue;
                }
                $selected_refs = [];
                $selected_titles = [];
                foreach ($owners as $id => $_) {
                    $selected_refs[$id] = $compact_refs[$id];
                    $selected_titles[$id] = $spellings[$id] ?? '';
                }
                $result = $this->score_candidates($span, $selected_refs, $allow_close, $heard, $selected_titles,
                    ['unbounded' => $hint_count < 2, 'closeForms' => $close_forms, 'allowSound' => $allow_sound], $rank);
                if ($result['matched'] || $result['reason'] === 'ambiguous') {
                    $candidates[] = ['start' => $start_offset, 'end' => $end_offset, 'rank' => $rank,
                        'hints' => $hint_count, 'result' => $result, 'heard' => $heard];
                }
            }
        }

        $items = [];
        $offset = 0;
        foreach (self::select_spans($candidates) as $item) {
            $this->append_span_gap($items, $display, substr($text, $offset, $item['start'] - $offset));
            $match = ['result' => $item['result'], 'display' => $spellings[$item['result']['word_id']] ?? ''];
            if ($item['result']['bucket'] === 'close' && $item['heard'] !== '') {
                $match['heard'] = $item['heard'];
            }
            $items[] = $match;
            $offset = $item['end'];
        }
        if ($items !== []) {
            $this->append_span_gap($items, $display, substr($text, $offset));
        }
        return $items;
    }

    private static function overlaps_span(array $span, array $others, ?int $skip = null): bool {
        foreach ($others as $index => $other) {
            if ($index !== $skip && self::spans_overlap($span, $other)) {
                return true;
            }
        }
        return false;
    }

    private static function spans_overlap(array $left, array $right): bool {
        return $left['start'] < $right['end'] && $right['start'] < $left['end'];
    }

    private static function contains_span(array $outer, array $inner): bool {
        return $outer['start'] <= $inner['start'] && $inner['end'] <= $outer['end'];
    }

    private static function select_spans(array $candidates): array {
        // Keep a uniquely repaired whole word from losing to its exact interior alone.
        $covering = array_filter($candidates, static function (array $span) use ($candidates): bool {
            if ($span['rank'] === 0 || $span['rank'] >= 3 || !$span['result']['matched']) {
                return false;
            }
            foreach ($candidates as $other) {
                if ($other['rank'] <= $span['rank'] && self::spans_overlap($span, $other)
                    && !self::contains_span($span, $other) && !self::contains_span($other, $span)) {
                    return false;
                }
            }
            return true;
        });
        $candidates = array_filter($candidates, static function (array $item) use ($covering): bool {
            foreach ($covering as $outer) {
                if ($outer['rank'] > $item['rank'] && $outer['hints'] >= $item['hints']
                    && self::contains_span($outer, $item)
                    && ($outer['start'] < $item['start'] || $outer['end'] > $item['end'])) {
                    return false;
                }
            }
            return true;
        });

        $reserved = [];
        $matches = [];
        for ($rank = 0; $rank <= 5; ++$rank) {
            $tier = array_filter($candidates, static fn(array $item): bool =>
                $item['rank'] === $rank && !self::overlaps_span($item, $reserved));
            // Do not offer the components of a longer known word or phrase at the same tier.
            $maximal = array_filter($tier, static function (array $item) use ($tier): bool {
                foreach ($tier as $other) {
                    if (self::contains_span($other, $item)
                        && ($other['start'] < $item['start'] || $other['end'] > $item['end'])) {
                        return false;
                    }
                }
                return true;
            });
            for ($hints = 2; $hints >= 0; --$hints) {
                $group = array_filter($maximal, static fn(array $item): bool =>
                    $item['hints'] === $hints && !self::overlaps_span($item, $reserved));
                foreach ($group as $index => $item) {
                    if ($item['result']['matched'] && !self::overlaps_span($item, $group, $index)) {
                        $matches[] = $item;
                    }
                    $reserved[] = $item;
                }
            }
        }
        usort($matches, static fn(array $left, array $right): int => $left['start'] <=> $right['start']);
        return $matches;
    }

    private function append_span_gap(array &$items, Closure $display, string $gap): void {
        $rendered = $display($gap);
        if ($rendered !== '') {
            if ($items !== []) {
                $rendered = (string) preg_replace_callback('/\p{L}/u', function (array $letter): string {
                    return $this->profile['lowercaseMap'][$letter[0]]
                        ?? (function_exists('mb_strtolower') ? mb_strtolower($letter[0], 'UTF-8') : strtolower($letter[0]));
                }, $rendered, 1);
            }
            $items[] = ['result' => null, 'display' => $rendered];
        }
    }
}
