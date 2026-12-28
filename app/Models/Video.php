<?php
namespace App\Models;

use Core\Lib\FileSystem\Uploads;
use Core\Lib\Utilities\Env;
use Core\Model;
use FFMpeg\FFProbe;
use FFMpeg\FFMpeg;
use Core\Traits\HasTimestamps;
/**
 * Implements features of the Video class.
 */
class Video extends Model {
    use HasTimestamps;

    // Fields you don't want saved on form submit
    public const blackList = ['id', 'deleted'];

    // Fields you want fillable by a form
    public const whiteList = ['title', 'description'];
    
    // Set to name of database table.
    protected static string $_table = 'video';

    // Soft delete
    protected static bool $_softDelete = true;
    
    // Date casting for toArray() and JSON output
    protected array $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
    
    // List your allowed file types.
    protected static array $allowedFileTypes = [
        'video/mp4',                            // MP4 (MPEG-4)
        'video/x-msvideo',                      // AVI
        'video/x-ms-wmv',                       // WMV
        'video/webm',                           // WEBM
        'video/ogg',                            // OGG Video
        'video/quicktime',                      // MOV (Apple QuickTime)
        'video/x-flv'
    ];
    
    // 500MB limit
    protected static int $maxAllowedFileSize = 524288000;

    // Set your file path.  Include your bucket if necessary.
    protected static string $_uploadPath =  'uploads' . DS. "user_";
    
    // Fields from your database
    public int $deleted = 0;
    public ?string $description = null;
    public int $height = 0;
    public int $id;
    public ?string $length = null;
    public ?string $name = null;
    public ?string $title = null;
    public ?string $url = null;
    public int $user_id;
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

    public static function dimension(string $path): \FFMpeg\Coordinate\Dimension {
        $ffprobe = FFProbe::create();
        return $ffprobe
            ->streams(env('S3_BUCKET').$path)
            ->videos()
            ->first()
            ->getDimensions();
    }

    public static function duration(string $path): string {
        $ffprobe = FFProbe::create();
        $duration = $ffprobe
            ->format(env('S3_BUCKET').$path)
            ->get('duration');
        $seconds = (int) round($duration);
        return gmdate($seconds >= 3600 ? 'H:i:s' : 'i:s', $seconds);
    }

    public static function durationAsSeconds(string $videoPath) {
        $ffprobe = FFProbe::create();
        $duration = $ffprobe
            ->format($videoPath)
            ->get('duration');
        // dump("Duration: "  . $duration);
        return (int) round($duration);
    }

    /**
     * Full path for a file in the media directory.
     *
     * @param string $url The path from the url field.
     * @return string The full path.
     */
    public static function fullPath(string $url): string {
        return rtrim(Env::get('S3_BUCKET'), '/') . '/' . $url;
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

    /**
     * Permanently deletes the video, its thumbnails, and its converted files.  
     * Conversion is stopped if it is running.
     *
     * @return bool True if the video was deleted, otherwise false.
     */
    public function remove(): bool {
        $conversions = VideoConversion::find(['conditions' => 'video_id = ?', 'bind' => [$this->id]]);
        $thumbnails = VODThumbnail::findByVideoId($this->id);
        if(!$this->delete()) return false;

        foreach($conversions as $conversion) $conversion->remove();
        foreach($thumbnails as $thumbnail) $thumbnail->remove();

        // Only known files are deleted.  The directory stays if it has others.
        $path = self::fullPath($this->url);
        if(is_file($path)) unlink($path);
        if(is_dir(dirname($path))) @rmdir(dirname($path));
        return true;
    }

    /**
     * Performs upload of video and generates 3 thumbnails.
     *
     * @param Video $video The video to upload.
     * @param integer $user_id ID of user associated with video.
     * @param Uploads $uploads The uploads object.
     * @return void
     */
    public static function uploadFile(Video &$video, int $user_id, Uploads $uploads): void {
        $file = $uploads->getFiles();
        $uploadName = $uploads->generateUploadFilename($file[0]['name']);
        $nameArray = explode('.', $uploadName);
        $baseName = $nameArray[0];
        $path = self::$_uploadPath.$user_id.DS . $baseName . DS ;
        
        $video->url = $path . $uploadName;
        $video->name = $uploadName;
        $video->user_id = $user_id;
        $uploads->upload($path, $uploadName, $file[0]['tmp_name']);
        $dimension = self::dimension($video->url);
        $video->width = $dimension->getWidth();
        $video->height = $dimension->getHeight();
        $video->length = self::duration($video->url);
        $video->save();

        // Generate 3 thumbnails after upload.
        VODThumbnail::thumbnailByPercent($video, $path, 5, $uploads->generateUploadFileName('img1.png'));
        VODThumbnail::thumbnailByPercent($video, $path, 10, $uploads->generateUploadFileName('img2.png'), true);
        VODThumbnail::thumbnailByPercent($video, $path, 15, $uploads->generateUploadFileName('img3.png'));
        // die;
    }
}