<?php
namespace App\Models;

use Core\Lib\Utilities\DateTime;
use Core\Lib\Utilities\Env;
use Core\Model;
use Core\Traits\HasTimestamps;

/**
 * One broadcast by a user.  The recording becomes a Video after it ends.
 */
class LiveStream extends Model {
    use HasTimestamps;

    /** Seconds without a new segment before a stream is considered to be over. */
    private const int OFFLINE_AFTER = 30;

    // Fields you don't want saved on form submit
    public const blackList = ['id', 'user_id', 'name', 'video_id'];

    // Set to name of database table.
    protected static string $_table = 'live_stream';

    // Fields from your database
    public ?string $ended_at = null;
    public int $id;
    public string $name = '';
    public int $user_id;
    public ?int $video_id = null;

    public function beforeSave(): void {
        $this->timeStamps();
    }

    /**
     * Creates a stream for a user.
     *
     * @param int $userId The id of the user.
     * @return self The stream.
     */
    public static function begin(int $userId): self {
        $stream = new self();
        $stream->user_id = $userId;
        // Viewers see this name, so it is not related to the user or their key.
        $stream->name = bin2hex(random_bytes(16));
        $stream->save();
        return $stream;
    }

    /**
     * Finds the stream that a user is broadcasting.
     *
     * @param int $userId The id of the user.
     * @return self|null The stream, or null if the user is not live.
     */
    public static function currentFor(int $userId): ?self {
        $stream = static::findFirst([
            'conditions' => 'user_id = ? AND ended_at IS NULL',
            'bind' => [$userId],
            'order' => 'id DESC'
        ]);
        return $stream && $stream->isLive() ? $stream : null;
    }

    /**
     * Records when the stream ended.
     *
     * @return void
     */
    public function end(): void {
        static::updateWhere(
            ['ended_at' => DateTime::timeStamps()], 
            ['conditions' => 'id = ? AND ended_at IS NULL', 'bind' => [$this->id]]
        );
    }

    /**
     * Finds a stream by its public name.
     *
     * @param string $name The name.
     * @return self|null The stream, or null if it does not exist.
     */
    public static function findByName(string $name): ?self {
        return static::findFirst(['conditions' => 'name = ?', 'bind' => [$name]]) ?: null;
    }

    /**
     * Determines if video is being received.  This uses the playlist since Nginx 
     * can't report that a stream ended if it is stopped.
     *
     * @return bool True if live, otherwise false.
     */
    private function isLive(): bool {
        $playlist = rtrim(Env::get('S3_BUCKET'), '/') . "/live/{$this->name}/index.m3u8";
        clearstatcache(true, $playlist);
        return is_file($playlist) && time() - filemtime($playlist) < self::OFFLINE_AFTER;
    }

    /**
     * The address of the live video.
     *
     * @return string The URL.
     */
    public function playlistUrl(): string {
        return "/live/{$this->name}/index.m3u8";
    }
}
