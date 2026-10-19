#!/usr/bin/env bash

# Single-site bootstrap can succeed with an incomplete multisite installation.
# Keep both the runner and installer on the same bounded bootstrap-file check.
ll_tools_tests_core_is_complete() {
    local core_dir="$1" file
    local required_files=(
        wp-settings.php
        wp-includes/class-wp-site-query.php
        wp-includes/class-wp-network-query.php
        wp-includes/class-wp-site.php
        wp-includes/class-wp-network.php
        wp-includes/ms-blogs.php
        wp-includes/ms-settings.php
        wp-includes/ms-load.php
        wp-includes/ms-site.php
        wp-includes/ms-network.php
        wp-includes/ms-functions.php
        wp-includes/ms-default-constants.php
        wp-includes/ms-default-filters.php
        wp-includes/ms-deprecated.php
        wp-admin/includes/ms.php
        wp-admin/includes/ms-admin-filters.php
        wp-admin/includes/ms-deprecated.php
    )
    for file in "${required_files[@]}"; do
        [[ -f "$core_dir/$file" ]] || return 1
    done
}
