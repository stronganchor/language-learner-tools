# getID3 provenance

This copy uses getID3 `1.9.29-202612071102`. It includes the [v1.9.29 release](https://github.com/JamesHeinrich/getID3/releases/tag/v1.9.29) and its [ASF resource limit follow-up](https://github.com/JamesHeinrich/getID3/commit/b3784eb2564906c6f23fa9b41c40699a5b834428). The SHA-256 of the [pinned ZIP archive](https://codeload.github.com/JamesHeinrich/getID3/zip/b3784eb2564906c6f23fa9b41c40699a5b834428) is `2e744ce6ab049d929da5c18024f0f9d151c80b82c9db178a623b56d7888664c9`.

The QuickTime reader includes the [upstream container parsing fix](https://github.com/JamesHeinrich/getID3/pull/531). Its [pinned ZIP archive](https://codeload.github.com/JamesHeinrich/getID3/zip/f531d9fd313199732e94df17e445acc6d32cae9e) has SHA-256 `26b3c8f211c1a3dd1e74b77fa53c0af6a23158686af446e3882b6e299e54bef6`. To reproduce this import, scope that archive into a temporary directory and copy only `module.audio-video.quicktime.php` over the base import.

Regenerate the PHP files with `php scripts/scope-getid3.php /path/to/upstream/getid3 vendor/getid3` after verifying the upstream release. The generator prefixes library-owned global classes, constants and shared variables so WordPress core can load its own copy in the same request. Run `AudioFileAnalysisTest` after each import and review the recorder and Speaking metadata paths. The upstream license is in `license.txt`.
