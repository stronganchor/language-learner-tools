# Language Learner Tools UI guide

Design learner screens so someone can recognize the activity, make the first move, and understand the response even if they cannot read the interface language. Pictures, sound, control placement, and feedback should carry that flow. Use words when reading is part of the activity or when a short label prevents a meaningful mistake. Apply these standards to new and edited UI. The audit below identifies existing patterns and gaps to address when their surfaces change.

## Start games with one action

**One Play action starts the game.** This applies to game cards, level and daily activities, private demos, direct links and offline games. Once the learner has chosen what to play, take them straight to the first playable turn.

1. **Respond on the launch tap or keypress.** Open the game immediately and request audio in that same gesture, before waiting for a download. Keep Close or Back available. Ignore duplicate launches.
2. **Show progress visually.** Use the shared animated game indicator, a spinner, or a loading animation that fits the game. Show a progress bar when the amount of work is known. Keep loading messages and counts off the visible screen. Announce the localized status once to screen readers. Provide a recognizable still indicator or a progress bar with reduced motion.
3. **Start the moment the first turn is ready.** Show the actual scene or choices and play the first cue automatically. Skip splash screens, artificial delays and a second Play or Start button. A required lesson selection can be the launch action. Retry should take the learner straight back into play once loading succeeds.
4. **Handle real interruptions.** Attempt the same automatic start on direct links. If the browser blocks sound needed for play, show a prominent speaker button and hold the turn and its timer. Start when sound becomes available. If the tab is hidden during loading, wait for it to become visible. Closing while loading must cancel the launch. Keep deliberate pauses under the learner's control.

**Use visual cues first throughout the learner interface.** Show what is happening and what the learner can do with an image, recognizable icon, movement or a change on the object itself. If the meaning is still unclear without reading, improve the visual and then use the shortest useful localized text. Keep words that teach the content, distinguish meaningful choices, explain a necessary permission or guide recovery from a failure.

## Design the action before writing the copy

1. Identify the person, device, and one thing they should do first. A learner matching spoken words, a parent managing profiles, and an editor approving audio need different amounts of visible text.
2. Lay out the object of attention, the main action, and the response in that order. Give the main action space and a stronger visual weight than the navigation and secondary controls. Keep these relationships stable between rounds.
3. Match the control to the action. Tap an object to select it. Tap a speaker to listen. Use a separate selection control when the same choice also needs an audio preview. Show the result beside the selection. When a game opens, put the first playable prompt on screen and keep anything that looks like an answer out of view until the learner can use it.
4. If the mechanic is new, demonstrate one short example in context. Use the existing sound, a temporary highlight, and an actual interaction when possible. Make the help replayable and provide a static equivalent when motion is reduced.
5. Walk through the flow with a language you cannot read and without hovering. If the next action is unclear, first change the image, layout, action shape, or feedback. Keep a concise visible label wherever that still leaves a real ambiguity.

### Decide what text earns a place

| Need | Default |
| --- | --- |
| Explain a familiar visible action | Use the established control. Give it a localized accessible name. A visible label can help when two actions would otherwise look the same. |
| Identify what someone is choosing | Keep the lesson, dialect, class, account, or item name where people scan a list or make a navigation decision. A recognizable image can lead. |
| Teach reading, spelling, translation, or transcription | Make the target words readable. Mark their language independently of the interface language. In a listening task, offer written help on demand when it supports the same exercise. |
| Approve, delete, record, grant access, publish, or exit with unsaved work | State the action and its consequence in plain language. Show the affected item or destination beside it. |
| Explain a failure or an unusual constraint | Pair a recognizable state and recovery control with one sentence that tells the learner what happened or how to continue. Keep the retry in the same place. |
| Repeat a heading, label an already obvious picture, or narrate the happy path | Remove the copy. Keep the information in the accessible name or optional help if someone still needs it. |

Visible labels should use the same term each time. Keep them specific and short. Localize both visible and assistive copy, preserve the content language, and check that longer translations fit without covering controls. An accessible name can contain wording that the visual interface does not need to display. Tooltips may add precision for a pointer user. Essential help belongs in a control that touch and keyboard users can reach.

## Make controls predictable

| Meaning | Pattern |
| --- | --- |
| Start, resume, or play | Triangle for Play, two bars for Pause. Place the main control closest to what it affects. |
| Preview or replay a recording | Speaker control with a waveform or visible playback state. Place it beside its picture, choice, or recording. Loop arrow for retrying a sequence or restarting an activity. |
| Choose an answer | Tap the picture itself when it has one action. When a choice has both preview and submit, use a large speaker target and a distinct confirmation target. Keep both available by keyboard. |
| Correct, learned, saved, or complete | Green check and a brief state change in place. Use a filled star for a favorite or earned star, with the distinction clear from its placement. Keep a static result after any animation. |
| Incorrect, partial, or recoverable | Mild feedback on the chosen object. Leave another attempt available and show the model or next step. Reserve destructive red controls for actions that can cause a loss. |
| Next, Back, Close, or expand | Forward and back arrows for navigation, `×` for a dismiss control, and a chevron that turns when a section opens. Use the established control position and mirror directional arrows where the locale requires it. |
| Settings or language | Gear for settings and the existing language entry point for choosing language. Keep native language names in the menu and treat flags as supporting recognition. |

Choose real links for destinations and buttons for in-place actions. Show a pressed or active state as soon as an action takes effect. Use disabled only while that action cannot proceed. Give a clear recovery path if the action stays unavailable. Keep touch targets from shifting under the pointer when copy wraps or a playing state appears. A selected choice, a pressed toggle, and a card with feedback each need their own stable state.

Put Back and Close in the established header positions. Use a filled primary button for the next step, a quieter outline button for a secondary action, and a simple link for a side destination. Put secondary actions beside the item they affect or inside its existing menu. Keep routine controls out of the first-choice area during study. Choose one main action for each step and avoid competing buttons of equal weight. Use pictures that are distinct at the size they actually render. Keep answer options equally prominent unless showing feedback. Position, color, and motion should never give away the correct answer.

## Reuse the plugin's visual language

Use the host component or its semantic tokens before writing page-specific styles. Match existing font, surface, border, radius, focus ring, and button hierarchy. Establish a local visual style only where the activity needs a different interaction surface. Scope styles to the plugin surface so WordPress theme styles do not change the meaning of a control. Keep the site's existing accent and preserve mode and age variants.

The canonical learning states are green for learned and success, blue for in progress and focus, and slate for new and neutral. Existing progress indicators also use gold for starred or partial, red for hard or wrong, and purple for due. Preserve each meaning within its component. Pair color with a recognizable shape, position, or state change. Use the existing blue focus treatment and the correct-answer check wherever that meaning applies. Keep the established study-mode tints and icon overrides. See [canonical UI colors](../CODEBASE_ARCHITECTURE.md#ui-color-standards-canonical).

| Pattern | Starting point |
| --- | --- |
| Wordset typography, neutral surfaces, focus, pills, skeletons | `.ll-wordset-page` and `--ll-wp-*` in [wordset styles](../css/wordset-pages.css). Use the existing pill tint, ink, and border together. |
| Learn, Practice, Listen, Self Check, Gender symbols | `ll_flashcards_get_mode_ui_config()` in [the flashcard shortcode](../includes/shortcodes/flashcard-widget.php) and `ll_tools_flashcard_shell_mode_icon_html()` in [the flashcard shell](../includes/flashcard-shell.php). Preserve custom mode icons. |
| Lesson progress, stars, and legends | `ll_tools_wordset_page_render_progress_icon()` and lesson progress markup in [wordset pages](../includes/pages/wordset-pages.php), with daily progress states in [level styles](../css/wordset-levels.css). Show summaries first and let people open details. |
| Game launch, preview, and loading | Catalog icon and preview renderers and `ll_tools_wordset_games_loading_indicator()` in [wordset games](../includes/pages/wordset-games.php), plus `.ll-wordset-game-card` in [wordset styles](../css/wordset-pages.css). Give motion previews a still first frame. |
| Learning prompt, audio playback, feedback, and results | [Flashcard shell](../includes/flashcard-shell.php), [`audio-visualizer.js`](../js/flashcard-widget/audio-visualizer.js), and [`effects.js`](../js/flashcard-widget/effects.js). Match their icon meanings before introducing a new one. |
| New or loading lesson cards | Existing skeleton shapes in [vocabulary lesson styles](../css/vocab-lesson-pages.css) and [level styles](../css/wordset-levels.css). Preserve the final card footprint through loading. |
| Account identity, profile navigation, and language | [Family profile UI](../includes/family-profiles-ui.php) and [language switcher](../includes/shortcodes/language-switcher-shortcode.php). Use the existing avatar, profile badge, and return affordance. |
| Structured forms and saved states | [Recorder styles](../css/recording-interface.css), [editor hub styles](../css/editor-hub.css), and [assignment player](../js/assignment-player.js). Reuse the compact form grouping and distinguish pending from confirmed writes. |

## Design for different learners and devices

- Start with the narrowest learner layout. Give primary touch controls at least **44 × 44 CSS pixels** as the plugin standard. Leave room between neighboring actions. Keep choices in a stable order and support portrait, landscape, long translations, and browser zoom without clipped controls. Use logical CSS properties where practical.
- For a pre-reader, use the actual picture or scene, consistent action shapes, bigger targets, and fewer choices. Apply the established 0–4 and 5–9 permissions and controls from [Family profiles](FAMILY_PROFILES.md). Reserve profile management and explanations for the adult surface.
- Older learners can open detail without slowing study. Place definitions, progress breakdowns, transcripts, and optional help close to the relevant object. Public navigation can keep compact destination names.
- For recorder, editor, teacher, and site-management screens, use captions, labels, account identity, field-level errors, and exact consequences where they help people make accurate changes. Let task hierarchy, thumbnail previews, common buttons, and grouped controls do the organizing.
- Preserve equivalent interactions for keyboard users. Use semantic HTML, localized accessible names, logical focus order, visible focus, and status announcements that do not steal focus. Keep the accessible name aligned with any visible text. Restore focus when closing an overlay or replacing a round. Treat decorative art as decorative and announce essential information once.
- Use WCAG AA contrast targets of 4.5:1 for typical text and 3:1 for large text. Aim for at least 3:1 where a control boundary, icon, or changed state must be visible against adjacent colors. Check keyboard access, visible focus, reflow, input alternatives, and name, role, and value. The 44-pixel rule is the plugin's target for primary touch actions. [WCAG 2.2](https://www.w3.org/TR/WCAG22/)

## Playback, feedback, loading, and failure

- Give each audio prompt an obvious replay control. Start playback after a user gesture when the browser requires it. Indicate which clip is playing, maintain one active stream for the task, and stop it when the learner leaves. Keep comparison playback in the same place while the lesson layout changes.
- Pair sound with a visible response. Muting should leave the controls, progress, correct or retry feedback, and exit usable. When sound is the learning material, offer a transcript or equivalent mode on demand where appropriate. A waveform identifies playback without representing the spoken content.
- Make a busy state appear in the expected control or content area as soon as its work begins. Reserve enough space for the result. Use the normal loading skeleton, then settle into content, an intentional empty state, or a retry. Avoid a skeleton that looks like a tappable answer.
- Reveal state with more than motion. Use a stable icon or border after highlights, progress movement, or confetti finish. Honor reduced motion and make previews legible as stills. Avoid overlapping sound effects with the language the learner needs to hear.
- Keep failure and interruption recoverable. Preserve the learner's choices or position where possible. Keep Retry and Back visible. For editor saves or assignments, distinguish work in flight from confirmed success and keep a localized explanation when a retry could affect stored work.

## Audit of existing surfaces

| Surface | Pattern to retain | Apply when editing |
| --- | --- | --- |
| Wordset home, lesson cards, and daily goals | Picture-first lesson selection, mode glyphs, compact progress with optional legends, and stable skeletons. | Give the next activity the clearest visual priority. Review collapsed and empty states for headings or status words that merely repeat the card. |
| Quiz modes and results | Shared shell, playback controls, image choices, progress marks, and purpose-built feedback. | Keep the prompt and main action in the same position. Reveal text when the mode teaches it or the learner requests it. Use the same correct and retry signals across modes. |
| Games catalog and play | Busy Pictures teaches by tapping objects, replaying audio, and showing the outcome. Catalog previews show the activity itself. | Show an actual first move in the preview or opening. Use a shared back, replay, progress, and feedback vocabulary, including when a game has its own canvas. |
| Profiles, sign-in, family points, and language | Avatars and coin shape give the menu and counts an identity. Parent actions have labels. | Keep similar profile actions distinct, especially switching, signing out, and returning to a parent. Keep language switching findable even in an unexpected locale. |
| Dictionary, lesson reading, and search | Visible words and scripts are core content. Search and audio use identifiable controls. | Keep text legible and localize the frame around it. Use icons for repeated utility actions and let results speak through content, pictures, and sound. |
| Recorder, transcription, and word editor | Picture and playback next to the material being edited. Focused queue and save feedback. | Keep explicit field names and approval or rejection consequences. Use a visual or audible recording state with text for recovery or review. |
| Assignments, teacher tools, administration, and offline export | WordPress forms and assignment states make consequential actions and errors clear. Offline activities reuse the learning assets. | Match the learner control patterns where the workflow is the same. Preserve assignment identity, permissions, settings labels, and accurate save or export state. Check offline media, fallback assets, and outcome feedback with the network disconnected. |

### Apply it to Listen for gender

The game opens full-screen on the first real question and plays its recording. Use the quiz close button to return to Games. The same photo stays tappable for replay. A short Listen label appears if the browser blocks sound. Choices appear when the prompt finishes. Leave a short listening pause between audio choices, then enable the radio controls.

- For a pictured noun, play the isolation audio and put two sound cards under it with their written options. Use an underline to show the bleeped noun. Keep replay and selection as separate controls.
- For a masked sound prompt, place its replay control above two large picture targets. Give each picture its own word playback.
- For missing agreement, make the gap visible and play the two sounds that could fill it. Use the masked sentence alone as the prompt. Put the radio at the start of the tappable sentence, with a separate replay control.
- Show gender colors and symbols after the learner answers. Center the quiz checkmark on a correct choice and use blue or pink to match its gender. Use a red X and the incorrect sound for a missed answer. After either feedback sound, play the target word's full original recording for the frame that was asked. Then advance automatically.
- Rotate the three prompt formats when their recordings support them. Bring a missed word back after intervening rounds when possible and vary its format when another is available. Advance the progress bar once the learner answers the word correctly. Label the results as first-try accuracy when there were misses.

Reading belongs on screen by default when spelling or written sentence recognition is the goal. In this activity the skill is hearing the agreement. Audio carries that distinction, and the written comparison supports learners who want to see it.

The Games card's lesson chooser lists visible categories with gender-marked vocabulary. The Bingöl Merkez activity can reuse checked masks for matching questions from the same speaker. The gap-fill prompt plays the noun's isolation followed by the bleep and recorded end of the question. An opposite-gender picture from the same verified frame can serve as an answer choice when the selected targets all share one gender. Use the word's picture or audio and the course's configured gender choices when suitable agreement audio is unavailable.

The daily pilot uses a profile-specific wordset ID in the `_ll_gender_grammar_daily_goal_wordset` user meta field. It opens up to 15 familiar gender-marked words as practice rounds, records outcomes through study progress, and returns to the goals on close. Remove the field to switch the profile back to the standard Gender goal. The Games card is available independently of enrollment.

## Required acceptance checks

- Launch a game from its real entry point with a slow response. Check that one tap or keyboard activation shows immediate visual progress without visible loading copy, then starts the first turn exactly once without another input. Repeat with cached assets. Close mid-load and check that no later sound, turn or score appears.
- Try a direct link with audio allowed and blocked. Check the speaker fallback, keyboard access and automatic start when sound becomes available. Hide the tab during loading, then return. Verify the first cue is still available.
- Follow the first-use path without reading labels. Complete a round, get one wrong, recover, replay a clue, move forward, and return to the original screen.
- Change the interface to an unfamiliar supported locale. Verify that default play stays understandable and the language menu remains findable. Check a longer translation and right-to-left layout where supported.
- Test a narrow touch screen, a wider screen, and zoom. Confirm primary hit areas, focus visibility, and a stable layout during loading and feedback.
- Complete the same flow using only keyboard controls. Check names, roles, focus restoration, and screen-reader status for controls, feedback, and failure.
- Test muted or failed audio, a slow response and recovery, grayscale or forced colors, and reduced motion. Confirm that visual state and recovery remain clear. Where the learning content requires audio, verify that any optional alternative is discoverable.
- Compare the result with the shared components it replaces or extends. Verify the supported user roles, child restrictions, and offline or embedded variants whenever the change affects them.
- Add a focused regression for the mechanic or state that could break. Prefer assertions on meaningful action names, state changes, layout stability, and access over snapshots of a whole page.


## Optional Busy Pictures 3D releases

Keep game artwork and audio in a separate, immutable release for each course. The Games shell adds a link after the original Busy Pictures card only for a public wordset with a configured game, outside the preview and young learner routes. There is no shared JavaScript or 3D download on the Games page.

Use a tested, anonymous, public-only export in `WP_CONTENT_DIR/ll-games/<wordset-id>/<release-id>/`. Use 16 lower-case hex digits from the release hash as the release ID. Verify the complete export, including `index.html`, `cover.webp`, relative model paths and every audio track before adding the wordset term metadata `ll_tools_busy_pictures_3d_release`. The value is an array with a string `id` and a positive integer `places`. No external URL, private media or learner-specific data belongs in this export. Hiding the card does not restrict direct access to static files.

On activation or rollback, invalidate the public static cache for this wordset, check the anonymous Games page and follow the link. The original game stays available. To withdraw an export, remove its exact metadata, retire its static files and purge any cached copies of those assets.
