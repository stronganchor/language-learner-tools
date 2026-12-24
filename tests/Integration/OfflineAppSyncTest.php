<?php
declare(strict_types=1);

final class OfflineAppSyncTest extends LL_Tools_TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (function_exists('ll_tools_install_user_progress_schema')) {
            ll_tools_install_user_progress_schema();
        }
        if (function_exists('ll_tools_install_offline_app_session_schema')) {
            ll_tools_install_offline_app_session_schema();
        }
        global $wpdb;
        if (function_exists('ll_tools_offline_app_session_table') && ll_tools_offline_app_session_schema_ready()) {
            $wpdb->query('DELETE FROM ' . ll_tools_offline_app_session_table());
        }
    }

    protected function tearDown(): void
    {
        global $wpdb;
        if (function_exists('ll_tools_offline_app_session_table') && ll_tools_offline_app_session_schema_ready()) {
            $wpdb->query('DELETE FROM ' . ll_tools_offline_app_session_table());
        }
        parent::tearDown();
    }

    public function test_offline_app_token_login_sync_dedupes_and_logout_revokes_token(): void
    {
        $min_words_filter = static function (): int {
            return 1;
        };
        add_filter('ll_tools_quiz_min_words', $min_words_filter);
        try {
            $username = 'offline_sync_' . strtolower(wp_generate_password(6, false, false));
            $email = $username . '@example.com';
            $password = 'Pass!' . wp_generate_password(12, false, false);
            $user_id = wp_create_user($username, $password, $email);
            $this->assertIsInt($user_id);

            $fixture = $this->createOfflineSyncFixture();
            $client_seen_at = '2026-02-03T04:05:06Z';
            $word_event_uuid = wp_generate_uuid4();
            $category_event_uuid = wp_generate_uuid4();
            $events = [
                [
                    'event_uuid' => $word_event_uuid,
                    'event_type' => 'word_exposure',
                    'mode' => 'practice',
                    'word_id' => $fixture['word_id'],
                    'category_id' => $fixture['category_id'],
                    'wordset_id' => $fixture['wordset_id'],
                    'client_created_at' => $client_seen_at,
                    'payload' => [],
                ],
                [
                    'event_uuid' => $category_event_uuid,
                    'event_type' => 'category_study',
                    'mode' => 'practice',
                    'category_id' => $fixture['category_id'],
                    'wordset_id' => $fixture['wordset_id'],
                    'payload' => [
                        'units' => 2,
                    ],
                ],
            ];
            $state_payload = [
                'wordset_id' => $fixture['wordset_id'],
                'category_ids' => [$fixture['category_id']],
                'starred_word_ids' => [$fixture['word_id']],
                'star_mode' => 'only',
                'fast_transitions' => true,
            ];

            wp_set_current_user(0);

            $_POST = [
                'identifier' => $username,
                'password' => $password,
                'device_id' => 'device-a',
                'profile_id' => 'profile-a',
            ];
            $_REQUEST = $_POST;

            try {
                $login = $this->run_json_endpoint(static function (): void {
                    ll_tools_offline_app_login_ajax();
                });
            } finally {
                $_POST = [];
                $_REQUEST = [];
            }

            $this->assertTrue((bool) ($login['success'] ?? false));
            $login_data = is_array($login['data'] ?? null) ? $login['data'] : [];
            $token = (string) ($login_data['auth_token'] ?? '');
            $this->assertNotSame('', $token);
            $this->assertSame($user_id, (int) (($login_data['user'] ?? [])['id'] ?? 0));

            $sessions = ll_tools_offline_app_sessions_for_user($user_id);
            $this->assertIsArray($sessions);
            $this->assertNotEmpty($sessions);
            $this->assertSame('', get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true));

            $_POST = [
                'auth_token' => $token,
                'state' => wp_json_encode($state_payload),
                'events' => wp_json_encode($events),
                'word_ids' => wp_json_encode([$fixture['word_id']]),
            ];
            $_REQUEST = $_POST;

            try {
                $sync = $this->run_json_endpoint(static function (): void {
                    ll_tools_offline_app_sync_ajax();
                });
            } finally {
                $_POST = [];
                $_REQUEST = [];
            }

            $this->assertTrue((bool) ($sync['success'] ?? false));
            $sync_data = is_array($sync['data'] ?? null) ? $sync['data'] : [];
            $this->assertSame(2, (int) (($sync_data['stats'] ?? [])['processed'] ?? 0));
            $this->assertSame([$fixture['word_id']], array_values(array_map('intval', (array) ($sync_data['scope_word_ids'] ?? []))));
            $effective_category_id = $fixture['effective_category_id'];
            $synced_category_ids = array_values(array_map('intval', (array) (($sync_data['state'] ?? [])['category_ids'] ?? [])));
            $this->assertContains($effective_category_id, $synced_category_ids);
            $this->assertSame([$fixture['word_id']], array_values(array_map('intval', (array) (($sync_data['state'] ?? [])['starred_word_ids'] ?? []))));
            $this->assertSame('normal', (string) (($sync_data['state'] ?? [])['star_mode'] ?? ''));
            $this->assertTrue((bool) (($sync_data['state'] ?? [])['fast_transitions'] ?? false));
            $progress_words = (array) ($sync_data['progress_words'] ?? []);
            $this->assertTrue(
                array_key_exists($fixture['word_id'], $progress_words) || array_key_exists((string) $fixture['word_id'], $progress_words)
            );

            $progress_rows = ll_tools_get_user_word_progress_rows($user_id, [$fixture['word_id']]);
            $this->assertArrayHasKey($fixture['word_id'], $progress_rows);
            $row = $progress_rows[$fixture['word_id']];
            $this->assertSame(1, (int) ($row['total_coverage'] ?? 0));
            $this->assertSame('2026-02-03 04:05:06', (string) ($row['last_seen_at'] ?? ''));

            $saved_state = ll_tools_get_user_study_state($user_id);
            $this->assertNotEmpty(array_values(array_map('intval', (array) ($saved_state['category_ids'] ?? []))));
            $this->assertSame([$fixture['word_id']], array_values(array_map('intval', (array) ($saved_state['starred_word_ids'] ?? []))));
            $this->assertSame('normal', (string) ($saved_state['star_mode'] ?? ''));
            $this->assertTrue((bool) ($saved_state['fast_transitions'] ?? false));

            $category_progress = (array) ($sync_data['category_progress'] ?? []);
            $this->assertTrue(
                array_key_exists($effective_category_id, $category_progress) || array_key_exists((string) $effective_category_id, $category_progress)
            );
            $this->assertArrayHasKey('recommendation_queue', $sync_data);
            $this->assertArrayHasKey('next_activity', $sync_data);
            $this->assertArrayHasKey('server_time', $sync_data);

            $_POST = [
                'auth_token' => $token,
                'state' => wp_json_encode($state_payload),
                'events' => wp_json_encode($events),
                'word_ids' => wp_json_encode([$fixture['word_id']]),
            ];
            $_REQUEST = $_POST;

            try {
                $repeat_sync = $this->run_json_endpoint(static function (): void {
                    ll_tools_offline_app_sync_ajax();
                });
            } finally {
                $_POST = [];
                $_REQUEST = [];
            }

            $this->assertTrue((bool) ($repeat_sync['success'] ?? false));
            $progress_rows_after_repeat = ll_tools_get_user_word_progress_rows($user_id, [$fixture['word_id']]);
            $this->assertSame(1, (int) (($progress_rows_after_repeat[$fixture['word_id']] ?? [])['total_coverage'] ?? 0));

            $_POST = [
                'auth_token' => $token,
            ];
            $_REQUEST = $_POST;

            try {
                $logout = $this->run_json_endpoint(static function (): void {
                    ll_tools_offline_app_logout_ajax();
                });
            } finally {
                $_POST = [];
                $_REQUEST = [];
            }

            $this->assertTrue((bool) ($logout['success'] ?? false));

            $_POST = [
                'auth_token' => $token,
                'events' => '[]',
                'word_ids' => wp_json_encode([$fixture['word_id']]),
            ];
            $_REQUEST = $_POST;

            try {
                $rejected = $this->run_json_endpoint(static function (): void {
                    ll_tools_offline_app_sync_ajax();
                });
            } finally {
                $_POST = [];
                $_REQUEST = [];
            }

            $this->assertFalse((bool) ($rejected['success'] ?? true));
            $this->assertSame('Sign in required.', (string) (($rejected['data'] ?? [])['message'] ?? ''));
        } finally {
            $_POST = [];
            $_REQUEST = [];
            remove_filter('ll_tools_quiz_min_words', $min_words_filter);
        }
    }

    public function test_scoped_offline_reads_preserve_web_preferences_and_only_explicit_edits_change_them(): void
    {
        $user = self::factory()->user->create(['role' => 'subscriber']);
        $web = $this->createOfflineSyncFixture();
        $app = $this->createOfflineSyncFixture();
        $web_star = $web['word_id'];
        $app_star = $app['word_id'];
        $another_web_star = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish']);
        $saved = ll_tools_save_user_study_state([
            'wordset_id' => $web['wordset_id'],
            'category_ids' => [$web['effective_category_id']],
            'starred_word_ids' => [$web_star],
            'fast_transitions' => true,
        ], $user);
        $this->assertSame([$web['effective_category_id']], $saved['category_ids']);
        $this->assertSame([$web_star], $saved['starred_word_ids']);

        $session = ll_tools_offline_app_create_session($user, ['device_id' => 'new-offline-device']);
        $request = [
            'auth_token' => $session['token'],
            'scope_wordset_id' => $app['wordset_id'],
            'word_ids' => wp_json_encode([$app_star]),
        ];
        $connected = $this->runOfflineSyncRequest($request);
        $this->assertTrue($connected['success'], wp_json_encode($connected));
        $this->assertSame($app['wordset_id'], $connected['data']['state']['wordset_id']);
        $this->assertSame([$web_star], $connected['data']['state']['starred_word_ids']);
        $this->assertTrue($connected['data']['state']['fast_transitions']);
        $this->assertSame($saved, ll_tools_get_user_study_state($user));

        // Another device stars a word after the app downloaded its first snapshot.
        $this->assertIsArray(ll_tools_user_study_set_stars_request($user, [$another_web_star], []));
        $edited = $this->runOfflineSyncRequest($request + [
            'preference_edits' => wp_json_encode([
                'add_star_ids' => [$app_star],
                'remove_star_ids' => [$web_star],
                'fast_transitions' => false,
            ]),
        ]);
        $this->assertTrue($edited['success'], wp_json_encode($edited));
        $this->assertTrue($edited['data']['preference_edits_applied']);
        $this->assertEqualsCanonicalizing([$app_star, $another_web_star], $edited['data']['state']['starred_word_ids']);
        $this->assertFalse($edited['data']['state']['fast_transitions']);
        $after_edit = ll_tools_get_user_study_state($user);
        $this->assertSame($saved['wordset_id'], $after_edit['wordset_id']);
        $this->assertSame($saved['category_ids'], $after_edit['category_ids']);
        $this->assertEqualsCanonicalizing([$app_star, $another_web_star], $after_edit['starred_word_ids']);
        $this->assertFalse($after_edit['fast_transitions']);

        // A subsequent progress-only refresh must read newer web settings.
        $on_web = ll_tools_save_user_study_state(array_merge($after_edit, [
            'fast_transitions' => true, 'starred_word_ids' => [$another_web_star],
        ]), $user);
        $refreshed = $this->runOfflineSyncRequest($request);
        $this->assertTrue($refreshed['success'], wp_json_encode($refreshed));
        $this->assertSame($app['wordset_id'], $refreshed['data']['state']['wordset_id']);
        $this->assertSame([$another_web_star], $refreshed['data']['state']['starred_word_ids']);
        $this->assertTrue($refreshed['data']['state']['fast_transitions']);
        $this->assertSame($on_web, ll_tools_get_user_study_state($user));
    }

    public function test_privacy_fence_blocks_sessions_membership_direct_events_and_whole_offline_sync(): void
    {
        global $wpdb;

        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        $fixture = $this->createOfflineSyncFixture();
        $class_id = (int) self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => 'Privacy fence class',
        ]);
        $session = ll_tools_offline_app_create_session($user_id, [
            'device_id' => 'privacy-fence-device',
            'profile_id' => 'privacy-fence-profile',
        ]);
        $token = (string) ($session['token'] ?? '');
        $parsed_token = ll_tools_offline_app_parse_auth_token($token);
        $this->assertNotSame('', $token);
        $this->assertNotSame([], $parsed_token);

        $session_table = ll_tools_offline_app_session_table();
        $last_used_before = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT last_used_at FROM {$session_table} WHERE user_id = %d AND session_key = %s",
            $user_id,
            (string) $parsed_token['session_key']
        ));
        $legacy_session_key = 'fencedlegacy' . strtolower(wp_generate_password(6, false, false));
        $legacy_snapshot = [
            $legacy_session_key => [
                'secret_hash' => wp_hash_password('privacy-fence-legacy-secret'),
                'created_at' => gmdate('Y-m-d H:i:s'),
                'expires_at' => gmdate('Y-m-d H:i:s', time() + HOUR_IN_SECONDS),
                'last_used_at' => gmdate('Y-m-d H:i:s'),
                'device_id' => 'privacy-fence-legacy-device',
                'profile_id' => 'privacy-fence-legacy-profile',
            ],
        ];
        $this->assertNotFalse(update_user_meta(
            $user_id,
            LL_TOOLS_OFFLINE_APP_SESSION_META,
            $legacy_snapshot
        ));
        $direct_event_uuid = 'privacy-fence-direct-' . wp_generate_uuid4();
        $offline_event_uuid = 'privacy-fence-offline-' . wp_generate_uuid4();
        $lease = ll_tools_privacy_begin_user_lms_erasure($user_id, 'offline-fence-test');
        $this->assertIsString($lease);

        try {
            $this->assertTrue(ll_tools_privacy_user_lms_deletion_is_pending($user_id));
            $this->assertSame([], ll_tools_offline_app_create_session($user_id));
            $this->assertFalse(ll_tools_offline_app_import_legacy_sessions_for_user($user_id));
            $this->assertSame(
                $legacy_snapshot,
                get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true)
            );
            $this->assertFalse(ll_tools_teacher_class_add_student($class_id, $user_id));

            $direct_stats = ll_tools_process_progress_events_batch($user_id, [[
                'event_uuid' => $direct_event_uuid,
                'event_type' => 'word_exposure',
                'mode' => 'practice',
                'word_id' => $fixture['word_id'],
            ]]);
            $this->assertTrue((bool) ($direct_stats['retryable'] ?? false));
            $this->assertSame('progress_privacy_erasure_in_progress', $direct_stats['failure_code'] ?? '');

            $response = $this->runOfflineSyncRequest([
                'auth_token' => $token,
                'state' => wp_json_encode([
                    'wordset_id' => $fixture['wordset_id'],
                    'category_ids' => [$fixture['category_id']],
                    'starred_word_ids' => [$fixture['word_id']],
                    'fast_transitions' => true,
                ]),
                'events' => wp_json_encode([[
                    'event_uuid' => $offline_event_uuid,
                    'event_type' => 'word_exposure',
                    'mode' => 'practice',
                    'word_id' => $fixture['word_id'],
                    'category_id' => $fixture['category_id'],
                    'wordset_id' => $fixture['wordset_id'],
                ]]),
            ]);

            $this->assertFalse((bool) ($response['success'] ?? true));
            $this->assertTrue((bool) (($response['data'] ?? [])['retryable'] ?? false));
            $this->assertSame(
                'progress_privacy_erasure_in_progress',
                (string) (($response['data'] ?? [])['code'] ?? '')
            );
            $events_table = ll_tools_user_progress_table_names()['events'];
            $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$events_table} WHERE event_uuid IN (%s, %s)",
                $direct_event_uuid,
                $offline_event_uuid
            )));
            $this->assertFalse(metadata_exists('user', $user_id, LL_TOOLS_USER_WORDSET_META));
            $this->assertFalse(metadata_exists('user', $user_id, LL_TOOLS_USER_CATEGORY_META));
            $this->assertFalse(metadata_exists('user', $user_id, LL_TOOLS_USER_STARRED_META));
            $this->assertSame([], ll_tools_teacher_class_get_student_ids($class_id));
            $this->assertSame([], ll_tools_teacher_class_get_ids_for_student($user_id));
            $this->assertSame($last_used_before, (string) $wpdb->get_var($wpdb->prepare(
                "SELECT last_used_at FROM {$session_table} WHERE user_id = %d AND session_key = %s",
                $user_id,
                (string) $parsed_token['session_key']
            )));
        } finally {
            $this->assertTrue(ll_tools_privacy_finish_user_lms_erasure($user_id, (string) $lease));
        }

        $this->assertIsArray(ll_tools_offline_app_authenticate_token($token, false));
        $this->assertTrue(ll_tools_teacher_class_add_student($class_id, $user_id));
    }

    public function test_durable_deletion_tombstone_bypasses_stale_notoptions_cache(): void
    {
        global $wpdb;

        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        $option_name = ll_tools_privacy_deleted_user_lms_cleanup_option_name($user_id);
        $this->assertFalse(ll_tools_privacy_user_lms_deletion_is_pending($user_id));
        $this->assertFalse(get_option($option_name, false));

        // Model another PHP request installing the tombstone. Its cache
        // invalidation cannot update this process's already-primed notoptions.
        $this->assertSame(1, $wpdb->insert($wpdb->options, [
            'option_name' => $option_name,
            'option_value' => maybe_serialize([
                'queued_at' => time(),
                'post_seen_at' => 0,
            ]),
            'autoload' => 'no',
        ]));

        try {
            $this->assertTrue(ll_tools_privacy_user_lms_deletion_is_pending($user_id));
            $callback_ran = false;
            $guarded = ll_tools_offline_app_run_user_data_write_locked(
                $user_id,
                static function () use (&$callback_ran): bool {
                    $callback_ran = true;
                    return true;
                }
            );
            $this->assertWPError($guarded);
            $this->assertSame('user_data_privacy_erasure_in_progress', $guarded->get_error_code());
            $this->assertFalse($callback_ran);
            $this->assertSame([], ll_tools_offline_app_create_session($user_id, [
                'device_id' => 'stale-tombstone-device',
                'profile_id' => 'stale-tombstone-profile',
            ]));
            $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM ' . ll_tools_offline_app_session_table() . ' WHERE user_id = %d',
                $user_id
            )));
            $this->assertFalse(metadata_exists('user', $user_id, LL_TOOLS_OFFLINE_APP_SESSION_META));
        } finally {
            $this->assertTrue(ll_tools_privacy_dequeue_deleted_user_lms_cleanup($user_id));
        }
    }

    public function test_guarded_user_data_mutation_discards_meta_cached_before_lock(): void
    {
        global $wpdb;

        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        $meta_key = 'll_tools_guarded_stale_meta';
        $this->assertNotFalse(update_user_meta($user_id, $meta_key, ['version' => 1]));
        $this->assertSame(['version' => 1], get_user_meta($user_id, $meta_key, true));

        // Model another request committing while this request still owns the
        // earlier nonpersistent object-cache snapshot.
        $this->assertSame(1, $wpdb->update(
            $wpdb->usermeta,
            ['meta_value' => maybe_serialize(['version' => 2])],
            ['user_id' => $user_id, 'meta_key' => $meta_key],
            ['%s'],
            ['%d', '%s']
        ));

        $fresh = ll_tools_offline_app_run_user_data_write_locked(
            $user_id,
            static fn () => get_user_meta($user_id, $meta_key, true)
        );
        $this->assertSame(['version' => 2], $fresh);

        // Prime the replacement, then model privacy deleting it from another
        // request. The next guarded callback must observe absence.
        $this->assertSame(['version' => 2], get_user_meta($user_id, $meta_key, true));
        $this->assertSame(1, $wpdb->delete(
            $wpdb->usermeta,
            ['user_id' => $user_id, 'meta_key' => $meta_key],
            ['%d', '%s']
        ));
        $missing = ll_tools_offline_app_run_user_data_write_locked(
            $user_id,
            static fn (): bool => metadata_exists('user', $user_id, $meta_key)
        );
        $this->assertFalse($missing);
        $this->assertFalse(metadata_exists('user', $user_id, $meta_key));
    }

    public function test_browser_study_writers_are_fenced_during_privacy_erasure(): void
    {
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        $fixture = $this->createOfflineSyncFixture();
        $min_words_filter = static fn (): int => 1;
        add_filter('ll_tools_quiz_min_words', $min_words_filter);
        $lease = ll_tools_privacy_begin_user_lms_erasure($user_id, 'browser-writer-fence-test');
        $this->assertIsString($lease);

        try {
            $results = [
                ll_tools_user_study_set_stars_request($user_id, [$fixture['word_id']], []),
                ll_tools_user_study_save_request(
                    $user_id,
                    $fixture['wordset_id'],
                    [$fixture['category_id']],
                    [$fixture['word_id']],
                    true
                ),
                ll_tools_user_study_save_goals_request(
                    $user_id,
                    ll_tools_default_user_study_goals(),
                    $fixture['wordset_id'],
                    [$fixture['category_id']]
                ),
                ll_tools_user_study_recommendation_request(
                    $user_id,
                    $fixture['wordset_id'],
                    [$fixture['category_id']],
                    '',
                    true
                ),
                ll_tools_user_study_queue_remove_request(
                    $user_id,
                    $fixture['wordset_id'],
                    'missing-queue-item'
                ),
            ];

            foreach ($results as $result) {
                $this->assertWPError($result);
                $this->assertSame('user_data_privacy_erasure_in_progress', $result->get_error_code());
                $this->assertTrue((bool) ($result->get_error_data()['retryable'] ?? false));
            }

            foreach ([
                LL_TOOLS_USER_WORDSET_META,
                LL_TOOLS_USER_CATEGORY_META,
                LL_TOOLS_USER_STARRED_META,
                LL_TOOLS_USER_FAST_TRANSITIONS_META,
                LL_TOOLS_USER_GOALS_META,
                LL_TOOLS_USER_RECOMMENDATION_QUEUE_META,
                LL_TOOLS_USER_LAST_RECOMMENDATION_META,
                LL_TOOLS_USER_RECOMMENDATION_DISMISSED_META,
                LL_TOOLS_USER_RECOMMENDATION_DEFERRALS_META,
            ] as $meta_key) {
                $this->assertFalse(metadata_exists('user', $user_id, $meta_key), $meta_key);
            }
        } finally {
            $this->assertTrue(ll_tools_privacy_finish_user_lms_erasure($user_id, (string) $lease));
            remove_filter('ll_tools_quiz_min_words', $min_words_filter);
        }

        $saved = ll_tools_user_study_save_request(
            $user_id,
            $fixture['wordset_id'],
            [$fixture['category_id']],
            [$fixture['word_id']],
            true
        );
        $this->assertIsArray($saved);
        $this->assertSame($fixture['wordset_id'], (int) ($saved['state']['wordset_id'] ?? 0));
    }

    public function test_word_level_star_edits_from_two_tabs_survive_settings_saves_and_retries(): void
    {
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($uid);
        $fixture = $this->createOfflineSyncFixture();
        $nonce = wp_create_nonce('ll_user_study');
        $request = function (array $post, string $action = 'll_user_study_set_star') use ($nonce): array {
            $_REQUEST = $_POST = $post + ['nonce' => $nonce];
            try {
                return $this->run_json_endpoint(static function () use ($action): void {
                    do_action('wp_ajax_' . $action);
                });
            } finally {
                $_REQUEST = $_POST = [];
            }
        };
        // These two tabs both opened with the original saved word. A click in each must survive.
        $initial = $fixture['word_id'];
        update_user_meta($uid, LL_TOOLS_USER_STARRED_META, [$initial]);
        $next = $initial + 1;
        $other = $initial + 2;
        $one = $request(['word_id' => (string) $next, 'starred' => '1']);
        $this->assertSame([$initial, $next], $one['data']['starred_word_ids']);
        $bulk = ['add_ids' => wp_json_encode([$other]), 'remove_ids' => wp_json_encode([$initial])];
        foreach ([$request($bulk), $request($bulk)] as $saved) {
            $this->assertTrue($saved['success']);
            $this->assertSame([$next, $other], $saved['data']['starred_word_ids']);
        }
        $settings = $request(['wordset_id' => $fixture['wordset_id'], 'fast_transitions' => '1'], 'll_user_study_save');
        $this->assertSame([$next, $other], $settings['data']['state']['starred_word_ids']);
        $this->assertTrue($settings['data']['state']['fast_transitions']);
        wp_cache_delete($uid, 'user_meta');
        $this->assertSame([$next, $other], ll_tools_get_user_study_state()['starred_word_ids']);
        $this->assertFalse($request(['add_ids' => '[21]', 'remove_ids' => '[21]'])['success']);
        $this->assertSame([], $request(['remove_ids' => wp_json_encode([$next, $other])])['data']['starred_word_ids']);
        $this->assertSame([], ll_tools_get_user_study_starred_word_ids($uid));
    }

    public function test_failed_or_over_capacity_star_edit_leaves_the_saved_list_intact(): void
    {
        $uid = self::factory()->user->create();
        update_user_meta($uid, LL_TOOLS_USER_STARRED_META, [101, 102]);
        $limit = static fn (): int => 2;
        add_filter('ll_tools_user_study_starred_word_ids_limit', $limit);
        try {
            $too_many = ll_tools_user_study_set_stars_request($uid, [103, 104], [101]);
            $this->assertSame('star_limit_reached', $too_many->get_error_code());
            $this->assertSame([101, 102], ll_tools_get_user_study_starred_word_ids($uid));
            $this->assertSame([102, 103], ll_tools_user_study_set_stars_request($uid, [103], [101])['starred_word_ids']);
        } finally {
            remove_filter('ll_tools_user_study_starred_word_ids_limit', $limit);
        }
        // WordPress allows a plugin to claim it handled the update even when the saved list never changed.
        $skip_write = static fn ($check, $user_id, $key) => $key === LL_TOOLS_USER_STARRED_META ? true : $check;
        add_filter('update_user_metadata', $skip_write, 10, 3);
        try {
            $failed = ll_tools_user_study_set_stars_request($uid, [104], []);
            $this->assertSame('star_save_failed', $failed->get_error_code());
            $this->assertSame([102, 103], ll_tools_get_user_study_starred_word_ids($uid));
        } finally {
            remove_filter('update_user_metadata', $skip_write);
        }
    }

    public function test_star_mutation_reads_the_other_requests_committed_change_after_priming_user_cache(): void
    {
        global $wpdb;
        $uid = self::factory()->user->create(['role' => 'subscriber']);
        update_user_meta($uid, LL_TOOLS_USER_STARRED_META, [81]);
        $this->assertSame([81], ll_tools_get_user_study_starred_word_ids($uid));
        // Another PHP worker adds 82 while this worker is waiting for the learner lock.
        $this->assertSame(1, $wpdb->update($wpdb->usermeta, ['meta_value' => maybe_serialize([81, 82])],
            ['user_id' => $uid, 'meta_key' => LL_TOOLS_USER_STARRED_META]));
        $this->assertSame([81], ll_tools_get_user_study_starred_word_ids($uid), 'The request-local cache is still stale.');
        $this->assertSame([81, 82, 83], ll_tools_user_study_set_stars_request($uid, [83], [])['starred_word_ids']);
        wp_cache_delete($uid, 'user_meta');
        $this->assertSame([81, 82, 83], ll_tools_get_user_study_starred_word_ids($uid));
    }

    public function test_guarded_user_data_mutation_does_not_run_without_lock(): void
    {
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        $callback_ran = false;
        $deny_lock = static function (string $query): string {
            return stripos($query, 'SELECT GET_LOCK(') !== false ? 'SELECT 0' : $query;
        };
        add_filter('query', $deny_lock);
        try {
            $result = ll_tools_offline_app_run_user_data_write_locked(
                $user_id,
                static function () use (&$callback_ran): bool {
                    $callback_ran = true;
                    return true;
                }
            );
        } finally {
            remove_filter('query', $deny_lock);
        }

        $this->assertWPError($result);
        $this->assertSame('user_data_mutation_lock_unavailable', $result->get_error_code());
        $this->assertSame(1, $result->get_error_data()['retry_after']);
        $this->assertSame(60, ll_tools_offline_app_user_data_write_error('user_data_privacy_erasure_in_progress')->get_error_data()['retry_after']);
        $this->assertFalse($callback_ran);
    }

    public function test_stale_offline_event_with_unknown_payload_keys_is_processed_and_acknowledged(): void
    {
        global $wpdb;

        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        $session = ll_tools_offline_app_create_session($user_id, [
            'device_id' => 'stale-journal-device',
            'profile_id' => 'stale-journal-profile',
        ]);
        $token = (string) ($session['token'] ?? '');
        $this->assertNotSame('', $token);

        $fixture = $this->createOfflineSyncFixture();
        $event_uuid = 'stale-offline-' . wp_generate_uuid4();
        $response = $this->runOfflineSyncRequest([
            'auth_token' => $token,
            'events' => wp_json_encode([[
                'event_uuid' => $event_uuid,
                'event_type' => 'word_exposure',
                'mode' => 'practice',
                'word_id' => $fixture['word_id'],
                'category_id' => $fixture['category_id'],
                'wordset_id' => $fixture['wordset_id'],
                'payload' => [
                    'recording_type' => 'question',
                    'available_recording_types' => ['question', 'sentence'],
                    'legacy_extension' => ['old' => str_repeat('x', 2000)],
                    'self_check_bucket' => 'right',
                    'device_id' => 'payload-device',
                    'profile_id' => 'payload-profile',
                ],
            ]]),
            'word_ids' => wp_json_encode([$fixture['word_id']]),
        ]);

        $this->assertTrue((bool) ($response['success'] ?? false));
        $stats = (array) (($response['data'] ?? [])['stats'] ?? []);
        $this->assertSame(1, (int) ($stats['processed'] ?? 0));
        $this->assertSame(0, (int) ($stats['invalid'] ?? -1));
        $this->assertSame(0, (int) ($stats['failed'] ?? -1));
        $this->assertSame([], array_values((array) ($stats['failed_event_uuids'] ?? [])));

        $stored_payload = json_decode((string) $wpdb->get_var($wpdb->prepare(
            'SELECT payload_json FROM ' . ll_tools_user_progress_table_names()['events'] . ' WHERE event_uuid = %s',
            $event_uuid
        )), true);
        $this->assertSame([
            'recording_type' => 'question',
            'available_recording_types' => ['question', 'sentence'],
        ], $stored_payload);
    }

    public function test_offline_app_session_table_enforces_eight_session_limit_without_rewriting_user_meta(): void
    {
        global $wpdb;
        $user_id = self::factory()->user->create();
        $tokens = [];
        for ($index = 1; $index <= 10; $index++) {
            $session = ll_tools_offline_app_create_session($user_id, [
                'device_id' => 'device-' . $index,
                'profile_id' => 'profile-' . $index,
            ]);
            $tokens[] = (string) ($session['token'] ?? '');
            usleep(1000);
        }

        $sessions = ll_tools_offline_app_sessions_for_user($user_id);
        $this->assertCount(LL_TOOLS_OFFLINE_APP_MAX_SESSIONS, $sessions);
        $this->assertNull(ll_tools_offline_app_authenticate_token($tokens[0], false));
        $this->assertNull(ll_tools_offline_app_authenticate_token($tokens[1], false));
        $this->assertIsArray(ll_tools_offline_app_authenticate_token($tokens[9], false));
        $this->assertSame('', get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true));
        $this->assertSame(
            LL_TOOLS_OFFLINE_APP_MAX_SESSIONS,
            (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM ' . ll_tools_offline_app_session_table() . ' WHERE user_id = %d',
                $user_id
            ))
        );
    }

    public function test_offline_app_legacy_sessions_import_once_with_verified_readback(): void
    {
        global $wpdb;
        $user_id = self::factory()->user->create();
        $session_key = 'legacysessionkey';
        $secret = 'LegacySecret123456789';
        update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, [
            $session_key => [
                'secret_hash' => wp_hash_password($secret),
                'created_at' => '2026-07-14 08:00:00',
                'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
                'last_used_at' => '2026-07-14 08:00:00',
                'device_id' => 'legacy-device',
                'profile_id' => 'legacy-profile',
            ],
        ]);

        $this->assertTrue(ll_tools_offline_app_import_legacy_sessions_for_user($user_id));
        $this->assertSame('', get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true));
        $auth = ll_tools_offline_app_authenticate_token(
            sprintf('llapp.%d.%s.%s', $user_id, $session_key, $secret),
            false
        );
        $this->assertIsArray($auth);
        $this->assertSame('legacy-device', (string) (($auth['session'] ?? [])['device_id'] ?? ''));
        $this->assertSame(1, (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . ll_tools_offline_app_session_table() . ' WHERE user_id = %d AND session_key = %s',
            $user_id,
            $session_key
        )));
    }

    public function test_offline_app_legacy_import_keeps_only_eight_most_recent_combined_sessions(): void
    {
        global $wpdb;
        $user_id = self::factory()->user->create();
        $table = ll_tools_offline_app_session_table();
        $expires_at = gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS);

        for ($index = 1; $index <= LL_TOOLS_OFFLINE_APP_MAX_SESSIONS; $index++) {
            $timestamp = gmdate('Y-m-d H:i:s', time() - $index * MINUTE_IN_SECONDS);
            $inserted = $wpdb->insert($table, [
                'user_id' => $user_id,
                'session_key' => 'tablesession' . $index,
                'secret_hash' => wp_hash_password('TableSecret' . $index),
                'created_at' => $timestamp,
                'expires_at' => $expires_at,
                'last_used_at' => $timestamp,
                'device_id' => '',
                'profile_id' => '',
            ], ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s']);
            $this->assertSame(1, $inserted);
        }

        $legacy_sessions = [];
        for ($index = 1; $index <= LL_TOOLS_OFFLINE_APP_MAX_SESSIONS; $index++) {
            $timestamp = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS - $index * MINUTE_IN_SECONDS);
            $legacy_sessions['legacysession' . $index] = [
                'secret_hash' => wp_hash_password('LegacySecret' . $index),
                'created_at' => $timestamp,
                'expires_at' => $expires_at,
                'last_used_at' => $timestamp,
            ];
        }
        update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $legacy_sessions);

        $this->assertTrue(ll_tools_offline_app_import_legacy_sessions_for_user($user_id));
        $this->assertSame('', get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true));
        $this->assertSame(
            LL_TOOLS_OFFLINE_APP_MAX_SESSIONS,
            (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id))
        );
        $this->assertSame(
            0,
            (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND session_key LIKE %s",
                $user_id,
                'legacysession%'
            ))
        );
    }

    public function test_offline_app_legacy_import_keeps_meta_when_existing_row_hash_conflicts(): void
    {
        global $wpdb;
        $user_id = self::factory()->user->create();
        $session_key = 'conflictsession';
        $legacy_secret = 'LegacySecret123';
        $table_secret = 'TableSecret456';
        $now = gmdate('Y-m-d H:i:s');
        $expires_at = gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS);
        update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, [
            $session_key => [
                'secret_hash' => wp_hash_password($legacy_secret),
                'created_at' => $now,
                'expires_at' => $expires_at,
                'last_used_at' => $now,
            ],
            'otherlegacysession' => [
                'secret_hash' => wp_hash_password('OtherLegacySecret789'),
                'created_at' => $now,
                'expires_at' => $expires_at,
                'last_used_at' => $now,
            ],
        ]);
        $inserted = $wpdb->insert(ll_tools_offline_app_session_table(), [
            'user_id' => $user_id,
            'session_key' => $session_key,
            'secret_hash' => wp_hash_password($table_secret),
            'created_at' => $now,
            'expires_at' => $expires_at,
            'last_used_at' => $now,
            'device_id' => '',
            'profile_id' => '',
        ], ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s']);
        $this->assertSame(1, $inserted);

        $this->assertFalse(ll_tools_offline_app_import_legacy_sessions_for_user($user_id));
        $this->assertIsArray(get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true));
        $this->assertNull(ll_tools_offline_app_authenticate_token(
            sprintf('llapp.%d.%s.%s', $user_id, $session_key, $legacy_secret),
            false
        ));
        $this->assertIsArray(ll_tools_offline_app_authenticate_token(
            sprintf('llapp.%d.%s.%s', $user_id, $session_key, $table_secret),
            false
        ));
        $this->assertNull(ll_tools_offline_app_authenticate_token(
            sprintf('llapp.%d.%s.%s', $user_id, 'otherlegacysession', 'OtherLegacySecret789'),
            false
        ));
        $this->assertTrue(ll_tools_offline_app_revoke_session($user_id, $session_key));
        $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . ll_tools_offline_app_session_table() . ' WHERE user_id = %d AND session_key = %s',
            $user_id,
            $session_key
        )));
        $preserved_legacy_sessions = get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true);
        $this->assertIsArray($preserved_legacy_sessions);
        $this->assertArrayNotHasKey($session_key, $preserved_legacy_sessions);
        $this->assertArrayHasKey('otherlegacysession', $preserved_legacy_sessions);
        $this->assertNull(ll_tools_offline_app_authenticate_token(
            sprintf('llapp.%d.%s.%s', $user_id, $session_key, $legacy_secret),
            false
        ));
        $this->assertNull(ll_tools_offline_app_authenticate_token(
            sprintf('llapp.%d.%s.%s', $user_id, $session_key, $table_secret),
            false
        ));
        $this->assertIsArray(ll_tools_offline_app_authenticate_token(
            sprintf('llapp.%d.%s.%s', $user_id, 'otherlegacysession', 'OtherLegacySecret789'),
            false
        ));
        $this->assertTrue(ll_tools_offline_app_revoke_session($user_id, 'otherlegacysession'));
        $this->assertSame('', get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true));
    }

    public function test_offline_app_schema_readiness_requires_all_runtime_indexes(): void
    {
        global $wpdb;
        $table = ll_tools_offline_app_session_table();

        $this->assertTrue(ll_tools_offline_app_session_schema_ready(true));
        $this->assertNotFalse($wpdb->query("ALTER TABLE {$table} DROP INDEX user_activity"));
        try {
            $this->assertFalse(ll_tools_offline_app_session_schema_ready(true));
        } finally {
            $this->assertTrue(ll_tools_install_offline_app_session_schema());
        }
        $this->assertTrue(ll_tools_offline_app_session_schema_ready(true));
    }

    public function test_offline_app_schema_readiness_rejects_unique_prefix_column_and_engine_drift(): void
    {
        global $wpdb;
        $table = ll_tools_offline_app_session_table();

        $this->assertNotFalse($wpdb->query("ALTER TABLE {$table} DROP INDEX user_activity, ADD UNIQUE KEY user_activity (user_id, last_used_at)"));
        try {
            $this->assertFalse(ll_tools_offline_app_session_schema_ready(true));
        } finally {
            $wpdb->query("ALTER TABLE {$table} DROP INDEX user_activity, ADD KEY user_activity (user_id, last_used_at)");
        }

        $this->assertNotFalse($wpdb->query("ALTER TABLE {$table} DROP INDEX user_session, ADD KEY user_session (user_id, session_key)"));
        try {
            $this->assertFalse(ll_tools_offline_app_session_schema_ready(true));
        } finally {
            $wpdb->query("ALTER TABLE {$table} DROP INDEX user_session, ADD UNIQUE KEY user_session (user_id, session_key)");
        }

        $this->assertNotFalse($wpdb->query("ALTER TABLE {$table} DROP INDEX user_session, ADD UNIQUE KEY user_session (user_id, session_key(12))"));
        try {
            $this->assertFalse(ll_tools_offline_app_session_schema_ready(true));
        } finally {
            $wpdb->query("ALTER TABLE {$table} DROP INDEX user_session, ADD UNIQUE KEY user_session (user_id, session_key)");
        }

        $this->assertNotFalse($wpdb->query("ALTER TABLE {$table} MODIFY session_key varchar(16) NOT NULL"));
        try {
            $this->assertFalse(ll_tools_offline_app_session_schema_ready(true));
        } finally {
            $wpdb->query("ALTER TABLE {$table} MODIFY session_key varchar(32) NOT NULL");
        }

        $this->assertNotFalse($wpdb->query("ALTER TABLE {$table} ENGINE=MyISAM"));
        try {
            $this->assertFalse(ll_tools_offline_app_session_schema_ready(true));
        } finally {
            $this->assertTrue(ll_tools_install_offline_app_session_schema());
        }
        $this->assertTrue(ll_tools_offline_app_session_schema_ready(true));
    }

    public function test_offline_app_session_cap_count_failures_roll_back_creation_and_legacy_import(): void
    {
        global $wpdb;
        $table = ll_tools_offline_app_session_table();
        $user_id = self::factory()->user->create();
        $break_count = static function (string $sql) use ($table): string {
            if (strpos($sql, "SELECT COUNT(*) FROM {$table} WHERE user_id =") !== false && strpos($sql, 'session_key') === false) {
                return "SELECT COUNT(*) FROM {$table}_missing";
            }
            return $sql;
        };

        $previous_suppress = $wpdb->suppress_errors(true);
        add_filter('query', $break_count);
        try {
            $this->assertSame([], ll_tools_offline_app_create_session($user_id));
        } finally {
            remove_filter('query', $break_count);
            $wpdb->suppress_errors($previous_suppress);
        }
        $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id)));

        $legacy_key = 'countfailurelegacy';
        $legacy = [
            $legacy_key => [
                'secret_hash' => wp_hash_password('CountFailureSecret'),
                'created_at' => gmdate('Y-m-d H:i:s'),
                'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
                'last_used_at' => gmdate('Y-m-d H:i:s'),
            ],
        ];
        update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $legacy);
        $previous_suppress = $wpdb->suppress_errors(true);
        add_filter('query', $break_count);
        try {
            $this->assertFalse(ll_tools_offline_app_import_legacy_sessions_for_user($user_id));
        } finally {
            remove_filter('query', $break_count);
            $wpdb->suppress_errors($previous_suppress);
        }
        $this->assertSame($legacy, get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true));
        $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id)));
    }

    public function test_offline_app_auth_touch_rejects_a_replaced_session_row(): void
    {
        global $wpdb;
        $user_id = self::factory()->user->create();
        $created = ll_tools_offline_app_create_session($user_id);
        $token = (string) ($created['token'] ?? '');
        $session_key = (string) ($created['session_key'] ?? '');
        $table = ll_tools_offline_app_session_table();
        $replacement_hash = wp_hash_password('ReplacementSecret123');
        $interleave = null;
        $interleave = static function (string $sql) use (&$interleave, $wpdb, $table, $user_id, $session_key, $replacement_hash): string {
            if (strpos($sql, "UPDATE `{$table}` SET") === false && strpos($sql, "UPDATE {$table} SET") === false) {
                return $sql;
            }
            if (strpos($sql, '`last_used_at`') === false && strpos($sql, 'last_used_at') === false) {
                return $sql;
            }
            remove_filter('query', $interleave);
            $wpdb->delete($table, ['user_id' => $user_id, 'session_key' => $session_key], ['%d', '%s']);
            $now = gmdate('Y-m-d H:i:s');
            $wpdb->insert($table, [
                'user_id' => $user_id,
                'session_key' => $session_key,
                'secret_hash' => $replacement_hash,
                'created_at' => $now,
                'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
                'last_used_at' => $now,
                'device_id' => '',
                'profile_id' => '',
            ], ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s']);
            add_filter('query', $interleave);
            return $sql;
        };
        add_filter('query', $interleave);
        try {
            $this->assertNull(ll_tools_offline_app_authenticate_token($token, true));
        } finally {
            remove_filter('query', $interleave);
        }
        $this->assertSame($replacement_hash, (string) $wpdb->get_var($wpdb->prepare(
            "SELECT secret_hash FROM {$table} WHERE user_id = %d AND session_key = %s",
            $user_id,
            $session_key
        )));
    }

    public function test_offline_app_hash_fenced_revoke_preserves_a_replacement_session(): void
    {
        global $wpdb;
        $user_id = self::factory()->user->create();
        $created = ll_tools_offline_app_create_session($user_id);
        $auth = ll_tools_offline_app_authenticate_token((string) ($created['token'] ?? ''), false);
        $this->assertIsArray($auth);
        $session_key = (string) ($auth['session_key'] ?? '');
        $old_hash = (string) (($auth['session'] ?? [])['secret_hash'] ?? '');
        $replacement_hash = wp_hash_password('ReplacementRevokeSecret');
        $table = ll_tools_offline_app_session_table();
        $wpdb->delete($table, ['user_id' => $user_id, 'session_key' => $session_key], ['%d', '%s']);
        $now = gmdate('Y-m-d H:i:s');
        $this->assertSame(1, $wpdb->insert($table, [
            'user_id' => $user_id,
            'session_key' => $session_key,
            'secret_hash' => $replacement_hash,
            'created_at' => $now,
            'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
            'last_used_at' => $now,
            'device_id' => '',
            'profile_id' => '',
        ], ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s']));

        $this->assertTrue(ll_tools_offline_app_revoke_session($user_id, $session_key, $old_hash));
        $this->assertSame($replacement_hash, (string) $wpdb->get_var($wpdb->prepare(
            "SELECT secret_hash FROM {$table} WHERE user_id = %d AND session_key = %s",
            $user_id,
            $session_key
        )));
    }

    public function test_offline_app_legacy_import_cas_preserves_a_concurrent_legacy_writer(): void
    {
        global $wpdb;
        $user_id = self::factory()->user->create();
        $now = gmdate('Y-m-d H:i:s');
        $raw = [
            'snapshotlegacy' => [
                'secret_hash' => wp_hash_password('SnapshotSecret'),
                'created_at' => $now,
                'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
                'last_used_at' => $now,
            ],
        ];
        $concurrent = $raw;
        $concurrent['concurrentlegacy'] = [
            'secret_hash' => wp_hash_password('ConcurrentSecret'),
            'created_at' => $now,
            'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
            'last_used_at' => $now,
        ];
        update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $raw);

        $interleave = null;
        $interleave = static function ($check, $object_id, $meta_key) use (&$interleave, $user_id, $concurrent) {
            if ((int) $object_id !== $user_id || $meta_key !== LL_TOOLS_OFFLINE_APP_SESSION_META) {
                return $check;
            }
            remove_filter('delete_user_metadata', $interleave, 10);
            update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $concurrent);
            add_filter('delete_user_metadata', $interleave, 10, 3);
            return $check;
        };
        add_filter('delete_user_metadata', $interleave, 10, 3);
        try {
            $this->assertTrue(ll_tools_offline_app_import_legacy_sessions_for_user($user_id));
        } finally {
            remove_filter('delete_user_metadata', $interleave, 10);
        }
        $this->assertSame($concurrent, get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true));
        $this->assertSame(1, (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . ll_tools_offline_app_session_table() . ' WHERE user_id = %d AND session_key = %s',
            $user_id,
            'snapshotlegacy'
        )));
    }

    public function test_offline_app_legacy_revoke_cas_preserves_a_concurrent_session(): void
    {
        $user_id = self::factory()->user->create();
        $now = gmdate('Y-m-d H:i:s');
        $target_hash = wp_hash_password('TargetSecret');
        $raw = [
            'targetlegacy' => [
                'secret_hash' => $target_hash,
                'created_at' => $now,
                'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
                'last_used_at' => $now,
            ],
        ];
        $concurrent = $raw;
        $concurrent['concurrentlegacy'] = [
            'secret_hash' => wp_hash_password('ConcurrentSecret'),
            'created_at' => $now,
            'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
            'last_used_at' => $now,
        ];
        update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $raw);

        $interleave = null;
        $interleave = static function ($check, $object_id, $meta_key) use (&$interleave, $user_id, $concurrent) {
            if ((int) $object_id !== $user_id || $meta_key !== LL_TOOLS_OFFLINE_APP_SESSION_META) {
                return $check;
            }
            remove_filter('delete_user_metadata', $interleave, 10);
            update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $concurrent);
            add_filter('delete_user_metadata', $interleave, 10, 3);
            return $check;
        };
        add_filter('delete_user_metadata', $interleave, 10, 3);
        try {
            $this->assertTrue(ll_tools_offline_app_remove_legacy_session_key($user_id, 'targetlegacy', $target_hash));
        } finally {
            remove_filter('delete_user_metadata', $interleave, 10);
        }

        $persisted = get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true);
        $this->assertIsArray($persisted);
        $this->assertArrayNotHasKey('targetlegacy', $persisted);
        $this->assertArrayHasKey('concurrentlegacy', $persisted);

        $replacement = $raw;
        $replacement['targetlegacy']['secret_hash'] = wp_hash_password('ReplacementSecret');
        update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $raw);
        $replace_interleave = null;
        $replace_interleave = static function ($check, $object_id, $meta_key) use (&$replace_interleave, $user_id, $replacement) {
            if ((int) $object_id !== $user_id || $meta_key !== LL_TOOLS_OFFLINE_APP_SESSION_META) {
                return $check;
            }
            remove_filter('delete_user_metadata', $replace_interleave, 10);
            update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $replacement);
            add_filter('delete_user_metadata', $replace_interleave, 10, 3);
            return $check;
        };
        add_filter('delete_user_metadata', $replace_interleave, 10, 3);
        try {
            $this->assertTrue(ll_tools_offline_app_remove_legacy_session_key($user_id, 'targetlegacy', $target_hash));
        } finally {
            remove_filter('delete_user_metadata', $replace_interleave, 10);
        }
        $this->assertSame($replacement, get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true));
    }

    public function test_offline_app_schema_unavailable_revoke_preserves_a_same_key_replacement(): void
    {
        $user_id = self::factory()->user->create();
        $now = gmdate('Y-m-d H:i:s');
        $old_hash = wp_hash_password('LegacyOldSecret');
        $replacement_hash = wp_hash_password('LegacyReplacementSecret');
        $raw = [
            'legacyfallback' => [
                'secret_hash' => $old_hash,
                'created_at' => $now,
                'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS),
                'last_used_at' => $now,
            ],
        ];
        $replacement = $raw;
        $replacement['legacyfallback']['secret_hash'] = $replacement_hash;
        update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $raw);

        $hide_schema = static function (string $sql): string {
            return stripos(ltrim($sql), 'SHOW TABLES LIKE') === 0 ? "SELECT ''" : $sql;
        };
        add_filter('query', $hide_schema);
        try {
            $this->assertFalse(ll_tools_offline_app_session_schema_ready(true));
        } finally {
            remove_filter('query', $hide_schema);
        }

        $interleave = null;
        $interleave = static function ($check, $object_id, $meta_key) use (&$interleave, $user_id, $replacement) {
            if ((int) $object_id !== $user_id || $meta_key !== LL_TOOLS_OFFLINE_APP_SESSION_META) {
                return $check;
            }
            remove_filter('delete_user_metadata', $interleave, 10);
            update_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, $replacement);
            add_filter('delete_user_metadata', $interleave, 10, 3);
            return $check;
        };
        add_filter('delete_user_metadata', $interleave, 10, 3);
        try {
            $this->assertTrue(ll_tools_offline_app_revoke_session(
                $user_id,
                'legacyfallback',
                $old_hash
            ));
        } finally {
            remove_filter('delete_user_metadata', $interleave, 10);
            $this->assertTrue(ll_tools_offline_app_session_schema_ready(true));
        }

        $this->assertSame($replacement, get_user_meta($user_id, LL_TOOLS_OFFLINE_APP_SESSION_META, true));
    }

    public function test_offline_app_logout_authentication_can_skip_sliding_expiry(): void
    {
        $user_id = self::factory()->user->create();
        $created = ll_tools_offline_app_create_session($user_id);
        $previous_post = $_POST;
        $_POST = ['auth_token' => (string) ($created['token'] ?? '')];
        $touch_queries = [];
        $capture = static function (string $sql) use (&$touch_queries): string {
            if (strpos($sql, 'last_used_at') !== false && strpos($sql, 'UPDATE') !== false) {
                $touch_queries[] = $sql;
            }
            return $sql;
        };
        add_filter('query', $capture);
        try {
            $auth = ll_tools_offline_app_require_authenticated_user(false);
        } finally {
            remove_filter('query', $capture);
            $_POST = $previous_post;
        }
        $this->assertIsArray($auth);
        $this->assertSame([], $touch_queries);
    }

    public function test_offline_app_logout_rate_limit_rejects_before_session_authentication(): void
    {
        global $wpdb;

        $ip = '198.51.100.73';
        $previousRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = $ip;
        $configFilter = static function (array $config): array {
            $config['token_limit'] = 1;
            $config['ip_limit'] = 100;
            return $config;
        };
        add_filter('ll_tools_offline_app_logout_throttle_config', $configFilter);

        $badTokenOne = '';
        $badTokenTwo = '';
        try {
            $user_id = self::factory()->user->create();
            $session = ll_tools_offline_app_create_session($user_id);
            $tokenParts = explode('.', (string) ($session['token'] ?? ''));
            $this->assertCount(4, $tokenParts);
            $badTokenOne = sprintf('llapp.%d.%s.badsecretone', $user_id, $tokenParts[2]);
            $badTokenTwo = sprintf('llapp.%d.%s.badsecrettwo', $user_id, $tokenParts[2]);
            $this->assertSame(
                ll_tools_offline_app_sync_token_identifier($badTokenOne),
                ll_tools_offline_app_sync_token_identifier($badTokenTwo)
            );
            ll_tools_offline_app_reset_logout_throttle($badTokenOne, $ip);

            $first = $this->runOfflineLogoutRequest($badTokenOne);
            $this->assertFalse((bool) ($first['success'] ?? true));
            $this->assertSame('Sign in required.', (string) ($first['data']['message'] ?? ''));

            $queries = [];
            $queryWatcher = static function (string $query) use (&$queries): string {
                $queries[] = $query;
                return $query;
            };
            add_filter('query', $queryWatcher);
            try {
                $second = $this->runOfflineLogoutRequest($badTokenTwo);
            } finally {
                remove_filter('query', $queryWatcher);
            }

            $this->assertFalse((bool) ($second['success'] ?? true));
            $this->assertSame('Sign in required.', (string) ($second['data']['message'] ?? ''));
            $this->assertGreaterThan(0, (int) ($second['data']['retry_after'] ?? 0));
            $this->assertArrayNotHasKey('scope', (array) ($second['data'] ?? []));
            $this->assertArrayNotHasKey('limit_type', (array) ($second['data'] ?? []));

            $querySql = implode("\n", $queries);
            $this->assertStringContainsString('ll_tools_off_logout_token_', $querySql);
            $this->assertStringNotContainsString(ll_tools_offline_app_session_table(), $querySql);
        } finally {
            ll_tools_offline_app_reset_logout_throttle($badTokenOne, $ip);
            ll_tools_offline_app_reset_logout_throttle($badTokenTwo, $ip);
            remove_filter('ll_tools_offline_app_logout_throttle_config', $configFilter);
            if ($previousRemoteAddr === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $previousRemoteAddr;
            }
        }
    }

    public function test_offline_app_logout_ip_saturation_creates_no_token_options_for_varied_secrets(): void
    {
        $ip = '198.51.100.74';
        $configFilter = static function (array $config): array {
            $config['token_limit'] = 100;
            $config['ip_limit'] = 1;
            return $config;
        };
        add_filter('ll_tools_offline_app_logout_throttle_config', $configFilter);

        $saturatingToken = '';
        $blockedTokenOne = '';
        $blockedTokenTwo = '';
        try {
            $user_id = self::factory()->user->create();
            $session = ll_tools_offline_app_create_session($user_id);
            $tokenParts = explode('.', (string) ($session['token'] ?? ''));
            $this->assertCount(4, $tokenParts);
            $saturatingToken = sprintf('llapp.%d.%s.invalidsecret', $user_id, $tokenParts[2]);
            $blockedTokenOne = sprintf('llapp.%d.blockedsession.secretone', $user_id);
            $blockedTokenTwo = sprintf('llapp.%d.blockedsession.secrettwo', $user_id);
            $blockedIdentifier = ll_tools_offline_app_sync_token_identifier($blockedTokenOne);
            $this->assertNotSame('', $blockedIdentifier);
            $this->assertSame($blockedIdentifier, ll_tools_offline_app_sync_token_identifier($blockedTokenTwo));

            ll_tools_offline_app_reset_logout_throttle($saturatingToken, $ip);
            ll_tools_offline_app_reset_logout_throttle($blockedTokenOne, $ip);

            $first = $this->runOfflineLogoutRequestForIp($saturatingToken, $ip);
            $this->assertFalse((bool) ($first['success'] ?? true));

            $blockedOne = $this->runOfflineLogoutRequestForIp($blockedTokenOne, $ip);
            $blockedTwo = $this->runOfflineLogoutRequestForIp($blockedTokenTwo, $ip);
            $this->assertFalse((bool) ($blockedOne['success'] ?? true));
            $this->assertFalse((bool) ($blockedTwo['success'] ?? true));
            $this->assertGreaterThan(0, (int) ($blockedOne['data']['retry_after'] ?? 0));
            $this->assertGreaterThan(0, (int) ($blockedTwo['data']['retry_after'] ?? 0));

            $this->assertCounterOptionsAbsent(
                ll_tools_offline_app_logout_counter_prefix('token'),
                $blockedIdentifier,
                (int) ll_tools_offline_app_logout_throttle_config()['window']
            );
        } finally {
            ll_tools_offline_app_reset_logout_throttle($saturatingToken, $ip);
            ll_tools_offline_app_reset_logout_throttle($blockedTokenOne, $ip);
            ll_tools_offline_app_reset_logout_throttle($blockedTokenTwo, $ip);
            remove_filter('ll_tools_offline_app_logout_throttle_config', $configFilter);
        }
    }

    public function test_offline_app_login_rate_limit_blocks_after_configured_attempts(): void
    {
        $ip = '203.0.113.44';
        $limit_filter = static function (): int {
            return 2;
        };
        $window_filter = static function (): int {
            return 5 * MINUTE_IN_SECONDS;
        };

        add_filter('ll_tools_offline_app_login_ip_attempt_limit', $limit_filter);
        add_filter('ll_tools_offline_app_login_ip_attempt_window', $window_filter);

        $username = 'offline_rate_' . strtolower(wp_generate_password(6, false, false));
        $email = $username . '@example.com';
        $password = 'Pass!' . wp_generate_password(12, false, false);
        $user_id = wp_create_user($username, $password, $email);
        $this->assertIsInt($user_id);

        $previous_remote_addr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = $ip;

        try {
            ll_tools_offline_app_reset_login_attempts($ip);

            $_POST = [
                'identifier' => $username,
                'password' => $password,
                'device_id' => 'rate-device',
                'profile_id' => 'rate-profile',
            ];
            $_REQUEST = $_POST;

            try {
                $first_login = $this->run_json_endpoint(static function (): void {
                    ll_tools_offline_app_login_ajax();
                });
            } finally {
                $_POST = [];
                $_REQUEST = [];
            }

            $this->assertTrue((bool) ($first_login['success'] ?? false));
            $first_login_data = is_array($first_login['data'] ?? null) ? $first_login['data'] : [];
            $this->assertNotSame('', (string) ($first_login_data['auth_token'] ?? ''));
            $this->assertSame($user_id, (int) (($first_login_data['user'] ?? [])['id'] ?? 0));
            $this->assertSame(0, (int) ll_tools_offline_app_get_login_rate_limit_status($ip)['attempts']);

            $_POST = [
                'identifier' => $username,
                'password' => 'wrong-password',
            ];
            $_REQUEST = $_POST;

            try {
                $second_login = $this->run_json_endpoint(static function (): void {
                    ll_tools_offline_app_login_ajax();
                });
            } finally {
                $_POST = [];
                $_REQUEST = [];
            }

            $this->assertFalse((bool) ($second_login['success'] ?? true));
            $this->assertSame('Invalid login.', (string) (($second_login['data'] ?? [])['message'] ?? ''));
            $limited_status = ll_tools_offline_app_get_login_rate_limit_status($ip);
            $this->assertFalse((bool) ($limited_status['limited'] ?? true));
            $this->assertSame(1, (int) ($limited_status['attempts'] ?? 0));
            $this->assertSame(2, (int) ($limited_status['limit'] ?? 0));

            $_POST = [
                'identifier' => $username,
                'password' => 'wrong-password-again',
            ];
            $_REQUEST = $_POST;

            try {
                $third_login = $this->run_json_endpoint(static function (): void {
                    ll_tools_offline_app_login_ajax();
                });
            } finally {
                $_POST = [];
                $_REQUEST = [];
            }

            $this->assertFalse((bool) ($third_login['success'] ?? true));
            $this->assertSame('Invalid login.', (string) (($third_login['data'] ?? [])['message'] ?? ''));
            $this->assertSame(2, (int) ll_tools_offline_app_get_login_rate_limit_status($ip)['attempts']);

            $_POST = [
                'identifier' => $username,
                'password' => $password,
            ];
            $_REQUEST = $_POST;

            try {
                $blocked_login = $this->run_json_endpoint(static function (): void {
                    ll_tools_offline_app_login_ajax();
                });
            } finally {
                $_POST = [];
                $_REQUEST = [];
            }

            $this->assertFalse((bool) ($blocked_login['success'] ?? true));
            $this->assertSame(
                'Too many login attempts. Please try again in a few minutes.',
                (string) (($blocked_login['data'] ?? [])['message'] ?? '')
            );
        } finally {
            ll_tools_offline_app_reset_login_attempts($ip);
            if ($previous_remote_addr === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $previous_remote_addr;
            }
            remove_filter('ll_tools_offline_app_login_ip_attempt_limit', $limit_filter);
            remove_filter('ll_tools_offline_app_login_ip_attempt_window', $window_filter);
        }
    }

    public function test_large_word_progress_continuations_read_current_rows_without_replaying_other_device_state(): void
    {
        $user = self::factory()->user->create();
        $first = ll_tools_offline_app_create_session($user, ['device_id' => 'device-one']);
        $second = ll_tools_offline_app_create_session($user, ['device_id' => 'device-two']);
        $fixture = $this->createOfflineSyncFixture();
        $ids = range(1000000, 1005000);
        $ids[] = $fixture['word_id'];
        $legacy = $this->runOfflineSyncRequest(['auth_token' => $first['token'], 'word_ids' => wp_json_encode($ids)]);
        $this->assertTrue($legacy['success']);
        $this->assertArrayNotHasKey('word_progress_page_size', $legacy['data']);
        $this->assertCount(5000, $legacy['data']['scope_word_ids']);
        $event = [
            'event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_exposure', 'mode' => 'practice',
            'word_id' => $fixture['word_id'], 'category_id' => $fixture['category_id'], 'wordset_id' => $fixture['wordset_id'],
        ];
        $state = ['wordset_id' => $fixture['wordset_id'], 'starred_word_ids' => [$fixture['word_id']], 'fast_transitions' => true];
        $write = $this->runOfflineSyncRequest([
            'auth_token' => $second['token'], 'events' => wp_json_encode([$event]), 'state' => wp_json_encode($state),
            'word_progress_version' => '1', 'word_ids' => '[]',
        ]);
        $this->assertTrue($write['success']);
        $size = $write['data']['word_progress_page_size'];
        $this->assertSame(1000, $size);
        $event['event_uuid'] = wp_generate_uuid4();
        $before = ll_tools_get_user_study_state($user);
        foreach (array_chunk($ids, $size) as $pageIds) {
            $page = $this->runOfflineSyncRequest([
                'auth_token' => $first['token'], 'word_ids' => wp_json_encode($pageIds),
                'events' => wp_json_encode([$event]), 'state' => wp_json_encode(['starred_word_ids' => [], 'fast_transitions' => false]),
            ], true);
            $this->assertTrue($page['success']);
            $this->assertSame($pageIds, $page['data']['scope_word_ids']);
            $this->assertArrayNotHasKey('stats', $page['data']);
        }
        $this->assertSame(1, $page['data']['progress_words'][$fixture['word_id']]['total_coverage']);
        $this->assertSame($before, ll_tools_get_user_study_state($user));
        global $wpdb;
        $table = ll_tools_user_progress_table_names()['words'];
        $fault = static function (string $sql) use ($table): string {
            return strpos($sql, "SELECT * FROM {$table} WHERE user_id") !== false ? 'SELECT * FROM ll_missing_readback_fixture' : $sql;
        };
        $request = ['auth_token' => $first['token'], 'word_ids' => wp_json_encode([$fixture['word_id']])];
        $previous = $wpdb->suppress_errors();
        add_filter('query', $fault);
        try {
            $interrupted = $this->runOfflineSyncRequest($request, true);
            $this->assertFalse($interrupted['success']);
            $this->assertSame('progress_readback_unavailable', $interrupted['data']['code']);
        } finally {
            remove_filter('query', $fault);
            $wpdb->suppress_errors($previous);
        }
        $retry = $this->runOfflineSyncRequest($request, true);
        $this->assertSame(1, $retry['data']['progress_words'][$fixture['word_id']]['total_coverage']);
    }

    public function test_offline_app_sync_request_throttle_limits_repeated_valid_token_responses(): void
    {
        $ip = '198.51.100.20';
        $previous_remote_addr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = $ip;

        $config_filter = static function (array $config): array {
            $config['request_limit'] = 1;
            $config['resource_unit_limit'] = 100;
            $config['ip_request_limit'] = 0;
            $config['ip_resource_unit_limit'] = 0;
            return $config;
        };
        add_filter('ll_tools_offline_app_sync_throttle_config', $config_filter);

        $token = '';

        try {
            $user_id = self::factory()->user->create();
            $this->assertIsInt($user_id);
            $session = ll_tools_offline_app_create_session($user_id);
            $token = (string) ($session['token'] ?? '');
            $this->assertNotSame('', $token);
            $fixture = $this->createOfflineSyncFixture();

            ll_tools_offline_app_reset_sync_throttle($token, $ip);

            $first = $this->runOfflineSyncRequest([
                'auth_token' => $token,
                'events' => '[]',
                'word_ids' => wp_json_encode([$fixture['word_id']]),
            ]);
            $this->assertTrue((bool) ($first['success'] ?? false));

            $second = $this->runOfflineSyncRequest([
                'auth_token' => $token,
                'events' => '[]',
                'word_ids' => wp_json_encode([$fixture['word_id']]),
            ]);
            $this->assertFalse((bool) ($second['success'] ?? true));
            $this->assertSame('rate_limited', (string) (($second['data'] ?? [])['code'] ?? ''));
            $this->assertSame('token', (string) (($second['data'] ?? [])['scope'] ?? ''));
            $this->assertSame('requests', (string) (($second['data'] ?? [])['limit_type'] ?? ''));
        } finally {
            ll_tools_offline_app_reset_sync_throttle($token, $ip);
            remove_filter('ll_tools_offline_app_sync_throttle_config', $config_filter);
            if ($previous_remote_addr === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $previous_remote_addr;
            }
        }
    }

    public function test_offline_app_sync_resource_throttle_limits_large_response_requests(): void
    {
        $ip = '198.51.100.21';
        $previous_remote_addr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = $ip;

        $config_filter = static function (array $config): array {
            $config['request_limit'] = 10;
            $config['resource_unit_limit'] = 3;
            $config['ip_request_limit'] = 0;
            $config['ip_resource_unit_limit'] = 0;
            $config['word_ids_per_unit'] = 1;
            return $config;
        };
        add_filter('ll_tools_offline_app_sync_throttle_config', $config_filter);

        $token = '';

        try {
            $user_id = self::factory()->user->create();
            $this->assertIsInt($user_id);
            $session = ll_tools_offline_app_create_session($user_id);
            $token = (string) ($session['token'] ?? '');
            $this->assertNotSame('', $token);
            $fixture = $this->createOfflineSyncFixture();
            $second_word_id = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => 'Offline Sync Resource Word',
            ]);
            wp_set_post_terms($second_word_id, [$fixture['wordset_id']], 'wordset', false);
            wp_set_post_terms($second_word_id, [$fixture['category_id']], 'word-category', false);
            update_post_meta($second_word_id, 'word_translation', 'Offline Sync Resource Translation');

            ll_tools_offline_app_reset_sync_throttle($token, $ip);

            $post = [
                'auth_token' => $token,
                'events' => '[]',
                'word_ids' => wp_json_encode([$fixture['word_id'], $second_word_id]),
            ];
            $first = $this->runOfflineSyncRequest($post);
            $this->assertTrue((bool) ($first['success'] ?? false));

            $second = $this->runOfflineSyncRequest($post);
            $this->assertFalse((bool) ($second['success'] ?? true));
            $this->assertSame('rate_limited', (string) (($second['data'] ?? [])['code'] ?? ''));
            $this->assertSame('token', (string) (($second['data'] ?? [])['scope'] ?? ''));
            $this->assertSame('resource_units', (string) (($second['data'] ?? [])['limit_type'] ?? ''));
        } finally {
            ll_tools_offline_app_reset_sync_throttle($token, $ip);
            remove_filter('ll_tools_offline_app_sync_throttle_config', $config_filter);
            if ($previous_remote_addr === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $previous_remote_addr;
            }
        }
    }

    public function test_offline_sync_resource_admission_failure_removes_refunded_request_options(): void
    {
        $token = 'llapp.3.resourcefail.secret';
        $ip = '198.51.100.28';
        $config_filter = static function (array $config): array {
            $config['request_limit'] = 10;
            $config['resource_unit_limit'] = 1;
            $config['ip_request_limit'] = 0;
            $config['ip_resource_unit_limit'] = 0;
            return $config;
        };
        add_filter('ll_tools_offline_app_sync_throttle_config', $config_filter);

        try {
            ll_tools_offline_app_reset_sync_throttle($token, $ip);
            $status = ll_tools_offline_app_check_sync_throttle($token, 2, true, $ip);

            $this->assertTrue($status['limited']);
            $this->assertSame('token', $status['scope']);
            $this->assertSame('resource_units', $status['limit_type']);

            $token_identifier = ll_tools_offline_app_sync_token_identifier($token);
            $this->assertNotSame('', $token_identifier);
            $window = (int) ll_tools_offline_app_sync_throttle_config()['window'];
            $this->assertCounterOptionsAbsent(
                ll_tools_offline_app_sync_counter_prefix('token', 'requests'),
                $token_identifier,
                $window
            );
            $this->assertCounterOptionsAbsent(
                ll_tools_offline_app_sync_counter_prefix('token', 'resource'),
                $token_identifier,
                $window
            );
        } finally {
            ll_tools_offline_app_reset_sync_throttle($token, $ip);
            remove_filter('ll_tools_offline_app_sync_throttle_config', $config_filter);
        }
    }

    public function test_offline_sync_ip_admission_precedes_token_options_for_varied_secrets(): void
    {
        $ip = '198.51.100.29';
        $first_token = 'llapp.1.first.token';
        $second_token = 'llapp.1.second.secretone';
        $second_token_variant = 'llapp.1.second.secrettwo';
        $config_filter = static function (array $config): array {
            $config['request_limit'] = 10;
            $config['resource_unit_limit'] = 100;
            $config['ip_request_limit'] = 1;
            $config['ip_resource_unit_limit'] = 100;
            return $config;
        };
        add_filter('ll_tools_offline_app_sync_throttle_config', $config_filter);

        try {
            ll_tools_offline_app_reset_sync_throttle($first_token, $ip);
            ll_tools_offline_app_reset_sync_throttle($second_token, $ip);
            $second_identifier = ll_tools_offline_app_sync_token_identifier($second_token);
            $this->assertNotSame('', $second_identifier);
            $this->assertSame($second_identifier, ll_tools_offline_app_sync_token_identifier($second_token_variant));

            $first = ll_tools_offline_app_check_sync_throttle($first_token, 1, true, $ip);
            $blocked = ll_tools_offline_app_check_sync_throttle($second_token, 1, true, $ip);
            $blocked_variant = ll_tools_offline_app_check_sync_throttle($second_token_variant, 1, true, $ip);

            $this->assertFalse($first['limited']);
            $this->assertTrue($blocked['limited']);
            $this->assertSame('ip', $blocked['scope']);
            $this->assertTrue($blocked_variant['limited']);
            $this->assertSame('ip', $blocked_variant['scope']);
            $window = (int) ll_tools_offline_app_sync_throttle_config()['window'];
            $this->assertCounterOptionsAbsent(
                ll_tools_offline_app_sync_counter_prefix('token', 'requests'),
                $second_identifier,
                $window
            );
            $this->assertCounterOptionsAbsent(
                ll_tools_offline_app_sync_counter_prefix('token', 'resource'),
                $second_identifier,
                $window
            );
        } finally {
            ll_tools_offline_app_reset_sync_throttle($first_token, $ip);
            ll_tools_offline_app_reset_sync_throttle($second_token, $ip);
            ll_tools_offline_app_reset_sync_throttle($second_token_variant, $ip);
            remove_filter('ll_tools_offline_app_sync_throttle_config', $config_filter);
        }
    }

    public function test_offline_sync_partial_ip_reservation_is_refunded_without_zero_options(): void
    {
        $first_ip = '198.51.100.30';
        $second_ip = '198.51.100.31';
        $token_one = 'llapp.2.shared.secretone';
        $token_two = 'llapp.2.shared.secrettwo';
        $config_filter = static function (array $config): array {
            $config['request_limit'] = 1;
            $config['resource_unit_limit'] = 100;
            $config['ip_request_limit'] = 10;
            $config['ip_resource_unit_limit'] = 100;
            return $config;
        };
        add_filter('ll_tools_offline_app_sync_throttle_config', $config_filter);

        try {
            ll_tools_offline_app_reset_sync_throttle($token_one, $first_ip);
            ll_tools_offline_app_reset_sync_throttle($token_two, $second_ip);

            $first = ll_tools_offline_app_check_sync_throttle($token_one, 1, true, $first_ip);
            $blocked = ll_tools_offline_app_check_sync_throttle($token_two, 1, true, $second_ip);
            $this->assertFalse($first['limited']);
            $this->assertTrue($blocked['limited']);
            $this->assertSame('token', $blocked['scope']);

            $window = (int) ll_tools_offline_app_sync_throttle_config()['window'];
            $this->assertCounterOptionsAbsent(
                ll_tools_offline_app_sync_counter_prefix('ip', 'requests'),
                $second_ip,
                $window
            );
            $this->assertCounterOptionsAbsent(
                ll_tools_offline_app_sync_counter_prefix('ip', 'resource'),
                $second_ip,
                $window
            );
        } finally {
            ll_tools_offline_app_reset_sync_throttle($token_one, $first_ip);
            ll_tools_offline_app_reset_sync_throttle($token_two, $second_ip);
            remove_filter('ll_tools_offline_app_sync_throttle_config', $config_filter);
        }
    }

    public function test_offline_auth_tokens_are_byte_bounded_before_validation_or_throttle_hashing(): void
    {
        $valid_shape = 'llapp.1.' . str_repeat('a', 32) . '.' . str_repeat('B', 64);
        $alternate_secret = 'llapp.1.' . str_repeat('a', 32) . '.' . str_repeat('C', 64);
        $oversized = str_repeat('x', ll_tools_offline_app_auth_token_max_bytes() + 1);

        $this->assertSame($valid_shape, ll_tools_offline_app_normalize_auth_token($valid_shape));
        $this->assertNotSame('', ll_tools_offline_app_sync_token_identifier($valid_shape));
        $this->assertSame(
            ll_tools_offline_app_sync_token_identifier($valid_shape),
            ll_tools_offline_app_sync_token_identifier($alternate_secret)
        );
        $this->assertSame('', ll_tools_offline_app_sync_token_identifier('malformed-token'));
        $this->assertSame('', ll_tools_offline_app_normalize_auth_token($oversized));
        $this->assertSame('', ll_tools_offline_app_sync_token_identifier($oversized));
        $this->assertNull(ll_tools_offline_app_authenticate_token($oversized, false));

        $previous_post = $_POST;
        try {
            $_POST = ['auth_token' => $oversized];
            $this->assertSame('', ll_tools_offline_app_request_auth_token());
        } finally {
            $_POST = $previous_post;
        }
    }

    public function test_malformed_offline_tokens_reserve_only_ip_scopes(): void
    {
        $sync_ip = '198.51.100.32';
        $logout_ip = '198.51.100.33';
        $sync_config_filter = static function (array $config): array {
            $config['request_limit'] = 10;
            $config['resource_unit_limit'] = 100;
            $config['ip_request_limit'] = 10;
            $config['ip_resource_unit_limit'] = 100;
            return $config;
        };
        $logout_config_filter = static function (array $config): array {
            $config['token_limit'] = 10;
            $config['ip_limit'] = 10;
            return $config;
        };
        add_filter('ll_tools_offline_app_sync_throttle_config', $sync_config_filter);
        add_filter('ll_tools_offline_app_logout_throttle_config', $logout_config_filter);

        $queries = [];
        $query_watcher = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };
        add_filter('query', $query_watcher);
        try {
            ll_tools_offline_app_reset_sync_throttle('', $sync_ip);
            ll_tools_offline_app_reset_logout_throttle('', $logout_ip);
            $queries = [];

            $sync = ll_tools_offline_app_reserve_sync_throttle('malformed-token', 1, $sync_ip);
            $logout = ll_tools_offline_app_reserve_logout_throttle('malformed-token', $logout_ip);
            $this->assertFalse($sync['limited']);
            $this->assertFalse($logout['limited']);

            $query_sql = implode("\n", $queries);
            $this->assertStringContainsString('ll_tools_off_sync_ip_', $query_sql);
            $this->assertStringContainsString('ll_tools_off_logout_ip_', $query_sql);
            $this->assertStringNotContainsString('ll_tools_off_sync_token_', $query_sql);
            $this->assertStringNotContainsString('ll_tools_off_logout_token_', $query_sql);

            ll_tools_offline_app_sync_refund_reservations((array) ($sync['ip'] ?? []));
            ll_tools_offline_app_refund_logout_throttle($logout);
        } finally {
            remove_filter('query', $query_watcher);
            ll_tools_offline_app_reset_sync_throttle('', $sync_ip);
            ll_tools_offline_app_reset_logout_throttle('', $logout_ip);
            remove_filter('ll_tools_offline_app_sync_throttle_config', $sync_config_filter);
            remove_filter('ll_tools_offline_app_logout_throttle_config', $logout_config_filter);
        }
    }

    public function test_offline_app_sync_ip_throttle_limits_repeated_bad_tokens(): void
    {
        $ip = '198.51.100.22';
        $previous_remote_addr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = $ip;

        $config_filter = static function (array $config): array {
            $config['request_limit'] = 0;
            $config['resource_unit_limit'] = 0;
            $config['ip_request_limit'] = 1;
            $config['ip_resource_unit_limit'] = 100;
            return $config;
        };
        add_filter('ll_tools_offline_app_sync_throttle_config', $config_filter);

        $bad_token_one = '';
        $bad_token_two = '';

        try {
            $user_id = self::factory()->user->create();
            $this->assertIsInt($user_id);
            $session = ll_tools_offline_app_create_session($user_id);
            $token = (string) ($session['token'] ?? '');
            $this->assertNotSame('', $token);
            $token_parts = explode('.', $token);
            $this->assertCount(4, $token_parts);
            $bad_token_one = sprintf('llapp.%d.%s.badsecret1', $user_id, $token_parts[2]);
            $bad_token_two = sprintf('llapp.%d.%s.badsecret2', $user_id, $token_parts[2]);

            ll_tools_offline_app_reset_sync_throttle($bad_token_one, $ip);
            ll_tools_offline_app_reset_sync_throttle($bad_token_two, $ip);

            $first = $this->runOfflineSyncRequest([
                'auth_token' => $bad_token_one,
                'events' => '[]',
                'word_ids' => '[]',
            ]);
            $this->assertFalse((bool) ($first['success'] ?? true));
            $this->assertSame('Sign in required.', (string) (($first['data'] ?? [])['message'] ?? ''));

            $second = $this->runOfflineSyncRequest([
                'auth_token' => $bad_token_two,
                'events' => '[]',
                'word_ids' => '[]',
            ]);
            $this->assertFalse((bool) ($second['success'] ?? true));
            $this->assertSame('rate_limited', (string) (($second['data'] ?? [])['code'] ?? ''));
            $this->assertSame('ip', (string) (($second['data'] ?? [])['scope'] ?? ''));
            $this->assertSame('requests', (string) (($second['data'] ?? [])['limit_type'] ?? ''));
        } finally {
            ll_tools_offline_app_reset_sync_throttle($bad_token_one, $ip);
            ll_tools_offline_app_reset_sync_throttle($bad_token_two, $ip);
            remove_filter('ll_tools_offline_app_sync_throttle_config', $config_filter);
            if ($previous_remote_addr === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $previous_remote_addr;
            }
        }
    }

    public function test_offline_app_sync_rejects_oversized_payload_before_authentication(): void
    {
        $max_payload_filter = static function (): int {
            return 64;
        };
        add_filter('ll_tools_offline_app_sync_payload_max_bytes', $max_payload_filter);

        try {
            $response = $this->runOfflineSyncRequest([
                'auth_token' => 'not-a-valid-token',
                'events' => str_repeat('x', 128),
                'word_ids' => '[]',
            ]);

            $this->assertFalse((bool) ($response['success'] ?? true));
            $this->assertSame('payload_too_large', (string) (($response['data'] ?? [])['code'] ?? ''));
            $this->assertNotSame('Sign in required.', (string) (($response['data'] ?? [])['message'] ?? ''));
        } finally {
            remove_filter('ll_tools_offline_app_sync_payload_max_bytes', $max_payload_filter);
        }
    }

    public function test_offline_app_sync_rejects_more_than_200_events_before_authentication(): void
    {
        $queries = [];
        $queryWatcher = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };
        add_filter('query', $queryWatcher);

        try {
            $response = $this->runOfflineSyncRequest([
                'auth_token' => 'llapp.999999.fakekey.fakesecret',
                'events' => wp_json_encode(array_fill(0, 201, [])),
                'word_ids' => '[]',
            ]);
        } finally {
            remove_filter('query', $queryWatcher);
        }

        $this->assertFalse((bool) ($response['success'] ?? true));
        $this->assertSame('payload_too_large', (string) ($response['data']['code'] ?? ''));
        $querySql = implode("\n", $queries);
        $this->assertStringNotContainsString(ll_tools_offline_app_session_table(), $querySql);
        $this->assertStringNotContainsString('ll_tools_off_sync_', $querySql);
    }

    public function test_state_only_sync_remains_available_while_event_sync_fails_before_state_write(): void
    {
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        $session = ll_tools_offline_app_create_session($user_id, [
            'device_id' => 'state-only-engine-test',
            'profile_id' => 'state-only-engine-test',
        ]);
        $token = (string) ($session['token'] ?? '');
        $this->assertNotSame('', $token);

        $engine_filter = static function (string $engine, string $table_key): string {
            return $table_key === 'usermeta' ? 'MyISAM' : $engine;
        };
        $disable_error_log = static function (): bool {
            return false;
        };
        delete_option(LL_TOOLS_USER_PROGRESS_CORE_ENGINE_OPTION);
        add_filter('ll_tools_user_progress_core_table_engine', $engine_filter, 10, 2);
        add_filter('ll_tools_user_progress_log_core_engine_diagnostic', $disable_error_log);
        try {
            $this->assertFalse((bool) ll_tools_user_progress_core_engine_status(true)['ready']);

            $state_only = $this->runOfflineSyncRequest([
                'auth_token' => $token,
                'events' => '[]',
                'word_ids' => '[]',
                'state' => wp_json_encode([
                    'wordset_id' => 0,
                    'category_ids' => [],
                    'starred_word_ids' => [],
                    'fast_transitions' => true,
                ]),
            ]);
            $this->assertTrue((bool) ($state_only['success'] ?? false));
            $this->assertSame(0, (int) (($state_only['data']['stats'] ?? [])['received'] ?? -1));
            $this->assertTrue((bool) ll_tools_get_user_study_state($user_id)['fast_transitions']);

            $event_sync = $this->runOfflineSyncRequest([
                'auth_token' => $token,
                'events' => wp_json_encode([[
                    'event_uuid' => wp_generate_uuid4(),
                    'event_type' => 'category_study',
                    'mode' => 'practice',
                    'category_id' => 987654,
                    'payload' => ['units' => 1],
                ]]),
                'word_ids' => '[]',
                'state' => wp_json_encode([
                    'wordset_id' => 0,
                    'category_ids' => [],
                    'starred_word_ids' => [],
                    'fast_transitions' => false,
                ]),
            ]);
            $this->assertFalse((bool) ($event_sync['success'] ?? true));
            $this->assertSame(
                'progress_transactional_engine_unavailable',
                (string) (($event_sync['data'] ?? [])['code'] ?? '')
            );
            $this->assertTrue(
                (bool) ll_tools_get_user_study_state($user_id)['fast_transitions'],
                'The event preflight must fail before the accompanying state payload is persisted.'
            );
        } finally {
            remove_filter('ll_tools_user_progress_log_core_engine_diagnostic', $disable_error_log);
            remove_filter('ll_tools_user_progress_core_table_engine', $engine_filter, 10);
            delete_option(LL_TOOLS_USER_PROGRESS_CORE_ENGINE_OPTION);
            $this->assertTrue((bool) ll_tools_user_progress_core_engine_status(true)['ready']);
        }
    }

    public function test_offline_event_sync_schema_unavailable_fails_before_state_or_ledger_write(): void
    {
        global $wpdb;

        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        $session = ll_tools_offline_app_create_session($user_id, [
            'device_id' => 'state-only-schema-test',
            'profile_id' => 'state-only-schema-test',
        ]);
        $token = (string) ($session['token'] ?? '');
        $event_uuid = 'offline-schema-' . wp_generate_uuid4();
        $this->assertNotSame('', $token);

        delete_option(LL_TOOLS_USER_PROGRESS_VERIFIED_VERSION_OPTION);
        try {
            $this->assertFalse((bool) ll_tools_user_progress_runtime_schema_status()['ready']);

            $state_only = $this->runOfflineSyncRequest([
                'auth_token' => $token,
                'events' => '[]',
                'word_ids' => '[]',
                'state' => wp_json_encode([
                    'wordset_id' => 0,
                    'category_ids' => [],
                    'starred_word_ids' => [],
                    'fast_transitions' => true,
                ]),
            ]);
            $this->assertTrue((bool) ($state_only['success'] ?? false));
            $this->assertTrue((bool) ll_tools_get_user_study_state($user_id)['fast_transitions']);

            $event_sync = $this->runOfflineSyncRequest([
                'auth_token' => $token,
                'events' => wp_json_encode([[
                    'event_uuid' => $event_uuid,
                    'event_type' => 'category_study',
                    'mode' => 'practice',
                    'category_id' => 987655,
                    'payload' => ['units' => 1],
                ]]),
                'word_ids' => '[]',
                'state' => wp_json_encode([
                    'wordset_id' => 0,
                    'category_ids' => [],
                    'starred_word_ids' => [],
                    'fast_transitions' => false,
                ]),
            ]);

            $this->assertFalse((bool) ($event_sync['success'] ?? true));
            $this->assertSame('progress_schema_unavailable', (string) (($event_sync['data'] ?? [])['code'] ?? ''));
            $this->assertTrue((bool) (($event_sync['data'] ?? [])['retryable'] ?? false));
            $this->assertSame(
                [$event_uuid],
                array_values((array) (($event_sync['data']['stats'] ?? [])['failed_event_uuids'] ?? []))
            );
            $this->assertTrue(
                (bool) ll_tools_get_user_study_state($user_id)['fast_transitions'],
                'The schema preflight must fail before the accompanying state payload is persisted.'
            );

            $events_table = ll_tools_user_progress_table_names()['events'];
            $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$events_table} WHERE event_uuid = %s",
                $event_uuid
            )));
            $this->assertSame([], ll_tools_get_user_category_progress($user_id));
        } finally {
            delete_transient(LL_TOOLS_USER_PROGRESS_SCHEMA_RETRY_TRANSIENT);
            $this->assertTrue(ll_tools_install_user_progress_schema());
        }
    }

    private function createOfflineSyncFixture(): array
    {
        $wordset = wp_insert_term('Offline Sync Wordset ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);
        $wordset_id = (int) $wordset['term_id'];

        $category = wp_insert_term('Offline Sync Category ' . wp_generate_password(6, false), 'word-category');
        $this->assertFalse(is_wp_error($category));
        $this->assertIsArray($category);
        $category_id = (int) $category['term_id'];
        $effective_category_id = $category_id;
        if (function_exists('ll_tools_get_effective_category_id_for_wordset')) {
            $resolved_category_id = (int) ll_tools_get_effective_category_id_for_wordset($category_id, $wordset_id, true);
            if ($resolved_category_id > 0) {
                $effective_category_id = $resolved_category_id;
            }
        }
        update_term_meta($category_id, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');

        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Offline Sync Word',
        ]);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset', false);
        wp_set_post_terms($word_id, [$category_id], 'word-category', false);
        update_post_meta($word_id, 'word_translation', 'Offline Sync Translation');

        return [
            'wordset_id' => $wordset_id,
            'category_id' => $category_id,
            'effective_category_id' => $effective_category_id,
            'word_id' => $word_id,
        ];
    }

    private function runOfflineSyncRequest(array $post, bool $wordPage = false): array
    {
        $_POST = $post;
        $_REQUEST = $post;

        try {
            return $this->run_json_endpoint(static function () use ($wordPage): void {
                if ($wordPage) {
                    ll_tools_offline_app_word_progress_page_ajax();
                } else {
                    ll_tools_offline_app_sync_ajax();
                }
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }
    }

    private function runOfflineLogoutRequest(string $token): array
    {
        $_POST = ['auth_token' => $token];
        $_REQUEST = $_POST;

        try {
            return $this->run_json_endpoint(static function (): void {
                ll_tools_offline_app_logout_ajax();
            });
        } finally {
            $_POST = [];
            $_REQUEST = [];
        }
    }

    private function runOfflineLogoutRequestForIp(string $token, string $ip): array
    {
        $previousRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = $ip;
        try {
            return $this->runOfflineLogoutRequest($token);
        } finally {
            if ($previousRemoteAddr === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $previousRemoteAddr;
            }
        }
    }

    private function assertCounterOptionsAbsent(string $prefix, string $identifier, int $window): void
    {
        $names = ll_tools_public_ajax_counter_option_names($prefix, $identifier, $window);
        $this->assertFalse(get_option($names['value'], false), $names['value'] . ' should not exist.');
        $this->assertFalse(get_option($names['timeout'], false), $names['timeout'] . ' should not exist.');
    }

    private function run_json_endpoint(callable $callback): array
    {
        $die_handler = static function (): void {
            throw new RuntimeException('wp_die');
        };
        $die_filter = static function () use ($die_handler) {
            return $die_handler;
        };
        $die_ajax_filter = static function () use ($die_handler) {
            return $die_handler;
        };
        $doing_ajax_filter = static function (): bool {
            return true;
        };

        add_filter('wp_die_handler', $die_filter);
        add_filter('wp_die_ajax_handler', $die_ajax_filter);
        add_filter('wp_doing_ajax', $doing_ajax_filter);
        $headers_before = function_exists('headers_list') ? headers_list() : [];

        ob_start();
        try {
            $callback();
        } catch (RuntimeException $e) {
            $this->assertSame('wp_die', $e->getMessage());
        } finally {
            $output = (string) ob_get_clean();
            remove_filter('wp_die_handler', $die_filter);
            remove_filter('wp_die_ajax_handler', $die_ajax_filter);
            remove_filter('wp_doing_ajax', $doing_ajax_filter);
        }

        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, 'Expected JSON response payload.');
        $status = 0;
        if (function_exists('headers_list')) {
            $headers_after = headers_list();
            $new_headers = array_values(array_diff($headers_after, $headers_before));
            foreach ($new_headers as $header_line) {
                if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', (string) $header_line, $matches)) {
                    $status = (int) $matches[1];
                    break;
                }
                if (preg_match('/^Status:\s+(\d{3})\b/', (string) $header_line, $matches)) {
                    $status = (int) $matches[1];
                    break;
                }
            }
        }
        if ($status === 0) {
            $status = (int) http_response_code();
        }
        $decoded['status'] = $status;
        return $decoded;
    }
}
