import assert from 'node:assert/strict';
import fs from 'fs-extra';
import nativeFs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import AdmZip from 'adm-zip';
import { injectSttBundle } from '../scripts/inject-stt-bundle.mjs';
import { prepareBundle } from '../scripts/prepare-bundle.mjs';

const builderRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

function snapshot(directory) {
  const files = [];
  function visit(current, relative = '') {
    for (const name of fs.readdirSync(current).sort()) {
      const target = path.join(current, name);
      const label = path.posix.join(relative, name);
      if (fs.statSync(target).isDirectory()) visit(target, label);
      else files.push([label, fs.readFileSync(target).toString('hex')]);
    }
  }
  visit(directory);
  return files;
}

function injectionFixture() {
  const tempRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-inject-'));
  const rootDir = path.join(tempRoot, 'builder');
  const prior = path.join(tempRoot, 'prior');
  const input = path.join(tempRoot, 'input');
  const sttSource = path.join(tempRoot, 'model');
  const ipaZipsDir = path.join(tempRoot, 'ipa');
  const outputDir = path.join(tempRoot, 'output');
  fs.ensureDirSync(path.join(prior, 'www'));
  fs.writeJsonSync(path.join(prior, 'bundle-manifest.json'), { app: { name: 'Previous app' } });
  fs.writeFileSync(path.join(prior, 'www', 'index.html'), '<title>Previous app</title>');
  prepareBundle(prior, { rootDir });
  fs.ensureDirSync(path.join(input, 'www', 'data'));
  fs.writeJsonSync(path.join(input, 'bundle-manifest.json'), {
    app: { name: 'Replacement app' }, wordset: { id: 7, slug: 'fixture' },
  });
  fs.writeFileSync(path.join(input, 'www', 'index.html'), '<title>Replacement app</title>');
  const words = Array.from({ length: 5 }, (_, index) => ({
    id: index + 1, title: `word${index}`, translation: `meaning${index}`,
    all_categories: ['Basics'], audio_files: [{ recording_type: 'isolation', url: './audio.webm' }],
  }));
  const data = {
    flashcards: { categories: [{ id: 1, slug: 'basics', name: 'Basics' }], offlineCategoryData: { 1: words } },
    games: {},
  };
  const offlineDataPath = path.join(input, 'www', 'data', 'offline-data.js');
  fs.writeFileSync(offlineDataPath, `window.llToolsOfflineData = ${JSON.stringify(data)};\n`);
  fs.ensureDirSync(sttSource);
  fs.writeFileSync(path.join(sttSource, 'model.bin'), 'synthetic model bytes');
  fs.ensureDirSync(ipaZipsDir);
  const training = new AdmZip();
  training.addFile('data.json', Buffer.from(JSON.stringify({
    words: words.map((word) => ({
      categories: ['Basics'], audio_entries: [{
        recording_types: ['isolation'], meta: { recording_text: [word.title], recording_ipa: [`ipa${word.id}`] },
      }],
    })),
  })));
  training.writeZip(path.join(ipaZipsDir, 'training.zip'));
  fs.ensureDirSync(outputDir);
  const outputZip = path.join(outputDir, 'app-with-stt.zip');
  fs.writeFileSync(outputZip, 'previous output zip');
  const outputs = () => [
    snapshot(path.join(rootDir, 'workspace')),
    fs.readFileSync(path.join(rootDir, 'capacitor.config.json')).toString('hex'),
    snapshot(outputDir),
  ];
  const before = outputs();
  const args = { bundle: input, sttSource, ipaZipsDir, outputZip };
  return {
    tempRoot, rootDir, input, sttSource, ipaZipsDir, outputDir, outputZip, offlineDataPath, args,
    assertPreserved() {
      assert.deepEqual(outputs(), before);
      assert.equal(fs.existsSync(path.join(sttSource, 'manifest.json')), false);
    },
    runCli() {
      // Execute copies of the actual CLI modules against an isolated workspace.
      const scripts = path.join(rootDir, 'scripts');
      fs.ensureDirSync(scripts);
      for (const name of ['inject-stt-bundle.mjs', 'prepare-bundle.mjs', 'input-path.mjs']) {
        fs.copyFileSync(path.join(builderRoot, 'scripts', name), path.join(scripts, name));
      }
      fs.writeJsonSync(path.join(rootDir, 'package.json'), { type: 'module' });
      if (!fs.existsSync(path.join(rootDir, 'node_modules'))) {
        fs.symlinkSync(path.join(builderRoot, 'node_modules'), path.join(rootDir, 'node_modules'), process.platform === 'win32' ? 'junction' : 'dir');
      }
      return spawnSync(process.execPath, [path.join(scripts, 'inject-stt-bundle.mjs'),
        '--bundle', input, '--stt-source', sttSource, '--ipa-zips-dir', ipaZipsDir, '--output-zip', outputZip,
      ], { encoding: 'utf8', timeout: 20000 });
    },
    cleanup() {
      assert.equal(path.dirname(tempRoot), path.resolve(os.tmpdir()));
      assert.ok(path.basename(tempRoot).startsWith('ll-tools-inject-'));
      fs.removeSync(tempRoot);
    },
  };
}

for (const failure of ['unmatched IPA', 'malformed offline data', 'malformed training data']) {
  test(`actual injector CLI preserves preparation and ZIP after ${failure}`, () => {
    const fixture = injectionFixture();
    try {
      if (failure === 'unmatched IPA') fs.removeSync(path.join(fixture.ipaZipsDir, 'training.zip'));
      if (failure === 'malformed offline data') fs.writeFileSync(fixture.offlineDataPath, 'invalid payload');
      if (failure === 'malformed training data') {
        const zip = new AdmZip();
        zip.addFile('data.json', Buffer.from('invalid JSON'));
        zip.writeZip(path.join(fixture.ipaZipsDir, 'training.zip'));
      }
      const inputs = [snapshot(fixture.input), snapshot(fixture.sttSource), snapshot(fixture.ipaZipsDir)];
      const result = fixture.runCli();
      assert.equal(result.error, undefined);
      assert.equal(result.status, 1, result.stdout + result.stderr);
      assert.match(result.stderr, failure === 'unmatched IPA' ? /Only 0 speaking words/ : /parse|JSON|Unexpected/i);
      fixture.assertPreserved();
      assert.deepEqual([snapshot(fixture.input), snapshot(fixture.sttSource), snapshot(fixture.ipaZipsDir)], inputs);
    } finally { fixture.cleanup(); }
  });
}

test('actual injector CLI publishes matching complete outputs without changing model input', () => {
  const fixture = injectionFixture();
  try {
    const result = fixture.runCli();
    assert.equal(result.error, undefined);
    assert.equal(result.status, 0, result.stdout + result.stderr);
    assert.match(result.stdout, /Speaking words matched to IPA: 5/);
    assert.equal(fs.existsSync(path.join(fixture.sttSource, 'manifest.json')), false);
    const bundleDir = path.join(fixture.rootDir, 'workspace', 'bundle');
    const manifest = fs.readJsonSync(path.join(bundleDir, 'bundle-manifest.json'));
    const state = fs.readJsonSync(path.join(fixture.rootDir, 'workspace', 'bundle-state.json'));
    assert.deepEqual(state.manifest, manifest);
    assert.equal(state.bundleRoot, bundleDir);
    assert.equal(state.webRoot, path.join(bundleDir, 'www'));
    assert.equal(fs.readJsonSync(path.join(fixture.rootDir, 'capacitor.config.json')).appName, 'Replacement app');
    const zip = new AdmZip(fixture.outputZip);
    assert.deepEqual(JSON.parse(zip.readAsText('bundle-manifest.json')), manifest);
    assert.equal(zip.readAsText('www/data/offline-data.js'), fs.readFileSync(path.join(bundleDir, 'www', 'data', 'offline-data.js'), 'utf8'));
    assert.equal(zip.readAsText('www/content/stt-models/fixture/model/model.bin'), 'synthetic model bytes');
    assert.equal(JSON.parse(zip.readAsText('www/content/stt-models/fixture/model/manifest.json')).engine, 'whisper.cpp');
    assert.deepEqual(fs.readdirSync(path.join(fixture.rootDir, 'workspace')).sort(), ['bundle', 'bundle-state.json']);
    assert.deepEqual(fs.readdirSync(fixture.outputDir), ['app-with-stt.zip']);
  } finally { fixture.cleanup(); }
});

test('injection copy, state, ZIP and final publication faults preserve every previous output', (t) => {
  const fixture = injectionFixture();
  const copy = fs.copySync;
  const writeJson = fs.writeJsonSync;
  const rename = fs.renameSync;
  try {
    const faults = [
      () => t.mock.method(fs, 'copySync', (source, ...args) => {
        if (source === fixture.sttSource) throw new Error('Injected model copy failure');
        return copy(source, ...args);
      }),
      () => t.mock.method(fs, 'writeJsonSync', (target, ...args) => {
        if (String(target).includes('.inject-') && path.basename(path.dirname(target)) === 'workspace' && path.basename(target) === 'bundle-state.json') throw new Error('Injected state write failure');
        return writeJson(target, ...args);
      }),
      () => t.mock.method(nativeFs, 'writeSync', () => { throw new Error('Injected ZIP write failure'); }),
      ...['capacitor.config.json', 'bundle-state.json', 'app-with-stt.zip'].map((name) => () => t.mock.method(fs, 'renameSync', (source, target) => {
        if (target === (name === 'app-with-stt.zip' ? fixture.outputZip : path.join(fixture.rootDir, name === 'bundle-state.json' ? 'workspace' : '', name))
            && path.basename(source) === (name === 'app-with-stt.zip' ? 'bundle.zip' : name)) throw new Error('Injected publication failure');
        return rename(source, target);
      })),
    ];
    for (const fault of faults) {
      const mocked = fault();
      assert.throws(() => injectSttBundle(fixture.args, { rootDir: fixture.rootDir }), /Injected/);
      mocked.mock.restore();
      fixture.assertPreserved();
    }
  } finally { t.mock.restoreAll(); fixture.cleanup(); }
});

test('injection rejects output/input aliases and the previous prepared bundle as input', () => {
  const fixture = injectionFixture();
  try {
    for (const outputZip of [
      path.join(fixture.input, 'output.zip'), path.join(fixture.sttSource, 'output.zip'),
      path.join(fixture.ipaZipsDir, 'output.zip'),
      path.join(fixture.rootDir, 'workspace', 'output.zip'), path.join(fixture.rootDir, 'capacitor.config.json'),
    ]) {
      assert.throws(() => injectSttBundle({ ...fixture.args, outputZip }, { rootDir: fixture.rootDir }), /Keep the output ZIP outside/);
      fixture.assertPreserved();
    }
    assert.throws(() => injectSttBundle({ ...fixture.args, bundle: path.join(fixture.rootDir, 'workspace', 'bundle') }, { rootDir: fixture.rootDir }), /Keep the source bundle outside/);
    fixture.assertPreserved();
    assert.throws(() => injectSttBundle({ ...fixture.args, outputZip: path.join(fixture.tempRoot, 'missing-directory', 'output.zip') }, { rootDir: fixture.rootDir }), /Output directory not found/);
    fixture.assertPreserved();
    assert.throws(() => injectSttBundle({ ...fixture.args, outputZip: fixture.outputDir }, { rootDir: fixture.rootDir }), /must be a regular file/);
    fixture.assertPreserved();
  } finally { fixture.cleanup(); }
});

test('failed ZIP rollback retains its named backup and staging for recovery', (t) => {
  const fixture = injectionFixture();
  const rename = fs.renameSync;
  let backupPath = '';
  try {
    t.mock.method(fs, 'renameSync', (source, target) => {
      if (source === fixture.outputZip) backupPath = target;
      if (target === fixture.outputZip) throw new Error('Injected ZIP publication and rollback refusal');
      return rename(source, target);
    });
    let error;
    try { injectSttBundle(fixture.args, { rootDir: fixture.rootDir }); } catch (caught) { error = caught; }
    assert.equal(error?.preserveStage, true);
    assert.match(error.message, /Previous preparation backups remain/);
    assert.ok(error.message.includes(backupPath));
    assert.equal(fs.readFileSync(backupPath, 'utf8'), 'previous output zip');
    assert.ok(fs.readdirSync(path.join(fixture.rootDir, 'workspace')).some((name) => name.startsWith('.inject-')));
    assert.equal(fs.readJsonSync(path.join(fixture.rootDir, 'capacitor.config.json')).appName, 'Previous app');
    assert.equal(fs.readJsonSync(path.join(fixture.rootDir, 'workspace', 'bundle-state.json')).manifest.app.name, 'Previous app');
    assert.equal(fs.readFileSync(path.join(fixture.rootDir, 'workspace', 'bundle', 'www', 'index.html'), 'utf8'), '<title>Previous app</title>');
    assert.equal(fs.existsSync(path.join(fixture.sttSource, 'manifest.json')), false);
  } finally { t.mock.restoreAll(); fixture.cleanup(); }
});

test('model and IPA inputs cannot overlap published outputs or their workspace ancestors', () => {
  const fixture = injectionFixture();
  try {
    const preparedBundle = path.join(fixture.rootDir, 'workspace', 'bundle');
    for (const sttSource of [
      preparedBundle, path.join(preparedBundle, 'www', 'index.html'),
      path.join(fixture.rootDir, 'workspace'), fixture.rootDir,
      path.join(fixture.rootDir, 'workspace', 'bundle-state.json'),
      path.join(fixture.rootDir, 'capacitor.config.json'),
    ]) {
      assert.throws(() => injectSttBundle({ ...fixture.args, sttSource }, { rootDir: fixture.rootDir }), /Keep the STT model input outside/);
      fixture.assertPreserved();
    }
    for (const ipaZipsDir of [preparedBundle, path.join(preparedBundle, 'www'), path.join(fixture.rootDir, 'workspace'), fixture.rootDir]) {
      assert.throws(() => injectSttBundle({ ...fixture.args, ipaZipsDir }, { rootDir: fixture.rootDir }), /Keep the IPA input directory outside/);
      fixture.assertPreserved();
    }
  } finally { fixture.cleanup(); }
});

for (const linkedScope of ['model root', 'nested model directory']) {
  test(`injection rejects a ${linkedScope} link without touching inputs or previous outputs`, () => {
    const fixture = injectionFixture();
    try {
      let sttSource = fixture.sttSource;
      const outside = path.join(fixture.tempRoot, 'external-model-data');
      fs.ensureDirSync(outside);
      fs.writeFileSync(path.join(outside, 'outside.bin'), 'must remain outside the bundle');
      if (linkedScope === 'model root') {
        sttSource = path.join(fixture.tempRoot, 'linked-model');
        fs.symlinkSync(fixture.sttSource, sttSource, process.platform === 'win32' ? 'junction' : 'dir');
      } else {
        fs.symlinkSync(outside, path.join(fixture.sttSource, 'linked-data'), process.platform === 'win32' ? 'junction' : 'dir');
      }
      const before = [snapshot(fixture.sttSource), snapshot(outside)];
      assert.throws(() => injectSttBundle({ ...fixture.args, sttSource }, { rootDir: fixture.rootDir }), /STT model inputs cannot contain symbolic links or junctions/);
      fixture.assertPreserved();
      assert.deepEqual([snapshot(fixture.sttSource), snapshot(outside)], before);
      assert.equal(fs.existsSync(path.join(outside, 'manifest.json')), false);
      assert.equal(fs.lstatSync(linkedScope === 'model root' ? sttSource : path.join(fixture.sttSource, 'linked-data')).isSymbolicLink(), true);
    } finally { fixture.cleanup(); }
  });
}
