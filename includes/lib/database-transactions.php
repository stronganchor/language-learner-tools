<?php
if (!defined('WPINC')) { die; }

/**
 * Open a local transaction scope without committing an enclosing transaction.
 *
 * SAVEPOINT failure is not proof of an idle connection. Only MySQL's missing
 * savepoint result after a successful probe, with autocommit enabled, permits
 * START TRANSACTION. Keep callers' identifier generation and error responses
 * outside this shared ownership boundary.
 *
 * @return array{type:string,name:string}|null
 */
function ll_tools_database_begin_scope(string $name): ?array {
    global $wpdb;

    if (preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $name) !== 1) {
        return null;
    }
    $previous_suppress_errors = $wpdb->suppress_errors(true);
    try {
        $wpdb->last_error = '';
        $savepoint = $wpdb->query("SAVEPOINT {$name}");
        if ($savepoint === false || (string) $wpdb->last_error !== '') {
            return null;
        }
        $wpdb->last_error = '';
        $verified = $wpdb->query("ROLLBACK TO SAVEPOINT {$name}");
        if ($verified !== false && (string) $wpdb->last_error === '') {
            return ['type' => 'savepoint', 'name' => $name];
        }
        $rollback_error = strtolower((string) $wpdb->last_error);
        $rollback_errno = function_exists('mysqli_errno') && $wpdb->dbh instanceof mysqli
            ? (int) mysqli_errno($wpdb->dbh)
            : 0;
        $wpdb->query("RELEASE SAVEPOINT {$name}");
        if ($rollback_errno !== 1305
            && !(str_contains($rollback_error, 'savepoint') && str_contains($rollback_error, 'does not exist'))) {
            return null;
        }
        $wpdb->last_error = '';
        $autocommit = $wpdb->get_var('SELECT @@session.autocommit');
        if ((string) $wpdb->last_error !== '' || (string) $autocommit !== '1') {
            return null;
        }
        $wpdb->last_error = '';
        $started = $wpdb->query('START TRANSACTION');
        if ($started === false || (string) $wpdb->last_error !== '') {
            return null;
        }
        return ['type' => 'transaction', 'name' => ''];
    } finally {
        $wpdb->suppress_errors($previous_suppress_errors);
    }
}

/** @param array{type:string,name:string} $transaction */
function ll_tools_database_commit_scope(array $transaction): bool {
    global $wpdb;

    $wpdb->last_error = '';
    if (($transaction['type'] ?? '') === 'savepoint') {
        $name = (string) ($transaction['name'] ?? '');
        if (preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $name) !== 1) {
            return false;
        }
        $result = $wpdb->query("RELEASE SAVEPOINT {$name}");
    } elseif (($transaction['type'] ?? '') === 'transaction') {
        $result = $wpdb->query('COMMIT');
    } else {
        return false;
    }
    return $result !== false && (string) $wpdb->last_error === '';
}

/** @param array{type:string,name:string} $transaction */
function ll_tools_database_rollback_scope(array $transaction): void {
    global $wpdb;

    $previous_suppress_errors = $wpdb->suppress_errors(true);
    try {
        if (($transaction['type'] ?? '') === 'savepoint') {
            $name = (string) ($transaction['name'] ?? '');
            if (preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $name) === 1) {
                $wpdb->query("ROLLBACK TO SAVEPOINT {$name}");
                $wpdb->query("RELEASE SAVEPOINT {$name}");
            }
        } elseif (($transaction['type'] ?? '') === 'transaction') {
            $wpdb->query('ROLLBACK');
        }
    } finally {
        $wpdb->suppress_errors($previous_suppress_errors);
        $wpdb->last_error = '';
    }
}
