const fs = require('node:fs');
const path = require('node:path');
const { randomBytes, randomUUID } = require('node:crypto');
const { publishOwnedFixtureContents } = require('./owned-fixture-file');

const template = fs.readFileSync(path.resolve(__dirname, '../fixtures/request-guard-mu.php'), 'utf8');

function installRequestGuard({ mode, username = '', email = '', fixtureToken = '' }, muDirectory = path.resolve(__dirname, '../../../../../mu-plugins')) {
  const actions = { 'registration-mail': 'll_tools_register_learner', 'offline-conflict': 'll_tools_offline_app_sync' };
  if (!actions[mode] || (mode === 'registration-mail' && (!username || !email))) {
    throw new Error('Request guard requires a supported mode and exact fixture identity.');
  }
  if (fixtureToken && !/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(fixtureToken)) {
    throw new Error('Registration fixture ownership token must be a UUID.');
  }
  const config = {
    token: randomBytes(32).toString('hex'),
    expires: Math.floor(Date.now() / 1000) + 15 * 60,
    mode, action: actions[mode], username, email, fixtureToken
  };
  const source = template.replace('__LL_TOOLS_E2E_GUARD_CONFIG__', Buffer.from(JSON.stringify(config)).toString('base64'));
  fs.mkdirSync(muDirectory, { recursive: true });
  const installedPath = path.join(muDirectory, `ll-tools-e2e-request-${randomUUID()}.php`);
  const cleanup = publishOwnedFixtureContents(source, installedPath);
  return {
    token: config.token,
    installedPath,
    cleanup,
    async verify(page) {
      const response = await page.request.post('/wp-admin/admin-ajax.php', {
        form: { action: 'll_tools_e2e_guard_probe', ll_e2e_guard_token: config.token }
      });
      const body = await response.json();
      if (!response.ok() || body?.ready !== true || body.action !== config.action || body.mode !== mode) {
        throw new Error('The owned request guard is not active; refusing to submit the fixture request.');
      }
    }
  };
}

module.exports = { installRequestGuard };
