const { test, expect } = require('@playwright/test');
const { installRecorderHttpPhaseProbe, combineRecorderHttpPhases } = require('../helpers/recorder-http-phases');

test('recorder diagnostic preserves JSON values and observes applied cards before a frame opportunity', async ({ page }) => {
  await page.addInitScript(installRecorderHttpPhaseProbe);
  await page.route('https://recorder-timing.test/**', (route) => route.fulfill({
    contentType: 'text/html',
    body: '<div data-ll-recorder-queue-summary-root><div data-recorder-queue-category="alpha" data-ll-recorder-queue-summary-placeholder></div></div>'
  }));
  await page.goto('https://recorder-timing.test/');
  const result = await page.evaluate(() => {
    const payload = {
      success: true,
      data: {
        generation: 'fixture-generation', catalogComplete: true,
        cards: [{ slug: 'alpha', html: '<div data-recorder-queue-category="alpha">Ready</div>' }],
        resolvedSlugs: [], pendingSlugs: []
      }
    };
    const parsed = JSON.parse(JSON.stringify(payload));
    document.querySelector('[data-ll-recorder-queue-summary-placeholder]').outerHTML = parsed.data.cards[0].html;
    return { parsed, payload };
  });
  expect(result.parsed).toEqual(result.payload);
  await expect.poll(() => page.evaluate(() => window.__llRecorderHttpPhaseProbe.snapshot()[0]?.domToFrameOpportunityMs)).not.toBeNull();
  const records = await page.evaluate(() => window.__llRecorderHttpPhaseProbe.snapshot());
  expect(records).toHaveLength(1);
  expect(records[0].decodeDurationMs).toBeGreaterThanOrEqual(0);
  expect(records[0].decodeToDomObservedMs).toBeGreaterThanOrEqual(0);
  expect(records[0].domToFrameOpportunityMs).toBeGreaterThanOrEqual(0);
  expect(records[0].cardCount).toBe(1);
});

test('recorder diagnostic ignores unrelated JSON, retains parse failures and leaves pending batches without fake DOM timings', async ({ page }) => {
  await page.addInitScript(installRecorderHttpPhaseProbe);
  await page.route('https://recorder-timing.test/**', (route) => route.fulfill({ contentType: 'text/html', body: '<main>Diagnostic fixture</main>' }));
  await page.goto('https://recorder-timing.test/');
  const result = await page.evaluate(() => {
    const unrelated = JSON.parse('{"value":7}', (key, value) => key === 'value' ? value + 1 : value);
    let failedNormally = false;
    try { JSON.parse('{'); } catch (error) { failedNormally = error instanceof SyntaxError; }
    const response = '{"success":true,"data":{"generation":"fixture","catalogComplete":true,"cards":[],"resolvedSlugs":[],"pendingSlugs":["alpha"]}}';
    JSON.parse(response);
    const beforeRestore = window.__llRecorderHttpPhaseProbe.snapshot();
    window.__llRecorderHttpPhaseProbe.restore();
    JSON.parse(response);
    return { unrelated, failedNormally, beforeRestore, afterRestore: window.__llRecorderHttpPhaseProbe.snapshot() };
  });
  expect(result.unrelated).toEqual({ value: 8 });
  expect(result.failedNormally).toBe(true);
  expect(result.beforeRestore).toHaveLength(1);
  expect(result.beforeRestore[0].pendingCount).toBe(1);
  expect(result.beforeRestore[0].decodeToDomObservedMs).toBeNull();
  expect(result.beforeRestore[0].domToFrameOpportunityMs).toBeNull();
  expect(result.afterRestore).toEqual(result.beforeRestore);
});

test('recorder HTTP phase correlation excludes failed and unfinished responses', () => {
  const requestTimings = [
    { networkStartedAtEpochMs: 1000, responseEndMs: 200, failed: false },
    { networkStartedAtEpochMs: 1300, responseEndMs: 100, failed: true },
    { networkStartedAtEpochMs: 1500, responseEndMs: 300, inFlight: true }
  ];
  const phases = combineRecorderHttpPhases(requestTimings, [
    { decodeStartedAtEpochMs: 1100, decodeDurationMs: 2 },
    { decodeStartedAtEpochMs: 1205, decodeDurationMs: 3 },
    { decodeStartedAtEpochMs: 1405, decodeDurationMs: 3 },
    { decodeStartedAtEpochMs: 1805, decodeDurationMs: 3 }
  ]);
  expect(phases[0].responseEndToDecodeStartMs).toBeNull();
  expect(phases[1].responseEndToDecodeStartMs).toBe(5);
  expect(phases[1].decodeDurationMs).toBe(3);
  expect(phases[2].responseEndToDecodeStartMs).toBeNull();
  expect(phases[3].responseEndToDecodeStartMs).toBeNull();
});
