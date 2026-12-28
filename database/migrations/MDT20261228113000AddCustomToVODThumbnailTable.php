<?php
namespace Database\Migrations;
use Core\Lib\Database\Schema;
use Core\Lib\Database\Blueprint;
use Core\Lib\Database\Migration;

/**
 * Migration class for the vod_thumbnail table.
 */
class MDT20261228113000AddCustomToVODThumbnailTable extends Migration {
    /**
     * Performs a migration for updating an existing table.
     *
     * @return void
     */
    public function up(): void {
        Schema::table('vod_thumbnail', function (Blueprint $table) {
            // 1 when the thumbnail was uploaded by the user
            $table->tinyInteger('custom')->default(0);
        });
    }

    /**
     * Undo a migration task.
     *
     * @return void
     */
    public function down(): void {
        Schema::table('vod_thumbnail', function (Blueprint $table) {
            $table->dropColumns('custom');
        });
    }
}
