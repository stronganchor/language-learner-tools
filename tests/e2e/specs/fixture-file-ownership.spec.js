const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const { publishOwnedFixtureFile } = require('../helpers/owned-fixture-file');
const { assertImportPageIdle } = require('../helpers/import-fixture-state');
const { installRequestGuard } = require('../helpers/request-guard');

const repoRoot = path.resolve(__dirname, '../../..');
const bash = process.platform === 'win32'
  ? path.join(process.env.ProgramFiles || 'C:\\Program Files', 'Git', 'bin', 'bash.exe')
  : (process.env.BASH || 'bash');

function phpMock(source, payload) {
  const result = spawnSync(bash, ['tests/bin/php-local.sh', '-r', source], {
    cwd: repoRoot, encoding: 'utf8', timeout: 15000,
    env: { ...process.env, LL_E2E_PHP_MOCK: Buffer.from(JSON.stringify(payload)).toString('base64') }
  });
  expect(result.error, result.error?.message).toBeUndefined();
  expect(result.status, result.stdout + result.stderr).toBe(0);
  return JSON.parse(result.stdout.trim());
}

const guardMock = `
define('ABSPATH', __DIR__);
$data = json_decode(base64_decode(getenv('LL_E2E_PHP_MOCK')), true);
$_SERVER['REQUEST_METHOD'] = $data['method'] ?? 'POST'; $_POST = $data['post'];
$filters = []; $actions = []; $response = null;
function add_filter($name, $callback, $priority) { $GLOBALS['filters'][$name] = $callback; }
function add_action($name, $callback, $priority) { $GLOBALS['actions'][$name] = $callback; }
function wp_send_json_error($body, $status) { $GLOBALS['response'] = ['body' => $body, 'status' => $status]; }
require $data['path'];
if (isset($actions['wp_ajax_ll_tools_offline_app_sync'])) { $actions['wp_ajax_ll_tools_offline_app_sync'](); }
echo json_encode(['mail' => isset($filters['pre_wp_mail']) ? $filters['pre_wp_mail'](null) : null, 'response' => $response]);
`;

function fixturePaths(testInfo) {
  const source = testInfo.outputPath('source.zip');
  const destination = testInfo.outputPath('published.zip');
  fs.mkdirSync(path.dirname(source), { recursive: true });
  fs.writeFileSync(source, 'owned fixture bytes');
  return { source, destination };
}

test('fixture publication never replaces an existing destination', async ({}, testInfo) => {
  const { source, destination } = fixturePaths(testInfo);
  fs.writeFileSync(destination, 'preexisting bytes');
  expect(() => publishOwnedFixtureFile(source, destination)).toThrow(/EEXIST/);
  expect(fs.readFileSync(destination, 'utf8')).toBe('preexisting bytes');
});

test('fixture cleanup removes its unchanged publication and tolerates repeated cleanup', async ({}, testInfo) => {
  const { source, destination } = fixturePaths(testInfo);
  const cleanup = publishOwnedFixtureFile(source, destination);
  expect(fs.readFileSync(destination, 'utf8')).toBe('owned fixture bytes');
  cleanup();
  cleanup();
  expect(fs.existsSync(destination)).toBe(false);
  expect(fs.readFileSync(source, 'utf8')).toBe('owned fixture bytes');
});

test('fixture cleanup preserves a destination changed after publication', async ({}, testInfo) => {
  const { source, destination } = fixturePaths(testInfo);
  const cleanup = publishOwnedFixtureFile(source, destination);
  fs.writeFileSync(destination, 'replacement bytes');
  expect(cleanup).toThrow(/ownership changed/);
  expect(fs.readFileSync(destination, 'utf8')).toBe('replacement bytes');
});

test('import fixture accepts only explicit idle configuration without executing page scripts', async () => {
  const html = '<script>throw new Error("must not execute");</script>\nvar llToolsImportUi = {"activeImportJob":null};\n';
  expect(() => assertImportPageIdle(html)).not.toThrow();
  expect(() => assertImportPageIdle('<html>missing configuration</html>')).toThrow(/configuration is missing/);
  expect(() => assertImportPageIdle('var llToolsImportUi = {};')).toThrow(/unrelated job/);
});

for (const status of ['running', 'paused']) {
  test(`import fixture refuses a preexisting ${status} job`, async () => {
    const html = `var llToolsImportUi = ${JSON.stringify({ activeImportJob: { id: 'unrelated', status } })};`;
    expect(() => assertImportPageIdle(html)).toThrow(/will not resume or discard an unrelated job/);
  });
}

test('temporary request guards preserve preexisting MU files and remove only their own file', async ({}, testInfo) => {
  const directory = testInfo.outputPath('mu-plugins');
  fs.mkdirSync(directory, { recursive: true });
  const legacy = path.join(directory, 'll-tools-e2e-offline-sync-error.php');
  fs.writeFileSync(legacy, 'preexisting MU plugin');
  const guard = installRequestGuard({ mode: 'offline-conflict' }, directory);
  expect(guard.installedPath).not.toBe(legacy);
  expect(fs.readFileSync(legacy, 'utf8')).toBe('preexisting MU plugin');
  guard.cleanup();
  expect(fs.readdirSync(directory)).toEqual([path.basename(legacy)]);
});

test('offline conflict guard requires its token, exact action, POST method, and unexpired lease', async ({}, testInfo) => {
  const guard = installRequestGuard({ mode: 'offline-conflict' }, testInfo.outputPath('mu-plugins'));
  const source = fs.readFileSync(guard.installedPath, 'utf8');
  try {
    const post = { action: 'll_tools_offline_app_sync', ll_e2e_guard_token: guard.token };
    expect(phpMock(guardMock, { path: guard.installedPath, post })).toMatchObject({ mail: null, response: { status: 409, body: { code: 'll_tools_e2e_offline_sync_conflict' } } });
    for (const request of [
      { post: { action: post.action } },
      { post: { ...post, ll_e2e_guard_token: 'unrelated' } },
      { post: { ...post, action: 'unrelated_action' } },
      { method: 'GET', post }
    ]) {
      expect(phpMock(guardMock, { path: guard.installedPath, ...request })).toEqual({ mail: null, response: null });
    }
    const encoded = source.match(/base64_decode\('([^']+)'\)/)[1];
    const config = JSON.parse(Buffer.from(encoded, 'base64').toString());
    config.expires = 1;
    fs.writeFileSync(guard.installedPath, source.replace(encoded, Buffer.from(JSON.stringify(config)).toString('base64')));
    expect(phpMock(guardMock, { path: guard.installedPath, post })).toEqual({ mail: null, response: null });
  } finally {
    fs.writeFileSync(guard.installedPath, source);
    guard.cleanup();
  }
});

test('registration mail suppression applies only to the exact owned signup request', async ({}, testInfo) => {
  const identity = { username: 'e2e-owned-learner', email: 'e2e-owned-learner@example.invalid' };
  const guard = installRequestGuard({ mode: 'registration-mail', ...identity }, testInfo.outputPath('mu-plugins'));
  try {
    const post = { action: 'll_tools_register_learner', ll_e2e_guard_token: guard.token, user_login: identity.username, user_email: identity.email };
    expect(phpMock(guardMock, { path: guard.installedPath, post })).toEqual({ mail: true, response: null });
    for (const changed of [{ user_login: 'unrelated' }, { user_email: 'other@example.invalid' }, { action: 'unrelated' }, { ll_e2e_guard_token: '' }]) {
      expect(phpMock(guardMock, { path: guard.installedPath, post: { ...post, ...changed } })).toEqual({ mail: null, response: null });
    }
    const probe = phpMock(guardMock, { path: guard.installedPath, post: { action: 'll_tools_e2e_guard_probe', ll_e2e_guard_token: guard.token } });
    expect(probe).toEqual({ ready: true, action: post.action, mode: 'registration-mail' });
    await expect(guard.verify({ request: { post: async () => ({ ok: () => true, json: async () => probe }) } })).resolves.toBeUndefined();
    await expect(guard.verify({ request: { post: async () => ({ ok: () => true, json: async () => ({ ready: false }) }) } })).rejects.toThrow(/refusing to submit/);
  } finally { guard.cleanup(); }
});

for (const marker of ['', 'foreign-fixture', 'll-tools-e2e-prompt-card-upload']) {
  test(`prompt recorder fixture requires exact ownership before any cleanup: ${marker || 'unmarked'}`, () => {
    const result = phpMock(`
define('ABSPATH', __DIR__);
define('OBJECT', 'OBJECT');
$data = json_decode(base64_decode(getenv('LL_E2E_PHP_MOCK')), true);
class WP_User { public $ID = 17; }
class WP_CLI { public static function error($message) { throw new RuntimeException($message); } }
function get_page_by_path(...$args) { return null; }
function get_term_by(...$args) { return null; }
function get_user_by(...$args) { return new WP_User(); }
function get_user_meta(...$args) { return $GLOBALS['data']['marker']; }
function get_posts(...$args) { throw new RuntimeException('owned-fixture-cleanup-reached'); }
try { require $data['path']; } catch (RuntimeException $error) { echo json_encode(['message' => $error->getMessage()]); }
`, { path: path.resolve(__dirname, '../fixtures/seed-prompt-card-upload.php'), marker });
    expect(result.message).toMatch(marker === 'll-tools-e2e-prompt-card-upload' ? /owned-fixture-cleanup-reached/ : /Refusing to overwrite existing user/);
  });
}
