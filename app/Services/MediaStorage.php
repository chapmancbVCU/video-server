<?php
namespace App\Services;

use App\Models\LiveStream;
use App\Models\Video;
use App\Models\VideoConversion;
use Core\Lib\Utilities\Env;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Keeps videos and streams from filling the disk.  The limits are set in .env.
 */
class MediaStorage {
    private const int GIGABYTE = 1073741824;

    /**
     * Space on the disk that can be used without going below the reserve.
     *
     * @return int The number of bytes, which is negative when space is needed.
     */
    public static function free(): int {
        // Zero if it can't be measured, since continuing could fill the disk.
        $free = @disk_free_space(rtrim(Env::get('S3_BUCKET'), '/'));
        return (int)$free - self::gigabytes('MIN_FREE_GB', 5);
    }

    /**
     * Reads a setting.
     *
     * @param string $name The name of the setting.
     * @param float $default Value to use when it is not set or is not a number.
     * @return int The number of bytes.
     */
    private static function gigabytes(string $name, float $default): int {
        return (int)(self::number($name, $default) * self::GIGABYTE);
    }

    /**
     * Space that each user can use.
     *
     * @return int The number of bytes.
     */
    public static function limit(): int {
        return self::gigabytes('USER_STORAGE_GB', 20);
    }

    /**
     * How long a stream can be.
     *
     * @return int The number of seconds.
     */
    public static function maxStreamLength(): int {
        return (int)(self::number('MAX_STREAM_HOURS', 4) * 3600);
    }

    /**
     * Reads a setting that is a number.
     *
     * @param string $name The name of the setting.
     * @param float $default Value to use when it is not set or is not a number.
     * @return float The value.
     */
    private static function number(string $name, float $default): float {
        $value = Env::get($name, $default);
        return is_numeric($value) && $value >= 0 ? (float)$value : $default;
    }

    /**
     * Checks if a user can add a file.
     *
     * @param int $userId The id of the user.
     * @param int $bytes The size of the file.
     * @return string|null A message for the user, or null if there is space.
     */
    public static function problem(int $userId, int $bytes = 0): ?string {
        if(self::free() < $bytes) return 'The server is low on space.  Try again later.';
        if(self::used($userId) + $bytes > self::limit()) {
            return 'You do not have enough storage.  Delete a video to make space.';
        }
        return null;
    }

    /**
     * Measures a file or everything in a directory.
     *
     * @param string $path The full path.
     * @return int The number of bytes.
     */
    public static function size(string $path): int {
        clearstatcache();
        if(is_file($path)) return (int)filesize($path);
        if(!is_dir($path)) return 0;

        $bytes = 0;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
        foreach($files as $file) {
            if($file->isFile()) $bytes += $file->getSize();
        }
        return $bytes;
    }

    /**
     * Information for the browser.
     *
     * @param int $userId The id of the user.
     * @return array The number of bytes that are used and allowed.
     */
    public static function summary(int $userId): array {
        return ['used' => self::used($userId), 'limit' => self::limit()];
    }

    /**
     * Space that a user is using for videos, converted files, and recordings.
     *
     * @param int $userId The id of the user.
     * @return int The number of bytes.
     */
    public static function used(int $userId): int {
        $bytes = 0;
        $videos = Video::findAllByUserId($userId);
        foreach($videos as $video) {
            $bytes += self::measure($video, Video::fullPath($video->url));
        }

        if($videos !== []) {
            $ids = array_column($videos, 'id');
            $conversions = VideoConversion::find([
                'conditions' => 'status = ? AND video_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')',
                'bind' => [VideoConversion::COMPLETE, ...$ids]
            ]);
            foreach($conversions as $conversion) {
                $bytes += self::measure($conversion, $conversion->directory());
            }
        }
        return $bytes + self::recordings($userId);
    }

    /**
     * Gets the size of a record's files and saves it so that they are only 
     * measured once.
     *
     * @param Video|VideoConversion $record The record.
     * @param string $path Full path to its file or directory.
     * @return int The number of bytes.
     */
    private static function measure(Video|VideoConversion $record, string $path): int {
        if($record->bytes === null) {
            $record->bytes = self::size($path);
            $record::updateWhere(
                ['bytes' => $record->bytes], 
                ['conditions' => 'id = ?', 'bind' => [$record->id]]
            );
        }
        return $record->bytes;
    }

    /**
     * Space used by streams that are live or have not become videos yet.
     *
     * @param int $userId The id of the user.
     * @return int The number of bytes.
     */
    private static function recordings(int $userId): int {
        $bytes = 0;
        foreach(glob(rtrim(Env::get('S3_BUCKET'), '/') . '/recordings/*.flv') ?: [] as $file) {
            // Named after the stream, followed by a number.
            $stream = LiveStream::findByName(explode('-', basename($file))[0]);
            if($stream && $stream->user_id === $userId) $bytes += self::size($file);
        }
        return $bytes;
    }
}
