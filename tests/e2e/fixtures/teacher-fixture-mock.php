<?php
/** In-memory WordPress double for the teacher fixture's ownership/partial-setup contracts. */
$data = json_decode(base64_decode(getenv('LL_E2E_PHP_MOCK')), true);
define('ABSPATH', $data['directory'] . '/');
define('LL_TOOLS_TEACHER_CLASS_POST_TYPE', 'll_teacher_class');
define('LL_TOOLS_TEACHER_CLASS_WORDSET_ID_META', '_ll_teacher_class_wordset_id');
define('LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY', 'll_wordset_owner_id');
define('LL_TOOLS_CATEGORY_ISOLATION_SOURCE_META_KEY', 'll_category_isolation_source_id');
class WP_Error {}
#[AllowDynamicProperties]
class WP_User { public function __construct(array $values) { foreach ($values as $key => $value) { $this->$key = $value; } } }
class WP_Term extends WP_User {}
class WP_Post extends WP_User {}
class WP_CLI { public static function error($message) { throw new RuntimeException($message); } }
class TeacherFixtureMockDb {
    public $posts = 'posts'; public $users = 'users'; public $terms = 'terms'; public $last_error = '';
    public function prepare($query, ...$arguments) { return [$query, $arguments]; }
    public function get_col($prepared) {
        [$query, $arguments] = $prepared;
        if (str_contains($query, 'post_title')) {
            return array_slice(array_keys(array_filter($GLOBALS['posts'], static fn($post) => $post->post_type === $arguments[0] && $post->post_title === $arguments[1])), 0, 2);
        }
        throw new RuntimeException('Unexpected mock query.');
    }
    public function get_var($prepared) {
        [$query, $arguments] = $prepared;
        $collection = str_contains($query, 'FROM users') ? 'users' : (str_contains($query, 'FROM terms') ? 'terms' : 'posts');
        return isset($GLOBALS[$collection][(int) $arguments[0]]) ? (int) $arguments[0] : null;
    }
}
$wpdb = new TeacherFixtureMockDb();
$sequence = 20; $terms = []; $posts = []; $meta = ['user' => [], 'term' => [], 'post' => []]; $scope = []; $mutations = []; $reassigned = []; $saved_words = []; $cloned_categories = 0;
$users = [5 => new WP_User(['ID' => 5, 'user_login' => 'fixture_admin', 'user_email' => 'admin@example.test', 'roles' => ['administrator']])];
function wp_parse_url($url) { return parse_url($url); }
function home_url($path) { return 'https://fixture.test/wordpress' . $path; }
function is_email($email) { return filter_var($email, FILTER_VALIDATE_EMAIL); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
function wp_set_current_user($id) {}
function get_userdata($id) { return $GLOBALS['users'][$id] ?? false; }
function get_user_by($field, $value) {
    $key = $field === 'login' ? 'user_login' : 'user_email';
    foreach ($GLOBALS['users'] as $user) { if ($user->$key === $value) { return $user; } }
    return false;
}
function get_term($id) { return $GLOBALS['terms'][$id] ?? null; }
function term_exists($id, $taxonomy) { return get_term($id) ? ['term_id' => $id] : null; }
function get_term_by($field, $value, $taxonomy) {
    foreach ($GLOBALS['terms'] as $term) { if ($term->$field === $value && $term->taxonomy === $taxonomy) { return $term; } }
    return false;
}
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_user_meta($id, $key, $single) { return $GLOBALS['meta']['user'][$id][$key] ?? ''; }
function get_term_meta($id, $key, $single) { return $GLOBALS['meta']['term'][$id][$key] ?? ''; }
function get_post_meta($id, $key, $single) { return $GLOBALS['meta']['post'][$id][$key] ?? ''; }
function update_term_meta($id, $key, $value) { $GLOBALS['meta']['term'][$id][$key] = $value; return true; }
function ll_tools_set_category_wordset_owner($id, $wordset, $source) {
    update_term_meta($id, LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY, $wordset);
    update_term_meta($id, LL_TOOLS_CATEGORY_ISOLATION_SOURCE_META_KEY, $source);
}
function ll_tools_get_category_wordset_owner_id($id) { return (int) get_term_meta($id, LL_TOOLS_CATEGORY_WORDSET_OWNER_META_KEY, true); }
function ll_tools_get_category_isolation_source_id($id) { return (int) get_term_meta($id, LL_TOOLS_CATEGORY_ISOLATION_SOURCE_META_KEY, true); }
function wp_insert_term($name, $taxonomy, $options) {
    $id = ++$GLOBALS['sequence'];
    $GLOBALS['terms'][$id] = new WP_Term(['term_id' => $id, 'name' => $name, 'taxonomy' => $taxonomy, 'slug' => $options['slug']]);
    $GLOBALS['mutations'][] = 'insert-term';
    return ['term_id' => $id];
}
function wp_insert_user($values) {
    $id = ++$GLOBALS['sequence'];
    $GLOBALS['users'][$id] = new WP_User(['ID' => $id, 'user_login' => $values['user_login'], 'user_email' => $values['user_email'], 'roles' => [$values['role']]]);
    $GLOBALS['meta']['user'][$id] = $values['meta_input'];
    $GLOBALS['mutations'][] = 'insert-user';
    return $id;
}
function wp_insert_post($values, $errors) {
    $id = ++$GLOBALS['sequence'];
    $GLOBALS['posts'][$id] = new WP_Post(['ID' => $id] + $values);
    $GLOBALS['meta']['post'][$id] = $values['meta_input'];
    $GLOBALS['mutations'][] = 'insert-word';
    // WordPress applies tax_input before save_post. Plain CLI insertion then
    // runs the audio publication guard; unlike REST it is not deferred.
    foreach (($values['tax_input'] ?? []) as $taxonomy => $ids) { wp_set_object_terms($id, $ids, $taxonomy); }
    $categories = $GLOBALS['scope'][$id]['word-category'] ?? [];
    $requires_audio = !$categories;
    foreach ($categories as $category) {
        $requires_audio = $requires_audio || !str_starts_with((string) get_term_meta($category, 'll_quiz_prompt_type', true), 'text_')
            || !str_starts_with((string) get_term_meta($category, 'll_quiz_option_type', true), 'text_');
    }
    if ($requires_audio) { $GLOBALS['posts'][$id]->post_status = 'draft'; }
    $GLOBALS['saved_words'][] = ['status' => $GLOBALS['posts'][$id]->post_status, 'scope' => $GLOBALS['scope'][$id] ?? []];
    return $id;
}
function wp_set_object_terms($id, $ids, $taxonomy) {
    if (($GLOBALS['data']['scenario'] ?? '') === 'partial-word') { return new WP_Error(); }
    // The isolation assignment hook copies an unowned category into the word's
    // wordset. An explicitly owned fixture category must avoid that branch.
    if ($taxonomy === 'word-category') {
        $wordset = (int) ($GLOBALS['scope'][$id]['wordset'][0] ?? 0);
        foreach ($ids as &$category) {
            if ($wordset && ll_tools_get_category_wordset_owner_id($category) !== $wordset) {
                $source = get_term($category);
                $clone = wp_insert_term($source->name, 'word-category', ['slug' => $source->slug . '-copy'])['term_id'];
                $GLOBALS['meta']['term'][$clone] = $GLOBALS['meta']['term'][$category] ?? [];
                ll_tools_set_category_wordset_owner($clone, $wordset, $category);
                $category = $clone;
                $GLOBALS['cloned_categories']++;
            }
        }
        unset($category);
    }
    $GLOBALS['scope'][$id][$taxonomy] = $ids;
    return $ids;
}
function wp_get_object_terms($id, $taxonomy, $options) { return $GLOBALS['scope'][$id][$taxonomy] ?? []; }
function wp_delete_user($id, $reassign) {
    $GLOBALS['reassigned'][] = $reassign; $GLOBALS['mutations'][] = 'delete-user'; unset($GLOBALS['users'][$id]); return true;
}
function wp_delete_post($id, $force) { $post = get_post($id); $GLOBALS['mutations'][] = 'delete-word'; unset($GLOBALS['posts'][$id]); return $post; }
function wp_delete_term($id, $taxonomy) { $GLOBALS['mutations'][] = 'delete-term'; unset($GLOBALS['terms'][$id]); return true; }
function ll_tools_teacher_class_get_student_ids($id) { return $GLOBALS['data']['foreignStudent'] ? [999] : []; }
function ll_tools_teacher_class_delete($id) { $GLOBALS['mutations'][] = 'delete-class'; unset($GLOBALS['posts'][$id]); return ['class_id' => $id]; }

$input = $data['input'];
if (($data['scenario'] ?? '') === 'collision') {
    $record = $input['records']['users'][0];
    $users[19] = new WP_User(['ID' => 19, 'user_login' => $record['login'], 'user_email' => $record['email'], 'roles' => [$record['role']]]);
}
$args = ['seed', base64_encode(json_encode($input))];
$setup_error = null;
ob_start();
try { require $data['fixturePath']; } catch (Throwable $error) { $setup_error = $error->getMessage(); }
$seed_result = json_decode(trim(ob_get_clean()), true);
if (isset($seed_result['fixtures'])) { $input['fixtures'] = $seed_result['fixtures']; }
$scenario = $data['scenario'] ?? '';
if ($scenario === 'foreign-marker') { $meta['user'][$input['fixtures']['teacherUserId']]['_ll_tools_e2e_teacher_fixture'] = 'foreign-token'; }
if ($scenario === 'foreign-scope') { $scope[$input['fixtures']['wordIds'][0]]['wordset'][] = 999; }
if ($scenario === 'unmarked-signup') {
    $record = $input['records']['registeredUser'];
    $users[90] = new WP_User(['ID' => 90, 'user_login' => $record['login'], 'user_email' => $record['email'], 'roles' => ['ll_tools_learner']]);
}
if ($scenario === 'foreign-class-student') {
    $input['className'] = 'Owned class'; $input['classId'] = 91;
    $posts[91] = new WP_Post(['ID' => 91, 'post_type' => 'll_teacher_class', 'post_title' => 'Owned class', 'post_author' => $input['fixtures']['teacherUserId']]);
    $meta['post'][91]['_ll_teacher_class_wordset_id'] = $input['fixtures']['wordsetId'];
}
$cleanup_error = null; $cleanup_result = null;
if (!empty($data['cleanup'])) {
    try { $cleanup_result = ll_tools_teacher_e2e_cleanup($input); } catch (Throwable $error) { $cleanup_error = $error->getMessage(); }
}
echo json_encode(['setupError' => $setup_error, 'cleanupError' => $cleanup_error, 'seed' => $seed_result,
    'cleanup' => $cleanup_result, 'mutations' => $mutations, 'reassigned' => $reassigned,
    'savedWords' => $saved_words, 'clonedCategories' => $cloned_categories,
    'remaining' => ['users' => count($users), 'terms' => count($terms), 'posts' => count($posts)]]);
