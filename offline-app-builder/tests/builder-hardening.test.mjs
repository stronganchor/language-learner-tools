import assert from 'node:assert/strict';
import fs from 'fs-extra';
import os from 'node:os';
import path from 'node:path';
import test from 'node:test';
import AdmZip from 'adm-zip';
import sharp from 'sharp';
import {
  buildCapacitorConfig,
  openValidatedArchive,
  validateArchiveEntries,
  validateArchiveFileSize,
  prepareBundle,
  repairOfflineShellIndexHtml,
} from '../scripts/prepare-bundle.mjs';
import { resolveAndroidPackageConfig, writeAndroidAppProperties } from '../scripts/build-apk.mjs';
import { applyBundledAppIcon, resolvePreparedIcon } from '../scripts/apply-app-icon.mjs';
import { readTrainingBundleData } from '../scripts/inject-stt-bundle.mjs';

test('older exported shells initialize widget settings before the first widget and keep one initializer across rebuilds', (t) => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-old-shell-'));
  t.after(() => fs.removeSync(dir));
  const input = path.join(dir, 'input');
  const dataTag = '<script src="./data/offline-data.js"></script>';
  const widgetTag = '<script src="./plugin/js/flashcard-widget/options.js"></script>';
  const html = dataTag + '\n' + widgetTag;
  fs.outputJsonSync(path.join(input, 'bundle-manifest.json'), { app: { name: 'Fixture' } });
  fs.outputFileSync(path.join(input, 'www/index.html'), html);
  const state = prepareBundle(input, { rootDir: path.join(dir, 'builder') });
  const staged = path.join(state.webRoot, 'index.html');
  const repaired = fs.readFileSync(staged, 'utf8');
  assert.equal(fs.readFileSync(path.join(input, 'www/index.html'), 'utf8'), html);
  const initialization = repaired.slice(dataTag.length, repaired.indexOf(widgetTag));
  assert.match(initialization, /window\.llToolsFlashcardsData = window\.llToolsOfflineData\.flashcards/);
  assert.match(initialization, /window\.llToolsFlashcardsMessages = window\.llToolsOfflineData\.messages/);
  repairOfflineShellIndexHtml(state.webRoot);
  assert.equal(fs.readFileSync(staged, 'utf8'), repaired);
});

test('persistent Capacitor config excludes release signing secrets', () => {
  const previous = {
    path: process.env.LL_OFFLINE_KEYSTORE_PATH,
    password: process.env.LL_OFFLINE_KEYSTORE_PASSWORD,
    alias: process.env.LL_OFFLINE_KEY_ALIAS,
    aliasPassword: process.env.LL_OFFLINE_KEY_ALIAS_PASSWORD
  };
  process.env.LL_OFFLINE_KEYSTORE_PATH = '/private/release.keystore';
  process.env.LL_OFFLINE_KEYSTORE_PASSWORD = 'secret-one';
  process.env.LL_OFFLINE_KEY_ALIAS = 'release';
  process.env.LL_OFFLINE_KEY_ALIAS_PASSWORD = 'secret-two';

  try {
    const persistent = buildCapacitorConfig({ android: { appId: 'org.example.quiz' } });
    assert.deepEqual(persistent.android.buildOptions, { releaseType: 'APK' });

    const transient = buildCapacitorConfig(
      { android: { appId: 'org.example.quiz' } },
      { includeSigning: true }
    );
    assert.equal(transient.android.buildOptions.keystorePassword, 'secret-one');
    assert.equal(transient.android.buildOptions.keystoreAliasPassword, 'secret-two');
  } finally {
    for (const [key, value] of Object.entries({
      LL_OFFLINE_KEYSTORE_PATH: previous.path,
      LL_OFFLINE_KEYSTORE_PASSWORD: previous.password,
      LL_OFFLINE_KEY_ALIAS: previous.alias,
      LL_OFFLINE_KEY_ALIAS_PASSWORD: previous.aliasPassword
    })) {
      if (value === undefined) {
        delete process.env[key];
      } else {
        process.env[key] = value;
      }
    }
  }
});

test('Android package identity and version come from the bundle manifest', () => {
  assert.deepEqual(resolveAndroidPackageConfig({
    android: { appId: 'org.example.zaza' },
    app: { versionCode: 42, versionName: '6.8.1' }
  }), {
    applicationId: 'org.example.zaza',
    versionCode: 42,
    versionName: '6.8.1'
  });
});

test('older manifests produce the same buildable package ID in Capacitor and Gradle', () => {
  for (const [input, expected] of [
    ['org.example.quiz_2', 'org.example.quiz_2'],
    ['org._test.2', 'org.app_test.app2'],
    ['single', 'com.lltools.offline.single'],
    ['', 'com.lltools.offline.app'],
  ]) {
    const manifest = { android: { appId: input } };
    assert.equal(buildCapacitorConfig(manifest).appId, expected);
    assert.equal(resolveAndroidPackageConfig(manifest).applicationId, expected);
  }
});

test('an invalid archive version leaves the previous prepared bundle available', (t) => {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-version-'));
  t.after(() => fs.removeSync(root));
  const input = path.join(root, 'input');
  const builder = path.join(root, 'builder');
  const manifestPath = path.join(input, 'bundle-manifest.json');
  fs.outputFileSync(path.join(input, 'www/index.html'), 'previous version');
  fs.outputJsonSync(manifestPath, { app: { versionCode: '002147483647' } });
  const previous = prepareBundle(input, { rootDir: builder });
  assert.equal(resolveAndroidPackageConfig(previous.manifest).versionCode, 2147483647);
  const archivePath = path.join(root, 'previously-exported.zip');
  for (const value of [0, '12oops', '1.5', '1e3', 2147483648, [42]]) {
    const archive = new AdmZip();
    archive.addFile('bundle-manifest.json', Buffer.from(JSON.stringify({ app: { versionCode: value } })));
    archive.addFile('www/index.html', Buffer.from('invalid version'));
    archive.writeZip(archivePath);
    assert.throws(() => prepareBundle(archivePath, { rootDir: builder }), /versionCode/);
    assert.equal(fs.readFileSync(path.join(previous.webRoot, 'index.html'), 'utf8'), 'previous version');
    assert.equal(fs.readJsonSync(path.join(builder, 'workspace/bundle-state.json')).manifest.app.versionCode, '002147483647');
  }
});

test('Gradle version names round-trip through ISO-8859-1 Java property streams', (t) => {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-gradle-'));
  t.after(() => fs.removeSync(root));
  const destination = path.join(root, 'android.properties');
  writeAndroidAppProperties({ manifest: { app: { versionName: 'gün 🌍\\q:2\nv' } } }, destination);
  const properties = fs.readFileSync(destination, 'latin1');
  assert.equal(properties.split('\n')[2], String.raw`versionName=g\u00fcn \ud83c\udf0d\\q\:2\u000av`);
});

test('prepared icon resolver rejects paths outside the bundle', () => {
  const tempRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-icon-'));
  const bundleRoot = path.join(tempRoot, 'bundle');
  fs.ensureDirSync(bundleRoot);
  fs.writeFileSync(path.join(tempRoot, 'outside.png'), 'not-an-image');

  try {
    assert.throws(() => resolvePreparedIcon({
      bundleRoot,
      manifest: { app: { icon: { bundlePath: '../outside.png' } } }
    }), /escapes the prepared bundle/);
  } finally {
    fs.removeSync(tempRoot);
  }
});

test('prepared icon resolver enforces type and size limits', () => {
  const tempRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-icon-'));
  const bundleRoot = path.join(tempRoot, 'bundle');
  fs.ensureDirSync(bundleRoot);
  fs.writeFileSync(path.join(bundleRoot, 'icon.txt'), 'not-an-image');
  const largeIcon = path.join(bundleRoot, 'large.png');
  fs.closeSync(fs.openSync(largeIcon, 'w'));
  fs.truncateSync(largeIcon, (10 * 1024 * 1024) + 1);

  try {
    assert.throws(() => resolvePreparedIcon({
      bundleRoot,
      manifest: { app: { icon: { bundlePath: 'icon.txt' } } }
    }), /must be a PNG, JPEG, or WebP/);
    assert.throws(() => resolvePreparedIcon({
      bundleRoot,
      manifest: { app: { icon: { bundlePath: 'large.png' } } }
    }), /exceeds the .* limit/);
  } finally {
    fs.removeSync(tempRoot);
  }
});

test('disguised SVG and unsupported icon bytes are rejected before native metadata parsing', async (t) => {
  const tempRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-icon-header-'));
  const bundleRoot = path.join(tempRoot, 'bundle');
  const androidResDir = path.join(tempRoot, 'android-res');
  fs.ensureDirSync(bundleRoot);
  fs.ensureDirSync(androidResDir);
  const metadata = t.mock.method(sharp.prototype, 'metadata', () => {
    throw new Error('Native metadata parser must not see unsupported icon bytes');
  });
  try {
    for (const bytes of [
      Buffer.from('<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>'),
      Buffer.from('<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>'),
      Buffer.from('GIF89a'),
      Buffer.from('not-an-image'),
      Buffer.from([137, 80, 78]),
      Buffer.from([0xd2, 0xc9, 0xc6, 0xc6, 0, 0, 0, 0, 0xd7, 0xc5, 0xc2, 0xd0]),
      Buffer.alloc(0),
    ]) {
      for (const extension of ['png', 'jpg', 'webp']) {
        const filename = `icon.${extension}`;
        fs.writeFileSync(path.join(bundleRoot, filename), bytes);
        await assert.rejects(
          applyBundledAppIcon({ bundleRoot, manifest: { app: { icon: { bundlePath: filename } } } }, { androidResDir }),
          /contents must be PNG, JPEG, or WebP/
        );
      }
    }
    assert.equal(metadata.mock.callCount(), 0);
    assert.deepEqual(fs.readdirSync(androidResDir), []);
  } finally {
    t.mock.restoreAll();
    fs.removeSync(tempRoot);
  }
});

test('valid raster icons produce all launcher densities from the validated byte snapshot', async (t) => {
  const tempRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-icon-render-'));
  const bundleRoot = path.join(tempRoot, 'bundle');
  const androidResDir = path.join(tempRoot, 'android-res');
  fs.ensureDirSync(bundleRoot);
  fs.ensureDirSync(androidResDir);
  const nativeMetadata = sharp.prototype.metadata;
  const legacySizes = { mdpi: 48, hdpi: 72, xhdpi: 96, xxhdpi: 144, xxxhdpi: 192 };
  const foregroundSizes = { mdpi: 108, hdpi: 162, xhdpi: 216, xxhdpi: 324, xxxhdpi: 432 };
  try {
    for (const format of ['png', 'jpeg', 'webp']) {
      const filename = `icon.${format}`;
      const iconPath = path.join(bundleRoot, filename);
      const bytes = await sharp({ create: { width: 8, height: 8, channels: 4, background: '#3179c6' } })
        .toFormat(format).toBuffer();
      fs.writeFileSync(iconPath, bytes);
      const mocked = t.mock.method(sharp.prototype, 'metadata', function (...args) {
        // Replacement after header validation cannot enter a later render.
        fs.writeFileSync(iconPath, '<svg xmlns="http://www.w3.org/2000/svg"/>');
        return nativeMetadata.apply(this, args);
      });
      const outcome = await applyBundledAppIcon(
        { bundleRoot, manifest: { app: { icon: { bundlePath: filename } } } },
        { androidResDir }
      );
      mocked.mock.restore();
      assert.deepEqual(outcome, { applied: true, iconPath });
      for (const [density, size] of Object.entries(legacySizes)) {
        for (const [name, expectedSize] of [['ic_launcher.png', size], ['ic_launcher_round.png', size], ['ic_launcher_foreground.png', foregroundSizes[density]]]) {
          const metadata = await sharp(path.join(androidResDir, `mipmap-${density}`, name)).metadata();
          assert.equal(metadata.format, 'png');
          assert.equal(metadata.width, expectedSize);
          assert.equal(metadata.height, expectedSize);
        }
      }
    }
  } finally {
    t.mock.restoreAll();
    fs.removeSync(tempRoot);
  }
});

test('bundle archive validation rejects traversal and absolute entry paths', () => {
  const destination = path.join(os.tmpdir(), 'll-tools-bundle-destination');
  const traversal = {
    getEntries: () => [{
      entryName: '../outside.txt',
      attr: 0,
      header: { size: 6 },
    }],
  };
  assert.throws(
    () => validateArchiveEntries(traversal, destination),
    /escapes the destination/
  );

  const absolute = {
    getEntries: () => [{
      entryName: 'C:/outside.txt',
      attr: 0,
      header: { size: 6 },
    }],
  };
  assert.throws(
    () => validateArchiveEntries(absolute, destination),
    /escapes the destination/
  );
});

test('bundle archive validation enforces entry count and uncompressed size limits', () => {
  const destination = path.join(os.tmpdir(), 'll-tools-bundle-destination');
  const zip = new AdmZip();
  zip.addFile('bundle-manifest.json', Buffer.from('{}'));
  zip.addFile('www/index.html', Buffer.from('<!doctype html>'));

  assert.throws(
    () => validateArchiveEntries(zip, destination, { maxEntries: 1 }),
    /contains 2 entries/
  );
  assert.throws(
    () => validateArchiveEntries(zip, destination, { maxEntryBytes: 4 }),
    /entry exceeds/
  );
  assert.throws(
    () => validateArchiveEntries(zip, destination, { maxTotalBytes: 8 }),
    /uncompressed limit/
  );
});

test('bundle archive validation rejects oversized compressed input before opening it', () => {
  const tempRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-archive-'));
  const archivePath = path.join(tempRoot, 'bundle.zip');
  fs.writeFileSync(archivePath, Buffer.alloc(32, 1));
  let opened = false;

  try {
    assert.throws(
      () => openValidatedArchive(
        archivePath,
        { maxArchiveBytes: 16 },
        () => {
          opened = true;
          return {};
        }
      ),
      /compressed-file limit/
    );
    assert.equal(opened, false);
    assert.deepEqual(
      validateArchiveFileSize(archivePath, { maxArchiveBytes: 64 }),
      {
        archiveBytes: 32,
        maxArchiveBytes: 64,
      }
    );
  } finally {
    fs.removeSync(tempRoot);
  }
});

test('training data reader rejects oversized data.json before parsing', () => {
  const tempRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-training-'));
  const archivePath = path.join(tempRoot, 'training.zip');
  const zip = new AdmZip();
  zip.addFile('data.json', Buffer.from(JSON.stringify({ words: [{ title: 'example' }] })));
  zip.writeZip(archivePath);

  try {
    assert.throws(
      () => readTrainingBundleData(archivePath, { maxBytes: 8 }),
      /data\.json exceeds the 8-byte limit/
    );
    assert.deepEqual(
      readTrainingBundleData(archivePath, { maxBytes: 1024 }),
      { words: [{ title: 'example' }] }
    );
  } finally {
    fs.removeSync(tempRoot);
  }
});

function preparationFixture() {
  const tempRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-prepare-'));
  const rootDir = path.join(tempRoot, 'builder');
  const input = path.join(tempRoot, 'source');
  fs.ensureDirSync(path.join(input, 'www'));
  fs.writeJsonSync(path.join(input, 'bundle-manifest.json'), { app: { name: 'Previous app' } });
  fs.writeFileSync(path.join(input, 'www', 'index.html'), '<!doctype html><title>Previous app</title>');
  prepareBundle(input, { rootDir });
  const outputs = [
    path.join(rootDir, 'workspace', 'bundle', 'www', 'index.html'),
    path.join(rootDir, 'workspace', 'bundle', 'bundle-manifest.json'),
    path.join(rootDir, 'capacitor.config.json'),
    path.join(rootDir, 'workspace', 'bundle-state.json'),
  ];
  const before = outputs.map((output) => fs.readFileSync(output, 'utf8'));
  return {
    tempRoot, rootDir, input,
    assertPreserved() {
      assert.deepEqual(outputs.map((output) => fs.readFileSync(output, 'utf8')), before);
      assert.deepEqual(fs.readdirSync(path.join(rootDir, 'workspace')).sort(), ['bundle', 'bundle-state.json']);
    },
  };
}

test('invalid archive entries and manifest failures preserve all prepared outputs', () => {
  const fixture = preparationFixture();
  try {
    const zipPath = path.join(fixture.tempRoot, 'replacement.zip');
    const zip = new AdmZip();
    zip.addFile('bundle-manifest.json', Buffer.from('{}'));
    zip.addFile('www/index.html', Buffer.from('<title>Replacement</title>'));
    zip.writeZip(zipPath);
    assert.throws(() => prepareBundle(zipPath, { rootDir: fixture.rootDir, archiveLimits: { maxEntries: 1 } }), /limit/);
    fixture.assertPreserved();
    for (const manifest of ['broken JSON', 'null', '[]']) {
      fs.writeFileSync(path.join(fixture.input, 'bundle-manifest.json'), manifest);
      assert.throws(() => prepareBundle(fixture.input, { rootDir: fixture.rootDir }));
      fixture.assertPreserved();
    }
    fs.removeSync(path.join(fixture.input, 'bundle-manifest.json'));
    assert.throws(() => prepareBundle(fixture.input, { rootDir: fixture.rootDir }), /Missing bundle-manifest/);
    fixture.assertPreserved();
    fs.writeJsonSync(path.join(fixture.input, 'bundle-manifest.json'), {});
    fs.removeSync(path.join(fixture.input, 'www', 'index.html'));
    assert.throws(() => prepareBundle(fixture.input, { rootDir: fixture.rootDir }), /www.index.html/);
    fixture.assertPreserved();
  } finally {
    fs.removeSync(fixture.tempRoot);
  }
});

test('publication and staging failures restore bundle, config and state together', (t) => {
  const fixture = preparationFixture();
  const rename = fs.renameSync;
  try {
    fs.writeJsonSync(path.join(fixture.input, 'bundle-manifest.json'), { app: { name: 'Replacement' } });
    fs.writeFileSync(path.join(fixture.input, 'www', 'index.html'), '<title>Replacement</title>');
    for (const failingTarget of ['capacitor.config.json', 'bundle-state.json']) {
      const mocked = t.mock.method(fs, 'renameSync', (source, target) => {
        if (path.basename(source) === failingTarget && path.basename(target) === failingTarget) {
          throw new Error('Injected publication failure');
        }
        return rename(source, target);
      });
      assert.throws(() => prepareBundle(fixture.input, { rootDir: fixture.rootDir }), /Injected publication failure/);
      mocked.mock.restore();
      fixture.assertPreserved();
    }
    const mocked = t.mock.method(fs, 'copySync', () => { throw new Error('Injected copy failure'); });
    assert.throws(() => prepareBundle(fixture.input, { rootDir: fixture.rootDir }), /Injected copy failure/);
    mocked.mock.restore();
    fixture.assertPreserved();
  } finally {
    t.mock.restoreAll();
    fs.removeSync(fixture.tempRoot);
  }
});

test('preparation rejects source-inside-destination and ancestor inputs without deleting either', () => {
  const fixture = preparationFixture();
  try {
    const bundle = path.join(fixture.rootDir, 'workspace', 'bundle');
    for (const input of [bundle, path.join(bundle, 'www'), path.join(bundle, 'www', 'index.html'), fixture.rootDir]) {
      assert.throws(() => prepareBundle(input, { rootDir: fixture.rootDir }), /Keep the source bundle outside/);
      fixture.assertPreserved();
    }
  } finally {
    fs.removeSync(fixture.tempRoot);
  }
});

test('successful replacement publishes matching bundle, state and secret-free configuration', () => {
  const fixture = preparationFixture();
  try {
    const zipPath = path.join(fixture.tempRoot, 'replacement.zip');
    const zip = new AdmZip();
    zip.addFile('bundle-manifest.json', Buffer.from(JSON.stringify({ app: { name: 'Replacement' } })));
    zip.addFile('www/index.html', Buffer.from('<title>Replacement</title>'));
    zip.writeZip(zipPath);
    const state = prepareBundle(zipPath, { rootDir: fixture.rootDir });
    assert.equal(fs.readFileSync(path.join(state.webRoot, 'index.html'), 'utf8'), '<title>Replacement</title>');
    assert.deepEqual(fs.readJsonSync(path.join(fixture.rootDir, 'workspace', 'bundle-state.json')), state);
    assert.equal(fs.readJsonSync(path.join(fixture.rootDir, 'capacitor.config.json')).appName, 'Replacement');
    assert.deepEqual(fs.readdirSync(path.join(fixture.rootDir, 'workspace')).sort(), ['bundle', 'bundle-state.json']);
    assert.equal(fs.existsSync(zipPath), true);
  } finally {
    fs.removeSync(fixture.tempRoot);
  }
});

test('a directory junction back into the prior bundle cannot escape staging or modify prior assets', () => {
  const fixture = preparationFixture();
  try {
    const originalWebRoot = path.join(fixture.rootDir, 'workspace', 'bundle', 'www');
    const sourceWebRoot = path.join(fixture.input, 'www');
    fs.removeSync(sourceWebRoot);
    fs.symlinkSync(originalWebRoot, sourceWebRoot, process.platform === 'win32' ? 'junction' : 'dir');
    assert.throws(() => prepareBundle(fixture.input, { rootDir: fixture.rootDir }), /symbolic links or junctions/);
    fixture.assertPreserved();
    assert.equal(fs.lstatSync(sourceWebRoot).isSymbolicLink(), true);
  } finally {
    fs.removeSync(fixture.tempRoot);
  }
});
