# Cache Follow-Ups

## Current Direction

- Keep LL Tools dynamic public surfaces out of generic WordPress page caches with `DONOTCACHEPAGE`.
- Let LL Tools' own static caches handle known-safe anonymous pages where the plugin can refresh nonces and purge after content changes.
- Keep browser/downstream cache lifetimes shorter than LL Tools' internal file-cache lifetimes unless a surface is proven safe for longer public caching.

## Generated HTML storage

Both HTML caches use private storage outside the web root. See
[the rollout checks](PRIVATE_HTML_CACHE_ROLLOUT.md) for path validation,
legacy uploads retirement and verification. The primary setting is
`LL_TOOLS_STATIC_CACHE_PRIVATE_DIR`. Where it is absent, the existing
`LL_TOOLS_STATIC_CACHE_BASE_DIR` setting and `ll_tools_static_cache_base_dir`
filter select a base subject to the same checks. The installation and site
share a private namespace across requests, CLI and cron. Use the same
configuration for all workers. An unavailable base disables disk caching.
Existing Apache deny rules are preserved.

Before switching, deny direct HTTP reads of both current and retired folders
at the origin and CDN, purge any cached copies, and retire the old generated
files after active requests finish. Changing the base does not move or delete
old files. Verify a known generated file fails with 403 or 404 through both
paths and that the canonical public page and discovery URLs still work.

## Implemented Now

- Dictionary HTML, browser data, AJAX payloads and crawler exports share one durable generation.
  In-flight payloads keep the generation observed before source reads. The
  numeric compatibility counter advances atomically, and persistent cache reads
  and writes stop while the generation is unavailable or quarantined.
- Dictionary schema 5 retires earlier generated HTML through the existing
  maintenance job. Only canonical browse, visible entry details and populated
  alphabet pages can publish files. Filter combinations render dynamically.
  The default cold browse budgets are 60 requests per client and 240 per site
  per search window, adjustable with `ll_tools_dictionary_html_browse_peer_limit`
  and `ll_tools_dictionary_html_browse_site_limit`. A duplicate cold miss waits
  briefly for the owner, then receives a retryable 503. Admission refusal
  returns 429. Completed hits and valid stale responses are free.
- Dictionary cache invalidation and final rename use an exclusive
  publication lock. Cache reads and per-key SQL lease acquisition share the
  same lock in shared mode, so they can proceed concurrently. Reads and final
  rename retry briefly when a lock conflicts, and publication still checks the
  exact generation and lease. Direct cache URLs in uploads require host-level
  denial or a move outside the web root.
- Dictionary static-cache files now default to a 7-day internal TTL because dictionary content changes relatively rarely and existing dictionary edit paths purge the cache.
- Dictionary static-cache hits send a 5-minute browser/downstream `Cache-Control` max-age by default, so browsers and intermediary caches stay much shorter-lived than the 7-day internal file cache.
- Static-cache purge helpers can optionally purge Cloudflare edge HTML when `LL_TOOLS_CLOUDFLARE_ZONE_ID` and `LL_TOOLS_CLOUDFLARE_API_TOKEN` are configured, or when equivalent filters provide those values. The default edge purge discovers the configured public dictionary page and purges that exact URL; sites can add more URLs with `ll_tools_cloudflare_static_cache_purge_urls`.
- Locale-switch choices are nonce-protected POST forms, so cacheable public HTML no longer advertises one dynamic locale URL per language to crawlers. Legacy signed GET URLs remain compatible, while unsigned or expired GET/HEAD/POST requests redirect to the clean URL without saving a locale.
- Dictionary canonicalization now strips `ll_wordset_back` along with auth/nonce/tracking noise, and the redirect pass runs on dictionary front pages even when those front pages are intentionally excluded from static HTML caching. This keeps crawler-discovered dictionary detail URLs from multiplying through internal wordset return-state parameters.
- Dictionary and public static-cache files now use a short per-key rebuild lock when an anonymous request finds an expired file. The rebuild owner refreshes the file while concurrent anonymous requests can receive the stale copy with `no-cache, must-revalidate`, protecting the origin without extending stale browser or edge caching.
- The anonymous dictionary toolbar bootstrap AJAX cache now uses a short per-key build lock on cold misses. The build owner renders and caches the toolbar; concurrent anonymous misses receive a retryable `cache_warming` response so the browser keeps the existing loading shell instead of triggering duplicate filter-index work.
- Anonymous dictionary live-search and flashcard category AJAX misses now reserve atomic weighted per-client budgets and exact-owner concurrency leases. A single exact query/category cache-key owner builds while duplicate callers wait briefly for the cache or receive a retryable warming response; cache hits bypass admission. Candidate-ID payloads are bounded before traversal. The remaining admitted no-candidate flashcard cold build is deliberately tracked as a durable payload-materialization project rather than hidden behind a result cap.
- Wordset category word/translation search now reads a complete published generation from a durable materialized table. Bounded keyset/relationship/write batches, generation-scoped rows, expiring exact-owner leases, dependency-signature compare-and-swap publication, and bounded old-generation cleanup keep stale workers from exposing partial or superseded indexes. The browser retains loading and explicit Retry states while the materializer advances.
- Dictionary query-result transients store ordered entry IDs plus pagination/filter metadata instead of duplicating each entry's full display payload. Reads hydrate through the canonical per-entry cache, batch-prime object/database-transient values for the bounded result page, and continue accepting legacy full query payloads until they expire naturally.
- Both values remain configurable through constants and filters:
  - `LL_TOOLS_DICTIONARY_STATIC_CACHE_TTL`
  - `ll_tools_dictionary_static_cache_ttl`
  - `LL_TOOLS_DICTIONARY_STATIC_CACHE_BROWSER_MAX_AGE`
  - `ll_tools_dictionary_static_cache_browser_max_age`
  - `LL_TOOLS_CLOUDFLARE_ZONE_ID`
  - `LL_TOOLS_CLOUDFLARE_API_TOKEN`
  - `ll_tools_cloudflare_static_cache_zone_id`
  - `ll_tools_cloudflare_static_cache_api_token`
  - `ll_tools_cloudflare_static_cache_purge_urls`

- Anonymous free-text dictionary renders share an atomic per-client and site
  budget and skip static HTML files, including searches on the front page.
  The browser and CDN receive no-store headers. Canonical landing, letter, and
  detail pages retain their cache paths. A cold same-key dictionary request
  waits briefly for the existing builder before returning a retryable 503.
  Public wordset auth and category-search recovery loads use the ordinary
  public cold-render budget and retain their private no-store behavior.
- Public static HTML uses hash-sharded storage and bounded background cleanup
  with durable inventory and publication journals. The soft targets are
  256 MiB and 10,000 entries, with seven-day obsolete retention and one-hour
  abandoned-temp retention. Cleanup preserves usable current-generation
  fallback, fences publication, and backs off individual failed rows while
  continuing the inventory sweep.

- Dictionary HTML files are scoped to the current generation and each render
  holds an exact rebuild lease. Invalidation advances the generation before
  deleting files. It also advances the generation for later edits in a bulk
  request even when the directory scan has already run. A failed database
  rotation quarantines dictionary HTML until a successful retry. Private
  dictionary storage can serve the current generation while legacy uploads
  retirement awaits a separate maintenance retry.

## Future Work

- Review server rules for legacy uploads URLs that still need retirement and
  plan resumable explicit public-cache purges.
Public static HTML now has bounded background disk cleanup with durable
inventory and publication journals. Defaults are a soft 256 MiB/10,000-entry
target, seven-day obsolete retention and one-hour abandoned-temp retention.
Current-generation usable stale fallback and uncertain files remain protected;
the target never authorizes deleting current content. New writes use hash
shards, while legacy root files move in bounded maintenance batches. See
`PublicStaticCacheLifecycleTest` and `CODEBASE_ARCHITECTURE.md` for the exact
publication/lease and I/O-budget contracts.

Remaining lifecycle work: migrate explicit security purge to a resumable
quarantine protocol before claiming bounded purge latency; design bounded
storage cleanup for the separate dictionary cache; expose inventory totals,
protected over-budget content and blocked foreign legacy prefixes in diagnostics.
The October 23 Local measurement contained no HTML payloads and about 202 GiB
free disk space. Production limits should be tuned from production measurements
when deployment/operations work is requested.

Individual public-cache cleanup failures now persist per-inventory-row backoff
and advance the keyset cursor past unrelated entries. Malformed temporary names
remain protected without blocking other keys. Retry/checkpoint persistence must
succeed before making progress; this does not weaken publication recovery,
generation/quarantine checks or the synchronous security-purge contract.

- Add bounded prewarming after explicit cache purges or dictionary content changes. Start with canonical dictionary landing and letter pages, not arbitrary search/result combinations.
- Add LL-owned static caching for public blog/article pages that contain LL shortcodes. These pages are intentionally excluded from generic page caches today, but a plugin-owned cache could safely refresh LL nonce placeholders while avoiding full PHP renders for mostly static article content.
- Add an admin cache diagnostic panel that shows current LL cache status, page-cache bypass reason, cache directory size, and last purge/prewarm time.
- Re-audit public language-switcher markup after cache/template changes to ensure nonce-bearing GET links are not reintroduced and cached forms still receive refreshed nonce placeholders.
- Re-run a small live sitemap/header audit after major cache or template changes to confirm expected pages are cached and LL-specific pages remain excluded.

## Cloudflare Edge Cache Follow-Ups

Operational note from the June 11, 2026 Zazacaogren Cloudflare migration:

- The initial safe Cloudflare rule should stay narrow: anonymous `GET`/`HEAD`, host `zazacaogren.com`, path `/sozluk/`, empty query string, and no cookies. A 1-hour Edge TTL with a 30-minute Browser TTL was enough to produce `CF-Cache-Status: HIT` while keeping stale browser HTML bounded.
- Do not broadly edge-cache LL Tools HTML while public dictionary pages can vary by `Accept-Language`. Free Cloudflare cache rules use a URL-oriented cache key unless a custom cache-key feature is available, so a Turkish-language visitor can receive a cached default-language `/sozluk/` response if the cache key does not account for language.
- For the current Zazacaogren rule, continue serving negotiated Turkish/non-default dictionary UI, but bypass edge HTML caching for those variants. The Cloudflare expression can keep caching the deterministic default-locale anonymous URL while excluding Turkish browser preferences:
  `http.host eq "zazacaogren.com" and http.request.method in {"GET" "HEAD"} and http.request.uri.path eq "/sozluk/" and http.request.uri.query eq "" and http.cookie eq "" and not any(lower(http.request.headers["accept-language"][*])[*] contains "tr")`
- Implement a deterministic locale strategy for cacheable public dictionary pages. Either make the locale explicit in the URL/path or serve a canonical anonymous dictionary shell that does not change by `Accept-Language`.
- Move request-fresh public nonces out of edge-cacheable HTML where practical. A small uncached bootstrap endpoint for live-search and locale-switch nonces would allow longer CDN TTLs without relying on placeholder refresh during PHP execution.
- Extend optional Cloudflare purge integration beyond the discovered dictionary page if a site starts edge-caching public wordset, lesson, or article HTML. Add those exact URLs through `ll_tools_cloudflare_static_cache_purge_urls`; do not purge the full Cloudflare zone for routine LL content edits.
- Consider `Cloudflare-CDN-Cache-Control` headers only after locale and nonce behavior are proven edge-safe. Until then, dashboard rules should remain explicit and site-specific rather than emitted by the plugin for all installs.
- Use the optional live-smoke `cloudflareCache` checks to verify repeated anonymous `/sozluk/` requests return `Server: cloudflare` and `CF-Cache-Status: HIT`, while language-specific variants such as Turkish `Accept-Language` bypass edge HTML caching as intended.
