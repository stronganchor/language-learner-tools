/** Parse localized configuration without executing the page's auto-resume script. */
function assertImportPageIdle(html) {
  const configMatch = String(html).match(/^\s*var llToolsImportUi = (.+);\s*$/m);
  if (!configMatch) {
    throw new Error('Import page configuration is missing; refusing to operate on an unknown job.');
  }
  const config = JSON.parse(configMatch[1]);
  if (!config || config.activeImportJob !== null) {
    throw new Error('A preexisting import needs attention. This test will not resume or discard an unrelated job.');
  }
}

module.exports = { assertImportPageIdle };
