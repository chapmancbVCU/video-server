<?php
namespace App\Models;
use Core\Model;

/**
 * Implements features of the VODThumbnail class.
 */
class VODThumbnail extends Model {

    // Fields you don't want saved on form submit
    // public const blackList = ['id', 'deleted'];

    // Fields you want fillable by a form.
    // public const whiteList = ['field_one', 'field_two'];

    // Set to name of database table.
    protected static string $_table = 'vod_thumbnail';

    // Soft delete
    // protected static bool $_softDelete = true;

    // Date casting for toArray() and JSON output
    // protected array $casts = [
    //     'created_at' => 'datetime',
    //     'updated_at' => 'datetime',
    // ];
    
    // Fields from your database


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
        // Implement your function
    }

    /**
     * Performs validation for the VODThumbnail model.
     *
     * @return void
     */
    public function validator(): void {
        // Implement your function
    }
}