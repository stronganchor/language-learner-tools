# Frontend recording tools

These tools use existing wordset manager and recorder access. Open the wordset's
**Word Set Tools** menu for editor/review work, or the **Recording Interface**
for recording and playback history.

## Record a lesson

Open a lesson from the recorder's category list to work in a screen-filling
workspace. The laptop layout puts a larger picture beside the recording
controls. The phone layout fits the picture, text and main controls into the
available height. Back returns to the category list. The recorder tools menu
keeps secondary actions and playback history available from the workspace.

When both texts are saved, the card and recording review show the target word
with its wordset's default translation. Each is marked with its own language.
The focused queue adds these fields to the current page only, including pages
fetched as the recorder continues.

For several takes in a row, select **Keep mic on between takes** beneath the
record button. The first tap on Record opens the microphone. Each take has
its own recording, including a short allowance for the last sound after Stop.
While **Mic on between takes** is visible, the microphone is ready for the
next take. No audio from the gap goes into either file. Uncheck the box to
release the idle microphone immediately. The recorder also releases it after
a minute between takes, when the lesson ends or when the page is hidden.
Returning to the page requires another tap on Record to reopen the microphone.

The recorder asks the device to turn off automatic gain control, noise
suppression and echo cancellation for clearer word beginnings. Browsers may
apply their own settings. Check the first few takes by ear on each device.

If the upload response is lost, keep the recorder open while it checks for
the same take. It compares the audio you submitted with the saved recording
for your account, prompt and recording type. The check sends a fingerprint
without uploading the audio a second time. If the check fails, the recorder
keeps the take available for you to play or submit again.

Each prompt card has one recording slot. Retrying the same take from the
same account confirms the original attachment. If another take or an audio
URL already fills that slot, the recorder keeps your take open and reports
the conflict. Editing the prompt attachment clears the old fingerprint.

If a queued word no longer belongs to its picture or course, the upload
stops and preserves the take. Only prompts without a word ID can look up
or create a word from the image.

The `ll_verify_recording` and `ll_skip_recording_type` handlers use
`ll_tools_recorder_lookup_existing_request_word()` for word and image lookups.
Neither creates a draft. Verification requires the existing upload fingerprint
(`upload_sha1`), including for processed audio and prompt cards. A tab opened
before this update can still upload. Older clients that omit the fingerprint
receive no match after an uncertain upload. See `RecordingWorkflowTest` and
`audio-recorder-new-word-submit.spec.js`.

## Process recordings

The **Process audio** button shows the number of pending recordings in the
wordset, including duplicates. The editor starts in the blue **Queue**.
Once the last save is confirmed and the queue is empty, a one-second notice
announces the switch to the amber **Duplicates** tab if it has work.
Staff with wordset editing and audio processing access can also open
**Audio Processor** from **Word Set Tools** to reprocess existing audio.

The frontend opens a full-screen trim editor with one recording from this
wordset. The processed selection plays once as it opens when the browser
allows autoplay. Drag either waveform handle or use the arrow keys to set
the clip boundaries and hear the updated selection. **Play audio** replays
that clip. Trim, noise reduction, loudness, and recording type are available
beside the waveform. Click the word or its translation to edit it in place.
**Split word** opens the existing splitter and returns to this queue.

**Approve** opens the preloaded next recording while the current
clip uploads in the background. The progress bar counts confirmed work.
If a save cannot be confirmed, **Retry** keeps the earlier recording and its
edits queued without interrupting the current recording. Skipping leaves
the recording in the queue.

The WordPress admin processor continues to support batch review and saving.

The recorder, processor and word editors share `LLRecordingAudio` from
`js/audio-loudness.js` for silence detection, trimming, waveform drawing and
WAV encoding. Silence detection reuses the energy of overlapping windows
and recalculates near the cutoff to keep the same trim points. See
`audio-processor-waveform-resize.spec.js` for sample and boundary checks.

## Category privacy and prerequisites

Open **Category settings** on a vocabulary lesson. Administrators can choose
**Visibility → Private**; the change autosaves with the other category settings
and preserves existing allowed-user assignments. A wordset-owned category can
become private independently of its source and siblings. A private source keeps
its copies private until that source is made public.

Prerequisite choices use the same responsive columns and wrapping labels as the
Edit Word category picker. The language bar stays behind an open category or
bulk settings popup and returns to its normal layer when the popup closes.

## Split a category

Open **Split Category** from a lesson's category settings. Select the words in
step 1, then enter a new category name in step 2 and choose **Move selected
words**. The destination stays beside the table on wide screens. Existing
categories are an explicit alternative; only the active destination is submitted.
Published words remain published and draft words remain drafts. Category settings
are copied by default for a new destination, with an optional switch under
**Category settings**.

Selection is limited to checked words on the current page unless **Select all
matching words** is explicitly checked. Unchecking a word returns to page-local
selection. Optional filters retain the source category, and an empty selection
cannot create a destination. Successful moves show their count and destination,
open that destination's editor, and retain the existing action-history Undo.
Linked word-image category assignments move with their words.

The split screen has one selection form and one move action. General editor
status actions, saved views, recording tools, and word editing are omitted so
their forms cannot accidentally substitute for the split. Canonical coverage is
`WordsetEditorToolTest.php` and `wordset-category-split.spec.js`.

## Copy or split a word

Open a word's **Edit word** popup from a lesson or Wordset Editor and choose
**Copy / Split** beside the save/cancel controls. The same action is also available
directly in **Word Set Tools → Editor**. Save pending word edits before copying;
the popup preserves unsaved values and asks you to save them first. The dialog
starts with the same title and retains all recordings on the original. The copy
shares the existing image attachment and copies eligible word metadata. A source
with no recordings can also be copied.

To split recordings between meanings, select exactly the recordings to move
before creating the copy. Recording previews are paginated, and one operation
accepts at most 50 moves. The normal category audio requirement still controls
whether either word can be published. A successful operation closes the copy
dialog and word editor, inserts the new word in the matching category grid, and
scrolls to it without refreshing the page or showing a success message. Copies
without the required published audio appear gray. Manager table rows retain a
link to the copy.

If the response is lost, use the dialog's status check. Its saved request receipt
prevents a retry from creating another word. An incomplete copy remains available
for review; it is not automatically repeated or deleted. If creation stopped
before the new word received its wordset, the dialog shows its draft ID for an
administrator to review. Keep that ID and do not create another copy.

## Review transcription and IPA

Open **Transcription Review** in Word Set Tools. Search recordings within the
selected wordset, optionally filter to recordings needing review, and listen
beside their text. Recording text, IPA/secondary transcription, and review notes
autosave with inline status. The symbol keyboard uses the wordset configuration.

Finish pending edits before changing pages. A conflicting or unverifiable save
retains the local text and requires an explicit reload before further saves.
Copy any text you want to keep before reloading the recording. Wait for autosave,
then choose **Mark reviewed** to clear the recording's review flags and associated
review note.

The separate **Transcription** tool configures the transcription provider;
opening the review tool does not invoke a provider or transcribe audio.

## My recordings

Expand **My recordings** inside `[audio_recording_interface]`. History loads
only when opened and contains the current speaker's recordings in the selected
assigned or managed wordset. It includes word recordings and the current audio
attachment of a prompt card. Speaker attribution takes precedence over the user
who uploaded the file; legacy recordings fall back to the post author.

Use playback, **Newer**, **Older**, or **Refresh** to review recording type,
date, and processing/publication status. Own pending uploads can appear while
their word is still a staff-created draft. Word links are shown only for
published readable words. History does not add deletion or rerecording rights.

## Speaker review

Audio recorders can use **Review recordings** in the compact site header. On
other layouts the recorder's **My recordings** section also offers the dialog.
The authenticated `ll_voice_review` action checks recorder access, credits,
category visibility and the current word set. A recorder with no current
assignment can review their own takes in public sets. The queue covers words
with active audio and excludes prompt cards. Its aggregate counts words once
and loads one word at a time. Both views start with the speaker's oldest
active recording for each word. The queue uses the first stored
`recording_date`, falling back to the audio post date, and breaks ties by
word ID. The dialog keeps the forward cursor separate from its Previous
history so a replacement or removal cannot move the user past other words.
The first stored speaker ID takes precedence over authorship. Recording IPA
stays outside the response and the editor.

In **Users → Edit User → Audio Recording Configuration**, admins can turn
**Review text editing** off or on for an individual recorder. It defaults to
on. When off, the speaker sees the existing text without editing controls.
The server rejects content changes even from an older tab. Notes, playback,
approval, re-recording and archiving remain available. The restriction is
separate from recording assignments and only applies to speaker review.

Editable fields save inline. Title and translation update the shared word.
Recording text and translation apply to that speaker's individual take.
An approval stores the active recording IDs for this word and speaker.
New takes and edits reopen review. Speaker approval never publishes audio.
The recorder word lock, recording metadata leases and a fresh revision check
protect writes. Removal and replacement also take the processor's lock.

A replacement must pass the normal upload checks and read back as a complete
draft before its source moves to the archive. New takes require processing.
Removing the last published take returns the word to draft. Under **LL Tools
Utilities → Recording review**, admins can resolve follow-up notes, download
or restore archived takes and confirm permanent deletion. The internal
`ll_voice_archive` post type keeps the file references and metadata outside
Trash. Orphan cleanup must protect both playback files and preserved originals.

## Source owners and regression guards

| Surface | Source / request boundary | Canonical tests |
| --- | --- | --- |
| Copy/Split | `includes/lib/word-copy.php`, `includes/pages/wordset-editor.php`, `includes/shortcodes/word-grid-shortcode.php`, `js/word-copy-dialog.js`; `ll_tools_word_copy_preview`, `ll_tools_word_copy_apply`, `ll_tools_word_copy_status` | `WordCopySplitTest.php`, `word-copy-dialog.spec.js`, `word-copy-popup.spec.js`, existing `SplitWordReturnFlowTest.php` |
| Transcription review | `includes/pages/wordset-transcription-review.php`, `js/wordset-transcription-review.js`; `ll_tools_get_wordset_transcription_review`, `ll_tools_save_wordset_transcription_review`; settings tool `transcription-review` | `WordsetTranscriptionReviewTest.php`, `wordset-transcription-review.spec.js`, existing `IpaKeyboardAdminAjaxTest.php` |
| Private history | `includes/lib/recording-history.php`, `includes/shortcodes/audio-recording-shortcode.php`, `js/recording-history.js`; authenticated `ll_tools_recording_history` | `RecordingHistoryTest.php`, `recording-history.spec.js`, existing recorder/upload attribution tests |
| Speaker review | `includes/lib/voice-review.php`, `includes/lib/voice-review-replace.php`, `includes/admin/voice-review-archive.php`, `includes/pages/voice-review.php`, `js/voice-review.js` | `VoiceReviewTest.php`, `VoiceReviewReplaceTest.php`, `VoiceReviewArchiveTest.php`, `voice-review.spec.js` |

Each feature has matching dedicated CSS and timestamped assets. AJAX endpoints
check nonces and current object/wordset access before exposing media or writing.
Popup copy triggers carry their own wordset and scoped nonce, including deferred
editors. The nested native dialog owns focus and Escape while open. Its result
event `ll-word-copy-source-updated` updates recording ownership in visible source cards
and invalidates cached detached editor markup without a page refresh, including
confirmed partial moves in an incomplete copy. Creation stays blocked while the
receipt needs review. Receipt updates and deletion compare the stored option
bytes captured by the same read as the decoded value, so a legacy connection
charset cannot make a non-ASCII title fail its exact checkpoint comparison.
Completed receipts return only one rendered card and its
scoped category IDs. Optional display context must be one of those categories so
the copied card keeps its category's text/image presentation. `ll-word-copy-completed`
inserts it only into matching wordset/category grids, preserves their
paging and lesson attributes, and moves focus after both dialogs release it.
`word-copy-popup.spec.js` guards insertion,
scrolling, status recovery, and the gray no-audio state.

Copy and transcription-review transport failures use the configured translated
messages for network, malformed-response, and timeout errors. Validated server
rejections retain their specific message. The localized error path preserves
the same saved-copy receipt or unsaved transcription draft; it never retries
an uncertain mutation automatically. `WordCopySplitTest` also warms another
source wordset's audio payload before moving a recording, then verifies that
the existing cross-wordset invalidation removes the moved audio from that view.
`includes/lib/recording-metadata.php` serializes recording text and review writes
across these tools and existing editor, admin, import and sync paths. The shared
lock, conditional metadata writes and fresh readback work with both InnoDB and
MyISAM. A failed multi-field change can retain earlier writes; the tool reports an
unverified save and requires a reload instead of silently replaying it.
`RecordingMetadataWriteTest.php` guards the shared writer boundary; the review
suite also exercises a real isolated MyISAM metadata table.
History cursors bind the viewer and wordset, expire, and never accept a caller's
recorder identity. Candidate pages and media hydration remain bounded; incomplete
reads must not become authoritative empty results.

`frontend-recording-tools-wp.spec.js` uses the marked disposable fixture in
`tests/e2e/fixtures/seed-frontend-recording-tools.php` to exercise all three real
WordPress routes together: manager autosave, copy with one recording move, and
attributed recorder playback history. It reads saved data back through WP-CLI and
removes its fixture in a `finally` block. Run it serially with other Local-backed
tests.
