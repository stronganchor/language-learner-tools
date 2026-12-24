<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

final class DatabaseTransactionOwnershipTest extends LL_Tools_TestCase
{
    public static function transactionOwners(): array
    {
        return [
            'progress' => ['ll_tools_user_progress_begin_event_transaction', 'll_tools_user_progress_commit_event_transaction', 'll_tools_user_progress_rollback_event_transaction'],
            'assignments' => ['ll_tools_lms_assignment_begin_transaction', 'll_tools_lms_assignment_commit_transaction', 'll_tools_lms_assignment_rollback_transaction'],
            'classroom' => ['ll_tools_google_classroom_begin_transaction', 'll_tools_google_classroom_commit_transaction', 'll_tools_google_classroom_rollback_transaction'],
        ];
    }

    public static function failedProbes(): array
    {
        $cases = [];
        foreach (self::transactionOwners() as $owner => $callbacks) {
            foreach (['SAVEPOINT ', 'ROLLBACK TO SAVEPOINT '] as $statement) {
                $cases[$owner . ' ' . trim($statement)] = [$callbacks[0], $statement];
            }
        }
        return $cases;
    }

    /** Use a separate connection so a regression cannot commit the test harness. */
    private function withConnection(callable $callback): void
    {
        global $wpdb;
        $original = $wpdb;
        $connection = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $connection->set_prefix($original->prefix);
        $wpdb = $connection;
        try {
            $this->assertNotFalse($wpdb->query('CREATE TEMPORARY TABLE ll_transaction_probe (id INT PRIMARY KEY) ENGINE=InnoDB'));
            $callback($connection);
        } finally {
            $connection->query('ROLLBACK');
            $wpdb = $original;
            $connection->close();
        }
    }

    #[DataProvider('failedProbes')]
    public function test_failed_savepoint_probe_never_commits_the_callers_pending_write(string $begin, string $statement): void
    {
        $this->withConnection(function (wpdb $connection) use ($begin, $statement): void {
            $connection->query('START TRANSACTION');
            $connection->query('INSERT INTO ll_transaction_probe VALUES (1)');
            $starts = 0;
            $fault = static function (string $sql) use ($statement, &$starts): string {
                if (str_starts_with($sql, $statement)) {
                    return 'SELECT * FROM ll_missing_transaction_probe';
                }
                if ($sql === 'START TRANSACTION') {
                    $starts++;
                }
                return $sql;
            };
            add_filter('query', $fault);
            try {
                $scope = $begin();
            } finally {
                remove_filter('query', $fault);
            }
            $connection->query('ROLLBACK');
            $this->assertSame(0, (int) $connection->get_var('SELECT COUNT(*) FROM ll_transaction_probe'), 'A failed nested probe must leave the outer write rollbackable.');
            $this->assertNull($scope);
            $this->assertSame(0, $starts);
        });
    }

    #[DataProvider('transactionOwners')]
    public function test_nested_commit_releases_only_its_savepoint(string $begin, string $commit, string $rollback): void
    {
        $this->withConnection(function (wpdb $connection) use ($begin, $commit): void {
            $connection->query('START TRANSACTION');
            $connection->query('INSERT INTO ll_transaction_probe VALUES (1)');
            $scope = $begin();
            $this->assertIsArray($scope);
            $this->assertSame('savepoint', $scope['type']);
            $connection->query('INSERT INTO ll_transaction_probe VALUES (2)');
            $this->assertTrue($commit($scope));
            $connection->query('ROLLBACK');
            $this->assertSame(0, (int) $connection->get_var('SELECT COUNT(*) FROM ll_transaction_probe'));
        });
    }

    #[DataProvider('transactionOwners')]
    public function test_idle_connection_and_nested_rollback_keep_their_distinct_owners(string $begin, string $commit, string $rollback): void
    {
        $this->withConnection(function (wpdb $connection) use ($begin, $commit, $rollback): void {
            $outer = $begin();
            $this->assertIsArray($outer);
            $this->assertSame('transaction', $outer['type']);
            $connection->query('INSERT INTO ll_transaction_probe VALUES (1)');
            $inner = $begin();
            $this->assertIsArray($inner);
            $this->assertSame('savepoint', $inner['type']);
            $connection->query('INSERT INTO ll_transaction_probe VALUES (2)');
            $rollback($inner, 0);
            $this->assertSame(['1'], $connection->get_col('SELECT id FROM ll_transaction_probe ORDER BY id'));
            $this->assertTrue($commit($outer));
            $this->assertSame(['1'], $connection->get_col('SELECT id FROM ll_transaction_probe ORDER BY id'));
        });
    }
    public static function indexOwners(): array
    {
        return [
            'dictionary create' => ['dictionary', 'SAVEPOINT '],
            'dictionary verify' => ['dictionary', 'ROLLBACK TO SAVEPOINT '],
            'image create' => ['image', 'SAVEPOINT '],
            'image verify' => ['image', 'ROLLBACK TO SAVEPOINT '],
        ];
    }

    #[DataProvider('indexOwners')]
    public function test_index_sync_stops_when_transaction_ownership_cannot_be_proved(string $kind, string $statement): void
    {
        $this->assertTrue($kind === 'dictionary'
            ? ll_tools_install_dictionary_lookup_schema()
            : ll_tools_install_image_match_index_schema());
        $this->withConnection(function (wpdb $connection) use ($kind, $statement): void {
            $connection->query('START TRANSACTION');
            $connection->insert($connection->posts, [
                'post_type' => $kind === 'dictionary' ? 'll_dictionary_entry' : 'word_images',
                'post_status' => 'publish',
                'post_title' => 'Transaction ownership source',
                'post_content' => 'ownership',
                'post_excerpt' => '',
                'to_ping' => '',
                'pinged' => '',
                'post_content_filtered' => '',
            ]);
            $post_id = (int) $connection->insert_id;
            $this->assertGreaterThan(0, $post_id);
            $starts = 0;
            $faults = 0;
            $fault = static function (string $sql) use ($statement, &$starts, &$faults): string {
                if (str_starts_with($sql, $statement)) {
                    $faults++;
                    return 'SELECT * FROM ll_missing_transaction_probe';
                }
                if ($sql === 'START TRANSACTION') {
                    $starts++;
                    // Do not let the pre-fix behavior commit durable fixture data.
                    return 'SELECT 1';
                }
                return $sql;
            };
            $previous = $connection->suppress_errors(true);
            add_filter('query', $fault);
            try {
                $result = $kind === 'dictionary'
                    ? ll_tools_dictionary_sync_lookup_rows_for_entry($post_id, false, true)
                    : ll_tools_image_match_index_sync_post($post_id, true, true);
            } finally {
                remove_filter('query', $fault);
                $connection->suppress_errors($previous);
                $connection->query('ROLLBACK');
                clean_post_cache($post_id);
            }
            $this->assertGreaterThan(0, $faults, 'The transaction probe fault must be exercised.');
            $this->assertSame(0, $starts, 'An unknown transaction state must never attempt START TRANSACTION.');
            $this->assertFalse($result);
        });
    }

}
