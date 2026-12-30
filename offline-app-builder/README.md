# Offline App Builder

This folder turns an `LL Offline App Export` bundle into an Android APK.

## Source boundaries and navigation

| Task | Start here |
| --- | --- |
| Export selection, resumable category/word/media/data/zip jobs | `../includes/admin/offline-app-export.php` |
| Wordset manager export controls | `../js/wordset-offline-export.js` and the offline-export helpers in `../includes/pages/wordset-pages.php` |
| Exported web shell and Study/Games launcher | `../templates/offline-app-shell-template.php`, `../offline-app/offline-app.js` |
| Local progress queue and server synchronization | `../js/flashcard-widget/progress-tracker.js`, `../includes/offline-app-sync.php` |
| Archive preparation and generated Capacitor configuration | `scripts/prepare-bundle.mjs` |
| Shared Windows/WSL input-path conversion | `scripts/input-path.mjs`, `tests/input-path.test.mjs` |
| Android project, bundle refresh, package/version and signing | `scripts/build-apk.mjs`, `tests/release-workspace.test.mjs` |
| Optional STT injection and launcher icon | `scripts/inject-stt-bundle.mjs`, `scripts/apply-app-icon.mjs` |
| First-party Android STT plugin, model resolution and PCM checks | `android-overrides/app/src/main/java/com/lltools/offline/offline/quiz/stt/` and `android-overrides/app/src/main/jni/lltools_whisper_jni.c` |
| Vendored whisper.cpp/ggml boundary | `UPSTREAM_PROVENANCE.md` and `android-overrides/app/src/main/jni/w/` |

Exporting from WordPress, preparing a web bundle, building an APK, and verifying
the installed Android app are separate steps. A passing export or Node test
does not prove native compilation or on-device inference. The vendored `w/`
tree is upstream code; keep LL Tools integration changes outside it.

## Prerequisites

- Node.js 22 or newer
- Android Studio + Android SDK
- Java/Gradle tooling required by Capacitor
- Android NDK + CMake (required for the packaged offline STT runtime)

## Install

```bash
cd offline-app-builder
npm install
```

## Prepare a bundle

```bash
npm run prepare:bundle -- /absolute/path/to/ll-tools-offline-app.zip
```

This extracts the bundle into `workspace/bundle/`, records
`workspace/bundle-state.json`, and writes `capacitor.config.json`. An extracted
bundle directory is also accepted. Its root must contain `bundle-manifest.json`
and `www/index.html`, with no symbolic links or directory junctions. Preparation
validates a staged copy before publishing the workspace, configuration and
state with rollback on publication errors. A validation,
copy or publication failure preserves the previous preparation; if the
filesystem also refuses rollback, the error identifies the retained backups.
Keep the original export outside `workspace/bundle/`; preparation rejects a
source inside that destination or an input directory containing the workspace.

WordPress export steps hold an OS file lock before rereading their checkpoint.
The lock remains owned for the whole step without a five-minute takeover and
is released automatically if its process exits. Lock files under the export
storage's `.locks/` directory must remain in place, including during job
cleanup. A lost HTTP response can resume from a completed checkpoint. If a
worker stops between appending output and publishing the next checkpoint, the
export fails with a request to start a new export; replaying that uncertain
append would corrupt the bundle.
On WSL, `/mnt/c/...` and `C:\...` bundle paths are both supported.
Each build syncs the current bundle into Android before packaging and refreshes its launcher name. A bundle with an app icon supplies the launcher artwork. A bundle without one restores the Capacitor icons, including in a previously branded workspace.
Preparation and Android packaging repair older exported shells that loaded the quiz widget before exposing its configuration. Rebuilding a previously prepared bundle applies this repair to the packaged assets.
If the bundle includes a wordset-specific offline STT bundle, it is kept under `workspace/bundle/www/content/stt-models/...` and packaged into the APK with the rest of the web assets.
Archive preparation rejects compressed zip files larger than 2 GiB before opening them, absolute/traversal paths, symbolic links, more than 20,000 entries, entries larger than 2 GiB, and archives larger than 4 GiB uncompressed. Code-level overrides of the compressed-file limit remain hard-capped at 4 GiB. IPA training `data.json` entries are capped at 128 MiB before they are read into memory.

If you already have an offline app export zip and want to inject a mobile-ready STT bundle plus offline `Speaking Practice` metadata after the fact, run:

```bash
npm run inject:stt -- --bundle /absolute/path/to/ll-tools-offline-app.zip --stt-source /absolute/path/to/mobile-stt-bundle --ipa-zips-dir /absolute/path/to/ipa-training-zips
```

This updates the prepared bundle in `workspace/bundle/`, copies the STT model under `www/content/stt-models/...`, rebuilds the offline speaking-game catalog from the supplied IPA training zips, and writes a new `-with-stt.zip` next to the original export.

Injection validates the IPA targets and builds the complete replacement in
temporary storage before publishing the bundle, configuration, state and ZIP
together. Validation, model-copy, rewrite, ZIP-write and publication failures
preserve the previous outputs. ZIP staging and backups stay beside the output
ZIP so it may be on another volume. If the filesystem also refuses rollback,
the error lists retained backup paths for recovery. Missing STT manifests are
generated only in the staged model copy; original model inputs stay unchanged.
Keep the output ZIP outside the input bundle/model/IPA directories and the
prepared workspace/configuration. Bundle, model and IPA inputs must also stay
outside the published bundle, state, configuration and workspace ancestors.
Model inputs must not contain symbolic links or directory junctions, including
at the model root; injection rejects them before writing into the staged copy.

## Build a debug APK

```bash
npm run build:debug
```

Or prepare + build in one step:

```bash
npm run build:debug -- /absolute/path/to/ll-tools-offline-app.zip
```

The script creates the Android project on first run with `npx cap add android`, syncs the web assets, and builds a debug APK.

The export’s Android version code accepts whole numbers from 1 through
2,147,483,647. Keep the application ID stable and increase the version code for
an upgrade. The display version can contain Unicode text. The builder retains
valid exported package IDs. For older exports with an invalid leading digit or
underscore, it prefixes the affected component with `app`.

## Windows batch shortcut

From the plugin root on Windows, you can run:

```bat
build-offline-app-apk.bat
```

The batch script:

- prompts for the offline app export zip path
- accepts pasted paths with or without surrounding quotes
- installs dependencies on first run or when installed versions differ from the lockfile
- builds a debug APK
- stages the generated APK next to the selected zip, then replaces `<app-name>-<version>.apk` after the copy completes

You can also drag a zip file onto `build-offline-app-apk.bat` or pass the zip path as the first argument.

## Build a signed release APK

Set these environment variables first:

```bash
export LL_OFFLINE_KEYSTORE_PATH=/absolute/path/to/keystore.jks
export LL_OFFLINE_KEYSTORE_PASSWORD=...
export LL_OFFLINE_KEY_ALIAS=...
export LL_OFFLINE_KEY_ALIAS_PASSWORD=...
```

Then run:

```bash
npm run build:release -- /absolute/path/to/ll-tools-offline-app.zip
```

The release builder uses the Android SDK Build Tools `apksigner` to generate
APK signatures accepted by current Android versions. The signing configuration
is written to the ignored `capacitor.config.json`
for the release command and rewritten without signing secrets in its `finally`
handler. Keep that file private during the build. Successful debug and release
commands report their respective output directories under
`android/app/build/outputs/apk/`; the Windows batch shortcut also copies the APK
next to the input archive.

## Focused verification

Keep `@capacitor/core`, `@capacitor/android`, and `@capacitor/cli` aligned at
the pinned 8.4.3 security baseline. The maintainer's
[proxy-origin advisory](https://github.com/ionic-team/capacitor/security/advisories/GHSA-rvm3-566m-v7fv)
lists 8.4.3 as patched against remote content loading at the app origin through
the internal HTTP proxy path. Review advisories and native compatibility before
changing these synchronized pins, and run the builder tests and `npm audit`.
The Android runtime is packaged into each APK: rebuild and redistribute apps
with the patched runtime to repair installed copies. A WordPress plugin update
does not deliver this native runtime fix.

Keep `sharp` at 0.35.5 or newer for the
[librsvg advisory](https://github.com/lovell/sharp/security/advisories/GHSA-wq5f-xc86-pv6w)
and the CLI's transitive `brace-expansion` lock entry at 5.0.12 or newer for its
[denial-of-service advisories](https://github.com/advisories/GHSA-q2hr-2g5m-vwhr).
These build-time fixes do not require replacing existing APKs.
Launcher icons accept PNG, JPEG, or WebP filenames and byte signatures, within
the existing 10 MiB and 67,108,864-pixel limits. The builder rejects SVG and other
unsupported bytes before native metadata parsing, disables the SVG loader as
defense in depth, and uses the same bounded byte snapshot for every density.
An icon file changed after validation cannot switch a later render to another
format. This build-time sharp update does not require replacing existing APKs.

Keep `adm-zip` at 0.6.1 or newer: the upstream 0.6.1 release blocks extraction
through pre-existing destination symlinks (CVE-2026-76845 /
GHSA-vwc7-r8mq-g2x9). `tests/adm-zip-extraction-security.test.mjs` exercises
sync, async and single-entry extraction with overwrite enabled, checks that an
outside sentinel remains unchanged, and checks ordinary extraction still works.
On Windows the regression uses a directory junction; on other platforms it
uses a directory symlink. This is build-time Node tooling, excluded from the
packaged WordPress plugin by `.gitattributes`; a dependency-only fix does not
require a plugin version bump, WordPress deployment or APK rebuild.

From this directory, run `npm test` (`npm.cmd test` in PowerShell when needed)
for the Node archive/icon/configuration checks in
`tests/builder-hardening.test.mjs`. The icon regressions verify disguised SVG
and unsupported headers never reach native metadata, and valid PNG/JPEG/WebP
inputs still produce all launcher densities after the source file changes.
Run `npm audit` against the lockfile when updating dependencies.
Android PCM unit coverage is in
`android-overrides/app/src/test/java/com/lltools/offline/offline/quiz/stt/PcmAudioUtilsTest.java`;
it needs a prepared Android project and toolchain.
Node tests and a debug compile do not verify on-device navigation blocking,
microphone permissions, offline STT inference, sync, release signing, or
distribution. Check those on a controlled Android device before an APK rollout;
keep the app ID and signing identity stable so learner data survives an update.

WordPress-side coverage lives outside the builder: `OfflineAppExportTest` and
`OfflineAppSyncTest` under `../tests/Integration/`, plus
`offline-app-export-job-progress.spec.js`,
`wordset-offline-export-job-progress.spec.js`,
`offline-app-shell-launcher.spec.js`, `offline-progress-pagination.spec.js` and
`offline-app-sync-error-wp.spec.js` under `../tests/e2e/specs/`. Follow
`../tests/AI_TESTING_PLAYBOOK.md` before running the WordPress or browser tests.

### Offline launcher and progress checks

- `offline-app-shell-launcher.spec.js` covers the exported Study and Games
  views. Select All toggles the lessons matching the search. Clear removes
  every selection, including hidden lessons. Filtering and sorting reuse lesson
  metrics until a full or incremental progress update arrives.
- `offline-progress-pagination.spec.js` checks that sync preserves edits made
  while a request is pending and keeps errors out of a replacement session.
  If the learner switches accounts during sync, wait for the old request to
  finish, then refresh the latest account once, even with no queued answers.
  An incremental update wins a timestamp tie with the preceding snapshot
  across reloads and yields to the next full snapshot.
- The tracker indexes exported cards by progress word and prompt ID. Card IDs
  stay fixed within each exported lesson array. Replace the array when replacing
  its cards so the tracker can refresh its index. The pagination spec checks
  that a second answer and its sync avoid rescanning a 5,000-card pack.
- `prompt-card-progress-tracker.spec.js` covers linked cards, queue capacity
  and recovery after a reload. Pending activity includes events already sent
  until the server acknowledges them.

## Notes

- The exported web app is the source of truth for the APK build. Rebuild and reinstall the APK for content updates.
- Native Android overrides for the offline STT bridge live under `offline-app-builder/android-overrides/` and are copied into the generated Capacitor Android project during the build.
- The builder keeps generated files out of git via `.gitignore`.
- If you prefer Android Studio for release signing, run `npm run open:android` after preparing the bundle.
- The offline app now carries the `Study` and `Games` views from the export bundle. `Speaking Practice` is only shown offline when the export includes a packaged STT bundle for that wordset.
- Android offline STT now uses a bundled native `whisper.cpp` runtime exposed through `Capacitor.Plugins.LLToolsOfflineStt`.
- Offline STT input is capped at 15 seconds. The web shell rejects oversized blobs before PCM encoding, and the Android bridge, model session, and JNI layer enforce matching byte/sample ceilings before inference.
- The STT bundle must be a mobile-ready `whisper.cpp` bundle. A desktop Python training checkpoint by itself is not enough for Android inference.
- The simplest supported bundle is either:
  - a single `.bin` or `.gguf` Whisper model file, or
  - a directory with a `manifest.json` like:

```json
{
  "engine": "whisper.cpp",
  "modelPath": "model.bin",
  "language": "auto",
  "task": "transcribe"
}
```

- The runtime currently expects 16kHz mono PCM from the offline web app and resolves the model from the exported `embedded_model` metadata.

## December 2026 dependency security maintenance

Capacitor CLI 8.4.3 requests `tar` 7 for template extraction. Its scoped npm
override now requires `tar` 8.2.3 or later within 8.x. The lockfile selects
8.2.3, which fixes [entry buffer disclosure](https://github.com/advisories/GHSA-q6pp-gp3x-fc7h),
[interrupted gzip extraction](https://github.com/advisories/GHSA-qxp6-2fh7-hvwj)
and [symlink handling](https://github.com/advisories/GHSA-4fq2-59rh-c7cw).
Verify a fresh `cap add android` and `cap sync android` after any change.
The dependency security test checks that reading an entry returns exactly
the bytes of the selected file.

The lockfile pins patched `glob` 14.0.7 (GHSA-qxr8-q827-836c) and
`cross-spawn` 7.1.2 (GHSA-ghv9-86vm-4v8m). These are Capacitor CLI build-time
dependencies, through `rimraf` and `@ionic/utils-subprocess`; they are not
WordPress PHP or packaged Android application dependencies. Keep installs on
the committed lockfile with `npm ci`. Updating this tooling does not require
a WordPress release or an APK rebuild.

Run `npm test` for the builder suite, including excessive glob-ignore rejection
and literal Windows batch-argument forwarding, plus `npm audit` when updating
this chain. Dependency tests use isolated temporary files; no real bundle,
signing key, Android workspace or production site is touched.
