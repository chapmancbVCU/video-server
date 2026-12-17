<?php
namespace Database\Migrations;
use Core\Lib\Database\Schema;
use Core\Lib\Database\Blueprint;
use Core\Lib\Database\Migration;

/**
 * Migration class for the thumbnail table.
 */
class MDT20261216003918CreateVODThumbnailTable extends Migration {
    /**
     * Performs a migration for a new table.
     *
     * @return void
     */
    public function up(): void {
        Schema::create('vod_thumbnail', function (Blueprint $table) {
            $table->id();
            $table->string('url', 255);
            $table->string('name', 50);
            $table->integer('video_id');
            $table->string('title', 255);
            $table->timestamps();
            $table->softDeletes();
            $table->integer('width');
            $table->integer('height');
            $table->text('description');
            $table->index('video_id');
        });
    }

    /**
     * Undo a migration task.
     *
     * @return void
     */
    public function down(): void {
        Schema::dropIfExists('vod_thumbnail');
    }
}