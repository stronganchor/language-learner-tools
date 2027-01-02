<?php
defined('WPINC') || exit;
require_once __DIR__ . '/simple-media.php';

/** Cached JPEGs are public assets. An editor's access to a restricted lesson is not enough. */
function ll_tools_simple_lesson_allows_images(int $lesson_id, int $category_id, int $wordset_id): bool {
    $lesson = get_post($lesson_id);
    return $lesson instanceof WP_Post && $lesson->post_status === 'publish' && $lesson->post_password === ''
        && !ll_tools_vocab_lesson_is_preview_only($lesson_id)
        && ll_tools_vocab_lesson_activity_context_is_accessible($lesson_id, $category_id, $wordset_id)
        && ll_tools_get_wordset_visibility($wordset_id, $complete) === 'public' && $complete
        && ll_tools_get_category_visibility($category_id, $complete) === 'public' && $complete
        && !ll_tools_should_use_masked_image_proxy();
}

/** Call only after the owning learner surface has selected a visible public image. */
function ll_tools_simple_lesson_image_url(int $attachment_id): string {
    // A typical grid page is 24 rows. Bound even non-paged shortcodes and oversized originals.
    static $remaining = 48;
    static $pixels = 8000000;
    if ($attachment_id <= 0 || $remaining-- <= 0 || get_post_type($attachment_id) !== 'attachment'
        || get_post_status($attachment_id) !== 'publish' || get_post_field('post_password', $attachment_id, 'raw') !== '') {
        return '';
    }
    $mime = get_post_mime_type($attachment_id);
    if (in_array($mime, ['image/jpeg', 'image/png'], true)) {
        return ll_tools_get_masked_image_url($attachment_id, 'medium');
    }
    if (!in_array($mime, ['image/webp', 'image/avif'], true)) {
        return '';
    }

    $uploads = wp_get_upload_dir();
    if (!empty($uploads['error']) || empty($uploads['basedir']) || empty($uploads['baseurl'])) {
        return '';
    }
    $base = realpath($uploads['basedir']);
    $original = (string) get_attached_file($attachment_id, true);
    if (!$base || $original === '' || str_contains($original, "\0") || wp_is_stream($original)
        || str_starts_with(wp_normalize_path($original), '//')) {
        return '';
    }
    $source = realpath($original);
    if (!$source || !str_starts_with($source, $base . DIRECTORY_SEPARATOR) || !is_file($source)
        || ($mime === 'image/webp' && ll_tools_is_animated_webp_file($source))) {
        return '';
    }
    // Prefer the already resized sibling. Do not follow metadata into another directory.
    $meta = wp_get_attachment_metadata($attachment_id);
    $medium = $meta['sizes']['medium']['file'] ?? '';
    if (is_string($medium) && $medium !== '' && !str_contains($medium, "\0") && basename($medium) === $medium) {
        $small = realpath(dirname($source) . DIRECTORY_SEPARATOR . $medium);
        if ($small && dirname($small) === dirname($source) && is_file($small)) {
            $source = $small;
        }
    }
    $bytes = @filesize($source);
    if (!$bytes || $bytes > 2 * MB_IN_BYTES) {
        return '';
    }
    $size = wp_getimagesize($source);
    if (!$size || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > 4000000
        || !in_array($size['mime'] ?? '', ['image/webp', 'image/avif'], true)) {
        return '';
    }
    // Avoid decoding an image sequence. A static AVIF declares avif, without the avis sequence brand.
    if ($size['mime'] === 'image/avif') {
        $header = (string) @file_get_contents($source, false, null, 0, 512);
        $length = strlen($header) >= 16 ? unpack('N', $header)[1] : 0;
        if ($length < 16 || $length > strlen($header) || substr($header, 4, 8) !== 'ftypavif'
            || str_contains(substr($header, 8, $length - 8), 'avis')) {
            return '';
        }
    } elseif (ll_tools_is_animated_webp_file($source)) {
        return '';
    }
    $hash = @hash_file('sha256', $source);
    $directory = $base . DIRECTORY_SEPARATOR . 'll-simple-images';
    if (!$hash || is_link($directory) || (!is_dir($directory) && !wp_mkdir_p($directory))
        || realpath($directory) !== $directory) {
        return '';
    }
    $name = 'v1-' . $hash . '.jpg';
    $target = $directory . DIRECTORY_SEPARATOR . $name;
    if (is_link($target)) {
        return '';
    }
    if (!is_file($target)) {
        $cost = $size[0] * $size[1];
        if ($cost > $pixels) {
            return '';
        }
        $pixels -= $cost;
        if (!ll_tools_simple_lesson_save_jpeg($source, $target, $size)) {
            return '';
        }
    }
    return trailingslashit($uploads['baseurl']) . 'll-simple-images/' . $name;
}

/** Use the site's GD or Imagick editor and publish only a complete JPEG. */
function ll_tools_simple_lesson_save_jpeg(string $source, string $target, array $size): bool {
    $temp = dirname($target) . DIRECTORY_SEPARATOR . bin2hex(random_bytes(12)) . '.jpg';
    try {
        $editor = wp_get_image_editor($source);
        if (is_wp_error($editor) || (max($size[0], $size[1]) > 300 && is_wp_error($editor->resize(300, 300, false)))) {
            return false;
        }
        // A site optimizer can map even explicit JPEG saves back to WebP. Exempt this file alone.
        $keep_jpeg = static function (array $formats, $filename, $mime) use ($temp): array {
            if ($filename === $temp && $mime === 'image/jpeg') {
                unset($formats['image/jpeg']);
            }
            return $formats;
        };
        add_filter('image_editor_output_format', $keep_jpeg, PHP_INT_MAX, 3);
        try {
            $result = $editor->save($temp, 'image/jpeg');
        } finally {
            remove_filter('image_editor_output_format', $keep_jpeg, PHP_INT_MAX);
        }
        if (is_wp_error($result)) {
            return false;
        }
        // An optimizer may override the requested extension. Never expose its output as JPEG.
        $saved = (string) ($result['path'] ?? '');
        if (wp_normalize_path($saved) !== wp_normalize_path($temp)) {
            if (wp_normalize_path(dirname($saved)) === wp_normalize_path(dirname($temp))
                && pathinfo($saved, PATHINFO_FILENAME) === pathinfo($temp, PATHINFO_FILENAME)) {
                @unlink($saved);
            }
            return false;
        }
        $jpeg = wp_getimagesize($temp);
        return $jpeg && $jpeg['mime'] === 'image/jpeg' && max($jpeg[0], $jpeg[1]) <= 300
            && (@rename($temp, $target) || is_file($target));
    } catch (Throwable $e) {
        return false;
    } finally {
        if (is_file($temp)) {
            @unlink($temp);
        }
    }
}
