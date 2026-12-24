import fs from 'node:fs';
import path from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';

const SCRIPT_PATH = fileURLToPath(import.meta.url);
const ROOT_DIR = path.resolve(path.dirname(SCRIPT_PATH), '..');
const DEFAULT_STATE_PATH = path.join(ROOT_DIR, 'workspace', 'bundle-state.json');

function slugifySegment(value, fallback) {
  const normalized = String(value || '')
    .normalize('NFKD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/-+/g, '-')
    .replace(/^-|-$/g, '');

  return normalized || fallback;
}

export function getSuggestedApkBaseName(manifest) {
  const appName = slugifySegment(manifest?.app?.name, 'offline-app');
  // Keep the version suffix when shortening the name for a 255-character component.
  const versionName = slugifySegment(manifest?.app?.versionName, '').slice(0, 249).replace(/-$/, '');
  const suffix = versionName ? '-' + versionName : '';
  const name = appName.slice(0, 251 - suffix.length).replace(/-$/, '') + suffix;
  return /^(con|prn|aux|nul|com[1-9]|lpt[1-9])$/i.test(name)
    ? 'app-' + name
    : name;
}

function loadManifest(statePath) {
  if (!fs.existsSync(statePath)) {
    throw new Error(`Prepared bundle state not found: ${statePath}`);
  }

  const state = JSON.parse(fs.readFileSync(statePath, 'utf8'));
  if (!state || typeof state !== 'object' || !state.manifest || typeof state.manifest !== 'object') {
    throw new Error(`Prepared bundle state is missing manifest metadata: ${statePath}`);
  }

  return state.manifest;
}

export function publishBuiltApk(source, archivePath, statePath = DEFAULT_STATE_PATH) {
  const directory = path.dirname(path.resolve(archivePath));
  let name = path.basename(archivePath, path.extname(archivePath));
  if (fs.existsSync(statePath)) {
    name = getSuggestedApkBaseName(loadManifest(statePath));
  }
  const destination = path.join(directory, name + '.apk');
  const staging = fs.mkdtempSync(path.join(directory, '.ll-tools-apk-'));
  const stagedApk = path.join(staging, 'app.apk');
  try {
    fs.copyFileSync(source, stagedApk);
    fs.renameSync(stagedApk, destination);
  } finally {
    fs.rmSync(staging, { recursive: true, force: true });
  }
  return destination;
}

function main() {
  if (process.argv[2] === '--publish') {
    const destination = publishBuiltApk(process.argv[3], process.argv[4]);
    process.stdout.write(`APK copied to:\n${destination}\n`);
    return;
  }
  const statePath = process.argv[2]
    ? path.resolve(process.cwd(), process.argv[2])
    : DEFAULT_STATE_PATH;

  const manifest = loadManifest(statePath);
  process.stdout.write(`${getSuggestedApkBaseName(manifest)}\n`);
}

if (path.resolve(process.argv[1] || '') === SCRIPT_PATH) {
  try {
    main();
  } catch (error) {
    process.stderr.write(`${error instanceof Error ? error.message : String(error)}\n`);
    process.exit(1);
  }
}
