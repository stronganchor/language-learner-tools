See `CODEBASE_ARCHITECTURE.md` for the canonical map of entry points, flows, and invariants for this plugin.

Codebase-specific guidelines:
- For testing workflows and conventions (PHPUnit + Playwright), see `tests/AI_TESTING_PLAYBOOK.md` and `tests/README.md`.
- For broad or ambiguous changes, start with `docs/ai-context/task-router.md`, `docs/ai-context/AI_IGNORE.md`, and `docs/ai-context/AGENT_WORKFLOW.md`; update the relevant context pack/router/docs in the same change when a new route, shared helper, invariant, or canonical test would help future agents find the right context.
- When a request reveals that a larger structural change would make the solution cleaner or more maintainable, agents should use judgment: implement it when the broader change is safe and obvious; document it as a maintenance follow-up when it is useful but not needed immediately; or pause and ask whether to take the more elegant out-of-scope path or keep the smaller scoped fix.
- Treat large wordsets as a normal production case. New code paths should avoid unbounded scans or hydration of all `words`, `word_audio`, `word_images`, prompt cards, or generated media for a wordset unless the operation is explicitly a bounded batch job, cached/materialized aggregate, or admin maintenance flow with clear progress behavior.
- When adding buttons or using emojis, ensure the styling remains consistent across WordPress themes and devices by applying explicit classes and theme-resistant CSS (avoid relying on theme defaults).
- For user-facing pages, prefer icons and language-agnostic visual cues; keep text minimal and only when needed. Admin pages can be more verbose.
- For learner games, one Play action starts the game. Request audio on that gesture, show an animated loading indicator immediately, and start the first playable turn as soon as it is ready. Skip a second Start prompt and visible loading text. Use a clear icon if the browser requires a gesture to enable sound. Prefer pictures, icons, motion and in-place feedback throughout learner screens. Use visible words when they carry learning content or a visual alone would be ambiguous. Preserve localized accessible names, screen-reader status and reduced-motion alternatives.
- For editing UIs, prefer autosaving changes as users work instead of requiring explicit Save clicks; show small inline Saving/Saved status messages and avoid page refreshes after successful saves whenever practical.
- Make all admin and user-facing text translation-ready so tools like Loco Translate can detect it (use WordPress i18n functions with `ll-tools-text-domain`; localize JS strings instead of hardcoding UI copy in scripts).
- Use `ll_enqueue_asset_by_timestamp()` for plugin CSS/JS so `filemtime` versioning stays consistent.
- Prefer `LL_TOOLS_BASE_URL`, `LL_TOOLS_BASE_PATH`, and `LL_TOOLS_MAIN_FILE` instead of hardcoded paths/URLs.
- Admin pages and AJAX handlers should check `current_user_can('view_ll_tools')` (or stricter) and verify nonces.
- The audio recording shortcode is `[audio_recording_interface]` (the old `[audio_recording]` is not registered).
- Publishing a `words` post may be blocked without published `word_audio` based on category config; follow `ll_tools_get_category_quiz_config()` and `ll_tools_quiz_requires_audio()`.
- Template overrides must respect the loader order in `includes/template-loader.php`.
- A report or request to fix a named live site authorizes the validated code change, commit, push to `origin/dev`, update of only that named site through its normal LL Tools/WordPress plugin updater, and verification. Publish before updating; do not substitute individual live-file patches. If the normal updater is blocked, report and resolve the blocker instead of silently bypassing it.
- After completing a code change, commit it without waiting for a separate prompt; use a clear, scoped commit message that describes the change.
- If the change updates the plugin version, start the commit subject with the new version number (example: `6.0.1 - Fixing such and such...`).
