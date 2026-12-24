import process from 'node:process';

// Both builder entry points accept Windows paths and their WSL /mnt equivalents.
// Keep conversion separate from existence, containment, and archive validation.
export function normalizeInputPath(inputPath, platform = process.platform) {
  const raw = String(inputPath || '');
  if (!raw) {
    return raw;
  }

  if (platform === 'win32') {
    const wslMatch = raw.match(/^\/mnt\/([a-z])\/(.*)$/i);
    if (!wslMatch) {
      return raw;
    }

    const driveLetter = wslMatch[1].toUpperCase();
    const relativePath = wslMatch[2].replace(/\//g, '\\');
    return `${driveLetter}:\\${relativePath}`;
  }

  const windowsMatch = raw.match(/^([a-z]):[\\/](.*)$/i);
  if (!windowsMatch) {
    return raw;
  }

  const driveLetter = windowsMatch[1].toLowerCase();
  const relativePath = windowsMatch[2].replace(/\\/g, '/');
  return `/mnt/${driveLetter}/${relativePath}`;
}
