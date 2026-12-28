<?php
namespace App\Jobs;

use App\Models\LiveStream;
use App\Models\Video;
use App\Models\VideoConversion;
use App\Services\MediaStorage;
use Core\Lib\Queue\QueueableJobInterface;
use Core\Lib\Utilities\DateTime;
use Core\Lib\Utilities\Env;
use RuntimeException;

/**
 * Turns the recording of a live stream into a video for the user.
 *
 * Supported values for $data:
 *  - stream_id (int): The LiveStream that was recorded.
 *  - file (string): Name of the file in the recordings directory.
 */
class ImportRecording implements QueueableJobInterface {
    /** Recordings shorter than this many seconds are deleted. */
    private const int MIN_LENGTH = 5;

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
        $stream = LiveStream::findById((int)$this->data['stream_id']);
        $recording = self::path($this->data['file']);
        if(!$stream || !is_file($recording)) return;

        // Set when an earlier attempt stopped before the recording was deleted.
        if($stream->video_id === null) {
            $duration = filesize($recording) > 0 ? Video::durationAsSeconds($recording) : 0;
            if($duration < self::MIN_LENGTH) {
                console_info("Recording {$this->data['file']} is too short to keep.");
                unlink($recording);
                return;
            }

            // The recording is kept, so the job can be retried after making space.
            if(MediaStorage::free() < filesize($recording)) {
                throw new RuntimeException("There is not enough space on the disk to import {$this->data['file']}");
            }

            $video = Video::fromRecording($stream, $recording);
            LiveStream::updateWhere(
                ['video_id' => $video->id], 
                ['conditions' => 'id = ?', 'bind' => [$stream->id]]
            );
            VideoConversion::start($video);
        }
        unlink($recording);
    }

    public function maxAttempts(): int {
        return $this->maxAttempts;
    }

    /**
     * The full path for a recording.
     *
     * @param string $file Name of the file.
     * @return string The full path.
     */
    public static function path(string $file): string {
        return rtrim(Env::get('S3_BUCKET'), '/') . '/recordings/' . basename($file);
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
