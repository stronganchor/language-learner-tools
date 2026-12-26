# ZIPA speaking games

Open **Tools → ZIPA Speaking Games** in WordPress and choose a wordset. The
Wordsets edit screen also links to this page. Enable ZIPA for the wordset and
choose its audience. A wordset with no saved ZIPA settings has ZIPA disabled.
When enabled for the current visitor, the Games page includes Word Stack. The
count and action show a loading state while the available words are checked.
A failed check can be retried from the card.
The existing settings for other speaking providers apply when ZIPA is disabled.

With the manifest field empty, the browser uses the pinned public ZIPA-CR Small
checkpoint with its full phoneme vocabulary. A learner chooses when to download
the model. The browser checks file hashes and reuses the verified copies after
refresh or account changes in the same browser profile. Microphone audio stays
on that device in browser mode.

## Spoken Self Check

Self Check keeps one microphone connection open while the quiz is visible.
It reads and records audio only while waiting for a spoken answer. The browser
may keep showing its microphone indicator between pictures. Self Check releases
the microphone when the learner finishes the quiz, leaves it, or hides the tab.

Recording starts as each picture appears. The meter moves while the learner
speaks, and countdown dots disappear one per second. A close or exact match
plays the correct-answer chime and can open the comparison early. After seven
seconds the quiz opens the comparison and plays the native reference. Only
words with a published isolation recording and a reviewed transcription of
that recording can appear in Self Check.
**I don't know** discards the recording and plays the reference, then gives
the learner three seconds before the next picture. Brief noises do not end
recording early. If microphone access fails, **Reveal answer** opens the
comparison.

When the authorized wordset's ZIPA model is already saved on the device, Self
Check looks up an isolation reference and compares the current recording. The
two playback buttons show what ZIPA heard alongside the expected spelling.
The transcript and similarity meter show loading placeholders if the
comparison opens before the score is ready. Highlighted letters show
differences. If no speech is detected, the comparison shows a dash and 0%.
The similarity meter is green at 100%,
yellow from 70% through 99%, and red below 70%. The learner chooses Wrong,
Close, or Right, including on rounds without a model score. The browser
releases the learner's recording when they leave the card.

## Model and manager settings

A custom checkpoint uses a same-origin HTTPS manifest. Supply `model` and
`tokens` entries with HTTPS `url`, byte `size`, and lowercase `sha256`.
You can include `downloadBytes` for a known compressed transfer estimate.
The custom model uses the same CTC ONNX inputs and outputs as the stock browser
model. The runtime controls the WASM version. See the
[runtime notices](../js/zipa/THIRD_PARTY_NOTICES.md) for the upstream model
and browser engine.

The hosted preview uses the wordset's saved transcription endpoint and token.
Enable the hosted preview and follow its link from the ZIPA settings page while
signed in as a wordset manager. The service must accept an audio upload and
return IPA. The hosted preview includes a single-word comparison for checking
recognition. Endpoint credentials stay on the WordPress server.

## Configure scoring

- **Wordset rules** apply the same way in both runtimes. They include IPA
  normalization, spelling conversion, symbol confusions, duplicated sounds
  and contextual alternatives. Use them for patterns that apply across
  vocabulary. Empty rules use the stock phoneme comparison.
- **Accepted pronunciations** map each word post ID to an array of IPA strings.
  An accepted variant earns the same result as the reference.
- **Close-only pronunciations** map each word post ID to an object with
  `target` IPA and a `heard` array. A Close-only form applies when its saved
  target is one of that word’s references. It is available in Word Stack.
- **Curated cards** optionally list up to 1,000 word post IDs. Word overrides can
  select the isolation recording, a reviewed reference IPA, the displayed
  title and picture. The catalog checks publication, wordset membership and
  category visibility. With an empty list, the game selects a bounded pool
  from enabled categories and words with isolation IPA. Word Stack requires
  a supported picture. Speaking rounds draw up to 60 eligible cards, preferring
  learned words and filling remaining places with in-progress words. Before a
  learner has studied any words in the wordset, only Hayvanlar 1 is eligible.
  Larger decks are sampled again when a new round starts. Scoring uses the
  full eligible deck to detect ambiguous answers and exact inactive matches.
  When adding a card or changing its picture, save through WordPress or
  `ll_tools_zipa_save_settings()`. The save checks shared uploads and
  identical attachment files so the same picture cannot cue two new answers.
  Review the actual image and isolation recording before adding a card.

A curated card can use an existing public audio attachment on the site as its
ZIPA reference. In the card override, set `audioAttachmentId` together with
reviewed `ipa` for the isolated word, and include `title` to display its spelling.
Use one audio source per card. The attachment plays in the website's ZIPA games.

Saved settings apply on the next visit to the Games page. Configure aliases
only for the words that need them. A recognized word clears a card only if
that card is active. ZIPA applies the same pronunciation and spelling rules
to candidate word spans throughout an utterance. It can recover words across
missing or misplaced spaces and skip unrelated sounds before, between or
after them. A longer match can retain a complete word or phrase when its
shorter substring is also a card. The full eligible deck determines which
spans are unambiguous.

Word Stack shows the card's spelling under **Expected** alongside **Heard**
when an accepted Close match contains different letters. A multiword attempt
can show the expected spelling for each Close match.

Spoken Self Check and the hosted Speaking Practice preview show similarity to
the prompted word when ZIPA finds no
accepted form for the utterance. It compares the written forms when available
and otherwise uses normalized IPA units. A single difference on a word with
at least three units can earn Close. Exact matches to a different card stay
wrong.

Configure `soundSimilarity` to score nearby sounds in both games. Enter the
letters as they appear in the wordset spelling and ZIPA spelling conversion.
A configured vowel substitution costs one tenth of a regular edit. A configured
consonant substitution costs one quarter. A unique same-length match can earn
Close with at least three written units and a combined cost of half an edit or less.
The similarity percentage reflects this cost. Lower-cost candidates win.
Exact forms and existing full-credit spelling repairs take precedence.

Add `vowelFeatures` and `consonantFeatures` inside `soundSimilarity` to grade
other substitutions in the Speaking Practice percentage. Map each written vowel to
`[height, backness, rounded]` with height from 0 (close) to 6 (open) and backness
from 0 (front) to 4 (back). Map each written consonant to `[place, manner, voiced]`
with place from 0 (labial) to 7 (glottal) and a lowercase manner label such as
`"stop"` or `"fricative"`. Use `true` or `false` for rounding and voicing. Place
and vowel coordinates express distance. Different manner, voicing or rounding
each adds one step. Put a pair in `consonantPairs` or `vowelPairs` when it should
also qualify for a Close match in both games. Explicit pairs take precedence
over feature distances.

An `initialPharyngealVowels` pair earns full credit for the first vowel of a
single written word when that vowel touches a configured pharyngeal marker.
List the wordset’s vowel letters in `vowelLetters` so the matcher can identify
the first vowel. Include multiletter markers such as `'h` in `pharyngeals`
when the spelling uses them. When the spoken transcription has missing
spaces, contextual full credit requires boundaries on both sides. A joined
span can earn Close for internal substitutions, with a guard against
trimming a single phone off either edge.

### Microphone capture

Set `"closeMic": true` in **Word Stack microphone tuning** to try the close
microphone profile. Both browser and hosted Word Stack request noise
suppression, echo cancellation, and automatic gain off. A browser that
advertises voice isolation is also asked to use it. All are preferences
because devices vary in which settings they can apply. Remove the field or
set it to false to return to the device's normal speech settings.

Use a microphone close to the speaker for this profile. Automatic gain
can make distant talk louder during pauses. The profile leaves the existing
start and silence thresholds in place.

On-device Word Stack reads overlapping windows of up to 3.4 seconds before the
recording ends when the browser supports AudioWorklet. It keeps a short lead-in and tail,
processes one window at a time, and leaves at least 650 ms of quiet before
acting on an early match. Short words and unsupported devices still have a final
recording attempt. The hosted preview sends one completed attempt.

The microphone capture and scoring wait while the game plays reference audio
and resume after a short quiet tail. Browser echo cancellation is best effort
and can vary with the device and output route.

### Pronunciation rules

Paste a JSON object in **Advanced ZIPA settings → Pronunciation rules**. This
example accepts one doubled written vowel, treats one `t`/`d` substitution
as Close in Word Stack, and normalizes IPA `ŋ` to `n` only before `ɡ`.

```json
{
  "ipaReplacements": [
    {"from": "ŋ", "to": "n", "followedBy": ["ɡ"]}
  ],
  "repairableVowels": "aeiou",
  "confusableGraphemes": {"t": "d", "d": "t"}
}
```

| Field | What it controls |
| --- | --- |
| `inputSymbols`, `ignorableIpaMarks`, `tiedPairs` | Initial symbol substitutions, marks to remove, and allowed tie-bar pairs such as `"tʃ"`. Leave out `tiedPairs` to preserve the ties. |
| `ipaReplacements` | Literal rules applied in order. Each rule takes `from` and `to`, with optional `precededBy` and `followedBy` lists. An empty string in either list matches the start or end of the transcript on that side. `ignorePreceding` lists intervening symbols to skip when checking the left context. |
| `confusableGraphemes`, `internalJoinedConfusables` | Single spelling substitutions eligible for Close. The internal subset must stay away from the edges of spans that lack clear word boundaries. Existing profiles can still contain `joinedConfusables`. |
| `repairableVowels`, `repairableConsonants` | Strings listing letters whose accidental doubling can be corrected for full credit. Each recovered word may use one edit. |
| `openVowelAlternatives`, `roundedVowels`, `roundedVowelOnsets` | One written vowel substitution for full credit when it produces a unique match. `openVowelAlternatives` maps individual letters to allowed alternatives. `roundedVowels` lists interchangeable written units after a consonant from `roundedVowelOnsets`. |
| `soundSimilarity` | Shared weighted scoring for both games. Set symmetric pairs under `vowelPairs`, `consonantPairs` and `initialPharyngealVowels`, for example `"vowelPairs": [["â", "e"]]`. Consonant units can include up to four letters and a leading apostrophe, for example `"consonantPairs": [["h", "'h"]]`. The contextual pairs also require `vowelLetters` and a `pharyngeals` list. Optional `vowelFeatures` and `consonantFeatures` grade other substitutions in the Speaking Practice percentage. |
| `displayRules`, `lowercaseMap`, `uppercaseMap` | The fallback spelling map and optional case overrides. Use ordered `clusters` pairs, a `phones` map, a `finalPhones` map, and an `ignoredMarks` list inside `displayRules`. An exact reviewed IPA match displays the saved card title. |

For a single word, put the word post ID and reviewed forms in **Accepted
pronunciations**, for example `{"123":["tala","tɑla"]}`. For a recognition
error that should only earn Close, use **Close matches**, for example
`{"123":{"target":"tala","heard":["dala"]}}`. Replace `123` with the ID from
the word’s edit page. Both examples use IPA. To allow a listed pronunciation
also owned by a different card when that exact card is out of play, add its
word ID as `inactiveCompetitorWordId` in the Close match entry. The exact card
wins whenever it is in play. Both games apply this explicit exception.
