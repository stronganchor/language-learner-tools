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
        $this->assertFalse($this->sendPing('192.0.2.14', $nonce)['success']);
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
