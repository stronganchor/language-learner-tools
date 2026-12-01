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
        $this->assertMatchesRegularExpression('/<h2\b[^>]*>\s*Guest Activity\s*<\/h2>/', $html);
        $this->assertStringContainsString(
            'href="' . esc_url(admin_url('admin.php?page=ll-tools-user-progress-report')) . '"',
            $html
        );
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
        $this->assertStringNotContainsString('Guest Activity', $html);
        $this->assertStringNotContainsString('page=ll-tools-user-progress-report', $html);
    }

    private function renderSiteTools(bool $show_activity = false): string
    {
        $url = $show_activity
            ? add_query_arg('ll_site_tools_view', 'activity', $this->siteToolsUrl)
            : $this->siteToolsUrl;
        $this->go_to($url);
        return do_shortcode('[ll_site_tools]');
    }
}
