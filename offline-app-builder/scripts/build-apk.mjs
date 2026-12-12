import fs from 'fs-extra';
import path from 'node:path';
import process from 'node:process';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { prepareBundle, repairOfflineShellIndexHtml, resolveAndroidApplicationId, resolveAndroidVersionCode, writeCapacitorConfig } from './prepare-bundle.mjs';
import { applyBundledAppIcon } from './apply-app-icon.mjs';

const SCRIPT_PATH = fileURLToPath(import.meta.url);
const ROOT_DIR = path.resolve(path.dirname(SCRIPT_PATH), '..');
const WORKSPACE_DIR = path.join(ROOT_DIR, 'workspace');
const STATE_PATH = path.join(WORKSPACE_DIR, 'bundle-state.json');
const ANDROID_DIR = path.join(ROOT_DIR, 'android');
const ANDROID_OVERRIDES_DIR = path.join(ROOT_DIR, 'android-overrides');
const ANDROID_APP_PROPERTIES_PATH = path.join(ANDROID_DIR, 'll-tools-app.properties');
const LINUX_TOOLCHAIN_DIR = path.join(WORKSPACE_DIR, 'linux-toolchain');
const LINUX_JDK_DIR = path.join(LINUX_TOOLCHAIN_DIR, 'jdk');
const LINUX_ANDROID_SDK_DIR = path.join(LINUX_TOOLCHAIN_DIR, 'android-sdk');

function commandName(base) {
  return process.platform === 'win32' ? `${base}.cmd` : base;
}

function existingDir(candidatePath) {
  return candidatePath && fs.existsSync(candidatePath) ? candidatePath : '';
}

function getBundledLinuxJavaHome() {
  if (process.platform === 'win32' || !existingDir(LINUX_JDK_DIR)) {
    return '';
  }

  const entries = fs.readdirSync(LINUX_JDK_DIR)
    .map((entry) => path.join(LINUX_JDK_DIR, entry))
    .filter((candidate) => fs.statSync(candidate).isDirectory());

  for (const candidate of entries) {
    if (fs.existsSync(path.join(candidate, 'bin', 'java'))) {
      return candidate;
    }
  }

  return '';
}

function getCapacitorInvocation() {
  const localCapCli = path.join(ROOT_DIR, 'node_modules', '@capacitor', 'cli', 'bin', 'capacitor');
  if (fs.existsSync(localCapCli)) {
    return {
      cmd: process.execPath,
      prefixArgs: [localCapCli]
    };
  }

  return {
    cmd: commandName('npx'),
    prefixArgs: ['cap']
  };
}

function runCapacitor(args, options) {
  const { cmd, prefixArgs } = getCapacitorInvocation();
  run(cmd, [...prefixArgs, ...args], options);
}

function detectJavaHome() {
  if (process.env.JAVA_HOME && existingDir(process.env.JAVA_HOME)) {
    return process.env.JAVA_HOME;
  }

  const bundledJavaHome = getBundledLinuxJavaHome();
  if (bundledJavaHome) {
    return bundledJavaHome;
  }

  if (process.platform !== 'win32') {
    return '';
  }

  const programFiles = process.env.ProgramFiles || 'C:\\Program Files';
  const candidates = [
    path.join(programFiles, 'Android', 'Android Studio', 'jbr'),
    path.join(programFiles, 'Android', 'Android Studio', 'jre')
  ];

  for (const candidate of candidates) {
    if (existingDir(candidate) && fs.existsSync(path.join(candidate, 'bin', 'java.exe'))) {
      return candidate;
    }
  }

  return '';
}

function detectAndroidSdkRoot() {
  const existingAndroidHome = process.env.ANDROID_HOME || process.env.ANDROID_SDK_ROOT || '';
  if (existingAndroidHome && existingDir(existingAndroidHome)) {
    return existingAndroidHome;
  }

  if (process.platform !== 'win32' && existingDir(LINUX_ANDROID_SDK_DIR)) {
    return LINUX_ANDROID_SDK_DIR;
  }

  if (process.platform !== 'win32') {
    return '';
  }

  const localAppData = process.env.LOCALAPPDATA || path.join(process.env.USERPROFILE || '', 'AppData', 'Local');
  const candidate = path.join(localAppData, 'Android', 'Sdk');
  if (existingDir(candidate)) {
    return candidate;
  }

  return '';
}

function getAndroidSignerDirectory(sdkRoot) {
  if (!sdkRoot) return '';
  const buildsDir = path.join(sdkRoot, 'build-tools');
  if (!fs.existsSync(buildsDir)) return '';
  const signer = process.platform === 'win32' ? 'apksigner.bat' : 'apksigner';
  const revisions = fs.readdirSync(buildsDir).sort((a, b) => b.localeCompare(a, 'en', { numeric: true }));
  for (const revision of revisions) {
    const directory = path.join(buildsDir, revision);
    if (fs.existsSync(path.join(directory, signer))) return directory;
  }
  return '';
}

function buildCommandEnv(extraEnv = {}, includeAndroidSigner = false) {
  const env = {
    ...process.env,
    ...extraEnv
  };

  const javaHome = detectJavaHome();
  if (javaHome && !env.JAVA_HOME) {
    env.JAVA_HOME = javaHome;
  }

  const androidSdkRoot = detectAndroidSdkRoot();
  if (androidSdkRoot) {
    if (!env.ANDROID_HOME) {
      env.ANDROID_HOME = androidSdkRoot;
    }
    if (!env.ANDROID_SDK_ROOT) {
      env.ANDROID_SDK_ROOT = androidSdkRoot;
    }
  }

  const pathEntries = [];
  if (includeAndroidSigner) {
    const signerDirectory = getAndroidSignerDirectory(androidSdkRoot);
    if (signerDirectory) pathEntries.push(signerDirectory);
  }
  if (process.platform === 'win32') {
    if (env.JAVA_HOME) {
      pathEntries.push(path.join(env.JAVA_HOME, 'bin'));
    }
    if (env.ANDROID_HOME) {
      pathEntries.push(path.join(env.ANDROID_HOME, 'platform-tools'));
    }
  }
  if (pathEntries.length) {
    const pathKey = process.platform === 'win32'
      ? Object.keys(env).find((key) => key.toUpperCase() === 'PATH') || 'Path'
      : 'PATH';
    env[pathKey] = [...pathEntries, env[pathKey] || ''].join(path.delimiter);
  }

  return env;
}

function run(cmd, args, options = {}) {
  const { env: extraEnv, includeAndroidSigner, ...rest } = options;
  execFileSync(cmd, args, {
    cwd: ROOT_DIR,
    stdio: 'inherit',
    shell: process.platform === 'win32' && /\.(cmd|bat)$/i.test(cmd),
    env: buildCommandEnv(extraEnv, includeAndroidSigner),
    ...rest
  });
}

function loadPreparedState() {
  if (!fs.existsSync(STATE_PATH)) {
    throw new Error('No prepared bundle found. Run `npm run prepare:bundle -- /path/to/bundle.zip` first or pass the bundle path to this command.');
  }
  return fs.readJsonSync(STATE_PATH);
}

function ensureAndroidPlatform() {
  if (fs.existsSync(ANDROID_DIR)) {
    return;
  }
  runCapacitor(['add', 'android']);
}

function applyAndroidOverrides() {
  if (!fs.existsSync(ANDROID_OVERRIDES_DIR)) {
    return;
  }

  fs.copySync(ANDROID_OVERRIDES_DIR, ANDROID_DIR, {
    overwrite: true,
    errorOnExist: false
  });
}

function escapePropertiesValue(value) {
  // Gradle uses Properties.load(InputStream), whose text encoding is ISO-8859-1.
  return String(value).replace(/([\\:=#!])/g, '\\$1').replace(/[^\x20-\x7e]/g,
    char => '\\u' + char.charCodeAt(0).toString(16).padStart(4, '0'));
}

export function resolveAndroidPackageConfig(manifest) {
  return {
    applicationId: resolveAndroidApplicationId(manifest),
    versionCode: resolveAndroidVersionCode(manifest),
    versionName: String(manifest?.app?.versionName || '1.0').trim() || '1.0'
  };
}

export function writeAndroidAppProperties(preparedState, propertiesPath = ANDROID_APP_PROPERTIES_PATH) {
  const config = resolveAndroidPackageConfig(preparedState?.manifest || {});
  const contents = [
    `applicationId=${escapePropertiesValue(config.applicationId)}`,
    `versionCode=${config.versionCode}`,
    `versionName=${escapePropertiesValue(config.versionName)}`,
    ''
  ].join('\n');
  fs.writeFileSync(propertiesPath, contents, 'ascii');
  return config;
}

function ensureBundlePrepared(explicitInput) {
  if (explicitInput) {
    return prepareBundle(explicitInput);
  }
  return loadPreparedState();
}

function writeLauncherLabel(appName) {
  // Android string resources have their own escaping in addition to XML.
  const label = appName.replace(/\\/g, '\\\\').replace(/"/g, '\\"')
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  const labelPath = path.join(ANDROID_DIR, 'app', 'src', 'main', 'res', 'values', 'll_tools_app_label.xml');
  fs.outputFileSync(labelPath,
    `<resources><string name="ll_tools_app_label" formatted="false">"${label}"</string></resources>\n`);
}

function getSigningEnvReady() {
  return !!(
    process.env.LL_OFFLINE_KEYSTORE_PATH &&
    process.env.LL_OFFLINE_KEYSTORE_PASSWORD &&
    process.env.LL_OFFLINE_KEY_ALIAS &&
    process.env.LL_OFFLINE_KEY_ALIAS_PASSWORD
  );
}

function printOutputHints(mode) {
  const outputDir = mode === 'release'
    ? path.join(ANDROID_DIR, 'app', 'build', 'outputs', 'apk', 'release')
    : path.join(ANDROID_DIR, 'app', 'build', 'outputs', 'apk', 'debug');
  process.stdout.write(`APK output directory: ${outputDir}\n`);
}

function buildDebug() {
  const gradle = process.platform === 'win32'
    ? 'gradlew.bat'
    : './gradlew';
  run(gradle, ['assembleDebug'], { cwd: ANDROID_DIR });
  printOutputHints('debug');
}

function buildRelease(preparedState) {
  writeCapacitorConfig(preparedState.manifest, { includeSigning: true });
  try {
    runCapacitor(['build', 'android', '--androidreleasetype', 'APK'], { includeAndroidSigner: true });
    printOutputHints('release');
  } finally {
    writeCapacitorConfig(preparedState.manifest);
  }
}

async function main() {
  const args = process.argv.slice(2);
  const mode = args.includes('--release') ? 'release' : 'debug';
  const explicitInput = args.find((arg) => !arg.startsWith('--')) || '';

  if (mode === 'release' && !getSigningEnvReady()) {
    throw new Error(
      'Release build requires LL_OFFLINE_KEYSTORE_PATH, LL_OFFLINE_KEYSTORE_PASSWORD, LL_OFFLINE_KEY_ALIAS, and LL_OFFLINE_KEY_ALIAS_PASSWORD.'
    );
  }
  const preparedState = ensureBundlePrepared(explicitInput);
  const config = writeCapacitorConfig(preparedState.manifest);
  ensureAndroidPlatform();
  applyAndroidOverrides();
  writeAndroidAppProperties(preparedState);
  // Capacitor's build command uses the assets already copied into Android.
  runCapacitor(['sync', 'android']);
  // A previously prepared workspace can be built without an explicit input.
  repairOfflineShellIndexHtml(path.join(ANDROID_DIR, 'app', 'src', 'main', 'assets', 'public'));
  writeLauncherLabel(config.appName);
  await applyBundledAppIcon(preparedState);

  if (mode === 'release') {
    buildRelease(preparedState);
  } else {
    buildDebug();
  }
}

if (path.resolve(process.argv[1] || '') === SCRIPT_PATH) {
  main().catch((error) => {
    process.stderr.write(`${error instanceof Error ? error.message : String(error)}\n`);
    process.exit(1);
  });
}
