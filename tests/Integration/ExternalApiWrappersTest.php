<?php
declare(strict_types=1);

final class ExternalApiWrappersTest extends LL_Tools_TestCase
{
    /** @var string[] */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        update_option('ll_deepl_api_key', '');
        update_option('ll_assemblyai_api_key', '');
        delete_transient('deepl_language_json_target');
        delete_transient('deepl_language_json_source');
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_string($path) && $path !== '' && file_exists($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];

        delete_transient('deepl_language_json_target');
        delete_transient('deepl_language_json_source');
        delete_option('ll_deepl_api_key');
        delete_option('ll_assemblyai_api_key');

        parent::tearDown();
    }

    public function test_translate_with_deepl_sends_expected_request_and_parses_response(): void
    {
        update_option('ll_deepl_api_key', 'deepl-test-key:fx');

        $requests = [];
        $httpFilter = static function ($pre, array $args, string $url) use (&$requests) {
            $requests[] = [
                'url' => $url,
                'args' => $args,
            ];

            if ($url === 'https://api-free.deepl.com/v2/translate') {
                return [
                    'headers'  => [],
                    'body'     => wp_json_encode([
                        'translations' => [
                            ['text' => 'Hello world'],
                        ],
                    ]),
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'cookies'  => [],
                    'filename' => null,
                ];
            }

            return $pre;
        };

        add_filter('pre_http_request', $httpFilter, 10, 3);
        try {
            $translated = translate_with_deepl('Merhaba dünya', 'EN', 'TR');
        } finally {
            remove_filter('pre_http_request', $httpFilter, 10);
        }

        $this->assertSame('Hello world', $translated);
        $this->assertCount(1, $requests);
        $request = $requests[0];
        $this->assertSame('https://api-free.deepl.com/v2/translate', $request['url']);
        $this->assertSame('DeepL-Auth-Key deepl-test-key:fx', $request['args']['headers']['Authorization'] ?? null);
        $this->assertSame('Merhaba dünya', $request['args']['body']['text'] ?? null);
        $this->assertSame('EN', $request['args']['body']['target_lang'] ?? null);
        $this->assertSame('TR', $request['args']['body']['source_lang'] ?? null);
    }

    public function test_deepl_pro_auto_detection_omits_the_source_parameter(): void
    {
        update_option('ll_deepl_api_key', 'fixture-pro-key');
        $http = function ($pre, $args, $url) {
            $this->assertSame('https://api.deepl.com/v2/translate', $url);
            $this->assertArrayNotHasKey('source_lang', $args['body']);
            return ['body' => '{"translations":[{"text":"Hello"}]}', 'response' => ['code' => 200]];
        };
        add_filter('pre_http_request', $http, 10, 3);
        try {
            $this->assertSame('Hello', translate_with_deepl('Merhaba', 'EN', 'auto'));
        } finally {
            remove_filter('pre_http_request', $http);
        }
    }

    public function test_get_deepl_language_json_uses_transient_cache_after_first_success(): void
    {
        update_option('ll_deepl_api_key', 'deepl-test-key');

        $requestCount = 0;
        $httpFilter = static function ($pre, array $args, string $url) use (&$requestCount) {
            if (strpos($url, 'https://api.deepl.com/v2/languages') === 0) {
                $requestCount++;
                return [
                    'headers'  => [],
                    'body'     => wp_json_encode([
                        ['language' => 'EN', 'name' => 'English'],
                        ['language' => 'TR', 'name' => 'Turkish'],
                    ]),
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'cookies'  => [],
                    'filename' => null,
                ];
            }

            return $pre;
        };

        add_filter('pre_http_request', $httpFilter, 10, 3);
        try {
            $first = get_deepl_language_json('target');
            $second = get_deepl_language_json('target');
        } finally {
            remove_filter('pre_http_request', $httpFilter, 10);
        }

        $this->assertIsArray($first);
        $this->assertSame($first, $second);
        $this->assertSame(1, $requestCount);

        $cached = get_transient('deepl_language_json_target');
        $this->assertIsArray($cached);
        $this->assertSame($first, $cached);
    }

    public function test_unusable_deepl_translations_allow_dictionary_fallback(): void
    {
        update_option('ll_deepl_api_key', 'fixture-pro-key');
        $values = [['unexpected' => 'object'], '  ', '0'];
        $http = static function () use (&$values): array {
            return ['body' => wp_json_encode(['translations' => [['text' => array_shift($values)]]]), 'response' => ['code' => 200]];
        };
        add_filter('pre_http_request', $http);
        try {
            $this->assertNull(translate_with_deepl('Merhaba'));
            $this->assertNull(translate_with_deepl('Merhaba'));
            $this->assertSame('0', translate_with_deepl('Sıfır'));
        } finally {
            remove_filter('pre_http_request', $http);
        }
    }

    public function test_get_deepl_language_names_strips_parentheses_without_breaking_return_shape(): void
    {
        set_transient('deepl_language_json_target', [
            ['language' => 'EN-US', 'name' => 'English (American)'],
            ['language' => 'EN-GB', 'name' => 'English (British)'],
            ['language' => 'TR', 'name' => 'Turkish'],
        ], HOUR_IN_SECONDS);

        $this->assertSame(['English', 'Turkish'], get_deepl_language_names(true));
    }

    public function test_assemblyai_start_transcription_uploads_audio_and_requests_transcript(): void
    {
        update_option('ll_assemblyai_api_key', 'assembly-test-key');
        $audioPath = $this->createTempAudioFile('assembly-start');

        $requests = [];
        $httpFilter = static function ($pre, array $args, string $url) use (&$requests) {
            $requests[] = ['url' => $url, 'args' => $args];

            if ($url === 'https://api.assemblyai.com/v2/upload') {
                return [
                    'headers'  => [],
                    'body'     => wp_json_encode(['upload_url' => 'https://cdn.example.com/uploaded-audio.wav']),
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'cookies'  => [],
                    'filename' => null,
                ];
            }

            if ($url === 'https://api.assemblyai.com/v2/transcript') {
                return [
                    'headers'  => [],
                    'body'     => wp_json_encode(['id' => 'tx_123']),
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'cookies'  => [],
                    'filename' => null,
                ];
            }

            return $pre;
        };

        add_filter('pre_http_request', $httpFilter, 10, 3);
        try {
            $transcriptId = ll_tools_assemblyai_start_transcription($audioPath, 'tr');
        } finally {
            remove_filter('pre_http_request', $httpFilter, 10);
        }

        $this->assertSame('tx_123', $transcriptId);
        $this->assertCount(2, $requests);

        $uploadRequest = $requests[0];
        $this->assertSame('https://api.assemblyai.com/v2/upload', $uploadRequest['url']);
        $this->assertSame('assembly-test-key', $uploadRequest['args']['headers']['authorization'] ?? null);
        $this->assertSame('application/octet-stream', $uploadRequest['args']['headers']['content-type'] ?? null);
        $this->assertIsString($uploadRequest['args']['body'] ?? null);
        $this->assertNotSame('', $uploadRequest['args']['body'] ?? '');

        $transcriptRequest = $requests[1];
        $this->assertSame('https://api.assemblyai.com/v2/transcript', $transcriptRequest['url']);
        $this->assertSame('assembly-test-key', $transcriptRequest['args']['headers']['authorization'] ?? null);

        $payload = json_decode((string) ($transcriptRequest['args']['body'] ?? ''), true);
        $this->assertIsArray($payload);
        $this->assertSame('https://cdn.example.com/uploaded-audio.wav', $payload['audio_url'] ?? null);
        $this->assertSame('tr', $payload['language_code'] ?? null);
        $this->assertTrue((bool) ($payload['punctuate'] ?? false));
        $this->assertTrue((bool) ($payload['format_text'] ?? false));
    }

    public function test_assemblyai_upload_rejects_oversized_audio_before_reading_or_requesting(): void
    {
        update_option('ll_assemblyai_api_key', 'assembly-test-key');
        $audioPath = $this->createTempAudioFile('assembly-oversize');
        $limitFilter = static function (): int {
            return 1;
        };
        $requestCount = 0;
        $httpFilter = static function ($pre) use (&$requestCount) {
            $requestCount++;
            return $pre;
        };

        add_filter('ll_tools_assemblyai_upload_max_bytes', $limitFilter);
        add_filter('pre_http_request', $httpFilter);
        try {
            $result = ll_tools_assemblyai_upload_audio($audioPath);
        } finally {
            remove_filter('ll_tools_assemblyai_upload_max_bytes', $limitFilter);
            remove_filter('pre_http_request', $httpFilter);
        }

        $this->assertWPError($result);
        $this->assertSame('file_too_large', $result->get_error_code());
        $this->assertSame(0, $requestCount);
    }

    public function test_assemblyai_transcribe_audio_file_polls_until_completed(): void
    {
        update_option('ll_assemblyai_api_key', 'assembly-test-key');
        $audioPath = $this->createTempAudioFile('assembly-poll');

        $transcriptStatusCalls = 0;
        $requests = [];

        $httpFilter = static function ($pre, array $args, string $url) use (&$transcriptStatusCalls, &$requests) {
            $requests[] = ['url' => $url, 'args' => $args];

            if ($url === 'https://api.assemblyai.com/v2/upload') {
                return [
                    'headers'  => [],
                    'body'     => wp_json_encode(['upload_url' => 'https://cdn.example.com/poll-audio.wav']),
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'cookies'  => [],
                    'filename' => null,
                ];
            }

            if ($url === 'https://api.assemblyai.com/v2/transcript') {
                return [
                    'headers'  => [],
                    'body'     => wp_json_encode(['id' => 'tx_poll']),
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'cookies'  => [],
                    'filename' => null,
                ];
            }

            if ($url === 'https://api.assemblyai.com/v2/transcript/tx_poll') {
                $transcriptStatusCalls++;
                $body = ($transcriptStatusCalls === 1)
                    ? ['status' => 'processing']
                    : ['status' => 'completed', 'text' => 'Recognized text'];

                return [
                    'headers'  => [],
                    'body'     => wp_json_encode($body),
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'cookies'  => [],
                    'filename' => null,
                ];
            }

            return $pre;
        };

        $sleepFilter = static function (): int {
            return 0;
        };
        $attemptsFilter = static function (): int {
            return 3;
        };

        add_filter('pre_http_request', $httpFilter, 10, 3);
        add_filter('ll_tools_assemblyai_poll_sleep', $sleepFilter);
        add_filter('ll_tools_assemblyai_poll_attempts', $attemptsFilter);

        try {
            $result = ll_tools_assemblyai_transcribe_audio_file($audioPath, 'tr');
        } finally {
            remove_filter('pre_http_request', $httpFilter, 10);
            remove_filter('ll_tools_assemblyai_poll_sleep', $sleepFilter);
            remove_filter('ll_tools_assemblyai_poll_attempts', $attemptsFilter);
        }

        $this->assertIsArray($result);
        $this->assertSame('tx_poll', $result['id'] ?? null);
        $this->assertSame('completed', $result['status'] ?? null);
        $this->assertSame('Recognized text', $result['text'] ?? null);
        $this->assertSame(2, $transcriptStatusCalls);
        $this->assertCount(4, $requests);
    }

    public function test_assemblyai_rejects_empty_directory_and_growing_sources_before_transport(): void
    {
        update_option('ll_assemblyai_api_key', 'fixture');
        $audio = $this->createTempAudioFile('assembly-grow');
        file_put_contents($audio, '');
        $http = function () {
            $this->fail('An invalid audio source reached HTTP transport.');
        };
        $grow_after_stat = static function () use ($audio): int {
            file_put_contents($audio, '345', FILE_APPEND);
            return 4;
        };
        add_filter('pre_http_request', $http);
        try {
            $this->assertSame('file_missing', ll_tools_assemblyai_upload_audio(dirname($audio))->get_error_code());
            $this->assertSame('file_read', ll_tools_assemblyai_upload_audio($audio)->get_error_code());
            file_put_contents($audio, '12');
            add_filter('ll_tools_assemblyai_upload_max_bytes', $grow_after_stat);
            $this->assertSame('file_too_large', ll_tools_assemblyai_upload_audio($audio)->get_error_code());
        } finally {
            remove_filter('ll_tools_assemblyai_upload_max_bytes', $grow_after_stat);
            remove_filter('pre_http_request', $http);
        }
    }

    private function createTempAudioFile(string $prefix): string
    {
        $temp = tempnam(sys_get_temp_dir(), $prefix);
        $this->assertIsString($temp);
        $this->assertNotFalse(file_put_contents($temp, "RIFF\x00\x00\x00\x00WAVEdata"));
        $this->tempFiles[] = $temp;
        return $temp;
    }
}
