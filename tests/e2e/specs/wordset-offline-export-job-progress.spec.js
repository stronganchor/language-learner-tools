const path = require('path');
const { test, expect } = require('@playwright/test');

const scriptPath = path.resolve(__dirname, '../../../js/wordset-offline-export.js');

function fixtureHtml() {
  return `
    <section data-ll-wordset-offline-export>
      <form data-ll-wordset-offline-export-form>
        <input name="ll_offline_wordset_id" value="17">
        <input name="ll_offline_category_scope" value="custom">
        <input name="ll_offline_category_ids[]" value="31" checked type="checkbox">
        <button type="submit" data-ll-wordset-offline-export-submit>Export Offline App</button>
      </form>
      <div data-ll-wordset-offline-export-job hidden>
        <h3 id="ll-wordset-offline-export-phase" data-ll-wordset-offline-export-phase></h3>
        <p data-ll-wordset-offline-export-status></p>
        <progress data-ll-wordset-offline-export-progress aria-labelledby="ll-wordset-offline-export-phase" max="100" value="0"></progress>
        <p data-ll-wordset-offline-export-error hidden></p>
        <button type="button" data-ll-wordset-offline-export-resume hidden>Resume export</button>
        <a data-ll-wordset-offline-export-download hidden>Download Offline App Bundle</a>
      </div>
    </section>
  `;
}

test('an interrupted append checkpoint ends the export and allows a new job without offering Resume', async ({ page }) => {
  await page.setContent(fixtureHtml());
  await page.evaluate(() => {
    window.llWordsetOfflineExportData = {
      ajaxUrl: '/wp-admin/admin-ajax.php',
      startAction: 'll_tools_offline_app_export_start',
      stepAction: 'll_tools_offline_app_export_step',
      nonce: 'job-nonce',
      currentJob: { token: 'interrupted-job', status: 'processing', progress: 80 },
      strings: { requestFailed: 'Request failed.', paused: 'Export paused' }
    };
    window.offlineExportStepCalls = 0;
    window.fetch = async () => {
      window.offlineExportStepCalls += 1;
      return new Response(JSON.stringify({ success: true, data: {
        token: 'interrupted-job',
        status: 'failed',
        phaseLabel: 'Offline app export failed',
        statusText: 'The export stopped before a bundle was created.',
        error: 'Offline app export job state is invalid. Start a new export.',
        progress: 80
      } }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    };
  });
  await page.addScriptTag({ path: scriptPath });
  await expect(page.locator('[data-ll-wordset-offline-export-error]')).toHaveText('Offline app export job state is invalid. Start a new export.');
  await expect(page.getByRole('button', { name: 'Resume export' })).toBeHidden();
  await expect(page.getByRole('link', { name: 'Download Offline App Bundle' })).toBeHidden();
  await expect(page.getByRole('button', { name: 'Export Offline App' })).toBeEnabled();
  expect(await page.evaluate(() => window.offlineExportStepCalls)).toBe(1);
});

test('wordset manager export advances the resumable job to download', async ({ page }) => {
  await page.setContent(fixtureHtml());
  await page.evaluate(() => {
    window.llWordsetOfflineExportData = {
      ajaxUrl: '/wp-admin/admin-ajax.php',
      startAction: 'll_tools_offline_app_export_start',
      stepAction: 'll_tools_offline_app_export_step',
      nonce: 'job-nonce',
      currentJob: null,
      strings: { requestFailed: 'Request failed.', paused: 'Export paused' }
    };
    window.offlineExportCalls = [];
    let stepCalls = 0;
    window.fetch = async (_url, options) => {
      const action = String(options.body.get('action') || '');
      window.offlineExportCalls.push(action);
      if (action === 'll_tools_offline_app_export_start') {
        return new Response(JSON.stringify({
          success: true,
          data: {
            token: 'manager-job-token',
            status: 'queued',
            phaseLabel: 'Discovering categories',
            statusText: 'Export queued.',
            progress: 2
          }
        }), { status: 200, headers: { 'Content-Type': 'application/json' } });
      }

      stepCalls += 1;
      const data = stepCalls === 1
        ? {
            token: 'manager-job-token',
            status: 'processing',
            phaseLabel: 'Preparing words and media manifest',
            statusText: '3 words checked.',
            progress: 40
          }
        : {
            token: 'manager-job-token',
            status: 'completed',
            phaseLabel: 'Offline app bundle ready',
            statusText: 'The bundle is ready.',
            progress: 100,
            downloadUrl: '/download/offline-job.zip'
          };
      return new Response(JSON.stringify({ success: true, data }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' }
      });
    };
  });
  await page.addScriptTag({ path: scriptPath });

  await page.getByRole('button', { name: 'Export Offline App' }).click();
  await expect(page.locator('[data-ll-wordset-offline-export-phase]')).toHaveText('Offline app bundle ready');
  await expect(page.locator('[data-ll-wordset-offline-export-progress]')).toHaveAttribute('value', '100');
  await expect(page.getByRole('progressbar', { name: 'Offline app bundle ready' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Download Offline App Bundle' })).toHaveAttribute('href', '/download/offline-job.zip');
  await expect(page.getByRole('button', { name: 'Export Offline App' })).toBeEnabled();
  expect(await page.evaluate(() => window.offlineExportCalls)).toEqual([
    'll_tools_offline_app_export_start',
    'll_tools_offline_app_export_step',
    'll_tools_offline_app_export_step'
  ]);
});

test('wordset manager export exposes retry after a resumable request failure', async ({ page }) => {
  await page.setContent(fixtureHtml());
  await page.evaluate(() => {
    window.llWordsetOfflineExportData = {
      ajaxUrl: '/wp-admin/admin-ajax.php',
      startAction: 'll_tools_offline_app_export_start',
      stepAction: 'll_tools_offline_app_export_step',
      nonce: 'job-nonce',
      currentJob: {
        token: 'resume-job-token',
        status: 'processing',
        phaseLabel: 'Copying bundle assets',
        statusText: '12 assets copied.',
        progress: 70
      },
      strings: { requestFailed: 'Resume from the last batch.', paused: 'Offline app export paused' }
    };
    window.offlineExportStepCalls = 0;
    window.fetch = async () => {
      window.offlineExportStepCalls += 1;
      if (window.offlineExportStepCalls === 1) {
        throw new Error('Temporary network failure.');
      }
      return new Response(JSON.stringify({
        success: true,
        data: {
          token: 'resume-job-token',
          status: 'completed',
          phaseLabel: 'Offline app bundle ready',
          statusText: 'The bundle is ready.',
          progress: 100,
          downloadUrl: '/download/resumed-job.zip'
        }
      }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    };
  });
  await page.addScriptTag({ path: scriptPath });

  await expect(page.locator('[data-ll-wordset-offline-export-phase]')).toHaveText('Offline app export paused');
  await expect(page.locator('[data-ll-wordset-offline-export-error]')).toHaveText('Resume from the last batch.');
  await expect(page.getByRole('button', { name: 'Resume export' })).toBeVisible();

  await page.getByRole('button', { name: 'Resume export' }).click();
  await expect(page.locator('[data-ll-wordset-offline-export-phase]')).toHaveText('Offline app bundle ready');
  await expect(page.getByRole('link', { name: 'Download Offline App Bundle' })).toHaveAttribute('href', '/download/resumed-job.zip');
  expect(await page.evaluate(() => window.offlineExportStepCalls)).toBe(2);
});

test('wordset manager export aborts a stalled continuation and resumes only after user action', async ({ page }) => {
  await page.setContent(fixtureHtml());
  await page.evaluate(() => {
    window.llWordsetOfflineExportData = {
      ajaxUrl: '/wp-admin/admin-ajax.php',
      startAction: 'll_tools_offline_app_export_start',
      stepAction: 'll_tools_offline_app_export_step',
      stepRequestTimeoutMs: 100,
      nonce: 'job-nonce',
      currentJob: {
        token: 'stalled-job-token',
        status: 'processing',
        phaseLabel: 'Copying bundle assets',
        statusText: '12 assets copied.',
        progress: 70
      },
      strings: {
        requestFailed: 'Resume from the last batch.',
        requestTimedOut: 'The request timed out. Please try again.',
        paused: 'Offline app export paused'
      }
    };
    window.offlineExportStepCalls = 0;
    window.offlineExportFirstRequestAborted = false;
    window.fetch = async (_url, options) => {
      window.offlineExportStepCalls += 1;
      if (window.offlineExportStepCalls === 1) {
        return new Promise((_resolve, reject) => {
          options.signal.addEventListener('abort', () => {
            window.offlineExportFirstRequestAborted = true;
            reject(new DOMException('Aborted', 'AbortError'));
          });
        });
      }
      return new Response(JSON.stringify({
        success: true,
        data: {
          token: 'stalled-job-token',
          status: 'completed',
          phaseLabel: 'Offline app bundle ready',
          statusText: 'The bundle is ready.',
          progress: 100,
          downloadUrl: '/download/stalled-job.zip'
        }
      }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    };
  });
  await page.addScriptTag({ path: scriptPath });

  await expect(page.locator('[data-ll-wordset-offline-export-phase]')).toHaveText('Offline app export paused');
  await expect(page.locator('[data-ll-wordset-offline-export-error]')).toHaveText('The request timed out. Please try again.');
  await expect(page.getByRole('button', { name: 'Export Offline App' })).toHaveAttribute('aria-busy', 'false');
  await expect(page.getByRole('button', { name: 'Resume export' })).toBeVisible();
  expect(await page.evaluate(() => window.offlineExportFirstRequestAborted)).toBe(true);
  expect(await page.evaluate(() => window.offlineExportStepCalls)).toBe(1);

  await page.getByRole('button', { name: 'Resume export' }).click();
  await expect(page.locator('[data-ll-wordset-offline-export-phase]')).toHaveText('Offline app bundle ready');
  await expect(page.getByRole('link', { name: 'Download Offline App Bundle' })).toHaveAttribute('href', '/download/stalled-job.zip');
  expect(await page.evaluate(() => window.offlineExportStepCalls)).toBe(2);
});

test('a stalled start resumes with the original form snapshot and ignores a late response', async ({ page }) => {
  await page.setContent(fixtureHtml());
  await page.evaluate(() => {
    window.llWordsetOfflineExportData = {
      ajaxUrl: '/ajax', startAction: 'start', stepAction: 'step', stepRequestTimeoutMs: 100,
      strings: { requestTimedOut: 'Timed out', paused: 'Paused' }
    };
    window.starts = [];
    window.fetch = async (_url, options) => {
      const form = options.body;
      if (form.get('action') === 'start') {
        window.starts.push([form.get('ll_offline_request_id'), form.get('ll_offline_wordset_id')]);
        if (window.starts.length === 1) {
          return { ok: true, json: () => new Promise((resolve) => { window.finishOldStart = resolve; }) };
        }
        return Response.json({ success: true, data: { token: 'original-job', status: 'queued' } });
      }
      return Response.json({ success: true, data: {
        status: 'completed', token: form.get('token'), progress: 100, downloadUrl: '/original.zip'
      } });
    };
  });
  await page.addScriptTag({ path: scriptPath });
  const submit = page.getByRole('button', { name: 'Export Offline App' });
  await submit.click();
  await expect(page.locator('[data-ll-wordset-offline-export-error]')).toHaveText('Timed out');
  await expect(submit).toBeDisabled();
  await submit.evaluate((button) => button.dispatchEvent(new CustomEvent('ll-export-availability', { detail: true })));
  await expect(submit).toBeDisabled();
  await page.locator('[name=ll_offline_wordset_id]').fill('999');
  await page.getByRole('button', { name: 'Resume export' }).click();
  const download = page.getByRole('link', { name: 'Download Offline App Bundle' });
  await expect(download).toHaveAttribute('href', '/original.zip');
  const starts = await page.evaluate(() => window.starts);
  expect(starts).toHaveLength(2);
  expect(starts[0][0]).toBeTruthy();
  expect(starts[0][1]).toBe('17');
  expect(starts[1]).toEqual(starts[0]);
  await page.evaluate(() => window.finishOldStart({ success: true, data: { token: 'late-job', status: 'failed' } }));
  await expect(download).toBeVisible();
  await expect(submit).toBeEnabled();
  await submit.evaluate((button) => button.dispatchEvent(new CustomEvent('ll-export-availability', { detail: false })));
  await expect(submit).toBeDisabled();
});

test('an expired export allows starting a fresh job', async ({ page }) => {
  await page.setContent(fixtureHtml());
  await page.evaluate(() => {
    window.llWordsetOfflineExportData = {
      ajaxUrl: '/ajax', startAction: 'start', stepAction: 'step',
      currentJob: { token: 'expired', status: 'processing' }
    };
    window.fetch = async () => Response.json({ success: false, data: {
      message: 'The export expired.', terminal: true
    } }, { status: 400 });
  });
  await page.addScriptTag({ path: scriptPath });
  await expect(page.locator('[data-ll-wordset-offline-export-error]')).toHaveText('The export expired.');
  await expect(page.getByRole('button', { name: 'Resume export' })).toBeHidden();
  await expect(page.getByRole('button', { name: 'Export Offline App' })).toBeEnabled();
});
