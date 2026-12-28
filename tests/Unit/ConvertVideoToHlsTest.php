<?php
namespace Tests\Unit;
use App\Jobs\ConvertVideoToHls;
use App\Models\VideoConversion;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for converting videos to HLS.  ffmpeg and the database are not used.
 */
class ConvertVideoToHlsTest extends TestCase {
    private mixed $secret;

    protected function setUp(): void {
        parent::setUp();
        $this->secret = $_ENV['VOD_SECRET'] ?? null;
        $_ENV['VOD_SECRET'] = 'test-secret';
    }

    protected function tearDown(): void {
        if($this->secret === null) unset($_ENV['VOD_SECRET']);
        else $_ENV['VOD_SECRET'] = $this->secret;
        parent::tearDown();
    }

    private function variants(int $size, bool $hasAudio = true): string {
        $command = ConvertVideoToHls::command('/media/a.mp4', $size, $hasAudio);
        return $command[array_search('-var_stream_map', $command, true) + 1];
    }

    public function test_sizes_larger_than_original_are_skipped(): void {
        $this->assertSame('v:0,a:0,name:1080p v:1,a:1,name:720p v:2,a:2,name:480p', $this->variants(2160));
        $this->assertSame('v:0,a:0,name:720p v:1,a:1,name:480p', $this->variants(720));
        $this->assertSame('v:0,a:0,name:480p', $this->variants(500));
    }

    public function test_small_video_keeps_an_even_size(): void {
        $this->assertSame('v:0,a:0,name:240p', $this->variants(241));
    }

    public function test_video_without_audio(): void {
        $command = ConvertVideoToHls::command('/media/a.mp4', 480, false);
        $this->assertSame('v:0,name:480p', $this->variants(480, false));
        $this->assertNotContains('0:a:0', $command);
        $this->assertNotContains('-c:a', $command);
    }

    public function test_estimate_includes_every_size(): void {
        // 480p is 1400 kbps of video and 128 of audio, plus 10 percent.
        $this->assertSame(12606000, ConvertVideoToHls::estimate(480, 60));
        $this->assertGreaterThan(
            ConvertVideoToHls::estimate(480, 60) * 4, 
            ConvertVideoToHls::estimate(1080, 60)
        );
    }

    public function test_progress_uses_latest_value(): void {
        $output = "out_time_us=N/A\nprogress=continue\nout_time_us=1000000\nout_time_us=5000000\nprogress=continue\n";
        $this->assertSame(50, ConvertVideoToHls::progress($output, 10));
        $this->assertSame(99, ConvertVideoToHls::progress("out_time_us=10100000\n", 10));
        $this->assertNull(ConvertVideoToHls::progress("out_time_us=N/A\n", 10));
        $this->assertNull(ConvertVideoToHls::progress("out_time_us=5000000\n", 0));
    }

    public function test_playback_url_is_signed(): void {
        $conversion = new VideoConversion();
        $conversion->media = '7-abc';
        $this->assertNull($conversion->playbackUrl());

        $conversion->status = VideoConversion::COMPLETE;
        $this->assertSame(1, preg_match('#^/vod/([\w-]+)/(\d+)/7-abc/master\.m3u8$#', $conversion->playbackUrl(), $match));

        // This is how Nginx creates the signature.
        $hash = base64_encode(md5("{$match[2]}7-abc test-secret", true));
        $this->assertSame(rtrim(strtr($hash, '+/', '-_'), '='), $match[1]);
        $this->assertGreaterThan(time() + 3600, (int)$match[2]);
    }

    public function test_playback_url_requires_secret(): void {
        $_ENV['VOD_SECRET'] = '';
        $conversion = new VideoConversion();
        $conversion->status = VideoConversion::COMPLETE;
        $this->assertNull($conversion->playbackUrl());
    }
}
