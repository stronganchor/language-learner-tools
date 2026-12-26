<?php
if (!defined('WPINC')) { die; }

/** Read audio metadata with the LL Tools copy of getID3, independent of WordPress load order. */
function ll_tools_analyze_audio_file(string $path): array {
    $library = LL_TOOLS_BASE_PATH . 'vendor/getid3/getid3.php';
    if (!is_readable($library)) {
        return [];
    }

    require_once $library;
    $analyzer = new LLTools_getID3();
    return $analyzer->analyze($path);
}
