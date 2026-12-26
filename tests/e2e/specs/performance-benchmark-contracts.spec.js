const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { test, expect } = require('@playwright/test');
const {
  MANIFEST_CHECKSUM_FORMAT,
  SCENARIO_COMPARISON_KEY_FORMAT,
  benchmarkRequiresAuthentication,
  buildBenchmarkScenarios,
  calculateBenchmarkTestTimeout,
  canonicalManifestJson,
  compareWithPrevious,
  findPreviousComparableRun,
  loadPerformanceManifest,
  manifestChecksum,
  scenarioComparisonKey,
  summarizeScenarioSamples,
  validateRecorderQueueCompletion
} = require('../helpers/performance-benchmark');

const pluginRoot = path.resolve(__dirname, '..', '..', '..');
const defaultManifestPath = path.join(
  pluginRoot,
  'tests',
  'performance',
  'fixtures',
  'performance-wordsets.json'
);
const gencManifestPath = path.join(
  pluginRoot,
  'tests',
  'performance',
  'fixtures',
  'performance-wordsets-genc.json'
);
const fixtureSeederPath = path.join(
  pluginRoot,
  'tests',
  'performance',
  'seed-performance-fixtures.php'
);
const categorySearchPreparerPath = path.join(
  pluginRoot,
  'tests',
  'performance',
  'prepare-performance-category-search.php'
);
const benchmarkRunnerPath = path.join(pluginRoot, 'tests', 'bin', 'run-performance-benchmark.sh');
const benchmarkSpecPath = path.join(pluginRoot, 'tests', 'e2e', 'specs', 'performance-benchmark.spec.js');
const performanceReadmePath = path.join(pluginRoot, 'tests', 'performance', 'README.md');
const recorderSummaryProfilerPath = path.join(
  pluginRoot,
  'tests',
  'performance',
  'profile-recorder-summary.php'
);
const e2eRunnerPath = path.join(pluginRoot, 'tests', 'bin', 'run-e2e.sh');
const wordsetPagesPath = path.join(pluginRoot, 'includes', 'pages', 'wordset-pages.php');
const wordsetPagesScriptPath = path.join(pluginRoot, 'js', 'wordset-pages.js');
const manifestVerifierPath = path.join(
  pluginRoot,
  'tests',
  'performance',
  'verify-performance-manifest.php'
);

function phpBinary() {
  const configured = String(process.env.PHP_BIN || '').trim();
  if (configured) {
    return configured;
  }

  const localWindowsPhp = 'C:\\php\\8.4\\php.exe';
  return process.platform === 'win32' && fs.existsSync(localWindowsPhp)
    ? localWindowsPhp
    : 'php';
}

function phpFunctionBlock(source, name) {
  const start = source.indexOf(`function ${name}(`);
  expect(start, `Missing PHP function ${name}`).toBeGreaterThanOrEqual(0);
  const end = source.indexOf('\nfunction ', start + 1);
  return source.slice(start, end === -1 ? source.length : end);
}

function pathForBash(filePath) {
  if (process.platform !== 'win32' || !/^[A-Za-z]:[\\/]/.test(filePath)) {
    return filePath;
  }

  const drive = filePath[0].toLowerCase();
  const remainder = filePath.slice(2).replace(/\\/g, '/');
  let drivePrefix = `/${drive}`;
  try {
    execFileSync('bash', ['-lc', `test -d /mnt/${drive}`], { stdio: 'ignore' });
    drivePrefix = `/mnt/${drive}`;
  } catch (_) {
    // Git Bash uses /c/... while WSL uses /mnt/c/....
  }
  return `${drivePrefix}${remainder}`;
}

test('performance manifest checksum is canonical across formatting, key order, and line endings', async ({}, testInfo) => {
  const expectedChecksum = 'bcb6e8fe385c21e8f27036bfbf5e461d92fa018c6db176dc95b8e365882d406e';
  const leftPath = testInfo.outputPath('manifest-lf.json');
  const rightPath = testInfo.outputPath('manifest-crlf.json');
  fs.mkdirSync(path.dirname(leftPath), { recursive: true });
  fs.writeFileSync(leftPath, '{\n  "b": [3, {"z": "last", "a": "first"}],\n  "a": 1\n}\n', 'utf8');
  fs.writeFileSync(rightPath, '{\r\n  "a": 1,\r\n  "b": [3, {"a": "first", "z": "last"}]\r\n}\r\n', 'utf8');

  expect(canonicalManifestJson({ b: [3, { z: 'last', a: 'first' }], a: 1 }))
    .toBe('{"a":1,"b":[3,{"a":"first","z":"last"}]}');
  expect(canonicalManifestJson({ number: 1.0, empty: {} })).toBe('{"empty":{},"number":1}');
  expect(() => canonicalManifestJson({ fraction: 0.5 })).toThrow(/safe integer range/);
  expect(manifestChecksum(leftPath)).toBe(expectedChecksum);
  expect(manifestChecksum(rightPath)).toBe(expectedChecksum);
});

test('stored fixture verifier accepts explicit JSON when cross-runtime stdin is unusable', async ({}, testInfo) => {
  const manifestPath = testInfo.outputPath('argv-contract-manifest.json');
  const manifest = {
    fixtureVersion: 'argv-contract-v1',
    benchmarkTargetSize: 'small',
    wordsets: [{ size: 'small', slug: 'argv-contract', categoryCount: 1, wordsPerCategory: 1 }]
  };
  fs.mkdirSync(path.dirname(manifestPath), { recursive: true });
  fs.writeFileSync(manifestPath, `${JSON.stringify(manifest)}\n`, 'utf8');

  const storedFixture = JSON.stringify({
    fixture_version: manifest.fixtureVersion,
    manifest_sha256: manifestChecksum(manifestPath),
    manifest_checksum_format: MANIFEST_CHECKSUM_FORMAT
  });
  const output = execFileSync(
    phpBinary(),
    [manifestVerifierPath, '--verify-stored', manifestPath, storedFixture],
    {
      encoding: 'utf8',
      input: '{invalid redirected stdin'
    }
  );

  expect(output).toContain('Stored performance fixture verified: version argv-contract-v1');
});

test('benchmark runtime rejects a manifest changed after runner verification', async ({}, testInfo) => {
  const manifestPath = testInfo.outputPath('runtime-manifest.json');
  const manifest = {
    fixtureVersion: 'runtime-contract-v1',
    benchmarkTargetSize: 'small',
    wordsets: [{ size: 'small', slug: 'runtime-contract', categoryCount: 1, wordsPerCategory: 1 }]
  };
  fs.mkdirSync(path.dirname(manifestPath), { recursive: true });
  fs.writeFileSync(manifestPath, `${JSON.stringify(manifest)}\n`, 'utf8');

  const previousManifest = process.env.LL_E2E_PERF_FIXTURE_MANIFEST;
  const previousChecksum = process.env.LL_E2E_PERF_MANIFEST_SHA256;
  try {
    process.env.LL_E2E_PERF_FIXTURE_MANIFEST = manifestPath;
    process.env.LL_E2E_PERF_MANIFEST_SHA256 = manifestChecksum(manifestPath);
    expect(loadPerformanceManifest().manifest.fixtureVersion).toBe('runtime-contract-v1');

    process.env.LL_E2E_PERF_MANIFEST_SHA256 = '0'.repeat(64);
    expect(() => loadPerformanceManifest()).toThrow(/checksum changed after runner verification/);
  } finally {
    if (typeof previousManifest === 'undefined') {
      delete process.env.LL_E2E_PERF_FIXTURE_MANIFEST;
    } else {
      process.env.LL_E2E_PERF_FIXTURE_MANIFEST = previousManifest;
    }
    if (typeof previousChecksum === 'undefined') {
      delete process.env.LL_E2E_PERF_MANIFEST_SHA256;
    } else {
      process.env.LL_E2E_PERF_MANIFEST_SHA256 = previousChecksum;
    }
  }
});

test('profile runner locks one authoritative manifest history and report through child env loading', async ({}, testInfo) => {
  const runner = fs.readFileSync(benchmarkRunnerPath, 'utf8');
  const e2eRunner = fs.readFileSync(e2eRunnerPath, 'utf8');
  const configureProfile = runner.slice(
    runner.indexOf('configure_perf_profile()'),
    runner.indexOf('\ncanonical_perf_manifest_path()')
  );

  expect(configureProfile).toContain('export LL_TOOLS_PERF_FIXTURE_MANIFEST="$PERF_MANIFEST_PATH"');
  expect(configureProfile).toContain('export LL_E2E_PERF_FIXTURE_MANIFEST="$manifest_rel"');
  expect(configureProfile).toContain('export LL_E2E_PERF_HISTORY_FILE="$history_rel"');
  expect(configureProfile).toContain('export LL_E2E_PERF_REPORT_FILE="$report_rel"');
  expect(configureProfile).not.toContain('LL_TOOLS_PERF_FIXTURE_MANIFEST:-$');
  expect(runner).toContain('ll_tools_perf_caller_env_has_key "$key"');
  expect(runner).toContain('export LL_E2E_PERF_CONFIG_LOCKED=1');
  expect(runner).toContain('option get ll_tools_performance_fixture_manifest');
  expect(runner).toContain('--verify-stored "$PERF_MANIFEST_PATH"');
  expect(runner).toContain('"$stored_fixture_json"; then');
  expect(runner).not.toContain('declare -A');
  expect(e2eRunner).not.toContain('declare -A');

  const captureIndex = e2eRunner.indexOf('locked_perf_values+=("${!env_var}")');
  const envLoadIndex = e2eRunner.indexOf('load_env_file_literal "$TESTS_DIR/.env"');
  const restoreIndex = e2eRunner.indexOf('export "$env_var=${locked_perf_values[$locked_index]}"');
  expect(captureIndex).toBeGreaterThanOrEqual(0);
  expect(envLoadIndex).toBeGreaterThan(captureIndex);
  expect(restoreIndex).toBeGreaterThan(envLoadIndex);
  expect(e2eRunner).toContain('LL_E2E_PERF_FIXTURE_MANIFEST');
  expect(e2eRunner).toContain('LL_E2E_PERF_HISTORY_FILE');
  expect(e2eRunner).toContain('LL_E2E_PERF_REPORT_FILE');
  expect(e2eRunner).toContain('LL_E2E_PERF_MANIFEST_SHA256');
  expect(e2eRunner).toContain('[[ "$env_var" == LL_E2E_PERF_* ]]');
  expect(e2eRunner).toContain('LL_E2E_PERF_RUNS');
  expect(e2eRunner).toContain('LL_E2E_PERF_WRITE_HISTORY');
  expect(e2eRunner).toContain('LL_E2E_PERF_COMPARE_HISTORY');
  expect(e2eRunner).toContain('LL_E2E_PERF_RECORDER_QUEUE_COMPLETION_MS');

  const tempRoot = testInfo.outputPath('locked-runner-env');
  const tempTestsDir = path.join(tempRoot, 'tests');
  const tempBinDir = path.join(tempTestsDir, 'bin');
  const tempRunnerPath = path.join(tempBinDir, 'run-e2e.sh');
  fs.mkdirSync(tempBinDir, { recursive: true });
  fs.copyFileSync(e2eRunnerPath, tempRunnerPath);
  // The runner sources its shared startup selector even in contract-only mode.
  fs.copyFileSync(path.join(path.dirname(e2eRunnerPath), 'local-test-runtime.sh'), path.join(tempBinDir, 'local-test-runtime.sh'));

  const conflictingValues = {
    LL_E2E_PERF_FIXTURE_MANIFEST: 'env-file-manifest.json',
    LL_E2E_PERF_HISTORY_FILE: 'env-file-history.jsonl',
    LL_E2E_PERF_REPORT_FILE: 'env-file-report.json',
    LL_E2E_PERF_MANIFEST_SHA256: 'f'.repeat(64),
    LL_E2E_PERF_RUNS: '9',
    LL_E2E_PERF_WRITE_HISTORY: '1',
    LL_E2E_PERF_COMPARE_HISTORY: '1',
    LL_E2E_PERF_RECORDER_QUEUE_COMPLETION_MS: '999999',
    LL_E2E_PERF_MAX_ACTIONABLE_MS: '888888'
  };
  const conflictingEnv = Object.entries(conflictingValues)
    .map(([key, value]) => `${key}=${value}`)
    .join('\n');
  fs.writeFileSync(path.join(tempTestsDir, '.env'), `${conflictingEnv}\n`, 'utf8');
  fs.writeFileSync(path.join(tempTestsDir, '.env.local'), `${conflictingEnv}\n`, 'utf8');

  const callerValues = {
    LL_E2E_PERF_CONFIG_LOCKED: '1',
    LL_E2E_PERF_CONFIG_CONTRACT_ONLY: '1',
    LL_E2E_PERF_FIXTURE_MANIFEST: 'caller-manifest.json',
    LL_E2E_PERF_HISTORY_FILE: 'caller-history.jsonl',
    LL_E2E_PERF_REPORT_FILE: 'caller-report.json',
    LL_E2E_PERF_MANIFEST_SHA256: 'a'.repeat(64),
    LL_E2E_PERF_RUNS: '1',
    LL_E2E_PERF_WRITE_HISTORY: '0',
    LL_E2E_PERF_COMPARE_HISTORY: '0',
    LL_E2E_PERF_RECORDER_QUEUE_COMPLETION_MS: '120000',
    LL_E2E_PERF_MAX_ACTIONABLE_MS: '30000'
  };
  const wslenv = [
    process.env.WSLENV || '',
    ...Object.keys(callerValues)
  ].filter(Boolean).join(':');
  const output = execFileSync('bash', [pathForBash(tempRunnerPath)], {
    cwd: pluginRoot,
    encoding: 'utf8',
    env: {
      ...process.env,
      ...callerValues,
      WSLENV: wslenv
    }
  });
  const resolvedValues = Object.fromEntries(output.trim().split(/\r?\n/).map((line) => {
    const separator = line.indexOf('=');
    return [line.slice(0, separator), line.slice(separator + 1)];
  }));
  Object.entries(callerValues).forEach(([key, value]) => {
    if (key !== 'LL_E2E_PERF_CONFIG_LOCKED') {
      expect(resolvedValues[key]).toBe(value);
    }
  });
});

test('Git Bash runner preserves browser URL path environment values for Windows Node', async () => {
  const runner = fs.readFileSync(e2eRunnerPath, 'utf8');
  const start = runner.indexOf('append_wslenv_var()');
  const end = runner.indexOf('if [[ ! -d "$E2E_DIR" ]]', start);
  expect(start).toBeGreaterThanOrEqual(0);
  expect(end).toBeGreaterThan(start);
  expect(end).toBeLessThan(runner.indexOf('exec node "$PLAYWRIGHT_CLI" test'));

  // Run the real environment setup without invoking Local, npm or a browser.
  const setup = [
    'set -eu',
    'perf_config_lock_requested=0',
    'WSLENV=KEEP',
    'MSYS2_ENV_CONV_EXCL=KEEP',
    runner.slice(start, end),
    'echo "$WSLENV"',
    'echo "$MSYS2_ENV_CONV_EXCL"'
  ].join('\n');
  const bash = process.platform === 'win32'
    ? path.join(process.env.ProgramFiles || 'C:\\Program Files', 'Git', 'bin', 'bash.exe')
    : 'bash';
  const [forwarded, literal] = execFileSync(bash, ['-s'], { input: setup, encoding: 'utf8' }).trim().split(/\r?\n/);
  const paths = ['KEEP', 'LL_E2E_LEARN_PATH', 'LL_E2E_STANDALONE_PATH',
    'LL_E2E_PAGE_SPEED_PATH', 'LL_E2E_WORDSET_PAGE_SPEED_PATH'];
  expect(literal.split(';')).toEqual(paths);
  expect(forwarded.split(':')).toEqual(expect.arrayContaining([...paths, 'LL_E2E_WORDSET_PAGE_SPEED_SELECTOR']));
});

test('Genç profile matches production-scale dimensions and includes settings and recorder queue scenarios', async () => {
  const manifest = JSON.parse(fs.readFileSync(gencManifestPath, 'utf8'));
  const target = manifest.wordsets.find((wordset) => wordset.size === manifest.benchmarkTargetSize);
  expect(target).toMatchObject({
    size: 'genc',
    categoryCount: 209,
    wordsPerCategory: 13
  });
  expect(target.categoryCount * target.wordsPerCategory).toBe(2717);
  expect(manifest.media).toMatchObject({
    imagePerWord: true,
    audioPerWord: true,
    audioPerWordCount: 3,
    attachmentPreview: {
      enabled: true,
      sizeName: 'medium',
      maxWidth: 300,
      maxHeight: 300,
      maxSourceImages: 24
    }
  });
  expect(manifest.fixtureVersion).toBe('2026-09-25-genc.2');
  expect(target.categoryCount * target.wordsPerCategory * manifest.media.audioPerWordCount).toBe(8151);
  expect(manifest.recorderQueue).toMatchObject({
    enabled: true,
    wordsetSlug: 'll-perf-genc'
  });
  expect(manifest.recorderQueue.desiredRecordingTypes).toContain('question');
  expect(benchmarkRequiresAuthentication(manifest)).toBe(true);

  const scenarios = buildBenchmarkScenarios(manifest);
  const byName = Object.fromEntries(scenarios.map((scenario) => [scenario.name, scenario]));
  expect(byName['wordset-genc-settings-hub-load']).toMatchObject({
    path: '/ll-perf-genc/settings/',
    requiresAuth: true,
    primaryMetric: 'firstActionableMs',
    comparisonVersion: 1
  });
  expect(byName['wordset-genc-search-filter'].comparisonVersion).toBe(2);
  expect(byName['learn-grid-genc-quiz-popup']).toMatchObject({
    comparisonVersion: 3,
    comparisonSemantics: 'quiz-popup-answer-ready-v3'
  });
  expect(byName['wordset-genc-recorder-queues-initial-load']).toMatchObject({
    path: '/ll-perf-genc/settings/?ll_wordset_tool=recorder-queues',
    requiresAuth: true,
    primaryMetric: 'firstActionableMs',
    minActionableCount: 3,
    initialCategoryCount: 3,
    batchSize: 6,
    comparisonVersion: 2
  });
  expect(byName['wordset-genc-recorder-queues-initial-load'].selector)
    .toContain(':not([data-ll-recorder-queue-summary-placeholder])');
  expect(byName['wordset-genc-recorder-queues-lazy-completion']).toMatchObject({
    path: '/ll-perf-genc/settings/?ll_wordset_tool=recorder-queues',
    requiresAuth: true,
    primaryMetric: 'interactionMs',
    action: 'recorder-queue-lazy-completion',
    expectedCategoryCount: 209,
    initialCategoryCount: 3,
    batchSize: 6,
    maxBatchRequestCount: 36,
    maxConcurrentBatchRequestCount: 1,
    comparisonVersion: 2
  });
  expect(validateRecorderQueueCompletion(
    byName['wordset-genc-recorder-queues-lazy-completion'],
    209,
    36,
    1
  )).toBe(209);
  expect(() => validateRecorderQueueCompletion(
    byName['wordset-genc-recorder-queues-lazy-completion'],
    1
  )).toThrow(/loaded 1 categories; expected 209/);
  expect(() => validateRecorderQueueCompletion(
    byName['wordset-genc-recorder-queues-lazy-completion'],
    209,
    37
  )).toThrow(/issued 37 summary requests; expected at most 36/);
  expect(() => validateRecorderQueueCompletion(
    byName['wordset-genc-recorder-queues-lazy-completion'],
    209,
    36,
    2
  )).toThrow(/reached 2 concurrent summary requests; expected at most 1/);
});

test('warm 209-category recorder manifest leaves zero summary AJAX work and isolates one stale category', async () => {
  const manifest = JSON.parse(fs.readFileSync(gencManifestPath, 'utf8'));
  const target = manifest.wordsets.find((wordset) => wordset.size === manifest.benchmarkTargetSize);
  const scenarios = buildBenchmarkScenarios(manifest);
  const completionScenario = scenarios.find((scenario) => scenario.action === 'recorder-queue-lazy-completion');
  const source = fs.readFileSync(wordsetPagesPath, 'utf8');
  const script = fs.readFileSync(wordsetPagesScriptPath, 'utf8');
  const renderContent = phpFunctionBlock(source, 'll_tools_render_wordset_page_content');
  const buildRows = phpFunctionBlock(source, 'll_tools_wordset_page_get_recorder_queue_rows');
  const buildSummaries = phpFunctionBlock(source, 'll_tools_wordset_page_build_recorder_queue_summary_groups');
  const renderQueues = phpFunctionBlock(source, 'll_tools_wordset_page_render_settings_recorder_queues_tool');

  expect(target.categoryCount).toBe(209);
  expect(completionScenario).toMatchObject({
    expectedCategoryCount: 209,
    initialCategoryCount: 3,
    batchSize: 6
  });

  // The only normal visible overview is the stream path, so it gives
  // manifest-only summary construction the complete canonical catalog.
  expect(renderContent).toMatch(
    /'summary_categories'\s*=>\s*\$recorder_queue_stream_categories/
  );
  expect(buildRows).toMatch(
    /\$summary_category_page\s*=\s*\$stream_view\s*\?\s*ll_tools_wordset_page_normalize_recorder_queue_summary_categories\(\$summary_categories\)/s
  );
  expect(buildRows).toMatch(
    /\['manifest_only'\s*=>\s*true\]/
  );

  // One scope-manifest lookup covers the full catalog. Manifest-only rendering
  // cannot fall through to N per-category payload reads or bounded scans.
  expect((buildSummaries.match(/ll_tools_wordset_page_get_recorder_queue_summary_manifest_payload\(/g) || []))
    .toHaveLength(1);
  expect(buildSummaries).toMatch(
    /\$loaded_from_manifest\s*=\s*is_array\(\$manifest_entry\).*?hash_equals\(\$source_signature,\s*\(string\)\s*\(\$manifest_entry\['source_signature'\]/s
  );
  expect(buildSummaries).toMatch(
    /\$payload\s*=\s*\$loaded_from_manifest.*?:\s*\(\$manifest_only\s*\?\s*null\s*:\s*ll_tools_wordset_page_get_cached_payload/s
  );
  expect(buildSummaries).toMatch(
    /if\s*\(\s*!\$manifest_only\s*&&\s*!\$is_fresh.*?ll_tools_wordset_page_build_recorder_queue_summary_group\(/s
  );
  expect(buildSummaries).toMatch(
    /'ll_tools_wordset_recorder_queue_summary_cache_ttl',\s*30\s*\*\s*DAY_IN_SECONDS/s
  );
  expect(buildSummaries).toMatch(
    /'ll_tools_wordset_recorder_queue_summary_manifest_cache_ttl',\s*30\s*\*\s*DAY_IN_SECONDS/s
  );

  // Current manifest entries render as cards (or disappear when exactly empty),
  // while only stale identities leave placeholders for the AJAX client.
  expect(renderQueues).toMatch(
    /\$stream_scan_complete\s*=\s*\$stream_source_current\s*&&\s*!empty\(\$stream_category_state\['complete'\]\)/
  );
  expect(renderQueues).toMatch(
    /if\s*\(\$stream_scan_complete\s*&&\s*isset\(\$stream_group_lookup\[\$stream_category_slug\]\)\).*?continue;/s
  );
  expect(renderQueues).toMatch(
    /if\s*\(\$stream_scan_complete\)\s*{\s*continue;\s*}/s
  );
  expect(renderQueues).toContain(
    "ll_tools_wordset_page_render_recorder_queue_category_placeholder($stream_category, ['neutral' => true])"
  );
  expect(script).toContain('const $pending = $(pendingNodes.slice(0, requestBatchSize));');
  expect(script).toMatch(
    /if\s*\(getRecorderQueueSummaryPlaceholders\(\)\.length\)\s*{\s*requestRecorderQueueSummaryBatch\(\);\s*}/s
  );

  const categorySlugs = Array.from(
    { length: target.categoryCount },
    (_, index) => `ll-perf-genc-category-${index + 1}`
  );
  const unresolvedFor = (currentSlugs) => categorySlugs.filter((slug) => !currentSlugs.has(slug));
  expect(unresolvedFor(new Set(categorySlugs))).toHaveLength(0);

  const currentExceptOne = new Set(categorySlugs);
  const staleSlug = categorySlugs[137];
  currentExceptOne.delete(staleSlug);
  const staleBatch = unresolvedFor(currentExceptOne)
    .slice(0, completionScenario.initialCategoryCount);
  expect(staleBatch).toEqual([staleSlug]);
});

test('recorder completion benchmark follows the viewport-driven serial loading contract', async () => {
  const benchmarkSpec = fs.readFileSync(benchmarkSpecPath, 'utf8');
  expect(benchmarkSpec).toContain('sentinel.scrollIntoViewIfNeeded');
  expect(benchmarkSpec).not.toContain('loadMore.click');
  expect(benchmarkSpec).toContain("classList.contains('has-load-error')");
  expect(benchmarkSpec).toContain("page.on('requestfinished', recorderQueueRequestSettledListener)");
  expect(benchmarkSpec).toContain('getRecorderQueueMaxConcurrentBatchRequestCount');
  expect(benchmarkSpec).toContain('getRecorderQueueBatchRequestTimings');
  expect(benchmarkSpec).toContain('summaryRequestResponseStart');
  expect(benchmarkSpec).toContain('mediaTransferBytes');
  expect(benchmarkSpec).toContain('interactionSummaryRequestDuration');
  expect(benchmarkSpec).toContain('interactionMediaTransferBytes');
  expect(benchmarkSpec).toContain("readEnvFlag('LL_E2E_PERF_RECORDER_BLOCK_MEDIA', false)");
  expect(benchmarkSpec).toContain("readEnvFlag('LL_E2E_PERF_RECORDER_ONLY', false)");
  expect(benchmarkSpec).toContain('diagnosticProfile: RECORDER_DIAGNOSTIC_PROFILE');
  expect(benchmarkSpec).toContain('Isolated recorder diagnostic is excluded from comparison and history.');
  expect(benchmarkSpec).toContain('performance-benchmark-recorder-failure-diagnostic');
  expect(benchmarkSpec).toContain('error.recorderQueueDiagnostic');
  expect(benchmarkSpec).toContain("await page.route('**/*', recorderMediaRoute)");
  expect(benchmarkSpec).toContain("await page.unroute('**/*', recorderMediaRoute)");
});

test('Genç fixture preview metadata is truthful, pooled, bounded, and fail-closed', () => {
  const source = fs.readFileSync(fixtureSeederPath, 'utf8');
  const previewContract = phpFunctionBlock(source, 'll_tools_perf_seed_attachment_preview_contract');
  const mediaContext = phpFunctionBlock(source, 'll_tools_perf_seed_media_context');
  const previewPreflight = phpFunctionBlock(source, 'll_tools_perf_seed_preflight_attachment_preview');
  const materializeMedia = phpFunctionBlock(source, 'll_tools_perf_seed_materialized_media_file');
  const previewMetadata = phpFunctionBlock(source, 'll_tools_perf_seed_attachment_preview_metadata');
  const attachment = phpFunctionBlock(source, 'll_tools_perf_seed_attachment');
  const seedRun = phpFunctionBlock(source, 'll_tools_perf_seed_run');

  expect(previewContract).toContain("$size_name !== 'medium'");
  expect(previewContract).toContain('$max_source_images > 24');
  expect(mediaContext).toContain("$image_limit = min($image_limit, (int) $attachment_preview['max_source_images']);");
  expect(previewPreflight).toContain('ll_tools_perf_seed_fixture_upload_dir()');
  expect(previewPreflight).toContain('failed preview preflight write/readback');
  expect(previewPreflight).toContain("str_starts_with($normalized_temporary_file, $preflight_root)");
  expect(previewPreflight).toContain("wp_normalize_path($saved_path) !== wp_normalize_path($temporary_output)");
  expect(previewPreflight).toContain('Enable GD or Imagick for the seeder PHP process before retrying.');
  expect(seedRun.indexOf('ll_tools_perf_seed_preflight_attachment_preview($media_context);'))
    .toBeLessThan(seedRun.indexOf('ll_tools_perf_seed_reset_fixture($manifest)'));
  expect(previewMetadata).toContain("hash_file('sha256', $file)");
  expect(previewMetadata).toContain('ll_tools_perf_seed_attachment_preview_metadata_cache()');
  expect(previewMetadata.indexOf('isset($metadata_cache[$metadata_cache_key])'))
    .toBeLessThan(previewMetadata.indexOf('wp_getimagesize($file)'));
  expect(previewMetadata).toContain("(int) $full_info[0] <= (int) $contract['max_width']");
  expect(previewMetadata).toContain('wp_get_image_editor($file)');
  expect(previewMetadata).toContain("$editor->resize(");
  expect(previewMetadata).toContain("$editor->save($preview_file)");
  expect(previewMetadata).toContain("count($registry) >= (int) $contract['max_source_images']");
  expect(previewMetadata).toContain('failed bounded readback verification');
  expect(attachment).toContain("$attachment_metadata['width'] = (int) $preview_metadata['full_width'];");
  expect(attachment).toContain("$attachment_metadata['sizes'][(string) $preview_contract['size_name']]");
  expect(materializeMedia).toContain('Unable to materialize performance fixture');
  expect(materializeMedia).toContain('fallback is missing or empty');
  expect(source).not.toContain('wp_generate_attachment_metadata(');
});

test('recorder summary server profiler stays fixed, bounded, and exact-key-only', () => {
  const profiler = fs.readFileSync(recorderSummaryProfilerPath, 'utf8');
  const readme = fs.readFileSync(performanceReadmePath, 'utf8');

  expect(profiler).toContain('$repository_root = dirname(__DIR__, 2);');
  expect(profiler).toContain("$wordset_slug !== 'll-perf-genc'");
  expect(profiler).toContain("$recorder_login !== 'll-perf-genc-recorder'");
  expect(profiler).toContain('$expected_category_count !== 209');
  expect(profiler).toContain('$words_per_category !== 13');
  expect(profiler).toContain('$batch_size !== 6');
  expect(profiler).toContain('$max_batches > 120');
  expect(profiler).toContain('$max_seconds > 300');
  expect(profiler).toContain('$max_attempts_per_slug = 8;');
  expect(profiler).toContain('ll_tools_wordset_page_delete_durable_cached_payload');
  expect(profiler).toContain("in_array($phase, ['cold', 'reset'], true)");
  expect(profiler).toContain('$browser_selected_recorder_user_id !== $recorder_user_id');
  expect(profiler).toContain('$expected_cache_key_count = $expected_category_count + 2;');
  expect(profiler).toContain("$profile_locale = sanitize_key((string) get_locale());");
  expect(profiler).toContain("'per_category_schema' => $per_category_cache_schema");
  expect(profiler).toContain("'rebuild_started' => false");
  expect(profiler).not.toMatch(/\n\s*wp_cache_flush\s*\(/);
  expect(readme).toContain('wp eval-file tests/performance/profile-recorder-summary.php cold 80 180');
  expect(readme).toContain('wp eval-file tests/performance/profile-recorder-summary.php warm 80 180');
  expect(readme).toContain('wp eval-file tests/performance/profile-recorder-summary.php reset');
});

test('performance runner prepares durable category search before timing it', async () => {
  const runner = fs.readFileSync(benchmarkRunnerPath, 'utf8');
  const preparer = fs.readFileSync(categorySearchPreparerPath, 'utf8');
  const benchmarkSpec = fs.readFileSync(benchmarkSpecPath, 'utf8');
  const defaultManifest = JSON.parse(fs.readFileSync(defaultManifestPath, 'utf8'));

  const verifyIndex = runner.indexOf('verify_seeded_perf_fixture\n');
  const prepareIndex = runner.indexOf('prepare_perf_category_search_index\n');
  const seedOnlyIndex = runner.indexOf('if [[ "${LL_PERF_SEED_ONLY:-0}" == "1" ]]');
  expect(verifyIndex).toBeGreaterThanOrEqual(0);
  expect(prepareIndex).toBeGreaterThan(verifyIndex);
  expect(seedOnlyIndex).toBeGreaterThan(prepareIndex);
  expect(runner).toContain('prepare-performance-category-search.php');
  expect(runner).toContain('"manifest=$runtime_manifest"');
  expect(preparer).toContain("isset($_SERVER['argv']) && is_array($_SERVER['argv'])");
  expect(preparer).toContain("array_slice(array_values($_SERVER['argv']), 1)");

  expect(preparer).toContain("$manifest['benchmarkTargetSize']");
  expect(defaultManifest.benchmarkTargetSize).toBeUndefined();
  expect(defaultManifest.wordsets.some((wordset) => wordset.size === 'large')).toBe(true);
  expect(preparer).toContain("$manifest['benchmarkTargetSize'] ?? 'large'");
  expect(preparer).toContain("sanitize_key((string) ($wordset['size'] ?? '')) === 'large'");
  expect(preparer).toContain('$target_wordset = $wordsets[count($wordsets) - 1]');
  expect(preparer).toContain('ll_tools_wordset_category_search_process_rebuild_batch($wordset_id)');
  expect(preparer).toContain('ll_tools_wordset_category_search_state_is_ready($wordset_id, $source_signature, $state)');
  expect(preparer).toContain('$maximum_steps = min(10000, max(30');
  expect(preparer).toContain('$no_progress_steps >= 20');
  expect(preparer).toContain('$source_signature = ll_tools_wordset_category_search_dependency_signature($wordset_id)');
  expect(preparer).toContain('if (!hash_equals($source_signature, $current_signature))');
  expect(preparer).toContain("!empty($state['terminal'])");
  expect(preparer).toContain('COUNT(DISTINCT word_id)');
  expect(preparer).toContain('ll_tools_wordset_category_search_cleanup_old_generations($wordset_id, $generation)');
  expect(preparer).toContain('AND generation <> %s');
  expect(preparer).toContain('$maximum_cleanup_steps = min(10000');
  expect(preparer).toContain('wp_clear_scheduled_hook(LL_TOOLS_WORDSET_CATEGORY_SEARCH_REBUILD_HOOK, [$wordset_id])');
  expect(preparer).toContain("!hash_equals($generation, (string) ($final_state['published_generation'] ?? ''))");

  expect(benchmarkSpec).toContain("document.querySelector('[data-ll-wordset-page-search-error]')");
  expect(benchmarkSpec).toContain('unexpectedly reached its Retry state after the category-index readiness preflight');
  expect(benchmarkSpec).toContain('schemaVersion: 2');
  expect(benchmarkSpec).toContain('Skipping history write because the Git worktree is dirty.');
});

test('benchmark timeout budget scales with runnable scenarios, runs, warmups, and action limits', async () => {
  const scenarios = [
    { name: 'navigation', kind: 'navigation' },
    { name: 'quiz', kind: 'interaction', action: 'quiz-popup' },
    { name: 'recorder', kind: 'interaction', action: 'recorder-queue-lazy-completion' }
  ];
  const options = {
    runsPerScenario: 2,
    warmupAttempts: 3,
    warmupRetryDelayMs: 50,
    maxDomContentLoadedMs: 100,
    maxActionableMs: 200,
    maxLoadMs: 300,
    maxInteractionMs: 400,
    navigationGraceMs: 1000,
    fixedOverheadMs: 5000,
    perScenarioOverheadMs: 700,
    perRunOverheadMs: 900
  };

  // Navigation timeout: 1300. Warmups: 3 * 1300 + 2 * 50 = 4000.
  // Measured navigation: 1300 + 2 * 200 + 300 = 2000.
  // Each base run: 4000 + 2000 + 900 = 6900.
  // Quiz action: 200 + 2 * 400 = 1000; recorder action: 200 + 400 = 600.
  expect(calculateBenchmarkTestTimeout(scenarios, options)).toBe(
    5000
      + (700 + (2 * 6900))
      + (700 + (2 * 7900))
      + (700 + (2 * 7500))
  );
  expect(calculateBenchmarkTestTimeout(scenarios.slice(0, 1), options)).toBe(19500);
  expect(calculateBenchmarkTestTimeout(scenarios.slice(0, 1), {
    ...options,
    runsPerScenario: 4
  })).toBe(33300);
  expect(calculateBenchmarkTestTimeout(scenarios.slice(0, 1), {
    ...options,
    warmupAttempts: 4
  })).toBe(22200);
  expect(calculateBenchmarkTestTimeout(scenarios, {
    ...options,
    maxRecorderQueueCompletionMs: 1200
  })).toBe(calculateBenchmarkTestTimeout(scenarios, options) + 1600);
});

test('performance fixture seeding defers category maintenance and batches localized writes', async () => {
  const source = fs.readFileSync(fixtureSeederPath, 'utf8');
  const beginBulk = phpFunctionBlock(source, 'll_tools_perf_seed_begin_bulk_mode');
  const endMaintenance = phpFunctionBlock(source, 'll_tools_perf_seed_end_category_maintenance');
  const insertMeta = phpFunctionBlock(source, 'll_tools_perf_seed_insert_post_meta_rows');
  const insertRelationships = phpFunctionBlock(source, 'll_tools_perf_seed_insert_term_relationships');
  const fixtureQuizPages = phpFunctionBlock(source, 'll_tools_perf_seed_query_fixture_quiz_pages_for_category');
  const run = phpFunctionBlock(source, 'll_tools_perf_seed_run');

  expect(beginBulk).toContain("ll_tools_begin_deferred_category_maintenance('performance-fixture-seed')");
  expect(endMaintenance).toContain('ll_tools_end_deferred_category_maintenance(false)');
  expect(endMaintenance).toContain("$maintenance_state['queued_category_ids']");

  const restoreIndex = run.indexOf('ll_tools_perf_seed_end_category_maintenance($bulk_state);');
  const createPagesIndex = run.indexOf('ll_tools_perf_seed_create_pages($manifest, $seeded_wordsets);');
  expect(restoreIndex).toBeGreaterThanOrEqual(0);
  expect(createPagesIndex).toBeGreaterThan(restoreIndex);
  expect(run).toContain('ll_tools_perf_seed_end_bulk_mode($bulk_state);');

  expect(insertMeta).toContain('INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES');
  expect(insertMeta).toContain("implode(', ', $placeholders)");
  expect(insertMeta).not.toContain('$wpdb->insert(');
  expect((insertMeta.match(/\$wpdb->query\(/g) || [])).toHaveLength(1);

  expect(insertRelationships).toContain('INSERT IGNORE INTO {$wpdb->term_relationships}');
  expect(insertRelationships).toContain("implode(', ', $placeholders)");
  expect((insertRelationships.match(/\$wpdb->query\(/g) || [])).toHaveLength(1);

  expect(fixtureQuizPages).toContain("'relation' => 'AND'");
  expect(fixtureQuizPages).toContain("'key' => $quiz_page_category_meta");
  expect(fixtureQuizPages).toContain("'key' => LL_TOOLS_PERF_FIXTURE_META_KEY");
  expect(fixtureQuizPages).toContain("'value' => LL_TOOLS_PERF_FIXTURE_KEY");
});

test('performance fixture reuse requires the exact canonical manifest checksum', async () => {
  const source = fs.readFileSync(fixtureSeederPath, 'utf8');
  const currentFixture = phpFunctionBlock(source, 'll_tools_perf_seed_get_current_fixture_summary');
  const run = phpFunctionBlock(source, 'll_tools_perf_seed_run');
  const reuseBranch = run.slice(0, run.indexOf('$bulk_state = ll_tools_perf_seed_begin_bulk_mode();'));

  expect(currentFixture).toContain(
    'll_tools_perf_manifest_stored_checksum_is_current($stored, $manifest_checksum)'
  );
  expect(currentFixture).toContain('fixture manifest checksum missing, legacy, or changed');
  expect(reuseBranch).not.toContain("$stored_manifest['manifest_sha256']");
  expect(reuseBranch).not.toContain('update_option(LL_TOOLS_PERF_FIXTURE_MANIFEST_OPTION');
});

test('history comparison migrates once from raw hashes then enforces canonical manifest hashes', async () => {
  const throttleProfile = {
    latencyMs: 150,
    downloadKbps: 1600,
    uploadKbps: 750,
    cpuSlowdownRate: 1
  };
  const legacy = {
    fixtureVersion: 'fixture-1',
    fixtureManifest: { sha256: 'raw-platform-specific-hash' },
    throttleProfile,
    runsPerScenario: 3,
    git: { dirty: false }
  };
  const current = {
    fixtureVersion: 'fixture-1',
    fixtureManifest: {
      sha256: 'canonical-hash',
      checksumFormat: MANIFEST_CHECKSUM_FORMAT
    },
    throttleProfile,
    runsPerScenario: 3,
    git: { dirty: false }
  };
  expect(findPreviousComparableRun([legacy], current)).toBe(legacy);

  const differentCanonical = {
    fixtureVersion: 'fixture-1',
    fixtureManifest: {
      sha256: 'different-canonical-hash',
      checksumFormat: MANIFEST_CHECKSUM_FORMAT
    },
    throttleProfile,
    runsPerScenario: 3,
    git: { dirty: false }
  };
  expect(findPreviousComparableRun([differentCanonical], current)).toBeNull();
  expect(findPreviousComparableRun([legacy, differentCanonical], current)).toBeNull();
  expect(findPreviousComparableRun([
    legacy,
    { ...differentCanonical, runsPerScenario: 1 }
  ], current)).toBeNull();

  const matchingLegacy = {
    ...legacy,
    fixtureManifest: { sha256: 'raw-platform-specific-hash' }
  };
  const changedLegacy = {
    ...legacy,
    fixtureManifest: { sha256: 'different-raw-hash' }
  };
  expect(findPreviousComparableRun([matchingLegacy], legacy)).toBe(matchingLegacy);
  expect(findPreviousComparableRun([changedLegacy], legacy)).toBeNull();

  expect(findPreviousComparableRun([{ ...current, git: { dirty: true } }], current)).toBeNull();
  expect(findPreviousComparableRun([current, { ...current, git: { dirty: true } }], current)).toBe(current);
  expect(findPreviousComparableRun([{ ...current, git: { dirty: false, statusLineCount: 1 } }], current)).toBeNull();
  expect(findPreviousComparableRun([{ ...current, runsPerScenario: 1 }], current)).toBeNull();
  expect(findPreviousComparableRun([current], { ...current, runsPerScenario: 1 })).toBeNull();
});

test('history comparison requires an exact scenario measurement contract', async () => {
  const baseScenario = {
    name: 'quiz-ready',
    kind: 'interaction',
    path: '/learn/',
    selector: '.trigger',
    minActionableCount: 2,
    primaryMetric: 'interactionMs',
    action: 'quiz-popup',
    comparisonSemantics: 'quiz-popup-mode-ready-v1'
  };
  const sample = {
    domContentLoadedMs: 100,
    firstActionableMs: 120,
    loadEventMs: 140,
    responseStartMs: 20,
    responseEndMs: 40,
    interactionMs: 1200
  };
  const currentScenario = summarizeScenarioSamples(baseScenario, [sample]);
  const matchingScenario = summarizeScenarioSamples(baseScenario, [{ ...sample, interactionMs: 500 }]);
  const changedScenario = summarizeScenarioSamples(
    { ...baseScenario, comparisonSemantics: 'quiz-popup-shell-visible-v1' },
    [{ ...sample, interactionMs: 200 }]
  );
  const currentRecord = { scenarios: [currentScenario] };

  expect(currentScenario.comparisonKeyFormat).toBe(SCENARIO_COMPARISON_KEY_FORMAT);
  expect(currentScenario.comparisonKey).toBe(scenarioComparisonKey(baseScenario));
  expect(scenarioComparisonKey({ ...baseScenario, selector: '.changed' })).not.toBe(currentScenario.comparisonKey);
  expect(scenarioComparisonKey({ ...baseScenario, action: 'changed-action' })).not.toBe(currentScenario.comparisonKey);
  expect(scenarioComparisonKey({ ...baseScenario, query: 'changed-query' })).not.toBe(currentScenario.comparisonKey);
  expect(scenarioComparisonKey({ ...baseScenario, maxBatchRequestCount: 36 })).not.toBe(currentScenario.comparisonKey);
  expect(compareWithPrevious(currentRecord, { scenarios: [matchingScenario] })[0]).toMatchObject({
    previousMs: 500,
    comparable: true,
    failed: true
  });
  expect(compareWithPrevious(currentRecord, { scenarios: [changedScenario] })[0]).toMatchObject({
    previousMs: 0,
    comparable: false,
    skipReason: 'scenario-contract-changed',
    failed: false
  });
  expect(compareWithPrevious(currentRecord, {
    scenarios: [{ ...matchingScenario, comparisonKey: undefined }]
  })[0]).toMatchObject({
    previousMs: 500,
    comparable: true,
    skipReason: '',
    failed: true
  });
  expect(compareWithPrevious({
    scenarios: [summarizeScenarioSamples({ ...baseScenario, comparisonVersion: 2 }, [sample])]
  }, {
    scenarios: [{ ...matchingScenario, comparisonKey: undefined }]
  })[0]).toMatchObject({
    previousMs: 0,
    comparable: false,
    skipReason: 'scenario-contract-changed',
    failed: false
  });
});
