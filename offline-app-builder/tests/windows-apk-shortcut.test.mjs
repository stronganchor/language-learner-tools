import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { getSuggestedApkBaseName, publishBuiltApk } from '../scripts/get-apk-name.mjs';
import { hasLockedDependencies } from '../scripts/dependencies-current.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');

test('the Windows shortcut refreshes stale transitive versions and accepts platform-specific omissions', t => {
  const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'll-apk-modules-'));
  t.after(() => fs.rmSync(directory, { recursive: true, force: true }));
  const dependency = path.join(directory, 'node_modules/transitive');
  fs.mkdirSync(dependency, { recursive: true });
  fs.writeFileSync(path.join(directory, 'package-lock.json'), JSON.stringify({ packages: {
    '': { name: 'fixture' },
    'node_modules/transitive': { version: '2.1.3' },
    'node_modules/optional-other-platform': { optional: true, version: '1.0.0' }
  } }));
  const installed = path.join(dependency, 'package.json');
  assert.equal(hasLockedDependencies(directory), false);
  fs.writeFileSync(installed, JSON.stringify({ version: '2.1.2' }));
  assert.equal(hasLockedDependencies(directory), false);
  fs.writeFileSync(installed, JSON.stringify({ version: '2.1.3' }));
  assert.equal(hasLockedDependencies(directory), true);
});

test('Windows APK shortcut stops when installation fails and preserves the last APK', { skip: process.platform !== 'win32' }, t => {
  const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'll-apk-shortcut-'));
  t.after(() => fs.rmSync(temp, { recursive: true, force: true }));
  const builder = path.join(temp, 'offline-app-builder');
  const mock = path.join(temp, 'mock');
  const stale = path.join(builder, 'android/app/build/outputs/apk/debug/app-debug.apk');
  fs.mkdirSync(path.dirname(stale), { recursive: true });
  fs.mkdirSync(mock);
  fs.writeFileSync(path.join(builder, 'package.json'), '{}');
  fs.copyFileSync(path.join(root, 'build-offline-app-apk.bat'), path.join(temp, 'build.bat'));
  fs.writeFileSync(stale, 'outdated artifact');
  fs.writeFileSync(path.join(temp, 'lesson.zip'), 'fixture');
  fs.writeFileSync(path.join(temp, 'lesson.apk'), 'last good build');
  fs.writeFileSync(path.join(mock, 'npm.cmd'), '@echo off\r\nif "%1"=="ci" exit /b 17\r\nexit /b 0\r\n');
  const result = spawnSync(process.env.ComSpec || 'cmd.exe', ['/d', '/c', 'build.bat lesson.zip'], {
    cwd: temp, env: { ...process.env, PATH: mock + path.delimiter + process.env.PATH }, input: '\r\n', encoding: 'utf8', windowsHide: true
  });
  assert.equal(result.status, 17, result.stdout + result.stderr);
  assert.equal(fs.readFileSync(path.join(temp, 'lesson.apk'), 'utf8'), 'last good build');
});

test('APK publication keeps a prior package after a partial copy and supports Windows filenames', t => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'll-apk-copy-'));
  t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
  const archive = path.join(dir, 'Words & pictures.zip');
  const state = path.join(dir, 'bundle-state.json');
  const source = path.join(dir, 'debug.apk');
  const destination = path.join(dir, 'app-con.apk');
  fs.writeFileSync(source, 'new APK');
  fs.writeFileSync(destination, 'last good APK');
  fs.writeFileSync(state, JSON.stringify({ manifest: { app: { name: 'CON' } } }));
  const copy = t.mock.method(fs, 'copyFileSync', (_, staged) => {
    fs.writeFileSync(staged, 'partial');
    throw new Error('synthetic copy failure');
  });
  assert.throws(() => publishBuiltApk(source, archive, state), /copy failure/);
  copy.mock.restore();
  assert.equal(fs.readFileSync(destination, 'utf8'), 'last good APK');
  assert.equal(fs.readdirSync(dir).some(name => name.startsWith('.ll-tools-apk-')), false);
  assert.equal(publishBuiltApk(source, archive, state), destination);
  assert.equal(fs.readFileSync(destination, 'utf8'), 'new APK');
  assert.equal(getSuggestedApkBaseName({ app: { name: 'r'.repeat(300) } }).length, 251);
  assert.match(getSuggestedApkBaseName({ app: { name: 'r'.repeat(300), versionName: '2.0' } }), /-2-0$/);
});
