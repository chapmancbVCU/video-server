<?php
namespace App\Jobs;

use Console\Shell\Shell;
use Core\Lib\Queue\QueueableJobInterface;
use Core\Lib\Utilities\DateTime;
use Core\Lib\Utilities\Env;
use RuntimeException;

/**
 * Converts a video with ffmpeg.  The format is based on the extension of the 
 * output file.
 *
 * Supported values for $data:
 *  - input (string): Path to the original video within MEDIA_PATH.
 *  - output (string): Path for the converted video within MEDIA_PATH.
 *  - copy (bool): Set to true to change only the container, which is faster but 
 *    requires codecs that are supported by the new format.
 */
class ConvertVideo implements QueueableJobInterface {
    /** Stop when the entire conversion takes longer than this many seconds. */
    private const int TIMEOUT = 7200;

    /** Stop when ffmpeg does not report progress for this many seconds. */
    private const int IDLE_TIMEOUT = 120;

    protected array $data;
    protected int $delayInSeconds;
    protected int $maxAttempts;

    public function __construct(array $data, int $delayInSeconds = 0, int $maxAttempts = 3) {
        $this->data = $data;
        $this->delayInSeconds = $delayInSeconds;
        $this->maxAttempts = $maxAttempts;
    }

    public function backoff(): int|array {
        return [30, 120];
    }

    public function delay(): int {
        return $this->delayInSeconds;
    }

    public function handle(): void {
        $input = $this->mediaPath($this->data['input']);
        $output = $this->mediaPath($this->data['output']);

        // Final name is only used when finished so that viewers and other jobs 
        // never see a partial file.
        $partial = $output . '.part.' . pathinfo($output, PATHINFO_EXTENSION);
        $codecs = ($this->data['copy'] ?? false) ? ['-c', 'copy'] : [];

        $result = Shell::timeout(self::TIMEOUT)
            ->idleTimeout(self::IDLE_TIMEOUT)
            ->run(['ffmpeg', '-hide_banner', '-nostdin', '-y', '-i', $input, ...$codecs, $partial]);

        if($result->failed() && is_file($partial)) unlink($partial);
        $result->throw();

        if(!rename($partial, $output)) {
            throw new RuntimeException("Unable to move converted video to {$output}");
        }
        console_info("Converted {$input} in " . round($result->duration() ?? 0, 1) . " seconds");
    }

    public function maxAttempts(): int {
        return $this->maxAttempts;
    }

    /**
     * Builds the full path for a file in the media directory.
     *
     * @param string $file Path within the media directory.
     * @return string The full path.
     */
    private function mediaPath(string $file): string {
        return rtrim(Env::get('MEDIA_PATH', '/srv/media'), '/') . '/' . ltrim($file, '/');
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