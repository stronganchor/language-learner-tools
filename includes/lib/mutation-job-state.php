<?php
if (!defined('WPINC')) { die; }

/** Use the same database/site-scoped name for ownership and observation. */
function ll_tools_mutation_job_lock_name(string $family, string $job_id): string {
    global $wpdb;

    return substr('ll_job_' . hash('sha256', DB_NAME . '|' . $wpdb->options . '|' . $family . '|' . $job_id), 0, 64);
}

/** A failed ownership read must never be treated as an idle worker. */
function ll_tools_mutation_job_is_locked(string $family, string $job_id): bool {
    global $wpdb;

    $wpdb->last_error = '';
    $row = $wpdb->get_row($wpdb->prepare(
        'SELECT IS_USED_LOCK(%s) AS owner_id',
        ll_tools_mutation_job_lock_name($family, $job_id)
    ), ARRAY_A);
    return $wpdb->last_error !== '' || !is_array($row)
        || !array_key_exists('owner_id', $row) || $row['owner_id'] !== null;
}

/**
 * Serialize destructive job steps for the lifetime of their database connection.
 * An expiring option alone cannot fence a still-running worker's side effects.
 */
function ll_tools_mutation_job_acquire(string $family, string $job_id) {
    global $wpdb;

    $name = ll_tools_mutation_job_lock_name($family, $job_id);
    if (isset($GLOBALS['ll_tools_mutation_job_owners'][$name])) {
        return new WP_Error('ll_tools_mutation_job_locked', __('This job is already processing. Wait and retry.', 'll-tools-text-domain'), ['status' => 429, 'retry_after_seconds' => 1]);
    }
    $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $name));
    if ((string) $acquired !== '1') {
        return new WP_Error('ll_tools_mutation_job_locked', __('This job is already processing or its lock is unavailable. Wait and retry.', 'll-tools-text-domain'), ['status' => 429, 'retry_after_seconds' => 1]);
    }
    $lease = [
        'name' => $name,
        'token' => wp_generate_uuid4(),
        'connection_id' => (string) $wpdb->get_var('SELECT CONNECTION_ID()'),
    ];
    $GLOBALS['ll_tools_mutation_job_owners'][$name] = $lease;
    if (!ll_tools_mutation_job_owns($lease)) {
        ll_tools_mutation_job_release($lease);
        return new WP_Error('ll_tools_mutation_job_lock_lost', __('Job ownership could not be verified.', 'll-tools-text-domain'), ['status' => 503]);
    }
    return $lease;
}

function ll_tools_mutation_job_owns(array $lease): bool {
    global $wpdb;

    $name = (string) ($lease['name'] ?? '');
    $owner = $GLOBALS['ll_tools_mutation_job_owners'][$name] ?? [];
    if ($name === '' || empty($lease['token']) || $owner !== $lease || empty($lease['connection_id'])) {
        return false;
    }
    $row = $wpdb->get_row($wpdb->prepare('SELECT CONNECTION_ID() AS current_id, IS_USED_LOCK(%s) AS owner_id', $name), ARRAY_A);
    return is_array($row)
        && (string) ($row['current_id'] ?? '') === (string) $lease['connection_id']
        && (string) ($row['owner_id'] ?? '') === (string) $lease['connection_id'];
}

function ll_tools_mutation_job_release(array $lease): void {
    global $wpdb;

    $name = (string) ($lease['name'] ?? '');
    if (($GLOBALS['ll_tools_mutation_job_owners'][$name] ?? null) !== $lease) {
        return;
    }
    if (ll_tools_mutation_job_owns($lease)) {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
    }
    unset($GLOBALS['ll_tools_mutation_job_owners'][$name]);
}

/** Read from storage, bypassing stale request/object-cache option snapshots. */
function ll_tools_mutation_job_read_option(string $option) {
    global $wpdb;

    $value = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option));
    if ($wpdb->last_error !== '') {
        return new WP_Error('ll_tools_mutation_job_storage_failed', __('The job state could not be read from storage.', 'll-tools-text-domain'), ['status' => 503]);
    }
    return $value === null ? null : maybe_unserialize($value);
}

/**
 * Compare-and-swap one exact stored checkpoint under connection ownership.
 * The fence is part of the mutation SQL, including initial marker creation.
 * Optional expected state also protects work prepared before this function was
 * entered; false means the option must be absent, null leaves that check off.
 */
function ll_tools_mutation_job_write_option(string $option, array $value, array $lease = [], $expected = null) {
    global $wpdb;

    if (!empty($lease) && !ll_tools_mutation_job_owns($lease)) {
        return new WP_Error('ll_tools_mutation_job_lock_lost', __('Job ownership was lost. Read back the job before continuing.', 'll-tools-text-domain'), ['status' => 503]);
    }
    $old_row = $wpdb->get_row($wpdb->prepare("SELECT option_value, HEX(option_value) AS option_value_hex FROM {$wpdb->options} WHERE option_name = %s", $option), ARRAY_A);
    if ($wpdb->last_error !== '') {
        return new WP_Error('ll_tools_mutation_job_storage_failed', __('The job state could not be read from storage.', 'll-tools-text-domain'), ['status' => 503]);
    }
    $old_raw = is_array($old_row) ? $old_row['option_value'] : null;
    $old_value = $old_raw === null ? false : maybe_unserialize($old_raw);
    if ($expected !== null && ($expected === false ? $old_raw !== null : $old_value !== $expected)) {
        return ll_tools_mutation_job_recovery_error();
    }
    $candidate = apply_filters("pre_update_option_{$option}", $value, $old_value, $option);
    $candidate = apply_filters('pre_update_option', $candidate, $option, $old_value);
    if ($candidate !== $value) {
        return new WP_Error('ll_tools_mutation_job_storage_failed', __('The job checkpoint could not be saved. Read back the job before continuing.', 'll-tools-text-domain'), ['status' => 503]);
    }
    // Filters can release/reacquire on the same connection. Check the exact
    // request token again as well as the connection fence in the mutation SQL.
    if (!empty($lease) && !ll_tools_mutation_job_owns($lease)) {
        return new WP_Error('ll_tools_mutation_job_lock_lost', __('Job ownership was lost. Read back the job before continuing.', 'll-tools-text-domain'), ['status' => 503]);
    }
    $new_raw = maybe_serialize($value);
    $fence = '';
    $fence_args = [];
    if (!empty($lease)) {
        $fence = ' AND CONNECTION_ID() = %d AND IS_USED_LOCK(%s) = %d';
        $fence_args = [(int) $lease['connection_id'], (string) $lease['name'], (int) $lease['connection_id']];
    }
    if ($old_raw === null) {
        $written = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload)
             SELECT %s, %s, 'off' FROM DUAL WHERE 1=1" . $fence,
            array_merge([$option, $new_raw], $fence_args)
        ));
    } else {
        // Result text is converted to the connection charset. Fence the
        // physical column bytes captured with that same decoded checkpoint.
        $written = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s, autoload = 'off'
             WHERE option_name = %s AND BINARY option_value = UNHEX(%s)" . $fence,
            array_merge([$new_raw, $option, $old_row['option_value_hex']], $fence_args)
        ));
    }
    wp_cache_delete($option, 'options');
    wp_cache_delete('notoptions', 'options');
    wp_cache_delete('alloptions', 'options');
    if (!empty($lease) && !ll_tools_mutation_job_owns($lease)) {
        return new WP_Error('ll_tools_mutation_job_lock_lost', __('Job ownership was lost. Read back the job before continuing.', 'll-tools-text-domain'), ['status' => 503]);
    }
    $saved_row = $wpdb->get_row($wpdb->prepare("SELECT option_value, HEX(option_value) AS option_value_hex FROM {$wpdb->options} WHERE option_name = %s", $option), ARRAY_A);
    $saved = is_array($saved_row) ? maybe_unserialize($saved_row['option_value']) : null;
    // An unchanged value can legitimately affect zero rows. It must still be
    // the same physical checkpoint; result transcoding can mask other bytes.
    $unchanged = $written === 0 && $old_raw === $new_raw && is_array($old_row) && is_array($saved_row)
        && $old_row['option_value_hex'] === $saved_row['option_value_hex'];
    if ($written === false || ($written !== 1 && !$unchanged)
        || $wpdb->last_error !== '' || !is_array($saved_row) || maybe_serialize($saved) !== $new_raw) {
        return new WP_Error('ll_tools_mutation_job_storage_failed', __('The job checkpoint could not be saved. Read back the job before continuing.', 'll-tools-text-domain'), ['status' => 503]);
    }
    if ($old_raw !== null && $old_raw !== $new_raw) {
        do_action("update_option_{$option}", $old_value, $value, $option);
        do_action('updated_option', $option, $old_value, $value);
    } elseif ($old_raw === null) {
        do_action("add_option_{$option}", $option, $value);
        do_action('added_option', $option, $value);
    }
    return $saved;
}

/** Delete only the exact checkpoint still owned by this connection. */
function ll_tools_mutation_job_delete_option(string $option, array $expected, array $lease) {
    global $wpdb;

    if (!ll_tools_mutation_job_owns($lease)) {
        return ll_tools_mutation_job_recovery_error();
    }
    $before = $wpdb->get_row($wpdb->prepare("SELECT option_value, HEX(option_value) AS option_value_hex FROM {$wpdb->options} WHERE option_name = %s", $option), ARRAY_A);
    if ($wpdb->last_error !== '' || !is_array($before) || $before['option_value'] !== maybe_serialize($expected)) {
        return ll_tools_mutation_job_recovery_error();
    }
    $deleted = $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name = %s AND BINARY option_value = UNHEX(%s)
         AND CONNECTION_ID() = %d AND IS_USED_LOCK(%s) = %d",
        $option,
        $before['option_value_hex'],
        (int) $lease['connection_id'],
        (string) $lease['name'],
        (int) $lease['connection_id']
    ));
    wp_cache_delete($option, 'options');
    wp_cache_delete('notoptions', 'options');
    wp_cache_delete('alloptions', 'options');
    if ($deleted !== 1 || !ll_tools_mutation_job_owns($lease) || ll_tools_mutation_job_read_option($option) !== null) {
        return ll_tools_mutation_job_recovery_error();
    }
    do_action("delete_option_{$option}", $option);
    do_action('deleted_option', $option);
    return true;
}

function ll_tools_mutation_job_recovery_error(): WP_Error {
    return new WP_Error(
        'll_tools_mutation_job_recovery_required',
        __('An earlier job step did not finish checkpointing. Review its applied changes and saved state before recovery; automatic replay is blocked.', 'll-tools-text-domain'),
        ['status' => 409, 'recovery_required' => true]
    );
}
