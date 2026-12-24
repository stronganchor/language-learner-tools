/** Keep owned teacher fixtures reachable when setup or the test body times out. */
function teacherFixtureCleanup(cleanup, timeout = 180000) {
  return [async ({ browser, baseURL }, use) => {
    const owned = { fixtures: null, classId: '', className: '', baseURL };
    try {
      await use(owned);
    } finally {
      if (owned.fixtures) {
        // The test's page/context may already be closed or out of its action budget.
        const context = await browser.newContext({ baseURL, ignoreHTTPSErrors: true });
        try {
          await cleanup(await context.newPage(), owned.classId, owned.className, owned.fixtures);
        } finally {
          await context.close();
        }
      }
    }
  }, { timeout }];
}

module.exports = { teacherFixtureCleanup };
