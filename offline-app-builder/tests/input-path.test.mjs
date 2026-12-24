import assert from 'node:assert/strict';
import process from 'node:process';
import test from 'node:test';
import { normalizeInputPath } from '../scripts/input-path.mjs';

test('Windows builder accepts WSL drive paths without changing filenames', () => {
  assert.equal(normalizeInputPath('/mnt/c/Users/A Person/Genç bundle.zip', 'win32'), 'C:\\Users\\A Person\\Genç bundle.zip');
  assert.equal(normalizeInputPath('/MNT/D/models/test.bin', 'win32'), 'D:\\models\\test.bin');
  assert.equal(normalizeInputPath('/mnt/z/', 'win32'), 'Z:\\');
});

test('non-Windows builder accepts either Windows drive separator', () => {
  for (const platform of ['linux', 'darwin']) {
    assert.equal(normalizeInputPath('C:\\Users\\A Person\\Genç bundle.zip', platform), '/mnt/c/Users/A Person/Genç bundle.zip');
    assert.equal(normalizeInputPath('D:/models/test.bin', platform), '/mnt/d/models/test.bin');
    assert.equal(normalizeInputPath('Z:\\', platform), '/mnt/z/');
  }
});

test('native, relative, UNC and non-drive paths retain existing semantics', () => {
  const unchanged = ['bundle.zip', './bundle.zip', '../bundle.zip', '/tmp/bundle.zip', '/mnt/network/bundle.zip', '/mnt/c', 'C:relative.zip', '\\\\server\\share\\bundle.zip'];
  for (const platform of ['win32', 'linux']) {
    for (const input of unchanged) {
      assert.equal(normalizeInputPath(input, platform), input);
    }
  }
  assert.equal(normalizeInputPath('C:\\native\\bundle.zip', 'win32'), 'C:\\native\\bundle.zip');
  assert.equal(normalizeInputPath('/mnt/c/native/bundle.zip', 'linux'), '/mnt/c/native/bundle.zip');
});

test('path conversion preserves empty values and defaults to the host platform', () => {
  for (const input of [undefined, null, '', false, 0]) {
    assert.equal(normalizeInputPath(input), '');
  }
  const input = '/mnt/c/Users/test.zip';
  assert.equal(normalizeInputPath(input), normalizeInputPath(input, process.platform));
});
