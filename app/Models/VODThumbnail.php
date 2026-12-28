<?php
namespace App\Models;

use Console\Shell\Shell;
use Core\Model;
use Core\Traits\HasTimestamps;
use FFMpeg\FFProbe;
use FFMpeg\FFMpeg;
use FFMpeg\Coordinate\TimeCode;
/**
 * Implements features of the VODThumbnail class.
 */
class VODThumbnail extends Model {
    use HasTimestamps;
    // Fields you don't want saved on form submit
    public const blackList = ['id', 'deleted'];

    // Fields you want fillable by a form.
    // public const whiteList = ['field_one', 'field_two'];

    // Set to name of database table.
    protected static string $_table = 'vod_thumbnail';

    // Soft delete
    protected static bool $_softDelete = true;

    // Date casting for toArray() and JSON output
    protected array $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
    
    // Set your file path.  Include your bucket if necessary.
    protected static string $_uploadPath =  'uploads' . DS. "user_";

    protected static $allowedFileTypes = ['image/gif', 'image/jpeg', 'image/png'];
    protected static int $maxAllowedFileSize = 5242880;

    /** Longest side of an uploaded thumbnail in pixels. */
    private const int MAX_SIDE = 1280;

    /** Most pixels an uploaded image can have, which limits memory use. */
    private const int MAX_PIXELS = 50000000;

    // Fields from your database
    public int $active = 0;
    public int $custom = 0;
    public int $deleted = 0;
    public int $height = 0;
    public int $id;
    public ?string $length = null;
    public ?string $name = null;
    public ?string $url = null;
    public int $video_id;
    public int $width = 0;

    /**
     * Makes this the active thumbnail for its video.  A single query is used so 
     * there is always exactly one.
     *
     * @return void
     */
    public function activate(): void {
        static::getDb()->query(
            'UPDATE ' . static::$_table . ' SET active = CASE WHEN id = ? THEN 1 ELSE 0 END WHERE video_id = ?',
            [$this->id, $this->video_id]
        );
        $this->active = 1;
    }

    /**
     * Finds the active thumbnail for each video.
     *
     * @param array<int,int> $videoIds The ids of the videos.
     * @return array<int,VODThumbnail> The thumbnails with the id of the video as 
     * the key.
     */
    public static function activeForVideos(array $videoIds): array {
        if($videoIds === []) return [];
        $placeholders = implode(', ', array_fill(0, count($videoIds), '?'));
        $thumbnails = VODThumbnail::find([
            'conditions' => "active = 1 AND video_id IN ({$placeholders})",
            'bind' => $videoIds
        ]);
        return array_column($thumbnails, null, 'video_id');
    }

    public function afterDelete(): void {
        // Implement your function
    }

    public function afterSave(): void {
        // Implement your function
    }

    public function beforeDelete(): void {
        // Implement your function
    }

    public function beforeSave(): void {
        $this->timeStamps();
    }

    /**
     * Getter function for $allowedFileTypes array
     *
     * @return array $allowedFileTypes The array of allowed file types.
     */
    public static function getAllowedFileTypes(): array {
        return self::$allowedFileTypes;
    }

    /**
     * Getter function for $maxAllowedFileSize.
     *
     * @return int $maxAllowedFileSize The max file size for an individual 
     * file.
     */
    public static function getMaxAllowedFileSize(): int {
        return self::$maxAllowedFileSize;
    }

    public static function findActiveThumbnail(Video $video): VODThumbnail|false {
        return VODThumbnail::findFirst([
            'conditions' => 'video_id = ? AND active = ?',
            'bind' =>[$video->id, 1]
        ]);
    }

    public static function findByVideoId(int $video_id): array{
        return VODThumbnail::find([
            'conditions' => 'video_id = ?',
            'bind' =>[(int)$video_id],
            'order' => 'id'
        ]);
    }

    /**
     * Finds a thumbnail that belongs to a video.
     *
     * @param Video $video The video.
     * @param int $id The id of the thumbnail.
     * @return VODThumbnail|null The thumbnail, or null if it does not exist or 
     * belongs to a different video.
     */
    public static function findForVideo(Video $video, int $id): ?VODThumbnail {
        return VODThumbnail::findFirst([
            'conditions' => 'id = ? AND video_id = ?',
            'bind' => [$id, $video->id]
        ]) ?: null;
    }

    /**
     * Creates a thumbnail from an uploaded image.  It replaces the one the user 
     * uploaded earlier.  The image is always converted to JPEG, so the file name 
     * and contents from the user are never made available to browsers.
     *
     * @param Video $video The video.
     * @param string $image Full path to the uploaded image.
     * @return VODThumbnail|null The thumbnail, or null if the image can't be used.
     */
    public static function fromUpload(Video $video, string $image): ?VODThumbnail {
        // ffmpeg is told the format so that it never has to guess.
        $formats = [IMAGETYPE_PNG => 'png_pipe', IMAGETYPE_JPEG => 'jpeg_pipe', IMAGETYPE_GIF => 'gif'];
        $details = @getimagesize($image);
        $format = $details ? ($formats[$details[2]] ?? null) : null;
        if($format === null || $details[0] * $details[1] > self::MAX_PIXELS) return null;

        $name = bin2hex(random_bytes(16)) . '.jpg';
        $url = dirname($video->url) . '/' . $name;
        $path = Video::fullPath($url);

        // Smaller images keep their size, and transparent areas become white.
        $side = self::MAX_SIDE;
        $filter = "scale=w='min({$side},iw)':h='min({$side},ih)':force_original_aspect_ratio=decrease,format=rgba,"
            . 'split[back][front];[back]drawbox=color=white:t=fill:replace=1[white];'
            . '[white][front]overlay,format=yuvj420p';

        $result = Shell::quiet()->timeout(30)->run([
            'ffmpeg', '-hide_banner', '-nostdin', '-y', '-loglevel', 'error',
            '-f', $format, '-i', $image, 
            '-frames:v', '1', '-vf', $filter, '-q:v', '3', $path
        ]);
        $created = $result->successful() ? @getimagesize($path) : false;
        if(!$created) {
            error('Unable to convert thumbnail: ' . $result->failureMessage());
            if(is_file($path)) unlink($path);
            return null;
        }

        $previous = VODThumbnail::find([
            'conditions' => 'video_id = ? AND custom = 1',
            'bind' => [$video->id]
        ]);

        $thumbnail = new VODThumbnail();
        $thumbnail->url = $url;
        $thumbnail->name = $name;
        $thumbnail->width = $created[0];
        $thumbnail->height = $created[1];
        $thumbnail->video_id = $video->id;
        $thumbnail->custom = 1;
        if(!$thumbnail->save()) {
            unlink($path);
            return null;
        }
        $thumbnail->activate();

        foreach($previous as $old) {
            $old->remove();
        }
        return $thumbnail;
    }

    /**
     * Deletes the thumbnail and its file.
     *
     * @return void
     */
    public function remove(): void {
        $this->delete();
        $path = Video::fullPath($this->url);
        if(is_file($path)) unlink($path);
    }

    /**
     * Performs validation for the VODThumbnail model.
     *
     * @return void
     */
    public function validator(): void {
        // Implement your function
    }

    public static function thumbnailFrame(string $thumbnailPath, float $seconds, string $videoPath) {
        $ffmpeg = FFMpeg::create();
        $ffmpegVideo = $ffmpeg->open($videoPath);
        $ffmpegVideo->frame(TimeCode::fromSeconds($seconds))->save($thumbnailPath);
    }

    public static function thumbnailByPercent(Video $video, string $path, float $percent, string $name, bool $active = false) {
        $videoPath = env('S3_BUCKET').$video->url;

        $seconds = Video::durationAsSeconds($videoPath);

        $time = round(($seconds * $percent) / 100, 3);
        // dump("time of thumbnail: " .  $time);
        $thumbnailPath = env('S3_BUCKET').$path.$name;
        self::thumbnailFrame($thumbnailPath, $time, $videoPath);

        $thumbnail = new VODThumbnail();
        $thumbnail->url = $path.$name;
        $thumbnail->name = $name;
        $thumbnail->height = $video->height;
        $thumbnail->width = $video->width;
        $thumbnail->video_id = $video->id;

        if($active && !VODThumbnail::findActiveThumbnail($video)) {
            $thumbnail->active = 1;
        }

        $thumbnail->save();
        // dump($videoPath);
    }
}