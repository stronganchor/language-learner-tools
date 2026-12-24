<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

final class PageReconciliationWorkerTest extends LL_Tools_TestCase
{
    public static function workers(): array
    {
        return [
            'quiz' => ['quiz'],
            'vocab' => ['vocab'],
        ];
    }

    private function config(string $kind): array
    {
        return $kind === 'quiz'
            ? [LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION, LL_TOOLS_QUIZ_PAGE_SYNC_EVENT, 'll_tools_run_quiz_page_sync_batch', 'll_tools_quiz_page_sync_last']
            : [LL_TOOLS_VOCAB_LESSON_SYNC_STATE_OPTION, LL_TOOLS_VOCAB_LESSON_SYNC_EVENT, 'll_tools_run_vocab_lesson_reconciliation_batch', 'll_tools_vocab_lesson_sync_last'];
    }

    private function queue(string $kind): array
    {
        [$option, $hook, , $last] = $this->config($kind);
        delete_option($option);
        delete_option($last);
        wp_clear_scheduled_hook($hook);
        return $kind === 'quiz'
            ? ll_tools_queue_quiz_page_sync(false, true)
            : ll_tools_queue_vocab_lesson_reconciliation([], [], true);
    }

    protected function tearDown(): void
    {
        foreach (['quiz', 'vocab'] as $kind) {
            [$option, $hook, , $last] = $this->config($kind);
            delete_option($option);
            delete_option($last);
            wp_clear_scheduled_hook($hook);
        }
        delete_transient(LL_TOOLS_QUIZ_PAGE_SYNC_LOCK);
        delete_transient(LL_TOOLS_VOCAB_LESSON_SYNC_LOCK);
        delete_transient('ll_tools_vocab_lesson_sync_notice');
        parent::tearDown();
    }

    #[DataProvider('workers')]
    public function test_worker_admission_is_held_through_checkpoint_hooks(string $kind): void
    {
        global $wpdb;
        $this->queue($kind);
        [$option, , $worker] = $this->config($kind);
        $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $name = substr('ll_job_' . hash('sha256', DB_NAME . '|' . $wpdb->options . '|page_reconciliation|' . $option), 0, 64);
        $attempted = false;
        $admitted = null;
        $nested_queries = [];
        $capture = static function (string $sql) use (&$nested_queries): string { $nested_queries[] = $sql; return $sql; };
        $filter = static function ($value) use ($worker, $other, $name, $capture, &$attempted, &$admitted) {
            if (!$attempted) {
                $attempted = true;
                $admitted = $other->get_var($other->prepare('SELECT GET_LOCK(%s, 0)', $name));
                add_filter('query', $capture);
                try { $worker(); }
                finally { remove_filter('query', $capture); }
            }
            return $value;
        };
        add_filter('pre_update_option_' . $option, $filter);
        try { $worker(); }
        finally {
            remove_filter('pre_update_option_' . $option, $filter);
            $other->get_var($other->prepare('SELECT RELEASE_LOCK(%s)', $name));
            $other->close();
        }
        $this->assertTrue($attempted);
        $this->assertSame('0', (string) $admitted, 'Another connection must not enter before the checkpoint is published.');
        $this->assertSame([], array_values(array_filter($nested_queries, static fn(string $sql): bool => str_contains($sql, 'SELECT DISTINCT p.ID') || str_contains($sql, 'SELECT t.term_id'))));
    }

    #[DataProvider('workers')]
    public function test_an_existing_worker_lease_prevents_mutation(string $kind): void
    {
        $before = $this->queue($kind);
        [$option, , $worker, $last] = $this->config($kind);
        $lease = ll_tools_mutation_job_acquire('page_reconciliation', $option);
        $this->assertNotWPError($lease);
        try { $result = $worker(); }
        finally { ll_tools_mutation_job_release($lease); }
        $this->assertSame($before, $result);
        $this->assertSame($before, get_option($option));
        $this->assertFalse(get_option($last));
    }

    #[DataProvider('workers')]
    public function test_failed_checkpoint_does_not_publish_completion_or_return_unsaved_progress(string $kind): void
    {
        $before = $this->queue($kind);
        [$option, $hook, $worker, $last] = $this->config($kind);
        $block = static fn($value, $old) => $old;
        add_filter('pre_update_option_' . $option, $block, 10, 2);
        try { $result = $worker(); }
        finally { remove_filter('pre_update_option_' . $option, $block); }
        $this->assertSame($before, get_option($option));
        $this->assertSame($before, $result);
        $this->assertFalse(get_option($last));
        $this->assertNotFalse(wp_next_scheduled($hook));
    }

    #[DataProvider('workers')]
    public function test_checkpoint_does_not_overwrite_a_new_queue_request(string $kind): void
    {
        $this->queue($kind);
        [$option, $hook, $worker, $last] = $this->config($kind);
        $replacement = null;
        $replace = static function ($value, $old) use ($option, &$replacement) {
            if ($replacement === null) {
                $replacement = $old;
                $replacement['replacement_marker'] = 'new request';
                update_option($option, $replacement, false);
            }
            return $value;
        };
        add_filter('pre_update_option_' . $option, $replace, 10, 2);
        try { $result = $worker(); }
        finally { remove_filter('pre_update_option_' . $option, $replace); }
        $this->assertIsArray($replacement);
        $this->assertSame($replacement, get_option($option));
        $this->assertSame($replacement, $result);
        $this->assertFalse(get_option($last));
        $this->assertNotFalse(wp_next_scheduled($hook));
    }
    #[DataProvider('workers')]
    public function test_work_prepared_before_a_new_request_cannot_checkpoint_over_it(string $kind): void
    {
        $this->queue($kind);
        [$option, $hook, $worker, $last] = $this->config($kind);
        $filter_name = $kind === 'quiz' ? 'll_tools_quiz_page_sync_batch_size' : 'll_tools_vocab_lesson_reconciliation_batch_size';
        $replacement = null;
        $replace = static function ($size) use ($option, &$replacement) {
            $replacement = get_option($option);
            $replacement['replacement_marker'] = 'new request during work';
            update_option($option, $replacement, false);
            return $size;
        };
        add_filter($filter_name, $replace);
        try { $result = $worker(); }
        finally { remove_filter($filter_name, $replace); }
        $this->assertSame($replacement, get_option($option));
        $this->assertSame($replacement, $result);
        $this->assertFalse(get_option($last));
        $this->assertNotFalse(wp_next_scheduled($hook));
    }

    public function test_failed_quiz_restart_does_not_reuse_a_completed_cursor(): void
    {
        $state = $this->queue('quiz');
        $state['status'] = 'completed';
        $state['phase'] = 'sync';
        $state['cursor'] = PHP_INT_MAX;
        update_option(LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION, $state, false);
        $block = static fn($value, $old) => ($value['status'] ?? '') === 'queued' ? $old : $value;
        add_filter('pre_update_option_' . LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION, $block, 10, 2);
        try { $result = ll_tools_run_quiz_page_sync_batch(); }
        finally { remove_filter('pre_update_option_' . LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION, $block); }
        $this->assertSame($state, $result);
        $this->assertSame($state, get_option(LL_TOOLS_QUIZ_PAGE_SYNC_STATE_OPTION));
        $this->assertFalse(get_option('ll_tools_quiz_page_sync_last'));
        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_QUIZ_PAGE_SYNC_EVENT));
    }

    #[DataProvider('workers')]
    public function test_completion_hooks_cannot_remove_a_new_requests_schedule(string $kind): void
    {
        $this->queue($kind);
        [$option, $hook, $worker, $last] = $this->config($kind);
        update_option($last, 1, false);
        $replacement = null;
        $replace = static function ($value) use ($option, $hook, &$replacement) {
            $replacement = get_option($option);
            $replacement['generation'] = wp_generate_uuid4();
            $replacement['status'] = 'queued';
            $replacement['phase'] = 'cleanup';
            $replacement['cursor'] = 0;
            update_option($option, $replacement, false);
            wp_schedule_single_event(time() + 1, $hook);
            return $value;
        };
        add_filter('pre_update_option_' . $last, $replace);
        try { $result = $worker(); }
        finally { remove_filter('pre_update_option_' . $last, $replace); }
        $this->assertIsArray($replacement);
        $this->assertSame($replacement, get_option($option));
        $this->assertSame($replacement, $result);
        $this->assertNotFalse(wp_next_scheduled($hook));
    }
}
