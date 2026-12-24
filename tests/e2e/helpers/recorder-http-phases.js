// Opt-in diagnostic only: preserve parsed values and observe DOM application,
// rather than adding telemetry or changing the production recorder runtime.
function installRecorderHttpPhaseProbe() {
  const originalParse = JSON.parse;
  const records = [];
  const rootSelector = '[data-ll-recorder-queue-summary-root]';
  const now = () => performance.now();
  const epoch = (value) => performance.timeOrigin + value;
  const findCard = (root, slug) => root.querySelector(
    `[data-recorder-queue-category="${CSS.escape(slug)}"]`
  );
  const observeApplied = () => {
    const root = document.querySelector(rootSelector);
    if (!root) return;
    for (const record of records) {
      if (record.domObservedAtMs !== null || !record.expectsDomChange) continue;
      const cardsReady = record.cardSlugs.every((slug) => {
        const card = findCard(root, slug);
        return card && !card.hasAttribute('data-ll-recorder-queue-summary-placeholder');
      });
      const resolvedReady = record.resolvedSlugs.every((slug) => {
        const card = findCard(root, slug);
        return !card || !card.hasAttribute('data-ll-recorder-queue-summary-placeholder');
      });
      if (!cardsReady || !resolvedReady) continue;
      record.domObservedAtMs = now();
      requestAnimationFrame(() => { record.frameOpportunityAtMs = now(); });
    }
  };
  const observer = new MutationObserver(observeApplied);
  observer.observe(document, { subtree: true, childList: true, attributes: true });
  JSON.parse = function (...args) {
    const started = now();
    const value = Reflect.apply(originalParse, this, args);
    const ended = now();
    const data = value && value.success === true && value.data;
    if (records.length < 128 && data && typeof data.generation === 'string'
      && typeof data.catalogComplete === 'boolean' && Array.isArray(data.cards)
      && Array.isArray(data.resolvedSlugs) && Array.isArray(data.pendingSlugs)) {
      const cardSlugs = data.cards.map((card) => String(card && card.slug || '')).filter(Boolean);
      const resolvedSlugs = data.resolvedSlugs.map(String).filter(Boolean);
      records.push({
        decodeStartedAtMs: started,
        decodeEndedAtMs: ended,
        domObservedAtMs: null,
        frameOpportunityAtMs: null,
        expectsDomChange: cardSlugs.length + resolvedSlugs.length > 0,
        cardSlugs,
        resolvedSlugs,
        pendingCount: data.pendingSlugs.length
      });
      queueMicrotask(observeApplied);
    }
    return value;
  };
  window.__llRecorderHttpPhaseProbe = {
    snapshot() {
      return records.map((record) => ({
        decodeStartedAtEpochMs: epoch(record.decodeStartedAtMs),
        decodeDurationMs: record.decodeEndedAtMs - record.decodeStartedAtMs,
        decodeToDomObservedMs: record.domObservedAtMs === null
          ? null : record.domObservedAtMs - record.decodeEndedAtMs,
        domToFrameOpportunityMs: record.frameOpportunityAtMs === null
          ? null : record.frameOpportunityAtMs - record.domObservedAtMs,
        cardCount: record.cardSlugs.length,
        resolvedCount: record.resolvedSlugs.length,
        pendingCount: record.pendingCount
      }));
    },
    restore() {
      JSON.parse = originalParse;
      observer.disconnect();
    }
  };
}

function combineRecorderHttpPhases(requestTimings, clientPhases) {
  const requests = requestTimings.filter((request) => Number.isFinite(request.networkStartedAtEpochMs)
    && request.networkStartedAtEpochMs >= 0);
  return clientPhases.map((phase) => {
    const preceding = requests.filter((request) => request.networkStartedAtEpochMs <= phase.decodeStartedAtEpochMs)
      .sort((left, right) => right.networkStartedAtEpochMs - left.networkStartedAtEpochMs)[0];
    const completed = preceding && !preceding.inFlight && !preceding.failed
      && Number.isFinite(preceding.responseEndMs)
      && preceding.networkStartedAtEpochMs + preceding.responseEndMs <= phase.decodeStartedAtEpochMs + 1;
    return {
      ...phase,
      responseEndToDecodeStartMs: completed ? Math.max(0, phase.decodeStartedAtEpochMs
        - preceding.networkStartedAtEpochMs - preceding.responseEndMs) : null
    };
  });
}

module.exports = { installRecorderHttpPhaseProbe, combineRecorderHttpPhases };
