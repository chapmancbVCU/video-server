<?php
namespace App\Models;

use App\Jobs\ConvertVideoToHls;
use App\Services\SignedUrl;
use Core\Lib\Queue\QueueManager;
use Core\Lib\Utilities\DateTime;
use Core\Lib\Utilities\Env;
use Core\Model;
use Core\Traits\HasTimestamps;

/**
 * One attempt to convert a video for streaming.  A new record is created for 
 * each attempt so a job that is still stopping can't affect the next one.
 */
class VideoConversion extends Model {
    use HasTimestamps;

    public const QUEUED = 'queued';
    public const RUNNING = 'running';
    public const COMPLETE = 'complete';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    // Fields you don't want saved on form submit
    public const blackList = ['id'];

    /** Seconds without an update before a conversion is reported as stalled. */
    private const int STALLED_AFTER = 180;

    /** Number of seconds that a link for playing a video works. */
    private const int URL_LIFETIME = 21600;

    // Set to name of database table.
    protected static string $_table = 'video_conversion';

    // Fields from your database
    public ?int $bytes = null;
    public int $id;
    public string $media = '';
    public int $progress = 0;
    public string $status = self::QUEUED;
    public int $video_id;

    public function beforeSave(): void {
        $this->timeStamps();
    }

    /**
     * Marks the conversion as running.
     *
     * @return bool False if it was cancelled or is already finished.
     */
    public function begin(): bool {
        return $this->changeStatus(self::RUNNING, [self::QUEUED, self::RUNNING], ['progress' => 0]);
    }

    /**
     * Cancels the conversion.  The job checks for this and stops ffmpeg.
     *
     * @return bool False if it was already finished.
     */
    public function cancel(): bool {
        return $this->changeStatus(self::CANCELLED, [self::QUEUED, self::RUNNING]);
    }

    /**
     * Changes the status in a single query so the web site and queue worker can't 
     * overwrite each other's changes.
     *
     * @param string $status The new status.
     * @param array $from Statuses that can be changed.
     * @param array $fields Other fields to update.
     * @return bool True if the conversion has the new status, otherwise false.
     */
    private function changeStatus(string $status, array $from, array $fields = []): bool {
        $placeholders = implode(', ', array_fill(0, count($from), '?'));
        static::updateWhere(
            ['status' => $status, 'updated_at' => DateTime::timeStamps(), ...$fields],
            ['conditions' => "id = ? AND status IN ({$placeholders})", 'bind' => [$this->id, ...$from]]
        );

        // The number of rows is not used since MySQL doesn't count rows whose 
        // values did not change.
        return $this->currentStatus() === $status;
    }

    /**
     * Marks the conversion as complete.
     *
     * @param int $bytes Size of the converted files.
     * @return bool False if it was cancelled.
     */
    public function complete(int $bytes): bool {
        return $this->changeStatus(self::COMPLETE, [self::RUNNING], ['progress' => 100, 'bytes' => $bytes]);
    }

    /**
     * Reads the status from the database.
     *
     * @return string|null The status, or null if the record was deleted.
     */
    private function currentStatus(): ?string {
        $current = static::findById($this->id);
        if($current) $this->status = $current->status;
        return $current ? $current->status : null;
    }

    /**
     * The directory that contains the converted video.
     *
     * @return string The full path without a trailing slash.
     */
    public function directory(): string {
        return rtrim(Env::get('S3_BUCKET'), '/') . '/vod/' . $this->media;
    }

    /**
     * Finds the converted files for a video.
     *
     * @param int $videoId The id of the video.
     * @return self|null The conversion, or null if the video can't be played yet.
     */
    public static function completeFor(int $videoId): ?self {
        return static::findFirst([
            'conditions' => 'video_id = ? AND status = ?',
            'bind' => [$videoId, self::COMPLETE],
            'order' => 'id DESC'
        ]) ?: null;
    }

    /**
     * Marks the conversion as failed.
     *
     * @return bool False if it was cancelled.
     */
    public function fail(): bool {
        return $this->changeStatus(self::FAILED, [self::QUEUED, self::RUNNING]);
    }

    /**
     * Determines if the conversion is waiting or running.
     *
     * @return bool True if active, otherwise false.
     */
    public function isActive(): bool {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true);
    }

    /**
     * Finds the most recent conversion for a video.
     *
     * @param int $videoId The id of the video.
     * @return self|null The conversion, or null if there is none.
     */
    public static function latest(int $videoId): ?self {
        return static::findFirst([
            'conditions' => 'video_id = ?',
            'bind' => [$videoId],
            'order' => 'id DESC'
        ]) ?: null;
    }

    /**
     * Creates a link for playing the video.  Nginx checks the signature with the 
     * same secret and rejects the link after it expires.
     *
     * @return string|null The link, or null if the video is not ready or 
     * VOD_SECRET is not set.
     */
    public function playbackUrl(): ?string {
        if($this->status !== self::COMPLETE) return null;
        return SignedUrl::create('vod', $this->media, 'master.m3u8', self::URL_LIFETIME);
    }

    /**
     * Finds the most recent conversion for each video.
     *
     * @param array<int,int> $videoIds The ids of the videos.
     * @return array<int,self> The conversions with the id of the video as the key.
     */
    public static function latestForVideos(array $videoIds): array {
        if($videoIds === []) return [];
        $placeholders = implode(', ', array_fill(0, count($videoIds), '?'));
        $conversions = static::find([
            'conditions' => 'id IN (SELECT MAX(id) FROM ' . static::$_table 
                . " WHERE video_id IN ({$placeholders}) GROUP BY video_id)",
            'bind' => $videoIds
        ]);
        return array_column($conversions, null, 'video_id');
    }

    /**
     * Deletes the conversion and its files.  A job that is running stops when it 
     * finds that the record is gone.
     *
     * @return void
     */
    public function remove(): void {
        $this->delete();
        ConvertVideoToHls::deleteDirectory($this->directory());
        ConvertVideoToHls::deleteDirectory($this->directory() . '.part');
    }

    /**
     * Converts a video unless it is already converted or being converted.
     *
     * @param Video $video The video.
     * @return self The conversion.
     */
    public static function start(Video $video): self {
        $latest = self::latest($video->id);
        if($latest && ($latest->isActive() || $latest->status === self::COMPLETE)) return $latest;

        $conversion = new self();
        $conversion->video_id = $video->id;
        $conversion->media = "{$video->id}-" . bin2hex(random_bytes(8));
        $conversion->save();

        $job = new ConvertVideoToHls(['conversion_id' => $conversion->id]);
        (new QueueManager())->push($job->toPayload());
        return $conversion;
    }

    /**
     * Information for the browser.
     *
     * @return array Status, progress, and a link when the video is ready.
     */
    public function summary(): array {
        return [
            'status' => $this->status,
            'progress' => $this->progress,
            'stalled' => $this->isActive() 
                && $this->updated_at < DateTime::nowPlusSeconds(-self::STALLED_AFTER),
            'url' => $this->playbackUrl()
        ];
    }

    /**
     * Records progress.
     *
     * @param int $progress Percentage from 0 to 100.
     * @return bool False if the conversion was cancelled and should stop.
     */
    public function updateProgress(int $progress): bool {
        return $this->changeStatus(self::RUNNING, [self::RUNNING], ['progress' => $progress]);
    }
}
