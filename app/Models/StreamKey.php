<?php
namespace App\Models;

use Core\Model;
use Core\Traits\HasTimestamps;

/**
 * The private key a user enters in streaming software such as OBS.  Only a hash 
 * is stored, so a key can't be read from the database or shown again.
 */
class StreamKey extends Model {
    use HasTimestamps;

    // Fields you don't want saved on form submit
    public const blackList = ['id', 'user_id', 'key_hash'];

    // Never send to the browser
    public const hidden = ['key_hash'];

    // Set to name of database table.
    protected static string $_table = 'stream_key';

    // Fields from your database
    public int $id;
    public string $key_hash = '';
    public int $user_id;

    public function beforeSave(): void {
        $this->timeStamps();
    }

    /**
     * Creates a new key for a user.  The previous one stops working.
     *
     * @param int $userId The id of the user.
     * @return string The key, which can't be retrieved later.
     */
    public static function createFor(int $userId): string {
        $key = 'live_' . bin2hex(random_bytes(20));
        $record = self::forUser($userId) ?? new self();
        $record->user_id = $userId;
        $record->key_hash = self::hash($key);
        $record->save();
        return $key;
    }

    /**
     * Finds the user that a key belongs to.
     *
     * @param string $key The key.
     * @return int|null The id of the user, or null if the key is not valid.
     */
    public static function findUserId(#[\SensitiveParameter] string $key): ?int {
        $record = static::findFirst(['conditions' => 'key_hash = ?', 'bind' => [self::hash($key)]]);
        return $record ? $record->user_id : null;
    }

    /**
     * Finds the record for a user.
     *
     * @param int $userId The id of the user.
     * @return self|null The record, or null if the user does not have a key.
     */
    public static function forUser(int $userId): ?self {
        return static::findFirst(['conditions' => 'user_id = ?', 'bind' => [$userId]]) ?: null;
    }

    /**
     * Creates the value to store for a key.
     *
     * @param string $key The key.
     * @return string The hash.
     */
    private static function hash(#[\SensitiveParameter] string $key): string {
        return hash('sha256', $key);
    }
}
