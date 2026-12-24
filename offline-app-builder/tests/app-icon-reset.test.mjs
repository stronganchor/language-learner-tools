import assert from 'node:assert/strict';
import os from 'node:os';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { extractTemplate } from '@capacitor/cli/dist/util/template.js';
import fs from 'fs-extra';
import sharp from 'sharp';
import { applyBundledAppIcon } from '../scripts/apply-app-icon.mjs';

test('an iconless build restores every stock launcher PNG in an already branded Android project', async (t) => {
  const root = await fs.mkdtemp(path.join(os.tmpdir(), 'll-icon-reset-test-'));
  t.after(() => fs.remove(root));
  const pristine = path.join(root, 'pristine');
  await extractTemplate(fileURLToPath(import.meta.resolve('@capacitor/cli/assets/android-template.tar.gz')), pristine);
  const stockResDir = path.join(pristine, 'app', 'src', 'main', 'res');
  const androidResDir = path.join(root, 'android-res');
  await fs.ensureDir(androidResDir);
  const iconPath = path.join(root, 'brand.png');
  await sharp({ create: { width: 80, height: 80, channels: 4, background: '#bc1a29' } }).png().toFile(iconPath);
  await applyBundledAppIcon({ bundleRoot: root, manifest: { app: { icon: { bundlePath: 'brand.png' } } } }, { androidResDir });
  const sentinel = path.join(androidResDir, 'mipmap-mdpi', 'other-resource.png');
  await fs.writeFile(sentinel, 'custom');

  const resources = [];
  for (const dir of await fs.readdir(stockResDir)) {
    if (!dir.startsWith('mipmap-')) continue;
    for (const name of await fs.readdir(path.join(stockResDir, dir))) {
      if (!name.endsWith('.png')) continue;
      const relative = path.join(dir, name);
      const expected = await fs.readFile(path.join(stockResDir, relative));
      assert.notDeepEqual(await fs.readFile(path.join(androidResDir, relative)), expected, relative);
      resources.push([relative, expected]);
    }
  }
  assert.equal(resources.length, 15);
  const outcome = await applyBundledAppIcon({ bundleRoot: root, manifest: { app: {} } }, { androidResDir });
  assert.deepEqual(outcome, { applied: false, reason: 'no-icon' });
  for (const [relative, expected] of resources) {
    assert.deepEqual(await fs.readFile(path.join(androidResDir, relative)), expected, relative);
  }
  assert.equal(await fs.readFile(sentinel, 'utf8'), 'custom');
});
