function isActionKey(key) {
  const normalizedKey = key.trimStart();
  return normalizedKey === 'action'
    || normalizedKey.startsWith('action[')
    || normalizedKey.startsWith('action\0');
}

function parseRequestDetails(request) {
  const url = request.url();
  const method = request.method().toUpperCase();
  const parsedUrl = new URL(url);
  const contentType = (request.headers()['content-type'] || '').split(';', 1)[0].trim().toLowerCase();
  let adminAjaxAction = '';
  if (method === 'POST' && contentType === 'application/x-www-form-urlencoded') {
    const params = new URLSearchParams(request.postData() || '');
    const actionKeys = Array.from(params.keys()).filter(isActionKey);
    // PHP and URLSearchParams resolve repeated or array-valued actions differently.
    if (actionKeys.length === 1 && actionKeys[0] === 'action' && !Array.from(parsedUrl.searchParams.keys()).some(isActionKey)) {
      adminAjaxAction = String(params.get('action') || '').trim();
    }
  }
  return {
    method,
    url,
    pathname: parsedUrl.pathname,
    adminAjaxAction
  };
}

function getAllowedAdminAjaxActions(networkConfig) {
  const allowed = new Set([
    'll_get_words_by_category',
    'll_get_flashcard_payload_page',
    'll_tools_wordset_page_lazy_cards',
    'll_tools_wordset_page_category_search',
    'll_tools_wordset_buttons_status',
    'll_tools_get_vocab_lesson_grid'
  ]);
  if (Array.isArray(networkConfig.allowedAdminAjaxActions)) {
    networkConfig.allowedAdminAjaxActions.filter(Boolean).forEach((action) => allowed.add(String(action)));
  }
  return allowed;
}

function getAllowedSameOriginNonGetPaths(networkConfig) {
  const allowed = new Set();
  if (Array.isArray(networkConfig.allowedSameOriginNonGetPaths)) {
    for (const rawPath of networkConfig.allowedSameOriginNonGetPaths.filter(Boolean)) {
      const pathname = String(rawPath).trim().split('?')[0];
      if (pathname.startsWith('/')) {
        allowed.add(pathname);
      }
    }
  }
  return allowed;
}

function isAllowedSameOriginNonGetRequest(details, networkConfig) {
  return getAllowedSameOriginNonGetPaths(networkConfig).has(details.pathname)
    || (details.method === 'POST'
      && (details.pathname === '/cdn-cgi/rum'
        || (/\/wp-admin\/admin-ajax\.php$/i.test(details.pathname)
          && getAllowedAdminAjaxActions(networkConfig).has(details.adminAjaxAction))));
}

async function installSameOriginNonGetGuard(context, origin, networkConfig, { onBlocked, onTransportFailure }) {
  await context.route((url) => url.origin === origin, async (route) => {
    const request = route.request();
    if (request.method() === 'GET') {
      return route.continue();
    }

    const details = parseRequestDetails(request);
    if (!isAllowedSameOriginNonGetRequest(details, networkConfig)) {
      await onBlocked({ ...details, reason: 'not-allowlisted' });
      return route.abort('blockedbyclient');
    }

    // Playwright only routes the first request in a redirect chain. Forward this
    // request once and inspect its response before allowing a browser redirect.
    let response;
    try {
      response = await route.fetch({ maxRedirects: 0, maxRetries: 0 });
    } catch (error) {
      await onTransportFailure({ ...details, error: String(error.message).split(/\r?\n/, 1)[0] });
      return route.abort('failed');
    }

    const status = response.status();
    const location = response.headers().location;
    const preservesMethod = status === 307 || status === 308
      || ((status === 301 || status === 302) && details.method !== 'POST')
      || (status === 303 && details.method === 'HEAD');
    if (location && preservesMethod) {
      await onBlocked({ ...details, reason: 'method-preserving-redirect', status, location });
      return route.abort('blockedbyclient');
    }

    return route.fulfill({ response });
  });
}

function isExpectedCloudflareRumAbort(details, errorText) {
  return !!details
    && details.method === 'POST'
    && details.pathname === '/cdn-cgi/rum'
    && errorText === 'net::ERR_ABORTED';
}

function isExpectedPopupMediaCleanupAbort(details, errorText, expectedUrls) {
  return !!details
    && details.method === 'GET'
    && errorText === 'net::ERR_ABORTED'
    && expectedUrls instanceof Set
    && expectedUrls.has(details.url);
}

function isExpectedCategorySearchWarmingResponse(details, status) {
  return !!details
    && details.method === 'POST'
    && /\/wp-admin\/admin-ajax\.php$/i.test(details.pathname || '')
    && details.adminAjaxAction === 'll_tools_wordset_page_category_search'
    && Number(status) === 503;
}

function isPotentialCategorySearchWarmingConsoleError(messageText, locationUrl, siteOrigin) {
  if (!/failed to load resource.*(?:status (?:code )?of )?503/i.test(String(messageText || ''))) {
    return false;
  }
  if (!locationUrl) {
    return true;
  }

  try {
    const location = new URL(locationUrl);
    return location.origin === siteOrigin
      && /\/wp-admin\/admin-ajax\.php$/i.test(location.pathname);
  } catch (_) {
    return false;
  }
}

function isExpectedFlashcardPayloadWarmingResponse(details, status, payload) {
  const data = payload && typeof payload === 'object' ? payload.data : null;
  return !!details
    && details.method === 'POST'
    && /\/wp-admin\/admin-ajax\.php$/i.test(details.pathname || '')
    && details.adminAjaxAction === 'll_get_flashcard_payload_page'
    && Number(status) === 429
    && !!payload
    && payload.success === false
    && !!data
    && data.code === 'cache_warming';
}

function isPotentialFlashcardWarmingConsoleError(messageText, locationUrl, siteOrigin) {
  if (!/failed to load resource.*(?:status (?:code )?of )?429/i.test(String(messageText || ''))) {
    return false;
  }
  if (!locationUrl) {
    return true;
  }

  try {
    const location = new URL(locationUrl);
    return location.origin === siteOrigin
      && /\/wp-admin\/admin-ajax\.php$/i.test(location.pathname);
  } catch (_) {
    return false;
  }
}

module.exports = {
  parseRequestDetails,
  isAllowedSameOriginNonGetRequest,
  installSameOriginNonGetGuard,
  isExpectedCloudflareRumAbort,
  isExpectedPopupMediaCleanupAbort,
  isExpectedCategorySearchWarmingResponse,
  isPotentialCategorySearchWarmingConsoleError,
  isExpectedFlashcardPayloadWarmingResponse,
  isPotentialFlashcardWarmingConsoleError
};
