<?php
declare(strict_types=1);

final class GuestActivityTest extends LL_Tools_TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        global $wpdb;

        wp_set_current_user(0);
        update_option(LL_TOOLS_GUEST_ACTIVITY_ENABLED_OPTION, true);
        $this->assertTrue(ll_tools_maybe_upgrade_guest_activity_schema());
        $wpdb->query('DELETE FROM ' . ll_tools_guest_activity_table());
    }

    protected function tearDown(): void
    {
        global $wpdb;

        $wpdb->query('DELETE FROM ' . ll_tools_guest_activity_table());
        ll_tools_public_ajax_reset_counter('ll_guest_activity_site_', 'guest-activity');
        wp_unschedule_hook(LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK);
        wp_set_current_user(0);
        parent::tearDown();
    }

    public function test_guest_activity_deduplicates_the_same_network_address_and_ignores_forwarding_headers(): void
    {
        global $wpdb;

        $nonce = wp_create_nonce(LL_TOOLS_GUEST_ACTIVITY_ACTION);
        $this->assertTrue($this->sendPing('192.0.2.11', $nonce)['success']);
        $this->assertTrue($this->sendPing('::ffff:c000:020b', $nonce)['success']);
        $this->assertTrue($this->sendPing('2001:db8::7', $nonce)['success']);
        $this->assertTrue($this->sendPing('2001:0db8:0000:0000:0000:0000:0000:0007', $nonce)['success']);
        $this->assertTrue($this->sendPing('invalid', $nonce)['success']);

        $table = ll_tools_guest_activity_table();
        $stored_hashes = $wpdb->get_col("SELECT HEX(address_hash) FROM {$table}");
        $this->assertCount(2, $stored_hashes);
        foreach ($stored_hashes as $stored_hash) {
            $this->assertMatchesRegularExpression('/^[0-9A-F]{64}$/', $stored_hash);
        }

        $report = ll_tools_get_guest_activity_report(7);
        $this->assertIsArray($report);
        $this->assertSame(2, $report['unique_addresses']);
        $this->assertSame(['date' => gmdate('Y-m-d'), 'addresses' => 2], $report['daily'][0]);
        $this->assertCount(7, $report['daily']);
    }

    public function test_endpoint_rejects_unverified_requests_signed_in_users_and_disabled_collection(): void
    {
        $nonce = wp_create_nonce(LL_TOOLS_GUEST_ACTIVITY_ACTION);
        $invalid_nonce = $this->sendPing('192.0.2.10', 'expired');
        $this->assertFalse($invalid_nonce['success']);
        $this->assertSame($nonce, $invalid_nonce['data']['nonce']);
        $this->assertFalse($this->sendPing('192.0.2.11', $nonce, 'cross-site')['success']);
        $this->assertFalse($this->sendPing('192.0.2.12', $nonce, 'same-origin', 'GET')['success']);

        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $this->assertSame('', ll_tools_guest_activity_nonce());
        $this->assertFalse($this->sendPing('192.0.2.13', $nonce)['success']);
        wp_set_current_user(0);

        update_option(LL_TOOLS_GUEST_ACTIVITY_ENABLED_OPTION, false);
        $this->assertSame('', ll_tools_guest_activity_nonce());
        $disabled = $this->sendPing('192.0.2.14', $nonce);
        $this->assertFalse($disabled['success']);
        $this->assertSame('guest_activity_disabled', $disabled['data']['code']);
        $disallowed = $this->sendPing('192.0.2.14', $nonce, 'cross-site');
        $this->assertArrayNotHasKey('data', $disallowed);
        $this->assertFalse(ll_tools_get_guest_activity_report(7)['enabled']);
        update_option(LL_TOOLS_GUEST_ACTIVITY_ENABLED_OPTION, true);
        $this->assertSame(0, ll_tools_get_guest_activity_report(7)['unique_addresses']);
    }

    public function test_report_rollup_distinguishes_unique_addresses_from_address_days_and_filters_expired_rows(): void
    {
        global $wpdb;

        $table = ll_tools_guest_activity_table();
        $hash = str_repeat('a', 64);
        foreach ([0, 1, 29, 30] as $offset) {
            $this->assertSame(1, $wpdb->query($wpdb->prepare(
                "INSERT INTO {$table} (activity_date, address_hash) VALUES (%s, UNHEX(%s))",
                gmdate('Y-m-d', time() - $offset * DAY_IN_SECONDS),
                $hash
            )));
        }

        $report = ll_tools_get_guest_activity_report(30);
        $this->assertIsArray($report);
        $this->assertSame(1, $report['unique_addresses']);
        $this->assertSame(3, array_sum(array_column($report['daily'], 'addresses')));
        $this->assertCount(30, $report['daily']);
        $this->assertSame(1, $report['daily'][29]['addresses']);
        $this->assertSame(0, $report['daily'][28]['addresses']);

        update_option(LL_TOOLS_GUEST_ACTIVITY_ENABLED_OPTION, false);
        ll_tools_cleanup_guest_activity();
        $this->assertSame(3, (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}"));
    }

    public function test_duplicate_address_is_free_at_the_limit_and_a_failed_insert_is_refunded(): void
    {
        $limit = LL_TOOLS_GUEST_ACTIVITY_DAILY_LIMIT;
        $budget = ll_tools_public_ajax_reserve_counter('ll_guest_activity_site_', 'guest-activity', $limit, DAY_IN_SECONDS, $limit - 1);
        $this->assertTrue($budget['allowed']);
        $this->assertSame($limit - 1, $budget['count']);

        $table = ll_tools_guest_activity_table();
        $fail_write = static fn(string $query): string => str_starts_with($query, "INSERT INTO {$table} ")
            ? 'INSERT INTO ll_tools_missing_guest_activity_table VALUES (1)'
            : $query;
        $nonce = wp_create_nonce(LL_TOOLS_GUEST_ACTIVITY_ACTION);
        add_filter('query', $fail_write);
        try {
            $rejected = $this->sendPing('192.0.2.11', $nonce);
            $this->assertFalse($rejected['success']);
            $this->assertArrayNotHasKey('data', $rejected);
        } finally {
            remove_filter('query', $fail_write);
        }

        $this->assertTrue($this->sendPing('192.0.2.12', $nonce)['success']);
        $this->assertTrue($this->sendPing('::ffff:c000:020c', $nonce)['success']);
        $limited = $this->sendPing('192.0.2.13', $nonce);
        $this->assertFalse($limited['success']);
        $this->assertSame('guest_activity_rate_limited', $limited['data']['code']);

        $report = ll_tools_get_guest_activity_report(7);
        $this->assertSame(1, $report['unique_addresses']);
        $this->assertTrue($report['limited']);
    }

    public function test_address_day_is_rechecked_after_advisory_lock_and_starts_fresh_at_utc_rollover(): void
    {
        global $wpdb;

        $now = strtotime('today UTC') + DAY_IN_SECONDS - 1;
        $date = gmdate('Y-m-d', $now);
        $address_hash = str_repeat('b', 64);
        $table = ll_tools_guest_activity_table();
        $before_lock = static function (string $query) use ($wpdb, $table, $date, $address_hash): string {
            if (str_starts_with($query, "SELECT GET_LOCK('ll_guest_")) {
                $wpdb->query($wpdb->prepare(
                    "INSERT INTO {$table} (activity_date, address_hash) VALUES (%s, UNHEX(%s))",
                    $date,
                    $address_hash
                ));
            }
            return $query;
        };
        add_filter('query', $before_lock);
        try {
            $this->assertSame(['status' => 200], ll_tools_guest_activity_record_address($address_hash, $now));
        } finally {
            remove_filter('query', $before_lock);
        }

        $today_budget = ll_tools_public_ajax_counter_status(
            'll_guest_activity_site_', 'guest-activity', LL_TOOLS_GUEST_ACTIVITY_DAILY_LIMIT, DAY_IN_SECONDS, 1, $now
        );
        $this->assertSame(0, $today_budget['count']);
        $this->assertSame(['status' => 200], ll_tools_guest_activity_record_address($address_hash, $now + 1));
        $this->assertSame([$date, gmdate('Y-m-d', $now + 1)], $wpdb->get_col("SELECT activity_date FROM {$table} ORDER BY activity_date"));
    }

    public function test_expired_cleanup_retries_failures_with_a_bounded_backoff(): void
    {
        global $wpdb;

        $table = ll_tools_guest_activity_table();
        $hash = str_repeat('c', 64);
        $this->assertSame(1, $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (activity_date, address_hash) VALUES (%s, UNHEX(%s))",
            gmdate('Y-m-d', time() - LL_TOOLS_GUEST_ACTIVITY_RETENTION_DAYS * DAY_IN_SECONDS),
            $hash
        )));
        $this->assertSame(1, $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (activity_date, address_hash) VALUES (%s, UNHEX(%s))",
            gmdate('Y-m-d'),
            $hash
        )));
        update_option(LL_TOOLS_GUEST_ACTIVITY_ENABLED_OPTION, false);

        $fail_delete = static fn(string $query): string => str_starts_with($query, "DELETE FROM {$table} WHERE ")
            ? 'DELETE FROM ll_tools_missing_guest_activity_table'
            : $query;
        add_filter('query', $fail_delete);
        try {
            ll_tools_cleanup_guest_activity();
            foreach ([5, 15, 30] as $index => $retry_minutes) {
                $attempt = $index + 1;
                $args = ['retry', $attempt];
                $scheduled = wp_next_scheduled(LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, $args);
                $this->assertIsInt($scheduled);
                $this->assertEqualsWithDelta(time() + $retry_minutes * MINUTE_IN_SECONDS, $scheduled, 5);
                wp_unschedule_event($scheduled, LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, $args);
                ll_tools_cleanup_guest_activity('retry', $attempt);
            }
            $this->assertFalse(wp_next_scheduled(LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, ['retry', 4]));
            $this->assertSame(2, (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}"));
        } finally {
            remove_filter('query', $fail_delete);
        }

        // Start the next scheduled cycle and let its retry succeed.
        add_filter('query', $fail_delete);
        ll_tools_cleanup_guest_activity();
        remove_filter('query', $fail_delete);
        $scheduled = wp_next_scheduled(LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, ['retry', 1]);
        $this->assertIsInt($scheduled);
        wp_unschedule_event($scheduled, LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, ['retry', 1]);
        ll_tools_cleanup_guest_activity('retry', 1);
        $this->assertSame(1, (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}"));
        $this->assertFalse(wp_next_scheduled(LL_TOOLS_GUEST_ACTIVITY_CLEANUP_HOOK, ['retry', 2]));
    }

    public function test_public_cache_refreshes_guest_nonce_even_when_it_was_built_with_collection_disabled(): void
    {
        $legacy = '<script>var llToolsFlashcardsData = {"guestActivityNonce":"cached","categories":[]};</script>';
        $template = str_replace('"cached"', '""', $legacy);
        $other_script = '<script>var other = {"guestActivityNonce":"unrelated"};</script>';
        $stored = ll_tools_public_static_cache_prepare_html_for_storage($legacy . $other_script, null, 'test-generation');
        $this->assertStringContainsString($template . $other_script, $stored);

        $nonce = wp_create_nonce(LL_TOOLS_GUEST_ACTIVITY_ACTION);
        $enabled = str_replace('"cached"', '"' . $nonce . '"', $legacy);
        $this->assertStringContainsString($enabled . $other_script, ll_tools_public_static_cache_prepare_html_for_output($stored));

        update_option(LL_TOOLS_GUEST_ACTIVITY_ENABLED_OPTION, false);
        $this->assertSame($template, ll_tools_public_static_cache_prepare_html_for_output($legacy));
        $this->assertStringContainsString($template . $other_script, ll_tools_public_static_cache_prepare_html_for_output($stored));

        update_option(LL_TOOLS_GUEST_ACTIVITY_ENABLED_OPTION, true);
        $this->assertSame($enabled, ll_tools_public_static_cache_prepare_html_for_output($template));
    }

    private function sendPing(string $address, string $nonce, string $site = 'same-origin', string $method = 'POST'): array
    {
        $previous_server = $_SERVER;
        $previous_post = $_POST;
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $_SERVER['HTTP_SEC_FETCH_SITE'] = $site;
        $_SERVER['HTTP_ORIGIN'] = 'http://example.org:8888';
        $_SERVER['REMOTE_ADDR'] = $address;
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.17';
        $_POST = ['nonce' => $nonce];
        $ajax_filter = static fn (): bool => true;
        $die_filter = static fn (): Closure => static function (): void {
            throw new RuntimeException('wp_die');
        };
        add_filter('wp_doing_ajax', $ajax_filter);
        add_filter('wp_die_ajax_handler', $die_filter);

        ob_start();
        try {
            ll_tools_record_guest_activity_ajax();
            $this->fail('Expected a JSON response.');
        } catch (RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        } finally {
            $output = ob_get_clean();
            remove_filter('wp_doing_ajax', $ajax_filter);
            remove_filter('wp_die_ajax_handler', $die_filter);
            $_SERVER = $previous_server;
            $_POST = $previous_post;
        }

        $response = json_decode((string) $output, true);
        $this->assertIsArray($response);
        return $response;
    }
}
