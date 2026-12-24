import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const script = fileURLToPath(import.meta.url);

export function hasLockedDependencies(directory) {
  try {
    const lock = JSON.parse(fs.readFileSync(path.join(directory, 'package-lock.json'), 'utf8'));
    if (!lock.packages || !lock.packages['']) return false;
    for (const [relative, expected] of Object.entries(lock.packages)) {
      if (relative === '') continue;
      const filename = path.join(directory, relative, 'package.json');
      // npm omits optional native binaries for other operating systems and CPUs.
      if (expected.optional && !fs.existsSync(filename)) continue;
      const actual = JSON.parse(fs.readFileSync(filename, 'utf8'));
      if (actual.version !== expected.version) return false;
    }
    return true;
  } catch {
    return false;
  }
}

if (path.resolve(process.argv[1] || '') === script) {
  process.exitCode = hasLockedDependencies(path.resolve(path.dirname(script), '..')) ? 0 : 1;
}
