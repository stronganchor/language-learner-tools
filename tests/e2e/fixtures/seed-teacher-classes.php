<?php
/** Bounded WP-CLI fixture: eval-file seed-teacher-classes.php seed|inspect|cleanup BASE64_JSON. */
if (!defined('ABSPATH')) {
    fwrite(STDERR, "This fixture must run inside WordPress.\n");
    exit(1);
}

const LL_TOOLS_TEACHER_E2E_MARKER = '_ll_tools_e2e_teacher_fixture';

function ll_tools_teacher_e2e_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function ll_tools_teacher_e2e_origin(string $url): string {
    $parts = wp_parse_url($url);
    ll_tools_teacher_e2e_assert(is_array($parts) && in_array($parts['scheme'] ?? '', ['http', 'https'], true)
        && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
        && !isset($parts['query']) && !isset($parts['fragment']), 'Invalid fixture origin.');
    $port = (int) ($parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80));
    return strtolower($parts['scheme'] . '://' . $parts['host']) . ':' . $port
        . rtrim((string) ($parts['path'] ?? ''), '/');
}

function ll_tools_teacher_e2e_read(callable $read) {
    global $wpdb;
    $wpdb->last_error = '';
    $result = $read();
    ll_tools_teacher_e2e_assert($wpdb->last_error === '' && !is_wp_error($result), 'Fixture identity read failed.');
    return $result;
}

/** Exact identity queries remain bounded even if a previous setup returned no IDs. */
function ll_tools_teacher_e2e_post_ids(string $type, string $title): array {
    global $wpdb;
    $wpdb->last_error = '';
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND BINARY post_title = BINARY %s ORDER BY ID LIMIT 2",
        $type,
        $title
    ));
    ll_tools_teacher_e2e_assert(is_array($ids) && $wpdb->last_error === '', 'Fixture post lookup failed.');
    ll_tools_teacher_e2e_assert(count($ids) <= 1, 'Fixture post identity is ambiguous.');
    return array_map('intval', $ids);
}

function ll_tools_teacher_e2e_check_id(int $expected, int $actual, string $label): void {
    global $wpdb;
    if ($expected > 0 && $expected !== $actual) {
        // An absent object is safe only if its former ID is also absent.
        ll_tools_teacher_e2e_assert($actual === 0, 'Fixture ' . $label . ' ID changed.');
        $table = $label === 'user' ? $wpdb->users : ($label === 'term' ? $wpdb->terms : $wpdb->posts);
        $column = $label === 'term' ? 'term_id' : 'ID';
        $existing = ll_tools_teacher_e2e_read(static fn() => $wpdb->get_var($wpdb->prepare(
            "SELECT {$column} FROM {$table} WHERE {$column} = %d",
            $expected
        )));
        ll_tools_teacher_e2e_assert($existing === null, 'Fixture ' . $label . ' ID belongs to another record.');
    }
}

function ll_tools_teacher_e2e_validate_request(array $input): array {
    ll_tools_teacher_e2e_assert(ll_tools_teacher_e2e_origin((string) ($input['origin'] ?? ''))
        === ll_tools_teacher_e2e_origin(home_url('/')), 'Fixture origin does not match this WordPress site.');
    $token = (string) ($input['token'] ?? '');
    ll_tools_teacher_e2e_assert((bool) preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', $token), 'Invalid fixture token.');
    $admin_login = (string) ($input['adminLogin'] ?? '');
    $admin = ll_tools_teacher_e2e_read(static fn() => get_user_by('login', $admin_login));
    if (!$admin && is_email($admin_login)) {
        // WordPress' login form also accepts the configured account's email.
        $admin = ll_tools_teacher_e2e_read(static fn() => get_user_by('email', $admin_login));
    }
    ll_tools_teacher_e2e_assert($admin instanceof WP_User && in_array('administrator', $admin->roles, true), 'Expected fixture administrator is missing.');
    $records = $input['records'] ?? [];
    $fixtures = $input['fixtures'] ?? [];
    ll_tools_teacher_e2e_assert(is_array($records) && is_array($fixtures), 'Invalid fixture records.');
    $terms = $records['terms'] ?? [];
    $users = $records['users'] ?? [];
    $words = $records['words'] ?? [];
    ll_tools_teacher_e2e_assert(is_array($terms) && count($terms) >= 1 && count($terms) <= 2
        && is_array($users) && count($users) >= 1 && count($users) <= 2
        && is_array($words) && count($words) <= 3, 'Fixture record limits exceeded.');
    ll_tools_teacher_e2e_assert(is_array($fixtures['wordIds'] ?? [])
        && count($fixtures['wordIds'] ?? []) <= count($words), 'Fixture word IDs exceed the declared records.');
    $keys = [];
    foreach ($terms as $record) {
        ll_tools_teacher_e2e_assert(is_array($record)
            && isset(['wordsetId' => 'wordset', 'categoryId' => 'word-category'][$record['key'] ?? ''])
            && ['wordsetId' => 'wordset', 'categoryId' => 'word-category'][$record['key']] === ($record['taxonomy'] ?? '')
            && !isset($keys[$record['key']]) && !empty($record['slug']) && !empty($record['name']), 'Invalid fixture term identity.');
        $keys[$record['key']] = true;
    }
    ll_tools_teacher_e2e_assert(isset($keys['wordsetId']) && (!$words || isset($keys['categoryId'])), 'Fixture taxonomy scope is missing.');
    $identities = [];
    foreach ($users as $record) {
        $role = ['userId' => 'll_tools_teacher', 'teacherUserId' => 'll_tools_teacher',
            'learnerUserId' => 'll_tools_learner', 'existingLearnerUserId' => 'll_tools_learner'][$record['key'] ?? ''] ?? '';
        ll_tools_teacher_e2e_assert(is_array($record) && $role !== '' && $role === ($record['role'] ?? '')
            && !isset($keys[$record['key']]) && !empty($record['login']) && !empty($record['password'])
            && is_email($record['email'] ?? '') && !isset($identities[strtolower($record['login'])])
            && !isset($identities[strtolower($record['email'])]), 'Invalid fixture user identity.');
        $keys[$record['key']] = true;
        $identities[strtolower($record['login'])] = true;
        $identities[strtolower($record['email'])] = true;
    }
    ll_tools_teacher_e2e_assert(isset($keys['userId']) || isset($keys['teacherUserId']), 'Fixture teacher is missing.');
    $titles = [];
    foreach ($words as $record) {
        ll_tools_teacher_e2e_assert(is_array($record) && !empty($record['title'])
            && !isset($titles[$record['title']]), 'Invalid fixture word identity.');
        $titles[$record['title']] = true;
    }
    if (isset($records['registeredUser'])) {
        $registered = $records['registeredUser'];
        ll_tools_teacher_e2e_assert(is_array($registered) && !empty($registered['login'])
            && is_email($registered['email'] ?? '') && !isset($identities[strtolower($registered['login'])])
            && !isset($identities[strtolower($registered['email'])]), 'Invalid registered learner identity.');
        $keys['registeredLearnerUserId'] = true;
    }
    foreach (['wordsetId', 'categoryId', 'userId', 'teacherUserId', 'learnerUserId', 'existingLearnerUserId', 'registeredLearnerUserId'] as $key) {
        ll_tools_teacher_e2e_assert(empty($fixtures[$key]) || isset($keys[$key]), 'Fixture ID has no declared identity.');
    }
    return [$token, $admin, $records, $fixtures];
}

/** Read and validate the entire deletion set before making any cleanup mutation. */
function ll_tools_teacher_e2e_inspect(array $input, bool $seeding = false, bool $require_links = false): array {
    [$token, $admin, $records, $fixtures] = ll_tools_teacher_e2e_validate_request($input);
    $resolved = ['terms' => [], 'users' => [], 'words' => [], 'classId' => 0];
    foreach ($records['terms'] as $record) {
        $term = ll_tools_teacher_e2e_read(static fn() => get_term_by('slug', $record['slug'], $record['taxonomy']));
        $id = $term instanceof WP_Term ? (int) $term->term_id : 0;
        ll_tools_teacher_e2e_check_id((int) ($fixtures[$record['key']] ?? 0), $id, 'term');
        if ($id) {
            ll_tools_teacher_e2e_assert(!$seeding && $term->slug === $record['slug'] && $term->name === $record['name']
                && get_term_meta($id, LL_TOOLS_TEACHER_E2E_MARKER, true) === $token, 'Fixture term is occupied or not owned.');
            $resolved['terms'][] = ['id' => $id, 'taxonomy' => $record['taxonomy']];
        }
        $fixtures[$record['key']] = $id;
    }
    $users = $records['users'];
    if (isset($records['registeredUser'])) {
        $users[] = array_merge($records['registeredUser'], ['key' => 'registeredLearnerUserId', 'role' => 'll_tools_learner']);
    }
    foreach ($users as $record) {
        $user = ll_tools_teacher_e2e_read(static fn() => get_user_by('login', $record['login']));
        $by_email = ll_tools_teacher_e2e_read(static fn() => get_user_by('email', $record['email']));
        $id = $user instanceof WP_User ? (int) $user->ID : 0;
        ll_tools_teacher_e2e_check_id((int) ($fixtures[$record['key']] ?? 0), $id, 'user');
        ll_tools_teacher_e2e_assert(!$by_email || (int) $by_email->ID === $id, 'Fixture email belongs to another user.');
        if ($id) {
            ll_tools_teacher_e2e_assert(!$seeding && $user->user_login === $record['login']
                && $user->user_email === $record['email'] && $user->roles === [$record['role']]
                && $id !== (int) $admin->ID && get_user_meta($id, LL_TOOLS_TEACHER_E2E_MARKER, true) === $token,
                'Fixture user is occupied or not owned.');
            $resolved['users'][] = $id;
        }
        $fixtures[$record['key']] = $id;
    }
    $word_ids = [];
    foreach (($records['words'] ?? []) as $index => $record) {
        $ids = ll_tools_teacher_e2e_post_ids('words', $record['title']);
        $id = $ids[0] ?? 0;
        ll_tools_teacher_e2e_check_id((int) ($fixtures['wordIds'][$index] ?? 0), $id, 'post');
        if ($id) {
            $post = get_post($id);
            ll_tools_teacher_e2e_assert(!$seeding && $post instanceof WP_Post && (int) $post->post_author === (int) $admin->ID
                && get_post_meta($id, LL_TOOLS_TEACHER_E2E_MARKER, true) === $token, 'Fixture word is occupied or not owned.');
            ll_tools_teacher_e2e_assert(!$require_links || $post->post_status === 'publish', 'Fixture word publication failed.');
            foreach (['wordset' => 'wordsetId', 'word-category' => 'categoryId'] as $taxonomy => $key) {
                $actual = wp_get_object_terms($id, $taxonomy, ['fields' => 'ids']);
                $expected = !empty($fixtures[$key]) ? [(int) $fixtures[$key]] : [];
                ll_tools_teacher_e2e_assert(!is_wp_error($actual), 'Fixture word taxonomy read failed.');
                $actual = array_map('intval', $actual);
                // Interrupted setup may leave an owned word before either
                // relationship is attached. Foreign relationships still fail.
                ll_tools_teacher_e2e_assert(!array_diff($actual, $expected)
                    && (!$require_links || $actual === $expected), 'Fixture word taxonomy scope changed.');
            }
            $resolved['words'][] = $id;
        }
        $word_ids[] = $id;
    }
    $fixtures['wordIds'] = $word_ids;
    $class_name = (string) ($input['className'] ?? '');
    $expected_class = (int) ($input['classId'] ?? 0);
    ll_tools_teacher_e2e_assert(!$expected_class || $class_name !== '', 'Fixture class name is missing.');
    if ($class_name !== '') {
        $ids = ll_tools_teacher_e2e_post_ids(LL_TOOLS_TEACHER_CLASS_POST_TYPE, $class_name);
        $class_id = $ids[0] ?? 0;
        ll_tools_teacher_e2e_check_id($expected_class, $class_id, 'post');
        if ($class_id) {
            $post = get_post($class_id);
            $teacher_id = (int) ($fixtures['teacherUserId'] ?? $fixtures['userId'] ?? 0);
            ll_tools_teacher_e2e_assert(!$seeding && $teacher_id > 0 && (int) $post->post_author === $teacher_id
                && !empty($fixtures['wordsetId'])
                && (int) get_post_meta($class_id, LL_TOOLS_TEACHER_CLASS_WORDSET_ID_META, true) === (int) $fixtures['wordsetId'],
                'Fixture class ownership changed.');
            ll_tools_teacher_e2e_assert(!array_diff(ll_tools_teacher_class_get_student_ids($class_id), $resolved['users']),
                'Fixture class contains a foreign learner.');
            $resolved['classId'] = $class_id;
        }
    }
    return ['fixtures' => $fixtures, 'classId' => $resolved['classId'], 'resolved' => $resolved];
}

function ll_tools_teacher_e2e_seed(array $input): array {
    ll_tools_teacher_e2e_inspect($input, true);
    [$token, $admin, $records, $fixtures] = ll_tools_teacher_e2e_validate_request($input);
    wp_set_current_user((int) $admin->ID);
    foreach ($records['terms'] as $record) {
        $created = wp_insert_term($record['name'], $record['taxonomy'], ['slug' => $record['slug']]);
        ll_tools_teacher_e2e_assert(!is_wp_error($created) && !empty($created['term_id']), 'Fixture term creation failed.');
        $id = (int) $created['term_id'];
        update_term_meta($id, LL_TOOLS_TEACHER_E2E_MARKER, $token);
        ll_tools_teacher_e2e_assert(get_term_meta($id, LL_TOOLS_TEACHER_E2E_MARKER, true) === $token, 'Fixture term marker write failed.');
        $fixtures[$record['key']] = $id;
    }
    if (!empty($records['words'])) {
        $category_id = (int) $fixtures['categoryId'];
        $wordset_id = (int) $fixtures['wordsetId'];
        // These progress fixtures deliberately use published text-only words.
        // Own the category before assignment so isolation never creates an
        // unexpected copy, and let the normal publication guard inspect it.
        ll_tools_set_category_wordset_owner($category_id, $wordset_id, $category_id);
        update_term_meta($category_id, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');
        ll_tools_teacher_e2e_assert(
            (int) ll_tools_teacher_e2e_read(static fn() => get_term_meta($category_id, LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY, true)) === $wordset_id
            && (int) ll_tools_teacher_e2e_read(static fn() => get_term_meta($category_id, LL_TOOLS_CATEGORY_ISOLATION_SOURCE_META_KEY, true)) === $category_id
            && ll_tools_teacher_e2e_read(static fn() => get_term_meta($category_id, 'll_quiz_prompt_type', true)) === 'text_title'
            && ll_tools_teacher_e2e_read(static fn() => get_term_meta($category_id, 'll_quiz_option_type', true)) === 'text_translation',
            'Fixture category ownership or text quiz configuration failed.'
        );
    }
    $fixtures['wordIds'] = [];
    foreach (($records['words'] ?? []) as $record) {
        $id = wp_insert_post([
            'post_type' => 'words', 'post_title' => $record['title'], 'post_status' => 'publish',
            'post_author' => (int) $admin->ID,
            'tax_input' => [
                'wordset' => [(int) $fixtures['wordsetId']],
                'word-category' => [(int) $fixtures['categoryId']],
            ],
            'meta_input' => [LL_TOOLS_TEACHER_E2E_MARKER => $token],
        ], true);
        ll_tools_teacher_e2e_assert(!is_wp_error($id) && (int) $id > 0, 'Fixture word creation failed.');
        ll_tools_teacher_e2e_assert(get_post_meta((int) $id, LL_TOOLS_TEACHER_E2E_MARKER, true) === $token, 'Fixture word marker write failed.');
        $fixtures['wordIds'][] = (int) $id;
    }
    foreach ($records['users'] as $record) {
        $id = wp_insert_user([
            'user_login' => $record['login'], 'user_email' => $record['email'], 'user_pass' => $record['password'],
            'role' => $record['role'], 'meta_input' => [LL_TOOLS_TEACHER_E2E_MARKER => $token],
        ]);
        ll_tools_teacher_e2e_assert(!is_wp_error($id) && (int) $id > 0, 'Fixture user creation failed.');
        ll_tools_teacher_e2e_assert(get_user_meta((int) $id, LL_TOOLS_TEACHER_E2E_MARKER, true) === $token, 'Fixture user marker write failed.');
        $fixtures[$record['key']] = (int) $id;
    }
    $input['fixtures'] = $fixtures;
    $checked = ll_tools_teacher_e2e_inspect($input, false, true);
    return ['fixtures' => $checked['fixtures']];
}

function ll_tools_teacher_e2e_cleanup(array $input): array {
    $checked = ll_tools_teacher_e2e_inspect($input);
    [, $admin] = ll_tools_teacher_e2e_validate_request($input);
    $resolved = $checked['resolved'];
    $removed = ['classes' => 0, 'users' => 0, 'words' => 0, 'terms' => 0];
    if ($resolved['classId']) {
        $result = ll_tools_teacher_class_delete($resolved['classId']);
        ll_tools_teacher_e2e_assert(!is_wp_error($result) && !get_post($resolved['classId']), 'Fixture class cleanup failed.');
        $removed['classes']++;
    }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ($resolved['users'] as $id) {
        ll_tools_teacher_e2e_assert(wp_delete_user($id, (int) $admin->ID) && !get_userdata($id), 'Fixture user cleanup failed.');
        $removed['users']++;
    }
    foreach ($resolved['words'] as $id) {
        ll_tools_teacher_e2e_assert((bool) wp_delete_post($id, true) && !get_post($id), 'Fixture word cleanup failed.');
        $removed['words']++;
    }
    foreach (array_reverse($resolved['terms']) as $record) {
        $result = wp_delete_term($record['id'], $record['taxonomy']);
        ll_tools_teacher_e2e_assert(!is_wp_error($result) && $result && !term_exists($record['id'], $record['taxonomy']), 'Fixture term cleanup failed.');
        $removed['terms']++;
    }
    $remaining = ll_tools_teacher_e2e_inspect($input)['resolved'];
    ll_tools_teacher_e2e_assert(!$remaining['classId'] && !$remaining['users'] && !$remaining['words'] && !$remaining['terms'], 'Fixture cleanup left records behind.');
    return ['removed' => $removed];
}

try {
    $action = (string) ($args[0] ?? '');
    ll_tools_teacher_e2e_assert(in_array($action, ['seed', 'inspect', 'cleanup'], true), 'Unknown teacher fixture action.');
    $json = base64_decode((string) ($args[1] ?? ''), true);
    $input = is_string($json) ? json_decode($json, true) : null;
    ll_tools_teacher_e2e_assert(is_array($input), 'Invalid teacher fixture payload.');
    $result = $action === 'seed' ? ll_tools_teacher_e2e_seed($input)
        : ($action === 'cleanup' ? ll_tools_teacher_e2e_cleanup($input) : ll_tools_teacher_e2e_inspect($input));
    unset($result['resolved']);
    echo wp_json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
} catch (Throwable $error) {
    if (class_exists('WP_CLI')) {
        WP_CLI::error($error->getMessage());
    }
    throw $error;
}
