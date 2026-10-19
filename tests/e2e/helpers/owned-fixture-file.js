const fs = require('node:fs');
const { createHash } = require('node:crypto');

function digest(contents) {
  return createHash('sha256').update(contents).digest('hex');
}

/** Publish without replacing an existing file; cleanup must still recognize its bytes. */
function publishOwnedFixtureFile(sourcePath, destinationPath) {
  const contents = fs.readFileSync(sourcePath);
  return publishOwnedFixtureContents(contents, destinationPath);
}

function publishOwnedFixtureContents(contents, destinationPath) {
  fs.writeFileSync(destinationPath, contents, { flag: 'wx' });
  const expectedDigest = digest(contents);
  return function cleanup() {
    if (!fs.existsSync(destinationPath)) return;
    if (!fs.lstatSync(destinationPath).isFile()
      || digest(fs.readFileSync(destinationPath)) !== expectedDigest) {
      throw new Error(`Fixture file ownership changed; leaving it in place: ${destinationPath}`);
    }
    fs.unlinkSync(destinationPath);
  };
}

module.exports = { publishOwnedFixtureFile, publishOwnedFixtureContents };
