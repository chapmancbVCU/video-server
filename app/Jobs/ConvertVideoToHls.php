<?php
namespace App\Jobs;

use App\Models\Video;
use App\Models\VideoConversion;
use App\Services\MediaStorage;
use Console\Shell\Shell;
use Core\Lib\Queue\QueueableJobInterface;
use Core\Lib\Utilities\DateTime;
use Core\Lib\Utilities\Env;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Converts an uploaded video to HLS in several sizes.  The original is not 
 * changed.
 *
 * Supported values for $data:
 *  - conversion_id (int): The VideoConversion to process.
 */
class ConvertVideoToHls implements QueueableJobInterface {
    /** Stop when ffmpeg does not report progress for this many seconds. */
    private const int IDLE_TIMEOUT = 300;

    /** Percentage of the original that must be converted to be successful. */
    private const int MIN_CONVERTED = 90;

    /** Length of each segment in seconds. */
    private const int SEGMENT_LENGTH = 6;

    /** Bitrate for each size in kbps.  The size is the shorter side in pixels. */
    private const array SIZES = [1080 => 5000, 720 => 2800, 480 => 1400];

    /** How often to save progress and check if the user cancelled, in seconds. */
    private const int UPDATE_INTERVAL = 3;

    protected array $data;
    protected int $delayInSeconds;
    protected int $maxAttempts;

    /**
     * A video that fails once is likely to fail again, so there is one attempt by 
     * default and the user can choose to try again.
     */
    public function __construct(array $data, int $delayInSeconds = 0, int $maxAttempts = 1) {
        $this->data = $data;
        $this->delayInSeconds = $delayInSeconds;
        $this->maxAttempts = $maxAttempts;
    }

    public function backoff(): int|array {
        return 60;
    }

    /**
     * Builds the ffmpeg command.
     *
     * @param string $input Full path to the original video.
     * @param int $size The shorter side of the original in pixels.
     * @param bool $hasAudio True if the original has audio.
     * @return array The command.
     */
    public static function command(string $input, int $size, bool $hasAudio): array {
        $sizes = self::sizes($size);
        $filters = ['[0:v:0]split=' . count($sizes) . implode('', array_map(fn($i) => "[in{$i}]", range(0, count($sizes) - 1)))];
        $outputs = $variants = [];
        foreach(array_keys($sizes) as $i => $height) {
            // The shorter side is resized so that portrait videos also work.
            $filters[] = "[in{$i}]scale=w='if(gt(iw,ih),-2,{$height})':h='if(gt(iw,ih),{$height},-2)',format=yuv420p[out{$i}]";

            $bitrate = $sizes[$height];
            array_push(
                $outputs, 
                '-map', "[out{$i}]", 
                "-b:v:{$i}", "{$bitrate}k", 
                "-maxrate:v:{$i}", (int)($bitrate * 1.1) . 'k', 
                "-bufsize:v:{$i}", ($bitrate * 2) . 'k'
            );
            if($hasAudio) array_push($outputs, '-map', '0:a:0');
            $variants[] = "v:{$i}," . ($hasAudio ? "a:{$i}," : '') . "name:{$height}p";
        }

        return [
            // Low priority keeps the web site responsive
            'nice', '-n', '10',
            'ffmpeg', '-hide_banner', '-nostdin', '-y', '-loglevel', 'warning',
            '-nostats', '-progress', 'pipe:1',
            '-i', $input,
            '-filter_complex', implode(';', $filters),
            ...$outputs,
            '-c:v', 'libx264', '-preset', 'veryfast', '-profile:v', 'main',
            // Players can only change size at a keyframe, so every size needs them 
            // at the same times.
            '-force_key_frames', 'expr:gte(t,n_forced*' . self::SEGMENT_LENGTH . ')', '-sc_threshold', '0',
            ...($hasAudio ? ['-c:a', 'aac', '-b:a', '128k', '-ac', '2'] : []),
            '-f', 'hls', 
            '-hls_time', (string)self::SEGMENT_LENGTH, 
            '-hls_playlist_type', 'vod', 
            '-hls_flags', 'independent_segments',
            '-hls_segment_filename', '%v/segment_%05d.ts',
            '-master_pl_name', 'master.m3u8',
            '-var_stream_map', implode(' ', $variants),
            '%v/index.m3u8'
        ];
    }

    /**
     * Runs ffmpeg and records progress.
     *
     * @param VideoConversion $conversion The conversion.
     * @param string $input Full path to the original video.
     * @param string $directory Existing directory for the converted video.
     * @return bool True when finished, or false if the user cancelled.
     */
    private function convert(VideoConversion $conversion, string $input, string $directory): bool {
        $details = self::probe($input);
        $needed = self::estimate($details['size'], $details['duration']);
        if(MediaStorage::free() < $needed) {
            throw new RuntimeException('There is not enough space on the disk to convert ' . $input);
        }

        $process = Shell::path($directory)
            ->forever()
            ->idleTimeout(self::IDLE_TIMEOUT)
            ->start(self::command($input, $details['size'], $details['hasAudio']));

        $progress = 0;
        $lastUpdate = time();
        while($process->running()) {
            $progress = self::progress($process->latestOutput(), $details['duration']) ?? $progress;

            if(time() - $lastUpdate >= self::UPDATE_INTERVAL) {
                $lastUpdate = time();
                if(!$conversion->updateProgress($progress)) {
                    $process->stop();
                    return false;
                }
                if(MediaStorage::free() < 0) {
                    $process->stop();
                    throw new RuntimeException('Conversion was stopped because the disk is low on space.');
                }
            }
            usleep(250000);
        }

        // A damaged file can end early without an error from ffmpeg.
        $result = $process->wait()->throw();
        $converted = self::progress($result->output(), $details['duration']);
        if($converted !== null && $converted < self::MIN_CONVERTED) {
            throw new RuntimeException("Only {$converted}% of {$input} could be converted.  The file may be damaged.");
        }
        return true;
    }

    public function delay(): int {
        return $this->delayInSeconds;
    }

    /**
     * Deletes a directory and everything in it.  The web site and queue worker may 
     * do this at the same time, so files that are already gone are ignored.
     *
     * @param string $directory The directory.
     * @return void
     */
    public static function deleteDirectory(string $directory): void {
        if(!is_dir($directory)) return;
        try {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach($files as $file) {
                $path = $file->getPathname();
                $file->isDir() && !$file->isLink() ? @rmdir($path) : @unlink($path);
            }
        } catch(UnexpectedValueException) {
            // A directory was deleted while its files were being listed.
        }
        @rmdir($directory);
    }

    /**
     * Estimates the most space that the converted files will use.
     *
     * @param int $size The shorter side of the original in pixels.
     * @param float $duration Length of the video in seconds.
     * @return int The number of bytes.
     */
    public static function estimate(int $size, float $duration): int {
        $sizes = self::sizes($size);
        // 128 is for audio.  The rest allows for the video format.
        $kilobits = array_sum($sizes) + count($sizes) * 128;
        return (int)($kilobits * 1000 / 8 * $duration * 1.1);
    }

    public function handle(): void {
        $conversion = VideoConversion::findById((int)$this->data['conversion_id']);
        if(!$conversion) return;

        // The final name is only used when finished so that viewers never see part 
        // of a video.  Files may exist if the worker was stopped earlier.
        $directory = $conversion->directory();
        $partial = $directory . '.part';
        self::deleteDirectory($partial);
        if(!$conversion->begin()) return;

        try {
            $video = Video::findById($conversion->video_id);
            if(!$video) throw new RuntimeException("Video {$conversion->video_id} was deleted.");
            if(!mkdir($partial, 0775, true)) throw new RuntimeException("Unable to create {$partial}");

            $input = rtrim(Env::get('S3_BUCKET'), '/') . '/' . $video->url;
            if(!$this->convert($conversion, $input, $partial)) {
                self::deleteDirectory($partial);
                console_info("Conversion {$conversion->id} was cancelled.");
                return;
            }

            self::deleteDirectory($directory);
            if(!rename($partial, $directory)) throw new RuntimeException("Unable to create {$directory}");
        } catch(Throwable $e) {
            self::deleteDirectory($partial);
            // Deleting a video while it is converted is not an error.
            if(!$conversion->fail()) {
                console_info("Conversion {$conversion->id} was cancelled.");
                return;
            }
            throw $e;
        }

        // The user may have cancelled at the last moment.
        if(!$conversion->complete(MediaStorage::size($directory))) self::deleteDirectory($directory);
    }

    public function maxAttempts(): int {
        return $this->maxAttempts;
    }

    /**
     * Gets information about a video.
     *
     * @param string $input Full path to the video.
     * @return array{duration: float, size: int, hasAudio: bool} The duration in 
     * seconds, the shorter side in pixels, and if it has audio.
     */
    private static function probe(string $input): array {
        $result = Shell::quiet()->run([
            'ffprobe', '-v', 'error', '-of', 'json',
            '-show_entries', 'stream=codec_type,width,height:format=duration', 
            $input
        ])->throw();

        $details = json_decode($result->output(), true);
        // Reversed so the first stream of each type is used, the same as ffmpeg.
        $streams = array_column(array_reverse($details['streams'] ?? []), null, 'codec_type');
        if(!isset($streams['video']['width'], $streams['video']['height'])) {
            throw new RuntimeException("{$input} does not contain a video.");
        }

        return [
            'duration' => (float)($details['format']['duration'] ?? 0),
            'size' => min($streams['video']['width'], $streams['video']['height']),
            'hasAudio' => isset($streams['audio'])
        ];
    }

    /**
     * Calculates progress from the output of ffmpeg.
     *
     * @param string $output Output since the last check.
     * @param float $duration Length of the video in seconds.
     * @return int|null Percentage from 0 to 99, or null if it is not known.
     */
    public static function progress(string $output, float $duration): ?int {
        if($duration <= 0 || !preg_match_all('/^out_time_us=(\d+)/m', $output, $matches)) return null;
        // 100 is only used after the files are ready.
        return min(99, (int)(end($matches[1]) / 1000000 / $duration * 100));
    }

    /**
     * Chooses the sizes for a video.
     *
     * @param int $size The shorter side of the original in pixels.
     * @return array<int,int> The bitrate in kbps with the size as the key.
     */
    private static function sizes(int $size): array {
        $sizes = array_filter(self::SIZES, fn(int $height) => $height <= $size, ARRAY_FILTER_USE_KEY);
        // Videos smaller than every size keep their own.
        return $sizes !== [] ? $sizes : [max(2, $size - $size % 2) => 800];
    }

    public function toPayload(): array {
        return [
            'job' => static::class,
            'data' => $this->data,
            'available_at' => DateTime::nowPlusSeconds($this->delay()),
            'max_attempts' => $this->maxAttempts()
        ];
    }
}
