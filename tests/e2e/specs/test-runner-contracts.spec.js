const { test, expect } = require('@playwright/test');
const childProcess = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const repoRoot = path.resolve(__dirname, '../../..');
const bash = process.platform === 'win32'
  ? path.join(process.env.ProgramFiles || 'C:\\Program Files', 'Git', 'bin', 'bash.exe')
  : (process.env.BASH || 'bash');

const coreBootstrapFiles = [
  'wp-settings.php',
  'wp-includes/class-wp-site-query.php', 'wp-includes/class-wp-network-query.php',
  'wp-includes/class-wp-site.php', 'wp-includes/class-wp-network.php',
  'wp-includes/ms-blogs.php', 'wp-includes/ms-settings.php', 'wp-includes/ms-load.php',
  'wp-includes/ms-site.php', 'wp-includes/ms-network.php', 'wp-includes/ms-functions.php',
  'wp-includes/ms-default-constants.php', 'wp-includes/ms-default-filters.php', 'wp-includes/ms-deprecated.php',
  'wp-admin/includes/ms.php', 'wp-admin/includes/ms-admin-filters.php', 'wp-admin/includes/ms-deprecated.php'
];

function writeCoreFixture(core, missingFile = '') {
  for (const file of coreBootstrapFiles.filter(file => file !== missingFile)) {
    fs.mkdirSync(path.dirname(path.join(core, file)), { recursive: true });
    fs.writeFileSync(path.join(core, file), '');
  }
}

for (const transport of ['curl', 'wget']) {
  test(`test installer retries an interrupted ${transport} download without trusting partial cache bytes`, () => {
    const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-download-'));
    try {
      const result = childProcess.spawnSync(bash, ['-c', `
set -euo pipefail
export LL_TOOLS_INSTALL_WP_TESTS_LIBRARY_ONLY=1
source tests/bin/install-wp-tests.sh
command() {
    if [[ "$1" == "-v" && "$2" == "curl" && "$DOWNLOAD_TRANSPORT" == "wget" ]]; then return 1; fi
    builtin command "$@"
}
transport_calls=0
curl() {
    transport_calls=$((transport_calls + 1))
    if [[ "$transport_calls" == "1" ]]; then printf partial > "$4"; return 22; fi
    printf complete > "$4"
}
wget() {
    transport_calls=$((transport_calls + 1))
    if [[ "$transport_calls" == "1" ]]; then printf partial > "$2"; return 22; fi
    printf complete > "$2"
}
target="$DOWNLOAD_FIXTURE/archive.tar.gz"
if download https://example.invalid/fixture "$target"; then exit 90; else [[ "$?" == "22" ]] || exit 91; fi
[[ ! -e "$target" ]] || exit 92
download https://example.invalid/fixture "$target"
[[ "$(cat "$target")" == "complete" ]] || exit 93
download https://example.invalid/fixture "$target"
[[ "$transport_calls" == "2" ]] || exit 94
`], { cwd: repoRoot, env: { ...process.env, DOWNLOAD_TRANSPORT: transport, DOWNLOAD_FIXTURE: fixture.replace(/\\/g, '/') }, encoding: 'utf8', timeout: 10000 });
      expect(result.error, result.error?.message).toBeUndefined();
      expect(result.status, result.stdout + result.stderr).toBe(0);
      expect(fs.readdirSync(fixture)).toEqual(['archive.tar.gz']);
      expect(fs.readFileSync(path.join(fixture, 'archive.tar.gz'), 'utf8')).toBe('complete');
    } finally { fs.rmSync(fixture, { recursive: true, force: true }); }
  });
}

function runDatabaseGuard({ metadata = true, resolver = 'success', database = 'local', host = '127.0.0.1:15151', allowLive = false, explicitTarget = false } = {}) {
  const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-db-guard-'));
  try {
    const bin = path.join(fixture, 'tests', 'bin');
    fs.mkdirSync(bin, { recursive: true });
    for (const file of ['install-wp-tests.sh', 'windows-php-runtime.sh', 'wordpress-test-core.sh']) {
      fs.copyFileSync(path.join(repoRoot, 'tests', 'bin', file), path.join(bin, file));
    }
    if (metadata) fs.writeFileSync(path.join(fixture, 'local-site.json'), '{}');
    const resolverBody = resolver === 'failure'
      ? 'exit 3\n'
      : `printf '%s\\n' "export WP_TEST_DB_PASS='fixture-secret'"${resolver === 'incomplete' ? '' : ' "export LOCAL_LIVE_DB_NAME=\'local\'" "export LOCAL_LIVE_DB_HOST=\'127.0.0.1:15151\'"'}\n`;
    fs.writeFileSync(path.join(bin, 'setup-local-env.sh'), `#!/usr/bin/env bash\nprintf 'called\\n' >> "$GUARD_CALLS"\n${resolverBody}`);
    const environment = {
      ...process.env,
      LL_TOOLS_INSTALL_WP_TESTS_LIBRARY_ONLY: '1',
      WP_TEST_DB_NAME: database,
      WP_TEST_DB_HOST: host,
      ALLOW_LIVE_SITE_TEST_DB: allowLive ? '1' : '0',
      GUARD_CALLS: path.join(fixture, 'resolver-calls').replace(/\\/g, '/'),
      LOCAL_LIVE_DB_NAME: explicitTarget ? 'local' : '',
      LOCAL_LIVE_DB_HOST: explicitTarget ? '127.0.0.1:15151' : '',
      LOCAL_SITE_JSON: ''
    };
    const result = childProcess.spawnSync(bash, ['-c', `
set -euo pipefail
source tests/bin/install-wp-tests.sh
# The guard must never need Python or execute MySQL during this check.
python3() { printf 'unexpected Python invocation\\n' >&2; return 97; }
mysql() { printf 'unexpected MySQL invocation\\n' >&2; return 98; }
ensure_safe_database_target
printf 'accepted\\n'
`], { cwd: fixture, env: environment, encoding: 'utf8', timeout: 10000 });
    const callsFile = path.join(fixture, 'resolver-calls');
    return { ...result, resolverCalls: fs.existsSync(callsFile) ? fs.readFileSync(callsFile, 'utf8').trim().split(/\r?\n/).length : 0 };
  } finally {
    fs.rmSync(fixture, { recursive: true, force: true });
  }
}

for (const host of ['127.0.0.1:15151', 'localhost:15151']) {
  test(`direct WordPress test installation refuses the resolved live database at ${host}`, () => {
    const result = runDatabaseGuard({ host });
    expect(result.status).toBe(1);
    expect(result.stderr).toContain('Refusing to use the live Local site database');
    expect(result.stdout).not.toContain('accepted');
    expect(result.stdout + result.stderr).not.toContain('fixture-secret');
    expect(result.resolverCalls).toBe(1);
  });
}

for (const options of [{ database: 'local_test' }, { host: '127.0.0.1:15152' }]) {
  test(`test installation accepts an isolated database identity ${JSON.stringify(options)}`, () => {
    const result = runDatabaseGuard(options);
    expect(result.status, result.stderr).toBe(0);
    expect(result.stdout.trim()).toBe('accepted');
    expect(result.stderr).toBe('');
    expect(result.resolverCalls).toBe(1);
  });
}

for (const resolver of ['failure', 'incomplete']) {
  test(`test installation fails closed when present Local metadata has ${resolver} resolution`, () => {
    const result = runDatabaseGuard({ resolver, database: 'local_test' });
    expect(result.status).toBe(2);
    expect(result.stderr).toContain('refusing to continue');
    expect(result.stdout).not.toContain('accepted');
    expect(result.stdout + result.stderr).not.toContain('fixture-secret');
    expect(result.resolverCalls).toBe(1);
  });
}

test('ordinary CI checkouts without Local metadata do not require Local or Python', () => {
  const result = runDatabaseGuard({ metadata: false });
  expect(result.status, result.stderr).toBe(0);
  expect(result.stdout.trim()).toBe('accepted');
  expect(result.resolverCalls).toBe(0);
});

test('the explicit live-database override remains available only after target resolution', () => {
  const result = runDatabaseGuard({ allowLive: true });
  expect(result.status, result.stderr).toBe(0);
  expect(result.stdout.trim()).toBe('accepted');
  expect(result.stderr).toContain('ALLOW_LIVE_SITE_TEST_DB=1 set');
  expect(result.resolverCalls).toBe(1);
});

test('the runner-provided live target is reused without probing runtime metadata again', () => {
  const result = runDatabaseGuard({ explicitTarget: true, resolver: 'failure' });
  expect(result.status).toBe(1);
  expect(result.stderr).toContain('Refusing to use the live Local site database');
  expect(result.resolverCalls).toBe(0);
});

function runPhpunitWrapper(args, exitCode = 0, missingCoreFile = '') {
  const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-phpunit-argv-'));
  try {
    const bin = path.join(fixture, 'tests', 'bin');
    const core = path.join(fixture, 'wordpress').replace(/\\/g, '/');
    const library = path.join(fixture, 'wordpress-tests-lib').replace(/\\/g, '/');
    fs.mkdirSync(bin, { recursive: true });
    for (const file of ['run-tests.sh', 'windows-php-runtime.sh', 'local-test-runtime.sh', 'wordpress-test-core.sh']) {
      fs.copyFileSync(path.join(repoRoot, 'tests', 'bin', file), path.join(bin, file));
    }
    for (const file of [
      'tests/vendor/autoload.php', 'tests/vendor/phpunit/phpunit/phpunit',
      'wordpress-tests-lib/includes/functions.php', 'wordpress-tests-lib/includes/bootstrap.php'
    ]) {
      fs.mkdirSync(path.dirname(path.join(fixture, file)), { recursive: true });
      fs.writeFileSync(path.join(fixture, file), '');
    }
    writeCoreFixture(core, missingCoreFile);
    fs.writeFileSync(path.join(bin, 'install-wp-tests.sh'), '#!/usr/bin/env bash\nprintf repair > "$RUNNER_REPAIRS"\nexit 27\n');
    fs.mkdirSync(path.join(library, 'data'));
    fs.writeFileSync(path.join(library, 'wp-tests-config.php'), [
      "define( 'DB_NAME', 'fixture_test' );",
      "define( 'DB_HOST', '127.0.0.1:15432' );",
      "define( 'WP_PHP_BINARY', 'fixture-php' );",
      `define( 'ABSPATH', '${core}/' );`
    ].join('\n'));
    fs.writeFileSync(path.join(bin, 'php-local.sh'), `#!/usr/bin/env bash
set -euo pipefail
if [[ "$1" == '-r' ]]; then printf 'Linux'; exit 0; fi
printf '%s\\0' "$@" >> "$RUNNER_CALLS"
printf '\\n' >> "$RUNNER_CALLS"
exit "$RUNNER_EXIT"
`);
    const callsPath = path.join(fixture, 'phpunit-calls');
    const result = childProcess.spawnSync(bash, ['tests/bin/run-tests.sh', ...args], {
      cwd: fixture,
      encoding: 'utf8',
      timeout: 10000,
      env: {
        ...process.env,
        WP_TEST_DB_NAME: 'fixture_test', WP_TEST_DB_HOST: '127.0.0.1:15432',
        WP_TESTS_DIR: library, WP_CORE_DIR: core, PHP_BIN: 'fixture-php',
        LL_TOOLS_LOCAL_AUTOSTART: '0', LL_TOOLS_SKIP_AUTO_LOCAL_ENV: '1',
        LL_TOOLS_RESET_WP_TEST_DB: '', RESET_DB: '0',
        RUNNER_CALLS: callsPath.replace(/\\/g, '/'), RUNNER_EXIT: String(exitCode),
        RUNNER_REPAIRS: path.join(fixture, 'repair-attempted').replace(/\\/g, '/')
      }
    });
    const calls = fs.existsSync(callsPath)
      ? fs.readFileSync(callsPath, 'utf8').trimEnd().split('\n').map(line => line.split('\0').filter(Boolean))
      : [];
    return { ...result, calls, repairAttempted: fs.existsSync(path.join(fixture, 'repair-attempted')), lockRetained: fs.existsSync(path.join(fixture, 'tests', '.run-tests.lock')) };
  } finally {
    fs.rmSync(fixture, { recursive: true, force: true });
  }
}

for (const missingFile of ['wp-includes/ms-blogs.php', 'wp-includes/ms-functions.php', 'wp-includes/class-wp-site.php']) {
  test(`PHPUnit wrapper repairs incomplete multisite core missing ${missingFile}`, () => {
    const result = runPhpunitWrapper(['Integration/FirstTest.php'], 0, missingFile);
    expect(result.status, result.stderr).toBe(1);
    expect(result.repairAttempted).toBe(true);
    expect(result.calls).toEqual([]);
    expect(result.stderr).toContain('Automatic recovery failed');
    expect(result.lockRetained).toBe(false);
  });

  test(`test installer repairs incomplete multisite core missing ${missingFile}`, () => {
    const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-core-guard-'));
    try {
      const core = path.join(fixture, 'core');
      writeCoreFixture(core);
      const result = childProcess.spawnSync(bash, ['-c', `
set -euo pipefail
export LL_TOOLS_INSTALL_WP_TESTS_LIBRARY_ONLY=1
source tests/bin/install-wp-tests.sh
download() { printf 'repair attempted\\n'; return 73; }
# Preserve the fixture so the check never relies on destructive repair effects.
rm() { return 0; }
install_wp_core
printf 'complete accepted\\n'
command rm "$WP_CORE_DIR/$MISSING_CORE_FILE"
install_wp_core
`], {
        cwd: repoRoot,
        env: { ...process.env, WP_CORE_DIR: core.replace(/\\/g, '/'), MISSING_CORE_FILE: missingFile },
        encoding: 'utf8', timeout: 10000
      });
      expect(result.error, result.error?.message).toBeUndefined();
      expect(result.status, result.stdout + result.stderr).toBe(73);
      expect(result.stdout).toContain('complete accepted');
      expect(result.stdout).toContain('repair attempted');
    } finally { fs.rmSync(fixture, { recursive: true, force: true }); }
  });
}

test('PHPUnit wrapper forwards modern options and every selected file in one invocation', () => {
  const args = ['--exclude-filter', 'legacy', '--exclude-testsuite', 'Other suite', '-d', 'memory_limit=512M', '--coverage-text', 'tests/Integration/FirstTest.php', 'Integration/SecondTest.php'];
  const result = runPhpunitWrapper(args);
  expect(result.status, result.stderr).toBe(0);
  expect(result.calls).toHaveLength(1);
  expect(result.calls[0].slice(-args.length)).toEqual([
    ...args.slice(0, -2), 'Integration/FirstTest.php', 'Integration/SecondTest.php'
  ]);
  expect(result.lockRetained).toBe(false);
});

for (const config of [['--configuration', 'tests/custom.xml'], ['-ccustom.xml'], ['--no-configuration']]) {
  test(`PHPUnit wrapper honors explicit configuration ${config.join(' ')}`, () => {
    const result = runPhpunitWrapper([...config, '--cache-directory=fixture-cache', 'Integration/FirstTest.php']);
    expect(result.status, result.stderr).toBe(0);
    expect(result.calls).toHaveLength(1);
    expect(result.calls[0]).not.toContain('-c');
    expect(result.calls[0].filter(arg => arg.startsWith('--cache-directory'))).toEqual(['--cache-directory=fixture-cache']);
    expect(result.lockRetained).toBe(false);
  });
}

test('PHPUnit wrapper preserves failures and releases its lock after one combined run', () => {
  const result = runPhpunitWrapper(['Integration/FirstTest.php', 'Integration/SecondTest.php'], 7);
  expect(result.status, result.stderr).toBe(7);
  expect(result.calls).toHaveLength(1);
  expect(result.lockRetained).toBe(false);
});

test('the installed PHPUnit executes both explicit file targets in one process', () => {
  const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-phpunit-targets-'));
  try {
    const files = ['First', 'Second'].map(name => {
      const file = path.join(fixture, `${name}TargetTest.php`);
      fs.writeFileSync(file, `<?php\nfinal class ${name}TargetTest extends \\PHPUnit\\Framework\\TestCase { public function test_marker(): void { self::assertTrue(true); } }\n`);
      return file.replace(/\\/g, '/');
    });
    const result = childProcess.spawnSync(bash, [
      'tests/bin/php-local.sh', 'tests/vendor/phpunit/phpunit/phpunit',
      '--no-configuration', '--no-extensions', '--do-not-cache-result', '--colors=never', ...files
    ], { cwd: repoRoot, encoding: 'utf8', timeout: 15000 });
    expect(result.status, result.stdout + result.stderr).toBe(0);
    expect(result.stdout).toContain('OK (2 tests, 2 assertions)');
  } finally {
    fs.rmSync(fixture, { recursive: true, force: true });
  }
});
