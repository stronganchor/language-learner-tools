<?php
defined('WPINC') || exit;

/**
 * Some legacy public recordings have an MP3 suffix but contain PCM WAVE.
 * A static .wav derivative gives older players the correct MIME and byte
 * ranges without proxying every playback through WordPress. Never transcode.
 */
function ll_tools_simple_lesson_audio_url(string $url, int $id, int $word_id): string {
    static $remaining = 144;
    static $bytes_left = 16 * MB_IN_BYTES;
    if ($id < 1 || $word_id < 1 || $remaining-- <= 0 || !preg_match('~\.mp3$~iD', $url)) {
        return $url;
    }
    $uploads = wp_get_upload_dir();
    $prefix = trailingslashit((string) ($uploads['baseurl'] ?? ''));
    if (!empty($uploads['error']) || empty($uploads['basedir']) || $prefix === '/' || !str_starts_with($url, $prefix)) {
        return $url;
    }
    // Only the published take's public URL under the normal dated uploads tree.
    // Never use the editing source, remote URLs or a caller-provided filesystem path.
    $relative = rawurldecode(substr($url, strlen($prefix)));
    if (!preg_match('~^\d{4}/(?:0[1-9]|1[0-2])/[\pL\pM\pN_ -]+\.mp3$~iuD', $relative)) {
        return $url;
    }
    $post = get_post($id);
    if (!$post instanceof WP_Post || $post->post_type !== 'word_audio' || $post->post_status !== 'publish'
        || $post->post_password !== '' || (int) $post->post_parent !== $word_id
        || ll_tools_word_grid_audio_url_from_path((string) get_post_meta($id, 'audio_file_path', true)) !== $url) {
        return $url;
    }
    $base = realpath($uploads['basedir']);
    $source = $base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    if (!$base || realpath($source) !== $source || !is_file($source)) {
        return $url;
    }
    $bytes = @filesize($source);
    if (!$bytes || $bytes < 44 || $bytes > 2 * MB_IN_BYTES) {
        return $url;
    }
    $header = (string) @file_get_contents($source, false, null, 0, 12);
    if (substr($header, 0, 4) !== 'RIFF' || substr($header, 8, 4) !== 'WAVE') {
        return $url;
    }
    $dir = $base . DIRECTORY_SEPARATOR . 'll-simple-audio';
    if (is_link($dir) || (!is_dir($dir) && !wp_mkdir_p($dir)) || realpath($dir) !== $dir) {
        return $url;
    }
    $key = hash('sha256', $relative . '|' . filemtime($source) . '|' . $bytes);
    $name = $id . '-' . $key . '.wav';
    $target = $dir . DIRECTORY_SEPARATOR . $name;
    if (is_link($target)) {
        return $url;
    }
    if (!is_file($target)) {
        if ($bytes > $bytes_left) {
            return $url;
        }
        $bytes_left -= $bytes;
        $temp = $target . '.' . bin2hex(random_bytes(10)) . '.tmp';
        try {
            if (!@copy($source, $temp) || @filesize($temp) !== $bytes || (!@rename($temp, $target) && !is_file($target))) {
                return $url;
            }
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }
    return $prefix . 'll-simple-audio/' . $name;
}

/** Retire only this recording's generated variants if it changes or is withdrawn. */
function ll_tools_simple_audio_forget(int $id): void {
    if ($id <= 0 || get_post_type($id) !== 'word_audio') {
        return;
    }
    $base = realpath(wp_get_upload_dir()['basedir']);
    $dir = $base . DIRECTORY_SEPARATOR . 'll-simple-audio';
    if (!$base || is_link($dir) || realpath($dir) !== $dir) {
        return;
    }
    foreach (glob($dir . DIRECTORY_SEPARATOR . $id . '-*.wav') ?: [] as $path) {
        if (preg_match('/^' . $id . '-[a-f0-9]{64}\.wav$/D', basename($path)) && !is_link($path)) {
            wp_delete_file_from_directory($path, $dir);
        }
    }
}
add_action('before_delete_post', 'll_tools_simple_audio_forget');
add_action('transition_post_status', static function ($new, $old, $post) {
    if ($old === 'publish' && $new !== $old && $post->post_type === 'word_audio') {
        ll_tools_simple_audio_forget((int) $post->ID);
    }
}, 10, 3);
foreach (['updated_post_meta', 'deleted_post_meta'] as $simple_audio_hook) {
    add_action($simple_audio_hook, static function ($meta_id, $id, $key) {
        if ($key === 'audio_file_path') {
            ll_tools_simple_audio_forget((int) $id);
        }
    }, 10, 3);
}
unset($simple_audio_hook);
