import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import os from 'node:os';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import fs from 'fs-extra';

const builder = fileURLToPath(new URL('../', import.meta.url));

test('release build replaces prior wordset assets before signing and launches the shipped native activity', (t) => {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'll-tools-release-'));
  t.after(() => fs.removeSync(root));
  const linkDependency = (relative) => {
    const destination = path.join(root, 'node_modules', relative);
    fs.ensureDirSync(path.dirname(destination));
    fs.symlinkSync(path.join(builder, 'node_modules', relative), destination, 'junction');
  };
  for (const dep of ['adm-zip', 'fs-extra', 'sharp', '@capacitor/cli/assets', '@capacitor/cli/dist']) {
    linkDependency(dep);
  }
  fs.copySync(path.join(builder, 'scripts'), path.join(root, 'scripts'));
  const main = 'app/src/main';
  for (const input of ['AndroidManifest.xml', 'java']) {
    fs.copySync(path.join(builder, 'android-overrides', main, input), path.join(root, 'android-overrides', main, input));
  }
  fs.outputFileSync(path.join(root, 'android', main, 'assets/public/index.html'), 'old wordset');
  const bundle = path.join(root, 'replacement');
  fs.outputFileSync(path.join(bundle, 'www/index.html'), 'current wordset');
  fs.writeJsonSync(path.join(bundle, 'bundle-manifest.json'), {
    android: { appId: 'org.example.changed' }, app: { name: "Léa's \"A & B\"" },
  });
  const sdk = path.join(root, 'sdk');
  const signerName = process.platform === 'win32' ? 'apksigner.bat' : 'apksigner';
  for (const version of ['9.0.1', '36.0.0']) {
    fs.outputFileSync(path.join(sdk, 'build-tools', version, signerName), '');
  }

  // Model the two separate Capacitor commands. Build only sees the native copy.
  const cli = path.join(root, 'node_modules/@capacitor/cli/bin/capacitor');
  fs.outputFileSync(cli, `
    const fs = require('node:fs');
    const path = require('node:path');
    const config = JSON.parse(fs.readFileSync('capacitor.config.json'));
    const copied = 'android/app/src/main/assets/public/index.html';
    const command = process.argv[2];
    const sdkSignerDirectory = path.join(process.env.ANDROID_HOME, 'build-tools', '36.0.0');
    if (command === 'sync' && !config.android.buildOptions.keystorePassword) {
      fs.copyFileSync('workspace/bundle/www/index.html', copied);
    } else if (command === 'build' && config.android.buildOptions.keystorePassword === 'fixture-only'
        && config.android.buildOptions.signingType === 'apksigner'
        && process.env.PATH.split(path.delimiter)[0] === sdkSignerDirectory) {
      fs.copyFileSync(copied, 'packaged-index.html');
    } else {
      process.exit(1);
    }
  `);
  const result = spawnSync(process.execPath, ['scripts/build-apk.mjs', '--release', bundle], {
    cwd: root, encoding: 'utf8', timeout: 30000,
    env: { ...process.env, ANDROID_HOME: sdk, ANDROID_SDK_ROOT: sdk, LL_OFFLINE_KEYSTORE_PATH: 'fixture', LL_OFFLINE_KEYSTORE_PASSWORD: 'fixture-only',
      LL_OFFLINE_KEY_ALIAS: 'fixture', LL_OFFLINE_KEY_ALIAS_PASSWORD: 'fixture-only' },
  });
  assert.equal(result.status, 0, result.stderr);
  assert.equal(fs.readFileSync(path.join(root, 'packaged-index.html'), 'utf8'), 'current wordset');
  assert.equal(fs.readJsonSync(path.join(root, 'capacitor.config.json')).android.buildOptions.keystorePassword, undefined);
  const nativeRoot = path.join(root, 'android', main);
  const manifest = fs.readFileSync(path.join(nativeRoot, 'AndroidManifest.xml'), 'utf8');
  const activity = manifest.match(/<activity\b[^>]*android:name="([^"]+)"/s)[1];
  const qualified = activity.startsWith('.') ? 'org.example.changed' + activity : activity;
  const java = fs.readFileSync(path.join(nativeRoot, 'java', ...qualified.split('.')) + '.java', 'utf8');
  assert.match(java, /registerPlugin\(LLToolsOfflineSttPlugin\.class\)/);
  assert.match(manifest, /android:label="@string\/ll_tools_app_label"/);
  const label = fs.readFileSync(path.join(nativeRoot, 'res/values/ll_tools_app_label.xml'), 'utf8');
  assert.ok(label.includes(String.raw`"Léa's \"A &amp; B\""`));
});
