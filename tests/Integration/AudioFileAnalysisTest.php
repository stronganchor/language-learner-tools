<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class LL_Tools_Global_GetID3_Test_Double
{
    public const VERSION = 'unscoped-test-double';
}

final class AudioFileAnalysisTest extends LL_Tools_TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_supported_audio_uses_the_scoped_parser_when_a_global_getid3_is_present(): void
    {
        if (!class_exists('getID3', false)) {
            class_alias(LL_Tools_Global_GetID3_Test_Double::class, 'getID3');
        }

        $path = LL_TOOLS_BASE_PATH . 'media/right-answer.mp3';
        $wordpress_version = getID3::VERSION;
        $info = ll_tools_analyze_audio_file($path);

        $this->assertSame($wordpress_version, getID3::VERSION);
        $this->assertSame(LLTools_getID3::VERSION, $info['GETID3_VERSION']);
        $this->assertSame('mp3', $info['fileformat']);
        $this->assertGreaterThan(0, $info['playtime_seconds']);
        $this->assertSame(0, LLTools_GETID3_LIBXML_OPTIONS & LIBXML_NOENT);
    }
}
