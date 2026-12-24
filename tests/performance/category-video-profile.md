# Category Video speaker and list profile

Local synthetic measurements on 2026-12-12 informed the speaker query and the busy state in the video creator. Timings vary with machine load. Use the query plans, cursor checks and DOM assertions for regression testing.

## Speaker discovery

MySQL 8.0.35 ran in a disposable schema with WordPress-style primary, post-parent, post-type/status, post-ID metadata, taxonomy and relationship indexes. The synthetic set included 6,000 words, 18,000 published isolation recordings, six unrelated metadata rows per recording, and a mix of absent, zero and duplicate speaker IDs. A second category contained 50 of the words. The query returned up to 101 IDs including the lookahead for a 100-speaker page.

The table shows median elapsed milliseconds across three runs after one warmup, measured from local PHP. The original timing includes only its ID query. The grouped query also returns display names. Unrelated local work ran during profiling.

| Candidate recordings | Cursor | Original DISTINCT | Grouped speaker page with names |
| ---: | ---: | ---: | ---: |
| 18,000 | 0 | 3,395 | 949 |
| 18,000 | 100 | 3,305 | 1,994 |
| 150 | 0 | 14 | 6 |

On the large first page, `EXPLAIN ANALYZE` showed the dependent metadata lookup using the post-ID index. Its loop count fell from 36,000 to 18,000. The grouped page applies the cursor and limit before joining names by user ID. Both plans deduplicated to 189 speakers and returned identical ordered IDs on each tested page. Missing users retain a numbered label. Discovery still examines the matching recordings on each page.

Run `CategoryVideoDataTest` to check cursor order, name lookup, duplicate metadata, legacy author fallback and visibility.

## Mounted word controls

Headless Chromium 145.0.7632.6 ran the plugin stylesheet and a 550-pixel-wide synthetic list with a checkbox, image, text, translation and two buttons per row. Each sample disabled and re-enabled the list, reading its height after each change to flush style and layout. The table shows median milliseconds over eleven pairs after two warmups.

| Rows | Individual writes | Fieldset toggle | Individual including layout | Fieldset including layout |
| ---: | ---: | ---: | ---: | ---: |
| 100 | 0.5 | 0.3 | 1.9 | 1.7 |
| 1,000 | 5.3 | 3.0 | 20.4 | 17.4 |
| 3,000 | 16.0 | 9.4 | 58.9 | 53.3 |

The native fieldset removes the JavaScript scan and individual disabled writes while preserving keyboard and form-control semantics. Browser style and layout still scale with mounted rows. These measurements cover desktop Chromium only. The controller fixture in `tests/e2e/specs/category-video-controller.spec.js` appends 40 pages, checks row identity and ordering, and verifies that busy transitions preserve selection without individual writes.
