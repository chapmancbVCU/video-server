<?php
namespace App\Models;

use App\Services\SignedUrl;
use Core\Lib\Utilities\DateTime;
use Core\Lib\Utilities\Env;
use Core\Model;
use Core\Traits\HasTimestamps;

/**
 * One broadcast by a user.  The recording becomes a Video after it ends.
 */
class LiveStream extends Model {
    use HasTimestamps;

    /** Number of seconds that a link for watching works. */
    private const int URL_LIFETIME = 43200;

    /** Seconds to wait after a stream that was too long.  OBS reconnects on its own. */
    private const int WAIT_AFTER_LIMIT = 900;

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
    public int $reached_limit = 0;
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
     * Records that the stream was stopped for being too long.
     *
     * @return void
     */
    public function endAtLimit(): void {
        $this->end();
        static::updateWhere(['reached_limit' => 1], ['conditions' => 'id = ?', 'bind' => [$this->id]]);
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
     * Finds every stream that is live with the newest first.
     *
     * @return array<int,self> The streams.
     */
    public static function findLive(): array {
        $streams = static::find(['conditions' => 'ended_at IS NULL', 'order' => 'id DESC']);
        return array_values(array_filter($streams, fn(self $stream) => $stream->isLive()));
    }

    /**
     * Determines if video is being received.  This uses the playlist since Nginx 
     * can't report that a stream ended if it is stopped.
     *
     * @return bool True if live, otherwise false.
     */
    public function isLive(): bool {
        $playlist = rtrim(Env::get('S3_BUCKET'), '/') . "/live/{$this->name}/index.m3u8";
        clearstatcache(true, $playlist);
        return is_file($playlist) && time() - filemtime($playlist) < self::OFFLINE_AFTER;
    }

    /**
     * Creates a link for watching the stream.  Only provide it to users who are 
     * logged in.
     *
     * @return string|null The link, or null if VOD_SECRET is not set.
     */
    public function playbackUrl(): ?string {
        return SignedUrl::create('live', $this->name, 'index.m3u8', self::URL_LIFETIME);
    }

    /**
     * Finds the most recent stream for a user.
     *
     * @param int $userId The id of the user.
     * @return self|null The stream, or null if there is none.
     */
    public static function latestFor(int $userId): ?self {
        return static::findFirst([
            'conditions' => 'user_id = ?',
            'bind' => [$userId],
            'order' => 'id DESC'
        ]) ?: null;
    }

    /**
     * Determines if the user has to wait because their last stream was too long.
     *
     * @param int $userId The id of the user.
     * @return bool True if the user has to wait, otherwise false.
     */
    public static function mustWait(int $userId): bool {
        $stream = self::latestFor($userId);
        return $stream !== null && $stream->reached_limit === 1
            && $stream->ended_at > DateTime::nowPlusSeconds(-self::WAIT_AFTER_LIMIT);
    }

    /**
     * Information for the browser.
     *
     * @return array The id and a link for watching.
     */
    public function summary(): array {
        return ['id' => $this->id, 'url' => $this->playbackUrl()];
    }
}
