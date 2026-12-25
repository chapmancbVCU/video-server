<?php
namespace Tests\Unit;
use App\Jobs\ConvertVideo;
use Console\Shell\Shell;
use Console\Shell\ShellCall;
use Console\Shell\ShellException;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the ConvertVideo job.  ffmpeg is never run.
 */
class ConvertVideoTest extends TestCase {
    private mixed $mediaPath;
    private string $path;

    protected function setUp(): void {
        parent::setUp();
        $this->mediaPath = $_ENV['MEDIA_PATH'] ?? null;
        $this->path = sys_get_temp_dir() . '/chappy_video_' . uniqid();
        mkdir($this->path);
        $_ENV['MEDIA_PATH'] = $this->path;
    }

    protected function tearDown(): void {
        Shell::restore();
        array_map('unlink', glob($this->path . '/*'));
        rmdir($this->path);
        if($this->mediaPath === null) {
            unset($_ENV['MEDIA_PATH']);
        } else {
            $_ENV['MEDIA_PATH'] = $this->mediaPath;
        }
        parent::tearDown();
    }

    /**
     * Fakes ffmpeg by writing to the output file, which is the last argument.
     */
    private function fakeFfmpeg(int $exitCode = 0, bool $timedOut = false): void {
        Shell::fake(['ffmpeg *' => function(ShellCall $call) use ($exitCode, $timedOut) {
            file_put_contents($call->rawCommand[count($call->rawCommand) - 1], 'video');
            return Shell::response(errorOutput: 'ffmpeg message', exitCode: $exitCode, timedOut: $timedOut);
        }]);
    }

    public function test_converted_video_has_final_name(): void {
        $this->fakeFfmpeg();
        (new ConvertVideo(['input' => 'a.mp4', 'output' => 'a.mov']))->handle();

        $this->assertSame([$this->path . '/a.mov'], glob($this->path . '/*'));
        Shell::assertRanTimes("ffmpeg * -i {$this->path}/a.mp4 {$this->path}/a.mov.part.mov", 1);
        Shell::assertRan(fn(ShellCall $call) => $call->idleTimeout !== null);
    }

    public function test_copy_does_not_encode_video(): void {
        $this->fakeFfmpeg();
        (new ConvertVideo(['input' => 'a.mp4', 'output' => 'a.mov', 'copy' => true]))->handle();
        Shell::assertRan('ffmpeg * -c copy *');
    }

    public function test_failure_removes_partial_file_and_throws(): void {
        $this->fakeFfmpeg(exitCode: 1);
        try {
            (new ConvertVideo(['input' => 'a.mp4', 'output' => 'a.mov']))->handle();
            $this->fail('ShellException was not thrown.');
        } catch(ShellException $e) {
            $this->assertStringContainsString('ffmpeg message', $e->getMessage());
        }
        $this->assertSame([], glob($this->path . '/*'));
    }

    public function test_timeout_removes_partial_file_and_throws(): void {
        $this->fakeFfmpeg(timedOut: true);
        try {
            (new ConvertVideo(['input' => 'a.mp4', 'output' => 'a.mov']))->handle();
            $this->fail('ShellException was not thrown.');
        } catch(ShellException $e) {
            $this->assertTrue($e->result->timedOut());
        }
        $this->assertSame([], glob($this->path . '/*'));
    }
}