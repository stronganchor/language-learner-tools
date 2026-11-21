<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

// Import the getid3/ directory of a verified upstream 1.x release.
// Prefix the library's global symbols so it can coexist with WordPress core.
if ($argc !== 3 || !is_file($argv[1] . '/getid3.php') || !is_dir($argv[2])) {
    fwrite(STDERR, "Usage: php scripts/scope-getid3.php UPSTREAM_GETID3_DIR DESTINATION_DIR\n");
    exit(1);
}

$prefix = 'LLTools_';
$classes = ['getid3_' => true]; // The upstream dynamic module and tag loader uses this prefix.
$constants = [];
$files = glob($argv[1] . '/*.php');
foreach ($files as $path) {
    $source = file_get_contents($path);
    if ($source === false) {
        throw new RuntimeException('Cannot read ' . $path);
    }
    preg_match_all('/\bdefine\(\s*\'([A-Z][A-Z0-9_]+)\'/m', $source, $matches);
    foreach ($matches[1] as $name) {
        $constants[$name] = true;
    }
    $tokens = token_get_all($source);
    foreach ($tokens as $i => $token) {
        if (is_array($token) && $token[0] === T_CLASS
            && ($tokens[$i + 1][0] ?? null) === T_WHITESPACE && ($tokens[$i + 2][0] ?? null) === T_STRING) {
            $classes[strtolower($tokens[$i + 2][1])] = true;
        }
    }
}
// These guarded polyfills are PHP built-ins, not part of getID3's private state.
unset($constants['PHP_INT_MIN'], $constants['ENT_SUBSTITUTE']);

foreach ($files as $path) {
    $source = file_get_contents($path);
    $output = '';
    $file = basename($path);
    $previous = null;
    foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
            [$kind, $text] = $token;
            if ($kind === T_CONSTANT_ENCAPSED_STRING) {
                $name = substr($text, 1, -1);
                $class = explode('::', $name, 2)[0];
                if (isset($classes[strtolower($class)]) || isset($constants[$name]) || $name === 'XMP_tag_captions') {
                    $text = $text[0] . $prefix . substr($text, 1);
                }
            } elseif ($kind === T_VARIABLE && $text === '$GETID3_ERRORARRAY') {
                $text = '$' . $prefix . substr($text, 1);
            } elseif (in_array($kind, [T_STRING, T_NAME_FULLY_QUALIFIED], true)
                && !in_array($previous, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
                $name = ltrim($text, '\\');
                if (isset($classes[strtolower($name)]) || isset($constants[$name]) || str_starts_with($name, 'GETID3_ASF_')) {
                    $text = ($text[0] === '\\' ? '\\' : '') . $prefix . $name;
                }
            } elseif ($kind === T_WHITESPACE && in_array($file, ['module.audio.mod.php', 'module.graphic.jpg.php'], true)) {
                $text = preg_replace('/(?<=\n) +(?=\t)|[ \t]+(?=\r?\n)/', '', $text);
            }
            if (!in_array($kind, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $previous = $kind;
            }
        } else {
            $text = $token;
            $previous = $token;
        }
        $output .= $text;
    }

    if ($file === 'module.audio-video.asf.php') {
        // ASF generates GUID constants from keys also used in metadata output.
        $output = str_replace(
            ['defined($GUIDname)', 'define($GUIDname,'],
            ["defined('LLTools_' . \$GUIDname)", "define('LLTools_' . \$GUIDname,"],
            $output,
            $count
        );
        if ($count !== 2) {
            throw new RuntimeException('Review the upstream ASF GUID constant declaration.');
        }
    }
    if (file_put_contents($argv[2] . '/' . $file, $output) !== strlen($output)) {
        throw new RuntimeException('Cannot write ' . $file);
    }
}
