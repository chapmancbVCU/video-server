<?php
namespace App\Models;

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

    // Fields from your database
    public int $deleted = 0;
    public int $height = 0;
    public int $id;
    public ?string $length = null;
    public ?string $name = null;
    public ?string $url = null;
    public int $video_id;
    public int $width = 0;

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
            'bind' =>[(int)$video_id]
        ]);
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
        $thumbnail->url = $thumbnailPath;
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