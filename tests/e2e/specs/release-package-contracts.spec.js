const { test, expect } = require('@playwright/test');
const childProcess = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const repoRoot = path.resolve(__dirname, '../../..');
const slug = 'language-learner-tools';
const bash = process.platform === 'win32'
  ? path.join(process.env.ProgramFiles || 'C:\\Program Files', 'Git', 'bin', 'bash.exe')
  : (process.env.BASH || 'bash');
const powershell = process.platform === 'win32'
  ? path.join(process.env.SystemRoot || 'C:\\Windows', 'System32', 'WindowsPowerShell', 'v1.0', 'powershell.exe')
  : 'pwsh';

function command(executable, args, cwd, options = {}) {
  return childProcess.spawnSync(executable, args, {
    cwd, encoding: 'utf8', timeout: 20000, ...options,
    env: { ...process.env, GIT_CONFIG_GLOBAL: path.join(cwd, 'missing-global-git-config'), GIT_CONFIG_NOSYSTEM: '1' }
  });
}

function successful(result) {
  expect(result.error, result.error?.message).toBeUndefined();
  expect(result.status, result.stdout + result.stderr).toBe(0);
}

function withReleaseFixture(callback, { omittedAsset = '', extraAttributes = '', forbidden = false } = {}) {
  const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-release-contract-'));
  try {
    const write = (name, bytes) => {
      const fullPath = path.join(fixture, name);
      fs.mkdirSync(path.dirname(fullPath), { recursive: true });
      fs.writeFileSync(fullPath, bytes);
    };
    const assets = fs.readFileSync(path.join(repoRoot, 'scripts/required-runtime-assets.txt'), 'utf8')
      .split(/\r?\n/).map((line) => line.replace(/#.*$/, '').trim()).filter(Boolean);
    for (const asset of assets) {
      if (asset !== omittedAsset) {
        const bytes = Buffer.from(`runtime fixture ${asset}\n`);
        write(asset, asset.endsWith('.webp') ? Buffer.concat([bytes, Buffer.from([0, 255, 10, 13, 10])]) : bytes);
      }
    }
    write(`${slug}.php`, "<?php\n/*\nVersion: 1.2.3\n*/\ndefine('LL_TOOLS_VERSION', '1.2.3');\n");
    for (const name of ['build-release-package.sh', 'release-plugin.ps1', 'required-runtime-assets.txt']) {
      write(`scripts/${name}`, fs.readFileSync(path.join(repoRoot, 'scripts', name)));
    }
    let attributes = fs.readFileSync(path.join(repoRoot, '.gitattributes'), 'utf8');
    if (forbidden) attributes = attributes.replace(/^\/docs export-ignore\r?\n/m, '');
    write('.gitattributes', attributes + '\n' + extraAttributes);
    write('docs/private-review.md', 'repository-only fixture\n');
    write('.codex-attachments/review.txt', 'local attachment fixture\n');
    write('debug.log', 'local diagnostic fixture\n');
    successful(command('git', ['init', '--quiet'], fixture));
    successful(command('git', ['config', 'core.autocrlf', 'true'], fixture));
    // Skip per-object disk flushes only while seeding this disposable fixture.
    successful(command('git', ['-c', 'core.fsync=-all', 'add', '.'], fixture));
    successful(command('git', ['-c', 'user.name=Release Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--quiet', '-m', 'Release fixture'], fixture));
    callback({ fixture, assets, write });
  } finally {
    // Windows can briefly retain a child process's working-directory handle.
    fs.rmSync(fixture, { recursive: true, force: true, maxRetries: 5 });
  }
}

function buildArchive(builder, fixture, write) {
  const archive = path.join(fixture, 'dist', `${slug}-1.2.3.zip`);
  if (builder === 'bash') {
    return { archive, ...command(bash, ['scripts/build-release-package.sh', 'HEAD', archive], fixture) };
  }
  // Import exact function ASTs without evaluating the publishing workflow,
  // which would prompt, fetch or push. The production archive code runs intact.
  write('test-results/package-harness.ps1', `
$ErrorActionPreference = 'Stop'
$repoRoot = Split-Path -Parent $PSScriptRoot
$pluginSlug = '${slug}'
$requiredRuntimeAssetsFile = Join-Path $repoRoot 'scripts/required-runtime-assets.txt'
$tokens = $null
$parseErrors = $null
$ast = [System.Management.Automation.Language.Parser]::ParseFile((Join-Path $repoRoot 'scripts/release-plugin.ps1'), [ref]$tokens, [ref]$parseErrors)
if ($parseErrors.Count -gt 0) { throw 'Release script parse failed' }
foreach ($name in @('Invoke-Git', 'Get-RequiredRuntimeAssets', 'Assert-ReleaseZipContainsRequiredAssets', 'Build-ReleaseZipFromRef')) {
    $function = $ast.Find({ param($node) $node -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $node.Name -eq $name }, $false)
    if ($null -eq $function) { throw "Missing release function: $name" }
    . ([ScriptBlock]::Create($function.Extent.Text))
}
Build-ReleaseZipFromRef -RefName 'HEAD' -VersionToPublish '1.2.3'
`);
  return { archive, ...command(powershell, ['-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', 'test-results/package-harness.ps1'], fixture) };
}

function readArchive(archive, fixture) {
  const inspector = path.join(fixture, 'test-results', 'package-inspect.ps1');
  fs.mkdirSync(path.dirname(inspector), { recursive: true });
  fs.writeFileSync(inspector, `
param([string]$ZipPath)
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::OpenRead($ZipPath)
$files = @{}
try {
    foreach ($entry in $zip.Entries) {
        if ($entry.FullName.EndsWith('/')) { continue }
        $stream = $entry.Open()
        $buffer = New-Object System.IO.MemoryStream
        try {
            $stream.CopyTo($buffer)
            $files[$entry.FullName] = [Convert]::ToBase64String($buffer.ToArray())
        } finally { $stream.Dispose(); $buffer.Dispose() }
    }
} finally { $zip.Dispose() }
$files | ConvertTo-Json -Compress
`);
  const result = command(powershell, ['-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', inspector, '-ZipPath', archive], fixture);
  successful(result);
  return JSON.parse(result.stdout);
}

function expectGitBytes(entries, assets, fixture) {
  // One process for the entire manifest. Each Git header gives the blob's raw
  // byte length, so embedded newlines and non-UTF-8 media stay intact.
  const result = command('git', ['cat-file', '--batch'], fixture, {
    input: assets.map((asset) => `HEAD:${asset}\n`).join(''),
    encoding: null
  });
  successful(result);
  const bytes = result.stdout;
  let offset = 0;
  for (const asset of assets) {
    const end = bytes.indexOf(10, offset);
    const header = bytes.toString('ascii', offset, end);
    expect(header, asset).toMatch(/^[0-9a-f]+ blob \d+$/);
    const size = Number(header.split(' ')[2]);
    const start = end + 1;
    expect(entries[`${slug}/${asset}`], asset).toBe(bytes.toString('base64', start, start + size));
    offset = start + size + 1;
  }
  expect(offset).toBe(bytes.length);
}

for (const builder of ['bash', 'powershell']) {
  test(`${builder} release builder packages every declared asset with exact Git bytes and excludes repository files`, () => {
    withReleaseFixture(({ fixture, assets, write }) => {
      write(`dist/${slug}-1.2.3.zip`, 'previous package');
      const result = buildArchive(builder, fixture, write);
      successful(result);
      const entries = readArchive(result.archive, fixture);
      expect(Object.keys(entries).sort()).toEqual(assets.map((asset) => `${slug}/${asset}`).sort());
      expectGitBytes(entries, assets, fixture);
    });
  });

  test(`${builder} retains the previous package when its replacement fails validation`, () => {
    withReleaseFixture(({ fixture, write }) => {
      const previous = Buffer.from('previous package');
      write(`dist/${slug}-1.2.3.zip`, previous);
      const result = buildArchive(builder, fixture, write);
      expect(result.status).not.toBe(0);
      expect((result.stdout + result.stderr).toLowerCase()).toContain('repository-only path');
      expect(fs.readFileSync(result.archive)).toEqual(previous);
      expect(fs.readdirSync(path.dirname(result.archive))).toEqual([path.basename(result.archive)]);
    }, { forbidden: true });
  });

  for (const failure of ['missing', 'export-ignored', 'forbidden', 'empty-manifest']) {
    test(`${builder} release builder rejects ${failure} runtime contents without retaining an invalid archive`, () => {
      const asset = failure === 'missing' ? 'includes/pages/picture-parts.php' : 'media/picture-parts-tree.webp';
      const options = {
        omittedAsset: failure === 'missing' ? asset : '',
        extraAttributes: failure === 'export-ignored' ? `/${asset} export-ignore\n` : '',
        forbidden: failure === 'forbidden'
      };
      withReleaseFixture(({ fixture, write }) => {
        if (failure === 'empty-manifest') write('scripts/required-runtime-assets.txt', '# No assets\n');
        const result = buildArchive(builder, fixture, write);
        expect(result.error, result.error?.message).toBeUndefined();
        expect(result.status).not.toBe(0);
        const expectedError = failure === 'forbidden' ? 'repository-only path'
          : failure === 'empty-manifest' ? 'required runtime asset manifest is empty' : 'required runtime assets';
        expect((result.stdout + result.stderr).toLowerCase()).toContain(expectedError);
        if (failure === 'missing' || failure === 'export-ignored') {
          expect(result.stdout + result.stderr).toContain(asset);
        }
        expect(fs.existsSync(result.archive)).toBe(false);
      }, options);
    });
  }
}

for (const version of [{ header: '1.2', constant: '1.2.3', error: 'three-part numeric' }, { header: '1.2.3', constant: '9.9.9', error: 'do not match' }]) {
  test(`Bash release builder refuses version header ${version.header} with constant ${version.constant}`, () => {
    withReleaseFixture(({ fixture, write }) => {
      write(`${slug}.php`, `<?php\n/*\nVersion: ${version.header}\n*/\ndefine('LL_TOOLS_VERSION', '${version.constant}');\n`);
      successful(command('git', ['add', `${slug}.php`], fixture));
      successful(command('git', ['-c', 'user.name=Release Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--quiet', '-m', 'Invalid version fixture'], fixture));
      const result = buildArchive('bash', fixture, write);
      expect(result.error, result.error?.message).toBeUndefined();
      expect(result.status).not.toBe(0);
      expect(result.stdout + result.stderr).toContain(version.error);
      expect(fs.existsSync(result.archive)).toBe(false);
    });
  });
}
