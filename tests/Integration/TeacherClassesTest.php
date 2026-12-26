<?php
declare(strict_types=1);

final class TeacherClassesTest extends LL_Tools_TestCase
{
    private int $default_wordset_id = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->default_wordset_id = $this->createWordset('Teacher Classes Default Wordset');
    }

    public function test_teacher_role_has_expected_caps(): void
    {
        ll_tools_register_or_refresh_teacher_role();

        $role = get_role('ll_tools_teacher');
        $this->assertNotNull($role);
        $this->assertTrue($role->has_cap('read'));
        $this->assertTrue($role->has_cap('view_ll_tools'));
        $this->assertTrue($role->has_cap(ll_tools_get_teacher_manage_classes_capability()));
        $this->assertTrue($role->has_cap(ll_tools_get_teacher_view_progress_capability()));
    }

    public function test_class_memberships_are_exported_and_erased_from_both_sides(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();
        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'display_name' => 'Privacy Teacher',
        ]);
        $learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'class-privacy@example.org',
        ]);
        $class_id = ll_tools_teacher_class_create($teacher_id, 'Privacy Class', $this->default_wordset_id);
        $this->assertIsInt($class_id);
        $this->assertTrue(ll_tools_teacher_class_add_student((int) $class_id, $learner_id));

        $export = ll_tools_privacy_export_class_memberships('class-privacy@example.org');
        $this->assertTrue((bool) ($export['done'] ?? false));
        $this->assertCount(1, (array) ($export['data'] ?? []));
        $export_item = (array) (($export['data'] ?? [])[0] ?? []);
        $this->assertSame('ll-tools-class-membership-' . $class_id, (string) ($export_item['item_id'] ?? ''));
        $this->assertStringContainsString('Privacy Class', wp_json_encode($export_item));
        $this->assertStringContainsString('Privacy Teacher', wp_json_encode($export_item));

        $this->assertTrue(ll_tools_privacy_delete_user_personal_data($learner_id));
        $this->assertSame([], ll_tools_teacher_class_get_ids_for_student($learner_id));
        $this->assertSame([], ll_tools_teacher_class_get_student_ids((int) $class_id));
    }

    public function test_privacy_membership_scan_ignores_serialized_index_false_positive(): void
    {
        $learner_id = self::factory()->user->create(['role' => 'subscriber']);
        $unrelated_class_id = (int) self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => 'Unrelated indexed roster',
        ]);
        $real_class_id = (int) self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => 'One-sided real roster',
        ]);
        $unrelated_roster = [$learner_id => 999999999];
        update_post_meta(
            $unrelated_class_id,
            LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META,
            $unrelated_roster
        );
        update_post_meta(
            $real_class_id,
            LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META,
            [$learner_id]
        );
        $this->assertFalse(metadata_exists('user', $learner_id, LL_TOOLS_STUDENT_CLASS_IDS_META));

        $result = ll_tools_privacy_delete_user_personal_data_verified($learner_id);

        $this->assertIsArray($result);
        $this->assertSame([999999999], ll_tools_teacher_class_get_student_ids($unrelated_class_id));
        $this->assertSame([], ll_tools_teacher_class_get_student_ids($real_class_id));
    }

    public function test_membership_mutations_roll_back_both_sides_when_either_meta_write_is_retained(): void
    {
        $learner_id = self::factory()->user->create(['role' => 'subscriber']);
        $class_id = (int) self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => 'Membership rollback class',
        ]);

        $block_roster_write = static function ($check, int $object_id, string $meta_key) use ($class_id) {
            return $object_id === $class_id && $meta_key === LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META
                ? false
                : $check;
        };
        add_filter('update_post_metadata', $block_roster_write, 10, 3);
        try {
            $this->assertFalse(ll_tools_teacher_class_add_student($class_id, $learner_id));
        } finally {
            remove_filter('update_post_metadata', $block_roster_write, 10);
        }
        $this->assertSame([], ll_tools_teacher_class_get_student_ids($class_id));
        $this->assertSame([], ll_tools_teacher_class_get_ids_for_student($learner_id));

        $this->assertTrue(ll_tools_teacher_class_add_student($class_id, $learner_id));
        $block_learner_meta_delete = static function ($check, int $object_id, string $meta_key) use ($learner_id) {
            return $object_id === $learner_id && $meta_key === LL_TOOLS_STUDENT_CLASS_IDS_META
                ? false
                : $check;
        };
        add_filter('delete_user_metadata', $block_learner_meta_delete, 10, 3);
        try {
            $result = ll_tools_teacher_class_remove_student($class_id, $learner_id);
        } finally {
            remove_filter('delete_user_metadata', $block_learner_meta_delete, 10);
        }

        $this->assertWPError($result);
        $this->assertSame('remove_failed', $result->get_error_code());
        $this->assertSame([$learner_id], ll_tools_teacher_class_get_student_ids($class_id));
        $this->assertSame([$class_id], ll_tools_teacher_class_get_ids_for_student($learner_id));
    }

    public static function membershipReadFailureCases(): array
    {
        return [
            'class source read' => ['post', false],
            'learner source read' => ['user', false],
            'empty class verification read' => ['post', true],
            'empty learner verification read' => ['user', true],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('membershipReadFailureCases')]
    public function test_membership_read_failure_preserves_both_sides_and_allows_retry(
        string $meta_type,
        bool $verification
    ): void {
        global $wpdb;

        $learner_id = self::factory()->user->create(['role' => 'subscriber']);
        $peer_id = self::factory()->user->create(['role' => 'subscriber']);
        $class_id = (int) self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => 'Membership source failure class',
        ]);
        $other_class_id = (int) self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => 'Unrelated membership',
        ]);
        if (!$verification || $meta_type === 'user') {
            $this->assertTrue(ll_tools_teacher_class_add_student($class_id, $peer_id));
        }
        if (!$verification || $meta_type === 'post') {
            $this->assertTrue(ll_tools_teacher_class_add_student($other_class_id, $learner_id));
        }
        if ($verification) {
            $this->assertTrue(ll_tools_teacher_class_add_student($class_id, $learner_id));
        }

        $roster_before = ll_tools_teacher_class_get_student_ids($class_id);
        $classes_before = ll_tools_teacher_class_get_ids_for_student($learner_id);
        $object_id = $meta_type === 'post' ? $class_id : $learner_id;
        $meta_key = $meta_type === 'post'
            ? LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META
            : LL_TOOLS_STUDENT_CLASS_IDS_META;
        $table = $meta_type === 'post' ? $wpdb->postmeta : $wpdb->usermeta;
        $column = $meta_type . '_id';
        $after_writes = false;
        $armed = false;
        $injected = false;
        $observe_user_write = static function ($meta_id, int $user_id, string $key) use (
            $learner_id,
            &$after_writes
        ): void {
            if ($user_id === $learner_id && $key === LL_TOOLS_STUDENT_CLASS_IDS_META) {
                $after_writes = true;
            }
        };
        $arm_read = static function ($check, int $id, string $key) use (
            $object_id,
            $meta_key,
            $verification,
            &$after_writes,
            &$armed
        ) {
            if ($id === $object_id && $key === $meta_key && (!$verification || $after_writes)) {
                $armed = true;
            }
            return $check;
        };
        $fail_read = static function (string $query) use ($table, $column, $object_id, &$armed, &$injected): string {
            if ($armed && !$injected && stripos($query, 'SELECT') === 0
                && stripos($query, 'FROM ' . $table . ' ') !== false
                && preg_match('/\\b' . $column . '\\s+IN\\s*\\(\\s*' . $object_id . '\\s*\\)/i', $query) === 1
            ) {
                $injected = true;
                return 'SELECT * FROM ll_tools_test_missing_membership_source';
            }
            return $query;
        };
        add_filter('get_' . $meta_type . '_metadata', $arm_read, 10, 3);
        add_filter('query', $fail_read);
        add_action('updated_user_meta', $observe_user_write, 10, 3);
        add_action('deleted_user_meta', $observe_user_write, 10, 3);
        $was_suppressed = $wpdb->suppress_errors(true);
        try {
            $result = ll_tools_teacher_class_mutate_student_membership($class_id, $learner_id, !$verification);
        } finally {
            $wpdb->suppress_errors($was_suppressed);
            remove_filter('get_' . $meta_type . '_metadata', $arm_read, 10);
            remove_filter('query', $fail_read);
            remove_action('updated_user_meta', $observe_user_write, 10);
            remove_action('deleted_user_meta', $observe_user_write, 10);
        }

        $this->assertTrue($injected, 'The production membership read must reach the injected database failure.');
        $this->assertFalse($result);
        $this->assertSame($roster_before, ll_tools_teacher_class_get_student_ids($class_id));
        $this->assertSame($classes_before, ll_tools_teacher_class_get_ids_for_student($learner_id));
        $this->assertTrue(ll_tools_teacher_class_mutate_student_membership($class_id, $learner_id, !$verification));
        $expected_roster = $verification
            ? array_values(array_diff($roster_before, [$learner_id]))
            : ll_tools_teacher_class_normalize_ids(array_merge($roster_before, [$learner_id]));
        $expected_classes = $verification
            ? array_values(array_diff($classes_before, [$class_id]))
            : ll_tools_teacher_class_normalize_ids(array_merge($classes_before, [$class_id]));
        $this->assertSame($expected_roster, ll_tools_teacher_class_get_student_ids($class_id));
        $this->assertSame($expected_classes, ll_tools_teacher_class_get_ids_for_student($learner_id));
    }

    public function test_privacy_fence_blocks_class_add_remove_and_delete_until_released(): void
    {
        $learner_id = self::factory()->user->create(['role' => 'subscriber']);
        $class_id = (int) self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => 'Membership fence class',
        ]);

        $add_lease = ll_tools_privacy_begin_user_lms_erasure($learner_id, 'class-add-fence-test');
        $this->assertIsString($add_lease);
        try {
            $this->assertFalse(ll_tools_teacher_class_add_student($class_id, $learner_id));
            $this->assertSame([], ll_tools_teacher_class_get_student_ids($class_id));
            $this->assertSame([], ll_tools_teacher_class_get_ids_for_student($learner_id));
        } finally {
            $this->assertTrue(ll_tools_privacy_finish_user_lms_erasure($learner_id, (string) $add_lease));
        }

        $this->assertTrue(ll_tools_teacher_class_add_student($class_id, $learner_id));
        $remove_lease = ll_tools_privacy_begin_user_lms_erasure($learner_id, 'class-remove-fence-test');
        $this->assertIsString($remove_lease);
        try {
            $remove_result = ll_tools_teacher_class_remove_student($class_id, $learner_id);
            $delete_result = ll_tools_teacher_class_delete($class_id);
            $this->assertWPError($remove_result);
            $this->assertSame('remove_failed', $remove_result->get_error_code());
            $this->assertWPError($delete_result);
            $this->assertSame('delete_membership_failed', $delete_result->get_error_code());
            $this->assertTrue(ll_tools_teacher_class_exists($class_id));
            $this->assertSame([$learner_id], ll_tools_teacher_class_get_student_ids($class_id));
            $this->assertSame([$class_id], ll_tools_teacher_class_get_ids_for_student($learner_id));
        } finally {
            $this->assertTrue(ll_tools_privacy_finish_user_lms_erasure($learner_id, (string) $remove_lease));
        }

        $delete_result = ll_tools_teacher_class_delete($class_id);
        $this->assertIsArray($delete_result);
        $this->assertFalse(ll_tools_teacher_class_exists($class_id));
        $this->assertSame([], ll_tools_teacher_class_get_ids_for_student($learner_id));
    }

    public function test_user_deletion_unlinks_teacher_class_membership(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();
        $teacher_id = self::factory()->user->create(['role' => 'll_tools_teacher']);
        $learner_id = self::factory()->user->create(['role' => 'll_tools_learner']);
        $class_id = ll_tools_teacher_class_create($teacher_id, 'Deleted Learner Class', $this->default_wordset_id);
        $this->assertIsInt($class_id);
        $this->assertTrue(ll_tools_teacher_class_add_student((int) $class_id, $learner_id));

        if (!function_exists('wp_delete_user')) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }
        $this->assertTrue(wp_delete_user($learner_id));

        $this->assertSame([], ll_tools_teacher_class_get_student_ids((int) $class_id));
    }

    public function test_signup_invite_enables_registration_when_public_signup_is_disabled(): void
    {
        ll_tools_register_or_refresh_teacher_role();

        update_option('ll_allow_learner_self_registration', 0);
        update_option('users_can_register', 0);

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher@example.org',
        ]);
        $class_id = ll_tools_teacher_class_create($teacher_id, 'Invite Only Class');
        $this->assertIsInt($class_id);

        $token = ll_tools_teacher_class_build_invite_token((int) $class_id, ['mode' => 'signup']);
        $this->assertNotSame('', $token);

        $original_get = $_GET;
        $original_request = $_REQUEST;

        $original_post = $_POST;
        $_GET[LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG] = $token;
        $_REQUEST[LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG] = $token;
        ll_tools_teacher_class_reset_invite_request_context();

        try {
            $this->assertTrue(ll_tools_is_learner_self_registration_available());
            $this->assertTrue(ll_tools_teacher_class_current_request_allows_signup_registration());
            unset($_GET[LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG], $_REQUEST[LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG]);
            ll_tools_teacher_class_reset_invite_request_context();
            $_POST['redirect_to'] = add_query_arg(LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG, $token, home_url('/'));
            $this->assertTrue(ll_tools_is_learner_self_registration_available());
            $existing = ll_tools_teacher_class_build_invite_token((int) $class_id, ['mode' => 'existing', 'email' => 'assigned@example.org']);
            $this->assertNotSame('', $existing);
            $_POST['redirect_to'] = add_query_arg(LL_TOOLS_TEACHER_CLASS_INVITE_QUERY_ARG, $existing, home_url('/'));
            $this->assertFalse(ll_tools_is_learner_self_registration_available());
        } finally {
            $_POST = $original_post;
            $_GET = $original_get;
            $_REQUEST = $original_request;
            ll_tools_teacher_class_reset_invite_request_context();
        }
    }

    public function test_accepting_signup_invite_adds_learner_to_class_memberships(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher@example.org',
        ]);
        $learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'learner@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Beginner Class');
        $this->assertIsInt($class_id);

        $token = ll_tools_teacher_class_build_invite_token((int) $class_id, ['mode' => 'signup']);
        $result = ll_tools_teacher_class_accept_invite_for_user($token, $learner_id);

        $this->assertIsArray($result);
        $this->assertFalse($result['already_member']);
        $this->assertTrue(ll_tools_teacher_class_user_is_student((int) $class_id, $learner_id));
        $this->assertSame(
            [(int) $class_id],
            ll_tools_teacher_class_get_ids_for_student($learner_id)
        );
    }

    public function test_manual_assignment_adds_learner_to_class_memberships(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-manual@example.org',
        ]);
        $learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'learner-manual@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Manual Assignment Class');
        $this->assertIsInt($class_id);

        $result = ll_tools_teacher_class_assign_student((int) $class_id, $learner_id);

        $this->assertIsArray($result);
        $this->assertFalse($result['already_member']);
        $this->assertTrue(ll_tools_teacher_class_user_is_student((int) $class_id, $learner_id));
        $this->assertSame(
            [(int) $class_id],
            ll_tools_teacher_class_get_ids_for_student($learner_id)
        );
    }

    public function test_removing_student_updates_class_memberships(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-remove@example.org',
        ]);
        $learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'learner-remove@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Removal Class');
        $this->assertIsInt($class_id);
        $this->assertTrue(ll_tools_teacher_class_add_student((int) $class_id, $learner_id));

        $result = ll_tools_teacher_class_remove_student((int) $class_id, $learner_id);

        $this->assertIsArray($result);
        $this->assertFalse($result['already_removed']);
        $this->assertFalse(ll_tools_teacher_class_user_is_student((int) $class_id, $learner_id));
        $this->assertSame([], ll_tools_teacher_class_get_ids_for_student($learner_id));
    }

    public function test_deleting_class_removes_student_memberships(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-delete@example.org',
        ]);
        $learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'learner-delete@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Delete Class');
        $this->assertIsInt($class_id);
        $this->assertTrue(ll_tools_teacher_class_add_student((int) $class_id, $learner_id));

        $result = ll_tools_teacher_class_delete((int) $class_id);

        $this->assertIsArray($result);
        $this->assertFalse(ll_tools_teacher_class_exists((int) $class_id));
        $this->assertSame([], ll_tools_teacher_class_get_ids_for_student($learner_id));
    }

    public function test_active_class_deletion_lease_blocks_membership_mutations_and_second_delete(): void
    {
        $class_id = (int) self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => 'Deletion lease contention class',
        ]);
        $existing_learner_id = self::factory()->user->create(['role' => 'subscriber']);
        $new_learner_id = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_teacher_class_add_student($class_id, $existing_learner_id));

        $lease = ll_tools_teacher_class_acquire_deletion_lease($class_id);
        $this->assertTrue((bool) ($lease['acquired'] ?? false));
        try {
            $this->assertFalse(ll_tools_teacher_class_add_student($class_id, $new_learner_id));

            $remove_result = ll_tools_teacher_class_remove_student($class_id, $existing_learner_id);
            $this->assertWPError($remove_result);
            $this->assertSame('remove_failed', $remove_result->get_error_code());

            $delete_result = ll_tools_teacher_class_delete($class_id);
            $this->assertWPError($delete_result);
            $this->assertSame('delete_in_progress', $delete_result->get_error_code());

            $this->assertSame([$existing_learner_id], ll_tools_teacher_class_get_student_ids($class_id));
            $this->assertSame([$class_id], ll_tools_teacher_class_get_ids_for_student($existing_learner_id));
            $this->assertSame([], ll_tools_teacher_class_get_ids_for_student($new_learner_id));
        } finally {
            ll_tools_teacher_class_release_deletion_lease($lease);
        }

        $delete_result = ll_tools_teacher_class_delete($class_id);
        $this->assertIsArray($delete_result);
        $this->assertFalse(ll_tools_teacher_class_exists($class_id));
        $this->assertSame([], ll_tools_teacher_class_get_ids_for_student($existing_learner_id));
    }

    public function test_class_deletion_blocks_add_interleaved_with_roster_read(): void
    {
        $class_id = (int) self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => 'Deletion snapshot interleave class',
        ]);
        $existing_learner_id = self::factory()->user->create(['role' => 'subscriber']);
        $interleaved_learner_id = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_teacher_class_add_student($class_id, $existing_learner_id));

        $interleaved_result = null;
        $snapshot_count = 0;
        $try_interleaved_add = static function ($check, int $object_id, string $meta_key) use (
            $class_id,
            $interleaved_learner_id,
            &$interleaved_result,
            &$snapshot_count
        ) {
            if (
                $object_id === $class_id
                && $meta_key === LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META
                && $snapshot_count === 0
            ) {
                $snapshot_count++;
                $interleaved_result = ll_tools_teacher_class_add_student($class_id, $interleaved_learner_id);
            }
            return $check;
        };
        add_filter('get_post_metadata', $try_interleaved_add, 10, 3);
        try {
            $delete_result = ll_tools_teacher_class_delete($class_id);
        } finally {
            remove_filter('get_post_metadata', $try_interleaved_add, 10);
        }

        $this->assertSame(1, $snapshot_count);
        $this->assertFalse($interleaved_result);
        $this->assertIsArray($delete_result);
        $this->assertFalse(ll_tools_teacher_class_exists($class_id));
        $this->assertSame([], ll_tools_teacher_class_get_ids_for_student($existing_learner_id));
        $this->assertSame([], ll_tools_teacher_class_get_ids_for_student($interleaved_learner_id));
    }

    public function test_membership_and_deletion_barriers_preserve_lock_order(): void
    {
        global $wpdb;

        $class_id = (int) self::factory()->post->create([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => 'Membership lock order class',
        ]);
        $learner_id = self::factory()->user->create(['role' => 'subscriber']);
        $lease_option_name = ll_tools_teacher_class_deletion_lease_option_name($class_id);
        $queries = [];
        $capture_query = static function (string $query) use (&$queries): string {
            $queries[] = $query;
            return $query;
        };

        add_filter('query', $capture_query);
        try {
            $this->assertTrue(ll_tools_teacher_class_add_student($class_id, $learner_id));
        } finally {
            remove_filter('query', $capture_query);
        }

        $find_query_index = static function (array $captured, callable $matches): ?int {
            foreach ($captured as $index => $query) {
                if ($matches((string) $query)) {
                    return (int) $index;
                }
            }
            return null;
        };
        $user_lock_index = $find_query_index($queries, static function (string $query) use ($wpdb): bool {
            return strpos($query, "FROM {$wpdb->users}") !== false
                && strpos($query, 'FOR UPDATE') !== false;
        });
        $class_lock_index = $find_query_index($queries, static function (string $query) use ($wpdb): bool {
            return strpos($query, "FROM {$wpdb->posts}") !== false
                && strpos($query, 'FOR UPDATE') !== false;
        });
        $lease_read_index = $find_query_index($queries, static function (string $query) use ($lease_option_name): bool {
            return strpos($query, $lease_option_name) !== false
                && strpos($query, 'SELECT option_value') !== false;
        });

        $this->assertIsInt($user_lock_index);
        $this->assertIsInt($class_lock_index);
        $this->assertIsInt($lease_read_index);
        $this->assertLessThan($class_lock_index, $user_lock_index);
        $this->assertLessThan($lease_read_index, $class_lock_index);

        $queries = [];
        add_filter('query', $capture_query);
        try {
            $delete_result = ll_tools_teacher_class_delete($class_id);
        } finally {
            remove_filter('query', $capture_query);
        }
        $this->assertIsArray($delete_result);

        $lease_publish_index = $find_query_index($queries, static function (string $query) use ($lease_option_name): bool {
            return strpos($query, $lease_option_name) !== false
                && strpos($query, 'INSERT INTO') !== false;
        });
        $deletion_barrier_index = $find_query_index($queries, static function (string $query) use ($wpdb): bool {
            return strpos($query, "FROM {$wpdb->posts}") !== false
                && strpos($query, 'FOR UPDATE') !== false;
        });
        $this->assertIsInt($lease_publish_index);
        $this->assertIsInt($deletion_barrier_index);
        $this->assertLessThan($deletion_barrier_index, $lease_publish_index);
    }

    public function test_deleting_class_does_not_create_meta_for_missing_students(): void
    {
        ll_tools_register_or_refresh_teacher_role();

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-stale-student@example.org',
        ]);
        $class_id = ll_tools_teacher_class_create($teacher_id, 'Stale Student Class', $this->default_wordset_id);
        $this->assertIsInt($class_id);

        $missing_student_id = 999999999;
        $this->assertFalse(get_userdata($missing_student_id));
        $this->assertFalse(metadata_exists('user', $missing_student_id, LL_TOOLS_STUDENT_CLASS_IDS_META));
        update_post_meta((int) $class_id, LL_TOOLS_TEACHER_CLASS_STUDENT_IDS_META, [$missing_student_id]);

        $result = ll_tools_teacher_class_delete((int) $class_id);

        $this->assertIsArray($result);
        $this->assertFalse(ll_tools_teacher_class_exists((int) $class_id));
        $this->assertFalse(metadata_exists('user', $missing_student_id, LL_TOOLS_STUDENT_CLASS_IDS_META));
    }

    public function test_class_creation_assigns_teacher_role_to_selected_user(): void
    {
        ll_tools_register_or_refresh_teacher_role();

        $teacher_id = self::factory()->user->create([
            'role' => 'subscriber',
            'user_email' => 'new-teacher@example.org',
        ]);

        $this->assertFalse(ll_tools_user_has_teacher_role($teacher_id));

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Assigned Teacher Class');

        $this->assertIsInt($class_id);
        $this->assertTrue(ll_tools_user_has_teacher_role($teacher_id));
        $this->assertSame($teacher_id, ll_tools_teacher_class_get_owner_id((int) $class_id));
    }

    public function test_assigning_class_teacher_updates_owner_and_promotes_user(): void
    {
        ll_tools_register_or_refresh_teacher_role();

        $current_teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'current-teacher@example.org',
        ]);
        $next_teacher_id = self::factory()->user->create([
            'role' => 'subscriber',
            'user_email' => 'next-teacher@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($current_teacher_id, 'Teacher Reassignment Class');
        $this->assertIsInt($class_id);
        $this->assertFalse(ll_tools_user_has_teacher_role($next_teacher_id));

        $result = ll_tools_teacher_class_assign_teacher((int) $class_id, $next_teacher_id);

        $this->assertIsArray($result);
        $this->assertTrue($result['ownership_changed']);
        $this->assertTrue($result['teacher_role_added']);
        $this->assertTrue(ll_tools_user_has_teacher_role($next_teacher_id));
        $this->assertSame($next_teacher_id, ll_tools_teacher_class_get_owner_id((int) $class_id));
    }

    public function test_assignable_students_excludes_existing_members_and_non_learners(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-list@example.org',
        ]);
        $assigned_learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'already-in-class@example.org',
        ]);
        $available_learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'available@example.org',
        ]);
        self::factory()->user->create([
            'role' => 'subscriber',
            'user_email' => 'subscriber@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Assignable Learners Class');
        $this->assertIsInt($class_id);
        $this->assertTrue(ll_tools_teacher_class_add_student((int) $class_id, $assigned_learner_id));

        $users = ll_tools_teacher_class_get_assignable_students((int) $class_id);
        $user_ids = array_map(static function ($user): int {
            return $user instanceof WP_User ? (int) $user->ID : 0;
        }, $users);
        sort($user_ids, SORT_NUMERIC);

        $this->assertSame([$available_learner_id], array_values(array_filter($user_ids)));
    }

    public function test_class_creation_requires_explicit_wordset_when_multiple_wordsets_exist(): void
    {
        ll_tools_register_or_refresh_teacher_role();

        $second_wordset_id = $this->createWordset('Teacher Classes Second Wordset');
        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-wordset@example.org',
        ]);

        $missing_wordset_result = ll_tools_teacher_class_create($teacher_id, 'Needs Wordset');
        $this->assertInstanceOf(WP_Error::class, $missing_wordset_result);
        $this->assertSame('missing_wordset', $missing_wordset_result->get_error_code());

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Scoped Class', $second_wordset_id);
        $this->assertIsInt($class_id);
        $this->assertSame($second_wordset_id, ll_tools_teacher_class_get_wordset_id((int) $class_id));
    }

    public function test_teacher_class_listing_scopes_to_owner_and_wordset(): void
    {
        ll_tools_register_or_refresh_teacher_role();

        $second_wordset_id = $this->createWordset('Teacher Classes Scoped Wordset');
        $teacher_one_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-scope-one@example.org',
        ]);
        $teacher_two_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-scope-two@example.org',
        ]);

        $teacher_one_default_class_id = ll_tools_teacher_class_create(
            $teacher_one_id,
            'Teacher One Default Class',
            $this->default_wordset_id
        );
        $teacher_one_scoped_class_id = ll_tools_teacher_class_create(
            $teacher_one_id,
            'Teacher One Scoped Class',
            $second_wordset_id
        );
        $teacher_two_scoped_class_id = ll_tools_teacher_class_create(
            $teacher_two_id,
            'Teacher Two Scoped Class',
            $second_wordset_id
        );

        $this->assertIsInt($teacher_one_default_class_id);
        $this->assertIsInt($teacher_one_scoped_class_id);
        $this->assertIsInt($teacher_two_scoped_class_id);

        $teacher_one_classes = ll_tools_teacher_classes_for_user($teacher_one_id);
        $teacher_one_class_ids = array_map(static function (WP_Post $class_post): int {
            return (int) $class_post->ID;
        }, $teacher_one_classes);
        sort($teacher_one_class_ids, SORT_NUMERIC);

        $this->assertSame(
            [(int) $teacher_one_default_class_id, (int) $teacher_one_scoped_class_id],
            $teacher_one_class_ids
        );

        $teacher_one_scoped_classes = ll_tools_teacher_classes_for_user($teacher_one_id, $second_wordset_id);
        $teacher_one_scoped_class_ids = array_map(static function (WP_Post $class_post): int {
            return (int) $class_post->ID;
        }, $teacher_one_scoped_classes);

        $this->assertSame([(int) $teacher_one_scoped_class_id], $teacher_one_scoped_class_ids);
        $this->assertNotContains((int) $teacher_two_scoped_class_id, $teacher_one_scoped_class_ids);
    }

    public function test_teacher_class_and_learner_queries_support_bounded_pages_and_search(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-paged@example.org',
        ]);
        foreach (['Alpha', 'Bravo', 'Charlie', 'Delta'] as $suffix) {
            $class_id = ll_tools_teacher_class_create(
                $teacher_id,
                'Paged Class ' . $suffix,
                $this->default_wordset_id
            );
            $this->assertIsInt($class_id);
        }

        $class_page = ll_tools_teacher_classes_for_user($teacher_id, $this->default_wordset_id, [
            'number' => 2,
            'offset' => 1,
        ]);
        $this->assertSame(
            ['Paged Class Bravo', 'Paged Class Charlie'],
            wp_list_pluck($class_page, 'post_title')
        );

        $class_search = ll_tools_teacher_classes_for_user($teacher_id, $this->default_wordset_id, [
            'number' => 2,
            'search' => 'Delta',
        ]);
        $this->assertSame(['Paged Class Delta'], wp_list_pluck($class_search, 'post_title'));

        foreach (['Alpha', 'Bravo', 'Charlie', 'Delta'] as $suffix) {
            self::factory()->user->create([
                'role' => 'll_tools_learner',
                'display_name' => 'Paged Learner ' . $suffix,
                'user_email' => strtolower($suffix) . '-paged-learner@example.org',
            ]);
        }

        $learner_page = ll_tools_teacher_class_get_assignable_students(0, [
            'number' => 2,
            'offset' => 1,
        ]);
        $this->assertSame(
            ['Paged Learner Bravo', 'Paged Learner Charlie'],
            array_map(static function (WP_User $user): string {
                return (string) $user->display_name;
            }, $learner_page)
        );

        $learner_search = ll_tools_teacher_class_get_assignable_students(0, [
            'number' => 2,
            'search' => 'delta-paged-learner',
        ]);
        $this->assertCount(1, $learner_search);
        $this->assertSame('delta-paged-learner@example.org', (string) $learner_search[0]->user_email);
    }

    public function test_existing_learner_invite_rejects_different_logged_in_user(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher@example.org',
        ]);
        $invited_learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'invited@example.org',
        ]);
        $other_learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'other@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Intermediate Class');
        $this->assertIsInt($class_id);

        $invited_user = get_userdata($invited_learner_id);
        $this->assertInstanceOf(WP_User::class, $invited_user);

        $token = ll_tools_teacher_class_build_invite_token((int) $class_id, [
            'mode' => 'existing',
            'email' => (string) $invited_user->user_email,
        ]);

        $result = ll_tools_teacher_class_accept_invite_for_user($token, $other_learner_id);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('wrong_user', $result->get_error_code());
        $this->assertFalse(ll_tools_teacher_class_user_is_student((int) $class_id, $other_learner_id));
    }

    public function test_teacher_role_redirects_wp_admin_to_frontend_classes_page(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_audio_recorder_role();

        $wordset = wp_insert_term('Teacher Classes Redirect ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);

        $user_id = self::factory()->user->create([
            'role' => 'audio_recorder',
            'user_email' => 'mixed-role@example.org',
        ]);
        $user = get_userdata($user_id);
        $this->assertInstanceOf(WP_User::class, $user);

        $user->add_role('ll_tools_teacher');
        clean_user_cache($user_id);
        $user = get_userdata($user_id);

        $this->assertInstanceOf(WP_User::class, $user);
        $this->assertTrue(ll_tools_user_can_manage_classes($user_id));
        $this->assertSame(
            ll_tools_get_teacher_classes_frontend_url(),
            ll_tools_get_limited_role_admin_redirect_target($user, true, false)
        );
    }

    public function test_teacher_class_admin_post_actions_are_not_blocked_by_limited_role_admin_redirect(): void
    {
        ll_tools_register_or_refresh_teacher_role();

        $user_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-admin-post@example.org',
        ]);
        $user = get_userdata($user_id);
        $this->assertInstanceOf(WP_User::class, $user);

        $original_pagenow = $GLOBALS['pagenow'] ?? null;
        $original_php_self = $_SERVER['PHP_SELF'] ?? null;
        $original_script_name = $_SERVER['SCRIPT_NAME'] ?? null;
        $original_request = $_REQUEST;

        try {
            $GLOBALS['pagenow'] = 'admin-post.php';
            $_SERVER['PHP_SELF'] = '/wp-admin/admin-post.php';
            $_SERVER['SCRIPT_NAME'] = '/wp-admin/admin-post.php';
            $allowed_actions = [
                'll_tools_teacher_create_class',
                'll_tools_teacher_assign_class_teacher',
                'll_tools_teacher_send_class_invite',
                'll_tools_teacher_assign_class_student',
                'll_tools_teacher_remove_class_student',
                'll_tools_teacher_delete_class',
            ];

            foreach ($allowed_actions as $allowed_action) {
                $_REQUEST['action'] = $allowed_action;
                $this->assertSame(
                    '',
                    ll_tools_get_limited_role_admin_redirect_target($user, true, false),
                    sprintf('%s should pass through admin-post.php for teacher class handlers.', $allowed_action)
                );
            }

            $_REQUEST['action'] = 'unrelated_frontend_action';
            $this->assertSame(
                ll_tools_get_teacher_classes_frontend_url(),
                ll_tools_get_limited_role_admin_redirect_target($user, true, false)
            );
        } finally {
            if ($original_pagenow === null) {
                unset($GLOBALS['pagenow']);
            } else {
                $GLOBALS['pagenow'] = $original_pagenow;
            }

            if ($original_php_self === null) {
                unset($_SERVER['PHP_SELF']);
            } else {
                $_SERVER['PHP_SELF'] = $original_php_self;
            }

            if ($original_script_name === null) {
                unset($_SERVER['SCRIPT_NAME']);
            } else {
                $_SERVER['SCRIPT_NAME'] = $original_script_name;
            }

            $_REQUEST = $original_request;
        }
    }

    public function test_teacher_create_class_action_creates_class_and_redirects_to_frontend_classes(): void
    {
        ll_tools_register_or_refresh_teacher_role();

        $wordset_id = $this->createWordset('Teacher Create Action Wordset');
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-create-action@example.org',
        ]);
        wp_set_current_user($teacher_id);

        $class_name = 'Frontend Teacher Created Class';
        $redirect_base = ll_tools_get_wordset_page_view_url($wordset_term, 'classes');
        $previous_post = $_POST;
        $previous_request = $_REQUEST;

        $_POST = [
            'action' => 'll_tools_teacher_create_class',
            '_wpnonce' => wp_create_nonce('ll_tools_teacher_create_class'),
            'll_tools_teacher_class_name' => $class_name,
            'll_tools_teacher_class_wordset_id' => (string) $wordset_id,
            'll_tools_teacher_redirect_to' => $redirect_base,
        ];
        $_REQUEST = $_POST;

        try {
            $redirect_url = $this->captureRedirect(static function (): void {
                ll_tools_handle_teacher_class_create_action();
            });
        } finally {
            $_POST = $previous_post;
            $_REQUEST = $previous_request;
        }

        $created_classes = get_posts([
            'post_type' => LL_TOOLS_TEACHER_CLASS_POST_TYPE,
            'post_status' => 'publish',
            'post_author' => $teacher_id,
            'title' => $class_name,
            'numberposts' => 1,
            'fields' => 'ids',
        ]);

        $this->assertCount(1, $created_classes);
        $created_class_id = (int) $created_classes[0];
        $this->assertSame($wordset_id, ll_tools_teacher_class_get_wordset_id($created_class_id));
        $this->assertSame($teacher_id, ll_tools_teacher_class_get_owner_id($created_class_id));
        $this->assertStringStartsWith($redirect_base, $redirect_url);
        $this->assertSame((string) $created_class_id, $this->getQueryArgFromUrl($redirect_url, 'class_id'));
        $this->assertNotSame('', $this->getQueryArgFromUrl($redirect_url, LL_TOOLS_TEACHER_CLASS_NOTICE_QUERY_ARG));
    }

    public function test_teacher_delete_class_action_removes_deleted_class_from_frontend_redirect(): void
    {
        ll_tools_register_or_refresh_teacher_role();

        $wordset_id = $this->createWordset('Teacher Delete Action Wordset');
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-delete-action@example.org',
        ]);
        wp_set_current_user($teacher_id);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Frontend Teacher Deleted Class', $wordset_id);
        $this->assertIsInt($class_id);

        $redirect_with_selected_class = add_query_arg(
            'class_id',
            (int) $class_id,
            ll_tools_get_wordset_page_view_url($wordset_term, 'classes')
        );
        $previous_post = $_POST;
        $previous_request = $_REQUEST;

        $_POST = [
            'action' => 'll_tools_teacher_delete_class',
            '_wpnonce' => wp_create_nonce('ll_tools_teacher_delete_class_' . (int) $class_id),
            'class_id' => (string) $class_id,
            'll_tools_teacher_redirect_to' => $redirect_with_selected_class,
        ];
        $_REQUEST = $_POST;

        try {
            $redirect_url = $this->captureRedirect(static function (): void {
                ll_tools_handle_teacher_class_delete_action();
            });
        } finally {
            $_POST = $previous_post;
            $_REQUEST = $previous_request;
        }

        $this->assertFalse(ll_tools_teacher_class_exists((int) $class_id));
        $this->assertStringStartsWith(ll_tools_get_wordset_page_view_url($wordset_term, 'classes'), $redirect_url);
        $this->assertSame('', $this->getQueryArgFromUrl($redirect_url, 'class_id'));
        $this->assertNotSame('', $this->getQueryArgFromUrl($redirect_url, LL_TOOLS_TEACHER_CLASS_NOTICE_QUERY_ARG));
    }

    public function test_admin_manual_assignment_action_adds_learner_and_redirects_to_frontend_classes(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $wordset_id = $this->createWordset('Teacher Manual Assign Action Wordset');
        $wordset_term = get_term($wordset_id, 'wordset');
        $this->assertInstanceOf(WP_Term::class, $wordset_term);

        $admin_user = self::factory()->user->create_and_get([
            'role' => 'administrator',
            'user_email' => 'teacher-manual-action-admin@example.org',
        ]);
        $this->assertInstanceOf(WP_User::class, $admin_user);
        $admin_user->add_cap('view_ll_tools');
        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-manual-action@example.org',
        ]);
        $learner_id = self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'learner-manual-action@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Frontend Manual Assignment Class', $wordset_id);
        $this->assertIsInt($class_id);

        wp_set_current_user((int) $admin_user->ID);
        $redirect_base = add_query_arg(
            'class_id',
            (int) $class_id,
            ll_tools_get_wordset_page_view_url($wordset_term, 'classes')
        );
        $previous_post = $_POST;
        $previous_request = $_REQUEST;

        $_POST = [
            'action' => 'll_tools_teacher_assign_class_student',
            '_wpnonce' => wp_create_nonce('ll_tools_teacher_assign_class_student_' . (int) $class_id),
            'class_id' => (string) $class_id,
            'll_tools_teacher_assign_user_id' => (string) $learner_id,
            'll_tools_teacher_redirect_to' => $redirect_base,
        ];
        $_REQUEST = $_POST;

        try {
            $redirect_url = $this->captureRedirect(static function (): void {
                ll_tools_handle_teacher_class_manual_assign_action();
            });
        } finally {
            $_POST = $previous_post;
            $_REQUEST = $previous_request;
        }

        $this->assertTrue(ll_tools_teacher_class_user_is_student((int) $class_id, $learner_id));
        $this->assertSame([(int) $class_id], ll_tools_teacher_class_get_ids_for_student($learner_id));
        $this->assertStringStartsWith(ll_tools_get_wordset_page_view_url($wordset_term, 'classes'), $redirect_url);
        $this->assertSame((string) $class_id, $this->getQueryArgFromUrl($redirect_url, 'class_id'));
        $this->assertNotSame('', $this->getQueryArgFromUrl($redirect_url, LL_TOOLS_TEACHER_CLASS_NOTICE_QUERY_ARG));
    }

    public function test_admin_classes_page_renders_manual_assignment_controls(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $admin_user = self::factory()->user->create_and_get([
            'role' => 'administrator',
            'user_email' => 'manual-assignment-admin@example.org',
        ]);
        $this->assertInstanceOf(WP_User::class, $admin_user);
        $admin_user->add_cap('view_ll_tools');
        $admin_id = (int) $admin_user->ID;
        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-ui@example.org',
        ]);
        self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'learner-ui@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Rendered Manual Assignment Class');
        $this->assertIsInt($class_id);

        $original_get = $_GET;
        $_GET['class_id'] = (string) $class_id;
        wp_set_current_user($admin_id);

        ob_start();
        try {
            ll_tools_render_teacher_classes_page();
        } finally {
            $html = (string) ob_get_clean();
            $_GET = $original_get;
        }

        $this->assertStringContainsString('Assign a teacher', $html);
        $this->assertStringContainsString('ll_tools_teacher_assign_class_teacher', $html);
        $this->assertStringContainsString('ll_tools_teacher_class_teacher_user_id', $html);
        $this->assertStringContainsString('Assign an existing learner now', $html);
        $this->assertStringContainsString('ll_tools_teacher_assign_class_student', $html);
        $this->assertStringContainsString('Select a learner account', $html);
    }

    public function test_admin_classes_page_bounds_class_account_and_student_progress_queries(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $admin_user = self::factory()->user->create_and_get([
            'role' => 'administrator',
            'user_email' => 'bounded-classes-admin@example.org',
            'display_name' => 'Bounded Classes Admin',
        ]);
        $this->assertInstanceOf(WP_User::class, $admin_user);
        $admin_user->add_cap('view_ll_tools');
        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'bounded-classes-teacher@example.org',
            'display_name' => 'Bounded Classes Teacher',
        ]);

        $class_ids = [];
        foreach (['Alpha', 'Bravo', 'Charlie', 'Delta'] as $class_name) {
            $class_id = ll_tools_teacher_class_create(
                $teacher_id,
                'Bounded ' . $class_name . ' Class',
                $this->default_wordset_id
            );
            $this->assertIsInt($class_id);
            $class_ids[] = (int) $class_id;
        }

        foreach (['Delta', 'Charlie', 'Bravo', 'Alpha'] as $learner_name) {
            $learner_id = self::factory()->user->create([
                'role' => 'll_tools_learner',
                'user_email' => 'bounded-' . strtolower($learner_name) . '@example.org',
                'display_name' => 'Bounded Learner ' . $learner_name,
            ]);
            $this->assertTrue(ll_tools_teacher_class_add_student($class_ids[0], $learner_id));
        }

        $page_size_filter = static function (): int {
            return 2;
        };
        add_filter('ll_tools_teacher_classes_admin_class_page_size', $page_size_filter);
        add_filter('ll_tools_teacher_classes_admin_account_page_size', $page_size_filter);
        add_filter('ll_tools_teacher_classes_admin_student_page_size', $page_size_filter);

        $class_query_sizes = [];
        $class_query_orderings = [];
        $account_query_sizes = [];
        $progress_query_include_sizes = [];
        $progress_query_limits = [];
        $user_query_orderings = [];
        $post_query_watcher = static function (WP_Query $query) use (&$class_query_sizes, &$class_query_orderings): void {
            if (!in_array(LL_TOOLS_TEACHER_CLASS_POST_TYPE, (array) $query->get('post_type'), true)) {
                return;
            }

            $class_query_sizes[] = (int) $query->get('posts_per_page');
            $class_query_orderings[] = $query->get('orderby');
        };
        $user_query_watcher = static function (WP_User_Query $query) use (&$account_query_sizes, &$progress_query_include_sizes, &$progress_query_limits, &$user_query_orderings): void {
            $user_query_orderings[] = $query->get('orderby');
            $include = array_values(array_filter(array_map('intval', (array) $query->get('include'))));
            if (!empty($include)) {
                $progress_query_include_sizes[] = count($include);
                $progress_query_limits[] = (int) $query->get('number');
                return;
            }

            $account_query_sizes[] = (int) $query->get('number');
        };
        add_action('pre_get_posts', $post_query_watcher);
        add_action('pre_get_users', $user_query_watcher);

        $original_get = $_GET;
        $_GET = ['class_id' => (string) $class_ids[0]];
        wp_set_current_user((int) $admin_user->ID);

        ob_start();
        try {
            ll_tools_render_teacher_classes_page();
            $html = (string) ob_get_clean();

            $_GET['ll_tools_student_page'] = '3';
            ob_start();
            ll_tools_render_teacher_classes_page();
            $clamped_html = (string) ob_get_clean();

            ob_start();
            $first_class_delete_result = ll_tools_teacher_class_delete($class_ids[2]);
            $second_class_delete_result = ll_tools_teacher_class_delete($class_ids[3]);
            $_GET = [
                'class_id' => (string) $class_ids[0],
                'll_tools_class_page' => '2',
            ];
            ll_tools_render_teacher_classes_page();
        } finally {
            $class_clamped_html = (string) ob_get_clean();
            $_GET = $original_get;
            remove_action('pre_get_posts', $post_query_watcher);
            remove_action('pre_get_users', $user_query_watcher);
            remove_filter('ll_tools_teacher_classes_admin_class_page_size', $page_size_filter);
            remove_filter('ll_tools_teacher_classes_admin_account_page_size', $page_size_filter);
            remove_filter('ll_tools_teacher_classes_admin_student_page_size', $page_size_filter);
        }

        $this->assertNotEmpty($class_query_sizes);
        $this->assertIsArray($first_class_delete_result);
        $this->assertIsArray($second_class_delete_result);
        $this->assertSame([3], array_values(array_unique($class_query_sizes)));
        foreach ($class_query_orderings as $class_query_ordering) {
            $this->assertSame(['title' => 'ASC', 'ID' => 'ASC'], $class_query_ordering);
        }
        $this->assertGreaterThanOrEqual(2, count($account_query_sizes));
        foreach ($account_query_sizes as $account_query_size) {
            $this->assertSame(3, $account_query_size);
        }
        $this->assertSame([4, 4, 4], $progress_query_include_sizes);
        $this->assertSame([2, 2, 2], $progress_query_limits);
        foreach ($user_query_orderings as $user_query_ordering) {
            $this->assertSame(['display_name' => 'ASC', 'ID' => 'ASC'], $user_query_ordering);
        }

        $this->assertStringContainsString('name="ll_tools_class_search"', $html);
        $this->assertStringContainsString('name="ll_tools_account_search"', $html);
        $this->assertStringContainsString('ll_tools_class_page=2', $html);
        $this->assertStringContainsString('ll_tools_account_page=2', $html);
        $this->assertStringContainsString('ll_tools_student_page=2', $html);
        $this->assertStringContainsString('Bounded Alpha Class', $html);
        $this->assertStringContainsString('Bounded Bravo Class', $html);
        $this->assertStringNotContainsString('Bounded Charlie Class', $html);
        $this->assertStringNotContainsString('Bounded Delta Class', $html);
        $this->assertStringContainsString('Bounded Learner Alpha', $html);
        $this->assertStringContainsString('Bounded Learner Bravo', $html);
        $this->assertStringNotContainsString('Bounded Learner Charlie', $html);
        $this->assertStringNotContainsString('Bounded Learner Delta', $html);
        $this->assertStringContainsString('Page 30d rounds', $html);
        $this->assertStringContainsString('name="ll_tools_teacher_redirect_to"', $html);

        $clamped_progress_html = strstr($clamped_html, '<h3>Student progress');
        $this->assertIsString($clamped_progress_html);
        $this->assertStringContainsString('Bounded Learner Charlie', $clamped_progress_html);
        $this->assertStringContainsString('Bounded Learner Delta', $clamped_progress_html);
        $this->assertStringNotContainsString('Bounded Learner Alpha', $clamped_progress_html);
        $this->assertStringNotContainsString('Bounded Learner Bravo', $clamped_progress_html);
        $this->assertStringNotContainsString('No learners have joined this class yet.', $clamped_progress_html);
        $this->assertStringContainsString('ll_tools_student_page=1', $clamped_progress_html);

        $this->assertStringContainsString('Bounded Alpha Class', $class_clamped_html);
        $this->assertStringContainsString('Bounded Bravo Class', $class_clamped_html);
        $this->assertStringNotContainsString('No classes exist yet.', $class_clamped_html);
        $this->assertStringNotContainsString('ll_tools_class_page=2', $class_clamped_html);
        $this->assertMatchesRegularExpression(
            '/name="ll_tools_teacher_redirect_to" value="[^"]*class_id=' . $class_ids[0] . '[^"]*"/',
            $class_clamped_html
        );
    }

    public function test_teacher_classes_page_hides_manual_assignment_controls_for_non_admin_teachers(): void
    {
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();

        $teacher_id = self::factory()->user->create([
            'role' => 'll_tools_teacher',
            'user_email' => 'teacher-only@example.org',
        ]);
        self::factory()->user->create([
            'role' => 'll_tools_learner',
            'user_email' => 'learner-hidden@example.org',
        ]);

        $class_id = ll_tools_teacher_class_create($teacher_id, 'Teacher View Class');
        $this->assertIsInt($class_id);

        $original_get = $_GET;
        $_GET['class_id'] = (string) $class_id;
        wp_set_current_user($teacher_id);

        ob_start();
        try {
            ll_tools_render_teacher_classes_page();
        } finally {
            $html = (string) ob_get_clean();
            $_GET = $original_get;
        }

        $this->assertStringNotContainsString('Assign a teacher', $html);
        $this->assertStringNotContainsString('ll_tools_teacher_assign_class_teacher', $html);
        $this->assertStringNotContainsString('ll_tools_teacher_class_teacher_user_id', $html);
        $this->assertStringNotContainsString('Assign an existing learner now', $html);
        $this->assertStringNotContainsString('ll_tools_teacher_assign_class_student', $html);
    }

    public function test_admin_classes_page_renders_wordset_selection_when_multiple_wordsets_exist(): void
    {
        ll_tools_register_or_refresh_teacher_role();

        $this->createWordset('Teacher Classes Admin Select');
        $admin_user = self::factory()->user->create_and_get([
            'role' => 'administrator',
            'user_email' => 'teacher-wordset-admin@example.org',
        ]);
        $this->assertInstanceOf(WP_User::class, $admin_user);
        $admin_user->add_cap('view_ll_tools');
        wp_set_current_user((int) $admin_user->ID);

        ob_start();
        try {
            ll_tools_render_teacher_classes_page();
        } finally {
            $html = (string) ob_get_clean();
        }

        $this->assertStringContainsString('Select a word set', $html);
        $this->assertStringContainsString('ll_tools_teacher_class_wordset_id', $html);
    }

    private function captureRedirect(callable $callback): string
    {
        $redirect_url = '';
        $redirect_filter = static function ($location) use (&$redirect_url) {
            $redirect_url = (string) $location;
            throw new RuntimeException('redirect_intercepted');
        };

        add_filter('wp_redirect', $redirect_filter, 10, 1);

        try {
            $callback();
            $this->fail('Expected redirect.');
        } catch (RuntimeException $e) {
            $this->assertSame('redirect_intercepted', $e->getMessage());
        } finally {
            remove_filter('wp_redirect', $redirect_filter, 10);
        }

        $this->assertNotSame('', $redirect_url);
        return $redirect_url;
    }

    private function getQueryArgFromUrl(string $url, string $key): string
    {
        $query = (string) wp_parse_url($url, PHP_URL_QUERY);
        if ($query === '') {
            return '';
        }

        $parsed = [];
        parse_str($query, $parsed);

        return isset($parsed[$key]) ? (string) $parsed[$key] : '';
    }

    private function createWordset(string $label): int
    {
        $wordset = wp_insert_term($label . ' ' . wp_generate_password(6, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset));
        $this->assertIsArray($wordset);

        return (int) $wordset['term_id'];
    }
}
