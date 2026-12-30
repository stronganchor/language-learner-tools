import assert from 'node:assert/strict';
import test from 'node:test';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { createRequire } from 'node:module';
import { globSync } from 'glob';

const require = createRequire(import.meta.url);
const spawn = require('cross-spawn');
const tar = createRequire(require.resolve('@capacitor/cli'))('tar');

function fixture(t) {
  const base = fs.realpathSync(os.tmpdir());
  const root = fs.mkdtempSync(path.join(base, 'll-dependency-security-'));
  t.after(() => {
    assert.equal(path.dirname(fs.realpathSync(root)), base);
    assert.ok(path.basename(root).startsWith('ll-dependency-security-'));
    fs.rmSync(root, { recursive: true, force: true });
  });
  return root;
}

test('Capacitor tar reads exactly the selected template file bytes', async (t) => {
  const cwd = fixture(t);
  const file = path.join(cwd, 'template.tgz');
  const expected = Buffer.from('template data');
  fs.writeFileSync(path.join(cwd, 'index.txt'), expected);
  await tar.create({ cwd, file, gzip: true }, ['index.txt']);
  const entries = [];
  await tar.list({ file, onEntry: entry => entries.push(entry.arrayBuffer()) });
  assert.equal(entries.length, 1);
  const data = await entries[0];
  assert.equal(data.byteLength, expected.length);
  assert.deepEqual(Buffer.from(data), expected);
});

test('glob rejects amplified ignore patterns and preserves ordinary ignore behavior', (t) => {
  const root = fixture(t);
  fs.writeFileSync(path.join(root, 'keep.txt'), 'keep');
  fs.writeFileSync(path.join(root, 'skip.txt'), 'skip');
  assert.deepEqual(globSync('*.txt', { cwd: root, ignore: ['skip.txt'] }), ['keep.txt']);
  const amplified = Array.from({ length: 14 }, (_, i) => `**/../x${i}/y${i}`).join('/');
  assert.throws(() => globSync('*', { cwd: root, ignore: [amplified], platform: 'posix' }),
    { name: 'RangeError', message: /too many patterns/ });
});

test('Windows batch forwarding keeps command metacharacters literal', { skip: process.platform !== 'win32' }, (t) => {
  const root = fixture(t);
  const receiver = path.join(root, 'receiver.cjs');
  const batch = path.join(root, 'forward.cmd');
  fs.writeFileSync(receiver, 'process.stdout.write(JSON.stringify(process.argv.slice(2)));');
  fs.writeFileSync(batch, `@echo off\r\n@"${process.execPath}" "${receiver}" %*\r\n`);
  const args = ['ordinary value', '" & echo UNEXPECTED_COMMAND & "'];
  const result = spawn.sync(batch, args, { encoding: 'utf8', windowsHide: true });
  assert.equal(result.status, 0, result.stderr);
  assert.deepEqual(JSON.parse(result.stdout), args);
});
