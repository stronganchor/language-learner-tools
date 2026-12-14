const { test, expect } = require('@playwright/test');
const fs = require('fs');
const http = require('node:http');
const path = require('path');
const {
  installSameOriginNonGetGuard,
  isExpectedCloudflareRumAbort,
  isExpectedPopupMediaCleanupAbort,
  isExpectedCategorySearchWarmingResponse,
  isPotentialCategorySearchWarmingConsoleError,
  isExpectedFlashcardPayloadWarmingResponse,
  isPotentialFlashcardWarmingConsoleError
} = require('../live-smoke/network-policy');

const repoRoot = path.resolve(__dirname, '..', '..', '..');

test('live smoke sends allowlisted reads and blocks guest writes before the origin receives them', async ({ page }) => {
  const received = [];
  const server = http.createServer(async (request, response) => {
    if (request.method === 'GET') {
      response.writeHead(200, { 'content-type': 'text/html' });
      response.end('<title>Live smoke transport fixture</title>');
      return;
    }

    let body = '';
    for await (const chunk of request) {
      body += chunk;
    }
    received.push({ method: request.method, path: request.url, action: new URLSearchParams(body).get('action') });

    if (request.url === '/redirect-read') {
      response.writeHead(307, { location: '/redirect-target' });
      response.end();
    } else if (request.url === '/broken-read') {
      request.socket.destroy();
    } else {
      response.writeHead(200, { 'content-type': 'application/json' });
      response.end('{"success":true}');
    }
  });

  await new Promise((resolve, reject) => {
    server.once('error', reject);
    server.listen(0, '127.0.0.1', resolve);
  });
  try {
    const origin = `http://127.0.0.1:${server.address().port}`;
    const blocked = [];
    const transportFailures = [];
    await installSameOriginNonGetGuard(page.context(), origin, {
      allowedSameOriginNonGetPaths: ['/redirect-read', '/broken-read']
    }, {
      onBlocked: (details) => blocked.push(details),
      onTransportFailure: (details) => transportFailures.push(details)
    });
    await page.goto(origin);

    const results = await page.evaluate(async () => {
      async function send(url, body, method = 'POST') {
        try {
          const response = await fetch(url, { method, body });
          return response.status;
        } catch (_) {
          return 'blocked';
        }
      }
      const ajax = '/wp-admin/admin-ajax.php';
      const readAction = 'll_get_flashcard_payload_page';
      const writeAction = 'll_tools_record_guest_activity';
      return [
        await send(ajax, new URLSearchParams({ action: readAction })),
        await send(ajax, new URLSearchParams({ action: writeAction })),
        await send(ajax, new URLSearchParams([['action', readAction], ['action', writeAction]])),
        await send(ajax, new URLSearchParams([['action', readAction], [' action', writeAction]])),
        await send(`${ajax}?action=${writeAction}`, new URLSearchParams({ action: readAction })),
        await send(ajax, `action=${readAction}`),
        await send('/cdn-cgi/rum', '{}'),
        await send('/cdn-cgi/rum', '{}', 'PUT'),
        await send('/redirect-read', new URLSearchParams({ action: 'public_read' })),
        await send('/broken-read', new URLSearchParams({ action: 'public_read' }))
      ];
    });

    expect(results).toEqual([200, 'blocked', 'blocked', 'blocked', 'blocked', 'blocked', 200, 'blocked', 'blocked', 'blocked']);
    expect(received).toEqual([
      { method: 'POST', path: '/wp-admin/admin-ajax.php', action: 'll_get_flashcard_payload_page' },
      { method: 'POST', path: '/cdn-cgi/rum', action: null },
      { method: 'POST', path: '/redirect-read', action: 'public_read' },
      { method: 'POST', path: '/broken-read', action: 'public_read' }
    ]);
    expect(blocked[0]).toEqual({
      method: 'POST',
      url: `${origin}/wp-admin/admin-ajax.php`,
      pathname: '/wp-admin/admin-ajax.php',
      adminAjaxAction: 'll_tools_record_guest_activity',
      reason: 'not-allowlisted'
    });
    expect(blocked.slice(1, 6)).toEqual([
      expect.objectContaining({ pathname: '/wp-admin/admin-ajax.php', adminAjaxAction: '', reason: 'not-allowlisted' }),
      expect.objectContaining({ pathname: '/wp-admin/admin-ajax.php', adminAjaxAction: '', reason: 'not-allowlisted' }),
      expect.objectContaining({ pathname: '/wp-admin/admin-ajax.php', adminAjaxAction: '', reason: 'not-allowlisted' }),
      expect.objectContaining({ pathname: '/wp-admin/admin-ajax.php', adminAjaxAction: '', reason: 'not-allowlisted' }),
      expect.objectContaining({ pathname: '/cdn-cgi/rum', method: 'PUT', reason: 'not-allowlisted' })
    ]);
    expect(blocked[6]).toEqual({
      method: 'POST',
      url: `${origin}/redirect-read`,
      pathname: '/redirect-read',
      adminAjaxAction: 'public_read',
      reason: 'method-preserving-redirect',
      status: 307,
      location: '/redirect-target'
    });
    expect(blocked).toHaveLength(7);
    expect(transportFailures).toEqual([
      expect.objectContaining({ pathname: '/broken-read', error: expect.stringMatching(/socket hang up|ECONNRESET/i) })
    ]);
  } finally {
    await new Promise((resolve) => {
      server.close(resolve);
      server.closeAllConnections();
    });
  }
});

test('live smoke blocks service workers and audits intercepted attempts before passing', async () => {
  const config = fs.readFileSync(path.join(repoRoot, 'tests/e2e/live-smoke.config.js'), 'utf8');
  const source = fs.readFileSync(path.join(repoRoot, 'tests/e2e/live-smoke/live-sites.spec.js'), 'utf8');
  const guardStart = source.indexOf('await installSameOriginNonGetGuard(');
  expect(config).toContain("serviceWorkers: 'block'");
  expect(guardStart).toBeGreaterThanOrEqual(0);
  expect(guardStart).toBeLessThan(source.indexOf('await page.goto('));
  expect(source).toContain("await attachJson(testInfo, 'blocked-non-get', details)");
  expect(source).toContain("expect(summary.blockedSameOriginNonGetRequests, 'Blocked same-origin non-GET request attempts.').toEqual([])");
});

test('live smoke ignores only aborted Cloudflare RUM beacons', async () => {
  expect(isExpectedCloudflareRumAbort(
    { method: 'POST', pathname: '/cdn-cgi/rum' },
    'net::ERR_ABORTED'
  )).toBe(true);

  const rejectedCases = [
    [{ method: 'GET', pathname: '/cdn-cgi/rum' }, 'net::ERR_ABORTED'],
    [{ method: 'PUT', pathname: '/cdn-cgi/rum' }, 'net::ERR_ABORTED'],
    [{ method: 'POST', pathname: '/cdn-cgi/rum/' }, 'net::ERR_ABORTED'],
    [{ method: 'POST', pathname: '/wp-admin/admin-ajax.php' }, 'net::ERR_ABORTED'],
    [{ method: 'POST', pathname: '/cdn-cgi/rum' }, 'net::ERR_FAILED'],
    [{ method: 'POST', pathname: '/cdn-cgi/rum' }, 'net::ERR_CONNECTION_RESET'],
    [null, 'net::ERR_ABORTED'],
    [{ method: 'POST', pathname: '/cdn-cgi/rum' }, '']
  ];

  for (const [details, errorText] of rejectedCases) {
    expect(isExpectedCloudflareRumAbort(details, errorText)).toBe(false);
  }
});

test('live smoke ignores only exact popup media requests aborted during cleanup', async () => {
  const mediaUrl = 'https://example.test/wp-content/uploads/prompt.wav';
  const expectedUrls = new Set([mediaUrl]);
  expect(isExpectedPopupMediaCleanupAbort(
    { method: 'GET', url: mediaUrl },
    'net::ERR_ABORTED',
    expectedUrls
  )).toBe(true);

  const rejectedCases = [
    [{ method: 'POST', url: mediaUrl }, 'net::ERR_ABORTED', expectedUrls],
    [{ method: 'GET', url: mediaUrl }, 'net::ERR_FAILED', expectedUrls],
    [{ method: 'GET', url: mediaUrl + '?retry=1' }, 'net::ERR_ABORTED', expectedUrls],
    [{ method: 'GET', url: mediaUrl }, 'net::ERR_ABORTED', new Set()],
    [{ method: 'GET', url: mediaUrl }, 'net::ERR_ABORTED', [mediaUrl]],
    [null, 'net::ERR_ABORTED', expectedUrls]
  ];

  for (const [details, errorText, urls] of rejectedCases) {
    expect(isExpectedPopupMediaCleanupAbort(details, errorText, urls)).toBe(false);
  }
});

test('live smoke keeps unexpected same-origin request failures fatal', async () => {
  const source = fs.readFileSync(
    path.join(repoRoot, 'tests', 'e2e', 'live-smoke', 'live-sites.spec.js'),
    'utf8'
  );
  const requestFailureStart = source.indexOf("page.on('requestfailed'");
  const requestFailureEnd = source.indexOf("page.on('response'", requestFailureStart);

  expect(requestFailureStart).toBeGreaterThanOrEqual(0);
  expect(requestFailureEnd).toBeGreaterThan(requestFailureStart);

  const requestFailureBlock = source.slice(requestFailureStart, requestFailureEnd);
  expect(requestFailureBlock).toContain('isExpectedCloudflareRumAbort(requestDetails, errorText)');
  expect(requestFailureBlock).toContain(
    'isExpectedPopupMediaCleanupAbort(requestDetails, errorText, popupMediaCleanupAbortUrls)'
  );
  expect(requestFailureBlock).toContain('summary.expectedSameOriginRequestAborts.push(failureDetails)');
  expect(requestFailureBlock).toContain('summary.sameOriginRequestFailures.push(failureDetails)');
  expect(source).toContain("popup.locator('audio[src], video[src]')");
  expect(source).toContain("typeof lifecycle.beforeClose === 'function'");
  expect(source).toContain('popupMediaCleanupAbortUrls.add(normalizedUrl.href)');
  expect(source).toContain("expect(summary.sameOriginRequestFailures, 'Same-origin requests failed.').toEqual([])");
});

test('live smoke recognizes only the exact retryable category-search preparation response', async () => {
  const expectedDetails = {
    method: 'POST',
    pathname: '/wp-admin/admin-ajax.php',
    adminAjaxAction: 'll_tools_wordset_page_category_search'
  };
  expect(isExpectedCategorySearchWarmingResponse(expectedDetails, 503)).toBe(true);

  const rejected = [
    [{ ...expectedDetails, method: 'GET' }, 503],
    [{ ...expectedDetails, pathname: '/wp-admin/admin-ajax.php/other' }, 503],
    [{ ...expectedDetails, adminAjaxAction: 'll_tools_wordset_page_lazy_cards' }, 503],
    [expectedDetails, 500],
    [expectedDetails, 200],
    [null, 503]
  ];
  for (const [details, status] of rejected) {
    expect(isExpectedCategorySearchWarmingResponse(details, status)).toBe(false);
  }
});

test('live smoke limits warming console classification to 503 resource errors from category-search AJAX', async () => {
  const message = 'Failed to load resource: the server responded with a status of 503 ()';
  expect(isPotentialCategorySearchWarmingConsoleError(
    message,
    'https://example.test/wp-admin/admin-ajax.php',
    'https://example.test'
  )).toBe(true);
  expect(isPotentialCategorySearchWarmingConsoleError(message, '', 'https://example.test')).toBe(true);
  expect(isPotentialCategorySearchWarmingConsoleError(
    message,
    'https://example.test/wp-content/plugin.js',
    'https://example.test'
  )).toBe(false);
  expect(isPotentialCategorySearchWarmingConsoleError(
    message,
    'https://other.test/wp-admin/admin-ajax.php',
    'https://example.test'
  )).toBe(false);
  expect(isPotentialCategorySearchWarmingConsoleError(
    'Failed to load resource: the server responded with a status of 500 ()',
    '',
    'https://example.test'
  )).toBe(false);
});

test('live smoke recognizes only exact flashcard cache-warming 429 responses', async () => {
  const details = {
    method: 'POST',
    pathname: '/wp-admin/admin-ajax.php',
    adminAjaxAction: 'll_get_flashcard_payload_page'
  };
  const payload = {
    success: false,
    data: { code: 'cache_warming' }
  };
  expect(isExpectedFlashcardPayloadWarmingResponse(details, 429, payload)).toBe(true);

  const rejected = [
    [{ ...details, method: 'GET' }, 429, payload],
    [{ ...details, adminAjaxAction: 'll_tools_wordset_page_lazy_cards' }, 429, payload],
    [details, 503, payload],
    [details, 429, { success: false, data: { code: 'rate_limited' } }],
    [details, 429, { success: true, data: { code: 'cache_warming' } }],
    [details, 429, null]
  ];
  for (const [candidateDetails, status, candidatePayload] of rejected) {
    expect(isExpectedFlashcardPayloadWarmingResponse(
      candidateDetails,
      status,
      candidatePayload
    )).toBe(false);
  }
});

test('live smoke limits flashcard warming console classification to 429 AJAX resource errors', async () => {
  const message = 'Failed to load resource: the server responded with a status of 429 ()';
  expect(isPotentialFlashcardWarmingConsoleError(
    message,
    'https://example.test/wp-admin/admin-ajax.php',
    'https://example.test'
  )).toBe(true);
  expect(isPotentialFlashcardWarmingConsoleError(message, '', 'https://example.test')).toBe(true);
  expect(isPotentialFlashcardWarmingConsoleError(
    message,
    'https://example.test/wp-content/plugin.js',
    'https://example.test'
  )).toBe(false);
  expect(isPotentialFlashcardWarmingConsoleError(
    message,
    'https://other.test/wp-admin/admin-ajax.php',
    'https://example.test'
  )).toBe(false);
  expect(isPotentialFlashcardWarmingConsoleError(
    'Failed to load resource: the server responded with a status of 403 ()',
    '',
    'https://example.test'
  )).toBe(false);
});

test('live smoke requires flashcard warming recovery and a successful popup exercise', async () => {
  const source = fs.readFileSync(
    path.join(repoRoot, 'tests', 'e2e', 'live-smoke', 'live-sites.spec.js'),
    'utf8'
  );
  expect(source).toContain('await Promise.all(pendingResponseAudits)');
  expect(source).toContain('summary.flashcardWarmingResponses.length > 0');
  expect(source).toContain('&& flashcardPayloadRecovered');
  expect(source).toContain('&& summary.popupExercise');
  expect(source).toContain('&& onlyExpectedFlashcardWarmingRateLimits');
  expect(source).toContain('summary.sameOriginRateLimitResponses.length === summary.flashcardWarmingResponses.length');
  expect(source).toContain('potentialFlashcardWarmingConsoleErrors.slice()');
});

test('live smoke waits for bounded wordset-button readiness before selecting navigation', async () => {
  const source = fs.readFileSync(
    path.join(repoRoot, 'tests', 'e2e', 'live-smoke', 'ui-readiness.js'),
    'utf8'
  );
  const functionStart = source.indexOf('async function navigateViaMostLessonsWordsetButton');
  const functionEnd = source.indexOf('module.exports', functionStart);

  expect(functionStart).toBeGreaterThanOrEqual(0);
  expect(functionEnd).toBeGreaterThan(functionStart);

  const navigationBlock = source.slice(functionStart, functionEnd);
  const readinessWait = navigationBlock.indexOf('await expect.poll(');
  const targetClick = navigationBlock.indexOf('target.click(');
  expect(readinessWait).toBeGreaterThanOrEqual(0);
  expect(navigationBlock).toContain('candidate.lessonCount !== null');
  expect(navigationBlock).toContain('timeout: navigationTimeoutMs');
  expect(targetClick).toBeGreaterThan(readinessWait);
});
