#!/usr/bin/env bash
# Shared path and subprocess command helpers for Windows PHP test wrappers.
# Sourcing this file only defines functions; it does not load env or run PHP.

has_windows_path_converter() {
    command -v cygpath >/dev/null 2>&1 || command -v wslpath >/dev/null 2>&1
}

to_windows_path() {
    # Git Bash can see Windows' wslpath.exe even when WSL cannot start. Prefer
    # its native converter there; WSL installations normally have no cygpath.
    if command -v cygpath >/dev/null 2>&1; then
        cygpath -w "$1"
        return
    fi
    wslpath -w "$1"
}

to_posix_path() {
    if command -v cygpath >/dev/null 2>&1; then
        cygpath -u "$1"
        return
    fi
    wslpath -u "$1"
}

build_windows_php_command() {
    local runtime_binary="$1"
    local runtime_binary_win="$runtime_binary"
    local runtime_binary_unix php_dir_win

    if [[ "$runtime_binary_win" == [A-Za-z]:/* ]]; then
        runtime_binary_win="${runtime_binary_win//\//\\}"
    elif [[ "$runtime_binary_win" == /* && "$runtime_binary_win" != //* ]] && has_windows_path_converter; then
        runtime_binary_win="$(to_windows_path "$runtime_binary_win")"
    fi

    if [[ "$runtime_binary_win" != [A-Za-z]:\\* ]]; then
        return 1
    fi

    if has_windows_path_converter; then
        runtime_binary_unix="$(to_posix_path "$runtime_binary_win" 2>/dev/null || true)"
        if [[ -n "$runtime_binary_unix" ]]; then
            php_dir_win="$(to_windows_path "$(dirname "$runtime_binary_unix")")"
        fi
    fi
    if [[ -z "${php_dir_win:-}" ]]; then
        php_dir_win="${runtime_binary_win%\\*}"
    fi

    printf '"%s" -n -d extension_dir="%s\\ext" -d extension=php_openssl.dll -d extension=php_mbstring.dll -d extension=php_curl.dll -d extension=php_fileinfo.dll -d extension=php_zip.dll -d extension=php_mysqli.dll -d extension=php_pdo_mysql.dll\n' \
        "$runtime_binary_win" \
        "$php_dir_win"
}
