const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const { installRequestGuard } = require('../helpers/request-guard');

function phpMock(source, payload) {
  const bash = process.platform === 'win32' ? path.join(process.env.ProgramFiles || 'C:\\Program Files', 'Git/bin/bash.exe') : (process.env.BASH || 'bash');
  const result = spawnSync(bash, ['tests/bin/php-local.sh', '-r', source], {
    cwd: path.resolve(__dirname, '../../..'), encoding: 'utf8', timeout: 15000,
    env: { ...process.env, LL_E2E_PHP_MOCK: Buffer.from(JSON.stringify(payload)).toString('base64') }
  });
  expect(result.error, result.error?.message).toBeUndefined();
  expect(result.status, result.stdout + result.stderr).toBe(0);
  return JSON.parse(result.stdout.trim());
}

function teacherSeedMock(testInfo, scenario, overrides = {}) {
  const directory = testInfo.outputPath(`php-${scenario}`);
  fs.mkdirSync(path.join(directory, 'wp-admin/includes'), { recursive: true });
  fs.writeFileSync(path.join(directory, 'wp-admin/includes/user.php'), '<?php // Mock user functions are already loaded.');
  const input = {
    origin: 'https://fixture.test/wordpress/', token: 'a8f22077-b12b-4de5-92d7-e6b5375ab1de', adminLogin: 'fixture_admin', fixtures: {},
    records: {
      terms: [
        { key: 'wordsetId', taxonomy: 'wordset', slug: 'owned-wordset', name: 'Owned wordset' },
        { key: 'categoryId', taxonomy: 'word-category', slug: 'owned-category', name: 'Owned category' }
      ],
      users: [
        { key: 'teacherUserId', login: 'owned_teacher', email: 'teacher@example.test', password: 'fixture-password', role: 'll_tools_teacher' },
        { key: 'existingLearnerUserId', login: 'owned_learner', email: 'learner@example.test', password: 'fixture-password', role: 'll_tools_learner' }
      ],
      registeredUser: { login: 'owned_signup', email: 'signup@example.test' },
      words: [{ title: 'Owned one' }, { title: 'Owned two' }, { title: 'Owned three' }]
    }, ...overrides
  };
  return phpMock('require json_decode(base64_decode(getenv("LL_E2E_PHP_MOCK")), true)["mockPath"];', {
    directory, input, scenario, cleanup: !['origin', 'collision'].includes(scenario), foreignStudent: scenario === 'foreign-class-student',
    mockPath: path.resolve(__dirname, '../fixtures/teacher-fixture-mock.php'), fixturePath: path.resolve(__dirname, '../fixtures/seed-teacher-classes.php')
  });
}

test('teacher fixture refuses a different site before any mutation', async ({}, testInfo) => {
  for (const origin of ['https://other.test/wordpress/', 'https://fixture.test/other-installation/']) {
    const result = teacherSeedMock(testInfo, 'origin', { origin });
    expect(result.setupError).toContain('does not match');
    expect(result.mutations).toEqual([]);
  }
});

test('teacher fixture batches and cleans only owned records using the configured administrator', async ({}, testInfo) => {
  for (const adminLogin of ['fixture_admin', 'admin@example.test']) {
    const result = teacherSeedMock(testInfo, 'roundtrip', { adminLogin });
    expect(result.setupError).toBeNull();
    expect(result.cleanupError).toBeNull();
    expect(result.seed.fixtures.wordIds).toHaveLength(3);
    expect(result.cleanup.removed).toEqual({ classes: 0, users: 2, words: 3, terms: 2 });
    expect(result.reassigned).toEqual([5, 5]);
    expect(result.remaining).toEqual({ users: 1, terms: 0, posts: 0 });
  }
});

test('teacher fixture recovers a partial word setup without a returned ID', async ({}, testInfo) => {
  const result = teacherSeedMock(testInfo, 'partial-word');
  expect(result.setupError).toContain('publication failed');
  expect(result.cleanupError).toBeNull();
  expect(result.cleanup.removed).toEqual({ classes: 0, users: 2, words: 3, terms: 2 });
  expect(result.remaining).toEqual({ users: 1, terms: 0, posts: 0 });
});

test('teacher fixture defines scoped text categories before word publication hooks run', async ({}, testInfo) => {
  const result = teacherSeedMock(testInfo, 'publication-hooks');
  expect(result.setupError).toBeNull();
  expect(result.cleanupError).toBeNull();
  expect(result.clonedCategories).toBe(0);
  expect(result.savedWords).toEqual(Array.from({ length: 3 }, () => ({
    status: 'publish',
    scope: { wordset: [result.seed.fixtures.wordsetId], 'word-category': [result.seed.fixtures.categoryId] }
  })));
  expect(result.remaining).toEqual({ users: 1, terms: 0, posts: 0 });
});

test('teacher fixture refuses a preexisting unmarked identity before creating records', async ({}, testInfo) => {
  const result = teacherSeedMock(testInfo, 'collision');
  expect(result.setupError).toContain('occupied or not owned');
  expect(result.mutations).toEqual([]);
});

for (const scenario of ['foreign-marker', 'foreign-scope', 'unmarked-signup', 'foreign-class-student']) {
  test(`teacher fixture preflights every ownership boundary before cleanup: ${scenario}`, async ({}, testInfo) => {
    const result = teacherSeedMock(testInfo, scenario);
    expect(result.setupError).toBeNull();
    expect(result.cleanupError).toBeTruthy();
    expect(result.mutations.filter((mutation) => mutation.startsWith('delete-'))).toEqual([]);
  });
}

test('signup guard marks only its matching newly registered fixture account', async ({}, testInfo) => {
  const fixtureToken = 'a8f22077-b12b-4de5-92d7-e6b5375ab1de';
  const identity = { username: 'e2e_owned_signup', email: 'e2e_owned_signup@example.test' };
  const guard = installRequestGuard({ mode: 'registration-mail', ...identity, fixtureToken }, testInfo.outputPath('mu-plugins'));
  try {
    const post = { action: 'll_tools_register_learner', user_login: identity.username, user_email: identity.email, ll_e2e_guard_token: guard.token };
    const source = `
define('ABSPATH', __DIR__);
$data = json_decode(base64_decode(getenv('LL_E2E_PHP_MOCK')), true);
$_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = $data['post']; $actions = []; $writes = [];
function add_filter(...$args) {}
function add_action($name, $callback, $priority) { $GLOBALS['actions'][$name] = $callback; }
function get_userdata($id) { return (object) $GLOBALS['data']['registered']; }
function update_user_meta($id, $key, $value) { $GLOBALS['writes'][] = [$id, $key, $value]; }
require $data['path'];
if (isset($actions['user_register'])) { $actions['user_register'](17); }
echo json_encode($writes);
`;
    const payload = { path: guard.installedPath, post, registered: { user_login: identity.username, user_email: identity.email } };
    expect(phpMock(source, payload)).toEqual([[17, '_ll_tools_e2e_teacher_fixture', fixtureToken]]);
    for (const changed of [
      { post: { ...post, ll_e2e_guard_token: 'foreign-token' } },
      { post: { ...post, user_login: 'unrelated' } },
      { registered: { ...payload.registered, user_login: 'unrelated' } },
      { registered: { ...payload.registered, user_email: 'different@example.test' } }
    ]) {
      expect(phpMock(source, { ...payload, ...changed })).toEqual([]);
    }
  } finally { guard.cleanup(); }
});

for (const reporterEnvironment of ['none', 'file', 'dir', 'name', 'all']) {
test(`teacher teardown survives a body timeout and partial setup failure in an independent context (${reporterEnvironment} reporter environment)`, async ({}, testInfo) => {
  const directory = testInfo.outputPath('isolated-run');
  fs.mkdirSync(directory, { recursive: true });
  const eventsPath = path.join(directory, 'cleanup-events.jsonl');
  const reportPath = path.join(directory, 'child-report.json');
  const parentReportPath = path.join(directory, 'report.json');
  const parentReport = 'Parent report must remain untouched.\n';
  fs.writeFileSync(parentReportPath, parentReport);
  const helperPath = path.resolve(__dirname, '../helpers/teacher-fixture-cleanup');
  fs.writeFileSync(path.join(directory, 'playwright.config.js'), `module.exports = { testDir: '.', timeout: 3000, workers: 1, retries: 0, reporter: [['json', { outputFile: ${JSON.stringify(reportPath)} }]], outputDir: ${JSON.stringify(path.join(directory, 'output'))} };`);
  fs.writeFileSync(path.join(directory, 'lifecycle.spec.js'), `
const { test: base } = require(${JSON.stringify(require.resolve('@playwright/test'))});
const fs = require('node:fs');
const { teacherFixtureCleanup } = require(${JSON.stringify(helperPath)});
let originalContext;
function record(event) { fs.appendFileSync(${JSON.stringify(eventsPath)}, JSON.stringify(event) + '\\n'); }
const test = base.extend({ owned: teacherFixtureCleanup(async (page, classId, className, fixtures) => {
  if (page.context() === originalContext) throw new Error('Cleanup reused the expired body context.');
  // Exceed both the body budget and the runner's default teardown budget.
  if (fixtures.id === 17) await page.waitForTimeout(3500);
  await page.goto('data:text/html,<title>Cleanup is usable</title>');
  record({ event: 'cleanup', classId, className, fixtures, title: await page.title() });
  page.context().on('close', () => record({ event: 'closed', id: fixtures.id }));
}, 5000) });
test('body timeout stays visible', async ({ page, owned }) => {
  originalContext = page.context();
  owned.fixtures = { id: 17 }; owned.classId = '71'; owned.className = 'Owned timeout class';
  test.setTimeout(200);
  await new Promise(() => {});
});
test('partial setup error stays visible', async ({ page, owned }) => {
  originalContext = page.context();
  owned.fixtures = { id: 18 }; owned.className = 'Owned partial setup class';
  throw new Error('intentional-partial-setup-error');
});
`);
  const childEnvironment = { ...process.env, FORCE_COLOR: '0', NO_COLOR: '1' };
  // Reproduce each inherited parent output setting, including their combination.
  const parentOutputs = { FILE: parentReportPath, DIR: directory, NAME: 'report.json' };
  for (const [suffix, value] of Object.entries(parentOutputs)) {
    if (reporterEnvironment === 'all' || reporterEnvironment === suffix.toLowerCase()) {
      childEnvironment[`PLAYWRIGHT_JSON_OUTPUT_${suffix}`] = value;
    }
  }
  // The child owns its report; inherited output paths can overwrite the parent
  // report and redirect JSON away from stdout even when its reporter is json.
  for (const suffix of Object.keys(parentOutputs)) {
    delete childEnvironment[`PLAYWRIGHT_JSON_OUTPUT_${suffix}`];
  }
  const result = spawnSync(process.execPath, [require.resolve('@playwright/test/cli'), 'test', '--config', path.join(directory, 'playwright.config.js')], {
    cwd: directory, encoding: 'utf8', timeout: 25000,
    env: childEnvironment
  });
  expect(result.error, result.error?.message).toBeUndefined();
  expect(result.status, result.stdout + result.stderr).toBe(1);
  expect(fs.readFileSync(parentReportPath, 'utf8')).toBe(parentReport);
  const report = JSON.parse(fs.readFileSync(reportPath, 'utf8'));
  expect(report.errors, result.stdout + result.stderr).toEqual([]);
  const results = report.suites[0].specs.map((spec) => spec.tests[0].results[0]);
  expect(results.map((entry) => entry.status)).toEqual(['timedOut', 'failed']);
  expect(results[1].error.message).toContain('intentional-partial-setup-error');
  const events = fs.readFileSync(eventsPath, 'utf8').trim().split('\n').map((line) => JSON.parse(line));
  expect(events.filter((event) => event.event === 'cleanup')).toEqual([
    { event: 'cleanup', classId: '71', className: 'Owned timeout class', fixtures: { id: 17 }, title: 'Cleanup is usable' },
    { event: 'cleanup', classId: '', className: 'Owned partial setup class', fixtures: { id: 18 }, title: 'Cleanup is usable' }
  ]);
  expect(events.filter((event) => event.event === 'closed').map((event) => event.id)).toEqual([17, 18]);
});
}
