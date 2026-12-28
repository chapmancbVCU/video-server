<?php
namespace Database\Migrations;
use Core\Lib\Database\Schema;
use Core\Lib\Database\Blueprint;
use Core\Lib\Database\Migration;

/**
 * Migration class for the video_conversion table.
 */
class MDT20261228104500CreateVideoConversionTable extends Migration {
    /**
     * Performs a migration for a new table.
     *
     * @return void
     */
    public function up(): void {
        Schema::create('video_conversion', function (Blueprint $table) {
            $table->id();
            $table->integer('video_id');
            $table->string('media', 100);
            $table->string('status', 20);
            $table->integer('progress')->default(0);
            $table->timestamps();
            $table->index('video_id');
        });
    }

    /**
     * Undo a migration task.
     *
     * @return void
     */
    public function down(): void {
        Schema::dropIfExists('video_conversion');
    }
}
