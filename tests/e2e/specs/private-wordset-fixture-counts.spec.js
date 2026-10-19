const { test, expect } = require('@playwright/test');
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const root = path.resolve(__dirname, '../../..');
const bash = process.platform === 'win32'
  ? path.join(process.env.ProgramFiles || 'C:\\Program Files', 'Git/bin/bash.exe')
  : (process.env.BASH || 'bash');

function prepareCounts(scenario) {
  const source = `
define('ABSPATH', __DIR__);
$scenario = getenv('LL_E2E_COUNT_SCENARIO');
$viewer = 37; $batches = 0; $scopes = [];
class WP_CLI { public static function error($message) { throw new RuntimeException($message); } }
function get_user_meta($id, $key, $single) {
    return $GLOBALS['scenario'] === 'foreign' ? 'foreign' : 'll-tools-e2e-private-wordset-access';
}
function get_term_meta($id, $key, $single) { return 'll-tools-e2e-private-wordset-access'; }
function get_current_user_id() { return $GLOBALS['viewer']; }
function wp_set_current_user($id) { $GLOBALS['viewer'] = $id; }
function ll_tools_wordset_buttons_shortcode_refresh_payload($atts, $tag) {
    $GLOBALS['scopes'][] = ['user' => get_current_user_id(), 'atts' => $atts, 'tag' => $tag];
    $GLOBALS['batches']++;
    if ($GLOBALS['scenario'] === 'worker-error') { throw new RuntimeException('worker failed'); }
    $ready = $GLOBALS['scenario'] === 'wrong-ready' ? 'hydrating' : 'ready';
    return [
        'complete' => $GLOBALS['scenario'] !== 'exhausted' && $GLOBALS['batches'] >= 3,
        'html' => '<a data-ll-wordset-id="91" data-ll-wordset-card-state="' . $ready . '">fixture</a>',
    ];
}
function ll_tools_get_wordset_button_items($hide, $eligible, &$complete, &$retry, $advance) {
    if (!$hide || !$eligible || $advance) { throw new RuntimeException('readback must not advance'); }
    $complete = true;
    return [['term' => (object) ['term_id' => 91], 'lesson_count' => $GLOBALS['scenario'] === 'wrong-count' ? 18 : 19]];
}
$source = file_get_contents('tests/e2e/fixtures/seed-private-wordset-access.php');
$dispatch = strpos($source, '$fixture_args =');
if ($dispatch === false) { throw new RuntimeException('fixture dispatcher missing'); }
eval(substr($source, 5, $dispatch - 5));
$result = null; $error = null;
try { $result = ll_tools_private_wordset_e2e_prepare_hub_counts(51, 91, 19); }
catch (Throwable $caught) { $error = $caught->getMessage(); }
echo json_encode(['result' => $result, 'error' => $error, 'viewer' => $viewer, 'batches' => $batches, 'scopes' => $scopes]);
`;
  const result = spawnSync(bash, ['tests/bin/php-local.sh', '-r', source], {
    cwd: root, encoding: 'utf8', timeout: 15000,
    env: { ...process.env, LL_E2E_COUNT_SCENARIO: scenario }
  });
  expect(result.error, result.error?.message).toBeUndefined();
  expect(result.status, result.stdout + result.stderr).toBe(0);
  return JSON.parse(result.stdout.trim());
}

test('private fixture prepares the exact manager scope and restores the caller', () => {
  const result = prepareCounts('ready');
  expect(result.error).toBeNull();
  expect(result.result).toEqual({ batches: 3, lessonCount: 19 });
  expect(result.viewer).toBe(37);
  expect(result.scopes).toEqual(Array.from({ length: 3 }, () => ({
    user: 51, atts: { class: 'll-e2e-private-wordset-hub', hide_empty: '1' }, tag: 'll_wordset_buttons'
  })));
});

test('private fixture refuses incomplete counts at its fixed batch limit', () => {
  const result = prepareCounts('exhausted');
  expect(result.error).toContain('128 batches or 120 seconds');
  expect(result.result).toBeNull();
  expect(result.batches).toBe(128);
  expect(result.viewer).toBe(37);
});

test('private fixture requires both the exact count and the ready card', () => {
  for (const scenario of ['wrong-count', 'wrong-ready']) {
    const result = prepareCounts(scenario);
    expect(result.error).toContain('expected exact count and ready card');
    expect(result.result).toBeNull();
    expect(result.viewer).toBe(37);
  }
});

test('private fixture restores the caller after a worker failure and rejects foreign ownership', () => {
  const failure = prepareCounts('worker-error');
  expect(failure.error).toBe('worker failed');
  expect(failure.viewer).toBe(37);
  const foreign = prepareCounts('foreign');
  expect(foreign.error).toContain('non-fixture manager or wordset');
  expect(foreign.batches).toBe(0);
  expect(foreign.viewer).toBe(37);
});
