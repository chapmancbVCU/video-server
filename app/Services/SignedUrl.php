<?php
namespace App\Services;

use Core\Lib\Utilities\Env;

/**
 * Creates links to media that Nginx checks before it sends a file.  PHP decides 
 * who receives a link, and Nginx rejects links that are changed or expired.
 */
class SignedUrl {
    /**
     * Creates a link.  Other files in the same directory work with the same 
     * signature since playlists use relative addresses.
     *
     * @param string $type The type of media, which is live or vod.
     * @param string $media Name of the directory for the media.
     * @param string $file The file within the directory.
     * @param int $lifetime Number of seconds that the link works.
     * @return string|null The link, or null if VOD_SECRET is not set.
     */
    public static function create(string $type, string $media, string $file, int $lifetime): ?string {
        $secret = (string)Env::get('VOD_SECRET', '');
        if($secret === '') return null;

        $expires = time() + $lifetime;
        $hash = md5("{$expires}{$media} {$secret}", true);
        $token = rtrim(strtr(base64_encode($hash), '+/', '-_'), '=');
        return "/{$type}/{$token}/{$expires}/{$media}/{$file}";
    }
}
