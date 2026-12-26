<?php
declare(strict_types=1);

use LLTools\PluginUpdateChecker\v5\PucFactory;
use LLTools\PluginUpdateChecker\v5p4\Parsedown;
use LLTools\PluginUpdateChecker\v5p4\PucReadmeParser;
use LLTools\PluginUpdateChecker\v5p4\Vcs\GitHubApi;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

class LL_Tools_Test_Fake_Update_Checker
{
    /** @var list<string> */
    public array $branches = [];

    public bool $resetCalled = false;

    public bool $checkCalled = false;

    public function setBranch($branch): void
    {
        $this->branches[] = (string) $branch;
    }

    public function resetUpdateState(): void
    {
        $this->resetCalled = true;
    }

    public function checkForUpdates(): void
    {
        $this->checkCalled = true;
    }
}

final class LL_Tools_Test_Fake_Update_Checker_With_Api extends LL_Tools_Test_Fake_Update_Checker
{
    public LL_Tools_Test_Fake_Vcs_Api $api;

    public function __construct()
    {
        $this->api = new LL_Tools_Test_Fake_Vcs_Api();
    }

    public function getVcsApi(): LL_Tools_Test_Fake_Vcs_Api
    {
        return $this->api;
    }
}

final class LL_Tools_Test_Fake_Vcs_Api
{
    public int $releaseAssetCalls = 0;

    public int $disableReleaseAssetCalls = 0;

    public bool $releaseAssetsEnabled = false;

    public function enableReleaseAssets($assetNameRegex, $strategy): void
    {
        $this->releaseAssetCalls++;
        $this->releaseAssetsEnabled = true;
    }

    public function disableReleaseAssets(): void
    {
        $this->disableReleaseAssetCalls++;
        $this->releaseAssetsEnabled = false;
    }
}

final class PluginUpdateUiTest extends LL_Tools_TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_bundled_update_readme_parser_leaves_shared_names_available_to_later_plugins(): void
    {
        require_once LL_TOOLS_BASE_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php';

        $notes = (new PucReadmeParser())->filter_text('The release includes **bug fixes**.', true);
        $this->assertStringContainsString('<strong>bug fixes</strong>', $notes);
        $this->assertTrue(version_compare(Parsedown::version, '1.8.0', '>='));
        $this->assertFalse(class_exists('Parsedown'));
        $this->assertFalse(class_exists('PucReadmeParser'));
        $this->assertFalse(class_exists('YahnisElsts\PluginUpdateChecker\v5\PucFactory'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_update_checker_uses_its_own_markdown_dependencies_when_another_plugin_loads_first(): void
    {
        // These deliberately lack the API that the bundled checker requires.
        $foreignClasses = [
            'YahnisElsts\PluginUpdateChecker\v5\PucFactory',
            'YahnisElsts\PluginUpdateChecker\v5p4\Vcs\GitHubApi',
            'PucReadmeParser',
            'Parsedown',
        ];
        foreach ($foreignClasses as $class) {
            $this->assertTrue(class_alias(LL_Tools_Test_Fake_Update_Checker::class, $class));
        }

        require_once LL_TOOLS_BASE_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php';
        $checker = PucFactory::buildUpdateChecker(
            'https://github.com/stronganchor/language-learner-tools',
            LL_TOOLS_MAIN_FILE,
            'll-tools-updater-test',
            0
        );
        ll_tools_configure_update_checker($checker, 'main');
        $api = $checker->getVcsApi();
        $this->assertInstanceOf(GitHubApi::class, $api);

        $mock = static function ($preempt, $args, $url) {
            $response = str_contains($url, '/contents/') ? [
                'content' => base64_encode("=== Plugin ===\n\nSummary\n\n== Description ==\n\n**Readme**"),
                'encoding' => 'base64',
            ] : [
                'tag_name' => 'v7.0.0',
                'created_at' => '2026-12-12T00:00:00Z',
                'zipball_url' => 'https://example.test/source.zip',
                'body' => '**Release**',
                'assets' => [[
                    'name' => 'language-learner-tools.zip',
                    'browser_download_url' => 'https://example.test/release.zip',
                    'download_count' => 1,
                ]],
            ];
            return ['response' => ['code' => 200], 'body' => wp_json_encode($response)];
        };
        add_filter('pre_http_request', $mock, 10, 3);
        try {
            $release = $api->getLatestRelease();
            $this->assertSame('https://example.test/release.zip', $release->downloadUrl);
            $this->assertStringContainsString('<strong>Release</strong>', $release->changelog);
            $readme = $api->getRemoteReadme('main');
            $this->assertStringContainsString('<strong>Readme</strong>', $readme['sections']['description']);
        } finally {
            remove_filter('pre_http_request', $mock, 10);
        }
    }

    /** @var mixed */
    private $originalUpdateChecker;

    protected function setUp(): void
    {
        parent::setUp();

        global $ll_tools_update_checker;
        $this->originalUpdateChecker = $ll_tools_update_checker;

        delete_option('ll_update_branch');
    }

    protected function tearDown(): void
    {
        global $ll_tools_update_checker;
        $ll_tools_update_checker = $this->originalUpdateChecker;

        delete_option('ll_update_branch');

        parent::tearDown();
    }

    public function test_update_branch_option_normalizes_to_supported_values(): void
    {
        update_option('ll_update_branch', 'dev');
        $this->assertSame('dev', ll_tools_get_update_branch());

        update_option('ll_update_branch', 'feature-preview');
        $this->assertSame('main', ll_tools_get_update_branch());
        $this->assertSame('main', ll_tools_normalize_update_branch('anything-else'));
    }

    public function test_update_branch_change_reconfigures_live_update_checker(): void
    {
        global $ll_tools_update_checker;

        $fakeChecker = new LL_Tools_Test_Fake_Update_Checker();
        $ll_tools_update_checker = $fakeChecker;

        do_action('update_option_ll_update_branch', 'main', 'dev', 'll_update_branch');

        $this->assertSame(['dev'], $fakeChecker->branches);
        $this->assertTrue($fakeChecker->resetCalled);
        $this->assertTrue($fakeChecker->checkCalled);
    }

    public function test_dev_update_channel_disables_release_assets(): void
    {
        $fakeChecker = new LL_Tools_Test_Fake_Update_Checker_With_Api();

        ll_tools_configure_update_checker($fakeChecker, 'dev');

        $this->assertSame(['dev'], $fakeChecker->branches);
        $this->assertSame(0, $fakeChecker->api->releaseAssetCalls);
        $this->assertSame(1, $fakeChecker->api->disableReleaseAssetCalls);
        $this->assertFalse($fakeChecker->api->releaseAssetsEnabled);
    }

    public function test_main_update_channel_requires_release_assets(): void
    {
        $fakeChecker = new LL_Tools_Test_Fake_Update_Checker_With_Api();

        ll_tools_configure_update_checker($fakeChecker, 'main');

        $this->assertSame(['main'], $fakeChecker->branches);
        $this->assertSame(1, $fakeChecker->api->releaseAssetCalls);
        $this->assertSame(0, $fakeChecker->api->disableReleaseAssetCalls);
        $this->assertTrue($fakeChecker->api->releaseAssetsEnabled);
    }

    public function test_switching_from_main_to_dev_clears_release_asset_requirements_on_the_same_checker(): void
    {
        $fakeChecker = new LL_Tools_Test_Fake_Update_Checker_With_Api();

        ll_tools_configure_update_checker($fakeChecker, 'main');
        ll_tools_configure_update_checker($fakeChecker, 'dev');

        $this->assertSame(['main', 'dev'], $fakeChecker->branches);
        $this->assertSame(1, $fakeChecker->api->releaseAssetCalls);
        $this->assertSame(1, $fakeChecker->api->disableReleaseAssetCalls);
        $this->assertFalse($fakeChecker->api->releaseAssetsEnabled);
    }

    public function test_update_management_urls_require_capability_and_include_expected_params(): void
    {
        $this->assertSame('', ll_tools_get_plugin_update_action_url());
        $this->assertSame('', ll_tools_get_plugin_update_check_action_url(home_url('/return/')));

        $adminId = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($adminId);

        $updateUrl = html_entity_decode(ll_tools_get_plugin_update_action_url());
        $updateQuery = wp_parse_args((string) wp_parse_url($updateUrl, PHP_URL_QUERY));

        $this->assertSame('upgrade-plugin', (string) ($updateQuery['action'] ?? ''));
        $this->assertSame(plugin_basename(LL_TOOLS_MAIN_FILE), (string) ($updateQuery['plugin'] ?? ''));
        $this->assertSame(
            1,
            wp_verify_nonce((string) ($updateQuery['_wpnonce'] ?? ''), 'upgrade-plugin_' . plugin_basename(LL_TOOLS_MAIN_FILE))
        );

        $checkUrl = html_entity_decode(ll_tools_get_plugin_update_check_action_url(home_url('/return/')));
        $checkQuery = wp_parse_args((string) wp_parse_url($checkUrl, PHP_URL_QUERY));

        $this->assertSame('ll_tools_check_plugin_update', (string) ($checkQuery['action'] ?? ''));
        $this->assertSame(home_url('/return/'), (string) ($checkQuery['redirect_to'] ?? ''));
        $this->assertSame(
            1,
            wp_verify_nonce((string) ($checkQuery['_wpnonce'] ?? ''), 'll_tools_check_plugin_update')
        );
    }
}
