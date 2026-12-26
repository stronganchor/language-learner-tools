<?php
declare(strict_types=1);

final class SiteToolsActivityReportTest extends LL_Tools_TestCase
{
    private string $siteToolsUrl;

    protected function setUp(): void
    {
        parent::setUp();

        $page_id = self::factory()->post->create([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Site Tools',
            'post_content' => '[ll_site_tools]',
        ]);
        update_option('ll_default_site_tools_page_id', $page_id);
        $this->siteToolsUrl = (string) get_permalink($page_id);
    }

    public function test_administrator_can_open_activity_report_from_site_tools(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        $html = $this->renderSiteTools();
        $this->assertStringContainsString('Activity Report', $html);
        $this->assertMatchesRegularExpression('/href="[^"]*ll_site_tools_view=activity(?:&[^"]*)?"/', $html);

        $html = $this->renderSiteTools(true);
        $this->assertMatchesRegularExpression('/<h1\b[^>]*>\s*Activity Report\s*<\/h1>/', $html);
        $this->assertMatchesRegularExpression('/<h2\b[^>]*>\s*Signed-in Learners\s*<\/h2>/', $html);
        $this->assertMatchesRegularExpression('/<h2\b[^>]*>\s*Guest Activity\s*<\/h2>/', $html);
        $this->assertStringContainsString('ll-site-tools-learner-table', $html);
        $this->assertStringContainsString('id="ll-site-tools-learner-search"', $html);
        $this->assertStringContainsString('id="ll-site-tools-learner-wordset"', $html);
        $this->assertStringNotContainsString('page=ll-tools-user-progress-report', $html);
    }

    public function test_activity_report_shows_recorded_learner_activity_inline_and_filters_it(): void
    {
        $this->assertTrue(ll_tools_install_user_progress_schema());
        $learner_id = self::factory()->user->create([
            'role' => 'subscriber',
            'display_name' => 'Activity Fixture Learner',
        ]);
        $wordset_id = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Activity Fixture Word Set']);
        $category_id = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Activity Fixture Category']);
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Activity Fixture Word',
        ]);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset');
        wp_set_post_terms($word_id, [$category_id], 'word-category');

        $context = ['mode' => 'practice', 'wordset_id' => $wordset_id, 'category_id' => $category_id, 'word_id' => $word_id];
        $stats = ll_tools_process_progress_events_batch($learner_id, [
            array_merge($context, ['event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_exposure']),
            array_merge($context, ['event_uuid' => wp_generate_uuid4(), 'event_type' => 'word_outcome', 'is_correct' => true]),
        ]);
        $this->assertSame(2, $stats['processed']);

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $html = $this->renderSiteTools(true, [
            'll_learner_search' => 'Activity Fixture Learner',
            'll_learner_wordset' => $wordset_id,
        ]);
        $this->assertMatchesRegularExpression('/>\s*Activity Fixture Learner\s*</', $html);
        $this->assertMatchesRegularExpression('/data-ll-learner-metric="rounds_30d"[^>]*>\s*1\s*<\/td>/', $html);
        $this->assertMatchesRegularExpression('/data-ll-learner-metric="outcomes_30d"[^>]*>\s*1\s*<\/td>/', $html);
        $this->assertStringContainsString('Guest Activity', $html);

        $html = $this->renderSiteTools(true, ['ll_learner_search' => 'Unmatched learner query']);
        $this->assertStringNotContainsString('Activity Fixture Learner', $html);
        $this->assertStringContainsString('Guest Activity', $html);
    }

    public function test_activity_report_ranks_recent_rounds_before_pagination(): void
    {
        global $wpdb;

        $this->assertTrue(ll_tools_install_user_progress_schema());
        $wordset_id = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Activity Ranking Word Set']);
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Activity Ranking Word',
        ]);
        wp_set_post_terms($word_id, [$wordset_id], 'wordset');

        $events_table = ll_tools_user_progress_table_names()['events'];
        $now = time();
        $activity_by_name = [
            'Activity Ranking Aaron Historical' => ['word_exposure' => [35, 34, 33, 32, 31]],
            'Activity Ranking Betty Earlier' => ['word_exposure' => [9, 4]],
            'Activity Ranking Alice Earlier' => ['word_exposure' => [8, 4], 'word_outcome' => [0]],
            'Activity Ranking Zara Recent' => ['word_exposure' => [7, 3]],
            'Activity Ranking Marcy Highest' => ['word_exposure' => [7, 6, 5]],
        ];
        $learner_ids = [];
        foreach ($activity_by_name as $name => $activity) {
            $learner_id = self::factory()->user->create(['role' => 'subscriber', 'display_name' => $name]);
            $learner_ids[$name] = $learner_id;
            foreach ($activity as $event_type => $days_ago) {
                foreach ($days_ago as $age) {
                    $this->assertSame(1, $wpdb->insert($events_table, [
                        'user_id' => $learner_id,
                        'event_uuid' => wp_generate_uuid4(),
                        'event_type' => $event_type,
                        'mode' => 'practice',
                        'word_id' => $word_id,
                        'wordset_id' => $wordset_id,
                        'created_at' => gmdate('Y-m-d H:i:s', $now - $age * DAY_IN_SECONDS),
                    ]));
                }
            }
        }

        $expected_names = [
            'Activity Ranking Marcy Highest',
            'Activity Ranking Zara Recent',
            'Activity Ranking Alice Earlier',
            'Activity Ranking Betty Earlier',
            'Activity Ranking Aaron Historical',
        ];
        foreach ($expected_names as $index => $name) {
            $page = ll_tools_user_progress_report_query_users($wordset_id, 'Activity Ranking', $index + 1, 1, true);
            $this->assertFalse($page['query_failed']);
            $this->assertSame(count($expected_names), $page['total']);
            $this->assertSame([$learner_ids[$name]], $page['user_ids']);
        }

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $html = $this->renderSiteTools(true, ['ll_learner_search' => 'Activity Ranking']);
        preg_match_all('/<th scope="row">\s*(Activity Ranking [^\r\n<]+)/', $html, $matches);
        $this->assertSame($expected_names, array_map('trim', $matches[1]));
    }

    public function test_ll_tools_access_and_report_capability_do_not_grant_activity_access(): void
    {
        $user_id = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($user_id)->add_cap('view_ll_tools');
        $report_capability = static fn (): string => 'read';
        add_filter('ll_tools_user_progress_report_capability', $report_capability);

        try {
            $this->assertTrue(current_user_can('view_ll_tools'));
            $this->assertTrue(ll_tools_current_user_can_view_user_progress_report());
            $this->assertFalse(current_user_can('manage_options'));
            $this->assertActivityReportIsHidden();
        } finally {
            remove_filter('ll_tools_user_progress_report_capability', $report_capability);
        }
    }

    public function test_activity_access_respects_the_learner_report_capability(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $report_capability = static fn (): string => 'do_not_allow';
        add_filter('ll_tools_user_progress_report_capability', $report_capability);

        try {
            $this->assertTrue(current_user_can('manage_options'));
            $this->assertFalse(ll_tools_current_user_can_view_user_progress_report());
            $this->assertActivityReportIsHidden();
        } finally {
            remove_filter('ll_tools_user_progress_report_capability', $report_capability);
        }
    }

    public function test_guest_cannot_open_activity_report_directly(): void
    {
        wp_set_current_user(0);
        $this->assertActivityReportIsHidden();
    }

    private function assertActivityReportIsHidden(): void
    {
        $this->assertStringNotContainsString('ll_site_tools_view=activity', $this->renderSiteTools());

        $html = $this->renderSiteTools(true);
        $this->assertDoesNotMatchRegularExpression('/<h1\b[^>]*>\s*Activity Report\s*<\/h1>/', $html);
        $this->assertStringNotContainsString('ll-site-tools-learner-table', $html);
        $this->assertStringNotContainsString('Guest Activity', $html);
    }

    private function renderSiteTools(bool $show_activity = false, array $query = []): string
    {
        $url = $show_activity
            ? add_query_arg(['ll_site_tools_view' => 'activity'] + $query, $this->siteToolsUrl)
            : $this->siteToolsUrl;
        $this->go_to($url);
        return do_shortcode('[ll_site_tools]');
    }
}
